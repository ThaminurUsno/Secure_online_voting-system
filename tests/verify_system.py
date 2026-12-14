#!/usr/bin/env python3
"""
verify_system.py - CSE 327 End-to-End QA suite (Python 3.8+, standard library only).

Tests the live application over HTTP exactly like a browser would:
  1. Authentication, session handling and role isolation (AuthProxy / AccessControl)
  2. Registration + email OTP (wrong code, valid code, single-use, malformed)
  3. Cross-constituency boundary and double-vote prevention
  4. AI microservices (Flask /health, /anomaly/score, /triage) - skipped when down
  5. Moderator ban-appeal workflow with AI suggestion
  6. Append-only audit chain verification (admin "Verify integrity")
  7. Election lifecycle state machine (pause -> resume -> close -> publish)

PREREQUISITES
  1. XAMPP Apache/MySQL running; import sql/cse327_voting.sql, then
     tests/seed_test_data.sql (QA accounts + tally fixtures).
  2. App reachable, e.g. http://localhost/cse327_voting under XAMPP, or:
     php -S 127.0.0.1:8090 -t <project-folder> \
         -d mysqli.default_socket=/Applications/XAMPP/xamppfiles/var/mysql/mysql.sock
  3. AI service (optional): python3 ai_service/app.py (token must equal
     AI_SERVICE_TOKEN, default dev-token-change-me)

USAGE
  python3 tests/verify_system.py --base http://127.0.0.1:8090
  python3 tests/verify_system.py --base http://localhost/cse327_voting --skip-ai

NOTE: lifecycle tests advance the election to `published` (terminal state).
Re-import sql/cse327_voting.sql + tests/seed_test_data.sql to reset.
"""

import argparse
import http.cookiejar
import json
import re
import sys
import time
import urllib.error
import urllib.parse
import urllib.request
from html import unescape

# ----------------------------------------------------------------------
# Defaults (overridable on the command line)
# ----------------------------------------------------------------------
BASE = "http://127.0.0.1:8090"
AI_URL = "http://127.0.0.1:5001"
AI_TOKEN = "dev-token-change-me"

QA_PASSWORD = "QaVoter@2026"
QA_MOD_PASSWORD = "QaMod@2026"
ADMIN_USER = "admin"
ADMIN_PASS = "Admin@123"

# Fixtures from tests/seed_test_data.sql
EMAIL_V1 = "qa.voter1@example.com"     # Dhaka-1, verified, NOT yet voted
EMAIL_V4 = "qa.voter4@example.com"     # Dhaka-1, unverified  (OTP tests)
EMAIL_V5 = "qa.voter5@example.com"     # Chattogram-9, verified, not voted
EMAIL_V6 = "qa.voter6@example.com"     # Dhaka-10, banned, pending appeal
EMAIL_V7 = "qa.voter7@example.com"     # Dhaka-10, verified, unvoted (lifecycle voter)
EMAIL_MOD1 = "qa.moderator1@example.com"

CAND_CROSS_AREA = 32   # QA Candidate Green-10 (Dhaka-10): illegal for a Dhaka-1 voter
CAND_OWN_FALLBACK = 30  # QA Candidate Green-1 (Dhaka-1)

RESULTS = []


# ----------------------------------------------------------------------
# Minimal cookie-aware HTTP client (urllib only)
# ----------------------------------------------------------------------
class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        return None


class Http:
    def __init__(self, base=None):
        self.base = (base or BASE).rstrip("/")
        self.jar = http.cookiejar.CookieJar()
        self.opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.jar))

    def _fetch(self, opener, req):
        try:
            with opener.open(req, timeout=30) as resp:
                return resp.status, resp.geturl(), resp.read().decode("utf-8", "replace")
        except urllib.error.HTTPError as e:
            body = e.read().decode("utf-8", "replace")
            return e.code, e.headers.get("Location", ""), body

    def get(self, path):
        req = urllib.request.Request(self.base + "/" + path.lstrip("/"))
        return self._follow_chain(*self._fetch(self.opener, req))

    def _fetch(self, opener, req):
        try:
            with opener.open(req, timeout=30) as resp:
                return resp.status, resp.geturl(), resp.read().decode("utf-8", "replace")
        except urllib.error.HTTPError as e:
            return e.code, "", e.read().decode("utf-8", "replace")

    def _follow_chain(self, status, url, html):
        hops = 0
        while status in (301, 302, 303, 307) and hops < 5:
            req = urllib.request.Request(url)
            status, url, html = self._fetch(self.opener, req)
            hops += 1
        return status, url, html

    def post(self, path, data):
        body = urllib.parse.urlencode(data).encode()
        req = urllib.request.Request(self.base + "/" + path.lstrip("/"), data=body, method="POST")
        status, url, html = self._fetch(self.opener, req)
        return self._follow_chain(status, url, html)

    def get_nofollow(self, path):
        """GET without following redirects: returns (status, Location header, body)."""
        opener = urllib.request.build_opener(
            urllib.request.HTTPCookieProcessor(self.jar), NoRedirect())
        req = urllib.request.Request(self.base + "/" + path.lstrip("/"))
        try:
            with opener.open(req, timeout=30) as resp:
                return resp.status, "", resp.read().decode("utf-8", "replace")
        except urllib.error.HTTPError as e:
            return e.code, e.headers.get("Location", ""), e.read().decode("utf-8", "replace")


# ----------------------------------------------------------------------
# HTML helpers
# ----------------------------------------------------------------------
def flash_contains(html, text, kind=None):
    for m in re.finditer(
            r'<div class="alert alert-(success|danger|warning|info)"[^>]*>.*?<div>(.*?)</div>',
            html, re.S):
        ftype = m.group(1)
        msg = re.sub(r"\s+", " ", unescape(re.sub(r"<[^>]+>", " ", m.group(2)))).strip()
        if (kind is None or ftype == kind) and text.lower() in msg.lower():
            return msg
    return None


def csrf_token(html):
    m = re.search(r'name="csrf_token" value="([0-9a-f]{64})"', html)
    return m.group(1) if m else ""


def dev_otp(html):
    m = re.search(r'<div class="code[^"]*">\s*(\d{6})\s*</div>', html)
    return m.group(1) if m else ""


def ballot_candidates(html):
    return [int(v) for v in re.findall(r'name="candidate_id"\s+value="(\d+)"', html)]


def login(client, email, password):
    _, _, html = client.get("index.php")
    token = csrf_token(html)
    return client.post("index.php", {
        "action": "login_voter", "email": email, "password": password, "csrf_token": token,
    })


def admin_login(client):
    _, _, html = client.get("index.php?tab=admin")
    token = csrf_token(html)
    return client.post("index.php", {
        "action": "login_admin", "username": ADMIN_USER, "password": ADMIN_PASS, "csrf_token": token,
    })


def record(test_id, name, ok, detail=""):
    RESULTS.append((test_id, name, bool(ok), detail))
    print(("PASS" if ok else "FAIL"), "|", test_id, "|", name, "|", detail)


# ----------------------------------------------------------------------
# AI service helpers
# ----------------------------------------------------------------------
def ai_call(method, path, payload=None, token=AI_TOKEN):
    req = urllib.request.Request(
        AI_URL.rstrip("/") + path,
        data=json.dumps(payload).encode() if payload is not None else None,
        method=method)
    req.add_header("Content-Type", "application/json")
    if token:
        req.add_header("X-AI-Token", token)
    try:
        with urllib.request.urlopen(req, timeout=15) as r:
            return r.status, json.loads(r.read().decode())
    except urllib.error.HTTPError as e:
        return e.code, {}


def ai_tests():
    print("\n=== 4. AI MICROSERVICE INTEGRATION ===")
    try:
        st, data = ai_call("GET", "/health", token=None)
        record("AI1", "Flask /health reachable without token", st == 200 and data.get("status") == "ok", f"HTTP {st}")
    except Exception as e:
        record("AI1", "Flask /health", False, f"service unreachable: {e}")
        print("  -> start it with: python3 ai_service/app.py")
        return

    st, data = ai_call("POST", "/anomaly/score", {"items": [{
        "user_id": 1,
        "features": {"regs_same_ip_24h": 9, "regs_same_ip_area_24h": 5, "otp_requests": 7,
                     "otp_failures": 6, "failed_logins": 5, "login_count_24h": 8,
                     "distinct_ips": 4, "distinct_user_agents": 3, "minutes_reg_to_vote": 4.0},
    }]})
    ok = False
    detail = ""
    if st == 200 and data.get("results"):
        r0 = data["results"][0]
        score, level = float(r0.get("score", -1)), r0.get("level")
        ok = 0 <= score <= 100 and level in ("low", "medium", "high")
        detail = f"score={score} level={level}"
    else:
        detail = f"HTTP {st} body={data}"
    record("AI2", "Isolation Forest returns valid advisory risk score", ok, detail)

    st, data = ai_call("POST", "/anomaly/score", {"items": [{"user_id": 2, "features": {}}]}, token=None)
    record("AI3", "Anomaly endpoint rejects missing token", st == 401, f"HTTP {st}")

    st, data = ai_call("POST", "/triage", {
        "text": "Someone hacked my account, I never requested those codes, my password was stolen and I cannot sign in."})
    ok = st == 200 and data.get("label") == "account_compromise" and data.get("priority") in ("high", "urgent")
    record("AI4", "Triage: compromise wording -> account_compromise + high priority", ok,
           f"label={data.get('label')} priority={data.get('priority')}")

    st, data = ai_call("POST", "/triage", {
        "text": "I share a hostel wifi with my roommates and everyone signed in from the same router, my code just expired."})
    ok = st == 200 and data.get("label") == "shared_network"
    record("AI5", "Triage: shared-network appeal classified", ok,
           f"label={data.get('label')} priority={data.get('priority')}")

    st, data = ai_call("POST", "/triage", {"text": "hi"})
    ok = st == 200 and data.get("label") == "unclear"
    record("AI6", "Triage: too-short/unclear text handled", ok,
           f"label={data.get('label')}")


# ----------------------------------------------------------------------
# Test phases
# ----------------------------------------------------------------------
def phase_auth():
    print("\n=== 1. AUTHENTICATION, SESSION AND ROLE PROTECTION (AuthProxy) ===")
    anon = Http()
    st, loc, _ = anon.get_nofollow("voter/vote.php")
    record("A1", "Anonymous blocked from voter page", st in (301, 302, 303) and "index.php" in loc,
           f"HTTP {st} -> {loc}")

    bad = Http()
    st, _, html = login(bad, EMAIL_V1, "WrongPassword!")
    msg = flash_contains(html, "not correct")
    record("A2", "Wrong password rejected", msg is not None, msg or "no error flash")

    voter1 = Http()
    login(voter1, EMAIL_V1, QA_PASSWORD)
    st, _, html = voter1.get("voter/dashboard.php")
    record("A3", "Voter login reaches dashboard", st == 200 and ("Overview" in html or "QA Voter One" in html),
           f"HTTP {st}")

    st, loc, _ = voter1.get_nofollow("admin/dashboard.php")
    record("A4", "Voter blocked from admin area", st in (301, 302) and "voter/" in loc, f"HTTP {st} -> {loc}")

    st, loc, _ = voter1.get_nofollow("moderator/dashboard.php")
    record("A5", "Voter blocked from moderator area", st in (301, 302), f"HTTP {st} -> {loc}")

    mod = Http()
    login(mod, EMAIL_MOD1, QA_MOD_PASSWORD)
    st, _, html = mod.get("moderator/dashboard.php")
    record("A6", "Moderator reaches Review desk", st == 200 and "Review desk" in html, f"HTTP {st}")

    st, loc, _ = mod.get_nofollow("admin/dashboard.php")
    record("A7", "Moderator blocked from admin area", st in (301, 302), f"HTTP {st} -> {loc}")

    admin = Http()
    admin_login(admin)
    st, _, html = admin.get("admin/dashboard.php")
    record("A8", "Admin login reaches Election overview",
           st == 200 and "Election overview" in html,
           f"HTTP {st} (verify ADMIN_PASSWORD hash if this fails)")

    st, loc, _ = voter1.get_nofollow("admin/audit.php")
    record("A9", "Voter blocked from audit trail", st in (301, 302), f"HTTP {st}")
    return voter1, mod, admin


def phase_register_otp():
    print("\n=== 2. REGISTRATION AND EMAIL OTP ===")
    fresh_email = f"qa.register.{int(time.time())}@example.com"
    fresh = Http()
    _, _, idx = fresh.get("index.php?tab=register")
    token = csrf_token(idx)
    nid = f"88{int(time.time()) % 10**11:011d}"  # 13-digit unique NID
    _, _, html = fresh.post("index.php", {
        "action": "register", "full_name": "QA Registered Voter",
        "national_id": nid, "area_id": "1", "email": fresh_email,
        "password": QA_PASSWORD, "confirm_password": QA_PASSWORD, "csrf_token": token,
    })
    msg = flash_contains(html, "account is ready")
    record("R1", "Registration accepted", msg is not None, msg or "no flash")

    login(fresh, fresh_email, QA_PASSWORD)
    st, _, vh = fresh.get("voter/verify.php")
    record("R2", "Fresh voter lands on verify page", st == 200 and "Get a code" in vh, f"HTTP {st}")

    token = csrf_token(vh)
    _, _, vh = fresh.post("voter/verify.php", {"action": "send_otp", "csrf_token": token})
    code = dev_otp(vh)
    record("R3", "OTP requested (dev box shows 6-digit code)", bool(code), code or "no dev box")

    token = csrf_token(vh)
    _, _, vh = fresh.post("voter/verify.php", {"action": "verify_otp", "otp": "000000", "csrf_token": token})
    msg = flash_contains(vh, "not correct")
    record("R4", "Wrong OTP rejected", msg is not None, msg or "no error flash")

    st, _, vh = fresh.get("voter/verify.php")
    token = csrf_token(vh)
    _, _, vh = fresh.post("voter/verify.php", {"action": "verify_otp", "otp": code, "csrf_token": token})
    msg = flash_contains(vh, "verified")
    record("R5", "Valid OTP verifies email", msg is not None, msg or "no success flash")

    st, _, vh = fresh.get("voter/vote.php")   # csrf source once verified
    token = csrf_token(vh)
    _, _, vh2 = fresh.post("voter/verify.php", {"action": "verify_otp", "otp": code, "csrf_token": token})
    msg = flash_contains(vh2, "no active code") or flash_contains(vh2, "not correct")
    record("R6", "OTP single-use enforced", msg is not None, msg or "second use unexpectedly accepted")

    token = csrf_token(vh)
    st, _, vh = fresh.get("voter/vote.php")
    token = csrf_token(vh)
    _, _, vh2 = fresh.post("voter/verify.php", {"action": "verify_otp", "otp": "12345", "csrf_token": token})
    msg = flash_contains(vh2, "6 digits")
    record("R7", "Malformed OTP rejected", msg is not None, msg or "no validation flash")


def phase_voting():
    print("\n=== 3. CONSTITUENCY BOUNDARY AND ONE-PERSON-ONE-VOTE ===")
    voter1 = Http()
    login(voter1, EMAIL_V1, QA_PASSWORD)
    st, _, vhtml = voter1.get("voter/vote.php")
    own = ballot_candidates(vhtml)
    token = csrf_token(vhtml)
    record("V1", "Ballot lists own constituency candidates", len(own) > 0, f"candidate ids {own}")

    _, _, html = voter1.post("voter/vote.php", {"candidate_id": CAND_CROSS_AREA, "csrf_token": token})
    msg = flash_contains(html, "not standing in your constituency")
    record("V2", "Cross-constituency vote blocked", msg is not None, msg or "vote NOT blocked")

    _, _, html = voter1.post("voter/vote.php", {"candidate_id": own[0] if own else CAND_OWN_FALLBACK,
                                                "csrf_token": token})
    msg = flash_contains(html, "has been recorded")
    record("V3", "In-constituency vote accepted", msg is not None, msg or "no success flash")

    # Reuse the session's CSRF token: a voted-in voter sees no form, so a fresh
    # page fetch cannot harvest a new one (the token is constant per session).
    _, _, html = voter1.post("voter/vote.php", {"candidate_id": own[0] if own else CAND_OWN_FALLBACK,
                                                "csrf_token": token})
    msg = flash_contains(html, "already voted")
    record("V4", "Double vote blocked (UNIQUE + backend)", msg is not None, msg or "second vote NOT rejected")


def phase_ai():
    print("\n=== 4. AI MICROSERVICE INTEGRATION ===")
    try:
        st, data = ai_call("GET", "/health", token=None)
        record("AI1", "Flask /health reachable (no token needed)",
               st == 200 and data.get("status") == "ok", f"HTTP {st}")
    except Exception as e:
        record("AI1", "Flask /health", False, f"service unreachable: {e}")
        print("  -> start it with: python3 ai_service/app.py  (tests skipped)")
        return

    st, data = ai_call("POST", "/anomaly/score", {"items": [{
        "user_id": 1,
        "features": {"regs_same_ip_24h": 9, "regs_same_ip_area_24h": 5, "otp_requests": 7,
                     "otp_failures": 6, "failed_logins": 5, "login_count_24h": 8,
                     "distinct_ips": 4, "distinct_user_agents": 3, "minutes_reg_to_vote": 4.0},
    }]})
    ok = False
    detail = f"HTTP {st}"
    if st == 200 and data.get("results"):
        r0 = data["results"][0]
        score, level = float(r0.get("score", -1)), r0.get("level")
        ok = 0 <= score <= 100 and level in ("low", "medium", "high")
        detail = f"score={score} level={level}"
    record("AI2", "Isolation Forest returns valid advisory risk score", ok, detail)

    st, _ = ai_call("POST", "/anomaly/score", {"items": [{"user_id": 2, "features": {}}]}, token=None)
    record("AI3", "Anomaly endpoint rejects missing token", st == 401, f"HTTP {st}")

    st, data = ai_call("POST", "/triage", {
        "text": "Someone hacked my account, I never requested those codes, my password was stolen and I cannot sign in."})
    ok = st == 200 and data.get("label") == "account_compromise" and data.get("priority") in ("high", "urgent")
    record("AI4", "Triage: compromise wording -> account_compromise", ok,
           f"label={data.get('label')} priority={data.get('priority')}")

    st, data = ai_call("POST", "/triage", {
        "text": "I share a hostel wifi with my roommates and everyone logged in from the same router, my verification code just expired."})
    ok = st == 200 and data.get("label") == "shared_network"
    record("AI5", "Triage: shared-network appeal classified", ok,
           f"label={data.get('label')} priority={data.get('priority')}")


def phase_appeals(mod):
    print("\n=== 5. BAN APPEAL FLOW (moderator + AI suggestion) ===")
    banned = Http()
    login(banned, EMAIL_V6, QA_PASSWORD)
    st, _, html = banned.get("voter/unban.php")
    record("B1", "Banned voter sees appeal page", st == 200 and "banned" in html.lower(), f"HTTP {st}")

    st, _, html = mod.get("moderator/appeals.php")
    token = csrf_token(html)
    # The queue holds demo appeals too; target the seeded QA voter's request.
    rid = None
    for chunk in html.split("<article")[1:]:
        if "QA Voter Six" in chunk:
            m = re.search(r'name="request_id"\s+value="(\d+)"', chunk)
            if m:
                rid = m.group(1)
                break
    record("B2", "Pending appeal appears in moderator queue", rid is not None,
           f"request_id={rid if rid else '?'}")

    _, _, html = mod.post("moderator/appeals.php", {
        "action": "approve", "request_id": rid,
        "final_label": "shared_network", "note": "QA automated approval", "csrf_token": token,
    })
    msg = flash_contains(html, "unbanned")
    record("B3", "Moderator approval unbans the voter", msg is not None, msg or "no unban flash")

    st, _, html = banned.get("voter/unban.php")
    record("B4", "Voter account restored after approval", "good standing" in html.lower(), "unban page state")


def phase_audit(admin):
    print("\n=== 6. APPEND-ONLY AUDIT TRAIL ===")
    st, _, html = admin.get("admin/audit.php")
    token = csrf_token(html)
    _, _, html = admin.post("admin/audit.php", {"action": "verify", "csrf_token": token})
    record("C1", "Audit chain verifies intact", "Chain intact" in html,
           "Chain intact" if "Chain intact" in html else "chain verification failed")

    st, _, html = admin.get("admin/audit.php?export=1")
    record("C2", "Audit CSV export works", st == 200 and "entry_hash" in html, f"HTTP {st}")


def phase_lifecycle(admin, voter5):
    print("\n=== 7. ELECTION LIFECYCLE STATE MACHINE (ends at `published`) ===")
    # Voter must pre-fetch a CSRF token while voting is still open: a verified,
    # unvoted voter has no form to harvest one from once the election pauses.
    _, _, vhtml = voter5.get("voter/vote.php")
    token5 = csrf_token(vhtml)
    own5 = ballot_candidates(vhtml)

    _, _, html = admin.get("admin/dashboard.php")
    token = csrf_token(html)
    admin.post("admin/dashboard.php", {"election_action": "pause", "csrf_token": token})
    _, _, html = admin.get("admin/dashboard.php")
    record("S1", "Admin pauses election", "Paused" in html, "status badge")

    _, _, html = voter5.post("voter/vote.php", {"candidate_id": CAND_CROSS_AREA, "csrf_token": token5})
    msg = flash_contains(html, "not open right now")
    record("S2", "Vote rejected while paused", msg is not None, msg or "no rejection flash")

    _, _, html = admin.get("admin/dashboard.php")
    token = csrf_token(html)
    _, _, html = admin.post("admin/dashboard.php", {"election_action": "publish", "csrf_token": token})
    msg = flash_contains(html, "Close the election")
    record("S3", "Invalid transition paused->published blocked", msg is not None, msg or "no error flash")

    st, _, _ = voter5.get_nofollow("voter/results.php")
    record("S4", "Results hidden while paused", st in (301, 302, 303), f"HTTP {st}")

    _, _, html = admin.get("admin/dashboard.php")
    token = csrf_token(html)
    admin.post("admin/dashboard.php", {"election_action": "resume", "csrf_token": token})

    _, _, html = voter5.post("voter/vote.php", {"candidate_id": own5[0] if own5 else 35, "csrf_token": token5})
    msg = flash_contains(html, "has been recorded")
    record("S5", "Vote accepted after resume", msg is not None, msg or "no success flash")

    _, _, html = admin.get("admin/dashboard.php")
    token = csrf_token(html)
    admin.post("admin/dashboard.php", {"election_action": "close", "csrf_token": token})
    _, _, html = voter5.post("voter/vote.php", {"candidate_id": 30, "csrf_token": token5})
    msg = flash_contains(html, "not open right now")
    record("S6", "Vote rejected while closed", msg is not None, msg or "no rejection flash")

    st, _, _ = voter5.get_nofollow("voter/results.php")
    record("S7", "Results hidden while closed", st in (301, 302, 303), f"HTTP {st}")

    _, _, html = admin.get("admin/dashboard.php")
    token = csrf_token(html)
    admin.post("admin/dashboard.php", {"election_action": "publish", "csrf_token": token})

    st, _, html = voter5.get("voter/results.php")
    ok = st == 200 and "Official results" in html and "Chattogram-9" in html and "Tied" in html
    record("S8", "Published results visible; Chattogram-9 tie flagged", ok,
           f"HTTP {st}, 'Tied' present: {'Tied' in html}")

    st, _, html = admin.get("admin/tally.php")
    record("S9", "Admin seat aggregation view renders", st == 200 and "majority" in html.lower(), f"HTTP {st}")


def main():
    global BASE, AI_URL, AI_TOKEN
    ap = argparse.ArgumentParser(description="CSE327 voting system E2E test suite")
    ap.add_argument("--base", default=BASE, help="App base URL")
    ap.add_argument("--ai", default=AI_URL, help="AI service base URL")
    ap.add_argument("--token", default=AI_TOKEN, help="AI service token (X-AI-Token)")
    ap.add_argument("--skip-ai", action="store_true", help="Skip Flask microservice tests")
    ap.add_argument("--skip-lifecycle", action="store_true",
                    help="Skip state-machine tests (they end at `published`)")
    args = ap.parse_args()
    BASE = args.base.rstrip("/")
    AI_URL = args.ai.rstrip("/")
    AI_TOKEN = args.token

    print(f"Target app : {BASE}")
    print(f"Target AI  : {AI_URL}")

    voter1, mod, admin = phase_auth()
    phase_register_otp()
    phase_voting()
    if not args.skip_ai:
        phase_ai()
    phase_appeals(mod)
    phase_audit(admin)
    if not args.skip_lifecycle:
        voter7 = Http()
        login(voter7, EMAIL_V7, QA_PASSWORD)
        phase_lifecycle(admin, voter7)

    print("\n==================== SUMMARY ====================")
    failed = [r for r in RESULTS if not r[2]]
    print(f"TOTAL {len(RESULTS)}   PASS {len(RESULTS) - len(failed)}   FAIL {len(failed)}")
    for tid, name, ok, detail in failed:
        print(f"  FAILED {tid}: {name} -> {detail}")
    print("\nNote: lifecycle phase leaves the election `published`.")
    print("Reset with: re-import sql/cse327_voting.sql, then tests/seed_test_data.sql")
    sys.exit(1 if failed else 0)


if __name__ == "__main__":
    main()
