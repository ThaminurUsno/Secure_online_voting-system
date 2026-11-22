<?php
require_once __DIR__ . '/../config/bootstrap.php';
AccessControl::require('admin');
AccessControl::checkTimeout();

$pageName = 'Admin Dashboard';
$role = 'admin';

$adminCtrl      = new AdminController();
$candidateModel = new CandidateModel();
$partyModel     = new PartyModel();
$areaModel      = new AreaModel();
$electionState  = new ElectionStateModel();
$db             = Database::getInstance();

// Handle election state actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['election_action'] ?? '';
    $result = match($action) {
        'pause'   => $adminCtrl->pauseElection(),
        'resume'  => $adminCtrl->resumeElection(),
        'close'   => $adminCtrl->closeElection(),
        'publish' => $adminCtrl->publishResults(),
        default   => null
    };
    if ($result) {
        $_SESSION[$result['success'] ? 'flash_success' : 'flash_error'] = $result['message'];
    }
    header('Location: ' . APP_URL . '/admin/dashboard.php');
    exit;
}

$candidates     = $candidateModel->getAll();
$totalVotes     = $candidateModel->getTotalVotes();
$totalCandidates= count($candidates);
$parties        = $partyModel->getAll();
$partyTotals    = $partyModel->getVoteTotals();
$areaResults    = $areaModel->getAreaResults();
$status         = $electionState->getStatus();
$state          = $electionState->getState();

$totalVoters     = $db->fetchOne("SELECT COUNT(*) as cnt FROM users")['cnt'] ?? 0;
$verifiedVoters  = $db->fetchOne("SELECT COUNT(*) as cnt FROM users WHERE verification_status='verified'")['cnt'] ?? 0;
$bannedVoters    = $db->fetchOne("SELECT COUNT(*) as cnt FROM users WHERE is_banned=TRUE")['cnt'] ?? 0;
$moderators      = $db->fetchOne("SELECT COUNT(*) as cnt FROM users WHERE role='moderator'")['cnt'] ?? 0;
$recentLogs      = $db->fetchAll("SELECT * FROM audit_logs ORDER BY timestamp DESC LIMIT 6");
$totalAreas      = $db->fetchOne("SELECT COUNT(*) as cnt FROM areas")['cnt'] ?? 0;
$totalParties    = count($parties);

// Count areas with a decided winner
$areasDecided = 0;
foreach ($areaResults as $ar) {
    if ($ar['winner']) $areasDecided++;
}

include __DIR__ . '/../views/shared/layout_top.php';
?>


<div class="card" style="margin-bottom:24px;border-left:4px solid var(--<?= $status === 'active' ? 'green' : ($status === 'paused' ? 'gold' : ($status === 'closed' ? 'red' : 'green-dark')) ?>)">
    <div class="card-body" style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:16px">
        <div>
            <div style="font-size:0.78rem;text-transform:uppercase;letter-spacing:0.6px;color:var(--gray-400);margin-bottom:6px">Election Status</div>
            <div style="display:flex;align-items:center;gap:12px">
                <?= ElectionStateModel::statusBadge($status) ?>
                <span style="font-size:1.1rem;font-weight:700"><?= ELECTION_NAME ?></span>
            </div>
            <div style="font-size:0.78rem;color:var(--gray-400);margin-top:4px">
                Last updated: <?= date('M d, Y H:i', strtotime($state['updated_at'])) ?>
            </div>
        </div>
        <div style="display:flex;gap:10px;flex-wrap:wrap">
            <?php if ($status === 'active'): ?>
                <form method="POST" style="display:inline" onsubmit="return confirm('Pause the election? Voters will not be able to cast votes.')">
                    <input type="hidden" name="election_action" value="pause">
                    <button type="submit" class="btn btn-outline" style="border-color:var(--gold);color:var(--gold)">
                        <i class="fa-solid fa-pause"></i> Pause Election
                    </button>
                </form>
                <form method="POST" style="display:inline" onsubmit="return confirm('CLOSE the election permanently? This cannot be undone. Voting will end.')">
                    <input type="hidden" name="election_action" value="close">
                    <button type="submit" class="btn btn-danger">
                        <i class="fa-solid fa-lock"></i> Close Election
                    </button>
                </form>
            <?php elseif ($status === 'paused'): ?>
                <form method="POST" style="display:inline">
                    <input type="hidden" name="election_action" value="resume">
                    <button type="submit" class="btn btn-primary">
                        <i class="fa-solid fa-play"></i> Resume Election
                    </button>
                </form>
                <form method="POST" style="display:inline" onsubmit="return confirm('CLOSE the election permanently?')">
                    <input type="hidden" name="election_action" value="close">
                    <button type="submit" class="btn btn-danger">
                        <i class="fa-solid fa-lock"></i> Close Election
                    </button>
                </form>
            <?php elseif ($status === 'closed'): ?>
                <form method="POST" style="display:inline" onsubmit="return confirm('Publish results? Voters will be able to see the winners.')">
                    <input type="hidden" name="election_action" value="publish">
                    <button type="submit" class="btn btn-primary">
                        <i class="fa-solid fa-trophy"></i> Publish Results
                    </button>
                </form>
            <?php elseif ($status === 'published'): ?>
                <span class="badge badge-green" style="font-size:0.88rem;padding:8px 16px">
                    <i class="fa-solid fa-check-circle"></i> Results are Live
                </span>
            <?php endif; ?>
        </div>
    </div>
</div>


<div class="stats-grid">
    <div class="stat-card">
        <span class="stat-icon"><i class="fa-solid fa-users"></i></span>
        <span class="stat-label">Total Voters</span>
        <span class="stat-value"><?= number_format($totalVoters) ?></span>
    </div>
    <div class="stat-card">
        <span class="stat-icon"><i class="fa-solid fa-user-check"></i></span>
        <span class="stat-label">Verified Voters</span>
        <span class="stat-value"><?= number_format($verifiedVoters) ?></span>
    </div>
    <div class="stat-card gold">
        <span class="stat-icon"><i class="fa-solid fa-check-to-slot"></i></span>
        <span class="stat-label">Votes Cast</span>
        <span class="stat-value gold"><?= number_format($totalVotes) ?></span>
    </div>
    <div class="stat-card">
        <span class="stat-icon"><i class="fa-solid fa-flag"></i></span>
        <span class="stat-label">Parties</span>
        <span class="stat-value"><?= $totalParties ?></span>
    </div>
    <div class="stat-card">
        <span class="stat-icon"><i class="fa-solid fa-map-marker-alt"></i></span>
        <span class="stat-label">Areas / Winners</span>
        <span class="stat-value"><?= $areasDecided ?> / <?= $totalAreas ?></span>
    </div>
    <div class="stat-card red">
        <span class="stat-icon"><i class="fa-solid fa-user-slash"></i></span>
        <span class="stat-label">Banned</span>
        <span class="stat-value"><?= $bannedVoters ?></span>
    </div>
</div>

<div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;margin-top:4px">

   
    <div class="card">
        <div class="card-header">
            <h3><i class="fa-solid fa-flag"></i> Party Standings</h3>
            <a href="<?= APP_URL ?>/admin/tally.php" class="btn btn-ghost btn-sm">Full Tally</a>
        </div>
        <div class="card-body">
            <?php if (empty($partyTotals)): ?>
                <p class="text-muted text-sm">No votes yet.</p>
            <?php else: ?>
                <?php $maxPartyVotes = max(array_column($partyTotals, 'total_votes') ?: [1]); ?>
                <?php foreach ($partyTotals as $pt): ?>
                    <?php $pct = $totalVotes > 0 ? round(($pt['total_votes'] / $totalVotes) * 100, 1) : 0; ?>
                    <div style="margin-bottom:16px">
                        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:5px">
                            <div style="display:flex;align-items:center;gap:8px">
                                <div style="width:12px;height:12px;border-radius:50%;background:<?= htmlspecialchars($pt['color']) ?>"></div>
                                <span style="font-weight:600;font-size:0.9rem"><?= htmlspecialchars($pt['name']) ?></span>
                                <span class="badge badge-gray" style="font-size:0.7rem"><?= $pt['areas_won'] ?> seats</span>
                            </div>
                            <div style="text-align:right">
                                <span class="mono font-bold"><?= number_format($pt['total_votes']) ?></span>
                                <span class="text-muted" style="font-size:0.78rem"> (<?= $pct ?>%)</span>
                            </div>
                        </div>
                        <div class="progress-wrap">
                            <div class="progress-bar" data-width="<?= $pct ?>"
                                 style="width:0;background:<?= htmlspecialchars($pt['color']) ?>"></div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

 
    <div class="card">
        <div class="card-header">
            <h3><i class="fa-solid fa-file-lines"></i> Recent Activity</h3>
            <a href="<?= APP_URL ?>/admin/audit.php" class="btn btn-ghost btn-sm">All Logs</a>
        </div>
        <div class="card-body" style="padding:0">
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Action</th><th>Role</th><th>Time</th></tr></thead>
                    <tbody>
                    <?php foreach ($recentLogs as $log): ?>
                        <tr>
                            <td>
                                <span class="badge badge-gray" style="font-size:0.7rem"><?= htmlspecialchars($log['action_type']) ?></span><br>
                                <small class="text-muted"><?= htmlspecialchars(substr($log['description'], 0, 45)) ?>…</small>
                            </td>
                            <td><span class="badge badge-green"><?= htmlspecialchars($log['actor_role']) ?></span></td>
                            <td><small class="mono"><?= date('M d, H:i', strtotime($log['timestamp'])) ?></small></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>


<?php if (!empty($areaResults)): ?>
<div class="card" style="margin-top:20px">
    <div class="card-header">
        <h3><i class="fa-solid fa-map"></i> Area-by-Area Winners</h3>
        <span class="badge badge-gray"><?= $areasDecided ?> decided</span>
    </div>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Area</th>
                    <th>Division</th>
                    <th>Leading Candidate</th>
                    <th>Party</th>
                    <th>Votes</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach (array_slice($areaResults, 0, 12) as $ar): ?>
                <tr>
                    <td><strong><?= htmlspecialchars($ar['area_name']) ?></strong></td>
                    <td><small class="text-muted"><?= htmlspecialchars($ar['division']) ?></small></td>
                    <?php if ($ar['winner']): ?>
                        <td><?= htmlspecialchars($ar['winner']['candidate_name']) ?></td>
                        <td>
                            <span class="badge" style="background:<?= htmlspecialchars($ar['winner']['color'] ?? '#eee') ?>20;color:<?= htmlspecialchars($ar['winner']['color'] ?? '#666') ?>">
                                <?= htmlspecialchars($ar['winner']['abbreviation'] ?? '—') ?>
                            </span>
                        </td>
                        <td><span class="mono font-bold"><?= number_format($ar['winner']['votes']) ?></span></td>
                        <td><span class="badge badge-green">Winner</span></td>
                    <?php elseif (empty($ar['candidates'])): ?>
                        <td colspan="3" class="text-muted" style="font-size:0.82rem">No candidates</td>
                        <td><span class="badge badge-gray">Empty</span></td>
                    <?php else: ?>
                        <td class="text-muted">—</td>
                        <td class="text-muted">—</td>
                        <td>0</td>
                        <td><span class="badge badge-gray">No Votes</span></td>
                    <?php endif; ?>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php if (count($areaResults) > 12): ?>
    <div class="card-body" style="text-align:center">
        <a href="<?= APP_URL ?>/admin/tally.php" class="btn btn-ghost btn-sm">
            View all <?= count($areaResults) ?> areas →
        </a>
    </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php include __DIR__ . '/../views/shared/layout_bottom.php'; ?>