<?php

namespace app\common\model;

use app\common\server\UrlServer;
use think\Model;

class OrderInvoice extends Model
{
    protected $name = 'order_invoice';

    public function getInvoiceFileAttr($value)
    {
        return $value ? UrlServer::getFileUrl($value) : '';
    }

    public function setInvoiceFileAttr($value)
    {
        return UrlServer::setFileUrl($value);
    }

    public function getStatusTextAttr($value, $data)
    {
        return \app\common\enum\InvoiceEnum::getStatus($data['status']);
    }

    public function getInvoiceTypeTextAttr($value, $data)
    {
        return \app\common\enum\InvoiceEnum::getType($data['invoice_type']);
    }

    public function getTitleTypeTextAttr($value, $data)
    {
        return \app\common\enum\InvoiceEnum::getTitleType($data['title_type']);
    }
}
