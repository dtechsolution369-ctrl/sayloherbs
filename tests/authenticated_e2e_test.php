<?php
declare(strict_types=1);

/**
 * Saylo Herbs India — Authenticated E2E, Upload Security & Backup Integrity Suite
 *
 * SAFETY: FAIL-CLOSED — Refuses to run against any database other than `sayloherbs_test`.
 * Requires an isolated loopback test server started on http://127.0.0.1:8001
 * with SAYLO_ENV_FILE pointing to the isolated test env file.
 *
 * Required environment variables (never hardcoded or printed):
 *   SAYLO_ENV_FILE          Path to isolated test .env file (with DB_NAME=sayloherbs_test)
 *   SAYLO_TEST_BASE_URL     Default: http://127.0.0.1:8001
 *   SAYLO_TEST_LEGACY_PASS  Temporary synthetic legacy password seeded in sayloherbs_test
 */

$envFile = getenv('SAYLO_ENV_FILE') ?: '';
if ($envFile === '' || !is_file($envFile)) {
    fwrite(STDERR, "BLOCKED: SAYLO_ENV_FILE must point to an existing isolated test env file.\n");
    exit(2);
}

$config = require dirname(__DIR__) . '/config/app.php';
require_once dirname(__DIR__) . '/config/database.php';

use App\Helpers\Env;
use App\Services\BackupService;
use App\Services\SchemaInspector;
use App\Services\SettingsService;

$configuredDb = Env::get('DB_NAME') ?? '';
if ($configuredDb !== 'sayloherbs_test') {
    fwrite(STDERR, "BLOCKED: Refusing to run mutation tests against DB_NAME='{$configuredDb}'. Expected 'sayloherbs_test'.\n");
    exit(2);
}

$db = saylo_db();
$actualDb = (string) $db->query('SELECT DATABASE()')->fetchColumn();
if ($actualDb !== 'sayloherbs_test') {
    fwrite(STDERR, "BLOCKED: Connected database is '{$actualDb}', expected 'sayloherbs_test'.\n");
    exit(2);
}

$baseUrl = rtrim(getenv('SAYLO_TEST_BASE_URL') ?: 'http://127.0.0.1:8001', '/');
$legacyPass = getenv('SAYLO_TEST_LEGACY_PASS') ?: '';
if ($legacyPass === '') {
    fwrite(STDERR, "BLOCKED: SAYLO_TEST_LEGACY_PASS is required.\n");
    exit(2);
}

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

/**
 * Simple cookie-aware HTTP client using cURL (never prints passwords or tokens).
 * @return array{status: int, headers: array<string, string>, set_cookies: string[], body: string, json: ?array<mixed>}
 */
class HttpSession
{
    /** @var array<string, string> */
    public array $cookies = [];
    public string $csrf = '';

    /** @return array{status: int, headers: array<string, string>, set_cookies: string[], body: string, json: ?array<mixed>} */
    public function request(string $method, string $url, mixed $body = null, array $headers = [], bool $sendCsrf = false): array
    {
        $ch = curl_init($url);
        $hdrList = [];
        foreach ($headers as $k => $v) {
            $hdrList[] = "{$k}: {$v}";
        }
        if ($sendCsrf && $this->csrf !== '') {
            $hdrList[] = 'X-CSRF-Token: ' . $this->csrf;
        }
        if (!empty($this->cookies)) {
            $pairs = [];
            foreach ($this->cookies as $ck => $cv) {
                $pairs[] = "{$ck}={$cv}";
            }
            $hdrList[] = 'Cookie: ' . implode('; ', $pairs);
        }

        $respHeaders = [];
        $setCookies = [];
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_HTTPHEADER => $hdrList,
            CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$respHeaders, &$setCookies): int {
                if (str_contains($line, ':')) {
                    [$k, $v] = explode(':', $line, 2);
                    $lk = strtolower(trim($k));
                    $tv = trim($v);
                    if ($lk === 'set-cookie') {
                        $setCookies[] = $tv;
                    } else {
                        $respHeaders[$lk] = $tv;
                    }
                }
                return strlen($line);
            },
        ]);

        if ($body !== null) {
            if (is_array($body)) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
            } else {
                curl_setopt($ch, CURLOPT_POSTFIELDS, (string) $body);
            }
        }

        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        foreach ($setCookies as $sc) {
            $parts = explode(';', $sc);
            $kv = explode('=', trim($parts[0]), 2);
            if (count($kv) === 2) {
                if (stripos($sc, 'max-age=0') !== false || $kv[1] === '' || stripos($sc, '1970') !== false) {
                    unset($this->cookies[$kv[0]]);
                } else {
                    $this->cookies[$kv[0]] = $kv[1];
                }
            }
        }

        $bodyStr = is_string($raw) ? $raw : '';
        $decoded = json_decode($bodyStr, true);
        return [
            'status' => $status,
            'headers' => $respHeaders,
            'set_cookies' => $setCookies,
            'body' => $bodyStr,
            'json' => is_array($decoded) ? $decoded : null,
        ];
    }

    /** @return array{status: int, headers: array<string, string>, set_cookies: string[], body: string, json: ?array<mixed>} */
    public function json(string $method, string $url, ?array $payload = null, bool $sendCsrf = true): array
    {
        $headers = ['Content-Type' => 'application/json'];
        $body = $payload !== null ? json_encode($payload) : null;
        return $this->request($method, $url, $body, $headers, $sendCsrf);
    }
}

/** @return array<string, array{count: int, checksum: string}> */
function dbSnapshot(PDO $db): array
{
    $snap = [];
    foreach (BackupService::ALLOWED_TABLES as $tbl) {
        if (!SchemaInspector::hasTable($db, $tbl)) {
            continue;
        }
        $rows = $db->query("SELECT * FROM `{$tbl}`")->fetchAll(PDO::FETCH_ASSOC);
        usort($rows, static fn (array $a, array $b): int => strcmp(json_encode($a), json_encode($b)));
        $snap[$tbl] = [
            'count' => count($rows),
            'checksum' => hash('sha256', (string) json_encode($rows, JSON_UNESCAPED_UNICODE)),
        ];
    }
    return $snap;
}

echo "=== 0. SEED CLEAN DISPOSABLE sayloherbs_test FIXTURES ===\n";
$settings = new SettingsService($db, $config);
foreach (BackupService::ALLOWED_TABLES as $tbl) {
    if (!SchemaInspector::hasTable($db, $tbl)) {
        continue;
    }
    $db->exec("DELETE FROM `{$tbl}`");
}
// Seed legacy plaintext password directly in sayloherbs_test to test in-place migration
$settings->set('admin_password', $legacyPass);
$settings->set('backup_email', 'test-backup@example.invalid');
$settings->set('brand_name', 'Saylo Test Brand');
$settings->set('wa_number', '919000000001');
check('Connected DB verified as sayloherbs_test', $actualDb === 'sayloherbs_test');
check('Seeded password initially plaintext in test DB', password_get_info((string) $settings->get('admin_password'))['algo'] === null);

echo "\n=== 1. AUTHENTICATION, MIGRATION, SESSION & COOKIE SECURITY ===\n";
$client = new HttpSession();
$preCheck = $client->json('GET', "{$baseUrl}/saylo_api.php?action=admin_check", null, false);
$preSessId = $client->cookies['SAYLOSESSID'] ?? '';
check('Unauth admin_check returns 200 logged_in=false', $preCheck['status'] === 200 && ($preCheck['json']['data']['logged_in'] ?? true) === false);

$badLogin = $client->json('POST', "{$baseUrl}/saylo_api.php?action=admin_login", ['password' => 'definitely-wrong-pw'], false);
check('Wrong password rejected with 401', $badLogin['status'] === 401);
check('Wrong password does not echo input', !str_contains($badLogin['body'], 'definitely-wrong-pw'));

$okLogin = $client->json('POST', "{$baseUrl}/saylo_api.php?action=admin_login", ['password' => $legacyPass], false);
check('Legacy plaintext password login succeeds (200)', $okLogin['status'] === 200 && ($okLogin['json']['data']['logged_in'] ?? false) === true);
$client->csrf = (string) ($okLogin['json']['data']['csrf_token'] ?? '');
check('CSRF token returned on login (>= 32 hex chars)', strlen($client->csrf) >= 32);

$postSessId = $client->cookies['SAYLOSESSID'] ?? '';
check('Session ID regenerated on login', $postSessId !== '' && $postSessId !== $preSessId);

$cookieHeader = implode('; ', $okLogin['set_cookies']);
check('Session cookie sets HttpOnly', stripos($cookieHeader, 'HttpOnly') !== false);
check('Session cookie sets SameSite=Lax', stripos($cookieHeader, 'SameSite=Lax') !== false);
check('Session cookie sets Path=/', stripos($cookieHeader, 'Path=/') !== false);

$migratedStored = (string) $settings->get('admin_password');
check('Legacy plaintext password upgraded in-place to password_hash()', password_get_info($migratedStored)['algo'] !== null);
check('Migrated hash verifies original password', password_verify($legacyPass, $migratedStored));

$authCheck = $client->json('GET', "{$baseUrl}/saylo_api.php?action=admin_check", null, false);
check('Session persists across subsequent request', $authCheck['status'] === 200 && ($authCheck['json']['data']['logged_in'] ?? false) === true);

echo "\n=== 2. CSRF ENFORCEMENT ===\n";
$noCsrf = $client->json('POST', "{$baseUrl}/saylo_api.php?action=save_product", ['name' => 'NoCSRF'], false);
check('Missing CSRF token rejected with 403', $noCsrf['status'] === 403);

$savedCsrf = $client->csrf;
$client->csrf = 'invalid-token-0000';
$badCsrf = $client->json('POST', "{$baseUrl}/saylo_api.php?action=save_product", ['name' => 'BadCSRF'], true);
check('Invalid CSRF token rejected with 403', $badCsrf['status'] === 403);
$client->csrf = $savedCsrf;

echo "\n=== 3. AUTHENTICATED ADMIN CRUD ===\n";
// Product create, edit, unicode, duplicate ID update, invalid empty name, delete
$badProd = $client->json('POST', "{$baseUrl}/saylo_api.php?action=save_product", ['name' => '']);
check('Product empty name rejected (400)', $badProd['status'] === 400);

$createProd = $client->json('POST', "{$baseUrl}/saylo_api.php?action=save_product", [
    'id' => 'test-str-01',
    'name' => 'Test आयुर्वेद Oil 🌿',
    'cat' => 'Hair Care',
    'price' => 299,
    'mrp' => 399,
    'desc' => 'Synthetic fixture',
    'mainImg' => 'javascript:alert(1)',
    'status' => 'active',
]);
check('Product created with string ID and Unicode', $createProd['status'] === 200 && ($createProd['json']['data']['id'] ?? '') === 'test-str-01');

$getProds = $client->json('GET', "{$baseUrl}/saylo_api.php?action=get_products", null, false);
$foundProd = null;
foreach ($getProds['json']['data'] ?? [] as $p) {
    if ($p['id'] === 'test-str-01') { $foundProd = $p; }
}
check('Product persisted and javascript: mainImg stripped', $foundProd !== null && $foundProd['main_img'] === '' && str_contains($foundProd['name'], 'आयुर्वेद'));

$client->json('POST', "{$baseUrl}/saylo_api.php?action=save_product", [
    'id' => 'test-str-01', 'name' => 'Test आयुर्वेद Oil Updated 🌿', 'cat' => 'Hair Care', 'price' => 249, 'mrp' => 399, 'status' => 'active',
]);
$pd = $client->json('GET', "{$baseUrl}/saylo_api.php?action=public_data", null, false);
check('public_data reflects updated product and omits secrets', $pd['status'] === 200 && !str_contains($pd['body'], $legacyPass) && !str_contains($pd['body'], 'test-backup@example.invalid'));

// save_products_file sanitization
$spf = $client->json('POST', "{$baseUrl}/saylo_api.php?action=save_products_file", [
    'products' => [['id' => 'x1', 'name' => 'Safe', 'mainImg' => 'javascript:alert(1)', 'banners' => [['img' => 'data:text/html,hi', 'txt' => 'ok']]]],
]);
$gpf = $client->json('GET', "{$baseUrl}/saylo_api.php?action=get_products_file", null, false);
check('save_products_file strips unsafe URLs', $spf['status'] === 200 && ($gpf['json']['data'][0]['mainImg'] ?? 'bad') === '' && ($gpf['json']['data'][0]['banners'][0]['img'] ?? 'bad') === '');

// Hero banners & logo
$hbSave = $client->json('POST', "{$baseUrl}/saylo_api.php?action=save_hero_banners", [
    'hero_banners' => ['h1pill' => 'Test Pill', 'h1title' => 'Line 1|Line 2', 'h1img' => '/images/test_banner.png'],
]);
check('Hero banners saved via session+CSRF', $hbSave['status'] === 200);
$logoBad = $client->json('POST', "{$baseUrl}/saylo_api.php?action=save_logo", ['logo_url' => 'javascript:alert(1)']);
check('Logo rejects javascript: URL (400)', $logoBad['status'] === 400);
$logoOk = $client->json('POST', "{$baseUrl}/saylo_api.php?action=save_logo", ['logo_url' => '/images/logo_test.png']);
check('Logo saves valid /images/ URL', $logoOk['status'] === 200);

// Settings sync (WA + social duplicate keys) & validation
$badSet = $client->json('POST', "{$baseUrl}/saylo_api.php?action=save_settings", ['wa' => '12345']);
check('Settings rejects short WA number (400)', $badSet['status'] === 400);
$badUrl = $client->json('POST', "{$baseUrl}/saylo_api.php?action=save_settings", ['ig' => 'not-a-url']);
check('Settings rejects invalid social URL (400)', $badUrl['status'] === 400);
$okSet = $client->json('POST', "{$baseUrl}/saylo_api.php?action=save_settings", [
    'wa' => '919111122223', 'yt' => 'https://youtube.com/@test', 'ig' => 'https://instagram.com/test', 'brand' => 'Saylo Test Updated',
]);
check('Settings updates canonical + duplicate keys', $okSet['status'] === 200 && $settings->get('whatsapp') === '919111122223' && $settings->get('social_ig') === 'https://instagram.com/test');
check('Settings password minimum length enforced', $client->json('POST', "{$baseUrl}/saylo_api.php?action=save_settings", ['new_password' => 'short'])['status'] === 400);

// Announcement
check('Announcement saved', $client->json('POST', "{$baseUrl}/saylo_api.php?action=save_announcement", ['text' => 'Test Offer', 'color' => '#1B4332', 'enabled' => true])['status'] === 200);

// Orders (public POST -> server price calc -> admin search -> delete)
$badOrd = $client->json('POST', "{$baseUrl}/saylo_api.php?action=save_order", [
    'name' => 'Test Buyer', 'phone' => '9876543210', 'product' => 'Nonexistent Oil', 'qty' => '2 Pieces', 'city' => 'Pune', 'address' => '12 MG Road',
], false);
check('Public order rejects nonexistent product (400)', $badOrd['status'] === 400);

$ord = $client->json('POST', "{$baseUrl}/saylo_api.php?action=save_order", [
    'name' => 'Test Buyer', 'phone' => '9876543210', 'product_id' => 'test-str-01', 'qty' => 2, 'price' => 0.01, 'total' => 0.01, 'city' => 'Pune', 'address' => '12 MG Road', 'note' => 'Leave at gate',
], false);
$ordId = (int) ($ord['json']['data']['id'] ?? 0);
check('Public order saved against real schema with server price calc (201)', $ord['status'] === 201 && $ordId > 0 && (float) ($ord['json']['data']['total'] ?? 0) === 498.0);
$getOrd = $client->json('GET', "{$baseUrl}/saylo_api.php?action=get_orders&search=9876543210", null, false);
check('Admin order search finds inserted order', $getOrd['status'] === 200 && count($getOrd['json']['data'] ?? []) === 1);

// Enquiries
$enq = $client->json('POST', "{$baseUrl}/saylo_api.php?action=save_enquiry", [
    'name' => 'Test Partner', 'phone' => '9988776655', 'city' => 'Mumbai', 'type' => 'Distributorship', 'msg' => 'Interested',
], false);
$enqId = (int) ($enq['json']['data']['id'] ?? 0);
check('Public enquiry saved (201)', $enq['status'] === 201 && $enqId > 0);
check('Enquiry status update works', $client->json('POST', "{$baseUrl}/saylo_api.php?action=update_enquiry_status", ['id' => $enqId, 'status' => 'contacted'])['status'] === 200);
check('Enquiry rejects invalid status (400)', $client->json('POST', "{$baseUrl}/saylo_api.php?action=update_enquiry_status", ['id' => $enqId, 'status' => 'bogus'])['status'] === 400);

// Reviews
$rev = $client->json('POST', "{$baseUrl}/saylo_api.php?action=save_review", ['name' => 'Test Reviewer', 'stars' => 5, 'text' => 'Great test product', 'status' => 'pending']);
$revId = (int) ($rev['json']['data']['id'] ?? 0);
check('Admin review created (pending)', $rev['status'] === 200 && $revId > 0);
check('Admin review moderated to approved', $client->json('POST', "{$baseUrl}/saylo_api.php?action=save_review", ['id' => $revId, 'name' => 'Test Reviewer', 'stars' => 5, 'text' => 'Great test product', 'status' => 'approved'])['status'] === 200);

// Testimonials
$ti = $client->json('POST', "{$baseUrl}/saylo_api.php?action=save_testimonial", ['name' => 'Test Customer', 'loc' => 'Nagpur', 'ytid' => 'https://youtu.be/UKnUNUyoPxA', 'text' => 'Works well', 'stars' => 5, 'status' => 'active']);
$tiId = (int) ($ti['json']['data']['id'] ?? 0);
check('Admin testimonial created', $ti['status'] === 200 && $tiId > 0);

// Dashboard stats
$ds = $client->json('GET', "{$baseUrl}/saylo_api.php?action=dashboard_stats", null, false);
check('Dashboard stats reflect synthetic fixtures', $ds['status'] === 200 && (int) $ds['json']['data']['orders'] === 1 && (int) $ds['json']['data']['products'] === 1 && (int) $ds['json']['data']['enquiries'] === 1 && (int) $ds['json']['data']['reviews'] === 1);

echo "\n=== 4. AUTHENTICATED STANDALONE PHP ENDPOINTS ===\n";
foreach (['check_banners.php', 'banner_manager.php', 'settings_manager.php', 'video_manager.php'] as $pg) {
    $r = $client->request('GET', "{$baseUrl}/{$pg}");
    check("Authenticated GET /{$pg} returns 200", $r['status'] === 200, "got {$r['status']}");
}
$vidBadCsrf = $client->request('POST', "{$baseUrl}/video_manager.php", ['yt_url' => 'https://youtu.be/UKnUNUyoPxA', '_csrf' => 'bad']);
check('video_manager.php rejects bad CSRF token', str_contains($vidBadCsrf['body'], 'Invalid security token'));
$vidPage = $client->request('GET', "{$baseUrl}/video_manager.php");
if (preg_match('/name="_csrf"\s+value="([a-f0-9]+)"/', $vidPage['body'], $cm)) {
    $xssTitle = '<script>alert(1)</script>TestVid';
    $addVid = $client->request('POST', "{$baseUrl}/video_manager.php", ['yt_url' => 'https://youtu.be/UKnUNUyoPxA', 'name' => $xssTitle, 'desc' => 'Safe desc', '_csrf' => $cm[1]]);
    $vidAfter = $client->request('GET', "{$baseUrl}/video_manager.php");
    check('video_manager.php accepts valid CSRF & escapes XSS title', $addVid['status'] === 302 && !str_contains($vidAfter['body'], '<script>alert(1)</script>') && str_contains($vidAfter['body'], '&lt;script&gt;alert(1)&lt;/script&gt;'));
} else {
    check('video_manager.php renders CSRF hidden field', false);
}
$setPage = $client->request('GET', "{$baseUrl}/settings_manager.php");
if (preg_match('/name="_csrf"\s+value="([a-f0-9]+)"/', $setPage['body'], $sm)) {
    $badWaSet = $client->request('POST', "{$baseUrl}/settings_manager.php", ['wa_number' => '123', '_csrf' => $sm[1]]);
    check('settings_manager.php rejects short WA number', str_contains($badWaSet['body'], 'at least 10 digits'));
} else {
    check('settings_manager.php renders CSRF hidden field', false);
}

echo "\n=== 5. UPLOAD SECURITY (ISOLATED TEST UPLOADS DIR) ===\n";
$tmpDir = sys_get_temp_dir() . '/saylo_up_test_' . bin2hex(random_bytes(4));
mkdir($tmpDir, 0700, true);
// Real 1x1 PNG
$validPng = $tmpDir . '/valid.png';
file_put_contents($validPng, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));
// Fake PHP disguised as .jpg and double extension
$fakePhp = $tmpDir . '/shell.php.jpg';
file_put_contents($fakePhp, '<?php echo "pwn"; ?>');
// Corrupted PNG
$corruptPng = $tmpDir . '/corrupt.png';
file_put_contents($corruptPng, "\x89PNG\r\n\x1a\nCORRUPT_DATA");
// Oversized (>5 MB)
$bigFile = $tmpDir . '/big.png';
file_put_contents($bigFile, str_repeat('A', 5 * 1024 * 1024 + 10));

$unauthUp = (new HttpSession())->request('POST', "{$baseUrl}/saylo_api.php?action=upload_image", ['image' => new CURLFile($validPng, 'image/png', 'valid.png')]);
check('Unauthenticated upload rejected (401)', $unauthUp['status'] === 401);

$noCsrfUp = $client->request('POST', "{$baseUrl}/saylo_api.php?action=upload_image", ['image' => new CURLFile($validPng, 'image/png', 'valid.png')], [], false);
check('Upload without CSRF rejected (403)', $noCsrfUp['status'] === 403);

$badTxt = $tmpDir . '/notes.txt';
file_put_contents($badTxt, 'plain text');
$validGif = $tmpDir . '/valid.gif';
file_put_contents($validGif, base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7'));

$okUp = $client->request('POST', "{$baseUrl}/saylo_api.php?action=upload_image", ['image' => new CURLFile($validPng, 'image/png', '../../evil.png')], [], true);
$upFile = (string) ($okUp['json']['data']['filename'] ?? '');
check('Valid PNG accepted with sanitized random filename', $okUp['status'] === 201 && preg_match('/^img_\d+_[a-f0-9]{16}\.png$/', $upFile) === 1);
check('Uploaded PNG stored in isolated test dir, not public/images', is_file(rtrim((string) $config['uploads_dir'], '/\\') . DIRECTORY_SEPARATOR . $upFile) && !is_file(dirname(__DIR__) . '/public/images/' . $upFile));

$okGif = $client->request('POST', "{$baseUrl}/saylo_api.php?action=upload_image", ['image' => new CURLFile($validGif, 'image/gif', 'tiny.gif')], [], true);
check('Valid GIF accepted', $okGif['status'] === 201);

$badTxtRes = $client->request('POST', "{$baseUrl}/saylo_api.php?action=upload_image", ['image' => new CURLFile($badTxt, 'text/plain', 'notes.txt')], [], true);
check('Invalid .txt extension/MIME rejected (400)', $badTxtRes['status'] === 400);

$badPhp = $client->request('POST', "{$baseUrl}/saylo_api.php?action=upload_image", ['image' => new CURLFile($fakePhp, 'image/jpeg', 'shell.php.jpg')], [], true);
check('Fake PHP double-extension upload rejected (400)', $badPhp['status'] === 400);

$badCorrupt = $client->request('POST', "{$baseUrl}/saylo_api.php?action=upload_image", ['image' => new CURLFile($corruptPng, 'image/png', 'corrupt.png')], [], true);
check('Corrupted image upload rejected (400)', $badCorrupt['status'] === 400);

$badBig = $client->request('POST', "{$baseUrl}/saylo_api.php?action=upload_image", ['image' => new CURLFile($bigFile, 'image/png', 'big.png')], [], true);
check('Oversized (>5 MB) upload rejected (400)', $badBig['status'] === 400);

array_map('unlink', glob($tmpDir . '/*') ?: []);
@rmdir($tmpDir);

echo "\n=== 6. BACKUP & RESTORE INTEGRITY (ISOLATED DB + DIR) ===\n";
$snapBefore = dbSnapshot($db);
$bkCreate = $client->json('POST', "{$baseUrl}/saylo_api.php?action=backup_create", []);
$bkFile = (string) ($bkCreate['json']['data']['filename'] ?? '');
$bkData = $bkCreate['json']['data']['data'] ?? null;
$bkDataJson = (string) json_encode($bkData, JSON_UNESCAPED_UNICODE);
$bkDiskPath = rtrim((string) $config['backups_dir'], '/\\') . DIRECTORY_SEPARATOR . $bkFile;
$bkDiskRaw = is_file($bkDiskPath) ? (string) file_get_contents($bkDiskPath) : '';
check('Backup created (201) with email_sent=false', $bkCreate['status'] === 201 && ($bkCreate['json']['data']['email_sent'] ?? true) === false);
check('Backup response, data & disk file omit admin_password & backup_email', $bkDiskRaw !== '' && !str_contains($bkCreate['body'], 'admin_password') && !str_contains($bkCreate['body'], 'backup_email') && !str_contains($bkDataJson, 'admin_password') && !str_contains($bkDataJson, 'backup_email') && !str_contains($bkDiskRaw, 'admin_password') && !str_contains($bkDiskRaw, 'backup_email') && !str_contains($bkDiskRaw, $legacyPass) && !str_contains($bkDiskRaw, 'test-backup@example.invalid'));

$bkList = $client->json('GET', "{$baseUrl}/saylo_api.php?action=backup_list", null, false);
check('Backup list shows created backup', $bkList['status'] === 200 && count($bkList['json']['data'] ?? []) >= 1);

$bkTrav = $client->json('GET', "{$baseUrl}/saylo_api.php?action=backup_download&file=../../config/saylo_config.php", null, false);
check('Backup download blocks path traversal (400)', $bkTrav['status'] === 400);

$bkDown = $client->json('GET', "{$baseUrl}/saylo_api.php?action=backup_download&file=" . urlencode($bkFile), null, false);
check('Backup download succeeds & omits secrets', $bkDown['status'] === 200 && !str_contains($bkDown['body'], 'admin_password'));

$dryRun = $client->json('POST', "{$baseUrl}/saylo_api.php?action=backup_restore", ['data' => $bkData, 'dry_run' => true]);
check('Restore dry_run succeeds', $dryRun['status'] === 200 && ($dryRun['json']['data']['dry_run'] ?? false) === true);

// Inject fake admin_password into backup payload & confirm it cannot overwrite credentials
$crafted = $bkData;
$crafted['tables']['saylo_settings'][] = ['key' => 'admin_password', 'value' => 'hijacked-password'];
$db->exec("DELETE FROM saylo_orders");
$restoreOk = $client->json('POST', "{$baseUrl}/saylo_api.php?action=backup_restore", ['data' => $crafted, 'dry_run' => false]);
$snapAfter = dbSnapshot($db);
check('Full restore succeeds', $restoreOk['status'] === 200);
check('Post-restore checksums & row counts match 100%', $snapBefore === $snapAfter, json_encode(['before' => $snapBefore, 'after' => $snapAfter]));
check('Crafted admin_password in backup ignored; real hash preserved', password_verify($legacyPass, (string) $settings->get('admin_password')));
check('Backup email preserved across restore', $settings->get('backup_email') === 'test-backup@example.invalid');

// Deliberately induce mid-restore failure (duplicate primary key in saylo_products) and verify rollback
$badRestorePayload = $bkData;
$badRestorePayload['tables']['saylo_products'][] = $badRestorePayload['tables']['saylo_products'][0]; // duplicate PK -> PDOException
$badRestore = $client->json('POST', "{$baseUrl}/saylo_api.php?action=backup_restore", ['data' => $badRestorePayload, 'dry_run' => false]);
$snapAfterRollback = dbSnapshot($db);
check('Induced mid-restore failure returns error (400)', $badRestore['status'] === 400);
check('Transaction rolled back cleanly; checksums unchanged', $snapBefore === $snapAfterRollback);

// Reject empty tables payload
check('Empty tables backup rejected (400)', $client->json('POST', "{$baseUrl}/saylo_api.php?action=backup_restore", ['data' => ['tables' => []]])['status'] === 400);

// Test backup retention & empty table preservation check
$db->exec("DELETE FROM saylo_orders");
$emptyOrdSnap = dbSnapshot($db);
$bkEmptyOrd = $client->json('POST', "{$baseUrl}/saylo_api.php?action=backup_create", []);
$restoreEmpty = $client->json('POST', "{$baseUrl}/saylo_api.php?action=backup_restore", ['data' => $bkEmptyOrd['json']['data']['data'], 'dry_run' => false]);
check('Restore handles empty tables cleanly', $restoreEmpty['status'] === 200 && dbSnapshot($db) === $emptyOrdSnap);

echo "\n=== 7. PASSWORD CHANGE, DELETE & LOGOUT ===\n";
$newTempPass = 'TempTest#' . bin2hex(random_bytes(4));
$pwChg = $client->json('POST', "{$baseUrl}/saylo_api.php?action=save_settings", ['new_password' => $newTempPass]);
check('Password change succeeds via save_settings', $pwChg['status'] === 200);
check('Changed password stored as password_hash()', password_get_info((string) $settings->get('admin_password'))['algo'] !== null);

check('Delete product works', $client->json('POST', "{$baseUrl}/saylo_api.php?action=delete_product", ['id' => 'test-str-01'])['status'] === 200);
check('Delete order works', $client->json('POST', "{$baseUrl}/saylo_api.php?action=delete_order", ['id' => $ordId])['status'] === 200);
check('Delete review works', $client->json('POST', "{$baseUrl}/saylo_api.php?action=delete_review", ['id' => $revId])['status'] === 200);
check('Delete testimonial works', $client->json('POST', "{$baseUrl}/saylo_api.php?action=delete_testimonial", ['id' => $tiId])['status'] === 200);
check('Clear enquiries works', $client->json('POST', "{$baseUrl}/saylo_api.php?action=clear_enquiries", [])['status'] === 200);

$logoutBad = $client->json('POST', "{$baseUrl}/saylo_api.php?action=admin_logout", [], false);
check('Logout without CSRF rejected (403)', $logoutBad['status'] === 403);
$logoutOk = $client->json('POST', "{$baseUrl}/saylo_api.php?action=admin_logout", [], true);
check('Logout with CSRF succeeds (200)', $logoutOk['status'] === 200 && ($logoutOk['json']['data']['logged_in'] ?? true) === false);

$postLogout = $client->json('GET', "{$baseUrl}/saylo_api.php?action=get_products", null, false);
check('Protected endpoint rejected after logout (401)', $postLogout['status'] === 401);

// Login with newly changed password & verify old password rejected
$reloginClient = new HttpSession();
check('Old password rejected after change (401)', $reloginClient->json('POST', "{$baseUrl}/saylo_api.php?action=admin_login", ['password' => $legacyPass], false)['status'] === 401);
$newLogin = $reloginClient->json('POST', "{$baseUrl}/saylo_api.php?action=admin_login", ['password' => $newTempPass], false);
check('New password accepted via password_verify (200)', $newLogin['status'] === 200 && ($newLogin['json']['data']['logged_in'] ?? false) === true);

// Test Auth session idle timeout directly in isolated session dir
$timeoutDir = sys_get_temp_dir() . '/saylo_timeout_test_' . bin2hex(random_bytes(4));
mkdir($timeoutDir, 0700, true);
$timeoutCode = <<<'PHP'
<?php
$cfg = require 'config/app.php';
$cfg['session_save_path'] = $argv[1];
$cfg['session_idle_timeout'] = 1;
$auth = new App\Middleware\Auth($cfg);
$auth->login();
$_SESSION['saylo_last_activity'] = time() - 5;
echo ($auth->isAuthenticated() === false) ? 'EXPIRED_OK' : 'STILL_ACTIVE_BAD';
PHP;
$timeoutScript = $timeoutDir . '/check_timeout.php';
file_put_contents($timeoutScript, $timeoutCode);
$timeoutOut = trim((string) shell_exec('php ' . escapeshellarg($timeoutScript) . ' ' . escapeshellarg($timeoutDir)));
check('Session idle timeout invalidates expired session', $timeoutOut === 'EXPIRED_OK', "got {$timeoutOut}");
array_map('unlink', glob($timeoutDir . '/*') ?: []);
@rmdir($timeoutDir);

echo "\n=== 8. RATE LIMITING & SESSION LOG SECRET CHECK ===\n";
$rlClient = new HttpSession();
$hit429 = false;
for ($i = 0; $i < 6; $i++) {
    $r = $rlClient->json('POST', "{$baseUrl}/saylo_api.php?action=admin_login", ['password' => 'rl-wrong-' . $i], false);
    if ($r['status'] === 429) { $hit429 = true; break; }
}
check('Login rate limiting returns HTTP 429 after repeated failures', $hit429);

$logFile = rtrim((string) $config['logs_dir'], '/\\') . DIRECTORY_SEPARATOR . 'app.log';
$logContents = is_file($logFile) ? (string) file_get_contents($logFile) : '';
check('App log contains zero plaintext passwords', !str_contains($logContents, $legacyPass) && !str_contains($logContents, $newTempPass));

echo "\n=== SUMMARY: {$passed} passed, {$failed} failed ===\n";
exit($failed > 0 ? 1 : 0);
