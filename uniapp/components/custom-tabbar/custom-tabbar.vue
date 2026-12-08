<template>
    <view class="custom-tabbar">
        <!-- 占位，避免固定栏遮挡页面底部内容 -->
        <view v-if="showPlaceholder" class="tabbar-placeholder"></view>
        <view class="tabbar-bar" :style="{ paddingBottom: safeAreaBottom + 'px', backgroundColor: bgColor }">
            <view
                v-for="(item, index) in tabList"
                :key="index"
                class="tabbar-item"
                @tap="handleTap(item, index)"
            >
                <image
                    class="tabbar-icon"
                    :src="activeIndex === index ? resolveIcon(item, true) : resolveIcon(item, false)"
                    mode="aspectFit"
                ></image>
                <text
                    class="tabbar-text"
                    :style="{ color: activeIndex === index ? selectedColor : unSelectedColor }"
                >{{ item.name }}</text>
            </view>
        </view>
    </view>
</template>

<script>
import { mapGetters } from 'vuex'

// pages.json 中注册的 tabBar 页面才可以用 switchTab 跳转
const NATIVE_TAB_PAGES = [
    'pages/index/index',
    'pages/sort/sort',
    'pages/shop_cart/shop_cart',
    'pages/user/user'
]

// 后台未配置导航时的兜底数据
const DEFAULT_TAB_LIST = [
    { name: '首页', link: '/pages/index/index', un_selected_icon: '/static/images/tab_home.png', selected_icon: '/static/images/tab_home_s.png' },
    { name: '分类', link: '/pages/sort/sort', un_selected_icon: '/static/images/tab_sort.png', selected_icon: '/static/images/tab_sort_s.png' },
    { name: '购物车', link: '/pages/shop_cart/shop_cart', un_selected_icon: '/static/images/tab_cart.png', selected_icon: '/static/images/tab_cart_s.png' },
    { name: '我的', link: '/pages/user/user', un_selected_icon: '/static/images/tab_user.png', selected_icon: '/static/images/tab_user_s.png' }
]

const DEFAULT_ICONS = {
    '/pages/index/index': { normal: '/static/images/tab_home.png', active: '/static/images/tab_home_s.png' },
    '/pages/cloud_shop/cloud_shop': { normal: '/static/images/tab_sort.png', active: '/static/images/tab_sort_s.png' },
    '/pages/sort/sort': { normal: '/static/images/tab_sort.png', active: '/static/images/tab_sort_s.png' },
    '/pages/shop_cart/shop_cart': { normal: '/static/images/tab_cart.png', active: '/static/images/tab_cart_s.png' },
    '/pages/user/user': { normal: '/static/images/tab_user.png', active: '/static/images/tab_user_s.png' }
}

export default {
    name: 'custom-tabbar',
    props: {
        // 全屏页面（如云逛街）可关闭占位，由页面自行留出底部空间
        showPlaceholder: {
            type: Boolean,
            default: true
        }
    },
    data() {
        return {
            activeIndex: -1,
            safeAreaBottom: 0
        }
    },
    computed: {
        ...mapGetters(['appConfig']),
        tabList() {
            const menu = (this.appConfig && this.appConfig.navigation_menu) || []
            const valid = menu.filter((item) => item && item.name && this.normalizePath(item.link))
            return valid.length ? valid : DEFAULT_TAB_LIST
        },
        navigationSetting() {
            return (this.appConfig && this.appConfig.navigation_setting) || {}
        },
        unSelectedColor() {
            return this.navigationSetting.ust_color || '#666666'
        },
        selectedColor() {
            return this.navigationSetting.st_color || '#FF2C3C'
        },
        bgColor() {
            return '#FFFFFF'
        }
    },
    mounted() {
        // 原生 tabBar 与自定义栏同时存在会重叠，这里统一隐藏原生栏
        uni.hideTabBar({ animation: false })
        this.updateSafeArea()
        this.updateActive()
        // H5 直接打开深链时，mounted 阶段路由可能尚未就绪，补几次刷新保证高亮正确
        this.$nextTick(() => this.updateActive())
        setTimeout(() => this.updateActive(), 300)
        setTimeout(() => this.updateActive(), 900)
    },
    methods: {
        updateSafeArea() {
            try {
                const info = uni.getSystemInfoSync()
                const insets = info.safeAreaInsets || {}
                this.safeAreaBottom = insets.bottom || 0
            } catch (e) {
                this.safeAreaBottom = 0
            }
        },
        normalizePath(link) {
            if (!link) return ''
            let path = String(link).trim()
            if (/^https?:\/\//i.test(path)) return path
            path = path.split('?')[0]
            if (path.indexOf('/') !== 0) path = '/' + path
            return path
        },
        resolveIcon(item, active) {
            const remote = active ? item.selected_icon : item.un_selected_icon
            if (remote) return remote
            const path = this.normalizePath(item.link)
            const icons = DEFAULT_ICONS[path]
            if (icons) return active ? icons.active : icons.normal
            return active ? '/static/images/tab_home_s.png' : '/static/images/tab_home.png'
        },
        updateActive() {
            const pages = getCurrentPages()
            const current = pages.length ? pages[pages.length - 1].route : ''
            const index = this.tabList.findIndex((item) => this.normalizePath(item.link).replace(/^\//, '') === current)
            this.activeIndex = index
        },
        handleTap(item, index) {
            if (index === this.activeIndex) return
            const path = this.normalizePath(item.link)
            if (!path) return
            // 外链用 webview 打开
            if (/^https?:\/\//i.test(path)) {
                uni.navigateTo({ url: '/pages/webview/webview?url=' + encodeURIComponent(path) })
                return
            }
            const route = path.replace(/^\//, '')
            if (NATIVE_TAB_PAGES.indexOf(route) > -1) {
                uni.switchTab({
                    url: path,
                    fail: () => {
                        uni.navigateTo({ url: path })
                    }
                })
            } else {
                uni.navigateTo({
                    url: path,
                    fail: () => {
                        uni.reLaunch({ url: path })
                    }
                })
            }
        }
    }
}
</script>

<style lang="scss" scoped>
.custom-tabbar {
    width: 100%;
}
.tabbar-placeholder {
    width: 100%;
    height: calc(100rpx + env(safe-area-inset-bottom));
}
.tabbar-bar {
    position: fixed;
    left: 0;
    right: 0;
    bottom: 0;
    z-index: 999;
    display: flex;
    align-items: center;
    justify-content: space-around;
    height: 100rpx;
    box-sizing: content-box;
    border-top: 1rpx solid #f2f2f2;
}
.tabbar-item {
    flex: 1;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    height: 100rpx;
}
.tabbar-icon {
    width: 46rpx;
    height: 46rpx;
}
.tabbar-text {
    margin-top: 4rpx;
    font-size: 22rpx;
    line-height: 1.2;
    max-width: 120rpx;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
</style>
