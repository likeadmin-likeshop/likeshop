import request from '@/utils/request'

// 发票申请
export const apiInvoiceApply = (params) => request.post('invoice/apply', params)

// 发票列表
export const apiInvoiceLists = (params) => request.get('invoice/lists', { params })

// 发票详情
export const apiInvoiceDetail = (params) => request.get('invoice/detail', { params })

// 撤销发票申请
export const apiInvoiceCancel = (params) => request.post('invoice/cancel', params)
