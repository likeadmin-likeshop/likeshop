/**
 * 微信小程序编译入口：
 * - uni-app 2.x（vue-cli 4 / webpack 4）只能在 Node 12~22 下编译，Node 23+ 移除了 util.isRegExp 会直接报错
 * - 当前 Node 不在支持范围时，自动切换 nvm 中的兼容版本；也可用环境变量 MNP_BUILD_NODE 指定 node 路径
 * - Node 17+ 编译 webpack 4 需要 --openssl-legacy-provider
 */
const path = require('path')
const fs = require('fs')
const os = require('os')
const { spawnSync } = require('child_process')

const MIN_MAJOR = 12
const MAX_MAJOR = 22

function majorOf(bin) {
  const result = spawnSync(bin, ['-v'], { encoding: 'utf8' })
  if (result.status !== 0 || !result.stdout) return 0
  return parseInt(String(result.stdout).trim().replace(/^v/, '').split('.')[0], 10) || 0
}

// 查找可用的兼容 Node：优先 MNP_BUILD_NODE，其次 nvm 安装目录中版本最高的兼容版本
function findCompatibleNode() {
  const candidates = []
  if (process.env.MNP_BUILD_NODE) {
    candidates.push(process.env.MNP_BUILD_NODE)
  }
  const nvmDir = process.env.NVM_DIR || path.join(os.homedir(), '.nvm')
  const versionsDir = path.join(nvmDir, 'versions', 'node')
  if (fs.existsSync(versionsDir)) {
    fs.readdirSync(versionsDir)
      .map(function (name) {
        return { name: name, major: parseInt(String(name).replace(/^v/, '').split('.')[0], 10) || 0 }
      })
      .filter(function (item) { return item.major >= MIN_MAJOR && item.major <= MAX_MAJOR })
      .sort(function (a, b) { return b.major - a.major })
      .forEach(function (item) { candidates.push(path.join(versionsDir, item.name, 'bin', 'node')) })
  }
  for (let i = 0; i < candidates.length; i++) {
    if (!fs.existsSync(candidates[i])) continue
    const major = majorOf(candidates[i])
    if (major >= MIN_MAJOR && major <= MAX_MAJOR) return candidates[i]
  }
  return ''
}

const cwd = process.cwd()
const currentMajor = parseInt(process.versions.node.split('.')[0], 10)

if (currentMajor < MIN_MAJOR || currentMajor > MAX_MAJOR) {
  const nodeBin = findCompatibleNode()
  if (!nodeBin) {
    console.error('[mp-weixin] 当前 Node ' + process.version + ' 不受支持，请安装 Node ' + MIN_MAJOR + '~' + MAX_MAJOR + '，或用环境变量 MNP_BUILD_NODE 指定 node 路径')
    process.exit(1)
  }
  console.log('[mp-weixin] 当前 Node ' + process.version + ' 不兼容，改用 ' + nodeBin)
  const child = spawnSync(nodeBin, [__filename].concat(process.argv.slice(2)), {
    cwd: cwd,
    stdio: 'inherit',
    env: process.env
  })
  process.exit(child.status === null ? 1 : child.status)
}

const env = Object.assign({}, process.env, {
  NODE_ENV: 'production',
  UNI_PLATFORM: 'mp-weixin',
  UNI_CLI_CONTEXT: cwd,
  UNI_INPUT_DIR: cwd,
  UNI_OUTPUT_DIR: path.join(cwd, 'unpackage', 'dist', 'build', 'mp-weixin')
})

if (currentMajor >= 17) {
  env.NODE_OPTIONS = '--openssl-legacy-provider'
}

// 让 .bin 下脚本的 shebang（#!/usr/bin/env node）解析到当前这个 Node
env.PATH = path.dirname(process.execPath) + path.delimiter + (env.PATH || '')

const bin = path.join(
  cwd,
  'node_modules',
  '.bin',
  process.platform === 'win32' ? 'vue-cli-service.cmd' : 'vue-cli-service'
)

const result = spawnSync(bin, ['uni-build'], {
  cwd,
  env,
  stdio: 'inherit'
})

if (result.error) {
  console.error(result.error.message)
  process.exit(1)
}

process.exit(result.status === null ? 1 : result.status)
