<?php
require_once __DIR__ . '/../config/bootstrap.php';
AccessControl::require('moderator');

$modId = (int)$_SESSION['user_data']['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::check();
    if (($_POST['action'] ?? '') === 'ban') {
        flash_result((new ModeratorController())->banVoter((int)($_POST['user_id'] ?? 0), $modId, trim($_POST['reason'] ?? '')));
    }
    redirect('moderator/voters.php?' . http_build_query(array_filter([
        'status' => $_POST['return_status'] ?? '', 'q' => $_POST['return_q'] ?? '', 'page' => $_POST['return_page'] ?? '',
    ])));
}

(new RiskService())->refreshStale();

$filters = [
    'q'      => trim($_GET['q'] ?? ''),
    'status' => $_GET['status'] ?? '',
    'area_id'=> (int)($_GET['area_id'] ?? 0),
];
$page   = max(1, (int)($_GET['page'] ?? 1));
$data   = (new UserModel())->search($filters, $page, 12);
$areas  = (new AreaModel())->getAll();
$counts = (new UserModel())->counts();
$rc     = (new RiskModel())->counts();

$tabs = [
    ''           => ['All', $counts['total']],
    'unverified' => ['Unverified', $counts['unverified']],
    'verified'   => ['Verified', $counts['verified']],
    'flagged'    => ['Flagged', $rc['high_open'] + $rc['medium_open']],
    'banned'     => ['Banned', $counts['banned']],
];
$qs = fn(array $over) => '?' . http_build_query(array_filter(array_merge(['status' => $filters['status'], 'q' => $filters['q'], 'area_id' => $filters['area_id'] ?: ''], $over), fn($v) => $v !== '' && $v !== null));

$pageName  = 'Voters';
$pageIntro = 'Voter names and emails are visible to you; ballots never are.';
include __DIR__ . '/../views/shared/layout_top.php';
?>

<nav class="tabs" aria-label="Voter groups">
    <?php foreach ($tabs as $key => [$label, $n]): ?>
        <a class="tab <?= $filters['status'] === (string)$key ? 'is-active' : '' ?>" href="<?= e($qs(['status' => $key, 'page' => ''])) ?>"><?= e($label) ?><span class="tab-count"><?= (int)$n ?></span></a>
    <?php endforeach; ?>
</nav>

<div class="card card-flush">
    <form class="toolbar" method="GET">
        <input type="hidden" name="status" value="<?= e($filters['status']) ?>">
        <div class="input-icon"><?= icon('search') ?><input class="input" type="search" name="q" value="<?= e($filters['q']) ?>" placeholder="Search name, email or National ID" aria-label="Search voters"></div>
        <select class="select" name="area_id" aria-label="Constituency" data-autosubmit>
            <option value="0">All constituencies</option>
            <?php foreach ($areas as $a): ?><option value="<?= (int)$a['area_id'] ?>" <?= $filters['area_id'] === (int)$a['area_id'] ? 'selected' : '' ?>><?= e($a['name']) ?></option><?php endforeach; ?>
        </select>
        <button class="btn" type="submit">Search</button>
    </form>

    <div class="table-wrap">
    <table class="table stack">
        <thead><tr><th>Voter</th><th>Constituency</th><th>Status</th><th>Risk</th><th>Registered</th><th>Action</th></tr></thead>
        <tbody>
        <?php if (!$data['rows']): ?><tr><td colspan="6"><div class="empty" style="padding:28px"><h3>No voters match</h3><p>Try a different search or group.</p></div></td></tr><?php endif; ?>
        <?php foreach ($data['rows'] as $u):
            $hours = (time() - strtotime($u['registered_at'])) / 3600;
            $canBan = $u['role'] === 'voter' && !$u['is_banned'] && !$u['has_voted']
                && ($u['verification_status'] === 'unverified' || in_array($u['risk_level'], ['medium', 'high'], true)); ?>
            <tr>
                <?= td('Voter', '<div class="cell-person">' . avatar($u['full_name'], '', '', 'sm') . '<div><div class="name">' . e($u['full_name']) . '</div><div class="sub">' . e($u['email']) . '</div></div></div>', 'cell-lead') ?>
                <?= td('Constituency', e($u['area_name'] ?? '-')) ?>
                <?= td('Status',
                    ($u['is_banned'] ? pill('Banned', 'red') : ($u['verification_status'] === 'verified' ? pill('Verified', 'green') : pill('Unverified', 'amber')))
                    . ($u['role'] === 'moderator' ? ' ' . pill('Moderator', 'ink') : '')
                    . ($u['has_voted'] ? ' ' . pill('Voted', 'blue') : '')
                    . (!$u['is_banned'] && $u['verification_status'] === 'unverified' && $hours >= BAN_WINDOW_HOURS ? ' ' . pill('Past ' . BAN_WINDOW_HOURS . ' h', 'red') : '')) ?>
                <?= td('Risk', $u['risk_level'] ? risk_meter((float)$u['risk_score'], $u['risk_level'], true) : '<span class="muted">-</span>') ?>
                <?= td('Registered', e(time_ago($u['registered_at']))) ?>
                <?= td('Action', $canBan
                    ? '<form method="POST" class="actions" data-confirm="Ban ' . e($u['full_name']) . '? They will only be able to send an appeal." data-confirm-title="Ban this voter?" data-confirm-label="Ban voter" data-confirm-tone="danger">'
                      . Csrf::field() . '<input type="hidden" name="action" value="ban"><input type="hidden" name="user_id" value="' . (int)$u['user_id'] . '">'
                      . '<input type="hidden" name="return_status" value="' . e($filters['status']) . '"><input type="hidden" name="return_q" value="' . e($filters['q']) . '"><input type="hidden" name="return_page" value="' . (int)$data['page'] . '">'
                      . '<select class="select" name="reason" aria-label="Reason" style="width:auto;padding:5px 8px;font-size:.84rem"><option>Email not verified in time</option><option>Unusual activity</option><option>Duplicate or false registration</option></select>'
                      . '<button class="btn btn-outline-danger btn-sm" type="submit">' . icon('ban') . 'Ban</button></form>'
                    : '<span class="muted small">-</span>') ?>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>

    <div class="pager">
        <span>Showing page <?= $data['page'] ?> of <?= $data['pages'] ?> (<?= number_format($data['total']) ?> voters)</span>
        <span class="row">
            <?php if ($data['page'] > 1): ?><a class="btn btn-sm" href="<?= e($qs(['page' => $data['page'] - 1])) ?>">Previous</a><?php endif; ?>
            <?php if ($data['page'] < $data['pages']): ?><a class="btn btn-sm" href="<?= e($qs(['page' => $data['page'] + 1])) ?>">Next</a><?php endif; ?>
        </span>
    </div>
</div>

<?php include __DIR__ . '/../views/shared/layout_bottom.php'; ?>
