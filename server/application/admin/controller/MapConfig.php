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
namespace app\admin\controller;
use app\admin\logic\MapConfigLogic;
use app\common\enum\MapKeyEnum;

class MapConfig extends AdminBase{

    /**
     * @notes 获取地图配置
     * @return mixed|void
     * @throws \think\Exception
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     * @throws \think\exception\PDOException
     * @author ljj
     * @date 2021/8/20 8:34 下午
     */
    public function config(){
        if($this->request->isAjax()){
            $post = $this->request->post();
            MapConfigLogic::setConfig($post);
            return $this->_success('设置成功',[]);
        }
        $this->assign('config',MapConfigLogic::getConfig());
        $this->assign('type_desc', MapKeyEnum::getTypeDesc());
        $this->assign('platform_desc', MapKeyEnum::getPlatformDesc());
        return $this->fetch();
    }

    /**
     * @notes 地图密钥列表
     * @return \think\response\Json
     * @author likeshop.cn.team
     */
    public function keyList()
    {
        return $this->_success('', MapConfigLogic::getKeyList());
    }

    /**
     * @notes 新增地图密钥
     * @return \think\response\Json
     * @author likeshop.cn.team
     */
    public function addKey()
    {
        $post = $this->request->post();
        $result = MapConfigLogic::addKey($post);
        if ($result !== true) {
            return $this->_error($result);
        }
        return $this->_success('添加成功');
    }

    /**
     * @notes 编辑地图密钥
     * @return \think\response\Json
     * @author likeshop.cn.team
     */
    public function editKey()
    {
        $post = $this->request->post();
        $result = MapConfigLogic::editKey($post);
        if ($result !== true) {
            return $this->_error($result);
        }
        return $this->_success('编辑成功');
    }

    /**
     * @notes 删除地图密钥
     * @return \think\response\Json
     * @author likeshop.cn.team
     */
    public function delKey()
    {
        $id = (int)$this->request->post('id', 0);
        if (empty($id)) {
            return $this->_error('参数错误');
        }
        MapConfigLogic::delKey($id);
        return $this->_success('删除成功');
    }

    /**
     * @notes 地图密钥详情
     * @return \think\response\Json
     * @author likeshop.cn.team
     */
    public function detailKey()
    {
        $id = (int)$this->request->post('id', 0);
        if (empty($id)) {
            return $this->_error('参数错误');
        }
        return $this->_success('', MapConfigLogic::detailKey($id));
    }
}
