<?php

namespace app\admin\validate;

use think\Validate;

class OrderInvoice extends Validate
{
    protected $rule = array(
        'id' => 'require|integer',
        'status' => 'require|in:2,3',
        'audit_remark' => 'requireIf:status,3|max:255',
        'invoice_no' => 'require|max:60',
        'invoice_file' => 'require|max:255|checkInvoiceFile',
    );

    protected $message = array(
        'id.require' => '请选择发票申请',
        'status.in' => '审核状态不正确',
        'audit_remark.requireIf' => '驳回必须填写审核备注',
        'invoice_no.require' => '请填写发票号码',
        'invoice_file.require' => '请上传发票文件',
    );

    public function sceneAudit()
    {
        return $this->only(array('id', 'status', 'audit_remark'));
    }

    public function sceneMark()
    {
        return $this->only(array('id', 'invoice_no', 'invoice_file'));
    }

    public function sceneDetail()
    {
        return $this->only(array('id'));
    }

    protected function checkInvoiceFile($value)
    {
        $value = (string)$value;
        if (strpos($value, '..') !== false) {
            return '发票文件路径不合法';
        }
        $extension = strtolower(pathinfo(parse_url($value, PHP_URL_PATH), PATHINFO_EXTENSION));
        return in_array($extension, array('pdf', 'ofd', 'jpg', 'jpeg', 'png'), true) ? true : '发票文件仅支持 PDF、OFD、JPG、JPEG、PNG';
    }
}
