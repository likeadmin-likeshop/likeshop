<?php

namespace app\common\server;

use expressage\Aliyun;
use expressage\Kd100;
use expressage\Kdniao;
use think\Db;
use think\facade\Cache;
use think\facade\Log;

/**
 * 统一物流轨迹查询、缓存和失败降级
 */
class ExpressTraceServer
{
    const CACHE_TTL = 1800;

    public static function traces($shippingId, $number, $phone = '')
    {
        $channel = ConfigServer::get('express', 'way', 'kd100');
        $number = trim((string)$number);
        if ($number === '') {
            return self::fallback('express trace number empty');
        }

        $cacheKey = 'express_trace_' . md5($channel . '|' . $shippingId . '|' . $number . '|' . $phone);
        $cached = Cache::get($cacheKey);
        if (is_array($cached) && isset($cached['traces'])) {
            return $cached['traces'];
        }

        try {
            $config = self::channelConfig($channel);
            if (empty($config['enabled'])) {
                self::log('express trace config missing: ' . $channel);
                return self::fallback();
            }

            $shippingCode = '';
            if ($shippingId) {
                $shippingCode = (string)Db::name('express')->where(array('id' => $shippingId))->value(self::codeField($channel));
            }

            $handler = self::handler($channel, $config);
            $extra = $channel === 'kdniao' ? mb_substr((string)$phone, -4) : (string)$phone;
            $handler->logistics($shippingCode, $number, $extra);
            $traces = $handler->logisticsFormat();

            if (!is_array($traces) || empty($traces)) {
                self::log('express trace query empty: ' . (string)$handler->getError());
                return self::fallback();
            }

            $traces = self::normalize($traces);
            if (empty($traces)) {
                self::log('express trace normalize empty: ' . (string)$handler->getError());
                return self::fallback();
            }

            usort($traces, array(__CLASS__, 'compareTrace'));
            Cache::set($cacheKey, array('traces' => $traces), self::CACHE_TTL);
            return $traces;
        } catch (\Exception $e) {
            self::log('express trace query failed: ' . $e->getMessage());
            return self::fallback();
        }
    }

    public static function logisticsInfo($shippingId, $number, $phone = '')
    {
        return array('traces' => self::traces($shippingId, $number, $phone));
    }

    protected static function channelConfig($channel)
    {
        if ($channel === 'aliyun') {
            return array(
                'enabled' => (bool)ConfigServer::get('aliyun', 'appcode', ''),
                'request_url' => ConfigServer::get('aliyun', 'url', 'https://kuaidid.market.alicloudapi.com/danhao'),
                'number_param' => ConfigServer::get('aliyun', 'param', 'src'),
                'code_param' => ConfigServer::get('aliyun', 'company_param', ''),
                'phone_param' => ConfigServer::get('aliyun', 'phone_param', ''),
                'app_code' => ConfigServer::get('aliyun', 'appcode', ''),
            );
        }

        $app = ConfigServer::get($channel, 'appkey', '');
        $key = ConfigServer::get($channel, 'appsecret', '');
        return array('enabled' => $app !== '' && $key !== '', 'appkey' => $app, 'appsecret' => $key);
    }

    protected static function handler($channel, $config)
    {
        self::loadHandlers();
        if ($channel === 'aliyun') {
            return new Aliyun('', '', $config);
        }
        if ($channel === 'kdniao') {
            return new Kdniao($config['appsecret'], $config['appkey']);
        }
        return new Kd100($config['appsecret'], $config['appkey']);
    }

    protected static function loadHandlers()
    {
        static $loaded = false;
        if ($loaded) {
            return;
        }

        $serverDir = dirname(dirname(dirname(__DIR__)));
        $requestsFile = $serverDir . "/vendor/rmccue/requests/library/Requests.php";
        if (!class_exists('Requests', false) && is_file($requestsFile)) {
            require_once $requestsFile;
            \Requests::register_autoloader();
        }

        $baseDir = $serverDir . "/extend/expressage/";
        require_once $baseDir . "Expressage.php";
        require_once $baseDir . "Aliyun.php";
        require_once $baseDir . "Kd100.php";
        require_once $baseDir . "Kdniao.php";
        $loaded = true;
    }

    protected static function codeField($channel)
    {
        if ($channel === 'kdniao') {
            return 'codebird';
        }
        if ($channel === 'aliyun') {
            return 'code';
        }
        return 'code100';
    }

    protected static function normalize($traces)
    {
        $rows = array();
        foreach ($traces as $trace) {
            if (!is_array($trace)) {
                continue;
            }
            $trace = array_values($trace);
            $time = trim((string)(isset($trace[0]) ? $trace[0] : ''));
            $content = trim((string)(isset($trace[1]) ? $trace[1] : ''));
            if ($time !== '' && $content !== '') {
                $rows[] = array($time, $content);
            }
        }
        return $rows;
    }

    protected static function compareTrace($left, $right)
    {
        return self::traceTime($right) - self::traceTime($left);
    }

    protected static function traceTime($trace)
    {
        $value = is_array($trace) ? (string)(isset($trace[0]) ? $trace[0] : '') : (string)$trace;
        if (is_numeric($value)) {
            return (int)$value;
        }
        $timestamp = strtotime($value);
        return $timestamp ? $timestamp : 0;
    }

    protected static function fallback($message = '')
    {
        if ($message !== '') {
            self::log($message);
        }
        return array(array('暂无物流信息'));
    }

    protected static function log($message)
    {
        Log::record($message, 'warning');
    }
}
