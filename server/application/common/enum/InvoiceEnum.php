<?php

namespace app\common\enum;

class InvoiceEnum
{
    const TYPE_NORMAL = 1;
    const TYPE_SPECIAL = 2;
    const TITLE_PERSONAL = 1;
    const TITLE_COMPANY = 2;
    const STATUS_PENDING = 1;
    const STATUS_APPROVED = 2;
    const STATUS_REJECTED = 3;
    const STATUS_ISSUED = 4;

    public static function getType($type = true)
    {
        $desc = array(self::TYPE_NORMAL => '电子普票', self::TYPE_SPECIAL => '专用发票');
        return $type === true ? $desc : (isset($desc[$type]) ? $desc[$type] : '未知');
    }

    public static function getTitleType($type = true)
    {
        $desc = array(self::TITLE_PERSONAL => '个人', self::TITLE_COMPANY => '企业');
        return $type === true ? $desc : (isset($desc[$type]) ? $desc[$type] : '未知');
    }

    public static function getStatus($status = true)
    {
        $desc = array(self::STATUS_PENDING => '待审核', self::STATUS_APPROVED => '已通过', self::STATUS_REJECTED => '已驳回', self::STATUS_ISSUED => '已开具');
        return $status === true ? $desc : (isset($desc[$status]) ? $desc[$status] : '未知');
    }

    public static function getValidStatus()
    {
        return array(self::STATUS_PENDING, self::STATUS_APPROVED, self::STATUS_ISSUED);
    }
}
