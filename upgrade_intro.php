<?php
/**
 * Tpsno 数据库升级脚本：人物介绍功能
 * 版本：v2.0
 * 用法：浏览器访问此文件即可执行升级
 *       仅管理员可执行
 */
require_once '../sys/auth.php';
require_once '../sys/functions.php';
$auth = new Auth();
$auth->requireAdmin();
$db = Database::getInstance();

$results = [];
$errors = [];

// ========== 人物介绍表 ==========
try {
    $db->query("
        CREATE TABLE IF NOT EXISTS `intro_people` (
          `id` int(11) NOT NULL AUTO_INCREMENT,
          `user_id` int(11) DEFAULT NULL COMMENT '发布者ID',
          `title` varchar(200) NOT NULL COMMENT '人物标题/名称',
          `description` text COMMENT '简短描述',
          `content` text NOT NULL COMMENT '详细介绍内容',
          `is_anonymous` tinyint(1) DEFAULT 0 COMMENT '是否匿名发布',
          `good_count` int(11) DEFAULT 0 COMMENT '好评数',
          `bad_count` int(11) DEFAULT 0 COMMENT '差评数',
          `status` enum('active','deleted') DEFAULT 'active',
          `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
          `updated_at` timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          KEY `user_id` (`user_id`),
          KEY `status` (`status`),
          KEY `good_count` (`good_count`),
          KEY `bad_count` (`bad_count`),
          CONSTRAINT `intro_people_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    $results[] = ['table' => 'intro_people', 'status' => 'success', 'msg' => '表创建/确认成功'];
} catch (Exception $e) {
    $errors[] = ['table' => 'intro_people', 'status' => 'error', 'msg' => $e->getMessage()];
}

// ========== 人物评价表 ==========
try {
    $db->query("
        CREATE TABLE IF NOT EXISTS `intro_reviews` (
          `id` int(11) NOT NULL AUTO_INCREMENT,
          `person_id` int(11) NOT NULL COMMENT '关联的人物介绍ID',
          `user_id` int(11) DEFAULT NULL COMMENT '评价者ID',
          `content` text NOT NULL COMMENT '评价内容',
          `rating_type` enum('good','bad') NOT NULL COMMENT '好评/差评',
          `is_anonymous` tinyint(1) DEFAULT 0 COMMENT '是否匿名评价',
          `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          KEY `person_id` (`person_id`),
          KEY `user_id` (`user_id`),
          KEY `rating_type` (`rating_type`),
          KEY `created_at` (`created_at`),
          CONSTRAINT `intro_reviews_ibfk_1` FOREIGN KEY (`person_id`) REFERENCES `intro_people`(`id`) ON DELETE CASCADE,
          CONSTRAINT `intro_reviews_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    $results[] = ['table' => 'intro_reviews', 'status' => 'success', 'msg' => '表创建/确认成功'];
} catch (Exception $e) {
    $errors[] = ['table' => 'intro_reviews', 'status' => 'error', 'msg' => $e->getMessage()];
}

// 验证
$count1 = $db->fetch("SELECT COUNT(*) as c FROM intro_people")['c'];
$count2 = $db->fetch("SELECT COUNT(*) as c FROM intro_reviews")['c'];
?>
<!DOCTYPE html>
<html lang="zh">
<head>
    <meta charset="UTF-8">
    <title>数据库升级 - Tpsno</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { background: #f5f7f6; color: #17201c; font-family: system-ui, sans-serif; padding: 40px; }
        .card { background: #fff; border: 1px solid #e4e9e6; border-radius: 16px; box-shadow: 0 18px 48px -18px rgba(16,24,40,.18); padding: 28px; max-width: 700px; margin: 0 auto 20px; }
        h1 { color: #17201c; margin-bottom: 20px; font-size: 1.4em; letter-spacing: -.02em; }
        table { width: 100%; border-collapse: collapse; margin: 15px 0; }
        th, td { padding: 10px 14px; text-align: left; border-bottom: 1px solid #eef2f0; }
        th { color: #667085; font-size: 0.85em; font-weight: 500; }
        .success { color: #0b7f5f; }
        .error { color: #b91c1c; }
        .info { color: #0b7f5f; font-size: 0.9em; margin-top: 15px; }
        .badge { padding: 2px 8px; border-radius: 10px; font-size: 0.8em; font-weight: 600; }
        .badge-ok { background: #ecfaf4; color: #0b7f5f; border: 1px solid #bfe6d8; }
        .badge-err { background: #fdf2f2; color: #b91c1c; border: 1px solid #f3c3c3; }
    </style>
</head>
<body>
<div class="card">
    <h1>数据库升级 — 人物介绍功能 v2.0</h1>

    <table>
        <thead>
            <tr><th>表名</th><th>结果</th><th>说明</th></tr>
        </thead>
        <tbody>
            <?php foreach ($results as $r): ?>
            <tr>
                <td><?= $r['table'] ?></td>
                <td><span class="badge badge-ok">成功</span></td>
                <td><?= $r['msg'] ?></td>
            </tr>
            <?php endforeach; ?>
            <?php foreach ($errors as $e): ?>
            <tr>
                <td><?= $e['table'] ?></td>
                <td><span class="badge badge-err">失败</span></td>
                <td style="color:#b91c1c;"><?= h($e['msg']) ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <?php if (empty($errors)): ?>
        <p class="info">
            升级完成。intro_people 表当前 <b><?= $count1 ?></b> 条记录，intro_reviews 表当前 <b><?= $count2 ?></b> 条记录。
        </p>
    <?php else: ?>
        <p class="error">升级过程出现错误，请检查数据库权限。</p>
    <?php endif; ?>

    <p style="margin-top:20px; font-size:0.85em; color:#667085;">
        提示：重复执行此脚本是安全的（CREATE IF NOT EXISTS）。
    </p>
</div>
</body>
</html>
