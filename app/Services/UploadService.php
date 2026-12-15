<?php
declare(strict_types=1);

namespace App\Services;

use App\Helpers\Logger;
use RuntimeException;

/**
 * Hardened image upload handler.
 * Validates size, real MIME type (finfo), image dimensions (getimagesize),
 * strict allowlist extension mapping, and random collision-resistant filenames.
 */
class UploadService
{
    private const MIME_TO_EXT = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
    ];

    private string $uploadDir;
    private int $maxBytes;

    public function __construct(string $uploadDir, int $maxBytes = 5242880)
    {
        $this->uploadDir = rtrim($uploadDir, '/\\');
        $this->maxBytes = $maxBytes;
    }

    /**
     * @param array<string, mixed> $file One entry from $_FILES
     * @return array{url: string, filename: string, mime: string, size: int}
     */
    public function storeImage(array $file, string $prefix = 'img'): array
    {
        if (!isset($file['error']) || (int) $file['error'] !== UPLOAD_ERR_OK) {
            throw new RuntimeException('No valid file uploaded (error code: ' . (int) ($file['error'] ?? -1) . ').');
        }

        $tmpPath = (string) ($file['tmp_name'] ?? '');
        if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
            throw new RuntimeException('Invalid upload source.');
        }

        $size = (int) ($file['size'] ?? 0);
        if ($size <= 0 || $size > $this->maxBytes) {
            $maxMb = round($this->maxBytes / (1024 * 1024), 1);
            throw new RuntimeException("File size must be between 1 byte and {$maxMb} MB.");
        }

        // Verify actual file content via finfo
        if (!class_exists(\finfo::class)) {
            throw new RuntimeException('Server fileinfo extension is required for secure uploads.');
        }
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $detectedMime = (string) $finfo->file($tmpPath);
        if (!array_key_exists($detectedMime, self::MIME_TO_EXT)) {
            Logger::warning('Rejected upload with disallowed MIME type', ['mime' => $detectedMime]);
            throw new RuntimeException('Only JPG, PNG, WebP, and GIF images are allowed.');
        }

        // Confirm file parses as a real image
        $imgInfo = @getimagesize($tmpPath);
        if ($imgInfo === false || ($imgInfo[0] ?? 0) <= 0 || ($imgInfo[1] ?? 0) <= 0) {
            Logger::warning('Rejected upload that failed getimagesize() check', ['mime' => $detectedMime]);
            throw new RuntimeException('Uploaded file is not a valid image.');
        }

        $imgMime = (string) ($imgInfo['mime'] ?? '');
        if (!array_key_exists($imgMime, self::MIME_TO_EXT) || $imgMime !== $detectedMime) {
            Logger::warning('Rejected upload with mismatched MIME metadata', ['finfo' => $detectedMime, 'img' => $imgMime]);
            throw new RuntimeException('Uploaded image format is inconsistent or unsupported.');
        }

        if (!is_dir($this->uploadDir) && !@mkdir($this->uploadDir, 0755, true)) {
            throw new RuntimeException('Upload directory could not be created.');
        }
        if (!is_writable($this->uploadDir)) {
            throw new RuntimeException('Upload directory is not writable.');
        }

        $safePrefix = preg_replace('/[^a-zA-Z0-9_-]/', '', $prefix) ?: 'img';
        $ext = self::MIME_TO_EXT[$detectedMime];
        $filename = $safePrefix . '_' . time() . '_' . bin2hex(random_bytes(8)) . '.' . $ext;

        $realDir = realpath($this->uploadDir);
        if ($realDir === false) {
            throw new RuntimeException('Upload directory resolution failed.');
        }
        $destPath = $realDir . DIRECTORY_SEPARATOR . basename($filename);
        if (dirname($destPath) !== $realDir) {
            throw new RuntimeException('Invalid destination path.');
        }

        if (!move_uploaded_file($tmpPath, $destPath)) {
            throw new RuntimeException('Failed to store uploaded image.');
        }
        @chmod($destPath, 0644);

        Logger::info('Image uploaded', ['file' => $filename, 'mime' => $detectedMime, 'bytes' => $size]);

        return [
            'url' => '/images/' . $filename,
            'filename' => $filename,
            'mime' => $detectedMime,
            'size' => $size,
        ];
    }
}
