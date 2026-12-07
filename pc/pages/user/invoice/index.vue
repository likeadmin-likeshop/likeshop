<template>
    <div class="user-invoice bg-white">
        <div class="flex row-between p-10">
            <div class="lg">我的发票</div>
            <el-select v-model="status" size="small" clearable placeholder="全部状态" @change="load(1)">
                <el-option v-for="(label, value) in statusMap" :key="value" :label="label" :value="Number(value)" />
            </el-select>
        </div>
        <el-table :data="lists" v-loading="loading">
            <el-table-column prop="order_sn" label="订单号" min-width="160" />
            <el-table-column prop="title" label="发票抬头" min-width="150" />
            <el-table-column prop="invoice_amount" label="开票金额" width="110" />
            <el-table-column prop="status_text" label="状态" width="100" />
            <el-table-column prop="create_time" label="申请时间" width="170" />
            <el-table-column label="操作" width="160">
                <template slot-scope="{ row }">
                    <el-button type="text" @click="$router.push('/user/invoice/detail?id=' + row.id)">详情</el-button>
                    <el-button v-if="row.status == 1" type="text" @click="cancel(row)">撤销</el-button>
                </template>
            </el-table-column>
        </el-table>
        <el-empty v-if="!loading && !lists.length" description="暂无发票申请" />
        <el-pagination
            v-if="count"
            class="m-t-20 row-center"
            background
            layout="prev, pager, next"
            :total="count"
            :page-size="10"
            @current-change="load"
        />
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
        return {
            status: '',
            lists: [],
            count: 0,
            loading: false,
            statusMap: { 1: '待审核', 2: '已通过', 3: '已驳回', 4: '已开具' }
        }
    },
    mounted() {
        this.load(1)
    },
    methods: {
        async load(page = 1) {
            this.loading = true
            try {
                const { code, data } = await this.$get('invoice/lists', {
                    params: { status: this.status, page_no: page, page_size: 10 }
                })
                if (code == 1) {
                    this.lists = data.lists || []
                    this.count = data.count || 0
                }
            } finally {
                this.loading = false
            }
        },
        cancel(row) {
            this.$confirm('确定撤销这条发票申请吗？', '温馨提示', {
                confirmButtonText: '确定',
                cancelButtonText: '取消'
            }).then(async () => {
                const { code, msg } = await this.$post('invoice/cancel', { id: row.id })
                if (code == 1) {
                    this.$message.success(msg)
                    this.load(1)
                }
            }).catch(() => {})
        }
    }
}
</script>

<style lang="scss" scoped>
.user-invoice {
    padding: 10px 10px 24px;
}
</style>
