<?php
// 直接访问本文件时返回 404，避免核心文件被直连探测
if (PHP_SAPI !== 'cli' && isset($_SERVER['SCRIPT_FILENAME'])
    && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    http_response_code(404);
    exit;
}
/**
 * 数据库结构与版本工具（安装 / 升级 / 修复共用）
 * 以 _setup/install.sql 作为唯一的最新版结构来源，保证一键安装与后续升级一致。
 */

const SCHEMA_VERSION = '2026.12.28';

/** install.sql 路径 */
function schema_sql_file() {
    return __DIR__ . '/../_setup/install.sql';
}

/**
 * 执行最新版 install.sql（全部为 CREATE TABLE IF NOT EXISTS / INSERT IGNORE，可重复执行）。
 * @return array{ok:bool,executed:int,error:string}
 */
function schema_apply_install_sql(Database $db) {
    $file = schema_sql_file();
    if (!is_file($file)) {
        return ['ok' => false, 'executed' => 0, 'error' => '缺少 _setup/install.sql'];
    }
    $sql = file_get_contents($file);
    if ($sql === false) {
        return ['ok' => false, 'executed' => 0, 'error' => '无法读取 _setup/install.sql'];
    }
    $sql = preg_replace('/\A\xEF\xBB\xBF/', '', $sql);
    $statements = array_filter(array_map('trim', explode(';', $sql)));
    $executed = 0;
    try {
        foreach ($statements as $statement) {
            if ($statement === '') continue;
            // 去掉纯注释行后为空则跳过
            $bare = trim(preg_replace('/^\s*--.*$/m', '', $statement));
            if ($bare === '') continue;
            $upper = strtoupper($bare);
            if ($upper === 'START TRANSACTION' || $upper === 'COMMIT') continue;
            $db->query($statement);
            $executed++;
        }
        return ['ok' => true, 'executed' => $executed, 'error' => ''];
    } catch (Throwable $e) {
        return ['ok' => false, 'executed' => $executed, 'error' => $e->getMessage()];
    }
}

/** 从 install.sql 中解析出所有表名（最新版期望的 35 张表） */
function schema_table_names() {
    $file = schema_sql_file();
    if (!is_file($file)) return [];
    $sql = (string)file_get_contents($file);
    $names = [];
    if (preg_match_all('/CREATE TABLE(?:\s+IF NOT EXISTS)?\s+`([a-z0-9_]+)`/i', $sql, $m)) {
        $names = $m[1];
    }
    return $names;
}

/**
 * 旧库增量字段补齐列表：table / column / ALTER 语句
 * 新装库由 install.sql 直接创建完整结构，这里只服务老版本升级与修复。
 */
function schema_column_migrations() {
    return [
        ['users', 'global_vip', "ALTER TABLE `users` ADD COLUMN `global_vip` tinyint(1) DEFAULT 0 AFTER `api_key`"],
        ['users', 'notify_email', "ALTER TABLE `users` ADD COLUMN `notify_email` tinyint(1) DEFAULT 1 AFTER `global_vip`"],
        ['applications', 'enc_mode', "ALTER TABLE `applications` ADD COLUMN `enc_mode` varchar(32) NOT NULL DEFAULT 'aes-256-gcm' COMMENT '通讯加密方式' AFTER `app_secret`"],
        ['applications', 'require_enc', "ALTER TABLE `applications` ADD COLUMN `require_enc` tinyint(1) NOT NULL DEFAULT 0 COMMENT '是否强制加密通讯' AFTER `enc_mode`"],
        ['applications', 'free_mode', "ALTER TABLE `applications` ADD COLUMN `free_mode` tinyint(1) DEFAULT 0 AFTER `description`"],
        ['applications', 'announcement', "ALTER TABLE `applications` ADD COLUMN `announcement` text AFTER `free_mode`"],
        ['applications', 'version', "ALTER TABLE `applications` ADD COLUMN `version` varchar(20) DEFAULT '1.0.0' AFTER `announcement`"],
        ['applications', 'force_update', "ALTER TABLE `applications` ADD COLUMN `force_update` tinyint(1) DEFAULT 0 AFTER `version`"],
        ['cards', 'max_devices', "ALTER TABLE `cards` ADD COLUMN `max_devices` int(11) DEFAULT 1 COMMENT '最大可绑定设备数，上限999' AFTER `status`"],
        ['forum_sections', 'allow_user_create_board', "ALTER TABLE `forum_sections` ADD COLUMN `allow_user_create_board` tinyint(1) DEFAULT 1 AFTER `allow_vip_post`, ADD COLUMN `allow_vip_create_board` tinyint(1) DEFAULT 1 AFTER `allow_user_create_board`"],
        ['forum_boards', 'allow_user_post', "ALTER TABLE `forum_boards` ADD COLUMN `allow_user_post` tinyint(1) DEFAULT 1 AFTER `allow_reply`, ADD COLUMN `allow_vip_post` tinyint(1) DEFAULT 1 AFTER `allow_user_post`"],
        ['forum_posts', 'is_anonymous', "ALTER TABLE `forum_posts` ADD COLUMN `is_anonymous` tinyint(1) DEFAULT 0 AFTER `content`"],
        ['forum_posts', 'is_pinned', "ALTER TABLE `forum_posts` ADD COLUMN `is_pinned` tinyint(1) DEFAULT 0 AFTER `is_anonymous`"],
        ['forum_posts', 'is_locked', "ALTER TABLE `forum_posts` ADD COLUMN `is_locked` tinyint(1) DEFAULT 0 AFTER `is_pinned`"],
        ['forum_posts', 'views', "ALTER TABLE `forum_posts` ADD COLUMN `views` int(11) DEFAULT 0 AFTER `is_locked`"],
        ['user_profiles', 'name_color', "ALTER TABLE `user_profiles` ADD COLUMN `name_color` varchar(7) DEFAULT '#ffffff' AFTER `bio`"],
        ['user_messages', 'link', "ALTER TABLE `user_messages` ADD COLUMN `link` varchar(255) DEFAULT NULL AFTER `content`"],
        ['user_messages', 'read_at', "ALTER TABLE `user_messages` ADD COLUMN `read_at` datetime DEFAULT NULL AFTER `is_read`"],
        ['tickets', 'visibility', "ALTER TABLE `tickets` ADD COLUMN `visibility` enum('all','selected') DEFAULT 'all' AFTER `assigned_admin`"],
        ['invite_codes', 'issued_user_id', "ALTER TABLE `invite_codes` ADD COLUMN `issued_user_id` int(11) DEFAULT NULL AFTER `created_by`"],
        ['intro_people', 'is_anonymous', "ALTER TABLE `intro_people` ADD COLUMN `is_anonymous` tinyint(1) DEFAULT 0 AFTER `content`"],
        ['shop_products', 'allow_card', "ALTER TABLE `shop_products` ADD COLUMN `allow_card` tinyint(1) DEFAULT 0 AFTER `allow_direct`"],
        ['shop_products', 'card_kind', "ALTER TABLE `shop_products` ADD COLUMN `card_kind` enum('vip','global_vip') DEFAULT 'vip' AFTER `allow_card`"],
    ];
}

/**
 * 补齐旧库缺失字段，返回本次新增的 "表.字段" 列表。
 * @return array{added:string[],errors:string[]}
 */
function schema_ensure_columns(Database $db) {
    $added = [];
    $errors = [];
    foreach (schema_column_migrations() as $m) {
        [$table, $column, $alter] = $m;
        try {
            $exists = $db->fetch("SHOW COLUMNS FROM `{$table}` LIKE '{$column}'");
            if (!$exists) {
                $db->query($alter);
                $added[] = $table . '.' . $column;
            }
        } catch (Throwable $e) {
            $errors[] = "{$table}.{$column} 补齐失败：" . $e->getMessage();
        }
    }
    return ['added' => $added, 'errors' => $errors];
}

/**
 * 修复 user_app_vip.app_id 允许 NULL（全局 VIP 依赖）并修正 cards.status 枚举、标记过期卡密。
 * @return array{done:string[],errors:string[]}
 */
function schema_fix_definitions(Database $db) {
    $done = [];
    $errors = [];
    try {
        $col = $db->fetch("SHOW COLUMNS FROM `user_app_vip` LIKE 'app_id'");
        if ($col && $col['Null'] === 'NO') {
            $db->query("ALTER TABLE `user_app_vip` MODIFY `app_id` int(11) NULL COMMENT 'NULL 表示全局VIP'");
            $done[] = 'user_app_vip.app_id 已允许 NULL（全局 VIP 可正常激活）';
        }
    } catch (Throwable $e) {
        $errors[] = 'user_app_vip.app_id 修复失败：' . $e->getMessage();
    }
    try {
        $col = $db->fetch("SHOW COLUMNS FROM `cards` LIKE 'status'");
        if ($col && strpos((string)$col['Type'], 'expired') === false) {
            $db->query("ALTER TABLE `cards` MODIFY `status` enum('unused','used','banned','expired') DEFAULT 'unused'");
            $done[] = 'cards.status 已增加 expired 状态';
        }
        $db->query("UPDATE `cards` SET `status` = 'expired' WHERE `expire_at` IS NOT NULL AND `expire_at` < NOW() AND `status` = 'used'");
    } catch (Throwable $e) {
        $errors[] = 'cards.status 修复失败：' . $e->getMessage();
    }
    return ['done' => $done, 'errors' => $errors];
}

/** 写入/更新当前数据库结构版本号 */
function schema_stamp_version(Database $db) {
    try {
        $db->query(
            "INSERT INTO `settings` (`key`, `value`) VALUES ('schema_version', ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)",
            [SCHEMA_VERSION]
        );
    } catch (Throwable) {
        // 忽略版本戳写入失败
    }
}
