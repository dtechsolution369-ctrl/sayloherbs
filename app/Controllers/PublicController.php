<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\Logger;
use App\Helpers\RateLimiter;
use App\Helpers\Response;
use App\Services\ImageOptimizationService;
use App\Services\SchemaInspector;
use App\Services\SettingsService;
use PDO;
use PDOException;
use Throwable;

/**
 * Handles public (unauthenticated) storefront endpoints.
 * MySQL is the authoritative source of truth for all business submissions.
 */
class PublicController
{
    private const ORDER_ALLOWED_QTY_MAX = 999;
    private const ORDER_MAX_LINES = 25;

    private PDO $db;
    private SettingsService $settings;
    /** @var array<string, mixed> */
    private array $config;
    private RateLimiter $limiter;

    /** @param array<string, mixed> $config */
    public function __construct(PDO $db, SettingsService $settings, array $config)
    {
        $this->db = $db;
        $this->settings = $settings;
        $this->config = $config;
        $this->limiter = new RateLimiter((string) ($config['logs_dir'] ?? dirname(__DIR__, 2) . '/storage/logs'));
    }

    public function publicData(): never
    {
        Response::requireMethod('GET');

        // Fetch all public settings in 1 query (never includes admin_password or backup_email)
        $rawSettings = $this->settings->getMany([
            'announcement', 'wa_number', 'brand_name', 'tagline',
            'yt_url', 'fb_url', 'ig_url', 'tw_url', 'email',
            'logo_url', 'hero_banners', 'yt_videos', 'about_us', 'wa_chat',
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
        $about = $decodeJson($rawSettings['about_us'] ?? '{}');
        $waChat = $decodeJson($rawSettings['wa_chat'] ?? '{}');

        $prods = $this->db->query(
            "SELECT id, name, cat, price, mrp, icon, main_img, description, about,
                    how_to_use, ingredients, benefits, status, rating, banners, created_at
             FROM saylo_products
             WHERE status = 'active'
             ORDER BY created_at ASC"
        )->fetchAll(PDO::FETCH_ASSOC);

        $prodNameById = [];
        foreach ($prods as &$p) {
            $decoded = json_decode((string) ($p['banners'] ?? '[]'), true);
            $p['banners'] = is_array($decoded) ? $decoded : [];
            $prodNameById[(string) $p['id']] = (string) $p['name'];
        }
        unset($p);

        $hasReviewCity = SchemaInspector::hasColumn($this->db, 'saylo_reviews', 'city');
        $reviewCitySel = $hasReviewCity ? 'r.city,' : '';
        $rawReviews = $this->db->query(
            "SELECT r.id, r.product_id, r.name, {$reviewCitySel} r.rating, r.review, r.status, r.created_at
             FROM saylo_reviews r
             WHERE r.status = 'approved'
             ORDER BY r.created_at DESC
             LIMIT 50"
        )->fetchAll(PDO::FETCH_ASSOC);

        // Compute exact summary stats over ALL approved reviews (not capped at 50)
        $distRows = $this->db->query(
            "SELECT rating, COUNT(*) AS cnt
             FROM saylo_reviews
             WHERE status = 'approved'
             GROUP BY rating"
        )->fetchAll(PDO::FETCH_ASSOC);
        $dist = [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0];
        $revCount = 0;
        $revSum = 0;
        foreach ($distRows as $dr) {
            $st = max(1, min(5, (int) ($dr['rating'] ?? 5)));
            $c = (int) ($dr['cnt'] ?? 0);
            $dist[$st] += $c;
            $revCount += $c;
            $revSum += ($st * $c);
        }
        $reviewSummary = [
            'count' => $revCount,
            'average' => $revCount > 0 ? round($revSum / $revCount, 1) : 0.0,
            'distribution' => $dist,
        ];

        $reviews = array_map(static function (array $r) use ($prodNameById, $hasReviewCity): array {
            $pid = $r['product_id'] !== null && $r['product_id'] !== '' ? (string) $r['product_id'] : null;
            return [
                'id' => (int) $r['id'],
                'product_id' => $pid,
                'product_name' => ($pid !== null && isset($prodNameById[$pid])) ? $prodNameById[$pid] : '',
                'name' => (string) ($r['name'] ?? ''),
                'customer_name' => (string) ($r['name'] ?? ''),
                'city' => $hasReviewCity ? (string) ($r['city'] ?? '') : '',
                'rating' => max(1, min(5, (int) ($r['rating'] ?? 5))),
                'stars' => max(1, min(5, (int) ($r['rating'] ?? 5))),
                'review' => (string) ($r['review'] ?? ''),
                'review_text' => (string) ($r['review'] ?? ''),
                'status' => (string) ($r['status'] ?? 'approved'),
                'created_at' => (string) ($r['created_at'] ?? ''),
            ];
        }, $rawReviews);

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
            'about' => $about,
            'wa_chat' => $waChat,
            'social' => ['yt' => $yt, 'fb' => $fb, 'ig' => $ig, 'tw' => $tw, 'email' => $email],
            'yt_videos' => $ytVideos,
            'products' => $prods,
            'reviews' => $reviews,
            'review_summary' => $reviewSummary,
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
    public function saveReview(array $body): never
    {
        Response::requireMethod('POST');

        $rlMax = (int) ($this->config['review_rl_max'] ?? 10);
        if (!$this->limiter->hit('review', $rlMax, 600)) {
            Response::err('Too many review submissions. Please wait a few minutes and try again.', 429);
        }

        $name = Response::cleanString($body['name'] ?? $body['customer_name'] ?? '', 150);
        $city = Response::cleanString($body['city'] ?? '', 100);
        $ratingRaw = $body['rating'] ?? $body['stars'] ?? null;
        $rating = is_numeric($ratingRaw) ? (int) $ratingRaw : 0;
        $reviewText = Response::cleanString($body['review'] ?? $body['text'] ?? '', 2000);
        $rawProdId = Response::cleanString($body['product_id'] ?? '', 50);

        if ($name === '' || mb_strlen($name, 'UTF-8') < 2) {
            Response::err('Please enter your name (at least 2 characters).', 400);
        }
        if ($rating < 1 || $rating > 5) {
            Response::err('Please select a star rating between 1 and 5.', 400);
        }
        if (mb_strlen($reviewText, 'UTF-8') < 15) {
            Response::err('Please write at least 15 characters in your review.', 400);
        }

        $productId = null;
        if ($rawProdId !== '') {
            if (!preg_match('/^[a-zA-Z0-9_-]+$/', $rawProdId)) {
                Response::err('Invalid product selection.', 400);
            }
            $chk = $this->db->prepare("SELECT id FROM saylo_products WHERE id = ? AND status = 'active' LIMIT 1");
            $chk->execute([$rawProdId]);
            $found = $chk->fetchColumn();
            if ($found === false) {
                Response::err('Selected product is unavailable.', 400);
            }
            $productId = (string) $found;
            if (!ctype_digit($productId)) {
                $colInfo = $this->db->query("SHOW COLUMNS FROM `saylo_reviews` LIKE 'product_id'")->fetch(PDO::FETCH_ASSOC);
                $colType = strtolower((string) ($colInfo['Type'] ?? 'int'));
                if (!str_contains($colType, 'char') && !str_contains($colType, 'text')) {
                    Response::err('Product-specific reviews require Migration 003 (saylo_reviews.product_id VARCHAR(50)).', 409);
                }
            }
        }

        // Prevent accidental duplicate submissions within 5 minutes
        $dupStmt = $this->db->prepare(
            'SELECT id FROM saylo_reviews
             WHERE name = ? AND review = ? AND created_at >= (NOW() - INTERVAL 5 MINUTE)
             LIMIT 1'
        );
        $dupStmt->execute([$name, $reviewText]);
        if ($dupStmt->fetchColumn() !== false) {
            Response::err('This review was already submitted recently. Please wait before submitting again.', 409);
        }

        // Always force pending moderation — public callers can never self-approve or mark verified
        $hasCity = SchemaInspector::hasColumn($this->db, 'saylo_reviews', 'city');
        if ($hasCity) {
            $stmt = $this->db->prepare(
                "INSERT INTO saylo_reviews (product_id, name, city, rating, review, status)
                 VALUES (?, ?, ?, ?, ?, 'pending')"
            );
            $stmt->execute([$productId, $name, $city !== '' ? $city : null, $rating, $reviewText]);
        } else {
            $stmt = $this->db->prepare(
                "INSERT INTO saylo_reviews (product_id, name, rating, review, status)
                 VALUES (?, ?, ?, ?, 'pending')"
            );
            $stmt->execute([$productId, $name, $rating, $reviewText]);
        }
        $id = (int) $this->db->lastInsertId();

        Logger::info('Public review submitted (pending moderation)', [
            'review_id' => $id,
            'has_product' => $productId !== null,
            'rating' => $rating,
        ]);

        Response::ok([
            'id' => $id,
            'status' => 'pending',
            'product_id' => $productId,
            'city_persisted' => $hasCity,
            'message' => 'Thank you! Your review has been submitted and is awaiting admin approval.',
        ], 201);
    }

    /** @param array<string, mixed> $body */
    public function saveOrder(array $body): never
    {
        Response::requireMethod('POST');

        $rlMax = (int) ($this->config['order_rl_max'] ?? 15);
        if (!$this->limiter->hit('order', $rlMax, 600)) {
            Response::err('Too many order requests. Please wait a few minutes and try again.', 429);
        }

        $name = Response::cleanString($body['name'] ?? '', 200);
        $rawPhone = Response::cleanString($body['phone'] ?? '', 25);
        $normPhone = SchemaInspector::normalizePhone($rawPhone);
        $email = Response::cleanString($body['email'] ?? '', 255);
        $city = Response::cleanString($body['city'] ?? '', 100);
        $state = Response::cleanString($body['state'] ?? '', 100);
        $pincode = preg_replace('/\D+/', '', Response::cleanString($body['pincode'] ?? '', 10)) ?? '';
        $address = Response::cleanString($body['address'] ?? '', 500);
        $note = Response::cleanString($body['note'] ?? $body['notes'] ?? '', 500);
        $idemKeyRaw = Response::cleanString($body['idempotency_key'] ?? '', 64);
        $idemKey = ($idemKeyRaw !== '' && preg_match('/^[a-zA-Z0-9_-]{8,64}$/', $idemKeyRaw)) ? $idemKeyRaw : '';

        if ($name === '' || mb_strlen($name, 'UTF-8') < 2) {
            Response::err('Please enter a valid customer name.', 400);
        }
        if (strlen($normPhone) < 10 || strlen($normPhone) > 15) {
            Response::err('Please enter a valid 10-digit mobile number.', 400);
        }
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            Response::err('Please enter a valid email address.', 400);
        }
        if ($pincode !== '' && strlen($pincode) !== 6) {
            Response::err('Pincode must be 6 digits.', 400);
        }
        if ($address === '' || mb_strlen($address, 'UTF-8') < 5) {
            Response::err('Please enter a valid delivery address.', 400);
        }

        // Check DB-level idempotency when Migration 005 columns exist
        $hasOrderRef = SchemaInspector::hasColumn($this->db, 'saylo_orders', 'order_ref');
        $hasEmail = SchemaInspector::hasColumn($this->db, 'saylo_orders', 'email');
        $hasItemsJson = SchemaInspector::hasColumn($this->db, 'saylo_orders', 'items_json');
        $hasNotes = SchemaInspector::hasColumn($this->db, 'saylo_orders', 'notes');
        $hasIdem = SchemaInspector::hasColumn($this->db, 'saylo_orders', 'idempotency_key');

        if ($hasIdem && $idemKey !== '') {
            $exStmt = $this->db->prepare('SELECT id, order_ref, total, status FROM saylo_orders WHERE idempotency_key = ? LIMIT 1');
            $exStmt->execute([$idemKey]);
            $existing = $exStmt->fetch(PDO::FETCH_ASSOC);
            if ($existing !== false) {
                $wa = $this->settings->get('wa_number', '919822966574') ?? '919822966574';
                Response::ok([
                    'id' => (int) $existing['id'],
                    'order_ref' => (string) ($existing['order_ref'] ?: ('SH-' . $existing['id'])),
                    'total' => (float) ($existing['total'] ?? 0),
                    'status' => (string) ($existing['status'] ?? 'pending'),
                    'duplicate' => true,
                    'wa_number' => $wa,
                ], 200);
            }
        }

        // Resolve requested line items STRICTLY against active saylo_products (never trust client price/total!)
        $rawItems = [];
        if (isset($body['items']) && is_array($body['items']) && count($body['items']) > 0) {
            if (count($body['items']) > self::ORDER_MAX_LINES) {
                Response::err('Too many items in a single order (max 25 lines).', 400);
            }
            $rawItems = $body['items'];
        } else {
            $singleId = Response::cleanString($body['product_id'] ?? '', 50);
            $singleName = Response::cleanString($body['product'] ?? '', 255);
            $qtyRaw = Response::cleanString($body['qty'] ?? $body['quantity'] ?? '1', 30);
            $qtyVal = (int) (preg_replace('/\D+/', '', $qtyRaw) ?: 1);
            if ($singleId === '' && $singleName === '') {
                Response::err('Please select at least one product.', 400);
            }
            $rawItems[] = ['product_id' => $singleId, 'product' => $singleName, 'qty' => $qtyVal];
        }

        $mergedLines = [];
        $lineOrder = [];
        foreach ($rawItems as $item) {
            if (!is_array($item)) {
                Response::err('Invalid cart item entry.', 400);
            }
            $pid = Response::cleanString($item['product_id'] ?? $item['id'] ?? '', 50);
            $pName = Response::cleanString($item['product'] ?? $item['name'] ?? '', 255);
            $qtyRaw = $item['qty'] ?? $item['quantity'] ?? 0;
            if (!is_numeric($qtyRaw) && is_string($qtyRaw)) {
                $qtyDigits = preg_replace('/\D+/', '', $qtyRaw) ?? '';
                $qty = $qtyDigits !== '' ? (int) $qtyDigits : 0;
            } else {
                $qty = (int) $qtyRaw;
            }
            if ($qty < 1 || $qty > self::ORDER_ALLOWED_QTY_MAX) {
                Response::err('Each item quantity must be between 1 and ' . self::ORDER_ALLOWED_QTY_MAX . '.', 400);
            }

            if ($pid !== '') {
                if (!preg_match('/^[a-zA-Z0-9_-]+$/', $pid)) {
                    Response::err('Invalid product ID.', 400);
                }
                $stmt = $this->db->prepare("SELECT id, name, price FROM saylo_products WHERE id = ? AND status = 'active' LIMIT 1");
                $stmt->execute([$pid]);
                $prodRow = $stmt->fetch(PDO::FETCH_ASSOC);
            } elseif ($pName !== '') {
                $stmt = $this->db->prepare("SELECT id, name, price FROM saylo_products WHERE name = ? AND status = 'active' LIMIT 1");
                $stmt->execute([$pName]);
                $prodRow = $stmt->fetch(PDO::FETCH_ASSOC);
            } else {
                $prodRow = false;
            }

            if ($prodRow === false) {
                Response::err('One or more requested products are unavailable or inactive.', 400);
            }

            $authId = (string) $prodRow['id'];
            if (!isset($mergedLines[$authId])) {
                $mergedLines[$authId] = [
                    'product_id' => $authId,
                    'name' => (string) $prodRow['name'],
                    'unit_price' => round((float) $prodRow['price'], 2),
                    'qty' => 0,
                    'line_total' => 0.0,
                ];
                $lineOrder[] = $authId;
            }
            $mergedLines[$authId]['qty'] += $qty;
            if ($mergedLines[$authId]['qty'] > self::ORDER_ALLOWED_QTY_MAX) {
                Response::err('Combined quantity for a product cannot exceed ' . self::ORDER_ALLOWED_QTY_MAX . '.', 400);
            }
        }

        $validatedItems = [];
        $serverTotal = 0.0;
        $totalQty = 0;
        foreach ($lineOrder as $lid) {
            $line = $mergedLines[$lid];
            $line['line_total'] = round($line['unit_price'] * $line['qty'], 2);
            $serverTotal += $line['line_total'];
            $totalQty += $line['qty'];
            $validatedItems[] = $line;
        }
        $serverTotal = round($serverTotal, 2);

        $productSummary = count($validatedItems) === 1
            ? $validatedItems[0]['name']
            : implode(', ', array_map(static fn (array $l): string => $l['name'] . ' ×' . $l['qty'], $validatedItems));
        if (mb_strlen($productSummary, 'UTF-8') > 250) {
            $productSummary = mb_substr($productSummary, 0, 247, 'UTF-8') . '...';
        }

        $addrParts = [$address];
        if ($city !== '') {
            $addrParts[] = 'City: ' . $city;
        }
        if ($state !== '') {
            $addrParts[] = 'State: ' . $state;
        }
        if ($pincode !== '') {
            $addrParts[] = 'PIN: ' . $pincode;
        }
        if ($email !== '' && !$hasEmail) {
            $addrParts[] = 'Email: ' . $email;
        }
        if ($note !== '' && !$hasNotes) {
            $addrParts[] = 'Note: ' . $note;
        }
        $fullAddress = implode(' | ', $addrParts);

        // Short-window duplicate check when idempotency column is not present yet
        if (!$hasIdem) {
            $dup = $this->db->prepare(
                'SELECT id FROM saylo_orders
                 WHERE phone = ? AND product = ? AND quantity = ? AND total = ?
                   AND created_at >= (NOW() - INTERVAL 2 MINUTE)
                 LIMIT 1'
            );
            $dup->execute([$normPhone, $productSummary, $totalQty, $serverTotal]);
            if ($dup->fetchColumn() !== false) {
                Response::err('A similar order was just submitted. Please check before ordering again.', 409);
            }
        }

        $generatedRef = 'SH-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
        $itemsJson = json_encode($validatedItems, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]';

        $cols = ['name', 'phone', 'address', 'product', 'quantity', 'total', 'status'];
        $vals = [$name, $normPhone, $fullAddress, $productSummary, $totalQty, $serverTotal, 'pending'];
        if ($hasOrderRef) {
            $cols[] = 'order_ref';
            $vals[] = $generatedRef;
        }
        if ($hasEmail) {
            $cols[] = 'email';
            $vals[] = $email !== '' ? $email : null;
        }
        if ($hasItemsJson) {
            $cols[] = 'items_json';
            $vals[] = $itemsJson;
        }
        if ($hasNotes) {
            $cols[] = 'notes';
            $vals[] = $note !== '' ? $note : null;
        }
        if ($hasIdem && $idemKey !== '') {
            $cols[] = 'idempotency_key';
            $vals[] = $idemKey;
        }

        $colSql = implode(', ', array_map(static fn (string $c): string => "`{$c}`", $cols));
        $phSql = implode(', ', array_fill(0, count($cols), '?'));

        $finalRef = $generatedRef;
        $id = 0;
        $inserted = false;
        for ($attempt = 0; $attempt < 3 && !$inserted; $attempt++) {
            try {
                $this->db->beginTransaction();
                $stmt = $this->db->prepare("INSERT INTO saylo_orders ({$colSql}) VALUES ({$phSql})");
                $stmt->execute($vals);
                $id = (int) $this->db->lastInsertId();
                $this->db->commit();
                $inserted = true;
            } catch (PDOException $e) {
                if ($this->db->inTransaction()) {
                    $this->db->rollBack();
                }
                $mysqlErr = (int) ($e->errorInfo[1] ?? 0);
                if ($mysqlErr === 1062 && $hasIdem && $idemKey !== '') {
                    $exStmt = $this->db->prepare('SELECT id, order_ref, total, status FROM saylo_orders WHERE idempotency_key = ? LIMIT 1');
                    $exStmt->execute([$idemKey]);
                    $existing = $exStmt->fetch(PDO::FETCH_ASSOC);
                    if ($existing !== false) {
                        $wa = $this->settings->get('wa_number', '919822966574') ?? '919822966574';
                        Response::ok([
                            'id' => (int) $existing['id'],
                            'order_ref' => (string) ($existing['order_ref'] ?: ('SH-' . $existing['id'])),
                            'total' => (float) ($existing['total'] ?? 0),
                            'status' => (string) ($existing['status'] ?? 'pending'),
                            'duplicate' => true,
                            'wa_number' => $wa,
                        ], 200);
                    }
                }
                if ($mysqlErr === 1062 && $hasOrderRef && str_contains($e->getMessage(), 'idx_saylo_orders_ref') && $attempt < 2) {
                    $finalRef = 'SH-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
                    $refIdx = array_search('order_ref', $cols, true);
                    if ($refIdx !== false) {
                        $vals[$refIdx] = $finalRef;
                    }
                    continue;
                }
                Logger::error('Order creation failed', ['sqlstate' => $e->getCode(), 'errno' => $mysqlErr]);
                Response::err('Unable to save order right now. Please try again.', 500);
            } catch (Throwable $e) {
                if ($this->db->inTransaction()) {
                    $this->db->rollBack();
                }
                Logger::error('Order creation failed', ['type' => get_class($e)]);
                Response::err('Unable to save order right now. Please try again.', 500);
            }
        }
        if (!$inserted) {
            Response::err('Unable to save order right now. Please try again.', 500);
        }

        $finalRef = $hasOrderRef ? $finalRef : ('SH-' . $id);
        $waNum = preg_replace('/\D+/', '', (string) ($this->settings->get('wa_number', '919822966574') ?? '919822966574')) ?: '919822966574';

        $msgLines = [
            'NEW ORDER — Saylo Herbs India',
            'Order Ref: ' . $finalRef,
            'Name: ' . $name,
            'Mobile: ' . $normPhone,
        ];
        if ($email !== '') {
            $msgLines[] = 'Email: ' . $email;
        }
        $msgLines[] = '';
        $msgLines[] = 'Items:';
        foreach ($validatedItems as $line) {
            $msgLines[] = '- ' . $line['name'] . ' × ' . $line['qty'] . ' = Rs.' . number_format($line['line_total'], 2, '.', '');
        }
        $msgLines[] = 'Estimated Total: Rs.' . number_format($serverTotal, 2, '.', '');
        $msgLines[] = 'Address: ' . $address . ($city !== '' ? ', ' . $city : '') . ($state !== '' ? ', ' . $state : '') . ($pincode !== '' ? ' - ' . $pincode : '');
        if ($note !== '') {
            $msgLines[] = 'Note: ' . $note;
        }
        $msgLines[] = '';
        $msgLines[] = 'Status: Pending confirmation (no online payment received).';

        $waUrl = 'https://wa.me/' . $waNum . '?text=' . rawurlencode(implode("\n", $msgLines));

        Logger::info('Public order saved', ['order_id' => $id, 'ref' => $finalRef, 'lines' => count($validatedItems), 'qty' => $totalQty, 'total' => $serverTotal]);
        Response::ok([
            'id' => $id,
            'order_ref' => $finalRef,
            'items' => $validatedItems,
            'quantity' => $totalQty,
            'subtotal' => $serverTotal,
            'total' => $serverTotal,
            'status' => 'pending',
            'wa_number' => $waNum,
            'wa_url' => $waUrl,
        ], 201);
    }

    /** @param array<string, mixed> $body */
    public function saveEnquiry(array $body): never
    {
        Response::requireMethod('POST');

        $rlMax = (int) ($this->config['enquiry_rl_max'] ?? 15);
        if (!$this->limiter->hit('enquiry', $rlMax, 600)) {
            Response::err('Too many enquiry submissions. Please wait a few minutes and try again.', 429);
        }

        $name = Response::cleanString($body['name'] ?? '', 200);
        $businessName = Response::cleanString($body['business_name'] ?? '', 200);
        $rawPhone = Response::cleanString($body['phone'] ?? '', 25);
        $normPhone = SchemaInspector::normalizePhone($rawPhone);
        $email = Response::cleanString($body['email'] ?? '', 255);
        $city = Response::cleanString($body['city'] ?? '', 100);
        $type = Response::cleanString($body['type'] ?? 'General', 100) ?: 'General';
        $subject = Response::cleanString($body['subject'] ?? '', 200);
        $interest = Response::cleanString($body['interest'] ?? '', 200);
        $msg = Response::cleanString($body['msg'] ?? $body['message'] ?? '', 1500);
        $idemKeyRaw = Response::cleanString($body['idempotency_key'] ?? '', 64);
        $idemKey = ($idemKeyRaw !== '' && preg_match('/^[a-zA-Z0-9_-]{8,64}$/', $idemKeyRaw)) ? $idemKeyRaw : '';

        $allowedTypes = ['Distributorship', 'Franchise', 'Wholesale', 'Contact', 'General'];
        if (!in_array($type, $allowedTypes, true)) {
            $type = 'General';
        }

        if ($name === '' || mb_strlen($name, 'UTF-8') < 2) {
            Response::err('Please enter your name.', 400);
        }
        if ($type === 'Contact') {
            if ($normPhone === '' && $email === '') {
                Response::err('Please provide a 10-digit phone number or valid email address.', 400);
            }
            if ($normPhone !== '' && strlen($normPhone) < 10) {
                Response::err('Phone number must contain at least 10 digits.', 400);
            }
            if ($msg === '' || mb_strlen($msg, 'UTF-8') < 5) {
                Response::err('Please enter your message.', 400);
            }
        } else {
            if (strlen($normPhone) < 10) {
                Response::err('Valid name and 10-digit phone are required.', 400);
            }
        }
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            Response::err('Please enter a valid email address.', 400);
        }

        $hasRef = SchemaInspector::hasColumn($this->db, 'saylo_enquiries', 'enquiry_ref');
        $hasBiz = SchemaInspector::hasColumn($this->db, 'saylo_enquiries', 'business_name');
        $hasEmail = SchemaInspector::hasColumn($this->db, 'saylo_enquiries', 'email');
        $hasSubject = SchemaInspector::hasColumn($this->db, 'saylo_enquiries', 'subject');
        $hasInterest = SchemaInspector::hasColumn($this->db, 'saylo_enquiries', 'interest');
        $hasIdem = SchemaInspector::hasColumn($this->db, 'saylo_enquiries', 'idempotency_key');

        if ($hasIdem && $idemKey !== '') {
            $exStmt = $this->db->prepare('SELECT id, enquiry_ref, status FROM saylo_enquiries WHERE idempotency_key = ? LIMIT 1');
            $exStmt->execute([$idemKey]);
            $existing = $exStmt->fetch(PDO::FETCH_ASSOC);
            if ($existing !== false) {
                Response::ok([
                    'id' => (int) $existing['id'],
                    'enquiry_ref' => (string) ($existing['enquiry_ref'] ?: ('ENQ-' . $existing['id'])),
                    'status' => (string) ($existing['status'] ?? 'new'),
                    'duplicate' => true,
                ], 200);
            }
        }

        // Preserve extra context neatly inside message before Migration 005 adds structured columns
        $composedParts = [];
        if ($businessName !== '' && !$hasBiz) {
            $composedParts[] = 'Business: ' . $businessName;
        }
        if ($email !== '' && !$hasEmail) {
            $composedParts[] = 'Email: ' . $email;
        }
        if ($subject !== '' && !$hasSubject) {
            $composedParts[] = 'Subject: ' . $subject;
        }
        if ($interest !== '' && !$hasInterest) {
            $composedParts[] = 'Interest: ' . $interest;
        }
        if ($msg !== '') {
            $composedParts[] = $msg;
        }
        $storedMsg = implode(' | ', $composedParts);

        // Short-window dedupe guard
        if (!$hasIdem) {
            $dup = $this->db->prepare(
                'SELECT id FROM saylo_enquiries
                 WHERE name = ? AND phone = ? AND type = ? AND message = ?
                   AND created_at >= (NOW() - INTERVAL 2 MINUTE)
                 LIMIT 1'
            );
            $dup->execute([$name, $normPhone, $type, $storedMsg]);
            if ($dup->fetchColumn() !== false) {
                Response::err('This enquiry was already submitted recently.', 409);
            }
        }

        $generatedRef = ($type === 'Contact' ? 'CNT-' : 'ENQ-') . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
        $cols = ['name', 'phone', 'city', 'type', 'message', 'status'];
        $vals = [$name, $normPhone, $city, $type, $storedMsg, 'new'];
        if ($hasRef) {
            $cols[] = 'enquiry_ref';
            $vals[] = $generatedRef;
        }
        if ($hasBiz) {
            $cols[] = 'business_name';
            $vals[] = $businessName !== '' ? $businessName : null;
        }
        if ($hasEmail) {
            $cols[] = 'email';
            $vals[] = $email !== '' ? $email : null;
        }
        if ($hasSubject) {
            $cols[] = 'subject';
            $vals[] = $subject !== '' ? $subject : null;
        }
        if ($hasInterest) {
            $cols[] = 'interest';
            $vals[] = $interest !== '' ? $interest : null;
        }
        if ($hasIdem && $idemKey !== '') {
            $cols[] = 'idempotency_key';
            $vals[] = $idemKey;
        }

        $colSql = implode(', ', array_map(static fn (string $c): string => "`{$c}`", $cols));
        $phSql = implode(', ', array_fill(0, count($cols), '?'));
        $finalRef = $generatedRef;
        $id = 0;
        $inserted = false;
        for ($attempt = 0; $attempt < 3 && !$inserted; $attempt++) {
            try {
                $stmt = $this->db->prepare("INSERT INTO saylo_enquiries ({$colSql}) VALUES ({$phSql})");
                $stmt->execute($vals);
                $id = (int) $this->db->lastInsertId();
                $inserted = true;
            } catch (PDOException $e) {
                $mysqlErr = (int) ($e->errorInfo[1] ?? 0);
                if ($mysqlErr === 1062 && $hasIdem && $idemKey !== '') {
                    $exStmt = $this->db->prepare('SELECT id, enquiry_ref, status FROM saylo_enquiries WHERE idempotency_key = ? LIMIT 1');
                    $exStmt->execute([$idemKey]);
                    $existing = $exStmt->fetch(PDO::FETCH_ASSOC);
                    if ($existing !== false) {
                        Response::ok([
                            'id' => (int) $existing['id'],
                            'enquiry_ref' => (string) ($existing['enquiry_ref'] ?: ('ENQ-' . $existing['id'])),
                            'status' => (string) ($existing['status'] ?? 'new'),
                            'duplicate' => true,
                        ], 200);
                    }
                }
                if ($mysqlErr === 1062 && $hasRef && str_contains($e->getMessage(), 'idx_saylo_enquiries_ref') && $attempt < 2) {
                    $finalRef = ($type === 'Contact' ? 'CNT-' : 'ENQ-') . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
                    $refIdx = array_search('enquiry_ref', $cols, true);
                    if ($refIdx !== false) {
                        $vals[$refIdx] = $finalRef;
                    }
                    continue;
                }
                Logger::error('Enquiry creation failed', ['sqlstate' => $e->getCode(), 'errno' => $mysqlErr]);
                Response::err('Unable to save your enquiry right now. Please try again.', 500);
            }
        }
        if (!$inserted) {
            Response::err('Unable to save your enquiry right now. Please try again.', 500);
        }
        $finalRef = $hasRef ? $finalRef : (($type === 'Contact' ? 'CNT-' : 'ENQ-') . $id);

        $waNum = preg_replace('/\D+/', '', (string) ($this->settings->get('wa_number', '919822966574') ?? '919822966574')) ?: '919822966574';
        $waText = $type . " Enquiry — Saylo Herbs India\nRef: {$finalRef}\nName: {$name}"
            . ($businessName !== '' ? "\nBusiness: {$businessName}" : '')
            . ($normPhone !== '' ? "\nMobile: {$normPhone}" : '')
            . ($email !== '' ? "\nEmail: {$email}" : '')
            . ($city !== '' ? "\nCity: {$city}" : '')
            . ($subject !== '' ? "\nSubject: {$subject}" : '')
            . ($interest !== '' ? "\nInterest: {$interest}" : '')
            . ($msg !== '' ? "\nMessage: {$msg}" : '');

        Logger::info('Public enquiry saved', ['enquiry_id' => $id, 'ref' => $finalRef, 'type' => $type]);
        Response::ok([
            'id' => $id,
            'enquiry_ref' => $finalRef,
            'type' => $type,
            'status' => 'new',
            'wa_url' => 'https://wa.me/' . $waNum . '?text=' . rawurlencode($waText),
            'message' => 'Your submission has been saved successfully (Ref: ' . $finalRef . '). No email was sent automatically.',
        ], 201);
    }

    /** @param array<string, mixed> $body */
    public function subscribeNewsletter(array $body): never
    {
        Response::requireMethod('POST');

        $rlMax = (int) ($this->config['newsletter_rl_max'] ?? 15);
        if (!$this->limiter->hit('newsletter', $rlMax, 600)) {
            Response::err('Too many requests. Please wait a few minutes and try again.', 429);
        }

        $email = strtolower(Response::cleanString($body['email'] ?? '', 255));
        $consent = !empty($body['consent']);
        $source = Response::cleanString($body['source'] ?? 'website_footer', 50) ?: 'website_footer';

        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            Response::err('Please enter a valid email address.', 400);
        }
        if (!$consent) {
            Response::err('Please confirm consent to subscribe to updates.', 400);
        }

        if (!SchemaInspector::hasTable($this->db, 'saylo_subscribers')) {
            Logger::warning('Newsletter subscription blocked: saylo_subscribers table unavailable');
            Response::err('Newsletter storage is temporarily unavailable. Your email was not saved.', 503);
        }

        $exStmt = $this->db->prepare('SELECT id, status, unsubscribe_token FROM saylo_subscribers WHERE email = ? LIMIT 1');
        $exStmt->execute([$email]);
        $existing = $exStmt->fetch(PDO::FETCH_ASSOC);

        if ($existing !== false) {
            if (($existing['status'] ?? '') === 'subscribed') {
                Response::ok([
                    'id' => (int) $existing['id'],
                    'status' => 'subscribed',
                    'already_subscribed' => true,
                    'message' => 'This email address is already subscribed.',
                ], 200);
            }
            $newToken = bin2hex(random_bytes(24));
            $upd = $this->db->prepare(
                "UPDATE saylo_subscribers
                 SET status = 'subscribed', consent = 1, unsubscribe_token = ?, subscribed_at = NOW(), unsubscribed_at = NULL
                 WHERE id = ?"
            );
            $upd->execute([$newToken, (int) $existing['id']]);
            Logger::info('Newsletter subscriber reactivated', ['subscriber_id' => (int) $existing['id']]);
            Response::ok([
                'id' => (int) $existing['id'],
                'status' => 'subscribed',
                'reactivated' => true,
                'unsubscribe_token' => $newToken,
                'message' => 'Welcome back! Your email has been resubscribed. No confirmation email was sent (mail disabled locally).',
            ], 200);
        }

        $token = bin2hex(random_bytes(24));
        try {
            $ins = $this->db->prepare(
                "INSERT INTO saylo_subscribers (email, status, consent, source, unsubscribe_token)
                 VALUES (?, 'subscribed', 1, ?, ?)"
            );
            $ins->execute([$email, $source, $token]);
            $id = (int) $this->db->lastInsertId();
        } catch (PDOException $e) {
            $mysqlErr = (int) ($e->errorInfo[1] ?? 0);
            if ($mysqlErr === 1062) {
                $reChk = $this->db->prepare('SELECT id, status FROM saylo_subscribers WHERE email = ? LIMIT 1');
                $reChk->execute([$email]);
                $row = $reChk->fetch(PDO::FETCH_ASSOC);
                if ($row !== false) {
                    Response::ok([
                        'id' => (int) $row['id'],
                        'status' => (string) ($row['status'] ?? 'subscribed'),
                        'already_subscribed' => true,
                        'message' => 'This email address is already subscribed.',
                    ], 200);
                }
            }
            Logger::error('Newsletter subscribe failed', ['sqlstate' => $e->getCode(), 'errno' => $mysqlErr]);
            Response::err('Unable to save subscription right now. Please try again.', 500);
        }

        Logger::info('Newsletter subscriber added', ['subscriber_id' => $id, 'source' => $source]);
        Response::ok([
            'id' => $id,
            'status' => 'subscribed',
            'already_subscribed' => false,
            'unsubscribe_token' => $token,
            'message' => 'Subscribed successfully! No marketing email was sent (mail disabled locally).',
        ], 201);
    }

    /** @param array<string, mixed> $body */
    public function unsubscribeNewsletter(array $body): never
    {
        Response::requireMethod('POST');

        if (!SchemaInspector::hasTable($this->db, 'saylo_subscribers')) {
            Response::err('Newsletter storage is temporarily unavailable.', 503);
        }

        $token = Response::cleanString($body['token'] ?? '', 64);
        if (!preg_match('/^[a-f0-9]{32,64}$/', $token)) {
            Response::err('Invalid unsubscribe token.', 400);
        }

        $stmt = $this->db->prepare(
            "UPDATE saylo_subscribers
             SET status = 'unsubscribed', unsubscribed_at = NOW()
             WHERE unsubscribe_token = ? AND status = 'subscribed'"
        );
        $stmt->execute([$token]);
        if ($stmt->rowCount() === 0) {
            Response::err('Subscription not found or already unsubscribed.', 404);
        }

        Logger::info('Newsletter subscriber unsubscribed via token');
        Response::ok(['status' => 'unsubscribed', 'message' => 'You have been unsubscribed.']);
    }
}
