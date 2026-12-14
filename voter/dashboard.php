<?php
require_once __DIR__ . '/../config/bootstrap.php';
AccessControl::require(['voter', 'moderator']);

$user      = $_SESSION['user_data'];
$userId    = (int)$user['user_id'];
$voteModel = new VoteModel();
$election  = new ElectionStateModel();
$unbanModel = new UnbanModel();

$receipt   = $voteModel->getReceipt($userId);
$hasVoted  = $receipt !== null;
$verified  = $user['verification_status'] === 'verified';
$banned    = (bool)$user['is_banned'];
$status    = $election->getStatus();
$areaId    = (int)$user['area_id'];
$candidateCount = count((new CandidateModel())->listForArea($areaId));
$latestAppeal = $banned ? $unbanModel->latestForUser($userId) : null;

// Progress: which step is the voter on?
$steps = [
    ['Account created', true],
    ['Email verified', $verified],
    ['Vote cast', $hasVoted],
    ['Results published', $status === 'published'],
];
$currentIdx = 0;
foreach ($steps as $i => $s) { if (!$s[1]) { $currentIdx = $i; break; } $currentIdx = $i + 1; }

$pageName  = 'Your voter overview';
$pageIntro = 'Where you are in the election, and what to do next.';
include __DIR__ . '/../views/shared/layout_top.php';
?>

<?php if ($banned): ?>
    <div class="alert alert-danger"><?= icon('ban') ?><div class="alert-body">
        <strong>Your account is banned.</strong>
        <?= $user['ban_reason'] ? e($user['ban_reason']) . '. ' : '' ?>
        <?php if ($latestAppeal && $latestAppeal['status'] === 'pending'): ?>Your appeal is waiting for a moderator.<?php else: ?>You can send an appeal for a moderator to review.<?php endif; ?>
    </div><a class="btn btn-sm" href="<?= url('voter/unban.php') ?>">Open appeal</a></div>
<?php elseif (!$verified): ?>
    <div class="alert alert-warning"><?= icon('mail') ?><div class="alert-body"><strong>Verify your email to unlock voting.</strong> It takes less than a minute.</div>
        <a class="btn btn-primary btn-sm" href="<?= url('voter/verify.php') ?>">Verify now</a></div>
<?php elseif ($hasVoted): ?>
    <div class="alert alert-success"><?= icon('check-circle') ?><div class="alert-body"><strong>Your vote is recorded.</strong> Thank you for taking part.</div></div>
<?php elseif ($status === 'active'): ?>
    <div class="alert alert-info"><?= icon('ballot') ?><div class="alert-body"><strong>Voting is open.</strong> You can vote now in <?= e($user['area_name']) ?>.</div>
        <a class="btn btn-primary btn-sm" href="<?= url('voter/vote.php') ?>">Go to ballot</a></div>
<?php elseif ($status === 'paused'): ?>
    <div class="alert alert-warning"><?= icon('pause') ?><div class="alert-body"><strong>Voting is paused.</strong> The administrator will reopen it; check back soon.</div></div>
<?php else: ?>
    <div class="alert alert-info"><?= icon('lock') ?><div class="alert-body"><strong>Voting has closed.</strong> <?= $status === 'published' ? 'Results are available.' : 'Results will be published after counting.' ?></div>
        <?php if ($status === 'published'): ?><a class="btn btn-sm" href="<?= url('voter/results.php') ?>">See results</a><?php endif; ?></div>
<?php endif; ?>

<div class="card mb-3">
    <div class="card-body">
        <div class="steps" role="list" aria-label="Your progress">
            <?php foreach ($steps as $i => [$label, $done]): ?>
                <div class="step <?= $done ? 'is-done' : ($i === $currentIdx ? 'is-current' : '') ?>" role="listitem"><?= e($label) ?></div>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<div class="grid grid-main">
    <div class="stack">
        <div class="card">
            <div class="card-head"><h2>Your constituency</h2><?= ElectionStateModel::statusBadge($status) ?></div>
            <div class="card-body">
                <div class="row-between">
                    <div class="row" style="gap:14px">
                        <span class="avatar avatar-lg" style="background:var(--ink);color:#fff"><?= icon('pin') ?></span>
                        <div>
                            <div style="font-size:1.35rem;font-weight:800;letter-spacing:-.01em"><?= e($user['area_name']) ?></div>
                            <div class="muted"><?= e($user['division']) ?> division</div>
                        </div>
                    </div>
                    <div class="right">
                        <div style="font-size:1.9rem;font-weight:800;line-height:1"><?= $candidateCount ?></div>
                        <div class="muted small">candidates standing</div>
                    </div>
                </div>
                <div class="actions mt-2">
                    <?php if ($verified && !$hasVoted && !$banned && $status === 'active'): ?>
                        <a class="btn btn-primary" href="<?= url('voter/vote.php') ?>"><?= icon('ballot') ?>Cast your vote</a>
                    <?php endif; ?>
                    <a class="btn" href="<?= url('voter/candidates.php') ?>"><?= icon('users') ?>Meet the candidates</a>
                    <?php if ($status === 'published'): ?><a class="btn" href="<?= url('voter/results.php') ?>"><?= icon('trophy') ?>Results</a><?php endif; ?>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-head"><h2>Your details</h2></div>
            <div class="card-body">
                <dl class="kv">
                    <dt>Name</dt><dd><?= e($user['full_name']) ?></dd>
                    <dt>Email</dt><dd><?= e($user['email']) ?> <?= $verified ? pill('Verified', 'green', 'check') : pill('Not verified', 'amber') ?></dd>
                    <dt>National ID</dt><dd class="mono"><?= e(mask_nid($user['national_id'])) ?></dd>
                    <dt>Registered</dt><dd><?= e(fmt_datetime($user['registered_at'])) ?></dd>
                </dl>
            </div>
        </div>
    </div>

    <div class="stack">
        <?php if ($hasVoted): ?>
            <div class="receipt">
                <div class="row" style="gap:8px;color:var(--green-d);font-weight:600"><?= icon('receipt') ?>Voting receipt</div>
                <div class="receipt-code"><?= e($receipt['receipt_code']) ?></div>
                <div class="muted small"><?= e($receipt['area_name']) ?> &middot; <?= e(fmt_datetime($receipt['voted_at'])) ?></div>
                <p class="small muted mt-1">The receipt proves you voted. It does not say who you voted for, and nobody, including administrators, can look that up.</p>
                <button type="button" class="btn btn-sm mt-1" data-copy="<?= e($receipt['receipt_code']) ?>"><?= icon('link') ?>Copy code</button>
            </div>
        <?php else: ?>
            <div class="callout">
                <?= icon('shield') ?>
                <div><strong>Your ballot is secret.</strong>
                <p class="muted small mt-1">When you vote, we store the ballot and the fact that you voted in two separate places with nothing connecting them. You get a receipt code, never a record of your choice.</p></div>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php include __DIR__ . '/../views/shared/layout_bottom.php'; ?>
