<?php
/**
额😓用于26.1版本升级
 */
require_once 'sys/auth.php';
require_once 'sys/functions.php';
require_once 'sys/schema.php';
$auth = new Auth();
$auth->requireAdmin();
$db = Database::getInstance();
$errors = [];
$success = [];

// ============ 1. 执行最新版 install.sql（幂等） ============
$apply = schema_apply_install_sql($db);
if ($apply['ok']) {
    $success[] = '已执行最新版数据库结构（共 ' . $apply['executed'] . ' 条语句），缺失的数据表与默认设置项已补齐';
} else {
    $errors[] = '数据库结构修复失败：' . $apply['error'];
}

// ============ 2. 校验全部数据表 ============
$expectedTables = schema_table_names();
$missing = [];
foreach ($expectedTables as $table) {
    $row = $db->fetch(
        "SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?",
        [$table]
    );
    if (!$row) $missing[] = $table;
}
if ($missing) {
    $errors[] = '以下数据表缺失：' . implode(', ', $missing);
} else {
    $success[] = '共 ' . count($expectedTables) . ' 张数据表结构完整';
}

// ============ 3. 补齐旧库缺失字段 ============
$cols = schema_ensure_columns($db);
foreach ($cols['added'] as $col) {
    $success[] = $col . ' 字段已补齐';
}
foreach ($cols['errors'] as $err) {
    $errors[] = $err;
}
if (empty($cols['added']) && empty($cols['errors'])) {
    $success[] = '全部增量字段状态正常';
}

// ============ 4. 定义修复 ============
$fix = schema_fix_definitions($db);
foreach ($fix['done'] as $item) {
    $success[] = $item;
}
foreach ($fix['errors'] as $err) {
    $errors[] = $err;
}
if (empty($fix['done']) && empty($fix['errors'])) {
    $success[] = 'user_app_vip.app_id 与 cards.status 状态正常';
}

// ============ 5. 清理孤立数据 ============
try {
    $deleted = $db->query("DELETE cd FROM card_devices cd LEFT JOIN cards c ON cd.card_id = c.id WHERE c.id IS NULL")->rowCount();
    $success[] = $deleted > 0 ? "已清理 {$deleted} 条孤立的 card_devices 记录" : 'card_devices 数据完整，无孤立记录';
} catch (Throwable $e) {
    $errors[] = 'card_devices 孤立数据清理失败：' . $e->getMessage();
}
try {
    $deleted = $db->query(
        "DELETE fa FROM forum_attachments fa
         LEFT JOIN forum_posts p ON fa.post_id = p.id
         LEFT JOIN forum_replies r ON fa.reply_id = r.id
         WHERE (fa.post_id IS NOT NULL AND p.id IS NULL) OR (fa.reply_id IS NOT NULL AND r.id IS NULL)"
    )->rowCount();
    $success[] = $deleted > 0 ? "已清理 {$deleted} 条孤立的 forum_attachments 记录" : 'forum_attachments 数据完整，无孤立记录';
} catch (Throwable $e) {
    $errors[] = 'forum_attachments 孤立数据清理失败：' . $e->getMessage();
}

// ============ 6. 存储目录检查 ============
try {
    $storageDir = __DIR__ . '/storage';
    foreach ([$storageDir, $storageDir . '/attachments', $storageDir . '/ads', $storageDir . '/nonce', $storageDir . '/ratelimit'] as $dir) {
        if (!is_dir($dir)) {
            @mkdir($dir, $dir === $storageDir . '/ratelimit' ? 0700 : 0755, true);
        }
    }
    if (is_dir($storageDir) && is_writable($storageDir)) {
        $success[] = 'storage 目录及上传/限速子目录状态正常且可写';
    } else {
        $errors[] = 'storage 目录不可写，请检查目录权限';
    }
} catch (Throwable $e) {
    $errors[] = 'storage 目录检查失败：' . $e->getMessage();
}

// ============ 7. 写入版本号 ============
schema_stamp_version($db);
$success[] = '数据库版本号已更新为 ' . SCHEMA_VERSION;
?>
<!DOCTYPE html>
<html lang="zh">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>数据库修复 - Tpsno</title>
    <style>
        * { margin:0; padding:0; box-sizing:border-box; }
        body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; background:#f5f7f6; color:#17201c; min-height:100vh; display:flex; align-items:center; justify-content:center; padding:20px; }
        .container { background:#fff; border-radius:16px; box-shadow:0 18px 48px -18px rgba(16,24,40,.18); max-width:700px; width:100%; padding:40px; border:1px solid #e4e9e6; }
        h1 { font-size:24px; color:#17201c; margin-bottom:10px; text-align:center; letter-spacing:-.02em; }
        h2 { color:#17201c; margin:20px 0 10px; font-size:18px; }
        .subtitle { text-align:center; color:#667085; margin-bottom:30px; font-size:14px; }
        .log { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size:14px; line-height:2; }
        .success { color:#0b7f5f; }
        .error { color:#b91c1c; }
        .summary { margin-top:20px; padding:16px; border-radius:10px; text-align:center; background:#f7faf9; border:1px solid #e4e9e6; }
        .summary.all-ok { background:#ecfaf4; border:1px solid #bfe6d8; }
        .summary.has-errors { background:#fdf2f2; border:1px solid #f3c3c3; }
        .btn { display:inline-block; margin-top:20px; background:#0f9d76; color:#fff; border:none; padding:12px 30px; border-radius:10px; font-size:15px; cursor:pointer; text-decoration:none; font-weight:600; transition:.18s; }
        .btn:hover { background:#0b8563; }
    </style>
</head>
<body>
<div class="container">
    <h1>数据库修复</h1>
    <p class="subtitle">检查并修复数据库结构，确保与最新版本（<?= h(SCHEMA_VERSION) ?>）一致</p>

    <div class="log">
        <?php foreach ($success as $s): ?>
            <div class="success">✅ <?= h($s) ?></div>
        <?php endforeach; ?>
        <?php foreach ($errors as $e): ?>
            <div class="error">❌ <?= h($e) ?></div>
        <?php endforeach; ?>
    </div>

    <div class="summary <?= empty($errors) ? 'all-ok' : 'has-errors' ?>">
        <?php if (empty($errors)): ?>
            <h2 style="color:#0b7f5f;">修复完成！</h2>
            <p>共检查 <?= count($success) ?> 项，全部正常。</p>
            <p style="color:#667085; margin-top:10px;">修复完成后请删除此文件（xiufu.php）</p>
        <?php else: ?>
            <h2 style="color:#b91c1c;">修复遇到问题</h2>
            <p>成功 <?= count($success) ?> 项，失败 <?= count($errors) ?> 项</p>
        <?php endif; ?>
    </div>
    <div style="text-align:center;">
        <a href="index.php" class="btn">返回首页</a>
    </div>
</div>
</body>
</html>
