<?php
// +----------------------------------------------------------------------
// | likeshop开源商城系统 - 云逛街内容模型
// +----------------------------------------------------------------------
namespace app\common\model;

use think\Model;

class MallVideo extends Model
{
    protected $name = 'mall_video';

    // 状态
    const STATUS_OFF = 0;
    const STATUS_ON  = 1;

    // 内容类型
    const TYPE_VIDEO = 1;
    const TYPE_IMAGE = 2;

    // 审核状态
    const AUDIT_WAIT = 0; // 待审核
    const AUDIT_PASS = 1; // 已通过
    const AUDIT_REFUSE = 2; // 已拒绝

    // 商品收藏来源
    const COLLECT_SOURCE_MANUAL = 0; // 手动收藏
    const COLLECT_SOURCE_AUTO = 1;    // 云逛街点赞触发

    /**
     * 关联商品
     */
    public function goods()
    {
        return $this->hasOne('Goods', 'id', 'product_id')->field('id,name,image,min_price as price');
    }
}
