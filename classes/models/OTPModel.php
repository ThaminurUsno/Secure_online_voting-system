<?php
// classes/models/OTPModel.php - email one-time passwords

class OTPModel {
    private Database $db;

    public function __construct() {
        $this->db = Database::getInstance();
    }

    /** Seconds the voter must wait before another code can be sent, or 0. */
    public function secondsUntilResend(int $userId): int {
        $row = $this->db->fetchOne(
            "SELECT TIMESTAMPDIFF(SECOND, created_at, NOW()) AS age FROM otp_tokens
             WHERE user_id = ? ORDER BY token_id DESC LIMIT 1", 'i', $userId
        );
        if (!$row) return 0;
        return max(0, OTP_RESEND_SECONDS - (int)$row['age']);
    }

    public function generate(int $userId): string {
        // A new code cancels every earlier one.
        $this->db->execute("UPDATE otp_tokens SET used = 1 WHERE user_id = ?", 'i', $userId);

        $otp  = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $hash = password_hash($otp, PASSWORD_BCRYPT, ['cost' => 10]);

        $this->db->execute(
            "INSERT INTO otp_tokens (user_id, otp_hash, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL ? MINUTE))",
            'isi', $userId, $hash, OTP_VALIDITY_MINUTES
        );
        return $otp;
    }

    /**
     * @return array{ok:bool, reason:string, remaining:int}
     * reason: ok | none | expired | wrong | locked
     */
    public function validate(int $userId, string $otp): array {
        $token = $this->db->fetchOne(
            "SELECT *, (expires_at > NOW()) AS live FROM otp_tokens
             WHERE user_id = ? AND used = 0 ORDER BY token_id DESC LIMIT 1", 'i', $userId
        );
        if (!$token)               return ['ok' => false, 'reason' => 'none',    'remaining' => 0];
        if (!(int)$token['live'])  return ['ok' => false, 'reason' => 'expired', 'remaining' => 0];
        if ((int)$token['attempts'] >= OTP_MAX_ATTEMPTS) {
            return ['ok' => false, 'reason' => 'locked', 'remaining' => 0];
        }

        if (password_verify($otp, $token['otp_hash'])) {
            $this->db->execute("UPDATE otp_tokens SET used = 1 WHERE token_id = ?", 'i', $token['token_id']);
            return ['ok' => true, 'reason' => 'ok', 'remaining' => OTP_MAX_ATTEMPTS];
        }

        $attempts = (int)$token['attempts'] + 1;
        $locked   = $attempts >= OTP_MAX_ATTEMPTS;
        $this->db->execute(
            "UPDATE otp_tokens SET attempts = ?, used = ? WHERE token_id = ?",
            'iii', $attempts, $locked ? 1 : 0, $token['token_id']
        );
        return ['ok' => false, 'reason' => $locked ? 'locked' : 'wrong', 'remaining' => max(0, OTP_MAX_ATTEMPTS - $attempts)];
    }
}
