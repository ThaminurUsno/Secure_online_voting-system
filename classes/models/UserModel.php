<?php
// classes/models/UserModel.php

class UserModel {
    private Database $db;

    public function __construct() {
        $this->db = Database::getInstance();
    }

    public function findByEmail(string $email): ?array {
        return $this->db->fetchOne(
            "SELECT u.*, a.name AS area_name, a.division
             FROM users u LEFT JOIN areas a ON u.area_id = a.area_id WHERE u.email = ?", 's', $email
        );
    }

    public function findById(int $id): ?array {
        return $this->db->fetchOne(
            "SELECT u.*, a.name AS area_name, a.division
             FROM users u LEFT JOIN areas a ON u.area_id = a.area_id WHERE u.user_id = ?", 'i', $id
        );
    }

    public function findByNationalId(string $nid): ?array {
        return $this->db->fetchOne("SELECT * FROM users WHERE national_id = ?", 's', $nid);
    }

    public function findByGoogleId(string $googleId): ?array {
        return $this->db->fetchOne(
            "SELECT u.*, a.name AS area_name, a.division
             FROM users u LEFT JOIN areas a ON u.area_id = a.area_id WHERE u.google_id = ?", 's', $googleId
        );
    }

    public function linkGoogle(int $userId, string $googleId): void {
        $this->db->execute(
            "UPDATE users SET google_id = ?, verification_status = 'verified' WHERE user_id = ?", 'si', $googleId, $userId
        );
    }

    public function createFromGoogle(string $fullName, string $nationalId, string $email, string $googleId, int $areaId): int {
        $hash = password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);
        $this->db->execute(
            "INSERT INTO users (full_name, national_id, email, password_hash, google_id, area_id, verification_status, registered_at)
             VALUES (?, ?, ?, ?, ?, ?, 'verified', NOW())",
            'sssssi', $fullName, $nationalId, $email, $hash, $googleId, $areaId
        );
        return $this->db->lastInsertId();
    }

    public function create(string $fullName, string $nationalId, string $email, string $password, int $areaId): int {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $this->db->execute(
            "INSERT INTO users (full_name, national_id, email, password_hash, area_id, registered_at) VALUES (?, ?, ?, ?, ?, NOW())",
            'ssssi', $fullName, $nationalId, $email, $hash, $areaId
        );
        return $this->db->lastInsertId();
    }

    public function markLogin(int $userId): void {
        $this->db->execute("UPDATE users SET last_login_at = NOW() WHERE user_id = ?", 'i', $userId);
    }

    public function verifyEmail(int $userId): bool {
        $this->db->execute("UPDATE users SET verification_status = 'verified' WHERE user_id = ?", 'i', $userId);
        return true;
    }

    public function assignModerator(int $userId): bool {
        $user = $this->findById($userId);
        if (!$user || $user['verification_status'] !== 'verified') return false;
        $this->db->execute("UPDATE users SET role = 'moderator' WHERE user_id = ?", 'i', $userId);
        return true;
    }

    public function revokeModerator(int $userId): bool {
        $this->db->execute("UPDATE users SET role = 'voter' WHERE user_id = ?", 'i', $userId);
        return true;
    }

    public function ban(int $userId, string $reason = ''): bool {
        $this->db->execute(
            "UPDATE users SET is_banned = 1, ban_reason = ? WHERE user_id = ?", 'si', $reason !== '' ? $reason : null, $userId
        );
        return true;
    }

    public function unban(int $userId): bool {
        $this->db->execute("UPDATE users SET is_banned = 0, ban_reason = NULL WHERE user_id = ?", 'i', $userId);
        return true;
    }

    public function refreshSession(int $userId): void {
        $user = $this->findById($userId);
        if ($user) {
            $_SESSION['user_data'] = $user;
        }
    }

    /** Headline numbers for dashboards. */
    public function counts(): array {
        $row = $this->db->fetchOne(
            "SELECT COUNT(*) AS total,
                    SUM(verification_status = 'verified') AS verified,
                    SUM(verification_status = 'unverified' AND is_banned = 0) AS unverified,
                    SUM(is_banned = 1) AS banned,
                    SUM(role = 'moderator') AS moderators
             FROM users"
        ) ?: [];
        foreach (['total', 'verified', 'unverified', 'banned', 'moderators'] as $k) {
            $row[$k] = (int)($row[$k] ?? 0);
        }
        return $row;
    }

    /**
     * Searchable, paged list for the people screens.
     * @param array{q?:string,status?:string,area_id?:int} $filters
     * @return array{rows:array,total:int,pages:int,page:int}
     */
    public function search(array $filters, int $page = 1, int $perPage = 15): array {
        $where = ['1=1'];
        $types = '';
        $params = [];

        $q = trim($filters['q'] ?? '');
        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $where[] = "(u.full_name LIKE ? OR u.email LIKE ? OR u.national_id LIKE ?)";
            $types .= 'sss';
            array_push($params, $like, $like, $like);
        }
        switch ($filters['status'] ?? '') {
            case 'verified':   $where[] = "u.verification_status = 'verified' AND u.is_banned = 0"; break;
            case 'unverified': $where[] = "u.verification_status = 'unverified' AND u.is_banned = 0"; break;
            case 'banned':     $where[] = "u.is_banned = 1"; break;
            case 'moderator':  $where[] = "u.role = 'moderator'"; break;
            case 'voted':      $where[] = "EXISTS (SELECT 1 FROM votes v WHERE v.user_id = u.user_id)"; break;
            case 'flagged':    $where[] = "r.level IN ('medium','high') AND r.review_status = 'open'"; break;
        }
        $areaId = (int)($filters['area_id'] ?? 0);
        if ($areaId > 0) {
            $where[] = "u.area_id = ?";
            $types .= 'i';
            $params[] = $areaId;
        }

        $from = " FROM users u
                  LEFT JOIN areas a ON a.area_id = u.area_id
                  LEFT JOIN risk_scores r ON r.user_id = u.user_id
                  WHERE " . implode(' AND ', $where);

        $total = (int)$this->db->fetchValue("SELECT COUNT(*)" . $from, $types, ...$params);
        $pages = max(1, (int)ceil($total / $perPage));
        $page  = min(max(1, $page), $pages);

        $rows = $this->db->fetchAll(
            "SELECT u.*, a.name AS area_name, a.division, r.score AS risk_score, r.level AS risk_level,
                    r.review_status AS risk_review,
                    EXISTS (SELECT 1 FROM votes v WHERE v.user_id = u.user_id) AS has_voted"
            . $from . " ORDER BY u.registered_at DESC LIMIT ? OFFSET ?",
            $types . 'ii', ...array_merge($params, [$perPage, ($page - 1) * $perPage])
        );
        return ['rows' => $rows, 'total' => $total, 'pages' => $pages, 'page' => $page];
    }
}
