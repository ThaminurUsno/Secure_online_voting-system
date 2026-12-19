# Secure Online Voting System - Parliament Election of Bangladesh 2026

CSE 327 Software Engineering, Fall 2026, Section 8

A role-based, constituency-based online election built in PHP (MVC), MySQL and a small Python AI service.

## Quick start (XAMPP)

Requirements: XAMPP with **PHP 8.1 or newer**, Python 3.9+ (only for the AI service).

1. Copy this folder to `C:\xampp\htdocs\cse327_voting`. Start **Apache** and **MySQL**.
2. Open phpMyAdmin, choose **Import**, select `sql/cse327_voting.sql`, click Go.
   This creates the `cse327_voting` database with the schema, 45 constituencies, 6 parties and demo data.
   Importing again resets everything.
3. Open `http://localhost/cse327_voting/` (the URL is detected automatically, so a different port also works).
4. Optional but recommended, start the AI service (see below).

### Demo accounts

| Role | Sign in | Password |
|---|---|---|
| Administrator | `admin` (Admin tab) | `Admin@123` |
| Moderator | `moderator@example.com` | `Demo@1234` |
| Voter | any email in the `users` table, e.g. one of the Dhaka-3 accounts | `Demo@1234` |

Demo voters all use `@example.com` addresses so nothing real is ever emailed.
To register a new voter and watch the whole flow, use the Register tab. In dev mode the verification code is shown on the
verify page, because mail defaults to the log driver (`storage/mail.log`).

## Sending real email (Gmail)

Copy `config/config.local.php.example` to `config/config.local.php` and uncomment the mail lines with a Gmail **app password**.
Secrets live only in that file. It is loaded before `config.php` and is listed in `.gitignore`.

## Google sign-in (Firebase)

Voters can sign in or register with Google. The browser gets a Firebase ID token, and PHP checks its signature and claims
before trusting it (`FirebaseTokenVerifier`). New Google users still enter their National ID and constituency. A Google
sign-in counts as email verification. The buttons appear once the `FIREBASE_*` values are set in `config.local.php`.
For the full setup, see [docs/FIREBASE_GOOGLE_SIGNIN.md](docs/FIREBASE_GOOGLE_SIGNIN.md).

An alternate server-side OAuth flow is also available. Configure `GOOGLE_CLIENT_ID` and `GOOGLE_CLIENT_SECRET` in
`config/config.local.php`; see [docs/GOOGLE_OAUTH_SIGNIN.md](docs/GOOGLE_OAUTH_SIGNIN.md). The OAuth and Firebase flows can
both be enabled.

## AI service

Two advisory models run in a small Flask service on `127.0.0.1:5001`. PHP calls it over REST.

- Windows: double-click `start_ai_service.bat`
- macOS / Linux: `./start_ai_service.sh`

The first run creates a virtual environment and installs `flask`, `scikit-learn` and `numpy`.
If you change the token in `config.local.php` (`AI_SERVICE_TOKEN`), start the service with the same value in `AI_TOKEN`.
If the service is not running, the application keeps working: scoring and triage fall back to simple rules, and every screen
says so ("Rule-based fallback").

| Feature | Model | Input | Output |
|---|---|---|---|
| Fraud and anomaly detection | Isolation Forest (scikit-learn) | Counts and timings only: registrations per network address and constituency, wrong OTPs, failed sign-ins, devices used, minutes from registering to voting | Risk score 0-100, level, plain-language reasons |
| Ban-appeal triage | TF-IDF + logistic regression | Appeal text | Likely reason, review priority, extractive summary, key words |

Both are advisory. They cannot ban anyone, block a vote or read a ballot. Moderators decide, and the AI suggestion is stored
beside the decision. The moderator's recorded reason is what the triage model retrains on (Admin > AI operations).
Run `python ai_service/test_service.py` for a self-check.

Honest limits: the triage model starts from a small hand-written seed set (about 70% on unseen seed sentences) and the anomaly
baseline starts from a synthetic model of ordinary behaviour. Both improve as real decisions and real activity accumulate.

## What was built, against the proposal

| Proposal feature | Where |
|---|---|
| Anonymous yet verifiable one-person-one-vote | `votes` (who voted, UNIQUE user) and `ballots` (what was chosen, no user, no time, random key) are separate tables written in one transaction. Voters get a receipt code. |
| Constituency-based voting and seat results | `ResultModel`: per-constituency winners, party seats, majority line, ties broken by votes, tied seats flagged |
| Election lifecycle state machine | `ElectionStateModel`: active, paused, closed, published, only valid moves |
| Tamper-resistant audit trail | `AuditLogger`: SHA-256 hash chain plus database triggers that refuse UPDATE and DELETE. Admin > Audit trail has "Verify integrity" and CSV export |
| Email OTP, ban and appeal workflow | bcrypt-hashed single-use OTP, 10 minute expiry, 5 attempts, resend cooldown; appeals with moderator review |
| Pluggable architecture | six GoF patterns, see below |
| AI anomaly detection | `RiskService`, `ai_service/anomaly.py`, moderator Review desk |
| AI appeal triage | `TriageService`, `ai_service/triage.py`, moderator Appeals page |

### Design patterns

| Pattern | Class | Use |
|---|---|---|
| Singleton | `Database` | one connection per request |
| Factory | `UserFactory` | builds Voter / Moderator / Admin objects; each supplies its own sidebar |
| Proxy | `AuthProxy`, `AccessControl` | role, session timeout and ban checks in front of every page |
| Decorator | `AuditDecorator` | wraps actions so they are logged only when they really happened |
| Observer | `VoteEventManager` + observers | receipt email and activity event after a vote, without touching voting code |
| Adapter | `NotificationAdapter` | PHPMailer or log-only behind one interface |

## Fixes made to the earlier code

- The original `AdminController` contained a stray character that caused a PHP parse error.
- `castVote` treated a list of candidates as one candidate and never checked the candidate belonged to the voter's constituency.
- The vote was logged twice (decorator and observer), and the audit log and confirmation email named the candidate the voter chose,
  which defeated ballot secrecy. Receipts now carry no choice.
- The old `votes` table held both voter and candidate, so the two could be joined. They are now separate.
- Database errors were silent, so the duplicate-vote guard could never fire. Strict error mode is on and the vote is transactional.
- Several queries used columns that did not exist (`party_name`, `party_color` on `candidates`).
- Hard-coded `localhost:8080` URLs, a committed Gmail password, and no CSRF protection.

## Security notes

- **Rotate the Gmail app password** that was inside the original `config.php`. Treat it as exposed.
- CSRF token on every POST, session id regenerated on sign-in, HttpOnly + SameSite cookies, security headers, prepared statements, output escaping.
- Idle session timeout (30 minutes, `SESSION_IDLE_MINUTES`). Ban, verification and role changes apply on the very next request.
- Sign-in throttling per account and per network address. IPs and browsers are stored only as keyed hashes.
- National ID format is checked (10, 13 or 17 digits) but not verified against a real registry. That would need an external service.
- Delete `generate_hash.php` after you use it. Set `APP_ENV` to `prod` outside development.

## Folder map

```
config/       settings, helpers, bootstrap
classes/      patterns/  models/  services/ (AI client, risk, triage)  controllers/
admin/ moderator/ voter/   pages by role
views/shared/ layout
assets/       css/style.css  js/app.js
ai_service/   Flask app, Isolation Forest, triage model, seed data, self-test
sql/          schema + demo data
storage/      mail.log (development mail)
```
