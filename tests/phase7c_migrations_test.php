<?php
declare(strict_types=1);

/**
 * Phase 7C Isolated Test Suite — Banner Data-Loss Fix, Migration 004,
 * and Migration 003 (saylo_reviews.product_id VARCHAR(50)).
 *
 * FAIL-CLOSED: refuses to execute unless connected DB === sayloherbs_test.
 * Requires an isolated server on http://127.0.0.1:8001 with SAYLO_ENV_FILE=.env.test.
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
use App\Services\BackupService;
use App\Services\ProductBannerService;

if ((Env::get('DB_NAME') ?? '') !== 'sayloherbs_test') {
    fwrite(STDERR, "BLOCKED: DB_NAME must be sayloherbs_test\n");
    exit(2);
}

$db = saylo_db();
if ((string) $db->query('SELECT DATABASE()')->fetchColumn() !== 'sayloherbs_test') {
    fwrite(STDERR, "BLOCKED: Connected database must be sayloherbs_test\n");
    exit(2);
}

$baseUrl = rtrim(getenv('SAYLO_TEST_BASE_URL') ?: 'http://127.0.0.1:8001', '/');
$testPass = 'P7c!' . bin2hex(random_bytes(8));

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

class MiniHttp
{
    public string $cookie = '';
    public string $csrf = '';
    public function json(string $method, string $url, ?array $body = null, bool $useCsrf = true): array
    {
        $ch = curl_init($url);
        $headers = ['Accept: application/json'];
        if ($body !== null) {
            if ($useCsrf && $this->csrf !== '') $body['csrf_token'] = $this->csrf;
            $headers[] = 'Content-Type: application/json';
            if ($useCsrf && $this->csrf !== '') $headers[] = 'X-CSRF-Token: ' . $this->csrf;
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
        }
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => 10,
        ]);
        if ($this->cookie !== '') curl_setopt($ch, CURLOPT_COOKIE, $this->cookie);
        $resp = (string) curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $hdrLen = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        curl_close($ch);
        $hdrs = substr($resp, 0, $hdrLen);
        $rawBody = substr($resp, $hdrLen);
        if (preg_match('/^Set-Cookie:\s*([^;\r\n]+)/im', $hdrs, $m)) {
            $this->cookie = $m[1];
        }
        return ['status' => $status, 'body' => $rawBody, 'json' => json_decode($rawBody, true)];
    }
}

function resetTestTables(PDO $db, string $passHash): void
{
    foreach (['products', 'saylo_products', 'saylo_reviews', 'saylo_settings', 'saylo_orders', 'saylo_enquiries', 'saylo_testimonials'] as $t) {
        $db->exec("DELETE FROM `{$t}`");
    }
    $st = $db->prepare('INSERT INTO saylo_settings (`key`, `value`) VALUES (?, ?)');
    $st->execute(['admin_password', $passHash]);
    $st->execute(['brand_name', 'Saylo Test']);
}

$tmpRuntime = $rootDir . '/storage/test_runtime';
@mkdir($tmpRuntime . '/data', 0750, true);
@mkdir($tmpRuntime . '/backups', 0750, true);
$productsJsonPath = (string) $config['products_json'];

// ─────────── 1. UNIT TESTS: ProductBannerService ───────────
echo "=== 1. ProductBannerService UNIT TESTS ===\n";
$norm = ProductBannerService::normalizeBanners([
    ['img' => 'https://ektaayur.com/Saylo/images/img_1779875574_7402.png', 'txt' => 'Step 1'],
    ['img' => 'javascript:alert(1)', 'txt' => 'Text only'],
], true);
ok('normalizeBanners pads to 4 slots and maps legacy host', count($norm) === 4 && $norm[0]['img'] === '/images/img_1779875574_7402.png' && $norm[1]['img'] === '' && $norm[1]['txt'] === 'Text only');
ok('hasPopulatedSlot detects text-only slot', ProductBannerService::hasPopulatedSlot([['img' => '', 'txt' => 'Keep me']]));

$badJsonRejected = false;
try { ProductBannerService::normalizeBanners('{bad json'); } catch (RuntimeException) { $badJsonRejected = true; }
ok('normalizeBanners rejects invalid JSON', $badJsonRejected);

$assocRejected = false;
try { ProductBannerService::normalizeBanners(['a' => ['img' => '', 'txt' => '']]); } catch (RuntimeException) { $assocRejected = true; }
ok('normalizeBanners rejects associative non-list', $assocRejected);

$atomicTarget = $tmpRuntime . '/data/atomic_unit.json';
ProductBannerService::atomicWriteJsonFile($atomicTarget, [['id' => 'u1', 'txt' => 'आयुर्वेद']]);
$tmpLeftovers = glob($atomicTarget . '.tmp.*') ?: [];
ok('atomicWriteJsonFile writes valid UTF-8 JSON with no leftover temp files', is_file($atomicTarget) && str_contains((string) file_get_contents($atomicTarget), 'आयुर्वेद') && count($tmpLeftovers) === 0);
@unlink($atomicTarget);
@unlink($atomicTarget . '.lock');

// ─────────── 2. MIGRATION 004 ISOLATED TESTS (tools/migrate_banners.php) ───────────
echo "\n=== 2. MIGRATION 004 CLI TESTS (sayloherbs_test) ===\n";
$passHash = password_hash($testPass, PASSWORD_DEFAULT);
resetTestTables($db, $passHash);

// Seed 2 synthetic products using real existing local images (read-only reference)
$realBannerImg = '/images/img_1779875574_7402.png';
$legacyBannerUrl = 'https://ektaayur.com/Saylo/images/img_1779875574_7402.png';
$fourSlotsLegacy = [
    ['img' => $legacyBannerUrl, 'txt' => 'How to use'],
    ['img' => '', 'txt' => 'Text only slot'],
    ['img' => '', 'txt' => ''],
    ['img' => '', 'txt' => ''],
];
$db->prepare("INSERT INTO saylo_products (id, name, cat, price, mrp, main_img, status, banners) VALUES (?, ?, 'Pain Relief', 100, 120, '/images/hero1.png', 'active', '[]')")
   ->execute(['p001', 'Alpha Balm']);
$db->prepare("INSERT INTO saylo_products (id, name, cat, price, mrp, main_img, status, banners) VALUES (?, ?, 'Hair Care', 200, 250, '/images/hero2.png', 'active', '[]')")
   ->execute(['p002', 'Beta Oil']);
$db->prepare("INSERT INTO products (id, name, price, banners_json) VALUES (?, ?, 100, ?)")
   ->execute([1, 'Alpha Balm', json_encode($fourSlotsLegacy, JSON_UNESCAPED_SLASHES)]);
$db->prepare("INSERT INTO products (id, name, price, banners_json) VALUES (?, ?, 200, ?)")
   ->execute([2, 'Beta Oil', json_encode([['img' => '', 'txt' => 'Beta note']], JSON_UNESCAPED_SLASHES)]);

file_put_contents($productsJsonPath, json_encode([
    ['id' => 'p001', 'name' => 'Alpha Balm', 'banners' => $fourSlotsLegacy],
    ['id' => 'p002', 'name' => 'Beta Oil', 'banners' => [['img' => '', 'txt' => 'Beta note']]],
], JSON_UNESCAPED_SLASHES));

$runMig = static function (string $extra) use ($rootDir, $envFile): array {
    $cmd = 'php ' . escapeshellarg($rootDir . '/tools/migrate_banners.php')
        . ' --env=' . escapeshellarg($envFile) . ' ' . $extra . ' 2>&1';
    exec($cmd, $out, $code);
    $raw = implode("\n", $out);
    return ['code' => $code, 'raw' => $raw, 'json' => json_decode($raw, true)];
};

// Fail-closed wrong target DB
$wrongDb = $runMig('--target-db=sayloherbs_local --dry-run');
ok('Migration 004 rejects mismatched --target-db (exit 2)', $wrongDb['code'] === 2);

// Dry-run succeeds with 0 mutations
$dry = $runMig('--target-db=sayloherbs_test --dry-run');
$stillEmpty = (string) $db->query("SELECT banners FROM saylo_products WHERE id='p001'")->fetchColumn();
ok('Migration 004 --dry-run passes and leaves DB untouched', $dry['code'] === 0 && ($dry['json']['summary']['products_to_update'] ?? 0) === 2 && $stillEmpty === '[]');

// Simulated JSON sync failure rolls back DB cleanly
$simFail = $runMig('--target-db=sayloherbs_test --apply --simulate-json-fail');
$afterFail = (string) $db->query("SELECT banners FROM saylo_products WHERE id='p001'")->fetchColumn();
ok('Migration 004 rolls back DB when JSON sync fails', $simFail['code'] === 1 && $afterFail === '[]');

// Conflicting legacy source rejected
$badJsonFile = $tmpRuntime . '/data/conflict.json';
file_put_contents($badJsonFile, json_encode([
    ['id' => 'p001', 'name' => 'Alpha Balm', 'banners' => [['img' => '', 'txt' => 'CONFLICT']]],
    ['id' => 'p002', 'name' => 'Beta Oil', 'banners' => [['img' => '', 'txt' => 'Beta note']]],
]));
$conflict = $runMig('--target-db=sayloherbs_test --dry-run --products-json=' . escapeshellarg($badJsonFile));
ok('Migration 004 rejects conflicting legacy sources', $conflict['code'] === 1 && str_contains($conflict['raw'], 'Conflict'));

// Corrupt JSON rejected
file_put_contents($badJsonFile, '{not valid json');
$corrupt = $runMig('--target-db=sayloherbs_test --dry-run --products-json=' . escapeshellarg($badJsonFile));
ok('Migration 004 rejects invalid JSON snapshot', $corrupt['code'] === 1);

// Missing product mapping rejected
file_put_contents($badJsonFile, json_encode([
    ['id' => 'p001', 'name' => 'Alpha Balm', 'banners' => $fourSlotsLegacy],
]));
$missingMap = $runMig('--target-db=sayloherbs_test --dry-run --products-json=' . escapeshellarg($badJsonFile));
ok('Migration 004 rejects missing product mapping', $missingMap['code'] === 1 && str_contains($missingMap['raw'], 'Missing legacy'));

// Missing image file rejected
$missImgFile = $tmpRuntime . '/data/missing_img.json';
$missSlots = [['img' => 'https://ektaayur.com/Saylo/images/does_not_exist_9999.png', 'txt' => 'x']];
$db->prepare("UPDATE products SET banners_json = ? WHERE id = 1")->execute([json_encode($missSlots)]);
file_put_contents($missImgFile, json_encode([
    ['id' => 'p001', 'name' => 'Alpha Balm', 'banners' => $missSlots],
    ['id' => 'p002', 'name' => 'Beta Oil', 'banners' => [['img' => '', 'txt' => 'Beta note']]],
]));
$missImg = $runMig('--target-db=sayloherbs_test --dry-run --products-json=' . escapeshellarg($missImgFile));
ok('Migration 004 rejects missing image files', $missImg['code'] === 1 && str_contains($missImg['raw'], 'does_not_exist_9999.png'));
// Restore consistent fixture
$db->prepare("UPDATE products SET banners_json = ? WHERE id = 1")->execute([json_encode($fourSlotsLegacy, JSON_UNESCAPED_SLASHES)]);
@unlink($badJsonFile);
@unlink($missImgFile);

// Real apply on sayloherbs_test
$apply = $runMig('--target-db=sayloherbs_test --apply');
$p1Json = json_decode((string) $db->query("SELECT banners FROM saylo_products WHERE id='p001'")->fetchColumn(), true);
$legacyUntouched = (string) $db->query("SELECT banners_json FROM products WHERE id=1")->fetchColumn();
$syncedFile = json_decode((string) file_get_contents($productsJsonPath), true);
ok('Migration 004 --apply normalizes 4-slot JSON, preserves text-only & leaves legacy untouched',
    $apply['code'] === 0
    && count($p1Json) === 4
    && $p1Json[0]['img'] === $realBannerImg
    && $p1Json[1]['txt'] === 'Text only slot'
    && str_contains($legacyUntouched, 'ektaayur.com')
    && ($syncedFile[0]['banners'][0]['img'] ?? '') === $realBannerImg
);

// Idempotency: re-run reports 0 to update, 2 already synced
$rerun = $runMig('--target-db=sayloherbs_test --apply');
ok('Migration 004 is idempotent on repeat run', $rerun['code'] === 0 && ($rerun['json']['summary']['products_to_update'] ?? -1) === 0 && ($rerun['json']['summary']['products_already_synced'] ?? 0) === 2);

// ─────────── 3. HTTP BANNER-LOSS FIX TESTS ───────────
echo "\n=== 3. ADMIN BANNER PRESERVATION HTTP TESTS ===\n";
$client = new MiniHttp();
$login = $client->json('POST', "{$baseUrl}/saylo_api.php?action=admin_login", ['password' => $testPass], false);
$client->csrf = (string) ($login['json']['data']['csrf_token'] ?? '');
ok('Logged in to isolated port 8001 test server', $login['status'] === 200 && $client->csrf !== '');

// Edit unrelated field (price) omitting banners -> MUST preserve!
$editNoBanners = $client->json('POST', "{$baseUrl}/saylo_api.php?action=save_product", [
    'id' => 'p001', 'name' => 'Alpha Balm', 'cat' => 'Pain Relief', 'price' => 150, 'mrp' => 180, 'status' => 'active',
]);
$p1After = json_decode((string) $db->query("SELECT banners FROM saylo_products WHERE id='p001'")->fetchColumn(), true);
ok('save_product omitting banners preserves existing 4-slot banners', $editNoBanners['status'] === 200 && ($editNoBanners['json']['data']['banners_preserved'] ?? false) === true && ($p1After[0]['img'] ?? '') === $realBannerImg);

// Attempt to silently clear populated banners -> MUST return 409!
$silentClear = $client->json('POST', "{$baseUrl}/saylo_api.php?action=save_product", [
    'id' => 'p001', 'name' => 'Alpha Balm', 'cat' => 'Pain Relief', 'price' => 150, 'mrp' => 180, 'status' => 'active',
    'banners' => [['img' => '', 'txt' => ''], ['img' => '', 'txt' => ''], ['img' => '', 'txt' => ''], ['img' => '', 'txt' => '']],
]);
$p1Still = json_decode((string) $db->query("SELECT banners FROM saylo_products WHERE id='p001'")->fetchColumn(), true);
ok('save_product blocks silent banner wipe with HTTP 409', $silentClear['status'] === 409 && ($p1Still[0]['img'] ?? '') === $realBannerImg);

// Invalid banners type -> HTTP 400
$badType = $client->json('POST', "{$baseUrl}/saylo_api.php?action=save_product", [
    'id' => 'p001', 'name' => 'Alpha Balm', 'cat' => 'Pain Relief', 'price' => 150, 'banners' => 'oops',
]);
ok('save_product rejects non-array banners with HTTP 400', $badType['status'] === 400);

// Pre-Migration 004 scenario: clear DB banners manually, keep JSON banners -> editing price preserves JSON banners!
$db->exec("UPDATE saylo_products SET banners = '[]' WHERE id = 'p001'");
$preMigEdit = $client->json('POST', "{$baseUrl}/saylo_api.php?action=save_product", [
    'id' => 'p001', 'name' => 'Alpha Balm', 'cat' => 'Pain Relief', 'price' => 155, 'mrp' => 180, 'status' => 'active',
]);
$p1JsonDisk = ProductBannerService::readProductsJsonById($productsJsonPath);
ok('Pre-Migration 004 edit rescues banners from legacy products_data.json', $preMigEdit['status'] === 200 && ($p1JsonDisk['p001']['banners'][0]['img'] ?? '') === $realBannerImg);

// Explicit allow_clear_banners: true clears cleanly
$explicitClear = $client->json('POST', "{$baseUrl}/saylo_api.php?action=save_product", [
    'id' => 'p002', 'name' => 'Beta Oil', 'cat' => 'Hair Care', 'price' => 200, 'status' => 'active',
    'banners' => [['img' => '', 'txt' => '']],
    'allow_clear_banners' => true,
]);
$p2After = json_decode((string) $db->query("SELECT banners FROM saylo_products WHERE id='p002'")->fetchColumn(), true);
ok('save_product allows intentional banner removal with allow_clear_banners=true', $explicitClear['status'] === 200 && !ProductBannerService::hasPopulatedSlot($p2After));

// ─────────── 4. MIGRATION 003: saylo_reviews.product_id VARCHAR(50) ───────────
echo "\n=== 4. MIGRATION 003 COMPATIBILITY TESTS (sayloherbs_test) ===\n";
// Ensure saylo_reviews.product_id starts as INT NULL for repeatable runs
$db->exec('DELETE FROM saylo_reviews');
$db->exec('ALTER TABLE `saylo_reviews` MODIFY COLUMN `product_id` INT NULL DEFAULT NULL');

// First confirm pre-migration INT column rejects string 'p001' cleanly with 409 (not silent NULL!)
$preStrRev = $client->json('POST', "{$baseUrl}/saylo_api.php?action=save_review", [
    'name' => 'PreMig', 'product_id' => 'p001', 'stars' => 5, 'text' => 'Should fail 409 before mig 003',
]);
ok('Before Migration 003, string product_id returns 409 (not silent NULL)', $preStrRev['status'] === 409);

// Apply Migration 003 on sayloherbs_test ONLY
$origCol = $db->query("SHOW COLUMNS FROM saylo_reviews LIKE 'product_id'")->fetch(PDO::FETCH_ASSOC);
$db->exec("INSERT INTO saylo_reviews (product_id, name, rating, review, status) VALUES (1, 'Legacy1', 5, 'Num 1', 'approved')");
$db->exec('ALTER TABLE `saylo_reviews` MODIFY COLUMN `product_id` VARCHAR(50) NULL DEFAULT NULL');

// Seed long valid ID
$longId = 'p1779868388036';
$db->prepare("INSERT INTO saylo_products (id, name, cat, price, mrp, status) VALUES (?, 'Long ID Prod', 'Hair Care', 99, 99, 'active')")->execute([$longId]);

$rP001 = $client->json('POST', "{$baseUrl}/saylo_api.php?action=save_review", ['name' => 'Rev p001', 'product_id' => 'p001', 'stars' => 5, 'text' => 'Good', 'status' => 'pending']);
$rLong = $client->json('POST', "{$baseUrl}/saylo_api.php?action=save_review", ['name' => 'Rev Long', 'product_id' => $longId, 'stars' => 4, 'text' => 'Nice', 'status' => 'approved']);
$rNum = $client->json('POST', "{$baseUrl}/saylo_api.php?action=save_review", ['name' => 'Rev Num', 'product_id' => '1', 'stars' => 5, 'text' => 'Legacy ref', 'status' => 'approved']);
$rNull = $client->json('POST', "{$baseUrl}/saylo_api.php?action=save_review", ['name' => 'Rev Null', 'product_id' => null, 'stars' => 5, 'text' => 'General', 'status' => 'approved']);
$rMissing = $client->json('POST', "{$baseUrl}/saylo_api.php?action=save_review", ['name' => 'Rev Bad', 'product_id' => 'nope999', 'stars' => 5, 'text' => 'Bad ref']);
$rBadChars = $client->json('POST', "{$baseUrl}/saylo_api.php?action=save_review", ['name' => 'Rev Bad', 'product_id' => 'p001;DROP', 'stars' => 5, 'text' => 'Bad chars']);
$rTooLong = $client->json('POST', "{$baseUrl}/saylo_api.php?action=save_review", ['name' => 'Rev Bad', 'product_id' => str_repeat('a', 60), 'stars' => 5, 'text' => 'Too long']);

ok('After Migration 003, p001 review saved (pending)', $rP001['status'] === 200);
ok('After Migration 003, long string ID review saved', $rLong['status'] === 200);
ok('After Migration 003, numeric legacy ID review saved', $rNum['status'] === 200);
ok('After Migration 003, NULL product_id review saved', $rNull['status'] === 200);
ok('Nonexistent product reference rejected (400)', $rMissing['status'] === 400);
ok('Malformed product_id chars rejected (400)', $rBadChars['status'] === 400);
ok('Overlength >50 product_id rejected (400)', $rTooLong['status'] === 400);

// Moderate p001 pending -> approved & verify retrieval
$rP001Id = (int) ($rP001['json']['data']['id'] ?? 0);
$modOk = $client->json('POST', "{$baseUrl}/saylo_api.php?action=save_review", ['id' => $rP001Id, 'name' => 'Rev p001', 'product_id' => 'p001', 'stars' => 5, 'text' => 'Good', 'status' => 'approved']);
$pubReviews = $client->json('GET', "{$baseUrl}/saylo_api.php?action=public_data", null, false)['json']['data']['reviews'] ?? [];
$p001Found = array_filter($pubReviews, static fn ($r) => ($r['product_id'] ?? null) === 'p001');
$longFound = array_filter($pubReviews, static fn ($r) => ($r['product_id'] ?? null) === $longId);
ok('Moderation & public_data preserve string product_ids verbatim', $modOk['status'] === 200 && count($p001Found) === 1 && count($longFound) === 1);

// Backup + restore round-trip preserving string IDs
$backupSvc = new BackupService($db, (string) $config['backups_dir'], false);
$bak = $backupSvc->createBackup();
$bakData = $backupSvc->readBackup($bak['filename']);
$backupSvc->restoreBackup($bakData, false);
$afterRestoreIds = $db->query('SELECT product_id FROM saylo_reviews ORDER BY id ASC')->fetchAll(PDO::FETCH_COLUMN);
ok('Backup & restore preserves string & numeric & NULL review product_ids', in_array('p001', $afterRestoreIds, true) && in_array($longId, $afterRestoreIds, true) && in_array('1', $afterRestoreIds, true) && in_array(null, $afterRestoreIds, true));

// Verify rollback safety checks catch non-numeric, leading zeros, and INT overflow
$c1 = (int) $db->query("SELECT COUNT(*) FROM saylo_reviews WHERE product_id IS NOT NULL AND product_id NOT REGEXP '^[0-9]+$'")->fetchColumn();
$db->exec("INSERT INTO saylo_reviews (product_id, name, rating, review, status) VALUES ('007', 'ZeroPad', 5, 'z', 'pending'), ('99999999999', 'Big', 5, 'b', 'pending')");
$c2 = (int) $db->query("SELECT COUNT(*) FROM saylo_reviews WHERE product_id IS NOT NULL AND product_id REGEXP '^0[0-9]+$'")->fetchColumn();
$c3 = (int) $db->query("SELECT COUNT(*) FROM saylo_reviews WHERE product_id IS NOT NULL AND product_id REGEXP '^[0-9]+$' AND (CHAR_LENGTH(product_id) > 10 OR CAST(product_id AS DECIMAL(30,0)) > 2147483647)")->fetchColumn();
ok('Rollback guard queries catch non-numeric, leading-zero, and INT overflow', $c1 === 2 && $c2 === 1 && $c3 === 1, "c1={$c1} c2={$c2} c3={$c3}");

// Clean & revert saylo_reviews.product_id back to INT on sayloherbs_test
$db->exec('DELETE FROM saylo_reviews');
$db->exec("ALTER TABLE `saylo_reviews` MODIFY COLUMN `product_id` {$origCol['Type']} " . ($origCol['Null'] === 'YES' ? 'NULL' : 'NOT NULL'));
resetTestTables($db, $passHash);
@unlink($productsJsonPath);

echo "\n=== PHASE 7C SUITE SUMMARY: {$pass} passed, {$fail} failed ===\n";
exit($fail === 0 ? 0 : 1);
