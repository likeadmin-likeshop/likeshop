<template>
    <view class="invoice-page" :class="themeName">
        <navbar title="我的发票"></navbar>
        <view class="tabs">
            <view v-for="item in tabs" :key="item.value" :class="['tab', { active: status === item.value }]" @tap="changeStatus(item.value)">{{ item.label }}</view>
        </view>
        <view class="list">
            <view v-for="item in lists" :key="item.id" class="invoice-card" @tap="goDetail(item.id)">
                <view class="flex row-between"><text class="bold">订单 {{ item.order_sn }}</text><text :class="['status', 'status-' + item.status]">{{ item.status_text }}</text></view>
                <view class="m-t-20 muted">{{ item.title }} · {{ item.invoice_type_text }}</view>
                <view class="flex row-between m-t-20"><text>开票金额 ¥{{ item.invoice_amount }}</text><text class="muted">{{ item.create_time }}</text></view>
                <view class="flex row-end m-t-20" v-if="item.status == 1">
                    <view class="cancel" @tap.stop="cancel(item.id)">撤销申请</view>
                </view>
            </view>
            <u-empty v-if="!loading && !lists.length" text="暂无发票申请" />
        </view>
    </view>
</template>

<script>
import { apiInvoiceLists, apiInvoiceCancel } from '@/api/invoice'

export default {
    data() {
        return {
            status: '',
            lists: [],
            loading: false,
            tabs: [
                { label: '全部', value: '' },
                { label: '待审核', value: 1 },
                { label: '已通过', value: 2 },
                { label: '已驳回', value: 3 },
                { label: '已开具', value: 4 }
            ]
        }
    },
    methods: {
        async load() {
            this.loading = true
            try {
                const res = await apiInvoiceLists({ status: this.status, page_no: 1, page_size: 50 })
                if (res.code == 1) {
                    this.lists = (res.data && res.data.lists) || []
                } else {
                    uni.showToast({ title: res.msg || '发票列表获取失败', icon: 'none' })
                }
            } finally {
                this.loading = false
                uni.stopPullDownRefresh()
            }
        },
        changeStatus(value) {
            this.status = value
            this.load()
        },
        goDetail(id) {
            uni.navigateTo({ url: '/bundle/pages/invoice_detail/invoice_detail?id=' + id })
        },
        cancel(id) {
            uni.showModal({
                title: '温馨提示',
                content: '确定撤销这条发票申请吗？',
                success: async ({ confirm }) => {
                    if (!confirm) return
                    const res = await apiInvoiceCancel({ id })
                    if (res.code == 1) {
                        uni.showToast({ title: res.msg || '撤销成功', icon: 'success' })
                        this.load()
                    } else {
                        uni.showToast({ title: res.msg || '撤销失败', icon: 'none' })
                    }
                }
            })
        }
    },
    onShow() { this.load() },
    onPullDownRefresh() { this.load() }
}
</script>

<style lang="scss" scoped>
.invoice-page { min-height: 100vh; background: #f5f5f5; }
.tabs { display: flex; background: #fff; padding: 20rpx; }
.tab { flex: 1; text-align: center; font-size: 26rpx; color: #666; }
.tab.active { color: #fa2222; font-weight: 500; }
.list { padding: 20rpx; }
.invoice-card { background: #fff; border-radius: 12rpx; padding: 24rpx; margin-bottom: 20rpx; }
.status { font-size: 26rpx; }
.status-1 { color: #ff9900; }
.status-2 { color: #19be6b; }
.status-3 { color: #999; }
.status-4 { color: #2979ff; }
.cancel { border: 1rpx solid #ccc; border-radius: 30rpx; padding: 10rpx 28rpx; color: #666; }
</style>
