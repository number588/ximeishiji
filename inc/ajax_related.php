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
 *  inc/ajax_related.php —— 商品详情页「相关推荐」接口（GET）
 * ----------------------------------------------------------------------------
 *  入参：code=商品new_code  page=第几页（从 1 开始）
 *  逻辑：取同分类(key_biao)的上架商品，排除当前商品；分类内不够时用最新商品补齐
 *  返回：JSON {ok, page, hasMore, html}（html 是渲染好的商品卡，前端直接追加）
 * ============================================================================
 */
require_once __DIR__ . '/bootstrap.php';

while (ob_get_level() > 0) {
    ob_end_clean();
}
header('Content-Type: application/json; charset=utf-8');

$code  = trim($_GET['code'] ?? '');
$page  = max(1, xm_int($_GET['page'] ?? 1, 1));
$size  = 6;   /* 一次加载一排（6 个） */

$goods = $code !== '' ? GoodsRepository::fetchByCode($code) : null;
if (!$goods) {
    echo json_encode(array('ok' => false, 'msg' => '商品不存在'));
    exit;
}

$goodsId = (int)$goods['id'];
$cat     = xm_int($goods['key_biao'], 0);
$offset  = ($page - 1) * $size;

/* 同分类优先（排除当前商品），不足一页时允许跨分类由最新商品补位 */
$sql = "select " . ShowcaseRepository::FIELDS . " from `xie_content`
        where `con_onoff`='1' and `type`<>'6' and `id`<>{$goodsId}
          and (`key_biao`={$cat} or `id` in (
              select `id` from (select `id` from `xie_content`
                               where `con_onoff`='1' and `type`<>'6' and `id`<>{$goodsId}
                               order by `lists` desc limit 60) t
          ))
        order by (`key_biao`={$cat}) desc, `lists` desc
        limit {$size} offset {$offset}";

$res  = mysqli_query($connect, $sql);
$list = array();
$i = 0;
global $xm_showcase_cfg;
$cfg = $xm_showcase_cfg;
while ($row = mysqli_fetch_assoc($res)) {
    $icon = $cfg['placeholder']['icons'][($offset + $i) % count($cfg['placeholder']['icons'])];
    $bg   = $cfg['placeholder']['bgs'][($offset + $i) % count($cfg['placeholder']['bgs'])];
    $list[] = array(
        'id'    => (int)$row['id'],
        'name'  => xm_cut(trim((string)$row['title']), (int)$cfg['title_limit']),
        'tags'  => xm_filter_tags(xm_split_tags($row['keywords'], 0), $cfg['tags_exclude'], (int)$cfg['tags_max_len']),
        'price' => xm_int($row['xie_numbers'], 0) > 0 ? (string)xm_int($row['xie_numbers'], 0) : '',
        'sales' => xm_stars($row['star1']),
        'link'  => xm_detail_url($row, $cfg['detail_rules']),
        'image' => xm_image_url($row['new_showpic'], $cfg['img_dir'], $icon, $bg),
    );
    $i++;
}

$html = '';
foreach ($list as $item) {
    $html .= xm_render_product_card($item, true);   /* true = 返回字符串而不直接输出 */
}

$hasMore = count($list) >= $size;
echo json_encode(array(
    'ok'      => true,
    'page'    => $page,
    'hasMore' => $hasMore,
    'total'   => count($list),
    'html'    => $html,
), JSON_UNESCAPED_UNICODE);
