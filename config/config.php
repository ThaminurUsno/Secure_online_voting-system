<?php
// config/config.php - application configuration.
//
// Do NOT put real passwords in this file. Copy config/config.local.php.example to
// config/config.local.php and put your Gmail app password and other secrets there.
// config.local.php is read first, so anything defined there wins.

if (is_file(__DIR__ . '/config.local.php')) {
    require_once __DIR__ . '/config.local.php';
}

function cfg_default(string $name, $value): void {
    if (!defined($name)) {
        define($name, $value);
    }
}

date_default_timezone_set('Asia/Dhaka');

// ---- Environment ------------------------------------------------------------
// 'dev'  : one-time codes are also shown on the verify page when mail is in log mode.
// 'prod' : never reveals codes on screen.
cfg_default('APP_ENV', 'dev');

// ---- Database ---------------------------------------------------------------
cfg_default('DB_HOST', 'localhost');
cfg_default('DB_USER', 'root');
cfg_default('DB_PASS', '');
cfg_default('DB_NAME', 'cse327_voting');

// ---- Administrator (never stored in the database) -----------------------------
// Default password is Admin@123. Change it with generate_hash.php.
cfg_default('ADMIN_USERNAME', 'admin');
cfg_default('ADMIN_PASSWORD', '$2y$12$cNJRKYIMLucikeKm..ZsweW95mTHvvTOzd0OeDjD5Mc6txVNENc7S');

// ---- Sessions ---------------------------------------------------------------
cfg_default('SESSION_IDLE_MINUTES', 30);          // sign out after this much inactivity
cfg_default('SESSION_LIFETIME', SESSION_IDLE_MINUTES * 60);

// ---- Election ---------------------------------------------------------------
cfg_default('ELECTION_NAME', 'Parliament Election of Bangladesh 2026');
cfg_default('ELECTION_SHORT', 'Election 2026');

// ---- Mail -------------------------------------------------------------------
// MAIL_DRIVER: 'smtp' sends real mail through Gmail, 'log' writes mail to storage/mail.log
cfg_default('MAIL_DRIVER', 'log');
cfg_default('MAIL_HOST', 'smtp.gmail.com');
cfg_default('MAIL_PORT', 587);
cfg_default('MAIL_USERNAME', '');
cfg_default('MAIL_PASSWORD', '');
cfg_default('MAIL_FROM', 'no-reply@example.com');
cfg_default('MAIL_FROM_NAME', 'Election Commission - Online Voting');

// ---- Google OAuth sign-in ---------------------------------------------------
cfg_default('GOOGLE_CLIENT_ID', '');
cfg_default('GOOGLE_CLIENT_SECRET', '');
// Must exactly match a redirect URI registered in Google Cloud; empty uses APP_URL/google_callback.php.
cfg_default('GOOGLE_REDIRECT_URI', '');

// ---- Verification and moderation rules ---------------------------------------
cfg_default('OTP_VALIDITY_MINUTES', 10);
cfg_default('OTP_MAX_ATTEMPTS', 5);
cfg_default('OTP_RESEND_SECONDS', 30);
cfg_default('BAN_WINDOW_HOURS', 12);
cfg_default('LOGIN_MAX_FAILURES', 6);              // per account, per 15 minutes

// ---- AI service ---------------------------------------------------------------
cfg_default('AI_SERVICE_URL', 'http://127.0.0.1:5001');
cfg_default('AI_SERVICE_TOKEN', 'dev-token-change-me');   // must equal AI_TOKEN when starting the service
cfg_default('AI_TIMEOUT_SECONDS', 4);

// ---- Google sign-in through Firebase -------------------------------------------
// Fill these in config.local.php from Firebase console > Project settings > Your apps > Web app.
// While FIREBASE_PROJECT_ID is empty the "Continue with Google" buttons are hidden.
cfg_default('FIREBASE_API_KEY', '');
cfg_default('FIREBASE_AUTH_DOMAIN', '');        // usually <project-id>.firebaseapp.com
cfg_default('FIREBASE_PROJECT_ID', '');
cfg_default('FIREBASE_APP_ID', '');
// Optional: path to a CA bundle if PHP cannot verify HTTPS certificates (common on XAMPP for Windows),
// e.g. 'C:/xampp/apache/bin/curl-ca-bundle.crt'
cfg_default('FIREBASE_CA_FILE', '');
cfg_default('GOOGLE_LOGIN_ENABLED', FIREBASE_PROJECT_ID !== '' && FIREBASE_API_KEY !== ''
    && FIREBASE_AUTH_DOMAIN !== '' && FIREBASE_APP_ID !== '');

// ---- Secrets ------------------------------------------------------------------
// Used to hash IP addresses and browsers before they are stored. Change it in config.local.php.
cfg_default('APP_SECRET', 'change-this-secret-in-config.local.php');

// ---- URL ----------------------------------------------------------------------
// Worked out from where the folder sits under the web root, so it works at
// http://localhost/cse327_voting and http://localhost:8080/cse327_voting alike.
if (!defined('APP_URL')) {
    $root = str_replace('\\', '/', (string)realpath(__DIR__ . '/..'));
    $doc  = str_replace('\\', '/', (string)realpath($_SERVER['DOCUMENT_ROOT'] ?? ''));
    $base = ($doc !== '' && strpos($root, $doc) === 0) ? substr($root, strlen($doc)) : '/cse327_voting';
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    $host  = $_SERVER['HTTP_HOST'] ?? 'localhost';
    define('APP_URL', ($https ? 'https' : 'http') . '://' . $host . rtrim($base, '/'));
}

// ---- Session ------------------------------------------------------------------
if (session_status() === PHP_SESSION_NONE) {
    session_name('bdvote_session');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    ]);
    session_start();
}
