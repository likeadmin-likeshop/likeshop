<?php
// +----------------------------------------------------------------------
// | likeshop开源商城系统 - 云逛街管理端控制器
// +----------------------------------------------------------------------
namespace app\admin\controller;

use app\admin\logic\VideoLogic;

class Video extends AdminBase
{
    /**
     * 云逛街内容（内容列表）
     */
    public function lists()
    {
        if ($this->request->isAjax()) {
            $get = $this->request->get();
            $get['page'] = (int)($get['page'] ?? 1);
            $get['limit'] = (int)($get['limit'] ?? 12);
            $list = VideoLogic::lists($get);
            $list['statistics'] = VideoLogic::statistics();
            $this->_success('', $list);
        }
        return $this->fetch();
    }

    /**
     * 发布内容（电商后台直接发布，无需审核）
     */
    public function publish()
    {
        if ($this->request->isPost()) {
            $post = $this->request->post();
            $err = VideoLogic::publish($post);
            if ($err) {
                $this->_error($err);
            }
            $this->_success('发布成功');
        }
        return $this->fetch();
    }

    /**
     * 关联商品搜索（发布内容时按名称搜索在售商品）
     */
    public function goodsSearch()
    {
        $keyword = trim((string)$this->request->get('keyword', ''));
        $this->_success('', VideoLogic::goodsSearch($keyword));
    }

    /**
     * 添加
     */
    public function add()
    {
        if ($this->request->isAjax()) {
            $post = $this->request->post();
            if (empty($post['title'])) {
                $this->_error('请输入标题');
            }
            VideoLogic::add($post);
            $this->_success('添加成功');
        }
        return $this->fetch();
    }

    /**
     * 编辑
     */
    public function edit()
    {
        $id = (int)$this->request->get('id', 0);
        if (empty($id)) {
            $this->_error('参数错误');
        }
        if ($this->request->isAjax()) {
            $post = $this->request->post();
            if (empty($post['title'])) {
                $this->_error('请输入标题');
            }
            VideoLogic::edit($post, $id);
            $this->_success('编辑成功');
        }
        $info = VideoLogic::getById($id);
        $this->assign('info', $info);
        return $this->fetch();
    }

    /**
     * 删除
     */
    public function del()
    {
        $id = (int)$this->request->post('id', 0);
        if (empty($id)) {
            $this->_error('参数错误');
        }
        VideoLogic::del($id);
        $this->_success('删除成功');
    }

    /**
     * 上下架切换
     */
    public function changeStatus()
    {
        $id = (int)$this->request->post('id', 0);
        if (empty($id)) {
            $this->_error('参数错误');
        }
        $result = VideoLogic::changeStatus($id);
        if (!$result) {
            $this->_error('操作失败');
        }
        $this->_success('操作成功');
    }

    /**
     * 审核：audit_status 1通过 / 2拒绝，remark 拒绝原因
     */
    public function audit()
    {
        $id = (int)$this->request->post('id', 0);
        $auditStatus = (int)$this->request->post('audit_status', 0);
        $remark = (string)$this->request->post('audit_remark', '');
        if (empty($id)) {
            $this->_error('参数错误');
        }
        $err = VideoLogic::audit($id, $auditStatus, $remark);
        if ($err) {
            $this->_error($err);
        }
        $this->_success('操作成功');
    }
}
