<?php
require_once __DIR__ . '/config/bootstrap.php';

if (isset($_SESSION['user_role'])) {
    redirect(AccessControl::homeFor($_SESSION['user_role']));
}

$pending = $_SESSION['google_oauth_pending'] ?? null;
if (!is_array($pending) || time() - (int)($pending['at'] ?? 0) > 15 * 60
    || (int)($pending['at'] ?? 0) > time() + 60) {
    unset($_SESSION['google_oauth_pending']);
    flash('warning', 'Your Google sign-in expired. Please start again.');
    redirect('index.php?tab=register');
}

$auth = new AuthController();
$areasGrouped = (new AreaModel())->getGroupedByDivision();
$errors = [];
$old = ['full_name' => is_string($pending['name'] ?? null) ? $pending['name'] : '', 'national_id' => '', 'area_id' => 0];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::check();
    if (($_POST['action'] ?? '') === 'cancel') {
        unset($_SESSION['google_oauth_pending']);
        redirect('index.php?tab=register');
    }

    $result = $auth->completeGoogleSignup($pending, $_POST);
    if ($result['success']) {
        unset($_SESSION['google_oauth_pending']);
        flash('success', 'Your Google email is verified. Your voter account is ready.');
        redirect($result['banned'] ? 'voter/unban.php' : AccessControl::homeFor($result['role']));
    }
    $errors[] = $result['message'];
    $old = [
        'full_name' => is_string($_POST['full_name'] ?? null) ? $_POST['full_name'] : $old['full_name'],
        'national_id' => is_string($_POST['national_id'] ?? null) ? $_POST['national_id'] : '',
        'area_id' => filter_var($_POST['area_id'] ?? null, FILTER_VALIDATE_INT) ?: 0,
    ];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Finish your account | <?= e(ELECTION_NAME) ?></title>
    <link rel="stylesheet" href="<?= url('assets/css/style.css') ?>">
</head>
<body>
<div class="auth">
    <section class="auth-hero" aria-label="About this election">
        <div class="brand">
            <span class="brand-mark" aria-hidden="true"><span class="brand-disc"></span></span>
            <div>
                <div class="brand-title">Election Commission</div>
                <div class="brand-sub">Online voting portal</div>
            </div>
        </div>
        <div>
            <h1>One last step.</h1>
            <p class="lead">Google confirmed your email. Add your National ID and registered constituency to complete your voter account.</p>
        </div>
        <div class="promises">
            <div class="promise"><?= icon('lock') ?><span>Your choice is stored apart from your identity. Nothing in the database links the two.</span></div>
        </div>
    </section>

    <section class="auth-panel">
        <div class="auth-card">
            <h2>Finish your account</h2>
            <p class="muted mt-1">Signed in with Google as <strong><?= e($pending['email']) ?></strong></p>
            <?php foreach ($errors as $error): ?>
                <div class="alert alert-danger" role="alert" style="margin-top:18px"><?= icon('x-circle') ?><div><?= e($error) ?></div></div>
            <?php endforeach; ?>

            <form method="POST" data-once novalidate style="margin-top:22px">
                <?= Csrf::field() ?>
                <div class="field">
                    <label class="label" for="g-name">Full name</label>
                    <input class="input" id="g-name" type="text" name="full_name" value="<?= e($old['full_name']) ?>" autocomplete="name" maxlength="100" required>
                    <div class="hint">As it appears on your National ID.</div>
                </div>
                <div class="field">
                    <label class="label" for="g-nid">National ID number</label>
                    <input class="input mono" id="g-nid" type="text" inputmode="numeric" name="national_id" value="<?= e($old['national_id']) ?>" maxlength="17" required>
                    <div class="hint">10, 13 or 17 digits.</div>
                </div>
                <div class="field">
                    <label class="label" for="g-area">Constituency</label>
                    <select class="select" id="g-area" name="area_id" required>
                        <option value="">Choose where you are registered to vote</option>
                        <?php foreach ($areasGrouped as $division => $areas): ?>
                            <optgroup label="<?= e($division) ?>">
                                <?php foreach ($areas as $area): ?>
                                    <option value="<?= (int)$area['area_id'] ?>" <?= ((int)($old['area_id'] ?? 0) === (int)$area['area_id']) ? 'selected' : '' ?>><?= e($area['name']) ?></option>
                                <?php endforeach; ?>
                            </optgroup>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" class="btn btn-primary btn-lg btn-block">Create my account</button>
            </form>
            <form method="POST" style="margin-top:10px">
                <?= Csrf::field() ?>
                <input type="hidden" name="action" value="cancel">
                <button type="submit" class="btn btn-block" style="background:transparent">Cancel</button>
            </form>
        </div>
    </section>
</div>
<script src="<?= url('assets/js/app.js') ?>"></script>
</body>
</html>
