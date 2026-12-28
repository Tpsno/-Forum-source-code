-- ============================================================
-- 升级脚本 v2  11.02
-- 1. 卡密状态增加 expired（过期）：过期后所有请求一律拒绝并返回到期信息
-- 2. 用户 VIP（试用/时长）到期自动失效（API 侧自动清理，无需表变更）
-- 3. 论坛重构：分类(分区) → 分组(板块) → 帖子 三级模型
--    - 分区增加"普通用户/VIP 可创建分组"开关
--    - 分组增加"普通用户/VIP 可发帖"开关（权限从分区下移到分组）
--    - 帖子增加匿名发帖字段
-- 使用方法：在 phpMyAdmin 或 MySQL 命令行中导入本文件执行一次
-- ============================================================
START TRANSACTION;

-- 1. cards.status 增加 expired 状态，并把已过期的旧卡密统一标记为 expired
ALTER TABLE `cards` MODIFY `status` enum('unused','used','banned','expired') DEFAULT 'unused';
UPDATE `cards` SET `status` = 'expired'
 WHERE `expire_at` IS NOT NULL AND `expire_at` < NOW() AND `status` = 'used';

-- 2. 分区增加"可创建分组"权限开关（管理员在后台设置）
ALTER TABLE `forum_sections`
    ADD COLUMN `allow_user_create_board` tinyint(1) DEFAULT 1 AFTER `allow_vip_post`,
    ADD COLUMN `allow_vip_create_board` tinyint(1) DEFAULT 1 AFTER `allow_user_create_board`;

-- 3. 分组增加发帖权限开关（普通用户/VIP），并把分区上的旧权限迁移到各分组
ALTER TABLE `forum_boards`
    ADD COLUMN `allow_user_post` tinyint(1) DEFAULT 1 AFTER `allow_reply`,
    ADD COLUMN `allow_vip_post` tinyint(1) DEFAULT 1 AFTER `allow_user_post`;

UPDATE `forum_boards` b
  JOIN `forum_sections` s ON b.section_id = s.id
   SET b.allow_user_post = s.allow_user_post,
       b.allow_vip_post  = s.allow_vip_post;

-- 4. 帖子增加匿名发帖字段
ALTER TABLE `forum_posts`
    ADD COLUMN `is_anonymous` tinyint(1) DEFAULT 0 AFTER `content`;

COMMIT;
