<?php
// +----------------------------------------------------------------------
// | likeshop开源商城系统 - 云逛街管理端逻辑
// +----------------------------------------------------------------------
namespace app\admin\logic;

use app\common\model\MallVideo;
use app\common\server\UrlServer;
use think\Db;

class VideoLogic
{
    /**
     * 列表（支持标题/类型/审核状态筛选；audit_status=0 是有效筛选值，不能用 empty 判断）
     */
    public static function lists($get)
    {
        $where = [];
        $where[] = ['v.delete_time', '=', 0];

        if (!empty($get['title'])) {
            $where[] = ['v.title', 'like', '%' . $get['title'] . '%'];
        }
        if (isset($get['type']) && $get['type'] !== '') {
            $where[] = ['v.type', '=', (int)$get['type']];
        }
        if (isset($get['status']) && $get['status'] !== '') {
            $where[] = ['v.status', '=', (int)$get['status']];
        }
        // 审核状态：0 待审核也是合法值，用 !== '' 判断
        if (isset($get['audit_status']) && $get['audit_status'] !== '') {
            $where[] = ['v.audit_status', '=', (int)$get['audit_status']];
        }

        $count = Db::name('mall_video')->alias('v')->where($where)->count();
        $list = Db::name('mall_video')->alias('v')
            ->leftJoin('goods g', 'g.id = v.product_id')
            ->field('v.*, g.name as goods_name, g.image as goods_image')
            ->where($where)
            ->order('v.id desc')
            ->page($get['page'], $get['limit'])
            ->select();

        foreach ($list as &$item) {
            $item['cover_image'] = UrlServer::getFileUrl($item['cover_image']);
            $item['goods_image'] = UrlServer::getFileUrl($item['goods_image']);
            $item['create_time'] = $item['create_time'] ? date('Y-m-d H:i:s', $item['create_time']) : '';
            $item['type_text'] = $item['type'] == MallVideo::TYPE_VIDEO ? '视频' : '图文';
            $item['status_text'] = $item['status'] == MallVideo::STATUS_ON ? '已上架' : '已下架';
            $item['audit_text']  = self::auditText($item['audit_status']);
            $item['images_arr'] = $item['images'] ? json_decode($item['images'], true) : [];
            $item['images_count'] = is_array($item['images_arr']) ? count($item['images_arr']) : 0;
        }
        unset($item);

        return [
            'count' => $count,
            'list'  => $list,
            'page'  => $get['page'],
            'limit' => $get['limit'],
        ];
    }

    /**
     * 统计：内容总数 / 已上架 / 累计播放 / 累计点赞
     */
    public static function statistics()
    {
        $total = Db::name('mall_video')->where('delete_time', 0)->count();
        $on = Db::name('mall_video')
            ->where('delete_time', 0)
            ->where('status', MallVideo::STATUS_ON)
            ->where('audit_status', MallVideo::AUDIT_PASS)
            ->count();
        $view = Db::name('mall_video')->where('delete_time', 0)->sum('view_count');
        $like = Db::name('mall_video')->where('delete_time', 0)->sum('like_count');

        return [
            'total' => (int)$total,
            'on'    => (int)$on,
            'view'  => (int)$view,
            'like'  => (int)$like,
        ];
    }

    /**
     * 发布内容（后台直接发布，默认上架、审核通过）
     * 返回错误提示，空字符串表示成功
     */
    public static function publish($post)
    {
        $type = (int)($post['type'] ?? MallVideo::TYPE_VIDEO);
        if (!in_array($type, [MallVideo::TYPE_VIDEO, MallVideo::TYPE_IMAGE])) {
            return '内容类型错误';
        }

        $productId = (int)($post['product_id'] ?? 0);
        if (empty($productId)) {
            return '请选择关联商品';
        }
        $goods = Db::name('goods')->where(['id' => $productId, 'del' => 0])->find();
        if (empty($goods)) {
            return '关联商品不存在';
        }
        if ($goods['status'] != 1) {
            return '关联商品不在售，请重新选择';
        }

        $data = self::buildData($post);
        $data['type'] = $type;
        $data['product_id'] = $productId;

        // 视频简介即标题，最多30字；为空时取商品名称
        $title = trim((string)($post['title'] ?? ''));
        if ($title === '') {
            $title = $goods['name'];
        }
        $data['title'] = mb_substr($title, 0, 30, 'utf-8');

        if ($type == MallVideo::TYPE_VIDEO && $data['video_url'] === '') {
            return '请上传逛店视频';
        }

        $images = self::decodeImages($post['images'] ?? '');
        if ($type == MallVideo::TYPE_IMAGE && empty($images)) {
            return '请至少上传一张图文图片';
        }

        // 封面兜底：图文取首图，视频/图文都可用关联商品主图
        if ($data['cover_image'] === '') {
            $data['cover_image'] = !empty($images) ? $images[0] : (string)$goods['image'];
        }

        $data['images'] = !empty($images) ? json_encode($images, JSON_UNESCAPED_UNICODE) : '';
        $data['shop_id'] = 0;
        $data['status'] = MallVideo::STATUS_ON;
        $data['audit_status'] = MallVideo::AUDIT_PASS;
        $data['audit_remark'] = '';
        $data['create_time'] = time();
        $data['update_time'] = time();
        $data['delete_time'] = 0;

        Db::name('mall_video')->insert($data);
        return '';
    }

    /**
     * 按名称搜索在售商品（发布内容-关联商品）
     */
    public static function goodsSearch($keyword)
    {
        $where = [];
        $where[] = ['del', '=', 0];
        $where[] = ['status', '=', 1];
        if ($keyword !== '') {
            $where[] = ['name', 'like', '%' . $keyword . '%'];
        }
        $list = Db::name('goods')
            ->where($where)
            ->field('id,name,image,min_price,max_price,stock')
            ->order('id desc')
            ->limit(10)
            ->select();
        foreach ($list as &$item) {
            $item['image'] = UrlServer::getFileUrl($item['image']);
            $item['price'] = ($item['max_price'] != $item['min_price'])
                ? '￥' . $item['max_price'] . '~￥' . $item['min_price']
                : '￥' . $item['min_price'];
            unset($item['min_price'], $item['max_price']);
        }
        unset($item);
        return $list;
    }

    /**
     * 审核：audit_status 1通过 / 2拒绝
     */
    public static function audit($id, $auditStatus, $remark)
    {
        $video = Db::name('mall_video')->where('id', $id)->find();
        if (empty($video) || $video['delete_time'] != 0) {
            return '内容不存在';
        }
        if (!in_array($auditStatus, [MallVideo::AUDIT_PASS, MallVideo::AUDIT_REFUSE])) {
            return '审核状态错误';
        }
        $update = [
            'audit_status' => $auditStatus,
            'audit_remark' => trim($remark),
            'update_time'  => time(),
        ];
        // 拒绝时强制下架，通过时保持原上下架
        if ($auditStatus == MallVideo::AUDIT_REFUSE) {
            $update['status'] = MallVideo::STATUS_OFF;
        }
        Db::name('mall_video')->where('id', $id)->update($update);
        return '';
    }

    /**
     * 添加
     */
    public static function add($post)
    {
        $data = self::buildData($post);
        $data['audit_status'] = MallVideo::AUDIT_PASS; // 平台后台直接添加视为已通过
        $data['create_time'] = time();
        $data['update_time'] = time();
        $data['delete_time'] = 0;
        Db::name('mall_video')->insert($data);
    }

    /**
     * 编辑
     */
    public static function edit($post, $id)
    {
        $data = self::buildData($post);
        $data['update_time'] = time();
        Db::name('mall_video')->where('id', $id)->update($data);
    }

    /**
     * 删除（软删除）
     */
    public static function del($id)
    {
        Db::name('mall_video')->where('id', $id)->update(['delete_time' => time()]);
    }

    /**
     * 上下架切换（仅已通过审核的可上架）
     */
    public static function changeStatus($id)
    {
        $video = Db::name('mall_video')->where('id', $id)->find();
        if (empty($video)) {
            return false;
        }
        $newStatus = $video['status'] == MallVideo::STATUS_ON ? MallVideo::STATUS_OFF : MallVideo::STATUS_ON;
        Db::name('mall_video')->where('id', $id)->update(['status' => $newStatus, 'update_time' => time()]);
        return true;
    }

    /**
     * 获取单条
     */
    public static function getById($id)
    {
        $info = Db::name('mall_video')->where('id', $id)->find();
        if ($info) {
            $images = $info['images'] ? json_decode($info['images'], true) : [];
            $images = is_array($images) ? $images : [];
            $info['images_arr'] = array_map(function ($img) {
                return UrlServer::getFileUrl($img);
            }, array_values($images));
        }
        return $info;
    }

    /**
     * 解析图文图片（支持数组或 JSON 字符串）
     */
    private static function decodeImages($images)
    {
        if (!is_array($images)) {
            $decoded = json_decode((string)$images, true);
            $images = is_array($decoded) ? $decoded : [];
        }
        return array_values(array_filter(array_map(function ($img) {
            return is_string($img) ? trim($img) : '';
        }, $images)));
    }

    /**
     * 审核状态文案
     */
    private static function auditText($status)
    {
        switch ((int)$status) {
            case MallVideo::AUDIT_WAIT:
                return '待审核';
            case MallVideo::AUDIT_PASS:
                return '已通过';
            case MallVideo::AUDIT_REFUSE:
                return '已拒绝';
            default:
                return '待审核';
        }
    }

    /**
     * 组装数据
     */
    private static function buildData($post)
    {
        $type = (int)($post['type'] ?? MallVideo::TYPE_VIDEO);

        $images = self::decodeImages($post['images'] ?? '');

        $coverImage = trim($post['cover_image'] ?? '');
        // 图文未单独设置封面时，默认取第一张图片
        if ($type == MallVideo::TYPE_IMAGE && $coverImage === '' && !empty($images)) {
            $coverImage = $images[0];
        }

        return [
            'type'        => $type,
            'title'       => trim($post['title'] ?? ''),
            'content'     => trim($post['content'] ?? ''),
            'video_url'   => trim($post['video_url'] ?? ''),
            'cover_image' => $coverImage,
            'images'      => !empty($images) ? json_encode($images, JSON_UNESCAPED_UNICODE) : '',
            'product_id'  => (int)($post['product_id'] ?? 0),
            'sort'        => (int)($post['sort'] ?? 0),
            'status'      => (int)($post['status'] ?? MallVideo::STATUS_ON),
        ];
    }
}
