<?php

require_once 'sys/auth.php';
require_once 'sys/functions.php';
require_once 'sys/schema.php';
$auth = new Auth();
$auth->requireAdmin();
$db = Database::getInstance();
$errors = [];
$success = [];

// ============ 1. 执行最新版 install.sql（缺失表与默认设置自动补齐） ============
$apply = schema_apply_install_sql($db);
if ($apply['ok']) {
    $success[] = '已执行最新版数据库结构（共 ' . $apply['executed'] . ' 条语句），缺失的数据表与默认设置项已补齐';
} else {
    $errors[] = '数据库结构升级失败：' . $apply['error'];
}

// ============ 2. 补齐旧库缺失字段 ============
$cols = schema_ensure_columns($db);
foreach ($cols['added'] as $col) {
    $success[] = $col . ' 字段已补齐';
}
foreach ($cols['errors'] as $err) {
    $errors[] = $err;
}
if (empty($cols['added']) && empty($cols['errors'])) {
    $success[] = '全部增量字段已是最新，无需补充';
}

// ============ 3. 旧分区发帖权限迁移到分组（仅在本次新增字段时执行） ============
if (in_array('forum_boards.allow_user_post', $cols['added'], true)) {
    try {
        $db->query("UPDATE `forum_boards` b JOIN `forum_sections` s ON b.section_id = s.id
                    SET b.allow_user_post = s.allow_user_post, b.allow_vip_post = s.allow_vip_post");
        $success[] = '旧分区发帖权限已迁移到各分组';
    } catch (Throwable $e) {
        $errors[] = '旧分区权限迁移失败：' . $e->getMessage();
    }
}

// ============ 4. 定义修复（user_app_vip.app_id / cards.status） ============
$fix = schema_fix_definitions($db);
foreach ($fix['done'] as $item) {
    $success[] = $item;
}
foreach ($fix['errors'] as $err) {
    $errors[] = $err;
}

// ============ 5. 校验所有数据表是否就绪 ============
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
    $errors[] = '以下数据表仍缺失：' . implode(', ', $missing);
} else {
    $success[] = '共 ' . count($expectedTables) . ' 张数据表已全部就绪';
}

// ============ 6. 写入版本号 ============
schema_stamp_version($db);
$success[] = '数据库版本号已更新为 ' . SCHEMA_VERSION;
?>
<!DOCTYPE html>
<html lang="zh">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>数据库升级 - Tpsno</title>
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
    <h1>数据库升级</h1>
    <p class="subtitle">将数据库结构更新至最新版本（<?= h(SCHEMA_VERSION) ?>）</p>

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
            <h2 style="color:#0b7f5f;">全部升级完成！</h2>
            <p>共执行 <?= count($success) ?> 项操作，全部成功。</p>
            <p style="color:#667085; margin-top:10px;">升级完成后请删除此文件（shengji.php）</p>
        <?php else: ?>
            <h2 style="color:#b91c1c;">升级遇到问题</h2>
            <p>成功 <?= count($success) ?> 项，失败 <?= count($errors) ?> 项</p>
        <?php endif; ?>
    </div>
    <div style="text-align:center;">
        <a href="index.php" class="btn">返回首页</a>
    </div>
</div>
</body>
</html>
