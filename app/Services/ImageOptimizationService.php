<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Loads the image optimization manifest and exposes only verified, existing
 * WebP mappings for the storefront. Fails open to original PNG/JPEG paths if
 * the manifest or any optimized asset is absent or IMAGE_OPT_ENABLED is false.
 */
class ImageOptimizationService
{
    private bool $enabled;
    private string $manifestPath;
    private string $publicDir;

    public function __construct(bool $enabled, string $manifestPath, string $publicDir)
    {
        $this->enabled = $enabled;
        $this->manifestPath = $manifestPath;
        $this->publicDir = rtrim($publicDir, "/\\");
    }

    /**
     * Build a compact map keyed by normalized original URL (e.g. "/images/hero1.png").
     * When $filterUrls is provided, only entries matching those URLs are returned.
     *
     * @param string[]|null $filterUrls
     * @return array<string, array<string, mixed>>
     */
    public function getVerifiedMap(?array $filterUrls = null): array
    {
        if (!$this->enabled || $this->manifestPath === '' || !is_file($this->manifestPath)) {
            return [];
        }

        $raw = @file_get_contents($this->manifestPath);
        if ($raw === false) {
            return [];
        }
        $manifest = json_decode($raw, true);
        if (!is_array($manifest) || !isset($manifest['items']) || !is_array($manifest['items'])) {
            return [];
        }

        $filterSet = null;
        if ($filterUrls !== null) {
            $filterSet = [];
            foreach ($filterUrls as $u) {
                $norm = self::normalizeImageUrl($u);
                if ($norm !== null) {
                    $filterSet[$norm] = true;
                }
            }
        }

        $out = [];
        foreach ($manifest['items'] as $item) {
            if (!is_array($item)) {
                continue;
            }
            $origUrl = self::normalizeImageUrl((string) ($item['original_url'] ?? ''));
            if ($origUrl === null) {
                continue;
            }
            if ($filterSet !== null && !isset($filterSet[$origUrl])) {
                continue;
            }

            $optUrl = self::safeOptimizedUrl((string) ($item['optimized_url'] ?? ''));
            if ($optUrl === null) {
                continue;
            }
            $optDisk = $this->publicDir . str_replace('/', DIRECTORY_SEPARATOR, $optUrl);
            if (!is_file($optDisk) || (int) @filesize($optDisk) <= 0) {
                continue;
            }

            $optW = (int) ($item['opt_width'] ?? 0);
            $optH = (int) ($item['opt_height'] ?? 0);
            $entry = [
                'webp' => $optUrl,
                'w' => $optW,
                'h' => $optH,
            ];

            $srcsetParts = [];
            if (isset($item['responsive']) && is_array($item['responsive'])) {
                foreach ($item['responsive'] as $rv) {
                    if (!is_array($rv)) {
                        continue;
                    }
                    $rUrl = self::safeOptimizedUrl((string) ($rv['url'] ?? ''));
                    $rW = (int) ($rv['width'] ?? 0);
                    if ($rUrl === null || $rW <= 0) {
                        continue;
                    }
                    $rDisk = $this->publicDir . str_replace('/', DIRECTORY_SEPARATOR, $rUrl);
                    if (is_file($rDisk) && (int) @filesize($rDisk) > 0) {
                        $srcsetParts[] = "{$rUrl} {$rW}w";
                    }
                }
            }
            if ($srcsetParts !== [] && $optW > 0) {
                $srcsetParts[] = "{$optUrl} {$optW}w";
                $entry['srcset'] = implode(', ', $srcsetParts);
                $entry['sizes'] = '(max-width: 800px) 100vw, 1254px';
            }

            $out[$origUrl] = $entry;
        }

        return $out;
    }

    public static function normalizeImageUrl(string $url): ?string
    {
        $u = trim($url);
        if ($u === '' || str_contains($u, '..')) {
            return null;
        }
        if (str_starts_with($u, './images/')) {
            $u = '/' . substr($u, 2);
        } elseif (str_starts_with($u, 'images/')) {
            $u = '/' . $u;
        }
        if (!preg_match('#^/images/[a-zA-Z0-9._\-/]+$#', $u)) {
            return null;
        }
        return $u;
    }

    public static function safeOptimizedUrl(string $url): ?string
    {
        $u = trim($url);
        if ($u === '' || str_contains($u, '..')) {
            return null;
        }
        if (!preg_match('#^/assets/images/optimized/[a-zA-Z0-9._\-/]+\.webp$#', $u)) {
            return null;
        }
        return $u;
    }
}
