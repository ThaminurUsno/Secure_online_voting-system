<?php
// classes/services/AiClient.php - talks to the local Python AI service over REST.
// Every method returns null when the service is down or slow, so callers can fall back.

class AiClient {
    private static ?bool $up = null;

    public static function request(string $method, string $path, ?array $body = null, ?int $timeout = null): ?array {
        $url     = rtrim(AI_SERVICE_URL, '/') . $path;
        $timeout = $timeout ?? AI_TIMEOUT_SECONDS;
        $headers = ['Content-Type: application/json', 'Accept: application/json', 'X-AI-Token: ' . AI_SERVICE_TOKEN];
        $payload = $body !== null ? json_encode($body) : null;

        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 2,
                CURLOPT_TIMEOUT        => $timeout,
                CURLOPT_HTTPHEADER     => $headers,
                CURLOPT_CUSTOMREQUEST  => $method,
            ]);
            if ($payload !== null) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
            }
            $raw  = curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
        } else {
            $ctx = stream_context_create(['http' => [
                'method' => $method, 'header' => implode("\r\n", $headers), 'content' => $payload ?? '',
                'timeout' => $timeout, 'ignore_errors' => true,
            ]]);
            $raw  = @file_get_contents($url, false, $ctx);
            $code = 0;
            if (isset($http_response_header[0]) && preg_match('#\s(\d{3})\s#', $http_response_header[0], $m)) {
                $code = (int)$m[1];
            }
        }

        if ($raw === false || $raw === '' || $code < 200 || $code >= 300) {
            self::$up = false;
            return null;
        }
        $data = json_decode($raw, true);
        if (!is_array($data)) return null;
        self::$up = true;
        return $data;
    }

    public static function post(string $path, array $body, ?int $timeout = null): ?array {
        return self::request('POST', $path, $body, $timeout);
    }

    public static function get(string $path): ?array {
        return self::request('GET', $path);
    }

    public static function health(): ?array {
        return self::request('GET', '/health', null, 2);
    }

    public static function isUp(): bool {
        if (self::$up === null) {
            self::health();
        }
        return (bool)self::$up;
    }
}
