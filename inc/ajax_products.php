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
 *  inc/ajax_products.php —— 「下滑自动加载」的数据接口
 * ----------------------------------------------------------------------------
 *  ★ 谁在用它：js/index.js 的「模块 5」，页面滚到底部时自动请求这里
 *  ★ 什么时候用：global.php 里 define('XM_PAGE_MODE', 'infinite') 时才生效
 *  ★ 请求参数（GET）：
 *        mulu      分类 ID（可选，对应 xie_content.key_biao）
 *        keywords  搜索关键词（可选）
 *        page      要第几页（默认 1）
 *  ★ 返回 JSON：
 *        {"ok":1,"page":2,"size":18,"total":229,"hasMore":true,"html":"<a class=…>…"}
 *      html 是渲染好的商品卡 HTML，前端直接追加到 .product-grid 末尾即可，
 *      卡片模板仍走 inc/tpl_product_card.php，和首页/分类页完全一致。
 * ============================================================================
 */

require_once __DIR__ . '/bootstrap.php';

/* global.php 里开过 ob_start()，这里先清掉缓冲区，保证返回的是纯 JSON */
while (ob_get_level() > 0) {
    ob_end_clean();
}
header('Content-Type: application/json; charset=utf-8');

/* ---- 接收参数 ---- */
$filters = array(
    'mulu'     => isset($_GET['mulu'])     ? xm_int($_GET['mulu'], 0)        : 0,
    'keywords' => isset($_GET['keywords']) ? trim((string)$_GET['keywords']) : '',
);
$page = xm_current_page('page');
$size = Pager::pageSize();

/* ---- 查数据 ---- */
$products = ShowcaseRepository::fetchPaged($filters, $page, $size);
$total    = ShowcaseRepository::countAll($filters);

/* ---- 渲染成 HTML（与页面共用同一份卡片模板） ---- */
$html = '';
foreach ($products as $p) {
    ob_start();
    xm_render_product_card($p);
    $html .= ob_get_clean();
}

/* ---- 输出结果 ---- */
echo json_encode(array(
    'ok'      => 1,
    'page'    => $page,
    'size'    => $size,
    'total'   => $total,
    'count'   => count($products),
    'hasMore' => ($page * $size) < $total,
    'html'    => $html,
), JSON_UNESCAPED_UNICODE);

exit;
