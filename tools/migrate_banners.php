<?php
declare(strict_types=1);

/**
 * Phase 7C Task 3 — Migration 004: Consolidate Product Detail Banners
 *
 * Moves legacy 4-slot product detail banners from products.banners_json and
 * storage/data/products_data.json into saylo_products.banners (normalized
 * to local /images/ paths), then atomically syncs products_data.json.
 *
 * SAFE BY DEFAULT: Runs in --dry-run mode unless --apply is explicitly passed.
 * FAIL-CLOSED: Requires --target-db=<name> matching SELECT DATABASE().
 * Never modifies or deletes legacy `products` table rows or original images.
 *
 * Usage:
 *   php tools/migrate_banners.php --target-db=sayloherbs_local --dry-run
 *   php tools/migrate_banners.php --target-db=sayloherbs_test --apply
 */

$opts = getopt('', ['target-db:', 'env:', 'dry-run', 'apply', 'products-json:', 'simulate-json-fail', 'strict-legacy']);
$targetDb = isset($opts['target-db']) ? trim((string) $opts['target-db']) : '';
$applyMode = array_key_exists('apply', $opts);
$dryRunMode = array_key_exists('dry-run', $opts) || !$applyMode;
$simulateJsonFail = array_key_exists('simulate-json-fail', $opts);

if ($targetDb === '') {
    fwrite(STDERR, "ERROR: --target-db=<name> is required (fail-closed safety guard).\n");
    exit(2);
}
if ($applyMode && array_key_exists('dry-run', $opts)) {
    fwrite(STDERR, "ERROR: Specify either --dry-run or --apply, not both.\n");
    exit(2);
}
if ($simulateJsonFail && $targetDb !== 'sayloherbs_test') {
    fwrite(STDERR, "ERROR: --simulate-json-fail is allowed only against sayloherbs_test.\n");
    exit(2);
}

$rootDir = dirname(__DIR__);
if (!empty($opts['env'])) {
    putenv('SAYLO_ENV_FILE=' . (string) $opts['env']);
}
$config = require $rootDir . '/config/app.php';
require_once $rootDir . '/config/database.php';

use App\Helpers\Env;
use App\Services\ProductBannerService;

$configuredDb = Env::get('DB_NAME');
if ($configuredDb !== null && $configuredDb !== '' && $configuredDb !== $targetDb) {
    fwrite(STDERR, "SAFETY ABORT: Configured DB_NAME '{$configuredDb}' does not match --target-db '{$targetDb}'.\n");
    exit(2);
}

$pdo = saylo_db();
$actualDb = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
if ($actualDb !== $targetDb) {
    fwrite(STDERR, "SAFETY ABORT: Connected database '{$actualDb}' does not match --target-db '{$targetDb}'.\n");
    exit(2);
}

$productsJsonPath = isset($opts['products-json']) && $opts['products-json'] !== ''
    ? (string) $opts['products-json']
    : (string) $config['products_json'];
$publicDir = (string) $config['public_dir'];

$fail = static function (string $msg, array $details = []): never {
    fwrite(STDERR, json_encode(['ok' => false, 'error' => $msg, 'details' => $details], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
    exit(1);
};

// 1. Load target active products
$sayloProds = $pdo->query('SELECT * FROM saylo_products ORDER BY created_at ASC')->fetchAll(PDO::FETCH_ASSOC);
if ($sayloProds === []) {
    $fail('saylo_products is empty; nothing to migrate.');
}

// 2. Load legacy source A: storage/data/products_data.json
try {
    $jsonById = ProductBannerService::readProductsJsonById($productsJsonPath);
} catch (RuntimeException $e) {
    $fail('Failed to parse products_data.json: ' . $e->getMessage());
}
$jsonByName = [];
$jsonDupNames = [];
foreach ($jsonById as $jid => $jp) {
    $nKey = strtolower(trim((string) ($jp['name'] ?? '')));
    if ($nKey !== '') {
        if (isset($jsonByName[$nKey])) {
            $jsonDupNames[$nKey] = true;
        }
        $jsonByName[$nKey] = $jp;
    }
}

// 3. Load legacy source B: products.banners_json
$legacyRows = $pdo->query('SELECT id, name, banners_json FROM products ORDER BY id ASC')->fetchAll(PDO::FETCH_ASSOC);
$legacyByName = [];
$legacyDupNames = [];
foreach ($legacyRows as $lr) {
    $nKey = strtolower(trim((string) ($lr['name'] ?? '')));
    if ($nKey !== '') {
        if (isset($legacyByName[$nKey])) {
            $legacyDupNames[$nKey] = true;
        }
        $legacyByName[$nKey] = $lr;
    }
}

// 4. Match every saylo_product unambiguously, check consistency, normalize, and verify files
$plan = [];
$errors = [];
$summary = [
    'database' => $actualDb,
    'mode' => $applyMode ? 'apply' : 'dry-run',
    'products_total' => count($sayloProds),
    'products_to_update' => 0,
    'products_already_synced' => 0,
    'populated_slots_total' => 0,
    'image_refs_total' => 0,
    'text_only_slots_total' => 0,
    'missing_images' => [],
    'legacy_table_modified' => false,
];

foreach ($sayloProds as $sp) {
    $pid = (string) $sp['id'];
    $name = (string) $sp['name'];
    $nameKey = strtolower(trim($name));

    // Match JSON snapshot by stable ID first, else unambiguous name
    $jsonMatch = null;
    $jsonMatchHow = 'none';
    if (isset($jsonById[$pid])) {
        $jsonMatch = $jsonById[$pid];
        $jsonMatchHow = 'id';
    } elseif (isset($jsonByName[$nameKey])) {
        if (isset($jsonDupNames[$nameKey])) {
            $errors[] = "Ambiguous products_data.json name match for '{$pid}' ({$name})";
            continue;
        }
        $jsonMatch = $jsonByName[$nameKey];
        $jsonMatchHow = 'name';
    }

    // Match legacy `products` table by unambiguous name
    $legacyMatch = null;
    if (isset($legacyByName[$nameKey])) {
        if (isset($legacyDupNames[$nameKey])) {
            $errors[] = "Ambiguous legacy products.name match for '{$pid}' ({$name})";
            continue;
        }
        $legacyMatch = $legacyByName[$nameKey];
    }

    if ($jsonMatch === null || $legacyMatch === null) {
        $errors[] = "Missing legacy source match for '{$pid}' ({$name}): json=" . ($jsonMatch ? 'yes' : 'no') . ', legacy=' . ($legacyMatch ? 'yes' : 'no');
        continue;
    }

    // Parse & normalize both sources strictly (converting ektaayur/sayloherbs host prefixes to local /images/)
    try {
        $jsonBanners = ProductBannerService::normalizeBanners($jsonMatch['banners'] ?? [], true);
    } catch (RuntimeException $e) {
        $errors[] = "Invalid JSON banners in products_data.json for '{$pid}': " . $e->getMessage();
        continue;
    }
    try {
        $rawLegacyB = trim((string) ($legacyMatch['banners_json'] ?? ''));
        $legacyBanners = ($rawLegacyB === '') ? ProductBannerService::normalizeBanners([], true) : ProductBannerService::normalizeBanners($rawLegacyB, true);
    } catch (RuntimeException $e) {
        $errors[] = "Invalid banners_json in legacy products row '{$legacyMatch['id']}' for '{$pid}': " . $e->getMessage();
        continue;
    }

    // Verify 100% consistency between both legacy sources
    $canonJson = json_encode($jsonBanners, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $canonLegacy = json_encode($legacyBanners, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($canonJson !== $canonLegacy) {
        $errors[] = "Conflict between products_data.json and legacy products.banners_json for '{$pid}' ({$name})";
        continue;
    }

    // Check existing DB banners (idempotency & corrupt JSON guard)
    try {
        $currentDbBanners = ProductBannerService::decodeExisting($sp['banners'] ?? null);
    } catch (RuntimeException $e) {
        $errors[] = "Corrupt existing saylo_products.banners for '{$pid}': " . $e->getMessage();
        continue;
    }

    $currentCanon = ProductBannerService::hasPopulatedSlot($currentDbBanners)
        ? json_encode($currentDbBanners, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        : json_encode(ProductBannerService::normalizeBanners([], false), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    $pImgCount = 0;
    $pTxtOnlyCount = 0;
    foreach ($jsonBanners as $slotIdx => $slot) {
        $hasImg = $slot['img'] !== '';
        $hasTxt = $slot['txt'] !== '';
        if ($hasImg) {
            $pImgCount++;
            $summary['image_refs_total']++;
            $summary['populated_slots_total']++;
            if (str_starts_with($slot['img'], '/images/')) {
                $disk = rtrim($publicDir, "/\\") . str_replace('/', DIRECTORY_SEPARATOR, $slot['img']);
                if (!is_file($disk)) {
                    $summary['missing_images'][] = "{$pid}[{$slotIdx}]:{$slot['img']}";
                }
            } else {
                $errors[] = "Unexpected non-local banner image URL for '{$pid}[{$slotIdx}]': {$slot['img']}";
            }
        } elseif ($hasTxt) {
            $pTxtOnlyCount++;
            $summary['text_only_slots_total']++;
            $summary['populated_slots_total']++;
        }
    }

    $needsUpdate = ($currentCanon !== $canonJson);
    if ($needsUpdate) {
        $summary['products_to_update']++;
    } else {
        $summary['products_already_synced']++;
    }

    $plan[] = [
        'id' => $pid,
        'name' => $name,
        'json_match' => $jsonMatchHow,
        'legacy_id' => (int) $legacyMatch['id'],
        'needs_update' => $needsUpdate,
        'image_slots' => $pImgCount,
        'text_only_slots' => $pTxtOnlyCount,
        'normalized_banners' => $jsonBanners,
        'normalized_json' => $canonJson,
        'previous_json' => (string) ($sp['banners'] ?? ''),
    ];
}

if ($summary['missing_images'] !== []) {
    $errors[] = 'One or more referenced banner images are missing on disk.';
}
if ($errors !== []) {
    $fail('Preflight validation failed; zero database changes were made.', ['errors' => $errors, 'summary' => $summary]);
}

// 5. Dry-run returns full report without writing anything
if ($dryRunMode) {
    $reportItems = array_map(static fn (array $r): array => [
        'id' => $r['id'],
        'name' => $r['name'],
        'json_match' => $r['json_match'],
        'legacy_id' => $r['legacy_id'],
        'needs_update' => $r['needs_update'],
        'image_slots' => $r['image_slots'],
        'text_only_slots' => $r['text_only_slots'],
    ], $plan);
    echo json_encode(['ok' => true, 'summary' => $summary, 'records' => $reportItems], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
    exit(0);
}

// 6. Apply mode: backup pre-state snapshot + transactional DB update + atomic JSON sync
$backupName = 'banners_pre_mig004_' . $actualDb . '_' . date('Y-m-d_His') . '.json';
$backupPath = rtrim((string) $config['backups_dir'], "/\\") . DIRECTORY_SEPARATOR . $backupName;
ProductBannerService::atomicWriteJsonFile($backupPath, [
    'database' => $actualDb,
    'created_at' => date('c'),
    'saylo_products_banners' => array_map(static fn (array $r) => ['id' => $r['id'], 'previous_banners' => $r['previous_json']], $plan),
]);

$pdo->beginTransaction();
try {
    $upd = $pdo->prepare('UPDATE saylo_products SET banners = ? WHERE id = ?');
    foreach ($plan as $row) {
        if (!$row['needs_update']) {
            continue;
        }
        $upd->execute([$row['normalized_json'], $row['id']]);
    }

    // Build synchronized products_data.json export from updated transaction view
    $allRows = $pdo->query('SELECT * FROM saylo_products ORDER BY created_at ASC')->fetchAll(PDO::FETCH_ASSOC);
    $export = array_map(static function (array $p): array {
        return [
            'id' => $p['id'],
            'name' => $p['name'],
            'cat' => $p['cat'],
            'price' => (float) $p['price'],
            'mrp' => (float) $p['mrp'],
            'icon' => $p['icon'],
            'mainImg' => $p['main_img'],
            'desc' => $p['description'],
            'about' => $p['about'],
            'how' => $p['how_to_use'],
            'ings' => $p['ingredients'],
            'benefits' => $p['benefits'],
            'status' => $p['status'],
            'rating' => $p['rating'],
            'banners' => ProductBannerService::decodeExisting($p['banners'] ?? null),
        ];
    }, $allRows);

    if ($simulateJsonFail) {
        throw new RuntimeException('Simulated JSON synchronization failure (test mode).');
    }

    ProductBannerService::atomicWriteJsonFile($productsJsonPath, $export);
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $fail('Migration 004 aborted and rolled back: ' . $e->getMessage(), ['pre_state_backup' => $backupName]);
}

$summary['pre_state_backup'] = $backupName;
$summary['applied'] = true;
echo json_encode(['ok' => true, 'summary' => $summary], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
exit(0);
