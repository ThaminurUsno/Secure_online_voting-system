<?php
require_once __DIR__ . '/../config/bootstrap.php';
AccessControl::require(['voter', 'moderator']);

$election = new ElectionStateModel();
if (!$election->isResultsPublished()) {
    flash('warning', 'Results have not been published yet.');
    redirect('voter/dashboard.php');
}

$s       = (new ResultModel())->summary();
$user    = $_SESSION['user_data'];
$myArea  = (int)$user['area_id'];
$byDiv   = [];
foreach ($s['areas'] as $a) { $byDiv[$a['division']][] = $a; }
$mine = null;
foreach ($s['areas'] as $a) { if ($a['area_id'] === $myArea) { $mine = $a; } }
$w = $s['winner'];

$pageName  = 'Official results';
$pageIntro = ELECTION_NAME . '. ' . $s['decided'] . ' of ' . $s['contested'] . ' contested seats decided.';
include __DIR__ . '/../views/shared/layout_top.php';
?>

<?php if ($w): ?>
<div class="winner mb-3" style="--c:<?= e($w['color']) ?>">
    <div class="winner-mark"><?= e($w['abbreviation']) ?></div>
    <div>
        <div class="sub"><?= $s['has_majority'] ? 'Wins a majority of seats' : 'Largest party, short of a majority' ?></div>
        <h2><?= e($w['name']) ?></h2>
        <div class="sub mt-1"><?= (int)$w['seats'] ?> of <?= (int)$s['contested'] ?> seats &middot; <?= number_format($w['votes']) ?> votes (<?= pct($w['votes'], $s['total_ballots']) ?>%) &middot; <?= (int)$s['majority'] ?> needed for a majority</div>
    </div>
</div>
<?php else: ?>
<div class="alert alert-info"><?= icon('info') ?><div>No seat has been won yet because no ballots were counted.</div></div>
<?php endif; ?>

<div class="figures mb-3">
    <div class="figure"><div class="figure-label">Ballots counted</div><div class="figure-value"><?= number_format($s['total_ballots']) ?></div></div>
    <div class="figure"><div class="figure-label">Turnout</div><div class="figure-value"><?= $s['turnout'] ?>%</div><div class="figure-note">of verified voters</div></div>
    <div class="figure"><div class="figure-label">Seats decided</div><div class="figure-value"><?= $s['decided'] ?> / <?= $s['contested'] ?></div></div>
    <?php if ($s['tied']): ?><div class="figure is-warn"><div class="figure-label">Tied seats</div><div class="figure-value"><?= $s['tied'] ?></div></div><?php endif; ?>
</div>

<div class="card mb-3">
    <div class="card-head"><h2>Seats by party</h2><span class="small muted">Dashed line marks the majority</span></div>
    <div class="card-body">
        <div style="position:relative">
            <div class="seatbar">
                <?php foreach ($s['parties'] as $p): if ($p['seats'] < 1) continue; ?>
                    <span style="background:<?= e($p['color']) ?>;width:<?= pct($p['seats'], $s['contested'], 2) ?>%" title="<?= e($p['name']) ?>: <?= $p['seats'] ?>"></span>
                <?php endforeach; ?>
            </div>
            <div style="position:absolute;left:50%;top:-6px;bottom:-6px;border-left:2px dashed var(--ink)"></div>
        </div>
        <div class="hbars mt-3">
            <?php foreach ($s['parties'] as $p): ?>
                <div>
                    <div class="hbar-head">
                        <strong><span class="swatch" style="--c:<?= e($p['color']) ?>"></span><?= e($p['name']) ?></strong>
                        <span><strong><?= (int)$p['seats'] ?></strong> seats &middot; <?= number_format($p['votes']) ?> votes (<?= pct($p['votes'], $s['total_ballots']) ?>%)</span>
                    </div>
                    <div class="bar"><span data-w="<?= pct($p['votes'], max(1, $s['total_ballots']), 1) ?>" style="background:<?= e($p['color']) ?>"></span></div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<?php if ($mine): ?>
<div class="card mb-3" style="border-left:4px solid var(--green)">
    <div class="card-head"><h2>Your constituency: <?= e($mine['area_name']) ?></h2>
        <?= $mine['winner'] ? pill('Won by ' . $mine['winner']['abbreviation'], 'green', 'trophy') : ($mine['tie'] ? pill('Tied', 'amber') : pill('No ballots', 'gray')) ?></div>
    <div class="card-body">
        <?php if ($mine['tie']): ?><p class="muted mb-2">The top candidates finished level. The Election Commission will decide how to resolve the tie.</p><?php endif; ?>
        <div class="hbars">
            <?php foreach ($mine['candidates'] as $i => $c): ?>
                <div>
                    <div class="hbar-head"><strong><?= e($c['candidate_name']) ?> <span class="muted" style="font-weight:400">(<?= e($c['abbreviation']) ?>)</span></strong>
                        <span><?= number_format($c['votes']) ?> &middot; <?= pct($c['votes'], max(1, $mine['total_votes'])) ?>%</span></div>
                    <div class="bar"><span data-w="<?= pct($c['votes'], max(1, $mine['total_votes']), 1) ?>" style="background:<?= e($c['color']) ?>"></span></div>
                </div>
            <?php endforeach; ?>
        </div>
        <?php if ($mine['winner']): ?><p class="small muted mt-2">Winning margin: <?= number_format($mine['margin']) ?> votes. Turnout in this constituency: <?= $mine['turnout'] ?>%.</p><?php endif; ?>
    </div>
</div>
<?php endif; ?>

<?php foreach ($byDiv as $division => $areas): ?>
<div class="card card-flush mb-3">
    <div class="card-head"><h3><?= e($division) ?> division</h3><span class="pill"><?= count($areas) ?> contested</span></div>
    <div class="table-wrap">
        <table class="table stack">
            <thead><tr><th>Constituency</th><th>Winner</th><th>Party</th><th class="right">Votes</th><th class="right">Margin</th><th class="right">Turnout</th></tr></thead>
            <tbody>
            <?php foreach ($areas as $a): $win = $a['winner']; ?>
                <tr class="<?= $a['area_id'] === $myArea ? 'is-mine' : '' ?>">
                    <?= td('Constituency', '<strong>' . e($a['area_name']) . '</strong>' . ($a['area_id'] === $myArea ? ' ' . pill('Yours', 'green') : ''), 'cell-lead') ?>
                    <?php if ($win): ?>
                        <?= td('Winner', e($win['candidate_name'])) ?>
                        <?= td('Party', '<span class="pill" style="background:' . e($win['color']) . '1f;color:' . e($win['color']) . '">' . e($win['abbreviation']) . '</span>') ?>
                        <?= td('Votes', number_format($win['votes']), 'right') ?>
                        <?= td('Margin', number_format($a['margin']), 'right') ?>
                    <?php else: ?>
                        <?= td('Result', $a['tie'] ? pill('Tied', 'amber') : '<span class="muted">No ballots</span>') ?>
                        <?= td('Party', '-') ?><?= td('Votes', '-', 'right') ?><?= td('Margin', '-', 'right') ?>
                    <?php endif; ?>
                    <?= td('Turnout', $a['turnout'] . '%', 'right') ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endforeach; ?>

<?php include __DIR__ . '/../views/shared/layout_bottom.php'; ?>
