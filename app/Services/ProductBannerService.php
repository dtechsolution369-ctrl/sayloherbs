<?php
declare(strict_types=1);

namespace App\Services;

use App\Helpers\Response;
use RuntimeException;

/**
 * Shared validation, preservation, and atomic JSON snapshot persistence
 * for 4-slot product detail banners. Prevents silent data loss when
 * editing unrelated product fields or during concurrent writes.
 */
class ProductBannerService
{
    public const SLOT_COUNT = 4;

    /**
     * Strictly validate and normalize a banner array into a 4-slot structure.
     * Preserves ordering, text-only slots, and clean image URLs.
     *
     * @throws RuntimeException if $raw is not a valid list/array structure
     * @return array<int, array{img: string, txt: string}>
     */
    public static function normalizeBanners(mixed $raw, bool $mapLegacyLocal = false): array
    {
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
                throw new RuntimeException('Invalid banners JSON structure.');
            }
            $raw = $decoded;
        }
        if (!is_array($raw)) {
            throw new RuntimeException('Banners field must be an array.');
        }

        // Reject associative non-list payloads (except empty array)
        if ($raw !== [] && array_keys($raw) !== range(0, count($raw) - 1)) {
            throw new RuntimeException('Banners field must be an ordered list.');
        }

        $legacyPrefixes = [
            'https://ektaayur.com/Saylo/images/',
            'http://ektaayur.com/Saylo/images/',
            'https://sayloherbs.com/images/',
            'http://sayloherbs.com/images/',
        ];

        $out = [];
        foreach (array_slice($raw, 0, self::SLOT_COUNT) as $slot) {
            if (!is_array($slot)) {
                throw new RuntimeException('Each banner slot must be an object.');
            }
            $imgRaw = (string) ($slot['img'] ?? '');
            if (str_starts_with($imgRaw, 'data:')) {
                $img = '';
            } else {
                if ($mapLegacyLocal && $imgRaw !== '') {
                    foreach ($legacyPrefixes as $prefix) {
                        if (stripos($imgRaw, $prefix) === 0) {
                            $imgRaw = '/images/' . substr($imgRaw, strlen($prefix));
                            break;
                        }
                    }
                }
                $img = Response::cleanUrl($imgRaw, true);
            }
            $txt = Response::cleanString($slot['txt'] ?? '', 500);
            $out[] = ['img' => $img, 'txt' => $txt];
        }

        while (count($out) < self::SLOT_COUNT) {
            $out[] = ['img' => '', 'txt' => ''];
        }

        return $out;
    }

    /**
     * @param array<int, array<string, mixed>> $banners
     */
    public static function hasPopulatedSlot(array $banners): bool
    {
        foreach ($banners as $slot) {
            if (!is_array($slot)) {
                continue;
            }
            if (trim((string) ($slot['img'] ?? '')) !== '' || trim((string) ($slot['txt'] ?? '')) !== '') {
                return true;
            }
        }
        return false;
    }

    /**
     * Decode an existing banners value safely; returns [] if null/empty/blank.
     * Throws on corrupt non-empty JSON so callers never silently overwrite data.
     *
     * @return array<int, array{img: string, txt: string}>
     */
    public static function decodeExisting(mixed $raw): array
    {
        if ($raw === null || $raw === '') {
            return [];
        }
        if (is_string($raw) && trim($raw) === '') {
            return [];
        }
        return self::normalizeBanners($raw, false);
    }

    /**
     * Read existing products JSON snapshot mapped by product id.
     * Throws if file exists and contains invalid JSON.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function readProductsJsonById(string $filePath): array
    {
        if (!is_file($filePath)) {
            return [];
        }
        $raw = file_get_contents($filePath);
        if ($raw === false) {
            throw new RuntimeException('Failed to read existing products JSON snapshot.');
        }
        if (trim($raw) === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
            throw new RuntimeException('Existing products JSON snapshot is corrupted.');
        }
        $byId = [];
        foreach ($decoded as $item) {
            if (is_array($item) && !empty($item['id'])) {
                $byId[(string) $item['id']] = $item;
            }
        }
        return $byId;
    }

    /**
     * Atomically replace a JSON file using an exclusive lock file, same-directory
     * temporary file, write verification, and atomic rename.
     *
     * @param array<int|string, mixed> $payload
     */
    public static function atomicWriteJsonFile(string $targetPath, array $payload): void
    {
        $dir = dirname($targetPath);
        if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new RuntimeException('Snapshot directory is unavailable.');
        }

        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            throw new RuntimeException('Failed to encode products JSON snapshot.');
        }

        $lockPath = $targetPath . '.lock';
        $lockFh = @fopen($lockPath, 'cb');
        if ($lockFh === false) {
            throw new RuntimeException('Failed to open snapshot lock file.');
        }

        $tmpPath = $targetPath . '.tmp.' . getmypid() . '.' . bin2hex(random_bytes(4));
        try {
            if (!flock($lockFh, LOCK_EX)) {
                throw new RuntimeException('Failed to acquire snapshot write lock.');
            }

            $tmpFh = @fopen($tmpPath, 'wb');
            if ($tmpFh === false) {
                throw new RuntimeException('Failed to create temporary snapshot file.');
            }
            $expectedBytes = strlen($json);
            $written = fwrite($tmpFh, $json);
            $flushed = fflush($tmpFh);
            fclose($tmpFh);

            if ($written === false || $written !== $expectedBytes || !$flushed) {
                throw new RuntimeException('Incomplete write to temporary snapshot file.');
            }

            // Re-verify temporary file parses cleanly before swapping
            $verifyRaw = @file_get_contents($tmpPath);
            if ($verifyRaw === false || json_decode($verifyRaw, true) === null && json_last_error() !== JSON_ERROR_NONE) {
                throw new RuntimeException('Snapshot integrity check failed before replace.');
            }

            if (!@rename($tmpPath, $targetPath)) {
                throw new RuntimeException('Atomic snapshot replacement failed.');
            }
            $tmpPath = ''; // renamed successfully
        } finally {
            if ($tmpPath !== '' && is_file($tmpPath)) {
                @unlink($tmpPath);
            }
            @flock($lockFh, LOCK_UN);
            fclose($lockFh);
        }
    }

    /**
     * Save a recovery copy of $payload when DB commit succeeded but snapshot sync failed.
     */
    public static function writeRecoveryCopy(string $backupsDir, array $payload): ?string
    {
        if (!is_dir($backupsDir) && !@mkdir($backupsDir, 0750, true) && !is_dir($backupsDir)) {
            return null;
        }
        $name = 'products_sync_recovery_' . date('Y-m-d_His') . '_' . bin2hex(random_bytes(3)) . '.json';
        $dest = rtrim($backupsDir, "/\\") . DIRECTORY_SEPARATOR . $name;
        try {
            self::atomicWriteJsonFile($dest, $payload);
            return $name;
        } catch (RuntimeException) {
            return null;
        }
    }
}
