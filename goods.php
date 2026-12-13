<?php

/**
 * ============================================================================
 *  版权所有 (c) amulet365
 *  联系邮箱：706306221@qq.com
 *  未经授权，不得复制、传播或用于商业用途。
 * ============================================================================
 */
/**
 * 商品详情页 —— 西美市集
 * 用法：goods.php?code=商品识别码(xie_content.new_code)
 * 逻辑全在 inc/：GoodsRepository / UserRepository / OrderRepository / tpl_goods.php
 */
require_once __DIR__ . '/inc/bootstrap.php';
UserRepository::startSession();

$code  = isset($_GET['code']) ? trim((string)$_GET['code']) : '';
$goods = $code !== '' ? GoodsRepository::fetchByCode($code) : null;

if (!$goods) {
    header('Content-Type: text/html; charset=utf-8');
    echo '<link href="css/index.css" rel="stylesheet" type="text/css" />'
       . '<div style="max-width:600px;margin:120px auto;text-align:center;font-size:16px;color:#4A5A6A">'
       . '<p style="font-size:52px;margin-bottom:16px">🧐</p>'
       . '<p>商品不存在或已下架</p>'
       . '<p style="margin-top:20px"><a href="index.php" style="color:#FF5000">← 回首页逛逛</a></p></div>';
    exit;
}

$user    = UserRepository::currentUser();
$cats    = CategoryRepository::fetchMenuTree();
$hasPaid = $user ? OrderRepository::hasPaid((int)$user['id'], (int)$goods['id']) : false;

include __DIR__ . '/inc/tpl_goods.php';
