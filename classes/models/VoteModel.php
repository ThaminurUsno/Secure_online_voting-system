<?php
// classes/models/VoteModel.php
//
// Ballot secrecy by construction:
//   votes   (who voted, receipt code)  - has no candidate column
//   ballots (what was chosen)          - has no user column, no timestamp, random primary key
// A vote writes one row to each inside a single transaction. No query anywhere joins the two.

class VoteModel {
    private Database $db;

    private const RECEIPT_CHARS = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public function __construct() {
        $this->db = Database::getInstance();
    }

    public function hasVoted(int $userId): bool {
        return $this->db->fetchOne("SELECT vote_id FROM votes WHERE user_id = ?", 'i', $userId) !== null;
    }

    public function getReceipt(int $userId): ?array {
        return $this->db->fetchOne(
            "SELECT v.receipt_code, v.voted_at, a.name AS area_name
             FROM votes v JOIN areas a ON a.area_id = v.area_id WHERE v.user_id = ?", 'i', $userId
        );
    }

    /** @return string|null receipt code on success, null if the vote could not be recorded */
    public function cast(int $userId, int $areaId, int $candidateId): ?string {
        $receipt = $this->newReceiptCode();
        $this->db->begin();
        try {
            // UNIQUE KEY unique_voter (user_id) makes a second insert fail at database level.
            $this->db->execute(
                "INSERT INTO votes (user_id, area_id, receipt_code, voted_at) VALUES (?, ?, ?, NOW())",
                'iis', $userId, $areaId, $receipt
            );
            $this->db->execute(
                "INSERT INTO ballots (ballot_uid, candidate_id, area_id) VALUES (?, ?, ?)",
                'sii', bin2hex(random_bytes(16)), $candidateId, $areaId
            );
            $this->db->commit();
            return $receipt;
        } catch (Throwable $e) {
            $this->db->rollback();
            error_log('VoteModel::cast failed: ' . $e->getMessage());
            return null;
        }
    }

    private function newReceiptCode(): string {
        $s = '';
        for ($i = 0; $i < 8; $i++) {
            $s .= self::RECEIPT_CHARS[random_int(0, strlen(self::RECEIPT_CHARS) - 1)];
        }
        return 'BD26-' . substr($s, 0, 4) . '-' . substr($s, 4);
    }

    // ---- Participation figures (never touch ballots) -------------------------------------
    public function countVotes(): int {
        return (int)$this->db->fetchValue("SELECT COUNT(*) FROM votes");
    }

    public function votesPerHour(int $hours = 24): array {
        return $this->db->fetchAll(
            "SELECT DATE_FORMAT(voted_at, '%Y-%m-%d %H:00:00') AS hour_start, COUNT(*) AS n
             FROM votes WHERE voted_at >= DATE_SUB(NOW(), INTERVAL ? HOUR)
             GROUP BY hour_start ORDER BY hour_start", 'i', $hours
        );
    }

    public function turnoutByDivision(): array {
        return $this->db->fetchAll(
            "SELECT a.division,
                    COUNT(DISTINCT u.user_id) AS eligible,
                    COUNT(DISTINCT v.user_id) AS voted
             FROM areas a
             JOIN users u ON u.area_id = a.area_id AND u.verification_status = 'verified' AND u.is_banned = 0
             LEFT JOIN votes v ON v.user_id = u.user_id
             GROUP BY a.division ORDER BY a.division"
        );
    }
}
