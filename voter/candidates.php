<?php
require_once __DIR__ . '/../config/bootstrap.php';
AccessControl::require(['voter', 'moderator']);

$user       = $_SESSION['user_data'];
$candidates = (new CandidateModel())->listForArea((int)$user['area_id']);

$pageName  = 'Candidates in ' . $user['area_name'];
$pageIntro = count($candidates) . ' ' . (count($candidates) === 1 ? 'candidate is' : 'candidates are') . ' standing in your constituency. You can only vote in this one.';
include __DIR__ . '/../views/shared/layout_top.php';
?>

<?php if (!$candidates): ?>
    <div class="card"><div class="empty">
        <?= icon('users') ?>
        <h3>No candidates yet</h3>
        <p>The Election Commission has not registered anyone for <?= e($user['area_name']) ?>. Check back later.</p>
    </div></div>
<?php else: ?>
    <div class="cand-grid">
        <?php foreach ($candidates as $c): ?>
            <article class="cand" style="--c:<?= e($c['party_color']) ?>">
                <?= avatar($c['name'], resolveCandidatePhotoUrl($c['photo_url']), $c['party_color']) ?>
                <h3><?= e($c['name']) ?></h3>
                <div class="cand-party"><?= e($c['party_name']) ?> (<?= e($c['party_abbr']) ?>)</div>
                <?php if (!empty($c['bio'])): ?><p><?= e($c['bio']) ?></p><?php endif; ?>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php include __DIR__ . '/../views/shared/layout_bottom.php'; ?>
