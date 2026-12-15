<?php
declare(strict_types=1);

use App\Helpers\Response;
use App\Middleware\Auth;
use App\Services\SettingsService;
use App\Services\UploadService;

$config = require dirname(__DIR__) . '/config/app.php';
require_once dirname(__DIR__) . '/config/database.php';

Response::applySecurityHeaders(false);

$auth = new Auth($config);
$auth->requireAdminPage();

$db = saylo_db();
$settings = new SettingsService($db, $config);
$current = $settings->getJson('hero_banners', []);
$error = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!$auth->verifyCsrf()) {
        $error = 'Invalid security token. Please reload and try again.';
    } else {
        $uploader = new UploadService((string) $config['uploads_dir'], (int) $config['upload_max_bytes']);
        try {
            for ($n = 1; $n <= 3; $n++) {
                $field = 'img' . $n;
                if (isset($_FILES[$field]) && is_array($_FILES[$field]) && (int) ($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                    $stored = $uploader->storeImage($_FILES[$field], 'hero' . $n);
                    $current['h' . $n . 'img'] = $stored['url'];
                }
            }
            $settings->set('hero_banners', (string) json_encode($current, JSON_UNESCAPED_UNICODE));
            header('Location: banner_manager.php?saved=1');
            exit;
        } catch (RuntimeException $e) {
            $error = $e->getMessage();
        }
    }
}

$saved = isset($_GET['saved']);
$csrf = $auth->csrfToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Banner Manager — Saylo Herbs India</title>
<style>
*{box-sizing:border-box;margin:0;padding:0;}
body{font-family:sans-serif;background:#f0f4f1;padding:16px;color:#0F2D1E;}
h2{color:#1a5c38;font-size:18px;text-align:center;margin-bottom:16px;}
.success{background:#d4edda;color:#155724;padding:12px;border-radius:8px;margin-bottom:14px;text-align:center;font-weight:600;}
.error{background:#f8d7da;color:#721c24;padding:12px;border-radius:8px;margin-bottom:14px;text-align:center;font-weight:600;}
.card{background:white;border-radius:10px;padding:14px;margin-bottom:12px;box-shadow:0 2px 8px rgba(0,0,0,.05);}
.num{background:#1a5c38;color:white;font-size:12px;padding:3px 12px;border-radius:20px;display:inline-block;margin-bottom:10px;}
.current{font-size:12px;color:#555;margin-bottom:8px;}
.current img{width:100%;max-height:160px;object-fit:contain;border-radius:6px;margin-top:6px;border:1px solid #eee;background:#fafafa;}
.current .none{color:#b91c1c;font-weight:600;}
input[type=file]{width:100%;padding:8px;border:2px dashed #1a5c38;border-radius:8px;background:#f0f9f4;font-size:13px;}
.btn{width:100%;padding:14px;background:#1a5c38;color:white;border:none;border-radius:10px;font-size:16px;font-weight:700;cursor:pointer;margin-top:8px;}
.note{background:#fff3cd;padding:10px;border-radius:8px;font-size:12px;color:#856404;margin-bottom:14px;}
.back{display:inline-block;margin-bottom:12px;color:#1a5c38;font-size:13px;font-weight:600;text-decoration:none;}
</style>
</head>
<body>
<a class="back" href="saylo_admin.html">&larr; Back to Admin Panel</a>
<h2>🌿 Hero Banner Manager</h2>

<?php if ($saved): ?>
<div class="success">✅ Banners saved successfully.</div>
<?php endif; ?>
<?php if ($error !== ''): ?>
<div class="error">❌ <?= Response::esc($error) ?></div>
<?php endif; ?>

<div class="note">
  Select a JPG, PNG, WebP, or GIF image (max 5 MB) for any slide and click <strong>Save All Banners</strong>. Unchanged slides are preserved.
</div>

<form method="POST" enctype="multipart/form-data">
  <input type="hidden" name="_csrf" value="<?= Response::esc($csrf) ?>">
  <?php
  $colors = [1 => '#1a5c38', 2 => '#f97316', 3 => '#6366f1'];
  for ($n = 1; $n <= 3; $n++):
      $imgUrl = Response::cleanUrl($current['h' . $n . 'img'] ?? '', true);
  ?>
  <div class="card">
    <div class="num" style="background:<?= Response::esc($colors[$n]) ?>;">Slide <?= $n ?></div>
    <div class="current">
      <?php if ($imgUrl !== ''): ?>
        ✅ Image saved:<img src="<?= Response::esc($imgUrl) ?>" alt="Slide <?= $n ?>">
      <?php else: ?>
        <span class="none">No image uploaded yet</span>
      <?php endif; ?>
    </div>
    <label style="font-size:12px;font-weight:600;color:#555;display:block;margin-bottom:4px;">Upload new image (optional):</label>
    <input type="file" name="img<?= $n ?>" accept="image/jpeg,image/png,image/webp,image/gif">
  </div>
  <?php endfor; ?>

  <button type="submit" class="btn">💾 Save All Banners</button>
</form>
</body>
</html>
