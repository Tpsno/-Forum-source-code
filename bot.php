<?php
/**
 * 论坛信息查询 API（供 QQ 机器人插件调用）
 * 认证方式：URL 参数 token 需与 sys/bot_config.php 中的 BOT_API_TOKEN 一致
 * 不改数据库，纯查询接口
 *
 * 用法：
 *   GET/POST api/bot.php?action=latest_posts&token=xxx&limit=10
 *   GET/POST api/bot.php?action=card_info&token=xxx&card=卡密
 *   GET/POST api/bot.php?action=user_info&token=xxx&user=用户名或ID
 */
require_once '../sys/security.php';   // 关闭错误回显 + 会话安全
require_once '../sys/config.php';
require_once '../sys/database.php';
require_once '../sys/auth.php';
require_once '../sys/bot_config.php';   // BOT_API_TOKEN 共享配置
header('Content-Type: application/json; charset=utf-8');
// 禁止 CDN / 浏览器缓存接口响应，避免缓存导致旧的校验结果被复用
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

// ---------- 认证 ----------
$tokenRaw = $_GET['token'] ?? $_POST['token'] ?? '';
$token = is_string($tokenRaw) ? trim($tokenRaw) : '';
if ($token === '' || !hash_equals(BOT_API_TOKEN, $token)) {
    http_response_code(403);
    die(json_encode(['code'=>403, 'message'=>'无效的 API token（请核对插件配置与网站端 BOT_API_TOKEN 是否完全一致）']));
}

$actionRaw = $_GET['action'] ?? $_POST['action'] ?? '';
$action = is_string($actionRaw) ? trim($actionRaw) : '';
$db = Database::getInstance();

// ---------- 路由 ----------
switch ($action) {

    // 最新帖子列表
    case 'latest_posts':
        $limit = min(max(1, (int)($_GET['limit'] ?? $_POST['limit'] ?? 10)), 50);
        $posts = $db->fetchAll(
            "SELECT p.id, p.title, p.views, p.is_pinned, p.is_anonymous, p.created_at, p.updated_at,
                    u.username,
                    b.name AS board_name, b.id AS board_id,
                    s.name AS section_name
             FROM forum_posts p
             JOIN users u ON p.user_id = u.id
             JOIN forum_boards b ON p.board_id = b.id
             JOIN forum_sections s ON b.section_id = s.id
             ORDER BY p.created_at DESC
             LIMIT ?",
            [$limit]
        );
        $list = [];
        foreach ($posts as $p) {
            $list[] = [
                'id'           => (int)$p['id'],
                'title'        => $p['title'],
                'author'       => $p['is_anonymous'] ? '匿名用户' : $p['username'],
                'board'        => $p['board_name'],
                'section'      => $p['section_name'],
                'views'        => (int)$p['views'],
                'is_pinned'    => (bool)$p['is_pinned'],
                'is_anonymous' => (bool)$p['is_anonymous'],
                'created_at'   => $p['created_at'],
            ];
        }
        echo json_encode(['code'=>200, 'message'=>'ok', 'data'=>$list], JSON_UNESCAPED_UNICODE);
        break;

    // 卡密详细信息
    case 'card_info':
        $cardRaw = $_GET['card'] ?? $_POST['card'] ?? '';
        $card = is_string($cardRaw) ? trim($cardRaw) : '';
        if ($card === '') {
            http_response_code(400);
            die(json_encode(['code'=>400, 'message'=>'缺少 card 参数']));
        }
        $c = $db->fetch(
            "SELECT c.*, a.name AS app_name,
                    u.username AS used_by_name,
                    (SELECT COUNT(*) FROM card_devices cd WHERE cd.card_id = c.id) AS device_count
             FROM cards c
             LEFT JOIN applications a ON c.app_id = a.id
             LEFT JOIN users u ON c.used_by = u.id
             WHERE c.card_number = ?",
            [$card]
        );
        if (!$c) {
            http_response_code(404);
            die(json_encode(['code'=>404, 'message'=>'卡密不存在']));
        }
        $statusMap = ['unused'=>'未使用', 'used'=>'已使用', 'banned'=>'已封禁', 'expired'=>'已过期'];
        $typeMap   = ['time'=>'时长卡', 'vip'=>'VIP卡', 'global_vip'=>'全局VIP卡'];
        echo json_encode(['code'=>200, 'message'=>'ok', 'data'=>[
            'card_number'  => $c['card_number'],
            'app_name'     => $c['app_name'] ?: '全局',
            'type'         => $typeMap[$c['type']] ?? $c['type'],
            'status'       => $statusMap[$c['status']] ?? $c['status'],
            'duration'     => $c['duration'] ? round($c['duration']/86400, 1).'天' : '永久',
            'expire_at'    => $c['expire_at'] ?: '永不过期',
            'device_id'    => $c['device_id'] ?: '未绑定',
            'device_count' => (int)$c['device_count'],
            'max_devices'  => (int)$c['max_devices'],
            'used_by'      => $c['used_by_name'] ?: '未使用',
            'used_at'      => $c['used_at'] ?: '未使用',
            'created_at'   => $c['created_at'],
        ]], JSON_UNESCAPED_UNICODE);
        break;

    // 用户详细信息
    case 'user_info':
        $kwRaw = $_GET['user'] ?? $_POST['user'] ?? '';
        $kw = is_string($kwRaw) ? trim($kwRaw) : '';
        if ($kw === '') {
            http_response_code(400);
            die(json_encode(['code'=>400, 'message'=>'缺少 user 参数（用户名或用户ID）']));
        }
        $user = $db->fetch(
            "SELECT u.id, u.username, u.email, u.role, u.global_vip, u.status, u.created_at, u.last_active,
                    up.avatar, up.bio, up.name_color
             FROM users u
             LEFT JOIN user_profiles up ON u.id = up.user_id
             WHERE u.username = ? OR u.id = ?",
            [$kw, is_numeric($kw) ? (int)$kw : 0]
        );
        if (!$user) {
            http_response_code(404);
            die(json_encode(['code'=>404, 'message'=>'用户不存在']));
        }
        // 发帖数
        $postCount = (int)$db->fetch(
            "SELECT COUNT(*) AS c FROM forum_posts WHERE user_id = ?", [$user['id']]
        )['c'];
        // 回帖数
        $replyCount = (int)$db->fetch(
            "SELECT COUNT(*) AS c FROM forum_replies WHERE user_id = ?", [$user['id']]
        )['c'];
        // VIP 状态
        $vipRows = $db->fetchAll(
            "SELECT app_id, vip_type, expire_at FROM user_app_vip
             WHERE user_id = ? AND (vip_type = 'permanent' OR expire_at IS NULL OR expire_at > NOW())",
            [$user['id']]
        );
        $vipList = [];
        foreach ($vipRows as $v) {
            $appName = '全局VIP';
            if ($v['app_id']) {
                $app = $db->fetch("SELECT name FROM applications WHERE id = ?", [$v['app_id']]);
                $appName = $app ? $app['name'] : '应用#'.$v['app_id'];
            }
            $vipList[] = [
                'app'       => $appName,
                'type'      => $v['vip_type'] === 'permanent' ? '永久' : '时长',
                'expire_at' => $v['expire_at'] ?: '永不过期',
            ];
        }
        $roleMap = ['user'=>'普通用户', 'vip'=>'VIP', 'admin'=>'管理员', 'owner'=>'站长'];
        echo json_encode(['code'=>200, 'message'=>'ok', 'data'=>[
            'id'           => (int)$user['id'],
            'username'     => $user['username'],
            'email'        => $user['email'],
            'role'         => $roleMap[$user['role']] ?? $user['role'],
            'global_vip'   => (bool)$user['global_vip'],
            'status'       => $user['status'],
            'bio'          => $user['bio'] ?: '',
            'name_color'   => $user['name_color'] ?: '#ffffff',
            'registered'   => $user['created_at'],
            'last_active'  => $user['last_active'] ?: '从未活跃',
            'post_count'   => $postCount,
            'reply_count'  => $replyCount,
            'vip_list'     => $vipList,
        ]], JSON_UNESCAPED_UNICODE);
        break;

    default:
        http_response_code(400);
        die(json_encode(['code'=>400, 'message'=>'不支持的 action: '.$action]));
}
