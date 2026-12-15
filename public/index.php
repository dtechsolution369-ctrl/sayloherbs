<?php
declare(strict_types=1);

/**
 * Storefront entry point enabling:
 *   1. Consistent server-side IMAGE_OPT_ENABLED control over all static logo
 *      placements (zero WebP requests anywhere when false).
 *   2. Centralized server-side logo hydration from saylo_settings.logo_url
 *      (falling back to SettingsService::DEFAULT_LOGO_URL) with zero placeholder flash.
 */

$config = require dirname(__DIR__) . '/config/app.php';
require_once dirname(__DIR__) . '/config/database.php';

use App\Services\ImageOptimizationService;
use App\Services\SettingsService;

header('Content-Type: text/html; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Cache-Control: no-cache, no-store, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');

$html = (string) file_get_contents(__DIR__ . '/index.html');

// Resolve active logo URL safely; always fall back to the authentic default logo
$activeLogoUrl = SettingsService::DEFAULT_LOGO_URL;
try {
    $db = saylo_db();
    $settings = new SettingsService($db, $config);
    $activeLogoUrl = $settings->getActiveLogoUrl();
} catch (Throwable) {
    $activeLogoUrl = SettingsService::DEFAULT_LOGO_URL;
}

// Normalize default relative display src for static logo tags
$defaultRel = './' . ltrim(SettingsService::DEFAULT_LOGO_URL, '/');
$displaySrc = str_starts_with($activeLogoUrl, '/images/')
    ? ('.' . $activeLogoUrl)
    : $activeLogoUrl;

if ($displaySrc !== $defaultRel) {
    $escapedFavicon = htmlspecialchars($displaySrc, ENT_QUOTES, 'UTF-8');
    $lowerPath = strtolower((string) parse_url($displaySrc, PHP_URL_PATH));
    $iconType = str_ends_with($lowerPath, '.jpg') || str_ends_with($lowerPath, '.jpeg')
        ? 'image/jpeg'
        : (str_ends_with($lowerPath, '.webp') ? 'image/webp' : 'image/png');
    $html = str_replace(
        '<link rel="icon" type="image/png" href="./images/img_1779878019_4503.png">',
        '<link rel="icon" type="' . $iconType . '" href="' . $escapedFavicon . '">',
        $html
    );
    $html = str_replace(
        'href="./images/img_1779878019_4503.png"',
        'href="' . $escapedFavicon . '"',
        $html
    );
}

$webpLogoRel = '';
if (!empty($config['image_opt_enabled']) && str_starts_with($activeLogoUrl, '/images/')) {
    $imgOpt = new ImageOptimizationService(
        true,
        (string) ($config['image_manifest'] ?? ''),
        __DIR__
    );
    $map = $imgOpt->getVerifiedMap([$activeLogoUrl]);
    if (isset($map[$activeLogoUrl]['webp'])) {
        $webpLogoRel = ltrim((string) $map[$activeLogoUrl]['webp'], '/');
    }
}

$escapedDisplaySrc = htmlspecialchars($displaySrc, ENT_QUOTES, 'UTF-8');
$html = (string) preg_replace_callback(
    '/<img\b[^>]*\bdata-saylo-logo="1"[^>]*>/i',
    static function (array $m) use ($escapedDisplaySrc, $webpLogoRel): string {
        $tag = preg_replace('/\bsrc="[^"]*"/i', 'src="' . $escapedDisplaySrc . '"', $m[0]) ?? $m[0];
        if ($webpLogoRel === '') {
            return $tag;
        }
        $tag = preg_replace('/(\/?>)$/', ' data-orig-src="' . $escapedDisplaySrc . '"$1', $tag) ?? $tag;
        return '<picture class="opt-pic"><source type="image/webp" srcset="'
            . htmlspecialchars($webpLogoRel, ENT_QUOTES, 'UTF-8')
            . '">' . $tag . '</picture>';
    },
    $html
);

echo $html;
