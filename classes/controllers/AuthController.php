<?php
// classes/controllers/AuthController.php

class AuthController {
    private UserModel $userModel;

    public function __construct() {
        $this->userModel = new UserModel();
    }

    public function loginAdmin(string $username, string $password): bool {
        if ($this->tooManyFailuresFromHere()) return false;
        if (!hash_equals(ADMIN_USERNAME, $username) || !password_verify($password, ADMIN_PASSWORD)) {
            ActivityLog::record(null, 'login_fail');
            return false;
        }
        session_regenerate_id(true);
        $_SESSION['user_role'] = 'admin';
        $_SESSION['user_data'] = ['username' => ADMIN_USERNAME, 'role' => 'admin'];
        $_SESSION['last_activity'] = time();
        AuditLogger::log('ADMIN_LOGIN', 'Administrator signed in', 'admin', null);
        return true;
    }

    public function loginUser(string $email, string $password): array {
        if ($this->tooManyFailuresFromHere()) {
            return ['success' => false, 'message' => 'Too many failed attempts from this connection. Wait a few minutes and try again.'];
        }
        $user = $this->userModel->findByEmail($email);

        if ($user && $this->recentFailures((int)$user['user_id']) >= LOGIN_MAX_FAILURES) {
            return ['success' => false, 'message' => 'This account is temporarily locked after repeated failed sign-ins. Try again in 15 minutes.'];
        }
        if (!$user || !password_verify($password, $user['password_hash'])) {
            ActivityLog::record($user ? (int)$user['user_id'] : null, 'login_fail');
            return ['success' => false, 'message' => 'The email or password is not correct.'];
        }

        return $this->startUserSession($user, 'Signed in');
    }

    private function startUserSession(array $user, string $auditText): array {
        session_regenerate_id(true);
        $_SESSION['user_role'] = $user['role'];
        $_SESSION['user_data'] = $user;
        $_SESSION['last_activity'] = time();
        $this->userModel->markLogin((int)$user['user_id']);
        ActivityLog::record((int)$user['user_id'], 'login_ok');
        AuditLogger::log('USER_LOGIN', $auditText, $user['role'], (int)$user['user_id']);
        return ['success' => true, 'role' => $user['role'], 'banned' => (bool)$user['is_banned']];
    }

    // ---- Google sign-in (Firebase) ---------------------------------------------------------

    /**
     * Signs a voter in with a Firebase ID token from the browser.
     * Existing account (matched on the Google-verified email): signed in.
     * No account yet: the verified Google identity is parked in the session and the caller
     * shows the "finish registration" form (National ID and constituency are still required).
     */
    public function loginWithGoogle(string $idToken): array {
        if ($this->tooManyFailuresFromHere()) {
            return ['success' => false, 'message' => 'Too many failed attempts from this connection. Wait a few minutes and try again.'];
        }
        try {
            $claims = (new FirebaseTokenVerifier())->verify($idToken);
        } catch (Throwable $e) {
            error_log('Google sign-in rejected: ' . $e->getMessage());
            ActivityLog::record(null, 'login_fail');
            return ['success' => false, 'message' => 'We could not confirm your Google sign-in. ' . $e->getMessage()];
        }

        $email = strtolower(trim((string)$claims['email']));
        $user  = $this->userModel->findByEmail($email);

        if (!$user) {
            $_SESSION['firebase_google_pending'] = [
                'email' => $email,
                'name'  => trim((string)($claims['name'] ?? '')),
                'uid'   => (string)$claims['sub'],
                'at'    => time(),
            ];
            return ['success' => false, 'needs_registration' => true,
                    'message' => 'Almost there. Add your National ID and constituency to finish creating your voter account.'];
        }

        if ($this->recentFailures((int)$user['user_id']) >= LOGIN_MAX_FAILURES) {
            return ['success' => false, 'message' => 'This account is temporarily locked after repeated failed sign-ins. Try again in 15 minutes.'];
        }

        // Google has already proved this person controls the email address.
        if ($user['verification_status'] !== 'verified') {
            $this->userModel->verifyEmail((int)$user['user_id']);
            AuditLogger::log('EMAIL_VERIFIED', 'Email verified through Google sign-in', 'system', (int)$user['user_id']);
            $user = $this->userModel->findByEmail($email);
        }
        unset($_SESSION['firebase_google_pending']);
        return $this->startUserSession($user, 'Signed in with Google');
    }

    /** The Google identity waiting for "finish registration", or null if there is none or it is stale. */
    public static function pendingGoogle(): ?array {
        $p = $_SESSION['firebase_google_pending'] ?? null;
        if (!is_array($p) || time() - (int)($p['at'] ?? 0) > 15 * 60) {
            unset($_SESSION['firebase_google_pending']);
            return null;
        }
        return $p;
    }

    public function completeGoogleRegistration(array $data): array {
        $pending = self::pendingGoogle();
        if (!$pending) {
            return ['success' => false, 'expired' => true, 'message' => 'Your Google sign-in timed out. Choose "Continue with Google" again.'];
        }
        $fullName   = is_string($data['full_name'] ?? null) ? trim(preg_replace('/\s+/', ' ', $data['full_name'])) : '';
        $nationalId = is_string($data['national_id'] ?? null) ? preg_replace('/\s+/', '', $data['national_id']) : '';
        $areaId     = filter_var($data['area_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
        $email      = $pending['email'];

        if ($error = $this->validateIdentity($fullName, $nationalId, $areaId)) {
            return ['success' => false, 'message' => $error];
        }
        if ($this->userModel->findByEmail($email)) {
            unset($_SESSION['firebase_google_pending']);
            return ['success' => false, 'expired' => true, 'message' => 'An account with that email already exists. Choose "Continue with Google" to sign in.'];
        }
        if ($this->userModel->findByNationalId($nationalId)) {
            return ['success' => false, 'message' => 'That National ID is already registered.'];
        }

        try {
            // No password: this account signs in with Google. The random hash can never be guessed.
            $userId = $this->userModel->create($fullName, $nationalId, $email, bin2hex(random_bytes(32)), $areaId);
            $this->userModel->verifyEmail($userId);
        } catch (Throwable $e) {
            return ['success' => false, 'message' => 'We could not create the account. Check your details and try again.'];
        }
        unset($_SESSION['firebase_google_pending']);
        ActivityLog::record($userId, 'register', $areaId);
        AuditLogger::log('VOTER_REGISTERED', "New voter registered with Google: {$fullName}", 'system', $userId);
        (new RiskService())->scoreNeighbours($userId);

        return $this->startUserSession($this->userModel->findById($userId), 'Signed in with Google');
    }

    /** Signs in or begins voter registration using a profile validated by GoogleOAuth. */
    public function loginWithGoogleProfile(array $profile): array {
        if ($this->tooManyFailuresFromHere()) {
            return ['success' => false, 'message' => 'Too many failed attempts from this connection. Wait a few minutes and try again.'];
        }
        $googleId = $profile['sub'] ?? null;
        $email = $profile['email'] ?? null;
        if (!is_string($googleId) || $googleId === '' || strlen($googleId) > 64
            || !is_string($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            ActivityLog::record(null, 'login_fail');
            return ['success' => false, 'message' => 'We could not confirm your Google sign-in. Please try again.'];
        }
        $googleId = trim($googleId);
        if ($googleId === '') {
            ActivityLog::record(null, 'login_fail');
            return ['success' => false, 'message' => 'We could not confirm your Google sign-in. Please try again.'];
        }
        $email = strtolower(trim($email));
        $user = $this->userModel->findByGoogleId($googleId);

        if (!$user) {
            $user = $this->userModel->findByEmail($email);
            if ($user) {
                if (!empty($user['google_id']) && !hash_equals((string)$user['google_id'], $googleId)) {
                    return ['success' => false, 'message' => 'That email is already linked to another Google account.'];
                }
                if ($this->recentFailures((int)$user['user_id']) >= LOGIN_MAX_FAILURES) {
                    return ['success' => false, 'message' => 'This account is temporarily locked after repeated failed sign-ins. Try again in 15 minutes.'];
                }
                $this->userModel->linkGoogle((int)$user['user_id'], $googleId);
                AuditLogger::log('GOOGLE_LINKED', 'Google account linked to existing voter', $user['role'], (int)$user['user_id']);
                $user = $this->userModel->findById((int)$user['user_id']);
            }
        }

        if ($user) {
            if ($this->recentFailures((int)$user['user_id']) >= LOGIN_MAX_FAILURES) {
                return ['success' => false, 'message' => 'This account is temporarily locked after repeated failed sign-ins. Try again in 15 minutes.'];
            }
            if ($user['verification_status'] !== 'verified') {
                $this->userModel->verifyEmail((int)$user['user_id']);
                $user = $this->userModel->findById((int)$user['user_id']);
            }
            unset($_SESSION['google_oauth_pending']);
            return $this->startUserSession($user, 'Signed in with Google');
        }

        $_SESSION['google_oauth_pending'] = [
            'sub' => $googleId,
            'email' => $email,
            'name' => is_string($profile['name'] ?? null) ? trim($profile['name']) : '',
            'at' => time(),
        ];
        return ['success' => true, 'status' => 'needs_profile'];
    }

    /** Creates the voter profile for a new OAuth identity held in the session. */
    public function completeGoogleSignup(array $pending, array $data): array {
        if (time() - (int)($pending['at'] ?? 0) > 15 * 60 || (int)($pending['at'] ?? 0) > time() + 60
            || !is_string($pending['sub'] ?? null) || $pending['sub'] === '' || strlen($pending['sub']) > 64
            || !is_string($pending['email'] ?? null) || !filter_var($pending['email'], FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'message' => 'Your Google sign-in expired. Please start again.'];
        }
        $fullName = is_string($data['full_name'] ?? null) ? trim(preg_replace('/\s+/', ' ', $data['full_name'])) : '';
        $nationalId = is_string($data['national_id'] ?? null) ? preg_replace('/\s+/', '', $data['national_id']) : '';
        $areaId = filter_var($data['area_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
        if ($error = $this->validateIdentity($fullName, $nationalId, $areaId)) {
            return ['success' => false, 'message' => $error];
        }
        $email = strtolower(trim($pending['email']));
        $googleId = $pending['sub'];
        if ($this->userModel->findByEmail($email) || $this->userModel->findByGoogleId($googleId)) {
            return ['success' => false, 'message' => 'An account for this Google address already exists. Sign in with Google instead.'];
        }
        if ($this->userModel->findByNationalId($nationalId)) {
            return ['success' => false, 'message' => 'That National ID is already registered.'];
        }

        try {
            $userId = $this->userModel->createFromGoogle($fullName, $nationalId, $email, $googleId, $areaId);
        } catch (Throwable $e) {
            return ['success' => false, 'message' => 'We could not create the account. Check your details and try again.'];
        }
        ActivityLog::record($userId, 'register', $areaId);
        AuditLogger::log('VOTER_REGISTERED', "New voter registered with Google: {$fullName}", 'system', $userId);
        (new RiskService())->scoreNeighbours($userId);
        return $this->startUserSession($this->userModel->findById($userId), 'Signed in with Google');
    }

    private function recentFailures(int $userId): int {
        return (int)Database::getInstance()->fetchValue(
            "SELECT COUNT(*) FROM activity_events WHERE user_id = ? AND event_type = 'login_fail'
             AND created_at > DATE_SUB(NOW(), INTERVAL 15 MINUTE)", 'i', $userId
        );
    }

    private function tooManyFailuresFromHere(): bool {
        return (int)Database::getInstance()->fetchValue(
            "SELECT COUNT(*) FROM activity_events WHERE ip_hash = ? AND event_type = 'login_fail'
             AND created_at > DATE_SUB(NOW(), INTERVAL 15 MINUTE)", 's', Security::ipHash()
        ) >= 20;
    }

    public function register(array $data): array {
        $fullName   = trim(preg_replace('/\s+/', ' ', $data['full_name'] ?? ''));
        $nationalId = preg_replace('/\s+/', '', $data['national_id'] ?? '');
        $email      = strtolower(trim($data['email'] ?? ''));
        $password   = $data['password'] ?? '';
        $confirm    = $data['confirm_password'] ?? '';
        $areaId     = (int)($data['area_id'] ?? 0);

        if ($fullName === '' || $nationalId === '' || $email === '' || $password === '' || !$areaId) {
            return ['success' => false, 'message' => 'Fill in every field, including your constituency.'];
        }
        if ($error = $this->validateIdentity($fullName, $nationalId, $areaId)) {
            return ['success' => false, 'message' => $error];
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'message' => 'That email address does not look right.'];
        }
        if (strlen($password) < 8 || !preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
            return ['success' => false, 'message' => 'Use a password of at least 8 characters with letters and numbers.'];
        }
        if ($password !== $confirm) {
            return ['success' => false, 'message' => 'The two passwords do not match.'];
        }
        if ($this->userModel->findByEmail($email)) {
            return ['success' => false, 'message' => 'An account with that email already exists.'];
        }
        if ($this->userModel->findByNationalId($nationalId)) {
            return ['success' => false, 'message' => 'That National ID is already registered.'];
        }

        try {
            $userId = $this->userModel->create($fullName, $nationalId, $email, $password, $areaId);
        } catch (Throwable $e) {
            return ['success' => false, 'message' => 'We could not create the account. Check your details and try again.'];
        }
        ActivityLog::record($userId, 'register', $areaId);
        AuditLogger::log('VOTER_REGISTERED', "New voter registered: {$fullName}", 'system', $userId);
        // A burst of registrations from one address changes the picture for every account on it.
        (new RiskService())->scoreNeighbours($userId);

        return ['success' => true, 'user_id' => $userId, 'message' => 'Your account is ready. Sign in to verify your email and vote.'];
    }

    /** Checks shared by both registration paths. Returns an error message, or null when all is well. */
    private function validateIdentity(string $fullName, string $nationalId, int $areaId): ?string {
        if ($fullName === '' || $nationalId === '' || !$areaId) {
            return 'Fill in every field, including your constituency.';
        }
        if (mb_strlen($fullName) < 3 || mb_strlen($fullName) > 100) {
            return 'Enter your full name as it appears on your National ID.';
        }
        if (!preg_match('/^(\d{10}|\d{13}|\d{17})$/', $nationalId)) {
            return 'A National ID number has 10, 13 or 17 digits.';
        }
        if (!(new AreaModel())->findById($areaId)) {
            return 'Choose a constituency from the list.';
        }
        return null;
    }

    public function logout(): void {
        $role = $_SESSION['user_role'] ?? 'system';
        $id   = $_SESSION['user_data']['user_id'] ?? null;
        if (isset($_SESSION['user_role'])) {
            AuditLogger::log('USER_LOGOUT', 'Signed out', $role, $id ? (int)$id : null);
        }
        session_unset();
        session_destroy();
    }
}
