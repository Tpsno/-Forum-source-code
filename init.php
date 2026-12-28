<?php
/**
 * 一键安装入口（根目录快捷方式，中性文件名，避免被服务器/WAF 对 install、_setup 等关键字的拦截规则命中）
 * 实际安装逻辑位于 _setup/index.php。
 * 访问：https://你的域名/init.php
 * 安装完成后请删除本文件与 _setup 目录。
 */
require __DIR__ . '/_setup/index.php';
