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
namespace app\admin\logic;
use app\common\server\ConfigServer;
use app\common\server\UrlServer;
use think\Db;

class MnpLogic{
    public static function getMnp(){
        $domain_name = $_SERVER['SERVER_NAME'];
        $qr_code = ConfigServer::get('mnp', 'qr_code', '');
        $config = [
            'name'                  => ConfigServer::get('mnp', 'name', ''),
            'original_id'           => ConfigServer::get('mnp', 'original_id', ''),
            'qr_code'               => $qr_code,
            'abs_qr_code'           => UrlServer::getFileUrl($qr_code),
            'app_id'                => ConfigServer::get('mnp', 'app_id', ''),
            'app_secret'            => ConfigServer::get('mnp', 'secret', ''),
            'api_domain'            => ConfigServer::get('mnp', 'api_domain', ''),
            'request_domain'        => 'https://'.$domain_name,
            'socket_domain'         => 'wss://'.$domain_name,
            'uploadfile_domain'     => 'https://'.$domain_name,
            'downloadfile_domain'   => 'https://'.$domain_name,
            'udp_domain'            => 'udp://'.$domain_name,
            'tcp_domain'            => 'tcp://'.$domain_name,
            'business_domain'       => $domain_name,
            'url'                   => url('api/weChat/index','','',true),
            'token'                 => ConfigServer::get('mnp', 'token', 'LikeShop'),
            'encoding_ses_key'      => ConfigServer::get('mnp', 'encoding_ses_key', ''),
            'encryption_type'       => ConfigServer::get('mnp', 'encryption_type', ''),
            'data_type'             => ConfigServer::get('mnp', 'data_type', ''),
            
            // 小程序同步发货开关 1开启 0关闭
            'express_send_sync'     => ConfigServer::get('mnp', 'express_send_sync', 1),
            // 代码上传密钥（仅返回是否已配置，不回显密钥内容）
            'ci_key_uploaded'       => \app\common\server\MnpBuildService::hasKey(),
            'ci_key_uploaded_at_text' => self::keyUploadedText(),
        ];
        return $config;
    }

    /**
     * 密钥上传时间文案
     */
    private static function keyUploadedText()
    {
        if (!\app\common\server\MnpBuildService::hasKey()) {
            return '';
        }
        $time = \app\common\server\MnpBuildService::keyUploadedAt();
        return $time ? '上传于 ' . date('Y-m-d H:i', $time) : '已配置';
    }
    public static function setMnp($post){
        if($post){
            if(!isset($post['encryption_type'])){
                $post['encryption_type'] = '';
            }
            if(!isset($post['data_type'])){
                $post['data_type'] = '';
            }
            ConfigServer::set('mnp','name',$post['name']);
            ConfigServer::set('mnp','original_id',$post['original_id']);
            ConfigServer::set('mnp','qr_code',$post['qr_code']);
            ConfigServer::set('mnp','app_id',$post['app_id']);
            ConfigServer::set('mnp','secret',$post['app_secret']);
            // ConfigServer::set('mnp','token',$post['token']);
            // ConfigServer::set('mnp','encoding_ses_key',$post['encoding_ses_key']);
            // ConfigServer::set('mnp','encryption_type',$post['encryption_type']);
            // ConfigServer::set('mnp','data_type',$post['data_type']);
    
    
            ConfigServer::set('mnp','express_send_sync', $post['express_send_sync'] ?? 1);

            // 小程序请求接口域名：留空则编译时自动取后台访问域名；
            // 本地用 127.0.0.1 调后台时，这里可单独填手机能访问的 https 域名
            $apiDomain = trim(strval($post['api_domain'] ?? ''));
            if ($apiDomain !== '' && !preg_match('#^https?://#i', $apiDomain)) {
                $apiDomain = 'https://' . $apiDomain;
            }
            ConfigServer::set('mnp','api_domain', rtrim($apiDomain, '/'));

            // 历史版本曾把小程序代码上传密钥明文保存在配置表/代码目录，这里统一清理，
            // 新密钥通过「小程序配置-选择密钥文件」上传，只落在 extend/miniprogram-ci 目录。
            ConfigServer::set('mnp','private_key','');
        }
        return true;
    }


    // 小程序上传日志
    public static function uploadMnpLog($get)
    {
        $lists = Db::name('upload_mnp_log')
            ->field('id,admin_id,action,version,status,fail_reason,duration,site_domain,qrcode_path,create_time')
            ->withAttr('admin_desc', function ($value,$data){
                return Db::name('admin')->where(['id'=>$data['admin_id']])->value('name');
            })
            ->withAttr('status_desc', function ($value,$data){
                $statusDesc = ['处理中','构建成功','构建失败'];
                return $statusDesc[$data['status']] ?? '未知';
            })
            ->withAttr('action_desc', function ($value,$data){
                return ($data['action'] ?? 'upload') === 'preview' ? '预览' : '上传';
            })
            ->withAttr('create_time', function ($value,$data){
                return date('Y-m-d H:i:s', $data['create_time']);
            })
            ->page($get['page'], $get['limit'])
            ->order('id', 'desc')
            ->select();
        $count = Db::name('upload_mnp_log')->count();

        foreach ($lists as &$item) {
            $item['has_qrcode'] = !empty($item['qrcode_path']) && is_file($item['qrcode_path']);
            unset($item['qrcode_path']);
            $item['duration_desc'] = $item['duration'] > 0 ? $item['duration'] . ' 秒' : '-';
        }
        unset($item);

        return ['count' => $count, 'lists' => $lists];
    }
}