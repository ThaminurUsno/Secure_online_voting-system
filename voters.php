<?php
require_once __DIR__ . '/../config/bootstrap.php';
AccessControl::require('admin');
AccessControl::checkTimeout();

$adminCtrl = new AdminController();
$userModel  = new UserModel();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $userId = (int)($_POST['user_id'] ?? 0);
    if ($action === 'assign_mod') {
        $result = $adminCtrl->assignModerator($userId);
    } elseif ($action === 'revoke_mod') {
        $result = $adminCtrl->revokeModerator($userId);
    } elseif ($action === 'verify_otp') {
    $otp = trim($_POST['otp'] ?? '');
    
    // ADD THIS TEMPORARILY
    error_log("OTP received: '" . $otp . "' length: " . strlen($otp));
    
    $result = $voterCtrl->verifyOTP($userId, $otp);
    }
    if (isset($result)) {
        $_SESSION[$result['success'] ? 'flash_success' : 'flash_error'] = $result['message'];
    }
    header('Location: ' . APP_URL . '/admin/voters.php');
    exit;
}

$users = $userModel->getAllUsersForAdmin();
$pageName = 'Voter Management';
$role = 'admin';
include __DIR__ . '/../views/shared/layout_top.php';
?>

<div class="mb-6">
    <h2 style="font-size:1.4rem">Voter Management</h2>
    <p class="text-muted text-sm">Assign or revoke moderator privileges</p>
</div>

<div class="card">
    <div class="card-header">
        <h3>All Registered Voters (<?= count($users) ?>)</h3>
    </div>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Email</th>
                    <th>NID</th>
                    <th>Status</th>
                    <th>Role</th>
                    <th>Banned</th>
                    <th>Registered</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($users as $u): ?>
                    <tr>
                        <td><strong><?= htmlspecialchars($u['full_name']) ?></strong></td>
                        <td><small><?= htmlspecialchars($u['email']) ?></small></td>
                        <td><span class="mono" style="font-size:0.78rem"><?= htmlspecialchars($u['national_id']) ?></span></td>
                        <td>
                            <span class="badge <?= $u['verification_status'] === 'verified' ? 'badge-green' : 'badge-gray' ?>">
                                <?= $u['verification_status'] ?>
                            </span>
                        </td>
                        <td>
                            <span class="badge <?= $u['role'] === 'moderator' ? 'badge-gold' : 'badge-gray' ?>">
                                <?= $u['role'] ?>
                            </span>
                        </td>
                        <td>
                            <?php if ($u['is_banned']): ?>
                                <span class="badge badge-red">Banned</span>
                            <?php else: ?>
                                <span class="text-muted" style="font-size:0.75rem">—</span>
                            <?php endif; ?>
                        </td>
                        <td><small class="text-muted"><?= date('M d, Y', strtotime($u['registered_at'])) ?></small></td>
                        <td>
                            <?php if ($u['role'] === 'moderator'): ?>
                                <form method="POST" style="display:inline" onsubmit="return confirm('Revoke moderator from <?= htmlspecialchars(addslashes($u['full_name'])) ?>?')">
                                    <input type="hidden" name="action" value="revoke_mod">
                                    <input type="hidden" name="user_id" value="<?= $u['user_id'] ?>">
                                    <button type="submit" class="btn btn-ghost btn-sm">Revoke Mod</button>
                                </form>
                            <?php elseif ($u['verification_status'] === 'verified'): ?>
                                <form method="POST" style="display:inline" onsubmit="return confirm('Assign moderator to <?= htmlspecialchars(addslashes($u['full_name'])) ?>?')">
                                    <input type="hidden" name="action" value="assign_mod">
                                    <input type="hidden" name="user_id" value="<?= $u['user_id'] ?>">
                                    <button type="submit" class="btn btn-outline btn-sm">Assign Mod</button>
                                </form>
                            <?php else: ?>
                                <span class="text-muted" style="font-size:0.75rem">Must verify first</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include __DIR__ . '/../views/shared/layout_bottom.php'; ?>
