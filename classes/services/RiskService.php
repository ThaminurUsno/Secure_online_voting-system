<?php
// classes/services/RiskService.php - anomaly scoring for voter accounts
//
// Advisory only. This class can write a risk score and a list of reasons. It cannot ban
// anyone, block a vote, or read a ballot. Moderators decide what to do with a flag.

class RiskService {
    private RiskModel $risk;

    public function __construct() {
        $this->risk = new RiskModel();
    }

    /** Score the given accounts. Returns how many were scored and which engine did it. */
    public function scoreUsers(array $userIds): array {
        $userIds = array_values(array_unique(array_map('intval', $userIds)));
        if (!$userIds) return ['scored' => 0, 'engine' => null];

        $features = $this->risk->featuresFor($userIds);
        $engine = 'rules-fallback';
        $results = [];

        $items = [];
        foreach ($features as $uid => $f) {
            $items[] = ['user_id' => $uid, 'features' => $f];
        }
        $response = $items ? AiClient::post('/anomaly/score', ['items' => $items], 12) : null;

        if ($response && isset($response['results'])) {
            $engine = $response['model'] ?? 'iforest';
            foreach ($response['results'] as $r) {
                $results[(int)$r['user_id']] = $r;
            }
        } else {
            foreach ($features as $uid => $f) {
                $results[$uid] = RuleBasedScorer::score($f);
            }
        }

        foreach ($results as $uid => $r) {
            $this->risk->save($uid, (float)$r['score'], $r['level'], $r['reasons'] ?? [], $features[$uid] ?? [], $engine);
        }
        return ['scored' => count($results), 'engine' => $engine];
    }

    /** Incremental: only accounts that are new or have fresh activity since they were last scored. */
    public function refreshStale(int $limit = 300): array {
        return $this->scoreUsers($this->risk->staleUserIds($limit));
    }

    public function scoreAll(): array {
        return $this->scoreUsers($this->risk->allUserIds());
    }

    /** After a registration, also re-score every account that shares the same network address. */
    public function scoreNeighbours(int $userId): void {
        try {
            $db = Database::getInstance();
            $rows = $db->fetchAll(
                "SELECT DISTINCT e2.user_id FROM activity_events e1
                 JOIN activity_events e2 ON e2.ip_hash = e1.ip_hash AND e2.event_type = 'register'
                 WHERE e1.user_id = ? AND e1.event_type = 'register'
                   AND ABS(TIMESTAMPDIFF(HOUR, e1.created_at, e2.created_at)) <= 24", 'i', $userId
            );
            $this->scoreUsers(array_map(fn($r) => (int)$r['user_id'], $rows));
        } catch (Throwable $e) {
            error_log('RiskService::scoreNeighbours failed: ' . $e->getMessage());
        }
    }

    /** Send accounts that currently look ordinary to the service so the baseline reflects real behaviour. */
    public function retrain(): array {
        $rows = $this->risk->normalRows();
        $res = AiClient::post('/anomaly/retrain', ['rows' => $rows], 30);
        return $res ? ['success' => true, 'data' => $res, 'sent' => count($rows)]
                    : ['success' => false, 'message' => 'The AI service did not respond.'];
    }
}

// Used only when the AI service is not running. Simple, transparent thresholds,
// clearly labelled as a fallback wherever the result is shown.
class RuleBasedScorer {
    public static function score(array $f): array {
        $points = 0;
        $reasons = [];
        $add = function (int $p, string $text) use (&$points, &$reasons) { $points += $p; $reasons[] = $text; };
        $v = fn($k) => (float)($f[$k] ?? 0);

        if ($v('regs_same_ip_24h') >= 6)       $add(40, (int)$v('regs_same_ip_24h') . ' accounts were registered from the same network address within 24 hours');
        elseif ($v('regs_same_ip_24h') >= 4)   $add(25, (int)$v('regs_same_ip_24h') . ' accounts were registered from the same network address within 24 hours');
        if ($v('regs_same_ip_area_24h') >= 3)  $add(15, (int)$v('regs_same_ip_area_24h') . ' of those accounts name the same constituency');
        if ($v('otp_failures') >= 5)           $add(25, (int)$v('otp_failures') . ' incorrect verification code attempts');
        elseif ($v('otp_failures') >= 3)       $add(15, (int)$v('otp_failures') . ' incorrect verification code attempts');
        if ($v('otp_requests') >= 4)           $add(10, (int)$v('otp_requests') . ' verification codes were requested');
        if ($v('failed_logins') >= 4)          $add(15, (int)$v('failed_logins') . ' failed sign-in attempts');
        if ($v('distinct_ips') >= 3)           $add(15, 'Signed in from ' . (int)$v('distinct_ips') . ' different network addresses');
        if ($v('distinct_user_agents') >= 3)   $add(10, 'Used ' . (int)$v('distinct_user_agents') . ' different browsers or devices');
        if (isset($f['minutes_reg_to_vote']) && $f['minutes_reg_to_vote'] !== null && (float)$f['minutes_reg_to_vote'] <= 8) {
            $add(20, 'Voted only ' . (int)$f['minutes_reg_to_vote'] . ' minutes after registering');
        }

        $score = (float)min(100, $points);
        $level = $score >= 60 ? 'high' : ($score >= 35 ? 'medium' : 'low');
        return ['score' => $score, 'level' => $level, 'reasons' => $level === 'low' ? [] : array_slice($reasons, 0, 4)];
    }
}
