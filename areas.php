<?php
require_once __DIR__ . '/../config/bootstrap.php';
AccessControl::require('admin');
AccessControl::checkTimeout();

$adminCtrl = new AdminController();
$areaModel = new AreaModel();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'add') {
        $result = $adminCtrl->addArea($_POST);
    } elseif ($action === 'remove') {
        $result = $adminCtrl->removeArea((int)($_POST['area_id'] ?? 0));
    }
    if (isset($result)) {
        $_SESSION[$result['success'] ? 'flash_success' : 'flash_error'] = $result['message'];
    }
    header('Location: ' . APP_URL . '/admin/areas.php');
    exit;
}

$areas = $areaModel->getAll();

$pageName = 'Area Management';
$role = 'admin';
include __DIR__ . '/../views/shared/layout_top.php';
?>

<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px">
    <div>
        <h2 style="font-size:1.4rem">Area & Constituency Management</h2>
        <p class="text-muted text-sm">Manage election areas before adding candidates</p>
    </div>
    <button class="btn btn-primary" onclick="document.getElementById('add-area-modal').classList.remove('hidden')">
        <i class="fa-solid fa-plus"></i> Add Area
    </button>
</div>

<!-- Add Area Modal -->
<div id="add-area-modal" class="hidden" style="position:fixed;inset:0;background:rgba(0,0,0,0.5);z-index:200;display:flex;align-items:center;justify-content:center;">
    <div class="card fade-in" style="width:400px">
        <div class="card-header">
            <h3>Add New Area</h3>
            <button class="btn btn-ghost btn-sm" onclick="document.getElementById('add-area-modal').classList.add('hidden')">✕</button>
        </div>
        <div class="card-body">
            <form method="POST">
                <input type="hidden" name="action" value="add">
                <div class="form-group">
                    <label class="form-label">Constituency Name *</label>
                    <input type="text" name="name" class="form-control" required placeholder="e.g. Dhaka-17">
                </div>
                <div class="form-group">
                    <label class="form-label">Division *</label>
                    <select name="division" class="form-control" required>
                        <option value="">Select Division...</option>
                        <option value="Dhaka">Dhaka</option>
                        <option value="Chattogram">Chattogram</option>
                        <option value="Rajshahi">Rajshahi</option>
                        <option value="Khulna">Khulna</option>
                        <option value="Barishal">Barishal</option>
                        <option value="Sylhet">Sylhet</option>
                        <option value="Rangpur">Rangpur</option>
                        <option value="Mymensingh">Mymensingh</option>
                    </select>
                </div>
                <div style="display:flex;gap:10px;margin-top:20px">
                    <button type="submit" class="btn btn-primary">Save Area</button>
                    <button type="button" class="btn btn-ghost" onclick="document.getElementById('add-area-modal').classList.add('hidden')">Cancel</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Areas Table -->
<div class="card">
    <div class="card-header">
        <h3>Registered Areas (<?= count($areas) ?>)</h3>
    </div>
    <?php if (empty($areas)): ?>
        <div class="card-body text-center text-muted" style="padding:40px">
            No areas registered yet. Add an area to start adding candidates.
        </div>
    <?php else: ?>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Constituency</th>
                    <th>Division</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($areas as $a): ?>
                <tr>
                    <td>
                        <strong><i class="fa-solid fa-map-pin" style="color:var(--green);margin-right:8px"></i> <?= htmlspecialchars($a['name']) ?></strong>
                    </td>
                    <td>
                        <?= htmlspecialchars($a['division']) ?>
                    </td>
                    <td style="width:100px">
                        <form method="POST" style="display:inline"
                              onsubmit="return confirm('Remove area \'<?= htmlspecialchars(addslashes($a['name'])) ?>\'? This will fail if there are candidates or users registered in this area.')">
                            <input type="hidden" name="action" value="remove">
                            <input type="hidden" name="area_id" value="<?= $a['area_id'] ?>">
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
document.getElementById('add-area-modal').classList.remove('hidden');
document.getElementById('add-area-modal').classList.add('hidden');
</script>

<?php include __DIR__ . '/../views/shared/layout_bottom.php'; ?>
