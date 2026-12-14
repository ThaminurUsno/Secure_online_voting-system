<?php
// classes/models/CandidateModel.php

class CandidateModel {
    private Database $db;

    private const SELECT = "SELECT c.*, p.name AS party_name, p.abbreviation AS party_abbr, p.color AS party_color,
                                   a.name AS area_name, a.division";
    private const FROM   = " FROM candidates c
                             JOIN parties p ON p.party_id = c.party_id
                             JOIN areas a ON a.area_id = c.area_id";

    public function __construct() {
        $this->db = Database::getInstance();
    }

    /** Admin view, includes live ballot counts. Never shown to voters. */
    public function getAll(): array {
        return $this->db->fetchAll(
            self::SELECT . ", (SELECT COUNT(*) FROM ballots b WHERE b.candidate_id = c.candidate_id) AS vote_count"
            . self::FROM . " ORDER BY a.division, a.name, p.abbreviation"
        );
    }

    public function findById(int $id): ?array {
        return $this->db->fetchOne(
            self::SELECT . ", (SELECT COUNT(*) FROM ballots b WHERE b.candidate_id = c.candidate_id) AS vote_count"
            . self::FROM . " WHERE c.candidate_id = ?", 'i', $id
        );
    }

    /** Voter-safe list for one constituency: no counts. */
    public function listForArea(int $areaId): array {
        return $this->db->fetchAll(
            self::SELECT . self::FROM . " WHERE c.area_id = ? ORDER BY p.abbreviation = 'IND', p.abbreviation, c.name", 'i', $areaId
        );
    }

    /** Returns the candidate only if they stand in the given constituency. */
    public function findInArea(int $candidateId, int $areaId): ?array {
        return $this->db->fetchOne(
            self::SELECT . self::FROM . " WHERE c.candidate_id = ? AND c.area_id = ?", 'ii', $candidateId, $areaId
        );
    }

    public function partyHasCandidateInArea(int $partyId, int $areaId, ?int $ignoreId = null): bool {
        $sql = "SELECT COUNT(*) FROM candidates WHERE party_id = ? AND area_id = ?";
        $types = 'ii';
        $params = [$partyId, $areaId];
        if ($ignoreId) {
            $sql .= " AND candidate_id <> ?";
            $types .= 'i';
            $params[] = $ignoreId;
        }
        return (int)$this->db->fetchValue($sql, $types, ...$params) > 0;
    }

    public function create(string $name, int $partyId, int $areaId, string $bio, string $photoUrl = ''): int {
        $this->db->execute(
            "INSERT INTO candidates (name, party_id, area_id, bio, photo_url) VALUES (?, ?, ?, ?, ?)",
            'siiss', $name, $partyId, $areaId, $bio, $photoUrl !== '' ? $photoUrl : null
        );
        return $this->db->lastInsertId();
    }

    public function update(int $id, string $name, int $partyId, int $areaId, string $bio, ?string $photoUrl = null): bool {
        if ($photoUrl !== null) {
            $this->db->execute(
                "UPDATE candidates SET name = ?, party_id = ?, area_id = ?, bio = ?, photo_url = ? WHERE candidate_id = ?",
                'siissi', $name, $partyId, $areaId, $bio, $photoUrl, $id
            );
        } else {
            $this->db->execute(
                "UPDATE candidates SET name = ?, party_id = ?, area_id = ?, bio = ? WHERE candidate_id = ?",
                'siisi', $name, $partyId, $areaId, $bio, $id
            );
        }
        return true;
    }

    public function delete(int $id): bool {
        return $this->db->execute("DELETE FROM candidates WHERE candidate_id = ?", 'i', $id) > 0;
    }

    public function hasVotes(int $id): bool {
        return (int)$this->db->fetchValue("SELECT COUNT(*) FROM ballots WHERE candidate_id = ?", 'i', $id) > 0;
    }

    public function getTotalVotes(): int {
        return (int)$this->db->fetchValue("SELECT COUNT(*) FROM ballots");
    }
}
