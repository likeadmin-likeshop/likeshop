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

namespace app\common\server;

use app\common\enum\MapKeyEnum;
use app\common\model\MapKey;
use think\facade\Cache;

/**
 * 天地图密钥服务
 *
 * 天地图密钥按平台（服务器端/浏览器端/安卓端）区分，同一平台可配置多个密钥。
 * 调用方拿到密钥后如请求失败，可调用 checkResult 标记异常并自动切换到下一个可用密钥。
 * Class TiandituMapKeyServer
 * @package app\common\server
 */
class TiandituMapKeyServer
{
    /**
     * @notes 获取天地图key
     * @param int $platform
     * @param bool $isDelete 是否剔除当前key（异常时切换下一个）
     * @return string
     * @author likeshop.cn.team
     */
    public static function getTiandituMapKey(int $platform = MapKeyEnum::PLATFORM_SERVER, bool $isDelete = false): string
    {
        $cacheKey = self::getCacheKey($platform);
        $mapKey = self::getTiandituMapKeyLists($platform);
        if (empty($mapKey)) {
            return '';
        }

        if ($isDelete) {
            Cache::rm($cacheKey);
            $mapKey = is_array($mapKey) ? $mapKey : [$mapKey];
            array_shift($mapKey);
            if (empty($mapKey)) {
                return '';
            }
            Cache::set($cacheKey, array_values($mapKey));
            $mapKey = array_values($mapKey);
        }

        MapKey::where([
            'key'       => $mapKey[0],
            'type'      => MapKeyEnum::TYPE_TIANDITU,
            'platform'  => $platform,
        ])->update(['status' => MapKeyEnum::STATUS_USE, 'update_time' => time()]);

        return $mapKey[0];
    }

    /**
     * @notes 获取天地图key列表
     * @param int $platform
     * @return array
     * @author likeshop.cn.team
     */
    public static function getTiandituMapKeyLists(int $platform = MapKeyEnum::PLATFORM_SERVER): array
    {
        $cacheKey = self::getCacheKey($platform);
        $mapKey = Cache::get($cacheKey);
        if (!$mapKey) {
            $mapKey = (new MapKey())->where([
                'type'      => MapKeyEnum::TYPE_TIANDITU,
                'platform'  => $platform,
                'status'    => [MapKeyEnum::STATUS_WAIT, MapKeyEnum::STATUS_USE],
            ])->order(['status' => 'desc', 'id' => 'desc'])->column('key');
            Cache::set($cacheKey, $mapKey);
        }

        if (empty($mapKey)) {
            return [];
        }
        return array_values(is_array($mapKey) ? $mapKey : [$mapKey]);
    }

    /**
     * @notes 校验天地图返回结果，失败时标记异常key
     * @param array $result
     * @param int $platform
     * @return bool 是否继续使用当前key
     * @author likeshop.cn.team
     */
    public static function checkResult(array $result, int $platform = MapKeyEnum::PLATFORM_SERVER): bool
    {
        // 天地图响应有两套结构：
        //   成功：搜索接口 status.infocode=1000；逆地理编码 status="0"
        //   失败：顶层 code（301008 IP不匹配 / 301012 权限类型错误 / 301007 域名不匹配 / 308011 参数非法）
        // 另外网络异常时可能返回空数组，同样应按失败处理
        $isSuccess = false;
        if (empty($result['code'])) {
            $status = $result['status'] ?? null;
            if (is_array($status)) {
                $isSuccess = (string)($status['infocode'] ?? '') === '1000';
            } elseif ($status !== null) {
                $isSuccess = (string)$status === '0';
            }
        }
        if ($isSuccess) {
            return true;
        }

        $cacheKey = self::getCacheKey($platform);
        $mapKey = Cache::get($cacheKey);
        $mapKey = array_values(is_array($mapKey) ? $mapKey : [$mapKey]);
        if (!empty($mapKey[0])) {
            MapKey::where([
                'key'       => $mapKey[0],
                'type'      => MapKeyEnum::TYPE_TIANDITU,
                'platform'  => $platform,
            ])->update([
                'status'        => MapKeyEnum::STATUS_ABNORMAL,
                'error_info'    => json_encode($result, JSON_UNESCAPED_UNICODE),
                'update_time'   => time(),
            ]);
        }

        if (count($mapKey) <= 1) {
            Cache::rm($cacheKey);
            return true;
        }
        return false;
    }

    /**
     * @notes 清除天地图key缓存
     * @param int|null $platform
     * @return void
     * @author likeshop.cn.team
     */
    public static function clearCache($platform = null): void
    {
        if ($platform !== null) {
            Cache::rm(self::getCacheKey((int)$platform));
            return;
        }

        foreach (array_keys(MapKeyEnum::getPlatformDesc()) as $item) {
            Cache::rm(self::getCacheKey((int)$item));
        }
    }

    /**
     * @notes 获取缓存key
     * @param int $platform
     * @return string
     * @author likeshop.cn.team
     */
    private static function getCacheKey(int $platform): string
    {
        return 'TIANDITU_MAP_KEY_' . $platform;
    }
}
