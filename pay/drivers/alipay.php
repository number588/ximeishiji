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
 *  pay/drivers/alipay.php —— 支付宝官方（电脑网站支付 · RSA2 签名）
 * ----------------------------------------------------------------------------
 *  适用：企业 / 个体户（支付宝开放平台 open.alipay.com 签约"电脑网站支付"）。
 *  流程：
 *    1. 按支付宝规范拼公共参数 + 业务参数，RSA2（SHA256withRSA）签名；
 *    2. 自动提交表单跳转支付宝收银台；
 *    3. 买家付款后：
 *       a) 异步回调 notify.php?driver=alipay —— 验签（支付宝公钥）+
 *          金额校验 → markPaid → 回 'success'；
 *       b) 同步回跳 return.php?driver=alipay —— 仅展示结果，
 *          订单状态一律以异步回调为准（支付宝官方推荐做法）。
 * ============================================================================
 */

if (!defined('XM_INC')) {
    exit('Access Denied');
}

class PayDriver_alipay implements PayDriverInterface
{
    public function name()  { return 'alipay'; }
    public function label() { return '支付宝官方（企业/个体户）'; }
    public function desc()  { return '开放平台应用 + RSA2 签名，跳支付宝收银台，回调自动发货。'; }

    public function available() { return $this->missing() === array(); }

    public function missing()
    {
        $c = PayFactory::config('alipay');
        $out = array();
        if ((string)$c['app_id'] === '') { $out[] = '应用 APPID'; }
        if (!is_file($this->appKeyPath()))    { $out[] = '应用私钥 pay/keys/' . $c['app_private_key']; }
        if (!is_file($this->platKeyPath()))   { $out[] = '支付宝公钥 pay/keys/' . $c['alipay_public_key']; }
        return $out;
    }

    private function cfg($k) { return (string)PayFactory::config('alipay', $k, ''); }
    private function appKeyPath()  { return PayFactory::config('common', 'keys_dir') . $this->cfg('app_private_key'); }
    private function platKeyPath() { return PayFactory::config('common', 'keys_dir') . $this->cfg('alipay_public_key'); }

    /* ------------------------------------------------------------------
     * 待签名串：按 key 的 ASCII 升序拼 k=v&k=v（支付宝官方规则，不含
     * sign / sign_type 两个键，值不转义）
     * ------------------------------------------------------------------ */
    public static function buildSignString(array $params)
    {
        unset($params['sign'], $params['sign_type']);
        ksort($params);
        $pairs = array();
        foreach ($params as $k => $v) {
            if ($v === '' || $v === null) { continue; }
            $pairs[] = $k . '=' . $v;
        }
        return implode('&', $pairs);
    }

    private function rsaSign($data)
    {
        $priv = openssl_pkey_get_private('file://' . $this->appKeyPath());
        if (!$priv || !openssl_sign($data, $sig, $priv, OPENSSL_ALGO_SHA256)) {
            PayFactory::log('error', '[alipay] 私钥签名失败（检查应用私钥文件）');
            return '';
        }
        return base64_encode($sig);
    }

    /** 用支付宝公钥验签（notify 用） */
    private function rsaVerify($data, $signB64)
    {
        $pub = openssl_pkey_get_public('file://' . $this->platKeyPath());
        return $pub && openssl_verify($data, base64_decode($signB64), $pub, OPENSSL_ALGO_SHA256) === 1;
    }

    public function pay(array $order, array $goods)
    {
        $miss = $this->missing();
        if ($miss) {
            return '<p class="xm-pay-tip">⚠ 支付宝尚未配置完成（缺：' . htmlspecialchars(implode('、', $miss))
                 . '）。请管理员编辑 <b>pay/config.php</b>，见文件内注释说明。</p>';
        }

        $amount = number_format((float)$order['amount'], 2, '.', '');
        $params = array(
            /* ---- 公共参数 ---- */
            'app_id'      => $this->cfg('app_id'),
            'method'      => 'alipay.trade.page.pay',
            'format'      => 'JSON',
            'charset'     => 'utf-8',
            'sign_type'   => 'RSA2',
            'timestamp'   => date('Y-m-d H:i:s'),
            'version'     => '1.0',
            'notify_url'  => PayFactory::notifyUrl($this->name()),
            'return_url'  => PayFactory::returnUrl($this->name()),
            /* ---- 业务参数 ---- */
            'biz_content' => json_encode(array(
                'out_trade_no' => (string)$order['order_no'],
                'total_amount' => $amount,
                'subject'      => mb_substr_safe(PayFactory::config('common', 'shop_name') . '-' . $order['goods_title'], 0, 60),
                'product_code' => 'FAST_INSTANT_TRADE_PAY',
            ), JSON_UNESCAPED_UNICODE),
        );

        $sign = $this->rsaSign(self::buildSignString($params));
        if ($sign === '') {
            return '<p class="xm-pay-tip">⚠ 下单失败：签名出错，请检查应用私钥（storage/pay.log 有详情）。</p>';
        }
        $params['sign'] = $sign;

        PayFactory::log('info', '[alipay] 跳转收银台 ' . $order['order_no'] . ' ¥' . $amount);
        PayHttp::autoSubmitForm($this->cfg('gateway'), $params);   // 输出并 exit
    }

    /* ------------------------------------------------------------------
     * 异步通知：验签 + 金额校验 + 发货
     * ------------------------------------------------------------------ */
    public function handleNotify()
    {
        $post = $_POST;
        $sign = (string)($post['sign'] ?? '');
        $ok   = false;

        do {
            if ($sign === '') { break; }

            /* 1. 验签（支付宝规则：排除 sign/sign_type 后 ASCII 排序拼串） */
            if (!$this->rsaVerify(self::buildSignString($post), $sign)) {
                PayFactory::log('warn', '[alipay] 回调验签失败 ' . (string)($post['out_trade_no'] ?? ''));
                break;
            }

            /* 2. 商户单号 + 金额校验（out_trade_no 可能是商品订单，也可能是金币充值单） */
            $no = (string)($post['out_trade_no'] ?? '');
            $amountDb = PayFactory::payableAmount($no);
            if ($amountDb === null) { break; }
            if (bccomp((string)($post['total_amount'] ?? '0'), $amountDb, 2) !== 0) {
                PayFactory::log('error', '[alipay] 回调金额不符 ' . $no . ' got=' . ($post['total_amount'] ?? ''));
                break;
            }

            /* 3. 交易状态：成功 / 已结束（退款结束）都算收款 */
            if (in_array($post['trade_status'] ?? '', array('TRADE_SUCCESS', 'TRADE_FINISHED'), true)) {
                if (PayFactory::settle($no)) {
                    PayFactory::log('info', '[alipay] 回调结算 ' . $no);
                }
                $ok = true;
            }
        } while (false);

        /* 支付宝要求：处理成功输出 success（小写、无其它内容），否则会重发通知 */
        echo $ok ? 'success' : 'fail';
        exit;
    }
}
