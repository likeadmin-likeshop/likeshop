<template>
    <view class="invoice-page" :class="themeName">
        <navbar title="申请发票"></navbar>
        <view class="contain">
            <view class="section">
                <view class="cell"><text class="label">订单号</text><text>{{ order.order_sn || '-' }}</text></view>
                <view class="cell"><text class="label">开票金额</text><text>¥{{ order.order_amount || '0.00' }}</text></view>
            </view>
            <view class="section">
                <view class="cell column">
                    <text class="label">发票类型</text>
                    <radio-group class="options" @change="form.invoice_type = Number($event.detail.value)">
                        <label class="option"><radio value="1" :checked="form.invoice_type == 1" />电子普票</label>
                        <label class="option"><radio value="2" :checked="form.invoice_type == 2" />专用发票</label>
                    </radio-group>
                </view>
                <view class="cell column">
                    <text class="label">抬头类型</text>
                    <radio-group class="options" @change="form.title_type = Number($event.detail.value)">
                        <label class="option"><radio value="1" :checked="form.title_type == 1" />个人</label>
                        <label class="option"><radio value="2" :checked="form.title_type == 2" />企业</label>
                    </radio-group>
                </view>
                <view class="cell"><text class="label">发票抬头</text><input v-model.trim="form.title" maxlength="120" placeholder="请输入发票抬头" /></view>
                <view class="cell" v-if="form.title_type == 2"><text class="label">税号</text><input v-model.trim="form.tax_no" maxlength="60" placeholder="请输入企业税号" /></view>
                <view class="cell"><text class="label">接收邮箱</text><input v-model.trim="form.email" maxlength="100" placeholder="用于接收电子发票" /></view>
            </view>
            <view class="submit primary" @tap="submit">提交申请</view>
        </view>
    </view>
</template>

<script>
import { getOrderDetail } from '@/api/order'
import { apiInvoiceApply } from '@/api/invoice'

export default {
    data() {
        return {
            orderId: '',
            order: {},
            submitting: false,
            form: { invoice_type: 1, title_type: 1, title: '', tax_no: '', email: '' }
        }
    },
    methods: {
        async getOrder() {
            const res = await getOrderDetail(this.orderId)
            if (res.code == 1) {
                this.order = res.data || {}
            } else {
                uni.showToast({ title: res.msg || '订单获取失败', icon: 'none' })
            }
        },
        async submit() {
            if (!this.form.title) return uni.showToast({ title: '请填写发票抬头', icon: 'none' })
            if (this.form.title_type == 2 && !this.form.tax_no) return uni.showToast({ title: '请填写企业税号', icon: 'none' })
            if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(this.form.email)) return uni.showToast({ title: '邮箱格式不正确', icon: 'none' })
            if (this.submitting) return
            this.submitting = true
            try {
                const res = await apiInvoiceApply({ order_id: this.orderId, ...this.form })
                if (res.code != 1) {
                    uni.showToast({ title: res.msg || '申请提交失败', icon: 'none' })
                    return
                }
                uni.showToast({ title: res.msg || '申请提交成功', icon: 'success' })
                setTimeout(() => uni.redirectTo({ url: '/bundle/pages/invoice_list/invoice_list' }), 500)
            } finally {
                this.submitting = false
            }
        }
    },
    onLoad(options) {
        if (!options.order_id) return uni.showToast({ title: '订单异常', icon: 'none' })
        this.orderId = options.order_id
        this.getOrder()
    }
}
</script>

<style lang="scss" scoped>
.invoice-page { min-height: 100vh; background: #f5f5f5; }
.contain { padding: 20rpx; }
.section { background: #fff; border-radius: 12rpx; margin-bottom: 20rpx; padding: 0 24rpx; }
.cell { display: flex; align-items: center; min-height: 92rpx; border-bottom: 1rpx solid #eee; font-size: 28rpx; }
.cell:last-child { border-bottom: 0; }
.cell.column { display: block; padding: 22rpx 0; }
.label { width: 160rpx; color: #999; flex-shrink: 0; }
.options { display: flex; margin-top: 18rpx; }
.option { margin-right: 42rpx; }
.submit { height: 88rpx; line-height: 88rpx; text-align: center; color: #fff; background: $ls-color-primary; border-radius: 44rpx; margin-top: 48rpx; font-size: 30rpx; }
</style>
