<?php
declare(strict_types=1);

/**
 * Automated tests for Phase 7B WebP image optimization, manifest verification,
 * kill-switch reversibility, path-traversal rejection, and live HTTP delivery.
 */

$rootDir = dirname(__DIR__);
require_once $rootDir . '/config/app.php';

use App\Services\ImageOptimizationService;

$pass = 0;
$fail = 0;

function check(string $label, bool $cond, string $detail = ''): void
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

$manifestPath = $rootDir . '/storage/data/image_optimization_manifest.json';
$publicDir = $rootDir . '/public';

// 1. Manifest structure & all 56 items
check('Manifest file exists', is_file($manifestPath));
$manifest = json_decode((string) file_get_contents($manifestPath), true);
$items = is_array($manifest['items'] ?? null) ? $manifest['items'] : [];
check('Manifest contains 56 items', count($items) === 56, 'got ' . count($items));

$missingOpt = 0;
$badHash = 0;
$origBytes = 0;
$optBytes = 0;
foreach ($items as $it) {
    $origFile = $publicDir . $it['original_url'];
    $optFile = $publicDir . $it['optimized_url'];
    if (!is_file($optFile) || filesize($optFile) <= 0) {
        $missingOpt++;
        continue;
    }
    if (hash_file('sha256', $optFile) !== $it['opt_sha256'] || hash_file('sha256', $origFile) !== $it['orig_sha256']) {
        $badHash++;
    }
    $origBytes += filesize($origFile);
    $optBytes += filesize($optFile);
    foreach (($it['responsive'] ?? []) as $rv) {
        $rFile = $publicDir . $rv['url'];
        if (!is_file($rFile) || hash_file('sha256', $rFile) !== $rv['sha256']) {
            $badHash++;
        }
    }
}
check('All 56 optimized WebP files exist and are non-empty', $missingOpt === 0, "missing={$missingOpt}");
check('All 56 original + optimized + responsive SHA-256 match', $badHash === 0, "mismatches={$badHash}");

// 2. Service unit tests (normal, disabled kill-switch, missing manifest, fake missing file, traversal)
$svc = new ImageOptimizationService(true, $manifestPath, $publicDir);
$fullMap = $svc->getVerifiedMap();
check('ImageOptimizationService returns all 56 verified entries', count($fullMap) === 56, 'got ' . count($fullMap));
check('Hero1 entry includes responsive srcset', isset($fullMap['/images/hero1.png']['srcset']) && str_contains($fullMap['/images/hero1.png']['srcset'], 'hero1_800.webp 800w'));
check('Dot-relative URL normalization works', count($svc->getVerifiedMap(['./images/hero1.png'])) === 1);
check('Unmapped future upload URL returns empty map', count($svc->getVerifiedMap(['/images/future_upload_9999.png'])) === 0);

$disabledSvc = new ImageOptimizationService(false, $manifestPath, $publicDir);
check('Kill switch IMAGE_OPT_ENABLED=false returns empty map', $disabledSvc->getVerifiedMap() === []);

$missingSvc = new ImageOptimizationService(true, $rootDir . '/storage/data/does_not_exist.json', $publicDir);
check('Missing manifest fails open to empty map', $missingSvc->getVerifiedMap() === []);

// Synthetic manifest with missing WebP & path traversal
$tmpManifest = $rootDir . '/storage/test_runtime/tmp_img_manifest.json';
@mkdir(dirname($tmpManifest), 0750, true);
file_put_contents($tmpManifest, json_encode([
    'items' => [
        ['original_url' => '/images/hero1.png', 'optimized_url' => '/assets/images/optimized/nonexistent_404.webp', 'opt_width' => 100, 'opt_height' => 100],
        ['original_url' => '/images/../config/saylo_config.php', 'optimized_url' => '/assets/images/optimized/hero1.webp', 'opt_width' => 100, 'opt_height' => 100],
        ['original_url' => '/images/hero2.png', 'optimized_url' => '/assets/images/optimized/../../secret.webp', 'opt_width' => 100, 'opt_height' => 100],
        ['original_url' => '/images/hero2.png', 'optimized_url' => '/assets/images/optimized/hero2.webp', 'opt_width' => 1254, 'opt_height' => 1254],
    ],
]));
$synthSvc = new ImageOptimizationService(true, $tmpManifest, $publicDir);
$synthMap = $synthSvc->getVerifiedMap();
@unlink($tmpManifest);
check('Missing optimized file & traversal entries are filtered out', count($synthMap) === 1 && isset($synthMap['/images/hero2.png']), 'got ' . json_encode(array_keys($synthMap)));

// 3. Static asset & public_data live delivery checks (port 8000)
$base = 'http://127.0.0.1:8000';
$apiRaw = @file_get_contents($base . '/saylo_api.php?action=public_data');
$api = is_string($apiRaw) ? json_decode($apiRaw, true) : null;
check('Live public_data returns ok with image_map', is_array($api) && !empty($api['ok']) && isset($api['data']['image_map']));

$liveMap = $api['data']['image_map'] ?? [];
check('Live image_map contains 56 entries (1 logo + 2 hero + 14 products + 39 detail banners)', count($liveMap) === 56, 'got ' . count($liveMap));

$httpBad = 0;
$webpTotal = 0;
$pngTotal = 0;
$hpUrls = [];
foreach (($api['data']['hero_banners'] ?? []) as $hk => $hv) {
    if (str_ends_with($hk, 'img') && is_string($hv) && $hv !== '') $hpUrls[$hv] = true;
}
foreach (($api['data']['products'] ?? []) as $p) {
    if (!empty($p['main_img'])) $hpUrls[(string) $p['main_img']] = true;
}
foreach ($liveMap as $orig => $entry) {
    $ch = curl_init($base . $entry['webp']);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 5]);
    $body = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $ct = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
    curl_close($ch);
    if ($code !== 200 || !str_contains(strtolower($ct), 'webp')) {
        $httpBad++;
    }
    if (isset($hpUrls[$orig])) {
        $webpTotal += is_string($body) ? strlen($body) : 0;
        $pngTotal += (int) @filesize($publicDir . $orig);
    }
}
// Plus loader logo
$logoPath = '/assets/images/optimized/img_1779878019_4503.webp';
$ch = curl_init($base . $logoPath);
curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 5]);
$lBody = curl_exec($ch);
$lCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
$lCt = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
curl_close($ch);
check('All 56 mapped WebP URLs return HTTP 200 image/webp', $httpBad === 0, "bad={$httpBad}");
check('Loader logo WebP returns HTTP 200 image/webp', $lCode === 200 && str_contains(strtolower($lCt), 'webp'));
$webpTotal += is_string($lBody) ? strlen($lBody) : 0;
$pngTotal += (int) @filesize($publicDir . '/images/img_1779878019_4503.png');

// Responsive hero variant HTTP check
$rhCode = 0;
foreach (['/assets/images/optimized/hero1_800.webp', '/assets/images/optimized/hero2_800.webp'] as $rUrl) {
    $ch = curl_init($base . $rUrl);
    curl_setopt_array($ch, [CURLOPT_NOBODY => true, CURLOPT_TIMEOUT => 5]);
    curl_exec($ch);
    if ((int) curl_getinfo($ch, CURLINFO_HTTP_CODE) !== 200) {
        $rhCode++;
    }
    curl_close($ch);
}
check('Responsive hero _800.webp variants return HTTP 200', $rhCode === 0);

// Static HTML served at / (via public/index.php) has <picture> for all 5 logo slots & image-opt.js loaded with defer before banners.js
$html = (string) @file_get_contents($base . '/');
$logoPicCount = substr_count($html, 'assets/images/optimized/img_1779878019_4503.webp');
check('Storefront / (index.php) uses <picture> for all 5 logo slots when IMAGE_OPT_ENABLED=true', $logoPicCount === 5 && substr_count($html, 'data-orig-src="./images/img_1779878019_4503.png"') === 5, "picCount={$logoPicCount}");
check('Storefront HTML loads image-opt.js before banners.js with defer', strpos($html, 'assets/js/image-opt.js" defer') !== false && strpos($html, 'assets/js/image-opt.js" defer') < strpos($html, 'assets/js/banners.js" defer'));

// Static fallback public/index.html contains NO hardcoded .webp URL
$staticHtml = (string) @file_get_contents($publicDir . '/index.html');
check('Static public/index.html fallback contains no hardcoded .webp URL', !str_contains($staticHtml, '.webp'));

// Verify IMAGE_OPT_ENABLED=false renders / with ZERO .webp references via CLI subprocess
$cmdDisabled = 'php -r "putenv(\'IMAGE_OPT_ENABLED=false\'); $_SERVER[\'REQUEST_METHOD\']=\'GET\'; chdir(\'' . str_replace('\\', '/', $publicDir) . '\'); require \'index.php\';"';
$disabledOut = (string) shell_exec($cmdDisabled);
check('IMAGE_OPT_ENABLED=false disables WebP even on loader logo (0 .webp refs)', $disabledOut !== '' && !str_contains($disabledOut, '.webp') && str_contains($disabledOut, './images/img_1779878019_4503.png'));

// Check savings reported honestly
$savedPct = $pngTotal > 0 ? round((1 - $webpTotal / $pngTotal) * 100, 1) : 0;
echo sprintf("Homepage 17 images: orig=%.2f MB -> webp=%.2f MB (-%.1f%%)\n", $pngTotal / 1048576, $webpTotal / 1048576, $savedPct);
echo sprintf("All 56 assets:      orig=%.2f MB -> webp=%.2f MB (-%.1f%%)\n", $origBytes / 1048576, $optBytes / 1048576, round((1 - $optBytes / $origBytes) * 100, 1));
echo "Image optimization tests: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
