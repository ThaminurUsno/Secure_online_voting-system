<?php
// Offline unit tests for the Google OAuth flow; no database or network access is used.

define('GOOGLE_CLIENT_ID', 'test-client.apps.googleusercontent.com');
define('GOOGLE_CLIENT_SECRET', 'test-client-secret');
define('GOOGLE_REDIRECT_URI', 'https://example.test/google_callback.php');
require_once __DIR__ . '/../classes/services/GoogleOAuth.php';

function googleTest(string $name, callable $test): void {
    try {
        $test();
        echo "PASS: {$name}\n";
    } catch (Throwable $error) {
        fwrite(STDERR, "FAIL: {$name}: {$error->getMessage()}\n");
        exit(1);
    } finally {
        GoogleOAuth::$transport = null;
        $_SESSION = [];
    }
}

function googleAssert(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}

function googleB64Url(array $value): string {
    return rtrim(strtr(base64_encode(json_encode($value)), '+/', '-_'), '=');
}

function googleFakeToken(array $claims): string {
    return googleB64Url(['alg' => 'RS256']) . '.' . googleB64Url($claims) . '.test-signature';
}

function googleClaims(string $nonce, array $overrides = []): array {
    return array_merge([
        'iss' => 'https://accounts.google.com',
        'aud' => GOOGLE_CLIENT_ID,
        'exp' => time() + 3000,
        'iat' => time(),
        'nonce' => $nonce,
        'sub' => '1234567890',
        'email' => 'Someone@Gmail.com',
        'email_verified' => true,
        'name' => 'Some One',
    ], $overrides);
}

function googleStart(): array {
    $url = GoogleOAuth::beginAuthorization('login');
    parse_str((string)parse_url($url, PHP_URL_QUERY), $query);
    return $query;
}

googleTest('authorization URL contains state, nonce and an S256 PKCE challenge', function (): void {
    $query = googleStart();
    googleAssert($query['client_id'] === GOOGLE_CLIENT_ID, 'client id is included');
    googleAssert($query['response_type'] === 'code', 'authorization-code flow is used');
    googleAssert($query['code_challenge_method'] === 'S256', 'PKCE uses S256');
    googleAssert(strlen($query['state']) >= 30 && strlen($query['nonce']) >= 30, 'state and nonce are random');
    $expected = rtrim(strtr(base64_encode(hash('sha256', $_SESSION['google_oauth']['verifier'], true)), '+/', '-_'), '=');
    googleAssert(hash_equals($expected, $query['code_challenge']), 'PKCE challenge matches the stored verifier');
    googleAssert($query['redirect_uri'] === GOOGLE_REDIRECT_URI, 'registered callback URL is used');
});

googleTest('a forged state is rejected before contacting Google', function (): void {
    googleStart();
    $called = false;
    GoogleOAuth::$transport = function () use (&$called): array {
        $called = true;
        return [];
    };
    $result = GoogleOAuth::handleCallback(['code' => 'code', 'state' => 'forged']);
    googleAssert(!$result['ok'] && !$called, 'forged callback is refused');
});

googleTest('a valid callback returns a normalized Google profile', function (): void {
    $query = googleStart();
    $claims = googleClaims($_SESSION['google_oauth']['nonce']);
    GoogleOAuth::$transport = static fn(): array => ['id_token' => googleFakeToken($claims)];
    $result = GoogleOAuth::handleCallback(['code' => 'one-time-code', 'state' => $query['state']]);
    googleAssert($result['ok'], $result['message']);
    googleAssert($result['profile'] === [
        'sub' => '1234567890',
        'email' => 'someone@gmail.com',
        'name' => 'Some One',
    ], 'verified identity is normalized');
});

googleTest('callbacks are single use and expired flows are refused', function (): void {
    $query = googleStart();
    $claims = googleClaims($_SESSION['google_oauth']['nonce']);
    GoogleOAuth::$transport = static fn(): array => ['id_token' => googleFakeToken($claims)];
    googleAssert(GoogleOAuth::handleCallback(['code' => 'c', 'state' => $query['state']])['ok'], 'first callback succeeds');
    googleAssert(!GoogleOAuth::handleCallback(['code' => 'c', 'state' => $query['state']])['ok'], 'replay is rejected');

    $query = googleStart();
    googleAssert(!GoogleOAuth::handleCallback(['code' => 'c', 'state' => $query['state']], time() + 601)['ok'], 'expired flow is rejected');
});

googleTest('Google cancellation is reported only for the matching state', function (): void {
    $query = googleStart();
    $forged = GoogleOAuth::handleCallback(['error' => 'access_denied', 'state' => 'wrong']);
    googleAssert(!$forged['ok'] && strpos($forged['message'], 'cancelled') === false, 'forged cancellation is not trusted');

    $query = googleStart();
    $cancelled = GoogleOAuth::handleCallback(['error' => 'access_denied', 'state' => $query['state']]);
    googleAssert(!$cancelled['ok'] && strpos($cancelled['message'], 'cancelled') !== false, 'valid cancellation is explained');
});

googleTest('invalid ID-token claims are refused', function (): void {
    $valid = googleClaims('nonce');
    googleAssert(GoogleOAuth::validateClaims($valid, 'nonce') === null, 'valid claim set passes');
    $invalid = [
        'issuer' => ['iss' => 'https://evil.example'],
        'audience' => ['aud' => 'another-client'],
        'expired token' => ['exp' => time() - 3600],
        'invalid expiry' => ['exp' => 'expired'],
        'missing issue time' => ['iat' => null],
        'future issue time' => ['iat' => time() + 600],
        'wrong nonce' => ['nonce' => 'forged'],
        'missing subject' => ['sub' => ''],
        'invalid email' => ['email' => 'not-an-email'],
        'unverified email' => ['email_verified' => false],
    ];
    foreach ($invalid as $label => $override) {
        googleAssert(GoogleOAuth::validateClaims(array_merge($valid, $override), 'nonce') !== null, "{$label} is rejected");
    }
    googleAssert(GoogleOAuth::validateClaims(array_merge($valid, ['aud' => [GOOGLE_CLIENT_ID, 'another-client']]), 'nonce') !== null, 'multiple audiences without authorized party are rejected');
    googleAssert(GoogleOAuth::validateClaims(array_merge($valid, ['aud' => [GOOGLE_CLIENT_ID, 'another-client'], 'azp' => GOOGLE_CLIENT_ID]), 'nonce') === null, 'multiple audiences with the correct authorized party pass');
    googleAssert(GoogleOAuth::validateClaims(array_merge($valid, ['email_verified' => 'true']), 'nonce') === null, 'string true is accepted');
});

googleTest('token endpoint failures and malformed ID tokens are refused', function (): void {
    $query = googleStart();
    GoogleOAuth::$transport = static fn() => null;
    googleAssert(!GoogleOAuth::handleCallback(['code' => 'c', 'state' => $query['state']])['ok'], 'network failure is rejected');
    googleAssert(GoogleOAuth::decodeJwtPayload('not.a.jwt') === null, 'malformed token is rejected');
});

echo "All Google OAuth tests passed.\n";
