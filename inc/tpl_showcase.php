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
 *  inc/tpl_showcase.php —— 商品展示区模板（首页 / 分类页共用）
 * ----------------------------------------------------------------------------
 *  ★ 用法：
 *        xm_render_showcase($products, '每日热销', 'catalog.php', $pager_html);
 *
 *  ★ 参数：
 *      $products    商品数组（ShowcaseRepository 返回）
 *      $title       区块标题（首页"每日热销"，分类页自动换成分类名）
 *      $more_url    右上角"查看更多"链接；传空字符串则不显示
 *      $pager_html  分页 HTML，由 Pager::render() 生成（翻页条 或 下滑加载条）
 *
 *  ★ 样式：css/index.css 第 18 节（商品卡）、第 21 节（分页 / 加载更多）
 * ============================================================================
 */

if (!defined('XM_INC')) {
    exit('Access Denied');
}

/**
 * 输出整个商品展示区
 *
 * @param array  $products
 * @param string $title
 * @param string $more_url
 * @param string $pager_html
 */
function xm_render_showcase(array $products, $title = '每日热销', $more_url = '', $pager_html = '')
{
    ?>
<!-- 产品展示区：一排 --ps-cols 个产品卡 -->
<section class="product-showcase">
    <div class="container">

        <!-- 标题行：左标题 + 右"查看更多" -->
        <div class="product-head">
            <h2 class="product-title"><?php echo xm_text($title); ?></h2>
            <?php if ($more_url !== ''): ?>
            <a class="product-more" href="<?php echo xm_text($more_url); ?>">查看更多 »</a>
            <?php endif; ?>
        </div>

        <?php if (empty($products)): ?>
        <!-- 没数据时的提示：保持同样的容器结构，页面不会塌 -->
        <div class="product-empty">暂无相关内容，换个分类或关键词看看～</div>
        <?php else: ?>
        <!-- 产品网格：由 $products 循环生成（卡片模板见 inc/tpl_product_card.php） -->
        <div class="product-grid">
            <?php foreach ($products as $p): ?>
            <?php xm_render_product_card($p); ?>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <!-- 分页区：经典翻页条 或 下滑加载提示条（由 Pager::render() 生成） -->
        <?php echo $pager_html; ?>

    </div>
</section>
    <?php
}
