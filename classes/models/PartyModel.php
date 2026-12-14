<?php
// classes/models/PartyModel.php

class PartyModel {
    private Database $db;

    public function __construct() {
        $this->db = Database::getInstance();
    }

    public function getAll(): array {
        return $this->db->fetchAll(
            "SELECT p.*, COUNT(c.candidate_id) AS candidate_count
             FROM parties p LEFT JOIN candidates c ON p.party_id = c.party_id
             GROUP BY p.party_id ORDER BY p.name ASC"
        );
    }

    public function findById(int $id): ?array {
        return $this->db->fetchOne("SELECT * FROM parties WHERE party_id = ?", 'i', $id);
    }

    public function findByName(string $name): ?array {
        return $this->db->fetchOne("SELECT * FROM parties WHERE name = ?", 's', $name);
    }

    public function findByAbbreviation(string $abbr): ?array {
        return $this->db->fetchOne("SELECT * FROM parties WHERE abbreviation = ?", 's', $abbr);
    }

    public function create(string $name, string $abbreviation, string $color, string $description = '', string $logoUrl = ''): int {
        $this->db->execute(
            "INSERT INTO parties (name, abbreviation, color, description, logo_url) VALUES (?, ?, ?, ?, ?)",
            'sssss', $name, $abbreviation, $color, $description, $logoUrl
        );
        return $this->db->lastInsertId();
    }

    public function update(int $id, string $name, string $abbreviation, string $color, string $description = ''): bool {
        $this->db->execute(
            "UPDATE parties SET name = ?, abbreviation = ?, color = ?, description = ? WHERE party_id = ?",
            'ssssi', $name, $abbreviation, $color, $description, $id
        );
        return true;
    }

    public function delete(int $id): bool {
        return $this->db->execute("DELETE FROM parties WHERE party_id = ?", 'i', $id) > 0;
    }

    public function hasCandidates(int $id): bool {
        return (int)$this->db->fetchValue("SELECT COUNT(*) FROM candidates WHERE party_id = ?", 'i', $id) > 0;
    }
}
