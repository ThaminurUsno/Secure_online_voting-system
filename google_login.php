<?php
require_once __DIR__ . '/config/bootstrap.php';

if (isset($_SESSION['user_role'])) {
    redirect(AccessControl::homeFor($_SESSION['user_role']));
}

$tab = ($_GET['intent'] ?? '') === 'register' ? 'register' : 'voter';
if (!GoogleOAuth::isConfigured()) {
    flash('error', 'Google OAuth is not configured. Use your email and password or ask the administrator to configure Google sign-in.');
    redirect('index.php?tab=' . $tab);
}

redirect(GoogleOAuth::beginAuthorization($tab === 'register' ? 'register' : 'login'));
