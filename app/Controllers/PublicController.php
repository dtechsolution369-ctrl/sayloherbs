<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\Logger;
use App\Helpers\Response;
use App\Services\ImageOptimizationService;
use App\Services\SettingsService;
use PDO;

/**
 * Handles public (unauthenticated) storefront endpoints.
 */
class PublicController
{
    private PDO $db;
    private SettingsService $settings;
    /** @var array<string, mixed> */
    private array $config;

    /** @param array<string, mixed> $config */
    public function __construct(PDO $db, SettingsService $settings, array $config)
    {
        $this->db = $db;
        $this->settings = $settings;
        $this->config = $config;
    }

    public function publicData(): never
    {
        Response::requireMethod('GET');

        // Fetch all public settings in 1 query (instead of 11 separate round trips)
        $rawSettings = $this->settings->getMany([
            'announcement', 'wa_number', 'brand_name', 'tagline',
            'yt_url', 'fb_url', 'ig_url', 'tw_url', 'email',
            'logo_url', 'hero_banners', 'yt_videos',
        ]);
        $decodeJson = static function (string $raw): array {
            $d = json_decode($raw, true);
            return is_array($d) ? $d : [];
        };

        $ann = $decodeJson($rawSettings['announcement'] ?? '{}');
        $wa = $rawSettings['wa_number'] ?? '919822966574';
        $brand = $rawSettings['brand_name'] ?? 'Saylo Herbs India';
        $tag = $rawSettings['tagline'] ?? 'Health With Nature';
        $yt = $rawSettings['yt_url'] ?? '';
        $fb = $rawSettings['fb_url'] ?? '';
        $ig = $rawSettings['ig_url'] ?? '';
        $tw = $rawSettings['tw_url'] ?? '';
        $email = $rawSettings['email'] ?? '';
        $logo = $this->settings->resolveLogoUrl($rawSettings['logo_url'] ?? '');
        $hero = $decodeJson($rawSettings['hero_banners'] ?? '{}');
        $ytVideos = $decodeJson($rawSettings['yt_videos'] ?? '[]');

        $prods = $this->db->query(
            "SELECT id, name, cat, price, mrp, icon, main_img, description, about,
                    how_to_use, ingredients, benefits, status, rating, banners, created_at
             FROM saylo_products
             WHERE status = 'active'
             ORDER BY created_at ASC"
        )->fetchAll(PDO::FETCH_ASSOC);

        foreach ($prods as &$p) {
            $decoded = json_decode((string) ($p['banners'] ?? '[]'), true);
            $p['banners'] = is_array($decoded) ? $decoded : [];
        }
        unset($p);

        // utf8mb4_unicode_ci is case-insensitive, so omitting LOWER() allows index usage on (status, created_at)
        $rawReviews = $this->db->query(
            "SELECT id, product_id, name, rating, review, status, created_at
             FROM saylo_reviews
             WHERE status = 'approved'
             ORDER BY created_at DESC
             LIMIT 20"
        )->fetchAll(PDO::FETCH_ASSOC);

        $reviews = array_map(static fn (array $r): array => [
            'id' => $r['id'],
            'product_id' => $r['product_id'],
            'name' => $r['name'],
            'customer_name' => $r['name'],
            'rating' => (int) ($r['rating'] ?? 5),
            'stars' => (int) ($r['rating'] ?? 5),
            'review' => $r['review'],
            'review_text' => $r['review'],
            'status' => $r['status'],
            'created_at' => $r['created_at'],
        ], $rawReviews);

        $testis = $this->db->query(
            "SELECT id, name, city, video_url, text, stars, status, created_at
             FROM saylo_testimonials
             WHERE status IN ('active', 'approved')
             ORDER BY created_at DESC
             LIMIT 10"
        )->fetchAll(PDO::FETCH_ASSOC);

        $usedImages = [];
        if ($logo !== '') {
            $usedImages[] = $logo;
        }
        foreach (['h1img', 'h2img', 'h3img'] as $hk) {
            if (!empty($hero[$hk])) {
                $usedImages[] = (string) $hero[$hk];
            }
        }
        foreach ($prods as $p) {
            if (!empty($p['main_img'])) {
                $usedImages[] = (string) $p['main_img'];
            }
            if (is_array($p['banners'])) {
                foreach ($p['banners'] as $b) {
                    if (is_array($b) && !empty($b['img'])) {
                        $usedImages[] = (string) $b['img'];
                    }
                }
            }
        }

        $imgOpt = new ImageOptimizationService(
            (bool) ($this->config['image_opt_enabled'] ?? false),
            (string) ($this->config['image_manifest'] ?? ''),
            (string) ($this->config['public_dir'] ?? '')
        );
        $imageMap = $imgOpt->getVerifiedMap($usedImages);

        Response::ok([
            'announcement' => $ann,
            'wa' => $wa,
            'brand' => $brand,
            'tagline' => $tag,
            'logo' => $logo,
            'hero_banners' => $hero,
            'social' => ['yt' => $yt, 'fb' => $fb, 'ig' => $ig, 'tw' => $tw, 'email' => $email],
            'yt_videos' => $ytVideos,
            'products' => $prods,
            'reviews' => $reviews,
            'testimonials' => $testis,
            'image_map' => $imageMap,
        ]);
    }

    public function getProductsFile(): never
    {
        Response::requireMethod('GET');
        $file = (string) $this->config['products_json'];
        if (!is_file($file)) {
            Response::ok([]);
        }
        $raw = file_get_contents($file);
        $prods = $raw !== false ? json_decode($raw, true) : [];
        Response::ok(is_array($prods) ? $prods : []);
    }

    /** @param array<string, mixed> $body */
    public function saveOrder(array $body): never
    {
        Response::requireMethod('POST');

        $name = Response::cleanString($body['name'] ?? '', 200);
        $phone = preg_replace('/[^0-9+\-\s]/', '', Response::cleanString($body['phone'] ?? '', 20)) ?? '';
        $product = Response::cleanString($body['product'] ?? '', 255);
        $qtyRaw = Response::cleanString($body['qty'] ?? '1', 30);
        $qty = max(1, min(999, (int) preg_replace('/\D+/', '', $qtyRaw) ?: 1));
        $city = Response::cleanString($body['city'] ?? '', 100);
        $address = Response::cleanString($body['address'] ?? '', 500);
        $note = Response::cleanString($body['note'] ?? '', 300);

        if ($name === '' || strlen(preg_replace('/\D+/', '', $phone) ?? '') < 10 || $product === '') {
            Response::err('Valid name, 10-digit phone, and product are required.');
        }

        // Compose full address to fit existing saylo_orders schema cleanly without altering tables
        $parts = array_filter([$address, $city ? "City: {$city}" : '', $note ? "Note: {$note}" : '']);
        $fullAddress = implode(' | ', $parts);

        $stmt = $this->db->prepare(
            "INSERT INTO saylo_orders (name, phone, address, product, quantity, total, status)
             VALUES (?, ?, ?, ?, ?, NULL, 'pending')"
        );
        $stmt->execute([$name, $phone, $fullAddress, $product, $qty]);
        $id = $this->db->lastInsertId();

        Logger::info('Public order saved', ['order_id' => $id, 'qty' => $qty]);
        Response::ok(['id' => $id], 201);
    }

    /** @param array<string, mixed> $body */
    public function saveEnquiry(array $body): never
    {
        Response::requireMethod('POST');

        $name = Response::cleanString($body['name'] ?? '', 200);
        $phone = preg_replace('/[^0-9+\-\s]/', '', Response::cleanString($body['phone'] ?? '', 20)) ?? '';
        $city = Response::cleanString($body['city'] ?? '', 100);
        $type = Response::cleanString($body['type'] ?? 'General', 100) ?: 'General';
        $msg = Response::cleanString($body['msg'] ?? '', 1000);

        if ($name === '' || strlen(preg_replace('/\D+/', '', $phone) ?? '') < 10) {
            Response::err('Valid name and 10-digit phone are required.');
        }

        $stmt = $this->db->prepare(
            "INSERT INTO saylo_enquiries (name, phone, city, type, message, status)
             VALUES (?, ?, ?, ?, ?, 'new')"
        );
        $stmt->execute([$name, $phone, $city, $type, $msg]);
        $id = $this->db->lastInsertId();

        Logger::info('Public enquiry saved', ['enquiry_id' => $id, 'type' => $type]);
        Response::ok(['id' => $id], 201);
    }
}
