<?php
/**
 * 机器人接口共享配置
 * ------------------------------------------------------------------
 * BOT_API_TOKEN：网站接口（api/bot.php、api/intro.php）与 AstrBot 插件共用
 * 请改成一段随机长串，并同步填写到 AstrBot 插件配置的「接口令牌」。
 */

// 直接访问本文件时返回 404，避免核心配置被直连探测
if (PHP_SAPI !== 'cli' && isset($_SERVER['SCRIPT_FILENAME'])
    && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    http_response_code(404);
    exit;
}

if (!defined('BOT_API_TOKEN')) {
    define('BOT_API_TOKEN', 'change_me_to_a_random_string');
}
