<?php
// +----------------------------------------------------------------------
// | likeshop开源商城系统
// +----------------------------------------------------------------------
// | 欢迎阅读学习系统程序代码，建议反馈是我们前进的动力
// | gitee下载：https://gitee.com/likeshop_gitee
// | github下载：https://github.com/likeshop-github
// | 访问官网：https://www.likeshop.cn
// | 访问社区：https://home.likeshop.cn
// | 访问手册：http://doc.likeshop.cn
// | 微信公众号：likeshop技术社区
// | likeshop系列产品在gitee、github等公开渠道开源版本可免费商用，未经许可不能去除前后端官方版权标识
// |  likeshop系列产品收费版本务必购买商业授权，购买去版权授权后，方可去除前后端官方版权标识
// | 禁止对系统程序代码以任何目的，任何形式的再发布
// | likeshop团队版权所有并拥有最终解释权
// +----------------------------------------------------------------------
// | author: likeshop.cn.team
// +----------------------------------------------------------------------
// +----------------------------------------------------------------------
// | ThinkPHP [ WE CAN DO IT JUST THINK ]
// +----------------------------------------------------------------------
// | Copyright (c) 2006-2016 http://thinkphp.cn All rights reserved.
// +----------------------------------------------------------------------
// | Licensed ( http://www.apache.org/licenses/LICENSE-2.0 )
// +----------------------------------------------------------------------
// | Author: yunwuxin <448901948@qq.com>
// +----------------------------------------------------------------------

use app\common\command\WechatMiniExpressSendSync;

return [
    'app\common\command\Crontab',
    'app\common\command\OrderClose',
    'app\common\command\UserDistribution',//更新会员分销信息
    'app\common\command\DistributionOrder',//结算分销订单进行分佣
    'app\common\command\Update',//更新后执行
    'app\common\command\TeamEnd',//处理已过成团时间的拼团
    'app\common\command\OrderFinish',//自动确认收货(待收货订单)
    'app\common\command\BargainEnd',
    'app\common\command\Password',
    'app\common\command\WechatMerchantTransfer',//商家转账到零钱查询
    'app\common\command\MnpBuild',//小程序编译上传
    'app\common\command\MapKeyReset',//重置地图异常key
    
    // 微信小程序发货同步
    WechatMiniExpressSendSync::class,
];
