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
 *  pay/PayDriverInterface.php —— 支付渠道驱动统一接口
 * ----------------------------------------------------------------------------
 *  每个支付渠道（微信/支付宝/第三方…）实现本接口，放在 drivers/ 目录下，
 *  文件名 = 渠道标识（如 drivers/epay.php ↔ 渠道标识 epay）。
 *  新增渠道三步：
 *    1. 写 drivers/xxx.php 实现 PayDriverInterface；
 *    2. 在 pay/config.php 的 $pay_channels['xxx'] 里补配置项；
 *    3. 后台「站点设置 → 收款渠道」里就会出现 xxx 供切换。
 * ============================================================================
 */

if (!defined('XM_INC')) {
    exit('Access Denied');
}

interface PayDriverInterface
{
    /** 渠道标识（英文，存 xm_order.pay_driver，如 'epay'） */
    public function name();

    /** 渠道显示名（中文，如 '易支付（第三方聚合）'） */
    public function label();

    /** 一句话说明（后台渠道列表 / 收银台提示用） */
    public function desc();

    /** 凭据是否配置齐备：齐备返回 true；未齐备收银台会提示管理员去改配置 */
    public function available();

    /** 未齐备时缺哪些项（返回中文数组，供后台/收银台展示） */
    public function missing();

    /**
     * 发起支付（收银台页面调用）。
     * 两种形态二选一：
     *   A. 跳转型（微信 Native 扫码返回 code_url / 支付宝跳网关 / 易支付跳网关）：
     *      自己 echo 渲染内容或 header 跳转，然后 exit；返回值无所谓。
     *   B. 内联型（demo / 个人收款码）：return HTML 字符串，
     *      由 cashier.php 套上页头页脚统一渲染。
     *
     * @param array $order xm_order 一行（order_no/amount/goods_title…）
     * @param array $goods xie_content 商品行（可为空数组）
     * @return string|void
     */
    public function pay(array $order, array $goods);

    /**
     * 异步通知处理（notify.php?driver=渠道 分发过来）。
     * 职责：验签 → 校验金额 → OrderRepository::markPaid(订单号) →
     *       按渠道要求的格式 echo 应答（如 'success' / JSON）并 exit。
     * 个人收款码这类「人工确认」渠道：实现为直接 exit('manual') 即可。
     */
    public function handleNotify();
}
