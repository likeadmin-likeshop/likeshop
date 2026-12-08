<template>
    <view>
        <l-painter
            css="width: 640rpx; padding-bottom: 35rpx; background-color: #ffffff; box-shadow: 0 20rpx 58rpx rgba(0,0,0,.15); border-radius: 10rpx;"
            isCanvasToTempFilePath @success="handleSuccess" @fail="handleFail"
            custom-style="position: fixed; left: 200%">
            <l-painter-view css="padding: 30rpx 40rpx 0 40rpx;">
                <l-painter-view css="display: inline-block; vertical-align: middle;">
                    <l-painter-image :src="avatar" css="width: 64rpx; height: 64rpx; border-radius: 50%; object-fit: cover;" />
                </l-painter-view>
                <l-painter-view css="display: inline-block; vertical-align: middle; margin-left: 16rpx; width: 460rpx;">
                    <l-painter-text :text="nicknameLine" css="color: #333333; font-size: 26rpx; line-clamp: 1;" />
                </l-painter-view>

                <l-painter-image :src="image"
                    css="width: 560rpx; height: 560rpx; margin-top: 24rpx; border-radius: 12rpx; object-fit: cover;" />

                <l-painter-text :text="title"
                    css="margin-top: 24rpx; color: #333333; font-size: 32rpx; font-weight: bold; line-height: 1.4em; line-clamp: 2; width: 560rpx;" />

                <l-painter-text v-if="desc" :text="desc"
                    css="margin-top: 12rpx; color: #999999; font-size: 24rpx; line-height: 1.4em; line-clamp: 2; width: 560rpx;" />

                <l-painter-view css="margin-top: 24rpx;">
                    <l-painter-view css="display: inline-block; vertical-align: middle; width: 360rpx;">
                        <l-painter-text text="长按识别二维码"
                            css="display: block; color: #999999; font-size: 22rpx;" />
                        <l-painter-text text="去云逛街看看"
                            css="display: block; margin-top: 8rpx; color: #FF2C3C; font-size: 26rpx;" />
                    </l-painter-view>
                    <l-painter-view css="display: inline-block; vertical-align: middle;">
                        <!-- #ifdef MP -->
                        <l-painter-image :src="qrcode" css="width: 168rpx; height: 168rpx;" />
                        <!-- #endif -->
                        <!-- #ifdef H5 || APP-PLUS -->
                        <l-painter-qrcode :text="link" css="width: 168rpx; height: 168rpx;" />
                        <!-- #endif -->
                    </l-painter-view>
                </l-painter-view>
            </l-painter-view>
        </l-painter>
    </view>
</template>

<script>
import lPainter from '@/components/lime-painter/components/l-painter/l-painter.vue'
import lPainterImage from '@/components/lime-painter/components/l-painter-image/l-painter-image.vue'
import lPainterText from '@/components/lime-painter/components/l-painter-text/l-painter-text.vue'
import lPainterView from '@/components/lime-painter/components/l-painter-view/l-painter-view.vue'
import lPainterQrcode from '@/components/lime-painter/components/l-painter-qrcode/l-painter-qrcode.vue'

export default {
    name: 'cloud-share-poster',
    components: {
        lPainter,
        lPainterImage,
        lPainterText,
        lPainterView,
        lPainterQrcode
    },
    props: {
        image: {
            type: String,
            default: ''
        },
        title: {
            type: String,
            default: ''
        },
        desc: {
            type: String,
            default: ''
        },
        link: {
            type: String,
            default: ''
        },
        qrcode: {
            type: String,
            default: ''
        },
        avatar: {
            type: String,
            default: '/static/images/icon_user.png'
        },
        nickname: {
            type: String,
            default: '好友'
        }
    },
    computed: {
        nicknameLine() {
            return `来自${this.nickname || '好友'}的分享`
        }
    },
    methods: {
        handleSuccess(val) {
            this.$emit('success', val)
        },
        handleFail() {
            this.$emit('fail')
        }
    }
}
</script>

<style></style>
