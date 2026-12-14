<?php
require_once __DIR__ . '/../config/bootstrap.php';
AccessControl::require('admin');

$ctrl  = new AdminController();
$model = new PartyModel();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::check();
    $a = $_POST['action'] ?? '';
    if ($a === 'add')    flash_result($ctrl->addParty($_POST));
    if ($a === 'update') flash_result($ctrl->updateParty((int)($_POST['party_id'] ?? 0), $_POST));
    if ($a === 'remove') flash_result($ctrl->removeParty((int)($_POST['party_id'] ?? 0)));
    redirect('admin/parties.php');
}

$parties = $model->getAll();
$edit    = isset($_GET['edit']) ? $model->findById((int)$_GET['edit']) : null;

$pageName  = 'Parties';
$pageIntro = 'Each party has a colour that appears on ballots and in results.';
include __DIR__ . '/../views/shared/layout_top.php';
?>

<div class="grid grid-main">
    <div class="card card-flush">
        <div class="table-wrap">
        <table class="table stack">
            <thead><tr><th>Party</th><th>Abbreviation</th><th class="right">Candidates</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($parties as $p): ?>
                <tr>
                    <?= td('Party', '<div class="cell-person"><span class="symbol" style="--c:' . e($p['color']) . ';width:36px;height:36px">' . e($p['abbreviation']) . '</span><div><div class="name">' . e($p['name']) . '</div>'
                        . ($p['description'] ? '<div class="sub">' . e($p['description']) . '</div>' : '') . '</div></div>', 'cell-lead') ?>
                    <?= td('Abbreviation', '<span class="mono">' . e($p['abbreviation']) . '</span>') ?>
                    <?= td('Candidates', (int)$p['candidate_count'], 'right') ?>
                    <?= td('', '<div class="actions" style="justify-content:flex-end"><a class="btn btn-ghost btn-sm" href="?edit=' . (int)$p['party_id'] . '" aria-label="Edit ' . e($p['name']) . '">' . icon('edit') . '</a>'
                        . ((int)$p['candidate_count'] === 0
                            ? '<form method="POST" data-confirm="Remove ' . e($p['name']) . '?" data-confirm-title="Remove party?" data-confirm-label="Remove" data-confirm-tone="danger">' . Csrf::field()
                              . '<input type="hidden" name="action" value="remove"><input type="hidden" name="party_id" value="' . (int)$p['party_id'] . '"><button class="btn btn-ghost btn-sm" type="submit" aria-label="Remove ' . e($p['name']) . '">' . icon('trash') . '</button></form>'
                            : '') . '</div>', 'right') ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    </div>

    <aside>
        <div class="card" style="position:sticky;top:76px">
            <div class="card-head"><h2><?= $edit ? 'Edit party' : 'Add a party' ?></h2><?php if ($edit): ?><a class="small" href="<?= url('admin/parties.php') ?>">Cancel</a><?php endif; ?></div>
            <div class="card-body">
                <form method="POST" data-once>
                    <?= Csrf::field() ?>
                    <input type="hidden" name="action" value="<?= $edit ? 'update' : 'add' ?>">
                    <?php if ($edit): ?><input type="hidden" name="party_id" value="<?= (int)$edit['party_id'] ?>"><?php endif; ?>
                    <div class="field"><label class="label" for="p-name">Full name</label><input class="input" id="p-name" name="name" value="<?= e($edit['name'] ?? '') ?>" required></div>
                    <div class="form-grid">
                        <div class="field"><label class="label" for="p-abbr">Abbreviation</label><input class="input" id="p-abbr" name="abbreviation" maxlength="10" value="<?= e($edit['abbreviation'] ?? '') ?>" required></div>
                        <div class="field"><label class="label" for="p-color">Colour</label><input id="p-color" type="color" name="color" value="<?= e($edit['color'] ?? '#0E7C4A') ?>"></div>
                    </div>
                    <div class="field"><label class="label" for="p-desc">Description</label><textarea class="textarea" id="p-desc" name="description" style="min-height:80px"><?= e($edit['description'] ?? '') ?></textarea></div>
                    <button class="btn btn-primary btn-block" type="submit"><?= $edit ? 'Save changes' : icon('plus') . 'Add party' ?></button>
                </form>
            </div>
        </div>
    </aside>
</div>

<?php include __DIR__ . '/../views/shared/layout_bottom.php'; ?>
