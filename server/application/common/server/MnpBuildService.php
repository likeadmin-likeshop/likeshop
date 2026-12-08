<?php
namespace app\common\server;

use think\Db;
use Exception;

class MnpBuildService
{
    // 单次构建任务最长执行时间（秒）
    const TASK_TIMEOUT = 900;

    private static function serverDir()
    {
        return dirname(dirname(dirname(__DIR__)));
    }

    public static function baseDir()
    {
        return app()->getRuntimePath() . 'mnp_ci' . DIRECTORY_SEPARATOR;
    }

    public static function keyPath()
    {
        // 密钥不放在 runtime 下：runtime 属于可被清理的运行时目录，
        // 清缓存/清盘操作会把密钥一起删掉导致任务失败；改存 miniprogram-ci 扩展目录（参考实现同款做法）
        return self::serverDir() . DIRECTORY_SEPARATOR . 'extend' . DIRECTORY_SEPARATOR
            . 'miniprogram-ci' . DIRECTORY_SEPARATOR . 'private.key';
    }

    public static function logDir()
    {
        return self::baseDir() . 'logs' . DIRECTORY_SEPARATOR;
    }

    public static function qrcodeDir()
    {
        return self::baseDir() . 'qrcode' . DIRECTORY_SEPARATOR;
    }

    public static function pidDir()
    {
        return self::baseDir() . 'pids' . DIRECTORY_SEPARATOR;
    }

    public static function lockPath()
    {
        return self::baseDir() . 'build.lock';
    }

    public static function ensureDirs()
    {
        foreach ([self::baseDir(), self::logDir(), self::qrcodeDir(), self::pidDir()] as $dir) {
            if (!is_dir($dir)) mkdir($dir, 0700, true);
        }
    }

    public static function hasKey()
    {
        return is_file(self::keyPath());
    }

    public static function saveKey($content)
    {
        if (strlen($content) > 8192) throw new Exception('密钥文件过大');
        if (strpos($content, '-----BEGIN') === false || strpos($content, 'PRIVATE KEY-----') === false) {
            throw new Exception('密钥文件格式错误');
        }
        self::ensureDirs();
        file_put_contents(self::keyPath(), $content);
        chmod(self::keyPath(), 0600);
        ConfigServer::set('mnp', 'ci_key_uploaded_at', time());
    }

    public static function deleteKey()
    {
        if (is_file(self::keyPath())) unlink(self::keyPath());
        ConfigServer::set('mnp', 'ci_key_uploaded_at', '');
    }

    public static function keyUploadedAt()
    {
        return intval(ConfigServer::get('mnp', 'ci_key_uploaded_at', 0));
    }

    public static function acquireLock()
    {
        self::ensureDirs();
        $fp = @fopen(self::lockPath(), 'c');
        // 兼容历史上由其他用户（如 CLI 用 root 调试）创建的锁文件
        if (!$fp && is_file(self::lockPath())) {
            @chmod(self::lockPath(), 0666);
            $fp = @fopen(self::lockPath(), 'c');
        }
        if (!$fp) return false;
        if (!flock($fp, LOCK_EX | LOCK_NB)) { fclose($fp); return false; }
        return $fp;
    }

    public static function releaseLock($fp)
    {
        if (is_resource($fp)) { flock($fp, LOCK_UN); fclose($fp); }
    }

    public static function logPath($taskId)
    {
        return self::logDir() . $taskId . '.log';
    }

    public static function qrcodePath($taskId)
    {
        return self::qrcodeDir() . $taskId . '.jpg';
    }

    /**
     * 构建进程 pid 文件：由 upload.js 启动时写入（node 自己的 pid），
     * 用于超时终止和后台「终止构建」精确杀进程
     */
    public static function pidPath($taskId)
    {
        return self::pidDir() . intval($taskId) . '.pid';
    }

    public static function readPid($taskId)
    {
        $file = self::pidPath($taskId);
        if (!is_file($file)) return 0;
        return intval(trim(strval(file_get_contents($file))));
    }

    public static function clearPid($taskId)
    {
        $file = self::pidPath($taskId);
        if (is_file($file)) @unlink($file);
    }

    /**
     * 杀掉任务对应的构建进程整组（setsid 启动时 node 是会话首进程，pgid == pid）
     * 返回是否真的杀到了进程
     */
    public static function killTaskProcess($taskId)
    {
        $pid = self::readPid($taskId);
        if ($pid <= 0) {
            return self::pkillUploader();
        }

        // 用 ps 查回该 pid 的进程组，确认它是组长才按组清理。
        // 不要用 "kill -9 -- -PGID"：dash 等 /bin/sh 的 kill 内建不认 --，
        // 会退化成只杀掉外层 node，npm/webpack 子进程变成孤儿继续占锁和 CPU
        $pgid = intval(trim(strval(@shell_exec(
            'ps -eo pid=,pgid= 2>/dev/null | awk \'$1==' . $pid . '{print $2}\''
        ))));
        if ($pgid > 0 && $pgid === $pid) {
            foreach (self::pidsInGroup($pgid) as $childPid) {
                @shell_exec('kill -9 ' . $childPid . ' 2>/dev/null');
            }
            usleep(300000);
            // 复查：Windows 服务器或 Web 进程（www-data）无权杀 root 进程时会静默失败，
            // 必须以「进程真的没了」为准，否则会误删 pid 文件让构建进程无法自行收尾
            $killed = count(self::pidsInGroup($pgid)) === 0;
        } else {
            @shell_exec('kill -9 ' . $pid . ' 2>/dev/null');
            usleep(300000);
            $killed = trim(strval(@shell_exec('ps -p ' . $pid . ' -o pid= 2>/dev/null'))) === '';
        }
        // 组内清理完仍有残留（例如 pid 记录丢失）时，按脚本名兜底
        if (!$killed) $killed = self::pkillUploader();
        // 只有确认杀掉才删 pid 文件：Web 端（www-data）可能无权杀 root 启动的构建，
        // 保留 pid 才能让 mnpBuild 进程自己完成清理
        if ($killed) self::clearPid($taskId);
        return $killed;
    }

    private static function pidsInGroup($pgid)
    {
        $out = @shell_exec('ps -eo pid=,pgid= 2>/dev/null | awk -v g=' . intval($pgid) . ' \'$2==g{print $1}\'');
        $pids = [];
        foreach (preg_split('/\s+/', trim(strval($out))) as $pid) {
            if (intval($pid) > 0) $pids[] = intval($pid);
        }
        return $pids;
    }

    /**
     * pid 记录缺失时按命令行兜底清理（构建串行执行，不会误伤别的任务）
     */
    private static function pkillUploader()
    {
        $pattern = 'miniprogram-ci/upload\\.js|scripts/build-mp-weixin\\.js|vue-cli-service uni-build';
        // 一次性取 pid 再杀，避免 pkill 把自己的 shell 也匹配进去
        @shell_exec('ps -eo pid=,args= 2>/dev/null | grep -E "' . $pattern . '" | grep -v grep | awk -v self=$$ \'$1!=self{print $1}\' | xargs -r kill -9 2>/dev/null');
        usleep(300000);
        $left = trim(strval(@shell_exec('ps -eo args= 2>/dev/null | grep -E "' . $pattern . '" | grep -v grep | wc -l')));
        return intval($left) === 0;
    }

    /**
     * 后台手动终止任务：先杀进程，再把状态置失败并写原因
     */
    public static function cancelTask($taskId, $reason = '已手动终止')
    {
        // 先落库再杀进程：外层 mnpBuild 检测到进程退出后会读状态，
        // 顺序反了会被它抢先写成「构建失败」，覆盖掉「已手动终止」
        Db::name('upload_mnp_log')->where('id', $taskId)->where('status', 0)->update([
            'status' => 2,
            'fail_reason' => $reason,
            'duration' => 0,
            'finish_time' => time(),
        ]);
        $killed = self::killTaskProcess($taskId);
        self::appendLog($taskId, '[' . date('H:i:s') . '] ' . $reason . ($killed ? '（已结束构建进程）' : '（已通知构建进程自行退出）'));
    }

    public static function appendLog($taskId, $line)
    {
        self::ensureDirs();
        file_put_contents(self::logPath($taskId), $line . PHP_EOL, FILE_APPEND | LOCK_EX);
    }

    public static function readLog($taskId, $offset = 0)
    {
        $file = self::logPath($taskId);
        if (!is_file($file)) return ['content' => '', 'offset' => 0];
        clearstatcache();
        $size = filesize($file);
        if ($offset >= $size) return ['content' => '', 'offset' => $offset];
        $handle = fopen($file, 'r');
        fseek($handle, $offset);
        $content = fread($handle, $size - $offset);
        fclose($handle);
        return ['content' => $content, 'offset' => $size];
    }

    public static function generateVersion()
    {
        $version = config('project.version');
        return $version . '.' . date('Ymd') . '.' . date('Hi');
    }

    public static function getSiteDomain()
    {
        // 后台「小程序设置」里显式配置的接口域名优先，便于本地调试时指向手机可达的域名
        $override = trim(strval(ConfigServer::get('mnp', 'api_domain', '')));
        if ($override !== '') return rtrim($override, '/');
        $https = (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off')
            || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https')
            || (isset($_SERVER['REQUEST_SCHEME']) && strtolower($_SERVER['REQUEST_SCHEME']) === 'https');
        $scheme = $https ? 'https' : 'http';
        $host = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : 'localhost';
        return $scheme . '://' . $host;
    }

    public static function getUniappPath()
    {
        return dirname(self::serverDir()) . DIRECTORY_SEPARATOR . 'uniapp';
    }

    public static function getScriptPath()
    {
        return realpath(self::serverDir() . DIRECTORY_SEPARATOR . 'extend' . DIRECTORY_SEPARATOR . 'miniprogram-ci' . DIRECTORY_SEPARATOR . 'upload.js');
    }

    public static function getMpWeixinPath()
    {
        $uniappDir = self::getUniappPath();
        $candidates = [
            $uniappDir . DIRECTORY_SEPARATOR . 'unpackage' . DIRECTORY_SEPARATOR . 'dist' . DIRECTORY_SEPARATOR . 'build' . DIRECTORY_SEPARATOR . 'mp-weixin',
            $uniappDir . DIRECTORY_SEPARATOR . 'dist' . DIRECTORY_SEPARATOR . 'build' . DIRECTORY_SEPARATOR . 'mp-weixin',
            self::serverDir() . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'mp-weixin',
        ];
        foreach ($candidates as $dir) {
            if (is_dir($dir)) return realpath($dir);
        }
        return $candidates[0];
    }

    public static function createTask($action, $adminId, $version = '', $remark = '')
    {
        $appid = ConfigServer::get('mnp', 'app_id', '');
        if (empty($appid)) throw new Exception('请先在后台配置小程序AppID');
        $version = trim(strval($version));
        if ($version === '') {
            $version = self::generateVersion();
        }
        if (mb_strlen($version) > 32) {
            $version = mb_substr($version, 0, 32);
        }
        return Db::name('upload_mnp_log')->insertGetId([
            'admin_id' => $adminId,
            'action' => $action,
            'version' => $version,
            'remark' => mb_substr(trim(strval($remark)), 0, 100),
            'site_domain' => self::getSiteDomain(),
            'status' => 0,
            'create_time' => time(),
        ]);
    }

    /**
     * 解析可执行的 PHP CLI 路径
     * FPM 环境下 PHP_BINARY 指向 php-fpm，不能用来执行 think 命令
     */
    public static function phpCliBinary()
    {
        $candidates = [];
        $envBin = getenv('MNP_PHP_BIN');
        if ($envBin) $candidates[] = $envBin;
        $candidates[] = PHP_BINDIR . DIRECTORY_SEPARATOR . 'php';
        $candidates[] = PHP_BINDIR . DIRECTORY_SEPARATOR . 'php-cli';
        $candidates[] = '/usr/local/bin/php';
        $candidates[] = '/usr/bin/php';
        foreach ($candidates as $bin) {
            if (!$bin || !is_file($bin) || !is_executable($bin)) continue;
            if (!function_exists('shell_exec')) return $bin;
            $sapi = @shell_exec(escapeshellarg($bin) . ' -r ' . escapeshellarg('echo PHP_SAPI;') . ' 2>/dev/null');
            if (trim(strval($sapi)) === 'cli') return $bin;
        }
        return '';
    }

    /**
     * 清理卡住的待执行/执行中任务，避免长期阻塞后续构建
     */
    public static function expireStaleTasks()
    {
        $now = time();
        Db::name('upload_mnp_log')->where('status', 0)->where('start_time', 0)->where('create_time', '<', $now - 120)->update([
            'status' => 2, 'fail_reason' => '任务待执行超时', 'finish_time' => $now
        ]);
        Db::name('upload_mnp_log')->where('status', 0)->where('start_time', '>', 0)->where('start_time', '<', $now - self::TASK_TIMEOUT)->update([
            'status' => 2, 'fail_reason' => '任务进行中超时', 'finish_time' => $now
        ]);
    }

    public static function failTask($taskId, $reason)
    {
        Db::name('upload_mnp_log')->where('id', $taskId)->update([
            'status' => 2, 'fail_reason' => $reason, 'finish_time' => time()
        ]);
        self::appendLog($taskId, '[' . date('H:i:s') . '] 失败: ' . $reason);
    }

    private static $hasSetsid = null;

    /**
     * 服务器是否有 setsid（util-linux）：有则用独立进程组启动构建，
     * 超时才能整组杀掉 node/npm/webpack 子进程，避免留下孤儿进程
     */
    public static function hasSetsid()
    {
        if (self::$hasSetsid === null) {
            $path = @shell_exec('command -v setsid 2>/dev/null');
            self::$hasSetsid = trim(strval($path)) !== '';
        }
        return self::$hasSetsid;
    }

    public static function launchTask($taskId)
    {
        self::ensureDirs();
        $phpBinary = self::phpCliBinary();
        if ($phpBinary === '') return false;
        $thinkPath = realpath(self::serverDir() . DIRECTORY_SEPARATOR . 'think');
        if (!$thinkPath) return false;
        $cmd = sprintf(
            'nohup %s %s mnpBuild %d >> %s 2>&1 &',
            escapeshellarg($phpBinary),
            escapeshellarg($thinkPath),
            $taskId,
            escapeshellarg(self::logPath($taskId))
        );
        $descriptors = [
            0 => ['file', '/dev/null', 'r'],
            1 => ['file', '/dev/null', 'w'],
            2 => ['file', '/dev/null', 'w'],
        ];
        $process = proc_open($cmd, $descriptors, $pipes, self::serverDir());
        if (!is_resource($process)) return false;
        proc_close($process);
        return true;
    }

    public static function cleanOldLogs()
    {
        $dir = self::logDir();
        if (!is_dir($dir)) return;
        $files = glob($dir . '*.log');
        if (count($files) <= 100) return;
        usort($files, function($a, $b) { return filemtime($a) - filemtime($b); });
        foreach (array_slice($files, 0, count($files) - 100) as $file) @unlink($file);
    }
}
