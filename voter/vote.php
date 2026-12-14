<?php
require_once __DIR__ . '/../config/bootstrap.php';
AccessControl::require(['voter', 'moderator']);

$user      = $_SESSION['user_data'];
$userId    = (int)$user['user_id'];
$areaId    = (int)$user['area_id'];
$voteModel = new VoteModel();
$election  = new ElectionStateModel();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::check();
    $result = (new VoterController())->castVote($userId, (int)($_POST['candidate_id'] ?? 0));
    flash_result($result);
    redirect('voter/vote.php');
}

$receipt    = $voteModel->getReceipt($userId);
$verified   = $user['verification_status'] === 'verified';
$status     = $election->getStatus();
$candidates = $areaId ? (new CandidateModel())->listForArea($areaId) : [];

$pageName  = 'Your ballot';
$pageIntro = $user['area_name'] . '. Choose one candidate.';
include __DIR__ . '/../views/shared/layout_top.php';

function vote_state(string $iconName, string $title, string $text, string $cta = ''): void {
    echo '<div class="card" style="max-width:620px"><div class="card-body center" style="padding:44px 24px">'
       . '<span class="avatar avatar-lg" style="background:var(--green-50);color:var(--green)">' . icon($iconName) . '</span>'
       . '<h2 class="mt-2">' . e($title) . '</h2><p class="muted mt-1">' . $text . '</p>' . $cta . '</div></div>';
}
?>

<?php if ($receipt): ?>
    <div style="max-width:620px">
        <div class="card"><div class="card-body center" style="padding:40px 24px 34px">
            <span class="avatar avatar-lg" style="background:var(--green-50);color:var(--green)"><?= icon('check-circle') ?></span>
            <h2 class="mt-2">Your vote is recorded</h2>
            <p class="muted mt-1">Each voter has exactly one ballot, so there is nothing more to do here.</p>
            <div class="receipt center" style="margin:26px auto 8px">
                <div class="muted small">Receipt code</div>
                <div class="receipt-code"><?= e($receipt['receipt_code']) ?></div>
                <div class="muted small"><?= e(fmt_datetime($receipt['voted_at'])) ?></div>
            </div>
            <p class="small muted mt-2">Your choice is stored without your name. This code proves that you voted, not how.</p>
            <a class="btn mt-2" href="<?= url('voter/dashboard.php') ?>">Back to overview</a>
        </div></div>
    </div>

<?php elseif (!$verified): ?>
    <?php vote_state('mail', 'Verify your email first', 'Voting is only open to voters who have confirmed their email address.',
        '<a class="btn btn-primary mt-2" href="' . url('voter/verify.php') . '">Verify email</a>'); ?>

<?php elseif ($status !== 'active'): ?>
    <?php if ($status === 'paused'): vote_state('pause', 'Voting is paused', 'The administrator has paused the election. You will be able to vote when it resumes.');
    else: vote_state('lock', 'Voting has closed', 'No more ballots can be cast.',
        $status === 'published' ? '<a class="btn btn-primary mt-2" href="' . url('voter/results.php') . '">See results</a>' : ''); endif; ?>

<?php elseif (!$candidates): ?>
    <?php vote_state('users', 'No candidates in ' . $user['area_name'], 'The Election Commission has not registered any candidates here yet.'); ?>

<?php else: ?>
    <div style="max-width:660px">
        <div class="alert alert-warning"><?= icon('alert') ?><div>Your vote is final. Once you submit it, it cannot be changed or taken back.</div></div>

        <form method="POST" id="vote-form" data-once>
            <?= Csrf::field() ?>
            <div class="ballot">
                <div class="ballot-head">
                    <strong>Ballot paper</strong>
                    <span><?= e($user['area_name']) ?> &middot; <?= e(ELECTION_SHORT) ?></span>
                </div>
                <div class="ballot-rows" role="radiogroup" aria-label="Candidates in <?= e($user['area_name']) ?>">
                    <?php foreach ($candidates as $c): ?>
                        <label class="ballot-row" style="--c:<?= e($c['party_color']) ?>" data-name="<?= e($c['name']) ?>" data-party="<?= e($c['party_name']) ?>" data-abbr="<?= e($c['party_abbr']) ?>">
                            <input type="radio" name="candidate_id" value="<?= (int)$c['candidate_id'] ?>" required>
                            <span class="symbol" aria-hidden="true"><?= e($c['party_abbr']) ?></span>
                            <span>
                                <span class="ballot-name"><?= e($c['name']) ?></span><br>
                                <span class="ballot-party"><?= e($c['party_name']) ?></span>
                            </span>
                            <span class="ballot-box" aria-hidden="true"><span class="stamp"><?= icon('check') ?></span></span>
                        </label>
                    <?php endforeach; ?>
                </div>
                <div class="ballot-foot">
                    <span class="small muted">Tap the box next to one candidate.</span>
                    <button type="submit" class="btn btn-primary btn-lg" id="vote-btn" disabled><?= icon('ballot') ?>Review and submit</button>
                </div>
            </div>
        </form>
    </div>

    <script>
    (function () {
        var form = document.getElementById('vote-form');
        var btn = document.getElementById('vote-btn');
        var radios = form.querySelectorAll('input[name=candidate_id]');
        Array.prototype.forEach.call(radios, function (r) {
            r.addEventListener('change', function () {
                btn.disabled = false;
                Array.prototype.forEach.call(form.querySelectorAll('.ballot-row'), function (row) { row.classList.remove('is-picked'); });
                r.closest('.ballot-row').classList.add('is-picked');
            });
        });
        var confirmed = false;
        form.addEventListener('submit', function (e) {
            if (confirmed) return;
            e.preventDefault();
            e.stopImmediatePropagation();
            var picked = form.querySelector('input[name=candidate_id]:checked');
            if (!picked) return;
            var row = picked.closest('.ballot-row');
            var html = '<div class="modal-pick" style="--c:' + getComputedStyle(row).getPropertyValue('--c') + '">' +
                '<span class="symbol"></span><div><strong class="n"></strong><div class="muted small p"></div></div></div>' +
                '<p>This is final. You cannot change your vote after you submit it.</p>';
            window.confirmDialog({ title: 'Submit your vote?', html: html, confirmLabel: 'Submit my vote', cancelLabel: 'Go back' }).then(function (ok) {
                if (!ok) return;
                confirmed = true;
                form.dataset.once = '';
                btn.disabled = true;
                HTMLFormElement.prototype.submit.call(form);
            });
            // The dialog text is filled safely after it is in the DOM.
            setTimeout(function () {
                var d = document.querySelector('dialog.modal .modal-pick');
                if (!d) return;
                d.querySelector('.n').textContent = row.dataset.name;
                d.querySelector('.p').textContent = row.dataset.party;
                d.querySelector('.symbol').textContent = row.dataset.abbr;
            }, 0);
        }, true);
    })();
    </script>
<?php endif; ?>

<?php include __DIR__ . '/../views/shared/layout_bottom.php'; ?>
