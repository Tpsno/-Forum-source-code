-- ============================================
-- Tpsno 数据库升级脚本：在线商城 + 易支付（V1/V2）
-- 用法：在 MySQL 中执行此脚本
--       mysql -u用户名 -p 数据库名 < upgrade_shop.sql
-- 或浏览器访问 _setup/upgrade_shop.php 执行
-- ============================================

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";

-- ========== 商品分类 ==========
CREATE TABLE IF NOT EXISTS `shop_categories` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `description` text,
  `sort_order` int(11) DEFAULT 0,
  `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ========== 商品 ==========
CREATE TABLE IF NOT EXISTS `shop_products` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `category_id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `description` text,
  `type` enum('app','virtual') DEFAULT 'app' COMMENT 'app=应用充值, virtual=虚拟商品(卡密)',
  `app_id` int(11) DEFAULT NULL COMMENT '关联应用，仅 app 类型使用',
  `price` decimal(10,2) NOT NULL DEFAULT '0.00',
  `days` int(11) DEFAULT 0 COMMENT 'VIP 天数，0=永久',
  `allow_direct` tinyint(1) DEFAULT 0 COMMENT '允许直接充值到账',
  `allow_card` tinyint(1) DEFAULT 0 COMMENT '允许购买卡密',
  `card_kind` enum('vip','global_vip') DEFAULT 'vip' COMMENT '购买卡密时生成的卡类型',
  `sort_order` int(11) DEFAULT 0,
  `status` enum('on','off') DEFAULT 'on',
  `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `category_id` (`category_id`),
  KEY `app_id` (`app_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ========== 虚拟商品卡密库存 ==========
CREATE TABLE IF NOT EXISTS `shop_product_cards` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ========== 订单 ==========
CREATE TABLE IF NOT EXISTS `orders` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `order_no` varchar(32) NOT NULL,
  `user_id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `product_name` varchar(100) DEFAULT NULL,
  `pay_kind` enum('direct','card','virtual') NOT NULL COMMENT 'direct=直接充值, card=购买卡密, virtual=虚拟商品',
  `channel` varchar(20) DEFAULT 'alipay',
  `amount` decimal(10,2) NOT NULL,
  `status` enum('pending','paid','failed') DEFAULT 'pending',
  `trade_no` varchar(64) DEFAULT NULL,
  `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
  `paid_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `order_no` (`order_no`),
  KEY `user_id` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ========== 订单交付记录 ==========
CREATE TABLE IF NOT EXISTS `order_deliveries` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `order_id` int(11) NOT NULL,
  `content` text,
  `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `order_id` (`order_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ========== 支付默认配置 ==========
INSERT IGNORE INTO `settings` (`key`, `value`) VALUES
('epay_enabled', '0'),
('epay_version', 'v2'),
('epay_apiurl', ''),
('epay_pid', ''),
('epay_key', ''),
('epay_platform_public_key', ''),
('epay_merchant_private_key', '');

COMMIT;