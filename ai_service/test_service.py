"""Quick self-check:  python test_service.py"""
import app as svc

c = svc.app.test_client()
H = {"X-AI-Token": svc.TOKEN}

assert c.get("/health").status_code == 200
assert c.post("/triage", json={"text": "x"}).status_code == 401

normal = {"regs_same_ip_24h": 1, "regs_same_ip_area_24h": 1, "otp_requests": 1, "otp_failures": 0,
          "failed_logins": 0, "login_count_24h": 2, "distinct_ips": 1, "distinct_user_agents": 1,
          "minutes_reg_to_vote": 75}
bot = {"regs_same_ip_24h": 14, "regs_same_ip_area_24h": 12, "otp_requests": 6, "otp_failures": 7,
       "failed_logins": 5, "login_count_24h": 9, "distinct_ips": 4, "distinct_user_agents": 3,
       "minutes_reg_to_vote": 1.5}
family = {"regs_same_ip_24h": 3, "regs_same_ip_area_24h": 2, "otp_requests": 2, "otp_failures": 1,
          "failed_logins": 0, "login_count_24h": 2, "distinct_ips": 1, "distinct_user_agents": 1,
          "minutes_reg_to_vote": None}
r = c.post("/anomaly/score", headers=H, json={"items": [
    {"user_id": 1, "features": normal}, {"user_id": 2, "features": bot}, {"user_id": 3, "features": family}]}).get_json()
for x in r["results"]:
    print(x["user_id"], x["score"], x["level"], x["reasons"])
assert r["results"][0]["level"] == "low"
assert r["results"][1]["level"] == "high"
assert r["results"][1]["score"] > r["results"][2]["score"] >= 0

tests = [
    ("I typed the code wrong three times and then it expired.", "mistaken_otp"),
    ("We all live in one flat and share the same wifi so several of us registered from it.", "shared_network"),
    ("I never asked for that code. I think my email was hacked and someone is using my account.", "account_compromise"),
    ("I made a handful of accounts to see if I could get away with voting more than once.", "suspicious_intent"),
    ("Please unban me", "unclear"),
]
ok = 0
for text, want in tests:
    t = c.post("/triage", headers=H, json={"text": text}).get_json()
    print(f"{want:20s} -> {t['label']:20s} conf={t['confidence']} prio={t['priority']} kw={t['keywords']}")
    ok += t["label"] == want
print("triage checks:", ok, "/", len(tests))
print(c.get("/info", headers=H).get_json()["triage"]["metrics"])
assert ok >= 4
print("OK")
