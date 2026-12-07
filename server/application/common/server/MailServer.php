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


namespace app\common\server;
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as PHPMailerException;

require_once __DIR__ . '/../library/PHPMailer/Exception.php';
require_once __DIR__ . '/../library/PHPMailer/OAuthTokenProvider.php';
require_once __DIR__ . '/../library/PHPMailer/SMTP.php';
require_once __DIR__ . '/../library/PHPMailer/PHPMailer.php';

/**
 * 邮件发送服务
 * 读取 ls_config 中 type=mail 的 SMTP 配置，通过 PHPMailer 发送带附件的发票邮件
 * Class MailServer
 * @package app\common\server
 */
class MailServer extends ServerBase
{
    const MAIL_STATUS_UNSEND = 0; // 未发送
    const MAIL_STATUS_SUCCESS = 1; // 发送成功
    const MAIL_STATUS_FAIL = 2; // 发送失败

    /**
     * @notes 获取邮件配置
     * @return array
     * @author 项目组
     * @date 2026/10/12
     */
    public static function getConfig()
    {
        return array(
            'smtp_open'       => (int) ConfigServer::get('mail', 'smtp_open', 0),
            'smtp_host'       => (string) ConfigServer::get('mail', 'smtp_host', ''),
            'smtp_port'       => (int) ConfigServer::get('mail', 'smtp_port', 465),
            'smtp_encryption' => (string) ConfigServer::get('mail', 'smtp_encryption', 'ssl'),
            'smtp_user'       => (string) ConfigServer::get('mail', 'smtp_user', ''),
            'smtp_pass'       => (string) ConfigServer::get('mail', 'smtp_pass', ''),
            'smtp_from'       => (string) ConfigServer::get('mail', 'smtp_from', ''),
            'smtp_from_name'  => (string) ConfigServer::get('mail', 'smtp_from_name', ''),
        );
    }

    /**
     * @notes 邮件发送状态文案
     * @param int $status
     * @return string
     * @author 项目组
     * @date 2026/10/12
     */
    public static function getStatusText($status = 0)
    {
        $status = (int) $status;
        $desc = array(
            self::MAIL_STATUS_UNSEND => '未发送',
            self::MAIL_STATUS_SUCCESS => '发送成功',
            self::MAIL_STATUS_FAIL => '发送失败',
        );
        return isset($desc[$status]) ? $desc[$status] : '未发送';
    }

    /**
     * @notes 发送发票邮件
     * @param array $invoice 发票记录（需含 order_sn、title、invoice_amount、invoice_no、email、invoice_file、issue_time）
     * @return array ['success' => bool, 'message' => string]
     * @author 项目组
     * @date 2026/10/12
     */
    public static function sendInvoice($invoice)
    {
        $config = self::getConfig();
        if ((int) $config['smtp_open'] !== 1) {
            return array('success' => false, 'message' => '邮件发送未开启');
        }

        $email = isset($invoice['email']) ? trim((string) $invoice['email']) : '';
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return array('success' => false, 'message' => '接收邮箱为空或格式不正确');
        }

        $uri = isset($invoice['invoice_file']) ? (string) $invoice['invoice_file'] : '';
        if ($uri === '') {
            return array('success' => false, 'message' => '发票文件不存在');
        }

        $fromName = $config['smtp_from_name'] !== '' ? $config['smtp_from_name'] : $config['smtp_from'];
        $issueTime = isset($invoice['issue_time']) && $invoice['issue_time'] ? date('Y-m-d H:i:s', (int) $invoice['issue_time']) : date('Y-m-d H:i:s');

        $body = "您好！\n\n"
            . "您申请的发票已开具，请查收附件中的发票文件。\n\n"
            . "订单编号：" . (isset($invoice['order_sn']) ? $invoice['order_sn'] : '') . "\n"
            . "发票抬头：" . (isset($invoice['title']) ? $invoice['title'] : '') . "\n"
            . "开票金额：" . (isset($invoice['invoice_amount']) ? $invoice['invoice_amount'] : '') . " 元\n"
            . "发票号码：" . (isset($invoice['invoice_no']) ? $invoice['invoice_no'] : '') . "\n"
            . "开具时间：" . $issueTime . "\n\n"
            . ($fromName !== '' ? "—— " . $fromName . "\n" : '')
            . "此邮件由系统自动发送，请勿直接回复。";

        $attachments = self::getAttachments($uri);
        if (empty($attachments)) {
            return array('success' => false, 'message' => '发票文件不存在或无法读取');
        }

        return self::send($email, '【商城】您申请的发票已开具', $body, $attachments, $fromName);
    }

    /**
     * @notes 发送测试邮件
     * @param string $to 测试收件邮箱
     * @return array ['success' => bool, 'message' => string]
     * @author 项目组
     * @date 2026/10/12
     */
    public static function sendTest($to)
    {
        $config = self::getConfig();
        $fromName = $config['smtp_from_name'] !== '' ? $config['smtp_from_name'] : $config['smtp_from'];
        $body = "这是一封测试邮件，说明您的邮件配置已经生效。\n\n"
            . "发送时间：" . date('Y-m-d H:i:s') . "\n"
            . ($fromName !== '' ? "—— " . $fromName . "\n" : '');
        return self::send($to, '【商城】邮件配置测试', $body, array(), $fromName);
    }

    /**
     * @notes 解析发票文件为本地附件路径
     * @param string $uri 发票文件 URI（数据库原始值）
     * @return array 附件列表：[['path'=>..., 'name'=>..., 'cleanup'=>bool], ...]
     * @author 项目组
     * @date 2026/10/12
     */
    protected static function getAttachments($uri)
    {
        $uri = ltrim((string)$uri, '/');
        if ($uri === '' || strpos($uri, '..') !== false) {
            return array();
        }
        $pathOnly = (string)parse_url($uri, PHP_URL_PATH);
        if ($pathOnly === '') {
            $pathOnly = $uri;
        }
        $extension = strtolower(pathinfo($pathOnly, PATHINFO_EXTENSION));
        if (!in_array($extension, array('pdf', 'ofd', 'jpg', 'jpeg', 'png'), true)) {
            return array();
        }
        $name = basename($pathOnly);
        $engine = ConfigServer::get('storage', 'default', 'local');

        if ($engine === 'local') {
            $candidates = array(
                ROOT_PATH . '/public/' . $uri,
                ROOT_PATH . '/' . $uri,
            );
            foreach ($candidates as $path) {
                if (is_file($path)) {
                    return array(array('path' => $path, 'name' => $name, 'cleanup' => false));
                }
            }
            return array();
        }

        // 云存储：走安全下载（校验 URL 解析结果、不跟随跳转、限制大小/超时）
        $url = UrlServer::getFileUrl($uri);
        $tmp = tempnam(sys_get_temp_dir(), 'invoice_');
        if ($tmp === false) {
            return array();
        }
        $path = download_file($url, rtrim(dirname($tmp), '/\\') . DIRECTORY_SEPARATOR, basename($tmp));
        if ($path === '') {
            if (is_file($tmp)) {
                @unlink($tmp);
            }
            return array();
        }
        return array(array('path' => $path, 'name' => $name, 'cleanup' => true));
    }

    /**
     * @notes 发送邮件
     * @param string $to 收件人
     * @param string $subject 主题
     * @param string $body 正文
     * @param array $attachments 附件列表
     * @param string $fromName 发件人名称
     * @return array ['success' => bool, 'message' => string]
     * @author 项目组
     * @date 2026/10/12
     */
    protected static function send($to, $subject, $body, $attachments = array(), $fromName = '')
    {
        $config = self::getConfig();
        if ($config['smtp_host'] === '' || $config['smtp_user'] === '') {
            return array('success' => false, 'message' => 'SMTP 配置不完整，请先到邮件配置页面填写');
        }

        $mail = new PHPMailer(true);
        try {
            $mail->isSMTP();
            $mail->Host = $config['smtp_host'];
            $mail->SMTPAuth = true;
            $mail->Username = $config['smtp_user'];
            $mail->Password = $config['smtp_pass'];
            $mail->Port = $config['smtp_port'] > 0 ? $config['smtp_port'] : 465;
            $encryption = (string) $config['smtp_encryption'];
            if ($encryption === 'ssl') {
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
            } elseif ($encryption === 'tls') {
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            } else {
                $mail->SMTPSecure = false;
            }
            $mail->CharSet = 'UTF-8';
            $mail->Encoding = 'base64';
            $mail->setFrom($config['smtp_from'] !== '' ? $config['smtp_from'] : $config['smtp_user'], $fromName);
            $mail->addAddress($to);
            $mail->Subject = $subject;
            $mail->Body = $body;
            foreach ($attachments as $attach) {
                if (isset($attach['path']) && is_file($attach['path'])) {
                    $mail->addAttachment($attach['path'], isset($attach['name']) ? $attach['name'] : basename($attach['path']));
                }
            }
            $mail->send();
            return array('success' => true, 'message' => '发送成功');
        } catch (PHPMailerException $e) {
            return array('success' => false, 'message' => $mail->ErrorInfo !== '' ? $mail->ErrorInfo : $e->getMessage());
        } catch (\Exception $e) {
            return array('success' => false, 'message' => $e->getMessage());
        } finally {
            foreach ($attachments as $attach) {
                if (!empty($attach['cleanup']) && isset($attach['path']) && is_file($attach['path'])) {
                    @unlink($attach['path']);
                }
            }
        }
    }
}
