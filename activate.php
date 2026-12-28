<?php
require_once '../sys/config.php';
require_once '../sys/database.php';
require_once '../sys/auth.php';
header('Content-Type: application/json; charset=utf-8');

$auth = new Auth();
$user = $auth->verifyApiToken();
if (!$user) {
    http_response_code(401);
    die(json_encode(['code'=>401,'message'=>'未授权']));
}

$card = trim($_POST['card'] ?? '');
if ($card === '') die(json_encode(['code'=>400,'message'=>'请提供激活码']));

$db = Database::getInstance();
$cardData = $db->fetch("SELECT * FROM cards WHERE card_number = ? AND status = 'unused'", [$card]);
if (!$cardData) die(json_encode(['code'=>400,'message'=>'激活码无效或已使用']));
if (!in_array($cardData['type'], ['vip','global_vip'])) die(json_encode(['code'=>400,'message'=>'非VIP卡']));

$uid = $user['id'];
$now = date('Y-m-d H:i:s');
if ($cardData['type'] == 'global_vip') {
    $db->query("INSERT INTO user_app_vip (user_id, app_id, vip_type, expire_at, device_id) VALUES (?, 0, 'permanent', NULL, NULL) ON DUPLICATE KEY UPDATE vip_type='permanent', expire_at=NULL, device_id=NULL", [$uid]);
    $db->update('users', ['global_vip' => 1], 'id = ?', [$uid]);
} elseif ($cardData['type'] == 'vip' && $cardData['app_id']) {
    $expire = ($cardData['duration'] > 0) ? date('Y-m-d H:i:s', time() + $cardData['duration']) : null;
    $db->query("INSERT INTO user_app_vip (user_id, app_id, vip_type, expire_at, device_id) VALUES (?, ?, ?, ?, NULL) ON DUPLICATE KEY UPDATE vip_type = ?, expire_at = ?, device_id = NULL", [$uid, $cardData['app_id'], ($cardData['duration']==0?'permanent':'time'), $expire, ($cardData['duration']==0?'permanent':'time'), $expire]);
}
$db->update('cards', ['status'=>'used', 'used_by'=>$uid, 'used_at'=>$now], 'id=?', [$cardData['id']]);
echo json_encode(['code'=>200,'message'=>'激活成功']);