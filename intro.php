<?php
/**
 * 挂圈人物介绍 API（供 AstrBot 插件读取）
 *
 * 认证：token（与 api/bot.php 共用 sys/bot_config.php 里的 BOT_API_TOKEN）
 *
 * 用法：
 *   GET/POST api/intro.php?action=list&token=xxx&limit=10
 *   GET/POST api/intro.php?action=list&token=xxx&keyword=关键词
 *   GET/POST api/intro.php?action=list&token=xxx&after_id=12&order=asc   （轮询新人物）
 *   GET/POST api/intro.php?action=detail&token=xxx&id=3
 *   GET/POST api/intro.php?action=latest_id&token=xxx
 */
require_once '../sys/security.php';
require_once '../sys/config.php';
require_once '../sys/database.php';
require_once '../sys/bot_config.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

// ---------- 认证 ----------
$tokenRaw = $_GET['token'] ?? $_POST['token'] ?? '';
$token = is_string($tokenRaw) ? trim($tokenRaw) : '';
if ($token === '' || !hash_equals(BOT_API_TOKEN, $token)) {
    http_response_code(403);
    die(json_encode(['code' => 403, 'message' => '无效的 API token（请核对网站端 BOT_API_TOKEN 与插件配置是否一致）']));
}

/**
 * 读取字符串参数（拒绝数组注入）
 */
function intro_str(array $src, string $key, string $default = ''): string {
    $value = $src[$key] ?? $default;
    if (is_string($value)) {
        return trim($value);
    }
    if (is_int($value) || is_float($value)) {
        return (string)$value;
    }
    return $default;
}

function intro_int(array $src, string $key, int $default = 0): int {
    $value = $src[$key] ?? $default;
    if (is_int($value)) return $value;
    if (is_string($value) && preg_match('/^-?\d+$/', $value)) return (int)$value;
    return $default;
}

$params = array_merge($_GET, $_POST);
$action = intro_str($params, 'action', 'list');

$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
$scheme = $isHttps ? 'https' : 'http';

// 论坛地址跟随本次请求实际访问的域名，不使用安装时写死的 SITE_URL
$host = $_SERVER['HTTP_HOST'] ?? ($_SERVER['HTTP_X_FORWARDED_HOST'] ?? 'localhost');
$host = is_string($host) ? trim(explode(',', $host)[0]) : 'localhost';
$host = preg_replace('/[^A-Za-z0-9.\-:\[\]]/', '', $host);
if ($host === '') {
    $host = 'localhost';
}
$siteBase = $scheme . '://' . $host;

$db = Database::getInstance();

/**
 * 统一输出人物信息（匿名时不暴露用户名）
 */
function intro_format(array $row, string $siteBase): array {
    $username = (string)($row['username'] ?? '');
    $author = ((int)$row['is_anonymous'] === 1)
        ? '匿名'
        : ($username !== '' ? $username : '已注销用户');

    return [
        'id'           => (int)$row['id'],
        'title'        => (string)$row['title'],
        'description'  => (string)($row['description'] ?? ''),
        'content'      => (string)$row['content'],
        'author'       => $author,
        'is_anonymous' => (bool)$row['is_anonymous'],
        'good_count'   => (int)$row['good_count'],
        'bad_count'    => (int)$row['bad_count'],
        'created_at'   => (string)($row['created_at'] ?? ''),
        'url'          => $siteBase . '/intro_view.php?id=' . (int)$row['id'],
    ];
}

$selectSql = "SELECT p.id, p.title, p.description, p.content, p.is_anonymous,
                     p.good_count, p.bad_count, p.created_at, u.username
              FROM intro_people p
              LEFT JOIN users u ON p.user_id = u.id";

switch ($action) {
    case 'latest_id':
        $maxRow = $db->fetch("SELECT MAX(p.id) AS max_id FROM intro_people p WHERE p.status = 'active'");
        $maxId = is_array($maxRow) ? (int)($maxRow['max_id'] ?? 0) : 0;
        echo json_encode([
            'code'    => 200,
            'message' => 'ok',
            'data'    => ['max_id' => $maxId],
        ], JSON_UNESCAPED_UNICODE);
        break;

    case 'detail':
        $id = intro_int($params, 'id', 0);
        if ($id <= 0) {
            http_response_code(400);
            die(json_encode(['code' => 400, 'message' => '缺少有效的 id']));
        }
        $row = $db->fetch($selectSql . " WHERE p.id = ? AND p.status = 'active' LIMIT 1", [$id]);
        if (!$row) {
            http_response_code(404);
            die(json_encode(['code' => 404, 'message' => '人物介绍不存在或已删除']));
        }
        echo json_encode([
            'code'    => 200,
            'message' => 'ok',
            'data'    => intro_format($row, $siteBase),
        ], JSON_UNESCAPED_UNICODE);
        break;

    case 'list':
    case 'latest':
    default:
        $limit   = intro_int($params, 'limit', 10);
        $limit   = max(1, min($limit, 50));
        $afterId = intro_int($params, 'after_id', 0);
        $keyword = intro_str($params, 'keyword', '');
        $order   = strtolower(intro_str($params, 'order', '')) === 'asc' ? 'ASC' : 'DESC';

        $where = " WHERE p.status = 'active'";
        $sqlParams = [];

        if ($afterId > 0) {
            $where .= " AND p.id > ?";
            $sqlParams[] = $afterId;
            if (intro_str($params, 'order', '') === '') {
                $order = 'ASC'; // 轮询新内容默认按 id 升序，保证顺序推送
            }
        }

        if ($keyword !== '') {
            $like = '%' . $keyword . '%';
            $where .= " AND (p.title LIKE ? OR p.description LIKE ? OR p.content LIKE ?)";
            $sqlParams[] = $like;
            $sqlParams[] = $like;
            $sqlParams[] = $like;
        }

        $rows = $db->fetchAll(
            $selectSql . $where . " ORDER BY p.id $order LIMIT $limit",
            $sqlParams
        );

        $items = [];
        foreach ($rows as $row) {
            $items[] = intro_format($row, $siteBase);
        }

        echo json_encode([
            'code'    => 200,
            'message' => 'ok',
            'data'    => ['items' => $items, 'count' => count($items)],
        ], JSON_UNESCAPED_UNICODE);
        break;
}
