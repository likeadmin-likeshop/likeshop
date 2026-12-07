<?php

namespace app\admin\logic;

use app\common\enum\InvoiceEnum;
use app\common\model\OrderInvoice;
use app\common\server\MailServer;
use think\Db;

class OrderInvoiceLogic
{
    protected static $error = '';

    public static function lists($get)
    {
        $query = OrderInvoice::alias('i')
            ->join('user u', 'u.id = i.user_id')
            ->field('i.*,u.sn as user_sn,u.nickname,u.mobile');
        $query = self::setQuery($query, $get);
        $count = $query->count();
        $lists = $query->order('i.id', 'desc')
            ->limit((isset($get['page']) ? max(1, (int)$get['page']) - 1 : 0) * (isset($get['limit']) ? (int)$get['limit'] : 10), isset($get['limit']) ? (int)$get['limit'] : 10)
            ->select();

        $result = array();
        foreach ($lists as $item) {
            $result[] = self::format($item);
        }
        return array('count' => $count, 'lists' => $result);
    }

    public static function detail($id)
    {
        $invoice = OrderInvoice::alias('i')
            ->join('user u', 'u.id = i.user_id')
            ->field('i.*,u.sn as user_sn,u.nickname,u.mobile')
            ->where(array('i.id' => (int)$id))
            ->find();
        return empty($invoice) ? array() : self::format($invoice);
    }

    public static function audit($adminId, $params)
    {
        Db::startTrans();
        try {
            $invoice = OrderInvoice::where(array('id' => (int)$params['id']))->lock(true)->find();
            if (empty($invoice) || (int)$invoice['status'] !== InvoiceEnum::STATUS_PENDING) {
                throw new \Exception('只有待审核申请可以审核');
            }

            $status = (int)$params['status'];
            if (!in_array($status, array(InvoiceEnum::STATUS_APPROVED, InvoiceEnum::STATUS_REJECTED), true)) {
                throw new \Exception('审核状态不正确');
            }
            $remark = trim((string)$params['audit_remark']);
            if ($status === InvoiceEnum::STATUS_REJECTED && $remark === '') {
                throw new \Exception('驳回必须填写审核备注');
            }

            $invoice->status = $status;
            $invoice->audit_remark = $remark;
            $invoice->admin_id = (int)$adminId;
            $invoice->audit_time = time();
            $invoice->update_time = time();
            $invoice->save();
            Db::commit();
            return true;
        } catch (\Exception $e) {
            Db::rollback();
            self::$error = $e->getMessage();
            return false;
        }
    }

    public static function mark($adminId, $params)
    {
        Db::startTrans();
        try {
            $invoice = OrderInvoice::where(array('id' => (int)$params['id']))->lock(true)->find();
            if (empty($invoice) || (int)$invoice['status'] !== InvoiceEnum::STATUS_APPROVED) {
                throw new \Exception('只有已通过申请可以标记开具');
            }
            $invoiceNo = trim((string)$params['invoice_no']);
            $invoiceFile = trim((string)$params['invoice_file']);
            if ($invoiceNo === '') {
                throw new \Exception('请填写发票号码');
            }
            if ($invoiceFile === '') {
                throw new \Exception('请上传发票文件');
            }

            $invoice->status = InvoiceEnum::STATUS_ISSUED;
            $invoice->invoice_no = $invoiceNo;
            $invoice->invoice_file = $invoiceFile;
            $invoice->admin_id = (int)$adminId;
            $invoice->issue_time = time();
            $invoice->mail_status = MailServer::MAIL_STATUS_UNSEND;
            $invoice->mail_time = 0;
            $invoice->mail_error = '';
            $invoice->update_time = time();
            $invoice->save();
            Db::commit();
        } catch (\Exception $e) {
            Db::rollback();
            self::$error = $e->getMessage();
            return false;
        }

        // 事务提交成功后自动发送发票邮件，发送失败只记录，不影响开具成功
        try {
            $sendData = Db::name('order_invoice')->where(array('id' => (int)$params['id']))->find();
            if (!empty($sendData)) {
                $result = MailServer::sendInvoice($sendData);
                $mailUpdate = array('mail_time' => time());
                if (!empty($result['success'])) {
                    $mailUpdate['mail_status'] = MailServer::MAIL_STATUS_SUCCESS;
                    $mailUpdate['mail_error'] = '';
                } else {
                    $mailUpdate['mail_status'] = MailServer::MAIL_STATUS_FAIL;
                    $mailUpdate['mail_error'] = self::cutError($result['message']);
                }
                Db::name('order_invoice')->where(array('id' => (int)$sendData['id']))->update($mailUpdate);
            }
        } catch (\Exception $e) {
            // 忽略异常，不影响开具结果
        }
        return true;
    }

    /**
     * @notes 补发发票邮件（仅已开具且有接收邮箱可操作）
     * @param $params
     * @return bool
     * @author 项目组
     * @date 2026/10/12
     */
    public static function resend($params)
    {
        $id = (int)$params['id'];
        $invoice = Db::name('order_invoice')->where(array('id' => $id))->find();
        if (empty($invoice)) {
            self::$error = '发票记录不存在';
            return false;
        }
        if ((int)$invoice['status'] !== InvoiceEnum::STATUS_ISSUED) {
            self::$error = '只有已开具的发票可以补发邮件';
            return false;
        }
        $email = isset($invoice['email']) ? trim((string)$invoice['email']) : '';
        if ($email === '') {
            self::$error = '该发票没有接收邮箱，无法发送';
            return false;
        }

        $result = MailServer::sendInvoice($invoice);
        $mailUpdate = array('mail_time' => time());
        if (!empty($result['success'])) {
            $mailUpdate['mail_status'] = MailServer::MAIL_STATUS_SUCCESS;
            $mailUpdate['mail_error'] = '';
        } else {
            $mailUpdate['mail_status'] = MailServer::MAIL_STATUS_FAIL;
            $mailUpdate['mail_error'] = self::cutError($result['message']);
        }
        Db::name('order_invoice')->where(array('id' => $id))->update($mailUpdate);

        if (empty($result['success'])) {
            self::$error = '补发失败：' . $result['message'];
            return false;
        }
        return true;
    }

    /**
     * @notes 截断错误信息
     * @param string $message
     * @return string
     * @author 项目组
     * @date 2026/10/12
     */
    protected static function cutError($message)
    {
        $message = (string)$message;
        if (function_exists('mb_substr')) {
            return mb_substr($message, 0, 255);
        }
        return substr($message, 0, 255);
    }

    public static function exportFile($get)
    {
        $query = OrderInvoice::alias('i')
            ->join('user u', 'u.id = i.user_id')
            ->field('i.*,u.sn as user_sn,u.nickname,u.mobile')
            ->order('i.id', 'desc');
        $query = self::setQuery($query, $get);
        $exportTitle = array('订单编号', '会员编号', '会员昵称', '手机号码', '发票类型', '抬头类型', '发票抬头', '税号', '接收邮箱', '开票金额', '状态', '审核备注', '发票号码', '申请时间', '审核时间', '开具时间');
        $exportData = array();
        foreach ($query->select() as $item) {
            $item = self::format($item);
            $exportData[] = array($item['order_sn'] . "\t", $item['user_sn'], $item['nickname'], $item['mobile'], $item['invoice_type_text'], $item['title_type_text'], $item['title'], $item['tax_no'], $item['email'], $item['invoice_amount'], $item['status_text'], $item['audit_remark'], $item['invoice_no'], $item['create_time'], $item['audit_time'], $item['issue_time']);
        }

        return array(
            'exportTitle' => $exportTitle,
            'exportData' => $exportData,
            'exportExt' => 'xls',
            'exportName' => '订单发票申请' . date('Y-m-d H:i:s'),
        );
    }

    protected static function setQuery($query, $get)
    {
        if (isset($get['status']) && $get['status'] !== '') {
            $query->where('i.status', (int)$get['status']);
        }
        if (!empty($get['order_sn'])) {
            $query->where('i.order_sn', 'like', '%' . trim((string)$get['order_sn']) . '%');
        }
        if (!empty($get['user_id'])) {
            $query->where('i.user_id', (int)$get['user_id']);
        }
        if (!empty($get['keyword'])) {
            $keyword = trim((string)$get['keyword']);
            $query->where(function ($query) use ($keyword) {
                $query->where('i.title', 'like', '%' . $keyword . '%')
                    ->whereOr('i.invoice_no', 'like', '%' . $keyword . '%')
                    ->whereOr('u.nickname', 'like', '%' . $keyword . '%');
            });
        }
        return $query;
    }

    public static function format($invoice)
    {
        $invoice = is_array($invoice) ? $invoice : $invoice->toArray();
        $invoice['invoice_type_text'] = InvoiceEnum::getType($invoice['invoice_type']);
        $invoice['title_type_text'] = InvoiceEnum::getTitleType($invoice['title_type']);
        $invoice['status_text'] = InvoiceEnum::getStatus($invoice['status']);
        if (isset($invoice['create_time']) && $invoice['create_time']) {
            $invoice['create_time'] = date('Y-m-d H:i:s', $invoice['create_time']);
        }
        if (isset($invoice['audit_time']) && $invoice['audit_time']) {
            $invoice['audit_time'] = date('Y-m-d H:i:s', $invoice['audit_time']);
        } else {
            $invoice['audit_time'] = '';
        }
        if (isset($invoice['issue_time']) && $invoice['issue_time']) {
            $invoice['issue_time'] = date('Y-m-d H:i:s', $invoice['issue_time']);
        } else {
            $invoice['issue_time'] = '';
        }
        if (isset($invoice['mail_time']) && $invoice['mail_time']) {
            $invoice['mail_time'] = date('Y-m-d H:i:s', $invoice['mail_time']);
        } else {
            $invoice['mail_time'] = '';
        }
        $invoice['mail_status_text'] = MailServer::getStatusText(isset($invoice['mail_status']) ? $invoice['mail_status'] : 0);
        return $invoice;
    }

    public static function getError()
    {
        return self::$error;
    }
}
