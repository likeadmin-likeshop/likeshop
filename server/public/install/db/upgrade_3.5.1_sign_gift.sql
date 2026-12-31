SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

/*
----------------------------
连续签到有礼 / 云逛街收藏来源 / 底部导航跳转
存量旧库升级脚本，可重复执行（所有语句均做了存在性判断）
新装环境已在 like.sql 中包含同样的结构与初始数据
执行后请到后台 系统->系统缓存 清一次缓存
----------------------------
*/


/*
----------------------------
1. 优惠券领取条件：1-无门槛领取 2-连续签到满N天
----------------------------
*/
SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ls_coupon' AND COLUMN_NAME = 'receive_type') = 0,
  'ALTER TABLE `ls_coupon` ADD COLUMN `receive_type` tinyint(1) NOT NULL DEFAULT 1 COMMENT ''领取条件：1-无门槛领取；2-连续签到满N天'' AFTER `get_type`',
  'DO 0'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ls_coupon' AND COLUMN_NAME = 'receive_sign_days') = 0,
  'ALTER TABLE `ls_coupon` ADD COLUMN `receive_sign_days` int(10) NOT NULL DEFAULT 0 COMMENT ''领取条件为2时：需要连续签到的天数'' AFTER `receive_type`',
  'DO 0'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;


/*
----------------------------
2. 商品收藏来源：0-手动收藏 1-云逛街点赞自动收藏
----------------------------
*/
SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ls_goods_collect' AND COLUMN_NAME = 'source') = 0,
  'ALTER TABLE `ls_goods_collect` ADD COLUMN `source` tinyint(1) NOT NULL DEFAULT 0 COMMENT ''收藏来源：0-手动收藏；1-云逛街点赞自动收藏'' AFTER `create_time`',
  'DO 0'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;


/*
----------------------------
3. 连续签到领券记录表（唯一索引保证同一用户每天只能签到一次）
----------------------------
*/
CREATE TABLE IF NOT EXISTS `ls_user_sign_gift_log`  (
  `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` int(10) UNSIGNED NOT NULL DEFAULT 0 COMMENT '用户id',
  `sign_date` int(10) UNSIGNED NOT NULL DEFAULT 0 COMMENT '签到日期 yyyyMMdd',
  `continuous_days` int(10) UNSIGNED NOT NULL DEFAULT 1 COMMENT '连续签到天数',
  `coupon_id` int(10) UNSIGNED NOT NULL DEFAULT 0 COMMENT '奖励优惠券id',
  `coupon_list_id` int(10) UNSIGNED NOT NULL DEFAULT 0 COMMENT '用户优惠券id',
  `coupon_money` decimal(10, 2) NOT NULL DEFAULT 0.00 COMMENT '优惠券面额',
  `gift_status` tinyint(1) NOT NULL DEFAULT 0 COMMENT '赠品状态：0-无 1-已发券 2-已发实物',
  `create_time` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `update_time` int(10) UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`) USING BTREE,
  UNIQUE KEY `uk_user_date` (`user_id`, `sign_date`) USING BTREE,
  KEY `idx_user_latest` (`user_id`, `sign_date`) USING BTREE
) ENGINE = InnoDB AUTO_INCREMENT = 1 CHARACTER SET = utf8mb4 COLLATE = utf8mb4_general_ci COMMENT = '连续签到领券记录表';


/*
----------------------------
4. 底部导航跳转
----------------------------
*/
SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ls_dev_navigation' AND COLUMN_NAME = 'link') = 0,
  'ALTER TABLE `ls_dev_navigation` ADD COLUMN `link` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL DEFAULT '''' COMMENT ''跳转页面路径'' AFTER `name`',
  'DO 0'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ls_dev_navigation' AND COLUMN_NAME = 'sort') = 0,
  'ALTER TABLE `ls_dev_navigation` ADD COLUMN `sort` int(11) NOT NULL DEFAULT 0 COMMENT ''排序（越大越靠前）'' AFTER `un_selected_icon`',
  'DO 0'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;


/*
----------------------------
5. 后台菜单：营销 -> 签到有礼 / 签到设置
----------------------------
*/
SET @market_parent_id = COALESCE((SELECT `id` FROM `ls_dev_auth` WHERE `name` = '营销' AND `pid` = 0 AND `type` = 1 AND `del` = 0 ORDER BY `id` LIMIT 1), 39);

INSERT INTO `ls_dev_auth` (`type`, `system`, `pid`, `name`, `icon`, `uri`, `sort`, `disable`, `create_time`, `update_time`, `del`, `partner_id`)
SELECT 1, 0, @market_parent_id, '签到有礼', '', '', 50, 0, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 0 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `ls_dev_auth` WHERE `name` = '签到有礼' AND `pid` = @market_parent_id AND `del` = 0);

SET @sign_parent_id = COALESCE((SELECT `id` FROM `ls_dev_auth` WHERE `name` = '签到有礼' AND `pid` = @market_parent_id AND `del` = 0 ORDER BY `id` LIMIT 1), 0);

INSERT INTO `ls_dev_auth` (`type`, `system`, `pid`, `name`, `icon`, `uri`, `sort`, `disable`, `create_time`, `update_time`, `del`, `partner_id`)
SELECT 1, 0, @sign_parent_id, '签到设置', '', 'signGift/index', 50, 0, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 0 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `ls_dev_auth` WHERE `uri` = 'signGift/index' AND `type` = 1 AND `del` = 0);

SET @sign_menu_id = COALESCE((SELECT `id` FROM `ls_dev_auth` WHERE `uri` = 'signGift/index' AND `type` = 1 AND `del` = 0 ORDER BY `id` LIMIT 1), 0);

INSERT INTO `ls_dev_auth` (`type`, `system`, `pid`, `name`, `icon`, `uri`, `sort`, `disable`, `create_time`, `update_time`, `del`, `partner_id`)
SELECT 2, 0, @sign_menu_id, '查看签到设置', '', 'signGift/index', 50, 0, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 0 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `ls_dev_auth` WHERE `uri` = 'signGift/index' AND `type` = 2 AND `del` = 0);

INSERT INTO `ls_dev_auth` (`type`, `system`, `pid`, `name`, `icon`, `uri`, `sort`, `disable`, `create_time`, `update_time`, `del`, `partner_id`)
SELECT 2, 0, @sign_menu_id, '保存签到设置', '', 'signGift/save', 50, 0, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 0 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `ls_dev_auth` WHERE `uri` = 'signGift/save' AND `type` = 2 AND `del` = 0);


/*
----------------------------
6. 装修菜单：首页云逛街 / 我的签到有礼
----------------------------
*/
INSERT INTO `ls_menu_decorate` (`id`, `name`, `decorate_type`, `image`, `link_type`, `link_address`, `sort`, `is_show`, `create_time`, `update_time`, `del`)
SELECT 150, '云逛街', 1, '/images/menu/hot_list.png', 1, '15', 0, 1, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `ls_menu_decorate` WHERE `id` = 150);

INSERT INTO `ls_menu_decorate` (`id`, `name`, `decorate_type`, `image`, `link_type`, `link_address`, `sort`, `is_show`, `create_time`, `update_time`, `del`)
SELECT 151, '签到有礼', 2, '/images/menu/sign_up.png', 1, '22', 0, 1, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `ls_menu_decorate` WHERE `id` = 151);

/*
----------------------------
7. 签到活动默认配置（未配置时插入，默认关闭，需后台开启）
----------------------------
*/
INSERT INTO `ls_config` (`type`, `name`, `value`, `update_time`)
SELECT 'sign_gift', 'status', '0', UNIX_TIMESTAMP() FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `ls_config` WHERE `type` = 'sign_gift' AND `name` = 'status');

SET FOREIGN_KEY_CHECKS = 1;
