<?php
/**
 * 下载与当前应用加密配置匹配的 C++ 对接示例
 * 仅管理员可访问，模板中的占位符会在下载时替换为真实 App ID / Secret
 */
require_once '../sys/auth.php';
require_once '../sys/functions.php';
require_once '../sys/crypto.php';

$auth = new Auth();
$auth->requirePermission('manage_apps');

$db = Database::getInstance();
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($id === false || $id === null) {
    http_response_code(400);
    exit('缺少应用 ID');
}

$app = $db->fetch("SELECT * FROM applications WHERE id = ?", [$id]);
if (!$app) {
    http_response_code(404);
    exit('应用不存在');
}

$templatePath = dirname(__DIR__) . '/sys/client_template.cpp';
if (!is_file($templatePath)) {
    http_response_code(500);
    exit('示例模板缺失：sys/client_template.cpp');
}

$modes = tpsno_crypto_modes();
$mode  = (string)($app['enc_mode'] ?? 'aes-256-gcm');
if (!isset($modes[$mode])) {
    $mode = 'aes-256-gcm';
}

$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$siteBase = defined('SITE_URL') && SITE_URL
    ? rtrim(SITE_URL, '/')
    : $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');

$host = parse_url($siteBase, PHP_URL_HOST);
if (!is_string($host) || $host === '') {
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
}
// 只保留合法主机名/IP 字符，避免把奇怪内容写进 C++ 字符串
$host = preg_replace('/[^A-Za-z0-9.\-_:\[\]]/', '', $host);
$port = parse_url($siteBase, PHP_URL_PORT);
if (!is_int($port)) {
    $port = ($scheme === 'https') ? 443 : 80;
}

$escapeCpp = function ($value) {
    return str_replace(['\\', '"', "\r", "\n"], ['\\\\', '\\"', '', ''], (string)$value);
};

$replace = [
    '__APP_ID__'      => $app['app_id'],
    '__APP_SECRET__'  => $app['app_secret'],
    '__ENC_MODE__'    => $mode,
    '__SERVER_HOST__' => $escapeCpp($host),
    '__SERVER_PORT__' => (string)$port,
    '__USE_HTTPS__'   => ($scheme === 'https') ? 'true' : 'false',
    '__DOWNLOAD_URL__'=> $escapeCpp($siteBase . '/download'),
];

$template = file_get_contents($templatePath);
if ($template === false) {
    http_response_code(500);
    exit('读取示例模板失败');
}

$output = str_replace(array_keys($replace), array_values($replace), $template);

header('Content-Type: text/plain; charset=utf-8');
header('Content-Disposition: attachment; filename="tpsno_client_' . $app['app_id'] . '.cpp"');
header('Content-Length: ' . strlen($output));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');
echo $output;
