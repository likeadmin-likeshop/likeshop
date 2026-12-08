module.exports = {
  presets: [
    [
      '@vue/cli-plugin-babel/preset',
      {
        // core-js 的 DOMException polyfill 依赖宿主环境的原生 DOMException，
        // 而小程序构建时 mini-css-extract-plugin 会在 Node 中执行生成的样式模块，
        // 该环境没有 DOMException，会抛 "Cannot read properties of undefined (reading 'prototype')"。
        // 小程序运行环境本身支持 DOMException，这里排除即可。
        exclude: ['web.dom-exception.constructor', 'web.dom-exception.stack']
      }
    ]
  ]
}
