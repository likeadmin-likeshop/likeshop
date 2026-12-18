/*
=============================================================
后台权限补齐：地图密钥管理（天地图功能）
适用：likeshop B2C 单商户版（ThinkPHP 5.1，表前缀 ls_）
执行：数据库内直接运行；可重复执行（均做了存在性判断）。执行后请清理后台缓存，
否则角色权限缓存最长 1 小时内仍按旧数据判断。
说明：Auth 只拦截「已登记但当前角色未授权」的 URI，
未登记的 action 会对所有后台角色放行，因此需要补齐权限节点。
来源：2026-12-18 自 b2c_admin_auth_boundary.sql 按功能拆分，本文件仅含天地图部分，
随 3.5.2 天地图版升级执行；全新安装由安装数据直接写入，无需执行本文件。
=============================================================
*/
SET NAMES utf8mb4;

/*
-------------------------------------------------------------
地图设置 → 密钥管理
-------------------------------------------------------------
*/
SET @map_menu_id = COALESCE((SELECT `id` FROM `ls_dev_auth` WHERE `uri` = 'MapConfig/config' AND `type` = 1 AND `del` = 0 ORDER BY `id` LIMIT 1), 0);

INSERT INTO `ls_dev_auth` (`type`, `system`, `pid`, `name`, `icon`, `uri`, `sort`, `disable`, `create_time`, `update_time`, `del`, `partner_id`)
SELECT 2, 0, @map_menu_id, '密钥列表', '', 'MapConfig/keyList', 50, 0, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 0 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `ls_dev_auth` WHERE `uri` = 'MapConfig/keyList' AND `type` = 2 AND `del` = 0);

INSERT INTO `ls_dev_auth` (`type`, `system`, `pid`, `name`, `icon`, `uri`, `sort`, `disable`, `create_time`, `update_time`, `del`, `partner_id`)
SELECT 2, 0, @map_menu_id, '添加密钥', '', 'MapConfig/addKey', 50, 0, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 0 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `ls_dev_auth` WHERE `uri` = 'MapConfig/addKey' AND `type` = 2 AND `del` = 0);

INSERT INTO `ls_dev_auth` (`type`, `system`, `pid`, `name`, `icon`, `uri`, `sort`, `disable`, `create_time`, `update_time`, `del`, `partner_id`)
SELECT 2, 0, @map_menu_id, '编辑密钥', '', 'MapConfig/editKey', 50, 0, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 0 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `ls_dev_auth` WHERE `uri` = 'MapConfig/editKey' AND `type` = 2 AND `del` = 0);

INSERT INTO `ls_dev_auth` (`type`, `system`, `pid`, `name`, `icon`, `uri`, `sort`, `disable`, `create_time`, `update_time`, `del`, `partner_id`)
SELECT 2, 0, @map_menu_id, '删除密钥', '', 'MapConfig/delKey', 50, 0, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 0 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `ls_dev_auth` WHERE `uri` = 'MapConfig/delKey' AND `type` = 2 AND `del` = 0);

INSERT INTO `ls_dev_auth` (`type`, `system`, `pid`, `name`, `icon`, `uri`, `sort`, `disable`, `create_time`, `update_time`, `del`, `partner_id`)
SELECT 2, 0, @map_menu_id, '密钥详情', '', 'MapConfig/detailKey', 50, 0, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 0 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `ls_dev_auth` WHERE `uri` = 'MapConfig/detailKey' AND `type` = 2 AND `del` = 0);
