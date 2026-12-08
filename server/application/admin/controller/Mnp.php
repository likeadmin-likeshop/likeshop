<?php
// +----------------------------------------------------------------------
// | likeshop开源商城系统
// +----------------------------------------------------------------------
// | 欢迎阅读学习系统程序代码，建议反馈是我们前进的动力
// | gitee下载：https://gitee.com/likeshop_gitee
// | github下载：https://github.com/likeshop-github
// | 访问官网：https://www.likeshop.cn
// | 访问社区：https://home.likeshop.cn
// | 访问手册：http://doc.likeshop.cn
// | 微信公众号：likeshop技术社区
// | likeshop系列产品在gitee、github等公开渠道开源版本可免费商用，未经许可不能去除前后端官方版权标识
// |  likeshop系列产品收费版本务必购买商业授权，购买去版权授权后，方可去除前后端官方版权标识
// | 禁止对系统程序代码以任何目的，任何形式的再发布
// | likeshop团队版权所有并拥有最终解释权
// +----------------------------------------------------------------------
// | author: likeshop.cn.team
// +----------------------------------------------------------------------

namespace app\admin\controller;

use app\admin\logic\MnpLogic;
use think\Db;


class Mnp extends AdminBase
{
    /**
     * 设置小程序
     * @return mixed
     */
    public function setMnp()
    {
        if ($this->request->isAjax()) {
            $post = $this->request->post();
            MnpLogic::SetMnp($post);
            $this->_success('设置成功');
        }

        $mnp = MnpLogic::getMnp();
        $this->assign('mnp', $mnp);
        return $this->fetch();
    }



    /**
     * 一键上传（页面）
     * 构建任务由 uploadMnp 页面通过 mnp/createBuild 异步创建，这里只负责渲染
     */
    public function uploadMnp()
    {
        return view('upload_mnp', ['version'=>config('project.version')]);
    }

    /**
     * 上传日志
     */
    public function uploadMnpLog()
    {
        $get = $this->request->get();
        $this->_success('', MnpLogic::uploadMnpLog($get));
    }

    /**
     * 上传密钥
     */
    public function uploadKey()
    {
        $file = $this->request->file('file');
        if (empty($file)) $this->_error('请选择密钥文件');
        try {
            $ext = strtolower(pathinfo($file->getInfo('name'), PATHINFO_EXTENSION));
            if (!in_array($ext, ['key', 'txt'])) $this->_error('仅支持.key或.txt格式');
            if ($file->getInfo('size') > 8192) $this->_error('密钥文件过大');
            $content = file_get_contents($file->getRealPath());
            if ($content === false) $this->_error('读取文件失败');
            if (@openssl_pkey_get_private($content) === false) {
                $this->_error('不是有效的私钥文件，请上传微信公众平台下载的 private.xxx.key 原文');
            }
            \app\common\server\MnpBuildService::saveKey($content);
            $this->_success('上传成功');
        } catch (\think\exception\HttpResponseException $e) {
            // _success/_error 靠抛响应异常输出结果，不能被下面的 catch 吞掉
            throw $e;
        } catch (\Exception $e) {
            $this->_error($e->getMessage());
        }
    }

    /**
     * 校验密钥
     */
    public function checkKey()
    {
        try {
            if (!\app\common\server\MnpBuildService::hasKey()) $this->_error('密钥未配置');
            $appid = \app\common\server\ConfigServer::get('mnp', 'app_id', '');
            if (empty($appid)) $this->_error('AppID未配置');
            $scriptPath = \app\common\server\MnpBuildService::getScriptPath();
            if (!$scriptPath || !is_file($scriptPath)) $this->_error('上传脚本不存在，请检查 server/extend/miniprogram-ci');
            $mpCiDir = dirname($scriptPath);
            $args = json_encode([
                'action' => 'check',
                'appid' => $appid,
                'keyPath' => \app\common\server\MnpBuildService::keyPath(),
                'projectPath' => \app\common\server\MnpBuildService::getMpWeixinPath(),
            ], JSON_UNESCAPED_UNICODE);
            // 输出重定向到临时文件再读，避免 stdout/stderr 双管道死锁；限时 30 秒，防止 node 卡住拖死请求
            \app\common\server\MnpBuildService::ensureDirs();
            $outputFile = \app\common\server\MnpBuildService::baseDir() . 'check_' . getmypid() . '_' . uniqid() . '.log';
            $cmd = sprintf('node %s %s >> %s 2>&1', escapeshellarg($scriptPath), escapeshellarg($args), escapeshellarg($outputFile));
            $descriptors = [
                0 => ['file', '/dev/null', 'r'],
                1 => ['file', '/dev/null', 'w'],
                2 => ['file', '/dev/null', 'w'],
            ];
            $process = proc_open($cmd, $descriptors, $pipes, $mpCiDir);
            if (!is_resource($process)) $this->_error('无法启动校验进程');
            $deadline = time() + 30;
            $timedOut = false;
            while (true) {
                usleep(500000);
                $status = proc_get_status($process);
                if (!$status['running']) break;
                if (time() > $deadline) { proc_terminate($process, 9); $timedOut = true; break; }
            }
            proc_close($process);
            $output = (!$timedOut && is_file($outputFile)) ? strval(file_get_contents($outputFile)) : '';
            @unlink($outputFile);
            if ($timedOut) $this->_error('校验超时，请检查服务器网络能否访问微信接口');
            $pos = strrpos($output, '__RESULT__');
            if ($pos === false) {
                $tail = trim($output);
                $this->_error('校验失败' . ($tail !== '' ? '：' . mb_substr($tail, -300) : '，无输出'));
            }
            $data = json_decode(trim(substr($output, $pos + 10)), true);
            if (!is_array($data) || !empty($data['error'])) $this->_error($data['error'] ?? '校验失败');
            $this->_success('校验通过');
        } catch (\think\exception\HttpResponseException $e) {
            throw $e;
        } catch (\Exception $e) {
            $this->_error($e->getMessage());
        }
    }

    /**
     * 删除密钥
     */
    public function deleteKey()
    {
        \app\common\server\MnpBuildService::deleteKey();
        $this->_success('删除成功');
    }

    /**
     * 检测出口IP
     */
    public function getIp()
    {
        // 优先用国内直连探测源：境外源（ipify/ipinfo）在本机代理环境下会返回代理节点 IP，而非真实出口
        $endpoints = [
            'https://myip.ipip.net',
            'http://members.3322.org/dyndns/getip',
            'https://api.ipify.org?format=json',
            'https://ipinfo.io/json',
        ];
        $ip = '';
        foreach ($endpoints as $url) {
            $ch = curl_init();
            curl_setopt_array($ch, [
                CURLOPT_URL => $url,
                CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 5, CURLOPT_SSL_VERIFYPEER => false,
            ]);
            $response = curl_exec($ch);
            curl_close($ch);
            if ($response === false) continue;
            $body = strval($response);
            $data = json_decode($body, true);
            if (is_array($data) && !empty($data['ip'])) { $ip = $data['ip']; break; }
            if (preg_match('/(\d{1,3}(?:\.\d{1,3}){3})/', $body, $m)) { $ip = $m[1]; break; }
        }
        if (empty($ip)) $this->_error('获取出口IP失败，请到服务器执行 curl ifconfig.me 查看');
        $this->_success('', ['ip' => $ip]);
    }

    /**
     * 获取构建配置
     */
    public function getBuildConfig()
    {
        $this->_success('', [
            'key_uploaded' => \app\common\server\MnpBuildService::hasKey(),
            'key_uploaded_at' => \app\common\server\MnpBuildService::keyUploadedAt(),
            'site_domain' => \app\common\server\MnpBuildService::getSiteDomain(),
            'version' => config('project.version'),
        ]);
    }

    /**
     * 创建构建任务
     */
    public function createBuild()
    {
        $action = $this->request->post('action', 'upload');
        if (!in_array($action, ['upload', 'preview'])) $this->_error('无效的构建类型');
        if (!\app\common\server\MnpBuildService::hasKey()) $this->_error('密钥未配置');
        \app\common\server\MnpBuildService::expireStaleTasks();
        $running = Db::name('upload_mnp_log')->where('status', 0)->order('id', 'desc')->find();
        if (!empty($running)) {
            // 已有任务在跑时直接接管，避免用户重复点击后只看到一句「已有构建任务进行中」
            $this->_success('已有构建任务进行中，已切换到该任务', [
                'task_id' => intval($running['id']),
                'attached' => true,
            ]);
        }
        try {
            $version = $this->request->post('version', '');
            $remark = $this->request->post('upload_desc', '');
            $taskId = \app\common\server\MnpBuildService::createTask($action, $this->admin_id, $version, $remark);
            \app\common\server\MnpBuildService::ensureDirs();
            \app\common\server\MnpBuildService::appendLog($taskId, '[' . date('H:i:s') . '] 任务创建,类型:' . $action);
            if (!\app\common\server\MnpBuildService::launchTask($taskId)) {
                \app\common\server\MnpBuildService::failTask($taskId, '无法启动构建进程');
                $this->_error('无法启动构建进程，请检查 PHP CLI 是否可用');
            }
            $this->_success('任务已创建', ['task_id' => $taskId]);
        } catch (\think\exception\HttpResponseException $e) {
            throw $e;
        } catch (\Exception $e) {
            $this->_error($e->getMessage());
        }
    }

    /**
     * 终止构建任务：杀掉编译进程并把任务置为失败
     */
    public function cancelBuild()
    {
        $id = intval($this->request->post('id'));
        $task = Db::name('upload_mnp_log')->where('id', $id)->find();
        if (empty($task)) $this->_error('任务不存在');
        if (intval($task['status']) !== 0) $this->_error('任务已结束，无需终止');
        try {
            \app\common\server\MnpBuildService::cancelTask($id);
            $this->_success('已终止');
        } catch (\Exception $e) {
            $this->_error($e->getMessage());
        }
    }

    /**
     * 获取任务详情
     */
    public function getBuildTask()
    {
        $id = intval($this->request->get('id'));
        $task = Db::name('upload_mnp_log')->where('id', $id)->find();
        if (empty($task)) $this->_error('任务不存在');
        $task['has_qrcode'] = !empty($task['qrcode_path']) && is_file($task['qrcode_path']);
        unset($task['qrcode_path'], $task['log_path']);
        $this->_success('', $task);
    }

    /**
     * 增量读日志
     */
    public function getBuildLog()
    {
        $id = intval($this->request->get('id'));
        $offset = intval($this->request->get('offset', 0));
        $task = Db::name('upload_mnp_log')->where('id', $id)->find();
        if (empty($task)) $this->_error('任务不存在');
        if ($task['status'] == 0) {
            // 构建进程可能已悄悄死掉（如 OOM）：轮询时兜底清理僵死任务，前端才能收敛，而不是无限转圈
            \app\common\server\MnpBuildService::expireStaleTasks();
            $task = Db::name('upload_mnp_log')->where('id', $id)->find();
            if (empty($task)) $this->_error('任务不存在');
        }
        $result = \app\common\server\MnpBuildService::readLog($id, $offset);
        $result['finished'] = in_array($task['status'], [1, 2]);
        $result['status'] = intval($task['status']);
        $this->_success('', $result);
    }

    /**
     * 获取二维码
     */
    public function getBuildQrcode()
    {
        $id = intval($this->request->get('id'));
        $task = Db::name('upload_mnp_log')->where('id', $id)->find();
        if (empty($task) || empty($task['qrcode_path']) || !is_file($task['qrcode_path'])) {
            $this->_error('二维码不存在');
        }
        $content = file_get_contents($task['qrcode_path']);
        $mime = substr($content, 0, 4) === "\x89PNG" ? 'image/png' : 'image/jpeg';
        $this->_success('', ['data_uri' => 'data:' . $mime . ';base64,' . base64_encode($content)]);
    }
}