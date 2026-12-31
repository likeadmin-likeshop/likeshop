/*
=============================================================
从 php-b2c 移植：订单发票 + 邮件配置 + 云逛街 + 签到有礼 + 优惠券签到领取条件
适用：likeshop B2C 单商户版（ThinkPHP 5.1，表前缀 ls_）
执行：数据库内直接运行；可重复执行（建表/加字段/菜单均做了存在性判断）
说明：脚本不含任何密钥，SMTP 请在「商城设置-邮件配置」填写
=============================================================
*/
SET NAMES utf8mb4;

/*
-------------------------------------------------------------
一、订单发票申请表
-------------------------------------------------------------
*/
CREATE TABLE IF NOT EXISTS `ls_order_invoice` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `order_id` int(11) NOT NULL DEFAULT 0 COMMENT '订单ID',
  `order_sn` varchar(32) NOT NULL DEFAULT '' COMMENT '订单编号',
  `user_id` int(11) NOT NULL DEFAULT 0 COMMENT '用户ID',
  `invoice_type` tinyint(1) NOT NULL DEFAULT 1 COMMENT '发票类型：1-电子普票；2-专用发票',
  `title_type` tinyint(1) NOT NULL DEFAULT 1 COMMENT '抬头类型：1-个人；2-企业',
  `title` varchar(120) NOT NULL DEFAULT '' COMMENT '发票抬头',
  `tax_no` varchar(60) NOT NULL DEFAULT '' COMMENT '企业税号',
  `email` varchar(100) NOT NULL DEFAULT '' COMMENT '接收邮箱',
  `invoice_amount` decimal(10,2) UNSIGNED NOT NULL DEFAULT 0.00 COMMENT '开票金额',
  `status` tinyint(1) NOT NULL DEFAULT 1 COMMENT '状态：1-待审核；2-已通过；3-已驳回；4-已开具',
  `audit_remark` varchar(255) NOT NULL DEFAULT '' COMMENT '审核备注',
  `admin_id` int(11) NOT NULL DEFAULT 0 COMMENT '审核/开具管理员ID',
  `invoice_no` varchar(60) NOT NULL DEFAULT '' COMMENT '发票号码',
  `invoice_file` varchar(255) NOT NULL DEFAULT '' COMMENT '发票文件',
  `create_time` int(10) NOT NULL DEFAULT 0 COMMENT '申请时间',
  `audit_time` int(10) NOT NULL DEFAULT 0 COMMENT '审核时间',
  `issue_time` int(10) NOT NULL DEFAULT 0 COMMENT '开具时间',
  `update_time` int(10) NOT NULL DEFAULT 0 COMMENT '更新时间',
  `mail_status` tinyint(1) NOT NULL DEFAULT 0 COMMENT '邮件发送状态：0-未发送；1-发送成功；2-发送失败',
  `mail_time` int(10) NOT NULL DEFAULT 0 COMMENT '邮件发送时间',
  `mail_error` varchar(255) NOT NULL DEFAULT '' COMMENT '邮件发送失败原因',
  PRIMARY KEY (`id`) USING BTREE,
  INDEX `idx_order_id`(`order_id`) USING BTREE,
  INDEX `idx_user_id`(`user_id`) USING BTREE,
  INDEX `idx_status`(`status`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COMMENT='订单发票申请表';

/*
-------------------------------------------------------------
二、云逛街（短视频/图文内容流）
-------------------------------------------------------------
*/
CREATE TABLE IF NOT EXISTS `ls_mall_video` (
  `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `shop_id` int(10) UNSIGNED NOT NULL DEFAULT 0 COMMENT '商家id(B2C单商户固定为0)',
  `type` tinyint(1) NOT NULL DEFAULT 1 COMMENT '内容类型 1视频 2图文',
  `title` varchar(100) NOT NULL DEFAULT '' COMMENT '标题',
  `content` varchar(500) NOT NULL DEFAULT '' COMMENT '图文正文(选填)',
  `video_url` varchar(500) NOT NULL DEFAULT '' COMMENT '视频地址',
  `cover_image` varchar(500) NOT NULL DEFAULT '' COMMENT '封面图',
  `images` text NULL COMMENT '图文图片(JSON数组,最多9张)',
  `product_id` int(10) UNSIGNED NOT NULL DEFAULT 0 COMMENT '关联商品id(0不关联)',
  `view_count` int(10) UNSIGNED NOT NULL DEFAULT 0 COMMENT '播放次数',
  `like_count` int(10) UNSIGNED NOT NULL DEFAULT 0 COMMENT '点赞数',
  `sort` int(10) NOT NULL DEFAULT 0 COMMENT '排序(越大越前)',
  `status` tinyint(1) NOT NULL DEFAULT 1 COMMENT '0下架 1上架',
  `audit_status` tinyint(1) NOT NULL DEFAULT 1 COMMENT '0待审核 1已通过 2已拒绝',
  `audit_remark` varchar(255) NOT NULL DEFAULT '' COMMENT '审核备注/拒绝原因',
  `create_time` int(10) NULL DEFAULT NULL COMMENT '创建时间',
  `update_time` int(10) NULL DEFAULT NULL COMMENT '更新时间',
  `delete_time` int(10) NOT NULL DEFAULT 0 COMMENT '删除时间(0未删除)',
  PRIMARY KEY (`id`) USING BTREE,
  KEY `idx_shop` (`shop_id`,`status`) USING BTREE,
  KEY `idx_status_audit` (`status`,`audit_status`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='云逛街内容表';

CREATE TABLE IF NOT EXISTS `ls_mall_video_like` (
  `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `video_id` int(10) UNSIGNED NOT NULL DEFAULT 0 COMMENT '内容id',
  `user_id` int(10) UNSIGNED NOT NULL DEFAULT 0 COMMENT '用户id',
  `create_time` int(10) UNSIGNED NULL DEFAULT NULL COMMENT '点赞时间',
  PRIMARY KEY (`id`) USING BTREE,
  UNIQUE KEY `uk_user_video` (`user_id`,`video_id`) USING BTREE,
  KEY `idx_video` (`video_id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='云逛街点赞记录表';

/*
商品收藏增加来源字段（0手动收藏 1云逛街点赞触发）
*/
SET @col_exists = (SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ls_goods_collect' AND COLUMN_NAME = 'source');
SET @sql = IF(@col_exists = 0,
  'ALTER TABLE `ls_goods_collect` ADD COLUMN `source` tinyint(1) NOT NULL DEFAULT 0 COMMENT ''收藏来源：0-手动收藏；1-云逛街点赞触发'' AFTER `create_time`',
  'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

/*
底部导航增加跳转路径与排序字段（旧库仅有图标列，后台装修按 link 跳转、按 sort 排序）
*/
SET @col_exists = (SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ls_dev_navigation' AND COLUMN_NAME = 'link');
SET @sql = IF(@col_exists = 0,
  'ALTER TABLE `ls_dev_navigation` ADD COLUMN `link` varchar(255) NOT NULL DEFAULT '''' COMMENT ''跳转页面路径'' AFTER `name`',
  'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @col_exists = (SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ls_dev_navigation' AND COLUMN_NAME = 'sort');
SET @sql = IF(@col_exists = 0,
  'ALTER TABLE `ls_dev_navigation` ADD COLUMN `sort` int(11) NOT NULL DEFAULT 0 COMMENT ''排序（越大越靠前）'' AFTER `un_selected_icon`',
  'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

/*
回填既有底部导航的默认跳转路径（按名称匹配，空 link 才补）
*/
UPDATE `ls_dev_navigation` SET `link` = '/pages/index/index' WHERE `name` = '首页' AND (`link` IS NULL OR `link` = '');
UPDATE `ls_dev_navigation` SET `link` = '/pages/sort/sort' WHERE `name` = '分类' AND (`link` IS NULL OR `link` = '');
UPDATE `ls_dev_navigation` SET `link` = '/pages/shop_cart/shop_cart' WHERE `name` = '购物车' AND (`link` IS NULL OR `link` = '');
UPDATE `ls_dev_navigation` SET `link` = '/pages/user/user' WHERE `name` = '我的' AND (`link` IS NULL OR `link` = '');

/*
-------------------------------------------------------------
三、连续签到领券记录表
-------------------------------------------------------------
*/
CREATE TABLE IF NOT EXISTS `ls_user_sign_gift_log` (
  `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` int(10) UNSIGNED NOT NULL DEFAULT 0 COMMENT '用户id',
  `sign_date` int(10) UNSIGNED NOT NULL DEFAULT 0 COMMENT '签到日期 yyyyMMdd',
  `continuous_days` int(10) UNSIGNED NOT NULL DEFAULT 1 COMMENT '本次签到后的连续天数',
  `coupon_id` int(10) UNSIGNED NOT NULL DEFAULT 0 COMMENT '优惠券模板id',
  `coupon_list_id` int(10) UNSIGNED NOT NULL DEFAULT 0 COMMENT '用户优惠券id',
  `coupon_money` decimal(10,2) NOT NULL DEFAULT 0.00 COMMENT '优惠券面额',
  `gift_status` tinyint(1) NOT NULL DEFAULT 0 COMMENT '神秘好礼：0无 1待发放 2已发放',
  `create_time` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `update_time` int(10) UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`) USING BTREE,
  UNIQUE KEY `uk_user_date` (`user_id`,`sign_date`) USING BTREE,
  KEY `idx_user_latest` (`user_id`,`sign_date`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='连续签到领券记录（独立于原积分签到）';

/*
-------------------------------------------------------------
四、优惠券新增“领取条件”字段
receive_type: 1-无门槛；2-连续签到满N天
-------------------------------------------------------------
*/
SET @col_exists = (SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ls_coupon' AND COLUMN_NAME = 'receive_type');
SET @sql = IF(@col_exists = 0,
  'ALTER TABLE `ls_coupon` ADD COLUMN `receive_type` tinyint(1) NOT NULL DEFAULT 1 COMMENT ''领取条件：1-无门槛；2-连续签到满N天'' AFTER `get_type`',
  'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @col_exists = (SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ls_coupon' AND COLUMN_NAME = 'receive_sign_days');
SET @sql = IF(@col_exists = 0,
  'ALTER TABLE `ls_coupon` ADD COLUMN `receive_sign_days` int(10) NOT NULL DEFAULT 0 COMMENT ''领取条件为2时：需要连续签到的天数'' AFTER `receive_type`',
  'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

UPDATE `ls_coupon` SET `receive_type` = 1 WHERE `receive_type` IS NULL;

/*
-------------------------------------------------------------
五、配置项：邮件 SMTP + 签到有礼
-------------------------------------------------------------
*/
INSERT INTO `ls_config` (`type`, `name`, `value`, `update_time`)
SELECT 'mail', p.`name`, p.`value`, UNIX_TIMESTAMP() FROM (
  SELECT 'smtp_open' AS `name`, '0' AS `value` FROM DUAL
  UNION ALL SELECT 'smtp_host', '' FROM DUAL
  UNION ALL SELECT 'smtp_port', '465' FROM DUAL
  UNION ALL SELECT 'smtp_encryption', 'ssl' FROM DUAL
  UNION ALL SELECT 'smtp_user', '' FROM DUAL
  UNION ALL SELECT 'smtp_pass', '' FROM DUAL
  UNION ALL SELECT 'smtp_from', '' FROM DUAL
  UNION ALL SELECT 'smtp_from_name', '' FROM DUAL
) AS p
WHERE NOT EXISTS (SELECT 1 FROM `ls_config` AS c WHERE c.`type` = 'mail' AND c.`name` = p.`name`);

INSERT INTO `ls_config` (`type`, `name`, `value`, `update_time`)
SELECT 'sign_gift', 'status', '0', UNIX_TIMESTAMP() FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `ls_config` WHERE `type` = 'sign_gift' AND `name` = 'status');

INSERT INTO `ls_config` (`type`, `name`, `value`, `update_time`)
SELECT 'sign_gift', 'valid_days', '7', UNIX_TIMESTAMP() FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `ls_config` WHERE `type` = 'sign_gift' AND `name` = 'valid_days');

INSERT INTO `ls_config` (`type`, `name`, `value`, `update_time`)
SELECT 'sign_gift', 'remarks', '[]', UNIX_TIMESTAMP() FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `ls_config` WHERE `type` = 'sign_gift' AND `name` = 'remarks');

/*
-------------------------------------------------------------
六、后台菜单与权限节点（父级按名称动态取 id，可重复执行）
-------------------------------------------------------------
*/
SET @order_parent_id = COALESCE((SELECT `id` FROM `ls_dev_auth` WHERE `name` = '订单' AND `pid` = 0 AND `type` = 1 AND `del` = 0 ORDER BY `id` LIMIT 1), 37);
SET @shop_parent_id = COALESCE((SELECT `id` FROM `ls_dev_auth` WHERE `name` = '商城设置' AND `pid` = 0 AND `type` = 1 AND `del` = 0 ORDER BY `id` LIMIT 1), 56);
SET @market_parent_id = COALESCE((SELECT `id` FROM `ls_dev_auth` WHERE `name` = '营销' AND `pid` = 0 AND `type` = 1 AND `del` = 0 ORDER BY `id` LIMIT 1), 39);

/*
6.1 订单发票
*/
INSERT INTO `ls_dev_auth` (`type`, `system`, `pid`, `name`, `icon`, `uri`, `sort`, `disable`, `create_time`, `update_time`, `del`, `partner_id`)
SELECT 1, 0, @order_parent_id, '订单发票', '', 'order_invoice/lists', 49, 0, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 0 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `ls_dev_auth` WHERE `uri` = 'order_invoice/lists' AND `type` = 1 AND `del` = 0);
SET @invoice_menu_id = (SELECT `id` FROM `ls_dev_auth` WHERE `uri` = 'order_invoice/lists' AND `type` = 1 AND `del` = 0 ORDER BY `id` LIMIT 1);

INSERT INTO `ls_dev_auth` (`type`, `system`, `pid`, `name`, `icon`, `uri`, `sort`, `disable`, `create_time`, `update_time`, `del`, `partner_id`)
SELECT 2, 0, @invoice_menu_id, '详情', '', 'order_invoice/detail', 50, 0, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 0 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `ls_dev_auth` WHERE `uri` = 'order_invoice/detail' AND `type` = 2 AND `del` = 0);
INSERT INTO `ls_dev_auth` (`type`, `system`, `pid`, `name`, `icon`, `uri`, `sort`, `disable`, `create_time`, `update_time`, `del`, `partner_id`)
SELECT 2, 0, @invoice_menu_id, '审核', '', 'order_invoice/audit', 50, 0, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 0 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `ls_dev_auth` WHERE `uri` = 'order_invoice/audit' AND `type` = 2 AND `del` = 0);
INSERT INTO `ls_dev_auth` (`type`, `system`, `pid`, `name`, `icon`, `uri`, `sort`, `disable`, `create_time`, `update_time`, `del`, `partner_id`)
SELECT 2, 0, @invoice_menu_id, '标记开具', '', 'order_invoice/mark', 50, 0, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 0 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `ls_dev_auth` WHERE `uri` = 'order_invoice/mark' AND `type` = 2 AND `del` = 0);
INSERT INTO `ls_dev_auth` (`type`, `system`, `pid`, `name`, `icon`, `uri`, `sort`, `disable`, `create_time`, `update_time`, `del`, `partner_id`)
SELECT 2, 0, @invoice_menu_id, '补发邮件', '', 'order_invoice/resend', 50, 0, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 0 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `ls_dev_auth` WHERE `uri` = 'order_invoice/resend' AND `type` = 2 AND `del` = 0);
INSERT INTO `ls_dev_auth` (`type`, `system`, `pid`, `name`, `icon`, `uri`, `sort`, `disable`, `create_time`, `update_time`, `del`, `partner_id`)
SELECT 2, 0, @invoice_menu_id, '导出', '', 'order_invoice/export', 50, 0, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 0 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `ls_dev_auth` WHERE `uri` = 'order_invoice/export' AND `type` = 2 AND `del` = 0);

/*
6.2 邮件配置
*/
INSERT INTO `ls_dev_auth` (`type`, `system`, `pid`, `name`, `icon`, `uri`, `sort`, `disable`, `create_time`, `update_time`, `del`, `partner_id`)
SELECT 1, 0, @shop_parent_id, '邮件配置', '', 'mail_setting/index', 88, 0, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 0 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `ls_dev_auth` WHERE `uri` = 'mail_setting/index' AND `type` = 1 AND `del` = 0);
SET @mail_menu_id = (SELECT `id` FROM `ls_dev_auth` WHERE `uri` = 'mail_setting/index' AND `type` = 1 AND `del` = 0 ORDER BY `id` LIMIT 1);

INSERT INTO `ls_dev_auth` (`type`, `system`, `pid`, `name`, `icon`, `uri`, `sort`, `disable`, `create_time`, `update_time`, `del`, `partner_id`)
SELECT 2, 0, @mail_menu_id, '查看', '', 'mail_setting/index', 50, 0, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 0 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `ls_dev_auth` WHERE `uri` = 'mail_setting/index' AND `type` = 2 AND `del` = 0);
INSERT INTO `ls_dev_auth` (`type`, `system`, `pid`, `name`, `icon`, `uri`, `sort`, `disable`, `create_time`, `update_time`, `del`, `partner_id`)
SELECT 2, 0, @mail_menu_id, '保存', '', 'mail_setting/save', 50, 0, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 0 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `ls_dev_auth` WHERE `uri` = 'mail_setting/save' AND `type` = 2 AND `del` = 0);
INSERT INTO `ls_dev_auth` (`type`, `system`, `pid`, `name`, `icon`, `uri`, `sort`, `disable`, `create_time`, `update_time`, `del`, `partner_id`)
SELECT 2, 0, @mail_menu_id, '测试发送', '', 'mail_setting/test', 50, 0, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 0 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `ls_dev_auth` WHERE `uri` = 'mail_setting/test' AND `type` = 2 AND `del` = 0);

/*
6.3 云逛街
*/
INSERT INTO `ls_dev_auth` (`type`, `system`, `pid`, `name`, `icon`, `uri`, `sort`, `disable`, `create_time`, `update_time`, `del`, `partner_id`)
SELECT 1, 0, @market_parent_id, '云逛街', '', '', 60, 0, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 0 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `ls_dev_auth` WHERE `name` = '云逛街' AND `pid` = @market_parent_id AND `del` = 0);
SET @cloud_id = (SELECT `id` FROM `ls_dev_auth` WHERE `name` = '云逛街' AND `pid` = @market_parent_id AND `del` = 0 ORDER BY `id` ASC LIMIT 1);

INSERT INTO `ls_dev_auth` (`type`, `system`, `pid`, `name`, `icon`, `uri`, `sort`, `disable`, `create_time`, `update_time`, `del`, `partner_id`)
SELECT 1, 0, @cloud_id, '发布内容', '', 'video/publish', 60, 0, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 0 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `ls_dev_auth` WHERE `uri` = 'video/publish' AND `type` = 1 AND `del` = 0);
SET @publish_menu_id = (SELECT `id` FROM `ls_dev_auth` WHERE `uri` = 'video/publish' AND `type` = 1 AND `del` = 0 ORDER BY `id` LIMIT 1);

INSERT INTO `ls_dev_auth` (`type`, `system`, `pid`, `name`, `icon`, `uri`, `sort`, `disable`, `create_time`, `update_time`, `del`, `partner_id`)
SELECT 1, 0, @cloud_id, '云逛街内容', '', 'video/lists', 50, 0, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 0 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `ls_dev_auth` WHERE `uri` = 'video/lists' AND `type` = 1 AND `del` = 0);
SET @content_menu_id = (SELECT `id` FROM `ls_dev_auth` WHERE `uri` = 'video/lists' AND `type` = 1 AND `del` = 0 ORDER BY `id` LIMIT 1);

INSERT INTO `ls_dev_auth` (`type`, `system`, `pid`, `name`, `icon`, `uri`, `sort`, `disable`, `create_time`, `update_time`, `del`, `partner_id`)
SELECT 2, 0, @publish_menu_id, '发布内容', '', 'video/publish', 50, 0, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 0 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `ls_dev_auth` WHERE `uri` = 'video/publish' AND `type` = 2 AND `del` = 0);
INSERT INTO `ls_dev_auth` (`type`, `system`, `pid`, `name`, `icon`, `uri`, `sort`, `disable`, `create_time`, `update_time`, `del`, `partner_id`)
SELECT 2, 0, @content_menu_id, '查看内容列表', '', 'video/lists', 50, 0, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 0 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `ls_dev_auth` WHERE `uri` = 'video/lists' AND `type` = 2 AND `del` = 0);
INSERT INTO `ls_dev_auth` (`type`, `system`, `pid`, `name`, `icon`, `uri`, `sort`, `disable`, `create_time`, `update_time`, `del`, `partner_id`)
SELECT 2, 0, @content_menu_id, '上下架', '', 'video/changeStatus', 50, 0, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 0 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `ls_dev_auth` WHERE `uri` = 'video/changeStatus' AND `type` = 2 AND `del` = 0);
INSERT INTO `ls_dev_auth` (`type`, `system`, `pid`, `name`, `icon`, `uri`, `sort`, `disable`, `create_time`, `update_time`, `del`, `partner_id`)
SELECT 2, 0, @content_menu_id, '删除', '', 'video/del', 50, 0, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 0 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `ls_dev_auth` WHERE `uri` = 'video/del' AND `type` = 2 AND `del` = 0);
INSERT INTO `ls_dev_auth` (`type`, `system`, `pid`, `name`, `icon`, `uri`, `sort`, `disable`, `create_time`, `update_time`, `del`, `partner_id`)
SELECT 2, 0, @content_menu_id, '搜索商品', '', 'video/goodsSearch', 50, 0, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 0 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `ls_dev_auth` WHERE `uri` = 'video/goodsSearch' AND `type` = 2 AND `del` = 0);

/*
6.4 签到有礼（营销 → 签到有礼 → 签到设置）
*/
INSERT INTO `ls_dev_auth` (`type`, `system`, `pid`, `name`, `icon`, `uri`, `sort`, `disable`, `create_time`, `update_time`, `del`, `partner_id`)
SELECT 1, 0, @market_parent_id, '签到有礼', '', '', 50, 0, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 0 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `ls_dev_auth` WHERE `name` = '签到有礼' AND `pid` = @market_parent_id AND `del` = 0);
SET @sign_parent_id = (SELECT `id` FROM `ls_dev_auth` WHERE `name` = '签到有礼' AND `pid` = @market_parent_id AND `del` = 0 ORDER BY `id` LIMIT 1);

INSERT INTO `ls_dev_auth` (`type`, `system`, `pid`, `name`, `icon`, `uri`, `sort`, `disable`, `create_time`, `update_time`, `del`, `partner_id`)
SELECT 1, 0, @sign_parent_id, '签到设置', '', 'signGift/index', 50, 0, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 0 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `ls_dev_auth` WHERE `uri` = 'signGift/index' AND `type` = 1 AND `del` = 0);
SET @sign_menu_id = (SELECT `id` FROM `ls_dev_auth` WHERE `uri` = 'signGift/index' AND `type` = 1 AND `del` = 0 ORDER BY `id` LIMIT 1);

INSERT INTO `ls_dev_auth` (`type`, `system`, `pid`, `name`, `icon`, `uri`, `sort`, `disable`, `create_time`, `update_time`, `del`, `partner_id`)
SELECT 2, 0, @sign_menu_id, '查看签到设置', '', 'signGift/index', 50, 0, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 0 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `ls_dev_auth` WHERE `uri` = 'signGift/index' AND `type` = 2 AND `del` = 0);
INSERT INTO `ls_dev_auth` (`type`, `system`, `pid`, `name`, `icon`, `uri`, `sort`, `disable`, `create_time`, `update_time`, `del`, `partner_id`)
SELECT 2, 0, @sign_menu_id, '保存签到设置', '', 'signGift/save', 50, 0, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 0 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `ls_dev_auth` WHERE `uri` = 'signGift/save' AND `type` = 2 AND `del` = 0);

/*
-------------------------------------------------------------
七、默认签到奖励券（3/7/15 天，活动赠送类型，不会出现在领券中心）
如不需要可在「营销-签到有礼-签到设置」改成自己创建的券
-------------------------------------------------------------
*/
INSERT INTO `ls_coupon`
  (`name`,`send_time_start`,`send_time_end`,`money`,`condition_type`,`condition_money`,
   `send_total_type`,`send_total`,`use_time_type`,`use_time_start`,`use_time_end`,`use_time`,
   `get_type`,`get_num_type`,`get_num`,`use_goods_type`,`status`,`create_time`,`update_time`,`del`)
SELECT '连续签到3天满99减10',0,2147483647,10.00,2,99.00,1,NULL,2,NULL,NULL,7,3,1,NULL,1,1,UNIX_TIMESTAMP(),UNIX_TIMESTAMP(),0
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `ls_coupon` WHERE `name`='连续签到3天满99减10' AND `del`=0);

INSERT INTO `ls_coupon`
  (`name`,`send_time_start`,`send_time_end`,`money`,`condition_type`,`condition_money`,
   `send_total_type`,`send_total`,`use_time_type`,`use_time_start`,`use_time_end`,`use_time`,
   `get_type`,`get_num_type`,`get_num`,`use_goods_type`,`status`,`create_time`,`update_time`,`del`)
SELECT '连续签到7天满199减30',0,2147483647,30.00,2,199.00,1,NULL,2,NULL,NULL,7,3,1,NULL,1,1,UNIX_TIMESTAMP(),UNIX_TIMESTAMP(),0
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `ls_coupon` WHERE `name`='连续签到7天满199减30' AND `del`=0);

INSERT INTO `ls_coupon`
  (`name`,`send_time_start`,`send_time_end`,`money`,`condition_type`,`condition_money`,
   `send_total_type`,`send_total`,`use_time_type`,`use_time_start`,`use_time_end`,`use_time`,
   `get_type`,`get_num_type`,`get_num`,`use_goods_type`,`status`,`create_time`,`update_time`,`del`)
SELECT '连续签到15天满299减50',0,2147483647,50.00,2,299.00,1,NULL,2,NULL,NULL,7,3,1,NULL,1,1,UNIX_TIMESTAMP(),UNIX_TIMESTAMP(),0
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `ls_coupon` WHERE `name`='连续签到15天满299减50' AND `del`=0);

SELECT `id` INTO @sign_coupon_3 FROM `ls_coupon` WHERE `name`='连续签到3天满99减10' AND `del`=0 ORDER BY `id` DESC LIMIT 1;
SELECT `id` INTO @sign_coupon_7 FROM `ls_coupon` WHERE `name`='连续签到7天满199减30' AND `del`=0 ORDER BY `id` DESC LIMIT 1;
SELECT `id` INTO @sign_coupon_15 FROM `ls_coupon` WHERE `name`='连续签到15天满299减50' AND `del`=0 ORDER BY `id` DESC LIMIT 1;

INSERT INTO `ls_config` (`type`,`name`,`value`,`update_time`)
SELECT 'sign_gift','coupon_ids',CONCAT('[',@sign_coupon_3,',',@sign_coupon_7,',',@sign_coupon_15,']'),UNIX_TIMESTAMP() FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `ls_config` WHERE `type`='sign_gift' AND `name`='coupon_ids');

UPDATE `ls_config` SET `value` = CONCAT('[',@sign_coupon_3,',',@sign_coupon_7,',',@sign_coupon_15,']'), `update_time` = UNIX_TIMESTAMP()
WHERE `type`='sign_gift' AND `name`='coupon_ids' AND (`value` IS NULL OR `value` IN ('', '[]', '[0,0,0]', '[,,]'));
