<?php

namespace app\api\logic;

use app\common\enum\InvoiceEnum;
use app\common\model\Order;
use app\common\model\OrderInvoice;
use think\Db;

class InvoiceLogic
{
    protected static $error = '';

    public static function apply($userId, $params)
    {
        Db::startTrans();
        try {
            $order = Order::where(array('id' => (int)$params['order_id'], 'user_id' => (int)$userId, 'del' => 0))->lock(true)->find();
            if (empty($order) || (int)$order['order_status'] !== Order::STATUS_FINISH) {
                throw new \Exception('只有已完成订单可以申请发票');
            }
            if ((int)$order['refund_status'] === 2) {
                throw new \Exception('该订单已全额退款，不能申请发票');
            }

            $exists = OrderInvoice::where(array('order_id' => $order['id']))
                ->where('status', 'in', InvoiceEnum::getValidStatus())->count();
            if ($exists) {
                throw new \Exception('该订单已有有效发票申请');
            }

            // 开票金额按订单实付减去已退款金额，避免部分退款后仍按原价开票
            $invoiceAmount = round((float)$order['order_amount'] - (float)$order['refund_amount'], 2);
            if ($invoiceAmount <= 0) {
                throw new \Exception('该订单可开票金额为0');
            }

            $data = array(
                'order_id' => (int)$order['id'],
                'order_sn' => (string)$order['order_sn'],
                'user_id' => (int)$order['user_id'],
                'invoice_type' => (int)$params['invoice_type'],
                'title_type' => (int)$params['title_type'],
                'title' => trim((string)$params['title']),
                'tax_no' => (int)$params['title_type'] === InvoiceEnum::TITLE_COMPANY ? trim((string)$params['tax_no']) : '',
                'email' => trim((string)$params['email']),
                'invoice_amount' => number_format($invoiceAmount, 2, '.', ''),
                'status' => InvoiceEnum::STATUS_PENDING,
                'create_time' => time(),
                'update_time' => time(),
            );

            $invoice = OrderInvoice::create($data)->toArray();
            Db::commit();
            return self::format($invoice);
        } catch (\Exception $e) {
            Db::rollback();
            self::$error = $e->getMessage();
            return false;
        }
    }

    public static function lists($userId, $params)
    {
        $query = OrderInvoice::where(array('user_id' => (int)$userId));
        if (isset($params['status']) && $params['status'] !== '') {
            $query->where('status', (int)$params['status']);
        }

        $pageValue = isset($params['page_no']) ? $params['page_no'] : (isset($params['page']) ? $params['page'] : 1);
        $limitValue = isset($params['page_size']) ? $params['page_size'] : (isset($params['limit']) ? $params['limit'] : 10);
        $page = (int)$pageValue > 0 ? (int)$pageValue : 1;
        $limit = (int)$limitValue > 0 ? (int)$limitValue : 10;
        $count = $query->count();
        $lists = $query->order('id', 'desc')->limit(($page - 1) * $limit, $limit)->select();
        $result = array();
        foreach ($lists as $item) {
            $result[] = self::format($item->toArray());
        }

        return array('count' => $count, 'lists' => $result, 'page_no' => $page, 'page_size' => $limit);
    }

    public static function detail($id, $userId)
    {
        $invoice = OrderInvoice::where(array('id' => (int)$id, 'user_id' => (int)$userId))->find();
        return empty($invoice) ? array() : self::format($invoice->toArray());
    }

    public static function cancel($id, $userId)
    {
        Db::startTrans();
        try {
            $invoice = OrderInvoice::where(array('id' => (int)$id, 'user_id' => (int)$userId))->lock(true)->find();
            if (empty($invoice) || (int)$invoice['status'] !== InvoiceEnum::STATUS_PENDING) {
                throw new \Exception('只有待审核申请可以撤销');
            }
            $invoice->status = InvoiceEnum::STATUS_REJECTED;
            $invoice->audit_remark = '用户撤销申请';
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

    public static function getError()
    {
        return self::$error;
    }

    public static function format($invoice)
    {
        $invoice['invoice_type_text'] = InvoiceEnum::getType($invoice['invoice_type']);
        $invoice['title_type_text'] = InvoiceEnum::getTitleType($invoice['title_type']);
        $invoice['status_text'] = InvoiceEnum::getStatus($invoice['status']);
        foreach (array('create_time', 'audit_time', 'issue_time') as $field) {
            $invoice[$field] = !empty($invoice[$field]) ? date('Y-m-d H:i:s', $invoice[$field]) : '';
        }
        $invoice['invoice_amount'] = number_format((float)$invoice['invoice_amount'], 2, '.', '');
        return $invoice;
    }
}
