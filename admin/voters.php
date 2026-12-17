<?php
require_once __DIR__ . '/../config/bootstrap.php';
AccessControl::require('admin');

$ctrl = new AdminController();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::check();
    $a = $_POST['action'] ?? '';
    $uid = (int)($_POST['user_id'] ?? 0);
    if ($a === 'assign_mod') flash_result($ctrl->assignModerator($uid));
    if ($a === 'revoke_mod') flash_result($ctrl->revokeModerator($uid));
    redirect('admin/voters.php?' . http_build_query(array_filter(['status' => $_POST['return_status'] ?? '', 'q' => $_POST['return_q'] ?? '', 'page' => $_POST['return_page'] ?? ''])));
}

$filters = ['q' => trim($_GET['q'] ?? ''), 'status' => $_GET['status'] ?? '', 'area_id' => (int)($_GET['area_id'] ?? 0)];
$page    = max(1, (int)($_GET['page'] ?? 1));
$data    = (new UserModel())->search($filters, $page, 15);
$areas   = (new AreaModel())->getAll();
$counts  = (new UserModel())->counts();
$qs = fn(array $over) => '?' . http_build_query(array_filter(array_merge(['status' => $filters['status'], 'q' => $filters['q'], 'area_id' => $filters['area_id'] ?: ''], $over), fn($v) => $v !== '' && $v !== null));

$tabs = ['' => ['Everyone', $counts['total']], 'verified' => ['Verified', $counts['verified']], 'unverified' => ['Unverified', $counts['unverified']],
         'moderator' => ['Moderators', $counts['moderators']], 'banned' => ['Banned', $counts['banned']], 'voted' => ['Voted', (new VoteModel())->countVotes()]];

$pageName  = 'People';
$pageIntro = 'Promote verified voters to moderator, or take the role away.';
include __DIR__ . '/../views/shared/layout_top.php';
?>

<nav class="tabs" aria-label="Groups">
    <?php foreach ($tabs as $key => [$label, $n]): ?>
        <a class="tab <?= $filters['status'] === (string)$key ? 'is-active' : '' ?>" href="<?= e($qs(['status' => $key, 'page' => ''])) ?>"><?= e($label) ?><span class="tab-count"><?= (int)$n ?></span></a>
    <?php endforeach; ?>
</nav>

<div class="card card-flush">
    <form class="toolbar" method="GET">
        <input type="hidden" name="status" value="<?= e($filters['status']) ?>">
        <div class="input-icon"><?= icon('search') ?><input class="input" type="search" name="q" value="<?= e($filters['q']) ?>" placeholder="Search name, email or National ID" aria-label="Search people"></div>
        <select class="select" name="area_id" aria-label="Constituency" data-autosubmit>
            <option value="0">All constituencies</option>
            <?php foreach ($areas as $a): ?><option value="<?= (int)$a['area_id'] ?>" <?= $filters['area_id'] === (int)$a['area_id'] ? 'selected' : '' ?>><?= e($a['name']) ?></option><?php endforeach; ?>
        </select>
        <button class="btn" type="submit">Search</button>
    </form>
    <div class="table-wrap">
    <table class="table stack">
        <thead><tr><th>Person</th><th>National ID</th><th>Constituency</th><th>Status</th><th>Role</th><th></th></tr></thead>
        <tbody>
        <?php if (!$data['rows']): ?><tr><td colspan="6"><div class="empty" style="padding:28px"><h3>No one matches</h3></div></td></tr><?php endif; ?>
        <?php foreach ($data['rows'] as $u): ?>
            <tr>
                <?= td('Person', '<div class="cell-person">' . avatar($u['full_name'], '', '', 'sm') . '<div><div class="name">' . e($u['full_name']) . '</div><div class="sub">' . e($u['email']) . '</div></div></div>', 'cell-lead') ?>
                <?= td('National ID', '<span class="mono">' . e(mask_nid($u['national_id'])) . '</span>') ?>
                <?= td('Constituency', e($u['area_name'] ?? '-')) ?>
                <?= td('Status', ($u['is_banned'] ? pill('Banned', 'red') : ($u['verification_status'] === 'verified' ? pill('Verified', 'green') : pill('Unverified', 'amber'))) . ($u['has_voted'] ? ' ' . pill('Voted', 'blue') : '')) ?>
                <?= td('Role', $u['role'] === 'moderator' ? pill('Moderator', 'ink') : '<span class="muted">Voter</span>') ?>
                <?php
                $hidden = Csrf::field() . '<input type="hidden" name="user_id" value="' . (int)$u['user_id'] . '"><input type="hidden" name="return_status" value="' . e($filters['status']) . '"><input type="hidden" name="return_q" value="' . e($filters['q']) . '"><input type="hidden" name="return_page" value="' . (int)$data['page'] . '">';
                if ($u['role'] === 'moderator') {
                    $act = '<form method="POST" data-confirm="Remove the moderator role from ' . e($u['full_name']) . '?" data-confirm-title="Revoke moderator?" data-confirm-label="Revoke" data-confirm-tone="danger">' . $hidden . '<input type="hidden" name="action" value="revoke_mod"><button class="btn btn-sm" type="submit">Revoke</button></form>';
                } elseif ($u['verification_status'] === 'verified' && !$u['is_banned']) {
                    $act = '<form method="POST" data-confirm="Make ' . e($u['full_name']) . ' a moderator? They will be able to see voter details and review appeals." data-confirm-title="Make moderator?" data-confirm-label="Make moderator">' . $hidden . '<input type="hidden" name="action" value="assign_mod"><button class="btn btn-sm" type="submit">Make moderator</button></form>';
                } else { $act = '<span class="muted small">-</span>'; }
                echo td('', $act, 'right'); ?>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <div class="pager">
        <span>Page <?= $data['page'] ?> of <?= $data['pages'] ?> (<?= number_format($data['total']) ?> people)</span>
        <span class="row">
            <?php if ($data['page'] > 1): ?><a class="btn btn-sm" href="<?= e($qs(['page' => $data['page'] - 1])) ?>">Previous</a><?php endif; ?>
            <?php if ($data['page'] < $data['pages']): ?><a class="btn btn-sm" href="<?= e($qs(['page' => $data['page'] + 1])) ?>">Next</a><?php endif; ?>
        </span>
    </div>
</div>

<?php include __DIR__ . '/../views/shared/layout_bottom.php'; ?>
