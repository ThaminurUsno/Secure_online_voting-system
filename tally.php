<?php
require_once __DIR__ . '/../config/bootstrap.php';
AccessControl::require('admin');
AccessControl::checkTimeout();

$candidateModel = new CandidateModel();
$partyModel     = new PartyModel();
$areaModel      = new AreaModel();
$electionState  = new ElectionStateModel();

$totalVotes  = $candidateModel->getTotalVotes();
$partyTotals = $partyModel->getVoteTotals();
$areaResults = $areaModel->getAreaResults();
$status      = $electionState->getStatus();

// Overall winner = party with most seats (area wins); tie-break by total votes
usort($partyTotals, fn($a, $b) =>
    $b['areas_won'] !== $a['areas_won']
        ? $b['areas_won'] - $a['areas_won']
        : $b['total_votes'] - $a['total_votes']
);
$overallWinner = !empty($partyTotals) && $partyTotals[0]['areas_won'] > 0 ? $partyTotals[0] : null;

// Group area results by division
$byDivision = [];
foreach ($areaResults as $ar) {
    $byDivision[$ar['division']][] = $ar;
}

$pageName = 'Vote Tally';
$role = 'admin';
include __DIR__ . '/../views/shared/layout_top.php';
?>

<div class="mb-6">
    <h2 style="font-size:1.4rem">Full Vote Tally</h2>
    <p class="text-muted text-sm">Area-based results with party standings — <?= ElectionStateModel::statusBadge($status) ?></p>
</div>

<!-- Overall winner banner -->
<?php if ($overallWinner && $totalVotes > 0): ?>
<div class="card" style="margin-bottom:24px;background:linear-gradient(135deg,<?= htmlspecialchars($overallWinner['color']) ?>18,#fff);border:2px solid <?= htmlspecialchars($overallWinner['color']) ?>40">
    <div class="card-body" style="display:flex;align-items:center;gap:20px">
        <div style="font-size:3rem"><i class="fa-solid fa-trophy" style="color:var(--gold)"></i></div>
        <div>
            <div style="font-size:0.78rem;text-transform:uppercase;letter-spacing:0.6px;color:var(--gray-400)">
                <?= $status === 'published' ? 'Election Winner' : 'Currently Leading' ?>
            </div>
            <div style="font-size:1.6rem;font-weight:900;color:<?= htmlspecialchars($overallWinner['color']) ?>">
                <?= htmlspecialchars($overallWinner['name']) ?>
            </div>
            <div style="font-size:0.88rem;color:var(--gray-600);margin-top:4px">
                <strong><?= $overallWinner['areas_won'] ?></strong> seats won &nbsp;·&nbsp;
                <strong><?= number_format($overallWinner['total_votes']) ?></strong> total votes
                (<?= $totalVotes > 0 ? round($overallWinner['total_votes'] / $totalVotes * 100, 1) : 0 ?>%)
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Summary Stats -->
<div class="stats-grid" style="margin-bottom:28px">
    <div class="stat-card gold">
        <span class="stat-icon"><i class="fa-solid fa-check-to-slot"></i></span>
        <span class="stat-label">Total Votes Cast</span>
        <span class="stat-value"><?= number_format($totalVotes) ?></span>
    </div>
    <div class="stat-card">
        <span class="stat-icon"><i class="fa-solid fa-flag"></i></span>
        <span class="stat-label">Parties</span>
        <span class="stat-value"><?= count($partyTotals) ?></span>
    </div>
    <div class="stat-card">
        <span class="stat-icon"><i class="fa-solid fa-map-marker-alt"></i></span>
        <span class="stat-label">Total Areas</span>
        <span class="stat-value"><?= count($areaResults) ?></span>
    </div>
</div>

<!-- Party Standings -->
<div class="card" style="margin-bottom:24px">
    <div class="card-header">
        <h3>Party Standings — Total Seats Won</h3>
        <span class="badge badge-green">Live</span>
    </div>
    <div class="card-body">
        <?php foreach ($partyTotals as $i => $pt): ?>
            <?php $pct = $totalVotes > 0 ? round(($pt['total_votes'] / $totalVotes) * 100, 1) : 0; ?>
            <div style="margin-bottom:20px;display:flex;align-items:center;gap:16px">
                <div style="font-size:1.2rem;font-weight:900;width:28px;text-align:center;color:var(--<?= $i === 0 ? 'gold' : 'gray-400' ?>)">#<?= $i + 1 ?></div>
                <div style="flex:1">
                    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px">
                        <div style="display:flex;align-items:center;gap:10px">
                            <div style="width:14px;height:14px;border-radius:50%;background:<?= htmlspecialchars($pt['color']) ?>"></div>
                            <span style="font-weight:700"><?= htmlspecialchars($pt['name']) ?></span>
                            <span class="badge badge-gray" style="font-size:0.7rem"><?= htmlspecialchars($pt['abbreviation'] ?? '') ?></span>
                            <span class="badge" style="background:<?= htmlspecialchars($pt['color']) ?>20;color:<?= htmlspecialchars($pt['color']) ?>;font-size:0.7rem">
                                <?= $pt['areas_won'] ?> seats
                            </span>
                        </div>
                        <div>
                            <span class="mono font-bold"><?= number_format($pt['total_votes']) ?> votes</span>
                            <span class="text-muted" style="font-size:0.78rem"> (<?= $pct ?>%)</span>
                        </div>
                    </div>
                    <div class="progress-wrap" style="height:10px">
                        <div class="progress-bar" data-width="<?= $pct ?>"
                             style="width:0;background:<?= htmlspecialchars($pt['color']) ?>"></div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<!-- Area Results by Division -->
<?php foreach ($byDivision as $division => $areas): ?>
<div class="card" style="margin-bottom:20px">
    <div class="card-header">
        <h3><i class="fa-solid fa-map-pin"></i> <?= htmlspecialchars($division) ?> Division</h3>
        <span class="badge badge-gray"><?= count($areas) ?> areas</span>
    </div>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Constituency</th>
                    <th>Winner / Leader</th>
                    <th>Party</th>
                    <th>Votes</th>
                    <th>Runner-up</th>
                    <th>Total Votes</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($areas as $ar): ?>
                <?php
                $winner  = $ar['winner'];
                $runnerup= count($ar['candidates']) > 1 ? $ar['candidates'][1] : null;
                ?>
                <tr>
                    <td><strong><?= htmlspecialchars($ar['area_name']) ?></strong></td>
                    <?php if ($winner): ?>
                        <td>
                            <div style="font-weight:600"><?= htmlspecialchars($winner['candidate_name']) ?></div>
                        </td>
                        <td>
                            <span class="badge" style="background:<?= htmlspecialchars($winner['color'] ?? '#eee') ?>20;color:<?= htmlspecialchars($winner['color'] ?? '#666') ?>">
                                <?= htmlspecialchars($winner['abbreviation'] ?? '—') ?>
                            </span>
                        </td>
                        <td><span class="mono font-bold"><?= number_format($winner['votes']) ?></span></td>
                        <td>
                            <?php if ($runnerup): ?>
                                <small><?= htmlspecialchars($runnerup['candidate_name']) ?></small>
                                <small class="text-muted"> (<?= htmlspecialchars($runnerup['abbreviation'] ?? '') ?> · <?= number_format($runnerup['votes']) ?>)</small>
                            <?php else: ?>
                                <small class="text-muted">—</small>
                            <?php endif; ?>
                        </td>
                    <?php elseif (empty($ar['candidates'])): ?>
                        <td colspan="4" class="text-muted" style="font-size:0.82rem">No candidates registered</td>
                    <?php else: ?>
                        <td class="text-muted">No votes yet</td>
                        <td class="text-muted">—</td>
                        <td>0</td>
                        <td class="text-muted">—</td>
                    <?php endif; ?>
                    <td><span class="mono text-muted"><?= number_format($ar['total_votes']) ?></span></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endforeach; ?>

<div class="alert alert-info" style="margin-top:20px">
    <i class="fa-solid fa-circle-info"></i>
    This tally shows vote counts per candidate per area. Voter identities are never stored or displayed — ballot secrecy is maintained.
</div>

<?php include __DIR__ . '/../views/shared/layout_bottom.php'; ?>