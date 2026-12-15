<?php
declare(strict_types=1);

use App\Helpers\Logger;
use App\Helpers\Response;
use App\Middleware\Auth;
use App\Services\SettingsService;

$config = require dirname(__DIR__) . '/config/app.php';
require_once dirname(__DIR__) . '/config/database.php';

Response::applySecurityHeaders(true);

$auth = new Auth($config);
$auth->requireAdmin();

try {
    $db = saylo_db();
    $settings = new SettingsService($db, $config);
    $decoded = $settings->getJson('hero_banners', []);
    Response::ok([
        'h1img' => $decoded['h1img'] ?? 'EMPTY',
        'h2img' => $decoded['h2img'] ?? 'EMPTY',
        'h3img' => $decoded['h3img'] ?? 'EMPTY',
        'h1pill' => $decoded['h1pill'] ?? '',
        'h2pill' => $decoded['h2pill'] ?? '',
        'h3pill' => $decoded['h3pill'] ?? '',
    ]);
} catch (Throwable $e) {
    Logger::error('check_banners failed', ['error' => $e->getMessage()]);
    Response::err('Failed to load hero banner status.', 500);
}
