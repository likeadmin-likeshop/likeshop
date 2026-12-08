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
namespace app\api\validate;
use think\Db;
use think\Validate;

class GetCoupon extends Validate{
    protected $rule = [
        'id'            => 'require|checkCoupon',
    ];
    protected $message = [
        'id.require'    => '请选择优惠券',
    ];
    public function checkCoupon($value,$rule,$data){

        $coupon = Db::name('coupon')->where(['id'=>$value,'status'=>1,'del'=>0,'get_type'=>1])->find();
        if(!$coupon){
            return '优惠券已下架';
        }
        $now = time();
        if($coupon['send_time_start'] > $now || $coupon['send_time_end'] < $now){
            return '未到领取时间';
        }

        //签到领取条件：需连续签到满指定天数，且每人限领1张
        if(!empty($coupon['receive_type']) && $coupon['receive_type'] == 2){
            $require_days = intval($coupon['receive_sign_days']);
            $sign_days = \app\api\logic\SignGiftLogic::continuousDays($data['user_id']);
            if($sign_days < $require_days){
                return '连续签到满'.$require_days.'天才能领取，您当前连续签到'.$sign_days.'天';
            }
            $has_get = Db::name('coupon_list')->where(['user_id'=>$data['user_id'],'coupon_id'=>$value,'del'=>0])->count();
            if($has_get){
                return '您已领取过该优惠券';
            }
        }

        //限量发放，验证是否达到数量
        if($coupon['send_total_type'] == 2){
            $total_coupon = Db::name('coupon_list')->where(['coupon_id'=>$value,'del'=>0])->count();
            if($total_coupon >= $coupon['send_total']){
                return '优惠券已领完';
            }
        }
        //限制每人领取次数
        if($coupon['get_num_type'] == 2){

            $total_coupon = Db::name('coupon_list')->where(['user_id'=>$data['user_id'],'coupon_id'=>$value,'del'=>0])->count();
            if($total_coupon >= $coupon['get_num']) {
                return '您已达到领取次数了';
            }

        }
        if($coupon['get_num_type'] == 3){
            $today = date("Y-m-d");
            $tomorrow = date("Y-m-d",strtotime("+1 day"));
            $total_coupon = Db::name('coupon_list')->where(['user_id'=>$data['user_id'],'coupon_id'=>$value,'del'=>0])
                ->whereTime('create_time', 'between',[$today,$tomorrow])
                ->count();

            if($total_coupon >= $coupon['get_num']) {
                return '您已达到领取次数了';
            }
        }

        return true;

    }
}