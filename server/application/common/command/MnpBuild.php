<?php
namespace app\common\command;

use think\console\Command;
use think\console\Input;
use think\console\input\Argument;
use think\console\Output;
use think\Db;
use app\common\server\MnpBuildService;
use app\common\server\ConfigServer;
use Exception;

class MnpBuild extends Command
{
    const TIMEOUT = MnpBuildService::TASK_TIMEOUT;

    protected function configure()
    {
        $this->setName('mnpBuild')
            ->addArgument('id', Argument::REQUIRED, '任务ID或checkStalled')
            ->setDescription('小程序编译上传');
    }

    protected function execute(Input $input, Output $output)
    {
        $id = strval($input->getArgument('id'));
        if ($id === 'checkStalled') { $this->checkStalled(); return; }
        $taskId = intval($id);
        if ($taskId <= 0) return;
        $this->build($taskId);
    }

    private function build($taskId)
    {
        $task = Db::name('upload_mnp_log')->where('id', $taskId)->find();
        if (empty($task) || $task['status'] != 0) return;

        $lockFp = MnpBuildService::acquireLock();
        if (!$lockFp) { $this->markFail($taskId, '已有构建任务进行中'); return; }

        try {
            MnpBuildService::ensureDirs();
            $appid = ConfigServer::get('mnp', 'app_id', '');
            if (empty($appid)) { $this->markFail($taskId, 'AppID未配置'); return; }
            if (!MnpBuildService::hasKey()) { $this->markFail($taskId, '密钥未配置'); return; }

            Db::name('upload_mnp_log')->where('id', $taskId)->update([
                'start_time' => time()
            ]);
            MnpBuildService::appendLog($taskId, '[' . date('H:i:s') . '] 开始构建...');

            $scriptPath = MnpBuildService::getScriptPath();
            if (!$scriptPath || !is_file($scriptPath)) { $this->markFail($taskId, '构建脚本不存在'); return; }

            $action = isset($task['action']) ? $task['action'] : 'upload';
            $args = json_encode([
                'action' => $action,
                'appid' => $appid,
                'keyPath' => MnpBuildService::keyPath(),
                'version' => $task['version'],
                'desc' => !empty($task['remark']) ? $task['remark'] : '站点自动发布',
                'domain' => $task['site_domain'],
                'uniappDir' => MnpBuildService::getUniappPath(),
                'projectPath' => MnpBuildService::getMpWeixinPath(),
                'qrcodeOutput' => MnpBuildService::qrcodePath($taskId),
                'pidFile' => MnpBuildService::pidPath($taskId),
            ], JSON_UNESCAPED_UNICODE);

            $mpCiDir = dirname($scriptPath);
            MnpBuildService::clearPid($taskId);
            // setsid -w 启动：node 落在独立会话/进程组（pgid == pid），可整组杀掉子进程；
            // -w 保证即使 setsid 需要 fork，包装进程也会一直等到 node 结束，父进程状态才可信
            $prefix = MnpBuildService::hasSetsid() ? 'exec setsid -w ' : '';
            $cmd = sprintf($prefix . 'node %s %s >> %s 2>&1',
                escapeshellarg($scriptPath), escapeshellarg($args),
                escapeshellarg(MnpBuildService::logPath($taskId))
            );

            $descriptors = [
                0 => ['file', '/dev/null', 'r'],
                1 => ['file', '/dev/null', 'w'],
                2 => ['file', '/dev/null', 'w'],
            ];
            $process = proc_open($cmd, $descriptors, $pipes, $mpCiDir);
            if (!is_resource($process)) { $this->markFail($taskId, '无法启动构建进程'); return; }

            $startTime = time();
            $timedOut = false;
            while (true) {
                usleep(2000000);
                $status = proc_get_status($process);
                if (!$status['running']) break;
                // 后台点了「终止构建」：Web 进程（www-data）未必有权杀掉构建进程（可能是 root 启动的），
                // 这里由构建进程自己收尾——与子进程同用户，一定能杀掉
                $dbStatus = intval(Db::name('upload_mnp_log')->where('id', $taskId)->value('status'));
                if ($dbStatus !== 0) {
                    MnpBuildService::killTaskProcess($taskId);
                    proc_terminate($process, 9);
                    break;
                }
                if (time() - $startTime > self::TIMEOUT) {
                    // 按 pid 文件整组杀（含 npm/webpack 子进程），再兜底杀包装进程
                    MnpBuildService::killTaskProcess($taskId);
                    proc_terminate($process, 9);
                    $timedOut = true;
                    break;
                }
            }
            proc_close($process);
            MnpBuildService::clearPid($taskId);

            // 后台点了「终止构建」时状态已被置为 2，这里不能再覆盖成超时/失败/成功
            $currentStatus = intval(Db::name('upload_mnp_log')->where('id', $taskId)->value('status'));
            if ($currentStatus !== 0) {
                MnpBuildService::appendLog($taskId, '[' . date('H:i:s') . '] 任务已被终止，跳过结果写入');
                return;
            }

            if ($timedOut) {
                MnpBuildService::appendLog($taskId, '[' . date('H:i:s') . '] 构建超时');
                $this->markFail($taskId, '构建超时', time() - $startTime);
                return;
            }

            $result = $this->parseResult(MnpBuildService::logPath($taskId));
            $duration = time() - $startTime;

            if ($result === false || !empty($result['error'])) {
                $this->markFail($taskId, $result['error'] ?? '构建失败', $duration);
                return;
            }

            $update = [
                'status' => 1, 'duration' => $duration,
                'finish_time' => time(),
                'sub_package_info' => isset($result['subPackageInfo']) ? json_encode($result['subPackageInfo'], JSON_UNESCAPED_UNICODE) : null,
            ];
            if (is_file(MnpBuildService::qrcodePath($taskId))) {
                $update['qrcode_path'] = MnpBuildService::qrcodePath($taskId);
            }
            Db::name('upload_mnp_log')->where('id', $taskId)->where('status', 0)->update($update);
            MnpBuildService::appendLog($taskId, '[' . date('H:i:s') . '] 构建成功,耗时' . $duration . '秒');

        } catch (Exception $e) {
            $this->markFail($taskId, $e->getMessage());
        } finally {
            MnpBuildService::clearPid($taskId);
            MnpBuildService::releaseLock($lockFp);
        }
    }

    private function markFail($taskId, $error, $duration = 0)
    {
        Db::name('upload_mnp_log')->where('id', $taskId)->where('status', 0)->update([
            'status' => 2, 'fail_reason' => $error, 'duration' => $duration,
            'finish_time' => time()
        ]);
        MnpBuildService::appendLog($taskId, '[' . date('H:i:s') . '] 失败: ' . $error);
    }

    private function parseResult($logFile)
    {
        if (!is_file($logFile)) return false;
        $content = file_get_contents($logFile);
        $pos = strrpos($content, '__RESULT__');
        if ($pos === false) return false;
        $json = substr($content, $pos + 10);
        $newLine = strpos($json, "\n");
        if ($newLine !== false) $json = substr($json, 0, $newLine);
        $data = json_decode(trim($json), true);
        return is_array($data) ? $data : false;
    }

    private function checkStalled()
    {
        MnpBuildService::expireStaleTasks();
        MnpBuildService::cleanOldLogs();
    }
}
