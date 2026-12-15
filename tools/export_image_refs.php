<?php
declare(strict_types=1);

/**
 * Exports all currently referenced local image paths and their display roles
 * as JSON (no secrets, read-only). Used by tools/optimize_images.py.
 *
 * Usage: php tools/export_image_refs.php [--out=path/to/refs.json]
 */

$rootDir = dirname(__DIR__);
require_once $rootDir . '/app/Helpers/Env.php';
require_once $rootDir . '/app/Helpers/Logger.php';
require_once $rootDir . '/app/Helpers/Response.php';
require_once $rootDir . '/config/database.php';

$outFile = null;
$mapLegacy = false;
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--out=')) {
        $outFile = substr($arg, 6);
    } elseif ($arg === '--map-legacy-host') {
        $mapLegacy = true;
    }
}

// Local-only string normalization (never performs network requests).
$legacyPrefixes = [
    'https://ektaayur.com/Saylo/images/',
    'http://ektaayur.com/Saylo/images/',
    'https://sayloherbs.com/images/',
    'http://sayloherbs.com/images/',
];

$normalize = static function (string $url) use ($mapLegacy, $legacyPrefixes): ?string {
    $u = trim($url);
    if ($u === '' || str_starts_with($u, 'data:')) {
        return null;
    }
    if ($mapLegacy) {
        foreach ($legacyPrefixes as $prefix) {
            if (stripos($u, $prefix) === 0) {
                $u = '/images/' . substr($u, strlen($prefix));
                break;
            }
        }
    }
    if (preg_match('#^https?://#i', $u)) {
        return null;
    }
    if (str_starts_with($u, './images/')) {
        $u = '/' . substr($u, 2);
    } elseif (str_starts_with($u, 'images/')) {
        $u = '/' . $u;
    }
    if (!str_starts_with($u, '/images/') && !str_starts_with($u, '/image/')) {
        return null;
    }
    if (str_contains($u, '..')) {
        return null;
    }
    return $u;
};

// Role priority (keep highest-resolution role if an image is reused)
$priority = ['hero_banner' => 4, 'product_main' => 3, 'product_banner' => 2, 'logo' => 1, 'other' => 0];
$refs = [];
$add = static function (?string $url, string $role, string $source) use (&$refs, $normalize, $priority): void {
    if ($url === null) {
        return;
    }
    $norm = $normalize($url);
    if ($norm === null) {
        return;
    }
    if (!isset($refs[$norm])) {
        $refs[$norm] = ['url' => $norm, 'role' => $role, 'sources' => []];
    } elseif (($priority[$role] ?? 0) > ($priority[$refs[$norm]['role']] ?? 0)) {
        $refs[$norm]['role'] = $role;
    }
    if (!in_array($source, $refs[$norm]['sources'], true)) {
        $refs[$norm]['sources'][] = $source;
    }
};

$pdo = saylo_db();

// 1. saylo_settings: hero_banners & logo_url only (never reads secrets)
$stmt = $pdo->prepare("SELECT `key`, `value` FROM saylo_settings WHERE `key` IN ('hero_banners', 'logo_url')");
$stmt->execute();
foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
    if ($row['key'] === 'logo_url') {
        $add((string) $row['value'], 'logo', 'saylo_settings.logo_url');
    } elseif ($row['key'] === 'hero_banners') {
        $hb = json_decode((string) $row['value'], true);
        if (is_array($hb)) {
            foreach (['h1img', 'h2img', 'h3img'] as $hk) {
                $add((string) ($hb[$hk] ?? ''), 'hero_banner', "saylo_settings.hero_banners.{$hk}");
            }
        }
    }
}

// 2. saylo_products
foreach ($pdo->query('SELECT id, main_img, banners FROM saylo_products ORDER BY id ASC')->fetchAll(PDO::FETCH_ASSOC) as $p) {
    $pid = (string) $p['id'];
    $add((string) ($p['main_img'] ?? ''), 'product_main', "saylo_products.main_img:{$pid}");
    $bs = json_decode((string) ($p['banners'] ?? '[]'), true);
    if (is_array($bs)) {
        foreach ($bs as $i => $b) {
            if (is_array($b) && !empty($b['img'])) {
                $add((string) $b['img'], 'product_banner', "saylo_products.banners:{$pid}[{$i}]");
            }
        }
    }
}

// 3. storage/data/products_data.json
$jsonFile = $rootDir . '/storage/data/products_data.json';
if (is_file($jsonFile)) {
    $jProds = json_decode((string) file_get_contents($jsonFile), true);
    if (is_array($jProds)) {
        foreach ($jProds as $p) {
            if (!is_array($p)) {
                continue;
            }
            $pid = (string) ($p['id'] ?? $p['name'] ?? 'unknown');
            $add((string) ($p['mainImg'] ?? $p['main_img'] ?? ''), 'product_main', "products_data.json:{$pid}");
            $bs = $p['banners'] ?? [];
            if (is_string($bs)) {
                $bs = json_decode($bs, true) ?: [];
            }
            if (is_array($bs)) {
                foreach ($bs as $i => $b) {
                    if (is_array($b) && !empty($b['img'])) {
                        $add((string) $b['img'], 'product_banner', "products_data.json.banners:{$pid}[{$i}]");
                    }
                }
            }
        }
    }
}

// 4. Static image references in public/index.html
$indexHtml = $rootDir . '/public/index.html';
if (is_file($indexHtml)) {
    $html = (string) file_get_contents($indexHtml);
    if (preg_match_all('#(?:\./|/)?images/[A-Za-z0-9._\-/]+\.(?:png|jpe?g|gif|webp)#i', $html, $m)) {
        foreach (array_unique($m[0]) as $path) {
            $role = str_contains($html, 'id="ld-logo-circle"') && str_contains($path, '1779878019_4503') ? 'logo' : 'other';
            $add($path, $role, 'public/index.html');
        }
    }
}

ksort($refs);
$payload = [
    'generated_at' => date('c'),
    'count' => count($refs),
    'items' => array_values($refs),
];
$encoded = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";

if ($outFile !== null && $outFile !== '') {
    $dir = dirname($outFile);
    if (!is_dir($dir)) {
        mkdir($dir, 0750, true);
    }
    file_put_contents($outFile, $encoded);
    fwrite(STDOUT, "Exported " . count($refs) . " referenced images to {$outFile}\n");
} else {
    fwrite(STDOUT, $encoded);
}
