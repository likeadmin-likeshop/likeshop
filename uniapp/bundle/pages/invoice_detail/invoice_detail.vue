<template>
    <view class="invoice-page" :class="themeName">
        <navbar title="发票详情"></navbar>
        <view class="contain">
            <view class="section">
                <view class="cell"><text class="label">订单号</text><text>{{ detail.order_sn || '-' }}</text></view>
                <view class="cell"><text class="label">发票类型</text><text>{{ detail.invoice_type_text || '-' }}</text></view>
                <view class="cell"><text class="label">抬头类型</text><text>{{ detail.title_type_text || '-' }}</text></view>
                <view class="cell"><text class="label">发票抬头</text><text>{{ detail.title || '-' }}</text></view>
                <view class="cell"><text class="label">税号</text><text>{{ detail.tax_no || '-' }}</text></view>
                <view class="cell"><text class="label">接收邮箱</text><text>{{ detail.email || '-' }}</text></view>
                <view class="cell"><text class="label">开票金额</text><text>¥{{ detail.invoice_amount || '0.00' }}</text></view>
                <view class="cell"><text class="label">状态</text><text>{{ detail.status_text || '-' }}</text></view>
                <view class="cell"><text class="label">审核备注</text><text>{{ detail.audit_remark || '-' }}</text></view>
                <view class="cell"><text class="label">发票号码</text><text>{{ detail.invoice_no || '-' }}</text></view>
                <view class="cell"><text class="label">申请时间</text><text>{{ detail.create_time || '-' }}</text></view>
                <view class="cell"><text class="label">审核时间</text><text>{{ detail.audit_time || '-' }}</text></view>
                <view class="cell"><text class="label">开具时间</text><text>{{ detail.issue_time || '-' }}</text></view>
            </view>
            <view class="file primary" v-if="detail.invoice_file" @tap="openFile">查看发票文件</view>
        </view>
    </view>
</template>

<script>
import { apiInvoiceDetail } from '@/api/invoice'

export default {
    data() {
        return { id: '', detail: {} }
    },
    methods: {
        async load() {
            const res = await apiInvoiceDetail({ id: this.id })
            if (res.code == 1) {
                this.detail = res.data || {}
            } else {
                uni.showToast({ title: res.msg || '发票详情获取失败', icon: 'none' })
            }
        },
        openFile() {
            // #ifdef H5
            window.open(this.detail.invoice_file)
            // #endif
            // #ifndef H5
            uni.downloadFile({
                url: this.detail.invoice_file,
                success: ({ tempFilePath }) => uni.openDocument({ filePath: tempFilePath, showMenu: true }),
                fail: () => uni.showToast({ title: '文件打开失败', icon: 'none' })
            })
            // #endif
        }
    },
    onLoad(options) {
        this.id = options.id
        this.load()
    }
}
</script>

<style lang="scss" scoped>
.invoice-page { min-height: 100vh; background: #f5f5f5; }
.contain { padding: 20rpx; }
.section { background: #fff; border-radius: 12rpx; padding: 0 24rpx; }
.cell { display: flex; align-items: center; min-height: 88rpx; border-bottom: 1rpx solid #eee; font-size: 27rpx; }
.cell:last-child { border-bottom: 0; }
.label { width: 160rpx; color: #999; flex-shrink: 0; }
.file { height: 84rpx; line-height: 84rpx; text-align: center; color: #fff; background: $ls-color-primary; border-radius: 42rpx; margin: 40rpx 0; }
</style>
