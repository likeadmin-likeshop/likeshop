-- 底部导航支持自定义跳转与排序 + 新增「云逛街」
-- 适用版本：likeshop 3.5.1（b2c 单商户）
-- 说明：ls_dev_navigation 增加 link（跳转路径）与 sort（排序，倒序）字段
-- 已改为存在性判断，可重复执行

SET NAMES utf8mb4;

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

-- 回填原有导航的跳转路径与排序
UPDATE `ls_dev_navigation` SET `link` = '/pages/index/index'         WHERE `name` = '首页'   AND (`link` = '' OR `link` IS NULL);
UPDATE `ls_dev_navigation` SET `link` = '/pages/sort/sort'           WHERE `name` = '分类'   AND (`link` = '' OR `link` IS NULL);
UPDATE `ls_dev_navigation` SET `link` = '/pages/shop_cart/shop_cart' WHERE `name` = '购物车' AND (`link` = '' OR `link` IS NULL);
UPDATE `ls_dev_navigation` SET `link` = '/pages/user/user'           WHERE `name` = '我的'   AND (`link` = '' OR `link` IS NULL);
UPDATE `ls_dev_navigation` SET `sort` = 50 WHERE `name` = '首页';
UPDATE `ls_dev_navigation` SET `sort` = 40 WHERE `name` = '分类';
UPDATE `ls_dev_navigation` SET `sort` = 30 WHERE `name` = '购物车';
UPDATE `ls_dev_navigation` SET `sort` = 20 WHERE `name` = '我的';

-- 新增「云逛街」导航项（已存在则跳过），排在首页之后
INSERT INTO `ls_dev_navigation` (`name`, `link`, `selected_icon`, `un_selected_icon`, `sort`, `create_time`, `update_time`, `del`)
SELECT '云逛街', '/pages/cloud_shop/cloud_shop',
       '/static/common/image/default/icon_tab_cloud_shop_s.png',
       '/static/common/image/default/icon_tab_cloud_shop.png',
       45, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM (SELECT id FROM `ls_dev_navigation` WHERE `name` = '云逛街' AND `del` = 0) t);
