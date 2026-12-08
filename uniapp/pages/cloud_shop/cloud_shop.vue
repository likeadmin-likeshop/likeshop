<template>
    <view class="cloud-shop">
        <swiper v-if="list.length" class="feed" vertical :current="cur" :duration="300" @change="onChange">
            <swiper-item v-for="(item, index) in list" :key="item.id">
                <view class="item">
                    <!-- 视频：仅当前±1渲染真实video，其余用封面占位；加载失败自动退回封面，避免整块黑屏 -->
                    <block v-if="item.type === 1">
                        <video v-if="Math.abs(index - cur) <= 1 && !item.videoBroken"
                            :id="'vid-' + item.id"
                            class="media"
                            :src="item.video_url"
                            :poster="item.cover_image"
                            :autoplay="index === cur"
                            :loop="true"
                            :controls="false"
                            object-fit="cover"
                            @error="onVideoError(item)"
                            @click="togglePlay(item)">
                        </video>
                        <image v-else class="media" :src="item.cover_image" mode="aspectFill"></image>
                    </block>

                    <!-- 图文：全屏，多图可左右切换 -->
                    <block v-else>
                        <swiper v-if="item.images && item.images.length > 1"
                            class="media"
                            :current="imgPage[item.id] || 0"
                            @change="(e) => onImgPage(item, e.detail.current)">
                            <swiper-item v-for="(im, ii) in item.images" :key="ii">
                                <image class="media" :src="im" mode="aspectFill"></image>
                            </swiper-item>
                        </swiper>
                        <image v-else class="media"
                            :src="(item.images && item.images[0]) || item.cover_image"
                            mode="aspectFill"></image>

                        <!-- 多图左右箭头 + 页码 -->
                        <template v-if="item.images && item.images.length > 1">
                            <view class="arrow arrow-l" @click="stepImg(item, -1)"><text>‹</text></view>
                            <view class="arrow arrow-r" @click="stepImg(item, 1)"><text>›</text></view>
                            <view class="img-num">{{ (imgPage[item.id] || 0) + 1 }} / {{ item.images.length }}</view>
                        </template>
                    </block>

                    <!-- 底部信息遮罩 -->
                    <view class="bottom">
                        <view class="title">{{ item.title }}</view>
                        <view class="content" v-if="item.content">{{ item.content }}</view>

                        <!-- 商品卡（半透明黑底） -->
                        <view class="goods" v-if="item.product_id && item.goods_id"
                            @click="goGoods(item.goods_id)">
                            <image class="g-img" :src="item.goods_image" mode="aspectFill"></image>
                            <view class="g-info">
                                <view class="g-name">{{ item.goods_name }}</view>
                                <view class="g-price">¥{{ item.goods_price }}</view>
                            </view>
                            <view class="g-btn">去购买</view>
                        </view>
                    </view>

                    <!-- 右侧操作栏 -->
                    <view class="side">
                        <view class="side-item" @click="onLike(item)">
                            <text class="like" :class="{ liked: isLiked(item) }">{{ isLiked(item) ? '♥' : '♡' }}</text>
                            <text class="num">{{ item.like_count || 0 }}</text>
                        </view>
                        <!-- 分享：打开分享面板，支持微信好友/朋友圈/复制链接/系统分享 -->
                        <view class="side-item">
                            <view class="share-btn" @click="openSharePanel">
                                <u-icon name="share" color="#ffffff" :size="52"></u-icon>
                                <text class="num">分享</text>
                            </view>
                        </view>
                    </view>
                </view>
            </swiper-item>
        </swiper>

        <!-- 顶部标题 -->
        <view class="topbar">
            <text class="topbar-title">云逛街</text>
        </view>

        <view v-if="loading && !list.length" class="tip">加载中...</view>

        <!-- 空/异常兜底：保证任何情况下都不是一片空白 -->
        <view v-if="!loading && !list.length" class="empty-panel">
            <view class="empty-icon">{{ loadError ? '⚠' : '◎' }}</view>
            <view class="empty-title">{{ loadError ? '内容加载失败' : '还没有内容' }}</view>
            <view class="empty-desc">{{ loadError ? '检查网络后重试一下' : '商家还没有发布内容，过会儿再来看看' }}</view>
            <view class="empty-btn" @click="reload">重新加载</view>
        </view>

        <custom-tabbar :show-placeholder="false" />

        <!-- 分享面板 -->
        <u-popup v-model="showSharePanel" mode="bottom" border-radius="24"
            :safe-area-inset-bottom="true" :mask-close-able="true">
            <view class="share-panel">
                <view class="share-panel__title">分享到</view>
                <view class="share-panel__grid">
                    <!-- 生成海报：保存图片后可发到任意平台 -->
                    <view class="share-panel__item" @click="generatePoster">
                        <image class="share-panel__icon" src="/static/images/icon_generate_poster.png" mode="aspectFit"></image>
                        <text class="share-panel__text">生成海报</text>
                    </view>

                    <!-- 微信好友 -->
                    <!-- #ifdef MP-WEIXIN -->
                    <button class="share-panel__item" open-type="share" hover-class="none"
                        @click="showSharePanel = false">
                        <image class="share-panel__icon" src="/static/images/icon_wechat.png" mode="aspectFit"></image>
                        <text class="share-panel__text">微信好友</text>
                    </button>
                    <!-- #endif -->
                    <!-- #ifdef APP-PLUS -->
                    <view class="share-panel__item" @click="shareApp('WXSceneSession')">
                        <image class="share-panel__icon" src="/static/images/icon_wechat.png" mode="aspectFit"></image>
                        <text class="share-panel__text">微信好友</text>
                    </view>
                    <!-- #endif -->
                    <!-- #ifdef APP-PLUS -->
                    <view class="share-panel__item" @click="shareApp('WXSceneTimeline')">
                        <image class="share-panel__icon" src="/static/images/icon_wechat.png" mode="aspectFit"></image>
                        <text class="share-panel__text">朋友圈</text>
                    </view>
                    <!-- #endif -->
                    <!-- 复制链接 -->
                    <view class="share-panel__item" @click="copyShareLink">
                        <view class="share-panel__icon share-panel__icon--round">
                            <u-icon name="attach" size="44" color="#666666"></u-icon>
                        </view>
                        <text class="share-panel__text">复制链接</text>
                    </view>

                    <!-- 更多：App 系统分享 / H5 非微信环境系统分享 -->
                    <!-- #ifdef APP-PLUS -->
                    <view class="share-panel__item" @click="shareSystem">
                        <view class="share-panel__icon share-panel__icon--round">
                            <u-icon name="share" size="44" color="#666666"></u-icon>
                        </view>
                        <text class="share-panel__text">更多</text>
                    </view>
                    <!-- #endif -->
                    <!-- #ifdef H5 -->
                    <view v-if="!isWeixinEnv" class="share-panel__item" @click="shareWeb">
                        <view class="share-panel__icon share-panel__icon--round">
                            <u-icon name="share" size="44" color="#666666"></u-icon>
                        </view>
                        <text class="share-panel__text">更多</text>
                    </view>
                    <!-- #endif -->
                </view>
                <!-- #ifdef MP-WEIXIN -->
                <view class="share-panel__tip">分享到朋友圈请点右上角“…”</view>
                <!-- #endif -->
                <!-- #ifdef H5 -->
                <view v-if="isWeixinEnv" class="share-panel__tip">分享给好友或朋友圈请点右上角“…”</view>
                <!-- #endif -->
                <view class="share-panel__cancel" @click="showSharePanel = false">取消</view>
            </view>
        </u-popup>

        <!-- 海报预览 -->
        <u-popup v-model="showPoster" mode="center" :closeable="true" :safe-area-inset-bottom="true">
            <view class="share-poster">
                <!-- #ifndef H5 -->
                <image class="share-poster__img" :src="posterImage" mode="widthFix"></image>
                <!-- #endif -->
                <!-- #ifdef H5 -->
                <img class="share-poster__img" :src="posterImage" />
                <!-- #endif -->
                <view class="share-poster__tip">长按图片可保存或分享</view>
                <!-- #ifndef H5 -->
                <button class="share-poster__save" hover-class="none" @click="savePoster">保存图片到相册</button>
                <!-- #endif -->
            </view>
        </u-popup>

        <!-- 离屏绘制海报 -->
        <cloud-share-poster v-if="enablePoster"
            :image="sharePosterImage"
            :title="sharePosterTitle"
            :desc="sharePosterDesc"
            :link="sharePosterLink"
            :qrcode="mnpQrcode"
            :avatar="sharePosterAvatar"
            :nickname="sharePosterNickname"
            @success="onPosterSuccess"
            @fail="onPosterFail" />
    </view>
</template>

<script>
import { getVideoDetail, getVideoList, toggleVideoLike } from '@/api/video'
import { getShareMnQrcode } from '@/api/app'
import { baseURL, basePath } from '@/config/app'
import { toLogin } from '@/utils/login'
import { isWeixinClient, strToParams } from '@/utils/tools'
import Cache from '@/utils/cache'
import CloudSharePoster from '@/components/cloud-share-poster/cloud-share-poster.vue'

const LIKED_KEY = 'cloud_mall_liked_ids'

export default {
    components: { CloudSharePoster },
    data() {
        return {
            list: [],
            cur: 0,
            page: 1,
            pageSize: 5,
            loading: false,
            noMore: false,
            excludeIds: [],
            imgPage: {},        // 每条图文当前图索引
            likedLocal: [],     // 本地已赞兜底
            hasLoaded: false,
            loadError: false,
            showSharePanel: false,
            showPoster: false,
            enablePoster: false,
            posterImage: '',
            mnpQrcode: ''
        }
    },
    computed: {
        // 当前内容
        curItem() {
            return this.list[this.cur] || null
        },
        // H5 是否在微信内（微信内走右上角菜单，站外走系统分享）
        isWeixinEnv() {
            // #ifdef H5
            return isWeixinClient()
            // #endif
            // #ifndef H5
            return false
            // #endif
        },
        sharePosterTitle() {
            return this.curItem ? this.getShareTitle(this.curItem) : ''
        },
        sharePosterImage() {
            return this.curItem ? this.getShareImage(this.curItem) : ''
        },
        sharePosterDesc() {
            return this.curItem ? (this.curItem.content || '').slice(0, 40) : ''
        },
        sharePosterLink() {
            return this.curItem ? this.getShareLink(this.curItem) : ''
        },
        sharePosterAvatar() {
            const userInfo = this.$store.getters.userInfo || {}
            return userInfo.avatar || '/static/images/icon_user.png'
        },
        sharePosterNickname() {
            const userInfo = this.$store.getters.userInfo || {}
            return userInfo.nickname || '好友'
        }
    },
    onLoad(options) {
        this.likedLocal = Cache.get(LIKED_KEY) || []
        this._reqSeq = 0
        // 分享卡片带 id 进来：首屏优先展示被分享的这条，后面接随机推荐
        this._shareId = this.getShareIdFromOptions(options)
        this._shareHandled = false
        if (this._shareId) {
            // 分享落地等详情返回前先显示加载中，避免闪一下空态
            this.loading = true
        } else {
            this.reload()
        }
    },
    onShow() {
        // #ifdef MP-WEIXIN
        // 显示右上角“分享到朋友圈”入口；页面内 button 只能分享给好友
        uni.showShareMenu({
            menus: ['shareAppMessage', 'shareTimeline']
        })
        // #endif
        // 分享落地：首次进入优先展示被分享的内容
        if (this._shareId && !this._shareHandled) {
            this._shareHandled = true
            this.loadShareVideo(this._shareId)
            return
        }
        // 每次切回页面随机拉一批新内容（重新进页面才能看到商家已删除的内容被移除）
        if (this.hasLoaded) this.reload()
    },
    onHide() {
        this.pauseCurrent()
    },
    onPullDownRefresh() {
        this.reload()
    },
    // 覆盖全局 mixin 的“分享首页”：转发当前正在看的一条（右上角胶囊菜单与页内分享按钮共用）
    onShareAppMessage() {
        const item = this.list[this.cur]
        const inviteCode = this.$store.getters.inviteCode
        const invite = inviteCode ? `&invite_code=${inviteCode}` : ''
        if (!item) {
            // 内容还没加载出来时兜底到云逛街列表页，不要跳回首页
            const shareInfo = Cache.get('shareInfo') || {}
            return {
                title: shareInfo.mnp_share_title || '云逛街',
                path: `/pages/cloud_shop/cloud_shop${invite ? `?invite_code=${inviteCode}` : ''}`,
                imageUrl: shareInfo.mnp_share_image || ''
            }
        }
        return {
            title: this.getShareTitle(item),
            path: `/pages/cloud_shop/cloud_shop?id=${item.id}${invite}`,
            imageUrl: this.getShareImage(item)
        }
    },
    // 朋友圈：单页模式打开时靠 query 定位到具体一条
    onShareTimeline() {
        const item = this.list[this.cur]
        if (!item) return {}
        const inviteCode = this.$store.getters.inviteCode
        return {
            title: this.getShareTitle(item),
            query: `id=${item.id}${inviteCode ? `&invite_code=${inviteCode}` : ''}`,
            imageUrl: this.getShareImage(item)
        }
    },
    methods: {
        // 全新拉取（随机）
        reload() {
            this._reqSeq = (this._reqSeq || 0) + 1
            this.page = 1
            this.noMore = false
            this.excludeIds = []
            this.cur = 0
            this.imgPage = {}
            this.loadError = false
            this.resetPosterState()
            // 先保留旧内容，等首页数据回来再整体替换；请求失败就不会把页面清空
            this._fresh = true
            this.loadData()
        },
        async loadData() {
            if (this.loading || this.noMore) {
                uni.stopPullDownRefresh()
                return
            }
            const seq = this._reqSeq
            this.loading = true
            try {
                const params = { page_no: this.page, page_size: this.pageSize }
                if (this.excludeIds.length) params.exclude_ids = this.excludeIds.join(',')
                const res = await getVideoList(params)
                // 请求期间用户已触发 reload，丢弃这批过期数据，避免列表错乱/重复
                if (seq !== this._reqSeq) return
                if (res && res.code === 1 && res.data && res.data.list) {
                    const newList = res.data.list
                    // 刷新场景：首页数据到手后再整体替换旧内容，避免中途出现空白页
                    if (this._fresh) {
                        this.list = []
                        this._fresh = false
                    }
                    if (!newList.length) {
                        this.noMore = true
                    } else {
                        // 合并本地点赞状态
                        newList.forEach(i => {
                            i.is_like = (i.is_like == 1 || this.likedLocal.includes(i.id)) ? 1 : 0
                        })
                        this.list = this.list.concat(newList)
                        this.excludeIds = this.excludeIds.concat(newList.map(i => i.id))
                        this.noMore = !res.data.more
                        this.page++
                        this.syncH5Share()
                    }
                } else {
                    this.loadError = true
                }
            } catch (e) {
                console.error('云逛街加载失败', e)
                if (seq === this._reqSeq) this.loadError = true
            } finally {
                if (seq === this._reqSeq) {
                    this.loading = false
                    this.hasLoaded = true
                }
                if (this.loadError && this.list.length) {
                    uni.showToast({ title: '刷新失败，请稍后重试', icon: 'none' })
                }
                uni.stopPullDownRefresh()
            }
        },
        // 分享落地：先拉被分享的内容置顶，后面接随机推荐保持沉浸感
        async loadShareVideo(id) {
            const seq = (this._reqSeq = (this._reqSeq || 0) + 1)
            this.loading = true
            this.loadError = false
            try {
                const res = await getVideoDetail({ id })
                if (seq !== this._reqSeq) return
                if (res && res.code === 1 && res.data && res.data.id) {
                    const detail = res.data
                    detail.is_like = (detail.is_like == 1 || this.likedLocal.includes(detail.id)) ? 1 : 0
                    this.list = [detail]
                    this.excludeIds = [detail.id]
                    this.page = 1
                    this.noMore = false
                    this.cur = 0
                    this.imgPage = {}
                    this.resetPosterState()
                    this.hasLoaded = true
                    this._fresh = false
                    this.loading = false
                    this.$nextTick(() => this.playOnly(0))
                    this.syncH5Share()
                    // 被分享内容后面继续拼接随机流
                    await this.loadData()
                    return
                }
                // 内容已删除/下架：回落到普通随机流
                this.loading = false
                this.reload()
            } catch (e) {
                console.error('分享内容加载失败', e)
                this.loading = false
                this.reload()
            } finally {
                if (seq === this._reqSeq) this.loading = false
            }
        },
        // 滑动切换
        onChange(e) {
            this.cur = e.detail.current
            this.playOnly(this.cur)
            this.syncH5Share()
            this.resetPosterState()
            // 滑到倒数第3条预加载下一页
            if (this.cur >= this.list.length - 3) this.loadData()
        },
        // 统一取视频上下文，节点未渲染时不要抛错
        getVideoCtx(id) {
            try {
                return uni.createVideoContext('vid-' + id, this)
            } catch (e) {
                return null
            }
        },
        playOnly(index) {
            this.list.forEach((it, i) => {
                if (it.type !== 1 || it.videoBroken) return
                const ctx = this.getVideoCtx(it.id)
                if (!ctx) return
                if (i === index) {
                    ctx.play && ctx.play()
                } else {
                    ctx.pause && ctx.pause()
                }
            })
        },
        pauseCurrent() {
            const it = this.list[this.cur]
            if (it && it.type === 1) {
                const ctx = this.getVideoCtx(it.id)
                if (ctx && ctx.pause) ctx.pause()
            }
        },
        togglePlay(item) {
            const ctx = this.getVideoCtx(item.id)
            if (!ctx) return
            // 通过播放/暂停状态切换：简单处理为点击暂停再点播放
            if (this._pausedId === item.id) {
                ctx.play && ctx.play()
                this._pausedId = 0
            } else {
                ctx.pause && ctx.pause()
                this._pausedId = item.id
            }
        },
        // 视频源不可用（被删除/地址失效/网络异常）时退回封面，避免整页黑屏
        onVideoError(item) {
            this.$set(item, 'videoBroken', true)
        },
        isLiked(item) {
            return item.is_like == 1 || this.likedLocal.includes(item.id)
        },
        async onLike(item) {
            // 未登录拦截
            const token = Cache.get('token') || (this.$store.getters.token)
            if (!token) {
                uni.showToast({ title: '请先登录', icon: 'none' })
                return toLogin()
            }
            const willLike = !this.isLiked(item)
            try {
                const res = await toggleVideoLike({ video_id: item.id, is_liked: willLike ? 1 : 0 })
                if (res && res.code === 1) {
                    const liked = res.data.is_liked == 1
                    item.is_like = liked ? 1 : 0
                    item.like_count = res.data.like_count !== undefined
                        ? res.data.like_count
                        : Math.max(0, (item.like_count || 0) + (liked ? 1 : -1))
                    // 本地兜底存储
                    if (liked && !this.likedLocal.includes(item.id)) {
                        this.likedLocal.push(item.id)
                    } else if (!liked) {
                        this.likedLocal = this.likedLocal.filter(id => id !== item.id)
                    }
                    Cache.set(LIKED_KEY, this.likedLocal)
                } else if (res && res.code === -1) {
                    toLogin()
                }
            } catch (e) {
                console.error('点赞失败', e)
            }
        },
        onImgPage(item, p) {
            this.$set(this.imgPage, item.id, p)
        },
        stepImg(item, dir) {
            const cur = this.imgPage[item.id] || 0
            const next = cur + dir
            if (next < 0 || next >= item.images.length) return
            this.$set(this.imgPage, item.id, next)
        },
        goGoods(goodsId) {
            uni.navigateTo({ url: `/pages/goods_details/goods_details?id=${goodsId}` })
        },
        // 打开分享面板
        openSharePanel() {
            if (!this.list[this.cur]) return
            this.showSharePanel = true
        },
        // 分享卡片 ?id= 与小程序码 scene 两种进入方式
        getShareIdFromOptions(options) {
            let id = Number(options && options.id) || 0
            // #ifdef MP-WEIXIN
            if (!id && options && options.scene) {
                try {
                    const scene = strToParams(decodeURIComponent(options.scene))
                    id = Number(scene.id) || 0
                } catch (e) {
                    id = 0
                }
            }
            // #endif
            return id
        },
        // 切换内容后清掉上一张海报的二维码和图片
        resetPosterState() {
            this.mnpQrcode = ''
            this.posterImage = ''
            this.enablePoster = false
            this.showPoster = false
        },
        // 生成当前内容的分享海报
        async generatePoster() {
            const item = this.list[this.cur]
            if (!item) return
            if (!this.getShareImage(item)) {
                uni.showToast({ title: '暂无封面，无法生成海报', icon: 'none' })
                return
            }
            this.showSharePanel = false
            // #ifdef MP-WEIXIN
            if (!this.mnpQrcode) {
                uni.showLoading({ title: '正在生成海报', mask: true })
                try {
                    const res = await getShareMnQrcode({
                        id: item.id,
                        url: 'pages/cloud_shop/cloud_shop',
                        type: 1
                    })
                    if (res && res.data && res.data.qr_code) {
                        this.mnpQrcode = String(res.data.qr_code).replace(/[\r\n]/g, '')
                    } else {
                        uni.hideLoading()
                        uni.showToast({ title: '海报生成失败', icon: 'none' })
                        return
                    }
                } catch (e) {
                    uni.hideLoading()
                    uni.showToast({ title: '海报生成失败', icon: 'none' })
                    return
                }
            } else {
                uni.showLoading({ title: '正在生成海报', mask: true })
            }
            // #endif
            // #ifdef H5 || APP-PLUS
            uni.showLoading({ title: '正在生成海报', mask: true })
            // #endif
            this.enablePoster = true
        },
        onPosterSuccess(path) {
            if (!path) {
                this.onPosterFail()
                return
            }
            this.posterImage = path
            this.enablePoster = false
            uni.hideLoading()
            this.showPoster = true
        },
        onPosterFail() {
            this.enablePoster = false
            uni.hideLoading()
            uni.showToast({ title: '海报生成失败', icon: 'none' })
        },
        savePoster() {
            // #ifndef H5
            uni.saveImageToPhotosAlbum({
                filePath: this.posterImage,
                success: () => {
                    this.showPoster = false
                    uni.showToast({ title: '保存成功', icon: 'success' })
                },
                fail: () => {
                    uni.showToast({ title: '保存失败，请检查相册权限', icon: 'none' })
                }
            })
            // #endif
            // #ifdef H5
            uni.showToast({ title: '请长按图片保存', icon: 'none' })
            // #endif
        },
        // App 调微信 SDK：好友 / 朋友圈
        shareApp(scene) {
            // #ifdef APP-PLUS
            const item = this.list[this.cur]
            if (!item) return
            uni.share({
                provider: 'weixin',
                scene: scene,
                type: 0,
                href: this.getShareLink(item),
                title: this.getShareTitle(item),
                summary: (item.content || '').slice(0, 30),
                imageUrl: this.getShareImage(item),
                success: () => {
                    this.showSharePanel = false
                },
                fail: (err) => {
                    uni.showToast({ title: (err && err.errMsg) || '分享失败', icon: 'none' })
                }
            })
            // #endif
        },
        // App 调系统分享面板：可发到任意已安装 App
        shareSystem() {
            // #ifdef APP-PLUS
            const item = this.list[this.cur]
            if (!item) return
            if (typeof uni.shareWithSystem !== 'function') {
                this.copyShareLink()
                return
            }
            uni.shareWithSystem({
                type: 'text',
                href: this.getShareLink(item),
                title: this.getShareTitle(item),
                summary: (item.content || '').slice(0, 80),
                imageUrl: this.getShareImage(item),
                success: () => {
                    this.showSharePanel = false
                },
                fail: () => {
                    this.copyShareLink()
                }
            })
            // #endif
        },
        // H5 站外：优先系统分享，不支持则复制链接
        shareWeb() {
            // #ifdef H5
            const item = this.list[this.cur]
            if (!item) return
            if (navigator.share) {
                navigator.share({
                    title: this.getShareTitle(item),
                    text: (item.content || '').slice(0, 30),
                    url: this.getShareLink(item)
                }).then(() => {
                    this.showSharePanel = false
                }).catch(() => {})
            } else {
                this.copyShareLink()
            }
            // #endif
        },
        copyShareLink() {
            const item = this.list[this.cur]
            if (!item) return
            uni.setClipboardData({
                data: this.getShareLink(item),
                success: () => {
                    this.showSharePanel = false
                    uni.showToast({ title: '链接已复制，可分享到任意平台', icon: 'none' })
                }
            })
        },
        getShareTitle(item) {
            const title = (item.title || '').trim()
            if (title) return title
            const content = (item.content || '').trim()
            if (content) return content.slice(0, 20)
            return '逛到一条不错的内容，分享给你'
        },
        getShareImage(item) {
            // 图文优先分享当前停留的那张图
            if (item.type !== 1 && item.images && item.images.length) {
                const idx = this.imgPage[item.id] || 0
                if (item.images[idx]) return item.images[idx]
            }
            return item.cover_image || (item.images && item.images[0]) || ''
        },
        // 分享链接（H5 地址，带内容 id 与邀请码；小程序/App 复制后也可打开）
        getShareLink(item) {
            if (!item) return ''
            const origin = String(baseURL || '').replace(/\/+$/, '')
            const query = [`id=${item.id}`]
            const inviteCode = this.$store.getters.inviteCode
            if (inviteCode) query.push(`invite_code=${inviteCode}`)
            return `${origin}${basePath}/pages/cloud_shop/cloud_shop?${query.join('&')}`
        },
        // H5 微信内：把 JSSDK 分享配置同步成当前内容（右上角“分享到朋友圈”走这里）
        syncH5Share() {
            // #ifdef H5
            const item = this.list[this.cur]
            if (!item || !isWeixinClient()) return
            this.wxShare({
                shareTitle: this.getShareTitle(item),
                shareLink: this.getShareLink(item),
                shareImage: this.getShareImage(item),
                shareDesc: (item.content || '').slice(0, 30)
            })
            // #endif
        }
    }
}
</script>

<style lang="scss" scoped>
.cloud-shop {
    position: relative;
    width: 100%;
    height: 100vh;
    background: #000;
    overflow: hidden;
}
.feed {
    width: 100%;
    height: 100%;
}
.item {
    position: relative;
    width: 100%;
    height: 100%;
}
.media {
    width: 100%;
    height: 100%;
}

.topbar {
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    z-index: 20;
    padding-top: env(safe-area-inset-top);
    height: 88rpx;
    display: flex;
    align-items: center;
    justify-content: center;
    background: linear-gradient(to bottom, rgba(0,0,0,.45), transparent);
    pointer-events: none;
}
.topbar-title {
    color: #fff;
    font-size: 32rpx;
    font-weight: 600;
    letter-spacing: 4rpx;
}

.bottom {
    position: absolute;
    left: 0;
    right: 120rpx;
    bottom: calc(100rpx + env(safe-area-inset-bottom));
    z-index: 10;
    padding: 24rpx 28rpx;
    padding-bottom: 28rpx;
    background: linear-gradient(to top, rgba(0,0,0,.65), transparent);
    color: #fff;
}
.title {
    font-size: 32rpx;
    font-weight: 600;
    margin-bottom: 10rpx;
}
.content {
    font-size: 26rpx;
    line-height: 1.5;
    color: rgba(255,255,255,.85);
    margin-bottom: 16rpx;
}

.goods {
    display: flex;
    align-items: center;
    background: rgba(20, 20, 20, .55);
    border: 1rpx solid rgba(255,255,255,.15);
    border-radius: 16rpx;
    padding: 14rpx;
    margin-top: 8rpx;
}
.g-img {
    width: 84rpx;
    height: 84rpx;
    border-radius: 10rpx;
    flex-shrink: 0;
    background: #333;
}
.g-info {
    flex: 1;
    margin: 0 16rpx;
    overflow: hidden;
}
.g-name {
    font-size: 26rpx;
    color: #fff;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.g-price {
    font-size: 30rpx;
    color: #ff2c3c;
    font-weight: 600;
    margin-top: 6rpx;
}
.g-btn {
    flex-shrink: 0;
    background: #ff2c3c;
    color: #fff;
    font-size: 24rpx;
    padding: 10rpx 22rpx;
    border-radius: 28rpx;
}

.side {
    position: absolute;
    right: 20rpx;
    bottom: calc(320rpx + env(safe-area-inset-bottom));
    z-index: 10;
    display: flex;
    flex-direction: column;
    align-items: center;
}
.side-item {
    display: flex;
    flex-direction: column;
    align-items: center;
    margin-bottom: 40rpx;
}
.like {
    font-size: 56rpx;
    color: #fff;
    &.liked { color: #ff2c3c; }
}
/* 分享按钮：重置小程序 button 默认样式 */
.share-btn {
    display: flex;
    flex-direction: column;
    align-items: center;
    padding: 0;
    margin: 0;
    background: transparent;
    line-height: 1;
    color: #fff;
    &::after {
        border: none;
    }
}

/* 分享面板 */
.share-panel {
    background: #fff;
    padding-bottom: env(safe-area-inset-bottom);
}
.share-panel__title {
    padding: 30rpx 0 10rpx;
    text-align: center;
    font-size: 28rpx;
    font-weight: 600;
    color: #333;
}
.share-panel__grid {
    display: flex;
    align-items: flex-start;
    padding: 20rpx 10rpx 10rpx;
}
.share-panel__item {
    flex: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
    align-items: center;
    padding: 20rpx 0;
    margin: 0;
    background: transparent;
    line-height: 1;
    font-size: inherit;
    color: inherit;
    &::after {
        border: none;
    }
}
.share-panel__icon {
    width: 88rpx;
    height: 88rpx;
}
.share-panel__icon--round {
    width: 88rpx;
    height: 88rpx;
    border-radius: 50%;
    background: #f5f5f5;
    display: flex;
    align-items: center;
    justify-content: center;
}
.share-panel__text {
    margin-top: 14rpx;
    font-size: 24rpx;
    line-height: 1.2;
    color: #333;
}
.share-panel__tip {
    padding: 0 32rpx 20rpx;
    text-align: center;
    font-size: 24rpx;
    line-height: 1.4;
    color: #999;
}
.share-panel__cancel {
    height: 98rpx;
    line-height: 98rpx;
    text-align: center;
    font-size: 30rpx;
    color: #666;
    background: #f7f7f7;
}

/* 分享海报 */
.share-poster {
    display: flex;
    flex-direction: column;
    align-items: center;
    padding: 20rpx;
}
.share-poster__img {
    width: 600rpx;
    border-radius: 12rpx;
}
.share-poster__tip {
    margin-top: 16rpx;
    font-size: 24rpx;
    color: #999;
}
.share-poster__save {
    width: 560rpx;
    height: 80rpx;
    line-height: 80rpx;
    margin-top: 20rpx;
    padding: 0;
    background: #ff2c3c;
    color: #fff;
    font-size: 28rpx;
    border-radius: 40rpx;
    &::after {
        border: none;
    }
}
.num {
    font-size: 22rpx;
    color: #fff;
    margin-top: 6rpx;
}

.arrow {
    position: absolute;
    top: 50%;
    transform: translateY(-50%);
    z-index: 10;
    width: 64rpx;
    height: 64rpx;
    border-radius: 50%;
    background: rgba(0,0,0,.35);
    display: flex;
    align-items: center;
    justify-content: center;
    color: #fff;
    font-size: 44rpx;
}
.arrow-l { left: 20rpx; }
.arrow-r { right: 20rpx; }
.img-num {
    position: absolute;
    bottom: 40rpx;
    left: 50%;
    transform: translateX(-50%);
    z-index: 10;
    color: #fff;
    font-size: 24rpx;
    background: rgba(0,0,0,.4);
    padding: 4rpx 18rpx;
    border-radius: 24rpx;
}

.tip {
    position: absolute;
    bottom: 120rpx;
    left: 0;
    right: 0;
    text-align: center;
    color: rgba(255,255,255,.6);
    font-size: 26rpx;
    z-index: 10;
}

/* 空态/异常态：居中卡片，保证页面不出现纯黑或纯白一片 */
.empty-panel {
    position: absolute;
    top: 50%;
    left: 50%;
    z-index: 30;
    width: 520rpx;
    transform: translate(-50%, -50%);
    display: flex;
    flex-direction: column;
    align-items: center;
    text-align: center;
}
.empty-icon {
    width: 120rpx;
    height: 120rpx;
    line-height: 120rpx;
    border-radius: 50%;
    background: rgba(255,255,255,.12);
    color: rgba(255,255,255,.85);
    font-size: 52rpx;
}
.empty-title {
    margin-top: 26rpx;
    color: #fff;
    font-size: 32rpx;
    font-weight: 600;
}
.empty-desc {
    margin-top: 12rpx;
    color: rgba(255,255,255,.6);
    font-size: 24rpx;
    line-height: 36rpx;
}
.empty-btn {
    margin-top: 36rpx;
    padding: 16rpx 52rpx;
    border-radius: 44rpx;
    background: #ff2c3c;
    color: #fff;
    font-size: 26rpx;
}
</style>
