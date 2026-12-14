<?php
require_once __DIR__ . '/../config/bootstrap.php';
AccessControl::require(['voter', 'moderator']);

$user   = $_SESSION['user_data'];
$userId = (int)$user['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::check();
    $r = (new VoterController())->submitAppeal($userId, $_POST['message'] ?? '');
    flash_result($r);
    if (!$r['success']) { $_SESSION['appeal_draft'] = $_POST['message'] ?? ''; }
    redirect('voter/unban.php');
}

$unban   = new UnbanModel();
$pending = $unban->userHasPendingRequest($userId);
$latest  = $unban->latestForUser($userId);
$draft   = $_SESSION['appeal_draft'] ?? '';
unset($_SESSION['appeal_draft']);

$pageName  = 'Appeal a ban';
$pageIntro = 'A moderator reads every appeal. Be specific and honest, it helps.';
include __DIR__ . '/../views/shared/layout_top.php';
?>

<div style="max-width:720px">
<?php if (!$user['is_banned']): ?>
    <div class="card"><div class="card-body center" style="padding:40px 24px">
        <span class="avatar avatar-lg" style="background:var(--green-50);color:var(--green)"><?= icon('check-circle') ?></span>
        <h2 class="mt-2">Your account is in good standing</h2>
        <p class="muted mt-1">There is no ban to appeal.</p>
        <a class="btn mt-2" href="<?= url('voter/dashboard.php') ?>">Back to overview</a>
    </div></div>

<?php else: ?>
    <div class="alert alert-danger"><?= icon('ban') ?><div class="alert-body"><strong>Your account is banned.</strong>
        <?= $user['ban_reason'] ? ' Reason recorded: ' . e($user['ban_reason']) . '.' : '' ?></div></div>

    <?php if ($pending): ?>
        <div class="card"><div class="card-body">
            <div class="row" style="gap:12px"><?= pill('Waiting for review', 'amber', 'clock') ?><span class="muted small">Sent <?= e(time_ago($latest['requested_at'])) ?></span></div>
            <h2 class="mt-2">A moderator will look at your appeal</h2>
            <p class="muted mt-1">You will see the outcome here the next time you sign in. There is no need to send it again.</p>
            <div class="quote"><?= e($latest['message']) ?></div>
        </div></div>
    <?php else: ?>
        <?php if ($latest && $latest['status'] === 'rejected'): ?>
            <div class="alert alert-warning"><?= icon('info') ?><div>Your last appeal was rejected<?= $latest['moderator_note'] ? ': ' . e($latest['moderator_note']) : '.' ?> You can send a new one with more detail.</div></div>
        <?php endif; ?>
        <div class="card">
            <div class="card-head"><h2>Tell us what happened</h2></div>
            <div class="card-body">
                <p class="muted">Helpful things to mention: what you were doing when it happened, whether you share a device or internet connection with other voters, and anything that looked wrong on your account.</p>
                <form method="POST" class="mt-2" data-once>
                    <?= Csrf::field() ?>
                    <div class="field">
                        <label class="label" for="message">Your appeal</label>
                        <textarea class="textarea" id="message" name="message" maxlength="1500" required data-counter="msg-count" data-min="30"
                                  placeholder="For example: I typed the code wrong a few times because the email arrived late..."><?= e($draft) ?></textarea>
                        <div class="counter" id="msg-count"></div>
                    </div>
                    <button type="submit" class="btn btn-primary"><?= icon('send') ?>Send appeal</button>
                </form>
                <p class="hint mt-2">A computer program reads your message first to help the moderator sort appeals by urgency. It only suggests; a person makes the decision.</p>
            </div>
        </div>
    <?php endif; ?>
<?php endif; ?>
</div>

<?php include __DIR__ . '/../views/shared/layout_bottom.php'; ?>
