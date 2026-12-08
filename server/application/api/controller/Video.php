<?php
// +----------------------------------------------------------------------
// | likeshop开源商城系统 - 云逛街用户端控制器
// +----------------------------------------------------------------------
namespace app\api\controller;

use app\api\logic\VideoLogic;

class Video extends ApiBase
{
    // 免登录接口：内容流列表、详情；点赞 like 需登录
    public $like_not_need_login = ['lists', 'detail'];

    /**
     * 内容流列表（视频+图文混排，随机返回）
     * exclude_ids: 已加载内容ID，逗号分隔，翻页时排除
     */
    public function lists()
    {
        $excludeRaw = trim($this->request->get('exclude_ids', ''));
        $excludeIds = [];
        if ($excludeRaw !== '') {
            $excludeIds = array_filter(array_map('intval', explode(',', $excludeRaw)));
        }

        $data = VideoLogic::getLists($this->page_no, $this->page_size, $excludeIds, $this->user_id);
        $this->_success('获取成功', $data);
    }

    /**
     * 内容详情
     */
    public function detail()
    {
        $id = (int)$this->request->get('id', 0);
        if (empty($id)) {
            $this->_error('参数错误');
        }
        $detail = VideoLogic::getDetail($id, $this->user_id);
        if (empty($detail)) {
            $this->_error('内容不存在');
        }
        $this->_success('获取成功', $detail);
    }

    /**
     * 点赞 / 取消点赞
     */
    public function like()
    {
        $videoId = (int)$this->request->post('video_id', 0);
        if (empty($videoId)) {
            $this->_error('参数错误');
        }
        // 可选：客户端传目标状态，弱网/连点时保证幂等；不传则按切换处理
        $desired = $this->request->post('is_liked', null);
        $result = VideoLogic::toggleLike($videoId, $this->user_id, $desired);
        if ($result['code'] != 1) {
            $this->_error($result['msg'], ['is_liked' => $result['is_liked']], $result['code']);
        }
        $this->_success($result['msg'], [
            'is_liked' => $result['is_liked'],
            'like_count' => $result['like_count'],
        ]);
    }
}
