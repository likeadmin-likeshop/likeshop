const path = require('path')
const moduleAlias = require('module-alias')

// uni-app CLI 的 vue-loader 依赖自带的 @vue/component-compiler-utils（含小程序渲染扩展）。
// 若解析到顶层标准版，模板产物会缺少 recyclableRender 声明导致编译报错。
moduleAlias.addAlias(
  '@vue/component-compiler-utils',
  path.resolve(__dirname, 'node_modules/@dcloudio/vue-cli-plugin-uni/packages/@vue/component-compiler-utils')
)

module.exports = {
  configureWebpack: {
    stats: {
      errorDetails: true
    }
  }
}
