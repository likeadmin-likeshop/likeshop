<template>
    <view class="store-list">
        <!-- #ifndef APP-PLUS -->
        <map
            v-if="mapCenter.latitude"
            style="width: 750rpx; height: 400rpx"
            show-location
            :latitude="mapCenter.latitude"
            :longitude="mapCenter.longitude"
            :markers="markers"
        />
        <!-- #endif -->
        <view v-if="locationFailed" class="location-tip">
            <text>未获取到你的位置，已展示全部门店</text>
            <text class="location-link" @tap="onOpenLocation">开启定位</text>
        </view>
        <view class="scroll">
            <scroll-view style="height: 100%" :scroll-y="true">
                <view class="lists">
                    <view
                        :class="[
                            'item',
                            'bg-white',
                            'row',
                            { 'item-disabled': !(item.business_status * 1) }
                        ]"
                        v-for="(item, index) in lists"
                        :key="index"
                        @tap="onSelect(item)"
                    >
                        <view class="flex1">
                            <view class="name mb20">
                                <text class="bold lg black">{{ item.name }}</text>
                                <text class="muted xs ml10">{{ item.distance }}</text>
                            </view>
                            <view class="address black xs mb20 row">
                                <image
                                    class="icon1"
                                    src="../../static/images/icon_shop.png"
                                ></image>
                                {{ item.shop_address }}
                            </view>
                            <view class="time black xs row">
                                <image
                                    class="icon1"
                                    src="../../static/images/icon_time.png"
                                ></image>
                                {{ item.business_start_time }} - {{ item.business_end_time }}
                            </view>
                        </view>
                        <view class="ml20 flexnone">
                            <image
                                class="icon2"
                                src="../../static/images/icon_call.png"
                                @tap.stop="onCall(item.mobile)"
                            ></image>
                        </view>
                    </view>
                </view>
                <loading-footer :status="loadingStatus" slotEmpty @refresh="getLists">
                    <view slot="empty" class="data-null column-center">
                        <image src="/static/images/address_null.png" class="img-null"></image>
                        <view class="muted xs">暂无门店～</view>
                    </view>
                </loading-footer>
            </scroll-view>
        </view>
    </view>
</template>

<script>
import { getStoreList } from '@/api/store'
import { loadingType } from '@/utils/type'
import { loadingFun } from '@/utils/tools'
export default {
    data() {
        return {
            loadingStatus: loadingType.LOADING,
            page: 1,
            lists: [],
            location: {},
            mapCenter: {},
            markers: [],
            locationFailed: false
        }
    },
    methods: {
        onCall(phone) {
            uni.makePhoneCall({
                phoneNumber: String(phone)
            })
        },
        getLocation() {
            return new Promise((resolve) => {
                uni.getLocation({
                    // #ifdef MP
                    type: 'gcj02',
                    // #endif
                    success: (res) => {
                        if (res && res.latitude && res.longitude) {
                            resolve({
                                latitude: res.latitude,
                                longitude: res.longitude
                            })
                        } else {
                            resolve(null)
                        }
                    },
                    fail: (error) => {
                        console.warn('getLocation fail:', error)
                        resolve(null)
                    }
                })
            })
        },
        async getAuthorize() {
            try {
                const setting = await new Promise((resolve) => {
                    uni.getSetting({
                        success: (res) => resolve(res),
                        fail: () => resolve(null)
                    })
                })
                const locationAuth =
                    setting && setting.authSetting
                        ? setting.authSetting['scope.userLocation']
                        : undefined

                // 只有用户明确拒绝过定位，才引导去设置页；否则设置页里可能没有“位置信息”选项
                if (locationAuth === false) {
                    const [modalError, modalRes] = await uni.showModal({
                        title: '位置权限已关闭',
                        content: '是否进入权限管理开启定位？'
                    })
                    if (!modalRes || !modalRes.confirm) {
                        return null
                    }
                    // #ifdef MP
                    const [openError, openRes] = await uni.openSetting()
                    if (openRes) {
                        return await this.getLocation()
                    }
                    // #endif
                } else {
                    this.$toast({
                        title: '未获取到位置，请检查定位权限'
                    })
                }
            } catch (error) {
                console.error('打开定位授权设置失败:', error)
                this.$toast({
                    title: '未获取到位置'
                })
            }
            return null
        },
        setLocation(location) {
            this.location = location
            this.mapCenter = location
            this.locationFailed = false
        },
        async initLocation() {
            const location = await this.getLocation()

            if (location) {
                this.setLocation(location)
            } else {
                this.locationFailed = true
            }
        },
        async onOpenLocation() {
            let location = await this.getLocation()

            // #ifdef MP-WEIXIN
            if (!location) {
                location = await this.getAuthorize()
            }
            // #endif

            if (location) {
                this.setLocation(location)
                this.page = 1
                this.loadingStatus = loadingType.LOADING
                this.getLists()
            }
        },
        getLists() {
            let { loadingStatus, page, lists } = this
            loadingFun(getStoreList, page, lists, loadingStatus, this.location).then((res) => {
                if (res) {
                    this.page = res.page
                    this.lists = res.dataList
                    this.loadingStatus = res.status
                    this.markers = this.lists.map((item) => {
                        return {
                            id: item.id,
                            latitude: Number(item.latitude),
                            longitude: Number(item.longitude),
                            iconPath: '../../static/images/icon_marker.png',
                            width: 34,
                            height: 34,
                            callout: {
                                content: item.name,
                                padding: 5,
                                borderRadius: 4,
                                fontSize: 13,
                                display: 'ALWAYS'
                            }
                        }
                    })

                    // 定位失败时用第一家门店作为地图中心，保证地图能正常展示
                    if (!this.mapCenter.latitude && this.lists.length) {
                        const first = this.lists[0]
                        if (first.latitude && first.longitude) {
                            this.mapCenter = {
                                latitude: Number(first.latitude),
                                longitude: Number(first.longitude)
                            }
                        }
                    }
                }
            }).catch((error) => {
                console.error('获取门店列表失败:', error)
                this.loadingStatus = loadingType.ERROR
            })
        },
        onSelect(info) {
            if (!(info.business_status * 1))
                return this.$toast({
                    title: '不在营业中'
                })
            // 选中门店
            uni.$emit('store', info)
            uni.navigateBack()
        }
    },
    async onLoad() {
        try {
            await this.initLocation()
        } catch (error) {
            console.error('获取定位失败:', error)
        }
        // 定位失败也要加载门店列表，避免页面一直停在“加载中”
        this.getLists()
    },
    onReachBottom: function () {
        this.getLists()
    }
}
</script>

<style lang="scss">
page {
    padding: 0;
    height: 100%;
}

.store-list {
    height: 100%;
    display: flex;
    flex-direction: column;

    .location-tip {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 16rpx 30rpx;
        background: #fff8e6;
        color: #8a5a00;
        font-size: 24rpx;

        .location-link {
            margin-left: 20rpx;
            color: #ff6b00;
            flex: none;
        }
    }

    .scroll {
        flex: 1;

        .lists {
            padding: 20rpx;

            .item {
                padding: 30rpx;
                border-radius: 14rpx;

                &:not(:last-of-type) {
                    margin-bottom: 20rpx;
                }

                &-disabled {
                    position: relative;

                    &::before {
                        z-index: 9;
                        position: absolute;
                        top: 0;
                        left: 0;
                        right: 0;
                        bottom: 0;
                        display: block;
                        content: '';
                        width: 100%;
                        height: 100%;
                        background-color: rgba(255, 255, 255, 0.5);
                    }
                }

                .icon1 {
                    width: 36rpx;
                    height: 36rpx;
                    margin-right: 10rpx;
                }

                .icon2 {
                    width: 60rpx;
                    height: 60rpx;
                    margin-right: 10rpx;
                }
            }
        }
    }
}
</style>
