<?php
// Server-side Google OAuth 2.0 authorization-code flow with OpenID Connect.

class GoogleOAuth {
    private const AUTH_URL = 'https://accounts.google.com/o/oauth2/v2/auth';
    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';
    private const ISSUERS = ['https://accounts.google.com', 'accounts.google.com'];
    private const FLOW_TTL = 600;

    /** Test seam: callable(string $url, array $fields): ?array */
    public static $transport = null;

    public static function isConfigured(): bool {
        return GOOGLE_CLIENT_ID !== '' && GOOGLE_CLIENT_SECRET !== '';
    }

    public static function redirectUri(): string {
        return GOOGLE_REDIRECT_URI !== '' ? GOOGLE_REDIRECT_URI : url('google_callback.php');
    }

    public static function beginAuthorization(string $intent = 'login'): string {
        if (!self::isConfigured()) {
            throw new RuntimeException('Google OAuth is not configured.');
        }

        $state = self::b64url(random_bytes(24));
        $nonce = self::b64url(random_bytes(24));
        $verifier = self::b64url(random_bytes(48));
        $_SESSION['google_oauth'] = [
            'state' => $state,
            'nonce' => $nonce,
            'verifier' => $verifier,
            'intent' => $intent === 'register' ? 'register' : 'login',
            'at' => time(),
        ];

        return self::AUTH_URL . '?' . http_build_query([
            'client_id' => GOOGLE_CLIENT_ID,
            'redirect_uri' => self::redirectUri(),
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'state' => $state,
            'nonce' => $nonce,
            'code_challenge' => self::b64url(hash('sha256', $verifier, true)),
            'code_challenge_method' => 'S256',
            'prompt' => 'select_account',
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Exchanges Google's one-time authorization code and validates its ID-token claims.
     * The code exchange is server-to-server over verified TLS; browser-provided profile data is never trusted.
     *
     * @return array{ok:bool,message:string,intent:string,profile:?array{sub:string,email:string,name:string}}
     */
    public static function handleCallback(array $query, ?int $now = null): array {
        $flow = $_SESSION['google_oauth'] ?? null;
        unset($_SESSION['google_oauth']);
        $intent = is_array($flow) && ($flow['intent'] ?? '') === 'register' ? 'register' : 'login';
        $fail = fn(string $message) => ['ok' => false, 'message' => $message, 'intent' => $intent, 'profile' => null];
        $now ??= time();

        if (!self::isConfigured()) {
            return $fail('Google sign-in is not set up on this server yet.');
        }
        $startedAt = is_array($flow) ? (int)($flow['at'] ?? 0) : 0;
        if (!is_array($flow) || $startedAt <= 0 || $now - $startedAt > self::FLOW_TTL || $startedAt > $now + 60) {
            return $fail('The Google sign-in took too long or did not start here. Please try again.');
        }
        $state = $query['state'] ?? '';
        if (!is_string($state)
            || !isset($flow['state']) || !is_string($flow['state'])
            || !hash_equals($flow['state'], $state)) {
            return $fail('The Google sign-in could not be verified. Please try again.');
        }
        if (isset($query['error'])) {
            return $fail($query['error'] === 'access_denied'
                ? 'Google sign-in was cancelled. You can try again or use your email and password.'
                : 'Google could not sign you in. Please try again.');
        }
        $code = $query['code'] ?? '';
        if (!is_string($code) || $code === '') {
            return $fail('The Google sign-in could not be verified. Please try again.');
        }

        $transport = self::$transport ?? [self::class, 'post'];
        $token = $transport(self::TOKEN_URL, [
            'code' => $code,
            'client_id' => GOOGLE_CLIENT_ID,
            'client_secret' => GOOGLE_CLIENT_SECRET,
            'redirect_uri' => self::redirectUri(),
            'grant_type' => 'authorization_code',
            'code_verifier' => $flow['verifier'] ?? '',
        ]);
        if (!is_array($token) || !is_string($token['id_token'] ?? null) || $token['id_token'] === '') {
            return $fail('We could not complete the sign-in with Google. Please try again in a moment.');
        }

        $claims = self::decodeJwtPayload($token['id_token']);
        $error = $claims ? self::validateClaims($claims, (string)($flow['nonce'] ?? ''), $now)
            : 'Google sent an unreadable response.';
        if ($error !== null) {
            return $fail($error);
        }

        $email = strtolower(trim($claims['email']));
        $name = trim((string)($claims['name'] ?? ''));
        if ($name === '') {
            $name = trim(($claims['given_name'] ?? '') . ' ' . ($claims['family_name'] ?? ''));
        }
        return [
            'ok' => true,
            'message' => '',
            'intent' => $intent,
            'profile' => ['sub' => $claims['sub'], 'email' => $email, 'name' => $name],
        ];
    }

    /** Returns a user-readable problem, or null when the ID-token claims are acceptable. */
    public static function validateClaims(array $claims, string $expectedNonce, ?int $now = null): ?string {
        $now ??= time();
        if (!self::isConfigured()) return 'Google sign-in is not configured.';
        if (!in_array($claims['iss'] ?? '', self::ISSUERS, true)) {
            return 'Google sign-in failed a security check (issuer).';
        }

        $audience = $claims['aud'] ?? '';
        if (is_array($audience)) {
            if (!in_array(GOOGLE_CLIENT_ID, $audience, true)
                || (count($audience) > 1 && ($claims['azp'] ?? '') !== GOOGLE_CLIENT_ID)) {
                return 'Google sign-in failed a security check (audience).';
            }
        } elseif (!is_string($audience) || !hash_equals(GOOGLE_CLIENT_ID, $audience)) {
            return 'Google sign-in failed a security check (audience).';
        }

        if (!is_int($claims['exp'] ?? null) && !ctype_digit((string)($claims['exp'] ?? ''))) {
            return 'Google sign-in failed a security check (expiry).';
        }
        if ((int)$claims['exp'] < $now - 60) {
            return 'The Google sign-in expired. Please try again.';
        }
        if ((!is_int($claims['iat'] ?? null) && !ctype_digit((string)($claims['iat'] ?? '')))
            || (int)$claims['iat'] > $now + 60) {
            return 'Google sign-in failed a security check (issue time).';
        }
        if ($expectedNonce === '' || !is_string($claims['nonce'] ?? null)
            || !hash_equals($expectedNonce, $claims['nonce'])) {
            return 'Google sign-in failed a security check (nonce).';
        }
        if (!is_string($claims['sub'] ?? null) || $claims['sub'] === '' || strlen($claims['sub']) > 64) {
            return 'Google did not identify your account.';
        }
        if (!is_string($claims['email'] ?? null) || !filter_var($claims['email'], FILTER_VALIDATE_EMAIL)) {
            return 'Google did not share a valid email address.';
        }
        $verified = $claims['email_verified'] ?? false;
        if ($verified !== true && $verified !== 'true') {
            return 'Your Google email address is not verified, so it cannot be used here.';
        }
        return null;
    }

    public static function decodeJwtPayload(string $jwt): ?array {
        $parts = explode('.', $jwt);
        if (count($parts) !== 3) return null;
        $json = base64_decode(
            strtr($parts[1], '-_', '+/') . str_repeat('=', (4 - strlen($parts[1]) % 4) % 4),
            true
        );
        $data = $json === false ? null : json_decode($json, true);
        return is_array($data) ? $data : null;
    }

    private static function b64url(string $binary): string {
        return rtrim(strtr(base64_encode($binary), '+/', '-_'), '=');
    }

    /** Sends form fields to Google's token endpoint and decodes its JSON response. */
    public static function post(string $url, array $fields): ?array {
        $body = http_build_query($fields);
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $body,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_TIMEOUT => 10,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_HTTPHEADER => [
                    'Content-Type: application/x-www-form-urlencoded',
                    'Accept: application/json',
                ],
            ]);
            if (!ini_get('curl.cainfo') && !ini_get('openssl.cafile')) {
                foreach ([dirname(PHP_BINARY) . '/extras/ssl/cacert.pem', 'C:/xampp/apache/bin/curl-ca-bundle.crt'] as $ca) {
                    if (is_file($ca)) {
                        curl_setopt($ch, CURLOPT_CAINFO, $ca);
                        break;
                    }
                }
            }
            $raw = curl_exec($ch);
            if ($raw === false) error_log('GoogleOAuth token request failed: ' . curl_error($ch));
            curl_close($ch);
        } else {
            $context = stream_context_create([
                'http' => [
                    'method' => 'POST',
                    'header' => "Content-Type: application/x-www-form-urlencoded\r\nAccept: application/json",
                    'content' => $body,
                    'timeout' => 10,
                    'ignore_errors' => true,
                ],
                'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
            ]);
            $raw = @file_get_contents($url, false, $context);
            if ($raw === false) error_log('GoogleOAuth token request failed using the PHP stream transport.');
        }
        $data = is_string($raw) ? json_decode($raw, true) : null;
        if (is_array($data) && isset($data['error'])) {
            error_log('GoogleOAuth token error: ' . $data['error'] . ' ' . ($data['error_description'] ?? ''));
        }
        return is_array($data) ? $data : null;
    }
}
