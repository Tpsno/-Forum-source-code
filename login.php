<?php
require_once '../sys/security.php';   // 最先加载：关闭错误回显 + 会话安全
require_once '../sys/config.php';
require_once '../sys/database.php';
require_once '../sys/auth.php';
require_once '../sys/functions.php';   // 文件版限速（rate_limit_hit）
require_once '../sys/crypto.php';      // v2 加密信封（可选）

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

// v2：如果客户端用应用密钥加密了登录请求，则解密并把响应也加密
$cryptoInput = tpsno_api_input();
if (tpsno_crypto_is_encrypted_input($cryptoInput)) {
    $app = Database::getInstance()->fetch(
        "SELECT * FROM applications WHERE app_id = ? AND status = 'active'",
        [$cryptoInput['app_id']]
    );
    if (!$app) {
        tpsno_api_respond(['code' => 401, 'message' => '应用验证失败'], 401);
        exit;
    }
    $payload = tpsno_crypto_open($app, $cryptoInput);
    if (!is_array($payload)) {
        tpsno_api_respond(['code' => 401, 'message' => '加密请求校验失败'], 401);
        exit;
    }
    tpsno_crypto_set_context($app, (string)$cryptoInput['nonce']);
    $cryptoInput = array_merge($cryptoInput, $payload);
}
$_POST = is_array($cryptoInput) ? $cryptoInput : [];

if (!function_exists('api_json')) {
    function api_json($code, $message, $data = []) {
        tpsno_api_respond(array_merge(['code' => $code, 'message' => $message], $data), $code);
        exit;
    }
}

// 必须是字符串（数组注入直接拒，不进 trim / password_verify）
$rawU = $_POST['username'] ?? null;
$rawP = $_POST['password'] ?? null;
if (!is_string($rawU) || !is_string($rawP)) {
    api_json(400, '参数格式错误');
}

$username = trim($rawU);
$password = $rawP;
if ($username === '' || $password === '') {
    api_json(400, '用户名和密码不能为空');
}
// 长度上限，防超长输入拖死 bcrypt
if (strlen($username) > 64 || strlen($password) > 256) {
    api_json(400, '参数超长');
}

// 接口节流：单 IP 15 分钟 8 次、单账号 15 分钟 5 次
$ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
$ipKey   = 'api_login_ip:' . $ip;
$acctKey = 'api_login_acct:' . strtolower($username);
if (!rate_limit_hit($ipKey, 8, 900) || !rate_limit_hit($acctKey, 5, 900)) {
    api_json(429, '尝试过多，请 15 分钟后再试');
}

$db = Database::getInstance();
$user = $db->fetch("SELECT * FROM users WHERE (username = ? OR email = ?) AND status = 'active'", [$username, $username]);

if (!$user) {
    // 用户不存在也跑一次 bcrypt，抹平时序侧信道
    password_verify($password, Auth::DUMMY_HASH);
    api_json(401, '用户名或密码错误');
}

$auth = new Auth();
if (!$auth->verifyPassword($password, $user['password'])) {
    api_json(401, '用户名或密码错误');
}

rate_limit_reset($ipKey);
rate_limit_reset($acctKey);

$token = bin2hex(random_bytes(32));
$db->update('users', ['api_key' => $token], 'id = ?', [$user['id']]);
tpsno_api_respond([
    'code' => 200,
    'data' => [
        'user_id'    => $user['id'],
        'username'   => $user['username'],
        'email'      => $user['email'],
        'role'       => $user['role'],
        'global_vip' => $user['global_vip'],
        'api_token'  => $token
    ]
]);
