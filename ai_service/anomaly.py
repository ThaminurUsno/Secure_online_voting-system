"""
Anomaly detection for voter accounts.

Privacy rule: the only inputs are behavioural metadata (counts and timings).
Nothing here ever receives or can infer a ballot choice.
"""
import json
import os
import threading
from datetime import datetime

import numpy as np
from sklearn.ensemble import IsolationForest

FEATURES = [
    "regs_same_ip_24h",
    "regs_same_ip_area_24h",
    "otp_requests",
    "otp_failures",
    "failed_logins",
    "login_count_24h",
    "distinct_ips",
    "distinct_user_agents",
    "minutes_reg_to_vote",
]

# Thresholds are on the percentile score (how unusual an account is compared with
# the baseline of ordinary behaviour). Tune them here if moderators see too many flags.
MEDIUM_AT = 95.0
HIGH_AT = 99.0

MODEL_VERSION = "iforest-1.0"
DATA_DIR = os.path.join(os.path.dirname(__file__), "data")
REAL_ROWS_FILE = os.path.join(DATA_DIR, "real_rows.json")

# Which side of the baseline counts as unusual, and the plain-language reason text.
REASONS = {
    "regs_same_ip_24h": ("high", "{v:.0f} accounts were registered from the same network address within 24 hours"),
    "regs_same_ip_area_24h": ("high", "{v:.0f} of those accounts name the same constituency"),
    "otp_requests": ("high", "{v:.0f} verification codes were requested"),
    "otp_failures": ("high", "{v:.0f} incorrect verification code attempts"),
    "failed_logins": ("high", "{v:.0f} failed sign-in attempts"),
    "login_count_24h": ("high", "{v:.0f} sign-ins in the last 24 hours"),
    "distinct_ips": ("high", "Signed in from {v:.0f} different network addresses"),
    "distinct_user_agents": ("high", "Used {v:.0f} different browsers or devices"),
    "minutes_reg_to_vote": ("low", "Voted only {v:.0f} minutes after registering"),
}


def _baseline(n=4000, seed=327):
    """Synthetic picture of ordinary voter behaviour. Replaced gradually by real rows."""
    rng = np.random.default_rng(seed)
    # Shared hostels, offices and households are normal, so several registrations
    # from one address is not by itself unusual.
    regs_ip = 1 + rng.poisson(0.7, n)
    regs_area = np.minimum(regs_ip, 1 + rng.poisson(0.35, n))
    data = np.column_stack([
        regs_ip,
        regs_area,
        1 + rng.poisson(0.35, n),
        rng.poisson(0.25, n),
        rng.poisson(0.35, n),
        1 + rng.poisson(1.2, n),
        1 + rng.poisson(0.15, n),
        1 + rng.poisson(0.15, n),
        np.clip(rng.lognormal(mean=np.log(90), sigma=1.1, size=n), 3, 4320),
    ]).astype(float)
    return data


def _vectorise(features, medians):
    row = []
    for i, name in enumerate(FEATURES):
        val = features.get(name)
        if val is None:
            val = medians[i]
        try:
            row.append(float(val))
        except (TypeError, ValueError):
            row.append(float(medians[i]))
    return row


class AnomalyDetector:
    def __init__(self):
        self.lock = threading.Lock()
        self.trained_at = None
        self.real_count = 0
        self._fit()

    def _load_real_rows(self):
        if not os.path.exists(REAL_ROWS_FILE):
            return []
        try:
            with open(REAL_ROWS_FILE, "r", encoding="utf-8") as fh:
                return json.load(fh)
        except (OSError, ValueError):
            return []

    def _fit(self):
        base = _baseline()
        medians0 = np.median(base, axis=0)
        real = self._load_real_rows()
        rows = [_vectorise(r, medians0) for r in real]
        self.real_count = len(rows)
        if rows:
            # Real behaviour counts for more than synthetic baseline, but cannot swamp it
            # until there is a lot of it.
            reps = 3 if len(rows) < 500 else 1
            data = np.vstack([base] + [np.array(rows)] * reps)
        else:
            data = base
        self.medians = np.median(data, axis=0)
        mad = np.median(np.abs(data - self.medians), axis=0) * 1.4826
        std = data.std(axis=0)
        self.scales = np.where(mad > 1e-6, mad, np.where(std > 1e-6, std, 1.0))
        model = IsolationForest(n_estimators=250, contamination="auto", random_state=42)
        model.fit(data)
        raw = -model.score_samples(data)
        self.model = model
        self.baseline_raw = np.sort(raw)
        self.trained_at = datetime.now().isoformat(timespec="seconds")

    def score(self, features):
        vec = np.array([_vectorise(features, self.medians)])
        raw = float(-self.model.score_samples(vec)[0])
        pct = float(np.searchsorted(self.baseline_raw, raw, side="right")) / len(self.baseline_raw) * 100.0
        pct = round(min(100.0, pct), 1)
        level = "high" if pct >= HIGH_AT else "medium" if pct >= MEDIUM_AT else "low"
        return {
            "score": pct,
            "level": level,
            "reasons": self._reasons(vec[0]) if level != "low" else [],
            "raw": round(raw, 4),
        }

    def _reasons(self, vec):
        found = []
        for i, name in enumerate(FEATURES):
            side, template = REASONS[name]
            z = (vec[i] - self.medians[i]) / self.scales[i]
            flagged = (side == "high" and z >= 2.5) or (side == "low" and z <= -1.2)
            if flagged:
                found.append((abs(z), template.format(v=vec[i])))
        found.sort(reverse=True)
        return [text for _, text in found[:4]]

    def score_many(self, items):
        out = []
        for item in items:
            res = self.score(item.get("features", {}))
            res["user_id"] = item.get("user_id")
            out.append(res)
        return out

    def retrain(self, rows):
        with self.lock:
            existing = self._load_real_rows()
            clean = []
            for r in rows:
                if isinstance(r, dict):
                    clean.append({k: r.get(k) for k in FEATURES})
            merged = (existing + clean)[-5000:]
            os.makedirs(DATA_DIR, exist_ok=True)
            with open(REAL_ROWS_FILE, "w", encoding="utf-8") as fh:
                json.dump(merged, fh)
            self._fit()
        return {"real_rows": self.real_count, "trained_at": self.trained_at}

    def info(self):
        return {
            "model": MODEL_VERSION,
            "features": FEATURES,
            "trained_at": self.trained_at,
            "baseline_size": int(len(self.baseline_raw)),
            "real_rows_used": self.real_count,
            "thresholds": {"medium": MEDIUM_AT, "high": HIGH_AT},
        }
