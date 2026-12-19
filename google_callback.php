<?php
require_once __DIR__ . '/config/bootstrap.php';

if (isset($_SESSION['user_role'])) {
    redirect(AccessControl::homeFor($_SESSION['user_role']));
}

$result = GoogleOAuth::handleCallback($_GET);
$tab = $result['intent'] === 'register' ? 'register' : 'voter';
if (!$result['ok']) {
    flash('error', $result['message']);
    redirect('index.php?tab=' . $tab);
}

$login = (new AuthController())->loginWithGoogleProfile($result['profile']);
if (!empty($login['status']) && $login['status'] === 'needs_profile') {
    redirect('google_complete.php');
}
if (!$login['success']) {
    flash('error', $login['message']);
    redirect('index.php?tab=' . $tab);
}
redirect($login['banned'] ? 'voter/unban.php' : AccessControl::homeFor($login['role']));
