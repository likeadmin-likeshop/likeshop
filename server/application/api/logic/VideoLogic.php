<?php
// +----------------------------------------------------------------------
// | likeshop开源商城系统 - 云逛街逻辑层（C端）
// +----------------------------------------------------------------------
namespace app\api\logic;

use app\common\model\MallVideo;
use app\common\model\MallVideoLike;
use app\common\server\UrlServer;
use think\Db;

class VideoLogic
{
    /**
     * 内容流列表（视频+图文混排，纯随机，翻页排除已加载）
     * 过滤：已上架 status=1、审核通过 audit_status=1、未删除 delete_time=0
     */
    public static function getLists($page, $size, $excludeIds, $userId)
    {
        $query = Db::name('mall_video')->alias('v')
            ->leftJoin('goods g', 'g.id = v.product_id AND g.del = 0 AND g.status = 1')
            ->field('v.id, v.type, v.title, v.content, v.video_url, v.cover_image, v.images,'
                . ' v.product_id, v.view_count, v.like_count, v.shop_id,'
                . ' g.id as goods_id, g.name as goods_name, g.image as goods_image, g.min_price as goods_price')
            ->where('v.status', MallVideo::STATUS_ON)
            ->where('v.audit_status', MallVideo::AUDIT_PASS)
            ->where('v.delete_time', 0);

        if (!empty($excludeIds)) {
            $query->whereNotIn('v.id', $excludeIds);
        }

        // exclude_ids 已经排除了前面加载的内容，这里必须始终取剩余结果的第一页。
        // 如果继续使用 page($page, $size)，排除记录后再次偏移会跳过尚未加载的内容。
        $lists = $query->orderRaw('RAND()')
            ->limit($size)
            ->select();

        $countQuery = Db::name('mall_video')
            ->where('status', MallVideo::STATUS_ON)
            ->where('audit_status', MallVideo::AUDIT_PASS)
            ->where('delete_time', 0);
        if (!empty($excludeIds)) {
            $countQuery->whereNotIn('id', $excludeIds);
        }
        $count = $countQuery->count();

        // 格式化：图片补全域名、标记已点赞
        $videoIds = array_column($lists, 'id');
        $likedIds = self::getLikedIds($videoIds, $userId);

        foreach ($lists as &$item) {
            $item['images'] = self::formatImages($item['images']);
            $item['cover_image'] = UrlServer::getFileUrl($item['cover_image']);
            $item['video_url'] = UrlServer::getFileUrl($item['video_url']);
            // 关联商品：未在售时置空，前端不渲染商品卡
            if (empty($item['goods_id'])) {
                $item['goods_id'] = 0;
                $item['goods_name'] = '';
                $item['goods_image'] = '';
                $item['goods_price'] = '';
            } else {
                $item['goods_image'] = UrlServer::getFileUrl($item['goods_image']);
            }
            $item['is_like'] = in_array($item['id'], $likedIds) ? 1 : 0;
        }
        unset($item);

        return [
            'list'      => $lists,
            'count'     => $count,
            'page_no'   => $page,
            'page_size' => $size,
            'more'      => $count > $size ? 1 : 0,
        ];
    }

    /**
     * 内容详情（播放数 +1）
     */
    public static function getDetail($id, $userId)
    {
        $detail = Db::name('mall_video')->alias('v')
            ->leftJoin('goods g', 'g.id = v.product_id AND g.del = 0 AND g.status = 1')
            ->field('v.id, v.type, v.title, v.content, v.video_url, v.cover_image, v.images,'
                . ' v.product_id, v.view_count, v.like_count, v.shop_id,'
                . ' g.id as goods_id, g.name as goods_name, g.image as goods_image, g.min_price as goods_price')
            ->where('v.id', $id)
            ->where('v.status', MallVideo::STATUS_ON)
            ->where('v.audit_status', MallVideo::AUDIT_PASS)
            ->where('v.delete_time', 0)
            ->find();

        if (empty($detail)) {
            return [];
        }

        // 播放数 +1
        Db::name('mall_video')->where('id', $id)->setInc('view_count');
        $detail['view_count'] += 1;

        $detail['images'] = self::formatImages($detail['images']);
        $detail['cover_image'] = UrlServer::getFileUrl($detail['cover_image']);
        $detail['video_url'] = UrlServer::getFileUrl($detail['video_url']);
        if (empty($detail['goods_id'])) {
            $detail['goods_id'] = 0;
            $detail['goods_name'] = '';
            $detail['goods_image'] = '';
            $detail['goods_price'] = '';
        } else {
            $detail['goods_image'] = UrlServer::getFileUrl($detail['goods_image']);
        }
        $detail['is_like'] = self::isLiked($id, $userId);

        return $detail;
    }

    /**
     * 点赞 / 取消点赞（事务）
     *  - 点赞：写点赞记录、like_count+1、自动收藏关联商品(source=1)；
     *          若该商品已是用户手动收藏(source=0)，保持 source 不动；
     *  - 取消：删点赞记录、like_count-1、仅取消 source=1 的自动收藏，绝不动手动收藏。
     */
    public static function toggleLike($videoId, $userId, $desired = null)
    {
        if (empty($userId)) {
            return ['code' => -1, 'msg' => '请先登录', 'is_liked' => 0];
        }

        $video = Db::name('mall_video')
            ->where('id', $videoId)
            ->where('status', MallVideo::STATUS_ON)
            ->where('audit_status', MallVideo::AUDIT_PASS)
            ->where('delete_time', 0)
            ->find();
        if (empty($video)) {
            return ['code' => 0, 'msg' => '内容不存在', 'is_liked' => 0];
        }

        // 前端传 is_liked 时按目标状态幂等处理；不传则保持原来的切换语义
        $desired = ($desired === null || $desired === '') ? null : ((int)$desired === 1 ? 1 : 0);

        Db::startTrans();
        try {
            // 锁内容行，串行化同一内容的点赞/取消，避免并发重复扣减
            Db::name('mall_video')->where('id', $videoId)->lock(true)->find();
            $like = MallVideoLike::where(['video_id' => $videoId, 'user_id' => $userId])->find();
            $currentCount = (int)Db::name('mall_video')->where('id', $videoId)->value('like_count');

            if ($desired === 1 && $like) {
                Db::commit();
                return ['code' => 1, 'msg' => '点赞成功', 'is_liked' => 1, 'like_count' => $currentCount];
            }
            if ($desired === 0 && empty($like)) {
                Db::commit();
                return ['code' => 1, 'msg' => '已取消点赞', 'is_liked' => 0, 'like_count' => $currentCount];
            }

            if ($like) {
                // 取消点赞：只有真正删除成功才扣减，且不允许扣成负数
                $deleted = MallVideoLike::where(['id' => $like['id']])->delete();
                if ($deleted) {
                    Db::name('mall_video')->where('id', $videoId)->where('like_count', '>', 0)->setDec('like_count');
                }
                // 仅取消云逛街自动收藏，保留手动收藏
                if (!empty($video['product_id'])) {
                    Db::name('goods_collect')
                        ->where(['user_id' => $userId, 'goods_id' => $video['product_id'], 'source' => MallVideo::COLLECT_SOURCE_AUTO])
                        ->delete();
                }
                Db::commit();
                return [
                    'code' => 1,
                    'msg' => '已取消点赞',
                    'is_liked' => 0,
                    'like_count' => (int)Db::name('mall_video')->where('id', $videoId)->value('like_count'),
                ];
            }

            // 点赞
            MallVideoLike::create([
                'video_id'    => $videoId,
                'user_id'     => $userId,
                'create_time' => time(),
            ]);
            Db::name('mall_video')->where('id', $videoId)->setInc('like_count');
            // 自动收藏关联商品：已存在手动收藏(source=0)则不动，否则写一条 source=1
            if (!empty($video['product_id'])) {
                $exists = Db::name('goods_collect')
                    ->where(['user_id' => $userId, 'goods_id' => $video['product_id']])
                    ->find();
                if (empty($exists)) {
                    Db::name('goods_collect')->insert([
                        'user_id'     => $userId,
                        'goods_id'    => $video['product_id'],
                        'create_time' => time(),
                        'source'      => MallVideo::COLLECT_SOURCE_AUTO,
                    ]);
                }
            }
            Db::commit();
            return [
                'code' => 1,
                'msg' => '点赞成功',
                'is_liked' => 1,
                'like_count' => (int)Db::name('mall_video')->where('id', $videoId)->value('like_count'),
            ];
        } catch (\Exception $e) {
            Db::rollback();
            // 并发点赞撞唯一索引：说明另一个请求已点赞成功，按成功返回
            if (strpos($e->getMessage(), 'Duplicate') !== false || strpos($e->getMessage(), '1062') !== false) {
                return [
                    'code' => 1,
                    'msg' => '点赞成功',
                    'is_liked' => 1,
                    'like_count' => (int)Db::name('mall_video')->where('id', $videoId)->value('like_count'),
                ];
            }
            return ['code' => 0, 'msg' => '操作失败，请重试', 'is_liked' => 0];
        }
    }

    /**
     * 图片 JSON 解析 + 域名补全
     */
    private static function formatImages($images)
    {
        if (empty($images)) {
            return [];
        }
        $arr = is_array($images) ? $images : json_decode($images, true);
        if (!is_array($arr)) {
            return [];
        }
        return array_map(function ($img) {
            return UrlServer::getFileUrl($img);
        }, array_values($arr));
    }

    private static function getLikedIds($videoIds, $userId)
    {
        if (empty($userId) || empty($videoIds)) {
            return [];
        }
        return MallVideoLike::where('user_id', $userId)
            ->whereIn('video_id', $videoIds)
            ->column('video_id');
    }

    private static function isLiked($videoId, $userId)
    {
        if (empty($userId)) {
            return 0;
        }
        return MallVideoLike::where(['video_id' => $videoId, 'user_id' => $userId])->count() ? 1 : 0;
    }
}
