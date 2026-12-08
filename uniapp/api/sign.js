import request from '../utils/request'

// 连续签到领券主页（与原积分签到接口独立）
export function getSignGiftInfo() {
    return request.get('sign_gift/info')
}

// 每日签到
export function signGift() {
    return request.post('sign_gift/sign', {})
}
