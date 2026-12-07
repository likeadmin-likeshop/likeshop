/**
 * 坐标系转换公共工具
 *
 * 系统内部统一使用 GCJ-02（火星坐标系，腾讯地图与数据库经纬度均为该坐标系）。
 * 天地图只接受 WGS84（国测局规定，不可切换坐标系）。
 * 因此转换只在天地图的进出口各做一次：
 *   - 给天地图显示/请求前：GCJ-02 → WGS84（gcj02ToWgs84）
 *   - 天地图回传（地图事件、POI 列表、逆地理编码）后：WGS84 → GCJ-02（wgs84ToGcj02）
 * 系统其余地方（表单、发后端参数、存储坐标）一律保持 GCJ-02，禁止中途改写坐标系。
 */

const A = 6378245.0
// 偏心率平方（GCJ-02 标准常量）
const EE = 0.006693421622965943

/**
 * @description 是否在中国范围外（范围外不做偏移）
 */
const outOfChina = (lng, lat) => {
    return !(lng > 73.66 && lng < 135.05 && lat > 3.86 && lat < 53.55)
}

const transformLat = (x, y) => {
    let ret = -100.0 + 2.0 * x + 3.0 * y + 0.2 * y * y + 0.1 * x * y + 0.2 * Math.sqrt(Math.abs(x))
    ret += ((20.0 * Math.sin(6.0 * x * Math.PI) + 20.0 * Math.sin(2.0 * x * Math.PI)) * 2.0) / 3.0
    ret += ((20.0 * Math.sin(y * Math.PI) + 40.0 * Math.sin((y / 3.0) * Math.PI)) * 2.0) / 3.0
    ret += ((160.0 * Math.sin((y / 12.0) * Math.PI) + 320 * Math.sin((y * Math.PI) / 30.0)) * 2.0) / 3.0
    return ret
}

const transformLng = (x, y) => {
    let ret = 300.0 + x + 2.0 * y + 0.1 * x * x + 0.1 * x * y + 0.1 * Math.sqrt(Math.abs(x))
    ret += ((20.0 * Math.sin(6.0 * x * Math.PI) + 20.0 * Math.sin(2.0 * x * Math.PI)) * 2.0) / 3.0
    ret += ((20.0 * Math.sin(x * Math.PI) + 40.0 * Math.sin((x / 3.0) * Math.PI)) * 2.0) / 3.0
    ret += ((150.0 * Math.sin((x / 12.0) * Math.PI) + 300.0 * Math.sin((x / 30.0) * Math.PI)) * 2.0) / 3.0
    return ret
}

/**
 * @description 计算 GCJ-02 偏移量
 */
const coordDelta = (lng, lat) => {
    let dLat = transformLat(lng - 105.0, lat - 35.0)
    let dLng = transformLng(lng - 105.0, lat - 35.0)
    const radLat = (lat / 180.0) * Math.PI
    let magic = Math.sin(radLat)
    magic = 1 - EE * magic * magic
    const sqrtMagic = Math.sqrt(magic)
    dLat = (dLat * 180.0) / (((A * (1 - EE)) / (magic * sqrtMagic)) * Math.PI)
    dLng = (dLng * 180.0) / ((A / sqrtMagic) * Math.cos(radLat) * Math.PI)
    return { lng: dLng, lat: dLat }
}

/**
 * @description GCJ-02 转 WGS84（系统坐标 → 天地图坐标）
 */
export const gcj02ToWgs84 = (lng, lat) => {
    if (outOfChina(lng, lat)) {
        return { lng, lat }
    }
    const delta = coordDelta(lng, lat)
    return { lng: lng - delta.lng, lat: lat - delta.lat }
}

/**
 * @description WGS84 转 GCJ-02（天地图坐标 → 系统坐标）
 */
export const wgs84ToGcj02 = (lng, lat) => {
    if (outOfChina(lng, lat)) {
        return { lng, lat }
    }
    // 单次相加得到的是近似逆运算，往返误差约 1~2.5 米；迭代逼近可把误差降到厘米级
    let gcjLng = lng
    let gcjLat = lat
    for (let i = 0; i < 30; i++) {
        const delta = coordDelta(gcjLng, gcjLat)
        // 以当前估算值反算 WGS84，与目标值的偏差用于修正估算值
        const errLng = gcjLng - delta.lng - lng
        const errLat = gcjLat - delta.lat - lat
        gcjLng -= errLng
        gcjLat -= errLat
        if (Math.abs(errLng) < 1e-9 && Math.abs(errLat) < 1e-9) {
            break
        }
    }
    return { lng: gcjLng, lat: gcjLat }
}
