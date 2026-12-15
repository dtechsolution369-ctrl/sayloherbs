<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;

/**
 * Lightweight per-request schema inspection and phone normalization helper.
 * Allows backend controllers and BackupService to remain compatible both before
 * and after approved additive migrations (e.g. Migration 005).
 */
class SchemaInspector
{
    /** @var array<string, bool> */
    private static array $tableCache = [];
    /** @var array<string, string[]> */
    private static array $columnCache = [];

    public static function clearCache(): void
    {
        self::$tableCache = [];
        self::$columnCache = [];
    }

    public static function hasTable(PDO $db, string $table): bool
    {
        if (!preg_match('/^[a-zA-Z0-9_]+$/', $table)) {
            return false;
        }
        $cacheKey = spl_object_id($db) . ':' . $table;
        if (array_key_exists($cacheKey, self::$tableCache)) {
            return self::$tableCache[$cacheKey];
        }
        try {
            $stmt = $db->prepare(
                'SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? LIMIT 1'
            );
            $stmt->execute([$table]);
            $exists = $stmt->fetchColumn() !== false;
        } catch (Throwable) {
            $exists = false;
        }
        self::$tableCache[$cacheKey] = $exists;
        return $exists;
    }

    /** @return string[] */
    public static function getColumns(PDO $db, string $table): array
    {
        if (!self::hasTable($db, $table)) {
            return [];
        }
        $cacheKey = spl_object_id($db) . ':' . $table;
        if (isset(self::$columnCache[$cacheKey])) {
            return self::$columnCache[$cacheKey];
        }
        try {
            $stmt = $db->query("SHOW COLUMNS FROM `{$table}`");
            $cols = $stmt ? $stmt->fetchAll(PDO::FETCH_COLUMN) : [];
            $cols = array_values(array_map('strval', $cols));
        } catch (Throwable) {
            $cols = [];
        }
        self::$columnCache[$cacheKey] = $cols;
        return $cols;
    }

    public static function hasColumn(PDO $db, string $table, string $column): bool
    {
        return in_array($column, self::getColumns($db, $table), true);
    }

    /**
     * Normalize Indian mobile numbers safely without collapsing distinct numbers:
     *   - "+91 98765 43210" / "919876543210" -> "9876543210"
     *   - "09876543210" -> "9876543210"
     *   - Other valid >=10-digit strings keep digits verbatim.
     */
    public static function normalizePhone(string $raw): string
    {
        $digits = preg_replace('/\D+/', '', $raw) ?? '';
        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            return substr($digits, 2);
        }
        if (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            return substr($digits, 1);
        }
        return $digits;
    }
}
