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
 *  pay/drivers/wechat_official.php —— 微信支付官方（API v3 · Native 扫码支付）
 * ----------------------------------------------------------------------------
 *  适用：企业 / 个体户（需微信支付商户号 pay.weixin.qq.com）。
 *  流程：
 *    1. 服务器调「Native下单」→ 返回 code_url（weixin://wxpay/…）；
 *    2. 收银台用 qrcode.min.js（MIT）把 code_url 画成二维码；
 *    3. 买家扫码付款 → 两条路自动发货（双保险）：
 *       a) 微信异步回调 notify.php?driver=wechat_official —— 主通道，
 *          严格验签（平台证书 RSA + AES-256-GCM 报文解密）；
 *       b) 收银台 JS 每 3 秒轮询 cashier.php?check=订单号 —— 查单接口
 *          （HTTPS 直连微信查单，TLS 已保证传输安全），回调偶发丢失时兜底。
 *  安全要点：
 *    - 请求签名：WECHATPAY2-SHA256-RSA2048（商户私钥）；
 *    - 回调验签：从 /v3/certificates 拉平台证书（AES-GCM 解密），
 *      缓存到 pay/keys/wxplat_*.pem，序列号轮换自动更新；
 *    - 金额校验：回调金额（分）必须等于订单金额（分），防止低额伪造。
 * ============================================================================
 */

if (!defined('XM_INC')) {
    exit('Access Denied');
}

class PayDriver_wechat_official implements PayDriverInterface
{
    const API_BASE = 'https://api.mch.weixin.qq.com';

    public function name()  { return 'wechat_official'; }
    public function label() { return '微信支付官方（企业/个体户）'; }
    public function desc()  { return '微信支付商户号 + APIv3，扫码支付，回调自动发货。'; }

    public function available()
    {
        return $this->missing() === array();
    }

    public function missing()
    {
        $c   = PayFactory::config('wechat_official');
        $out = array();
        foreach (array('mchid' => '商户号 mchid', 'appid' => 'APPID', 'serial_no' => '商户证书序列号', 'api_v3_key' => 'APIv3 密钥') as $k => $t) {
            if ((string)$c[$k] === '') {
                $out[] = $t;
            }
        }
        if (!is_file($this->keyPath())) {
            $out[] = '商户私钥文件 pay/keys/' . $c['private_key'];
        }
        return $out;
    }

    private function cfg($k) { return (string)PayFactory::config('wechat_official', $k, ''); }

    private function keyPath()
    {
        return PayFactory::config('common', 'keys_dir') . $this->cfg('private_key');
    }

    /* ------------------------------------------------------------------
     * 请求签名：WECHATPAY2-SHA256-RSA2048
     * 签名串 = 方法\n URL路径+query\n 时间戳\n 随机串\n 请求体\n
     * ------------------------------------------------------------------ */
    private function authHeader($method, $path, $body)
    {
        $ts   = (string)time();
        $nonce = strtoupper(bin2hex(random_bytes(16)));
        $msg  = strtoupper($method) . "\n" . $path . "\n" . $ts . "\n" . $nonce . "\n" . $body . "\n";

        $priv = openssl_pkey_get_private('file://' . $this->keyPath());
        if (!$priv || !openssl_sign($msg, $sig, $priv, OPENSSL_ALGO_SHA256)) {
            PayFactory::log('error', '[wx] 私钥签名失败（检查 pay/keys/ 下私钥文件）');
            return '';
        }
        return 'WECHATPAY2-SHA256-RSA2048 '
             . 'mchid="' . $this->cfg('mchid') . '",'
             . 'nonce_str="' . $nonce . '",'
             . 'timestamp="' . $ts . '",'
             . 'serial_no="' . $this->cfg('serial_no') . '",'
             . 'signature="' . base64_encode($sig) . '"';
    }

    public function pay(array $order, array $goods)
    {
        $miss = $this->missing();
        if ($miss) {
            return '<p class="xm-pay-tip">⚠ 微信支付尚未配置完成（缺：' . htmlspecialchars(implode('、', $miss))
                 . '）。请管理员编辑 <b>pay/config.php</b>，见文件内注释说明。</p>';
        }

        $amountFen = (int)round(((float)$order['amount']) * 100);
        if ($amountFen < 1) {
            return '<p class="xm-pay-tip">⚠ 订单金额异常（最低 0.01 元）。</p>';
        }

        $path = '/v3/pay/transactions/native';
        $body = json_encode(array(
            'appid'        => $this->cfg('appid'),
            'mchid'        => $this->cfg('mchid'),
            'description'  => mb_substr_safe(PayFactory::config('common', 'shop_name') . '-' . $order['goods_title'], 0, 60),
            'out_trade_no' => (string)$order['order_no'],
            'notify_url'   => PayFactory::notifyUrl($this->name()),
            'amount'       => array('total' => $amountFen, 'currency' => 'CNY'),
        ), JSON_UNESCAPED_UNICODE);

        $auth = $this->authHeader('POST', $path, $body);
        if ($auth === '') {
            return '<p class="xm-pay-tip">⚠ 下单失败：请求签名出错，请检查商户私钥配置（storage/pay.log 有详情）。</p>';
        }

        $res = PayHttp::postJson(self::API_BASE . $path, json_decode($body, true), array('Authorization: ' . $auth));
        $data = json_decode($res['body'], true);

        if (!$res['ok'] || empty($data['code_url'])) {
            $code = isset($data['code']) ? $data['code'] : 'HTTP' . $res['status'];
            return '<p class="xm-pay-tip">⚠ 微信下单失败（' . htmlspecialchars($code)
                 . '）。常见原因：商户号未开通 Native 权限 / APPID 未绑定 / 证书序列号不对。详情见 storage/pay.log。</p>';
        }

        /* 渲染二维码 + 轮询查单（check 参数由 cashier.php 处理） */
        $codeUrl = htmlspecialchars($data['code_url']);
        $no      = htmlspecialchars($order['order_no']);
        $amount  = number_format((float)$order['amount'], 2);
        $asset   = '../pay/assets/';

        return <<<HTML
<div class="xm-qr-box">
    <p class="xm-qr-amount">微信扫码支付 <strong>¥ {$amount}</strong></p>
    <div id="wxqrcode"></div>
    <p class="xm-qr-tip">请使用微信"扫一扫"支付；支付完成后页面自动跳转。</p>
</div>
<script src="{$asset}qrcode.min.js"></script>
<script>
(function () {
    new QRCode(document.getElementById('wxqrcode'), {
        text: '{$codeUrl}', width: 200, height: 200, correctLevel: QRCode.CorrectLevel.M
    });
    var timer = setInterval(function () {
        fetch('../pay/cashier.php?check={$no}', { headers: { 'X-Requested-With': 'fetch' } })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (d && d.paid) {
                    clearInterval(timer);
                    location.href = d.goto;
                }
            })
            .catch(function () {});
    }, 3000);
})();
</script>
HTML;
    }

    /* ------------------------------------------------------------------
     * 异步回调：验签 + 解密 + 发货
     * ------------------------------------------------------------------ */
    public function handleNotify()
    {
        $raw  = file_get_contents('php://input');
        $head = array(
            'timestamp'      => (string)($_SERVER['HTTP_WECHATPAY_TIMESTAMP'] ?? ''),
            'nonce'          => (string)($_SERVER['HTTP_WECHATPAY_NONCE'] ?? ''),
            'signature'      => (string)($_SERVER['HTTP_WECHATPAY_SIGNATURE'] ?? ''),
            'serial'         => (string)($_SERVER['HTTP_WECHATPAY_SERIAL'] ?? ''),
        );

        $ok = false;
        do {
            if ($raw === '' || $head['signature'] === '' || $head['serial'] === '') { break; }
            $json  = json_decode($raw, true);
            if (!is_array($json) || empty($json['resource'])) { break; }

            /* 1. 拿平台证书（按回调头里的序列号自动下载/缓存） */
            $certPem = $this->platformCert($head['serial']);
            if ($certPem === '') { break; }

            /* 2. 验签：串 = 时间戳\n随机串\n请求体\n */
            $msg  = $head['timestamp'] . "\n" . $head['nonce'] . "\n" . $raw . "\n";
            $sig  = base64_decode($head['signature']);
            $pub  = openssl_pkey_get_public($certPem);
            $ok   = $pub && openssl_verify($msg, $sig, $pub, OPENSSL_ALGO_SHA256) === 1;
            if (!$ok) { break; }

            /* 3. AES-256-GCM 解密 resource */
            $plain = $this->aesGcmDecrypt($json['resource']['ciphertext'], $this->cfg('api_v3_key'),
                                          $json['resource']['nonce'], $json['resource']['associated_data'] ?? '');
            if ($plain === false) { break; }

            $evt = json_decode($plain, true);
            if (!isset($evt['out_trade_no'])) { break; }

            /* 4. 单号状态与金额校验（out_trade_no 可能是商品订单，也可能是金币充值单） */
            $no = (string)$evt['out_trade_no'];
            $amountDb = PayFactory::payableAmount($no);
            if ($amountDb === null) { break; }
            if ((int)$evt['amount']['payer_total'] !== (int)round(((float)$amountDb) * 100)) {
                PayFactory::log('error', '[wx] 回调金额不符 ' . $no . ' payer=' . $evt['amount']['payer_total']);
                break;
            }
            if (in_array($evt['trade_state'] ?? '', array('SUCCESS', 'ACCEPT'), true)) {
                if (PayFactory::settle($no)) {
                    PayFactory::log('info', '[wx] 回调结算 ' . $no);
                }
                $ok = true;
            }
        } while (false);

        if (!$ok) {
            PayFactory::log('warn', '[wx] 回调验签失败 headers=' . json_encode($head, JSON_UNESCAPED_UNICODE));
        }

        /* 微信要求：成功回 200 + SUCCESS，失败回 4xx/5xx 让它重试 */
        http_response_code($ok ? 200 : 500);
        header('Content-Type: application/json');
        echo json_encode(array('code' => $ok ? 'SUCCESS' : 'FAIL', 'message' => $ok ? '成功' : '失败'));
        exit;
    }

    /* ------------------------------------------------------------------
     * 平台证书：GET /v3/certificates（AES-GCM 解密出证书内容）
     * 缓存 pay/keys/wxplat_{serial}.pem；序列号对不上才重新拉。
     * ------------------------------------------------------------------ */
    private function platformCert($serial)
    {
        $cache = PayFactory::config('common', 'keys_dir') . 'wxplat_' . preg_replace('/[^A-Za-z0-9]/', '', $serial) . '.pem';
        if (is_file($cache)) {
            return (string)file_get_contents($cache);
        }

        $path = '/v3/certificates';
        $auth = $this->authHeader('GET', $path, '');
        if ($auth === '') { return ''; }

        $res  = PayHttp::get(self::API_BASE . $path, array('Authorization: ' . $auth));
        $data = json_decode($res['body'], true);
        if (empty($data['data'])) {
            PayFactory::log('error', '[wx] 平台证书下载失败 HTTP=' . $res['status']);
            return '';
        }

        foreach ($data['data'] as $cert) {
            $plain = $this->aesGcmDecrypt($cert['encrypt_certificate']['ciphertext'], $this->cfg('api_v3_key'),
                                          $cert['encrypt_certificate']['nonce'], $cert['encrypt_certificate']['associated_data']);
            if ($plain === false) { continue; }
            $f = PayFactory::config('common', 'keys_dir') . 'wxplat_' . preg_replace('/[^A-Za-z0-9]/', '', $cert['serial_no']) . '.pem';
            file_put_contents($f, $plain);
            if ($cert['serial_no'] === $serial) {
                return $plain;
            }
        }
        return '';
    }

    /** AES-256-GCM 解密（微信 v3 报文格式：base64(密文+16字节tag)） */
    private function aesGcmDecrypt($b64, $key, $nonce, $aad)
    {
        $raw = base64_decode((string)$b64);
        if ($raw === false || strlen($raw) < 16) { return false; }

        $body  = substr($raw, 0, -16);   // 真正的密文
        $tag   = substr($raw, -16);      // 末尾 16 字节认证标签
        $plain = openssl_decrypt($body, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, (string)$aad);
        if ($plain === false) {
            PayFactory::log('error', '[wx] AES-GCM 解密失败（多半是 APIv3 密钥不对）');
        }
        return $plain;
    }
}
