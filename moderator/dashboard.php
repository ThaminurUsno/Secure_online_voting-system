<?php
require_once __DIR__ . '/../config/bootstrap.php';
AccessControl::require('moderator');

$modId = (int)$_SESSION['user_data']['user_id'];
$risk  = new RiskModel();
$ctrl  = new ModeratorController();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::check();
    $action = $_POST['action'] ?? '';
    $uid    = (int)($_POST['user_id'] ?? 0);
    if ($action === 'rescore') {
        $res = (new RiskService())->scoreAll();
        flash('success', 'Analysed ' . $res['scored'] . ' accounts' . ($res['engine'] ? ' with ' . $res['engine'] . '.' : '.'));
    } elseif ($action === 'flag_dismiss') {
        flash_result($ctrl->reviewFlag($uid, 'dismiss', $modId, trim($_POST['note'] ?? '')));
    } elseif ($action === 'flag_handled') {
        flash_result($ctrl->reviewFlag($uid, 'handled', $modId, trim($_POST['note'] ?? '')));
    } elseif ($action === 'flag_ban') {
        flash_result($ctrl->banVoter($uid, $modId, trim($_POST['reason'] ?? '')));
    }
    redirect('moderator/dashboard.php');
}

// Score anything new or changed since last time, and triage new appeals, before showing the desk.
$riskService = new RiskService();
$riskService->refreshStale();
(new TriageService())->analysePending();

$flags   = $risk->openFlags();
$rc      = $risk->counts();
$unban   = new UnbanModel();
$pending = $unban->getPending();
$uc      = (new UserModel())->counts();
$aiUp    = AiClient::isUp();

$pageName  = 'Review desk';
$pageIntro = 'The system flags unusual accounts and sorts appeals. You decide what happens.';
$pageActions = '<form method="POST" data-once>' . Csrf::field() . '<input type="hidden" name="action" value="rescore">'
             . '<button class="btn" type="submit">' . icon('refresh') . 'Re-run analysis</button></form>';
include __DIR__ . '/../views/shared/layout_top.php';
?>

<?php if (!$aiUp): ?>
    <div class="alert alert-warning"><?= icon('alert') ?><div class="alert-body"><strong>The AI service is not running.</strong>
        Scores below come from simple fallback rules and are less precise. Start it with <span class="mono">start_ai_service.bat</span> (see README).</div></div>
<?php endif; ?>

<div class="figures mb-3">
    <div class="figure <?= $rc['high_open'] ? 'is-alert' : '' ?>"><div class="figure-label"><?= icon('alert') ?>High-risk flags</div><div class="figure-value"><?= $rc['high_open'] ?></div><div class="figure-note">open</div></div>
    <div class="figure <?= $rc['medium_open'] ? 'is-warn' : '' ?>"><div class="figure-label">Medium flags</div><div class="figure-value"><?= $rc['medium_open'] ?></div><div class="figure-note">open</div></div>
    <div class="figure"><div class="figure-label"><?= icon('inbox') ?>Appeals waiting</div><div class="figure-value"><?= count($pending) ?></div></div>
    <div class="figure"><div class="figure-label">Unverified voters</div><div class="figure-value"><?= $uc['unverified'] ?></div></div>
    <div class="figure"><div class="figure-label">Banned</div><div class="figure-value"><?= $uc['banned'] ?></div></div>
</div>

<div class="grid grid-main">
    <section>
        <div class="row-between mb-2"><h2>Flagged accounts</h2><span class="small muted">Highest score first</span></div>
        <?php if (!$flags): ?>
            <div class="card"><div class="empty"><?= icon('shield') ?><h3>Nothing to review</h3><p>No account is currently flagged. New activity is scored every time you open this page.</p></div></div>
        <?php endif; ?>
        <div class="queue">
        <?php foreach ($flags as $f):
            $canBan = !$f['is_banned'] && !$f['has_voted']; ?>
            <article class="q-item <?= $f['level'] === 'high' ? 'is-high' : '' ?>">
                <?= risk_meter((float)$f['score'], $f['level']) ?>
                <div>
                    <div class="q-title">
                        <h3><?= e($f['full_name']) ?></h3>
                        <?= level_pill($f['level']) ?>
                        <?= $f['is_banned'] ? pill('Banned', 'red') : '' ?>
                        <?= $f['has_voted'] ? pill('Has voted', 'blue') : '' ?>
                        <?= $f['verification_status'] === 'verified' ? pill('Verified', 'green') : pill('Unverified') ?>
                    </div>
                    <div class="small muted mt-1"><?= e($f['area_name']) ?> &middot; registered <?= e(time_ago($f['registered_at'])) ?> &middot; <?= engine_note($f['engine']) ?></div>

                    <div class="ai-box">
                        <div class="ai-box-head"><?= icon('cpu') ?>Why it was flagged</div>
                        <ul class="reasons">
                            <?php foreach ($f['reasons'] as $reason): ?><li><?= e($reason) ?></li><?php endforeach; ?>
                            <?php if (!$f['reasons']): ?><li>Overall pattern is unusual compared with other accounts.</li><?php endif; ?>
                        </ul>
                    </div>

                    <details class="more">
                        <summary><?= icon('chevron') ?>Behaviour details</summary>
                        <dl class="kv mt-1">
                            <?php $labels = ['regs_same_ip_24h' => 'Registrations from same address (24 h)', 'regs_same_ip_area_24h' => 'Of those, same constituency',
                                'otp_requests' => 'Codes requested', 'otp_failures' => 'Wrong codes entered', 'failed_logins' => 'Failed sign-ins',
                                'login_count_24h' => 'Sign-ins in first 24 h', 'distinct_ips' => 'Network addresses used', 'distinct_user_agents' => 'Browsers or devices used',
                                'minutes_reg_to_vote' => 'Minutes from registering to voting'];
                            foreach ($labels as $k => $label): $val = $f['features'][$k] ?? null; ?>
                                <dt><?= e($label) ?></dt><dd><?= $val === null ? 'n/a' : e((string)(int)$val) ?></dd>
                            <?php endforeach; ?>
                        </dl>
                        <p class="small muted mt-1">Only counts and timings are used. The model never sees who anyone voted for.</p>
                    </details>

                    <form method="POST" class="decision" data-once>
                        <?= Csrf::field() ?>
                        <input type="hidden" name="user_id" value="<?= (int)$f['user_id'] ?>">
                        <div class="full">
                            <label class="label" for="note-<?= (int)$f['user_id'] ?>">Your note (kept in the audit trail)</label>
                            <input class="input" id="note-<?= (int)$f['user_id'] ?>" type="text" name="note" maxlength="300" placeholder="For example: shared hostel connection, confirmed by phone">
                        </div>
                        <div class="full actions">
                            <button class="btn" type="submit" name="action" value="flag_dismiss"><?= icon('check') ?>Dismiss flag</button>
                            <button class="btn" type="submit" name="action" value="flag_handled">Mark as handled</button>
                            <?php if ($canBan): ?>
                                <button class="btn btn-outline-danger" type="submit" name="action" value="flag_ban"
                                        onclick="this.form.reason.value=this.form.note.value||'Unusual activity';"><?= icon('ban') ?>Ban account</button>
                                <input type="hidden" name="reason" value="">
                            <?php endif; ?>
                        </div>
                        <?php if ($f['has_voted']): ?><div class="full small muted">This voter has already voted. A ballot cannot be taken back, so banning is not offered.</div><?php endif; ?>
                    </form>
                </div>
            </article>
        <?php endforeach; ?>
        </div>
    </section>

    <aside>
        <div class="row-between mb-2"><h2>Appeals</h2><a class="small" href="<?= url('moderator/appeals.php') ?>">Open all</a></div>
        <?php if (!$pending): ?>
            <div class="card"><div class="empty"><?= icon('inbox') ?><h3>No appeals waiting</h3></div></div>
        <?php else: ?>
            <div class="card card-flush"><ul class="list-plain">
            <?php foreach (array_slice($pending, 0, 5) as $p): ?>
                <li style="padding:14px 18px;border-bottom:1px solid var(--line-2)">
                    <div class="row-between"><strong><?= e($p['full_name']) ?></strong><?= pill(ucfirst($p['ai_priority'] ?? 'new'), TriageService::priorityTone($p['ai_priority'])) ?></div>
                    <div class="small muted mt-1"><?= e(TriageService::labelName($p['ai_label'])) ?> &middot; <?= e(time_ago($p['requested_at'])) ?></div>
                </li>
            <?php endforeach; ?>
            </ul></div>
        <?php endif; ?>

        <div class="callout mt-3"><?= icon('info') ?><div class="small muted">AI output on this page is advisory. Every dismissal, ban and appeal decision is made by a moderator and written to the audit trail, along with what the system suggested.</div></div>
    </aside>
</div>

<?php include __DIR__ . '/../views/shared/layout_bottom.php'; ?>
