<?php
require_once __DIR__ . '/../config/bootstrap.php';
AccessControl::require(['voter', 'moderator']);

$user   = $_SESSION['user_data'];
$userId = (int)$user['user_id'];
$ctrl   = new VoterController();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::check();
    $action = $_POST['action'] ?? '';
    if ($action === 'send_otp') {
        $r = $ctrl->requestOTP($userId);
        flash_result($r);
        if (!empty($r['dev_otp'])) {
            $_SESSION['dev_otp'] = ['code' => $r['dev_otp'], 'at' => time()];
        }
    } elseif ($action === 'verify_otp') {
        $r = $ctrl->verifyOTP($userId, preg_replace('/\D/', '', $_POST['otp'] ?? ''));
        flash_result($r);
        if ($r['success']) {
            unset($_SESSION['dev_otp']);
            redirect('voter/dashboard.php');
        }
    }
    redirect('voter/verify.php');
}

$verified = $user['verification_status'] === 'verified';
$wait     = $verified ? 0 : (new OTPModel())->secondsUntilResend($userId);
$dev      = $_SESSION['dev_otp'] ?? null;
if ($dev && time() - $dev['at'] > OTP_VALIDITY_MINUTES * 60) { $dev = null; unset($_SESSION['dev_otp']); }

$pageName  = 'Verify your email';
$pageIntro = 'We confirm each voter owns the email address they registered with.';
include __DIR__ . '/../views/shared/layout_top.php';
?>

<div style="max-width:560px">
<?php if ($verified): ?>
    <div class="card"><div class="card-body center" style="padding:44px 24px">
        <span class="avatar avatar-lg" style="background:var(--green-50);color:var(--green)"><?= icon('check-circle') ?></span>
        <h2 class="mt-2">Your email is verified</h2>
        <p class="muted mt-1">You are eligible to vote in <?= e($user['area_name']) ?>.</p>
        <a class="btn btn-primary mt-2" href="<?= url('voter/vote.php') ?>"><?= icon('ballot') ?>Go to the ballot</a>
    </div></div>
<?php else: ?>
    <div class="card">
        <div class="card-head"><h2>Step 1. Get a code</h2></div>
        <div class="card-body">
            <p class="muted">We will send a 6-digit code to <strong><?= e($user['email']) ?></strong>. The code works once and expires after <?= (int)OTP_VALIDITY_MINUTES ?> minutes. A new code cancels the old one.</p>
            <form method="POST" class="mt-2" data-once>
                <?= Csrf::field() ?>
                <input type="hidden" name="action" value="send_otp">
                <button type="submit" class="btn btn-primary" <?= $wait > 0 ? 'disabled' : '' ?>><?= icon('send') ?>Email me a code</button>
                <?php if ($wait > 0): ?><span class="small muted" data-countdown="<?= $wait ?>" style="margin-left:10px"></span><?php endif; ?>
            </form>

            <?php if ($dev): ?>
                <div class="dev-box mt-2">
                    <strong>Development mode.</strong> Mail is set to log, so the code is shown here instead of being emailed.
                    <div class="code mt-1"><?= e($dev['code']) ?></div>
                    <div class="small muted mt-1">This box never appears when APP_ENV is prod or when real mail is on.</div>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="card mt-2">
        <div class="card-head"><h2>Step 2. Enter the code</h2></div>
        <div class="card-body">
            <div class="otp" role="group" aria-label="6 digit code">
                <?php for ($i = 1; $i <= 6; $i++): ?>
                    <input type="text" inputmode="numeric" pattern="[0-9]" maxlength="1" autocomplete="<?= $i === 1 ? 'one-time-code' : 'off' ?>" aria-label="Digit <?= $i ?>">
                <?php endfor; ?>
            </div>
            <form method="POST" id="otp-verify-form" class="mt-2" data-once>
                <?= Csrf::field() ?>
                <input type="hidden" name="action" value="verify_otp">
                <input type="hidden" name="otp" id="otp-hidden" value="">
                <button type="submit" class="btn btn-primary"><?= icon('check') ?>Verify email</button>
            </form>
            <p class="hint">After <?= (int)OTP_MAX_ATTEMPTS ?> wrong tries the code is cancelled and you will need a new one.</p>
        </div>
    </div>
<?php endif; ?>
</div>

<?php include __DIR__ . '/../views/shared/layout_bottom.php'; ?>
