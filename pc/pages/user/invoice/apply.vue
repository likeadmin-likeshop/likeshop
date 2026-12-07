<template>
    <div class="invoice-apply bg-white">
        <div class="detail-hd lg">申请发票</div>
        <el-form ref="form" :model="form" :rules="rules" label-width="110px" class="m-t-20">
            <el-form-item label="订单号：">{{ order.order_sn || '-' }}</el-form-item>
            <el-form-item label="开票金额：">¥{{ order.order_amount || '0.00' }}</el-form-item>
            <el-form-item label="发票类型：" prop="invoice_type">
                <el-radio-group v-model="form.invoice_type">
                    <el-radio :label="1">电子普票</el-radio>
                    <el-radio :label="2">专用发票</el-radio>
                </el-radio-group>
            </el-form-item>
            <el-form-item label="抬头类型：" prop="title_type">
                <el-radio-group v-model="form.title_type">
                    <el-radio :label="1">个人</el-radio>
                    <el-radio :label="2">企业</el-radio>
                </el-radio-group>
            </el-form-item>
            <el-form-item label="发票抬头：" prop="title">
                <el-input v-model.trim="form.title" maxlength="120" placeholder="请输入发票抬头" style="width: 420px" />
            </el-form-item>
            <el-form-item v-if="form.title_type == 2" label="税号：" prop="tax_no">
                <el-input v-model.trim="form.tax_no" maxlength="60" placeholder="请输入企业税号" style="width: 420px" />
            </el-form-item>
            <el-form-item label="接收邮箱：" prop="email">
                <el-input v-model.trim="form.email" maxlength="100" placeholder="用于接收电子发票" style="width: 420px" />
            </el-form-item>
            <el-form-item>
                <el-button type="primary" :loading="submitting" @click="submit">提交申请</el-button>
                <el-button @click="$router.back()">返回</el-button>
            </el-form-item>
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
    async asyncData({ $get, query }) {
        const { code, data } = await $get('order/detail', { params: { id: query.order_id } })
        return code == 1 ? { order: data, orderId: query.order_id } : { order: {}, orderId: query.order_id }
    },
    data() {
        return {
            order: {},
            orderId: '',
            submitting: false,
            form: { invoice_type: 1, title_type: 1, title: '', tax_no: '', email: '' },
            rules: {
                invoice_type: [{ required: true, message: '请选择发票类型' }],
                title_type: [{ required: true, message: '请选择抬头类型' }],
                title: [{ required: true, message: '请填写发票抬头', trigger: 'blur' }],
                tax_no: [{
                    validator: (rule, value, callback) => {
                        if (this.form.title_type == 2 && !String(value || '').trim()) {
                            callback(new Error('请填写企业税号'))
                            return
                        }
                        callback()
                    },
                    trigger: 'blur'
                }],
                email: [
                    { required: true, message: '请填写接收邮箱', trigger: 'blur' },
                    { type: 'email', message: '邮箱格式不正确', trigger: 'blur' }
                ]
            }
        }
    },
    watch: {
        'form.title_type'(value) {
            if (value == 1) this.form.tax_no = ''
            this.$nextTick(() => this.$refs.form && this.$refs.form.clearValidate('tax_no'))
        }
    },
    methods: {
        submit() {
            this.$refs.form.validate(async valid => {
                if (!valid) return
                this.submitting = true
                try {
                    const { code, msg } = await this.$post('invoice/apply', {
                        order_id: this.orderId,
                        ...this.form
                    })
                    if (code == 1) {
                        this.$message.success(msg)
                        this.$router.replace('/user/invoice')
                    }
                } finally {
                    this.submitting = false
                }
            })
        }
    }
}
</script>

<style lang="scss" scoped>
.invoice-apply {
    padding: 14px 20px 30px;
    .detail-hd {
        padding-bottom: 14px;
        border-bottom: 1px solid #e5e5e5;
    }
}
</style>
