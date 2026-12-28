# 论坛 + 验证系统

整合了**官网门户、社区论坛、账号/卡密验证、在线商城**的 PHP + MySQL 站点（最新版已移除云端变量相关代码）。

## 环境要求

- PHP 8.1+，扩展：`openssl`、`pdo_mysql`、`mysqli`、`json`、`curl`、`fileinfo`、`mbstring`
- MySQL / MariaDB（InnoDB，utf8mb4）
- `storage/` 与 `sys/` 目录可写（用于上传、限速、验证码冷却计数、生成配置）

## 一键安装全新升级

1. 上传源码到站点根目录，确认 `storage/`、`sys/` 可写。
2. 浏览器访问 `/_setup/`（即 `_setup/index.php`）进入安装向导；如果服务器（Nginx/宝塔/WAF 等）屏蔽了 `_setup`、`install` 等关键字路径导致 404，可改访问根目录快捷入口 `/init.php`：
   - 步骤 1：环境检查（PHP 版本、扩展、目录权限）
   - 步骤 2：填写数据库信息，自动建库并导入 `_setup/install.sql`（最新版 35 张表 + 默认设置，可重复执行）
   - 步骤 3：创建站长账号（密码至少 8 位且含字母和数字，邀请码格式 `xxxx-xxx-xxx`），自动生成 `sys/config.php`
   - 步骤 4：安装完成，**请删除 `_setup` 目录**
3. 安装完成后访问 `/index.php` 官网首页；后台入口 `/admin/index.php`。

> 说明：`.htaccess` 仅放行 `_setup/` 与 `_setup/index.php`；安装完成后 `_setup/index.php` / `init.php` 会自动锁定为“已安装”状态，请删除 `_setup` 目录与 `init.php`。



## 主要功能

- 官网首页：门户展示、站点数据统计、最新讨论预览。
- 论坛：分区 → 板块 → 主题 → 楼层回复，支持匿名发帖、附件、点赞、置顶/锁定、公告。
- 账号：邮箱验证码注册、邮箱验证码找回密码（`forgot_password.php`）、登录后邮箱验证码修改密码（`member/security.php`）；验证码带 60 秒冷却与每日/IP 频率限制。
- 验证/卡密：应用、卡密、VIP、试用、HWID 绑定（`api/login.php`、`api/validate.php`、`api/activate.php` 等）。
- 商城 / 支付 / 工单 / 信息箱 / 人物介绍 / 广告位 / 轮盘 / P 币 / 创意工坊。
- 多语言：默认中文，支持中文 / English / Русский 切换（`sys/i18n.php`）。

## 目录说明

- `sys/`：核心库（配置、数据库、鉴权、安全、函数、多语言、数据库结构工具 `schema.php`）
- `_setup/`：安装向导与最新版数据库结构 `install.sql`
- `admin/`：管理后台
- `member/`：用户中心
- `api/`：客户端验证接口
- `static/`：样式与静态资源
- `storage/`：上传附件、头像、广告图、限速与防重放文件（需可写；`attachments/ads/nonce/ratelimit` 子目录由安装/运行自动创建）
- `bot_plugin/`：AstrBot QQ 群管插件（我删了气不气😋）
- `shengji.php` / `xiufu.php`：管理员用的数据库升级 / 修复脚本（24年的版本升级你新版不用管）
