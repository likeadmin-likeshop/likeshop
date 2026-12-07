<?php

namespace app\admin\controller;

use app\admin\logic\OrderInvoiceLogic;
use app\common\enum\InvoiceEnum;

class OrderInvoice extends AdminBase
{
    public function lists()
    {
        if ($this->request->isAjax()) {
            $this->_success('获取成功', OrderInvoiceLogic::lists($this->request->get()));
        }
        $this->assign('status', InvoiceEnum::getStatus(true));
        return $this->fetch();
    }

    public function detail()
    {
        $get = $this->request->get();
        $check = $this->validate($get, 'app\admin\validate\OrderInvoice.detail');
        if ($check !== true) {
            $this->_error($check);
        }
        $detail = OrderInvoiceLogic::detail((int)$get['id']);
        if (empty($detail)) {
            $this->_error('发票申请不存在');
        }
        $this->_success('获取成功', $detail);
    }

    public function audit()
    {
        if (!$this->request->isPost()) {
            $this->_error('请求方式错误');
        }
        $post = $this->request->post();
        $check = $this->validate($post, 'app\admin\validate\OrderInvoice.audit');
        if ($check !== true) {
            $this->_error($check);
        }
        if (OrderInvoiceLogic::audit($this->admin_id, $post) === false) {
            $this->_error(OrderInvoiceLogic::getError());
        }
        $this->_success('操作成功');
    }

    public function mark()
    {
        if (!$this->request->isPost()) {
            $this->_error('请求方式错误');
        }
        $post = $this->request->post();
        $check = $this->validate($post, 'app\admin\validate\OrderInvoice.mark');
        if ($check !== true) {
            $this->_error($check);
        }
        if (OrderInvoiceLogic::mark($this->admin_id, $post) === false) {
            $this->_error(OrderInvoiceLogic::getError());
        }
        $this->_success('开具成功');
    }

    public function resend()
    {
        if (!$this->request->isPost()) {
            $this->_error('请求方式错误');
        }
        $post = $this->request->post();
        $check = $this->validate($post, 'app\admin\validate\OrderInvoice.detail');
        if ($check !== true) {
            $this->_error($check);
        }
        if (OrderInvoiceLogic::resend($post) === false) {
            $this->_error(OrderInvoiceLogic::getError());
        }
        $this->_success('补发成功');
    }

    public function export()
    {
        $this->_success('获取成功', OrderInvoiceLogic::exportFile($this->request->get()));
    }
}
