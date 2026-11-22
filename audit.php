<?php
require_once __DIR__ . '/../config/bootstrap.php';
AccessControl::require('admin');
AccessControl::checkTimeout();

$adminCtrl = new AdminController();
$page = max(1, (int)($_GET['page'] ?? 1));
$data = $adminCtrl->getAuditLogs($page, 30);

$pageName = 'Audit Logs';
$role = 'admin';
include __DIR__ . '/../views/shared/layout_top.php';
?>

<div class="mb-6">
    <h2 style="font-size:1.4rem">Audit Logs</h2>
    <p class="text-muted text-sm">Immutable record of all system actions — <?= number_format($data['total']) ?> total entries</p>
</div>

<div class="alert alert-warning" style="margin-bottom:20px">
     Audit log entries are <strong>insert-only</strong>. No user, including the administrator, can modify or delete any entry.
</div>

<div class="card">
    <div class="card-header">
        <h3>System Activity Log</h3>
        <span class="badge badge-gray">Page <?= $data['page'] ?> of <?= $data['total_pages'] ?></span>
    </div>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>#</th>
                    <th>Timestamp</th>
                    <th>Action Type</th>
                    <th>Actor Role</th>
                    <th>Actor ID</th>
                    <th>Description</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($data['logs'] as $log): ?>
                    <tr>
                        <td><span class="mono text-muted" style="font-size:0.75rem"><?= $log['log_id'] ?></span></td>
                        <td><span class="mono" style="font-size:0.78rem"><?= date('Y-m-d H:i:s', strtotime($log['timestamp'])) ?></span></td>
                        <td>
                            <?php
                            $badgeClass = match(true) {
                                str_contains($log['action_type'], 'VOTE') => 'badge-gold',
                                str_contains($log['action_type'], 'BAN') || str_contains($log['action_type'], 'REMOVE') => 'badge-red',
                                str_contains($log['action_type'], 'LOGIN') || str_contains($log['action_type'], 'LOGOUT') => 'badge-gray',
                                default => 'badge-green'
                            };
                            ?>
                            <span class="badge <?= $badgeClass ?>"><?= htmlspecialchars($log['action_type']) ?></span>
                        </td>
                        <td><span class="badge badge-gray"><?= htmlspecialchars($log['actor_role']) ?></span></td>
                        <td><span class="mono text-muted" style="font-size:0.78rem"><?= $log['actor_id'] ?? '—' ?></span></td>
                        <td style="font-size:0.85rem"><?= htmlspecialchars($log['description']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <!-- Pagination -->
    <?php if ($data['total_pages'] > 1): ?>
        <div class="card-body" style="display:flex;gap:8px;justify-content:center">
            <?php for ($i = 1; $i <= $data['total_pages']; $i++): ?>
                <a href="?page=<?= $i ?>" class="btn <?= $i === $page ? 'btn-primary' : 'btn-ghost' ?> btn-sm"><?= $i ?></a>
            <?php endfor; ?>
        </div>
    <?php endif; ?>
</div>

<?php include __DIR__ . '/../views/shared/layout_bottom.php'; ?>
