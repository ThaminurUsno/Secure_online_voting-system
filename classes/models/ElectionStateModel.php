<?php
// classes/models/ElectionStateModel.php - election lifecycle state machine

class ElectionStateModel {
    private Database $db;

    // Only these moves are allowed.
    private const TRANSITIONS = [
        'active'    => ['paused', 'closed'],
        'paused'    => ['active', 'closed'],
        'closed'    => ['published'],
        'published' => [],
    ];

    public const STEPS = [
        'active'    => 'Voting open',
        'paused'    => 'Paused',
        'closed'    => 'Voting closed',
        'published' => 'Results published',
    ];

    public function __construct() {
        $this->db = Database::getInstance();
    }

    public function getStatus(): string {
        return $this->db->fetchValue("SELECT status FROM election_state WHERE id = 1") ?? 'active';
    }

    public function getState(): array {
        return $this->db->fetchOne("SELECT * FROM election_state WHERE id = 1")
            ?? ['id' => 1, 'status' => 'active', 'updated_at' => date('Y-m-d H:i:s')];
    }

    public function canTransition(string $to): bool {
        return in_array($to, self::TRANSITIONS[$this->getStatus()] ?? [], true);
    }

    public function transition(string $newStatus): bool {
        if (!$this->canTransition($newStatus)) {
            return false;
        }
        $this->db->execute("UPDATE election_state SET status = ?, updated_at = NOW() WHERE id = 1", 's', $newStatus);
        return true;
    }

    public function isVotingAllowed(): bool {
        return $this->getStatus() === 'active';
    }

    public function isResultsPublished(): bool {
        return $this->getStatus() === 'published';
    }

    public static function label(string $status): string {
        return self::STEPS[$status] ?? ucfirst($status);
    }

    public static function tone(string $status): string {
        return match ($status) {
            'active'    => 'green',
            'paused'    => 'amber',
            'closed'    => 'red',
            'published' => 'blue',
            default     => 'gray',
        };
    }

    public static function statusBadge(string $status): string {
        $iconName = match ($status) { 'active' => 'play', 'paused' => 'pause', 'closed' => 'lock', default => 'trophy' };
        return pill(self::label($status), self::tone($status), $iconName);
    }
}
