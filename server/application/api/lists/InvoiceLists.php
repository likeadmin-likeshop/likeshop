<?php

namespace app\api\lists;

use app\api\logic\InvoiceLogic;
use app\common\model\OrderInvoice;

class InvoiceLists
{
    public function lists($userId, $params)
    {
        return InvoiceLogic::lists($userId, $params);
    }

    public function query($userId, $params)
    {
        return OrderInvoice::where(array('user_id' => (int)$userId));
    }
}
