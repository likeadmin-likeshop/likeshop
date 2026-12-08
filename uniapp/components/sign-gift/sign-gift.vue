<template>
    <view class="sign-gift" @click="goSign">
        <view class="sign-gift__header">
            <view class="sign-gift__heading">
                <view class="sign-gift__badge">每日福利</view>
                <view class="sign-gift__title">{{ title }}</view>
                <view class="sign-gift__subtitle">{{ subtitle }}</view>
            </view>
            <view class="sign-gift__action">
                <text>{{ actionText }}</text>
                <text class="sign-gift__arrow">›</text>
            </view>
        </view>

        <view class="sign-gift__rewards">
            <view class="sign-gift__reward" v-for="item in rewardList" :key="item.day">
                <view class="sign-gift__day">连续{{ item.day }}天</view>
                <view class="sign-gift__money"><text>¥</text>{{ item.money }}</view>
                <view class="sign-gift__condition">{{ item.condition_text || ('满' + item.condition_money + '元可用') }}</view>
                <view class="sign-gift__gift" v-if="item.gift">{{ item.gift }}</view>
            </view>
        </view>
        <view class="sign-gift__footer">每天限签1次 · 断签后连续天数重新计算 · 优惠券到账后7天有效</view>
    </view>
</template>

<script>
import { getSignGiftInfo } from '@/api/sign.js'
import Cache from '@/utils/cache'
import { TOKEN } from '@/config/cachekey'

export default {
    name: 'sign-gift',
    props: {
        title: {
            type: String,
            default: '连续签到，天天有礼'
        },
        subtitle: {
            type: String,
            default: '优惠券免费领，越签越划算！'
        }
    },
    data() {
        return {
            todaySigned: 0,
            signDays: 0,
            rewardList: [
                { day: 3, money: 10, condition_money: 99, gift: '' },
                { day: 7, money: 30, condition_money: 199, gift: '' },
                { day: 15, money: 50, condition_money: 299, gift: '神秘好礼一份' }
            ]
        }
    },
    computed: {
        actionText() {
            if (this.todaySigned) return '今日已签'
            return this.signDays > 0 ? `已连续${this.signDays}天` : '立即签到'
        }
    },
    mounted() {
        this.refresh()
    },
    methods: {
        refresh() {
            if (!Cache.get(TOKEN)) return Promise.resolve()
            return getSignGiftInfo().then(res => {
                if (res.code !== 1) return
                this.todaySigned = res.data.today_signed
                this.signDays = res.data.sign_days
                if (res.data.reward_list && res.data.reward_list.length) {
                    this.rewardList = res.data.reward_list
                }
            }).catch(() => {})
        },
        goSign() {
            uni.navigateTo({
                url: '/bundle/pages/sign_gift/sign_gift'
            })
        }
    }
}
</script>

<style lang="scss" scoped>
.sign-gift {
    margin: 24rpx;
    padding: 30rpx 26rpx 22rpx;
    overflow: hidden;
    border: 1rpx solid #ffe0c2;
    border-radius: 24rpx;
    background: linear-gradient(135deg, #fff9f2 0%, #fff1e4 100%);
    box-shadow: 0 12rpx 34rpx rgba(187, 92, 32, 0.08);
}
.sign-gift__header {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
}
.sign-gift__heading {
    flex: 1;
    min-width: 0;
}
.sign-gift__badge {
    display: inline-block;
    margin-bottom: 12rpx;
    padding: 4rpx 12rpx;
    border-radius: 6rpx;
    background: #ff6b35;
    color: #ffffff;
    font-size: 20rpx;
    line-height: 30rpx;
}
.sign-gift__title {
    color: #572b17;
    font-size: 34rpx;
    font-weight: 700;
    line-height: 48rpx;
}
.sign-gift__subtitle {
    margin-top: 4rpx;
    color: #a46743;
    font-size: 24rpx;
    line-height: 36rpx;
}
.sign-gift__action {
    display: flex;
    align-items: center;
    flex-shrink: 0;
    margin-top: 38rpx;
    padding: 10rpx 16rpx 10rpx 20rpx;
    border-radius: 32rpx;
    background: #ff6b35;
    color: #ffffff;
    font-size: 22rpx;
    line-height: 32rpx;
}
.sign-gift__arrow {
    margin-left: 6rpx;
    font-size: 30rpx;
    line-height: 28rpx;
}
.sign-gift__rewards {
    display: flex;
    margin-top: 26rpx;
}
.sign-gift__reward {
    position: relative;
    flex: 1;
    min-width: 0;
    margin-right: 14rpx;
    padding: 18rpx 6rpx 16rpx;
    border: 1rpx solid #ffe5ce;
    border-radius: 16rpx;
    background: rgba(255, 255, 255, 0.86);
    text-align: center;
}
.sign-gift__reward:last-child {
    margin-right: 0;
}
.sign-gift__day {
    color: #9a6648;
    font-size: 22rpx;
    line-height: 32rpx;
}
.sign-gift__money {
    margin-top: 4rpx;
    color: #f2552c;
    font-size: 40rpx;
    font-weight: 700;
    line-height: 52rpx;
}
.sign-gift__money text {
    margin-right: 2rpx;
    font-size: 22rpx;
    font-weight: 500;
}
.sign-gift__condition {
    color: #aa7b62;
    font-size: 20rpx;
    line-height: 30rpx;
}
.sign-gift__gift {
    margin-top: 4rpx;
    color: #e84d2a;
    font-size: 19rpx;
    line-height: 28rpx;
}
.sign-gift__footer {
    margin-top: 20rpx;
    color: #b0856d;
    font-size: 20rpx;
    line-height: 32rpx;
    text-align: center;
}
</style>
