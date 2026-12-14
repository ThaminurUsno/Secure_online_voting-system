<?php
// classes/models/UnbanModel.php - ban appeals and the AI suggestion stored beside each decision

class UnbanModel {
    private Database $db;

    public const PRIORITY_ORDER = "FIELD(ur.ai_priority, 'urgent', 'high', 'normal', 'low')";

    public function __construct() {
        $this->db = Database::getInstance();
    }

    /** @return int new request id, or 0 if the voter already has one waiting */
    public function submit(int $userId, string $message): int {
        if ($this->userHasPendingRequest($userId)) return 0;
        $this->db->execute("INSERT INTO unban_requests (user_id, message, requested_at) VALUES (?, ?, NOW())", 'is', $userId, $message);
        return $this->db->lastInsertId();
    }

    private const SELECT_FULL = "SELECT ur.*, u.full_name, u.email, u.national_id, u.registered_at, u.ban_reason, u.verification_status,
                                        u.area_id, a.name AS area_name,
                                        r.score AS risk_score, r.level AS risk_level, r.reasons AS risk_reasons,
                                        rv.full_name AS reviewer_name
                                 FROM unban_requests ur
                                 JOIN users u ON ur.user_id = u.user_id
                                 LEFT JOIN areas a ON a.area_id = u.area_id
                                 LEFT JOIN risk_scores r ON r.user_id = u.user_id
                                 LEFT JOIN users rv ON rv.user_id = ur.reviewed_by";

    public function findById(int $id): ?array {
        return $this->db->fetchOne(self::SELECT_FULL . " WHERE ur.request_id = ?", 'i', $id);
    }

    /** Waiting appeals, most urgent first. Appeals are analysed before this is called, so every row has a priority. */
    public function getPending(): array {
        return $this->db->fetchAll(
            self::SELECT_FULL . " WHERE ur.status = 'pending' ORDER BY " . self::PRIORITY_ORDER . ", ur.requested_at ASC"
        );
    }

    public function getDecided(int $limit = 30): array {
        return $this->db->fetchAll(
            self::SELECT_FULL . " WHERE ur.status <> 'pending' ORDER BY ur.reviewed_at DESC LIMIT ?", 'i', $limit
        );
    }

    public function countPending(): int {
        return (int)$this->db->fetchValue("SELECT COUNT(*) FROM unban_requests WHERE status = 'pending'");
    }

    public function userHasPendingRequest(int $userId): bool {
        return $this->db->fetchOne("SELECT request_id FROM unban_requests WHERE user_id = ? AND status = 'pending'", 'i', $userId) !== null;
    }

    public function latestForUser(int $userId): ?array {
        return $this->db->fetchOne(
            "SELECT * FROM unban_requests WHERE user_id = ? ORDER BY request_id DESC LIMIT 1", 'i', $userId
        );
    }

    public function saveAi(int $requestId, array $ai): void {
        $this->db->execute(
            "UPDATE unban_requests
                SET ai_label = ?, ai_confidence = ?, ai_priority = ?, ai_summary = ?, ai_keywords = ?, ai_engine = ?
              WHERE request_id = ?",
            'sdssssi',
            $ai['label'], (float)$ai['confidence'], $ai['priority'], mb_substr($ai['summary'], 0, 480),
            implode(', ', $ai['keywords'] ?? []), $ai['engine'] ?? $ai['model'] ?? 'unknown', $requestId
        );
    }

    /** Records the moderator's decision. The AI fields are left exactly as they were. */
    public function decide(int $requestId, string $status, int $moderatorId, ?string $finalLabel, string $note): bool {
        $changed = $this->db->execute(
            "UPDATE unban_requests
                SET status = ?, reviewed_at = NOW(), reviewed_by = ?, final_label = ?, moderator_note = ?
              WHERE request_id = ? AND status = 'pending'",
            'sissi', $status, $moderatorId, $finalLabel, $note !== '' ? mb_substr($note, 0, 480) : null, $requestId
        );
        return $changed > 0;
    }

    /** Appeals a moderator has labelled, used to retrain the triage model. */
    public function labelledSamples(): array {
        return $this->db->fetchAll(
            "SELECT message AS text, final_label AS label FROM unban_requests
             WHERE status <> 'pending' AND final_label IS NOT NULL AND final_label <> ''"
        );
    }

    /** How often the moderator's reason matched the AI's suggestion. */
    public function agreementStats(): array {
        $row = $this->db->fetchOne(
            "SELECT COUNT(*) AS reviewed,
                    SUM(ai_label IS NOT NULL) AS with_ai,
                    SUM(ai_label IS NOT NULL AND ai_label = final_label) AS agreed
             FROM unban_requests WHERE status <> 'pending'"
        ) ?: [];
        return [
            'reviewed' => (int)($row['reviewed'] ?? 0),
            'with_ai'  => (int)($row['with_ai'] ?? 0),
            'agreed'   => (int)($row['agreed'] ?? 0),
        ];
    }
}
