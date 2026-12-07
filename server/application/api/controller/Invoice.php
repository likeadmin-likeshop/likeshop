<?php

namespace app\api\controller;

use app\api\logic\InvoiceLogic;
use app\api\lists\InvoiceLists;

class Invoice extends ApiBase
{
    public function apply()
    {
        $post = $this->request->post();
        // 先 trim，避免全空格抬头/税号绕过 require 校验
        foreach (array('title', 'tax_no', 'email') as $field) {
            if (isset($post[$field]) && is_string($post[$field])) {
                $post[$field] = trim($post[$field]);
            }
        }
        $post['user_id'] = $this->user_id;
        $check = $this->validate($post, 'app\api\validate\Invoice.apply');
        if ($check !== true) {
            $this->_error($check);
        }
        $result = InvoiceLogic::apply($this->user_id, $post);
        if ($result === false) {
            $this->_error(InvoiceLogic::getError());
        }
        $this->_success('申请提交成功', $result);
    }

    public function lists()
    {
        $get = $this->request->get();
        $check = $this->validate($get, 'app\api\validate\Invoice.lists');
        if ($check !== true) {
            $this->_error($check);
        }
        $this->_success('获取成功', (new InvoiceLists())->lists($this->user_id, $get));
    }

    public function detail()
    {
        $get = $this->request->get();
        $get['user_id'] = $this->user_id;
        $check = $this->validate($get, 'app\api\validate\Invoice.detail');
        if ($check !== true) {
            $this->_error($check);
        }
        $result = InvoiceLogic::detail((int)$get['id'], $this->user_id);
        if (empty($result)) {
            $this->_error('发票申请不存在');
        }
        $this->_success('获取成功', $result);
    }

    public function cancel()
    {
        $post = $this->request->post();
        $post['user_id'] = $this->user_id;
        $check = $this->validate($post, 'app\api\validate\Invoice.cancel');
        if ($check !== true) {
            $this->_error($check);
        }
        if (InvoiceLogic::cancel((int)$post['id'], $this->user_id) === false) {
            $this->_error(InvoiceLogic::getError());
        }
        $this->_success('撤销成功');
    }
}
