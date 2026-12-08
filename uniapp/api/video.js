import request from '@/utils/request'

// 内容流列表（视频+图文混排，随机返回）
export function getVideoList(data) {
    return request.get('video/lists', {
        params: data
    })
}

// 内容详情
export function getVideoDetail(data) {
    return request.get('video/detail', {
        params: data
    })
}

// 点赞/取消点赞
export function toggleVideoLike(data) {
    return request.post('video/like', data)
}
