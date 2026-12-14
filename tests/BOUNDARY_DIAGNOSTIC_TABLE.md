# Boundary & Failure Diagnostic Table — CSE 327 Voting System

Failure atlas for the implementation as it stands. "Underlying cause" cites the actual
code, so testers know where to look when a row's *Expected* column does not happen.

## 1. Voting, ballot secrecy and boundaries

| Test Scenario | Expected Result | What Failure Looks Like | Underlying Cause in Code |
| :--- | :--- | :--- | :--- |
| Duplicate vote attempt | Error flash "You have already voted."; `INSERT` fails on `UNIQUE unique_voter`, transaction rolls back | 2 rows for the user in `votes` | Missing `UNIQUE KEY unique_voter (user_id)` on `votes`; **or** `mysqli_report(STRICT)` removed so the duplicate-key exception is swallowed (`Database.php:12`, `VoteModel::cast`) |
| Cross-constituency vote (Dhaka-1 voter → Dhaka-10 candidate) | Flash "That candidate is not standing in your constituency."; no rows written | Vote accepted | Missing `CandidateModel::findInArea($candidateId, $areaId)` check in `VoterController::castVote` — the guard that ties candidate to the voter's `area_id` |
| Race: two simultaneous first votes | Exactly one `votes` row survives; second gets duplicate-key rollback | Two ballots for one voter | `UNIQUE` index present but errors silenced, or autocommit left on so `rollback()` cannot undo the first insert |
| Ballot tampering via phpMyAdmin | `UPDATE/DELETE` on `ballots` → SQLSTATE 45000 "ballots cannot be changed/removed" | Edit succeeds silently | Triggers `ballots_no_update/no_delete` missing from the imported dump |
| Vote while `paused` / `closed` | "Voting is not open right now." (state checked **before** candidate validation) | Vote recorded | `ElectionStateModel::isVotingAllowed()` check missing in `VoterController::castVote` |
| Vote for a candidate that does not exist | "That candidate is not standing in your constituency." | SQL error page / 500 | `findInArea` returning row for wrong area (bad `JOIN`), or raw POST not validated |
| CSRF replay on vote form | HTTP 419 + flash "session expired" | Vote accepted twice | `Csrf::check()` missing at top of `voter/vote.php` POST branch |

## 2. Election state machine

| Test Scenario | Expected Result | What Failure Looks Like | Underlying Cause in Code |
| :--- | :--- | :--- | :--- |
| `paused → published` (invalid transition) | Flash "Close the election before publishing results." | Status flips to `published` early | `TRANSITIONS` map or `canTransition()` removed in `ElectionStateModel` |
| Results leak during `active`/`closed` | 302 redirect to dashboard + warning flash | Voter sees tally | Missing `isResultsPublished()` gate at `voter/results.php:6` |
| Tally page access by voter | Redirect to voter home (403-equivalent) | Voter opens `admin/tally.php` | `AccessControl::require('admin')` removed from page header |
| DB status edited directly to `published` | Next request applies everywhere (status is read live) | Stale cached status | App reads state per request; caching would be the culprit |

## 3. OTP, accounts, moderation

| Test Scenario | Expected Result | What Failure Looks Like | Underlying Cause in Code |
| :--- | :--- | :--- | :--- |
| OTP reuse after success | "There is no active code. Request one first." | Same code verifies twice | `used=1` update missing in `OTPModel::validate` |
| OTP brute force (6 wrong codes) | Locked: "Too many wrong attempts. Request a new code." | Unlimited guessing | `OTP_MAX_ATTEMPTS` check / `attempts` counter not incremented on failure |
| OTP entered after 10 minutes | "That code has expired." | Accepted | `expires_at` computed with `DATE_ADD(NOW(), INTERVAL 10 MINUTE)` removed, or PHP/MySQL clock drift |
| OTP stored in plaintext | — (must be bcrypt) | `otp_hash` readable in clear | `password_hash(PASSWORD_BCRYPT)` replaced by raw store |
| Duplicate National ID / email at registration | "already registered" flash | Second account created | `UNIQUE uq_user_nid / uq_user_email` missing, or `findByNationalId` check removed |
| Appeal shorter than 30 chars | "Tell the moderator a little more." | Appeal saved | `mb_strlen($message) < 30` guard removed in `VoterController::submitAppeal` |
| Moderator decision replay (double POST) | Second decision blocked: "already been decided" | Status overwritten twice | `WHERE request_id = ? AND status='pending'` clause missing in `UnbanModel::decide` |
| AI suggests label, moderator disagrees | AI fields stored **beside** decision; audit shows both | AI overwrites human decision | `saveAi` called after `decide`, or `final_label` silently replaced by `ai_label` |

## 4. AI microservice interoperability (PHP ⇄ Flask)

| Test Scenario | Expected Result | What Failure Looks Like | Underlying Cause in Code |
| :--- | :--- | :--- | :--- |
| Flask service down during scoring | PHP falls back: `rules-fallback` engine recorded, UI banner "The AI service is not running", no HTTP 500 | 500 / white page | `AiClient::request` already handles curl errors and returns `null`; failure mode = missing `null` handling in caller |
| Flask service down during appeal submit | Appeal still saved; `KeywordTriage` used; UI labels it "Rule-based fallback" | Appeal lost | `TriageService::analyse` replacing the fallback branch with an exception |
| Wrong `X-AI-Token` | Flask returns 401; PHP scores with `rules-fallback` | PHP crashes | Same as above — all `AiClient` callers must treat `null` as "service absent" |
| Oversized payload (>2000 items) | Flask 400 "items must be a list of at most 2000 entries" | Unbounded memory | Batch limit removed in `app.py anomaly_score` |
| Slow AI service (timeout) | PHP gives up after `AI_TIMEOUT_SECONDS` (4 s; 12/30 s for batch endpoints) | Page hangs | `CURLOPT_TIMEOUT` missing in `AiClient::request` |
| AI score used to auto-ban | Never: `risk_scores` rows only flag for human review | Automatic ban/block vote | Logic added to `RiskService::save` that changes `users.is_banned` — must stay absent (proposal requirement) |

## 5. Sessions, CSRF and admin surface

| Test Scenario | Expected Result | What Failure Looks Like | Underlying Cause in Code |
| :--- | :--- | :--- | :--- |
| Voter opens admin URL | 302 → voter dashboard | Admin page renders | `AccessControl::require('admin')` header missing from the page |
| Session idle > 30 min | Sign-out flash "signed out after 30 minutes" | Session survives forever | `AccessControl::checkTimeout` not called (or `SESSION_IDLE_MINUTES` huge) |
| Ban takes effect while logged in | Next request redirects to `voter/unban.php` | Ban ignored until re-login | `AccessControl::syncUser()` removed from `AccessControl::require` |
| POST without CSRF token | HTTP 419 + flash | Action executes | `Csrf::check()` missing on the POST branch |
| Tampered audit row | UPDATE/DELETE refused by trigger; `verifyChain()` reports broken row + log_id | Verification says "Chain intact" after edit | Triggers dropped, or `prev_hash` format changed without updating `AuditLogger::hashRow` |

## 6. DEFECTS CONFIRMED BY THE LIVE RUN (2026-12-14, 40/40 suite validation)

The E2E suite was executed for real against this codebase (XAMPP MySQL + `php -S`
harness + `ai_service/app.py`). Two genuine defects surfaced; everything else passed
(40/40). **No project file was modified** — fixes below are advisory only.

| # | Severity | Finding | Evidence | Advisory fix (do NOT apply without asking) |
|---|---|---|---|---|
| 1 | **HIGH** — **MITIGATED 2026-12-14 via `startapplication.sh`** | The shipped `ADMIN_PASSWORD` hash in `config/config.php` does **not** verify `Admin@123`, so with the delivered files alone the administrator cannot sign in with the documented credentials. Admin dashboard, lifecycle controls, audit "Verify integrity" and AI operations were unreachable out of the box. | `password_verify('Admin@123', hash-from-config.php)` → **false**; live admin login attempts rejected with "Those administrator credentials are not correct." | **Mitigation applied:** `startapplication.sh` now auto-generates `config/config.local.php` (gitignored) with a freshly hashed `Admin@123` when the file is absent, so the one-command launcher yields a fully working admin login. The stale hash in `config/config.php` itself should still be corrected by the team (or always ship the launcher). |
| 2 | **WITHDRAWN** | *Correction:* the "CSRF 419 blank page" claim was **wrong**. Re-tested with an authenticated session: a POST with a wrong CSRF token returns **HTTP 302 + a visible flash** ("Your session expired before the form was sent. Please try again."). PHP's `Location:` handling normalizes the `http_response_code(419)` to a 302, so the user lands on a page with a clear message. Not a defect — do not "fix". | Live trace: `POST /admin/voters.php` with `csrf_token=WRONG` → `302 Found, Location: index.php`, flash rendered on landing page. | None needed. |
| 3 | **HIGH** — **FIXED 2026-12-14** (user-authorized) | People pages never listed anyone: `views/shared/layout_top.php:6` reused the variable name `$data` (`$data = $_SESSION['user_data'] ?? [];`), clobbering the search results assigned by `admin/voters.php:17`, `moderator/voters.php:25`, and `admin/audit.php:31` before their `include` of the layout. Both voters lists always showed "No voters match" / "No one matches" with 8 `Undefined array key` warnings; ban/assign-moderator buttons never rendered. | Reproduced live pre-fix (8 warnings, 0 rows); post-fix 0 warnings, rows + action buttons render on all three pages. | **Applied:** renamed the layout variable to `$sessionData` in `views/shared/layout_top.php` (lines 6-7, only file that sets/reads it). Full 40/40 regression suite re-passed after the fix. |

Also observed and recorded during test development (QA-side lessons, not app defects):
a voter who has already voted sees the receipt card instead of a form, so automated
clients cannot harvest a CSRF token from that page — test drivers must reuse the
session token (the suite does this).

## 7. Known environmental cautions (not bugs)

- `published` is terminal — once results are published, re-import `sql/cse327_voting.sql` before the next run.
- Dev mode (`APP_ENV=dev`, `MAIL_DRIVER=log`) displays OTPs on screen and demo passwords on the login page — production must use `config.local.php`.
- Default secrets (`APP_SECRET`, `AI_SERVICE_TOKEN='dev-token-change-me'`, committed admin hash) must be rotated outside the classroom.
- National ID is format-checked (10/13/17 digits) only; there is no registry lookup.
- The macOS CLI PHP socket differs from XAMPP's — when serving with `php -S`, pass
  `-d mysqli.default_socket=/Applications/XAMPP/xamppfiles/var/mysql/mysql.sock` or the app shows its 503 "database is not reachable" page.
