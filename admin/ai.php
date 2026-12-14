<?php
require_once __DIR__ . '/../config/bootstrap.php';
AccessControl::require('admin');

$riskService = new RiskService();
$triage      = new TriageService();
$test        = null;
$testText    = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::check();
    $act = $_POST['action'] ?? '';
    if ($act === 'rescore') {
        $r = $riskService->scoreAll();
        AuditLogger::log('AI_RESCORE', 'Admin re-scored all accounts (' . $r['scored'] . ' accounts, engine ' . ($r['engine'] ?? 'none') . ')', 'admin', null);
        flash('success', 'Re-scored ' . $r['scored'] . ' accounts.');
        redirect('admin/ai.php');
    } elseif ($act === 'retrain_anomaly') {
        $r = $riskService->retrain();
        if ($r['success']) {
            AuditLogger::log('AI_RETRAIN', 'Admin retrained the anomaly baseline with ' . $r['sent'] . ' ordinary accounts', 'admin', null);
            $riskService->scoreAll();
        }
        flash($r['success'] ? 'success' : 'error', $r['success'] ? 'Anomaly baseline updated with ' . $r['sent'] . ' ordinary accounts, and everyone was re-scored.' : $r['message']);
        redirect('admin/ai.php');
    } elseif ($act === 'retrain_triage') {
        $r = $triage->retrain();
        if ($r['success']) {
            AuditLogger::log('AI_RETRAIN', 'Admin retrained the appeal triage model with ' . $r['sent'] . ' moderator-labelled appeals', 'admin', null);
        }
        flash($r['success'] ? 'success' : 'error', $r['success'] ? 'Triage model retrained with ' . $r['sent'] . ' labelled appeals.' : $r['message']);
        redirect('admin/ai.php');
    } elseif ($act === 'try') {
        $testText = trim($_POST['text'] ?? '');
        if ($testText !== '') {
            $test = AiClient::post('/triage', ['text' => $testText]) ?: KeywordTriage::classify($testText);
            $test['engine'] = $test['engine'] ?? $test['model'] ?? 'ai';
        }
    }
}

$health = AiClient::health();
$info   = $health ? AiClient::get('/info') : null;
$rc     = (new RiskModel())->counts();
$agree  = (new UnbanModel())->agreementStats();
$labelled = count((new UnbanModel())->labelledSamples());

$pageName  = 'AI operations';
$pageIntro = 'Two advisory models support moderators. Neither can ban a voter, block a vote or see a ballot.';
include __DIR__ . '/../views/shared/layout_top.php';
?>

<div class="alert <?= $health ? 'alert-success' : 'alert-warning' ?>">
    <?= icon($health ? 'check-circle' : 'alert') ?>
    <div class="alert-body">
        <?php if ($health): ?><strong>AI service is online</strong> at <?= e(AI_SERVICE_URL) ?>.
        <?php else: ?><strong>AI service is offline.</strong> Scoring and triage are using the built-in fallback rules until you start it (see README, section "AI service").<?php endif; ?>
    </div>
</div>

<div class="grid grid-2 mb-3">
    <section class="card">
        <div class="card-head"><div class="row"><span class="avatar avatar-sm"><?= icon('activity') ?></span><h2>Anomaly detection</h2></div><?= $info ? pill($info['anomaly']['model'], 'gray') : '' ?></div>
        <div class="card-body">
            <p class="muted small">An Isolation Forest rates how unusual each account's behaviour is compared with ordinary voters. It uses only counts and timings: registrations per network address, wrong codes, failed sign-ins, devices used, and time from registering to voting.</p>
            <dl class="kv mt-2">
                <dt>Scored accounts</dt><dd><?= (int)$rc['scored'] ?></dd>
                <dt>Open high / medium</dt><dd><?= (int)$rc['high_open'] ?> / <?= (int)$rc['medium_open'] ?></dd>
                <dt>Dismissed / handled</dt><dd><?= (int)$rc['dismissed'] ?> / <?= (int)$rc['actioned'] ?></dd>
                <?php if ($info): ?>
                    <dt>Trained</dt><dd><?= e($info['anomaly']['trained_at']) ?></dd>
                    <dt>Real accounts in baseline</dt><dd><?= (int)$info['anomaly']['real_rows_used'] ?></dd>
                    <dt>Flag thresholds</dt><dd>medium from <?= e($info['anomaly']['thresholds']['medium']) ?>, high from <?= e($info['anomaly']['thresholds']['high']) ?></dd>
                <?php endif; ?>
            </dl>
            <div class="actions mt-2">
                <form method="POST" data-once><?= Csrf::field() ?><input type="hidden" name="action" value="rescore"><button class="btn" type="submit"><?= icon('refresh') ?>Re-score everyone</button></form>
                <form method="POST" data-confirm="The model will learn from accounts that currently look ordinary, then everyone is re-scored." data-confirm-title="Update the baseline?" data-confirm-label="Retrain" data-once><?= Csrf::field() ?><input type="hidden" name="action" value="retrain_anomaly"><button class="btn" type="submit" <?= $health ? '' : 'disabled' ?>><?= icon('cpu') ?>Retrain baseline</button></form>
            </div>
        </div>
    </section>

    <section class="card">
        <div class="card-head"><div class="row"><span class="avatar avatar-sm"><?= icon('inbox') ?></span><h2>Appeal triage</h2></div><?= $info ? pill($info['triage']['model'], 'gray') : '' ?></div>
        <div class="card-body">
            <p class="muted small">A TF-IDF and logistic regression classifier suggests the likely reason for each appeal, a review priority and a short summary. Moderators record their own reason, and that is what the model learns from.</p>
            <dl class="kv mt-2">
                <dt>Appeals reviewed</dt><dd><?= (int)$agree['reviewed'] ?></dd>
                <dt>AI matched moderator</dt><dd><?= $agree['with_ai'] ? (int)$agree['agreed'] . ' of ' . (int)$agree['with_ai'] . ' (' . pct($agree['agreed'], $agree['with_ai'], 0) . '%)' : 'no data yet' ?></dd>
                <dt>Labelled for retraining</dt><dd><?= $labelled ?></dd>
                <?php if ($info): ?>
                    <dt>Trained</dt><dd><?= e($info['triage']['trained_at']) ?></dd>
                    <dt>Held-out accuracy (seed set)</dt><dd><?= e(round($info['triage']['metrics']['holdout_accuracy'] * 100)) ?>% on <?= (int)$info['triage']['metrics']['holdout_size'] ?> unseen sentences</dd>
                <?php endif; ?>
            </dl>
            <div class="actions mt-2">
                <form method="POST" data-confirm="The model will relearn from every appeal a moderator has labelled." data-confirm-title="Retrain the triage model?" data-confirm-label="Retrain" data-once><?= Csrf::field() ?><input type="hidden" name="action" value="retrain_triage"><button class="btn" type="submit" <?= $health && $labelled ? '' : 'disabled' ?>><?= icon('cpu') ?>Retrain on reviewed appeals</button></form>
            </div>
        </div>
    </section>
</div>

<div class="card mb-3">
    <div class="card-head"><div class="row"><span class="avatar avatar-sm"><?= icon('flask') ?></span><h2>Try the triage model</h2></div><span class="small muted">Nothing here is saved</span></div>
    <div class="card-body">
        <form method="POST">
            <?= Csrf::field() ?><input type="hidden" name="action" value="try">
            <label class="label" for="t-text">Write a sample appeal</label>
            <textarea class="textarea" id="t-text" name="text" style="min-height:90px" placeholder="I typed the code wrong a few times because the email arrived late..."><?= e($testText) ?></textarea>
            <button class="btn btn-primary mt-1" type="submit">Analyse</button>
        </form>
        <?php if ($test): ?>
            <div class="ai-box mt-2">
                <div class="ai-box-head"><?= icon('sparkle') ?>Result <?= engine_note($test['engine']) ?></div>
                <div class="row">
                    <?= pill(TriageService::labelName($test['label']), TriageService::labelTone($test['label'])) ?>
                    <?= pill(ucfirst($test['priority']) . ' priority', TriageService::priorityTone($test['priority'])) ?>
                    <span class="pill"><?= round((float)$test['confidence'] * 100) ?>% confidence</span>
                </div>
                <p class="mt-1"><strong>Summary.</strong> <?= e($test['summary']) ?></p>
                <?php if (!empty($test['keywords'])): ?><p class="small muted mt-1">Words that mattered: <?= e(implode(', ', $test['keywords'])) ?></p><?php endif; ?>
                <?php if (!empty($test['alternatives'])): ?>
                    <p class="small muted mt-1">Next most likely:
                        <?= e(implode(', ', array_map(fn($a) => $a['label_name'] . ' (' . round($a['probability'] * 100) . '%)', array_slice($test['alternatives'], 1)))) ?></p>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<div class="callout">
    <?= icon('shield') ?>
    <div class="small muted"><strong style="color:var(--text)">Safeguards.</strong> The models receive counts, timings and appeal text only. Ballot choices live in a table with no voter identifier and are never sent anywhere. Scores and moderator decisions are written to the audit trail, and every ban or unban is a human action.</div>
</div>

<?php include __DIR__ . '/../views/shared/layout_bottom.php'; ?>
