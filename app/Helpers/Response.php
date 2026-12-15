<?php
declare(strict_types=1);

namespace App\Helpers;

/**
 * HTTP response, CORS, security headers, and input validation helpers.
 */
class Response
{
    public static function applySecurityHeaders(bool $isJson = true): void
    {
        if (PHP_SAPI === 'cli' || headers_sent()) {
            return;
        }
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('Pragma: no-cache');
        if ($isJson) {
            header('Content-Type: application/json; charset=utf-8');
        }
    }

    /**
     * Restrict CORS strictly to configured origins (same-origin requests work without ACAO).
     *
     * @param string[] $allowedOrigins
     */
    public static function applyCors(array $allowedOrigins): void
    {
        if (PHP_SAPI === 'cli' || headers_sent()) {
            return;
        }
        $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
        if ($origin !== '' && in_array($origin, $allowedOrigins, true)) {
            header('Access-Control-Allow-Origin: ' . $origin);
            header('Access-Control-Allow-Credentials: true');
            header('Vary: Origin');
        }
        header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type, X-CSRF-Token');

        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
            http_response_code(204);
            exit;
        }
    }

    public static function ok(mixed $data = [], int $code = 200): never
    {
        if (PHP_SAPI !== 'cli' && !headers_sent()) {
            http_response_code($code);
        }
        $json = json_encode(['ok' => true, 'data' => $data], JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            Logger::error('JSON encoding failed', ['err' => json_last_error_msg()]);
            if (PHP_SAPI !== 'cli' && !headers_sent()) {
                http_response_code(500);
            }
            echo json_encode(['ok' => false, 'error' => 'Failed to encode response']);
            exit;
        }
        echo $json;
        exit;
    }

    public static function err(string $message, int $code = 400): never
    {
        if (PHP_SAPI !== 'cli' && !headers_sent()) {
            http_response_code($code);
        }
        echo json_encode(['ok' => false, 'error' => $message], JSON_UNESCAPED_UNICODE);
        exit;
    }

    public static function requireMethod(string $expected): void
    {
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        if ($method !== strtoupper($expected)) {
            if (PHP_SAPI !== 'cli' && !headers_sent()) {
                header('Allow: ' . strtoupper($expected));
            }
            self::err('Method not allowed', 405);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public static function jsonBody(): array
    {
        $raw = file_get_contents('php://input');
        if ($raw === false || trim($raw) === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    public static function cleanString(mixed $value, int $maxLength = 500): string
    {
        if (!is_string($value) && !is_numeric($value)) {
            return '';
        }
        $str = trim((string) $value);
        if (function_exists('mb_substr')) {
            return mb_substr($str, 0, $maxLength, 'UTF-8');
        }
        return substr($str, 0, $maxLength);
    }

    public static function cleanUrl(mixed $value, bool $allowRelativeImage = false): string
    {
        $url = self::cleanString($value, 500);
        if ($url === '') {
            return '';
        }
        if ($allowRelativeImage && preg_match('#^/images/[a-zA-Z0-9._\-/]+$#', $url) && !str_contains($url, '..')) {
            return $url;
        }
        if (preg_match('#^https?://#i', $url) && filter_var($url, FILTER_VALIDATE_URL) !== false) {
            return $url;
        }
        return '';
    }

    public static function esc(mixed $value): string
    {
        return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function extractYoutubeId(string $urlOrId): string
    {
        $trimmed = trim($urlOrId);
        if (preg_match('/^[A-Za-z0-9_-]{11}$/', $trimmed)) {
            return $trimmed;
        }
        if (preg_match('#(?:youtube\.com/(?:watch\?v=|embed/|shorts/)|youtu\.be/)([A-Za-z0-9_-]{11})#', $trimmed, $m)) {
            return $m[1];
        }
        return '';
    }
}
