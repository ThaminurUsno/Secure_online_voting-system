<?php

// DESIGN PATTERN: PROXY
// A gatekeeper that sits in front of an action or a page. The real work only runs
// if the session, the role and any extra condition check out.

interface ActionInterface {
    public function execute(array $params = []): mixed;
}

class AuthProxy implements ActionInterface {
    private ActionInterface $realAction;
    private string $requiredRole;
    private ?string $extraCheck;

    public function __construct(ActionInterface $realAction, string $requiredRole, ?string $extraCheck = null) {
        $this->realAction   = $realAction;
        $this->requiredRole = $requiredRole;
        $this->extraCheck   = $extraCheck;
    }

    public function execute(array $params = []): mixed {
        if (!isset($_SESSION['user_role'])) {
            $this->denyAccess('Please sign in first.', 'index.php');
        }
        if ($_SESSION['user_role'] !== $this->requiredRole) {
            $this->denyAccess('You do not have permission to do that.');
        }
        $user = $_SESSION['user_data'] ?? [];
        if ($this->extraCheck === 'verified' && ($user['verification_status'] ?? '') !== 'verified') {
            $this->denyAccess('Verify your email first.');
        }
        if ($this->extraCheck === 'not_banned' && !empty($user['is_banned'])) {
            $this->denyAccess('Your account is currently banned.');
        }
        return $this->realAction->execute($params);
    }

    private function denyAccess(string $reason, string $redirect = ''): never {
        flash('error', $reason);
        redirect($redirect ?: AccessControl::homeFor($_SESSION['user_role'] ?? ''));
    }
}

// Page-level proxy. Call AccessControl::require(...) at the top of every protected page.
class AccessControl {
    public static function homeFor(string $role): string {
        return match ($role) {
            'admin'     => 'admin/dashboard.php',
            'moderator' => 'moderator/dashboard.php',
            'voter'     => 'voter/dashboard.php',
            default     => 'index.php',
        };
    }

    /**
     * @param string|string[] $roles one role or a list of allowed roles
     */
    public static function require(string|array $roles): void {
        Security::securityHeaders();
        $roles = (array)$roles;

        if (!isset($_SESSION['user_role'])) {
            redirect('index.php');
        }

        self::checkTimeout();
        self::syncUser();

        $current = $_SESSION['user_role'];
        if (!in_array($current, $roles, true)) {
            redirect(self::homeFor($current));
        }

        // A banned voter can only reach the appeal and verification pages.
        if (in_array($current, ['voter', 'moderator'], true) && !empty($_SESSION['user_data']['is_banned'])) {
            $script = basename($_SERVER['SCRIPT_NAME'] ?? '');
            if (!in_array($script, ['unban.php', 'verify.php'], true)) {
                redirect('voter/unban.php');
            }
        }
    }

    // Idle timeout. The clock restarts on every request.
    public static function checkTimeout(): void {
        $limit = SESSION_IDLE_MINUTES * 60;
        if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity']) > $limit) {
            session_unset();
            session_destroy();
            session_start();
            flash('warning', 'You were signed out after ' . SESSION_IDLE_MINUTES . ' minutes of inactivity.');
            redirect('index.php?timeout=1');
        }
        $_SESSION['last_activity'] = time();
    }

    // Re-read the voter's row so bans, verification and role changes apply immediately.
    public static function syncUser(): void {
        if (($_SESSION['user_role'] ?? '') === 'admin') {
            return;
        }
        $id = (int)($_SESSION['user_data']['user_id'] ?? 0);
        $fresh = $id ? (new UserModel())->findById($id) : null;
        if (!$fresh) {
            session_unset();
            session_destroy();
            session_start();
            flash('error', 'That account no longer exists.');
            redirect('index.php');
        }
        $_SESSION['user_data'] = $fresh;
        $_SESSION['user_role'] = $fresh['role'];
    }
}
