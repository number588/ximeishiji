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
 *  pay.php —— 现金购买入口（薄调度层）
 * ----------------------------------------------------------------------------
 *  2026-10-29 改造：具体收款全部移到 pay/ 模块（多渠道驱动架构）。
 *  本文件只做三件事：
 *    1. 登录校验 → 商品校验 → 建/复用待付款订单；
 *    2. 跳到统一收银台 pay/cashier.php?no=订单号（渠道选择、渲染、
 *       回调验签都在 pay/ 里，见 pay/README.md）；
 *    3. 已购用户直接回详情页。
 *  金币购买仍走 inc/ajax_buy.php，不经过本文件。
 * ============================================================================
 */
require_once __DIR__ . '/inc/bootstrap.php';
UserRepository::startSession();

$user = UserRepository::currentUser();
if (!$user) {
    header('Location: user/login.php?back=' . urlencode($_SERVER['REQUEST_URI'] ?? 'index.php'));
    exit;
}

$code  = trim($_GET['code'] ?? $_POST['code'] ?? '');
$goods = $code !== '' ? GoodsRepository::fetchByCode($code) : null;
if (!$goods) {
    header('Location: index.php');
    exit;
}

/* 已购判定：仅虚拟商品「一次购买、永久下载」，已购直接回详情页；
   实物商品按库存多次购买——有库存即可重复下单，售罄由下方 hasStock 拦截，不再一刀切拦截 */
$isVirtualGoods = (string)($goods['xm_goods_type'] ?? '') === 'virtual';
if ($isVirtualGoods && OrderRepository::hasPaid((int)$user['id'], (int)$goods['id'])) {
    header('Location: goods.php?code=' . urlencode($code) . '&paid=1');
    exit;
}

/* 收款渠道可用性：管理员关闭演示且没配任何真实渠道时，禁止新建现金订单 */
if (!PayFactory::cashEnabled()) {
    header('Content-Type: text/html; charset=utf-8');
    echo '<link href="css/index.css" rel="stylesheet" type="text/css" />'
       . '<div style="max-width:600px;margin:120px auto;text-align:center;font-size:16px;color:#4A5A6A">'
       . '<p style="font-size:52px;margin-bottom:16px">💳</p>'
       . '<p>本站暂未开通在线支付，请联系管理员配置收款渠道。</p>'
       . '<p style="margin-top:20px"><a href="goods.php?code=' . urlencode($code) . '" style="color:#FF5000">← 返回商品页</a></p></div>';
    exit;
}

/* 售罄拦截：库存 -1 = 不限，0 = 卖完了 */
if (!GoodsRepository::hasStock($goods)) {
    header('Location: goods.php?code=' . urlencode($code) . '&soldout=1');
    exit;
}

/* 复用未支付订单，避免重复建单 */
$order = OrderRepository::latestOfUserGoods((int)$user['id'], (int)$goods['id'], 'pending');
if (!$order) {
    /* 销售开关：关售后不再新建订单（关闭前已生成的待支付订单仍可继续付） */
    if (!xm_sales_on($goods)) {
        header('Location: goods.php?code=' . urlencode($code) . '&sales_off=1');
        exit;
    }
    $no = OrderRepository::create((int)$user['id'], $goods, 'cash', 'pending');
    $order = $no ? OrderRepository::findByNo($no) : null;
}
if (!$order) {
    header('Location: goods.php?code=' . urlencode($code));
    exit;
}

/* 统一收银台（渠道渲染 / 支付动作 / 回调都在 pay/ 模块里） */
header('Location: pay/cashier.php?no=' . urlencode($order['order_no']) . '&code=' . urlencode($code));
exit;
