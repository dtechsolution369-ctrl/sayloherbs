<?php
declare(strict_types=1);

namespace App\Services;

use App\Helpers\Logger;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Safe backup and restore service.
 * - Stores backups outside public/
 * - Preserves primary keys including string product IDs
 * - Validates table allowlist and columns against actual schema before modifying data
 * - Wraps restore in a database transaction with rollback on any error
 * - Never sends email when mail_enabled is false
 */
class BackupService
{
    public const ALLOWED_TABLES = [
        'saylo_products',
        'saylo_testimonials',
        'saylo_reviews',
        'saylo_orders',
        'saylo_enquiries',
        'saylo_settings',
        'saylo_subscribers',
    ];

    /** Sensitive settings keys that must never be exported or overwritten via backup restore. */
    public const EXCLUDED_SETTING_KEYS = [
        'admin_password',
        'backup_email',
    ];

    private const MAX_RETENTION = 10;

    private PDO $db;
    private string $backupDir;
    private bool $mailEnabled;

    public function __construct(PDO $db, string $backupDir, bool $mailEnabled = false)
    {
        $this->db = $db;
        $this->backupDir = rtrim($backupDir, '/\\');
        $this->mailEnabled = $mailEnabled;
    }

    /**
     * @return array{filename: string, data: array<string, mixed>, email_sent: bool, email_note: string, sensitive_settings_excluded: bool}
     */
    public function createBackup(): array
    {
        $this->ensureBackupDir();

        $backup = [
            'version' => '2.1',
            'created_at' => gmdate('c'),
            'site' => 'Saylo Herbs India',
            'tables' => [],
        ];

        foreach (self::ALLOWED_TABLES as $tbl) {
            if (!SchemaInspector::hasTable($this->db, $tbl)) {
                continue;
            }
            if ($tbl === 'saylo_settings') {
                $placeholders = implode(', ', array_fill(0, count(self::EXCLUDED_SETTING_KEYS), '?'));
                $stmt = $this->db->prepare("SELECT * FROM `saylo_settings` WHERE `key` NOT IN ({$placeholders})");
                $stmt->execute(self::EXCLUDED_SETTING_KEYS);
                $backup['tables'][$tbl] = $stmt->fetchAll(PDO::FETCH_ASSOC);
            } else {
                $stmt = $this->db->query("SELECT * FROM `{$tbl}`");
                $backup['tables'][$tbl] = $stmt->fetchAll(PDO::FETCH_ASSOC);
            }
        }

        $filename = 'backup_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.json';
        $fullPath = $this->resolveSafeBackupPath($filename);

        $json = json_encode($backup, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        if ($json === false) {
            throw new RuntimeException('Failed to serialize backup payload.');
        }

        if (file_put_contents($fullPath, $json, LOCK_EX) === false) {
            throw new RuntimeException('Failed to write backup file.');
        }
        @chmod($fullPath, 0640);

        $this->enforceRetention();
        Logger::info('Backup created', ['file' => $filename, 'bytes' => strlen($json)]);

        $emailNote = $this->mailEnabled
            ? 'Email dispatch is configured separately; skipped in JSON backup API.'
            : 'Email disabled in current environment (MAIL_ENABLED=false).';

        return [
            'filename' => $filename,
            'data' => $backup,
            'email_sent' => false,
            'email_note' => $emailNote,
            'sensitive_settings_excluded' => true,
        ];
    }

    /** @return array<int, array{name: string, size: int, time: string}> */
    public function listBackups(): array
    {
        if (!is_dir($this->backupDir)) {
            return [];
        }
        $files = glob($this->backupDir . DIRECTORY_SEPARATOR . 'backup_*.json') ?: [];
        usort($files, static fn (string $a, string $b): int => filemtime($b) <=> filemtime($a));

        return array_map(static fn (string $f): array => [
            'name' => basename($f),
            'size' => (int) filesize($f),
            'time' => date('d M Y, h:i A', (int) filemtime($f)),
        ], $files);
    }

    /** @return array<string, mixed> */
    public function readBackup(string $filename): array
    {
        $path = $this->resolveSafeBackupPath($filename);
        if (!is_file($path)) {
            throw new RuntimeException('Backup file not found.');
        }
        $raw = file_get_contents($path);
        if ($raw === false) {
            throw new RuntimeException('Unable to read backup file.');
        }
        $data = json_decode($raw, true);
        if (!is_array($data) || !isset($data['tables']) || !is_array($data['tables'])) {
            throw new RuntimeException('Invalid backup JSON structure.');
        }
        return $data;
    }

    /**
     * Validate and restore backup payload atomically inside a transaction.
     * Preserves primary keys (including string IDs in saylo_products).
     *
     * @param array<string, mixed> $payload
     * @return array{restored: array<string, int>, dry_run: bool}
     */
    public function restoreBackup(array $payload, bool $dryRun = false): array
    {
        if (!isset($payload['tables']) || !is_array($payload['tables']) || empty($payload['tables'])) {
            throw new RuntimeException('Invalid backup payload: missing or empty tables object.');
        }

        // Phase 1: Validate every table, column, and setting key BEFORE mutating anything
        $validated = [];
        foreach ($payload['tables'] as $tbl => $rows) {
            if (!is_string($tbl) || !in_array($tbl, self::ALLOWED_TABLES, true)) {
                throw new RuntimeException("Disallowed table in backup: {$tbl}");
            }
            if ($tbl === 'saylo_subscribers' && !SchemaInspector::hasTable($this->db, $tbl)) {
                throw new RuntimeException("Table '{$tbl}' is not present in this database (apply pending migration first).");
            }
            if (!is_array($rows)) {
                throw new RuntimeException("Invalid row list for table {$tbl}.");
            }
            $schemaCols = $this->getTableColumns($tbl);
            $cleanRows = [];
            foreach ($rows as $idx => $row) {
                if (!is_array($row)) {
                    throw new RuntimeException("Invalid row #{$idx} in table {$tbl}.");
                }
                foreach (array_keys($row) as $col) {
                    if (!in_array($col, $schemaCols, true)) {
                        throw new RuntimeException("Unknown column '{$col}' for table {$tbl}.");
                    }
                }
                // Never allow backup restore to overwrite credentials or backup email
                if ($tbl === 'saylo_settings' && isset($row['key']) && in_array((string) $row['key'], self::EXCLUDED_SETTING_KEYS, true)) {
                    continue;
                }
                $cleanRows[] = $row;
            }
            $validated[$tbl] = $cleanRows;
        }

        if ($dryRun) {
            $counts = [];
            foreach ($validated as $tbl => $rows) {
                $counts[$tbl] = count($rows);
            }
            return ['restored' => $counts, 'dry_run' => true, 'sensitive_settings_preserved' => true];
        }

        // Phase 2: Atomic transactional restore preserving primary keys (InnoDB tables)
        $restored = [];
        $this->db->beginTransaction();
        try {
            foreach ($validated as $tbl => $rows) {
                if ($tbl === 'saylo_settings') {
                    $placeholders = implode(', ', array_fill(0, count(self::EXCLUDED_SETTING_KEYS), '?'));
                    $delStmt = $this->db->prepare("DELETE FROM `saylo_settings` WHERE `key` NOT IN ({$placeholders})");
                    $delStmt->execute(self::EXCLUDED_SETTING_KEYS);
                } else {
                    $this->db->exec("DELETE FROM `{$tbl}`");
                }
                $count = 0;

                foreach ($rows as $row) {
                    if (empty($row)) {
                        continue;
                    }
                    $cols = array_keys($row);
                    $colList = implode(', ', array_map(static fn (string $c): string => "`{$c}`", $cols));
                    $placeholders = implode(', ', array_fill(0, count($cols), '?'));
                    $stmt = $this->db->prepare("INSERT INTO `{$tbl}` ({$colList}) VALUES ({$placeholders})");
                    $stmt->execute(array_values($row));
                    $count++;
                }
                $restored[$tbl] = $count;
            }
            $this->db->commit();
            Logger::info('Backup restored successfully', ['tables' => $restored]);
            return ['restored' => $restored, 'dry_run' => false, 'sensitive_settings_preserved' => true];
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            Logger::error('Backup restore rolled back', ['error' => $e->getMessage()]);
            throw new RuntimeException('Restore failed and was rolled back: ' . $e->getMessage(), 0, $e);
        }
    }

    /** @return string[] */
    private function getTableColumns(string $table): array
    {
        $stmt = $this->db->query("SHOW COLUMNS FROM `{$table}`");
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    private function ensureBackupDir(): void
    {
        if (!is_dir($this->backupDir) && !@mkdir($this->backupDir, 0750, true)) {
            throw new RuntimeException('Unable to create backup directory.');
        }
        $htaccess = $this->backupDir . DIRECTORY_SEPARATOR . '.htaccess';
        if (!is_file($htaccess)) {
            @file_put_contents($htaccess, "Require all denied\n");
        }
    }

    private function resolveSafeBackupPath(string $filename): string
    {
        $base = basename($filename);
        if (!preg_match('/^backup_\d{8}_\d{6}(?:_[a-f0-9]{6})?\.json$/', $base)) {
            throw new RuntimeException('Invalid backup filename format.');
        }
        $this->ensureBackupDir();
        $realDir = realpath($this->backupDir);
        if ($realDir === false) {
            throw new RuntimeException('Backup directory resolution failed.');
        }
        return $realDir . DIRECTORY_SEPARATOR . $base;
    }

    private function enforceRetention(): void
    {
        $files = glob($this->backupDir . DIRECTORY_SEPARATOR . 'backup_*.json') ?: [];
        if (count($files) <= self::MAX_RETENTION) {
            return;
        }
        usort($files, static fn (string $a, string $b): int => filemtime($a) <=> filemtime($b));
        $toDelete = array_slice($files, 0, count($files) - self::MAX_RETENTION);
        foreach ($toDelete as $f) {
            @unlink($f);
        }
    }
}
