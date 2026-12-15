<?php
declare(strict_types=1);

namespace App\Services;

use App\Helpers\Logger;
use App\Helpers\Response;
use PDO;

/**
 * Application settings service backed by saylo_settings.
 * Handles safe password hashing and seamless migration from legacy plaintext.
 */
class SettingsService
{
    public const DEFAULT_LOGO_URL = '/images/img_1779878019_4503.png';

    private PDO $db;
    /** @var array<string, mixed> */
    private array $config;

    /** @param array<string, mixed> $config */
    public function __construct(PDO $db, array $config)
    {
        $this->db = $db;
        $this->config = $config;
    }

    public function get(string $key, ?string $default = null): ?string
    {
        $stmt = $this->db->prepare('SELECT `value` FROM saylo_settings WHERE `key` = ?');
        $stmt->execute([$key]);
        $val = $stmt->fetchColumn();
        return $val !== false ? (string) $val : $default;
    }

    public function set(string $key, string $value): void
    {
        $stmt = $this->db->prepare(
            'INSERT INTO saylo_settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)'
        );
        $stmt->execute([$key, $value]);
    }

    /**
     * Fetch multiple settings keys in a single query.
     *
     * @param string[] $keys
     * @return array<string, string>
     */
    public function getMany(array $keys): array
    {
        if (empty($keys)) {
            return [];
        }
        $placeholders = implode(', ', array_fill(0, count($keys), '?'));
        $stmt = $this->db->prepare("SELECT `key`, `value` FROM saylo_settings WHERE `key` IN ({$placeholders})");
        $stmt->execute(array_values($keys));
        $result = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $result[(string) $row['key']] = (string) ($row['value'] ?? '');
        }
        return $result;
    }

    /** @return array<mixed> */
    public function getJson(string $key, array $default = []): array
    {
        $raw = $this->get($key);
        if ($raw === null || trim($raw) === '') {
            return $default;
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : $default;
    }

    /**
     * Validate a configured logo URL and fall back to the authentic local logo
     * when unset, empty, malformed, or pointing to a missing local /images/ file.
     */
    public function resolveLogoUrl(?string $rawLogoUrl): string
    {
        $configured = Response::cleanUrl($rawLogoUrl ?? '', true);
        if ($configured === '') {
            return self::DEFAULT_LOGO_URL;
        }
        $publicDir = rtrim((string) ($this->config['public_dir'] ?? ''), '/\\');
        if ($publicDir !== '' && str_starts_with($configured, '/images/')) {
            if (!is_file($publicDir . $configured)) {
                Logger::warning('Configured local logo file missing; falling back to default logo', ['url' => $configured]);
                return self::DEFAULT_LOGO_URL;
            }
        }
        return $configured;
    }

    public function getActiveLogoUrl(): string
    {
        return $this->resolveLogoUrl($this->get('logo_url', ''));
    }

    /**
     * Verify admin password using password_verify().
     * If saylo_settings.admin_password is still legacy plaintext, verify in constant time
     * and upgrade the DB record in-place to password_hash() without changing the password.
     */
    public function verifyAdminPassword(string $input): bool
    {
        if ($input === '') {
            return false;
        }

        $envHash = (string) ($this->config['admin_password_hash'] ?? '');
        if ($envHash !== '' && password_get_info($envHash)['algo'] !== null) {
            return password_verify($input, $envHash);
        }

        $stored = $this->get('admin_password');
        $usedFallback = false;
        if ($stored === null || $stored === '') {
            if (defined('ADMIN_PASSWORD') && ADMIN_PASSWORD !== '') {
                $stored = (string) ADMIN_PASSWORD;
                $usedFallback = true;
            } else {
                Logger::error('No admin password configured');
                return false;
            }
        }

        $info = password_get_info($stored);
        if ($info['algo'] !== null) {
            $valid = password_verify($input, $stored);
            if ($valid && password_needs_rehash($stored, PASSWORD_DEFAULT)) {
                $this->set('admin_password', password_hash($input, PASSWORD_DEFAULT));
                Logger::info('Admin password hash upgraded');
            }
            return $valid;
        }

        // Legacy plaintext transition (constant-time compare + upgrade to bcrypt/default hash)
        $valid = hash_equals($stored, $input);
        if ($valid) {
            $this->set('admin_password', password_hash($input, PASSWORD_DEFAULT));
            Logger::info('Migrated legacy admin password to password_hash', ['from_fallback' => $usedFallback]);
        }
        return $valid;
    }

    public function updateAdminPassword(string $newPassword): void
    {
        $hash = password_hash($newPassword, PASSWORD_DEFAULT);
        $this->set('admin_password', $hash);
        Logger::info('Admin password updated (hashed)');
    }
}
