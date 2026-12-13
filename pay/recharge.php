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
 *  pay/recharge.php —— 金币充值建单入口
 * ----------------------------------------------------------------------------
 *  用户中心「账户信息」tab 的充值表单 POST 到这里：
 *    amount  充值金额（元，1 ~ 100000，1 金币 = 1 元）
 *    channel wechat=微信充值 / alipay=支付宝充值（用户二选一的两个按钮）
 *  处理：登录 + CSRF + 金额校验 → 按品牌解析可用渠道（官方优先，个人码
 *  /易支付兜底）→ 建充值单（RCH 开头，渠道绑定在建单时刻）→ 跳统一收银台。
 *
 *  仅接受 POST；普通 GET 访问直接回用户中心。
 * ============================================================================
 */

require_once __DIR__ . '/../inc/bootstrap.php';
require_once __DIR__ . '/RechargeRepository.php';
UserRepository::startSession();

$user = UserRepository::currentUser();
$back = '../user/index.php?tab=account';

if (!$user || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Location: ' . $back);
    exit;
}

/* CSRF：建单涉及资金，必须来自本站正常表单 */
if (!xm_csrf_check()) {
    header('Location: ' . $back . '&err=' . urlencode('页面已过期，请刷新后重试'));
    exit;
}

$amount  = round((float)($_POST['amount'] ?? 0), 2);
$channel = (string)($_POST['channel'] ?? '');

if ($amount < RechargeRepository::MIN_AMOUNT || $amount > RechargeRepository::MAX_AMOUNT) {
    header('Location: ' . $back . '&err=' . urlencode('请输入 ' . RechargeRepository::MIN_AMOUNT . ' ~ ' . RechargeRepository::MAX_AMOUNT . ' 之间的金额'));
    exit;
}

/* 品牌解析：站点配置了哪些微信/支付宝渠道，就用哪个（建单后渠道不再变） */
$brands  = RechargeRepository::availableBrands();
$driver  = isset($brands[$channel]) ? $brands[$channel] : '';
if ($driver === '') {
    $brandName = $channel === 'wechat' ? '微信' : '支付宝';
    header('Location: ' . $back . '&err=' . urlencode($brandName . '充值渠道尚未开通，请联系管理员在 pay/config.php 配置'));
    exit;
}

$no = RechargeRepository::create((int)$user['id'], $amount, $driver);
if (!$no) {
    header('Location: ' . $back . '&err=' . urlencode('充值单创建失败，请稍后重试'));
    exit;
}

PayFactory::log('info', '[recharge] 建单 ' . $no . ' ¥' . number_format($amount, 2) . ' 渠道=' . $driver);
header('Location: cashier.php?no=' . urlencode($no));
exit;
