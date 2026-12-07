<?php

namespace app\admin\controller;

use app\common\server\ConfigServer;
use app\common\server\MailServer;

class MailSetting extends AdminBase
{
    /**
     * 邮件配置页
     */
    public function index()
    {
        $this->assign('config', MailServer::getConfig());
        return $this->fetch();
    }

    /**
     * 保存邮件配置
     */
    public function save()
    {
        if (!$this->request->isPost()) {
            $this->_error('请求方式错误');
        }
        $post = $this->request->post();
        ConfigServer::set('mail', 'smtp_open', isset($post['smtp_open']) && (int) $post['smtp_open'] === 1 ? 1 : 0);
        ConfigServer::set('mail', 'smtp_host', isset($post['smtp_host']) ? trim((string) $post['smtp_host']) : '');
        ConfigServer::set('mail', 'smtp_port', isset($post['smtp_port']) ? (int) $post['smtp_port'] : 465);
        $encryption = isset($post['smtp_encryption']) && in_array($post['smtp_encryption'], array('ssl', 'tls', 'none'), true) ? $post['smtp_encryption'] : 'ssl';
        ConfigServer::set('mail', 'smtp_encryption', $encryption);
        ConfigServer::set('mail', 'smtp_user', isset($post['smtp_user']) ? trim((string) $post['smtp_user']) : '');
        ConfigServer::set('mail', 'smtp_pass', isset($post['smtp_pass']) ? (string) $post['smtp_pass'] : '');
        ConfigServer::set('mail', 'smtp_from', isset($post['smtp_from']) ? trim((string) $post['smtp_from']) : '');
        ConfigServer::set('mail', 'smtp_from_name', isset($post['smtp_from_name']) ? trim((string) $post['smtp_from_name']) : '');
        $this->_success('保存成功');
    }

    /**
     * 测试发送
     */
    public function test()
    {
        if (!$this->request->isPost()) {
            $this->_error('请求方式错误');
        }
        $to = trim((string) $this->request->post('email'));
        if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            $this->_error('请填写正确的测试邮箱');
        }
        $result = MailServer::sendTest($to);
        if (!empty($result['success'])) {
            $this->_success('测试邮件发送成功，请查收');
        }
        $this->_error('测试邮件发送失败：' . $result['message']);
    }
}
