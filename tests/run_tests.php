<?php
declare(strict_types=1);

/**
 * Saylo Herbs India — Automated Security, API Contract & Service Unit Tests
 * Safe to run locally: performs ZERO destructive database mutations, sends NO emails,
 * and never prints credentials or secrets.
 *
 * Usage: php tests/run_tests.php
 */

$baseUrl = 'http://127.0.0.1:8000';
$passed = 0;
$failed = 0;

function check(string $label, bool $cond, string $detail = ''): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        echo "[FAIL] {$label}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
    }
}

/** @return array{status: int, headers: array<string, string>, body: string, json: ?array<mixed>} */
function httpReq(string $method, string $url, ?string $body = null, array $headers = []): array
{
    $hdrLines = [];
    foreach ($headers as $k => $v) {
        $hdrLines[] = "{$k}: {$v}";
    }
    $ctx = stream_context_create([
        'http' => [
            'method' => $method,
            'header' => implode("\r\n", $hdrLines),
            'content' => $body ?? '',
            'ignore_errors' => true,
            'timeout' => 5,
            'follow_location' => 0,
        ],
    ]);
    $respBody = @file_get_contents($url, false, $ctx);
    $status = 0;
    $respHeaders = [];
    foreach ($http_response_header ?? [] as $h) {
        if (preg_match('#^HTTP/\d\.\d\s+(\d+)#', $h, $m)) {
            $status = (int) $m[1];
        } elseif (str_contains($h, ':')) {
            [$k, $v] = explode(':', $h, 2);
            $respHeaders[strtolower(trim($k))] = trim($v);
        }
    }
    $bodyStr = $respBody === false ? '' : $respBody;
    $decoded = json_decode($bodyStr, true);
    return [
        'status' => $status,
        'headers' => $respHeaders,
        'body' => $bodyStr,
        'json' => is_array($decoded) ? $decoded : null,
    ];
}

echo "=== 1. PUBLIC API CONTRACT & HEADERS ===\n";
$pd = httpReq('GET', "{$baseUrl}/saylo_api.php?action=public_data");
check('public_data returns 200', $pd['status'] === 200, "got {$pd['status']}");
check('public_data ok=true', ($pd['json']['ok'] ?? false) === true);
check('public_data returns 14 active products', count($pd['json']['data']['products'] ?? []) === 14, 'got ' . count($pd['json']['data']['products'] ?? []));
check('public_data omits admin_password & backup_email', !str_contains($pd['body'], 'admin_password') && !str_contains($pd['body'], 'backup_email'));
check('No wildcard CORS header', ($pd['headers']['access-control-allow-origin'] ?? '') !== '*', 'got ' . ($pd['headers']['access-control-allow-origin'] ?? ''));
check('X-Content-Type-Options: nosniff', strtolower($pd['headers']['x-content-type-options'] ?? '') === 'nosniff');
check('X-Frame-Options: SAMEORIGIN', strtoupper($pd['headers']['x-frame-options'] ?? '') === 'SAMEORIGIN');

$pf = httpReq('GET', "{$baseUrl}/saylo_api.php?action=get_products_file");
check('get_products_file returns 200', $pf['status'] === 200, "got {$pf['status']}");
check('get_products_file ok=true with 14 products', ($pf['json']['ok'] ?? false) === true && count($pf['json']['data'] ?? []) === 14);

$ac = httpReq('GET', "{$baseUrl}/saylo_api.php?action=admin_check");
check('admin_check unauth returns 200 logged_in=false', $ac['status'] === 200 && ($ac['json']['data']['logged_in'] ?? true) === false && ($ac['json']['data']['csrf_token'] ?? 'x') === '');

echo "\n=== 2. ROUTING & HTTP METHOD VALIDATION ===\n";
$noAct = httpReq('GET', "{$baseUrl}/saylo_api.php");
check('missing action returns 400 (not 401)', $noAct['status'] === 400, "got {$noAct['status']}");

$unkAct = httpReq('GET', "{$baseUrl}/saylo_api.php?action=does_not_exist");
check('unknown action returns 404', $unkAct['status'] === 404, "got {$unkAct['status']}");

$testSave = httpReq('POST', "{$baseUrl}/saylo_api.php?action=test_save", '{}', ['Content-Type' => 'application/json']);
check('removed legacy test_save returns 404', $testSave['status'] === 404, "got {$testSave['status']}");

$badMethod1 = httpReq('POST', "{$baseUrl}/saylo_api.php?action=public_data", '{}', ['Content-Type' => 'application/json']);
check('POST public_data returns 405', $badMethod1['status'] === 405, "got {$badMethod1['status']}");

$badMethod2 = httpReq('GET', "{$baseUrl}/saylo_api.php?action=save_order");
check('GET save_order returns 405', $badMethod2['status'] === 405, "got {$badMethod2['status']}");

$badMethod3 = httpReq('GET', "{$baseUrl}/saylo_api.php?action=admin_login");
check('GET admin_login returns 405', $badMethod3['status'] === 405, "got {$badMethod3['status']}");

$badOrder = httpReq('POST', "{$baseUrl}/saylo_api.php?action=save_order", '{"name":"","phone":"123","product":""}', ['Content-Type' => 'application/json']);
check('save_order rejects invalid payload with 400', $badOrder['status'] === 400, "got {$badOrder['status']}");

echo "\n=== 3. UNAUTHENTICATED ADMIN API PROTECTION ===\n";
$protectedGet = ['get_products', 'get_settings', 'get_orders', 'get_customers', 'get_enquiries', 'get_subscribers', 'get_reviews', 'get_testimonials', 'dashboard_stats', 'backup_list', 'backup_download', 'get_backup_email'];
foreach ($protectedGet as $act) {
    $r = httpReq('GET', "{$baseUrl}/saylo_api.php?action={$act}");
    check("GET {$act} blocks unauthenticated (401)", $r['status'] === 401, "got {$r['status']}");
}
$protectedPost = ['upload_image', 'save_product', 'delete_product', 'save_products_file', 'save_hero_banners', 'save_logo', 'save_settings', 'save_announcement', 'save_about', 'save_wachat', 'save_yt_videos', 'update_order_status', 'delete_order', 'clear_orders', 'update_enquiry_status', 'delete_enquiry', 'clear_enquiries', 'update_subscriber_status', 'delete_subscriber', 'save_review', 'delete_review', 'save_testimonial', 'delete_testimonial', 'backup_create', 'backup_restore', 'save_backup_email'];
foreach ($protectedPost as $act) {
    $r = httpReq('POST', "{$baseUrl}/saylo_api.php?action={$act}", '{}', ['Content-Type' => 'application/json']);
    check("POST {$act} blocks unauthenticated (401)", $r['status'] === 401, "got {$r['status']}");
}

echo "\n=== 4. STANDALONE LEGACY PHP ENDPOINT PROTECTION ===\n";
foreach (['check_banners.php', 'banner_manager.php', 'settings_manager.php', 'video_manager.php'] as $page) {
    $r = httpReq('GET', "{$baseUrl}/{$page}");
    check("GET /{$page} blocks unauthenticated (401)", $r['status'] === 401, "got {$r['status']}");
}

echo "\n=== 5. PRIVATE FILE ISOLATION ===\n";
foreach (['/config/saylo_config.php', '/config/app.php', '/config/database.php', '/app/Middleware/Auth.php', '/storage/data/products_data.json', '/storage/legacy/save_hero.html', '/storage/legacy/backup.html', '/storage/logs/app.log', '/.env', '/.env.example'] as $path) {
    $r = httpReq('GET', "{$baseUrl}{$path}");
    check("Private path {$path} returns 404", $r['status'] === 404, "got {$r['status']}");
}

echo "\n=== 6. UNIT TESTS (HELPERS, AUTH RATE LIMIT, UPLOAD, BACKUP) ===\n";
$config = require dirname(__DIR__) . '/config/app.php';
require_once dirname(__DIR__) . '/config/database.php';

use App\Helpers\Response;
use App\Middleware\Auth;
use App\Services\BackupService;
use App\Services\UploadService;

check('cleanUrl rejects javascript:', Response::cleanUrl('javascript:alert(1)', true) === '');
check('cleanUrl rejects data: URI', Response::cleanUrl('data:image/svg+xml;base64,abc', true) === '');
check('cleanUrl rejects traversal /images/../x.png', Response::cleanUrl('/images/../secret.png', true) === '');
check('cleanUrl allows /images/hero1.png', Response::cleanUrl('/images/hero1.png', true) === '/images/hero1.png');
check('cleanUrl allows https://', Response::cleanUrl('https://example.com/a.png', true) === 'https://example.com/a.png');
check('extractYoutubeId handles watch?v=', Response::extractYoutubeId('https://www.youtube.com/watch?v=UKnUNUyoPxA') === 'UKnUNUyoPxA');
check('extractYoutubeId handles youtu.be/', Response::extractYoutubeId('https://youtu.be/Cu-dKIdofw8') === 'Cu-dKIdofw8');
check('extractYoutubeId rejects invalid URL', Response::extractYoutubeId('javascript:alert(1)') === '');

// Rate limit unit test in isolated temp dir
$tmpLog = sys_get_temp_dir() . '/saylo_rl_test_' . bin2hex(random_bytes(4));
mkdir($tmpLog, 0700, true);
$rlAuth = new Auth(array_merge($config, ['logs_dir' => $tmpLog, 'login_max_attempts' => 3, 'login_lockout_seconds' => 60]));
check('Rate limit allows initially', !$rlAuth->isRateLimited());
$rlAuth->recordFailedAttempt();
$rlAuth->recordFailedAttempt();
check('Rate limit allows after 2/3 attempts', !$rlAuth->isRateLimited());
$rlAuth->recordFailedAttempt();
check('Rate limit blocks after 3/3 attempts', $rlAuth->isRateLimited());
$rlAuth->clearFailedAttempts();
check('Rate limit clears after reset', !$rlAuth->isRateLimited());
@unlink($tmpLog . '/rate_limit.json');
@rmdir($tmpLog);

// UploadService rejects invalid/non-uploaded fake PHP file
$uploader = new UploadService(sys_get_temp_dir(), 1024 * 1024);
$fakePhp = tempnam(sys_get_temp_dir(), 'saylo_fake_');
file_put_contents($fakePhp, '<?php echo 1; ?>');
$rejected = false;
try {
    $uploader->storeImage(['error' => UPLOAD_ERR_OK, 'tmp_name' => $fakePhp, 'name' => 'shell.jpg', 'size' => 16]);
} catch (RuntimeException) {
    $rejected = true;
}
@unlink($fakePhp);
check('UploadService rejects fake/non-uploaded PHP payload', $rejected);

// BackupService rejects path traversal & disallowed tables (without mutating DB)
$db = saylo_db();
$bs = new BackupService($db, $config['backups_dir'], false);
$travRejected = false;
try {
    $bs->readBackup('../../config/saylo_config.php');
} catch (RuntimeException) {
    $travRejected = true;
}
check('BackupService rejects path traversal filenames', $travRejected);

$badTblRejected = false;
try {
    $bs->restoreBackup(['tables' => ['users' => [['id' => 1]]]], true);
} catch (RuntimeException) {
    $badTblRejected = true;
}
check('BackupService rejects disallowed tables on restore', $badTblRejected);

$badColRejected = false;
try {
    $bs->restoreBackup(['tables' => ['saylo_products' => [['nonexistent_col' => 'x']]]], true);
} catch (RuntimeException) {
    $badColRejected = true;
}
check('BackupService rejects unknown columns on restore', $badColRejected);

$dryOk = $bs->restoreBackup(['tables' => ['saylo_products' => [['id' => 'test-dry', 'name' => 'Dry Run']]]], true);
check('BackupService dry_run validates valid row preserving string id', $dryOk['dry_run'] === true && $dryOk['restored']['saylo_products'] === 1);

$emptyRejected = false;
try {
    $bs->restoreBackup(['tables' => []], true);
} catch (RuntimeException) {
    $emptyRejected = true;
}
check('BackupService rejects empty tables object', $emptyRejected);

$dryExclude = $bs->restoreBackup([
    'tables' => [
        'saylo_settings' => [
            ['key' => 'brand_name', 'value' => 'Safe'],
            ['key' => 'admin_password', 'value' => 'should-strip'],
            ['key' => 'backup_email', 'value' => 'should-strip'],
        ],
    ],
], true);
check('BackupService strips admin_password & backup_email on restore', ($dryExclude['restored']['saylo_settings'] ?? -1) === 1);

echo "\n=== SUMMARY: {$passed} passed, {$failed} failed ===\n";
exit($failed > 0 ? 1 : 0);
