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
 *  pay/drivers/epay.php —— 易支付协议（第三方聚合 · 个人可用）
 * ----------------------------------------------------------------------------
 *  出处：彩虹易支付是聚合支付圈最通用的对接协议，绝大多数第三方平台
 *        （虎皮椒、V免签商业化版等）都兼容，因此做这个驱动 = 一次对接、
 *        平台随便换（只改 config.php 里的网关/pid/key 三个值）。
 *  流程：跳转平台 submit.php → 买家在平台页面付款（平台内已含微信/支付宝）
 *        → 平台异步回调 notify（MD5 验签）→ markPaid → 回 'success'。
 *  ★ 选平台提醒（README 里有详细说明）：
 *    资金先到第三方再结算，务必选有备案、可查证、支持结算对账的服务商。
 * ============================================================================
 */

if (!defined('XM_INC')) {
    exit('Access Denied');
}

class PayDriver_epay implements PayDriverInterface
{
    public function name()  { return 'epay'; }
    public function label() { return '第三方易支付（个人可用）'; }
    public function desc()  { return '兼容易支付协议的第三方平台，注册即用；资金经平台结算。'; }

    public function available() { return $this->missing() === array(); }

    public function missing()
    {
        $c = PayFactory::config('epay');
        $out = array();
        if ((string)$c['gateway'] === '') { $out[] = '网关地址 gateway'; }
        if ((string)$c['pid'] === '')     { $out[] = '商户ID pid'; }
        if ((string)$c['key'] === '')     { $out[] = '商户密钥 key'; }
        return $out;
    }

    private function cfg($k) { return (string)PayFactory::config('epay', $k, ''); }

    /* ------------------------------------------------------------------
     * 易支付签名规则：参数按 key 的 ASCII 升序拼 k=v&k=v（去掉
     * sign/空值/数组值），末尾直接拼商户密钥，整体 MD5（32 位小写）。
     * ------------------------------------------------------------------ */
    public static function buildSignString(array $params)
    {
        unset($params['sign'], $params['sign_type']);
        ksort($params);
        $pairs = array();
        foreach ($params as $k => $v) {
            if ($v === '' || $v === null || is_array($v)) { continue; }
            $pairs[] = $k . '=' . $v;
        }
        return implode('&', $pairs);
    }

    public static function makeSign(array $params, $key)
    {
        return md5(self::buildSignString($params) . $key);
    }

    public function pay(array $order, array $goods)
    {
        $miss = $this->missing();
        if ($miss) {
            return '<p class="xm-pay-tip">⚠ 第三方支付尚未配置完成（缺：' . htmlspecialchars(implode('、', $miss))
                 . '）。请管理员编辑 <b>pay/config.php</b>，见文件内注释说明。</p>';
        }

        $gateway = rtrim($this->cfg('gateway'), '/') . '/submit.php';
        $params  = array(
            'pid'          => $this->cfg('pid'),
            'type'         => $this->cfg('type'),                       // alipay / wxpay / qqpay
            'out_trade_no' => (string)$order['order_no'],
            'notify_url'   => PayFactory::notifyUrl($this->name()),
            'return_url'   => PayFactory::returnUrl($this->name()),
            'name'         => mb_substr_safe($order['goods_title'], 0, 60),
            'money'        => number_format((float)$order['amount'], 2, '.', ''),
            'sitename'     => PayFactory::config('common', 'shop_name'),
        );
        $params['sign']      = self::makeSign($params, $this->cfg('key'));
        $params['sign_type'] = 'MD5';

        PayFactory::log('info', '[epay] 跳转网关 ' . $order['order_no'] . ' ¥' . $params['money']);
        PayHttp::autoSubmitForm($gateway, $params);   // 输出并 exit
    }

    /* ------------------------------------------------------------------
     * 异步通知（GET 传参）：验签 + 金额校验 + 发货 → 回 'success'
     * ------------------------------------------------------------------ */
    public function handleNotify()
    {
        $get  = $_GET;
        $sign = (string)($get['sign'] ?? '');
        $ok   = false;

        do {
            if ($sign === '' || $sign !== self::makeSign($get, $this->cfg('key'))) {
                PayFactory::log('warn', '[epay] 回调验签失败 ' . (string)($get['out_trade_no'] ?? ''));
                break;
            }

            /* out_trade_no 可能是商品订单，也可能是金币充值单（RCH 开头） */
            $no = (string)($get['out_trade_no'] ?? '');
            $amountDb = PayFactory::payableAmount($no);
            if ($amountDb === null) { break; }
            if (bccomp((string)($get['money'] ?? '0'), $amountDb, 2) !== 0) {
                PayFactory::log('error', '[epay] 回调金额不符 ' . $no . ' got=' . ($get['money'] ?? ''));
                break;
            }

            /* 易支付约定：TRADE_SUCCESS = 支付成功 */
            if (($get['trade_status'] ?? '') === 'TRADE_SUCCESS') {
                if (PayFactory::settle($no)) {
                    PayFactory::log('info', '[epay] 回调结算 ' . $no);
                }
                $ok = true;
            }
        } while (false);

        echo $ok ? 'success' : 'fail';
        exit;
    }
}
