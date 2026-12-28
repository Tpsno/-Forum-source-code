<?php
require_once '../sys/security.php';   // 关闭错误回显 + 会话安全
require_once '../sys/config.php';
require_once '../sys/database.php';

$codeRaw = $_GET['code'] ?? $_POST['code'] ?? '';
$code = is_string($codeRaw) ? trim($codeRaw) : '';
$userId = isset($_GET['user_id']) && is_scalar($_GET['user_id']) ? (int)$_GET['user_id'] : 0;

if (strlen($code) !== 12) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    die('无效的获取码');
}

$db = Database::getInstance();
$purchase = $db->fetch(
    "SELECT wp.code, wi.file_content, wp.buyer_id 
     FROM workshop_purchases wp 
     JOIN workshop_items wi ON wp.item_id = wi.id 
     WHERE wp.code = ?",
    [$code]
);

if (!$purchase) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    die('获取码无效');
}

// 如果提供了 user_id，验证归属
if ($userId > 0 && $purchase['buyer_id'] != $userId) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    die('请勿使用他人的获取码');
}

header('Content-Type: text/plain; charset=utf-8');
echo $purchase['file_content'];