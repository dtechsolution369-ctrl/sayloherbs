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
$videos = $settings->getJson('yt_videos', []);
$msg = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!$auth->verifyCsrf()) {
        $msg = 'Invalid security token. Please reload and try again.';
    } elseif (isset($_POST['delete'])) {
        $idx = (int) $_POST['delete'];
        if ($idx >= 0 && $idx < count($videos)) {
            array_splice($videos, $idx, 1);
            $settings->set('yt_videos', (string) json_encode(array_values($videos), JSON_UNESCAPED_UNICODE));
        }
        header('Location: video_manager.php?saved=1');
        exit;
    } else {
        $url = Response::cleanString($_POST['yt_url'] ?? '', 300);
        $title = Response::cleanString($_POST['name'] ?? 'Saylo Herbs India', 120) ?: 'Saylo Herbs India';
        $desc = Response::cleanString($_POST['desc'] ?? '', 250);
        $id = Response::extractYoutubeId($url);

        if ($id === '') {
            $msg = 'Invalid YouTube URL or video ID.';
        } else {
            try {
                $thumbUrl = '';
                if (isset($_FILES['thumb']) && is_array($_FILES['thumb']) && (int) ($_FILES['thumb']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                    $uploader = new UploadService((string) $config['uploads_dir'], (int) $config['upload_max_bytes']);
                    $stored = $uploader->storeImage($_FILES['thumb'], 'vthumb');
                    $thumbUrl = $stored['url'];
                }
                $entry = ['id' => $id, 'title' => $title, 'name' => $title, 'desc' => $desc];
                if ($thumbUrl !== '') {
                    $entry['thumb'] = $thumbUrl;
                }
                $videos[] = $entry;
                $settings->set('yt_videos', (string) json_encode(array_values($videos), JSON_UNESCAPED_UNICODE));
                header('Location: video_manager.php?saved=1');
                exit;
            } catch (RuntimeException $e) {
                $msg = $e->getMessage();
            }
        }
    }
}

$csrf = $auth->csrfToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Video Manager — Saylo Herbs India</title>
<style>
*{box-sizing:border-box;margin:0;padding:0;}
body{font-family:sans-serif;background:#f0f4f1;padding:16px;color:#0F2D1E;}
h2{color:#1a5c38;font-size:18px;text-align:center;margin-bottom:16px;}
.success{background:#d4edda;color:#155724;padding:10px;border-radius:8px;margin-bottom:12px;text-align:center;font-weight:600;}
.error{background:#f8d7da;color:#721c24;padding:10px;border-radius:8px;margin-bottom:12px;text-align:center;font-weight:600;}
.card{background:white;border-radius:10px;padding:14px;margin-bottom:12px;box-shadow:0 2px 8px rgba(0,0,0,.05);}
.sec{font-size:11px;font-weight:700;color:white;background:#1a5c38;padding:3px 12px;border-radius:20px;display:inline-block;margin-bottom:12px;}
label{font-size:13px;color:#555;font-weight:600;display:block;margin-bottom:4px;margin-top:10px;}
label:first-of-type{margin-top:0;}
input{width:100%;padding:10px;border:1px solid #ddd;border-radius:8px;font-size:13px;}
.btn{width:100%;padding:12px;background:#1a5c38;color:white;border:none;border-radius:10px;font-size:15px;font-weight:700;cursor:pointer;margin-top:8px;}
.vcard{display:flex;gap:10px;align-items:center;background:#f8f8f8;border-radius:8px;padding:8px;margin-bottom:8px;}
.vcard img{width:80px;height:45px;object-fit:cover;border-radius:5px;}
.vinfo{flex:1;}
.vname{font-size:13px;font-weight:700;color:#1a5c38;}
.vdesc{font-size:11px;color:#888;}
.del{background:#dc3545;color:white;border:none;padding:5px 10px;border-radius:6px;font-size:11px;cursor:pointer;}
.hint{font-size:11px;color:#888;margin-top:3px;}
.back{display:inline-block;margin-bottom:12px;color:#1a5c38;font-size:13px;font-weight:600;text-decoration:none;}
</style>
</head>
<body>
<a class="back" href="saylo_admin.html">&larr; Back to Admin Panel</a>
<h2>🎬 Video Testimonials</h2>

<?php if (isset($_GET['saved'])): ?>
<div class="success">✅ Saved successfully.</div>
<?php endif; ?>
<?php if ($msg !== ''): ?>
<div class="error">❌ <?= Response::esc($msg) ?></div>
<?php endif; ?>

<?php if (!empty($videos)): ?>
<div class="card">
  <span class="sec">📹 Current Videos (<?= count($videos) ?>)</span>
  <?php foreach ($videos as $i => $v):
      $vidId = Response::extractYoutubeId((string) ($v['id'] ?? ''));
      $vTitle = (string) ($v['name'] ?? $v['title'] ?? 'Saylo Herbs India');
      $vDesc = (string) ($v['desc'] ?? '');
      $customThumb = Response::cleanUrl($v['thumb'] ?? '', true);
      $thumbSrc = $customThumb !== '' ? $customThumb : ($vidId !== '' ? 'https://img.youtube.com/vi/' . $vidId . '/default.jpg' : '');
  ?>
  <div class="vcard">
    <?php if ($thumbSrc !== ''): ?>
      <img src="<?= Response::esc($thumbSrc) ?>" alt="<?= Response::esc($vTitle) ?>">
    <?php endif; ?>
    <div class="vinfo">
      <div class="vname"><?= Response::esc($vTitle) ?></div>
      <?php if ($vDesc !== ''): ?><div class="vdesc"><?= Response::esc($vDesc) ?></div><?php endif; ?>
    </div>
    <form method="POST" style="margin:0;">
      <input type="hidden" name="_csrf" value="<?= Response::esc($csrf) ?>">
      <input type="hidden" name="delete" value="<?= (int) $i ?>">
      <button type="submit" class="del" onclick="return confirm('Delete this video?')">🗑️</button>
    </form>
  </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<div class="card">
  <span class="sec" style="background:#f97316;">➕ Add Video</span>
  <form method="POST" enctype="multipart/form-data">
    <input type="hidden" name="_csrf" value="<?= Response::esc($csrf) ?>">
    <label>YouTube Video URL *</label>
    <input type="text" name="yt_url" placeholder="https://youtube.com/watch?v=XXXXX" required>
    <div class="hint">Paste a YouTube watch, youtu.be, shorts, or embed URL</div>

    <label>Video Title / Customer Name</label>
    <input type="text" name="name" placeholder="Ramesh Patil - Pune">

    <label>Product Used / Short Description</label>
    <input type="text" name="desc" placeholder="Saylo Hair Oil review">

    <label>Custom Thumbnail (Optional, JPG/PNG/WebP/GIF max 5 MB)</label>
    <input type="file" name="thumb" accept="image/jpeg,image/png,image/webp,image/gif" style="padding:6px;">
    <div class="hint">Uses YouTube's default thumbnail if omitted</div>

    <button type="submit" class="btn">➕ Add Video</button>
  </form>
</div>
</body>
</html>
