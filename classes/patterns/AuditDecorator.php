<?php

// DESIGN PATTERN: DECORATOR
// Wraps any action with audit logging, without changing the action itself.

class ConcreteAction implements ActionInterface {
    private $callable;

    public function __construct(callable $callable) {
        $this->callable = $callable;
    }

    public function execute(array $params = []): mixed {
        return ($this->callable)($params);
    }
}

class AuditDecorator implements ActionInterface {
    private ActionInterface $wrappedAction;
    private string $actionType;
    private string $description;
    private string $actorRole;
    private ?int   $actorId;

    public function __construct(ActionInterface $wrappedAction, string $actionType, string $description, string $actorRole, ?int $actorId = null) {
        $this->wrappedAction = $wrappedAction;
        $this->actionType    = $actionType;
        $this->description   = $description;
        $this->actorRole     = $actorRole;
        $this->actorId       = $actorId;
    }

    public function execute(array $params = []): mixed {
        $result = $this->wrappedAction->execute($params);
        // Only log actions that actually happened. A falsy result means nothing changed.
        if ($result !== false && $result !== null) {
            AuditLogger::log($this->actionType, $this->description, $this->actorRole, $this->actorId);
        }
        return $result;
    }
}

// Writes hash-chained, append-only audit entries.
// entry_hash = SHA-256( prev_hash | role | actor | action | description | timestamp )
// Changing or deleting any old row makes every later hash fail verification.
class AuditLogger {
    private const GENESIS = '0000000000000000000000000000000000000000000000000000000000000000';

    public static function log(string $actionType, string $description, string $actorRole = 'system', ?int $actorId = null): void {
        try {
            $db = Database::getInstance();
            // Serialise writers so two requests cannot extend the chain from the same row.
            $db->query("SELECT GET_LOCK('audit_chain', 5)");
            try {
                $prev     = $db->fetchOne("SELECT entry_hash FROM audit_logs ORDER BY log_id DESC LIMIT 1");
                $prevHash = $prev['entry_hash'] ?? self::GENESIS;
                $ts       = date('Y-m-d H:i:s');
                $hash     = self::hashRow($prevHash, $actorRole, $actorId, $actionType, $description, $ts);
                $db->execute(
                    "INSERT INTO audit_logs (actor_role, actor_id, action_type, description, timestamp, prev_hash, entry_hash)
                     VALUES (?, ?, ?, ?, ?, ?, ?)",
                    'sisssss', $actorRole, $actorId, $actionType, $description, $ts, $prevHash, $hash
                );
            } finally {
                $db->query("SELECT RELEASE_LOCK('audit_chain')");
            }
        } catch (Throwable $e) {
            // A logging failure must never block the action being logged.
            error_log('AuditLogger::log failed: ' . $e->getMessage());
        }
    }

    public static function logFromSession(string $actionType, string $description): void {
        self::log($actionType, $description, $_SESSION['user_role'] ?? 'system', $_SESSION['user_data']['user_id'] ?? null);
    }

    public static function hashRow(string $prev, string $role, ?int $actorId, string $action, string $desc, string $ts): string {
        return hash('sha256', $prev . '|' . $role . '|' . ($actorId === null ? '' : $actorId) . '|' . $action . '|' . $desc . '|' . $ts);
    }

    /** Walks the whole chain and reports the first row that does not match. */
    public static function verifyChain(): array {
        $db = Database::getInstance();
        $prev = self::GENESIS;
        $checked = 0;
        $lastId = 0;
        while (true) {
            $rows = $db->fetchAll(
                "SELECT * FROM audit_logs WHERE log_id > ? ORDER BY log_id ASC LIMIT 500", 'i', $lastId
            );
            if (!$rows) break;
            foreach ($rows as $r) {
                $expected = self::hashRow($prev, $r['actor_role'], $r['actor_id'] === null ? null : (int)$r['actor_id'],
                                          $r['action_type'], $r['description'], $r['timestamp']);
                if ($r['prev_hash'] !== $prev || $r['entry_hash'] !== $expected) {
                    return ['ok' => false, 'checked' => $checked, 'broken_at' => (int)$r['log_id']];
                }
                $prev = $r['entry_hash'];
                $lastId = (int)$r['log_id'];
                $checked++;
            }
        }
        return ['ok' => true, 'checked' => $checked, 'broken_at' => null, 'head' => $prev];
    }
}
