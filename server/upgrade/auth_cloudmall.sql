/*
=============================================================
后台权限补齐：云逛街内容编辑/审核（云逛街功能）
适用：likeshop B2C 单商户版（ThinkPHP 5.1，表前缀 ls_）
执行：数据库内直接运行；可重复执行（均做了存在性判断）。执行后请清理后台缓存，
否则角色权限缓存最长 1 小时内仍按旧数据判断。
说明：Auth 只拦截「已登记但当前角色未授权」的 URI，
未登记的 action 会对所有后台角色放行，因此需要补齐权限节点。
来源：2026-12-18 自 b2c_admin_auth_boundary.sql 按功能拆分，本文件仅含云逛街部分，
随云逛街版升级执行。
=============================================================
*/
SET NAMES utf8mb4;

/*
-------------------------------------------------------------
云逛街内容 → 编辑 / 审核
-------------------------------------------------------------
*/
SET @video_menu_id = COALESCE((SELECT `id` FROM `ls_dev_auth` WHERE `uri` = 'video/lists' AND `type` = 1 AND `del` = 0 ORDER BY `id` LIMIT 1), 0);

INSERT INTO `ls_dev_auth` (`type`, `system`, `pid`, `name`, `icon`, `uri`, `sort`, `disable`, `create_time`, `update_time`, `del`, `partner_id`)
SELECT 2, 0, @video_menu_id, '编辑内容', '', 'video/add', 50, 0, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 0 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `ls_dev_auth` WHERE `uri` = 'video/add' AND `type` = 2 AND `del` = 0);

INSERT INTO `ls_dev_auth` (`type`, `system`, `pid`, `name`, `icon`, `uri`, `sort`, `disable`, `create_time`, `update_time`, `del`, `partner_id`)
SELECT 2, 0, @video_menu_id, '保存编辑', '', 'video/edit', 50, 0, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 0 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `ls_dev_auth` WHERE `uri` = 'video/edit' AND `type` = 2 AND `del` = 0);

INSERT INTO `ls_dev_auth` (`type`, `system`, `pid`, `name`, `icon`, `uri`, `sort`, `disable`, `create_time`, `update_time`, `del`, `partner_id`)
SELECT 2, 0, @video_menu_id, '审核内容', '', 'video/audit', 50, 0, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 0 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `ls_dev_auth` WHERE `uri` = 'video/audit' AND `type` = 2 AND `del` = 0);
