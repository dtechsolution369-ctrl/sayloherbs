<?php
declare(strict_types=1);

/**
 * Storefront entry point enabling consistent server-side IMAGE_OPT_ENABLED
 * control over the initial static loader logo (zero WebP requests when false).
 */

$config = require dirname(__DIR__) . '/config/app.php';

use App\Services\ImageOptimizationService;

header('Content-Type: text/html; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Cache-Control: no-cache, no-store, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');

$html = (string) file_get_contents(__DIR__ . '/index.html');

if (!empty($config['image_opt_enabled'])) {
    $logoOrig = '/images/img_1779878019_4503.png';
    $imgOpt = new ImageOptimizationService(
        true,
        (string) ($config['image_manifest'] ?? ''),
        __DIR__
    );
    $map = $imgOpt->getVerifiedMap([$logoOrig]);
    if (isset($map[$logoOrig]['webp'])) {
        $webpRel = ltrim((string) $map[$logoOrig]['webp'], '/');
        $target = '<img src="./images/img_1779878019_4503.png" alt="Saylo" width="80" height="80" decoding="async" style="width:100%;height:100%;object-fit:contain;border-radius:50%;">';
        $replacement = '<picture class="opt-pic"><source type="image/webp" srcset="'
            . htmlspecialchars($webpRel, ENT_QUOTES, 'UTF-8')
            . '"><img src="./images/img_1779878019_4503.png" data-orig-src="./images/img_1779878019_4503.png" alt="Saylo" width="80" height="80" decoding="async" style="width:100%;height:100%;object-fit:contain;border-radius:50%;"></picture>';
        $html = str_replace($target, $replacement, $html);
    }
}

echo $html;
