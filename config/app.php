<?php
declare(strict_types=1);

use App\Helpers\Env;
use App\Helpers\Logger;

$rootDir = dirname(__DIR__);

// Minimal PSR-4 autoloader for App\ namespace (no Composer required)
spl_autoload_register(static function (string $class) use ($rootDir): void {
    $prefix = 'App\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $relative = str_replace('\\', DIRECTORY_SEPARATOR, substr($class, strlen($prefix)));
    $file = $rootDir . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . $relative . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});

$envFile = getenv('SAYLO_ENV_FILE') ?: ($rootDir . '/.env');
Env::load($envFile);

$originsRaw = Env::get('ALLOWED_ORIGINS', 'http://127.0.0.1:8000,http://localhost:8000') ?? '';
$allowedOrigins = array_values(array_filter(array_map('trim', explode(',', $originsRaw))));

$config = [
    'env' => Env::get('APP_ENV', 'local') ?? 'local',
    'debug' => Env::bool('APP_DEBUG', false),
    'root_dir' => $rootDir,
    'public_dir' => $rootDir . '/public',
    'uploads_dir' => Env::get('SAYLO_UPLOADS_DIR') ?: ($rootDir . '/public/images'),
    'storage_dir' => $rootDir . '/storage',
    'products_json' => Env::get('SAYLO_PRODUCTS_JSON') ?: ($rootDir . '/storage/data/products_data.json'),
    'image_opt_enabled' => Env::bool('IMAGE_OPT_ENABLED', true),
    'image_manifest' => Env::get('SAYLO_IMAGE_MANIFEST') ?: ($rootDir . '/storage/data/image_optimization_manifest.json'),
    'backups_dir' => Env::get('SAYLO_BACKUPS_DIR') ?: ($rootDir . '/storage/backups'),
    'logs_dir' => Env::get('SAYLO_LOGS_DIR') ?: ($rootDir . '/storage/logs'),
    'session_save_path' => Env::get('SAYLO_SESSION_PATH', '') ?? '',
    'required_db' => Env::get('SAYLO_REQUIRED_DB', '') ?? '',
    'allowed_origins' => $allowedOrigins,
    'session_idle_timeout' => Env::int('SESSION_IDLE_TIMEOUT', 1800),
    'session_absolute_timeout' => Env::int('SESSION_ABSOLUTE_TIMEOUT', 28800),
    'login_max_attempts' => Env::int('LOGIN_MAX_ATTEMPTS', 5),
    'login_lockout_seconds' => Env::int('LOGIN_LOCKOUT_SECONDS', 900),
    'upload_max_bytes' => Env::int('UPLOAD_MAX_BYTES', 5 * 1024 * 1024),
    'mail_enabled' => Env::bool('MAIL_ENABLED', false),
    'mail_from' => Env::get('MAIL_FROM', 'noreply@example.com') ?? 'noreply@example.com',
    'admin_password_hash' => Env::get('ADMIN_PASSWORD_HASH', '') ?? '',
];

if (!$config['debug']) {
    ini_set('display_errors', '0');
}
error_reporting(E_ALL);

Logger::configure($config['logs_dir']);

return $config;
