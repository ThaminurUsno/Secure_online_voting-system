<?php
require_once __DIR__ . '/../config/bootstrap.php';
AccessControl::require('admin');

$status = (new ElectionStateModel())->getStatus();
$s = (new ResultModel())->summary();
$w = $s['winner'];
$byDiv = [];
foreach ($s['areas'] as $a) { $byDiv[$a['division']][] = $a; }
$final = in_array($status, ['closed', 'published'], true);

$pageName  = 'Tally';
$pageIntro = $final ? 'Voting is closed. These figures are final.' : 'Voting is still open. These figures are provisional and only visible to administrators.';
include __DIR__ . '/../views/shared/layout_top.php';
?>

<?php if (!$final): ?><div class="alert alert-warning"><?= icon('eye-off') ?><div>Provisional counts. Voters cannot see them until you close voting and publish the results.</div></div><?php endif; ?>

<?php if ($w): ?>
<div class="winner mb-3" style="--c:<?= e($w['color']) ?>">
    <div class="winner-mark"><?= e($w['abbreviation']) ?></div>
    <div>
        <div class="sub"><?= $final ? ($s['has_majority'] ? 'Wins a majority of seats' : 'Largest party, short of a majority') : 'Currently leading' ?></div>
        <h2><?= e($w['name']) ?></h2>
        <div class="sub mt-1"><?= (int)$w['seats'] ?> of <?= (int)$s['contested'] ?> seats &middot; <?= number_format($w['votes']) ?> votes (<?= pct($w['votes'], $s['total_ballots']) ?>%) &middot; <?= (int)$s['majority'] ?> needed for a majority</div>
    </div>
</div>
<?php endif; ?>

<div class="figures mb-3">
    <div class="figure"><div class="figure-label">Ballots counted</div><div class="figure-value"><?= number_format($s['total_ballots']) ?></div></div>
    <div class="figure"><div class="figure-label">Turnout</div><div class="figure-value"><?= $s['turnout'] ?>%</div></div>
    <div class="figure"><div class="figure-label">Seats with a leader</div><div class="figure-value"><?= $s['decided'] ?> / <?= $s['contested'] ?></div></div>
    <div class="figure <?= $s['tied'] ? 'is-warn' : '' ?>"><div class="figure-label">Tied seats</div><div class="figure-value"><?= $s['tied'] ?></div></div>
</div>

<div class="card card-flush mb-3">
    <div class="card-head"><h2>Party standings</h2><span class="small muted">Ranked by seats, ties broken by total votes</span></div>
    <div class="table-wrap">
    <table class="table stack">
        <thead><tr><th>#</th><th>Party</th><th class="right">Seats</th><th class="right">Votes</th><th class="right">Vote share</th><th class="right">Contesting</th></tr></thead>
        <tbody>
        <?php foreach ($s['parties'] as $i => $p): ?>
            <tr>
                <?= td('Rank', $i + 1, 'cell-lead') ?>
                <?= td('Party', '<span class="swatch" style="--c:' . e($p['color']) . '"></span><strong>' . e($p['name']) . '</strong>') ?>
                <?= td('Seats', '<strong>' . (int)$p['seats'] . '</strong>', 'right') ?>
                <?= td('Votes', number_format($p['votes']), 'right') ?>
                <?= td('Vote share', pct($p['votes'], $s['total_ballots']) . '%', 'right') ?>
                <?= td('Contesting', (int)$p['contesting'] . ' seats', 'right') ?>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>

<?php foreach ($byDiv as $division => $areas): ?>
<div class="card card-flush mb-3">
    <div class="card-head"><h3><?= e($division) ?></h3></div>
    <?php foreach ($areas as $a): ?>
        <div style="padding:16px 20px;border-bottom:1px solid var(--line-2)">
            <div class="row-between">
                <strong><?= e($a['area_name']) ?></strong>
                <span class="small muted"><?= number_format($a['total_votes']) ?> ballots &middot; turnout <?= $a['turnout'] ?>%
                    <?= $a['tie'] ? ' ' . pill('Tied', 'amber') : '' ?></span>
            </div>
            <div class="hbars mt-1">
                <?php foreach ($a['candidates'] as $i => $c): ?>
                    <div>
                        <div class="hbar-head"><span><?= $i === 0 && $a['winner'] ? icon('trophy') . ' ' : '' ?><?= e($c['candidate_name']) ?> <span class="muted">(<?= e($c['abbreviation']) ?>)</span></span><span><?= number_format($c['votes']) ?></span></div>
                        <div class="bar"><span data-w="<?= pct($c['votes'], max(1, $a['total_votes']), 1) ?>" style="background:<?= e($c['color']) ?>"></span></div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endforeach; ?>
</div>
<?php endforeach; ?>

<?php if (!$s['areas']): ?><div class="card"><div class="empty"><?= icon('chart') ?><h3>Nothing to count yet</h3><p>Add candidates and wait for voters to cast ballots.</p></div></div><?php endif; ?>

<?php include __DIR__ . '/../views/shared/layout_bottom.php'; ?>
