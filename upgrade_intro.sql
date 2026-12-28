-- ============================================
-- Tpsno 数据库升级脚本：人物介绍功能
-- 版本：v2.0
-- 说明：为现有数据库添加人物介绍和评价功能
-- 用法：在 MySQL 中执行此脚本
--       mysql -u用户名 -p 数据库名 < upgrade_intro.sql
-- ============================================

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";

-- ========== 人物介绍表 ==========
CREATE TABLE IF NOT EXISTS `intro_people` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) DEFAULT NULL COMMENT '发布者ID，NULL表示已删除用户',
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ========== 人物评价表 ==========
CREATE TABLE IF NOT EXISTS `intro_reviews` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `person_id` int(11) NOT NULL COMMENT '关联的人物介绍ID',
  `user_id` int(11) DEFAULT NULL COMMENT '评价者ID，NULL表示游客',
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

COMMIT;

-- 验证升级结果
SELECT 'intro_people' AS table_name, COUNT(*) AS row_count FROM intro_people
UNION ALL
SELECT 'intro_reviews', COUNT(*) FROM intro_reviews;
