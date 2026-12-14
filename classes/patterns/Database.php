<?php

// DESIGN PATTERN: SINGLETON
// Only one database connection exists per request.

class Database {
    private static ?Database $instance = null;
    private mysqli $connection;

    private function __construct() {
        // Throw exceptions instead of failing silently. The duplicate-vote guard relies on this.
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        try {
            $this->connection = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
        } catch (mysqli_sql_exception $e) {
            http_response_code(503);
            echo '<!DOCTYPE html><meta charset="utf-8"><title>Database unavailable</title>'
               . '<body style="font-family:system-ui,sans-serif;max-width:560px;margin:12vh auto;padding:0 20px;line-height:1.55">'
               . '<h1 style="font-size:1.4rem">The database is not reachable</h1>'
               . '<p>Start MySQL in the XAMPP control panel, then import <code>sql/cse327_voting.sql</code> '
               . 'in phpMyAdmin if you have not done so yet.</p>'
               . '<p style="color:#666;font-size:.9rem">Details: ' . htmlspecialchars($e->getMessage()) . '</p></body>';
            exit;
        }
        $this->connection->set_charset('utf8mb4');
        // Keep MySQL's NOW() in step with PHP's clock (Asia/Dhaka, UTC+6).
        $this->connection->query("SET time_zone = '+06:00'");
    }

    private function __clone() {}

    public function __wakeup() {
        throw new Exception('Cannot unserialize singleton.');
    }

    public static function getInstance(): Database {
        if (self::$instance === null) {
            self::$instance = new Database();
        }
        return self::$instance;
    }

    public function getConnection(): mysqli {
        return $this->connection;
    }

    public function query(string $sql, string $types = '', ...$params): mysqli_result|bool {
        $stmt = $this->connection->prepare($sql);
        if ($types !== '' && $params) {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();
        $result = $stmt->get_result();
        $stmt->close();
        return $result !== false ? $result : true;
    }

    public function fetchAll(string $sql, string $types = '', ...$params): array {
        $result = $this->query($sql, $types, ...$params);
        return $result instanceof mysqli_result ? $result->fetch_all(MYSQLI_ASSOC) : [];
    }

    public function fetchOne(string $sql, string $types = '', ...$params): ?array {
        $result = $this->query($sql, $types, ...$params);
        if ($result instanceof mysqli_result) {
            $row = $result->fetch_assoc();
            return $row ?: null;
        }
        return null;
    }

    public function fetchValue(string $sql, string $types = '', ...$params) {
        $row = $this->fetchOne($sql, $types, ...$params);
        return $row ? array_values($row)[0] : null;
    }

    public function execute(string $sql, string $types = '', ...$params): int {
        $stmt = $this->connection->prepare($sql);
        if ($types !== '' && $params) {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();
        $affected = $stmt->affected_rows;
        $stmt->close();
        return $affected;
    }

    public function lastInsertId(): int {
        return (int)$this->connection->insert_id;
    }

    public function begin(): void    { $this->connection->begin_transaction(); }
    public function commit(): void   { $this->connection->commit(); }
    public function rollback(): void { $this->connection->rollback(); }
}
