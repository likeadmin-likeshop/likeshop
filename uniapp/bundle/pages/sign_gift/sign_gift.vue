<template>
    <view class="sign-page">
        <view class="sign-glow"></view>

        <!-- 顶部红色头图（自定义导航） -->
        <view class="sign-hero">
            <view class="status-holder" :style="{ height: statusBarHeight + 'px' }"></view>
            <view class="sign-nav">
                <view class="nav-back" hover-class="none" @click="goBack">
                    <view class="nav-back-icon"></view>
                </view>
                <!-- #ifdef MP-WEIXIN -->
                <view class="nav-capsule-space"></view>
                <!-- #endif -->
            </view>

            <view class="hero-body">
                <view class="hero-title">连续签到领好礼</view>
                <view class="hero-sub">{{ heroSub }}</view>
                <view class="hero-stub">
                    <text class="stub-txt">签到</text>
                    <view class="stub-dash"></view>
                </view>
            </view>
        </view>

        <view class="sign-main">
            <!-- 主卡：已连续签到 + 三档券 -->
            <view class="sign-card">
                <view class="stat-label">已连续签到</view>
                <view class="stat-num">
                    <text class="n">{{ signDays }}</text>
                    <text class="u">天</text>
                </view>

                <view class="coupons">
                    <view class="coupon-row">
                        <view class="cp" v-for="item in rewardList" :key="item.day">
                            <view class="cp-days">连续{{ item.day }}天</view>
                            <view class="cp-amt"><text class="cur">¥</text>{{ item.money }}</view>
                            <view class="cp-cond">{{ item.condition_text || ('满' + item.condition_money + '元可用') }}</view>
                            <view class="cp-extra" v-if="item.gift">＋ {{ item.gift }}</view>
                            <view class="cp-pill" :class="{ 'is-done': signDays >= item.day }">
                                {{ signDays >= item.day ? '已达成' : '待达成' }}
                            </view>
                        </view>
                    </view>
                </view>

                <button
                    class="sign-button"
                    :class="{ 'is-signed': todaySigned || signing || !activityOpen }"
                    @click="handleSign">
                    {{ !activityOpen ? '活动暂未开放' : (signing ? '签到中...' : (todaySigned ? '今日已签到' : '立即签到')) }}
                </button>

                <view class="sign-tip">{{ !activityOpen ? '活动暂未开放，敬请期待' : (todaySigned ? '明天记得按时来哦' : '每天签一次，别断了') }}</view>
                <navigator class="sign-link" url="/pages/user_coupon/user_coupon" hover-class="none">
                    查看我的优惠券 ›
                </navigator>
            </view>

            <!-- 小规则 -->
            <view class="section-card">
                <view class="section-title"><view class="section-bar"></view>小规则</view>
                <view class="rule-item" v-for="(item, index) in rules" :key="index">{{ item }}</view>
            </view>
        </view>

        <view class="page-footer">KEEP THE STREAK</view>
    </view>
</template>

<script>
import { getSignGiftInfo, signGift } from '@/api/sign.js'

export default {
    data() {
        return {
            loaded: false,
            signing: false,
            activityOpen: true,
            todaySigned: 0,
            todayCoupon: null,
            todayGift: '',
            signDays: 0,
            statusBarHeight: 20,
            rewardList: [
                { day: 3, money: 10, condition_money: 99, gift: '' },
                { day: 7, money: 30, condition_money: 199, gift: '' },
                { day: 15, money: 50, condition_money: 299, gift: '神秘好礼一份' }
            ],
            weekList: [],
            rules: [
                '每人每天限签 1 次，连续签到天数累计计算；',
                '若中途断签，连续天数将重新计算；',
                '达到指定天数后，优惠券自动发放到账户；',
                '券有效期为到账后 7 天，全场可用（特价除外）；',
                '每张券单笔订单限用 1 张，不可叠加；',
                '活动最终解释权归本店所有。'
            ]
        }
    },
    computed: {
        // 顶部副标题跟随后台配置的档位变化，如 "3 / 7 / 15 天解锁满减券"
        heroSub() {
            const days = (this.rewardList || []).map(item => item.day).filter(day => day)
            if (!days.length) return '连续签到，优惠券免费领'
            return `${days.join(' / ')} 天解锁满减券`
        }
    },
    onLoad() {
        try {
            const sys = uni.getSystemInfoSync()
            this.statusBarHeight = sys.statusBarHeight || 20
        } catch (e) {
            this.statusBarHeight = 20
        }
        this.refresh()
    },
    onShow() {
        if (this.loaded) this.refresh()
    },
    onPullDownRefresh() {
        this.refresh()
    },
    methods: {
        goBack() {
            const pages = getCurrentPages()
            if (pages.length > 1) {
                uni.navigateBack({ delta: 1 })
                return
            }
            uni.switchTab({ url: '/pages/index/index' })
        },
        refresh() {
            return getSignGiftInfo().then(res => {
                if (res.code !== 1) {
                    if (res.code === -1) {
                        uni.showToast({ title: '请先登录后再签到', icon: 'none' })
                    }
                    return
                }
                const data = res.data
                this.activityOpen = data.status === undefined ? true : data.status !== 0
                this.todaySigned = data.today_signed
                this.todayCoupon = data.today_coupon
                this.todayGift = data.today_gift
                this.signDays = data.sign_days
                this.rewardList = data.reward_list
                this.weekList = data.week_list
            }).catch(() => {
                uni.showToast({ title: '签到信息加载失败，请稍后重试', icon: 'none' })
            }).finally(() => {
                this.loaded = true
                uni.stopPullDownRefresh()
            })
        },
        handleSign() {
            if (this.signing || this.todaySigned) return
            if (!this.activityOpen) {
                uni.showToast({ title: '活动暂未开放，敬请期待', icon: 'none' })
                return
            }
            this.signing = true
            signGift().then(res => {
                if (res.code !== 1) {
                    this.refresh()
                    return
                }
                const data = res.data
                this.todaySigned = 1
                this.signDays = data.sign_days
                this.refresh()
                if (data.coupon) {
                    const giftText = data.gift ? `\n${data.gift}` : ''
                    uni.showModal({
                        title: '签到成功，奖励已到账',
                        content: `${data.coupon.condition_text}优惠券已放入您的卡包，到账后${data.coupon.valid_days || 7}天有效。${giftText}`,
                        confirmText: '查看优惠券',
                        cancelText: '知道了',
                        success: modal => {
                            if (modal.confirm) {
                                uni.navigateTo({ url: '/pages/user_coupon/user_coupon' })
                            }
                        }
                    })
                } else {
                    uni.showToast({ title: `签到成功，已连续${data.sign_days}天`, icon: 'none' })
                }
            }).catch(() => {
                uni.showToast({ title: '网络异常，请稍后重试', icon: 'none' })
            }).finally(() => {
                this.signing = false
            })
        }
    }
}
</script>

<style lang="scss" scoped>
/* 整页红底，卡片浮在上面 */
.sign-page {
    position: relative;
    min-height: 100vh;
    padding-bottom: 60rpx;
    background: linear-gradient(158deg, #ff7b5e 0%, #fb4b33 26%, #f63b2a 62%, #f23322 100%);
    overflow: hidden;
}
.sign-glow {
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 620rpx;
    background: radial-gradient(120% 70% at 12% 0%, rgba(255, 255, 255, 0.18) 0%, rgba(255, 255, 255, 0) 62%);
    pointer-events: none;
}

/* ===== 顶部 ===== */
.sign-hero {
    position: relative;
    z-index: 2;
    padding-bottom: 8rpx;
}
.status-holder {
    width: 100%;
}
.sign-nav {
    display: flex;
    align-items: center;
    justify-content: space-between;
    height: 88rpx;
    padding: 0 24rpx;
}
.nav-back {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 64rpx;
    height: 64rpx;
}
.nav-back-icon {
    width: 20rpx;
    height: 20rpx;
    border-left: 4rpx solid #ffffff;
    border-top: 4rpx solid #ffffff;
    transform: rotate(-45deg);
}
.nav-capsule-space {
    width: 180rpx;
    height: 64rpx;
}
.hero-body {
    position: relative;
    padding: 4rpx 40rpx 0;
}
.hero-title {
    display: inline-block;
    color: #ffffff;
    font-size: 52rpx;
    font-weight: 700;
    line-height: 1.22;
    letter-spacing: 1rpx;
    text-shadow: 0 4rpx 12rpx rgba(160, 30, 10, 0.18);
}
.hero-sub {
    margin-top: 20rpx;
    color: rgba(255, 255, 255, 0.92);
    font-size: 26rpx;
    letter-spacing: 1rpx;
}
/* 签到票券插画 */
.hero-stub {
    position: absolute;
    top: -4rpx;
    right: 36rpx;
    z-index: 1;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    width: 132rpx;
    height: 156rpx;
    border-radius: 14rpx;
    background: linear-gradient(150deg, #ffefb4 0%, #ffd873 58%, #fbc65c 100%);
    box-shadow: 0 14rpx 28rpx rgba(150, 30, 10, 0.28), inset 0 2rpx 0 rgba(255, 255, 255, 0.75);
    transform: rotate(11deg);
}
.hero-stub::before,
.hero-stub::after {
    position: absolute;
    top: 50%;
    width: 18rpx;
    height: 18rpx;
    margin-top: -9rpx;
    border-radius: 50%;
    background: #fa4b33;
    content: '';
}
.hero-stub::before {
    left: -9rpx;
}
.hero-stub::after {
    right: -9rpx;
}
.stub-txt {
    color: #d2482c;
    font-size: 30rpx;
    font-weight: 700;
    letter-spacing: 4rpx;
}
.stub-dash {
    width: 72rpx;
    margin-top: 16rpx;
    border-top: 3rpx dashed rgba(196, 108, 44, 0.65);
}

/* ===== 内容区 ===== */
.sign-main {
    position: relative;
    z-index: 3;
    margin-top: 52rpx;
    padding: 0 24rpx;
}

.sign-card,
.section-card {
    border-radius: 40rpx;
    background: #ffffff;
}
.sign-card {
    padding: 40rpx 32rpx 34rpx;
    box-shadow: 0 20rpx 44rpx rgba(138, 26, 10, 0.24);
}
.stat-label {
    color: #a2a2a2;
    font-size: 24rpx;
    letter-spacing: 1rpx;
}
.stat-num {
    display: flex;
    align-items: baseline;
    margin-top: 8rpx;
    color: #8e8e8e;
    font-size: 25rpx;
}
.stat-num .n {
    margin-right: 8rpx;
    color: #f6402c;
    font-size: 66rpx;
    font-weight: 700;
    line-height: 1.1;
    letter-spacing: -2rpx;
}
.stat-num .u {
    font-size: 25rpx;
    color: #8e8e8e;
}

/* 三档券 */
.coupons {
    width: 100%;
    margin-top: 32rpx;
}
.coupon-row {
    display: flex;
    width: 100%;
}
.cp {
    display: flex;
    flex-direction: column;
    align-items: center;
    flex: 1;
    min-width: 0;
    margin-right: 14rpx;
    padding: 22rpx 6rpx 20rpx;
    border: 2rpx solid #f7e6c9;
    border-radius: 18rpx;
    background: linear-gradient(180deg, #fffcf5 0%, #fdf3e2 100%);
}
.cp:last-child {
    margin-right: 0;
}
.cp-days {
    color: #6b4630;
    font-size: 23rpx;
    font-weight: 700;
    white-space: nowrap;
}
.cp-amt {
    display: flex;
    align-items: baseline;
    margin-top: 16rpx;
    color: #f6402c;
    font-size: 44rpx;
    font-weight: 700;
    line-height: 1;
    letter-spacing: -2rpx;
}
.cp-amt .cur {
    margin-right: 2rpx;
    font-size: 24rpx;
    font-weight: 700;
}
.cp-cond {
    margin-top: 16rpx;
    color: #a38d74;
    font-size: 19rpx;
    white-space: nowrap;
}
.cp-extra {
    margin-top: 2rpx;
    color: #a38d74;
    font-size: 18rpx;
    white-space: nowrap;
}
.cp-pill {
    margin-top: 20rpx;
    padding: 8rpx 18rpx;
    border-radius: 20rpx;
    background: #f2f0ed;
    color: #a9a39c;
    font-size: 18rpx;
    line-height: 1.2;
    white-space: nowrap;
}
.cp-pill.is-done {
    background: #fde9e7;
    color: #ee4738;
    font-weight: 600;
}

/* 按钮 */
.sign-button {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 100%;
    height: 84rpx;
    margin-top: 34rpx;
    border-radius: 44rpx;
    background: linear-gradient(90deg, #ff6a4d 0%, #f23322 100%);
    box-shadow: 0 12rpx 28rpx rgba(242, 51, 34, 0.26);
    color: #ffffff;
    font-size: 30rpx;
    font-weight: 700;
    line-height: 1;
    letter-spacing: 2rpx;
}
.sign-button::after {
    border: 0;
}
.sign-button.is-signed {
    background: linear-gradient(180deg, #fde9e7 0%, #fbdfdd 100%);
    box-shadow: none;
    color: #ee4738;
}
.sign-tip {
    margin-top: 22rpx;
    color: #9d9d9d;
    font-size: 23rpx;
    text-align: center;
}
.sign-link {
    margin-top: 14rpx;
    color: #ee4738;
    font-size: 24rpx;
    font-weight: 600;
    text-align: center;
}

/* 版块卡片 */
.section-card {
    margin-top: 26rpx;
    padding: 34rpx 30rpx 32rpx;
    box-shadow: 0 12rpx 32rpx rgba(138, 26, 10, 0.18);
}
.section-title {
    display: flex;
    align-items: center;
    color: #332f2b;
    font-size: 28rpx;
    font-weight: 700;
    letter-spacing: 2rpx;
}
.section-bar {
    width: 6rpx;
    height: 26rpx;
    margin-right: 14rpx;
    border-radius: 4rpx;
    background: linear-gradient(180deg, #ff7a5e, #ee4738);
}
.rule-item {
    position: relative;
    margin-top: 16rpx;
    padding-left: 22rpx;
    color: #7c7268;
    font-size: 23rpx;
    line-height: 42rpx;
}
.rule-item::before {
    position: absolute;
    top: 17rpx;
    left: 2rpx;
    width: 8rpx;
    height: 8rpx;
    border-radius: 50%;
    background: #f3a99a;
    content: '';
}

/* 底部标语 */
.page-footer {
    position: relative;
    z-index: 2;
    margin-top: 44rpx;
    color: rgba(255, 244, 240, 0.62);
    font-size: 22rpx;
    letter-spacing: 8rpx;
    text-align: center;
}
</style>
