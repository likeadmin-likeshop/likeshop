<?php
// +----------------------------------------------------------------------
// | likeshop开源商城系统 - 签到中心设置
// +----------------------------------------------------------------------
namespace app\admin\logic;

use app\common\server\ConfigServer;
use think\Db;
use think\Exception;

class SignGiftLogic
{
    /**
     * 默认连续签到档位（天），仅用于兼容旧配置
     */
    const TIERS = [3, 7, 15];

    /**
     * 备注文案最大长度
     */
    const REMARK_LENGTH = 20;

    /**
     * 档位数量上限
     */
    const TIER_MAX = 10;

    /**
     * 获取签到中心设置
     * @return array
     */
    public static function getConfig()
    {
        $status    = (int)ConfigServer::get('sign_gift', 'status', 0);
        $validDays = (int)ConfigServer::get('sign_gift', 'valid_days', 7);

        return [
            'status'     => $status === 1 ? 1 : 0,
            'valid_days' => $validDays > 0 ? $validDays : 7,
            'tiers'      => self::tierList(),
        ];
    }

    /**
     * 连续签到档位列表（day / coupon_id / remark）
     * @return array
     */
    public static function tierList()
    {
        $tiers  = ConfigServer::get('sign_gift', 'tiers', []);
        $result = [];

        if (is_array($tiers) && !empty($tiers)) {
            foreach ($tiers as $tier) {
                if (empty($tier['day'])) {
                    continue;
                }
                $result[] = [
                    'day'       => (int)$tier['day'],
                    'coupon_id' => (int)($tier['coupon_id'] ?? 0),
                    'remark'    => (string)($tier['remark'] ?? ''),
                ];
            }
        }

        // 兼容旧配置：coupon_ids / remarks 按固定 3/7/15 天顺序保存
        if (empty($result)) {
            $couponIds = array_values((array)ConfigServer::get('sign_gift', 'coupon_ids', []));
            $remarks   = array_values((array)ConfigServer::get('sign_gift', 'remarks', []));
            foreach (self::TIERS as $index => $day) {
                $result[] = [
                    'day'       => $day,
                    'coupon_id' => (int)($couponIds[$index] ?? 0),
                    'remark'    => (string)($remarks[$index] ?? ''),
                ];
            }
        }

        usort($result, function ($a, $b) {
            return $a['day'] <=> $b['day'];
        });

        return $result;
    }

    /**
     * 可选的优惠券列表
     * @return array
     */
    public static function couponOptions()
    {
        $lists = Db::name('coupon')
            ->where(['status' => 1, 'del' => 0])
            ->field('id,name,money,condition_type,condition_money,get_type,receive_type,receive_sign_days,use_time_type,use_time,status')
            ->order('id', 'desc')
            ->select();

        foreach ($lists as &$item) {
            $item['id']             = (int)$item['id'];
            $item['status']         = (int)$item['status'];
            $item['condition_tips'] = self::conditionTips($item);
            $item['type_tips']      = self::typeTips($item);
            $item['status_tips']    = self::statusTips($item);
        }
        return $lists;
    }

    /**
     * 优惠券面额说明
     * @param array $coupon
     * @return string
     */
    public static function conditionTips($coupon)
    {
        $money = floatval($coupon['money'] ?? 0);
        if ((int)($coupon['condition_type'] ?? 1) === 2) {
            return '满' . floatval($coupon['condition_money'] ?? 0) . '减' . $money . '元';
        }
        return '无门槛减' . $money . '元';
    }

    /**
     * 优惠券领取方式说明
     * @param array $coupon
     * @return string
     */
    public static function typeTips($coupon)
    {
        switch ((int)($coupon['get_type'] ?? 1)) {
            case 1:
                return (int)($coupon['receive_type'] ?? 1) === 2
                    ? '领取制·连续签到' . (int)($coupon['receive_sign_days'] ?? 0) . '天'
                    : '领取制';
            case 2:
                return '指定发放';
            default:
                return '活动赠送';
        }
    }

    /**
     * 优惠券状态说明
     * @param array $coupon
     * @return string
     */
    public static function statusTips($coupon)
    {
        return (int)($coupon['status'] ?? 0) === 1 ? '进行中' : '已停用';
    }

    /**
     * 保存签到中心设置
     * @param array $post
     * @return bool
     * @throws Exception
     */
    public static function save($post)
    {
        $status = (int)($post['status'] ?? 0) === 1 ? 1 : 0;

        $validDays = intval($post['valid_days'] ?? 0);
        if ($validDays < 1 || $validDays > 365) {
            throw new Exception('优惠券有效期需为 1-365 天');
        }

        $days      = array_values((array)($post['days'] ?? []));
        $couponIds = array_values((array)($post['coupon_ids'] ?? []));
        $remarks   = array_values((array)($post['remarks'] ?? []));

        if (empty($days)) {
            throw new Exception('请至少添加一个签到档位');
        }
        if (count($days) > self::TIER_MAX) {
            throw new Exception('签到档位最多 ' . self::TIER_MAX . ' 个');
        }

        $tiers      = [];
        $usedDays   = [];
        $syncCoupon = [];

        foreach ($days as $index => $dayValue) {
            $day = intval($dayValue);
            if ($day < 1 || $day > 365) {
                throw new Exception('连续签到天数需为 1-365 天');
            }
            if (isset($usedDays[$day])) {
                throw new Exception('连续签到' . $day . '天重复，请勿重复添加档位');
            }
            $usedDays[$day] = true;

            $couponId = intval($couponIds[$index] ?? 0);
            if ($couponId) {
                $coupon = Db::name('coupon')
                    ->where(['id' => $couponId, 'del' => 0])
                    ->field('id,status')
                    ->find();
                if (empty($coupon)) {
                    throw new Exception('连续签到' . $day . '天选择的优惠券不存在');
                }
                if ((int)$coupon['status'] !== 1) {
                    throw new Exception('连续签到' . $day . '天选择的优惠券已停用');
                }
                $syncCoupon[] = $couponId;
            }

            $remark = trim((string)($remarks[$index] ?? ''));
            if (mb_strlen($remark, 'utf-8') > self::REMARK_LENGTH) {
                throw new Exception('连续签到' . $day . '天的赠品文案不能超过' . self::REMARK_LENGTH . '个字');
            }

            $tiers[] = [
                'day'       => $day,
                'coupon_id' => $couponId,
                'remark'    => $remark,
            ];
        }

        usort($tiers, function ($a, $b) {
            return $a['day'] <=> $b['day'];
        });

        ConfigServer::set('sign_gift', 'status', $status);
        ConfigServer::set('sign_gift', 'valid_days', $validDays);
        ConfigServer::set('sign_gift', 'tiers', $tiers);

        // 兼容旧字段，按档位顺序同步一份
        $couponIdsLegacy = [];
        $remarksLegacy   = [];
        foreach ($tiers as $tier) {
            $couponIdsLegacy[] = $tier['coupon_id'];
            $remarksLegacy[]   = $tier['remark'];
        }
        ConfigServer::set('sign_gift', 'coupon_ids', $couponIdsLegacy);
        ConfigServer::set('sign_gift', 'remarks', $remarksLegacy);

        // 券的到期时间由券模板的“领取后N天”决定，这里同步为设置的有效期
        $now = time();
        foreach (array_unique($syncCoupon) as $couponId) {
            Db::name('coupon')
                ->where(['id' => intval($couponId), 'del' => 0])
                ->update([
                    'use_time_type' => 2,
                    'use_time'      => $validDays,
                    'update_time'   => $now,
                ]);
        }

        return true;
    }
}
