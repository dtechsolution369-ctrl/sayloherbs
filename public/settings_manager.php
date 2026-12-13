<?php
require_once dirname(__DIR__) . '/config/saylo_config.php';
$db = getDB();

function getSetting($db,$key,$def=''){
    $s=$db->prepare("SELECT value FROM saylo_settings WHERE `key`=?");
    $s->execute([$key]); $r=$s->fetchColumn();
    return $r!==false?$r:$def;
}
function saveSetting($db,$key,$val){
    $s=$db->prepare("INSERT INTO saylo_settings(`key`,`value`) VALUES(?,?) ON DUPLICATE KEY UPDATE `value`=?");
    $s->execute([$key,$val,$val]);
}

$saved = false;
if($_SERVER['REQUEST_METHOD']==='POST'){
    $fields = ['wa_number','yt_url','fb_url','ig_url','tw_url','email','brand_name','tagline'];
    foreach($fields as $f){
        if(isset($_POST[$f]) && $_POST[$f]!==''){
            saveSetting($db, $f, trim($_POST[$f]));
        }
    }
    $saved = true;
}

// Load current values
$wa  = getSetting($db,'wa_number','918951251251');
$yt  = getSetting($db,'yt_url','');
$fb  = getSetting($db,'fb_url','');
$ig  = getSetting($db,'ig_url','');
$tw  = getSetting($db,'tw_url','');
$email = getSetting($db,'email','');
$brand = getSetting($db,'brand_name','Saylo Herbs India');
$tag = getSetting($db,'tagline','Health With Nature');
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Settings Manager</title>
<style>
*{box-sizing:border-box;margin:0;padding:0;}
body{font-family:sans-serif;background:#f0f0f0;padding:14px;}
h2{color:#1a5c38;font-size:18px;text-align:center;margin-bottom:16px;}
.success{background:#d4edda;color:#155724;padding:12px;border-radius:8px;margin-bottom:14px;text-align:center;font-weight:600;font-size:15px;}
.card{background:white;border-radius:10px;padding:16px;margin-bottom:12px;}
.sec{font-size:11px;font-weight:700;color:white;background:#1a5c38;padding:3px 12px;border-radius:20px;display:inline-block;margin-bottom:12px;}
label{font-size:13px;color:#555;font-weight:600;display:block;margin-bottom:5px;margin-top:10px;}
label:first-of-type{margin-top:0;}
input{width:100%;padding:10px 12px;border:1px solid #ddd;border-radius:8px;font-size:14px;}
input:focus{outline:none;border-color:#1a5c38;}
.hint{font-size:11px;color:#888;margin-top:3px;}
.btn{width:100%;padding:14px;background:#1a5c38;color:white;border:none;border-radius:10px;font-size:16px;font-weight:700;cursor:pointer;margin-top:4px;}
.current{font-size:12px;color:#1a5c38;margin-top:3px;}
</style>
</head>
<body>
<h2>⚙️ Settings Manager</h2>

<?php if($saved): ?>
<div class="success">✅ Settings save ho gaye! Website refresh karo!</div>
<?php endif; ?>

<form method="POST">

<div class="card">
  <span class="sec">📞 Contact</span>

  <label>WhatsApp / Call Number</label>
  <input type="text" name="wa_number" value="<?=htmlspecialchars($wa)?>" placeholder="919876543210"/>
  <div class="hint">Format: 91 + 10 digit number (e.g. 919876543210)</div>
  <div class="current">Current: <?=htmlspecialchars($wa)?></div>

  <label>Email</label>
  <input type="text" name="email" value="<?=htmlspecialchars($email)?>" placeholder="info@sayloherbs.com"/>
</div>

<div class="card">
  <span class="sec" style="background:#f97316;">🌐 Social Media Links</span>

  <label>YouTube Channel Link</label>
  <input type="text" name="yt_url" value="<?=htmlspecialchars($yt)?>" placeholder="https://youtube.com/@sayloherbs"/>

  <label>Instagram Link</label>
  <input type="text" name="ig_url" value="<?=htmlspecialchars($ig)?>" placeholder="https://instagram.com/sayloherbs"/>

  <label>Facebook Link</label>
  <input type="text" name="fb_url" value="<?=htmlspecialchars($fb)?>" placeholder="https://facebook.com/sayloherbs"/>
</div>

<div class="card">
  <span class="sec" style="background:#6366f1;">🏷️ Brand</span>

  <label>Brand Name</label>
  <input type="text" name="brand_name" value="<?=htmlspecialchars($brand)?>" placeholder="Saylo Herbs India"/>

  <label>Tagline</label>
  <input type="text" name="tagline" value="<?=htmlspecialchars($tag)?>" placeholder="Health With Nature"/>
</div>

<button type="submit" class="btn">💾 Save All Settings</button>
</form>
</body>
</html>
