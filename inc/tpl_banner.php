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
 *  inc/tpl_banner.php —— 首屏 Banner 模板（皮肤机制）
 * ----------------------------------------------------------------------------
 *  ★ 换皮肤只改 inc/config.php 的 $xm_banner_cfg['style']，
 *    值 = css/banner/ 下的皮肤文件名（不含 .css）：
 *      'gradient'  → 深蓝商务风（文案 + 登录卡）
 *      'orange'    → 橙红活力风（文案 + 登录卡）
 *      'carousel'  → 门户风（轮播图 + 广告图 + 登录卡，三栏结构）
 *      'magazine'  → 杂志卡片风（浅色底 + 光斑 + 漂浮标签 + 登录卡）
 *      ''（空串）  → 不显示 Banner
 *  ★ 布局分支：配置了 $xm_banner_cfg['slides'] 且皮肤是 carousel → 轮播布局；
 *    其余皮肤走「文案 + 登录卡」布局。
 *  ★ 新增皮肤：在 css/banner/ 下新建 skin-xxx.css，把 config 的 style 改成
 *    'xxx' 即可，无需动任何 PHP。
 * ============================================================================
 */

if (!defined('XM_INC')) {
    exit('Access Denied');
}

/* 皮肤对应的 CSS 文件是否存在，不存在则不渲染，避免裸奔 */
$xm_skin = isset($xm_banner_cfg['style']) ? trim($xm_banner_cfg['style']) : '';
if ($xm_skin === '' || empty($xm_banner_cfg['enabled'])) {
    return;
}
$xm_skin_file = __DIR__ . '/../css/banner/skin-' . $xm_skin . '.css';
if (!is_file($xm_skin_file)) {
    return;
}

/* 轮播布局判定：carousel 皮肤 + 配置了 slides */
$xm_is_carousel = ($xm_skin === 'carousel' && !empty($xm_banner_cfg['slides']));

/*
 * 登录态判定：已登录则展示用户真实头像 + 网名，登录/注册按钮换成「退出」。
 * Banner 固定渲染在站点根目录页面（index/catalog/goods/about），
 * 所以头像、跳转链接统一用根目录相对路径（前缀空串）。
 */
$xm_user = UserRepository::currentUser();
$xm_avatar_url = $xm_user ? UserRepository::avatarUrl($xm_user, '') : '';
/* 未读消息数（客服回复 + 官方通知 + 好友消息），登录后在用户卡显示红色数字 */
$xm_unread = $xm_user ? ChatRepository::userUnreadCount((int)$xm_user['id']) : 0;
?>
<link href="css/banner/base.css" rel="stylesheet" type="text/css" />
<link href="css/banner/skin-<?php echo htmlspecialchars($xm_skin, ENT_QUOTES, 'UTF-8'); ?>.css" rel="stylesheet" type="text/css" />

<section class="xm-banner skin-<?php echo htmlspecialchars($xm_skin, ENT_QUOTES, 'UTF-8'); ?>">
    <div class="xm-banner-container<?php echo $xm_is_carousel ? ' xm-banner-container--carousel' : ''; ?>">

<?php if ($xm_is_carousel): ?>
        <!-- ═══ 轮播布局：轮播图 | 广告图×2 | 登录卡 ═══ -->

        <!-- 左：轮播图 -->
        <div class="xm-carousel" id="xmCarousel">
            <div class="xm-carousel-track">
                <?php foreach ($xm_banner_cfg['slides'] as $xm_i => $xm_slide):
                    $xm_bg = !empty($xm_slide['bg']) ? $xm_slide['bg'] : 'linear-gradient(135deg,#FF7A2E,#E63F00)'; ?>
                    <a class="xm-carousel-slide"
                       href="<?php echo htmlspecialchars($xm_slide['url'], ENT_QUOTES, 'UTF-8'); ?>"
                       style="background:<?php echo $xm_bg; ?>;">
                        <?php if (!empty($xm_slide['img'])): ?>
                            <img src="<?php echo htmlspecialchars($xm_slide['img'], ENT_QUOTES, 'UTF-8'); ?>"
                                 alt="<?php echo htmlspecialchars($xm_slide['title'], ENT_QUOTES, 'UTF-8'); ?>" />
                        <?php else: ?>
                            <span class="xm-carousel-deco" aria-hidden="true">🏗️</span>
                        <?php endif; ?>
                        <div class="xm-carousel-caption">
                            <strong><?php echo xm_text($xm_slide['title']); ?></strong>
                            <?php if (!empty($xm_slide['sub'])): ?>
                                <span><?php echo xm_text($xm_slide['sub']); ?></span>
                            <?php endif; ?>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
            <div class="xm-carousel-dots">
                <?php foreach ($xm_banner_cfg['slides'] as $xm_i => $xm_slide): ?>
                    <button type="button" class="xm-carousel-dot<?php echo $xm_i === 0 ? ' is-active' : ''; ?>"
                            data-index="<?php echo $xm_i; ?>" aria-label="第<?php echo $xm_i + 1; ?>张"></button>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- 中：广告图 ×2 -->
        <?php if (!empty($xm_banner_cfg['ads'])): ?>
            <div class="xm-banner-ads">
                <?php foreach ($xm_banner_cfg['ads'] as $xm_ad):
                    $xm_bg = !empty($xm_ad['bg']) ? $xm_ad['bg'] : 'linear-gradient(135deg,#2C3E50,#1A252F)'; ?>
                    <a class="xm-banner-ad"
                       href="<?php echo htmlspecialchars($xm_ad['url'], ENT_QUOTES, 'UTF-8'); ?>"
                       style="background:<?php echo $xm_bg; ?>;">
                        <?php if (!empty($xm_ad['img'])): ?>
                            <img src="<?php echo htmlspecialchars($xm_ad['img'], ENT_QUOTES, 'UTF-8'); ?>" alt="" />
                        <?php endif; ?>
                        <div class="xm-banner-ad-copy">
                            <strong><?php echo xm_text($xm_ad['title']); ?></strong>
                            <?php if (!empty($xm_ad['text'])): ?>
                                <span><?php echo xm_text($xm_ad['text']); ?></span>
                            <?php endif; ?>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

<?php else: ?>
        <!-- ═══ 常规布局：文案 | 登录卡 ═══ -->
        <div class="xm-banner-copy">
            <?php if (!empty($xm_banner_cfg['badge'])): ?>
                <span class="xm-banner-badge"><?php echo xm_text($xm_banner_cfg['badge']); ?></span>
            <?php endif; ?>
            <h2 class="xm-banner-title"><?php echo xm_text($xm_banner_cfg['title']); ?></h2>
            <p class="xm-banner-sub"><?php echo xm_text($xm_banner_cfg['subtitle']); ?></p>

            <?php if (!empty($xm_banner_cfg['buttons'])): ?>
                <div class="xm-banner-btns">
                    <?php foreach ($xm_banner_cfg['buttons'] as $xm_btn):
                        $xm_type = !empty($xm_btn['primary']) ? 'primary' : 'ghost'; ?>
                        <a class="xm-banner-btn xm-banner-btn--<?php echo $xm_type; ?>"
                           href="<?php echo htmlspecialchars($xm_btn['url'], ENT_QUOTES, 'UTF-8'); ?>"><?php echo xm_text($xm_btn['text']); ?></a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($xm_banner_cfg['stats'])): ?>
                <ul class="xm-banner-stats">
                    <?php foreach ($xm_banner_cfg['stats'] as $xm_stat): ?>
                        <li><strong><?php echo xm_text($xm_stat['num']); ?></strong><span><?php echo xm_text($xm_stat['label']); ?></span></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
<?php endif; ?>

        <!-- 右：用户登录卡片（所有皮肤共用结构，配色由皮肤文件控制） -->
        <div class="xm-banner-user">
            <div class="xm-banner-user-top">
<?php if ($xm_user): ?>
                <!-- 已登录：显示用户注册时选的头像 + 网名 + 未读消息红色数字（点击进消息中心） -->
                <a class="xm-banner-user-top xm-banner-user-top--link" href="user/service.php" title="进入消息中心">
                    <img class="xm-banner-avatar xm-banner-avatar--img" src="<?php echo htmlspecialchars($xm_avatar_url, ENT_QUOTES, 'UTF-8'); ?>" alt="头像" />
                    <div class="xm-banner-user-info">
                        <p class="xm-banner-user-hello"><?php echo xm_text($xm_user['nickname']); ?></p>
                        <p class="xm-banner-user-tip<?php echo $xm_unread > 0 ? ' has-unread' : ''; ?>">
                            <?php if ($xm_unread > 0): ?>
                                ✉️ 未读消息 <b class="xm-banner-unread"><?php echo $xm_unread > 99 ? '99+' : $xm_unread; ?></b>
                            <?php else: ?>
                                ✉️ 暂无新消息
                            <?php endif; ?>
                        </p>
                    </div>
                </a>
<?php else: ?>
                <!-- 未登录：默认占位头像 + 引导文案 -->
                <div class="xm-banner-avatar" aria-hidden="true">👤</div>
                <div class="xm-banner-user-info">
                    <p class="xm-banner-user-hello"><?php echo xm_text($xm_banner_cfg['user_hello']); ?></p>
                    <p class="xm-banner-user-tip"><?php echo xm_text($xm_banner_cfg['user_tip']); ?></p>
                </div>
<?php endif; ?>
            </div>
            <div class="xm-banner-user-btns">
<?php if ($xm_user): ?>
                <!-- 已登录：只保留「退出」按钮，换成醒目的绿色以区别于登录态的橙色 -->
                <a class="xm-banner-logout" href="user/logout.php">退出登录</a>
<?php else: ?>
                <a class="xm-banner-login" href="<?php echo htmlspecialchars($xm_banner_cfg['login_url'], ENT_QUOTES, 'UTF-8'); ?>">登录</a>
                <a class="xm-banner-register" href="<?php echo htmlspecialchars($xm_banner_cfg['register_url'], ENT_QUOTES, 'UTF-8'); ?>">免费注册</a>
<?php endif; ?>
            </div>
            <ul class="xm-banner-user-links">
                <?php foreach ($xm_banner_cfg['user_links'] as $xm_link): ?>
                    <li>
                        <a href="<?php echo htmlspecialchars($xm_link['url'], ENT_QUOTES, 'UTF-8'); ?>">
                            <span class="xm-banner-user-icon" aria-hidden="true"><?php echo $xm_link['icon']; ?></span>
                            <span><?php echo xm_text($xm_link['text']); ?></span>
                            <?php /* 消息中心快捷入口：有未读时显示红色数字角标 */
                            if (!empty($xm_link['badge']) && $xm_link['badge'] === 'unread' && $xm_user && $xm_unread > 0): ?>
                                <i class="xm-banner-link-badge"><?php echo $xm_unread > 99 ? '99+' : $xm_unread; ?></i>
                            <?php endif; ?>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>

    </div>
</section>

<?php if ($xm_is_carousel): ?>
<script>
/* 轮播图自动播放 + 圆点切换（仅 carousel 皮肤输出） */
(function () {
    var box = document.getElementById('xmCarousel');
    if (!box) return;
    var slides = box.querySelectorAll('.xm-carousel-slide');
    var dots = box.querySelectorAll('.xm-carousel-dot');
    var idx = 0, timer = null;
    function go(n) {
        idx = (n + slides.length) % slides.length;
        for (var i = 0; i < slides.length; i++) {
            slides[i].classList.toggle('is-active', i === idx);
            dots[i].classList.toggle('is-active', i === idx);
        }
    }
    function play() { timer = setInterval(function () { go(idx + 1); }, 4000); }
    function stop() { if (timer) { clearInterval(timer); timer = null; } }
    for (var i = 0; i < dots.length; i++) {
        dots[i].addEventListener('click', function () { stop(); go(+this.dataset.index); play(); });
    }
    box.addEventListener('mouseenter', stop);
    box.addEventListener('mouseleave', play);
    go(0); play();
})();
</script>
<?php endif; ?>
