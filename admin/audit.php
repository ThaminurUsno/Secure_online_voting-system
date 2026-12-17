<?php
require_once __DIR__ . '/../config/bootstrap.php';
AccessControl::require('admin');

$ctrl = new AdminController();
$filters = ['action' => trim($_GET['action'] ?? ''), 'role' => trim($_GET['role'] ?? ''), 'q' => trim($_GET['q'] ?? '')];
$page = max(1, (int)($_GET['page'] ?? 1));

// CSV export of the current filter, before any HTML is sent
if (isset($_GET['export'])) {
    $all = $ctrl->getAuditLogs(1, 100000, $filters)['logs'];
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="audit_trail_' . date('Ymd_His') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['log_id', 'timestamp', 'actor_role', 'actor_id', 'action_type', 'description', 'prev_hash', 'entry_hash']);
    foreach ($all as $r) {
        fputcsv($out, [$r['log_id'], $r['timestamp'], $r['actor_role'], $r['actor_id'], $r['action_type'], $r['description'], $r['prev_hash'], $r['entry_hash']]);
    }
    fclose($out);
    exit;
}

$chain = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::check();
    if (($_POST['action'] ?? '') === 'verify') {
        $chain = AuditLogger::verifyChain();
    }
}

$data  = $ctrl->getAuditLogs($page, 25, $filters);
$types = $ctrl->auditActionTypes();
$qs = fn(array $over) => '?' . http_build_query(array_filter(array_merge($filters, $over), fn($v) => $v !== '' && $v !== null));

$pageName  = 'Audit trail';
$pageIntro = 'Append-only and hash-chained. Each entry carries the hash of the one before it.';
$pageActions = '<form method="POST">' . Csrf::field() . '<input type="hidden" name="action" value="verify"><button class="btn" type="submit">' . icon('shield') . 'Verify integrity</button></form>'
             . '<a class="btn" href="' . e($qs(['export' => 1])) . '">' . icon('download') . 'Export CSV</a>';
include __DIR__ . '/../views/shared/layout_top.php';
?>

<?php if ($chain): ?>
    <?php if ($chain['ok']): ?>
        <div class="alert alert-success"><?= icon('shield') ?><div><strong>Chain intact.</strong> All <?= number_format($chain['checked']) ?> entries match their hashes. No entry has been edited or removed.
            <div class="small mono mt-1" style="word-break:break-all">Head: <?= e($chain['head'] ?? '') ?></div></div></div>
    <?php else: ?>
        <div class="alert alert-danger"><?= icon('alert') ?><div><strong>The chain is broken at entry #<?= (int)$chain['broken_at'] ?>.</strong> That entry, or one before it, was changed or deleted outside the application. Investigate before trusting this log.</div></div>
    <?php endif; ?>
<?php endif; ?>

<div class="card card-flush">
    <form class="toolbar" method="GET">
        <div class="input-icon"><?= icon('search') ?><input class="input" type="search" name="q" value="<?= e($filters['q']) ?>" placeholder="Search descriptions" aria-label="Search"></div>
        <select class="select" name="action" aria-label="Action" data-autosubmit>
            <option value="">All actions</option>
            <?php foreach ($types as $t): ?><option value="<?= e($t) ?>" <?= $filters['action'] === $t ? 'selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?>
        </select>
        <select class="select" name="role" aria-label="Actor" data-autosubmit>
            <option value="">All actors</option>
            <?php foreach (['admin', 'moderator', 'voter', 'system'] as $r): ?><option value="<?= $r ?>" <?= $filters['role'] === $r ? 'selected' : '' ?>><?= ucfirst($r) ?></option><?php endforeach; ?>
        </select>
        <button class="btn" type="submit">Filter</button>
    </form>
    <div class="table-wrap">
    <table class="table stack">
        <thead><tr><th>#</th><th>When</th><th>Actor</th><th>Action</th><th>Details</th><th>Hash</th></tr></thead>
        <tbody>
        <?php if (!$data['logs']): ?><tr><td colspan="6"><div class="empty" style="padding:28px"><h3>No entries match</h3></div></td></tr><?php endif; ?>
        <?php foreach ($data['logs'] as $l): ?>
            <tr>
                <?= td('#', '<span class="mono">' . (int)$l['log_id'] . '</span>', 'cell-lead') ?>
                <?= td('When', '<span class="nowrap">' . e(fmt_datetime($l['timestamp'])) . '</span>') ?>
                <?= td('Actor', pill(ucfirst($l['actor_role']), ['admin' => 'ink', 'moderator' => 'blue', 'voter' => 'green'][$l['actor_role']] ?? 'gray') . ($l['actor_id'] ? ' <span class="small muted">#' . (int)$l['actor_id'] . '</span>' : '')) ?>
                <?= td('Action', '<span class="mono">' . e($l['action_type']) . '</span>') ?>
                <?= td('Details', e($l['description'])) ?>
                <?= td('Hash', '<span class="mono muted" title="' . e($l['entry_hash']) . '">' . e(substr($l['entry_hash'], 0, 10)) . '</span>') ?>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <div class="pager">
        <span>Page <?= $data['page'] ?> of <?= $data['total_pages'] ?> (<?= number_format($data['total']) ?> entries)</span>
        <span class="row">
            <?php if ($data['page'] > 1): ?><a class="btn btn-sm" href="<?= e($qs(['page' => $data['page'] - 1])) ?>">Newer</a><?php endif; ?>
            <?php if ($data['page'] < $data['total_pages']): ?><a class="btn btn-sm" href="<?= e($qs(['page' => $data['page'] + 1])) ?>">Older</a><?php endif; ?>
        </span>
    </div>
</div>

<?php include __DIR__ . '/../views/shared/layout_bottom.php'; ?>
