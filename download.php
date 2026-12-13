<?php

/**
 * ============================================================================
 *  版权所有 (c) amulet365
 *  联系邮箱：706306221@qq.com
 *  未经授权，不得复制、传播或用于商业用途。
 * ============================================================================
 */
/**
 * 下载中转页：校验「当前用户已购买该虚拟商品」后跳转真实下载地址
 * 用法：download.php?code=商品new_code
 */
require_once __DIR__ . '/inc/bootstrap.php';
UserRepository::startSession();

$user = UserRepository::currentUser();
$code = trim($_GET['code'] ?? '');
$goods = $code !== '' ? GoodsRepository::fetchByCode($code) : null;

/* 三个条件都满足才放行：已登录 / 商品存在且是虚拟 / 已支付 */
if (!$user || !$goods || $goods['xm_goods_type'] !== 'virtual'
    || !OrderRepository::hasPaid((int)$user['id'], (int)$goods['id'])) {
    header('Content-Type: text/html; charset=utf-8');
    echo '<div style="max-width:600px;margin:120px auto;text-align:center;font-size:16px;color:#4A5A6A">'
       . '<p style="font-size:48px">🔒</p><p>无下载权限：请先登录并购买该商品</p>'
       . '<p style="margin-top:16px"><a href="goods.php?code=' . htmlspecialchars($code, ENT_QUOTES, 'UTF-8')
       . '" style="color:#FF5000">← 回到商品页</a></p></div>';
    exit;
}

$url = trim((string)$goods['xm_download_url']);
if ($url === '') {
    header('Content-Type: text/html; charset=utf-8');
    echo '<div style="max-width:600px;margin:120px auto;text-align:center;font-size:16px;color:#4A5A6A">'
       . '<p>商家暂未上传下载地址，请联系客服</p></div>';
    exit;
}

header('Location: ' . $url);
