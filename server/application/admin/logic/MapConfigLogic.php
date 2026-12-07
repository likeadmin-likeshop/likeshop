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
namespace app\admin\logic;
use app\common\enum\MapKeyEnum;
use app\common\model\MapKey;
use app\common\server\ConfigServer;
use app\common\server\TiandituMapKeyServer;
use app\common\server\UrlServer;

class MapConfigLogic{
    /**
     * @notes 获取地图配置
     * @return array
     * @author ljj
     * @date 2021/8/20 8:34 下午
     */
    public static function getConfig(){
        $config = [
            'tx_map_key'   => ConfigServer::get('map','tx_map_key',''),
            // 前台启用地图类型：1-腾讯地图；2-天地图
            'map_type'     => (int)ConfigServer::get('map','map_type', MapKeyEnum::TYPE_TENCENT),
            // 天地图浏览器端密钥（用于后台/PC 地图展示与选点）
            'tdt_map_key'  => TiandituMapKeyServer::getTiandituMapKey(MapKeyEnum::PLATFORM_BROWSER),
        ];
        return $config;

    }

    /**
     * @notes 地图设置
     * @param $post
     * @throws \think\Exception
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     * @throws \think\exception\PDOException
     * @author ljj
     * @date 2021/8/20 8:34 下午
     */
    public static function setConfig($post)
    {
        ConfigServer::set('map','tx_map_key', trim($post['tx_map_key'] ?? ''));
        $mapType = isset($post['map_type']) ? (int)$post['map_type'] : MapKeyEnum::TYPE_TENCENT;
        if (!in_array($mapType, [MapKeyEnum::TYPE_TENCENT, MapKeyEnum::TYPE_TIANDITU])) {
            $mapType = MapKeyEnum::TYPE_TENCENT;
        }
        ConfigServer::set('map','map_type',$mapType);
        // 地图类型变化后清理天地图 key 缓存，保证前台下次取到最新密钥
        TiandituMapKeyServer::clearCache();
    }

    /**
     * @notes 获取地图密钥列表
     * @param int|null $type 地图类型：1-腾讯地图；2-天地图；null-全部
     * @return array
     * @author likeshop.cn.team
     */
    public static function getKeyList($type = MapKeyEnum::TYPE_TIANDITU)
    {
        $query = MapKey::order(['id' => 'desc']);
        if ($type !== null) {
            $query->where('type', (int)$type);
        }
        $lists = $query->select()->toArray();
        foreach ($lists as &$item) {
            $item['type_desc'] = MapKeyEnum::getTypeDesc($item['type']);
            $item['platform_desc'] = MapKeyEnum::getPlatformDesc($item['platform'] ?? 0);
            $item['status_desc'] = self::getStatusDesc($item['status'] ?? 0);
            $errorInfo = $item['error_info'] ?? '';
            $item['error_info_text'] = $errorInfo ? mb_substr($errorInfo, 0, 200, 'UTF-8') : '';
        }
        return $lists;
    }

    /**
     * @notes 密钥状态描述
     * @param int $status
     * @return string
     * @author likeshop.cn.team
     */
    public static function getStatusDesc($status)
    {
        $data = [
            MapKeyEnum::STATUS_WAIT => '未使用',
            MapKeyEnum::STATUS_USE => '使用中',
            MapKeyEnum::STATUS_ABNORMAL => '异常',
        ];
        return $data[(int)$status] ?? '未使用';
    }

    /**
     * @notes 校验并整理密钥参数
     * @param array $post
     * @param bool $isEdit
     * @return string|array 校验失败返回错误文案
     * @author likeshop.cn.team
     */
    public static function checkKeyParams($post, $isEdit = false)
    {
        $key = trim($post['key'] ?? '');
        $type = (int)($post['type'] ?? 0);
        $platform = (int)($post['platform'] ?? 0);

        if ($key === '') {
            return '请输入key';
        }
        if (!in_array($type, [MapKeyEnum::TYPE_TENCENT, MapKeyEnum::TYPE_TIANDITU])) {
            return '类型值错误';
        }
        if ($type == MapKeyEnum::TYPE_TIANDITU
            && !in_array($platform, [MapKeyEnum::PLATFORM_SERVER, MapKeyEnum::PLATFORM_BROWSER, MapKeyEnum::PLATFORM_ANDROID])) {
            return '请选择平台';
        }
        // key 唯一性校验
        $where = [['key', '=', $key]];
        if ($isEdit && !empty($post['id'])) {
            $where[] = ['id', '<>', (int)$post['id']];
        }
        if (MapKey::where($where)->find()) {
            return 'key已存在，请重新输入';
        }

        return [
            'id'        => (int)($post['id'] ?? 0),
            'key'       => $key,
            'type'      => $type,
            'platform'  => $type == MapKeyEnum::TYPE_TIANDITU ? $platform : 0,
        ];
    }

    /**
     * @notes 新增密钥
     * @param array $post
     * @return string|true
     * @author likeshop.cn.team
     */
    public static function addKey($post)
    {
        $params = self::checkKeyParams($post);
        if (is_string($params)) {
            return $params;
        }
        MapKey::create([
            'key'       => $params['key'],
            'type'      => $params['type'],
            'platform'  => $params['platform'],
            'status'    => MapKeyEnum::STATUS_WAIT,
            'create_time' => time(),
        ]);
        TiandituMapKeyServer::clearCache();
        return true;
    }

    /**
     * @notes 编辑密钥
     * @param array $post
     * @return string|true
     * @author likeshop.cn.team
     */
    public static function editKey($post)
    {
        $params = self::checkKeyParams($post, true);
        if (is_string($params)) {
            return $params;
        }
        $mapKey = MapKey::get($params['id']);
        if (empty($mapKey)) {
            return '数据不存在';
        }
        $mapKey->key = $params['key'];
        $mapKey->type = $params['type'];
        $mapKey->platform = $params['platform'];
        // 异常key重新编辑后恢复为待使用，避免修改后仍不可用
        if ($mapKey->getData('status') == MapKeyEnum::STATUS_ABNORMAL) {
            $mapKey->status = MapKeyEnum::STATUS_WAIT;
            $mapKey->error_info = '';
        }
        $mapKey->update_time = time();
        $mapKey->save();

        TiandituMapKeyServer::clearCache();
        return true;
    }

    /**
     * @notes 删除密钥
     * @param int $id
     * @return bool
     * @author likeshop.cn.team
     */
    public static function delKey($id)
    {
        $result = MapKey::destroy($id);
        TiandituMapKeyServer::clearCache();
        return (bool)$result;
    }

    /**
     * @notes 密钥详情
     * @param int $id
     * @return array
     * @author likeshop.cn.team
     */
    public static function detailKey($id)
    {
        $info = MapKey::get($id);
        return $info ? $info->toArray() : [];
    }
}
