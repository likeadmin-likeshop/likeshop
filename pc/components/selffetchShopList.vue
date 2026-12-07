<template>
  <div class="address-list">
    <el-dialog title="更换地址" :visible.sync="showDialog" width="900px">
      <div class="list black infinite-list" v-infinite-scroll="loadShopList" style="overflow:auto">
        <div
          :class="['item mb16', { active: item.id == selectId }, { disabled:  !item.business_status }]"
          v-for="item in list"
          :key="item.id"
          @click="onSelectShop(item)"
        >
          <div>
            <span class="bold">{{ item.name }}</span>
            <span
              class="muted ml10 distance-link"
              title="查看门店地图位置"
              @click.stop="showMap(item)"
            >
              <i class="el-icon-position"></i>
              {{ item.distance }}
              <i class="el-icon-arrow-right"></i>
            </span>
          </div>

          <div class="lighter mt8">{{ item.shop_address }}</div>

          <div class="muted mt8">
            <i class="el-icon-time"></i>
            <span>{{ item.business_start_time + '-' + item.business_end_time }}</span>
          </div>
        </div>
      </div>
      
      <div slot="footer" class="dialog-footer">
        <el-button type="primary" @click="onConfirm">确认</el-button>
        <el-button @click="showDialog = false">取消</el-button>
      </div>
    </el-dialog>

    <!-- 门店位置地图（天地图）：自带遮罩，避免嵌套 el-dialog 的层级/动画问题 -->
    <div class="map-modal" v-show="mapVisible" @click.self="closeMap">
      <div class="map-modal-box">
        <div class="map-modal-hd">
          <span class="bold">门店位置</span>
          <i class="el-icon-close map-modal-close" @click="closeMap"></i>
        </div>
        <div class="map-box">
          <div id="pc-selffetch-map" class="tdt-map"></div>
          <div class="map-mask" v-if="mapLoading">
            <i class="el-icon-loading"></i> 地图加载中
          </div>
          <div class="map-mask error" v-if="mapError">{{ mapError }}</div>
        </div>
        <div class="map-shop" v-if="mapShop">
          <div>
            <span class="bold">{{ mapShop.name }}</span>
            <span class="muted ml10">{{ mapShop.distance }}</span>
          </div>
          <div class="lighter mt8">{{ mapShop.shop_address }}</div>
          <div class="muted mt8">
            <i class="el-icon-time"></i>
            <span>{{ mapShop.business_start_time + '-' + mapShop.business_end_time }}</span>
          </div>
        </div>
      </div>
    </div>
    <!-- <address-add v-model="showAddressAdd" :aid="editId" @success="getAddress" /> -->
  </div>
</template>

<script>
import { gcj02ToWgs84 } from "~/utils/coordinate";

export default {

  props: {
    value: {
      type: Boolean,
      default: false,
    },

    list: {
      type: Array,
      require: true,
    }
  },

  data() {
    return {
      showDialog: false,
      selectId: '',
      // 门店地图（天地图）
      mapVisible: false,
      mapLoading: false,
      mapError: '',
      mapShop: null,
      mapInstance: null,
      tdtKey: '',
      tdtScriptPromise: null,
    };
  },

  methods: {
    onConfirm() {
      const index = this.selectId;
      const shop = this.list.find(item => item.id === index)

      this.$emit("confirm", shop);
      this.showDialog = false;
    },

    onSelectShop(shop) {
      if (!(shop.business_status * 1)) return this.$message.error('不在营业中')
      this.selectId = shop.id
    },

    loadShopList() {
      console.log('Loading Shopping ...')
      this.$emit("load", this.selectId)
    },

    /**
     * 点击门店距离：打开天地图查看门店位置
     */
    async showMap(shop) {
      this.mapShop = shop
      this.mapError = ''
      this.mapVisible = true
      this.mapLoading = true
      try {
        const key = await this.ensureTdtKey()
        await this.loadTdtScript(key)
        this.mapLoading = false
        // 弹窗已打开时 @opened 不会再触发，这里直接初始化
        this.$nextTick(() => this.initMap())
      } catch (err) {
        this.mapLoading = false
        this.mapError = (err && err.message) || '地图加载失败'
      }
    },

    /**
     * 取后台配置的天地图浏览器端密钥
     */
    async ensureTdtKey() {
      if (this.tdtKey) return this.tdtKey
      const { code, data, msg } = await this.$get('selffetch_shop/getMapKey')
      if (code != 1) throw new Error(msg || '获取地图密钥失败')
      const key = data && data.tdt_map_key
      if (!key) throw new Error('后台未配置天地图密钥')
      this.tdtKey = key
      return key
    },

    /**
     * 动态加载天地图 JS API（只加载一次）
     */
    loadTdtScript(key) {
      if (typeof window === 'undefined') return Promise.reject(new Error('仅支持浏览器'))
      if (window.T && window.T.Map) return Promise.resolve()
      if (this.tdtScriptPromise) return this.tdtScriptPromise
      this.tdtScriptPromise = new Promise((resolve, reject) => {
        const script = document.createElement('script')
        script.type = 'text/javascript'
        script.src = `https://api.tianditu.gov.cn/api?v=4.0&tk=${key}`
        script.onload = () => resolve()
        script.onerror = () => {
          this.tdtScriptPromise = null
          reject(new Error('天地图脚本加载失败，请检查密钥或网络'))
        }
        document.head.appendChild(script)
      })
      return this.tdtScriptPromise
    },

    /**
     * 初始化地图：显示所有门店，当前门店居中并高亮
     * 系统坐标是 GCJ-02，天地图要 WGS84，显示前做一次转换
     */
    initMap() {
      if (typeof window === 'undefined' || !window.T || !this.mapVisible) return
      const el = document.getElementById('pc-selffetch-map')
      if (!el) return
      el.innerHTML = ''
      const target = this.mapShop || this.list[0]
      if (!target) return

      const toWgs = (shop) => gcj02ToWgs84(Number(shop.longitude), Number(shop.latitude))
      const center = toWgs(target)
      const map = new window.T.Map('pc-selffetch-map')
      map.centerAndZoom(new window.T.LngLat(center.lng, center.lat), 15)
      map.enableScrollWheelZoom()
      this.mapInstance = map

      this.list.forEach((shop) => {
        if (!shop.longitude || !shop.latitude) return
        const wgs = toWgs(shop)
        const lngLat = new window.T.LngLat(wgs.lng, wgs.lat)
        const marker = new window.T.Marker(lngLat)
        map.addOverLay(marker)

        // 门店名常显标签（放在标记下方，避免和上方信息气泡重叠）
        const label = new window.T.Label({
          text: shop.name,
          position: lngLat,
          offset: new window.T.Point(0, 12),
        })
        map.addOverLay(label)

        marker.addEventListener('click', () => {
          this.mapShop = shop
          map.centerAndZoom(lngLat, 16)
        })
      })

      // 当前门店位置气泡
      const info = new window.T.InfoWindow(
        `<div style="padding:4px 8px;font-size:13px;line-height:1.6">
           <div style="font-weight:600">${target.name}</div>
           <div style="color:#666">${target.shop_address || ''}</div>
         </div>`,
        { offset: new window.T.Point(0, -30) }
      )
      map.openInfoWindow(info, new window.T.LngLat(center.lng, center.lat))
    },

    destroyMap() {
      this.mapInstance = null
      const el = document.getElementById('pc-selffetch-map')
      if (el) el.innerHTML = ''
    },

    closeMap() {
      this.mapVisible = false
      this.destroyMap()
    },
  },

  watch: {
    value(val) {
      this.showDialog = val;
    },

    showDialog(val) {
      this.$emit("input", val);
    },

    list(data) {
      this.selectId = data?.[0]?.['id']
    }
  },

};
</script>

<style lang="scss" scoped>
.address-list {
  ::v-deep .el-dialog__body {
    height: 460px;
    overflow-y: auto;
  }
  .list {
    margin: 0 auto;
    width: 800px;
    .item {
      position: relative;
      cursor: pointer;
      padding: 16px 20px;
      height: 100px;
      padding-right: 150px;
      border: 1px solid $-color-border;
      border-radius: 2px;
      &.active {
        border-color: $-color-primary;
      }
      &.disabled {
        &::before {
          z-index: 9;
          position: absolute;
          top: 0;
          left: 0;
          right: 0;
          bottom: 0;
          display: block;
          content: "";
          width: 100%;
          height: 100%;
          background-color: rgba(255, 255, 255, .5);
        }
      }
      .oprate {
        position: absolute;
        right: 20px;
        bottom: 9px;
      }
    }
  }
  .dialog-footer {
    text-align: center;
    .el-button {
      width: 160px;
    }
  }
}

/* 门店距离：可点击查看地图 */
.distance-link {
  cursor: pointer;
  transition: color .2s;
  &:hover {
    color: $-color-primary;
  }
}

/* 门店地图弹层（不用 el-dialog，避免与门店弹窗嵌套时的层级/动画问题） */
.map-modal {
  position: fixed;
  top: 0;
  left: 0;
  right: 0;
  bottom: 0;
  z-index: 3000;
  display: flex;
  align-items: center;
  justify-content: center;
  background: rgba(0, 0, 0, .45);
}
.map-modal-box {
  width: 760px;
  padding: 20px;
  background: #fff;
  border-radius: 4px;
  box-shadow: 0 8px 30px rgba(0, 0, 0, .2);
}
.map-modal-hd {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 14px;
  font-size: 18px;
}
.map-modal-close {
  cursor: pointer;
  color: #909399;
  &:hover {
    color: $-color-primary;
  }
}

/* 天地图容器 */
.map-box {
  position: relative;
  width: 100%;
  height: 420px;
  border-radius: 2px;
  overflow: hidden;
  background: #f5f5f5;
}
.tdt-map {
  width: 100%;
  height: 100%;
  /* 天地图瓦片自带淡入动画，在弹层内可能停在 opacity:0，兜底显示 */
  ::v-deep img {
    opacity: 1 !important;
  }
}
.map-mask {
  position: absolute;
  top: 0;
  left: 0;
  right: 0;
  bottom: 0;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  background: rgba(255, 255, 255, .88);
  color: #666;
  font-size: 14px;
  &.error {
    color: #f56c6c;
  }
}
.map-shop {
  padding: 12px 4px 0;
}
</style>