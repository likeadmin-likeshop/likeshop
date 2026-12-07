/*
=============================================================
从 php-b2c 移植：订单发票 + 邮件配置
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
五、配置项：邮件 SMTP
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

/*
-------------------------------------------------------------
六、后台菜单与权限节点（父级按名称动态取 id，可重复执行）
-------------------------------------------------------------
*/
SET @order_parent_id = COALESCE((SELECT `id` FROM `ls_dev_auth` WHERE `name` = '订单' AND `pid` = 0 AND `type` = 1 AND `del` = 0 ORDER BY `id` LIMIT 1), 37);
SET @shop_parent_id = COALESCE((SELECT `id` FROM `ls_dev_auth` WHERE `name` = '商城设置' AND `pid` = 0 AND `type` = 1 AND `del` = 0 ORDER BY `id` LIMIT 1), 56);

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
