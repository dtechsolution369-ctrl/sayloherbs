<?php
declare(strict_types=1);

namespace App\Helpers;

/**
 * File-locked sliding-window rate limiter for public submission endpoints.
 * Stores only hashed client keys outside public/ — never raw IP addresses or request payloads.
 */
class RateLimiter
{
    private string $storagePath;

    public function __construct(string $logsDir)
    {
        if (!is_dir($logsDir)) {
            @mkdir($logsDir, 0755, true);
        }
        $this->storagePath = rtrim($logsDir, '/\\') . DIRECTORY_SEPARATOR . 'public_rate_limit.json';
    }

    public function hit(string $bucket, int $maxAttempts, int $windowSeconds, ?string $clientId = null): bool
    {
        $key = $this->makeKey($bucket, $clientId);
        $now = time();
        $cutoff = $now - max(1, $windowSeconds);
        $allowed = true;

        $fh = @fopen($this->storagePath, 'c+');
        if ($fh === false) {
            return true;
        }
        if (flock($fh, LOCK_EX)) {
            $raw = stream_get_contents($fh);
            $data = ($raw !== false && trim($raw) !== '') ? json_decode($raw, true) : [];
            if (!is_array($data)) {
                $data = [];
            }

            // Prune stale entries occasionally so the file stays tiny
            if (count($data) > 200) {
                foreach ($data as $k => $list) {
                    if (!is_array($list)) {
                        unset($data[$k]);
                        continue;
                    }
                    $fresh = array_values(array_filter($list, static fn ($ts) => is_int($ts) && $ts >= $cutoff));
                    if (empty($fresh)) {
                        unset($data[$k]);
                    } else {
                        $data[$k] = $fresh;
                    }
                }
            }

            $attempts = array_values(array_filter(
                is_array($data[$key] ?? null) ? $data[$key] : [],
                static fn ($ts) => is_int($ts) && $ts >= $cutoff
            ));

            if (count($attempts) >= $maxAttempts) {
                $allowed = false;
            } else {
                $attempts[] = $now;
                $data[$key] = $attempts;
            }

            ftruncate($fh, 0);
            rewind($fh);
            fwrite($fh, (string) json_encode($data));
            fflush($fh);
            flock($fh, LOCK_UN);
        }
        fclose($fh);

        return $allowed;
    }

    public function clear(string $bucket, ?string $clientId = null): void
    {
        $key = $this->makeKey($bucket, $clientId);
        $fh = @fopen($this->storagePath, 'c+');
        if ($fh === false) {
            return;
        }
        if (flock($fh, LOCK_EX)) {
            $raw = stream_get_contents($fh);
            $data = ($raw !== false && trim($raw) !== '') ? json_decode($raw, true) : [];
            if (is_array($data)) {
                unset($data[$key]);
                ftruncate($fh, 0);
                rewind($fh);
                fwrite($fh, (string) json_encode($data));
                fflush($fh);
            }
            flock($fh, LOCK_UN);
        }
        fclose($fh);
    }

    private function makeKey(string $bucket, ?string $clientId): string
    {
        $rawClient = $clientId ?? ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
        return $bucket . ':' . substr(hash('sha256', $rawClient . '|saylo-pub-rl'), 0, 16);
    }
}
