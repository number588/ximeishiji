<?php

/**
 * ============================================================================
 *  版权所有 (c) amulet365
 *  联系邮箱：706306221@qq.com
 *  未经授权，不得复制、传播或用于商业用途。
 * ============================================================================
 */
/**
 * 分类页 —— 西美市集（与首页完全同款样式）
 *
 * ★ 访问方式：
 *      catalog.php?mulu=8          某个分类（mulu 对应 pro_tag.tag_id / xie_content.key_biao）
 *      catalog.php?keywords=板材   搜索（头部搜索框提交到这里）
 *      catalog.php                 不传参数 = 全部内容（等同首页列表）
 *
 * ★ 与首页的关系：
 *      头部、商品卡、商品区、分页全部复用 inc/ 里的同一套模板与数据类，
 *      所以两个页面样式永远一致 —— 要改样式只改 css/index.css。
 *
 * ★ 标题自动变化（本页核心逻辑）：
 *      首页那个位置显示"每日热销"，进入本页后自动换成当前分类名：
 *          有 mulu     → 显示分类名，如「五金装饰/门锁」
 *          有 keywords → 显示「搜索：板材」
 *          都没有      → 显示「全部商品」
 *      想改首页那个标题，去 inc/config.php 的 $xm_default_title。
 */
require_once __DIR__ . '/inc/bootstrap.php';

/* ---- 1. 分类菜单数据（与首页共用） ---- */
$all_first_categories = CategoryRepository::fetchMenuTree();

/* ---- 2. 读取筛选条件 ---- */
$mulu     = isset($_GET['mulu'])     ? xm_int($_GET['mulu'], 0)        : 0;
$keywords = isset($_GET['keywords']) ? trim((string)$_GET['keywords']) : '';
$type     = isset($_GET['type'])     ? xm_int($_GET['type'], 0)        : 0;

/* 老站链接兼容：/index-MmQeabdedfiabdedfe.html 由 .htaccess 重写成本页 ?sec=…
   这里把加密串反查回一级分类 ID */
if ($type <= 0 && !empty($_GET['sec'])) {
    $type = CategoryRepository::fetchTypeIdBySec($_GET['sec']);
}

$filters  = array('mulu' => $mulu, 'keywords' => $keywords, 'type' => $type);

/* ---- 3. 决定区块标题（★ 这里是"跟着分类变文字"的地方） ---- */
$category_name = $mulu > 0 ? CategoryRepository::fetchTagName($mulu) : '';
if ($type > 0) {
    $type_name = CategoryRepository::fetchTypeName($type);
    if ($type_name !== '' && $category_name === '') {
        $category_name = $type_name;   // 一级分类页：直接用分类名
    }
}

if ($category_name !== '') {
    $page_title = $category_name;                 // 分类页：显示分类名
} elseif ($keywords !== '') {
    $page_title = '搜索：' . $keywords;            // 搜索页：显示关键词
} else {
    $page_title = '全部商品';                      // 兜底
}

/* ---- 4. 商品数据 + 分页 ---- */
$page       = xm_current_page();
$size       = Pager::pageSize();
$total      = ShowcaseRepository::countAll($filters);
$products   = ShowcaseRepository::fetchPaged($filters, $page, $size);
$pager_html = Pager::render($total, $page, $size, xm_build_url('catalog.php', $filters), $filters);
?>
<link href="css/index.css" rel="stylesheet" type="text/css" />
<?php echo Pager::renderStyleTag(); ?>

<?php xm_render_header($all_first_categories); ?>

<?php
/* 商品展示区：标题 = 当前分类名（上面第 3 步算出来的），
   分类页不再显示右上角"查看更多"（传空字符串即可隐藏） */
xm_render_showcase($products, $page_title, '', $pager_html);
?>

<!-- 跟随红框（与首页一致） -->
<div class="product-hover-ring" aria-hidden="true"></div>

<!-- 页面脚本：搜索校验 / 头部高度 / 分类菜单 / 跟随红框 / 下滑加载 -->
<?php xm_render_footer(); ?>
<script src="js/index.js"></script>
