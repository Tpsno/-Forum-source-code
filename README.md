# Tpsno 论坛完整源码

此包以 2026-12-28 的 tpsno.cn 在线文件为基础导出，包含本次完成的所有页面修改。

- 删除项目介绍页面及入口。
- 首页改为论坛简介，支持中文、英文、俄文。
- 用户中心与个人资料页重新排版，支持桌面与手机浏览。
- 删除后台 GameLose 版本发布入口及页面。

`site/` 是网站源码根目录；`deployment/` 提供 Nginx 配置参考。安装方法见 [INSTALL.md](INSTALL.md)。

已补回新站安装所需的向导和升级脚本。数据库结构在 `site/_setup/install.sql`。

此源码包不含线上数据库内容、真实数据库密码、加密密钥、会话和用户上传文件。配置示例为 `site/sys/config.example.php`，安装向导会生成实际的 `sys/config.php`。首次安装时自行创建站长账号。

`export-manifest.json` 记录线上源文件的 SHA-256；`FILES.sha256` 校验包内各文件。
