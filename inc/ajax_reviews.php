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
 *  inc/ajax_reviews.php —— 商品评价分页加载（JSON）
 * ----------------------------------------------------------------------------
 *  入参：code  商品识别码（xie_content.new_code）
 *        page  页码，从 2 开始（第 1 页随详情页输出）
 *  返回：{ok, html, hasMore, page}
 *  调用方：js/goods.js 的「查看更多评价」按钮
 * ============================================================================
 */

require_once __DIR__ . '/bootstrap.php';

while (ob_get_level() > 0) {
    ob_end_clean();
}
header('Content-Type: application/json; charset=utf-8');

function rv_json($data)
{
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

$code = trim((string)($_GET['code'] ?? ''));
$page = max(2, xm_int($_GET['page'] ?? 2, 2));

$goods = $code !== '' ? GoodsRepository::fetchByCode($code) : null;
if (!$goods) {
    rv_json(array('ok' => false, 'msg' => '商品不存在'));
}

$data = ReviewRepository::listForGoods((int)$goods['id'], $page, ReviewRepository::PAGE_SIZE);
$html = '';
foreach ($data['list'] as $r) {
    $html .= ReviewRepository::renderItem($r);
}

rv_json(array(
    'ok'      => true,
    'html'    => $html,
    'hasMore' => $data['hasMore'],
    'page'    => $page,
    'count'   => count($data['list']),
));
