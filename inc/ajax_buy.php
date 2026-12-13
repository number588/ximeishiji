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
 *  inc/ajax_buy.php —— 金币购买接口（POST）
 * ----------------------------------------------------------------------------
 *  入参：code = 商品 new_code
 *  逻辑：登录校验 → 商品校验（必须是金币支付） → 已购直接返回下载信息
 *        → 扣金币（原子） → 生成已支付订单 → 返回下载地址/提取码
 *  返回：JSON {ok, msg, coins, download_url, download_code, goods_type}
 * ============================================================================
 */

require_once __DIR__ . '/bootstrap.php';

/* global.php 里开过 ob_start()，这里先清掉缓冲区，保证返回的是纯 JSON */
while (ob_get_level() > 0) {
    ob_end_clean();
}
header('Content-Type: application/json; charset=utf-8');

function xm_buy_json($ok, $msg = '', $extra = array())
{
    echo json_encode(array_merge(array('ok' => $ok, 'msg' => $msg), $extra), JSON_UNESCAPED_UNICODE);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    xm_buy_json(false, '请求方式错误');
}

/* CSRF 校验：防止第三方页面借用用户登录态偷偷下单扣金币。
   令牌由详情页 <meta name="xm-csrf"> 输出，js/goods.js 提交时带上。 */
if (!xm_csrf_check()) {
    xm_buy_json(false, '安全校验已过期，请刷新页面后重试', array('csrf_fail' => 1));
}

UserRepository::startSession();
$user = UserRepository::currentUser();
if (!$user) {
    xm_buy_json(false, '请先登录', array('need_login' => 1));
}

$code  = trim($_POST['code'] ?? '');
$goods = $code !== '' ? GoodsRepository::fetchByCode($code) : null;
if (!$goods) {
    xm_buy_json(false, '商品不存在或已下架');
}

/* 已买过短路：仅虚拟商品适用（一次购买、永久下载，不重复扣款）。
   实物商品按库存多次购买——已购用户只要还有库存就继续走下面的扣款下单流程，
   售罄由 hasStock 拦截，避免「已购即白拿」的漏洞。 */
$isVirtualGoods = (string)($goods['xm_goods_type'] ?? '') === 'virtual';
if ($isVirtualGoods && OrderRepository::hasPaid((int)$user['id'], (int)$goods['id'])) {
    xm_buy_json(true, '您已购买过该商品', array(
        'coins'        => round((float)$user['coins'], 2),
        'download_url' => (string)$goods['xm_download_url'],
        'download_code'=> (string)$goods['xm_download_code'],
        'goods_type'   => (string)$goods['xm_goods_type'],
    ));
}

/* 销售开关：后台关闭全站销售且该商品未单独开售 → 服务端直接拒绝（防止有人绕过页面直接调接口） */
if (!xm_sales_on($goods)) {
    xm_buy_json(false, '本站已暂停线上下单，请联系商家购买', array('sales_off' => 1));
}

/* 只有「金币支付」的商品走这里；现金商品跳收银台 */
if (($goods['xm_pay_type'] ?? '') !== 'coin') {
    xm_buy_json(false, '该商品不支持金币支付', array('goto_cash' => 1));
}

/* 库存校验：售罄不可购买（库存 -1 = 不限） */
if (!GoodsRepository::hasStock($goods)) {
    xm_buy_json(false, '该商品已售罄，看看其它好物吧', array('sold_out' => 1));
}

$amount = round((float)$goods['xm_price'], 2);
if ($amount < 0) {
    xm_buy_json(false, '商品价格异常');
}

/* 优惠券（可选）：金币支付在扣款前核销 */
$couponItemId = 0; $couponAmount = 0; $final = $amount;
$ci = xm_int($_POST['coupon_item_id'] ?? 0, 0);
if ($ci > 0) {
    list($okC, $coupon, $errC) = CouponRepository::usableFor((int)$user['id'], $ci, $amount);
    if (!$okC) {
        xm_buy_json(false, $errC);
    }
    $couponItemId = $ci;
    $couponAmount = min((float)$coupon['amount'], $amount);
    $final = round($amount - $couponAmount, 2);
}

/* 扣金币（原子：余额不足自动回滚） */
list($ok, $err) = UserRepository::trySpendCoins((int)$user['id'], $final);
if (!$ok) {
    xm_buy_json(false, $err, array('need_recharge' => 1));
}

/* 生成已支付订单（用券后金额，并记录用券信息） */
/* ★ 收货地址：用户下单时选用的地址 id（0 = 用默认地址）；快照由 create() 内部生成 */
$addressId = xm_int($_POST['address_id'] ?? 0, 0);
$orderNo = OrderRepository::create((int)$user['id'], $goods, 'coin', 'paid', $final, $couponItemId, $couponAmount, $addressId);
if (!$orderNo) {
    /* 订单落库失败要退回金币，避免扣了钱没订单 */
    UserRepository::addCoins((int)$user['id'], $final);
    xm_buy_json(false, '下单失败，金币已退回，请重试');
}

/* 支付成功：扣 1 件库存（-1=不限；有限库存售罄时订单照常成立，不会减成负数） */
GoodsRepository::deductStock((int)$goods['id']);

/* 核销优惠券 */
if ($couponItemId > 0) {
    CouponRepository::redeem($couponItemId, $orderNo);
}

$left = round((float)$user['coins'] - $final, 2);
xm_buy_json(true, $couponAmount > 0 ? '支付成功（已用券抵扣 ' . number_format($couponAmount, 2) . '）' : '支付成功', array(
    'coins'         => $left,
    'goods_type'    => (string)$goods['xm_goods_type'],
    'download_url'  => (string)$goods['xm_download_url'],
    'download_code' => (string)$goods['xm_download_code'],
    'order_no'      => $orderNo,
));
