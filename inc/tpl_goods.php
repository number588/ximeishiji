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
 *  inc/tpl_goods.php —— 商品详情页模板
 * ----------------------------------------------------------------------------
 *  布局（对照参考稿）：
 *    头部 = 首页同款公共头部
 *    左列（随页面滚动）：
 *      大图 + 缩略图（xm_t_gallery 开关）
 *      tab 锚点：参数信息(xm_t_params) / 图文详情 / 用户评价
 *      参数区 → 图文详情（content 字段 HTML） → 评价区
 *    右列（position:sticky 固定不随滚动）：
 *      标题 / 星级 / 价格 / 立即购买 / 客服·进店·收藏(xm_t_*开关) / 服务说明 / 数量
 *    弹窗：① 购买详情（虚拟商品结算）② 下载详情（虚拟商品支付成功后）
 *  本模板用到（由 goods.php 准备）：
 *    $goods / $user / $hasPaid / $cats / $xm_goods_cfg / $xm_showcase_cfg
 * ============================================================================
 */

if (!defined('XM_INC')) {
    exit('Access Denied');
}

/* ---------- 页面数据准备 ---------- */
$g_cfg   = is_array($xm_goods_cfg)    ? $xm_goods_cfg    : array();
$s_cfg   = is_array($xm_showcase_cfg) ? $xm_showcase_cfg : array();

$gId    = xm_int($goods['id'], 0);
$gTitle = (string)$goods['title'];
$gBrief = trim((string)($goods['xie_brief'] ?? ''));           /* 卖点简介（标题下方一句话） */
$gPrice = round((float)$goods['xm_price'], 2);
$payRaw = (string)($goods['xm_pay_type'] ?? 'cash');
$payT   = $payRaw === 'coin' ? 'coin' : ($payRaw === 'reward' ? 'reward' : 'cash');
$gTypeRaw = (string)($goods['xm_goods_type'] ?? 'physical');
$gType  = $gTypeRaw === 'virtual' ? 'virtual' : ($gTypeRaw === 'article' ? 'article' : 'physical');

/* 库存：-1=不限（不显示库存条），0=售罄（禁购买），>0=显示剩余件数 */
$gStock = xm_int($goods['xm_stock'] ?? -1, -1);
$soldOut = ($gStock === 0);

$isVirtual = ($gType === 'virtual');
$isArticle = ($gType === 'article');
/* 打赏与现金都显示 ¥；金币显示「金币」 */
$priceLabel = ($payT === 'coin') ? '金币' : '¥';
$priceText  = number_format($gPrice, 2);

/* ---------- 销售开关 / 二维码（2026-11-02 新增） ----------
   $sellable = 本商品现在能不能卖（全站开关 + 单商品单独开售）
   $qrImg    = 二维码图片地址，只受「二维码开关」控制，与销售开关无关
   ★ 关售后详情页不显示价格与购买按钮，改为展示 作者 / 地址 / 电话，引导线下联系 */
$sellable = xm_sales_on($goods);
$qrImg    = ((string) xm_setting('site.qr_enabled', '1') !== '0') ? GoodsQr::urlOf($goods) : '';
$gAuthor  = xm_goods_author($goods);
$gPhone   = trim((string) ($goods['new_website'] ?? ''));
$gAddr    = trim((string) ($goods['addresss'] ?? ''));

/* 图片：商品轮播图（2026-12-09 多图）——优先 xm_images 的真实多图 */
$imgDir  = isset($s_cfg['img_dir']) ? $s_cfg['img_dir'] : 'img/';
$gallery = function_exists('xm_gallery_urls') ? xm_gallery_urls($goods, $imgDir) : array();
$mainImg = !empty($gallery) ? $gallery[0]
         : xm_image_url((string)$goods['new_showpic'], $imgDir, '📦', '#FDEBD0');
$icons   = isset($s_cfg['placeholder']['icons']) ? $s_cfg['placeholder']['icons'] : array('📦');
$bgs     = isset($s_cfg['placeholder']['bgs'])   ? $s_cfg['placeholder']['bgs']   : array('#F3F4F6');

/* 缩略图：真实多图全部列出；只有一张且开了占位开关时，才补占位图标 */
$thumbs = array();
foreach ($gallery as $gi => $gurl) {
    $thumbs[] = array('img' => $gurl, 'ph' => '');
}
if (count($thumbs) <= 1 && !empty($goods['xm_t_gallery'])) {
    $phIcons = array('🖼️', '🪵', '🔩', '🚿');
    for ($i = 0; $i < 3; $i++) {
        $thumbs[] = array('img' => '', 'ph' => $phIcons[$i % count($phIcons)], 'bg' => $bgs[($i + 1) % count($bgs)]);
    }
}

/* 参数信息（来自现有字段整理） */
$catName = '';
foreach ((array)$cats as $c) {
    if (xm_int($c['tag_id'] ?? 0, 0) === xm_int($goods['key_biao'], 0)) { $catName = $c['tag_name'] ?? ''; break; }
}
$params = array(
    array('分类',   $catName !== '' ? $catName : ('编号 ' . xm_int($goods['key_biao'], 0))),
    array('星级',   xm_stars($goods['star1'])),
    array('商户',   (string)$goods['username']),
    array('地址',   (string)$goods['addresss']),
    array('上架时间', (string)$goods['da_ta']),
    array('商品类型', $isVirtual ? '虚拟商品（支付后即可下载）' : ($isArticle ? '信息文章' : '实物商品')),
    array('支付方式', $payT === 'coin' ? '金币支付' : ($payT === 'reward' ? '打赏' : '现金支付')),
);

$serviceName = (string)$goods['username'];
$backUrl = 'goods.php?code=' . urlencode((string)$goods['new_code']);

/* 优惠券：金币支付弹窗里可选的券（2026-10-30 新增） */
$modalCoupons = array();
if (isset($user) && $user && $payT === 'coin' && !$hasPaid && !$soldOut) {
    foreach (CouponRepository::listByUser((int)$user['id'], 'unused') as $ci) {
        list($okC, , ) = CouponRepository::usableFor((int)$user['id'], (int)$ci['id'], $gPrice);
        if ($okC) { $modalCoupons[] = $ci; }
    }
}

/* 收货地址：实体商品购买弹窗里可选（2026-12-06 新增）；虚拟商品不需要收货地址 */
$modalAddresses = array();
if (isset($user) && $user && !$isVirtual && !$isArticle && !$hasPaid && !$soldOut) {
    $modalAddresses = AddressRepository::listOf((int)$user['id']);
}

/* 评价数据：统计 + 首屏列表（2026-10-30 评价体系新增） */
$rvStats = ReviewRepository::statsForGoods($gId);
$rvPage  = ReviewRepository::listForGoods($gId, 1, ReviewRepository::PAGE_SIZE);
$rvList  = $rvPage['list'];
/* 已购用户是否还有可评订单（有 → 显示「写评价」入口；?reviewed=1 提交成功回跳） */
$userReviewedAll = false;
$rvWriteOk = false;
if (isset($user) && $user && $hasPaid) {
    if (isset($_GET['reviewed'])) { $rvWriteOk = true; }
    $userReviewedAll = ReviewRepository::latestReviewableOrder((int)$user['id'], $gId) === null;
}

/* 收藏状态（登录后展示实心爱心） */
$favActive = false;
if (isset($user) && $user) {
    $favActive = in_array($gId, UserRepository::favoriteIds((int)$user['id']), true);
}
?>
<link href="css/index.css" rel="stylesheet" type="text/css" />
<link href="css/goods.css" rel="stylesheet" type="text/css" />
<!-- 富文本正文样式：与后台 TinyMCE 编辑器内部共用同一份（css/rich-content.css），
     保证「后台排版时看到的」＝「访客看到的样子」 -->
<link href="css/rich-content.css" rel="stylesheet" type="text/css" />

<div id="goodsPage"
     data-code="<?php echo htmlspecialchars((string)$goods['new_code'], ENT_QUOTES, 'UTF-8'); ?>"
     data-price="<?php echo $priceText; ?>"
     data-pay="<?php echo $payT; ?>"
     data-gtype="<?php echo $gType; ?>"
     data-logged="<?php echo $user ? '1' : '0'; ?>"
     data-paid="<?php echo $hasPaid ? '1' : '0'; ?>"
     data-soldout="<?php echo $soldOut ? '1' : '0'; ?>"
     data-sales="<?php echo $sellable ? '1' : '0'; ?>"
     data-payoff="<?php echo (class_exists('PayFactory') && !PayFactory::cashEnabled()) ? '1' : '0'; ?>">

<?php xm_render_header($cats); ?>

<div class="goods-wrap">
    <div class="goods-crumb">
        <a href="index.php">首页</a><span>›</span>
        <?php if ($catName !== ''): ?>
            <a href="catalog.php?mulu=<?php echo xm_int($goods['key_biao'], 0); ?>"><?php echo xm_text($catName); ?></a><span>›</span>
        <?php endif; ?>
        <em><?php echo xm_text(xm_cut($gTitle, 20)); ?></em>
    </div>

    <div class="goods-main">
        <!-- ══════════ 左列：图片 + 详情（随页面滚动） ══════════ -->
        <div class="goods-left">

            <div class="goods-gallery">
                <div class="goods-gallery-main" id="galleryMain">
                    <img src="<?php echo htmlspecialchars($mainImg, ENT_QUOTES, 'UTF-8'); ?>" alt="<?php echo htmlspecialchars($gTitle, ENT_QUOTES, 'UTF-8'); ?>" id="galleryImg" />
                    <?php if (count($gallery) > 1): ?>
                        <button type="button" class="gg-arrow gg-prev" id="ggPrev" aria-label="上一张">‹</button>
                        <button type="button" class="gg-arrow gg-next" id="ggNext" aria-label="下一张">›</button>
                        <span class="gg-count" id="ggCount">1 / <?php echo count($gallery); ?></span>
                    <?php endif; ?>
                    <span class="gg-zoom-tip" title="点击大图可放大查看">🔍 点击放大</span>
                </div>
                <?php if (!empty($goods['xm_t_gallery'])): ?>
                    <div class="goods-thumbs" id="goodsThumbs">
                        <?php foreach ($thumbs as $i => $t): ?>
                            <div class="goods-thumb<?php echo $i === 0 ? ' is-active' : ''; ?>"
                                 data-src="<?php echo htmlspecialchars($t['img'], ENT_QUOTES, 'UTF-8'); ?>"
                                 <?php if ($t['img'] === '' && !empty($t['bg'])): ?>style="background:<?php echo $t['bg']; ?>"<?php endif; ?>>
                                <?php if ($t['img'] !== ''): ?>
                                    <img src="<?php echo htmlspecialchars($t['img'], ENT_QUOTES, 'UTF-8'); ?>" alt="" />
                                <?php else: ?>
                                    <span class="goods-thumb-ph"><?php echo $t['ph']; ?></span>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <?php $hasParamTab = !empty($goods['xm_t_params']); ?>
            <nav class="goods-tabs">
                <?php if ($hasParamTab): ?><a href="#sec-params" class="is-active">参数信息</a><?php endif; ?>
                <a href="#sec-detail"<?php echo $hasParamTab ? '' : ' class="is-active"'; ?>>图文详情</a>
                <a href="#sec-reviews">用户评价</a>
            </nav>

            <?php if (!empty($goods['xm_t_params'])): ?>
            <section class="goods-section" id="sec-params">
                <h3>参数信息</h3>
                <ul class="goods-params">
                    <?php foreach ($params as $p): ?>
                        <li><span class="k"><?php echo xm_text($p[0]); ?></span><span class="v"><?php echo xm_text($p[1]); ?></span></li>
                    <?php endforeach; ?>
                </ul>
            </section>
            <?php endif; ?>

            <section class="goods-section" id="sec-detail">
                <h3>图文详情</h3>
                <div class="goods-rich rich-content">
                    <?php
                    $rich = trim((string)$goods['content']);
                    echo $rich !== ''
                        ? $rich   /* 后台编辑器产出的 HTML，信任来源 */
                        : '<p class="goods-rich-empty">商家暂未上传图文详情。</p>';
                    ?>
                </div>
            </section>

            <section class="goods-section" id="sec-reviews">
                <h3>用户评价<span class="goods-section-sub" id="rvSub"><?php
                    echo $rvStats['count'] > 0
                        ? '共 ' . $rvStats['count'] . ' 条评价'
                        : '好评率 100%';
                ?></span></h3>

                <?php /* ---- 统计条（有评价才显示） ---- */ ?>
                <?php if ($rvStats['count'] > 0): ?>
                    <div class="rv-stat">
                        <div class="rv-stat-score">
                            <strong><?php echo number_format($rvStats['avg'], 1); ?></strong><span>分</span>
                            <p><?php echo $rvStats['count']; ?> 人评价</p>
                        </div>
                        <div class="rv-stat-bars">
                            <?php for ($s = 5; $s >= 1; $s--): ?>
                                <?php $pct = $rvStats['count'] > 0 ? round($rvStats['dist'][$s] * 100 / $rvStats['count']) : 0; ?>
                                <div class="rv-stat-row">
                                    <span class="rv-stat-star"><?php echo $s; ?> 星</span>
                                    <span class="rv-stat-bar"><i style="width:<?php echo $pct; ?>%"></i></span>
                                    <span class="rv-stat-pct"><?php echo $pct; ?>%</span>
                                </div>
                            <?php endfor; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <?php /* ---- 评价列表（初始 10 条，「查看更多」走 ajax） ---- */ ?>
                <div id="rvList">
                    <?php foreach ($rvList as $r): echo ReviewRepository::renderItem($r); endforeach; ?>
                    <?php if ($rvStats['count'] > 0 && count($rvList) === 0): ?>
                        <div class="goods-review-empty"><p>评价加载失败，请刷新重试。</p></div>
                    <?php endif; ?>
                </div>

                <?php if ($rvStats['count'] > 0 && count($rvList) < $rvStats['count']): ?>
                    <div class="rv-more" id="rvMore" data-goods-id="<?php echo $gId; ?>" data-page="1" data-total="<?php echo $rvStats['count']; ?>">
                        查看更多评价
                    </div>
                <?php elseif ($rvStats['count'] === 0): ?>
                    <div class="goods-review-empty">
                        <div class="goods-review-stars"><?php echo xm_stars($goods['star1']); ?></div>
                        <p>该商品暂无评价，购买后第一个来评价吧～</p>
                    </div>
                <?php endif; ?>

                <?php /* ---- 购买过且未评价过全部订单 → 引导写评价 ---- */ ?>
                <?php if ($user && $hasPaid && (!$userReviewedAll || $rvWriteOk)): ?>
                    <div class="rv-guide">
                        <span><?php echo $rvWriteOk ? '评价成功！感谢您的反馈～' : '用过感觉怎么样？说说你的体验吧'; ?></span>
                        <?php if (!$userReviewedAll): ?>
                            <a href="user/review.php?goods=<?php echo urlencode((string)$goods['new_code']); ?>" class="rv-guide-btn">写评价</a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </section>

            <!-- ═══ 相关推荐：滚动进入视口后自动分批加载（inc/ajax_related.php） ═══ -->
            <section class="goods-section goods-related" id="sec-related">
                <h3>相关推荐<span class="goods-section-sub">同品类好物 · 下滑自动加载</span></h3>
                <div class="goods-related-grid" id="relatedGrid"></div>
                <div class="goods-related-more" id="relatedMore">
                    <span class="goods-related-spinner" hidden></span>
                    <span id="relatedTip">下滑自动加载更多</span>
                </div>
            </section>
        </div>

        <!-- ══════════ 右列：购买栏（吸顶固定，不随滚动） ══════════ -->
        <aside class="goods-side" id="goodsSide">
            <!-- 标题右侧小二维码：一直显示（只受后台「二维码开关」控制），点图可放大 -->
            <div class="goods-headrow">
                <h1 class="goods-title"><?php echo xm_text($gTitle); ?></h1>
                <?php if ($qrImg !== ''): ?>
                    <a class="goods-qr" href="<?php echo htmlspecialchars($qrImg, ENT_QUOTES, 'UTF-8'); ?>"
                       target="_blank" rel="noopener" title="扫码/点击查看该商品详情页">
                        <img src="<?php echo htmlspecialchars($qrImg, ENT_QUOTES, 'UTF-8'); ?>"
                             alt="<?php echo htmlspecialchars($gTitle, ENT_QUOTES, 'UTF-8'); ?> 二维码" />
                        <span>扫码看详情</span>
                    </a>
                <?php endif; ?>
            </div>

            <?php if ($gBrief !== ''): ?>
            <p class="goods-brief" title="卖点简介"><?php echo xm_text($gBrief); ?></p>
            <?php endif; ?>

            <div class="goods-starline">
                <span class="goods-stars"><?php echo xm_stars($rvStats['count'] > 0 ? (int)round($rvStats['avg']) : $goods['star1']); ?></span>
                <span class="goods-star-num"><?php
                    echo $rvStats['count'] > 0
                        ? number_format($rvStats['avg'], 1) . ' 分（' . $rvStats['count'] . ' 条评价）'
                        : xm_int($goods['star1'], 0) . '.0 分';
                ?></span>
            </div>

            <?php if ($sellable): ?>
            <div class="goods-pricebox">
                <span class="goods-price-cur"><?php echo $priceLabel; ?></span>
                <strong class="goods-price"><?php echo $priceText; ?></strong>
                <?php if ($isVirtual): ?><span class="goods-virtual-badge">虚拟商品 · 付款后可下载</span><?php endif; ?>
                <?php if ($isArticle): ?><span class="goods-virtual-badge">📖 信息文章</span><?php endif; ?>
                <?php if ($payT === 'reward'): ?><span class="goods-reward-badge">💝 打赏支持</span><?php endif; ?>
            </div>

            <?php if ($soldOut): ?>
                <p class="goods-stock goods-stock--out">❌ 已售罄，到货后重新上架</p>
            <?php elseif ($gStock > 0): ?>
                <p class="goods-stock<?php echo $gStock <= 5 ? ' goods-stock--low' : ''; ?>">📦 库存仅剩 <strong><?php echo $gStock; ?></strong> 件<?php echo $gStock <= 5 ? '，欲购从速' : ''; ?></p>
            <?php endif; ?>

            <button type="button" class="goods-buy-btn<?php echo $soldOut ? ' is-disabled' : ''; ?>" id="buyBtn"
                    <?php echo $soldOut ? 'disabled' : ''; ?>>
                <?php
                if ($soldOut) { echo '已售罄'; }
                elseif ($payT === 'reward') { echo '💝 打赏 ' . $priceText . ' 元'; }
                elseif ($isArticle) { echo '立即阅读'; }
                elseif ($isVirtual) { echo '立即购买'; }
                elseif ($payT === 'coin') { echo '金币购买'; }
                else { echo '立即购买'; }
                ?>
            </button>

            <?php if (!$isVirtual): ?>
                <div class="goods-qtyrow">
                    <span class="goods-qty-label">数量</span>
                    <div class="goods-qty">
                        <button type="button" id="qtyMinus">−</button>
                        <input type="text" id="qtyInput" value="1" readonly />
                        <button type="button" id="qtyPlus">＋</button>
                    </div>
                </div>
            <?php endif; ?>

            <?php else: ?>
            <!-- ══ 已暂停线上下单：不显示价格与购买按钮，改为商家联系卡 ══ -->
            <div class="goods-offline">
                <p class="goods-offline-title">🛒 本站暂停线上下单</p>
                <ul class="goods-contact">
                    <li><span>作者</span><b><?php echo xm_text($gAuthor !== '' ? $gAuthor : '—'); ?></b></li>
                    <li><span>地址</span><b><?php echo xm_text($gAddr !== '' ? $gAddr : '—'); ?></b></li>
                    <li><span>电话</span>
                        <b>
                        <?php if ($gPhone !== ''): ?>
                            <a href="tel:<?php echo htmlspecialchars($gPhone, ENT_QUOTES, 'UTF-8'); ?>"><?php echo xm_text($gPhone); ?></a>
                        <?php else: ?>
                            —
                        <?php endif; ?>
                        </b>
                    </li>
                </ul>
                <?php if ($qrImg !== ''): ?>
                    <p class="goods-offline-tip">📱 也可扫右上角二维码在手机上查看，或直接联系商家咨询报价。</p>
                <?php else: ?>
                    <p class="goods-offline-tip">📞 如需购买请直接联系商家咨询报价。</p>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <div class="goods-actions">
                <?php if (!empty($goods['xm_t_service'])): ?>
                    <a class="goods-act" href="user/service.php" title="联系客服"><span>💬</span>客服</a>
                <?php endif; ?>
                <?php if (!empty($goods['xm_t_enter'])): ?>
                    <a class="goods-act" href="#" onclick="return false" title="进入店铺"><span>🏪</span>进店</a>
                <?php endif; ?>
                <?php if (!empty($goods['xm_t_fav'])): ?>
                    <a class="goods-act<?php echo $favActive ? ' is-fav' : ''; ?>" href="#" id="favBtn"
                       data-active="<?php echo $favActive ? '1' : '0'; ?>"
                       data-goods-id="<?php echo $gId; ?>" title="收藏">
                        <span><?php echo $favActive ? '❤️' : '🤍'; ?></span><em>收藏</em>
                    </a>
                <?php endif; ?>
            </div>

            <ul class="goods-service">
                <?php if ($isVirtual): ?>
                    <li>⚡ 支付成功后即可获取下载地址与提取码</li>
                    <li>🛡️ 本站担保交易，未拿到资源支持退款</li>
                <?php else: ?>
                    <li>🚚 预计 48 小时内发货 · 快递免运费</li>
                    <li>🧾 七天无理由退换 · 破损包赔</li>
                <?php endif; ?>
                <li>🏪 商户：<?php echo xm_text($serviceName); ?></li>
            </ul>
        </aside>
    </div>
</div>

<?php if ($sellable): ?>
<!-- ══════════ 弹窗①：购买详情（仅可售商品输出） ══════════ -->
<div class="xm-modal-mask" id="buyModal" hidden>
    <div class="xm-modal">
        <div class="xm-modal-head">
            <strong>购买详情</strong>
            <button type="button" class="xm-modal-close" data-close>&times;</button>
        </div>
        <div class="xm-modal-body">
            <p class="xm-modal-label">购买内容</p>
            <div class="xm-modal-goods">
                <span class="xm-modal-goods-name"><?php echo xm_text(xm_cut($gTitle, 16)); ?></span>
                <span class="xm-modal-goods-code">【<?php echo htmlspecialchars((string)$goods['new_code'], ENT_QUOTES, 'UTF-8'); ?>】</span>
            </div>
            <p class="xm-modal-label">购买结算</p>
            <div class="xm-modal-row">
                <span>小计</span>
                <strong id="modalTotal"><?php echo $priceText; ?> <?php echo $priceLabel === '金币' ? '金币' : '元'; ?></strong>
            </div>
            <?php if (!empty($modalCoupons)): ?>
                <div class="xm-modal-coupon">
                    <label for="modalCoupon">优惠券</label>
                    <select id="modalCoupon">
                        <option value="0" data-amt="0">不使用优惠券</option>
                        <?php foreach ($modalCoupons as $ci): ?>
                            <option value="<?php echo (int)$ci['id']; ?>" data-amt="<?php echo (float)$ci['amount']; ?>">
                                <?php echo xm_text($ci['title']); ?>（抵 <?php echo number_format((float)$ci['amount'], 2); ?><?php echo (float)$ci['min_spend'] > 0 ? '，满 ' . number_format((float)$ci['min_spend'], 2) . ' 可用' : ''; ?>）
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>
            <?php if (!empty($modalAddresses)): ?>
                <div class="xm-modal-coupon">
                    <label for="modalAddress">收货地址</label>
                    <select id="modalAddress">
                        <?php foreach ($modalAddresses as $ad): ?>
                            <option value="<?php echo (int)$ad['id']; ?>" <?php echo (int)$ad['is_default'] === 1 ? 'selected' : ''; ?>>
                                <?php echo xm_text(AddressRepository::snapshotText($ad)); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <span class="adm-hint" style="font-size:12px;color:#8A99A8">可到「用户后台 → 收货地址」管理（最多 5 个）</span>
                </div>
            <?php elseif ($user && !$isVirtual): ?>
                <p class="adm-hint" style="font-size:13px;color:#D64541">
                    您还没有收货地址，<a href="user/address.php" target="_blank">点此添加</a>后再购买（实体商品需填写）。
                </p>
            <?php endif; ?>
            <?php if ($user): ?>
                <p class="xm-modal-balance">账户余额: <em id="modalBalance"><?php echo number_format((float)$user['coins'], 2); ?></em> 金币</p>
            <?php endif; ?>
            <button type="button" class="xm-modal-btn" id="payCoinBtn"
                    <?php echo ($payT !== 'coin' || $isVirtual === false && $payT !== 'coin') ? 'hidden' : ''; ?>>余额支付</button>
        </div>
    </div>
</div>

<?php endif; /* $sellable */ ?>

<!-- ══════════ 弹窗②：下载详情（虚拟商品支付成功后） ══════════ -->
<div class="xm-modal-mask" id="dlModal" hidden>
    <div class="xm-modal">
        <div class="xm-modal-head">
            <strong>下载详情</strong>
            <button type="button" class="xm-modal-close" data-close>&times;</button>
        </div>
        <div class="xm-modal-body xm-modal-body--dl">
            <?php if (!empty($goods['xm_download_url'])): ?>
                <p class="xm-dl-sectitle">下载地址</p>
                <p class="xm-dl-link"><?php echo htmlspecialchars($goods['xm_download_url'], ENT_QUOTES, 'UTF-8'); ?></p>
                <a class="xm-modal-btn" id="dlNowBtn"
                   href="download.php?code=<?php echo urlencode((string)$goods['new_code']); ?>"
                   target="_blank" rel="noopener">立即下载</a>
                <?php if (!empty($goods['xm_download_code'])): ?>
                    <p class="xm-dl-code">提取码: <em id="dlCode"><?php echo htmlspecialchars($goods['xm_download_code'], ENT_QUOTES, 'UTF-8'); ?></em>
                       <button type="button" class="xm-dl-copy" data-copy="<?php echo htmlspecialchars($goods['xm_download_code'], ENT_QUOTES, 'UTF-8'); ?>">复制</button>
                    </p>
                <?php endif; ?>
            <?php else: ?>
                <p class="xm-dl-empty">商家暂未上传下载地址，请联系客服获取。</p>
            <?php endif; ?>
            <ol class="xm-dl-rules">
                <?php foreach ((array)$g_cfg['download_rules'] as $rule): ?>
                    <li><?php echo xm_text($rule); ?></li>
                <?php endforeach; ?>
            </ol>
            <p class="xm-dl-thanks">感谢社区们的理解与配合，一起维护资源的有效性</p>
        </div>
    </div>
</div>

<!-- 支付成功轻提示 -->
<div class="goods-toast" id="goodsToast" hidden></div>

<!-- ══════════ 弹窗③：未登录提示（不自动跳转，用户自选） ══════════ -->
<div class="xm-modal-mask" id="loginModal" hidden>
    <div class="xm-modal">
        <div class="xm-modal-head">
            <strong>请先登录</strong>
            <button type="button" class="xm-modal-close" data-close>&times;</button>
        </div>
        <div class="xm-modal-body" style="text-align:center">
            <p style="font-size:44px;margin:8px 0 6px">🔒</p>
            <p style="font-size:15px;color:#4A5A6A;margin:0 0 20px">登录后即可购买该商品</p>
            <a class="xm-modal-btn" href="user/login.php?back=<?php echo urlencode($backUrl); ?>">去登录</a>
            <a class="xm-modal-btn" style="background:#FFF1EB;color:#FF5000"
               href="user/register.php?back=<?php echo urlencode($backUrl); ?>">去注册</a>
        </div>
    </div>
</div>
</div><!-- /#goodsPage -->

<!-- ══════════ 图片放大灯箱（点击详情大图弹出） ══════════ -->
<div class="gg-lightbox" id="goodsLightbox" hidden>
    <button type="button" class="gg-lb-close" id="lbClose" aria-label="关闭">×</button>
    <button type="button" class="gg-lb-arrow gg-lb-prev" id="lbPrev" aria-label="上一张">‹</button>
    <img id="lbImg" src="" alt="商品大图">
    <button type="button" class="gg-lb-arrow gg-lb-next" id="lbNext" aria-label="下一张">›</button>
    <p class="gg-lb-tip">点击图片外区域或按 ESC 关闭 · ← → 切换</p>
</div>

<div class="product-hover-ring" aria-hidden="true"></div>

<?php xm_render_footer(); ?>
<script src="js/index.js"></script>
<script src="js/goods.js"></script>
