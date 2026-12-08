<?php

namespace expressage;

use Requests;

/**
 * 阿里云市场快递查询（cmapi034466）
 */
class Aliyun extends Expressage
{
    protected $config = array();

    public function __construct($app = '', $key = '', $config = array())
    {
        $this->app = $app;
        $this->key = $key;
        $this->config = is_array($config) ? $config : array();
        if (empty($this->config['request_url'])) {
            $this->config['request_url'] = 'https://kuaidid.market.alicloudapi.com/danhao';
        }
    }

    public function logistics($code, $number, $extra = '')
    {
        $numberParam = trim((string)(isset($this->config['number_param']) ? $this->config['number_param'] : ''));
        if ($numberParam === '') {
            $numberParam = 'src';
        }

        $params = array($numberParam => trim((string)$number));

        $codeParam = trim((string)(isset($this->config['code_param']) ? $this->config['code_param'] : ''));
        if ($codeParam !== '' && trim((string)$code) !== '') {
            $params[$codeParam] = trim((string)$code);
        }

        $phoneParam = trim((string)(isset($this->config['phone_param']) ? $this->config['phone_param'] : ''));
        if ($phoneParam !== '' && trim((string)$extra) !== '') {
            $params[$phoneParam] = trim((string)$extra);
        }

        $headers = array(
            'Authorization' => 'APPCODE ' . (string)(isset($this->config['app_code']) ? $this->config['app_code'] : ''),
            'Content-Type' => 'application/x-www-form-urlencoded; charset=UTF-8',
        );

        try {
            $response = Requests::post($this->config['request_url'], $headers, $params);
            $body = json_decode($response->body, true);
        } catch (\Exception $e) {
            $this->error = $e->getMessage();
            return false;
        }

        $traces = $this->extractTraces($body);
        if (!empty($traces)) {
            $this->logistics_info = $traces;
            return false;
        }

        $this->error = is_array($body) ? json_encode($body, JSON_UNESCAPED_UNICODE) : (string)$response->body;
        return false;
    }

    protected function extractTraces($body)
    {
        $body = $this->decodeJson($body);
        if (!is_array($body)) {
            return array();
        }

        $containers = array($body);
        foreach (array('msg', 'data', 'result', 'response') as $key) {
            $value = $this->decodeJson(isset($body[$key]) ? $body[$key] : null);
            if (is_array($value)) {
                $containers[] = $value;
            }
        }

        foreach ($containers as $container) {
            if ($this->isTraceList($container)) {
                $rows = $this->formatTraceList($container);
                if (!empty($rows)) {
                    return $rows;
                }
            }
            foreach (array('context', 'traces', 'trace', 'list', 'data', 'result', 'rows', 'items') as $key) {
                $value = $this->decodeJson(isset($container[$key]) ? $container[$key] : null);
                if (is_array($value) && $this->isTraceList($value)) {
                    $rows = $this->formatTraceList($value);
                    if (!empty($rows)) {
                        return $rows;
                    }
                }
            }
        }

        return array();
    }

    protected function decodeJson($value)
    {
        if (!is_string($value)) {
            return $value;
        }
        $value = trim($value);
        if ($value === '' || ($value[0] !== '{' && $value[0] !== '[')) {
            return $value;
        }
        $decoded = json_decode($value, true);
        return json_last_error() === JSON_ERROR_NONE ? $decoded : $value;
    }

    protected function isTraceList($value)
    {
        if (!is_array($value) || empty($value)) {
            return false;
        }

        foreach ($value as $item) {
            if (!is_array($item)) {
                return false;
            }
            if ($this->traceValue($item, array('time', 'ftime', 'acceptTime', 'date', 'createTime', 'accept_time')) !== ''
                && $this->traceValue($item, array('status', 'context', 'desc', 'message', 'content', 'acceptStation', 'accept_station')) !== '') {
                return true;
            }
        }
        return false;
    }

    protected function formatTraceList($value)
    {
        $rows = array();
        foreach ($value as $item) {
            if (!is_array($item)) {
                continue;
            }
            $time = $this->traceValue($item, array('time', 'ftime', 'acceptTime', 'date', 'createTime', 'accept_time'));
            $content = $this->traceValue($item, array('status', 'context', 'desc', 'message', 'content', 'acceptStation', 'accept_station'));
            if ($time !== '' && $content !== '') {
                $rows[] = array($this->formatTimeValue($time), $content);
            }
        }
        usort($rows, array($this, 'compareTrace'));
        return $rows;
    }

    protected function compareTrace($left, $right)
    {
        return $this->timeTimestamp($right[0]) - $this->timeTimestamp($left[0]);
    }

    protected function formatTimeValue($value)
    {
        if (is_numeric($value)) {
            $timestamp = (int)$value;
            if ($timestamp > 9999999999) {
                $timestamp = (int)floor($timestamp / 1000);
            }
            return date('Y-m-d H:i:s', $timestamp);
        }
        return (string)$value;
    }

    protected function traceValue($item, $keys)
    {
        foreach ($keys as $key) {
            if (isset($item[$key]) && $item[$key] !== '') {
                return (string)$item[$key];
            }
        }
        return '';
    }

    protected function timeTimestamp($value)
    {
        if (is_numeric($value)) {
            return (int)$value;
        }
        $timestamp = strtotime((string)$value);
        return $timestamp ? $timestamp : 0;
    }
}
