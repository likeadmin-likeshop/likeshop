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

namespace app\common\enum;

/**
 * 地图密钥枚举
 * Class MapKeyEnum
 * @package app\common\enum
 */
class MapKeyEnum
{
    // 状态
    const STATUS_WAIT = 0;      // 未使用
    const STATUS_USE = 1;       // 使用中
    const STATUS_ABNORMAL = 2;  // 异常

    // 类型
    const TYPE_TENCENT = 1;     // 腾讯地图
    const TYPE_TIANDITU = 2;    // 天地图

    // 平台（天地图密钥按平台区分）
    const PLATFORM_SERVER = 1;  // 服务器端
    const PLATFORM_BROWSER = 2; // 浏览器端
    const PLATFORM_ANDROID = 3; // 安卓端

    /**
     * @notes 类型描述
     * @param bool $value
     * @return string|string[]
     * @author likeshop.cn.team
     */
    public static function getTypeDesc($value = true)
    {
        $data = [
            self::TYPE_TENCENT => '腾讯地图',
            self::TYPE_TIANDITU => '天地图',
        ];
        if ($value === true) {
            return $data;
        }
        return $data[$value] ?? '';
    }

    /**
     * @notes 平台描述
     * @param bool $value
     * @return string|string[]
     * @author likeshop.cn.team
     */
    public static function getPlatformDesc($value = true)
    {
        $data = [
            self::PLATFORM_SERVER => '服务器端',
            self::PLATFORM_BROWSER => '浏览器端',
            self::PLATFORM_ANDROID => '安卓端',
        ];
        if ($value === true) {
            return $data;
        }
        return $data[$value] ?? '';
    }
}
