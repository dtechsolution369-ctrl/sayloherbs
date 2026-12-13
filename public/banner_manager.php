<?php
require_once dirname(__DIR__) . '/config/saylo_config.php';
$db = getDB();

function getSetting($db,$key){
    $s=$db->prepare("SELECT value FROM saylo_settings WHERE `key`=?");
    $s->execute([$key]); return $s->fetchColumn()?:'{}';
}
function saveSetting($db,$key,$val){
    $s=$db->prepare("INSERT INTO saylo_settings(`key`,`value`) VALUES(?,?) ON DUPLICATE KEY UPDATE `value`=?");
    $s->execute([$key,$val,$val]);
}

$msg = '';
$current = json_decode(getSetting($db,'hero_banners'),true)?:[];

// Form submit
if($_SERVER['REQUEST_METHOD']==='POST'){
    $uploadDir = __DIR__.'/images/';
    
    // Process each slide image
    for($n=1;$n<=3;$n++){
        if(isset($_FILES['img'.$n]) && $_FILES['img'.$n]['error']===0){
            $file = $_FILES['img'.$n];
            $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
            if(!$ext) $ext='jpg';
            $filename = 'hero'.$n.'_'.time().'.'.$ext;
            if(move_uploaded_file($file['tmp_name'], $uploadDir.$filename)){
                $current['h'.$n.'img'] = '/images/'.$filename;
            }
        }
    }
    
    // Save to MySQL
    saveSetting($db,'hero_banners',json_encode($current));
    $msg = 'success';
    // Reload
    header('Location: banner_manager.php?saved=1');
    exit;
}

$saved = isset($_GET['saved']);
$h1 = $current['h1img']??'';
$h2 = $current['h2img']??'';
$h3 = $current['h3img']??'';
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Banner Manager</title>
<style>
*{box-sizing:border-box;margin:0;padding:0;}
body{font-family:sans-serif;background:#f0f0f0;padding:14px;}
h2{color:#1a5c38;font-size:18px;text-align:center;margin-bottom:16px;}
.success{background:#d4edda;color:#155724;padding:12px;border-radius:8px;margin-bottom:14px;text-align:center;font-weight:600;}
.card{background:white;border-radius:10px;padding:14px;margin-bottom:12px;}
.num{background:#1a5c38;color:white;font-size:12px;padding:3px 12px;border-radius:20px;display:inline-block;margin-bottom:10px;}
.current{font-size:12px;color:#555;margin-bottom:8px;}
.current img{width:100%;max-height:90px;object-fit:contain;border-radius:6px;margin-top:6px;border:1px solid #eee;}
.current .none{color:#c00;font-weight:600;}
input[type=file]{width:100%;padding:8px;border:2px dashed #1a5c38;border-radius:8px;background:#f0f9f4;font-size:13px;}
.btn{width:100%;padding:14px;background:#1a5c38;color:white;border:none;border-radius:10px;font-size:16px;font-weight:700;cursor:pointer;margin-top:8px;}
.note{background:#fff3cd;padding:10px;border-radius:8px;font-size:12px;color:#856404;margin-bottom:14px;}
</style>
</head>
<body>
<h2>🌿 Hero Banner Manager</h2>

<?php if($saved): ?>
<div class="success">✅ Banners save ho gaye! Website refresh karo!</div>
<?php endif; ?>

<div class="note">
📌 Image select karo → <strong>Save All Banners</strong> dabao<br>
Sirf nayi image select karo — baki purani rahegi
</div>

<form method="POST" enctype="multipart/form-data">

<div class="card">
  <div class="num">Slide 1</div>
  <div class="current">
    <?php if($h1): ?>
    ✅ Image saved hai:<img src="<?=$h1?>" alt="Slide 1"/>
    <?php else: ?><span class="none">❌ Koi image nahi</span><?php endif; ?>
  </div>
  <label style="font-size:12px;font-weight:600;color:#555;display:block;margin-bottom:4px;">Nayi image upload karo (optional):</label>
  <input type="file" name="img1" accept="image/*">
</div>

<div class="card">
  <div class="num" style="background:#f97316;">Slide 2</div>
  <div class="current">
    <?php if($h2): ?>
    ✅ Image saved hai:<img src="<?=$h2?>" alt="Slide 2"/>
    <?php else: ?><span class="none">❌ Koi image nahi</span><?php endif; ?>
  </div>
  <label style="font-size:12px;font-weight:600;color:#555;display:block;margin-bottom:4px;">Nayi image upload karo (optional):</label>
  <input type="file" name="img2" accept="image/*">
</div>

<div class="card">
  <div class="num" style="background:#6366f1;">Slide 3</div>
  <div class="current">
    <?php if($h3): ?>
    ✅ Image saved hai:<img src="<?=$h3?>" alt="Slide 3"/>
    <?php else: ?><span class="none">❌ Koi image nahi</span><?php endif; ?>
  </div>
  <label style="font-size:12px;font-weight:600;color:#555;display:block;margin-bottom:4px;">Nayi image upload karo (optional):</label>
  <input type="file" name="img3" accept="image/*">
</div>

<button type="submit" class="btn">💾 Save All Banners</button>
</form>

</body>
</html>
