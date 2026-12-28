<?php
require_once __DIR__ . '/sys/auth.php'; // 包含会话安全初始化与数据库

$auth = new Auth();
if (!$auth->isLoggedIn()) {
    http_response_code(403);
    exit('请先登录后再下载附件');
}

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($id === false || $id === null) {
    http_response_code(404);
    exit('无效附件');
}

$db = Database::getInstance();
$att = $db->fetch("SELECT * FROM forum_attachments WHERE id = ?", [$id]);
if (!$att) {
    http_response_code(404);
    exit('附件不存在');
}

// 防目录穿越：文件必须位于 storage 目录内
$storageDir = realpath(__DIR__ . '/storage');
$filePath = realpath(__DIR__ . '/' . ltrim((string)$att['filepath'], '/'));
if ($storageDir === false || $filePath === false
    || strpos($filePath, $storageDir . DIRECTORY_SEPARATOR) !== 0 || !is_file($filePath)) {
    http_response_code(404);
    exit('文件未找到');
}

// 增加下载次数
$db->query("UPDATE forum_attachments SET downloads = downloads + 1 WHERE id = ?", [$id]);

// 清理文件名中的换行与引号，防止响应头注入
$filename = str_replace(["\r", "\n", '"'], '', basename((string)$att['filename']));
if ($filename === '') {
    $filename = 'attachment';
}

header('Content-Description: File Transfer');
header('Content-Type: application/octet-stream');
header('Content-Disposition: attachment; filename="' . rawurlencode($filename) . '"; filename*=UTF-8\'\'' . rawurlencode($filename));
header('Content-Length: ' . filesize($filePath));
header('X-Content-Type-Options: nosniff');
readfile($filePath);
exit;
