<?php
// +----------------------------------------------------------------------
// | likeshop开源商城系统 - 连续签到领券逻辑
// +----------------------------------------------------------------------
namespace app\api\logic;

use app\common\server\ConfigServer;
use think\Db;

class SignGiftLogic
{
    /**
     * 默认连续签到档位（天），仅用于兼容旧配置
     */
    const TIERS = [3, 7, 15];

    /**
     * 活动是否开启
     * @return bool
     */
    public static function isOpen()
    {
        // 默认关闭，避免未配置奖励时活动自动生效；后台开启后才参与签到
        return (int)ConfigServer::get('sign_gift', 'status', 0) === 1;
    }

    /**
     * 读取后台「签到中心设置」中的奖励配置
     * @return array day => ['coupon_id','remark','valid_days']
     */
    private static function tierConfig()
    {
        $validDays = (int)ConfigServer::get('sign_gift', 'valid_days', 7);
        $validDays = $validDays > 0 ? $validDays : 7;

        $tiers = ConfigServer::get('sign_gift', 'tiers', []);
        $map   = [];

        if (is_array($tiers) && !empty($tiers)) {
            foreach ($tiers as $tier) {
                $day = (int)($tier['day'] ?? 0);
                if ($day < 1) {
                    continue;
                }
                $map[$day] = [
                    'coupon_id'  => (int)($tier['coupon_id'] ?? 0),
                    'remark'     => trim((string)($tier['remark'] ?? '')),
                    'valid_days' => $validDays,
                ];
            }
            ksort($map);
            return $map;
        }

        // 兼容旧配置：coupon_ids / remarks 按固定 3/7/15 天顺序保存
        $couponIds = array_values((array)ConfigServer::get('sign_gift', 'coupon_ids', []));
        $remarks   = array_values((array)ConfigServer::get('sign_gift', 'remarks', []));
        foreach (self::TIERS as $index => $day) {
            $map[$day] = [
                'coupon_id'  => (int)($couponIds[$index] ?? 0),
                'remark'     => trim((string)($remarks[$index] ?? '')),
                'valid_days' => $validDays,
            ];
        }
        return $map;
    }

    /**
     * 获取指定档位可用的优惠券，未配置或不可用时返回空数组
     * @param int $day
     * @return array
     */
    private static function tierCoupon($day)
    {
        $tiers = self::tierConfig();
        if (empty($tiers[$day])) {
            return [];
        }

        $couponId = (int)$tiers[$day]['coupon_id'];
        if ($couponId) {
            $coupon = Db::name('coupon')->where([
                'id'     => $couponId,
                'status' => 1,
                'del'    => 0,
            ])->find();
        } else {
            // 留空自动匹配：只认「领取条件为连续签到 N 天」的券，匹配不到就不发奖
            $coupon = Db::name('coupon')
                ->where(['status' => 1, 'del' => 0, 'get_type' => 1, 'receive_type' => 2, 'receive_sign_days' => $day])
                ->order('id desc')
                ->find();
        }

        if (empty($coupon)) {
            return [];
        }

        // 限量发放的券领完即不再作为签到奖励，避免超发
        if ((int)$coupon['send_total_type'] === 2) {
            $sent = Db::name('coupon_list')
                ->where(['coupon_id' => (int)$coupon['id'], 'del' => 0])
                ->count();
            if ((int)$coupon['send_total'] > 0 && $sent >= (int)$coupon['send_total']) {
                return [];
            }
        }

        $coupon['remark']     = $tiers[$day]['remark'];
        $coupon['valid_days'] = $tiers[$day]['valid_days'];
        return $coupon;
    }

    /**
     * 优惠券门槛文案
     * @param array $coupon
     * @return string
     */
    private static function conditionText($coupon)
    {
        if ((int)$coupon['condition_type'] === 2) {
            return '满' . floatval($coupon['condition_money']) . '减' . floatval($coupon['money']) . '元';
        }
        return '无门槛减' . floatval($coupon['money']) . '元';
    }

    /**
     * 当前连续签到天数（今天或昨天有签到记录才算连续，断签返回0）
     */
    public static function continuousDays($userId)
    {
        if (!$userId) {
            return 0;
        }
        $today = (int)date('Ymd');
        $yesterday = (int)date('Ymd', strtotime('-1 day'));
        $lastLog = Db::name('user_sign_gift_log')
            ->where('user_id', $userId)
            ->order('sign_date desc,id desc')
            ->find();
        if (!$lastLog) {
            // 兼容原有积分签到：只要最近一次签到在今天或昨天，就沿用其连续天数
            $lastSign = Db::name('user_sign')
                ->where(['user_id' => $userId, 'del' => 0])
                ->order('id desc')
                ->find();
            if ($lastSign && (int)$lastSign['sign_time'] >= strtotime('today') - 86400) {
                return (int)$lastSign['days'];
            }
            return 0;
        }
        if (!in_array((int)$lastLog['sign_date'], [$today, $yesterday], true)) {
            return 0;
        }
        return (int)$lastLog['continuous_days'];
    }

    /**
     * 签到主页信息。最后签到日期不是今天或昨天时，连签已中断。
     */
    public static function info($userId)
    {
        $today = (int)date('Ymd');
        $yesterday = (int)date('Ymd', strtotime('-1 day'));

        if (empty($userId)) {
            return [
                'status'       => self::isOpen() ? 1 : 0,
                'today_signed' => 0,
                'today_coupon' => null,
                'today_gift'   => '',
                'sign_days'    => 0,
                'reward_list'  => self::rewardList(),
                'week_list'    => self::weekList(0),
            ];
        }

        $todayLog = Db::name('user_sign_gift_log')
            ->where(['user_id' => $userId, 'sign_date' => $today])
            ->find();
        $lastLog = Db::name('user_sign_gift_log')
            ->where(['user_id' => $userId])
            ->order('sign_date desc,id desc')
            ->find();

        $signDays = 0;
        if ($lastLog && in_array((int)$lastLog['sign_date'], [$today, $yesterday], true)) {
            $signDays = (int)$lastLog['continuous_days'];
        }

        $todayCoupon  = self::todayCoupon($todayLog);
        $todayTier    = $todayLog ? self::tierCoupon((int)$todayLog['continuous_days']) : [];
        $todayGift    = $todayLog && !empty($todayTier['remark']) ? $todayTier['remark'] : '';

        return [
            'status'       => self::isOpen() ? 1 : 0,
            'today_signed' => $todayLog ? 1 : 0,
            'today_coupon' => $todayCoupon,
            'today_gift'   => $todayGift,
            'sign_days'    => $signDays,
            'reward_list'  => self::rewardList(),
            'week_list'    => self::weekList($userId),
        ];
    }

    /**
     * 每日签到。唯一索引保证同一用户每天只能成功一次，发券与签到记录同事务提交。
     */
    public static function sign($userId)
    {
        if (!self::isOpen()) {
            throw new \Exception('签到活动暂未开放');
        }

        $today = (int)date('Ymd');
        $yesterday = (int)date('Ymd', strtotime('-1 day'));
        $now = time();
        $tierDays = array_keys(self::tierConfig());

        Db::startTrans();
        try {
            $exists = Db::name('user_sign_gift_log')
                ->where(['user_id' => $userId, 'sign_date' => $today])
                ->find();
            if ($exists) {
                throw new \Exception('今天已经签到过啦，明天再来吧');
            }

            $lastLog = Db::name('user_sign_gift_log')
                ->where(['user_id' => $userId])
                ->order('sign_date desc,id desc')
                ->find();
            $signDays = $lastLog && (int)$lastLog['sign_date'] === $yesterday
                ? (int)$lastLog['continuous_days'] + 1
                : 1;

            // 档位奖励未配置/券已下架/已领完时只跳过奖励，不阻断用户签到
            $coupon = in_array($signDays, $tierDays, true) ? self::tierCoupon($signDays) : [];

            // 先写带唯一约束的签到记录，再发券，避免并发重复请求产生无主优惠券。
            $logId = Db::name('user_sign_gift_log')->insertGetId([
                'user_id'         => $userId,
                'sign_date'       => $today,
                'continuous_days' => $signDays,
                'coupon_id'       => $coupon ? (int)$coupon['id'] : 0,
                'coupon_list_id'  => 0,
                'coupon_money'    => $coupon ? $coupon['money'] : 0,
                'gift_status'     => 0,
                'create_time'     => $now,
                'update_time'     => $now,
            ]);

            $couponListId = 0;
            if ($coupon) {
                $couponListId = Db::name('coupon_list')->insertGetId([
                    'user_id'     => $userId,
                    'coupon_id'   => $coupon['id'],
                    'coupon_code' => create_coupon_code(),
                    'status'      => 0,
                    'create_time' => $now,
                    'update_time' => $now,
                    'del'         => 0,
                ]);
                Db::name('user_sign_gift_log')->where('id', $logId)->update([
                    'coupon_list_id' => $couponListId,
                    'update_time'    => $now,
                ]);
            }

            Db::commit();
        } catch (\Exception $e) {
            Db::rollback();
            if (strpos($e->getMessage(), 'Duplicate') !== false || strpos($e->getMessage(), '1062') !== false) {
                throw new \Exception('今天已经签到过啦，明天再来吧');
            }
            throw $e;
        }

        return [
            'sign_days' => $signDays,
            'coupon'    => $coupon ? [
                'coupon_id'       => (int)$coupon['id'],
                'coupon_list_id'  => (int)$couponListId,
                'name'            => $coupon['name'],
                'money'           => $coupon['money'],
                'condition_money' => (int)$coupon['condition_type'] === 2 ? $coupon['condition_money'] : 0,
                'condition_text'  => self::conditionText($coupon),
                'valid_days'      => $coupon['valid_days'],
            ] : null,
            'gift'      => $coupon && !empty($coupon['remark']) ? $coupon['remark'] : '',
        ];
    }

    /**
     * 三档奖励展示数据
     * @return array
     */
    private static function rewardList()
    {
        $lists = [];
        foreach (array_keys(self::tierConfig()) as $day) {
            $coupon = self::tierCoupon($day);
            if (empty($coupon)) {
                continue;
            }
            $lists[] = [
                'day'             => $day,
                'coupon_id'       => (int)$coupon['id'],
                'name'            => $coupon['name'],
                'money'           => floatval($coupon['money']),
                'condition_money' => (int)$coupon['condition_type'] === 2 ? floatval($coupon['condition_money']) : 0,
                'condition_text'  => self::conditionText($coupon),
                'gift'            => $coupon['remark'],
            ];
        }
        return $lists;
    }

    /**
     * 今日已领取的优惠券
     * @param array|null $todayLog
     * @return array|null
     */
    private static function todayCoupon($todayLog)
    {
        if (!$todayLog || empty($todayLog['coupon_id'])) {
            return null;
        }
        $coupon = Db::name('coupon')
            ->where(['id' => (int)$todayLog['coupon_id'], 'del' => 0])
            ->find();
        return [
            'coupon_id'      => (int)$todayLog['coupon_id'],
            'coupon_list_id' => (int)$todayLog['coupon_list_id'],
            'money'          => $todayLog['coupon_money'],
            'condition_text' => $coupon ? self::conditionText($coupon) : '',
        ];
    }

    /**
     * 最近七天的签到状态
     * @param int $userId
     * @return array
     */
    private static function weekList($userId)
    {
        $dates = [];
        for ($i = 0; $i <= 6; $i++) {
            $dates[] = (int)date('Ymd', strtotime('-' . $i . ' day'));
        }
        $signedDates = [];
        if ($userId) {
            $signedDates = Db::name('user_sign_gift_log')
                ->where('user_id', $userId)
                ->whereIn('sign_date', $dates)
                ->column('sign_date');
        }
        $signedDates = array_map('intval', $signedDates);
        $weekText = ['周日', '周一', '周二', '周三', '周四', '周五', '周六'];
        $lists = [];
        for ($i = 6; $i >= 0; $i--) {
            $timestamp = strtotime('-' . $i . ' day');
            $date = (int)date('Ymd', $timestamp);
            $lists[] = [
                'date'     => date('m/d', $timestamp),
                'week'     => $weekText[(int)date('w', $timestamp)],
                'is_today' => $i === 0,
                'signed'   => in_array($date, $signedDates, true) ? 1 : 0,
            ];
        }
        return $lists;
    }
}
