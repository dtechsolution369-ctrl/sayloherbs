<?php
require_once dirname(__DIR__) . '/config/saylo_config.php';
header('Content-Type: application/json');
$db = getDB();
try {
    $s = $db->query("SELECT `value` FROM saylo_settings WHERE `key` = 'hero_banners'");
    $val = $s->fetchColumn();
    $decoded = json_decode($val, true);
    echo json_encode([
        'h1img' => $decoded['h1img'] ?? 'EMPTY',
        'h2img' => $decoded['h2img'] ?? 'EMPTY',
        'h3img' => $decoded['h3img'] ?? 'EMPTY',
        'h1pill' => $decoded['h1pill'] ?? '',
        'h2pill' => $decoded['h2pill'] ?? '',
    ], JSON_PRETTY_PRINT);
} catch(Exception $e) {
    echo json_encode(['error' => $e->getMessage()]);
}
?>
