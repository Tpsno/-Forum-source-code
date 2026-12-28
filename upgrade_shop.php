<?php
/**
 * Tpsno 数据库升级脚本：在线商城 + 易支付v2
 * 用法：浏览器访问此文件即可执行升级（仅管理员）
 *       重复执行是安全的（CREATE IF NOT EXISTS）
 */
require_once '../sys/auth.php';
require_once '../sys/functions.php';
$auth = new Auth();
$auth->requireAdmin();
$db = Database::getInstance();

$results = [];
$errors = [];

$tables = [
    'shop_categories' => "CREATE TABLE IF NOT EXISTS `shop_categories` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `name` varchar(100) NOT NULL,
        `description` text,
        `sort_order` int(11) DEFAULT 0,
        `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    'shop_products' => "CREATE TABLE IF NOT EXISTS `shop_products` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `category_id` int(11) NOT NULL,
        `name` varchar(100) NOT NULL,
        `description` text,
        `type` enum('app','virtual') DEFAULT 'app',
        `app_id` int(11) DEFAULT NULL,
        `price` decimal(10,2) NOT NULL DEFAULT '0.00',
        `days` int(11) DEFAULT 0,
        `allow_direct` tinyint(1) DEFAULT 0,
        `allow_card` tinyint(1) DEFAULT 0,
        `card_kind` enum('vip','global_vip') DEFAULT 'vip',
        `sort_order` int(11) DEFAULT 0,
        `status` enum('on','off') DEFAULT 'on',
        `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
        `updated_at` timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        KEY `category_id` (`category_id`),
        KEY `app_id` (`app_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    'shop_product_cards' => "CREATE TABLE IF NOT EXISTS `shop_product_cards` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `product_id` int(11) NOT NULL,
        `card_number` varchar(255) NOT NULL,
        `card_password` varchar(255) DEFAULT NULL,
        `status` enum('unused','sold') DEFAULT 'unused',
        `order_id` int(11) DEFAULT NULL,
        `sold_at` timestamp NULL DEFAULT NULL,
        `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        KEY `product_id` (`product_id`),
        KEY `status` (`status`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    'orders' => "CREATE TABLE IF NOT EXISTS `orders` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `order_no` varchar(32) NOT NULL,
        `user_id` int(11) NOT NULL,
        `product_id` int(11) NOT NULL,
        `product_name` varchar(100) DEFAULT NULL,
        `pay_kind` enum('direct','card','virtual') NOT NULL,
        `channel` varchar(20) DEFAULT 'alipay',
        `amount` decimal(10,2) NOT NULL,
        `status` enum('pending','paid','failed') DEFAULT 'pending',
        `trade_no` varchar(64) DEFAULT NULL,
        `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
        `paid_at` timestamp NULL DEFAULT NULL,
        PRIMARY KEY (`id`),
        UNIQUE KEY `order_no` (`order_no`),
        KEY `user_id` (`user_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    'order_deliveries' => "CREATE TABLE IF NOT EXISTS `order_deliveries` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `order_id` int(11) NOT NULL,
        `content` text,
        `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        KEY `order_id` (`order_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
];

foreach ($tables as $name => $sql) {
    try {
        $db->query($sql);
        $results[] = ['table' => $name, 'status' => 'success', 'msg' => '表创建/确认成功'];
    } catch (Exception $e) {
        $errors[] = ['table' => $name, 'status' => 'error', 'msg' => $e->getMessage()];
    }
}

// 支付默认配置
try {
    $db->query("INSERT IGNORE INTO `settings` (`key`, `value`) VALUES
        ('epay_enabled', '0'),
        ('epay_version', 'v2'),
        ('epay_apiurl', ''),
        ('epay_pid', ''),
        ('epay_key', ''),
        ('epay_platform_public_key', ''),
        ('epay_merchant_private_key', '')");
    $results[] = ['table' => 'settings', 'status' => 'success', 'msg' => '支付配置项写入成功'];
} catch (Exception $e) {
    $errors[] = ['table' => 'settings', 'status' => 'error', 'msg' => $e->getMessage()];
}
?>
<!DOCTYPE html>
<html lang="zh">
<head>
    <meta charset="UTF-8">
    <title>数据库升级 - 在线商城 - Tpsno</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { background: #f5f7f6; color: #17201c; font-family: system-ui, sans-serif; padding: 40px; }
        .card { background: #fff; border: 1px solid #e4e9e6; border-radius: 16px; box-shadow: 0 18px 48px -18px rgba(16,24,40,.18); padding: 28px; max-width: 700px; margin: 0 auto 20px; }
        h1 { color: #17201c; margin-bottom: 20px; font-size: 1.4em; letter-spacing: -.02em; }
        table { width: 100%; border-collapse: collapse; margin: 15px 0; }
        th, td { padding: 10px 14px; text-align: left; border-bottom: 1px solid #eef2f0; }
        th { color: #667085; font-size: 0.85em; font-weight: 500; }
        .badge { padding: 2px 8px; border-radius: 10px; font-size: 0.8em; font-weight: 600; }
        .badge-ok { background: #ecfaf4; color: #0b7f5f; border: 1px solid #bfe6d8; }
        .badge-err { background: #fdf2f2; color: #b91c1c; border: 1px solid #f3c3c3; }
        .info { color: #0b7f5f; font-size: 0.9em; margin-top: 15px; }
    </style>
</head>
<body>
<div class="card">
    <h1>数据库升级 — 在线商城 + 易支付v2</h1>
    <table>
        <thead><tr><th>对象</th><th>结果</th><th>说明</th></tr></thead>
        <tbody>
            <?php foreach ($results as $r): ?>
            <tr><td><?= h($r['table']) ?></td><td><span class="badge badge-ok">成功</span></td><td><?= h($r['msg']) ?></td></tr>
            <?php endforeach; ?>
            <?php foreach ($errors as $e): ?>
            <tr><td><?= h($e['table']) ?></td><td><span class="badge badge-err">失败</span></td><td style="color:#b91c1c;"><?= h($e['msg']) ?></td></tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <?php if (empty($errors)): ?>
        <p class="info">升级完成。可前往后台「支付管理」和「商品管理」进行配置。</p>
    <?php else: ?>
        <p style="color:#b91c1c;">升级过程出现错误，请检查数据库权限。</p>
    <?php endif; ?>
    <p style="margin-top:20px; font-size:0.85em; color:#667085;">提示：重复执行此脚本是安全的（CREATE IF NOT EXISTS）。</p>
</div>
</body>
</html>