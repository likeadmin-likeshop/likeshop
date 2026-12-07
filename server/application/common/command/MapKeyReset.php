<?php
// +----------------------------------------------------------------------
// | likeshop100%开源免费商用商城系统
// +----------------------------------------------------------------------
// | 欢迎阅读学习系统程序代码，建议反馈是我们前进的动力
// | 开源版本可自由商用，可去除界面版权logo
// | 商业版本务必购买商业授权，以免引起法律纠纷
// | 禁止对系统程序代码以任何目的，任何形式的再发布
// | gitee下载：https://gitee.com/likeshop_gitee
// | github下载：https://github.com/likeshop-github
// | 访问官网：https://www.likeshop.cn
// | 访问社区：https://home.likeshop.cn
// | 访问手册：http://doc.likeshop.cn
// | 微信公众号：likeshop技术社区
// | likeshop团队 版权所有 拥有最终解释权
// +----------------------------------------------------------------------
// | author: likeshopTeam
// +----------------------------------------------------------------------

namespace app\common\command;

use app\common\enum\MapKeyEnum;
use app\common\model\MapKey;
use app\common\server\TiandituMapKeyServer;
use think\console\Command;
use think\console\Input;
use think\console\Output;
use think\Db;
use think\facade\Log;

/**
 * 重置地图异常key
 * Class MapKeyReset
 * @package app\common\command
 */
class MapKeyReset extends Command
{
    protected function configure()
    {
        $this->setName('map_key_reset')
            ->setDescription('重置地图异常key');
    }

    protected function execute(Input $input, Output $output)
    {
        Db::startTrans();
        try {
            MapKey::where(['status' => MapKeyEnum::STATUS_ABNORMAL])->update([
                'status'        => MapKeyEnum::STATUS_WAIT,
                'error_info'    => '',
                'update_time'   => time(),
            ]);

            Db::commit();
        } catch (\Exception $e) {
            Db::rollback();
            Log::write('重置地图异常key失败,失败原因:' . $e->getMessage());
            return;
        }

        TiandituMapKeyServer::clearCache();
    }
}
