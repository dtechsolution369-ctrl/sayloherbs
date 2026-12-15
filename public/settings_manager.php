<?php
declare(strict_types=1);

use App\Helpers\Response;
use App\Middleware\Auth;
use App\Services\SettingsService;

$config = require dirname(__DIR__) . '/config/app.php';
require_once dirname(__DIR__) . '/config/database.php';

Response::applySecurityHeaders(false);

$auth = new Auth($config);
$auth->requireAdminPage();

$db = saylo_db();
$settings = new SettingsService($db, $config);

$saved = false;
$error = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!$auth->verifyCsrf()) {
        $error = 'Invalid security token. Please reload and try again.';
    } else {
        try {
            if (isset($_POST['wa_number'])) {
                $wa = preg_replace('/\D+/', '', (string) $_POST['wa_number']) ?? '';
                if ($wa !== '' && strlen($wa) < 10) {
                    throw new RuntimeException('WhatsApp number must contain at least 10 digits.');
                }
                $settings->set('wa_number', $wa);
                $settings->set('whatsapp', $wa);
            }
            if (isset($_POST['email'])) {
                $email = Response::cleanString($_POST['email'], 255);
                if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                    throw new RuntimeException('Please enter a valid email address.');
                }
                $settings->set('email', $email);
            }
            foreach (['yt_url', 'ig_url', 'fb_url', 'tw_url'] as $urlKey) {
                if (array_key_exists($urlKey, $_POST)) {
                    $raw = Response::cleanString($_POST[$urlKey], 300);
                    $clean = $raw === '' ? '' : Response::cleanUrl($raw, false);
                    if ($raw !== '' && $clean === '') {
                        throw new RuntimeException("Invalid URL for {$urlKey}. Use https://...");
                    }
                    $settings->set($urlKey, $clean);
                }
            }
            foreach (['brand_name', 'tagline'] as $textKey) {
                if (isset($_POST[$textKey]) && trim((string) $_POST[$textKey]) !== '') {
                    $settings->set($textKey, Response::cleanString($_POST[$textKey], 150));
                }
            }
            $saved = true;
        } catch (RuntimeException $e) {
            $error = $e->getMessage();
        }
    }
}

$wa = $settings->get('wa_number', '919822966574') ?? '';
$yt = $settings->get('yt_url', '') ?? '';
$fb = $settings->get('fb_url', '') ?? '';
$ig = $settings->get('ig_url', '') ?? '';
$tw = $settings->get('tw_url', '') ?? '';
$email = $settings->get('email', '') ?? '';
$brand = $settings->get('brand_name', 'Saylo Herbs India') ?? '';
$tag = $settings->get('tagline', 'Health With Nature') ?? '';
$csrf = $auth->csrfToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Settings Manager — Saylo Herbs India</title>
<style>
*{box-sizing:border-box;margin:0;padding:0;}
body{font-family:sans-serif;background:#f0f4f1;padding:16px;color:#0F2D1E;}
h2{color:#1a5c38;font-size:18px;text-align:center;margin-bottom:16px;}
.success{background:#d4edda;color:#155724;padding:12px;border-radius:8px;margin-bottom:14px;text-align:center;font-weight:600;}
.error{background:#f8d7da;color:#721c24;padding:12px;border-radius:8px;margin-bottom:14px;text-align:center;font-weight:600;}
.card{background:white;border-radius:10px;padding:16px;margin-bottom:12px;box-shadow:0 2px 8px rgba(0,0,0,.05);}
.sec{font-size:11px;font-weight:700;color:white;background:#1a5c38;padding:3px 12px;border-radius:20px;display:inline-block;margin-bottom:12px;}
label{font-size:13px;color:#555;font-weight:600;display:block;margin-bottom:5px;margin-top:10px;}
label:first-of-type{margin-top:0;}
input{width:100%;padding:10px 12px;border:1px solid #ddd;border-radius:8px;font-size:14px;}
input:focus{outline:none;border-color:#1a5c38;}
.hint{font-size:11px;color:#888;margin-top:3px;}
.btn{width:100%;padding:14px;background:#1a5c38;color:white;border:none;border-radius:10px;font-size:16px;font-weight:700;cursor:pointer;margin-top:4px;}
.back{display:inline-block;margin-bottom:12px;color:#1a5c38;font-size:13px;font-weight:600;text-decoration:none;}
</style>
</head>
<body>
<a class="back" href="saylo_admin.html">&larr; Back to Admin Panel</a>
<h2>⚙️ Settings Manager</h2>

<?php if ($saved): ?>
<div class="success">✅ Settings saved successfully.</div>
<?php endif; ?>
<?php if ($error !== ''): ?>
<div class="error">❌ <?= Response::esc($error) ?></div>
<?php endif; ?>

<form method="POST">
  <input type="hidden" name="_csrf" value="<?= Response::esc($csrf) ?>">

  <div class="card">
    <span class="sec">📞 Contact</span>
    <label>WhatsApp / Call Number</label>
    <input type="text" name="wa_number" value="<?= Response::esc($wa) ?>" placeholder="919876543210">
    <div class="hint">Format: 91 + 10-digit number</div>

    <label>Email</label>
    <input type="email" name="email" value="<?= Response::esc($email) ?>" placeholder="info@sayloherbs.com">
  </div>

  <div class="card">
    <span class="sec" style="background:#f97316;">🌐 Social Media Links</span>
    <label>YouTube Channel Link</label>
    <input type="url" name="yt_url" value="<?= Response::esc($yt) ?>" placeholder="https://youtube.com/@sayloherbs">

    <label>Instagram Link</label>
    <input type="url" name="ig_url" value="<?= Response::esc($ig) ?>" placeholder="https://instagram.com/sayloherbs">

    <label>Facebook Link</label>
    <input type="url" name="fb_url" value="<?= Response::esc($fb) ?>" placeholder="https://facebook.com/sayloherbs">

    <label>Twitter / X Link</label>
    <input type="url" name="tw_url" value="<?= Response::esc($tw) ?>" placeholder="https://x.com/sayloherbs">
  </div>

  <div class="card">
    <span class="sec" style="background:#6366f1;">🏷️ Brand</span>
    <label>Brand Name</label>
    <input type="text" name="brand_name" value="<?= Response::esc($brand) ?>">

    <label>Tagline</label>
    <input type="text" name="tagline" value="<?= Response::esc($tag) ?>">
  </div>

  <button type="submit" class="btn">💾 Save All Settings</button>
</form>
</body>
</html>
