# 安装与部署

## 环境

- PHP 8.1 或更新版本，推荐 PHP 8.2。
- PHP 扩展：openssl、pdo_mysql、mysqli、json、curl、fileinfo、mbstring、gd。
- MySQL 5.7 或兼容版本的 MariaDB，使用 InnoDB 和 utf8mb4。
- Nginx + PHP-FPM。

## 全新安装

1. 将 `site/` 内的全部文件上传至网站根目录，包括 `.htaccess` 等隐藏文件。不要将压缩包外层目录或 `deployment/` 当作网站根目录。
2. 创建独立数据库和数据库用户，仅授予该数据库的权限。向导导入时需要建表、写入等权限。
3. 让 PHP-FPM 用户可写 `storage/` 和 `sys/`，其余源码由部署用户管理。例如宝塔通常使用 `www` 用户，发行版可能使用 `www-data`。
4. 参考 `deployment/nginx.example.conf` 配置域名、网站根路径和本机 PHP-FPM socket。若使用多个站点，为本站正确设置目录限制和会话目录。
5. 确保 `sys/config.php` 尚不存在，打开 `https://你的域名/init.php`，按向导检查环境、导入数据库、创建站长账号。站长密码和邮箱由你填写，不包含在源码包中。
6. 安装完毕，删除 `init.php`、`_setup/index.php`、`_setup/upgrade_intro.php`、`_setup/upgrade_shop.php`。保留 `_setup/*.sql` 供后台数据库升级功能使用，并禁止外部访问 `_setup/`。
7. 将 `sys/config.php` 设为仅部署用户和 PHP 用户组可读，例如 `0640`；收回 PHP 用户对 `sys/` 的写权限。`storage/` 继续允许 PHP 用户写入。
8. 开启 HTTPS，再访问 `/login.php`。首次进入需完成人机验证码；登录后访问 `/admin/index.php`。

## 配置

后台“系统设置”中可配置站点名称、注册策略、邮件和支付。原始安装 SQL 的部分默认名称仍为 gamelose.pub，安装后将站点名、邮件发件名称及模板改为 Tpsno 或你的名称；页面品牌及论坛简介已是本次更新版本。

SMTP 需要自行填写有效的服务器及账号，邮箱验证码和找回密码才可发信。支付、机器人等集成也需要对应配置。机器人共享令牌在 `sys/bot_config.php`，启用时改为自己的随机长串。

`sys/config.example.php` 仅供参考；如手工生成配置，除建库导入外还需创建站长账号，推荐直接使用安装向导。`ENCRYPTION_KEY` 必须是随机值，可通过 `php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"` 生成。保存实际配置时不要将占位符当成有效密钥。

## 已有站点

此包提供源码和数据库结构，不包含任何业务数据或完整迁移备份。迁移现有站点还需原站的数据库备份、上传文件，以及原有 `sys/config.php` 中的密钥等配置。覆盖文件前先备份，保留原站配置和 `storage/`，不要对现有数据库重新安装。

## 文件说明

- `index.php`：论坛门户首页。
- `forum.php`、`board.php`、`post.php`：社区讨论页面。
- `member/`：用户中心、资料编辑、消息及会员功能。
- `admin/`：管理后台。
- `api/`：接口。
- `sys/`：数据库、鉴权、多语言、公共函数等。
- `static/member.css`：用户中心和个人资料页新增样式。
- `_setup/`：新站安装及数据库结构文件。
- `bot_plugin/`：可选机器人插件。

“项目介绍”的 `intro.php` 和“GameLose 版本发布”的 `admin/launcher_releases.php` 已移除。人物介绍 `intro_people.php` 是独立功能，保留在包内。
