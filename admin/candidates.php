<?php
require_once __DIR__ . '/../config/bootstrap.php';
AccessControl::require('admin');

$ctrl  = new AdminController();
$model = new CandidateModel();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::check();
    $a = $_POST['action'] ?? '';
    if ($a === 'add')    flash_result($ctrl->addCandidate($_POST, $_FILES));
    if ($a === 'update') flash_result($ctrl->updateCandidate((int)($_POST['candidate_id'] ?? 0), $_POST, $_FILES));
    if ($a === 'remove') flash_result($ctrl->removeCandidate((int)($_POST['candidate_id'] ?? 0)));
    redirect('admin/candidates.php');
}

$parties = (new PartyModel())->getAll();
$areas   = (new AreaModel())->getAll();
$edit    = isset($_GET['edit']) ? $model->findById((int)$_GET['edit']) : null;
$editLocked = $edit && (int)$edit['vote_count'] > 0;

$fArea  = (int)($_GET['area_id'] ?? 0);
$fParty = (int)($_GET['party_id'] ?? 0);
$all    = $model->getAll();
$list   = array_values(array_filter($all, fn($c) => (!$fArea || (int)$c['area_id'] === $fArea) && (!$fParty || (int)$c['party_id'] === $fParty)));

$pageName  = 'Candidates';
$pageIntro = count($all) . ' candidates. Each party fields one candidate per constituency; independents may be several.';
include __DIR__ . '/../views/shared/layout_top.php';
?>

<div class="grid grid-main">
    <div class="card card-flush">
        <form class="toolbar" method="GET">
            <select class="select" name="area_id" aria-label="Constituency" data-autosubmit>
                <option value="0">All constituencies</option>
                <?php foreach ($areas as $a): ?><option value="<?= (int)$a['area_id'] ?>" <?= $fArea === (int)$a['area_id'] ? 'selected' : '' ?>><?= e($a['name']) ?></option><?php endforeach; ?>
            </select>
            <select class="select" name="party_id" aria-label="Party" data-autosubmit>
                <option value="0">All parties</option>
                <?php foreach ($parties as $p): ?><option value="<?= (int)$p['party_id'] ?>" <?= $fParty === (int)$p['party_id'] ? 'selected' : '' ?>><?= e($p['name']) ?></option><?php endforeach; ?>
            </select>
        </form>
        <?php if (!$list): ?>
            <div class="empty"><?= icon('users') ?><h3>No candidates match</h3><p>Add a candidate using the form.</p></div>
        <?php else: ?>
        <div class="table-wrap">
        <table class="table stack">
            <thead><tr><th>Candidate</th><th>Constituency</th><th>Party</th><th class="right">Ballots</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($list as $c): $locked = (int)$c['vote_count'] > 0; ?>
                <tr>
                    <?= td('Candidate', '<div class="cell-person">' . avatar($c['name'], resolveCandidatePhotoUrl($c['photo_url']), $c['party_color'], 'sm') . '<div class="name">' . e($c['name']) . '</div></div>', 'cell-lead') ?>
                    <?= td('Constituency', e($c['area_name'])) ?>
                    <?= td('Party', '<span class="pill" style="background:' . e($c['party_color']) . '1f;color:' . e($c['party_color']) . '">' . e($c['party_abbr']) . '</span>') ?>
                    <?= td('Ballots', (int)$c['vote_count'], 'right') ?>
                    <?= td('', '<div class="actions" style="justify-content:flex-end"><a class="btn btn-ghost btn-sm" href="?edit=' . (int)$c['candidate_id'] . '" aria-label="Edit ' . e($c['name']) . '">' . icon('edit') . '</a>'
                        . ($locked ? '' : '<form method="POST" data-confirm="Remove ' . e($c['name']) . '?" data-confirm-title="Remove candidate?" data-confirm-label="Remove" data-confirm-tone="danger">' . Csrf::field()
                            . '<input type="hidden" name="action" value="remove"><input type="hidden" name="candidate_id" value="' . (int)$c['candidate_id'] . '"><button class="btn btn-ghost btn-sm" type="submit" aria-label="Remove ' . e($c['name']) . '">' . icon('trash') . '</button></form>')
                        . '</div>', 'right') ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <?php endif; ?>
    </div>

    <aside>
        <div class="card" style="position:sticky;top:76px">
            <div class="card-head"><h2><?= $edit ? 'Edit candidate' : 'Add a candidate' ?></h2><?php if ($edit): ?><a class="small" href="<?= url('admin/candidates.php') ?>">Cancel</a><?php endif; ?></div>
            <div class="card-body">
                <?php if ($editLocked): ?><div class="alert alert-info"><?= icon('lock') ?><div class="small">Ballots exist for this candidate, so party and constituency are locked.</div></div><?php endif; ?>
                <form method="POST" enctype="multipart/form-data" data-once>
                    <?= Csrf::field() ?>
                    <input type="hidden" name="action" value="<?= $edit ? 'update' : 'add' ?>">
                    <?php if ($edit): ?><input type="hidden" name="candidate_id" value="<?= (int)$edit['candidate_id'] ?>"><?php endif; ?>
                    <div class="field"><label class="label" for="c-name">Name</label><input class="input" id="c-name" name="name" value="<?= e($edit['name'] ?? '') ?>" required></div>
                    <div class="field"><label class="label" for="c-party">Party</label>
                        <select class="select" id="c-party" name="party_id" <?= $editLocked ? 'disabled' : 'required' ?>>
                            <option value="">Choose a party</option>
                            <?php foreach ($parties as $p): ?><option value="<?= (int)$p['party_id'] ?>" <?= (int)($edit['party_id'] ?? 0) === (int)$p['party_id'] ? 'selected' : '' ?>><?= e($p['name']) ?></option><?php endforeach; ?>
                        </select></div>
                    <div class="field"><label class="label" for="c-area">Constituency</label>
                        <select class="select" id="c-area" name="area_id" <?= $editLocked ? 'disabled' : 'required' ?>>
                            <option value="">Choose a constituency</option>
                            <?php foreach ($areas as $a): ?><option value="<?= (int)$a['area_id'] ?>" <?= (int)($edit['area_id'] ?? $fArea) === (int)$a['area_id'] ? 'selected' : '' ?>><?= e($a['name']) ?></option><?php endforeach; ?>
                        </select></div>
                    <div class="field"><label class="label" for="c-bio">Short biography</label><textarea class="textarea" id="c-bio" name="bio" maxlength="400" style="min-height:90px"><?= e($edit['bio'] ?? '') ?></textarea></div>
                    <div class="field"><label class="label" for="c-photo">Photo</label><input class="input" id="c-photo" type="file" name="photo" accept="image/jpeg,image/png,image/webp"><div class="hint">JPG, PNG or WebP, up to 3 MB.</div></div>
                    <button class="btn btn-primary btn-block" type="submit"><?= $edit ? 'Save changes' : icon('plus') . 'Add candidate' ?></button>
                </form>
            </div>
        </div>
    </aside>
</div>

<?php include __DIR__ . '/../views/shared/layout_bottom.php'; ?>
