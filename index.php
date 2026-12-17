<?php
require_once __DIR__ . '/config/bootstrap.php';

if (isset($_SESSION['user_role'])) {
    redirect(AccessControl::homeFor($_SESSION['user_role']));
}

$authCtrl     = new AuthController();
$areasGrouped = (new AreaModel())->getGroupedByDivision();
$status       = (new ElectionStateModel())->getStatus();
$errors       = [];
$activeTab    = in_array($_GET['tab'] ?? '', ['voter', 'register', 'admin', 'google'], true) ? $_GET['tab'] : 'voter';
$old          = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::check();
    $action = $_POST['action'] ?? '';

    if ($action === 'login_admin') {
        $activeTab = 'admin';
        if ($authCtrl->loginAdmin($_POST['username'] ?? '', $_POST['password'] ?? '')) {
            redirect('admin/dashboard.php');
        }
        $errors[] = 'Those administrator credentials are not correct.';

    } elseif ($action === 'login_voter') {
        $activeTab = 'voter';
        $result = $authCtrl->loginUser(strtolower(trim($_POST['email'] ?? '')), $_POST['password'] ?? '');
        if ($result['success']) {
            redirect($result['banned'] ? 'voter/unban.php' : AccessControl::homeFor($result['role']));
        }
        $errors[] = $result['message'];
        $old['email'] = $_POST['email'] ?? '';

    } elseif ($action === 'login_google' && GOOGLE_LOGIN_ENABLED) {
        $result = $authCtrl->loginWithGoogle((string)($_POST['id_token'] ?? ''));
        if ($result['success']) {
            redirect($result['banned'] ? 'voter/unban.php' : AccessControl::homeFor($result['role']));
        }
        if (!empty($result['needs_registration'])) {
            flash('info', $result['message']);
            redirect('index.php?tab=google');
        }
        $activeTab = 'voter';
        $errors[] = $result['message'];

    } elseif ($action === 'register_google' && GOOGLE_LOGIN_ENABLED) {
        $activeTab = 'google';
        $result = $authCtrl->completeGoogleRegistration($_POST);
        if ($result['success']) {
            redirect(AccessControl::homeFor($result['role']));
        }
        if (!empty($result['expired'])) $activeTab = 'voter';
        $errors[] = $result['message'];
        $old = $_POST;

    } elseif ($action === 'register') {
        $activeTab = 'register';
        $result = $authCtrl->register($_POST);
        if ($result['success']) {
            flash('success', $result['message']);
            redirect('index.php?tab=voter');
        }
        $errors[] = $result['message'];
        $old = $_POST;
    }
}

// "Finish registration" is only shown while a verified Google identity is waiting in the session.
$googlePending = GOOGLE_LOGIN_ENABLED ? AuthController::pendingGoogle() : null;
if ($activeTab === 'google' && !$googlePending) $activeTab = 'voter';
$finishingGoogle = $activeTab === 'google';

$notice = '';
if (isset($_GET['logout'])) $notice = 'You have been signed out.';
$flashes = take_flashes();
$statusLabel = ElectionStateModel::label($status);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sign in | <?= e(ELECTION_NAME) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600&family=Schibsted+Grotesk:wght@400;500;600;700;800&display=swap">
    <link rel="stylesheet" href="<?= url('assets/css/style.css') ?>">
</head>
<body>
<div class="auth">
    <section class="auth-hero" aria-label="About this election">
        <div class="brand">
            <span class="brand-mark" aria-hidden="true"><span class="brand-disc"></span></span>
            <div>
                <div class="brand-title">Election Commission</div>
                <div class="brand-sub">Online voting portal</div>
            </div>
        </div>

        <div>
            <div class="row" style="margin-bottom:18px">
                <?= ElectionStateModel::statusBadge($status) ?>
                <span class="small" style="color:#9fbcae"><?= e(ELECTION_NAME) ?></span>
            </div>
            <h1>One voter. One ballot. No name on it.</h1>
            <p class="lead">Register with your National ID, confirm your email, then vote for a candidate standing in your own constituency.</p>
        </div>

        <div class="promises">
            <div class="promise"><?= icon('lock') ?><span>Your choice is stored apart from your identity. Nothing in the database links the two.</span></div>
            <div class="promise"><?= icon('file') ?><span>Every administrator action goes into a hash-chained audit trail that shows if anyone edits history.</span></div>
            <div class="promise"><?= icon('cpu') ?><span>A machine-learning model flags unusual accounts for a human moderator. It never sees a ballot and never decides on its own.</span></div>
        </div>

        <div class="mini-ballot" aria-hidden="true"><b></b><i style="--w:72%"></i><i style="--w:58%" class="is-on"></i><i style="--w:66%"></i><i style="--w:48%"></i></div>
    </section>

    <section class="auth-panel">
        <div class="auth-card">
            <?php if ($finishingGoogle): ?>
            <h2>Finish your voter account</h2>
            <p class="muted mt-1">Signed in with Google as <strong><?= e($googlePending['email']) ?></strong>. We still need your National ID and constituency.</p>
            <div style="height:22px"></div>
            <?php else: ?>
            <h2 data-title>Sign in</h2>
            <p class="muted mt-1" data-sub>Welcome back. Pick up where you left off.</p>

            <div class="seg" role="tablist" aria-label="Account" data-seg data-start="<?= e($activeTab) ?>">
                <button type="button" role="tab" data-tab="voter">Sign in</button>
                <button type="button" role="tab" data-tab="register">Register</button>
                <button type="button" role="tab" data-tab="admin">Admin</button>
            </div>
            <?php endif; ?>

            <?php foreach ($flashes as $f): ?>
                <div class="alert alert-<?= $f['type'] === 'success' ? 'success' : ($f['type'] === 'error' ? 'danger' : ($f['type'] === 'info' ? 'info' : 'warning')) ?>" role="status">
                    <?= icon($f['type'] === 'success' ? 'check-circle' : 'alert') ?><div><?= e($f['message']) ?></div>
                </div>
            <?php endforeach; ?>
            <?php if ($notice): ?><div class="alert alert-info" role="status"><?= icon('info') ?><div><?= e($notice) ?></div></div><?php endif; ?>
            <?php foreach ($errors as $err): ?><div class="alert alert-danger" role="alert"><?= icon('x-circle') ?><div><?= e($err) ?></div></div><?php endforeach; ?>

            <!-- Sign in -->
            <?php if (!$finishingGoogle): ?>
            <div data-panel="voter">
                <?php if (GOOGLE_LOGIN_ENABLED): ?>
                <button type="button" class="btn btn-google btn-lg btn-block" data-google-signin>
                    <svg width="18" height="18" viewBox="0 0 48 48" aria-hidden="true"><path fill="#EA4335" d="M24 9.5c3.54 0 6.71 1.22 9.21 3.6l6.85-6.85C35.9 2.38 30.47 0 24 0 14.62 0 6.51 5.38 2.56 13.22l7.98 6.19C12.43 13.72 17.74 9.5 24 9.5z"/><path fill="#4285F4" d="M46.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h12.94c-.58 2.96-2.26 5.48-4.78 7.18l7.73 6c4.51-4.18 7.09-10.36 7.09-17.65z"/><path fill="#FBBC05" d="M10.53 28.59c-.48-1.45-.76-2.99-.76-4.59s.27-3.14.76-4.59l-7.98-6.19C.92 16.46 0 20.12 0 24c0 3.88.92 7.54 2.56 10.78l7.97-6.19z"/><path fill="#34A853" d="M24 48c6.48 0 11.93-2.13 15.89-5.81l-7.73-6c-2.15 1.45-4.92 2.3-8.16 2.3-6.26 0-11.57-4.22-13.47-9.91l-7.98 6.19C6.51 42.62 14.62 48 24 48z"/></svg>
                    <span>Continue with Google</span>
                </button>
                <div class="or-divider"><span>or sign in with email</span></div>
                <?php endif; ?>
                <form method="POST" autocomplete="on" novalidate>
                    <?= Csrf::field() ?>
                    <input type="hidden" name="action" value="login_voter">
                    <div class="field">
                        <label class="label" for="login-email">Email address</label>
                        <div class="input-icon"><?= icon('mail') ?><input class="input" id="login-email" type="email" name="email" value="<?= e($old['email'] ?? '') ?>" autocomplete="email" required></div>
                    </div>
                    <div class="field">
                        <label class="label" for="login-pw">Password</label>
                        <div class="pw-wrap">
                            <input class="input" id="login-pw" type="password" name="password" autocomplete="current-password" required>
                            <button class="icon-btn pw-toggle" type="button" data-toggle-password="login-pw" aria-label="Show password"><?= icon('eye') ?></button>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary btn-lg btn-block">Sign in</button>
                </form>
            </div>

            <!-- Register -->
            <div data-panel="register" class="hidden">
                <?php if (GOOGLE_LOGIN_ENABLED): ?>
                <button type="button" class="btn btn-google btn-lg btn-block" data-google-signin>
                    <svg width="18" height="18" viewBox="0 0 48 48" aria-hidden="true"><path fill="#EA4335" d="M24 9.5c3.54 0 6.71 1.22 9.21 3.6l6.85-6.85C35.9 2.38 30.47 0 24 0 14.62 0 6.51 5.38 2.56 13.22l7.98 6.19C12.43 13.72 17.74 9.5 24 9.5z"/><path fill="#4285F4" d="M46.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h12.94c-.58 2.96-2.26 5.48-4.78 7.18l7.73 6c4.51-4.18 7.09-10.36 7.09-17.65z"/><path fill="#FBBC05" d="M10.53 28.59c-.48-1.45-.76-2.99-.76-4.59s.27-3.14.76-4.59l-7.98-6.19C.92 16.46 0 20.12 0 24c0 3.88.92 7.54 2.56 10.78l7.97-6.19z"/><path fill="#34A853" d="M24 48c6.48 0 11.93-2.13 15.89-5.81l-7.73-6c-2.15 1.45-4.92 2.3-8.16 2.3-6.26 0-11.57-4.22-13.47-9.91l-7.98 6.19C6.51 42.62 14.62 48 24 48z"/></svg>
                    <span>Register with Google</span>
                </button>
                <div class="or-divider"><span>or register with email</span></div>
                <?php endif; ?>
                <form method="POST" data-once novalidate>
                    <?= Csrf::field() ?>
                    <input type="hidden" name="action" value="register">
                    <div class="field">
                        <label class="label" for="r-name">Full name</label>
                        <input class="input" id="r-name" type="text" name="full_name" value="<?= e($old['full_name'] ?? '') ?>" autocomplete="name" required>
                        <div class="hint">As it appears on your National ID.</div>
                    </div>
                    <div class="field">
                        <label class="label" for="r-nid">National ID number</label>
                        <input class="input mono" id="r-nid" type="text" inputmode="numeric" name="national_id" value="<?= e($old['national_id'] ?? '') ?>" maxlength="17" required>
                        <div class="hint">10, 13 or 17 digits.</div>
                    </div>
                    <div class="field">
                        <label class="label" for="r-area">Constituency</label>
                        <select class="select" id="r-area" name="area_id" required>
                            <option value="">Choose where you are registered to vote</option>
                            <?php foreach ($areasGrouped as $division => $areas): ?>
                                <optgroup label="<?= e($division) ?>">
                                    <?php foreach ($areas as $a): ?>
                                        <option value="<?= (int)$a['area_id'] ?>" <?= ((int)($old['area_id'] ?? 0) === (int)$a['area_id']) ? 'selected' : '' ?>><?= e($a['name']) ?></option>
                                    <?php endforeach; ?>
                                </optgroup>
                            <?php endforeach; ?>
                        </select>
                        <div class="hint">You will only see, and can only vote for, candidates standing here.</div>
                    </div>
                    <div class="field">
                        <label class="label" for="r-email">Email address</label>
                        <input class="input" id="r-email" type="email" name="email" value="<?= e($old['email'] ?? '') ?>" autocomplete="email" required>
                        <div class="hint">We send a one-time code here.</div>
                    </div>
                    <div class="form-grid">
                        <div class="field">
                            <label class="label" for="r-pw">Password</label>
                            <input class="input" id="r-pw" type="password" name="password" autocomplete="new-password" minlength="8" data-strength="pw-strength" required>
                            <div class="strength" id="pw-strength"><span></span></div>
                        </div>
                        <div class="field">
                            <label class="label" for="r-pw2">Confirm password</label>
                            <input class="input" id="r-pw2" type="password" name="confirm_password" autocomplete="new-password" required>
                        </div>
                    </div>
                    <div class="hint" style="margin:-6px 0 16px">At least 8 characters, with letters and numbers.</div>
                    <button type="submit" class="btn btn-primary btn-lg btn-block">Create account</button>
                </form>
            </div>

            <!-- Admin -->
            <div data-panel="admin" class="hidden">
                <form method="POST" novalidate>
                    <?= Csrf::field() ?>
                    <input type="hidden" name="action" value="login_admin">
                    <div class="field">
                        <label class="label" for="a-user">Username</label>
                        <input class="input" id="a-user" type="text" name="username" autocomplete="username" required>
                    </div>
                    <div class="field">
                        <label class="label" for="a-pw">Password</label>
                        <div class="pw-wrap">
                            <input class="input" id="a-pw" type="password" name="password" autocomplete="current-password" required>
                            <button class="icon-btn pw-toggle" type="button" data-toggle-password="a-pw" aria-label="Show password"><?= icon('eye') ?></button>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary btn-lg btn-block">Sign in as administrator</button>
                </form>
            </div>
            <?php else: ?>

            <!-- Finish registration after Google sign-in -->
            <div>
                <form method="POST" data-once novalidate>
                    <?= Csrf::field() ?>
                    <input type="hidden" name="action" value="register_google">
                    <div class="field">
                        <label class="label" for="g-email">Email address</label>
                        <input class="input" id="g-email" type="email" value="<?= e($googlePending['email']) ?>" disabled>
                        <div class="hint">Confirmed by Google, so you will not need a code.</div>
                    </div>
                    <div class="field">
                        <label class="label" for="g-name">Full name</label>
                        <input class="input" id="g-name" type="text" name="full_name" value="<?= e($old['full_name'] ?? $googlePending['name']) ?>" autocomplete="name" required>
                        <div class="hint">As it appears on your National ID.</div>
                    </div>
                    <div class="field">
                        <label class="label" for="g-nid">National ID number</label>
                        <input class="input mono" id="g-nid" type="text" inputmode="numeric" name="national_id" value="<?= e($old['national_id'] ?? '') ?>" maxlength="17" required>
                        <div class="hint">10, 13 or 17 digits.</div>
                    </div>
                    <div class="field">
                        <label class="label" for="g-area">Constituency</label>
                        <select class="select" id="g-area" name="area_id" required>
                            <option value="">Choose where you are registered to vote</option>
                            <?php foreach ($areasGrouped as $division => $areas): ?>
                                <optgroup label="<?= e($division) ?>">
                                    <?php foreach ($areas as $a): ?>
                                        <option value="<?= (int)$a['area_id'] ?>" <?= ((int)($old['area_id'] ?? 0) === (int)$a['area_id']) ? 'selected' : '' ?>><?= e($a['name']) ?></option>
                                    <?php endforeach; ?>
                                </optgroup>
                            <?php endforeach; ?>
                        </select>
                        <div class="hint">You will only see, and can only vote for, candidates standing here.</div>
                    </div>
                    <button type="submit" class="btn btn-primary btn-lg btn-block">Create account</button>
                </form>
                <p class="small muted center mt-2"><a href="<?= url('index.php') ?>">Cancel and go back</a></p>
            </div>
            <?php endif; ?>

            <?php if (GOOGLE_LOGIN_ENABLED): ?>
            <form method="POST" id="google-login-form" class="hidden">
                <?= Csrf::field() ?>
                <input type="hidden" name="action" value="login_google">
                <input type="hidden" name="id_token" value="">
            </form>
            <?php endif; ?>

            <?php if (APP_ENV === 'dev'): ?>
            <div class="demo-note">
                <strong>Demo accounts</strong> (shown because APP_ENV is dev)<br>
                Administrator: <span class="mono">admin</span> / <span class="mono">Admin@123</span><br>
                Moderator: <span class="mono">moderator@example.com</span> / <span class="mono">Demo@1234</span><br>
                Voters: any email in the users table, password <span class="mono">Demo@1234</span>
            </div>
            <?php endif; ?>
        </div>
    </section>
</div>
<div class="toast-region" id="toast-region" aria-live="polite"></div>
<script src="<?= url('assets/js/app.js') ?>"></script>
<?php if (GOOGLE_LOGIN_ENABLED && !$finishingGoogle): ?>
<script type="application/json" id="firebase-config"><?= json_encode([
    'apiKey'     => FIREBASE_API_KEY,
    'authDomain' => FIREBASE_AUTH_DOMAIN !== '' ? FIREBASE_AUTH_DOMAIN : FIREBASE_PROJECT_ID . '.firebaseapp.com',
    'projectId'  => FIREBASE_PROJECT_ID,
    'appId'      => FIREBASE_APP_ID,
], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES) ?></script>
<script type="module" src="<?= url('assets/js/google-auth.js') ?>"></script>
<?php endif; ?>
</body>
</html>
