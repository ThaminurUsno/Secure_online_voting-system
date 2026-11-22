<?php
require_once __DIR__ . '/../config/bootstrap.php';
AccessControl::require('admin');
AccessControl::checkTimeout();

$adminCtrl      = new AdminController();
$candidateModel = new CandidateModel();
$partyModel     = new PartyModel();
$areaModel      = new AreaModel();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'add') {
        $result = $adminCtrl->addCandidate($_POST, $_FILES);
    } elseif ($action === 'remove') {
        $result = $adminCtrl->removeCandidate((int)($_POST['candidate_id'] ?? 0));
    }
    if (isset($result)) {
        $_SESSION[$result['success'] ? 'flash_success' : 'flash_error'] = $result['message'];
    }
    header('Location: ' . APP_URL . '/admin/candidates.php');
    exit;
}

$candidates    = $candidateModel->getAll();
$parties       = $partyModel->getAll();
$areasGrouped  = $areaModel->getGroupedByDivision();
$totalVotes    = $candidateModel->getTotalVotes();

$pageName = 'Candidate Management';
$role = 'admin';
include __DIR__ . '/../views/shared/layout_top.php';
?>

<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px">
    <div>
        <h2 style="font-size:1.4rem">Candidate Management</h2>
        <p class="text-muted text-sm"><?= ELECTION_NAME ?></p>
    </div>
    <?php if (empty($parties)): ?>
        <a href="<?= APP_URL ?>/admin/parties.php" class="btn btn-outline">
            <i class="fa-solid fa-flag"></i> Register Parties First
        </a>
    <?php else: ?>
        <button class="btn btn-primary" onclick="document.getElementById('add-modal').classList.remove('hidden')">
            <i class="fa-solid fa-user-plus"></i> Add Candidate
        </button>
    <?php endif; ?>
</div>

<?php if (empty($parties)): ?>
<div class="alert alert-warning">
    <i class="fa-solid fa-triangle-exclamation"></i>
    No parties registered yet. <a href="<?= APP_URL ?>/admin/parties.php" class="btn btn-sm btn-outline" style="margin-left:8px">Register a Party</a>
</div>
<?php endif; ?>

<!-- Add Candidate Modal -->
<div id="add-modal" class="hidden" style="position:fixed;inset:0;background:rgba(0,0,0,0.5);z-index:200;display:flex;align-items:center;justify-content:center;">
    <div class="card fade-in" style="width:520px;max-height:90vh;overflow-y:auto;">
        <div class="card-header">
            <h3>Add New Candidate</h3>
            <button class="btn btn-ghost btn-sm" onclick="document.getElementById('add-modal').classList.add('hidden')">✕</button>
        </div>
        <div class="card-body">
            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="action" value="add">
                <div class="form-group">
                    <label class="form-label">Full Name *</label>
                    <input type="text" name="name" class="form-control" required placeholder="Candidate's full name">
                </div>
                <div class="form-group">
                    <label class="form-label">Political Party *</label>
                    <select name="party_id" class="form-control" required>
                        <option value="">— Select Party —</option>
                        <?php foreach ($parties as $p): ?>
                            <option value="<?= $p['party_id'] ?>"><?= htmlspecialchars($p['name']) ?> (<?= htmlspecialchars($p['abbreviation']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Constituency / Area *</label>
                    <select name="area_id" class="form-control" required>
                        <option value="">— Select Area —</option>
                        <?php foreach ($areasGrouped as $division => $areas): ?>
                            <optgroup label="<?= htmlspecialchars($division) ?> Division">
                                <?php foreach ($areas as $a): ?>
                                    <option value="<?= $a['area_id'] ?>"><?= htmlspecialchars($a['name']) ?></option>
                                <?php endforeach; ?>
                            </optgroup>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Biography</label>
                    <textarea name="bio" class="form-control" placeholder="Brief candidate biography..."></textarea>
                </div>
                <div class="form-group">
                    <label class="form-label">Photo (optional)</label>
                    <input type="file" name="photo" class="form-control" accept="image/*">
                </div>
                <div style="display:flex;gap:10px">
                    <button type="submit" class="btn btn-primary">Add Candidate</button>
                    <button type="button" class="btn btn-ghost" onclick="document.getElementById('add-modal').classList.add('hidden')">Cancel</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Candidates Table -->
<div class="card">
    <div class="card-header">
        <h3>All Candidates (<?= count($candidates) ?>)</h3>
        <span class="badge badge-gold">Total Votes: <?= $totalVotes ?></span>
    </div>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Candidate</th>
                    <th>Party</th>
                    <th>Area</th>
                    <th>Division</th>
                    <th>Votes</th>
                    <th>Share</th>
                    <th>Added</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($candidates)): ?>
                    <tr><td colspan="8" class="text-center text-muted" style="padding:30px">No candidates added yet.</td></tr>
                <?php endif; ?>
                <?php foreach ($candidates as $c): ?>
                    <?php $pct = $totalVotes > 0 ? round(($c['vote_count'] / $totalVotes) * 100, 1) : 0; ?>
                    <tr>
                        <td>
                            <div style="display:flex;align-items:center;gap:10px">
                                <div class="candidate-avatar" style="width:36px;height:36px;font-size:1rem;margin:0;flex-shrink:0;display:flex;align-items:center;justify-content:center;">
                                    <?php $photoUrl = resolveCandidatePhotoUrl($c['photo_url']); ?>
                                    <?php if ($photoUrl): ?>
                                        <img src="<?= htmlspecialchars($photoUrl) ?>" alt="">
                                    <?php else: ?>
                                        <?= strtoupper($c['name'][0]) ?>
                                    <?php endif; ?>
                                </div>
                                <strong><?= htmlspecialchars($c['name']) ?></strong>
                            </div>
                        </td>
                        <td>
                            <span class="badge" style="background:<?= htmlspecialchars($c['party_color'] ?? '#eee') ?>20;color:<?= htmlspecialchars($c['party_color'] ?? '#666') ?>">
                                <?= htmlspecialchars($c['party_abbr'] ?? $c['party'] ?? '—') ?>
                            </span>
                            <div style="font-size:0.75rem;color:var(--gray-400)"><?= htmlspecialchars($c['party_name'] ?? $c['party'] ?? '') ?></div>
                        </td>
                        <td><?= htmlspecialchars($c['area_name'] ?? $c['constituency'] ?? '—') ?></td>
                        <td><small class="text-muted"><?= htmlspecialchars($c['division'] ?? '—') ?></small></td>
                        <td><span class="mono font-bold"><?= $c['vote_count'] ?></span></td>
                        <td>
                            <div class="progress-wrap" style="width:70px">
                                <div class="progress-bar" data-width="<?= $pct ?>" style="width:0"></div>
                            </div>
                            <small><?= $pct ?>%</small>
                        </td>
                        <td><small class="text-muted"><?= date('M d, Y', strtotime($c['added_at'])) ?></small></td>
                        <td>
                            <form method="POST" style="display:inline"
                                  onsubmit="return confirm('Remove <?= htmlspecialchars(addslashes($c['name'])) ?>?<?= $c['vote_count'] > 0 ? ' This candidate has ' . $c['vote_count'] . ' votes!' : '' ?>')">
                                <input type="hidden" name="action" value="remove">
                                <input type="hidden" name="candidate_id" value="<?= $c['candidate_id'] ?>">
                                <?php if ($c['vote_count'] > 0): ?>
                                    <input type="hidden" name="confirm_delete" value="1">
                                <?php endif; ?>
                                <button type="submit" class="btn btn-danger btn-sm">🗑 Remove</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include __DIR__ . '/../views/shared/layout_bottom.php'; ?>