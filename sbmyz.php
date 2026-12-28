<?php
require_once '../sys/config.php';
require_once '../sys/database.php';
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    die(json_encode(['code'=>405, 'message'=>'Method Not Allowed']));
}

$device_id = $_POST['device_id'] ?? '';
$user_id   = (int)($_POST['user_id'] ?? 0);
$card      = $_POST['card'] ?? '';

if (empty($device_id)) {
    http_response_code(400);
    die(json_encode(['code'=>400, 'message'=>'缺少 device_id']));
}

$db = Database::getInstance();

// 1. 如果提供了 user_id，检查是否有绑定此设备的 VIP（全局或应用）且未过期
if ($user_id > 0) {
    // 全局VIP (app_id IS NULL) 且设备匹配
    $globalVip = $db->fetch(
        "SELECT * FROM user_app_vip 
         WHERE user_id = ? AND app_id IS NULL AND device_id = ? AND (expire_at IS NULL OR expire_at > NOW())",
        [$user_id, $device_id]
    );
    if ($globalVip) {
        echo json_encode(['code'=>200, 'message'=>'全局VIP设备验证通过']);
        exit;
    }

    // 应用VIP 设备匹配且未过期
    $appVip = $db->fetch(
        "SELECT * FROM user_app_vip 
         WHERE user_id = ? AND app_id IS NOT NULL AND device_id = ? AND (expire_at IS NULL OR expire_at > NOW())",
        [$user_id, $device_id]
    );
    if ($appVip) {
        echo json_encode(['code'=>200, 'message'=>'应用VIP设备验证通过']);
        exit;
    }

    // 检查试用记录
    $trial = $db->fetch(
        "SELECT * FROM trial_records 
         WHERE user_id = ? AND device_id = ? AND (expire_at IS NULL OR expire_at > NOW())",
        [$user_id, $device_id]
    );
    if ($trial) {
        echo json_encode(['code'=>200, 'message'=>'试用设备验证通过', 'expire_time'=>$trial['expire_at']]);
        exit;
    }

    // 未找到任何有效的绑定VIP
    http_response_code(403);
    echo json_encode(['code'=>403, 'message'=>'设备未绑定有效VIP或已过期']);
    exit;
}

// 2. 如果提供了卡密，检查卡密是否绑定此设备（多设备支持）且未过期
if (!empty($card)) {
    $cardData = $db->fetch(
        "SELECT c.* FROM cards c 
         JOIN card_devices cd ON cd.card_id = c.id 
         WHERE c.card_number = ? AND cd.device_id = ? AND c.status = 'used' 
         AND (c.expire_at IS NULL OR c.expire_at > NOW())",
        [$card, $device_id]
    );
    if ($cardData) {
        echo json_encode(['code'=>200, 'message'=>'卡密设备验证通过']);
    } else {
        http_response_code(403);
        echo json_encode(['code'=>403, 'message'=>'设备未绑定有效卡密或已过期']);
    }
    exit;
}

// 3. 仅设备码，无其他凭证
http_response_code(400);
echo json_encode(['code'=>400, 'message'=>'请提供 user_id 或 card']);