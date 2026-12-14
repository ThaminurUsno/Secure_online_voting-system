<?php
// generate_hash.php - makes a bcrypt hash for the administrator password.
// Paste the result into config/config.local.php as:  define('ADMIN_PASSWORD', '<hash>');
// Only works from the same computer. DELETE THIS FILE before putting the site anywhere public.

if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {
    http_response_code(403);
    exit('This page only works from the computer the server runs on.');
}

$password = $_POST['password'] ?? '';
$hash     = $password !== '' ? password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]) : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Generate administrator password hash</title>
    <style>
        body { font-family: system-ui, sans-serif; max-width: 560px; margin: 8vh auto; padding: 0 20px; line-height: 1.5; color: #17231d; }
        input { width: 100%; padding: 10px; font-size: 1rem; margin: 6px 0 14px; border: 1px solid #c8d1cb; border-radius: 7px; box-sizing: border-box; }
        button { background: #0a6b4a; color: #fff; border: 0; padding: 10px 20px; font-size: 1rem; border-radius: 7px; cursor: pointer; }
        code { display: block; background: #f1f5f2; border: 1px dashed #0a6b4a; padding: 14px; border-radius: 7px; word-break: break-all; margin-top: 8px; }
    </style>
</head>
<body>
    <h1 style="font-size:1.4rem">Administrator password hash</h1>
    <form method="POST">
        <label for="password">New password</label>
        <input id="password" type="password" name="password" autocomplete="new-password" required>
        <button type="submit">Generate</button>
    </form>
    <?php if ($hash): ?>
        <p style="margin-top:22px">Put this in <strong>config/config.local.php</strong>:</p>
        <code>define('ADMIN_PASSWORD', '<?= htmlspecialchars($hash) ?>');</code>
    <?php endif; ?>
    <p style="margin-top:28px;color:#8e1a2a">Delete this file when you are done.</p>
</body>
</html>
