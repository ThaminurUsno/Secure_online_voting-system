<?php
require_once __DIR__ . '/config/bootstrap.php';

if (isset($_SESSION['user_role'])) {
    redirect(AccessControl::homeFor($_SESSION['user_role']));
}

$authCtrl     = new AuthController();
$areasGrouped = (new AreaModel())->getGroupedByDivision();
$status       = (new ElectionStateModel())->getStatus();
$errors       = [];
$activeTab    = in_array($_GET['tab'] ?? '', ['voter', 'register', 'admin'], true) ? $_GET['tab'] : 'voter';
$old          = [];
$notice       = '';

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

    } elseif ($action === 'login_google') {
        $idToken = is_string($_POST['id_token'] ?? null) ? trim($_POST['id_token']) : '';
        $result = $authCtrl->loginWithGoogle($idToken);
        if ($result['success']) {
            redirect($result['banned'] ? 'voter/unban.php' : AccessControl::homeFor($result['role']));
        }
        if (!empty($result['needs_registration'])) {
            $activeTab = 'register';
            $notice = $result['message'];
        } else {
            $activeTab = 'voter';
            $errors[] = $result['message'];
        }

    } elseif ($action === 'register') {
        $activeTab = 'register';
        $result = $authCtrl->register($_POST);
        if ($result['success']) {
            flash('success', $result['message']);
            redirect('index.php?tab=voter');
        }
        $errors[] = $result['message'];
        $old = $_POST;

    } elseif ($action === 'register_google') {
        $activeTab = 'register';
        $result = $authCtrl->completeGoogleRegistration($_POST);
        if ($result['success']) {
            redirect($result['banned'] ? 'voter/unban.php' : AccessControl::homeFor($result['role']));
        }
        $errors[] = $result['message'];
        $old = $_POST;
    }
}

$googlePending = AuthController::pendingGoogle();
if ($googlePending) $activeTab = 'register';
$oldAreaId = filter_var($old['area_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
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
            <h2 data-title>Sign in</h2>
            <p class="muted mt-1" data-sub>Welcome back. Pick up where you left off.</p>

            <div class="seg" role="tablist" aria-label="Account" data-seg data-start="<?= e($activeTab) ?>">
                <button type="button" role="tab" data-tab="voter">Sign in</button>
                <button type="button" role="tab" data-tab="register">Register</button>
                <button type="button" role="tab" data-tab="admin">Admin</button>
            </div>

            <?php foreach ($flashes as $f): ?>
                <div class="alert alert-<?= $f['type'] === 'success' ? 'success' : ($f['type'] === 'error' ? 'danger' : 'warning') ?>" role="status">
                    <?= icon($f['type'] === 'success' ? 'check-circle' : 'alert') ?><div><?= e($f['message']) ?></div>
                </div>
            <?php endforeach; ?>
            <?php if ($notice): ?><div class="alert alert-info" role="status"><?= icon('info') ?><div><?= e($notice) ?></div></div><?php endif; ?>
            <?php foreach ($errors as $err): ?><div class="alert alert-danger" role="alert"><?= icon('x-circle') ?><div><?= e($err) ?></div></div><?php endforeach; ?>

            <!-- Sign in -->
            <div data-panel="voter">
                <?php if (GoogleOAuth::isConfigured()): ?>
                    <a class="btn btn-google btn-lg btn-block" href="<?= e(url('google_login.php?intent=login')) ?>">Sign in with Google (OAuth)</a>
                <?php endif; ?>
                <?php if (GOOGLE_LOGIN_ENABLED): ?>
                    <button class="btn btn-google btn-lg btn-block" type="button" data-google-signin>Continue with Google (Firebase)</button>
                <?php endif; ?>
                <?php if (GoogleOAuth::isConfigured() || GOOGLE_LOGIN_ENABLED): ?>
                    <div class="or-divider">or use your email</div>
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
                <?php if ($googlePending): ?>
                    <p class="muted mb-2">Google verified <strong><?= e($googlePending['email']) ?></strong>. Add your voter details to finish creating your account.</p>
                    <form method="POST" data-once novalidate>
                        <?= Csrf::field() ?>
                        <input type="hidden" name="action" value="register_google">
                        <div class="field">
                            <label class="label" for="r-name">Full name</label>
                            <input class="input" id="r-name" type="text" name="full_name" value="<?= e(is_string($old['full_name'] ?? null) ? $old['full_name'] : $googlePending['name']) ?>" autocomplete="name" maxlength="100" required>
                            <div class="hint">As it appears on your National ID.</div>
                        </div>
                        <div class="field">
                            <label class="label" for="r-nid">National ID number</label>
                            <input class="input mono" id="r-nid" type="text" inputmode="numeric" name="national_id" value="<?= e(is_string($old['national_id'] ?? null) ? $old['national_id'] : '') ?>" maxlength="17" required>
                            <div class="hint">10, 13 or 17 digits.</div>
                        </div>
                        <div class="field">
                            <label class="label" for="r-area">Constituency</label>
                            <select class="select" id="r-area" name="area_id" required>
                                <option value="">Choose where you are registered to vote</option>
                                <?php foreach ($areasGrouped as $division => $areas): ?>
                                    <optgroup label="<?= e($division) ?>">
                                        <?php foreach ($areas as $a): ?>
                                            <option value="<?= (int)$a['area_id'] ?>" <?= $oldAreaId === (int)$a['area_id'] ? 'selected' : '' ?>><?= e($a['name']) ?></option>
                                        <?php endforeach; ?>
                                    </optgroup>
                                <?php endforeach; ?>
                            </select>
                            <div class="hint">You will only see, and can only vote for, candidates standing here.</div>
                        </div>
                        <button type="submit" class="btn btn-primary btn-lg btn-block">Create voter account</button>
                    </form>
                <?php else: ?>
                <?php if (GoogleOAuth::isConfigured()): ?>
                    <a class="btn btn-google btn-lg btn-block" href="<?= e(url('google_login.php?intent=register')) ?>">Sign up with Google (OAuth)</a>
                <?php endif; ?>
                <?php if (GOOGLE_LOGIN_ENABLED): ?>
                    <button class="btn btn-google btn-lg btn-block" type="button" data-google-signin>Register with Google (Firebase)</button>
                <?php endif; ?>
                <?php if (GoogleOAuth::isConfigured() || GOOGLE_LOGIN_ENABLED): ?>
                    <div class="or-divider">or use your email</div>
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
                                        <option value="<?= (int)$a['area_id'] ?>" <?= $oldAreaId === (int)$a['area_id'] ? 'selected' : '' ?>><?= e($a['name']) ?></option>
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
                <?php endif; ?>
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
<?php if (GOOGLE_LOGIN_ENABLED): ?>
    <form method="POST" id="google-login-form" hidden>
        <?= Csrf::field() ?>
        <input type="hidden" name="action" value="login_google">
        <input type="hidden" name="id_token" value="">
    </form>
    <script type="application/json" id="firebase-config"><?= json_encode([
        'apiKey' => FIREBASE_API_KEY,
        'authDomain' => FIREBASE_AUTH_DOMAIN,
        'projectId' => FIREBASE_PROJECT_ID,
        'appId' => FIREBASE_APP_ID,
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
    <script type="module" src="<?= e(url('assets/js/google-auth.js')) ?>"></script>
<?php endif; ?>
</body>
</html>
