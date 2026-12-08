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

use app\common\server\ConfigServer;

use app\common\server\UrlServer;
use think\Db;
use think\Exception;

class ExpressLogic
{
    /**
     * 列表
     * @param $get
     * @return array
     * @throws @\think\db\exception\DataNotFoundException
     * @throws @\think\db\exception\ModelNotFoundException
     * @throws @\think\exception\DbException
     */
    public static function lists($get)
    {
        $where = [];
        $where[] = ['del', '=', '0'];

        if (isset($get['express_name']) && $get['express_name'] != '') {
            $where[] = ['name', 'like', '%' . $get['express_name'] . '%'];
        }

        $count = Db::name('express')
            ->where($where)
            ->count();

        $lists = Db::name('express')
            ->where($where)
            ->page($get['page'], $get['limit'])
            ->select();

        foreach ($lists as &$item) {
            $item['icon'] = UrlServer::getFileUrl($item['icon']);
        }

        return ['lists' => $lists, 'count' => $count];
    }

    /**
     * @notes 获取所有快递公司
     * @date 2021/9/26 10:40
     */
    public static function all()
    {
        return Db::name('express')
            ->where(['del'=>0])
            ->select();
    }

    /**
     * 添加
     * @param $post
     * @return array|string|null
     */
    public static function addExpress($post)
    {
        $time = time();
        $data = [
            'name'        => $post['name'],
            'icon'        => $post['icon'],
            'website'     => $post['website'],
            'code'        => $post['code'],
            'code100'     => $post['code100'],
            'codebird'    => $post['codebird'],
            'sort'        => $post['sort'],
            'create_time' => $time
        ];
        $result = Db::name('express')->insert($data);
        return $result;
    }

    /**
     * 获取信息
     * @param $id
     * @return array|string|null
     * @throws @\think\db\exception\DataNotFoundException
     * @throws @\think\db\exception\ModelNotFoundException
     * @throws @\think\exception\DbException
     */
    public static function info($id)
    {
        $detail = Db::name('express')->where(['id' => $id, 'del' => 0])->find();
        $detail['abs_icon'] = UrlServer::getFileUrl($detail['icon']);
        return $detail;
    }


    /**
     * 编辑
     * @param $post
     * @return int|string
     * @throws Exception
     * @throws @\think\exception\PDOException
     */
    public static function editExpress($post)
    {
        $data = [
            'name'        => $post['name'],
            'icon'        => $post['icon'],
            'website'     => $post['website'],
            'code'        => $post['code'],
            'code100'     => $post['code100'],
            'codebird'    => $post['codebird'],
            'sort'        => $post['sort'],
            'update_time' => time()
        ];
        Db::name('express')->where(['id' => $post['id']])->update(['name' => $post['name'],]);
        $result = Db::name('express')->where(['id' => $post['id']])->update($data);
        return $result;
    }


    /**
     * 删除
     * @param $delData
     * @return int|string
     * @throws Exception
     * @throws \think\exception\PDOException
     */
    public static function delExpress($delData)
    {
        $data = [
            'del' => 1,
            'update_time' => time(),
        ];
        return Db::name('express')->where(['del' => 0, 'id' => $delData])->update($data);
    }




    public static function getExpress()
    {
        $config = [
            'way' => ConfigServer::get('express', 'way', 'kd100'),
            'kd100_appkey' => ConfigServer::get('kd100', 'appkey', ''),
            'kd100_customer' => ConfigServer::get('kd100', 'appsecret', ''),
            'kdniao_appkey' => ConfigServer::get('kdniao', 'appkey', ''),
            'kdniao_ebussinessid' => ConfigServer::get('kdniao', 'appsecret', ''),
            'kdniao_type' => ConfigServer::get('kdniao', 'type', 'free'),
            'aliyun_appkey' => ConfigServer::get('aliyun', 'appkey', ''),
            'aliyun_appsecret' => ConfigServer::get('aliyun', 'appsecret', ''),
            'aliyun_appcode' => ConfigServer::get('aliyun', 'appcode', ''),
            'aliyun_url' => ConfigServer::get('aliyun', 'url', 'https://kuaidid.market.alicloudapi.com/danhao'),
            'aliyun_param' => ConfigServer::get('aliyun', 'param', 'src'),
            'aliyun_company_param' => ConfigServer::get('aliyun', 'company_param', ''),
        ];
        return $config;
    }

    //快递100
    public static function kd100(){
        $config = [
            'appkey' => ConfigServer::get('kd100', 'appkey', ''),
            'appsecret' => ConfigServer::get('kd100', 'appsecret', ''),

        ];
        return $config;
    }
    //快递鸟
    public static function kdniao(){
        $res=[
            'appkey2' => ConfigServer::get('kdniao', 'appkey', ''),
            'appsecret2' => ConfigServer::get('kdniao', 'appsecret', ''),
        ];
        return $res;
    }
    //快递方式
    public static function way(){
        $way = ConfigServer::get('express', 'way', '');
        return $way;
    }

}