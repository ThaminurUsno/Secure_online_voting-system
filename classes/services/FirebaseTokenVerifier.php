<?php
// classes/services/FirebaseTokenVerifier.php
//
// Verifies a Firebase Authentication ID token (a signed JWT) on the server, without Composer.
// The browser signs in with Google through Firebase and sends us the ID token; we never trust
// anything the browser says about the user until this class has checked the token's signature
// against Google's public keys and checked every claim Firebase documents:
// https://firebase.google.com/docs/auth/admin/verify-id-tokens#verify_id_tokens_using_a_third-party_jwt_library

class FirebaseTokenVerifier {
    private const CERTS_URL = 'https://www.googleapis.com/robot/v1/metadata/x509/securetoken@system.gserviceaccount.com';
    private const LEEWAY    = 60;   // seconds of clock skew tolerated between this server and Google

    private string $projectId;
    private string $cacheFile;

    public function __construct(?string $projectId = null, ?string $cacheFile = null) {
        $this->projectId = $projectId ?? FIREBASE_PROJECT_ID;
        $this->cacheFile = $cacheFile ?? __DIR__ . '/../../storage/run/firebase_certs.json';
    }

    /**
     * Returns the token's claims when it is genuine, otherwise throws RuntimeException.
     * @param int $maxAuthAgeSeconds the Google sign-in itself must be at most this old
     */
    public function verify(string $idToken, int $maxAuthAgeSeconds = 300): array {
        if ($this->projectId === '') {
            throw new RuntimeException('Google sign-in is not configured (FIREBASE_PROJECT_ID is empty).');
        }
        if (!extension_loaded('openssl')) {
            throw new RuntimeException('The PHP openssl extension is required for Google sign-in.');
        }

        $parts = explode('.', $idToken);
        if (count($parts) !== 3) {
            throw new RuntimeException('Malformed token.');
        }
        [$h64, $p64, $s64] = $parts;
        $header    = json_decode(self::b64urlDecode($h64), true);
        $claims    = json_decode(self::b64urlDecode($p64), true);
        $signature = self::b64urlDecode($s64);
        if (!is_array($header) || !is_array($claims) || $signature === '') {
            throw new RuntimeException('Malformed token.');
        }

        // ---- Header ----
        if (($header['alg'] ?? '') !== 'RS256') {
            throw new RuntimeException('Unexpected token algorithm.');
        }
        $kid = (string)($header['kid'] ?? '');
        $cert = $this->certificateFor($kid);
        if ($cert === null) {
            throw new RuntimeException('Token was not signed by a current Google key.');
        }

        // ---- Signature ----
        $key = openssl_pkey_get_public($cert);
        if ($key === false || openssl_verify("{$h64}.{$p64}", $signature, $key, OPENSSL_ALGO_SHA256) !== 1) {
            throw new RuntimeException('Token signature is not valid.');
        }

        // ---- Claims ----
        $now = time();
        if (($claims['aud'] ?? null) !== $this->projectId) {
            throw new RuntimeException('Token was issued for a different Firebase project.');
        }
        if (($claims['iss'] ?? null) !== 'https://securetoken.google.com/' . $this->projectId) {
            throw new RuntimeException('Token has the wrong issuer.');
        }
        if (!isset($claims['exp']) || (int)$claims['exp'] < $now - self::LEEWAY) {
            throw new RuntimeException('Token has expired.');
        }
        if (!isset($claims['iat']) || (int)$claims['iat'] > $now + self::LEEWAY) {
            throw new RuntimeException('Token was issued in the future.');
        }
        $authTime = (int)($claims['auth_time'] ?? 0);
        if ($authTime <= 0 || $authTime > $now + self::LEEWAY) {
            throw new RuntimeException('Token has no valid sign-in time.');
        }
        if ($now - $authTime > $maxAuthAgeSeconds) {
            throw new RuntimeException('That Google sign-in is too old. Please try again.');
        }
        $sub = $claims['sub'] ?? '';
        if (!is_string($sub) || $sub === '' || strlen($sub) > 128) {
            throw new RuntimeException('Token has no user id.');
        }

        // ---- What this application needs ----
        if (($claims['firebase']['sign_in_provider'] ?? '') !== 'google.com') {
            throw new RuntimeException('Only Google sign-in is accepted here.');
        }
        if (empty($claims['email']) || ($claims['email_verified'] ?? false) !== true) {
            throw new RuntimeException('Your Google account has no verified email address.');
        }

        return $claims;
    }

    // ---- Google's public signing certificates, cached as long as Google allows ----

    private function certificateFor(string $kid): ?string {
        if ($kid === '') return null;
        $certs = $this->loadCachedCerts();
        if (!isset($certs[$kid])) {
            // Google rotates keys; a key we have not seen yet means the cache is stale.
            $certs = $this->fetchCerts();
        }
        return $certs[$kid] ?? null;
    }

    private function loadCachedCerts(): array {
        if (!is_file($this->cacheFile)) return [];
        $data = json_decode((string)@file_get_contents($this->cacheFile), true);
        if (!is_array($data) || ($data['expires'] ?? 0) < time() || !is_array($data['certs'] ?? null)) {
            return [];
        }
        return $data['certs'];
    }

    private function fetchCerts(): array {
        $raw = null;
        $maxAge = 3600;

        if (function_exists('curl_init')) {
            $ch = curl_init(self::CERTS_URL);
            $headers = '';
            $opts = [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_TIMEOUT        => 8,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_HEADERFUNCTION => function ($ch, $line) use (&$headers) { $headers .= $line; return strlen($line); },
            ];
            if (FIREBASE_CA_FILE !== '') {
                $opts[CURLOPT_CAINFO] = FIREBASE_CA_FILE;
            }
            curl_setopt_array($ch, $opts);
            $body = curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $err  = curl_error($ch);
            curl_close($ch);
            if ($body === false || $code !== 200) {
                error_log("FirebaseTokenVerifier: could not download Google certificates (HTTP {$code}) {$err}");
                throw new RuntimeException('Could not reach Google to check the sign-in. See the setup guide (SSL / CA bundle).');
            }
            $raw = $body;
            if (preg_match('/max-age=(\d+)/i', $headers, $m)) $maxAge = (int)$m[1];
        } else {
            $ssl = ['verify_peer' => true, 'verify_peer_name' => true];
            if (FIREBASE_CA_FILE !== '') $ssl['cafile'] = FIREBASE_CA_FILE;
            $ctx = stream_context_create(['http' => ['timeout' => 8], 'ssl' => $ssl]);
            $body = @file_get_contents(self::CERTS_URL, false, $ctx);
            if ($body === false) {
                error_log('FirebaseTokenVerifier: could not download Google certificates');
                throw new RuntimeException('Could not reach Google to check the sign-in. See the setup guide (SSL / CA bundle).');
            }
            $raw = $body;
            foreach ($http_response_header ?? [] as $h) {
                if (preg_match('/max-age=(\d+)/i', $h, $m)) $maxAge = (int)$m[1];
            }
        }

        $certs = json_decode($raw, true);
        if (!is_array($certs) || !$certs) {
            throw new RuntimeException('Google returned an unexpected certificate list.');
        }

        $dir = dirname($this->cacheFile);
        if (!is_dir($dir)) @mkdir($dir, 0775, true);
        @file_put_contents(
            $this->cacheFile,
            json_encode(['expires' => time() + max(60, $maxAge), 'certs' => $certs]),
            LOCK_EX
        );
        return $certs;
    }

    private static function b64urlDecode(string $s): string {
        $s = strtr($s, '-_', '+/');
        $pad = strlen($s) % 4;
        if ($pad) $s .= str_repeat('=', 4 - $pad);
        $out = base64_decode($s, true);
        return $out === false ? '' : $out;
    }
}
