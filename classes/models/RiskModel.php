<?php
// classes/models/RiskModel.php - behavioural features and stored anomaly scores
//
// Everything here is metadata about HOW an account behaved (counts and timings).
// Nothing in this file, or in the AI service it feeds, can see or infer a ballot choice.

class RiskModel {
    private Database $db;

    public function __construct() {
        $this->db = Database::getInstance();
    }

    private const FEATURE_SQL = "
        SELECT u.user_id,
          (SELECT COUNT(DISTINCT e2.user_id) FROM activity_events e1
             JOIN activity_events e2 ON e2.ip_hash = e1.ip_hash AND e2.event_type = 'register'
            WHERE e1.user_id = u.user_id AND e1.event_type = 'register'
              AND ABS(TIMESTAMPDIFF(HOUR, e1.created_at, e2.created_at)) <= 24) AS regs_same_ip_24h,
          (SELECT COUNT(DISTINCT e2.user_id) FROM activity_events e1
             JOIN activity_events e2 ON e2.ip_hash = e1.ip_hash AND e2.event_type = 'register' AND e2.area_id = e1.area_id
            WHERE e1.user_id = u.user_id AND e1.event_type = 'register'
              AND ABS(TIMESTAMPDIFF(HOUR, e1.created_at, e2.created_at)) <= 24) AS regs_same_ip_area_24h,
          (SELECT COUNT(*) FROM activity_events x WHERE x.user_id = u.user_id AND x.event_type = 'otp_sent')   AS otp_requests,
          (SELECT COUNT(*) FROM activity_events x WHERE x.user_id = u.user_id AND x.event_type = 'otp_fail')   AS otp_failures,
          (SELECT COUNT(*) FROM activity_events x WHERE x.user_id = u.user_id AND x.event_type = 'login_fail') AS failed_logins,
          (SELECT COUNT(*) FROM activity_events x WHERE x.user_id = u.user_id AND x.event_type = 'login_ok'
              AND x.created_at <= DATE_ADD(u.registered_at, INTERVAL 24 HOUR)) AS login_count_24h,
          (SELECT COUNT(DISTINCT x.ip_hash) FROM activity_events x WHERE x.user_id = u.user_id) AS distinct_ips,
          (SELECT COUNT(DISTINCT x.ua_hash) FROM activity_events x WHERE x.user_id = u.user_id) AS distinct_user_agents,
          (SELECT TIMESTAMPDIFF(MINUTE, u.registered_at, v.voted_at) FROM votes v WHERE v.user_id = u.user_id) AS minutes_reg_to_vote
        FROM users u";

    public const FEATURE_KEYS = [
        'regs_same_ip_24h', 'regs_same_ip_area_24h', 'otp_requests', 'otp_failures', 'failed_logins',
        'login_count_24h', 'distinct_ips', 'distinct_user_agents', 'minutes_reg_to_vote',
    ];

    /** @return array<int, array<string, float|int|null>> keyed by user id */
    public function featuresFor(array $userIds): array {
        $out = [];
        foreach (array_chunk(array_map('intval', $userIds), 100) as $chunk) {
            if (!$chunk) continue;
            $marks = implode(',', array_fill(0, count($chunk), '?'));
            $rows = $this->db->fetchAll(self::FEATURE_SQL . " WHERE u.user_id IN ($marks)", str_repeat('i', count($chunk)), ...$chunk);
            foreach ($rows as $r) {
                $uid = (int)$r['user_id'];
                $feat = [];
                foreach (self::FEATURE_KEYS as $k) {
                    $feat[$k] = $r[$k] === null ? null : (float)$r[$k];
                }
                $out[$uid] = $feat;
            }
        }
        return $out;
    }

    public function save(int $userId, float $score, string $level, array $reasons, array $features, string $engine): void {
        $old = $this->get($userId);
        // Keep a moderator's earlier review unless the picture has clearly got worse.
        $status = 'open';
        if ($old && $old['review_status'] !== 'open' && $score < (float)$old['score'] + 10) {
            $status = $old['review_status'];
        }
        $this->db->execute(
            "INSERT INTO risk_scores (user_id, score, level, reasons, features, engine, review_status, scored_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
             ON DUPLICATE KEY UPDATE score = VALUES(score), level = VALUES(level), reasons = VALUES(reasons),
                                     features = VALUES(features), engine = VALUES(engine),
                                     review_status = VALUES(review_status), scored_at = NOW()",
            'idsssss', $userId, $score, $level, json_encode($reasons), json_encode($features), $engine, $status
        );
    }

    public function get(int $userId): ?array {
        $row = $this->db->fetchOne("SELECT * FROM risk_scores WHERE user_id = ?", 'i', $userId);
        return $row ? $this->decode($row) : null;
    }

    private function decode(array $row): array {
        $row['reasons']  = json_decode($row['reasons'] ?? '[]', true) ?: [];
        $row['features'] = json_decode($row['features'] ?? '[]', true) ?: [];
        return $row;
    }

    /** Accounts whose score is missing or older than their latest activity. */
    public function staleUserIds(int $limit = 300): array {
        $rows = $this->db->fetchAll(
            "SELECT u.user_id FROM users u LEFT JOIN risk_scores r ON r.user_id = u.user_id
             WHERE r.user_id IS NULL
                OR EXISTS (SELECT 1 FROM activity_events e WHERE e.user_id = u.user_id AND e.created_at > r.scored_at)
             LIMIT ?", 'i', $limit
        );
        return array_map(fn($r) => (int)$r['user_id'], $rows);
    }

    public function allUserIds(): array {
        return array_map(fn($r) => (int)$r['user_id'], $this->db->fetchAll("SELECT user_id FROM users"));
    }

    /** Open flags for the moderator queue, highest score first. */
    public function openFlags(int $limit = 50): array {
        $rows = $this->db->fetchAll(
            "SELECT r.*, u.full_name, u.email, u.is_banned, u.verification_status, u.registered_at, a.name AS area_name,
                    EXISTS (SELECT 1 FROM votes v WHERE v.user_id = u.user_id) AS has_voted
             FROM risk_scores r
             JOIN users u ON u.user_id = r.user_id
             LEFT JOIN areas a ON a.area_id = u.area_id
             WHERE r.level IN ('medium','high') AND r.review_status = 'open' AND u.role = 'voter'
             ORDER BY r.score DESC LIMIT ?", 'i', $limit
        );
        return array_map(fn($r) => $this->decode($r), $rows);
    }

    public function counts(): array {
        $rows = $this->db->fetchAll(
            "SELECT level, review_status, COUNT(*) AS n FROM risk_scores GROUP BY level, review_status"
        );
        $out = ['high_open' => 0, 'medium_open' => 0, 'low' => 0, 'dismissed' => 0, 'actioned' => 0, 'scored' => 0];
        foreach ($rows as $r) {
            $n = (int)$r['n'];
            $out['scored'] += $n;
            if ($r['level'] === 'low') $out['low'] += $n;
            elseif ($r['review_status'] === 'open') $out[$r['level'] . '_open'] += $n;
            elseif ($r['review_status'] === 'dismissed') $out['dismissed'] += $n;
            else $out['actioned'] += $n;
        }
        return $out;
    }

    public function review(int $userId, string $status, int $moderatorId, string $note): bool {
        $this->db->execute(
            "UPDATE risk_scores SET review_status = ?, reviewed_by = ?, reviewed_at = NOW(), review_note = ? WHERE user_id = ?",
            'sisi', $status, $moderatorId, $note !== '' ? mb_substr($note, 0, 480) : null, $userId
        );
        return true;
    }

    /** Feature rows of accounts currently rated low, used as "normal" examples when retraining. */
    public function normalRows(): array {
        $ids = array_map(fn($r) => (int)$r['user_id'],
            $this->db->fetchAll("SELECT user_id FROM risk_scores WHERE level = 'low'"));
        return array_values($this->featuresFor($ids));
    }
}
