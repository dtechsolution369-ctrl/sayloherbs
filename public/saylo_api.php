<?php
// ═══════════════════════════════════════════════════
//  SAYLO HERBS INDIA — COMPLETE PHP API
//  Sab kuch handle karta hai: Orders, Products,
//  Reviews, Enquiries, Settings, Admin Auth
// ═══════════════════════════════════════════════════

require_once dirname(__DIR__) . '/config/saylo_config.php';


header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, X-Action');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit; }

session_start();

$action = $_GET['action'] ?? $_POST['action'] ?? '';
$body   = json_decode(file_get_contents('php://input'), true) ?? [];
if (!$action && isset($body['action'])) $action = $body['action'];

$db = getDB();

function ok($data = []) {
    $json = json_encode([
        'ok' => true,
        'data' => $data
    ]);

    if ($json === false) {
        $error = json_last_error_msg();

        error_log('JSON Encoding Error: ' . $error);

        http_response_code(500);

        echo json_encode([
            'ok' => false,
            'error' => 'JSON Encoding Failed',
            'details' => $error
        ]);

        exit;
    }

    echo $json;
    exit;
}
function err($msg, $code=400) { http_response_code($code); echo json_encode(['ok'=>false,'error'=>$msg]); exit; }
function setting($db,$key,$def=null) {
    $s=$db->prepare("SELECT `value` FROM saylo_settings WHERE `key`=?");
    $s->execute([$key]); $r=$s->fetchColumn();
    return $r!==false?$r:$def;
}
function setSetting($db,$key,$val) {
    $s=$db->prepare("INSERT INTO saylo_settings (`key`,`value`) VALUES(?,?) ON DUPLICATE KEY UPDATE `value`=?");
    $s->execute([$key,$val,$val]);
}

// ─────────── PUBLIC ENDPOINTS (no auth needed) ───────────

// ── Get all public data for website ──
if ($action === 'public_data') {
    $ann   = json_decode(setting($db,'announcement','{}'), true);
    $wa    = setting($db,'wa_number','919876543210');
    $brand = setting($db,'brand_name','Saylo Herbs India');
    $tag   = setting($db,'tagline','Health With Nature');
    $yt    = setting($db,'yt_url','');
    $fb    = setting($db,'fb_url','');
    $ig    = setting($db,'ig_url','');
    $tw    = setting($db,'tw_url','');
    $email = setting($db,'email','');
    $logo  = setting($db,'logo_url','');
    $hero  = setting($db,'hero_banners','{}');

    // Active products
    $prods = $db->query("SELECT * FROM saylo_products WHERE status='active' ORDER BY created_at ASC")->fetchAll();
    foreach($prods as &$p) {
        $p['banners'] = json_decode($p['banners']??'[]',true);
    }

    // Approved reviews
    $reviews = $db->query("SELECT * FROM saylo_reviews WHERE LOWER(status)='approved' ORDER BY created_at DESC LIMIT 20")->fetchAll();

    // Active testimonials
    $testis = $db->query("SELECT * FROM saylo_testimonials WHERE LOWER(status)='active' ORDER BY created_at DESC LIMIT 10")->fetchAll();

    ok(['announcement'=>$ann,'wa'=>$wa,'brand'=>$brand,'tagline'=>$tag,
        'logo'=>$logo,
        'hero_banners'=>json_decode($hero,true),
        'social'=>['yt'=>$yt,'fb'=>$fb,'ig'=>$ig,'tw'=>$tw,'email'=>$email],
        'yt_videos'=>json_decode(setting($db,'yt_videos','[]'),true)?:[],
        'products'=>$prods,'reviews'=>$reviews,'testimonials'=>$testis]);
}

// ── Save Order (from WhatsApp Order Form) ──
if ($action === 'save_order') {
    $name    = trim($body['name'] ?? '');
    $phone   = trim($body['phone'] ?? '');
    $product = trim($body['product'] ?? '');
    $qty     = trim($body['qty'] ?? '1');
    $city    = trim($body['city'] ?? '');
    $address = trim($body['address'] ?? '');
    $note    = trim($body['note'] ?? '');
    if (!$name || !$phone || !$product) err('Name, phone, product required');
    $s = $db->prepare("INSERT INTO saylo_orders (customer_name,phone,product,quantity,city,address,note) VALUES(?,?,?,?,?,?,?)");
    $s->execute([$name,$phone,$product,$qty,$city,$address,$note]);
    ok(['id' => $db->lastInsertId()]);
}

// ── Save Enquiry (from Business Forms) ──
if ($action === 'save_enquiry') {
    $name  = trim($body['name'] ?? '');
    $phone = trim($body['phone'] ?? '');
    $city  = trim($body['city'] ?? '');
    $type  = trim($body['type'] ?? 'General');
    $msg   = trim($body['msg'] ?? '');
    if (!$name || !$phone) err('Name and phone required');
    $s = $db->prepare("INSERT INTO saylo_enquiries (name,phone,city,type,message) VALUES(?,?,?,?,?)");
    $s->execute([$name,$phone,$city,$type,$msg]);
    ok(['id' => $db->lastInsertId()]);
}

// ── IMAGE UPLOAD (PUBLIC — Admin uses client-side password) ──
if ($action === 'upload_image') {
    $uploadDir = __DIR__ . '/images/';

    // Folder banao agar nahi hai
    if (!is_dir($uploadDir)) {
        @mkdir($uploadDir, 0755, true);
    }
    if (!is_dir($uploadDir)) {
        err('images/ folder nahi bana. Hostinger File Manager mein manually banao.');
    }

    // File check
    if (!isset($_FILES['image']) || $_FILES['image']['error'] !== UPLOAD_ERR_OK) {
        $errCode = $_FILES['image']['error'] ?? 'no file';
        err('File upload error: ' . $errCode);
    }

    $file = $_FILES['image'];

    // Size check (max 5MB)
    if ($file['size'] > 5 * 1024 * 1024) {
        err('File bahut badi hai. Max 5MB allowed.');
    }

    // Extension se type detect karo (finfo ke bina)
    $origName = strtolower($file['name']);
    $ext = pathinfo($origName, PATHINFO_EXTENSION);
    $allowedExt = ['jpg','jpeg','png','webp','gif'];
    if (!in_array($ext, $allowedExt)) {
        $ext = 'jpg'; // default
    }
    if ($ext === 'jpeg') $ext = 'jpg';

    // Unique filename
    $filename = 'img_' . time() . '_' . rand(1000,9999) . '.' . $ext;
    $filepath = $uploadDir . $filename;

    if (move_uploaded_file($file['tmp_name'], $filepath)) {
        $url = '/images/' . $filename;
        ok(['url' => $url, 'filename' => $filename]);
    } else {
        // Permission check karke batao
        $writable = is_writable($uploadDir) ? 'writable' : 'NOT writable';
        err('Image save nahi hui. Folder: ' . $writable . '. Path: ' . $uploadDir);
    }
}

// ── Save Products to JSON file (backup) ──
if ($action === 'save_products_file') {
    $prods = $body['products'] ?? [];
    $file = dirname(__DIR__) . '/storage/data/products_data.json';
    file_put_contents($file, json_encode($prods, JSON_UNESCAPED_UNICODE));
    ok(['saved' => count($prods)]);
}

// ── Get Products from JSON file ──
if ($action === 'get_products_file') {
    $file = dirname(__DIR__) . '/storage/data/products_data.json';
    if (file_exists($file)) {
        $prods = json_decode(file_get_contents($file), true) ?: [];
        ok($prods);
    } else {
        ok([]);
    }
}

// ─────────── ADMIN AUTH ───────────

if ($action === 'admin_login') {
    $pw = $body['password'] ?? '';
    $correct = setting($db,'admin_password', ADMIN_PASSWORD);
    if ($pw === $correct) {
        $_SESSION['saylo_admin'] = true;
        ok(['logged_in' => true]);
    } else {
        err('Wrong password', 401);
    }
}
if ($action === 'admin_logout') {
    $_SESSION['saylo_admin'] = false;
    ok();
}
if ($action === 'admin_check') {
    ok(['logged_in' => !empty($_SESSION['saylo_admin'])]);
}


// ── Product CRUD (no auth - admin uses client-side password) ──
if ($action === 'get_products') {
    $prods = $db->query("SELECT * FROM saylo_products ORDER BY created_at ASC")->fetchAll();
    foreach($prods as &$p) $p['banners']=json_decode($p['banners']??'[]',true);
    ok($prods);
}
if ($action === 'save_product') {
    $id      = $body['id'] ?? 'p'.time();
    $name    = $body['name'] ?? '';
    $cat     = $body['cat'] ?? '';
    $price   = floatval($body['price'] ?? 0);
    $icon    = $body['icon'] ?? '🌿';
    $img     = $body['mainImg'] ?? '';
    $desc    = $body['desc'] ?? '';
    $about   = $body['about'] ?? '';
    $how     = $body['how'] ?? '';
    $ings    = $body['ings'] ?? '';
    $bens    = $body['benefits'] ?? '';
    $status  = $body['status'] ?? 'active';
    $banners = json_encode($body['banners'] ?? []);
    if (!$name) err('Product name required');

    // ✅ FIX: base64 image hai to save mat karo — sirf URL save karo
    if ($img && strpos($img, 'data:') === 0) {
        $img = ''; // base64 MySQL mein save nahi hogi
    }

    $mrp = floatval($body['mrp'] ?? $price);
    $rating = $body['rating'] ?? '4.8';
    $s = $db->prepare("INSERT INTO saylo_products (id,name,cat,price,mrp,icon,main_img,description,about,how_to_use,ingredients,benefits,status,rating,banners)
        VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)
        ON DUPLICATE KEY UPDATE name=VALUES(name),cat=VALUES(cat),price=VALUES(price),mrp=VALUES(mrp),
        icon=VALUES(icon),main_img=VALUES(main_img),description=VALUES(description),about=VALUES(about),
        how_to_use=VALUES(how_to_use),ingredients=VALUES(ingredients),benefits=VALUES(benefits),
        status=VALUES(status),rating=VALUES(rating),banners=VALUES(banners)");
    $s->execute([$id,$name,$cat,$price,$mrp,$icon,$img,$desc,$about,$how,$ings,$bens,$status,$rating,$banners]);
    ok(['id'=>$id]);
}
if ($action === 'delete_product') {
    $id = $body['id'] ?? $_GET['id'] ?? '';
    if (!$id) err('ID required');
    $db->prepare("DELETE FROM saylo_products WHERE id=?")->execute([$id]);
    ok();
}


if ($action === 'test_save') {
    try {
        $s = $db->prepare("INSERT INTO saylo_products (id,name,cat,price,icon,main_img,description,about,how_to_use,ingredients,benefits,banners,status)
            VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)
            ON DUPLICATE KEY UPDATE name=VALUES(name)");
        $s->execute(['test001','Test Product','Hair Care',100,'🌿','','Test desc','','','','','[]','active']);
        $count = $db->query("SELECT COUNT(*) FROM saylo_products")->fetchColumn();
        ok(['message'=>'Test save worked!', 'total_products'=>$count]);
    } catch(Exception $e) {
        err('Save failed: ' . $e->getMessage());
    }
}

// ── Save Hero Banners (public - uses password verify) ──
if ($action === 'save_hero_banners') {
    $pw   = $body['password'] ?? '';
    $data = $body['hero_banners'] ?? '';
    $correct = setting($db,'admin_password', ADMIN_PASSWORD);
    if($pw !== $correct && $pw !== ADMIN_PASSWORD) {
        err('Wrong password', 401);
    }
    if(!$data) err('No data');

    // Existing data lo — empty fields se overwrite mat karo
    $existing_raw = setting($db, 'hero_banners', '{}');
    $existing = json_decode($existing_raw, true) ?: [];
    $new = is_string($data) ? (json_decode($data, true) ?: []) : $data;

    // Merge: nayi values rakho, purani empty fields preserve karo
    $merged = $existing;
    foreach($new as $k => $v) {
        if($v !== '' && $v !== null) {
            $merged[$k] = $v; // Sirf non-empty values update karo
        }
        // Agar naya empty hai aur purana bhi empty hai - theek hai
        // Agar naya empty hai aur purana bhi value hai - PURANA RAKHO
    }

    setSetting($db, 'hero_banners', json_encode($merged));
    ok(['saved' => true, 'data' => $merged]);
}

// ── Save Logo (public - uses password verify) ──
if ($action === 'save_logo') {
    $pw  = $body['password'] ?? '';
    $url = $body['logo_url'] ?? '';
    $correct = setting($db,'admin_password', ADMIN_PASSWORD);
    if($pw !== $correct && $pw !== ADMIN_PASSWORD) {
        err('Wrong password', 401);
    }
    if(!$url) err('No URL');
    setSetting($db, 'logo_url', $url);
    ok(['saved' => true]);
}

// All below require admin login
if (empty($_SESSION['saylo_admin'])) {
    err('Not authenticated. Please login.', 401);
}

// ─────────── SETTINGS ───────────
if ($action === 'get_settings') {
    ok([
        'wa'         => setting($db,'wa_number','919876543210'),
        'brand'      => setting($db,'brand_name','Saylo Herbs India'),
        'tagline'    => setting($db,'tagline','Health With Nature'),
        'yt'         => setting($db,'yt_url',''),
        'fb'         => setting($db,'fb_url',''),
        'ig'         => setting($db,'ig_url',''),
        'tw'         => setting($db,'tw_url',''),
        'email'      => setting($db,'email',''),
        'announcement'=> json_decode(setting($db,'announcement','{}'),true),
    ]);
}
if ($action === 'save_settings') {
    $map = ['wa'=>'wa_number','brand'=>'brand_name','tagline'=>'tagline',
            'yt'=>'yt_url','fb'=>'fb_url','ig'=>'ig_url','tw'=>'tw_url','email'=>'email',
            'logo_url'=>'logo_url','hero_banners'=>'hero_banners'];
    foreach ($map as $k => $dbKey) {
        if (isset($body[$k])) setSetting($db, $dbKey, $body[$k]);
    }
    if (isset($body['new_password']) && $body['new_password']) {
        setSetting($db,'admin_password',$body['new_password']);
    }
    ok();
}
if ($action === 'save_announcement') {
    setSetting($db,'announcement',json_encode($body));
    ok();
}

// ─────────── ORDERS ───────────
if ($action === 'get_orders') {
    $search = $_GET['search'] ?? '';
    if ($search) {
        $s=$db->prepare("SELECT * FROM saylo_orders WHERE customer_name LIKE ? OR phone LIKE ? OR product LIKE ? ORDER BY created_at DESC LIMIT 200");
        $l='%'.$search.'%';
        $s->execute([$l,$l,$l]);
    } else {
        $s=$db->query("SELECT * FROM saylo_orders ORDER BY created_at DESC LIMIT 200");
    }
    ok($s->fetchAll());
}
if ($action === 'delete_order') {
    $id=$body['id']??'';
    if(!$id) err('ID required');
    $db->prepare("DELETE FROM saylo_orders WHERE id=?")->execute([$id]);
    ok();
}
if ($action === 'clear_orders') {
    $db->exec("DELETE FROM saylo_orders");
    ok();
}

// ─────────── ENQUIRIES ───────────
if ($action === 'get_enquiries') {
    $rows=$db->query("SELECT * FROM saylo_enquiries ORDER BY created_at DESC LIMIT 200")->fetchAll();
    ok($rows);
}
if ($action === 'update_enquiry_status') {
    $id=$body['id']??''; $st=$body['status']??'';
    $db->prepare("UPDATE saylo_enquiries SET status=? WHERE id=?")->execute([$st,$id]);
    ok();
}
if ($action === 'clear_enquiries') {
    $db->exec("DELETE FROM saylo_enquiries");
    ok();
}

// ─────────── REVIEWS ───────────
if ($action === 'get_reviews') {
    ok($db->query("SELECT * FROM saylo_reviews ORDER BY created_at DESC")->fetchAll());
}
if ($action === 'save_review') {
    $id   = intval($body['id'] ?? 0);
    $name = $body['name'] ?? '';
    $loc  = $body['loc'] ?? '';
    $prod = $body['product'] ?? '';
    $stars= intval($body['stars'] ?? 5);
    $text = $body['text'] ?? '';
    $stat = $body['status'] ?? 'approved';
    if (!$name) err('Name required');
    if ($id) {
        $s=$db->prepare("UPDATE saylo_reviews SET customer_name=?,location=?,product=?,stars=?,review_text=?,status=? WHERE id=?");
        $s->execute([$name,$loc,$prod,$stars,$text,$stat,$id]);
    } else {
        $s=$db->prepare("INSERT INTO saylo_reviews (customer_name,location,product,stars,review_text,status) VALUES(?,?,?,?,?,?)");
        $s->execute([$name,$loc,$prod,$stars,$text,$stat]);
        $id=$db->lastInsertId();
    }
    ok(['id'=>$id]);
}
if ($action === 'delete_review') {
    $id=$body['id']??'';
    $db->prepare("DELETE FROM saylo_reviews WHERE id=?")->execute([$id]);
    ok();
}

// ─────────── TESTIMONIALS ───────────
if ($action === 'get_testimonials') {
    ok($db->query("SELECT * FROM saylo_testimonials ORDER BY created_at DESC")->fetchAll());
}
if ($action === 'save_testimonial') {
    $id   = intval($body['id'] ?? 0);
    $name = $body['name'] ?? '';;
    $loc  = $body['loc'] ?? '';
    $ytid = $body['ytid'] ?? '';
    $text = $body['text'] ?? '';
    $stars= intval($body['stars'] ?? 5);
    $stat = $body['status'] ?? 'active';
    if (!$name) err('Name required');
    if ($id) {
        $s=$db->prepare("UPDATE saylo_testimonials SET name=?,city=?,video_url=?,text=?,stars=?,status=? WHERE id=?");
        $s->execute([$name,$loc,$ytid,$text,$stars,$stat,$id]);
    } else {
        $s=$db->prepare("INSERT INTO saylo_testimonials (name,city,video_url,text,stars,status) VALUES(?,?,?,?,?,?)");
        $s->execute([$name,$loc,$ytid,$text,$stars,$stat]);
        $id=$db->lastInsertId();
    }
    ok(['id'=>$id]);
}
if ($action === 'delete_testimonial') {
    $id=$body['id']??'';
    $db->prepare("DELETE FROM saylo_testimonials WHERE id=?")->execute([$id]);
    ok();
}

// ─────────── DASHBOARD STATS ───────────
if ($action === 'dashboard_stats') {
    $orders    = $db->query("SELECT COUNT(*) FROM saylo_orders")->fetchColumn();
    $customers = $db->query("SELECT COUNT(DISTINCT phone) FROM saylo_orders")->fetchColumn();
    $products  = $db->query("SELECT COUNT(*) FROM saylo_products WHERE status='active'")->fetchColumn();
    $enquiries = $db->query("SELECT COUNT(*) FROM saylo_enquiries")->fetchColumn();
    $recent    = $db->query("SELECT customer_name,product,quantity,created_at FROM saylo_orders ORDER BY created_at DESC LIMIT 5")->fetchAll();
    $top       = $db->query("SELECT product, COUNT(*) as cnt FROM saylo_orders GROUP BY product ORDER BY cnt DESC LIMIT 5")->fetchAll();
    ok(compact('orders','customers','products','enquiries','recent','top'));
}

// ─────────── BACKUP & RESTORE ───────────
if ($action === 'backup_create') {
    // Admin auth check
    if (empty($_SESSION['saylo_admin'])) err('Unauthorized', 401);

    $backup = [
        'version'    => '1.0',
        'created_at' => date('Y-m-d H:i:s'),
        'site'       => 'Saylo Herbs India',
        'tables'     => []
    ];

    $tables = ['saylo_products','saylo_testimonials','saylo_reviews',
               'saylo_orders','saylo_enquiries','saylo_settings'];

    foreach ($tables as $tbl) {
        try {
            $rows = $db->query("SELECT * FROM `$tbl`")->fetchAll();
            $backup['tables'][$tbl] = $rows;
        } catch(Exception $e) {
            $backup['tables'][$tbl] = [];
        }
    }

    // Server pe bhi save karo
    $backupDir = dirname(__DIR__) . '/storage/backups';
    if (!is_dir($backupDir)) {
        mkdir($backupDir, 0755, true);
        // .htaccess se direct access band karo
        file_put_contents($backupDir.'/.htaccess', "deny from all\n");
    }
    $filename = 'backup_'.date('Ymd_His').'.json';
    file_put_contents($backupDir.'/'.$filename, json_encode($backup, JSON_UNESCAPED_UNICODE));

    // Purane backups clean karo (sirf last 10 rakho)
    $files = glob($backupDir.'/backup_*.json');
    if ($files && count($files) > 10) {
        usort($files, function($a,$b){ return filemtime($a)-filemtime($b); });
        $toDelete = array_slice($files, 0, count($files)-10);
        foreach($toDelete as $f) @unlink($f);
    }

    // ── Email pe bhi bhejo ──
    $emailTo = setting($db, 'backup_email', '');
    $emailSent = false;
    $emailError = '';
    if ($emailTo && filter_var($emailTo, FILTER_VALIDATE_EMAIL)) {
        $jsonContent = json_encode($backup, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        $boundary = '----=_SayloBackup_'.md5(time());
        $siteName = setting($db, 'brand_name', 'Saylo Herbs India');
        $dateStr  = date('d M Y, h:i A');
        $totalRows = 0;
        foreach ($backup['tables'] as $t) $totalRows += count($t);

        $subject = "[$siteName] Backup — $dateStr";

        $headers  = "From: noreply@ektaayur.com\r\n";
        $headers .= "Reply-To: noreply@ektaayur.com\r\n";
        $headers .= "MIME-Version: 1.0\r\n";
        $headers .= "Content-Type: multipart/mixed; boundary=\"$boundary\"\r\n";

        $body  = "--$boundary\r\n";
        $body .= "Content-Type: text/html; charset=UTF-8\r\n\r\n";
        $body .= "<h2 style='color:#166534'>🌿 $siteName — Backup Ready</h2>";
        $body .= "<p><strong>Date:</strong> $dateStr</p>";
        $body .= "<p><strong>File:</strong> $filename</p>";
        $body .= "<p><strong>Total Records:</strong> $totalRows</p>";
        $body .= "<table border='1' cellpadding='6' style='border-collapse:collapse;font-size:13px'>";
        $body .= "<tr style='background:#dcfce7'><th>Table</th><th>Records</th></tr>";
        foreach ($backup['tables'] as $tbl => $rows) {
            $body .= "<tr><td>$tbl</td><td>".count($rows)."</td></tr>";
        }
        $body .= "</table>";
        $body .= "<p style='color:#6b7280;font-size:12px'>Backup file attachment mein hai. Safe jagah save karein.</p>";
        $body .= "\r\n--$boundary\r\n";

        // JSON file attach karo
        $encoded = chunk_split(base64_encode($jsonContent));
        $body .= "Content-Type: application/json; name=\"$filename\"\r\n";
        $body .= "Content-Transfer-Encoding: base64\r\n";
        $body .= "Content-Disposition: attachment; filename=\"$filename\"\r\n\r\n";
        $body .= $encoded;
        $body .= "\r\n--$boundary--";

        $emailSent = @mail($emailTo, $subject, $body, $headers);
        if (!$emailSent) $emailError = 'mail() failed — check server mail config';
    }

    ok(['filename'=>$filename,'data'=>$backup,'email_sent'=>$emailSent,'email_to'=>$emailTo,'email_error'=>$emailError]);
}

if ($action === 'save_backup_email') {
    if (empty($_SESSION['saylo_admin'])) err('Unauthorized', 401);
    $email = trim($body['email'] ?? '');
    if ($email && !filter_var($email, FILTER_VALIDATE_EMAIL)) err('Invalid email address');
    setSetting($db, 'backup_email', $email);
    ok(['saved' => $email]);
}

if ($action === 'get_backup_email') {
    if (empty($_SESSION['saylo_admin'])) err('Unauthorized', 401);
    ok(['email' => setting($db, 'backup_email', '')]);
}

if ($action === 'backup_list') {
    if (empty($_SESSION['saylo_admin'])) err('Unauthorized', 401);
    $backupDir = dirname(__DIR__) . '/storage/backups';
    $files = glob($backupDir.'/backup_*.json') ?: [];
    usort($files, function($a,$b){ return filemtime($b)-filemtime($a); }); // newest first
    $list = array_map(function($f){
        return ['name'=>basename($f),'size'=>filesize($f),'time'=>date('d M Y, h:i A',filemtime($f))];
    }, $files);
    ok($list);
}

if ($action === 'backup_restore') {
    if (empty($_SESSION['saylo_admin'])) err('Unauthorized', 401);
    $json = $body['data'] ?? null;
    if (!$json || !isset($json['tables'])) err('Invalid backup data');

    $restored = [];
    foreach ($json['tables'] as $tbl => $rows) {
        // Safety: sirf allowed tables
        $allowed = ['saylo_products','saylo_testimonials','saylo_reviews',
                    'saylo_orders','saylo_enquiries','saylo_settings'];
        if (!in_array($tbl, $allowed)) continue;
        if (!is_array($rows) || empty($rows)) { $restored[$tbl]=0; continue; }

        // Table clear karo
        $db->exec("DELETE FROM `$tbl`");

        // Rows insert karo
        $cols = array_keys($rows[0]);
        // id exclude karo (auto_increment)
        $insertCols = array_filter($cols, fn($c)=>$c!=='id');
        $ph = implode(',', array_fill(0, count($insertCols), '?'));
        $colStr = implode(',', array_map(fn($c)=>"`$c`", $insertCols));
        $stmt = $db->prepare("INSERT INTO `$tbl` ($colStr) VALUES ($ph)");
        $count = 0;
        foreach ($rows as $row) {
            $vals = array_map(fn($c)=>$row[$c], $insertCols);
            try { $stmt->execute(array_values($vals)); $count++; } catch(Exception $e){}
        }
        $restored[$tbl] = $count;
    }
    ok(['restored'=>$restored]);
}

if ($action === 'backup_download') {
    if (empty($_SESSION['saylo_admin'])) err('Unauthorized', 401);
    $fname = basename($_GET['file'] ?? $body['file'] ?? '');
    if (!$fname || !preg_match('/^backup_\d{8}_\d{6}\.json$/', $fname)) err('Invalid filename');
    $path = dirname(__DIR__) . '/storage/backups/' . $fname;
    if (!file_exists($path)) err('File not found');
    $data = json_decode(file_get_contents($path), true);
    ok($data);
}

// Unknown action — yahan aata hai tabhi jab koi bhi action match nahi hua
err('Unknown action: '.$action, 404);
