"""
Ban-appeal triage: TF-IDF + logistic regression.

The model suggests a likely reason, a review priority and a short summary.
It never approves or rejects anything. Moderators decide, and their decision is stored
next to the suggestion so the model can be retrained later.
"""
import json
import os
import random
import re
import threading
from datetime import datetime

import numpy as np
from sklearn.feature_extraction.text import TfidfVectorizer
from sklearn.linear_model import LogisticRegression

from triage_data import CLOSERS, LABELS, OPENERS, SEED, URGENT_CLOSERS

MODEL_VERSION = "tfidf-logreg-1.0"
DATA_DIR = os.path.join(os.path.dirname(__file__), "data")
EXTRA_FILE = os.path.join(DATA_DIR, "reviewed_appeals.json")

CONFIDENCE_FLOOR = 0.42
URGENT_CUES = re.compile(
    r"\b(today|urgent|urgently|asap|immediately|last day|closing|closes|ends? in|few hours|deadline|hours left|running out of time)\b",
    re.I,
)
BASE_PRIORITY = {
    "account_compromise": 3,
    "suspicious_intent": 2,
    "mistaken_otp": 1,
    "shared_network": 1,
    "unclear": 0,
}
PRIORITY_NAMES = ["low", "normal", "high", "urgent"]
SUGGESTED_ACTION = {
    "mistaken_otp": "Likely an honest mistake. Check the OTP failure count on the account and consider approving.",
    "shared_network": "Check whether the accounts on the same network address have different people behind them.",
    "account_compromise": "Treat as urgent. Confirm identity by another route before restoring access and advise a password change.",
    "suspicious_intent": "Read the appeal in full. Look at the risk reasons and consider rejecting.",
    "unclear": "The appeal does not explain the cause. Read it yourself or ask the voter for detail.",
}


def _augment(texts, rng, copies=4):
    out = []
    for t in texts:
        out.append(t)
        for _ in range(copies):
            out.append(rng.choice(OPENERS) + t + rng.choice(CLOSERS))
    return out


def _sentences(text):
    parts = re.split(r"(?<=[.!?])\s+|\n+", text.strip())
    return [p.strip() for p in parts if p and p.strip()]


class TriageModel:
    def __init__(self):
        self.lock = threading.Lock()
        self.trained_at = None
        self.extra_count = 0
        self.metrics = {}
        self._fit()

    def _load_extra(self):
        if not os.path.exists(EXTRA_FILE):
            return []
        try:
            with open(EXTRA_FILE, "r", encoding="utf-8") as fh:
                return json.load(fh)
        except (OSError, ValueError):
            return []

    def _training_set(self, rng):
        texts, labels = [], []
        for label, examples in SEED.items():
            for t in _augment(examples, rng):
                texts.append(t)
                labels.append(label)
        for row in self._load_extra():
            if row.get("label") in LABELS and row.get("text"):
                # Real reviewed appeals are weighted higher than synthetic ones.
                for _ in range(6):
                    texts.append(row["text"])
                    labels.append(row["label"])
        return texts, labels

    def _evaluate(self, rng):
        """Hold out whole seed sentences (not augmented copies) to get an honest number."""
        train_t, train_y, test_t, test_y = [], [], [], []
        for label, examples in SEED.items():
            ex = examples[:]
            rng.shuffle(ex)
            cut = max(3, len(ex) // 4)
            for t in _augment(ex[cut:], rng):
                train_t.append(t)
                train_y.append(label)
            for t in ex[:cut]:
                test_t.append(t)
                test_y.append(label)
        vec = TfidfVectorizer(ngram_range=(1, 2), sublinear_tf=True, min_df=1)
        clf = LogisticRegression(max_iter=2000, C=6.0)
        clf.fit(vec.fit_transform(train_t), train_y)
        pred = clf.predict(vec.transform(test_t))
        acc = float(np.mean([p == y for p, y in zip(pred, test_y)]))
        return {"holdout_accuracy": round(acc, 3), "holdout_size": len(test_t)}

    def _fit(self):
        rng = random.Random(327)
        texts, labels = self._training_set(rng)
        self.extra_count = len(self._load_extra())
        self.vectorizer = TfidfVectorizer(ngram_range=(1, 2), sublinear_tf=True, min_df=1)
        X = self.vectorizer.fit_transform(texts)
        self.clf = LogisticRegression(max_iter=2000, C=6.0)
        self.clf.fit(X, labels)
        self.vocab = np.array(self.vectorizer.get_feature_names_out())
        self.metrics = self._evaluate(random.Random(11))
        self.trained_at = datetime.now().isoformat(timespec="seconds")

    def _summary(self, text):
        sents = _sentences(text)
        if len(sents) <= 2:
            return text.strip()[:260]
        idf = dict(zip(self.vectorizer.get_feature_names_out(), self.vectorizer.idf_))
        scored = []
        for i, s in enumerate(sents):
            words = re.findall(r"[a-z']+", s.lower())
            if not words:
                continue
            weight = sum(idf.get(w, 1.0) for w in words) / (len(words) ** 0.5)
            if i == 0:
                weight *= 1.15
            scored.append((weight, i))
        top = sorted(sorted(scored, reverse=True)[:2], key=lambda x: x[1])
        summary = " ".join(sents[i] for _, i in top)
        return summary[:260] + ("..." if len(summary) > 260 else "")

    def _keywords(self, text, label_idx):
        X = self.vectorizer.transform([text])
        coefs = self.clf.coef_[label_idx] if self.clf.coef_.shape[0] > 1 else self.clf.coef_[0]
        idx = X.nonzero()[1]
        if len(idx) == 0:
            return []
        contrib = [(float(X[0, i] * coefs[i]), self.vocab[i]) for i in idx if " " not in self.vocab[i]]
        contrib.sort(reverse=True)
        return [w for c, w in contrib[:4] if c > 0]

    def classify(self, text, risk_level=None):
        text = (text or "").strip()
        words = re.findall(r"[A-Za-z']+", text)
        X = self.vectorizer.transform([text])
        proba = self.clf.predict_proba(X)[0]
        classes = list(self.clf.classes_)
        order = np.argsort(proba)[::-1]
        best = classes[order[0]]
        confidence = float(proba[order[0]])

        label = best
        if len(words) < 5 or confidence < CONFIDENCE_FLOOR:
            label = "unclear"

        priority = BASE_PRIORITY.get(label, 0)
        urgent_cue = bool(URGENT_CUES.search(text))
        if urgent_cue:
            priority += 1
        if risk_level == "high":
            priority += 1
        priority = min(priority, 3)

        label_idx = classes.index(label) if label in classes else order[0]
        return {
            "label": label,
            "label_name": LABELS[label],
            "confidence": round(confidence, 3),
            "alternatives": [
                {"label": classes[i], "label_name": LABELS[classes[i]], "probability": round(float(proba[i]), 3)}
                for i in order[:3]
            ],
            "priority": PRIORITY_NAMES[priority],
            "priority_reasons": self._priority_reasons(label, urgent_cue, risk_level),
            "summary": self._summary(text),
            "keywords": self._keywords(text, label_idx),
            "suggested_action": SUGGESTED_ACTION[label],
            "model": MODEL_VERSION,
        }

    @staticmethod
    def _priority_reasons(label, urgent_cue, risk_level):
        reasons = []
        if label == "account_compromise":
            reasons.append("A possible account takeover needs a quick identity check")
        if label == "suspicious_intent":
            reasons.append("The wording suggests the rules may have been broken on purpose")
        if urgent_cue:
            reasons.append("The voter says time is running out")
        if risk_level == "high":
            reasons.append("The account also has a high anomaly risk score")
        return reasons

    def retrain(self, samples):
        with self.lock:
            existing = self._load_extra()
            seen = {(r["text"], r["label"]) for r in existing}
            for s in samples:
                text = (s.get("text") or "").strip()
                label = s.get("label")
                if text and label in LABELS and (text, label) not in seen:
                    existing.append({"text": text, "label": label})
                    seen.add((text, label))
            os.makedirs(DATA_DIR, exist_ok=True)
            with open(EXTRA_FILE, "w", encoding="utf-8") as fh:
                json.dump(existing[-5000:], fh)
            self._fit()
        return {"reviewed_samples": self.extra_count, "trained_at": self.trained_at, "metrics": self.metrics}

    def info(self):
        return {
            "model": MODEL_VERSION,
            "labels": LABELS,
            "trained_at": self.trained_at,
            "reviewed_samples_used": self.extra_count,
            "metrics": self.metrics,
        }
