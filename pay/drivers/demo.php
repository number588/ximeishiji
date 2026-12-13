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
 *  pay/drivers/demo.php —— 演示收银台（默认渠道）
 * ----------------------------------------------------------------------------
 *  行为：不真实收款，收银台点「模拟支付成功」→ 订单标记已付款。
 *  用途：本地开发联调（下单/发货/下载全流程都能走通）。
 *  上线：后台切换成其它渠道即可，本驱动保留不影响。
 * ============================================================================
 */

if (!defined('XM_INC')) {
    exit('Access Denied');
}

class PayDriver_demo implements PayDriverInterface
{
    public function name()  { return 'demo'; }
    public function label() { return '演示收银台（不真实收款）'; }
    public function desc()  { return '本地演示用，点击按钮即视为支付成功，不对接任何网关。'; }
    public function available() { return true; }
    public function missing()   { return array(); }

    public function pay(array $order, array $goods)
    {
        /* 内联渲染：确认按钮由 cashier.php 处理（confirm=1 → markPaid） */
        $csrf = function_exists('xm_csrf_field') ? xm_csrf_field() : '';
        $no   = htmlspecialchars($order['order_no']);

        return <<<HTML
<form method="post" action="../pay/cashier.php?no={$no}">
    {$csrf}
    <input type="hidden" name="confirm" value="1" />
    <input type="hidden" name="no" value="{$no}" />
    <button type="submit" class="xm-pay-btn">模拟支付成功</button>
</form>
<p class="xm-pay-tip">⚠ 演示模式（cash_pay_mode = demo）：不会真实扣款。<br />
正式上线请在后台「站点设置 → 收款渠道」切换为真实渠道。</p>
HTML;
    }

    public function handleNotify()
    {
        /* 演示渠道没有异步回调 */
        http_response_code(400);
        exit('demo channel has no notify');
    }
}
