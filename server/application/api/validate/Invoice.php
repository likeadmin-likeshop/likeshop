<?php

namespace app\api\validate;

use app\common\enum\InvoiceEnum;
use app\common\model\Order;
use app\common\model\OrderInvoice;
use think\Validate;

class Invoice extends Validate
{
    protected $rule = array(
        'order_id' => 'require|integer|checkOrder',
        'invoice_type' => 'require|in:1,2|checkInvoiceType',
        'title_type' => 'require|in:1,2',
        'title' => 'require|max:120',
        'tax_no' => 'requireIf:title_type,2|max:60',
        'email' => 'require|email|max:100',
        'id' => 'require|integer|checkInvoice',
        'status' => 'integer|in:1,2,3,4',
    );

    protected $message = array(
        'order_id.require' => '请选择订单',
        'invoice_type.in' => '发票类型不正确',
        'title_type.in' => '抬头类型不正确',
        'title.require' => '请填写发票抬头',
        'tax_no.requireIf' => '企业抬头必须填写税号',
        'email.require' => '请填写接收邮箱',
        'email.email' => '邮箱格式不正确',
    );

    public function sceneApply()
    {
        return $this->only(array('order_id', 'invoice_type', 'title_type', 'title', 'tax_no', 'email'));
    }

    public function sceneLists()
    {
        return $this->only(array('status'));
    }

    public function sceneDetail()
    {
        return $this->only(array('id'));
    }

    public function sceneCancel()
    {
        return $this->only(array('id'));
    }

    protected function checkOrder($value, $rule, $data)
    {
        $order = Order::where(array('id' => $value, 'user_id' => $data['user_id'], 'del' => 0))->find();
        if (empty($order)) {
            return '订单不存在';
        }
        if ((int)$order['order_status'] !== Order::STATUS_FINISH) {
            return '只有已完成订单可以申请发票';
        }
        if ((int)$order['refund_status'] === 2) {
            return '该订单已全额退款，不能申请发票';
        }
        $exists = OrderInvoice::where(array('order_id' => $value))->where('status', 'in', InvoiceEnum::getValidStatus())->count();
        return $exists ? '该订单已有有效发票申请' : true;
    }

    /**
     * 专用发票必须使用企业抬头且填写税号
     */
    protected function checkInvoiceType($value, $rule, $data)
    {
        if ((int)$value !== InvoiceEnum::TYPE_SPECIAL) {
            return true;
        }
        if ((int)($data['title_type'] ?? 0) !== InvoiceEnum::TITLE_COMPANY) {
            return '专用发票请选择企业抬头';
        }
        if (trim((string)($data['tax_no'] ?? '')) === '') {
            return '专用发票请填写企业税号';
        }
        return true;
    }

    protected function checkInvoice($value, $rule, $data)
    {
        $invoice = OrderInvoice::where(array('id' => $value, 'user_id' => $data['user_id']))->find();
        return empty($invoice) ? '发票申请不存在' : true;
    }
}
