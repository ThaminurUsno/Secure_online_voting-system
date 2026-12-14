<?php
require_once __DIR__ . '/../config/bootstrap.php';
AccessControl::require('moderator');

$modId  = (int)$_SESSION['user_data']['user_id'];
$unban  = new UnbanModel();
$triage = new TriageService();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::check();
    $rid = (int)($_POST['request_id'] ?? 0);
    $act = $_POST['action'] ?? '';
    if ($act === 'approve' || $act === 'reject') {
        flash_result((new ModeratorController())->decideAppeal($rid, $act, $modId, $_POST['final_label'] ?? '', trim($_POST['note'] ?? '')));
    } elseif ($act === 'reanalyse') {
        $triage->analyse($rid);
        flash('success', 'The appeal was analysed again.');
    }
    redirect('moderator/appeals.php');
}

(new RiskService())->refreshStale();
$triage->analysePending();
$pending = $unban->getPending();
$decided = $unban->getDecided(15);

$pageName  = 'Ban appeals';
$pageIntro = 'Sorted by suggested priority. The suggestion is a starting point; the decision is yours.';
include __DIR__ . '/../views/shared/layout_top.php';
?>

<?php if (!$pending): ?>
    <div class="card"><div class="empty"><?= icon('inbox') ?><h3>No appeals waiting</h3><p>When a banned voter writes to you, it will show up here with a suggested reason and priority.</p></div></div>
<?php endif; ?>

<div class="queue">
<?php foreach ($pending as $p):
    $prio = $p['ai_priority'] ?? 'normal';
    $risk = $p['risk_level'] ?? null; ?>
    <article class="q-item <?= $prio === 'urgent' ? 'is-urgent' : ($prio === 'high' ? 'is-high' : '') ?>">
        <?= $risk ? risk_meter((float)$p['risk_score'], $risk) : '<span class="meter meter-sm"><span>-</span></span>' ?>
        <div>
            <div class="q-title">
                <h3><?= e($p['full_name']) ?></h3>
                <?= pill(ucfirst($prio) . ' priority', TriageService::priorityTone($prio), $prio === 'urgent' ? 'alert' : null) ?>
                <?= $p['ai_label'] ? pill(TriageService::labelName($p['ai_label']), TriageService::labelTone($p['ai_label'])) : '' ?>
            </div>
            <div class="small muted mt-1"><?= e($p['area_name']) ?> &middot; sent <?= e(time_ago($p['requested_at'])) ?> &middot; ban reason: <?= e($p['ban_reason'] ?: 'not recorded') ?></div>

            <div class="ai-box">
                <div class="ai-box-head"><?= icon('sparkle') ?>Suggested triage
                    <?php if ($p['ai_confidence'] !== null): ?><span class="pill"><?= round((float)$p['ai_confidence'] * 100) ?>% confidence</span><?php endif; ?>
                    <?= engine_note($p['ai_engine']) ?>
                </div>
                <?php if ($p['ai_summary']): ?><p><strong>Summary.</strong> <?= e($p['ai_summary']) ?></p><?php endif; ?>
                <?php if ($p['ai_label']): ?><p class="small muted mt-1"><?= e(TriageService::SUGGESTION[$p['ai_label']] ?? '') ?></p><?php endif; ?>
                <?php if ($p['ai_keywords']): ?><p class="small muted mt-1">Words that mattered: <?= e($p['ai_keywords']) ?></p><?php endif; ?>
                <?php if ($risk): ?>
                    <div class="mt-1 small"><strong>Account risk:</strong> <?= level_pill($risk) ?>
                        <?php $reasons = json_decode($p['risk_reasons'] ?? '[]', true) ?: []; if ($reasons): ?>
                            <ul class="reasons mt-1"><?php foreach ($reasons as $r): ?><li><?= e($r) ?></li><?php endforeach; ?></ul>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>

            <details class="more" <?= mb_strlen($p['message']) < 260 ? 'open' : '' ?>>
                <summary><?= icon('chevron') ?>Voter's full message</summary>
                <div class="quote"><?= e($p['message']) ?></div>
            </details>

            <form method="POST" class="decision" data-once>
                <?= Csrf::field() ?>
                <input type="hidden" name="request_id" value="<?= (int)$p['request_id'] ?>">
                <div>
                    <label class="label" for="lbl-<?= (int)$p['request_id'] ?>">Reason you record</label>
                    <select class="select" id="lbl-<?= (int)$p['request_id'] ?>" name="final_label">
                        <?php foreach (TriageService::LABELS as $k => $name): ?>
                            <option value="<?= e($k) ?>" <?= ($p['ai_label'] ?? 'unclear') === $k ? 'selected' : '' ?>><?= e($name) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="label" for="note-<?= (int)$p['request_id'] ?>">Note to the record</label>
                    <input class="input" id="note-<?= (int)$p['request_id'] ?>" type="text" name="note" maxlength="300" placeholder="Why you decided this">
                </div>
                <div class="full actions">
                    <button class="btn btn-primary" type="submit" name="action" value="approve"><?= icon('check') ?>Approve and unban</button>
                    <button class="btn btn-outline-danger" type="submit" name="action" value="reject"><?= icon('x-circle') ?>Reject</button>
                    <button class="btn btn-ghost" type="submit" name="action" value="reanalyse"><?= icon('refresh') ?>Analyse again</button>
                </div>
            </form>
        </div>
    </article>
<?php endforeach; ?>
</div>

<?php if ($decided): ?>
<div class="card card-flush mt-4">
    <div class="card-head"><h2>Recently decided</h2><span class="small muted">The recorded reason is used to retrain the triage model</span></div>
    <div class="table-wrap">
        <table class="table stack">
            <thead><tr><th>Voter</th><th>Outcome</th><th>AI suggested</th><th>Recorded reason</th><th>Decided</th></tr></thead>
            <tbody>
            <?php foreach ($decided as $d): $agree = $d['ai_label'] && $d['ai_label'] === $d['final_label']; ?>
                <tr>
                    <?= td('Voter', '<strong>' . e($d['full_name']) . '</strong>', 'cell-lead') ?>
                    <?= td('Outcome', $d['status'] === 'approved' ? pill('Approved', 'green') : pill('Rejected', 'red')) ?>
                    <?= td('AI suggested', $d['ai_label'] ? e(TriageService::labelName($d['ai_label'])) : '<span class="muted">none</span>') ?>
                    <?= td('Recorded reason', e(TriageService::labelName($d['final_label'])) . ($d['ai_label'] ? ($agree ? ' ' . pill('Matched', 'green') : ' ' . pill('Differed', 'amber')) : '')) ?>
                    <?= td('Decided', e(time_ago($d['reviewed_at'])) . ($d['reviewer_name'] ? '<div class="small muted">by ' . e($d['reviewer_name']) . '</div>' : '')) ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<?php include __DIR__ . '/../views/shared/layout_bottom.php'; ?>
