<?php
require_once '../sys/config.php';
require_once '../sys/database.php';
require_once '../sys/auth.php';
require_once '../sys/crypto.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    tpsno_api_respond(['code' => 405, 'message' => 'Method Not Allowed'], 405);
    exit;
}

$input = tpsno_api_input();
$db    = Database::getInstance();
$appId = is_string($input['app_id'] ?? null) ? $input['app_id'] : '';

if (tpsno_crypto_is_encrypted_input($input)) {
    // ---------- v2：加密信封（推荐，请求/响应双向加密） ----------
    $app = $db->fetch("SELECT * FROM applications WHERE app_id = ? AND status = 'active'", [$appId]);
    if (!$app) {
        tpsno_api_respond(['code' => 401, 'message' => '应用验证失败'], 401);
        exit;
    }
    $payload = tpsno_crypto_open($app, $input);
    if (!is_array($payload)) {
        tpsno_api_respond(['code' => 401, 'message' => '加密请求校验失败（签名/时间戳/重放）'], 401);
        exit;
    }
    // 后续响应自动加密，并绑定本次请求 nonce
    tpsno_crypto_set_context($app, (string)$input['nonce']);
    $input = array_merge($input, $payload);
} else {
    // ---------- 旧版明文兼容（仅未开启强制加密的应用可用） ----------
    $secret = is_string($input['app_secret'] ?? null) ? $input['app_secret'] : '';
    $app = $db->fetch(
        "SELECT * FROM applications WHERE app_id = ? AND app_secret = ? AND status = 'active'",
        [$appId, $secret]
    );
    if (!$app) {
        tpsno_api_respond(['code' => 401, 'message' => '应用验证失败'], 401);
        exit;
    }
    if (!empty($app['require_enc'])) {
        tpsno_api_respond(['code' => 403, 'message' => '该应用已开启强制加密通讯，请使用加密客户端'], 403);
        exit;
    }
}

$_POST = is_array($input) ? $input : [];

foreach (['action', 'card', 'device_id'] as $key) {
    if (isset($_POST[$key]) && !is_string($_POST[$key])) {
        tpsno_api_respond(['code' => 400, 'message' => '参数格式错误'], 400);
        exit;
    }
}

$action = $_POST['action'] ?? '';

/**
 * 检查设备码是否已被其他用户绑定（用于用户VIP绑定的唯一性校验）
 * 返回被绑定的用户ID，如果未绑定返回0
 */
function isDeviceBoundToOtherUser($db, $deviceId, $currentUserId) {
    // 注意：只统计仍有效的 VIP 记录，已过期记录不占用设备
    $bound = $db->fetch(
        "SELECT user_id FROM user_app_vip WHERE device_id = ? AND user_id != ?
         AND (vip_type = 'permanent' OR expire_at IS NULL OR expire_at > NOW()) LIMIT 1",
        [$deviceId, $currentUserId]
    );
    return $bound ? $bound['user_id'] : 0;
}

/**
 * 判断卡密是否已过期（任何类型只要设置了 expire_at 且早于当前时间即视为过期）
 */
function isCardExpired($card) {
    return !empty($card['expire_at']) && strtotime($card['expire_at']) < time();
}

/**
 * 统一拒绝一张已过期的卡密：清理解绑、标记 expired 状态，并返回到期信息
 * 这样后续任何请求该卡密的动作都会一律被拒绝并明确提示"卡密已过期"
 */
function rejectExpiredCard($db, $card) {
    $db->query("DELETE FROM card_devices WHERE card_id = ?", [$card['id']]);
    $db->update('cards', ['status' => 'expired'], 'id = ?', [$card['id']]);
    return ['code'=>400, 'status'=>false, 'message'=>'卡密已过期'];
}

/**
 * 检查并清理用户过期的 VIP 记录（试用/时长 VIP 到期后自动失效）
 * 返回被清理的记录是否包含全局 VIP，便于同步 users.global_vip 标志
 */
function purgeExpiredUserVip($db, $userId) {
    if ($userId <= 0) return false;
    $expired = $db->fetchAll(
        "SELECT * FROM user_app_vip WHERE user_id = ? AND vip_type = 'time'
         AND expire_at IS NOT NULL AND expire_at < NOW()",
        [$userId]
    );
    if (empty($expired)) return false;

    $hadGlobal = false;
    foreach ($expired as $vip) {
        if ($vip['app_id'] === null || (int)$vip['app_id'] === 0) $hadGlobal = true;
        $db->query("DELETE FROM user_app_vip WHERE id = ?", [$vip['id']]);
    }
    // 全局 VIP 失效后同步清除 users.global_vip 标志
    if ($hadGlobal) {
        $stillGlobal = $db->fetch(
            "SELECT id FROM user_app_vip WHERE user_id = ? AND (app_id IS NULL OR app_id = 0) LIMIT 1",
            [$userId]
        );
        if (!$stillGlobal) {
            $db->update('users', ['global_vip' => 0], 'id = ?', [$userId]);
        }
    }
    return $hadGlobal;
}

function checkAnyVipAndBindDevice($db, $userId, $appId, $deviceId) {
    if ($userId <= 0) return ['code'=>400, 'status'=>false, 'message'=>'无效用户'];
    $user = $db->fetch("SELECT * FROM users WHERE id = ? AND status = 'active'", [$userId]);
    if (!$user) return ['code'=>400, 'status'=>false, 'message'=>'用户不存在或被封禁'];

    // 先清理所有已过期的 VIP（试用/时长 VIP 到期即自动失效，VIP 身份消失）
    purgeExpiredUserVip($db, $userId);

    // 检查设备码是否已被其他用户绑定（设备唯一性校验）
    $otherUserId = isDeviceBoundToOtherUser($db, $deviceId, $userId);
    if ($otherUserId > 0) {
        return ['code'=>400, 'status'=>false, 'message'=>'该设备码已被其他用户绑定，不允许重复绑定'];
    }

    // 全局VIP (app_id IS NULL)
    $globalVip = $db->fetch("SELECT * FROM user_app_vip WHERE user_id = ? AND app_id IS NULL", [$userId]);
    if ($globalVip) {
        if (empty($globalVip['device_id'])) {
            $stmt = $db->query("UPDATE user_app_vip SET device_id = ? WHERE id = ? AND device_id IS NULL", [$deviceId, $globalVip['id']]);
            if ($stmt->rowCount() === 1) return ['code'=>200, 'status'=>true, 'message'=>'全局VIP验证通过，设备已绑定'];
            else return ['code'=>400, 'status'=>false, 'message'=>'全局VIP已被其他设备抢先绑定'];
        } elseif ($globalVip['device_id'] === $deviceId) return ['code'=>200, 'status'=>true, 'message'=>'全局VIP验证通过'];
        else return ['code'=>400, 'status'=>false, 'message'=>'全局VIP已绑定其他设备'];
    }

    // 应用VIP
    $appVip = $db->fetch("SELECT * FROM user_app_vip WHERE user_id = ? AND app_id = ?", [$userId, $appId]);
    if ($appVip) {
        if ($appVip['vip_type'] == 'time' && $appVip['expire_at'] && strtotime($appVip['expire_at']) < time()) {
            $db->query("DELETE FROM user_app_vip WHERE id = ?", [$appVip['id']]);
            return ['code'=>400, 'status'=>false, 'message'=>'应用VIP已过期'];
        }
        if (empty($appVip['device_id'])) {
            $stmt = $db->query("UPDATE user_app_vip SET device_id = ? WHERE id = ? AND device_id IS NULL", [$deviceId, $appVip['id']]);
            if ($stmt->rowCount() === 1) return ['code'=>200, 'status'=>true, 'message'=>'应用VIP验证通过，设备已绑定'];
            else return ['code'=>400, 'status'=>false, 'message'=>'应用VIP已被其他设备抢先绑定'];
        } elseif ($appVip['device_id'] === $deviceId) return ['code'=>200, 'status'=>true, 'message'=>'应用VIP验证通过'];
        else return ['code'=>400, 'status'=>false, 'message'=>'应用VIP已绑定其他设备'];
    }

    return ['code'=>400, 'status'=>false, 'message'=>'未开通任何VIP'];
}

/**
 * 多设备卡密验证
 */
function validateCardWithMultiDevice($db, $card, $deviceId, $action) {
    if ($card === '') {
        return ['code'=>400, 'status'=>false, 'message'=>'请提供卡密'];
    }

    $c = $db->fetch("SELECT * FROM cards WHERE card_number = ?", [$card]);
    if (!$c) return ['code'=>400, 'status'=>false, 'message'=>'卡密不存在'];

    // 过期优先级最高：任何类型、任何动作，只要卡密已过期就一律拒绝并返回到期信息
    if ($c['status'] === 'expired' || isCardExpired($c)) {
        return rejectExpiredCard($db, $c);
    }
    if ($c['status'] == 'banned') return ['code'=>400, 'status'=>false, 'message'=>'卡密已被封禁'];

    $maxDevices = max(1, (int)($c['max_devices'] ?? 1));
    $cardId = $c['id'];

    if ($action == 'validate') {
        if ($c['status'] == 'unused') {
            // 生成卡密时未设置到期时间（首次使用），则按 duration 从现在开始计算到期时间
            $expire = $c['expire_at'] ?: (($c['duration'] > 0) ? date('Y-m-d H:i:s', time() + $c['duration']) : null);
            $db->insert('card_devices', ['card_id' => $cardId, 'device_id' => $deviceId]);
            $db->update('cards', [
                'device_id' => $deviceId,
                'status' => 'used',
                'used_at' => date('Y-m-d H:i:s'),
                'expire_at' => $expire
            ], 'id=?', [$cardId]);
            return ['code'=>200, 'status'=>true, 'message'=>'验证成功，设备已绑定'];
        } elseif ($c['status'] == 'used') {
            // 检查设备是否已绑定到此卡密
            $existingDevice = $db->fetch(
                "SELECT * FROM card_devices WHERE card_id = ? AND device_id = ?",
                [$cardId, $deviceId]
            );
            if ($existingDevice) {
                // 设备已绑定，验证通过
                $db->update('cards', ['used_at'=>date('Y-m-d H:i:s')], 'id=?', [$cardId]);
                return ['code'=>200, 'status'=>true, 'message'=>'验证成功（设备重连）'];
            }

            // 设备未绑定，检查是否还能绑定更多设备
            $deviceCount = $db->fetch(
                "SELECT COUNT(*) as cnt FROM card_devices WHERE card_id = ?",
                [$cardId]
            )['cnt'] ?? 0;

            if ($deviceCount >= $maxDevices) {
                return ['code'=>400, 'status'=>false, 'message'=>'卡密设备绑定已达上限(' . $maxDevices . '个)，无法绑定新设备'];
            }

            // 允许绑定新设备
            $db->insert('card_devices', ['card_id' => $cardId, 'device_id' => $deviceId]);
            $db->update('cards', ['used_at'=>date('Y-m-d H:i:s')], 'id=?', [$cardId]);
            return ['code'=>200, 'status'=>true, 'message'=>'验证成功，新设备已绑定(' . ($deviceCount + 1) . '/' . $maxDevices . ')'];
        }
    } else { // heartbeat
        if ($card === '') return ['code'=>400, 'status'=>false, 'message'=>'缺少卡密'];
        // 心跳：检查设备是否在card_devices中（过期已在函数开头统一拒绝）
        $existingDevice = $db->fetch(
            "SELECT * FROM card_devices cd JOIN cards c ON cd.card_id = c.id 
             WHERE c.card_number = ? AND cd.device_id = ? AND c.status = 'used'",
            [$card, $deviceId]
        );
        if (!$existingDevice) return ['code'=>400, 'status'=>false, 'message'=>'心跳失败：设备未绑定此卡密'];

        return ['code'=>200, 'status'=>true, 'message'=>'心跳成功'];
    }

    return ['code'=>400, 'status'=>false, 'message'=>'卡密验证失败'];
}

switch ($action) {
    case 'get_info':
        tpsno_api_respond([
            'code'=>200,
            'announcement'=>$app['announcement']??'',
            'version'=>$app['version'],
            'force_update'=>$app['force_update'],
            'free_mode'=>$app['free_mode']
        ]);
        break;

    case 'validate':
    case 'heartbeat':
        $card      = $_POST['card'] ?? '';
        $device_id = $_POST['device_id'] ?? '';
        $user_id   = (int)($_POST['user_id'] ?? 0);

        if ($app['free_mode']) {
            tpsno_api_respond(['code'=>200,'message'=>'免费模式验证通过']);
            break;
        }

        // VIP验证
        if ($user_id > 0) {
            $vipResult = checkAnyVipAndBindDevice($db, $user_id, $app['id'], $device_id);
            tpsno_api_respond(['code'=>$vipResult['code'], 'message'=>$vipResult['message']]);
            break;
        }

        // 卡密验证（多设备支持）
        if (!empty($card)) {
            $cardResult = validateCardWithMultiDevice($db, $card, $device_id, $action);
            tpsno_api_respond(['code'=>$cardResult['code'], 'message'=>$cardResult['message']]);
            break;
        }

        tpsno_api_respond(['code'=>400,'message'=>'请提供卡密或用户凭证']);
        break;

    case 'trial_validate':
        // 试用验证：检查用户是否有有效的试用记录
        $user_id   = (int)($_POST['user_id'] ?? 0);
        $device_id = $_POST['device_id'] ?? '';
        if ($user_id <= 0 || empty($device_id)) {
            tpsno_api_respond(['code'=>400,'message'=>'缺少参数']);
            break;
        }
        $trial = $db->fetch(
            "SELECT tr.*, a.name AS app_name FROM trial_records tr 
             JOIN applications a ON tr.app_id = a.id 
             WHERE tr.user_id = ? AND (tr.expire_at IS NULL OR tr.expire_at > NOW())
             ORDER BY tr.expire_at DESC LIMIT 1",
            [$user_id]
        );
        if ($trial) {
            // 试用设备绑定
            if (empty($trial['device_id'])) {
                $db->update('trial_records', ['device_id' => $device_id], 'id = ?', [$trial['id']]);
            } elseif ($trial['device_id'] !== $device_id) {
                tpsno_api_respond(['code'=>400,'message'=>'试用已绑定其他设备']);
                break;
            }
            tpsno_api_respond([
                'code'=>200,
                'message'=>'试用验证通过',
                'expire_time'=>$trial['expire_at'],
                'app_name'=>$trial['app_name']
            ]);
        } else {
            tpsno_api_respond(['code'=>400,'message'=>'无有效试用记录']);
        }
        break;

    case 'self_unbind':
        // 保持原逻辑
        break;

    default:
        tpsno_api_respond(['code'=>400,'message'=>'未知操作']);
}