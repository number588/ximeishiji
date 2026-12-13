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
 *  inc/tpl_header.php —— 公共头部模板（首页 / 分类页共用，保证两边一模一样）
 * ----------------------------------------------------------------------------
 *  ★ 用法：
 *        require_once __DIR__ . '/bootstrap.php';
 *        $all_first_categories = CategoryRepository::fetchMenuTree();
 *        xm_render_header($all_first_categories);
 *
 *  ★ 内容：Logo + 搜索框 + 导航 + 「全部分类」两级下拉面板 + 遮罩层
 *  ★ 样式：全部在 css/index.css 的第 03~14 节，改样式不要动这个文件
 * ============================================================================
 */

if (!defined('XM_INC')) {
    exit('Access Denied');
}

/**
 * 输出公共头部
 *
 * @param array $categories CategoryRepository::fetchMenuTree() 的返回值
 * @param array $options    可选：array('nav' => array(array('text'=>…,'url'=>…), …))
 *                          不传就用默认导航（五金/板材/卫浴/避坑）
 */
function xm_render_header(array $categories, array $options = array())
{
    /* 顶部快捷导航：默认四项，想改在 inc/config.php 的 $xm_nav_links 里改 */
    global $xm_nav_links;

    /* 子目录页面（user/ admin/）调用时先设 $xm_prefix='../'，保证链接指向站点根 */
    $prefix = isset($GLOBALS['xm_prefix']) ? $GLOBALS['xm_prefix'] : '';

    /* 当前登录用户（未登录为 null），用于头部右侧显示 登录/注册 或 头像+网名 */
    $headerUser = UserRepository::currentUser();

    /*
     * 是否首页：首页（根目录 index.php）头部不显示「登录 / 注册」入口，
     * 登录引导交给首屏 Banner 的用户卡片；二级页面（catalog/goods/about/user 等）正常显示。
     * 判定依据：脚本名是 index.php 且未被设置子目录前缀 $xm_prefix。
     */
    $xm_is_home = (basename($_SERVER['SCRIPT_NAME'] ?? '') === 'index.php')
               && empty($GLOBALS['xm_prefix']);

    $nav = isset($options['nav']) ? $options['nav'] : (isset($xm_nav_links) ? $xm_nav_links : array());
    if (!is_array($nav) || empty($nav)) {
        $nav = array(
            array('text' => '五金', 'url' => 'catalog.php?mulu=8'),
            array('text' => '板材', 'url' => 'catalog.php?mulu=1'),
            array('text' => '卫浴', 'url' => 'catalog.php?mulu=11'),
            array('text' => '避坑', 'url' => 'catalog.php?mulu=54'),
        );
    }

    /* ----------------------------------------------------------------------
     * 2026-12-10：后台「基础设置 ⑥ 首页顶部导航」的两项控制
     *   · show_cat_menu = 0 时：不输出「全部分类」按钮、分类面板、遮罩层
     *   · nav_font_*    ：文字导航的颜色 / 字体 / 加粗 / 斜体（内联样式，优先级高于主题 CSS）
     * -------------------------------------------------------------------- */
    $showCatMenu = xm_setting('site.show_cat_menu', '1') !== '0';

    $navFontFamilies = array(
        ''         => '',
        'yahei'    => '"Microsoft YaHei","微软雅黑",sans-serif',
        'hei'      => '"SimHei","黑体",sans-serif',
        'song'     => '"SimSun","宋体",serif',
        'kai'      => '"KaiTi","楷体",serif',
        'fangsong' => '"FangSong","仿宋",serif',
        'sourcehan'=> '"Source Han Sans SC","Noto Sans CJK SC","PingFang SC",sans-serif',
        'arial'    => 'Arial,"Helvetica Neue",sans-serif',
    );
    $navStyle = '';
    $navColor = trim((string)xm_setting('site.nav_font_color', ''));
    if (preg_match('/^#[0-9a-fA-F]{6}$/', $navColor)) {
        $navStyle .= 'color:' . $navColor . ';';
    }
    if (xm_setting('site.nav_font_bold', '0') === '1')   $navStyle .= 'font-weight:700;';
    if (xm_setting('site.nav_font_italic', '0') === '1') $navStyle .= 'font-style:italic;';
    $navFontKey = (string)xm_setting('site.nav_font_family', '');
    if (isset($navFontFamilies[$navFontKey]) && $navFontFamilies[$navFontKey] !== '') {
        $navStyle .= 'font-family:' . $navFontFamilies[$navFontKey] . ';';
    }

    /* ----------------------------------------------------------------------
     * 站点图标 + SEO 元信息（后台「基础设置」④ 搜索优化里维护）
     * ----------------------------------------------------------------------
     * ★ 本站页面是「HTML 片段」式输出（没有 <head> 标签），
     *   但浏览器解析时，出现在正文内容之前的 <title>/<meta>/<link>
     *   会自动归入自动生成的 <head> 里，所以在这里、输出任何 body 内容之前打印即可生效。
     * ★ 页面想自定义标题：在调用 xm_render_header() 之前设 $GLOBALS['xm_seo_title']。
     * -------------------------------------------------------------------- */
    $siteName   = xm_setting('site.site_name', '西美市集');
    $siteSlogan = xm_setting('site.slogan', '');
    $favicon    = xm_setting('site.favicon', '');

    $seoTitle = isset($GLOBALS['xm_seo_title']) ? trim((string)$GLOBALS['xm_seo_title']) : '';
    if ($seoTitle === '') {
        $seoTitle = xm_setting('site.seo_title', '');
    }
    if ($seoTitle === '') {
        $seoTitle = $siteName . ($siteSlogan !== '' ? ' - ' . $siteSlogan : '');
    }

    $seoDesc = trim((string)xm_setting('site.seo_desc', ''));
    if ($seoDesc === '') {
        $seoDesc = $siteSlogan;
    }
    $seoKw = trim((string)xm_setting('site.seo_keywords', ''));

    if ($favicon !== '' && is_file(XM_ROOT . '/img/' . $favicon)) {
        echo '<link rel="icon" href="' . $prefix . 'img/' . xm_text($favicon) . '">' . "\n";
    }
    echo '<title>' . xm_text($seoTitle) . '</title>' . "\n";
    if ($seoDesc !== '') {
        echo '<meta name="description" content="' . xm_text($seoDesc) . '">' . "\n";
    }
    if ($seoKw !== '') {
        echo '<meta name="keywords" content="' . xm_text($seoKw) . '">' . "\n";
    }
    ?>
<?php if ($headerUser): ?>
<!-- CSRF 令牌：登录态下输出给前端脚本（金币下单、收藏等 AJAX 请求会带上它）
     未登录不输出，避免给每个访客都无谓地开启 session -->
<script>window.XM_CSRF = '<?php echo xm_text(xm_csrf_token()); ?>';</script>
<?php endif; ?>
<!-- ★ 全部分类下拉的开关（纯 CSS checkbox 方案）：
     必须与 .mega-menu-panel 是同级兄弟节点，:checked 才能联动；
     之前它只写在 index.php / catalog.php 里，商品页等其它页面没有，导致点击无反应 -->
<?php if ($showCatMenu): ?>
<input type="checkbox" id="megaMenuToggle">
<?php endif; ?>

<header class="header">
    <div class="container header-content">
        <div class="logo-area">
            <?php
            /* Logo：后台上传了图片就用图片，否则用文字形式的站点名称（渐变字）。
               图片不存在时（文件被误删）自动退回文字，避免头部出现破图。 */
            $logoFile = xm_setting('site.logo', '');
            $logoW    = (int)xm_setting('site.logo_width', 0);
            if ($logoFile !== '' && is_file(XM_ROOT . '/img/' . $logoFile)):
            ?>
                <a class="logo-link" href="<?php echo $prefix; ?>index.php">
                    <img class="logo-img" src="<?php echo $prefix; ?>img/<?php echo xm_text($logoFile); ?>"
                         alt="<?php echo xm_text($siteName); ?>"<?php echo $logoW > 0 ? ' style="width:' . $logoW . 'px"' : ''; ?>>
                </a>
            <?php else: ?>
                <a href="<?php echo $prefix; ?>index.php"><h1><?php echo xm_text($siteName); ?></h1></a>
            <?php endif; ?>
            <span></span>
        </div>

        <!-- 头部搜索区：位于 Logo 右侧，长条形搜索框（边框 #FF5000） -->
        <!-- 说明：提交到分类页 catalog.php，关键词参数名 keywords -->
        <div class="header-search">
            <form class="search-form" action="<?php echo $prefix; ?>catalog.php" method="get" onsubmit="return checkSearch(this);">
                <div class="search-box">
                    <!-- 分类下拉（纯展示型，不影响提交关键词） -->
                    <span class="search-cate">宝贝</span>
                    <input type="text"
                           name="keywords"
                           id="search-input"
                           class="search-input"
                           placeholder="搜索 建材 / 五金 / 板材 / 卫浴 / 避坑指南"
                           autocomplete="off"
                           aria-label="站内搜索">
                    <button type="submit" class="search-btn">
                        <svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true">
                            <path fill="currentColor" d="M10 2a8 8 0 105.293 14.707l4 4a1 1 0 001.414-1.414l-4-4A8 8 0 0010 2zm0 2a6 6 0 110 12 6 6 0 010-12z"/>
                        </svg>
                        <span>搜索</span>
                    </button>
                </div>
            </form>
        </div>

        <nav class="nav">
            <?php foreach ($nav as $link): ?>
            <a href="<?php echo $prefix . xm_text($link['url']); ?>"<?php echo $navStyle !== '' ? ' style="' . xm_text($navStyle) . '"' : ''; ?>><?php echo xm_text($link['text']); ?></a>
            <?php endforeach; ?>
            <?php if ($showCatMenu): ?>
            <label for="megaMenuToggle" class="mega-menu-trigger">
                <span>📋</span> 全部分类 <span style="font-size:14px; margin-left:4px;">▼</span>
            </label>
            <?php endif; ?>
            <?php
            /* 官方平台导航：默认写死在 inc/official.php（哨兵保护），后台不可删；新窗口打开。
               仅当开通「自定义域名/去品牌」功能时，才允许隐藏或改成自定义文字/链接。
               注意：这里只覆盖“显示值”，不改动官方常量本身，哨兵校验依旧有效。 */
            $showOfficial = !(class_exists('License') && License::has('white_label')
                && xm_setting('hide_official_nav', '0') === '1');
            if ($showOfficial && defined('XM_OFFICIAL_URL')):
                $officialText = XM_OFFICIAL_TEXT;
                $officialUrl  = XM_OFFICIAL_URL;
                if (class_exists('License') && License::has('white_label')) {
                    $customText = trim((string)xm_setting('official_nav_text', ''));
                    $customUrl  = trim((string)xm_setting('official_nav_url', ''));
                    if ($customText !== '') $officialText = $customText;
                    if ($customUrl !== '' && preg_match('#^https?://#i', $customUrl)) $officialUrl = $customUrl;
                }
            ?>
            <a class="nav-official" href="<?php echo xm_text($officialUrl); ?>"
               target="_blank" rel="noopener noreferrer"
               title="官方平台（在新窗口打开）">🌐 <?php echo xm_text($officialText); ?></a>
            <?php endif; ?>
            <?php if ($headerUser): ?>
                <!-- 已登录：头像 + 网名 → 用户后台 -->
                <a class="nav-user" href="<?php echo $prefix; ?>user/index.php" title="进入用户后台">
                    <img src="<?php echo UserRepository::avatarUrl($headerUser, $prefix); ?>" alt="头像" />
                    <span><?php echo xm_text($headerUser['nickname']); ?></span>
                </a>
            <?php else: ?>
                <!-- 未登录：登录 / 注册（首页隐藏，只走 Banner 登录卡引导） -->
                <?php if (!$xm_is_home): ?>
                    <a class="nav-user nav-user--login" href="<?php echo $prefix; ?>user/login.php">登录</a>
                    <a class="nav-user nav-user--reg" href="<?php echo $prefix; ?>user/register.php">注册</a>
                <?php endif; ?>
            <?php endif; ?>
        </nav>
    </div>
</header>

<div class="header-divider"></div>

<?php if ($showCatMenu): ?>
<div class="mega-menu-panel">
    <div class="mega-menu-inner">

    <!-- 左侧一级分类列表-开始（数据来自 CategoryRepository::fetchMenuTree()） -->
    <div class="mega-categories">
    <?php foreach ($categories as $cat): ?>
        <div class="mega-category-item" data-panel="panel-<?php echo (int)$cat['index']; ?>">
            <i><?php echo xm_text($cat['icon']); ?></i>
            <a style='text-decoration: none' href='<?php echo $prefix . xm_text($cat['url']); ?>'>
                <?php echo xm_text($cat['title']); ?>
            </a>
        </div>
    <?php endforeach; ?>
    </div>
    <!-- 左侧一级分类列表-结束 -->

    <!-- 右侧二级分类内容区 -->
    <div class="mega-subcategories">
    <?php foreach ($categories as $cat): ?>
        <div class="subcat-panel" id="panel-<?php echo (int)$cat['index']; ?>">
            <?php foreach ($cat['subs'] as $sub): ?>
                <a href="<?php echo $prefix . xm_text($sub['url']); ?>"><?php echo xm_text($sub['name']); ?></a>
            <?php endforeach; ?>

            <div class="view-more-link">
                <a href="<?php echo $prefix . xm_text($cat['url']); ?>">查看全部 <?php echo xm_text($cat['title']); ?> →</a>
            </div>
        </div>
    <?php endforeach; ?>
    </div>

</div>
</div>
<?php endif; ?>

<?php if ($showCatMenu): ?>
<label for="megaMenuToggle" class="menu-overlay"></label>
<?php endif; ?>
    <?php
}
