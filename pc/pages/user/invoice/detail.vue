<template>
    <div class="invoice-detail bg-white">
        <div class="detail-hd flex row-between">
            <div class="lg">发票详情</div>
            <el-button size="small" @click="$router.back()">返回</el-button>
        </div>
        <el-form label-width="110px" class="m-t-20">
            <el-form-item label="订单号：">{{ detail.order_sn || '-' }}</el-form-item>
            <el-form-item label="发票类型：">{{ detail.invoice_type_text || '-' }}</el-form-item>
            <el-form-item label="抬头类型：">{{ detail.title_type_text || '-' }}</el-form-item>
            <el-form-item label="发票抬头：">{{ detail.title || '-' }}</el-form-item>
            <el-form-item label="税号：">{{ detail.tax_no || '-' }}</el-form-item>
            <el-form-item label="接收邮箱：">{{ detail.email || '-' }}</el-form-item>
            <el-form-item label="开票金额：">¥{{ detail.invoice_amount || '0.00' }}</el-form-item>
            <el-form-item label="状态：">{{ detail.status_text || '-' }}</el-form-item>
            <el-form-item label="审核备注：">{{ detail.audit_remark || '-' }}</el-form-item>
            <el-form-item label="发票号码：">{{ detail.invoice_no || '-' }}</el-form-item>
            <el-form-item label="发票文件：">
                <a v-if="detail.invoice_file" :href="detail.invoice_file" target="_blank">查看发票文件</a>
                <span v-else>-</span>
            </el-form-item>
            <el-form-item label="申请时间：">{{ detail.create_time || '-' }}</el-form-item>
            <el-form-item label="审核时间：">{{ detail.audit_time || '-' }}</el-form-item>
            <el-form-item label="开具时间：">{{ detail.issue_time || '-' }}</el-form-item>
        </el-form>
    </div>
</template>

<script>
export default {
    head() {
        return {
            title: this.$store.getters.headTitle,
            link: [
                {
                    rel: 'icon',
                    type: 'image/x-icon',
                    href: this.$store.getters.favicon
                }
            ]
        }
    },
    layout: "user_lauout",
    data() {
        return { detail: {} }
    },
    mounted() {
        this.load()
    },
    methods: {
        async load() {
            const { code, data } = await this.$get('invoice/detail', {
                params: { id: this.$route.query.id }
            })
            if (code == 1) this.detail = data
        }
    }
}
</script>

<style lang="scss" scoped>
.invoice-detail {
    padding: 14px 20px 30px;
    .detail-hd {
        padding-bottom: 14px;
        border-bottom: 1px solid #e5e5e5;
    }
}
</style>
