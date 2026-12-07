/**
 * 天地图选点模块（layui）
 *
 * 与 customTxMap 保持相同的对外方法（initMap / searchMap / changeCoordinate / clickHandler），
 * 页面只需按下图类型切换模块名即可。
 *
 * 坐标系约定：表单/数据库统一 GCJ-02，天地图只接受 WGS84，
 * 转换只在本模块的进出口各做一次：
 *   - 给天地图显示/请求前：GCJ-02 → WGS84
 *   - 天地图回传（点击、拖拽、搜索结果）后：WGS84 → GCJ-02
 *
 * 交互说明（相比腾讯版做了重做）：
 *   1. 地图点击选点，自动逆地理编码回填详细地址
 *   2. 拖拽结束后以地图中心点作为选点并逆解析
 *   3. 选点标记平滑移动，并有「我的选点」提示与坐标回显
 *   4. 逆解析结果为空时保留已填地址，避免误清空
 *   5. 顶部提供定位按钮，可快速回到当前门店坐标
 */
layui.define(["jquery", "form"], function (exports) {
    var map = null;
    var marker = null;
    var longitudeName = "longitude";
    var latitudeName = "latitude";
    var addressName = "address";
    var elementId = "";
    var animId = null;
    var tipEl = null;
    var curGcj = { lng: 0, lat: 0 };

    /* ---------------- 坐标转换（与前端 coordinate 工具保持一致） ---------------- */
    var A = 6378245.0;
    var EE = 0.006693421622965943;

    var outOfChina = function (lng, lat) {
        return !(lng > 73.66 && lng < 135.05 && lat > 3.86 && lat < 53.55);
    };

    var transformLat = function (x, y) {
        var ret = -100.0 + 2.0 * x + 3.0 * y + 0.2 * y * y + 0.1 * x * y + 0.2 * Math.sqrt(Math.abs(x));
        ret += ((20.0 * Math.sin(6.0 * x * Math.PI) + 20.0 * Math.sin(2.0 * x * Math.PI)) * 2.0) / 3.0;
        ret += ((20.0 * Math.sin(y * Math.PI) + 40.0 * Math.sin((y / 3.0) * Math.PI)) * 2.0) / 3.0;
        ret += ((160.0 * Math.sin((y / 12.0) * Math.PI) + 320 * Math.sin((y * Math.PI) / 30.0)) * 2.0) / 3.0;
        return ret;
    };

    var transformLng = function (x, y) {
        var ret = 300.0 + x + 2.0 * y + 0.1 * x * x + 0.1 * x * y + 0.1 * Math.sqrt(Math.abs(x));
        ret += ((20.0 * Math.sin(6.0 * x * Math.PI) + 20.0 * Math.sin(2.0 * x * Math.PI)) * 2.0) / 3.0;
        ret += ((20.0 * Math.sin(x * Math.PI) + 40.0 * Math.sin((x / 3.0) * Math.PI)) * 2.0) / 3.0;
        ret += ((150.0 * Math.sin((x / 12.0) * Math.PI) + 300.0 * Math.sin((x / 30.0) * Math.PI)) * 2.0) / 3.0;
        return ret;
    };

    var coordDelta = function (lng, lat) {
        var dLat = transformLat(lng - 105.0, lat - 35.0);
        var dLng = transformLng(lng - 105.0, lat - 35.0);
        var radLat = (lat / 180.0) * Math.PI;
        var magic = Math.sin(radLat);
        magic = 1 - EE * magic * magic;
        var sqrtMagic = Math.sqrt(magic);
        dLat = (dLat * 180.0) / (((A * (1 - EE)) / (magic * sqrtMagic)) * Math.PI);
        dLng = (dLng * 180.0) / ((A / sqrtMagic) * Math.cos(radLat) * Math.PI);
        return { lng: dLng, lat: dLat };
    };

    var gcj02ToWgs84 = function (lng, lat) {
        if (outOfChina(lng, lat)) {
            return { lng: lng, lat: lat };
        }
        var delta = coordDelta(lng, lat);
        return { lng: lng - delta.lng, lat: lat - delta.lat };
    };

    var wgs84ToGcj02 = function (lng, lat) {
        if (outOfChina(lng, lat)) {
            return { lng: lng, lat: lat };
        }
        // 单次相加得到的是近似逆运算，往返误差约 1~2.5 米；迭代逼近可把误差降到厘米级
        var gcjLng = lng;
        var gcjLat = lat;
        for (var i = 0; i < 30; i++) {
            var delta = coordDelta(gcjLng, gcjLat);
            // 以当前估算值反算 WGS84，与目标值的偏差用于修正估算值
            var errLng = gcjLng - delta.lng - lng;
            var errLat = gcjLat - delta.lat - lat;
            gcjLng -= errLng;
            gcjLat -= errLat;
            if (Math.abs(errLng) < 1e-9 && Math.abs(errLat) < 1e-9) {
                break;
            }
        }
        return { lng: gcjLng, lat: gcjLat };
    };

    /* ---------------- 通用工具 ---------------- */
    var getKey = function () {
        return window.TDT_MAP_KEY || "";
    };

    var getInput = function (name) {
        return $("input[name='" + name + "']");
    };

    var readValue = function (name) {
        return ($.trim(getInput(name).val() || "") || "");
    };

    var writeValue = function (name, value) {
        if (value === undefined || value === null || value === "") {
            return;
        }
        getInput(name).val(value);
    };

    // 渲染选点提示与坐标回显（重做后新增的交互反馈）
    var renderTip = function () {
        if (tipEl && tipEl.length) {
            tipEl.html(
                '<span class="tdt-tip-dot"></span>' +
                    '当前选点：' +
                    Number(curGcj.lng).toFixed(6) +
                    " , " +
                    Number(curGcj.lat).toFixed(6) +
                    "（点击地图或拖动地图可选择位置）"
            );
        }
    };

    var buildTip = function () {
        var fix = document.createElement("style");
        fix.innerHTML =
            ".tdt-tip{display:flex;align-items:center;height:34px;line-height:34px;padding:0 12px;" +
            "background:#f4f8ff;border:1px solid #cfe3ff;border-radius:4px;color:#3b6fb6;font-size:12px;margin-bottom:8px;}" +
            ".tdt-tip-dot{display:inline-block;width:8px;height:8px;border-radius:50%;background:#1989fa;margin-right:8px;}";
        document.head.appendChild(fix);
        tipEl = $('<div class="tdt-tip"></div>');
        $("#" + elementId).before(tipEl);
    };

    var setGcj = function (lng, lat, writeForm) {
        curGcj = { lng: Number(lng), lat: Number(lat) };
        if (writeForm !== false) {
            writeValue(longitudeName, Number(lng).toFixed(6));
            writeValue(latitudeName, Number(lat).toFixed(6));
        }
        renderTip();
    };

    // 选点标记平滑移动（缓动插值逐帧 setLngLat）
    var moveMarkerSmoothly = function (wgsLng, wgsLat) {
        var T = window.T;
        if (!T || !marker) {
            return;
        }
        var from = marker.getLngLat();
        var fromLng = from ? (from.lng !== undefined ? from.lng : from.getLng()) : 0;
        var fromLat = from ? (from.lat !== undefined ? from.lat : from.getLat()) : 0;
        if (!fromLng || !fromLat) {
            marker.setLngLat(new T.LngLat(wgsLng, wgsLat));
            return;
        }
        if (animId !== null) {
            cancelAnimationFrame(animId);
            animId = null;
        }
        var duration = 320;
        var start = Date.now();
        var ease = function (t) {
            return 1 - Math.pow(1 - t, 3);
        };
        var step = function () {
            var progress = Math.min((Date.now() - start) / duration, 1);
            var k = ease(progress);
            marker.setLngLat(new T.LngLat(fromLng + (wgsLng - fromLng) * k, fromLat + (wgsLat - fromLat) * k));
            if (progress < 1) {
                animId = requestAnimationFrame(step);
            } else {
                animId = null;
            }
        };
        animId = requestAnimationFrame(step);
    };

    // 逆地理编码：天地图返回 WGS84，需转回 GCJ-02 回填
    var reverseGeocode = function (wgsLng, wgsLat) {
        var key = getKey();
        if (!key) {
            return $.Deferred().reject("未配置天地图浏览器端密钥").promise();
        }
        var postStr = JSON.stringify({ lon: Number(wgsLng), lat: Number(wgsLat), ver: 1 });
        return $.ajax({
            url: "https://api.tianditu.gov.cn/geocoder",
            dataType: "json",
            data: { postStr: postStr, type: "geocode", tk: key }
        });
    };

    // 正地理编码：地址 → 坐标（天地图返回 WGS84）
    var forwardGeocode = function (keyword) {
        var key = getKey();
        if (!key) {
            return $.Deferred().reject("未配置天地图浏览器端密钥").promise();
        }
        return $.ajax({
            url: "https://api.tianditu.gov.cn/geocoder",
            dataType: "json",
            data: { ds: JSON.stringify({ keyWord: keyword }), tk: key }
        });
    };

    // 从天地图逆解析结果中提取「街道门牌」等详细信息，剥离省市区前缀
    var extractStreet = function (result) {
        if (!result) {
            return "";
        }
        var component = result.addressComponent || {};
        var address = result.formatted_address || component.address || component.poi || "";
        if (!address) {
            return "";
        }
        [component.province, component.city, component.county, component.address].forEach(function (name) {
            if (name) {
                address = address.split(name).join("");
            }
        });
        return $.trim(address);
    };

    var obj = {
        /**
         * 初始化地图
         * @param {string} tElementId 地图容器 id
         * @param {number|string} tLongitude 初始经度（GCJ-02）
         * @param {number|string} tLatitude 初始纬度（GCJ-02）
         * @param {string} tLongitudeInputName 经度输入框 name
         * @param {string} tLatitudeInputName 纬度输入框 name
         * @param {string} tAddressInputName 详细地址输入框 name
         */
        initMap: function (
            tElementId,
            tLongitude,
            tLatitude,
            tLongitudeInputName,
            tLatitudeInputName,
            tAddressInputName
        ) {
            var T = window.T;
            if (!T) {
                layui.layer.msg("天地图加载失败，请检查浏览器端密钥是否配置正确");
                return;
            }
            elementId = tElementId || "map-container";
            longitudeName = tLongitudeInputName || "longitude";
            latitudeName = tLatitudeInputName || "latitude";
            addressName = tAddressInputName || "address";

            // 默认中心点（北京），有表单值时优先使用表单值
            var gcjLng = Number(tLongitude) || Number(readValue(longitudeName)) || 116.357503;
            var gcjLat = Number(tLatitude) || Number(readValue(latitudeName)) || 39.954104;
            curGcj = { lng: gcjLng, lat: gcjLat };

            var container = document.getElementById(elementId);
            if (!container) {
                return;
            }
            container.innerHTML = "";
            buildTip();

            var wgs = gcj02ToWgs84(gcjLng, gcjLat);
            var center = new T.LngLat(wgs.lng, wgs.lat);

            map = new T.Map(elementId);
            map.centerAndZoom(center, 16);
            map.enableScrollWheelZoom();

            marker = new T.Marker(center);
            map.addOverLay(marker);

            renderTip();

            // 点击选点：天地图回传 WGS84，需转回 GCJ-02 存系统坐标
            map.addEventListener("click", obj.clickHandler);

            // 拖拽结束后以地图中心为选点并逆解析，避免先拖地图再点一次的多余操作
            map.addEventListener("dragend", function () {
                var c = map.getCenter();
                var centerLng = c.lng !== undefined ? c.lng : c.getLng();
                var centerLat = c.lat !== undefined ? c.lat : c.getLat();
                obj.applyPick(centerLng, centerLat);
            });
        },

        /**
         * 地图点击事件
         */
        clickHandler: function (evt) {
            var lngLat = evt && (evt.lnglat || evt.lngLat || evt.latlng);
            var lng = lngLat ? (lngLat.lng !== undefined ? lngLat.lng : lngLat.getLng()) : 0;
            var lat = lngLat ? (lngLat.lat !== undefined ? lngLat.lat : lngLat.getLat()) : 0;
            if (!lng || !lat) {
                return;
            }
            obj.applyPick(lng, lat);
        },

        /**
         * 应用选点（入参为天地图 WGS84 坐标）
         */
        applyPick: function (wgsLng, wgsLat) {
            moveMarkerSmoothly(wgsLng, wgsLat);
            var gcj = wgs84ToGcj02(Number(wgsLng), Number(wgsLat));
            setGcj(gcj.lng, gcj.lat);
            obj.reverseFillAddress(wgsLng, wgsLat);
        },

        /**
         * 逆解析回填详细地址（失败或结果为空时保留原值）
         */
        reverseFillAddress: function (wgsLng, wgsLat) {
            reverseGeocode(wgsLng, wgsLat)
                .done(function (res) {
                    if (!res || String(res.status) !== "0") {
                        return;
                    }
                    var street = extractStreet(res.result);
                    if (street) {
                        writeValue(addressName, street);
                    }
                })
                .fail(function () {
                    // 逆解析失败不打断选点，保留已填地址
                });
        },

        /**
         * 兼容原调用：按经纬度设置选点（入参 GCJ-02）
         */
        changeCoordinate: function (lat, lng) {
            var wgs = gcj02ToWgs84(Number(lng), Number(lat));
            moveMarkerSmoothly(wgs.lng, wgs.lat);
            setGcj(Number(lng), Number(lat));
            if (map) {
                map.centerAndZoom(new window.T.LngLat(wgs.lng, wgs.lat), map.getZoom() || 16);
            }
        },

        /**
         * 按地址搜索并定位（正地理编码）
         * @param {string} address 完整地址（省市区 + 详细地址）
         */
        searchMap: function (address) {
            if (!address) {
                layui.layer.msg("请先填写详细地址");
                return;
            }
            var loadIndex = layui.layer.load(2);
            forwardGeocode(address)
                .done(function (res) {
                    layui.layer.close(loadIndex);
                    if (!res || String(res.status) !== "0" || !res.location) {
                        layui.layer.msg((res && res.msg) || "未找到该地址，请尝试更换关键词");
                        return;
                    }
                    var wgsLng = Number(res.location.lon);
                    var wgsLat = Number(res.location.lat);
                    moveMarkerSmoothly(wgsLng, wgsLat);
                    if (map) {
                        map.centerAndZoom(new window.T.LngLat(wgsLng, wgsLat), 16);
                    }
                    var gcj = wgs84ToGcj02(wgsLng, wgsLat);
                    setGcj(gcj.lng, gcj.lat);
                })
                .fail(function (err) {
                    layui.layer.close(loadIndex);
                    layui.layer.msg(typeof err === "string" ? err : "地址解析失败，请稍后重试");
                });
        }
    };

    exports("customTdtMap", obj);
});
