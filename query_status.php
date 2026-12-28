<?php
/**
 * Tpsno 查询 API - 供机器人插件调用
 * 支持 GET/POST 请求，根据卡密或用户名查询状态与到期时间
 *
 * 参数:
 *   card     - 卡密（卡号）
 *   username - 用户名
 *
 * 返回 JSON:
 *   code: 200/400/404
 *   message: 状态描述
 *   results: { type: 'card'|'user', data: {...} }
 */
require_once '../sys/config.php';
require_once '../sys/database.php';
header('Content-Type: application/json; charset=utf-8');

// ========== 参数获取与校验 ==========
$card     = trim($_REQUEST['card'] ?? '');
$username = trim($_REQUEST['username'] ?? '');

if (empty($card) && empty($username)) {
    http_response_code(400);
    die(json_encode(['code' => 400, 'message' => '请提供卡密(card)或用户名(username)参数']));
}

$db = Database::getInstance();

// ========================
//  按卡密查询
// ========================
if (!empty($card)) {
    $cardData = $db->fetch(
        "SELECT c.*, a.name AS app_name
         FROM cards c
         LEFT JOIN applications a ON c.app_id = a.id
         WHERE c.card_number = ?",
        [$card]
    );

    if (!$cardData) {
        http_response_code(404);
        die(json_encode(['code' => 404, 'message' => '卡密不存在']));
    }

    // 获取设备绑定记录
    $devices = $db->fetchAll(
        "SELECT device_id, bound_at FROM card_devices WHERE card_id = ?",
        [$cardData['id']]
    );

    // 获取使用者信息
    $userInfo = null;
    if ($cardData['used_by']) {
        $userInfo = $db->fetch(
            "SELECT id, username, email, role, status, last_active FROM users WHERE id = ?",
            [$cardData['used_by']]
        );
    }

    // 判断是否已过期（到期时间早于当前时间且为 time 类型）
    $isExpired = false;
    if ($cardData['type'] === 'time' && $cardData['expire_at']) {
        $isExpired = strtotime($cardData['expire_at']) < time();
    }

    echo json_encode([
        'code'    => 200,
        'message' => '查询成功',
        'results' => [
            'type' => 'card',
            'data' => [
                'card_number'  => $cardData['card_number'],
                'app_name'     => $cardData['app_name'] ?? 'N/A',
                'card_type'    => $cardData['type'],
                'status'       => $cardData['status'],
                'is_expired'   => $isExpired,
                'max_devices'  => (int)($cardData['max_devices'] ?? 1),
                'devices'      => $devices,
                'used_by'      => $cardData['used_by'] ? [
                    'user_id'     => $userInfo['id'] ?? $cardData['used_by'],
                    'username'    => $userInfo['username'] ?? '未知用户',
                    'user_status' => $userInfo['status'] ?? 'unknown'
                ] : null,
                'used_at'      => $cardData['used_at'],
                'expire_at'    => $cardData['expire_at'],
                'created_at'   => $cardData['created_at']
            ]
        ]
    ]);
    exit;
}

// ========================
//  按用户名查询
// ========================
if (!empty($username)) {
    $user = $db->fetch(
        "SELECT id, username, email, role, global_vip, status, last_active, created_at
         FROM users WHERE username = ?",
        [$username]
    );

    if (!$user) {
        http_response_code(404);
        die(json_encode(['code' => 404, 'message' => '用户不存在']));
    }

    // 全局VIP
    $globalVip = $db->fetch(
        "SELECT vip_type, expire_at, device_id, created_at
         FROM user_app_vip WHERE user_id = ? AND app_id IS NULL",
        [$user['id']]
    );

    // 检查全局VIP是否过期
    $globalVipExpired = false;
    if ($globalVip && $globalVip['vip_type'] === 'time' && $globalVip['expire_at']) {
        $globalVipExpired = strtotime($globalVip['expire_at']) < time();
    }

    // 各应用VIP
    $appVips = $db->fetchAll(
        "SELECT uav.vip_type, uav.expire_at, uav.device_id, uav.created_at, a.name AS app_name
         FROM user_app_vip uav
         LEFT JOIN applications a ON uav.app_id = a.id
         WHERE uav.user_id = ? AND uav.app_id IS NOT NULL
         ORDER BY uav.expire_at DESC",
        [$user['id']]
    );

    // 标记各应用VIP是否过期
    foreach ($appVips as &$vip) {
        $vip['is_expired'] = false;
        if ($vip['vip_type'] === 'time' && $vip['expire_at']) {
            $vip['is_expired'] = strtotime($vip['expire_at']) < time();
        }
    }
    unset($vip);

    // 该用户使用过的卡密（最近5条）
    $userCards = $db->fetchAll(
        "SELECT c.card_number, c.type, c.status, c.expire_at, c.used_at, a.name AS app_name
         FROM cards c
         LEFT JOIN applications a ON c.app_id = a.id
         WHERE c.used_by = ?
         ORDER BY c.used_at DESC
         LIMIT 10",
        [$user['id']]
    );

    echo json_encode([
        'code'    => 200,
        'message' => '查询成功',
        'results' => [
            'type' => 'user',
            'data' => [
                'user_id'     => $user['id'],
                'username'    => $user['username'],
                'email'       => $user['email'],
                'role'        => $user['role'],
                'status'      => $user['status'],
                'global_vip'  => (bool)$user['global_vip'],
                'last_active' => $user['last_active'],
                'created_at'  => $user['created_at'],
                'global_vip_info' => $globalVip ? [
                    'vip_type'   => $globalVip['vip_type'],
                    'expire_at'  => $globalVip['expire_at'],
                    'is_expired' => $globalVipExpired,
                    'device_id'  => $globalVip['device_id']
                ] : null,
                'app_vips' => $appVips,
                'cards'    => $userCards
            ]
        ]
    ]);
    exit;
}
