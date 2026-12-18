/*
=============================================================
从 php-b2c 移植：天地图密钥池 + 小程序一键上传(云编译)
适用：likeshop B2C 单商户版（ThinkPHP 5.1，表前缀 ls_）
执行：数据库内直接运行；可重复执行（建表/菜单/定时任务/配置均做了存在性判断）
说明：脚本不含任何密钥；天地图 key、小程序上传私钥请在后台对应页面填写
=============================================================
*/
SET NAMES utf8mb4;

/*
-------------------------------------------------------------
一、地图密钥表（天地图/腾讯地图多 key 池，异常自动切换）
-------------------------------------------------------------
*/
CREATE TABLE IF NOT EXISTS `ls_map_key` (
  `id` int(11) UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'id',
  `key` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT '地图key',
  `type` tinyint(1) UNSIGNED NOT NULL DEFAULT 1 COMMENT '地图类型：1-腾讯地图；2-天地图',
  `platform` tinyint(1) UNSIGNED NOT NULL DEFAULT 0 COMMENT '平台：0-无；1-服务器端；2-浏览器端；3-安卓端',
  `status` tinyint(1) UNSIGNED NOT NULL DEFAULT 0 COMMENT '状态：0-未使用；1-使用中；2-异常',
  `error_info` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL COMMENT '错误信息',
  `create_time` int(10) UNSIGNED NULL DEFAULT NULL COMMENT '创建时间',
  `update_time` int(10) UNSIGNED NULL DEFAULT NULL COMMENT '更新时间',
  `delete_time` int(10) UNSIGNED NULL DEFAULT NULL COMMENT '删除时间',
  PRIMARY KEY (`id`) USING BTREE,
  INDEX `idx_type_platform_status`(`type`, `platform`, `status`) USING BTREE
) ENGINE = InnoDB AUTO_INCREMENT = 1 CHARACTER SET = utf8mb4 COLLATE = utf8mb4_general_ci COMMENT = '地图密钥表';

/*
-------------------------------------------------------------
二、小程序一键上传日志表
-------------------------------------------------------------
*/
CREATE TABLE IF NOT EXISTS `ls_upload_mnp_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `admin_id` int(11) NOT NULL COMMENT '操作人id',
  `version` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT '版本号',
  `remark` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL DEFAULT '' COMMENT '版本备注',
  `status` tinyint(1) NOT NULL DEFAULT 0 COMMENT '状态：0-上传中；1-上传成功；2-上传失败；',
  `fail_reason` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL COMMENT '失败原因',
  `action` varchar(16) NOT NULL DEFAULT 'upload' COMMENT '动作: upload/preview',
  `log_path` varchar(255) NOT NULL DEFAULT '' COMMENT '日志文件路径',
  `qrcode_path` varchar(255) NOT NULL DEFAULT '' COMMENT '二维码路径',
  `sub_package_info` text DEFAULT NULL COMMENT '分包体积JSON',
  `site_domain` varchar(255) NOT NULL DEFAULT '' COMMENT '站点域名',
  `duration` int(10) UNSIGNED NOT NULL DEFAULT 0 COMMENT '耗时秒',
  `start_time` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `finish_time` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `create_time` int(10) UNSIGNED NULL DEFAULT NULL COMMENT '创建时间',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE = InnoDB AUTO_INCREMENT = 1 CHARACTER SET = utf8mb4 COLLATE = utf8mb4_general_ci COMMENT = '小程序一键上传日志';

-- 存量环境补字段（可重复执行）
SET @mnp_remark_col := (SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ls_upload_mnp_log' AND COLUMN_NAME = 'remark');
SET @mnp_remark_sql := IF(@mnp_remark_col = 0,
  'ALTER TABLE `ls_upload_mnp_log` ADD COLUMN `remark` varchar(255) NOT NULL DEFAULT '''' COMMENT ''版本备注'' AFTER `version`',
  'SELECT 1');
PREPARE mnp_remark_stmt FROM @mnp_remark_sql;
EXECUTE mnp_remark_stmt;
DEALLOCATE PREPARE mnp_remark_stmt;

/*
-------------------------------------------------------------
三、配置项：默认地图类型（1-腾讯地图；2-天地图）
-------------------------------------------------------------
*/
INSERT INTO `ls_config` (`type`, `name`, `value`, `update_time`)
SELECT 'map', 'map_type', '1', UNIX_TIMESTAMP() FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `ls_config` WHERE `type` = 'map' AND `name` = 'map_type');

/*
-------------------------------------------------------------
四、后台菜单：小程序「一键上传」（父级按名称动态取「微信小程序」）
-------------------------------------------------------------
*/
SET @mnp_parent_id = COALESCE(
  (SELECT `id` FROM `ls_dev_auth` WHERE `name` = '微信小程序' AND `type` = 1 AND `del` = 0 ORDER BY `id` LIMIT 1),
  53
);

INSERT INTO `ls_dev_auth` (`type`, `system`, `pid`, `name`, `icon`, `uri`, `sort`, `disable`, `create_time`, `update_time`, `del`, `partner_id`)
SELECT 1, 0, @mnp_parent_id, '一键上传', '', 'mnp/uploadmnp', 50, 0, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 0 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `ls_dev_auth` WHERE `uri` = 'mnp/uploadmnp' AND `type` = 1 AND `del` = 0);

/*
已有环境：地图菜单改为「地图 → 地图设置」（腾讯/天地图共用一页）
*/
UPDATE `ls_dev_auth` SET `name` = '地图', `update_time` = UNIX_TIMESTAMP()
WHERE `id` = 257 AND `name` = '地图设置';
UPDATE `ls_dev_auth` SET `name` = '地图设置', `update_time` = UNIX_TIMESTAMP()
WHERE `uri` = 'MapConfig/config' AND `type` = 1 AND `del` = 0;

/*
已有环境：补齐天地图密钥管理子菜单（与 install/db/like.sql 保持一致，幂等）
*/
SET @map_menu_id = (SELECT `id` FROM `ls_dev_auth` WHERE `uri` = 'MapConfig/config' AND `type` = 1 AND `del` = 0 ORDER BY `id` LIMIT 1);

INSERT INTO `ls_dev_auth` (`type`, `system`, `pid`, `name`, `icon`, `uri`, `sort`, `disable`, `create_time`, `update_time`, `del`, `partner_id`)
SELECT 2, 0, @map_menu_id, '密钥列表', '', 'MapConfig/keyList', 50, 0, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 0 FROM DUAL
WHERE @map_menu_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM `ls_dev_auth` WHERE `uri` = 'MapConfig/keyList' AND `type` = 2 AND `del` = 0);

INSERT INTO `ls_dev_auth` (`type`, `system`, `pid`, `name`, `icon`, `uri`, `sort`, `disable`, `create_time`, `update_time`, `del`, `partner_id`)
SELECT 2, 0, @map_menu_id, '添加密钥', '', 'MapConfig/addKey', 50, 0, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 0 FROM DUAL
WHERE @map_menu_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM `ls_dev_auth` WHERE `uri` = 'MapConfig/addKey' AND `type` = 2 AND `del` = 0);

INSERT INTO `ls_dev_auth` (`type`, `system`, `pid`, `name`, `icon`, `uri`, `sort`, `disable`, `create_time`, `update_time`, `del`, `partner_id`)
SELECT 2, 0, @map_menu_id, '编辑密钥', '', 'MapConfig/editKey', 50, 0, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 0 FROM DUAL
WHERE @map_menu_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM `ls_dev_auth` WHERE `uri` = 'MapConfig/editKey' AND `type` = 2 AND `del` = 0);

INSERT INTO `ls_dev_auth` (`type`, `system`, `pid`, `name`, `icon`, `uri`, `sort`, `disable`, `create_time`, `update_time`, `del`, `partner_id`)
SELECT 2, 0, @map_menu_id, '删除密钥', '', 'MapConfig/delKey', 50, 0, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 0 FROM DUAL
WHERE @map_menu_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM `ls_dev_auth` WHERE `uri` = 'MapConfig/delKey' AND `type` = 2 AND `del` = 0);

INSERT INTO `ls_dev_auth` (`type`, `system`, `pid`, `name`, `icon`, `uri`, `sort`, `disable`, `create_time`, `update_time`, `del`, `partner_id`)
SELECT 2, 0, @map_menu_id, '密钥详情', '', 'MapConfig/detailKey', 50, 0, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 0 FROM DUAL
WHERE @map_menu_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM `ls_dev_auth` WHERE `uri` = 'MapConfig/detailKey' AND `type` = 2 AND `del` = 0);

/*
-------------------------------------------------------------
五、定时任务：每 10 分钟清理僵死构建任务；每日 23:00 重置异常地图 key
-------------------------------------------------------------
*/
INSERT INTO `ls_dev_crontab` (`name`, `type`, `remark`, `command`, `parameter`, `status`, `expression`, `error`, `create_time`, `update_time`, `last_time`, `time`, `max_time`, `system`)
SELECT '清理僵死的小程序构建任务', 1, '', 'mnpBuild', 'checkStalled', 1, '*/10 * * * *', NULL, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), NULL, '0', '0', 0 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM (SELECT `id` FROM `ls_dev_crontab` WHERE `command` = 'mnpBuild' AND `parameter` = 'checkStalled') AS t);

INSERT INTO `ls_dev_crontab` (`name`, `type`, `remark`, `command`, `parameter`, `status`, `expression`, `error`, `create_time`, `update_time`, `last_time`, `time`, `max_time`, `system`)
SELECT '重置地图异常key', 1, '', 'map_key_reset', '', 1, '0 23 * * *', NULL, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), NULL, '0', '0', 0 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM (SELECT `id` FROM `ls_dev_crontab` WHERE `command` = 'map_key_reset') AS t);
