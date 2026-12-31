# b2c 功能移植说明（天地图 / 快递轨迹 / 发票管理 / 小程序云编译上传 / 云逛街 / 签到有礼）

本项目（likeshop 3.5.1）已从 php-b2c 3.7.4 移植以下 6 项功能；新装环境使用
`server/public/install/db/like.sql`，存量环境按下方升级脚本执行。

> 未纳入本次移植：账号注销、汇付支付、虚拟支付、浏览足迹、组合支付、安全基线等其他演进差异。

## 一、已移植功能

| # | 功能 | 后台入口 | 用户端入口 |
|---|---|---|---|
| 1 | 天地图（多 key 池 + 异常自动切换） | 设置 → 地图设置（腾讯/天地图密钥维护） | 自提点选点、PC 下单页按地图类型定位 |
| 2 | 快递轨迹（快递100 / 阿里云 / 快递鸟三渠道 + 缓存 + 降级） | 应用 → 配送管理（快递渠道配置） | 订单详情查看物流轨迹 |
| 3 | 发票管理 + 邮件配置 | 订单 → 订单发票；商城设置 → 邮件配置 | 订单详情「申请发票」、我的 → 我的发票、PC 订单详情 |
| 4 | 小程序一键上传（云编译） | 渠道 → 微信小程序 → 一键上传 | —（后台操作） |
| 5 | 云逛街（短视频/图文） | 营销 → 云逛街（发布内容 / 云逛街内容） | 后台「首页导航」添加“云逛街”后进入 `/pages/cloud_shop/cloud_shop` |
| 6 | 签到有礼 + 优惠券“连签 N 天”领取条件 | 营销 → 签到有礼 → 签到设置；营销 → 优惠券 | 领券中心按签到条件限制领取 |

## 二、部署步骤

1. **备份数据库**（必做）。
2. 按下面顺序执行升级脚本（脚本均已做存在性判断，可重复执行；全新安装由 `like.sql` 直接写入，无需执行）：

   ```bash
   mysql -u用户名 -p 数据库名 < server/public/install/db/upgrade_3.5.1_sign_gift.sql
   mysql -u用户名 -p 数据库名 < server/upgrade/tabbar_navigation_link.sql
   mysql -u用户名 -p 数据库名 < server/upgrade/b2c_invoice_cloudmall_sign.sql
   mysql -u用户名 -p 数据库名 < server/upgrade/b2c_map_mnp_build.sql
   mysql -u用户名 -p 数据库名 < server/upgrade/auth_map.sql
   mysql -u用户名 -p 数据库名 < server/upgrade/auth_cloudmall.sql
   mysql -u用户名 -p 数据库名 < server/upgrade/auth_mnp.sql
   ```

   - `install/db/upgrade_3.5.1_sign_gift.sql`：签到有礼 / 券签到条件 / 收藏来源 / 底部导航的存量结构与菜单（按父子关系与 uri 判重，不再使用固定 id）、装修入口（150/151）、签到默认配置。
   - `upgrade/tabbar_navigation_link.sql`：底部导航表补 `link`/`sort` 列（列存在时跳过）、回填既有导航路径与排序，并插入「云逛街」导航项。
   - `upgrade/b2c_invoice_cloudmall_sign.sql`：发票 / 邮件配置 / 云逛街菜单、预置 3 张签到券并补齐空的 `sign_gift.coupon_ids`；签到活动默认关闭（`status=0`）；含导航 `link`/`sort` 列的幂等兜底判断与默认路径回填。
   - `upgrade/b2c_map_mnp_build.sql`：建 `ls_map_key`、`ls_upload_mnp_log` 两张表；写入 `map.map_type` 默认配置；注册「一键上传」菜单与地图密钥管理权限；登记 `map_key_reset`、`mnpBuild` 定时任务。
   - `upgrade/auth_map.sql`：补齐地图密钥列表/添加/编辑/删除/详情权限节点。
   - `upgrade/auth_cloudmall.sql`：补齐云逛街内容编辑/保存/审核权限节点。
   - `upgrade/auth_mnp.sql`：补齐小程序一键上传相关动作权限节点。

3. 后台右上角 **清除缓存**（配置项有缓存）。
4. 渠道 → 微信小程序 → **小程序设置**：确认 AppID；进入 **一键上传** 上传微信小程序代码私钥（见第四节遗留前提）。
5. 设置 → **地图设置**：选择地图类型（1-腾讯地图；2-天地图），维护对应平台密钥；天地图多 key 异常后由 `map_key_reset` 任务每日重置。
6. 应用 → **配送管理**：配置快递100 / 阿里云 / 快递鸟渠道参数；轨迹查询按已配置渠道依次降级。
7. 商城设置 → **邮件配置**：填 SMTP，先“测试发送”成功再开票。
8. 营销 → **签到有礼 → 签到设置**：确认 3/7/15 天档位与奖励券（默认已填 3 张券）。
9. 营销 → **云逛街 → 发布内容**：上传视频/图文、关联商品；发布后需审核通过（默认审核通过）。
10. 装修 → 移动端商城 → **首页导航/个人中心**：勾选“云逛街”“签到有礼”才会出现在前台。
11. 前端重新编译：`uniapp` 用 HBuilderX 发行，`pc` 用 `npm run build`。

## 三、改动清单

### 1. 天地图

- 新增：
  - `server/application/common/enum/MapKeyEnum.php`（地图类型 / 平台 / 状态枚举）
  - `server/application/common/model/MapKey.php`（密钥模型，软删除）
  - `server/application/common/server/TiandituMapKeyServer.php`（天地图 key 池取用 / 异常标记）
  - `server/application/common/command/MapKeyReset.php`（定时重置异常 key，命令名 `map_key_reset`）
- 修改：
  - `server/application/admin/controller/MapConfig.php`、`admin/logic/MapConfigLogic.php`、`admin/view/map_config/config.html`（地图类型与密钥维护）
  - `server/application/admin/controller/SelffetchShop.php`、`api/logic/SelffetchShopLogic.php`（自提点按地图类型取 key）
  - `server/application/admin/view/selffetch_shop/add.html`、`edit.html`（选点表单）
  - `server/public/static/plug/layui-admin/dist/layuiadmin/modules/customTdtMap.js`（天地图选点 layui 模块）
  - `pc/utils/coordinate.js`（WGS84↔GCJ02 坐标转换）、`pc/pages/confirm_order.vue`（天地图 / 原生兜底 / 腾讯 SDK 三分支定位）

### 2. 快递轨迹

- 新增：
  - `server/extend/expressage/Aliyun.php`（阿里云渠道）
  - `server/application/common/server/ExpressTraceServer.php`（统一轨迹服务：三渠道 + 30 分钟缓存 + 失败降级）
- 修改：
  - `server/application/api/logic/OrderLogic.php`（`orderTraces` 切到统一服务）
  - `server/application/admin/logic/OrderLogic.php`（`shippingInfo` 切到统一服务，旧直连方法删除）
  - `server/application/admin/controller/Express.php`、`admin/logic/ExpressLogic.php`、`admin/view/freight/config.html`、`admin/view/freight/index.html`（阿里云渠道配置读写与表单）
- 保留：`extend/expressage/Expressage.php` 原有本地排序增强，未用参考版覆盖。

### 3. 发票管理（含邮件配置）

- 服务端：`OrderInvoice/Invoice/MailSetting` 控制器、对应 logic/validate/view、`OrderInvoice` 模型、`MailServer`、`PHPMailer` 库。
- 前端：uniapp 发票页、PC `pages/user/invoice` 三个页面。
- SQL：`b2c_invoice_cloudmall_sign.sql` 中发票表、邮件配置与菜单权限。

### 4. 小程序一键上传（云编译）

- 新增：
  - `server/application/common/server/MnpBuildService.php`（异步任务：建任务、拉起进程、日志/二维码/锁）
  - `server/application/common/command/MnpBuild.php`（命令名 `mnpBuild`，参数 `任务ID` 或 `checkStalled`）
  - `server/extend/miniprogram-ci/upload.js`（Node 上传/预览脚本，依赖 `miniprogram-ci`、`sharp`、`terser`）、`.gitignore`（忽略 `node_modules/`、`package-lock.json`）
- 修改：
  - `server/application/admin/controller/Mnp.php`（密钥上传/校验/删除、IP 检测、任务创建/详情/增量日志/二维码等 action）
  - `server/application/admin/logic/MnpLogic.php`（旧同步上传日志逻辑保留并接新表）
  - `server/application/admin/view/mnp/upload_mnp.html`（一键上传页面）、`set_mnp.html`（私钥文本域）
- 命令注册：`server/application/command.php` 已注册 `MnpBuild`、`MapKeyReset`。

### 5. 云逛街

- 新增：`uniapp/components/cloud-share-poster/cloud-share-poster.vue`（分享海报）。
- 修改：`uniapp/pages/cloud_shop/cloud_shop.vue`、`pages.json`（页面路由与样式）、收藏来源字段。
- 后端：`Video` 控制器 / logic、`MallVideo`/`MallVideoLike` 模型。

### 6. 签到有礼 + 优惠券签到条件

- 后端：`SignGift` 控制器 / logic；`Coupon` 模型 / 校验 / 逻辑；`user_sign_gift_log` 表。
- 优惠券新增 `receive_type`（1-无门槛；2-连续签到满 N 天）、`receive_sign_days` 字段；领券接口返回签到状态并校验连续天数。
- 本地增强保留：限量券领完止发、未登录返回默认结构、`userId` 判空。

## 四、遗留运行前提（云编译）

代码侧接口、后台页面、命令与脚本已就位，但**真正跑通一键上传**还需在服务器/构建环境补齐：

1. **Node 环境**：`extend/miniprogram-ci/` 下执行 `npm install miniprogram-ci sharp terser`（`node_modules` 不提交）。
2. **小程序源码产物**：脚本默认取 `uniapp/dist/build/mp-weixin`，兜底 `public/mp-weixin`；当前 uniapp 是 HBuilderX 工程，未做 CLI 工程化改造，需先产出微信小程序构建产物。
3. **微信公众平台**：配置小程序 AppID；在公众平台上传代码私钥（后台一键上传页上传，存于 `server/extend/miniprogram-ci/private.key`，权限 0600，不放 runtime 以免被清理）；并把服务器出口 IP 加入小程序 IP 白名单。
4. **任务守护**：`mnpBuild checkStalled` 用于兜底卡死任务，参考库未登记到计划任务；如需自动回收超时任务，可在后台「计划任务」手动添加命令 `mnpBuild`、参数 `checkStalled`。

## 五、注意事项与未验证项

1. **PHP 语法校验**：全部改动 PHP 文件已在 `likeshop-free-php`（PHP 7.2.4）容器内通过 `php -l`；新命令 `map_key_reset`、`mnpBuild` 已被框架正常注册加载。前端 uniapp / PC 本轮改动尚未重新构建，仍需在对应平台冒烟。
2. **前端未编译**：uniapp / PC 均未执行构建；页面路由、组件引用已静态核对，需在 HBuilderX / `npm run build` 后验证。
3. **原生 tabBar 已隐藏**，底部导航由自定义 tabbar 按后台“首页导航”动态渲染；后台未配置时使用兜底四项。
4. 云逛街页不是原生 tab 页，后台导航里设为普通菜单即可，不要设成 tab 项。
5. 发票邮件依赖 SMTP；`smtp_open=0` 时只开票不发邮件，后台可“补发邮件”。
6. 签到发券依赖 `ls_config` 的 `sign_gift.coupon_ids`；改档位请在签到设置里选券，不要手改数据库。
7. 非超级管理员角色需要在「权限管理」里勾选新增菜单，否则看不到入口。
8. 脚本预置的 3 张签到券是“活动赠送”类型，不显示在领券中心；需要出现在领券中心可另建“直接领取”券。
9. 天地图 / 快递渠道 / 微信私钥等均不在代码与 SQL 中硬编码，一律在后台对应页面填写。
