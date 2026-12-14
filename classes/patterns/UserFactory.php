<?php

// DESIGN PATTERN: FACTORY
// Builds the right user object for a role. Each object knows its own permissions,
// home page and sidebar, so the layout never needs to check role names.

interface UserInterface {
    public function getDashboardUrl(): string;
    public function getRole(): string;
    public function getLabel(): string;
    public function canVote(): bool;
    public function canManageCandidates(): bool;
    public function canManageVoters(): bool;
    public function canViewAuditLogs(): bool;
    /** @return array<int, array{label:string, path:string, icon:string, group?:string}> */
    public function getNavigation(): array;
}

class VoterUser implements UserInterface {
    public function __construct(protected array $data) {}

    public function getDashboardUrl(): string { return url('voter/dashboard.php'); }
    public function getRole(): string { return 'voter'; }
    public function getLabel(): string { return 'Voter'; }
    public function canVote(): bool {
        return ($this->data['verification_status'] ?? '') === 'verified' && empty($this->data['is_banned']);
    }
    public function canManageCandidates(): bool { return false; }
    public function canManageVoters(): bool { return false; }
    public function canViewAuditLogs(): bool { return false; }
    public function getData(): array { return $this->data; }

    public function getNavigation(): array {
        return [
            ['label' => 'Overview',        'path' => 'voter/dashboard.php',  'icon' => 'home'],
            ['label' => 'Verify email',    'path' => 'voter/verify.php',     'icon' => 'mail'],
            ['label' => 'Candidates',      'path' => 'voter/candidates.php', 'icon' => 'users'],
            ['label' => 'Cast your vote',  'path' => 'voter/vote.php',       'icon' => 'ballot'],
            ['label' => 'Results',         'path' => 'voter/results.php',    'icon' => 'trophy'],
        ];
    }
}

class ModeratorUser extends VoterUser {
    public function getDashboardUrl(): string { return url('moderator/dashboard.php'); }
    public function getRole(): string { return 'moderator'; }
    public function getLabel(): string { return 'Moderator'; }
    public function canManageVoters(): bool { return true; }

    public function getNavigation(): array {
        return array_merge([
            ['label' => 'Review desk',   'path' => 'moderator/dashboard.php', 'icon' => 'shield',   'group' => 'Moderation'],
            ['label' => 'Appeals',       'path' => 'moderator/appeals.php',   'icon' => 'inbox',    'group' => 'Moderation'],
            ['label' => 'Voters',        'path' => 'moderator/voters.php',    'icon' => 'users',    'group' => 'Moderation'],
        ], array_map(fn($i) => $i + ['group' => 'My ballot'], [
            ['label' => 'Cast your vote', 'path' => 'voter/vote.php',       'icon' => 'ballot'],
            ['label' => 'Candidates',     'path' => 'voter/candidates.php', 'icon' => 'list'],
            ['label' => 'Results',        'path' => 'voter/results.php',    'icon' => 'trophy'],
        ]));
    }
}

class AdminUser implements UserInterface {
    public function __construct(private array $data) {}

    public function getDashboardUrl(): string { return url('admin/dashboard.php'); }
    public function getRole(): string { return 'admin'; }
    public function getLabel(): string { return 'Administrator'; }
    public function canVote(): bool { return false; }
    public function canManageCandidates(): bool { return true; }
    public function canManageVoters(): bool { return true; }
    public function canViewAuditLogs(): bool { return true; }
    public function getData(): array { return $this->data; }

    public function getNavigation(): array {
        return [
            ['label' => 'Overview',       'path' => 'admin/dashboard.php',  'icon' => 'home',     'group' => 'Election'],
            ['label' => 'Tally',          'path' => 'admin/tally.php',      'icon' => 'chart',    'group' => 'Election'],
            ['label' => 'Constituencies', 'path' => 'admin/areas.php',      'icon' => 'map',      'group' => 'Set-up'],
            ['label' => 'Parties',        'path' => 'admin/parties.php',    'icon' => 'flag',     'group' => 'Set-up'],
            ['label' => 'Candidates',     'path' => 'admin/candidates.php', 'icon' => 'users',    'group' => 'Set-up'],
            ['label' => 'People',         'path' => 'admin/voters.php',     'icon' => 'user',     'group' => 'Oversight'],
            ['label' => 'Audit trail',    'path' => 'admin/audit.php',      'icon' => 'file',     'group' => 'Oversight'],
            ['label' => 'AI operations',  'path' => 'admin/ai.php',         'icon' => 'cpu',      'group' => 'Oversight'],
        ];
    }
}

class UserFactory {
    public static function create(string $role, array $data): UserInterface {
        return match ($role) {
            'admin'     => new AdminUser($data),
            'moderator' => new ModeratorUser($data),
            'voter'     => new VoterUser($data),
            default     => throw new InvalidArgumentException("Unknown role: $role"),
        };
    }

    public static function createFromSession(): ?UserInterface {
        if (!isset($_SESSION['user_role'])) return null;
        return self::create($_SESSION['user_role'], $_SESSION['user_data'] ?? []);
    }
}
