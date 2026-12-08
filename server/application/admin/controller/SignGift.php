<?php
// +----------------------------------------------------------------------
// | likeshop开源商城系统 - 签到有礼（签到设置）
// +----------------------------------------------------------------------
namespace app\admin\controller;

use app\admin\logic\SignGiftLogic;

/**
 * 签到有礼 - 签到设置
 * Class SignGift
 * @package app\admin\controller
 */
class SignGift extends AdminBase
{
    /**
     * 签到奖励设置
     * @return mixed
     */
    public function index()
    {
        $config  = SignGiftLogic::getConfig();
        $coupons = SignGiftLogic::couponOptions();

        $this->assign('config', $config);
        $this->assign('coupons', $coupons);
        $this->assign('tiers_json', json_encode($config['tiers'], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP));
        $this->assign('coupons_json', json_encode($coupons, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP));
        return $this->fetch();
    }

    /**
     * 保存签到奖励设置
     */
    public function save()
    {
        if (!$this->request->isAjax()) {
            $this->_error('请求方式错误');
        }

        try {
            SignGiftLogic::save($this->request->post());
        } catch (\Exception $e) {
            $this->_error($e->getMessage());
        }

        $this->_success('保存成功');
    }
}
