/*
=============================================================
从 php-b2c 移植：天地图密钥池
适用：likeshop B2C 单商户版（ThinkPHP 5.1，表前缀 ls_）
执行：数据库内直接运行；可重复执行（建表/定时任务/配置均做了存在性判断）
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
三、配置项：默认地图类型（1-腾讯地图；2-天地图）
-------------------------------------------------------------
*/
INSERT INTO `ls_config` (`type`, `name`, `value`, `update_time`)
SELECT 'map', 'map_type', '1', UNIX_TIMESTAMP() FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `ls_config` WHERE `type` = 'map' AND `name` = 'map_type');

/*
已有环境：地图菜单改为「地图 → 地图设置」（腾讯/天地图共用一页）
*/
UPDATE `ls_dev_auth` SET `name` = '地图', `update_time` = UNIX_TIMESTAMP()
WHERE `id` = 257 AND `name` = '地图设置';
UPDATE `ls_dev_auth` SET `name` = '地图设置', `update_time` = UNIX_TIMESTAMP()
WHERE `uri` = 'MapConfig/config' AND `type` = 1 AND `del` = 0;

/*
-------------------------------------------------------------
五、定时任务：每日 23:00 重置异常地图 key
-------------------------------------------------------------
*/
INSERT INTO `ls_dev_crontab` (`name`, `type`, `remark`, `command`, `parameter`, `status`, `expression`, `error`, `create_time`, `update_time`, `last_time`, `time`, `max_time`, `system`)
SELECT '重置地图异常key', 1, '', 'map_key_reset', '', 1, '0 23 * * *', NULL, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), NULL, '0', '0', 0 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM (SELECT `id` FROM `ls_dev_crontab` WHERE `command` = 'map_key_reset') AS t);
