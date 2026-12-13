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
 *  inc/tpl_product_card.php —— 单张商品卡模板（唯一来源）
 * ----------------------------------------------------------------------------
 *  ★ 为什么要单独放一个文件：
 *      首页、分类页、下滑加载的接口（ajax）都要渲染商品卡，
 *      把 HTML 集中在这里，三处样式永远一致，改一次三处同时生效。
 *
 *  ★ 用法：
 *        foreach ($products as $p) { xm_render_product_card($p); }
 *
 *  ★ 结构（与 css/index.css 第 18 节一一对应）：
 *      a.product-card
 *        ├ div.product-media   ① 方形圆角大图 + 右上角小叉号
 *        ├ h3.product-name     ② 标题（最多两行）
 *        ├ div.product-tags    ③ 标签行
 *        └ div.product-price   ④ 价格行：左价格 + 右销量
 * ============================================================================
 */

if (!defined('XM_INC')) {
    exit('Access Denied');
}

/**
 * 输出一张商品卡
 *
 * @param array $p ShowcaseRepository 返回的单项（见该类文件头的结构说明）
 */
function xm_render_product_card(array $p, $return = false)
{
    /* $return = true 时返回 HTML 字符串而不直接输出（ajax 接口用） */
    if ($return) {
        ob_start();
        xm_render_product_card($p);
        $html = ob_get_clean();
        return $html;
    }
    global $xm_showcase_cfg;

    // 价格符号与缺价文案（在 inc/config.php 里改）
    $price_symbol = isset($xm_showcase_cfg['price_symbol']) ? $xm_showcase_cfg['price_symbol'] : '¥';
    $price_empty  = isset($xm_showcase_cfg['price_empty'])  ? $xm_showcase_cfg['price_empty']  : '面议';

    $name  = isset($p['name'])  ? $p['name']  : '';
    $tags  = isset($p['tags'])  ? $p['tags']  : array();
    $price = isset($p['price']) ? $p['price'] : '';
    $sales = isset($p['sales']) ? $p['sales'] : '';
    $link  = isset($p['link'])  ? $p['link']  : '#';
    $image = isset($p['image']) ? $p['image'] : '';
    ?>
            <a class="product-card" href="<?php echo xm_text($link); ?>">
                <!-- ① 商品大图：4:3（与源图比例一致）+ 圆角；object-fit 完整显示不裁切 -->
                <div class="product-media">
                    <img src="<?php echo xm_text($image); ?>"
                         alt="<?php echo xm_text($name); ?>">
                    <!-- 右上角小叉号：透明背景 + 淡色，鼠标滑过变醒目（样式见 CSS .product-plus） -->
                    <span class="product-plus" aria-hidden="true">&times;</span>
                </div>
                <!-- ② 商品标题 -->
                <h3 class="product-name"><?php echo xm_text($name); ?></h3>
                <!-- ③ 服务标签行：含"降/折"的标签自动标成主色 -->
                <?php if (!empty($tags)): ?>
                <div class="product-tags">
                    <?php foreach ($tags as $tag): ?>
                    <?php $isPromo = (strpos($tag, '降') !== false || strpos($tag, '折') !== false); ?>
                    <span class="product-tag<?php echo $isPromo ? ' is-promo' : ''; ?>"><?php echo xm_text($tag); ?></span>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
                <!-- ④ 价格行：左为现价，右为销量/评分。
                     后台关闭全站销售后（且该商品未单独开售）整行隐藏，不露价 -->
                <?php if (!empty($p['sellable'])): ?>
                <div class="product-price">
                    <span class="price-main">
                        <?php if ($price !== ''): ?>
                        <?php if ($price_symbol !== ''): ?><span class="price-symbol"><?php echo xm_text($price_symbol); ?></span><?php endif; ?>
                        <span class="price-now"><?php echo xm_text($price); ?><?php if (!empty($p['decimal'])): ?><span class="price-decimal">.<?php echo xm_text($p['decimal']); ?></span><?php endif; ?></span>
                        <?php else: ?>
                        <span class="price-now"><?php echo xm_text($price_empty); ?></span>
                        <?php endif; ?>
                    </span>
                    <?php if (!empty($sales)): ?>
                    <span class="price-sales"><?php echo xm_text($sales); ?></span>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            </a>
    <?php
}
