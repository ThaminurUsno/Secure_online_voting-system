<?php
require_once __DIR__ . '/../config/bootstrap.php';
AccessControl::require('admin');
AccessControl::checkTimeout();

$adminCtrl  = new AdminController();
$partyModel = new PartyModel();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'add') {
        $result = $adminCtrl->addParty($_POST);
    } elseif ($action === 'remove') {
        $result = $adminCtrl->removeParty((int)($_POST['party_id'] ?? 0));
    }
    if (isset($result)) {
        $_SESSION[$result['success'] ? 'flash_success' : 'flash_error'] = $result['message'];
    }
    header('Location: ' . APP_URL . '/admin/parties.php');
    exit;
}

$parties = $partyModel->getAll();

$pageName = 'Party Management';
$role = 'admin';
include __DIR__ . '/../views/shared/layout_top.php';
?>

<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px">
    <div>
        <h2 style="font-size:1.4rem">Party Management</h2>
        <p class="text-muted text-sm">Register political parties before adding candidates</p>
    </div>
    <button class="btn btn-primary" onclick="document.getElementById('add-party-modal').classList.remove('hidden')">
        <i class="fa-solid fa-plus"></i> Add Party
    </button>
</div>

<!-- Add Party Modal -->
<div id="add-party-modal" class="hidden" style="position:fixed;inset:0;background:rgba(0,0,0,0.5);z-index:200;display:flex;align-items:center;justify-content:center;">
    <div class="card fade-in" style="width:480px">
        <div class="card-header">
            <h3>Register New Party</h3>
            <button class="btn btn-ghost btn-sm" onclick="document.getElementById('add-party-modal').classList.add('hidden')">✕</button>
        </div>
        <div class="card-body">
            <form method="POST">
                <input type="hidden" name="action" value="add">
                <div class="form-group">
                    <label class="form-label">Party Full Name *</label>
                    <input type="text" name="name" class="form-control" required placeholder="e.g. Awami League">
                </div>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px">
                    <div class="form-group">
                        <label class="form-label">Abbreviation *</label>
                        <input type="text" name="abbreviation" class="form-control" required placeholder="e.g. AL" maxlength="10" style="text-transform:uppercase">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Party Colour</label>
                        <div style="display:flex;gap:8px;align-items:center">
                            <input type="color" name="color" value="#006A4E" id="party-color-picker" style="width:44px;height:40px;border:none;cursor:pointer;border-radius:6px">
                            <input type="text" id="party-color-hex" value="#006A4E" class="form-control" style="font-family:monospace" oninput="document.getElementById('party-color-picker').value=this.value">
                        </div>
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label">Description</label>
                    <textarea name="description" class="form-control" placeholder="Brief party description..."></textarea>
                </div>
                <div style="display:flex;gap:10px">
                    <button type="submit" class="btn btn-primary">Register Party</button>
                    <button type="button" class="btn btn-ghost" onclick="document.getElementById('add-party-modal').classList.add('hidden')">Cancel</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Parties Table -->
<div class="card">
    <div class="card-header">
        <h3>Registered Parties (<?= count($parties) ?>)</h3>
    </div>
    <?php if (empty($parties)): ?>
        <div class="card-body text-center text-muted" style="padding:40px">
            No parties registered yet. Add a party to start adding candidates.
        </div>
    <?php else: ?>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Party</th>
                    <th>Abbreviation</th>
                    <th>Colour</th>
                    <th>Candidates</th>
                    <th>Description</th>
                    <th>Registered</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($parties as $p): ?>
                <tr>
                    <td>
                        <div style="display:flex;align-items:center;gap:10px">
                            <div style="width:10px;height:36px;border-radius:3px;background:<?= htmlspecialchars($p['color']) ?>"></div>
                            <strong><?= htmlspecialchars($p['name']) ?></strong>
                        </div>
                    </td>
                    <td>
                        <span class="badge" style="background:<?= htmlspecialchars($p['color']) ?>20;color:<?= htmlspecialchars($p['color']) ?>;border:1px solid <?= htmlspecialchars($p['color']) ?>40">
                            <?= htmlspecialchars($p['abbreviation']) ?>
                        </span>
                    </td>
                    <td>
                        <div style="display:flex;align-items:center;gap:6px">
                            <div style="width:20px;height:20px;border-radius:4px;background:<?= htmlspecialchars($p['color']) ?>;border:1px solid #ddd"></div>
                            <span class="mono text-muted" style="font-size:0.78rem"><?= htmlspecialchars($p['color']) ?></span>
                        </div>
                    </td>
                    <td><span class="mono font-bold"><?= $p['candidate_count'] ?></span></td>
                    <td style="font-size:0.82rem;max-width:200px"><?= htmlspecialchars(substr($p['description'] ?? '', 0, 60)) ?><?= strlen($p['description'] ?? '') > 60 ? '…' : '' ?></td>
                    <td><small class="text-muted"><?= date('M d, Y', strtotime($p['added_at'])) ?></small></td>
                    <td>
                        <form method="POST" style="display:inline"
                              onsubmit="return confirm('Remove party \'<?= htmlspecialchars(addslashes($p['name'])) ?>\'? This will fail if the party has candidates.')">
                            <input type="hidden" name="action" value="remove">
                            <input type="hidden" name="party_id" value="<?= $p['party_id'] ?>">
                            <button type="submit" class="btn btn-danger btn-sm">🗑 Remove</button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<script>
document.getElementById('party-color-picker').addEventListener('input', function() {
    document.getElementById('party-color-hex').value = this.value;
});
document.getElementById('add-party-modal').classList.remove('hidden');
document.getElementById('add-party-modal').classList.add('hidden');
</script>

<?php include __DIR__ . '/../views/shared/layout_bottom.php'; ?>