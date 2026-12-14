<?php
require_once __DIR__ . '/../config/bootstrap.php';
AccessControl::require('admin');

$ctrl = new AdminController();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::check();
    $a = $_POST['action'] ?? '';
    if ($a === 'add')    flash_result($ctrl->addArea($_POST));
    if ($a === 'remove') flash_result($ctrl->removeArea((int)($_POST['area_id'] ?? 0)));
    redirect('admin/areas.php');
}

$areas = (new AreaModel())->getWithCounts();
$divisions = array_values(array_unique(array_column($areas, 'division')));
$byDiv = [];
foreach ($areas as $a) { $byDiv[$a['division']][] = $a; }

$pageName  = 'Constituencies';
$pageIntro = count($areas) . ' constituencies in ' . count($divisions) . ' divisions. A voter belongs to exactly one.';
include __DIR__ . '/../views/shared/layout_top.php';
?>

<div class="grid grid-main">
    <div class="stack">
    <?php foreach ($byDiv as $division => $rows): ?>
        <div class="card card-flush">
            <div class="card-head"><h3><?= e($division) ?></h3><span class="pill"><?= count($rows) ?></span></div>
            <div class="table-wrap">
            <table class="table stack">
                <thead><tr><th>Constituency</th><th class="right">Voters</th><th class="right">Verified</th><th class="right">Candidates</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($rows as $a): $inUse = (int)$a['voter_count'] > 0 || (int)$a['candidate_count'] > 0; ?>
                    <tr>
                        <?= td('Constituency', '<strong>' . e($a['name']) . '</strong>', 'cell-lead') ?>
                        <?= td('Voters', (int)$a['voter_count'], 'right') ?>
                        <?= td('Verified', (int)$a['verified_count'], 'right') ?>
                        <?= td('Candidates', (int)$a['candidate_count'] ?: '<span class="muted">none</span>', 'right') ?>
                        <?= td('', $inUse ? '<span class="small muted">In use</span>'
                            : '<form method="POST" data-confirm="Remove ' . e($a['name']) . '?" data-confirm-title="Remove constituency?" data-confirm-label="Remove" data-confirm-tone="danger">' . Csrf::field()
                              . '<input type="hidden" name="action" value="remove"><input type="hidden" name="area_id" value="' . (int)$a['area_id'] . '">'
                              . '<button class="btn btn-ghost btn-sm" type="submit" aria-label="Remove ' . e($a['name']) . '">' . icon('trash') . '</button></form>', 'right') ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        </div>
    <?php endforeach; ?>
    </div>

    <aside>
        <div class="card" style="position:sticky;top:76px">
            <div class="card-head"><h2>Add a constituency</h2></div>
            <div class="card-body">
                <form method="POST" data-once>
                    <?= Csrf::field() ?><input type="hidden" name="action" value="add">
                    <div class="field"><label class="label" for="a-name">Name</label><input class="input" id="a-name" name="name" placeholder="Dhaka-21" required></div>
                    <div class="field"><label class="label" for="a-div">Division</label>
                        <input class="input" id="a-div" name="division" list="divisions" required>
                        <datalist id="divisions"><?php foreach ($divisions as $d): ?><option value="<?= e($d) ?>"><?php endforeach; ?></datalist>
                    </div>
                    <button class="btn btn-primary btn-block" type="submit"><?= icon('plus') ?>Add constituency</button>
                </form>
                <p class="hint mt-1">A constituency that has voters or candidates cannot be removed.</p>
            </div>
        </div>
    </aside>
</div>

<?php include __DIR__ . '/../views/shared/layout_bottom.php'; ?>
