<?php
// +----------------------------------------------------------------------
// | likeshop开源商城系统 - 连续签到领券
// +----------------------------------------------------------------------
namespace app\api\controller;

use app\api\logic\SignGiftLogic;

class SignGift extends ApiBase
{
    // 签到主页允许未登录浏览奖励与规则，签到动作仍需登录
    public $like_not_need_login = ['info'];

    /**
     * 签到主页信息
     */
    public function info()
    {
        $this->_success('获取成功', SignGiftLogic::info($this->user_id));
    }

    /**
     * 每日签到，达到指定连续天数立即发券
     */
    public function sign()
    {
        try {
            $result = SignGiftLogic::sign($this->user_id);
        } catch (\Exception $e) {
            $this->_error($e->getMessage());
        }
        $tips = $result['coupon'] ? '签到成功，优惠券已放入您的卡包' : '签到成功，连续天数已累计';
        $this->_success($tips, $result);
    }
}
