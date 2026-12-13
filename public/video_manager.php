<?php
require_once dirname(__DIR__) . '/config/saylo_config.php';
$db = getDB();

function getSetting($db,$key,$def='[]'){
    $s=$db->prepare("SELECT value FROM saylo_settings WHERE `key`=?");
    $s->execute([$key]); $r=$s->fetchColumn();
    return $r!==false?$r:$def;
}
function saveSetting($db,$key,$val){
    $s=$db->prepare("INSERT INTO saylo_settings(`key`,`value`) VALUES(?,?) ON DUPLICATE KEY UPDATE `value`=?");
    $s->execute([$key,$val,$val]);
}

$msg = '';
$videos = json_decode(getSetting($db,'yt_videos','[]'),true)?:[];

if($_SERVER['REQUEST_METHOD']==='POST'){
    if(isset($_POST['delete'])){
        $idx = (int)$_POST['delete'];
        array_splice($videos, $idx, 1);
        saveSetting($db,'yt_videos',json_encode(array_values($videos)));
        header('Location: video_manager.php?saved=1'); exit;
    }
    $url = trim($_POST['yt_url']??'');
    $name = trim($_POST['name']??'Customer Review');
    $desc = trim($_POST['desc']??'Real customer experience');
    // Extract YouTube ID
    preg_match('/(?:v=|youtu\.be\/|embed\/)([a-zA-Z0-9_-]{11})/', $url, $m);
    $id = $m[1]??'';
    
    // Custom thumbnail upload (optional)
    $thumb_url = '';
    if(isset($_FILES['thumb']) && $_FILES['thumb']['error']===0){
        $ext = pathinfo($_FILES['thumb']['name'], PATHINFO_EXTENSION);
        $fname = 'vthumb_'.time().'.'.$ext;
        if(move_uploaded_file($_FILES['thumb']['tmp_name'], __DIR__.'/images/'.$fname)){
            $thumb_url = '/images/'.$fname;
        }
    }
    
    if($id){
        $v = ['id'=>$id,'name'=>$name,'desc'=>$desc];
        if($thumb_url) $v['thumb'] = $thumb_url;
        $videos[] = $v;
        saveSetting($db,'yt_videos',json_encode($videos));
        header('Location: video_manager.php?saved=1'); exit;
    } else {
        $msg = 'Invalid YouTube URL!';
    }
}
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Video Manager</title>
<style>
*{box-sizing:border-box;margin:0;padding:0;}
body{font-family:sans-serif;background:#f0f0f0;padding:14px;}
h2{color:#1a5c38;font-size:18px;text-align:center;margin-bottom:16px;}
.success{background:#d4edda;color:#155724;padding:10px;border-radius:8px;margin-bottom:12px;text-align:center;font-weight:600;}
.error{background:#f8d7da;color:#721c24;padding:10px;border-radius:8px;margin-bottom:12px;text-align:center;}
.card{background:white;border-radius:10px;padding:14px;margin-bottom:12px;}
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
</style>
</head>
<body>
<h2>🎬 Video Testimonials</h2>

<?php if(isset($_GET['saved'])): ?>
<div class="success">✅ Saved! Website refresh karo!</div>
<?php endif; ?>
<?php if($msg): ?><div class="error">❌ <?=$msg?></div><?php endif; ?>

<!-- Current Videos -->
<?php if($videos): ?>
<div class="card">
  <span class="sec">📹 Current Videos (<?=count($videos)?>)</span>
  <?php foreach($videos as $i=>$v): ?>
  <div class="vcard">
    <img src="<?=!empty($v['thumb'])?htmlspecialchars($v['thumb']):'https://img.youtube.com/vi/'.htmlspecialchars($v['id']).'/default.jpg'?>" alt="">
    <div class="vinfo">
      <div class="vname"><?=htmlspecialchars($v['name'])?></div>
      <div class="vdesc"><?=htmlspecialchars($v['desc'])?></div>
    </div>
    <form method="POST" style="margin:0;">
      <input type="hidden" name="delete" value="<?=$i?>">
      <button type="submit" class="del" onclick="return confirm('Delete?')">🗑️</button>
    </form>
  </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- Add Video -->
<div class="card">
  <span class="sec" style="background:#f97316;">➕ Video Add Karo</span>
  <form method="POST">
    <label>YouTube Video URL *</label>
    <input type="text" name="yt_url" placeholder="https://youtube.com/watch?v=XXXXX" required/>
    <div class="hint">YouTube video ka link paste karo</div>

    <label>Customer Name</label>
    <input type="text" name="name" placeholder="Ramesh Patil - Pune"/>

    <label>Product Used / Review</label>
    <input type="text" name="desc" placeholder="Hair Oil se baal girna band hua!"/>

    <label>Custom Thumbnail (Optional)</label>
    <input type="file" name="thumb" accept="image/*" style="padding:6px;"/>
    <div class="hint">Nahi dalo to YouTube ka default thumbnail aayega</div>

    <button type="submit" class="btn">➕ Add Video</button>
  </form>
</div>

</body>
</html>
