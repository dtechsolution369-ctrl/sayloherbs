<?php
declare(strict_types=1);

namespace App\Helpers;

/**
 * Safe structured application logger writing outside public/.
 * Never logs passwords, tokens, or raw request bodies.
 */
class Logger
{
    private static string $logFile = '';

    public static function configure(string $logDir): void
    {
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0755, true);
        }
        self::$logFile = rtrim($logDir, '/\\') . DIRECTORY_SEPARATOR . 'app.log';
    }

    public static function info(string $message, array $context = []): void
    {
        self::write('INFO', $message, $context);
    }

    public static function warning(string $message, array $context = []): void
    {
        self::write('WARNING', $message, $context);
    }

    public static function error(string $message, array $context = []): void
    {
        self::write('ERROR', $message, $context);
    }

    private static function write(string $level, string $message, array $context): void
    {
        if (self::$logFile === '') {
            self::configure(dirname(__DIR__, 2) . '/storage/logs');
        }

        $safeContext = self::redact($context);
        $entry = [
            'ts' => gmdate('c'),
            'level' => $level,
            'msg' => $message,
        ];
        if (!empty($safeContext)) {
            $entry['ctx'] = $safeContext;
        }

        $line = json_encode($entry, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($line !== false) {
            @file_put_contents(self::$logFile, $line . PHP_EOL, FILE_APPEND | LOCK_EX);
        }
    }

    private static function redact(array $data): array
    {
        $out = [];
        foreach ($data as $k => $v) {
            if (is_string($k) && preg_match('/pass|pwd|secret|token|csrf|cookie|auth|key/i', $k)) {
                $out[$k] = '[REDACTED]';
            } elseif (is_array($v)) {
                $out[$k] = self::redact($v);
            } else {
                $out[$k] = $v;
            }
        }
        return $out;
    }
}
