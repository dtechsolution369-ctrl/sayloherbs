<?php
declare(strict_types=1);

use App\Helpers\Env;
use App\Helpers\Logger;
use App\Helpers\Response;

/**
 * Returns a shared PDO connection.
 * Reads credentials from .env if provided; otherwise falls back to config/saylo_config.php
 * without printing or duplicating secrets.
 */
function saylo_db(): PDO
{
    static $instance = null;
    if ($instance instanceof PDO) {
        return $instance;
    }

    $rootDir = dirname(__DIR__);
    $envDbName = Env::get('DB_NAME');
    // Only fall back to legacy saylo_config.php when DB_NAME is not explicitly supplied via env
    if ($envDbName === null || $envDbName === '') {
        $legacyConfig = $rootDir . '/config/saylo_config.php';
        if (is_file($legacyConfig) && !defined('DB_NAME')) {
            ob_start();
            require_once $legacyConfig;
            ob_end_clean();
        }
    }

    $host = Env::get('DB_HOST') ?: (defined('DB_HOST') ? DB_HOST : '127.0.0.1');
    $port = Env::get('DB_PORT') ?: '3306';
    $name = ($envDbName !== null && $envDbName !== '') ? $envDbName : (defined('DB_NAME') ? DB_NAME : '');
    $user = Env::get('DB_USER') ?: (defined('DB_USER') ? DB_USER : '');
    $pass = Env::get('DB_PASS');
    if ($pass === null || $pass === '') {
        $pass = ($envDbName === null || $envDbName === '') && defined('DB_PASS') ? DB_PASS : '';
    }
    $charset = Env::get('DB_CHARSET') ?: (defined('DB_CHARSET') ? DB_CHARSET : 'utf8mb4');
    $requiredDb = Env::get('SAYLO_REQUIRED_DB') ?: '';

    if ($name === '') {
        Logger::error('Database name is not configured');
        Response::err('Database configuration missing', 500);
    }

    $dsn = "mysql:host={$host};port={$port};dbname={$name};charset={$charset}";
    try {
        $instance = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);

        // Fail-closed database guard (used by isolated test server)
        if ($requiredDb !== '') {
            $actualDb = (string) $instance->query('SELECT DATABASE()')->fetchColumn();
            if ($actualDb !== $requiredDb) {
                Logger::error('Database safety guard triggered', ['expected' => $requiredDb, 'actual' => $actualDb]);
                $instance = null;
                Response::err('Database safety guard rejected connection', 500);
            }
        }
        return $instance;
    } catch (PDOException $e) {
        Logger::error('Database connection failed', ['code' => $e->getCode()]);
        Response::err('Database connection failed', 500);
    }
}
