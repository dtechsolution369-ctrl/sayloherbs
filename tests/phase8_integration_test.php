<?php
declare(strict_types=1);

/**
 * Phase 8 Complete Website-Admin Integration & Migration 005 E2E Test Suite
 *
 * FAIL-CLOSED: refuses to run against any database other than `sayloherbs_test`.
 * Requires an isolated loopback server on http://127.0.0.1:8001 with SAYLO_ENV_FILE=.env.test.
 *
 * Tests EVERY Phase 8 business workflow BOTH before Migration 005 and after applying
 * Migration 005 on sayloherbs_test, then cleanly rolls back Migration 005 so sayloherbs_test
 * returns to the canonical 9-table schema matching sayloherbs_local.
 */

$envFile = getenv('SAYLO_ENV_FILE') ?: '';
if ($envFile === '' || !is_file($envFile)) {
    fwrite(STDERR, "BLOCKED: SAYLO_ENV_FILE must point to .env.test\n");
    exit(2);
}

$rootDir = dirname(__DIR__);
$config = require $rootDir . '/config/app.php';
require_once $rootDir . '/config/database.php';

use App\Helpers\Env;
use App\Helpers\RateLimiter;
use App\Services\BackupService;
use App\Services\SchemaInspector;
use App\Services\SettingsService;

if ((Env::get('DB_NAME') ?? '') !== 'sayloherbs_test') {
    fwrite(STDERR, "BLOCKED: DB_NAME must be sayloherbs_test\n");
    exit(2);
}
$db = saylo_db();
if ((string) $db->query('SELECT DATABASE()')->fetchColumn() !== 'sayloherbs_test') {
    fwrite(STDERR, "BLOCKED: Connected DB must be sayloherbs_test\n");
    exit(2);
}

$base = rtrim(getenv('SAYLO_TEST_BASE_URL') ?: 'http://127.0.0.1:8001', '/');
$cookieFile = $rootDir . '/storage/test_runtime/p8_cookies.txt';
@mkdir(dirname($cookieFile), 0750, true);
@unlink($cookieFile);

// Reset public rate limiter file inside isolated test logs dir
$rlFile = rtrim((string) $config['logs_dir'], '/\\') . '/public_rate_limit.json';
@unlink($rlFile);

$pass = 0;
$fail = 0;
function ok(string $label, bool $cond, string $detail = ''): void
{
    global $pass, $fail;
    if ($cond) {
        $pass++;
        echo "[PASS] {$label}\n";
    } else {
        $fail++;
        echo "[FAIL] {$label}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
    }
}

function apiReq(string $url, string $method = 'GET', ?array $body = null, string $cookie = '', string $csrf = ''): array
{
    $ch = curl_init($url);
    $headers = [];
    if ($body !== null) {
        $headers[] = 'Content-Type: application/json';
    }
    if ($csrf !== '') {
        $headers[] = 'X-CSRF-Token: ' . $csrf;
    }
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_COOKIEJAR => $cookie,
        CURLOPT_COOKIEFILE => $cookie,
    ]);
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    }
    $raw = (string) curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['code' => $code, 'raw' => $raw, 'json' => json_decode($raw, true)];
}

// Helper to roll back Migration 005 safely inside sayloherbs_test
function rollbackMig005(PDO $db): void
{
    SchemaInspector::clearCache();
    $db->exec('DROP TABLE IF EXISTS `saylo_subscribers`');
    if (SchemaInspector::hasColumn($db, 'saylo_enquiries', 'enquiry_ref')) {
        $db->exec('ALTER TABLE `saylo_enquiries`
            DROP INDEX `idx_saylo_enquiries_type_created`,
            DROP INDEX `idx_saylo_enquiries_idem`,
            DROP INDEX `idx_saylo_enquiries_ref`,
            DROP COLUMN `idempotency_key`,
            DROP COLUMN `interest`,
            DROP COLUMN `subject`,
            DROP COLUMN `email`,
            DROP COLUMN `business_name`,
            DROP COLUMN `enquiry_ref`');
    }
    if (SchemaInspector::hasColumn($db, 'saylo_orders', 'order_ref')) {
        $db->exec('ALTER TABLE `saylo_orders`
            DROP INDEX `idx_saylo_orders_status_created`,
            DROP INDEX `idx_saylo_orders_idem`,
            DROP INDEX `idx_saylo_orders_ref`,
            DROP COLUMN `idempotency_key`,
            DROP COLUMN `notes`,
            DROP COLUMN `items_json`,
            DROP COLUMN `email`,
            DROP COLUMN `order_ref`');
    }
    if (SchemaInspector::hasColumn($db, 'saylo_reviews', 'city')) {
        $db->exec('ALTER TABLE `saylo_reviews` DROP COLUMN `city`');
    }
    SchemaInspector::clearCache();
}

function cleanFixtures(PDO $db): void
{
    foreach (['saylo_reviews', 'saylo_orders', 'saylo_enquiries', 'saylo_testimonials', 'saylo_products'] as $t) {
        $db->exec("DELETE FROM `{$t}`");
    }
    if (SchemaInspector::hasTable($db, 'saylo_subscribers')) {
        $db->exec('DELETE FROM `saylo_subscribers`');
    }
    $db->exec("DELETE FROM saylo_settings WHERE `key` IN ('admin_password','about_us','wa_chat','yt_videos','announcement','wa_number')");
}

// Start from clean canonical schema matching sayloherbs_local (includes Migration 003 VARCHAR(50), pre-005)
rollbackMig005($db);
$db->exec('ALTER TABLE `saylo_reviews` MODIFY COLUMN `product_id` VARCHAR(50) NULL DEFAULT NULL');
SchemaInspector::clearCache();
cleanFixtures($db);

$settings = new SettingsService($db, $config);
$tmpPass = 'P8Int!' . bin2hex(random_bytes(8));
$settings->set('admin_password', password_hash($tmpPass, PASSWORD_DEFAULT));
$settings->set('wa_number', '919822966574');

// Seed 2 active products + 1 inactive product
$insProd = $db->prepare(
    'INSERT INTO saylo_products (id, name, cat, price, mrp, status, banners) VALUES (?, ?, ?, ?, ?, ?, ?)'
);
$emptyBanners = json_encode([['img' => '', 'txt' => ''], ['img' => '', 'txt' => ''], ['img' => '', 'txt' => ''], ['img' => '', 'txt' => '']]);
$insProd->execute(['p001', 'Saylo Hair Oil', 'Hair Care', 399.00, 499.00, 'active', $emptyBanners]);
$insProd->execute(['p002', 'Saylo Pain Balm', 'Pain Relief', 60.00, 60.00, 'active', $emptyBanners]);
$insProd->execute(['pinact', 'Discontinued Tonic', 'Immunity', 150.00, 150.00, 'inactive', $emptyBanners]);

// Login
$login = apiReq("{$base}/saylo_api.php?action=admin_login", 'POST', ['password' => $tmpPass], $cookieFile);
$csrf = (string) ($login['json']['data']['csrf_token'] ?? '');
ok('Logged in to isolated port 8001 test server', $login['code'] === 200 && $csrf !== '');

echo "\n=== 1. PRE-MIGRATION-005 HONEST FALLBACKS & CORE WORKFLOWS ===\n";
$nlPre = apiReq("{$base}/saylo_api.php?action=subscribe_newsletter", 'POST', ['email' => 'pre@example.test', 'consent' => true]);
ok('Newsletter returns honest 503 before Migration 005 (never fakes success)', $nlPre['code'] === 503);

$subPreAdmin = apiReq("{$base}/saylo_api.php?action=get_subscribers", 'GET', null, $cookieFile);
ok('Admin get_subscribers reports schema_ready=false before Migration 005', $subPreAdmin['code'] === 200 && ($subPreAdmin['json']['data']['schema_ready'] ?? true) === false);

// Public review validation + pending moderation
$rvBad = apiReq("{$base}/saylo_api.php?action=save_review_public", 'POST', ['name' => 'A', 'rating' => 6, 'review' => 'short']);
ok('Public review rejects invalid name/rating/length (400)', $rvBad['code'] === 400);

$rvBadProd = apiReq("{$base}/saylo_api.php?action=save_review_public", 'POST', ['name' => 'Riya Sen', 'rating' => 5, 'product_id' => 'pinact', 'review' => 'Trying to review inactive product here.']);
ok('Public review rejects inactive product_id (400)', $rvBadProd['code'] === 400);

$rvOk = apiReq("{$base}/saylo_api.php?action=save_review_public", 'POST', [
    'name' => 'Riya Sen', 'rating' => 5, 'product_id' => 'p001',
    'review' => 'Works very smoothly for daily hair care routine!',
    'status' => 'approved', 'verified' => true, // attempt privilege escalation
]);
$rvId = (int) ($rvOk['json']['data']['id'] ?? 0);
ok('Public review forced to pending moderation (ignores client status/verified)', $rvOk['code'] === 201 && ($rvOk['json']['data']['status'] ?? '') === 'pending' && $rvId > 0);

$rvDup = apiReq("{$base}/saylo_api.php?action=save_review_public", 'POST', [
    'name' => 'Riya Sen', 'rating' => 5, 'product_id' => 'p001',
    'review' => 'Works very smoothly for daily hair care routine!',
]);
ok('Public review duplicate guard blocks double-submit (409)', $rvDup['code'] === 409);

$pdPending = apiReq("{$base}/saylo_api.php?action=public_data");
ok('Pending review is hidden from public_data', count($pdPending['json']['data']['reviews'] ?? []) === 0 && ($pdPending['json']['data']['review_summary']['count'] ?? -1) === 0);

// Admin sees pending review with product_name
$admPending = apiReq("{$base}/saylo_api.php?action=get_reviews&status=pending", 'GET', null, $cookieFile);
ok('Admin Review Manager shows pending review with joined product_name', count($admPending['json']['data'] ?? []) === 1 && ($admPending['json']['data'][0]['product_name'] ?? '') === 'Saylo Hair Oil');

// Add general review (approved) + approve Riya's review -> verify exact summary stats & NO verified flag
apiReq("{$base}/saylo_api.php?action=save_review", 'POST', [
    'id' => $rvId, 'name' => 'Riya Sen', 'product_id' => 'p001', 'stars' => 5,
    'text' => 'Works very smoothly for daily hair care routine!', 'status' => 'approved',
], $cookieFile, $csrf);
$genRev = apiReq("{$base}/saylo_api.php?action=save_review_public", 'POST', [
    'name' => 'Karan Mehta', 'rating' => 3, 'product_id' => '',
    'review' => 'Packaging was neat and delivery communication was clear.',
]);
$genRevId = (int) ($genRev['json']['data']['id'] ?? 0);
apiReq("{$base}/saylo_api.php?action=save_review", 'POST', [
    'id' => $genRevId, 'name' => 'Karan Mehta', 'product_id' => null, 'stars' => 3,
    'text' => 'Packaging was neat and delivery communication was clear.', 'status' => 'approved',
], $cookieFile, $csrf);

$pdApproved = apiReq("{$base}/saylo_api.php?action=public_data");
$sum = $pdApproved['json']['data']['review_summary'] ?? [];
$pubRevs = $pdApproved['json']['data']['reviews'] ?? [];
ok('Approved reviews appear with exact average (4.0), count (2), distribution & zero verified field',
    ($sum['count'] ?? 0) === 2
    && (float) ($sum['average'] ?? 0) === 4.0
    && (int) ($sum['distribution'][5] ?? 0) === 1
    && (int) ($sum['distribution'][3] ?? 0) === 1
    && !array_key_exists('verified', $pubRevs[0] ?? ['verified' => true]));

// Reject review -> removed from public_data
apiReq("{$base}/saylo_api.php?action=save_review", 'POST', [
    'id' => $genRevId, 'name' => 'Karan Mehta', 'product_id' => null, 'stars' => 3,
    'text' => 'Packaging was neat and delivery communication was clear.', 'status' => 'rejected',
], $cookieFile, $csrf);
$pdRejected = apiReq("{$base}/saylo_api.php?action=public_data");
ok('Rejected review immediately disappears from public_data', ($pdRejected['json']['data']['review_summary']['count'] ?? 0) === 1);

// Content management DB sync
ok('save_about persists to DB and surfaces in public_data',
    apiReq("{$base}/saylo_api.php?action=save_about", 'POST', ['story1' => 'DB Story Line 1', 'year' => '2013'], $cookieFile, $csrf)['code'] === 200
    && (apiReq("{$base}/saylo_api.php?action=public_data")['json']['data']['about']['story1'] ?? '') === 'DB Story Line 1');
ok('save_wachat persists to DB and surfaces in public_data',
    apiReq("{$base}/saylo_api.php?action=save_wachat", 'POST', ['name' => 'Saylo Help Desk', 'q1' => 'Need help'], $cookieFile, $csrf)['code'] === 200
    && (apiReq("{$base}/saylo_api.php?action=public_data")['json']['data']['wa_chat']['name'] ?? '') === 'Saylo Help Desk');
ok('save_yt_videos persists valid IDs and filters invalid entries',
    apiReq("{$base}/saylo_api.php?action=save_yt_videos", 'POST', ['videos' => [['url' => 'https://youtu.be/UKnUNUyoPxA', 'name' => 'Valid'], ['url' => 'javascript:alert(1)', 'name' => 'Bad']]], $cookieFile, $csrf)['code'] === 200
    && count(apiReq("{$base}/saylo_api.php?action=public_data")['json']['data']['yt_videos'] ?? []) === 1);

echo "\n=== 2. APPLY & TEST MIGRATION 005 ON sayloherbs_test ===\n";
$migSql = (string) file_get_contents($rootDir . '/database/migrations/005_phase8_business_integration.sql');
// Execute non-comment SQL statements only
$lines = array_filter(explode("\n", $migSql), static fn (string $l): bool => !str_starts_with(trim($l), '--'));
$stmts = array_filter(array_map('trim', explode(';', implode("\n", $lines))));
foreach ($stmts as $sql) {
    $db->exec($sql);
}
SchemaInspector::clearCache();
ok('Migration 005 applied cleanly on sayloherbs_test (saylo_subscribers + new cols exist)',
    SchemaInspector::hasTable($db, 'saylo_subscribers')
    && SchemaInspector::hasColumn($db, 'saylo_reviews', 'city')
    && SchemaInspector::hasColumn($db, 'saylo_orders', 'order_ref')
    && SchemaInspector::hasColumn($db, 'saylo_orders', 'items_json')
    && SchemaInspector::hasColumn($db, 'saylo_enquiries', 'enquiry_ref'));

// Review with city persisted
$rvCity = apiReq("{$base}/saylo_api.php?action=save_review_public", 'POST', [
    'name' => 'Neha Kulkarni', 'city' => 'Pune, MH', 'rating' => 4, 'product_id' => 'p002',
    'review' => 'Good soothing balm for everyday muscle comfort.',
]);
ok('Review stores city after Migration 005', $rvCity['code'] === 201 && !empty($rvCity['json']['data']['city_persisted']));

// Order price tampering protection + multi-item cart merge + idempotency + normalized phone customers
$ordTamper = apiReq("{$base}/saylo_api.php?action=save_order", 'POST', [
    'name' => 'Amit Joshi', 'phone' => '+91 98765 43210', 'email' => 'amit@example.test',
    'city' => 'Pune', 'state' => 'MH', 'pincode' => '411001', 'address' => '21 FC Road', 'note' => 'Call first',
    'price' => 0.01, 'total' => 0.01, 'idempotency_key' => 'ord_test_idem_001',
    'items' => [
        ['product_id' => 'p001', 'qty' => 1, 'price' => 1],
        ['product_id' => 'p001', 'qty' => 1, 'price' => 1],
        ['product_id' => 'p002', 'qty' => 3, 'price' => 1],
    ],
]);
$ordRef = (string) ($ordTamper['json']['data']['order_ref'] ?? '');
$ordId1 = (int) ($ordTamper['json']['data']['id'] ?? 0);
// 2 * 399 + 3 * 60 = 798 + 180 = 978
ok('Order ignores client prices, merges duplicate items, computes Rs.978.00 & encodes wa_url',
    $ordTamper['code'] === 201
    && (float) ($ordTamper['json']['data']['total'] ?? 0) === 978.0
    && str_starts_with($ordRef, 'SH-')
    && str_contains((string) ($ordTamper['json']['data']['wa_url'] ?? ''), 'wa.me/919822966574')
    && str_contains((string) ($ordTamper['json']['data']['wa_url'] ?? ''), rawurlencode($ordRef)));

$ordIdem = apiReq("{$base}/saylo_api.php?action=save_order", 'POST', [
    'name' => 'Amit Joshi', 'phone' => '+91 98765 43210', 'city' => 'Pune', 'address' => '21 FC Road',
    'idempotency_key' => 'ord_test_idem_001', 'items' => [['product_id' => 'p001', 'qty' => 2]],
]);
ok('Order idempotency_key prevents duplicate order creation',
    !empty($ordIdem['json']['data']['duplicate']) && (int) ($ordIdem['json']['data']['id'] ?? 0) === $ordId1);

$ordInactive = apiReq("{$base}/saylo_api.php?action=save_order", 'POST', [
    'name' => 'Amit Joshi', 'phone' => '9876543210', 'city' => 'Pune', 'address' => '21 FC Road',
    'items' => [['product_id' => 'pinact', 'qty' => 1]],
]);
ok('Order rejects inactive product (400)', $ordInactive['code'] === 400);

$ordQtyBad = apiReq("{$base}/saylo_api.php?action=save_order", 'POST', [
    'name' => 'Amit Joshi', 'phone' => '9876543210', 'city' => 'Pune', 'address' => '21 FC Road',
    'items' => [['product_id' => 'p001', 'qty' => 1000]],
]);
ok('Order rejects unreasonable quantity >999 (400)', $ordQtyBad['code'] === 400);

// Second order same customer with different phone formatting (09876543210)
$ord2 = apiReq("{$base}/saylo_api.php?action=save_order", 'POST', [
    'name' => 'Amit Joshi', 'phone' => '09876543210', 'city' => 'Pune', 'address' => '21 FC Road',
    'idempotency_key' => 'ord_test_idem_002', 'items' => [['product_id' => 'p002', 'qty' => 2]],
]);
$ordId2 = (int) ($ord2['json']['data']['id'] ?? 0);
ok('Order status update pending -> confirmed succeeds',
    apiReq("{$base}/saylo_api.php?action=update_order_status", 'POST', ['id' => $ordId2, 'status' => 'confirmed'], $cookieFile, $csrf)['code'] === 200);

// Enquiries & Contact
$enqBiz = apiReq("{$base}/saylo_api.php?action=save_enquiry", 'POST', [
    'name' => 'Suresh Trader', 'business_name' => 'Suresh Ayurveda', 'phone' => '9123456789',
    'email' => 'suresh@example.test', 'city' => 'Nagpur', 'type' => 'Distributorship',
    'msg' => 'Looking for district distributorship details.', 'idempotency_key' => 'enq_test_001',
]);
$cntMsg = apiReq("{$base}/saylo_api.php?action=save_enquiry", 'POST', [
    'name' => 'Meera Nair', 'email' => 'meera@example.test', 'subject' => 'Product question',
    'type' => 'Contact', 'msg' => 'Is Herbal Tooth Powder available in 200g pack?', 'idempotency_key' => 'cnt_test_001',
]);
ok('Business enquiry and email-only Contact enquiry saved with distinct refs',
    $enqBiz['code'] === 201 && str_starts_with((string) ($enqBiz['json']['data']['enquiry_ref'] ?? ''), 'ENQ-')
    && $cntMsg['code'] === 201 && str_starts_with((string) ($cntMsg['json']['data']['enquiry_ref'] ?? ''), 'CNT-'));

$admCnt = apiReq("{$base}/saylo_api.php?action=get_enquiries&type=Contact", 'GET', null, $cookieFile);
ok('Admin enquiries filter isolates Contact vs Business enquiries', count($admCnt['json']['data'] ?? []) === 1);

// Customer aggregation (must merge +91 98765 43210 and 09876543210, exclude enquiries!)
$custs = apiReq("{$base}/saylo_api.php?action=get_customers", 'GET', null, $cookieFile);
$custList = $custs['json']['data'] ?? [];
ok('Customers merges normalized phone variants (1 customer), excludes enquiries & separates confirmed value',
    count($custList) === 1
    && (int) ($custList[0]['order_count'] ?? 0) === 2
    && (float) ($custList[0]['total_order_value'] ?? 0) === 1098.0
    && (float) ($custList[0]['confirmed_purchase_value'] ?? 0) === 120.0);

// Newsletter full lifecycle
ok('Newsletter rejects missing consent (400)',
    apiReq("{$base}/saylo_api.php?action=subscribe_newsletter", 'POST', ['email' => 'sub@example.test', 'consent' => false])['code'] === 400);
$sub1 = apiReq("{$base}/saylo_api.php?action=subscribe_newsletter", 'POST', ['email' => 'sub@example.test', 'consent' => true]);
$unsubTok = (string) ($sub1['json']['data']['unsubscribe_token'] ?? '');
ok('Newsletter subscribes with consent and returns 48-hex CSPRNG token (201)',
    $sub1['code'] === 201 && preg_match('/^[a-f0-9]{48}$/', $unsubTok) === 1);
$subDup = apiReq("{$base}/saylo_api.php?action=subscribe_newsletter", 'POST', ['email' => 'SUB@example.test', 'consent' => true]);
ok('Newsletter handles duplicate case-insensitively without error', $subDup['code'] === 200 && !empty($subDup['json']['data']['already_subscribed']));
ok('Newsletter rejects invalid email (400)',
    apiReq("{$base}/saylo_api.php?action=subscribe_newsletter", 'POST', ['email' => 'not-an-email', 'consent' => true])['code'] === 400);
ok('Newsletter rejects invalid unsubscribe token (400)',
    apiReq("{$base}/saylo_api.php?action=unsubscribe_newsletter", 'POST', ['token' => 'bad'])['code'] === 400);
ok('Admin get_subscribers rejects unauthenticated access (401)',
    apiReq("{$base}/saylo_api.php?action=get_subscribers", 'GET')['code'] === 401);
$unsub = apiReq("{$base}/saylo_api.php?action=unsubscribe_newsletter", 'POST', ['token' => $unsubTok]);
ok('Newsletter token unsubscribe succeeds', $unsub['code'] === 200 && ($unsub['json']['data']['status'] ?? '') === 'unsubscribed');
ok('Reusing already-unsubscribed token returns 404',
    apiReq("{$base}/saylo_api.php?action=unsubscribe_newsletter", 'POST', ['token' => $unsubTok])['code'] === 404);
$subRe = apiReq("{$base}/saylo_api.php?action=subscribe_newsletter", 'POST', ['email' => 'sub@example.test', 'consent' => true]);
$newTok = (string) ($subRe['json']['data']['unsubscribe_token'] ?? '');
ok('Unsubscribed email can resubscribe cleanly with rotated token',
    $subRe['code'] === 200 && !empty($subRe['json']['data']['reactivated']) && $newTok !== '' && $newTok !== $unsubTok);

// Concurrent duplicate submission race check via curl_multi (must never HTTP 500)
$raceKey = 'race_ord_' . bin2hex(random_bytes(6));
$racePayload = json_encode([
    'name' => 'Race Customer',
    'phone' => '9123456789',
    'address' => '10 Race Road',
    'city' => 'Pune',
    'idempotency_key' => $raceKey,
    'items' => [['product_id' => 'p001', 'qty' => 1]],
]);
$mh = curl_multi_init();
$handles = [];
for ($i = 0; $i < 2; $i++) {
    $ch = curl_init("{$base}/saylo_api.php?action=save_order");
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS => $racePayload,
        CURLOPT_TIMEOUT => 10,
    ]);
    curl_multi_add_handle($mh, $ch);
    $handles[] = $ch;
}
do {
    $mrc = curl_multi_exec($mh, $active);
    if ($active) curl_multi_select($mh, 0.2);
} while ($active && $mrc === CURLM_OK);
$raceCodes = [];
foreach ($handles as $ch) {
    $raceCodes[] = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_multi_remove_handle($mh, $ch);
    curl_close($ch);
}
curl_multi_close($mh);
$raceCntStmt = $db->prepare('SELECT COUNT(*) FROM saylo_orders WHERE idempotency_key = ?');
$raceCntStmt->execute([$raceKey]);
$raceRows = (int) $raceCntStmt->fetchColumn();
ok('Concurrent duplicate order requests never 500 and persist exactly 1 row',
    !in_array(500, $raceCodes, true) && count(array_filter($raceCodes, fn ($c) => in_array($c, [200, 201], true))) === 2 && $raceRows === 1);
$db->prepare('DELETE FROM saylo_orders WHERE idempotency_key = ?')->execute([$raceKey]);

// Same concurrent duplicate test for enquiries
$raceEnqKey = 'race_enq_' . bin2hex(random_bytes(6));
$raceEnqPayload = json_encode([
    'name' => 'Race Enq',
    'phone' => '9123456789',
    'type' => 'Contact',
    'msg' => 'Testing concurrent duplicate enquiry handling safely.',
    'idempotency_key' => $raceEnqKey,
]);
$mh2 = curl_multi_init();
$handles2 = [];
for ($i = 0; $i < 2; $i++) {
    $ch = curl_init("{$base}/saylo_api.php?action=save_enquiry");
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS => $raceEnqPayload,
        CURLOPT_TIMEOUT => 10,
    ]);
    curl_multi_add_handle($mh2, $ch);
    $handles2[] = $ch;
}
do {
    $mrc2 = curl_multi_exec($mh2, $active2);
    if ($active2) curl_multi_select($mh2, 0.2);
} while ($active2 && $mrc2 === CURLM_OK);
$raceEnqCodes = [];
foreach ($handles2 as $ch) {
    $raceEnqCodes[] = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_multi_remove_handle($mh2, $ch);
    curl_close($ch);
}
curl_multi_close($mh2);
$raceEnqCntStmt = $db->prepare('SELECT COUNT(*) FROM saylo_enquiries WHERE idempotency_key = ?');
$raceEnqCntStmt->execute([$raceEnqKey]);
$raceEnqRows = (int) $raceEnqCntStmt->fetchColumn();
ok('Concurrent duplicate enquiry requests never 500 and persist exactly 1 row',
    !in_array(500, $raceEnqCodes, true) && count(array_filter($raceEnqCodes, fn ($c) => in_array($c, [200, 201], true))) === 2 && $raceEnqRows === 1);
$db->prepare('DELETE FROM saylo_enquiries WHERE idempotency_key = ?')->execute([$raceEnqKey]);

// Dashboard stats accuracy (zero fake values!)
$ds = apiReq("{$base}/saylo_api.php?action=dashboard_stats", 'GET', null, $cookieFile)['json']['data'] ?? [];
ok('Dashboard stats match real DB totals accurately (paid_revenue=null)',
    (int) ($ds['orders'] ?? -1) === 2
    && (int) ($ds['pending_orders'] ?? -1) === 1
    && (int) ($ds['confirmed_orders'] ?? -1) === 1
    && (int) ($ds['customers'] ?? -1) === 1
    && (float) ($ds['total_order_value'] ?? -1) === 1098.0
    && (float) ($ds['confirmed_sales'] ?? -1) === 120.0
    && array_key_exists('paid_revenue', $ds) && $ds['paid_revenue'] === null
    && (int) ($ds['pending_reviews'] ?? -1) === 1
    && (int) ($ds['contact_enquiries'] ?? -1) === 1
    && (int) ($ds['business_enquiries'] ?? -1) === 1
    && (int) ($ds['newsletter_subscribers'] ?? -1) === 1);

// Public/private data leak check
$pubFinal = apiReq("{$base}/saylo_api.php?action=public_data")['raw'];
ok('public_data never exposes private phones, emails, orders, enquiries, or subscribers',
    !str_contains($pubFinal, '9876543210')
    && !str_contains($pubFinal, 'amit@example.test')
    && !str_contains($pubFinal, 'sub@example.test')
    && !str_contains($pubFinal, 'meera@example.test')
    && !str_contains($pubFinal, 'suresh@example.test')
    && !str_contains($pubFinal, 'order_ref'));

// Backup & restore compatibility WITH Migration 005 tables & columns
$backupSvc = new BackupService($db, (string) $config['backups_dir'], false);
$createdBk = $backupSvc->createBackup();
$bkSettingsKeys = array_column($createdBk['data']['tables']['saylo_settings'] ?? [], 'key');
ok('BackupService exports saylo_subscribers + Migration 005 columns cleanly & excludes credentials',
    isset($createdBk['data']['tables']['saylo_subscribers'])
    && count($createdBk['data']['tables']['saylo_subscribers']) === 1
    && !empty($createdBk['data']['tables']['saylo_orders'][0]['order_ref'])
    && !in_array('admin_password', $bkSettingsKeys, true)
    && !in_array('backup_email', $bkSettingsKeys, true));
$dryRes = $backupSvc->restoreBackup($createdBk['data'], true);
ok('BackupService dry-run validates Migration 005 payload without mutating DB',
    !empty($dryRes['dry_run']) && ($dryRes['restored']['saylo_subscribers'] ?? 0) === 1);
$db->exec('DELETE FROM saylo_subscribers');
$restoreRes = $backupSvc->restoreBackup($createdBk['data'], false);
ok('BackupService restores saylo_subscribers atomically', ($restoreRes['restored']['saylo_subscribers'] ?? 0) === 1);

// Unit test public RateLimiter directly
$rl = new RateLimiter((string) $config['logs_dir']);
$rl->clear('test_bucket', '10.0.0.99');
ok('RateLimiter allows 1-2 and blocks 3rd hit in window',
    $rl->hit('test_bucket', 2, 60, '10.0.0.99') === true
    && $rl->hit('test_bucket', 2, 60, '10.0.0.99') === true
    && $rl->hit('test_bucket', 2, 60, '10.0.0.99') === false);
$rl->clear('test_bucket', '10.0.0.99');

// Clean up backup file + logout + roll back Migration 005 so sayloherbs_test returns to canonical 9-table schema
@unlink(rtrim((string) $config['backups_dir'], '/\\') . '/' . $createdBk['filename']);
apiReq("{$base}/saylo_api.php?action=admin_logout", 'POST', [], $cookieFile, $csrf);
@unlink($cookieFile);
@unlink($rlFile);
cleanFixtures($db);
rollbackMig005($db);

ok('Migration 005 rollback restored canonical 9-table schema on sayloherbs_test',
    !SchemaInspector::hasTable($db, 'saylo_subscribers')
    && !SchemaInspector::hasColumn($db, 'saylo_reviews', 'city')
    && !SchemaInspector::hasColumn($db, 'saylo_orders', 'order_ref'));

$mig005Reapply = (string) file_get_contents(dirname(__DIR__) . '/database/migrations/005_phase8_business_integration.sql');
// Re-apply Migration 005 so sayloherbs_test matches post-Migration-005 canonical schema (and note warning 1681 is non-blocking)
foreach (explode(';', preg_replace('/--.*$/m', '', $mig005Reapply)) as $reStmt) {
    $reStmt = trim($reStmt);
    if ($reStmt !== '') {
        $db->exec($reStmt);
    }
}
SchemaInspector::clearCache();
ok('Migration 005 re-applied cleanly to match post-migration canonical schema',
    SchemaInspector::hasTable($db, 'saylo_subscribers')
    && SchemaInspector::hasColumn($db, 'saylo_reviews', 'city')
    && SchemaInspector::hasColumn($db, 'saylo_orders', 'order_ref'));

echo "\n=== PHASE 8 INTEGRATION SUMMARY: {$pass} passed, {$fail} failed ===\n";
exit($fail === 0 ? 0 : 1);
