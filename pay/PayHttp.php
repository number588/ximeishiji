<?php

/**
 * ============================================================================
 *  版权所有 (c) amulet365
 *  联系邮箱：706306221@qq.com
 *  未经授权，不得复制、传播或用于商业用途。
 * ============================================================================
 */
/**
 * ============================================================================
 *  pay/PayHttp.php —— 支付网关 HTTP 助手（curl 封装）
 * ----------------------------------------------------------------------------
 *  供 wechat_official（API v3 JSON 接口）等驱动复用。
 *  只做三件事：GET / POST JSON / POST 表单，统一超时与错误日志。
 *  注：支付结果日志统一走 PayFactory::log()，排障看 storage/pay.log。
 * ============================================================================
 */

if (!defined('XM_INC')) {
    exit('Access Denied');
}

class PayHttp
{
    /** 通用请求。返回 array(ok, status, body)；ok = HTTP 2xx */
    public static function request($method, $url, array $headers = array(), $body = null, $timeout = 15)
    {
        $ch = curl_init($url);
        $opt = array(
            CURLOPT_CUSTOMREQUEST  => strtoupper($method),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_SSL_VERIFYPEER => true,   // 资金接口必须校验证书
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_FOLLOWLOCATION => false,
        );
        if ($body !== null) {
            $opt[CURLOPT_POSTFIELDS] = $body;
        }
        curl_setopt_array($ch, $opt);

        $res    = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err    = curl_error($ch);
        curl_close($ch);

        if ($res === false) {
            PayFactory::log('error', '[http] ' . $method . ' ' . $url . ' curl失败: ' . $err);
            return array('ok' => false, 'status' => 0, 'body' => '', 'err' => $err);
        }
        if ($status < 200 || $status >= 300) {
            PayFactory::log('warn', '[http] ' . $method . ' ' . $url . ' HTTP=' . $status . ' body=' . substr((string)$res, 0, 500));
        }
        return array('ok' => $status >= 200 && $status < 300, 'status' => $status, 'body' => (string)$res, 'err' => '');
    }

    /** POST JSON（微信 v3 用），自动加 UA 与 Accept */
    public static function postJson($url, array $data, array $headers = array(), $timeout = 15)
    {
        $headers[] = 'Content-Type: application/json';
        $headers[] = 'Accept: application/json';
        $headers[] = 'User-Agent: ximei-pay/1.0';
        return self::request('POST', $url, $headers, json_encode($data, JSON_UNESCAPED_UNICODE), $timeout);
    }

    /** GET（微信查单/平台证书用） */
    public static function get($url, array $headers = array(), $timeout = 15)
    {
        $headers[] = 'User-Agent: ximei-pay/1.0';
        return self::request('GET', $url, $headers, null, $timeout);
    }

    /** 跳转型支付通用：自动提交表单（POST 一组隐藏字段到网关），防 URL 过长 */
    public static function autoSubmitForm($action, array $fields)
    {
        $html = '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="utf-8">'
              . '<title>正在跳转到支付页面…</title></head><body>'
              . '<p style="text-align:center;padding:40px;font-size:15px">正在跳转到支付页面，请稍候…</p>'
              . '<form id="go" method="post" action="' . htmlspecialchars($action) . '">';
        foreach ($fields as $k => $v) {
            $html .= '<input type="hidden" name="' . htmlspecialchars($k) . '" value="'
                   . htmlspecialchars((string)$v) . '" />';
        }
        $html .= '</form><script>document.getElementById("go").submit();</script></body></html>';
        echo $html;
        exit;
    }
}
