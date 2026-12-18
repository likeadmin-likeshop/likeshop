/*
=============================================================
后台权限补齐：微信小程序一键上传相关动作（小程序一键上传功能）
适用：likeshop B2C 单商户版（ThinkPHP 5.1，表前缀 ls_）
执行：数据库内直接运行；可重复执行（均做了存在性判断）。执行后请清理后台缓存，
否则角色权限缓存最长 1 小时内仍按旧数据判断。
说明：Auth 只拦截「已登记但当前角色未授权」的 URI，
未登记的 action 会对所有后台角色放行，因此需要补齐权限节点。
来源：2026-12-18 自 b2c_admin_auth_boundary.sql 按功能拆分，本文件仅含一键上传部分，
随小程序一键上传版升级执行。
=============================================================
*/
SET NAMES utf8mb4;

/*
-------------------------------------------------------------
微信小程序 → 一键上传相关动作
-------------------------------------------------------------
*/
SET @mnp_menu_id = COALESCE((SELECT `id` FROM `ls_dev_auth` WHERE `uri` = 'mnp/uploadmnp' AND `type` = 1 AND `del` = 0 ORDER BY `id` LIMIT 1), 0);

INSERT INTO `ls_dev_auth` (`type`, `system`, `pid`, `name`, `icon`, `uri`, `sort`, `disable`, `create_time`, `update_time`, `del`, `partner_id`)
SELECT 2, 0, @mnp_menu_id, '上传页面', '', 'mnp/uploadmnp', 50, 0, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 0 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `ls_dev_auth` WHERE `uri` = 'mnp/uploadmnp' AND `type` = 2 AND `del` = 0);

INSERT INTO `ls_dev_auth` (`type`, `system`, `pid`, `name`, `icon`, `uri`, `sort`, `disable`, `create_time`, `update_time`, `del`, `partner_id`)
SELECT 2, 0, @mnp_menu_id, '上传记录', '', 'mnp/uploadMnpLog', 50, 0, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 0 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `ls_dev_auth` WHERE `uri` = 'mnp/uploadMnpLog' AND `type` = 2 AND `del` = 0);

INSERT INTO `ls_dev_auth` (`type`, `system`, `pid`, `name`, `icon`, `uri`, `sort`, `disable`, `create_time`, `update_time`, `del`, `partner_id`)
SELECT 2, 0, @mnp_menu_id, '上传密钥', '', 'mnp/uploadKey', 50, 0, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 0 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `ls_dev_auth` WHERE `uri` = 'mnp/uploadKey' AND `type` = 2 AND `del` = 0);

INSERT INTO `ls_dev_auth` (`type`, `system`, `pid`, `name`, `icon`, `uri`, `sort`, `disable`, `create_time`, `update_time`, `del`, `partner_id`)
SELECT 2, 0, @mnp_menu_id, '检测密钥', '', 'mnp/checkKey', 50, 0, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 0 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `ls_dev_auth` WHERE `uri` = 'mnp/checkKey' AND `type` = 2 AND `del` = 0);

INSERT INTO `ls_dev_auth` (`type`, `system`, `pid`, `name`, `icon`, `uri`, `sort`, `disable`, `create_time`, `update_time`, `del`, `partner_id`)
SELECT 2, 0, @mnp_menu_id, '删除密钥', '', 'mnp/deleteKey', 50, 0, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 0 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `ls_dev_auth` WHERE `uri` = 'mnp/deleteKey' AND `type` = 2 AND `del` = 0);

INSERT INTO `ls_dev_auth` (`type`, `system`, `pid`, `name`, `icon`, `uri`, `sort`, `disable`, `create_time`, `update_time`, `del`, `partner_id`)
SELECT 2, 0, @mnp_menu_id, '获取服务器IP', '', 'mnp/getIp', 50, 0, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 0 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `ls_dev_auth` WHERE `uri` = 'mnp/getIp' AND `type` = 2 AND `del` = 0);

INSERT INTO `ls_dev_auth` (`type`, `system`, `pid`, `name`, `icon`, `uri`, `sort`, `disable`, `create_time`, `update_time`, `del`, `partner_id`)
SELECT 2, 0, @mnp_menu_id, '获取构建配置', '', 'mnp/getBuildConfig', 50, 0, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 0 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `ls_dev_auth` WHERE `uri` = 'mnp/getBuildConfig' AND `type` = 2 AND `del` = 0);

INSERT INTO `ls_dev_auth` (`type`, `system`, `pid`, `name`, `icon`, `uri`, `sort`, `disable`, `create_time`, `update_time`, `del`, `partner_id`)
SELECT 2, 0, @mnp_menu_id, '创建构建任务', '', 'mnp/createBuild', 50, 0, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 0 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `ls_dev_auth` WHERE `uri` = 'mnp/createBuild' AND `type` = 2 AND `del` = 0);

INSERT INTO `ls_dev_auth` (`type`, `system`, `pid`, `name`, `icon`, `uri`, `sort`, `disable`, `create_time`, `update_time`, `del`, `partner_id`)
SELECT 2, 0, @mnp_menu_id, '构建任务详情', '', 'mnp/getBuildTask', 50, 0, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 0 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `ls_dev_auth` WHERE `uri` = 'mnp/getBuildTask' AND `type` = 2 AND `del` = 0);

INSERT INTO `ls_dev_auth` (`type`, `system`, `pid`, `name`, `icon`, `uri`, `sort`, `disable`, `create_time`, `update_time`, `del`, `partner_id`)
SELECT 2, 0, @mnp_menu_id, '构建日志', '', 'mnp/getBuildLog', 50, 0, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 0 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `ls_dev_auth` WHERE `uri` = 'mnp/getBuildLog' AND `type` = 2 AND `del` = 0);

INSERT INTO `ls_dev_auth` (`type`, `system`, `pid`, `name`, `icon`, `uri`, `sort`, `disable`, `create_time`, `update_time`, `del`, `partner_id`)
SELECT 2, 0, @mnp_menu_id, '构建二维码', '', 'mnp/getBuildQrcode', 50, 0, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 0 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `ls_dev_auth` WHERE `uri` = 'mnp/getBuildQrcode' AND `type` = 2 AND `del` = 0);
