<?php
// classes/Security.php - CSRF protection, request fingerprinting and simple throttling.

class Csrf {
    public static function token(): string {
        if (empty($_SESSION['csrf'])) {
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf'];
    }

    public static function field(): string {
        return '<input type="hidden" name="csrf_token" value="' . e(self::token()) . '">';
    }

    // Call at the top of any page that handles a POST. Stops the request if the token is wrong.
    public static function check(): void {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            return;
        }
        $sent = $_POST['csrf_token'] ?? '';
        if (!is_string($sent) || !hash_equals(self::token(), $sent)) {
            http_response_code(419);
            flash('error', 'Your session expired before the form was sent. Please try again.');
            $back = $_SERVER['HTTP_REFERER'] ?? url('index.php');
            redirect($back);
        }
    }
}

class Security {
    public static function clientIp(): string {
        return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    }

    // Addresses and browsers are only ever stored as keyed hashes.
    public static function ipHash(?string $ip = null): string {
        return hash_hmac('sha256', $ip ?? self::clientIp(), APP_SECRET);
    }

    public static function uaHash(): string {
        return hash_hmac('sha256', $_SERVER['HTTP_USER_AGENT'] ?? 'unknown', APP_SECRET);
    }

    public static function securityHeaders(): void {
        if (headers_sent()) return;
        header('X-Frame-Options: DENY');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: same-origin');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
        header('Cache-Control: no-store');
    }
}

// Records privacy-safe behavioural metadata used by the anomaly model.
class ActivityLog {
    public static function record(?int $userId, string $type, ?int $areaId = null): void {
        try {
            Database::getInstance()->execute(
                "INSERT INTO activity_events (user_id, event_type, ip_hash, ua_hash, area_id, created_at)
                 VALUES (?, ?, ?, ?, ?, NOW())",
                'isssi', $userId, $type, Security::ipHash(), Security::uaHash(), $areaId
            );
        } catch (Throwable $e) {
            error_log('ActivityLog::record failed: ' . $e->getMessage());
        }
    }
}
