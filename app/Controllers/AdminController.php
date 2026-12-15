<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\Logger;
use App\Helpers\Response;
use App\Middleware\Auth;
use App\Services\SettingsService;
use App\Services\UploadService;
use PDO;
use RuntimeException;

/**
 * Handles authenticated admin endpoints with session + CSRF enforcement.
 */
class AdminController
{
    private PDO $db;
    private Auth $auth;
    private SettingsService $settings;
    /** @var array<string, mixed> */
    private array $config;

    /** @param array<string, mixed> $config */
    public function __construct(PDO $db, Auth $auth, SettingsService $settings, array $config)
    {
        $this->db = $db;
        $this->auth = $auth;
        $this->settings = $settings;
        $this->config = $config;
    }

    // ─────────── AUTH ───────────

    /** @param array<string, mixed> $body */
    public function login(array $body): never
    {
        Response::requireMethod('POST');

        if ($this->auth->isRateLimited()) {
            Response::err('Too many failed login attempts. Please wait and try again.', 429);
        }

        $pw = (string) ($body['password'] ?? '');
        if ($pw === '' || !$this->settings->verifyAdminPassword($pw)) {
            $this->auth->recordFailedAttempt();
            Response::err('Invalid password.', 401);
        }

        $this->auth->clearFailedAttempts();
        $csrf = $this->auth->login();
        Response::ok(['logged_in' => true, 'csrf_token' => $csrf]);
    }

    /** @param array<string, mixed> $body */
    public function logout(array $body): never
    {
        Response::requireMethod('POST');
        if ($this->auth->isAuthenticated() && !$this->auth->verifyCsrf($body)) {
            Response::err('Invalid or missing CSRF token.', 403);
        }
        $this->auth->logout();
        Logger::info('Admin logout completed');
        Response::ok(['logged_in' => false]);
    }

    public function checkAuth(): never
    {
        Response::requireMethod('GET');
        $loggedIn = $this->auth->isAuthenticated();
        Response::ok([
            'logged_in' => $loggedIn,
            'csrf_token' => $loggedIn ? $this->auth->csrfToken() : '',
        ]);
    }

    // ─────────── UPLOADS ───────────

    /** @param array<string, mixed> $body */
    public function uploadImage(array $body): never
    {
        Response::requireMethod('POST');
        $this->auth->requireAdminCsrf($body);

        if (!isset($_FILES['image']) || !is_array($_FILES['image'])) {
            Response::err('No image file provided.');
        }

        $uploader = new UploadService(
            (string) $this->config['uploads_dir'],
            (int) $this->config['upload_max_bytes']
        );

        try {
            $result = $uploader->storeImage($_FILES['image'], 'img');
            Response::ok($result, 201);
        } catch (RuntimeException $e) {
            Response::err($e->getMessage(), 400);
        }
    }

    // ─────────── PRODUCTS ───────────

    public function getProducts(): never
    {
        Response::requireMethod('GET');
        $this->auth->requireAdmin();

        $prods = $this->db->query(
            'SELECT * FROM saylo_products ORDER BY created_at ASC'
        )->fetchAll(PDO::FETCH_ASSOC);

        foreach ($prods as &$p) {
            $decoded = json_decode((string) ($p['banners'] ?? '[]'), true);
            $p['banners'] = is_array($decoded) ? $decoded : [];
        }
        unset($p);
        Response::ok($prods);
    }

    /** @param array<string, mixed> $body */
    public function saveProduct(array $body): never
    {
        Response::requireMethod('POST');
        $this->auth->requireAdminCsrf($body);

        $rawId = Response::cleanString($body['id'] ?? '', 50);
        $id = $rawId !== '' ? (preg_replace('/[^a-zA-Z0-9_-]/', '', $rawId) ?: 'p' . time()) : 'p' . time();
        $name = Response::cleanString($body['name'] ?? '', 200);
        $cat = Response::cleanString($body['cat'] ?? '', 100);
        $price = max(0.0, (float) ($body['price'] ?? 0));
        $mrp = max(0.0, (float) ($body['mrp'] ?? $price));
        $icon = Response::cleanString($body['icon'] ?? '🌿', 10) ?: '🌿';
        $imgRaw = (string) ($body['mainImg'] ?? $body['main_img'] ?? '');
        $img = str_starts_with($imgRaw, 'data:') ? '' : Response::cleanUrl($imgRaw, true);
        $desc = Response::cleanString($body['desc'] ?? $body['description'] ?? '', 2000);
        $about = Response::cleanString($body['about'] ?? '', 4000);
        $how = Response::cleanString($body['how'] ?? $body['how_to_use'] ?? '', 4000);
        $ings = Response::cleanString($body['ings'] ?? $body['ingredients'] ?? '', 2000);
        $bens = Response::cleanString($body['benefits'] ?? '', 4000);
        $status = in_array($body['status'] ?? 'active', ['active', 'inactive'], true) ? (string) $body['status'] : 'active';
        $rating = Response::cleanString($body['rating'] ?? '4.8', 10) ?: '4.8';

        if ($name === '') {
            Response::err('Product name is required.');
        }

        $cleanBanners = [];
        if (isset($body['banners']) && is_array($body['banners'])) {
            foreach (array_slice($body['banners'], 0, 4) as $b) {
                if (!is_array($b)) {
                    continue;
                }
                $bImgRaw = (string) ($b['img'] ?? '');
                $cleanBanners[] = [
                    'img' => str_starts_with($bImgRaw, 'data:') ? '' : Response::cleanUrl($bImgRaw, true),
                    'txt' => Response::cleanString($b['txt'] ?? '', 500),
                ];
            }
        }
        $bannersJson = json_encode($cleanBanners, JSON_UNESCAPED_UNICODE) ?: '[]';

        $stmt = $this->db->prepare(
            "INSERT INTO saylo_products
                (id, name, cat, price, mrp, icon, main_img, description, about, how_to_use, ingredients, benefits, status, rating, banners)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                name = VALUES(name), cat = VALUES(cat), price = VALUES(price), mrp = VALUES(mrp),
                icon = VALUES(icon), main_img = VALUES(main_img), description = VALUES(description),
                about = VALUES(about), how_to_use = VALUES(how_to_use), ingredients = VALUES(ingredients),
                benefits = VALUES(benefits), status = VALUES(status), rating = VALUES(rating), banners = VALUES(banners)"
        );
        $stmt->execute([$id, $name, $cat, $price, $mrp, $icon, $img, $desc, $about, $how, $ings, $bens, $status, $rating, $bannersJson]);

        $this->syncProductsJsonFile();
        Logger::info('Product saved', ['product_id' => $id]);
        Response::ok(['id' => $id]);
    }

    /** @param array<string, mixed> $body */
    public function deleteProduct(array $body): never
    {
        Response::requireMethod('POST');
        $this->auth->requireAdminCsrf($body);

        $id = Response::cleanString($body['id'] ?? '', 50);
        if ($id === '') {
            Response::err('Product ID is required.');
        }

        $stmt = $this->db->prepare('DELETE FROM saylo_products WHERE id = ?');
        $stmt->execute([$id]);

        $this->syncProductsJsonFile();
        Logger::info('Product deleted', ['product_id' => $id, 'deleted' => $stmt->rowCount()]);
        Response::ok(['deleted' => $stmt->rowCount()]);
    }

    /** @param array<string, mixed> $body */
    public function saveProductsFile(array $body): never
    {
        Response::requireMethod('POST');
        $this->auth->requireAdminCsrf($body);

        $prods = $body['products'] ?? null;
        if (!is_array($prods)) {
            Response::err('Invalid products payload.');
        }
        $file = (string) $this->config['products_json'];
        $dir = dirname($file);
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        $sanitized = [];
        foreach ($prods as $item) {
            if (!is_array($item)) {
                continue;
            }
            $banners = [];
            if (isset($item['banners']) && is_array($item['banners'])) {
                foreach (array_slice($item['banners'], 0, 4) as $b) {
                    if (!is_array($b)) {
                        continue;
                    }
                    $bImg = (string) ($b['img'] ?? '');
                    $banners[] = [
                        'img' => str_starts_with($bImg, 'data:') ? '' : Response::cleanUrl($bImg, true),
                        'txt' => Response::cleanString($b['txt'] ?? '', 500),
                    ];
                }
            }
            $mainRaw = (string) ($item['mainImg'] ?? $item['main_img'] ?? '');
            $sanitized[] = [
                'id' => preg_replace('/[^a-zA-Z0-9_-]/', '', Response::cleanString($item['id'] ?? '', 50)) ?: '',
                'name' => Response::cleanString($item['name'] ?? '', 200),
                'cat' => Response::cleanString($item['cat'] ?? '', 100),
                'price' => max(0.0, (float) ($item['price'] ?? 0)),
                'mrp' => max(0.0, (float) ($item['mrp'] ?? $item['price'] ?? 0)),
                'icon' => Response::cleanString($item['icon'] ?? '🌿', 10) ?: '🌿',
                'mainImg' => str_starts_with($mainRaw, 'data:') ? '' : Response::cleanUrl($mainRaw, true),
                'desc' => Response::cleanString($item['desc'] ?? $item['description'] ?? '', 2000),
                'about' => Response::cleanString($item['about'] ?? '', 4000),
                'how' => Response::cleanString($item['how'] ?? $item['how_to_use'] ?? '', 4000),
                'ings' => Response::cleanString($item['ings'] ?? $item['ingredients'] ?? '', 2000),
                'benefits' => Response::cleanString($item['benefits'] ?? '', 4000),
                'status' => in_array($item['status'] ?? 'active', ['active', 'inactive'], true) ? (string) $item['status'] : 'active',
                'rating' => Response::cleanString($item['rating'] ?? '4.8', 10) ?: '4.8',
                'banners' => $banners,
            ];
        }
        $json = json_encode($sanitized, JSON_UNESCAPED_UNICODE);
        if ($json === false || file_put_contents($file, $json, LOCK_EX) === false) {
            Response::err('Failed to write products snapshot.', 500);
        }
        Response::ok(['saved' => count($sanitized)]);
    }

    // ─────────── HERO, LOGO & SETTINGS ───────────

    /** @param array<string, mixed> $body */
    public function saveHeroBanners(array $body): never
    {
        Response::requireMethod('POST');
        $this->auth->requireAdminCsrf($body);

        $raw = $body['hero_banners'] ?? null;
        $incoming = is_string($raw) ? json_decode($raw, true) : $raw;
        if (!is_array($incoming)) {
            Response::err('Invalid hero_banners data.');
        }

        $existing = $this->settings->getJson('hero_banners', []);
        $allowedKeys = [];
        for ($n = 1; $n <= 3; $n++) {
            $allowedKeys[] = "h{$n}pill";
            $allowedKeys[] = "h{$n}title";
            $allowedKeys[] = "h{$n}desc";
            $allowedKeys[] = "h{$n}img";
        }

        $merged = $existing;
        foreach ($allowedKeys as $key) {
            if (!array_key_exists($key, $incoming)) {
                continue;
            }
            $val = $incoming[$key];
            if (str_ends_with($key, 'img')) {
                $clean = Response::cleanUrl($val, true);
                if ($clean !== '') {
                    $merged[$key] = $clean;
                } elseif (!empty($body['allow_clear'])) {
                    $merged[$key] = '';
                }
            } else {
                $text = Response::cleanString($val, 300);
                if ($text !== '') {
                    $merged[$key] = $text;
                }
            }
        }

        $this->settings->set('hero_banners', (string) json_encode($merged, JSON_UNESCAPED_UNICODE));
        Logger::info('Hero banners updated');
        Response::ok(['saved' => true, 'data' => $merged]);
    }

    /** @param array<string, mixed> $body */
    public function saveLogo(array $body): never
    {
        Response::requireMethod('POST');
        $this->auth->requireAdminCsrf($body);

        if (!empty($body['clear'])) {
            $this->settings->set('logo_url', '');
            Logger::info('Logo cleared');
            Response::ok(['saved' => true, 'logo_url' => '']);
        }

        $url = Response::cleanUrl($body['logo_url'] ?? '', true);
        if ($url === '') {
            Response::err('A valid logo image URL (/images/... or https://...) is required.');
        }
        $this->settings->set('logo_url', $url);
        Logger::info('Logo updated');
        Response::ok(['saved' => true, 'logo_url' => $url]);
    }

    public function getSettings(): never
    {
        Response::requireMethod('GET');
        $this->auth->requireAdmin();

        Response::ok([
            'wa' => $this->settings->get('wa_number', '919822966574') ?? '919822966574',
            'brand' => $this->settings->get('brand_name', 'Saylo Herbs India') ?? 'Saylo Herbs India',
            'tagline' => $this->settings->get('tagline', 'Health With Nature') ?? 'Health With Nature',
            'yt' => $this->settings->get('yt_url', '') ?? '',
            'fb' => $this->settings->get('fb_url', '') ?? '',
            'ig' => $this->settings->get('ig_url', '') ?? '',
            'tw' => $this->settings->get('tw_url', '') ?? '',
            'email' => $this->settings->get('email', '') ?? '',
            'logo_url' => $this->settings->get('logo_url', '') ?? '',
            'hero_banners' => $this->settings->getJson('hero_banners', []),
            'yt_videos' => $this->settings->getJson('yt_videos', []),
            'announcement' => $this->settings->getJson('announcement', []),
        ]);
    }

    /** @param array<string, mixed> $body */
    public function saveSettings(array $body): never
    {
        Response::requireMethod('POST');
        $this->auth->requireAdminCsrf($body);

        $map = [
            'wa' => 'wa_number',
            'brand' => 'brand_name',
            'tagline' => 'tagline',
            'yt' => 'yt_url',
            'fb' => 'fb_url',
            'ig' => 'ig_url',
            'tw' => 'tw_url',
            'email' => 'email',
        ];

        foreach ($map as $inputKey => $dbKey) {
            if (!array_key_exists($inputKey, $body)) {
                continue;
            }
            $val = Response::cleanString($body[$inputKey], 300);
            if ($inputKey === 'wa') {
                $val = preg_replace('/\D+/', '', $val) ?? '';
                if ($val !== '' && strlen($val) < 10) {
                    Response::err('WhatsApp number must contain at least 10 digits.');
                }
            } elseif (in_array($inputKey, ['yt', 'fb', 'ig', 'tw'], true) && $val !== '') {
                $val = Response::cleanUrl($val, false);
                if ($val === '') {
                    Response::err("Invalid URL for {$inputKey}.");
                }
            } elseif ($inputKey === 'email' && $val !== '' && filter_var($val, FILTER_VALIDATE_EMAIL) === false) {
                Response::err('Invalid email address.');
            }
            $this->settings->set($dbKey, $val);
        }

        // Keep legacy duplicate social/whatsapp keys synchronized to prevent admin/storefront drift
        if (array_key_exists('wa', $body)) {
            $this->settings->set('whatsapp', $this->settings->get('wa_number', '') ?? '');
        }
        if (array_key_exists('yt', $body)) {
            $this->settings->set('social_yt', $this->settings->get('yt_url', '') ?? '');
        }
        if (array_key_exists('ig', $body)) {
            $this->settings->set('social_ig', $this->settings->get('ig_url', '') ?? '');
        }
        if (array_key_exists('yt', $body) || array_key_exists('fb', $body) || array_key_exists('ig', $body) || array_key_exists('tw', $body) || array_key_exists('email', $body)) {
            $socialBlob = [
                'yt' => $this->settings->get('yt_url', '') ?? '',
                'fb' => $this->settings->get('fb_url', '') ?? '',
                'ig' => $this->settings->get('ig_url', '') ?? '',
                'tw' => $this->settings->get('tw_url', '') ?? '',
                'email' => $this->settings->get('email', '') ?? '',
            ];
            $this->settings->set('social', (string) json_encode($socialBlob, JSON_UNESCAPED_UNICODE));
        }

        if (isset($body['new_password']) && is_string($body['new_password']) && $body['new_password'] !== '') {
            if (trim($body['new_password']) === '' || strlen($body['new_password']) < 8) {
                Response::err('New password must be at least 8 non-whitespace characters.');
            }
            $this->settings->updateAdminPassword($body['new_password']);
        }

        Logger::info('Settings updated');
        Response::ok(['saved' => true]);
    }

    /** @param array<string, mixed> $body */
    public function saveAnnouncement(array $body): never
    {
        Response::requireMethod('POST');
        $this->auth->requireAdminCsrf($body);

        $clean = [
            'enabled' => !empty($body['enabled']),
            'text' => Response::cleanString($body['text'] ?? '', 300),
            'color' => preg_match('/^#[0-9a-fA-F]{3,8}$/', (string) ($body['color'] ?? '')) ? (string) $body['color'] : '#1B4332',
        ];
        $this->settings->set('announcement', (string) json_encode($clean, JSON_UNESCAPED_UNICODE));
        Response::ok(['saved' => true]);
    }

    // ─────────── ORDERS ───────────

    public function getOrders(): never
    {
        Response::requireMethod('GET');
        $this->auth->requireAdmin();

        $search = Response::cleanString($_GET['search'] ?? '', 100);
        if ($search !== '') {
            $like = '%' . $search . '%';
            $stmt = $this->db->prepare(
                'SELECT * FROM saylo_orders
                 WHERE name LIKE ? OR phone LIKE ? OR product LIKE ?
                 ORDER BY created_at DESC LIMIT 200'
            );
            $stmt->execute([$like, $like, $like]);
        } else {
            $stmt = $this->db->query('SELECT * FROM saylo_orders ORDER BY created_at DESC LIMIT 200');
        }

        $rows = array_map(static function (array $r): array {
            $r['customer_name'] = $r['name'] ?? '';
            return $r;
        }, $stmt->fetchAll(PDO::FETCH_ASSOC));

        Response::ok($rows);
    }

    /** @param array<string, mixed> $body */
    public function deleteOrder(array $body): never
    {
        Response::requireMethod('POST');
        $this->auth->requireAdminCsrf($body);

        $id = (int) ($body['id'] ?? 0);
        if ($id <= 0) {
            Response::err('Valid order ID is required.');
        }
        $stmt = $this->db->prepare('DELETE FROM saylo_orders WHERE id = ?');
        $stmt->execute([$id]);
        Response::ok(['deleted' => $stmt->rowCount()]);
    }

    /** @param array<string, mixed> $body */
    public function clearOrders(array $body): never
    {
        Response::requireMethod('POST');
        $this->auth->requireAdminCsrf($body);

        $this->db->exec('DELETE FROM saylo_orders');
        Logger::warning('All orders cleared by admin');
        Response::ok();
    }

    // ─────────── ENQUIRIES ───────────

    public function getEnquiries(): never
    {
        Response::requireMethod('GET');
        $this->auth->requireAdmin();

        $rows = $this->db->query('SELECT * FROM saylo_enquiries ORDER BY created_at DESC LIMIT 200')
            ->fetchAll(PDO::FETCH_ASSOC);
        Response::ok($rows);
    }

    /** @param array<string, mixed> $body */
    public function updateEnquiryStatus(array $body): never
    {
        Response::requireMethod('POST');
        $this->auth->requireAdminCsrf($body);

        $id = (int) ($body['id'] ?? 0);
        $status = Response::cleanString($body['status'] ?? '', 20);
        if ($id <= 0 || !in_array($status, ['new', 'contacted', 'closed'], true)) {
            Response::err('Valid enquiry ID and status required.');
        }
        $stmt = $this->db->prepare('UPDATE saylo_enquiries SET status = ? WHERE id = ?');
        $stmt->execute([$status, $id]);
        Response::ok();
    }

    /** @param array<string, mixed> $body */
    public function clearEnquiries(array $body): never
    {
        Response::requireMethod('POST');
        $this->auth->requireAdminCsrf($body);

        $this->db->exec('DELETE FROM saylo_enquiries');
        Logger::warning('All enquiries cleared by admin');
        Response::ok();
    }

    // ─────────── REVIEWS ───────────

    public function getReviews(): never
    {
        Response::requireMethod('GET');
        $this->auth->requireAdmin();

        $rows = $this->db->query('SELECT * FROM saylo_reviews ORDER BY created_at DESC')
            ->fetchAll(PDO::FETCH_ASSOC);
        $mapped = array_map(static fn (array $r): array => [
            'id' => $r['id'],
            'product_id' => $r['product_id'],
            'name' => $r['name'],
            'customer_name' => $r['name'],
            'rating' => (int) ($r['rating'] ?? 5),
            'stars' => (int) ($r['rating'] ?? 5),
            'review' => $r['review'],
            'text' => $r['review'],
            'status' => $r['status'],
            'created_at' => $r['created_at'],
        ], $rows);
        Response::ok($mapped);
    }

    /** @param array<string, mixed> $body */
    public function saveReview(array $body): never
    {
        Response::requireMethod('POST');
        $this->auth->requireAdminCsrf($body);

        $id = (int) ($body['id'] ?? 0);
        $name = Response::cleanString($body['name'] ?? $body['customer_name'] ?? '', 255);
        $productId = isset($body['product_id']) && is_numeric($body['product_id']) ? (int) $body['product_id'] : null;
        $rating = max(1, min(5, (int) ($body['stars'] ?? $body['rating'] ?? 5)));
        $reviewText = Response::cleanString($body['text'] ?? $body['review'] ?? '', 2000);
        $status = in_array($body['status'] ?? 'approved', ['approved', 'pending', 'rejected'], true) ? (string) $body['status'] : 'approved';

        if ($name === '') {
            Response::err('Reviewer name is required.');
        }

        if ($id > 0) {
            $stmt = $this->db->prepare(
                'UPDATE saylo_reviews SET product_id = ?, name = ?, rating = ?, review = ?, status = ? WHERE id = ?'
            );
            $stmt->execute([$productId, $name, $rating, $reviewText, $status, $id]);
        } else {
            $stmt = $this->db->prepare(
                'INSERT INTO saylo_reviews (product_id, name, rating, review, status) VALUES (?, ?, ?, ?, ?)'
            );
            $stmt->execute([$productId, $name, $rating, $reviewText, $status]);
            $id = (int) $this->db->lastInsertId();
        }
        Response::ok(['id' => $id]);
    }

    /** @param array<string, mixed> $body */
    public function deleteReview(array $body): never
    {
        Response::requireMethod('POST');
        $this->auth->requireAdminCsrf($body);

        $id = (int) ($body['id'] ?? 0);
        if ($id <= 0) {
            Response::err('Valid review ID is required.');
        }
        $stmt = $this->db->prepare('DELETE FROM saylo_reviews WHERE id = ?');
        $stmt->execute([$id]);
        Response::ok(['deleted' => $stmt->rowCount()]);
    }

    // ─────────── TESTIMONIALS ───────────

    public function getTestimonials(): never
    {
        Response::requireMethod('GET');
        $this->auth->requireAdmin();

        $rows = $this->db->query('SELECT * FROM saylo_testimonials ORDER BY created_at DESC')
            ->fetchAll(PDO::FETCH_ASSOC);
        Response::ok($rows);
    }

    /** @param array<string, mixed> $body */
    public function saveTestimonial(array $body): never
    {
        Response::requireMethod('POST');
        $this->auth->requireAdminCsrf($body);

        $id = (int) ($body['id'] ?? 0);
        $name = Response::cleanString($body['name'] ?? '', 100);
        $city = Response::cleanString($body['loc'] ?? $body['city'] ?? '', 100);
        $videoRaw = Response::cleanString($body['ytid'] ?? $body['video_url'] ?? '', 500);
        $ytId = Response::extractYoutubeId($videoRaw);
        $videoUrl = $ytId !== '' ? 'https://youtu.be/' . $ytId : Response::cleanUrl($videoRaw, false);
        $text = Response::cleanString($body['text'] ?? '', 1000);
        $stars = max(1, min(5, (int) ($body['stars'] ?? 5)));
        $status = in_array($body['status'] ?? 'active', ['active', 'inactive', 'approved'], true) ? (string) $body['status'] : 'active';

        if ($name === '') {
            Response::err('Name is required.');
        }

        if ($id > 0) {
            $stmt = $this->db->prepare(
                'UPDATE saylo_testimonials SET name = ?, city = ?, video_url = ?, text = ?, stars = ?, status = ? WHERE id = ?'
            );
            $stmt->execute([$name, $city, $videoUrl, $text, $stars, $status, $id]);
        } else {
            $stmt = $this->db->prepare(
                'INSERT INTO saylo_testimonials (name, city, video_url, text, stars, status) VALUES (?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([$name, $city, $videoUrl, $text, $stars, $status]);
            $id = (int) $this->db->lastInsertId();
        }
        Response::ok(['id' => $id]);
    }

    /** @param array<string, mixed> $body */
    public function deleteTestimonial(array $body): never
    {
        Response::requireMethod('POST');
        $this->auth->requireAdminCsrf($body);

        $id = (int) ($body['id'] ?? 0);
        if ($id <= 0) {
            Response::err('Valid testimonial ID is required.');
        }
        $stmt = $this->db->prepare('DELETE FROM saylo_testimonials WHERE id = ?');
        $stmt->execute([$id]);
        Response::ok(['deleted' => $stmt->rowCount()]);
    }

    // ─────────── DASHBOARD ───────────

    public function dashboardStats(): never
    {
        Response::requireMethod('GET');
        $this->auth->requireAdmin();

        $orders = (int) $this->db->query('SELECT COUNT(*) FROM saylo_orders')->fetchColumn();
        $customers = (int) $this->db->query('SELECT COUNT(DISTINCT phone) FROM saylo_orders')->fetchColumn();
        $products = (int) $this->db->query("SELECT COUNT(*) FROM saylo_products WHERE status = 'active'")->fetchColumn();
        $enquiries = (int) $this->db->query('SELECT COUNT(*) FROM saylo_enquiries')->fetchColumn();
        $reviews = (int) $this->db->query('SELECT COUNT(*) FROM saylo_reviews')->fetchColumn();
        $recent = $this->db->query(
            'SELECT name, name AS customer_name, product, quantity, created_at FROM saylo_orders ORDER BY created_at DESC LIMIT 5'
        )->fetchAll(PDO::FETCH_ASSOC);
        $top = $this->db->query(
            'SELECT product, COUNT(*) AS cnt FROM saylo_orders GROUP BY product ORDER BY cnt DESC LIMIT 5'
        )->fetchAll(PDO::FETCH_ASSOC);

        Response::ok(compact('orders', 'customers', 'products', 'enquiries', 'reviews', 'recent', 'top'));
    }

    private function syncProductsJsonFile(): void
    {
        $rows = $this->db->query('SELECT * FROM saylo_products ORDER BY created_at ASC')->fetchAll(PDO::FETCH_ASSOC);
        $export = array_map(static function (array $p): array {
            $banners = json_decode((string) ($p['banners'] ?? '[]'), true);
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
                'banners' => is_array($banners) ? $banners : [],
            ];
        }, $rows);

        $file = (string) $this->config['products_json'];
        if (is_dir(dirname($file))) {
            @file_put_contents($file, json_encode($export, JSON_UNESCAPED_UNICODE), LOCK_EX);
        }
    }
}
