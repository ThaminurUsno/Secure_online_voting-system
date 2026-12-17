<?php
require_once __DIR__ . '/../config/bootstrap.php';
AccessControl::require('admin');

$adminCtrl = new AdminController();
$election  = new ElectionStateModel();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::check();
    $result = match ($_POST['election_action'] ?? '') {
        'pause'   => $adminCtrl->pauseElection(),
        'resume'  => $adminCtrl->resumeElection(),
        'close'   => $adminCtrl->closeElection(),
        'publish' => $adminCtrl->publishResults(),
        default   => null,
    };
    if ($result) flash_result($result);
    redirect('admin/dashboard.php');
}

$status   = $election->getStatus();
$state    = $election->getState();
$users    = (new UserModel())->counts();
$voteM    = new VoteModel();
$cast     = $voteM->countVotes();
$riskC    = (new RiskModel())->counts();
$appeals  = (new UnbanModel())->countPending();
$turnout  = $voteM->turnoutByDivision();
$perHour  = $voteM->votesPerHour(24);
$areas    = (new AreaModel())->getWithCounts();
$recent   = Database::getInstance()->fetchAll("SELECT * FROM audit_logs ORDER BY log_id DESC LIMIT 7");
$health   = AiClient::health();

$noCandidates = array_filter($areas, fn($a) => (int)$a['candidate_count'] === 0 && (int)$a['voter_count'] > 0);
$verified = max(1, $users['verified']);

// 24 hourly buckets ending now
$buckets = [];
for ($i = 23; $i >= 0; $i--) { $buckets[date('Y-m-d H:00:00', strtotime("-{$i} hour"))] = 0; }
foreach ($perHour as $r) { if (isset($buckets[$r['hour_start']])) $buckets[$r['hour_start']] = (int)$r['n']; }
$peak = max(1, max($buckets));

// lifecycle stepper position
$lifecycle = ['Voting open', 'Voting closed', 'Results published'];
$pos = match ($status) { 'active', 'paused' => 0, 'closed' => 1, default => 2 };

$pageName  = 'Election overview';
$pageIntro = ELECTION_NAME;
include __DIR__ . '/../views/shared/layout_top.php';
?>

<div class="card mb-3">
    <div class="card-head">
        <div class="row"><h2>Election status</h2><?= ElectionStateModel::statusBadge($status) ?></div>
        <span class="small muted">Changed <?= e(time_ago($state['updated_at'])) ?></span>
    </div>
    <div class="card-body">
        <div class="steps <?= $status === 'paused' ? 'is-paused' : '' ?>" role="list">
            <?php foreach ($lifecycle as $i => $label): ?>
                <div class="step <?= $i < $pos ? 'is-done' : ($i === $pos ? 'is-current' . ($status === 'paused' ? ' is-paused' : '') : '') ?>" role="listitem">
                    <?= e($i === 0 && $status === 'paused' ? 'Paused' : $label) ?>
                </div>
            <?php endforeach; ?>
        </div>
        <div class="actions mt-3">
            <?php
            $btn = function (string $act, string $label, string $iconName, string $msg, string $title, string $cls = 'btn', string $tone = 'primary') {
                return '<form method="POST" data-confirm="' . e($msg) . '" data-confirm-title="' . e($title) . '" data-confirm-label="' . e($label) . '" data-confirm-tone="' . $tone . '" data-once>'
                     . Csrf::field() . '<input type="hidden" name="election_action" value="' . $act . '"><button class="' . $cls . '" type="submit">' . icon($iconName) . e($label) . '</button></form>';
            };
            if ($status === 'active') {
                echo $btn('pause', 'Pause voting', 'pause', 'Voters will not be able to cast ballots until you resume.', 'Pause the election?');
                echo $btn('close', 'Close voting', 'lock', 'This ends voting for good. You cannot reopen it.', 'Close the election?', 'btn btn-outline-danger', 'danger');
            } elseif ($status === 'paused') {
                echo $btn('resume', 'Resume voting', 'play', 'Voters will be able to cast ballots again.', 'Resume the election?', 'btn btn-primary');
                echo $btn('close', 'Close voting', 'lock', 'This ends voting for good. You cannot reopen it.', 'Close the election?', 'btn btn-outline-danger', 'danger');
            } elseif ($status === 'closed') {
                echo $btn('publish', 'Publish results', 'trophy', 'Every voter will be able to see the full results. This cannot be undone.', 'Publish the results?', 'btn btn-primary');
            } else {
                echo '<a class="btn" href="' . url('admin/tally.php') . '">' . icon('chart') . 'View final tally</a>';
            }
            ?>
        </div>
        <p class="hint mt-1">
            <?= match ($status) {
                'active' => 'Voters can cast ballots. Results stay hidden from everyone but you.',
                'paused' => 'Voting is suspended. Results stay hidden.',
                'closed' => 'No more ballots can be cast. Results stay hidden until you publish them.',
                default  => 'Results are public.',
            } ?>
        </p>
    </div>
</div>

<div class="figures mb-3">
    <div class="figure"><div class="figure-label"><?= icon('users') ?>Registered</div><div class="figure-value"><?= number_format($users['total']) ?></div><div class="figure-note"><?= number_format($users['verified']) ?> verified</div></div>
    <div class="figure"><div class="figure-label"><?= icon('ballot') ?>Ballots cast</div><div class="figure-value"><?= number_format($cast) ?></div><div class="figure-note"><?= pct($cast, $verified) ?>% of verified</div></div>
    <div class="figure <?= $riskC['high_open'] ? 'is-alert' : '' ?>"><div class="figure-label"><?= icon('alert') ?>Open risk flags</div><div class="figure-value"><?= $riskC['high_open'] + $riskC['medium_open'] ?></div><div class="figure-note"><?= $riskC['high_open'] ?> high</div></div>
    <div class="figure <?= $appeals ? 'is-warn' : '' ?>"><div class="figure-label"><?= icon('inbox') ?>Appeals waiting</div><div class="figure-value"><?= $appeals ?></div></div>
    <div class="figure"><div class="figure-label"><?= icon('ban') ?>Banned</div><div class="figure-value"><?= $users['banned'] ?></div></div>
</div>

<div class="grid grid-main">
    <div class="stack">
        <div class="card">
            <div class="card-head"><h2>Turnout by division</h2><span class="small muted">Verified voters who have voted</span></div>
            <div class="card-body">
                <?php if (!$turnout): ?><p class="muted">No verified voters yet.</p><?php endif; ?>
                <div class="hbars">
                <?php foreach ($turnout as $t): $p = pct($t['voted'], max(1, $t['eligible'])); ?>
                    <div>
                        <div class="hbar-head"><strong><?= e($t['division']) ?></strong><span><?= (int)$t['voted'] ?> of <?= (int)$t['eligible'] ?> &middot; <?= $p ?>%</span></div>
                        <div class="bar"><span data-w="<?= $p ?>"></span></div>
                    </div>
                <?php endforeach; ?>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-head"><h2>Ballots in the last 24 hours</h2><span class="small muted">Counts only. Not linked to any choice.</span></div>
            <div class="card-body">
                <div class="spark" aria-hidden="true">
                    <?php foreach ($buckets as $h => $n): ?><span class="<?= $n === $peak && $n > 0 ? 'is-peak' : '' ?>" style="height:<?= max(3, round($n / $peak * 100)) ?>%" title="<?= e(date('h A', strtotime($h))) ?>: <?= $n ?>"></span><?php endforeach; ?>
                </div>
                <div class="spark-axis"><span>24 h ago</span><span>12 h ago</span><span>Now</span></div>
            </div>
        </div>
    </div>

    <div class="stack">
        <?php if ($noCandidates): ?>
            <div class="alert alert-warning" style="margin:0"><?= icon('alert') ?><div><strong><?= count($noCandidates) ?> constituencies</strong> have registered voters but no candidates, so those voters cannot vote yet.
                <a href="<?= url('admin/candidates.php') ?>">Add candidates</a></div></div>
        <?php endif; ?>

        <div class="card">
            <div class="card-head"><h2>AI service</h2><?= $health ? pill('Online', 'green') : pill('Offline', 'red') ?></div>
            <div class="card-body small">
                <?php if ($health): ?>
                    <dl class="kv">
                        <dt>Anomaly model</dt><dd><?= e($health['anomaly']['model'] ?? '-') ?></dd>
                        <dt>Triage model</dt><dd><?= e($health['triage']['model'] ?? '-') ?></dd>
                    </dl>
                <?php else: ?>
                    <p class="muted">Not running. The moderator tools still work using simple fallback rules. Start the service as described in the README.</p>
                <?php endif; ?>
                <a class="btn btn-sm mt-1" href="<?= url('admin/ai.php') ?>"><?= icon('cpu') ?>AI operations</a>
            </div>
        </div>

        <div class="card">
            <div class="card-head"><h2>Latest audit entries</h2><a class="small" href="<?= url('admin/audit.php') ?>">All</a></div>
            <div class="card-body">
                <ul class="timeline">
                <?php foreach ($recent as $l): ?>
                    <li><div><?= e($l['description']) ?><time><?= e(time_ago($l['timestamp'])) ?> &middot; <?= e($l['action_type']) ?></time></div></li>
                <?php endforeach; ?>
                </ul>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../views/shared/layout_bottom.php'; ?>
