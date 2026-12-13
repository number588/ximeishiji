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
 *  pay/drivers/wechat_qr.php —— 微信个人收款码（个人 / 无营业执照可用）
 * ----------------------------------------------------------------------------
 *  出处：用户要求"个人没有个体户或企业也能开通微信收款"——这正是
 *        微信官方人人可用的「二维码收款」功能，不需要商户号。
 *  流程：收银台展示 收款码 + 金额 + 付款参考号（订单号后 6 位）
 *        → 买家扫码付款并在微信里备注参考号 → 点「我已完成付款」
 *        → 订单打上 claimed_at（用户申明已付）→ 管理员在后台
 *          「订单管理」核对微信账单后点「标记已付款」→ 自动发货。
 *  对账：微信 App → 服务 → 钱包 → 账单，按金额+备注搜索即可。
 * ============================================================================
 */

if (!defined('XM_INC')) {
    exit('Access Denied');
}

class PayDriver_wechat_qr implements PayDriverInterface
{
    public function name()  { return 'wechat_qr'; }
    public function label() { return '微信收款码（个人·人工确认）'; }
    public function desc()  { return '无需营业执照，扫码付款后管理员在后台确认到账（人工对账）。'; }

    public function available()
    {
        $img = (string)PayFactory::config('wechat_qr', 'qr_image', '');
        /* __DIR__ = pay/drivers，上跳两级即站点根 */
        return $img !== '' && is_file(__DIR__ . '/../../' . $img);
    }

    public function missing()
    {
        if ($this->available()) {
            return array();
        }
        return array('收款码图片不存在：请把微信收款码截图放到 ' . PayFactory::config('wechat_qr', 'qr_image', 'pay/qr/wechat_qr.png'));
    }

    /** 付款参考号 = 订单号后 6 位（买家微信备注用，管理员按此对账） */
    public static function refNo($orderNo)
    {
        return strtoupper(substr((string)$orderNo, -6));
    }

    public function pay(array $order, array $goods)
    {
        $cfg    = PayFactory::config('wechat_qr');
        $img    = '../' . ltrim((string)$cfg['qr_image'], '/');   // cashier.php 在 pay/ 下，往回跳一级
        $amount = number_format((float)$order['amount'], 2);
        $ref    = self::refNo($order['order_no']);
        $no     = htmlspecialchars($order['order_no']);
        $name   = htmlspecialchars((string)$cfg['account_name']);
        $note   = htmlspecialchars((string)$cfg['pay_note']);
        $csrf   = function_exists('xm_csrf_field') ? xm_csrf_field() : '';
        $claimed = !empty($order['claimed_at']);

        $claimedHtml = '';
        if ($claimed) {
            $claimedHtml = '<p class="xm-pay-tip">✔ 你已提交付款确认（' . htmlspecialchars($order['claimed_at'])
                         . '），管理员核实到账后会自动开通，一般几分钟内完成。</p>';
        }

        return <<<HTML
<div class="xm-qr-box">
    <img class="xm-qr-img" src="{$img}" alt="微信收款码" />
    <p class="xm-qr-amount">应付金额 <strong>¥ {$amount}</strong></p>
    <p class="xm-qr-ref">付款参考号：<b>{$ref}</b>（长按可复制）</p>
    <p class="xm-qr-tip">{$note}；收款人：{$name}</p>
    {$claimedHtml}
    <form method="post" action="../pay/cashier.php?no={$no}">
        {$csrf}
        <input type="hidden" name="claim" value="1" />
        <input type="hidden" name="no" value="{$no}" />
        <button type="submit" class="xm-pay-btn">我已完成付款</button>
    </form>
    <p class="xm-pay-tip">付款后管理员会尽快核实；核实通过前订单为「待付款」状态。</p>
</div>
HTML;
    }

    public function handleNotify()
    {
        /* 人工确认渠道：没有机器回调，到账靠管理员在后台核实 */
        http_response_code(400);
        exit('manual confirm channel');
    }
}
