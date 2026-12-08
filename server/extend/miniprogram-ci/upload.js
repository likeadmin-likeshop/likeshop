const ci = require('miniprogram-ci')
const { execSync } = require('child_process')
const fs = require('fs')
const os = require('os')
const path = require('path')

const data = JSON.parse(process.argv[2])
const action = data.action || 'upload'
const appid = data.appid || ''
const keyPath = data.keyPath || ''
let projectPath = data.projectPath || ''

// 记录自身 pid，后台「终止构建」和超时清理据此整组杀进程
if (data.pidFile) {
    try {
        fs.mkdirSync(path.dirname(data.pidFile), { recursive: true })
        fs.writeFileSync(data.pidFile, String(process.pid))
    } catch (e) { console.error('pid file write failed: ' + e.message) }
}

function resolveProjectPath(uniappDir, fallback) {
    const candidates = [
        path.join(uniappDir, 'unpackage', 'dist', 'build', 'mp-weixin'),
        path.join(uniappDir, 'dist', 'build', 'mp-weixin'),
        fallback || ''
    ]
    for (const c of candidates) {
        if (c && fs.existsSync(c)) return c
    }
    return candidates[1]
}

// 统计主包/总体积：主包 = 除 app.json 声明的分包目录之外的全部文件
function packageSize(dir) {
    let main = 0
    let total = 0
    let roots = []
    try {
        const appJson = JSON.parse(fs.readFileSync(path.join(dir, 'app.json'), 'utf8'))
        roots = (appJson.subPackages || []).map(p => p.root).filter(Boolean)
    } catch (e) { /* app.json 缺失时按主包算 */ }
    function inSubPackage(rel) {
        return roots.some(r => rel === r || rel.indexOf(r + '/') === 0)
    }
    function walk(d, rel) {
        for (const item of fs.readdirSync(d, { withFileTypes: true })) {
            const full = path.join(d, item.name)
            const next = rel ? rel + '/' + item.name : item.name
            if (item.isDirectory()) { walk(full, next); continue }
            const size = fs.statSync(full).size
            total += size
            if (!inSubPackage(next)) main += size
        }
    }
    walk(dir, '')
    return { main, total }
}

function fail(msg) {
    console.error(msg)
    console.log('__RESULT__' + JSON.stringify({ error: msg }))
    process.exit(1)
}


function minifyOutput(dir) {
    const { execSync } = require('child_process')
    const terserBin = path.resolve(__dirname, 'node_modules', '.bin', 'terser')
    let saved = 0
    function walk(d) {
        const items = fs.readdirSync(d, { withFileTypes: true })
        for (const item of items) {
            const full = path.join(d, item.name)
            if (item.isDirectory()) { walk(full); continue }
            if (!item.name.endsWith('.js')) continue
            try {
                const before = fs.statSync(full).size
                const tmp = full + '.tmp'
                execSync(`"${terserBin}" "${full}" -c drop_console=true,drop_debugger=true -m --ecma 5 -o "${tmp}"`, { timeout: 30000, stdio: 'pipe' })
                if (fs.existsSync(tmp)) {
                    const after = fs.statSync(tmp).size
                    if (after < before) {
                        fs.renameSync(tmp, full)
                        saved += before - after
                    } else {
                        fs.unlinkSync(tmp)
                    }
                }
            } catch (e) { /* skip files that can't be minified */ }
        }
    }
    walk(dir)
    return saved
}

function log(msg) {
    console.log('[' + new Date().toISOString() + '] ' + msg)
}

async function compressPngs(dir) {
    const sharp = require('sharp')
    let saved = 0
    async function walk(d) {
        const items = fs.readdirSync(d, { withFileTypes: true })
        for (const item of items) {
            const full = path.join(d, item.name)
            if (item.isDirectory()) { await walk(full); continue }
            if (!item.name.endsWith('.png')) continue
            try {
                const before = fs.statSync(full).size
                if (before < 5000) continue // skip small files
                const tmp = full + '.tmp.png'
                // 只做 palette 化 + 最高压缩级别，保持文件名与引用不变；
                // 不做 PNG 转 JPG 重命名，避免 js/wxml 里动态拼接的图片路径被改坏
                await sharp(full).png({ quality: 30, compressionLevel: 9, palette: true }).toFile(tmp)
                const after = fs.statSync(tmp).size
                if (after < before * 0.9) {
                    fs.unlinkSync(full)
                    fs.renameSync(tmp, full)
                    saved += before - after
                } else {
                    fs.unlinkSync(tmp)
                }
            } catch (e) { /* skip */ }
        }
    }
    await walk(dir)
    return saved
}

function minifyOtherFiles(dir) {
    let saved = 0
    function walk(d) {
        const items = fs.readdirSync(d, { withFileTypes: true })
        for (const item of items) {
            const full = path.join(d, item.name)
            if (item.isDirectory()) { walk(full); continue }
            try {
                const before = fs.statSync(full).size
                let content = fs.readFileSync(full, 'utf8')
                let minified = null
                if (item.name.endsWith('.wxss') || item.name.endsWith('.css')) {
                    minified = content.replace(/\/\*[\s\S]*?\*\//g, '').replace(/\s*([{}:;,>])\s*/g, '$1').replace(/;\s*}/g, '}').replace(/\n\s*/g, '')
                } else if (item.name.endsWith('.wxml')) {
                    minified = content.replace(/<!--[\s\S]*?-->/g, '').replace(/\n\s*/g, '').replace(/>\s+</g, '><')
                } else if (item.name.endsWith('.json') && item.name !== 'project.config.json') {
                    try { minified = JSON.stringify(JSON.parse(content)) } catch(e) {}
                }
                if (minified !== null && minified.length < content.length) {
                    fs.writeFileSync(full, minified)
                    saved += content.length - minified.length
                }
            } catch (e) { /* skip */ }
        }
    }
    walk(dir)
    return saved
}

async function main() {
    if (!appid) fail('appid is required')
    if (!keyPath || !fs.existsSync(keyPath)) fail('private key file not found: ' + keyPath)

    if (action === 'check') {
        // check action: ensure minimal project structure exists
        if (!fs.existsSync(projectPath)) {
            fs.mkdirSync(projectPath, { recursive: true })
            fs.writeFileSync(path.join(projectPath, 'project.config.json'),
                JSON.stringify({ compileType: 'miniprogram', appid }, null, 2))
        }
        log('validating key and IP whitelist...')
        const project = new ci.Project({
            appid, type: 'miniProgram', projectPath, privateKeyPath: keyPath,
            ignores: ['node_modules/**/*']
        })
        await project.attr()
        log('key validated')
        console.log('__RESULT__' + JSON.stringify({ ok: true }))
        return
    }

    const uniappDir = data.uniappDir

    if (action === 'build' || action === 'upload' || action === 'preview') {
        // Step 1: build (compile uniapp source)
        if (!uniappDir || !fs.existsSync(uniappDir)) {
            fail('uniapp directory not found: ' + uniappDir)
        }

        // Write .env.production with domain for compile-time injection
        const envContent = 'VUE_APP_BASE_API=\'' + (data.domain || '') + '\'\n'
        fs.writeFileSync(path.join(uniappDir, '.env.production'), envContent)
        log('domain injected: ' + (data.domain || ''))

        if (!fs.existsSync(path.join(uniappDir, 'node_modules', '@vue', 'cli-service'))) {
            fail('uni-app 编译依赖未安装，请先在 uniapp 目录执行 npm install')
        }

        log('building...')
        try {
            execSync('npm run build:mp-weixin', {
                stdio: 'inherit',
                cwd: uniappDir,
                timeout: 900000,
                env: {
                    ...process.env,
                    NODE_ENV: 'production',
                    // FPM 以 www-data 运行时无法写 /var/www/.npm（root 属主），
                    // 把 npm 缓存和 HOME 指到系统临时目录，避免 EACCES 直接构建失败
                    HOME: process.env.HOME && process.env.HOME !== '/var/www' ? process.env.HOME : os.tmpdir(),
                    npm_config_cache: path.join(os.tmpdir(), 'likeshop-npm-cache'),
                    npm_config_update_notifier: 'false'
                }
            })
        } catch (e) {
            fail('编译失败：' + (e.message || e))
        }
        log('build complete')

        projectPath = resolveProjectPath(uniappDir, data.projectPath)
        log('project path: ' + projectPath)

        // Post-build minification to reduce package size
        try {
            const saved = minifyOutput(projectPath)
            log('post-build minification saved ' + (saved / 1024).toFixed(0) + 'KB')
        } catch (e) {
            log('post-build minification skipped: ' + e.message)
        }

        // Compress PNG images
        try {
            const pngSaved = await compressPngs(projectPath)
            if (pngSaved > 0) log('PNG compression saved ' + (pngSaved / 1024).toFixed(0) + 'KB')
        } catch (e) { log('PNG compression skipped: ' + e.message) }

        // Minify WXSS/WXML/JSON
        try {
            const otherSaved = minifyOtherFiles(projectPath)
            if (otherSaved > 0) log('WXSS/WXML/JSON minification saved ' + (otherSaved / 1024).toFixed(0) + 'KB')
        } catch (e) { log('WXSS/WXML/JSON minification skipped: ' + e.message) }
    }

    if (!projectPath || !fs.existsSync(projectPath)) {
        fail('小程序编译产物不存在：' + projectPath)
    }

    // Step 2: ensure project.config.json exists and patch appid
    const pcPath = path.join(projectPath, 'project.config.json')
    let pc = {}
    if (fs.existsSync(pcPath)) {
        try { pc = JSON.parse(fs.readFileSync(pcPath, 'utf8')) } catch (e) { pc = {} }
    }
    pc.appid = appid
    pc.compileType = 'miniprogram'
    pc.projectname = pc.projectname || 'likeshop'
    pc.description = pc.description || 'LikeShop mini program'
    pc.miniprogramRoot = pc.miniprogramRoot || './'
    pc.setting = Object.assign({ urlCheck: false, es6: true, minified: true }, pc.setting || {})
    fs.writeFileSync(pcPath, JSON.stringify(pc, null, 2))
    log('appid patched: ' + appid)

    try {
        const size = packageSize(projectPath)
        log('包体积：主包 ' + (size.main / 1048576).toFixed(2) + 'MB，总计 ' + (size.total / 1048576).toFixed(2) + 'MB')
        if (size.main > 2 * 1048576) {
            log('警告：主包超过 2MB 限制，微信侧可能拒绝上传，请精简主包或将页面移入分包')
        }
    } catch (e) { log('包体积统计跳过: ' + e.message) }

    // Step 3: upload or preview
    const project = new ci.Project({
        appid, type: 'miniProgram', projectPath, privateKeyPath: keyPath,
        ignores: ['node_modules/**/*']
    })
    const options = {
        project,
        version: data.version || '1.0.0',
        desc: data.desc || '',
        setting: { es6: false, es7: false, minify: false },
        onProgressUpdate: console.log
    }

    // miniprogram-ci unrefs its compiler child process. Keep the parent alive
    // until upload/preview resolves so the result can be written.
    const keepAlive = setInterval(() => {}, 1000)
    try {
        if (action === 'preview') {
            log('generating preview qrcode...')
            const r = await ci.preview({
                ...options,
                qrcodeFormat: 'image',
                qrcodeOutputDest: data.qrcodeOutput || path.join(process.cwd(), 'preview.jpg')
            })
            log('preview qrcode saved to ' + (data.qrcodeOutput || ''))
            console.log('__RESULT__' + JSON.stringify({ ...r, qrcode: data.qrcodeOutput }))
        } else if (action === 'upload') {
            log('uploading to WeChat platform...')
            const r = await ci.upload(options)
            log('upload complete, version=' + (data.version || ''))
            console.log('__RESULT__' + JSON.stringify(r))
        }
    } finally {
        clearInterval(keepAlive)
    }
}

main().catch(err => {
    const msg = err && err.message ? err.message : String(err)
    fail(msg)
})
