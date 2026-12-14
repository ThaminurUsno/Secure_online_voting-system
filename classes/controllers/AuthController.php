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

        session_regenerate_id(true);
        $_SESSION['user_role'] = $user['role'];
        $_SESSION['user_data'] = $user;
        $_SESSION['last_activity'] = time();
        $this->userModel->markLogin((int)$user['user_id']);
        ActivityLog::record((int)$user['user_id'], 'login_ok');
        AuditLogger::log('USER_LOGIN', 'Signed in', $user['role'], (int)$user['user_id']);
        return ['success' => true, 'role' => $user['role'], 'banned' => (bool)$user['is_banned']];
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
        if (mb_strlen($fullName) < 3 || mb_strlen($fullName) > 100) {
            return ['success' => false, 'message' => 'Enter your full name as it appears on your National ID.'];
        }
        if (!preg_match('/^(\d{10}|\d{13}|\d{17})$/', $nationalId)) {
            return ['success' => false, 'message' => 'A National ID number has 10, 13 or 17 digits.'];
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
        if (!(new AreaModel())->findById($areaId)) {
            return ['success' => false, 'message' => 'Choose a constituency from the list.'];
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
