# Manual Smoke-Test Protocol — CSE 327 Voting System (Live Demo Script)

Human-executable checklist for a presentation or grading demo. Total time: ~25 minutes.
Fixtures referenced (QA Voter One … Six) come from `tests/seed_test_data.sql`; the demo
accounts come from the base `sql/cse327_voting.sql` import.

**Setup before the demo:** XAMPP Apache + MySQL running → import `sql/cse327_voting.sql`
→ import `tests/seed_test_data.sql` → start AI service (`start_ai_service.bat/sh`).
Open `http://localhost/cse327_voting/`. Election status badge must read **Voting open**.

> **⚠️ Known defect (QA finding #1):** the shipped `ADMIN_PASSWORD` hash in
> `config/config.php` does **not** verify the documented `Admin@123`. Before the demo,
> regenerate the hash (`generate_hash.php`) and set it in `config/config.local.php`,
> or admin login (and therefore Steps 5.x) will fail. All voter/moderator/AI flows are
> unaffected. See `tests/BOUNDARY_DIAGNOSTIC_TABLE.md` § 6.

---

## Step 1 — Registration, email OTP (PHPMailer/log driver)

| # | Action | Expected result |
|---|---|---|
| 1.1 | Open the portal → **Register** tab. Register *Demo Person* with a fresh email, National ID `1012345678901`, constituency **Dhaka-1**, password `Demo@1234`. | Green flash: "Your account is ready. Sign in to verify your email and vote." |
| 1.2 | Sign in as the new voter. | You land on **Verify your email** (voter cannot vote before verification). |
| 1.3 | Click **Email me a code**. | Dev box shows a 6-digit code (log mail driver); with Gmail SMTP the code arrives by email instead. Countdown (30 s) appears on resend. |
| 1.4 | Enter the code **wrong** once (e.g. `000000`). | Red flash: "That code is not correct. 4 attempts left." |
| 1.5 | Enter the **correct** code. | Green flash "Your email is verified. You can now vote." and dashboard shows verified badge. |
| 1.6 | (Optional, phpMyAdmin) `SELECT otp_hash, attempts, used FROM otp_tokens ORDER BY token_id DESC LIMIT 1;` | `otp_hash` starts with `$2y$` (bcrypt), `used=1`, `expires_at` ≈ 10 min after `created_at`. |
| 1.7 | (phpMyAdmin) Wait > 10 min or set `expires_at` in the past, then try the code again. | "That code has expired." — proves the 10-minute expiry. |

## Step 2 — Cast a vote and observe "voted" state

| 2.1 | As the new voter open **Cast your vote**. | Only candidates of the voter's constituency (Dhaka-1) are listed. |
| 2.2 | Pick one candidate → confirm the modal → submit. | Green flash "Your vote has been recorded." + receipt code `BD26-XXXX-XXXX`. |
| 2.3 | Reload the ballot page. | Shows "Your vote is recorded" card with receipt — no second ballot. |
| 2.4 | (phpMyAdmin) `SELECT user_id, area_id, receipt_code FROM votes;` | Voter appears exactly once. |
| 2.5 | (phpMyAdmin) `SELECT ballot_uid, candidate_id FROM ballots ORDER BY ballot_uid;` | No user id, no timestamp; random 32-hex keys — row order reveals nothing. |
| 2.6 | Try POSTing a second vote (browser dev tools / re-POST). | Friendly error "You have already voted." — the DB `UNIQUE unique_voter` is the last line of defence. |

## Step 3 — Voter anonymity in the database

| 3.1 | `SELECT u.user_id, u.full_name FROM users u WHERE u.email='…';` (identity row) and separately `SELECT b.ballot_uid, b.candidate_id FROM ballots b;` (choice rows). | Both exist **separately**; no query/foreign key links them. |
| 3.2 | Try to join: `SELECT * FROM votes v JOIN ballots b ON v.user_id = b.candidate_id;` | Returns nonsense by construction — the schema offers **no column pair** to join identity↔choice (votes has no candidate, ballots has no user/time). |
| 3.3 | Check the receipt email (`storage/mail.log`). | Says the ballot was recorded + receipt code; **never names the candidate**. |

## Step 4 — Ban → appeal → moderator triage (AI Feature 2)

| 4.1 | Moderator signs in (`qa.moderator1@example.com` / `QaMod@2026`). | Sidebar shows "Moderator portal". |
| 4.2 | Moderator bans an account from **Review desk** or **Voters** page (e.g. `qa.voter3` if not yet voted). | Audit entry `VOTER_BANNED` appears; voter is logged out on next request. |
| 4.3 | Banned voter signs in. | Redirected straight to **Appeal a ban**; cannot open vote/results pages. |
| 4.4 | Voter writes an appeal (≥ 30 chars) mentioning e.g. "shared hostel wifi". | "A moderator will look at your appeal." |
| 4.5 | Moderator opens **Appeals**. | Appeal listed with AI-suggested reason (`shared_network`), priority, extractive summary, keywords. |
| 4.6 | Moderator approves with a note. | Voter unbanned; audit records `UNBAN_APPROVED` including the AI suggestion vs recorded label. |
| 4.7 | (Admin → AI operations) Press **Retrain triage model**. | "Triage model retrained with N labelled appeals." |

## Step 5 — Close election, publish results, verify seats & ties

| 5.1 | Admin → **Election overview** → Pause. | Badge "Paused"; a voter's ballot page shows "Voting is paused". |
| 5.2 | Admin → Resume → Close. | Badge "Voting closed"; a voter cannot vote; `voter/results.php` still redirects away. |
| 5.3 | Voter tries **Results** while closed. | Redirected to dashboard with warning — results still hidden. |
| 5.4 | Admin → **Publish results**. | Badge "Results published". |
| 5.5 | Voter opens **Results**. | Page loads: per-constituency winners, party seat table, majority line, turnout. |
| 5.6 | Check **Chattogram-9** row (QA seed). | Shows **Tied** (2–2) — tie flagged, not silently resolved. |
| 5.7 | Check national standings (Admin → Tally). | Parties sorted by **seats first, then total votes**; majority line = half of contested seats + 1. |
| 5.8 | Admin → **Audit trail** → "Verify integrity". | "Chain intact. All N entries match their hashes." |
| 5.9 | (phpMyAdmin) Try `UPDATE audit_logs SET description='x' WHERE log_id=2;` | Error: *audit_logs is append-only* (trigger). Same for `ballots`. |

---

**Reset between demos:** re-import `sql/cse327_voting.sql` (resets everything), then
`tests/seed_test_data.sql`. Remember `published` is a terminal state — the lifecycle demo
ends there by design.
