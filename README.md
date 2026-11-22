# 🗳️ Secure Online Voting System
## CSE327 Project

**Parliament Election of Bangladesh 2026**

---

## 📁 Project Structure

```
voting_system/
├── config/
│   ├── config.php          # App config (DB, admin credentials, constants)
│   └── bootstrap.php       # Loads all classes in correct order
├── classes/
│   ├── patterns/           # ★ DESIGN PATTERNS
│   │   ├── Database.php    # SINGLETON Pattern
│   │   ├── UserFactory.php # FACTORY Pattern
│   │   ├── AuthProxy.php   # PROXY Pattern
│   │   └── AuditDecorator.php # DECORATOR Pattern
│   ├── models/
│   │   ├── UserModel.php
│   │   ├── CandidateModel.php
│   │   ├── VoteModel.php
│   │   ├── OTPModel.php
│   │   └── UnbanModel.php
│   └── controllers/
│       ├── AuthController.php
│       ├── AdminController.php
│       ├── ModeratorController.php
│       ├── VoterController.php
│       └── MailController.php
├── views/shared/
│   ├── layout_top.php      # Sidebar + topbar HTML header
│   └── layout_bottom.php   # Closing HTML tags
├── admin/
│   ├── dashboard.php
│   ├── candidates.php
│   ├── tally.php
│   ├── voters.php
│   └── audit.php
├── moderator/
│   ├── dashboard.php
│   └── voters.php
├── voter/
│   ├── dashboard.php
│   ├── vote.php
│   ├── verify.php
│   ├── candidates.php
│   └── unban.php
├── assets/
│   ├── css/style.css
│   ├── js/app.js
│   └── images/candidates/  # Uploaded candidate photos
├── sql/
│   └── schema.sql          # Full DB schema + seed data
├── index.php               # Login / Register page
└── logout.php
```

---

## ⚙️ Setup Instructions (XAMPP)

### 1. Copy Project
Place the `voting_system` folder inside:
```
C:\xampp\htdocs\voting_system\
```

### 2. Import Database
1. Start **Apache** and **MySQL** in XAMPP Control Panel
2. Open **phpMyAdmin** `http://localhost/phpmyadmin`
3. Click **Import**, choose `sql/schema.sql`, then click **Go**

### 3. Configure (if needed)
Edit `config/config.php`:
```php
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');          // default XAMPP has no password
define('DB_NAME', 'voting_system');
define('APP_URL', 'http://localhost/voting_system');
```

### 4. Generate Admin Password Hash
The default admin credentials are:
- **Username:** `admin`
- **Password:** `Admin@123`

To change the password, open your browser and visit:
```
http://localhost/voting_system/generate_hash.php
```
Copy the output hash into `config/config.php` `ADMIN_PASSWORD`.

### 5. Access the App
```
http://localhost/voting_system/
```

---

## 🏗️ Design Patterns Used

### 1. SINGLETON — `classes/patterns/Database.php`
Ensures only **one** database connection exists throughout the entire request.
```php
$db = Database::getInstance(); // Always returns the same instance
$db->fetchOne("SELECT ...");
```

### 2. FACTORY — `classes/patterns/UserFactory.php`
Creates the correct **user object** (VoterUser / ModeratorUser / AdminUser) based on role.
```php
$user = UserFactory::create('moderator', $userData);
$user->getDashboardUrl(); // Returns moderator dashboard URL
$user->canManageVoters(); // Returns true
```

### 3. PROXY — `classes/patterns/AuthProxy.php`
Acts as a **gatekeeper** before actions execute. `AccessControl::require()` is called at the top of every protected page.
```php
AccessControl::require('admin'); // Redirects if not admin
AccessControl::checkTimeout();   // Enforces 8-hour session limit
```

### 4. DECORATOR — `classes/patterns/AuditDecorator.php`
**Wraps** any action with automatic audit logging without modifying the action itself.
```php
$action = new AuditDecorator(
    new ConcreteAction(fn() => $this->candidateModel->create(...)),
    'CANDIDATE_ADDED',
    "Admin added candidate: John Doe",
    'admin'
);
$action->execute(); // Runs the action AND writes to audit_logs
```

---

## 👥 User Roles & Default Credentials

| Role | How to Access | Default Credentials |
|------|--------------|---------------------|
| **Admin** | Login tab Admin | Username: `admin` / Password: `Admin@123` |
| **Voter** | Register Login | Self-registered |
| **Moderator** | Assigned by Admin | Same as voter login |

---

## 🔒 Security Features

| Feature | Implementation |
|---------|---------------|
| Password hashing | bcrypt cost factor 12 |
| Admin isolation | Hardcoded in config, never in DB |
| Email 2FA | Cryptographic random OTP, bcrypt-hashed, 10-min expiry |
| One vote per voter | `UNIQUE KEY unique_voter (user_id)` in DB |
| Vote anonymity | No voter↔candidate mapping in any query |
| Session timeout | 8-hour expiry, invalidated on logout |
| Audit logs | INSERT-only, no UPDATE/DELETE ever |
| Access control | Proxy pattern checks every protected page |

---

## 📧 Email / OTP in XAMPP (Local Dev)

Since XAMPP doesn't have a real mail server, the system stores the OTP in `$_SESSION['dev_otp']` as a fallback. The OTP will be shown on the verification page in a highlighted dev-mode box.

For production, configure SMTP in `config/config.php` and update `MailController.php` to use PHPMailer.

---

## 👨‍💻 Team NextGen

| Name | Student ID |
|------|-----------|
| Minhajul Hoque | 2232460042 |
| Md. Yeasin Arafat | 2131140642 |
| Jubaer Islam Rifat | 2111994642 |

