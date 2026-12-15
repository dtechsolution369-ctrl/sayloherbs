<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Helpers\Logger;
use App\Helpers\Response;

/**
 * Hardened session authentication, CSRF protection, and login rate limiting.
 */
class Auth
{
    /** @var array<string, mixed> */
    private array $config;

    /** @param array<string, mixed> $config */
    public function __construct(array $config)
    {
        $this->config = $config;
    }

    public function startSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');

        $customSessionPath = (string) ($this->config['session_save_path'] ?? '');
        if ($customSessionPath !== '') {
            if (!is_dir($customSessionPath)) {
                @mkdir($customSessionPath, 0700, true);
            }
            if (is_dir($customSessionPath) && is_writable($customSessionPath)) {
                session_save_path($customSessionPath);
            }
        }

        session_name('SAYLOSESSID');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'domain' => '',
            'secure' => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        session_start();
    }

    public function isAuthenticated(): bool
    {
        $this->startSession();

        if (empty($_SESSION['saylo_admin'])) {
            return false;
        }

        $now = time();
        $idleLimit = (int) ($this->config['session_idle_timeout'] ?? 1800);
        $absLimit = (int) ($this->config['session_absolute_timeout'] ?? 28800);
        $lastActive = (int) ($_SESSION['saylo_last_activity'] ?? 0);
        $loginAt = (int) ($_SESSION['saylo_login_at'] ?? 0);

        if (($lastActive > 0 && ($now - $lastActive) > $idleLimit)
            || ($loginAt > 0 && ($now - $loginAt) > $absLimit)) {
            $this->logout();
            return false;
        }

        $_SESSION['saylo_last_activity'] = $now;
        return true;
    }

    public function login(): string
    {
        $this->startSession();
        session_regenerate_id(true);

        $now = time();
        $_SESSION['saylo_admin'] = true;
        $_SESSION['saylo_login_at'] = $now;
        $_SESSION['saylo_last_activity'] = $now;
        $_SESSION['saylo_csrf'] = bin2hex(random_bytes(32));

        Logger::info('Admin login succeeded', ['client' => $this->clientKey()]);
        return $_SESSION['saylo_csrf'];
    }

    public function logout(): void
    {
        $this->startSession();
        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                [
                    'expires' => time() - 42000,
                    'path' => $params['path'],
                    'domain' => $params['domain'],
                    'secure' => (bool) $params['secure'],
                    'httponly' => (bool) $params['httponly'],
                    'samesite' => $params['samesite'] ?: 'Lax',
                ]
            );
        }

        session_destroy();
    }

    public function csrfToken(): string
    {
        $this->startSession();
        if (empty($_SESSION['saylo_csrf']) || !is_string($_SESSION['saylo_csrf'])) {
            $_SESSION['saylo_csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['saylo_csrf'];
    }

    /** @param array<string, mixed> $body */
    public function verifyCsrf(array $body = []): bool
    {
        $this->startSession();
        $expected = $_SESSION['saylo_csrf'] ?? '';
        if (!is_string($expected) || $expected === '') {
            return false;
        }

        $provided = $_SERVER['HTTP_X_CSRF_TOKEN']
            ?? $_POST['_csrf']
            ?? ($body['_csrf'] ?? '');

        if (!is_string($provided) || $provided === '') {
            return false;
        }

        return hash_equals($expected, $provided);
    }

    public function requireAdmin(): void
    {
        if (!$this->isAuthenticated()) {
            Response::err('Not authenticated. Please login.', 401);
        }
    }

    /** @param array<string, mixed> $body */
    public function requireAdminCsrf(array $body = []): void
    {
        $this->requireAdmin();
        if (!$this->verifyCsrf($body)) {
            Logger::warning('CSRF verification failed', ['client' => $this->clientKey()]);
            Response::err('Invalid or missing CSRF token.', 403);
        }
    }

    public function requireAdminPage(): void
    {
        if (!$this->isAuthenticated()) {
            http_response_code(401);
            header('Content-Type: text/html; charset=utf-8');
            echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Unauthorized — Saylo Herbs</title><style>body{font-family:sans-serif;background:#f4f7f5;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;color:#0F2D1E}.box{background:#fff;padding:32px;border-radius:12px;box-shadow:0 4px 20px rgba(0,0,0,.08);text-align:center;max-width:380px}a{display:inline-block;margin-top:14px;padding:10px 22px;background:#1a5c38;color:#fff;text-decoration:none;border-radius:8px;font-weight:600}</style></head><body><div class="box"><h2>Admin Login Required</h2><p>Please sign in via the Saylo Herbs Admin Panel to access this page.</p><a href="saylo_admin.html">Go to Admin Login</a></div></body></html>';
            exit;
        }
    }

    public function isRateLimited(): bool
    {
        $data = $this->readRateLimitFile();
        $key = $this->clientKey();
        $window = (int) ($this->config['login_lockout_seconds'] ?? 900);
        $max = (int) ($this->config['login_max_attempts'] ?? 5);
        $cutoff = time() - $window;

        $attempts = array_values(array_filter($data[$key] ?? [], static fn ($ts) => is_int($ts) && $ts >= $cutoff));
        return count($attempts) >= $max;
    }

    public function recordFailedAttempt(): void
    {
        $this->updateRateLimitFile(function (array $data): array {
            $key = $this->clientKey();
            $window = (int) ($this->config['login_lockout_seconds'] ?? 900);
            $cutoff = time() - $window;
            $attempts = array_values(array_filter($data[$key] ?? [], static fn ($ts) => is_int($ts) && $ts >= $cutoff));
            $attempts[] = time();
            $data[$key] = $attempts;
            return $data;
        });
        Logger::warning('Admin login failed', ['client' => $this->clientKey()]);
    }

    public function clearFailedAttempts(): void
    {
        $this->updateRateLimitFile(function (array $data): array {
            unset($data[$this->clientKey()]);
            return $data;
        });
    }

    private function clientKey(): string
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        return substr(hash('sha256', $ip . '|saylo-rl'), 0, 16);
    }

    private function rateLimitPath(): string
    {
        $dir = (string) ($this->config['logs_dir'] ?? dirname(__DIR__, 2) . '/storage/logs');
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . 'rate_limit.json';
    }

    /** @return array<string, int[]> */
    private function readRateLimitFile(): array
    {
        $path = $this->rateLimitPath();
        if (!is_file($path)) {
            return [];
        }
        $raw = @file_get_contents($path);
        if ($raw === false) {
            return [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    /** @param callable(array<string, int[]>): array<string, int[]> $mutator */
    private function updateRateLimitFile(callable $mutator): void
    {
        $path = $this->rateLimitPath();
        $fh = @fopen($path, 'c+');
        if ($fh === false) {
            return;
        }
        if (flock($fh, LOCK_EX)) {
            $raw = stream_get_contents($fh);
            $decoded = ($raw !== false && trim($raw) !== '') ? json_decode($raw, true) : [];
            if (!is_array($decoded)) {
                $decoded = [];
            }
            $updated = $mutator($decoded);
            ftruncate($fh, 0);
            rewind($fh);
            fwrite($fh, (string) json_encode($updated));
            fflush($fh);
            flock($fh, LOCK_UN);
        }
        fclose($fh);
    }
}
