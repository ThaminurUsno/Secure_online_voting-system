<?php
// classes/models/AreaModel.php - constituencies

class AreaModel {
    private Database $db;

    public function __construct() {
        $this->db = Database::getInstance();
    }

    public function getAll(): array {
        return $this->db->fetchAll("SELECT * FROM areas ORDER BY division ASC, name ASC");
    }

    public function getGroupedByDivision(): array {
        $grouped = [];
        foreach ($this->getAll() as $row) {
            $grouped[$row['division']][] = $row;
        }
        return $grouped;
    }

    public function findById(int $id): ?array {
        return $this->db->fetchOne("SELECT * FROM areas WHERE area_id = ?", 'i', $id);
    }

    public function findByName(string $name): ?array {
        return $this->db->fetchOne("SELECT * FROM areas WHERE name = ?", 's', $name);
    }

    public function create(string $name, string $division): int {
        $this->db->execute("INSERT INTO areas (name, division) VALUES (?, ?)", 'ss', $name, $division);
        return $this->db->lastInsertId();
    }

    public function delete(int $id): bool {
        return $this->db->execute("DELETE FROM areas WHERE area_id = ?", 'i', $id) > 0;
    }

    /** Reasons an area cannot be removed (it is still referenced). */
    public function usage(int $id): array {
        return [
            'voters'     => (int)$this->db->fetchValue("SELECT COUNT(*) FROM users WHERE area_id = ?", 'i', $id),
            'candidates' => (int)$this->db->fetchValue("SELECT COUNT(*) FROM candidates WHERE area_id = ?", 'i', $id),
        ];
    }

    /** Every constituency with how many voters and candidates it has. */
    public function getWithCounts(): array {
        return $this->db->fetchAll(
            "SELECT a.*,
                    (SELECT COUNT(*) FROM users u WHERE u.area_id = a.area_id) AS voter_count,
                    (SELECT COUNT(*) FROM users u WHERE u.area_id = a.area_id AND u.verification_status = 'verified') AS verified_count,
                    (SELECT COUNT(*) FROM candidates c WHERE c.area_id = a.area_id) AS candidate_count
             FROM areas a
             ORDER BY a.division ASC, a.name ASC"
        );
    }
}
