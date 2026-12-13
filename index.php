<?php

/**
 * ============================================================================
 *  版权所有 (c) amulet365
 *  联系邮箱：706306221@qq.com
 *  未经授权，不得复制、传播或用于商业用途。
 * ============================================================================
 */
/**
 * 首页 —— 西美市集
 *
 * ★ 本文件只负责「页面骨架」：引样式、放头部、放商品区。
 * ★ 所有 PHP 逻辑都在 inc/：
 *      inc/config.php              数量 / 每页条数 / 字段映射 / 标题文字（改效果改这里）
 *      inc/ShowcaseRepository.php  商品数据查询（改 SQL 改这里）
 *      inc/CategoryRepository.php  分类菜单数据
 *      inc/Pager.php               分页（模式开关在 global.php 的 XM_PAGE_MODE）
 *      inc/tpl_*.php               头部 / 商品卡 / 商品区模板
 *      inc/helpers.php             工具函数
 *      inc/bootstrap.php           统一入口
 * ★ 样式：css/index.css（含分页与加载更多在第 21 节）；脚本：js/index.js
 */
require_once __DIR__ . '/inc/bootstrap.php';

/* ---- 1. 分类菜单数据（顶部「全部分类」两级） ---- */
$all_first_categories = CategoryRepository::fetchMenuTree();

/* ---- 2. 商品数据（首页不筛选，取全部上架内容） ---- */
$filters  = array();
$page     = xm_current_page();                 // 当前页码（URL 上的 ?page=2）
$size     = Pager::pageSize();                 // 每页几条（inc/config.php 的 $xm_page_cfg）
$total    = ShowcaseRepository::countAll($filters);
$products = ShowcaseRepository::fetchPaged($filters, $page, $size);

/* ---- 3. 分页 HTML（经典翻页条 或 下滑加载条，由 global.php 的开关决定） ---- */
$pager_html = Pager::render($total, $page, $size, xm_build_url('index.php'), $filters);
?>
<link href="css/index.css" rel="stylesheet" type="text/css" />
<?php echo Pager::renderStyleTag(); ?>

<?php
/* ==========================================================================
   页面结构（自上而下）
   --------------------------------------------------------------------------
   1. 公共头部 + 全部分类面板  → inc/tpl_header.php（样式：css/index.css 03~14 节）
   2. 首屏 Banner（可选）      → 开关/皮肤：inc/config.php 的 $xm_banner_cfg；模板 inc/tpl_banner.php
   3. 商品展示区「每日热销」    → inc/tpl_showcase.php（样式：第 18 节）
      ★ 分页在第 21 节：经典翻页用 css/fenye.css，下滑加载用 .product-loadmore
   4. 跟随红框 + 页面脚本      → js/index.js（模块 1~5）

   ★ 标题文字：首页是"每日热销"（$xm_default_title，在 inc/config.php 里改）；
     进入分类页后同一位置会自动变成分类名，见 catalog.php。
   ========================================================================== */
?>

<?php xm_render_header($all_first_categories); ?>

<?php if (!empty($xm_banner_cfg['enabled'])): ?>
    <?php
    /* 首屏 Banner（皮肤机制）：开关/风格/文案全部在 inc/config.php 的 $xm_banner_cfg
       皮肤文件在 css/banner/skin-*.css，换皮肤只改 $xm_banner_cfg['style'] */
    include __DIR__ . '/inc/tpl_banner.php';
    ?>
<?php endif; ?>

<?php
/* 商品展示区：标题 = $xm_default_title（默认"每日热销"），
   右上角"查看更多"指向分类页 catalog.php */
xm_render_showcase($products, $xm_default_title, 'catalog.php', $pager_html);
?>

<!-- 跟随红框：鼠标滑过产品卡时，JS 会把红框平滑移到该卡片位置。
     全站唯一的空容器，不需要改 -->
<div class="product-hover-ring" aria-hidden="true"></div>

<!-- 页面脚本：5 个模块的详细说明见 js/index.js 文件头 -->
<?php xm_render_footer(); ?>
<script src="js/index.js"></script>
