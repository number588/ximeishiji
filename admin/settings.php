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
 *  admin/settings.php —— 基础设置（品牌形象 / 联系方式 / 合规备案 / 搜索优化 / 运营 / 导航）
 * ----------------------------------------------------------------------------
 *  这里保存的值会覆盖 inc/config.php 里的默认值（优先级：数据库 > 配置文件），
 *  前台刷新立即生效，不需要改代码。
 *
 *  分组说明：
 *    A. 品牌形象   Logo 图片、站点图标(favicon)、站点名称、标语、主体全称
 *    B. 联系方式   客服电话 / 微信 / QQ / 邮箱 / 服务时间 / 地址
 *    C. 合规备案   版权文字、ICP 备案号、公安备案号
 *    D. 搜索优化   首页 SEO 标题、关键词、描述（输出到 <title> 与 meta）
 *    E. 运营参数   注册赠送金币、每页条数、首页商品区标题、现金支付渠道
 *    F. 首页导航   顶部导航快捷入口（文字 + 链接，可增删排序）
 *
 *  ★ 换一套站点（给别的公司用本系统）只需要在本页把 A~D 全部改一遍即可，
 *    不用碰任何代码文件。
 *  ★ 不在本页的内容：邮件 SMTP 账号（含密码，放 config.php 更安全）、
 *    支付商户密钥（pay/config.php）。
 * ============================================================================
 */
require_once __DIR__ . '/inc/init.php';
require_once __DIR__ . '/inc/upload.php';        // adm_upload_image()
require_once XM_ROOT . '/pay/PayFactory.php';   // 收款渠道列表与配置状态
adm_guard();

/* ---------------------------------------------------------------------------
 * 一、默认值（来自 config.php）
 * ------------------------------------------------------------------------- */
$defaults = array(
    /* A 品牌形象 */
    'site_name'      => '西美市集',
    'slogan'         => '西安装修选材 · 一站式建材市集',
    'footer_tagline' => '商户口碑透明可查，装修选材不踩坑。',  // 页脚品牌简介第 2 行（2026-12-10）
    'logo'           => '',      // img/ 下的文件名；空 = 用文字 Logo
    'logo_width'     => '0',     // 0 = 按图片原始尺寸（受最大高度限制）
    'favicon'        => '',      // img/ 下的文件名
    'site_full_name' => '',      // 公司/经营主体全称（页脚、关于页展示）
    /* B 联系方式 */
    'service_phone'  => '',
    'service_wechat' => '',
    'service_qq'     => '',
    'service_email'  => 'ximei@shiji.com',
    'service_hours'  => '工作日 9:00 - 18:00',
    'address'        => '',
    /* C 合规备案 */
    'copyright'      => '© ' . date('Y') . ' 西美市集 ximei.shiji · 西安本地建材选材平台',
    'icp'            => '陕ICP备16007597号-1',
    'police_icp'     => '',
    /* D 搜索优化 */
    'seo_title'      => '',
    'seo_keywords'   => '',
    'seo_desc'       => '',
    /* E 运营参数 */
    'register_coins' => (string)$xm_goods_cfg['register_coins'],
    'page_size'      => (string)$xm_page_cfg['size'],
    'default_title'  => (string)$xm_default_title,
    'cash_pay_mode'  => (string)$xm_goods_cfg['cash_pay_mode'],
    'demo_pay_enabled' => '1',   // 1=允许演示充值/演示支付，0=关闭（正式上线建议关闭）
    /* F 导航 */
    'nav_links'      => $xm_nav_links,
    /* F 导航：全部分类按钮显示开关 + 顶部文字导航字体样式（2026-12-10） */
    'show_cat_menu'  => '1',     // 1=显示「全部分类」按钮，0=隐藏（分类少时只用文字导航）
    'nav_font_color' => '',      // 空=跟随主题默认；否则 #RRGGBB
    'nav_font_bold'  => '0',     // 1=文字加粗
    'nav_font_italic'=> '0',     // 1=文字斜体
    'nav_font_family'=> '',      // 字体 key，见前台 tpl_header.php 的映射表
    /* G 销售与二维码（2026-11-02） */
    'sales_enabled'  => '1',     // 1=正常销售 0=全站暂停线上下单
    'qr_enabled'     => '1',     // 1=详情页显示二维码 0=隐藏
    'qr_base'        => '',      // 二维码里用的站点根地址；空=按访问地址自动推断
);

/* 当前已保存的配置（合并后的基线），删除图片时也基于它 */
$saved = SettingRepository::getJson('site');
$site  = array_merge($defaults, is_array($saved) ? $saved : array());

/* ---------------------------------------------------------------------------
 * 二、删除已上传的图片（单独表单提交，避免和保存混在一起）
 * ------------------------------------------------------------------------- */
/* 官方导航隐藏开关（仅开通去品牌功能时有效，单独表单提交） */
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && adm_input('action') === 'toggle_official_nav') {
    AdminAuth::csrfVerify();
    if (!License::has('white_label')) {
        adm_redirect('settings.php', '隐藏官方导航需要开通「自定义域名/去品牌」功能。', 'err');
    }
    $hide = isset($_POST['hide_official_nav']) ? '1' : '0';
    SettingRepository::set('hide_official_nav', $hide);
    AdminAuth::log('settings', 'toggle_official_nav', '前台官方导航显示：' . ($hide === '1' ? '隐藏' : '显示'));
    adm_redirect('settings.php', '官方导航显示设置已保存。');
}

/* 官方导航文字/链接 + 页脚版本信息自定义（仅授权「去品牌」功能可用） */
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && adm_input('action') === 'save_branding') {
    AdminAuth::csrfVerify();
    if (!License::has('white_label')) {
        adm_redirect('settings.php', '自定义官方导航与版本信息需要开通「自定义域名/去品牌」功能。', 'err');
    }
    $navText = xm_cut(trim((string)adm_input('official_nav_text')), 60);
    $navUrl  = trim((string)adm_input('official_nav_url'));
    if ($navUrl !== '' && !preg_match('#^https?://#i', $navUrl)) {
        adm_redirect('settings.php', '官方导航链接必须以 http:// 或 https:// 开头。', 'err');
    }
    $navUrl = xm_cut($navUrl, 300);

    $verText = xm_cut(trim((string)adm_input('footer_version_text')), 60);
    $verUrl  = trim((string)adm_input('footer_version_url'));
    if ($verUrl !== '' && !preg_match('#^https?://#i', $verUrl)) {
        adm_redirect('settings.php', '版本信息链接必须以 http:// 或 https:// 开头。', 'err');
    }
    $verUrl = xm_cut($verUrl, 300);
    $verShow = isset($_POST['footer_version_show']) ? '1' : '0';

    SettingRepository::set('official_nav_text', $navText);
    SettingRepository::set('official_nav_url', $navUrl);
    SettingRepository::set('footer_version_text', $verText);
    SettingRepository::set('footer_version_url', $verUrl);
    SettingRepository::set('footer_version_show', $verShow);
    AdminAuth::log('settings', 'save_branding', '自定义官方导航与页脚版本信息（版本信息显示：' . $verShow . '）');
    adm_redirect('settings.php', '官方导航与版本信息已保存。');
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && adm_input('action') === 'del_media') {
    AdminAuth::csrfVerify();
    $which = adm_input('which');
    if ($which === 'logo' || $which === 'favicon') {
        $site[$which] = '';
        SettingRepository::setJson('site', $site);
        AdminAuth::log('settings', 'save', '删除站点图片：' . $which);
        adm_redirect('settings.php', ($which === 'logo' ? 'Logo' : '站点图标') . '已移除（图片文件仍保留在 img/ 目录，可手动清理）。');
    }
    adm_redirect('settings.php', '未知操作。', 'err');
}

/* ---------------------------------------------------------------------------
 * 二·五、批量重建二维码（换域名后用：把所有在售商品的二维码内容刷新成新地址）
 * ------------------------------------------------------------------------- */
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && adm_input('action') === 'qr_rebuild') {
    AdminAuth::csrfVerify();

    $done = 0;
    $fail = 0;
    $res  = mysqli_query($connect, "select `id`,`new_code` from `xie_content` where `con_onoff`='1'");
    while ($res && ($row = mysqli_fetch_assoc($res))) {
        $f = GoodsQr::ensure($row['new_code'], GoodsQr::detailUrl($row), true);
        if ($f === '') {
            $fail++;
            continue;
        }
        GoodsRepository::adminUpdate((int)$row['id'], array('xm_qr' => $f));
        $done++;
    }

    AdminAuth::log('settings', 'qr_rebuild', '批量重建二维码：成功 ' . $done . '，失败 ' . $fail);
    adm_redirect('settings.php',
        '二维码已重建：成功 ' . $done . ' 个' . ($fail > 0 ? '，失败 ' . $fail . ' 个（请检查 GD 扩展是否开启、Qcode 目录是否可写）' : '') . '。');
}

/* ---------------------------------------------------------------------------
 * 三、保存
 * ------------------------------------------------------------------------- */
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    AdminAuth::csrfVerify();

    /* 3.1 图片：有选文件才处理，没选就沿用原值 */
    $uploadErr = '';
    if (!empty($_FILES['logo']['name'])) {
        list($fn, $err) = adm_upload_image('logo');
        if ($err !== '') { $uploadErr = 'Logo：' . $err; }
        elseif ($fn !== '') { $site['logo'] = $fn; }
    }
    if (!empty($_FILES['favicon']['name'])) {
        list($fn, $err) = adm_upload_image('favicon', true);
        if ($err !== '') { $uploadErr = '站点图标：' . $err; }
        elseif ($fn !== '') { $site['favicon'] = $fn; }
    }
    if ($uploadErr !== '') {
        adm_redirect('settings.php', $uploadErr, 'err');
    }

    /* 3.2 文本字段 */
    $site['site_name']      = xm_cut(trim((string)adm_input('site_name')), 40);
    $site['slogan']         = xm_cut(trim((string)adm_input('slogan')), 80);
    $site['footer_tagline'] = xm_cut(trim((string)adm_input('footer_tagline')), 200);
    $site['site_full_name'] = xm_cut(trim((string)adm_input('site_full_name')), 80);
    $site['service_phone']  = xm_cut(trim((string)adm_input('service_phone')), 30);
    $site['service_wechat'] = xm_cut(trim((string)adm_input('service_wechat')), 50);
    $site['service_qq']     = xm_cut(trim((string)adm_input('service_qq')), 30);
    $site['service_email']  = xm_cut(trim((string)adm_input('service_email')), 80);
    $site['service_hours']  = xm_cut(trim((string)adm_input('service_hours')), 60);
    $site['address']        = xm_cut(trim((string)adm_input('address')), 120);
    $site['copyright']      = xm_cut(trim((string)adm_input('copyright')), 160);
    $site['icp']            = xm_cut(trim((string)adm_input('icp')), 60);
    $site['police_icp']     = xm_cut(trim((string)adm_input('police_icp')), 60);
    $site['seo_title']      = xm_cut(trim((string)adm_input('seo_title')), 80);
    $site['seo_keywords']   = xm_cut(trim((string)adm_input('seo_keywords')), 200);
    $site['seo_desc']       = xm_cut(trim((string)adm_input('seo_desc')), 300);

    /* Logo 显示宽度：0 表示自动；限制 20~400px，避免填错把头部挤爆 */
    $logoWidth = adm_int('logo_width', 0);
    if ($logoWidth < 0)    $logoWidth = 0;
    if ($logoWidth > 400)  $logoWidth = 400;
    if ($logoWidth > 0 && $logoWidth < 20) $logoWidth = 20;
    $site['logo_width'] = (string)$logoWidth;

    /* 3.3 数值参数：范围限制，避免填错导致前台列表异常 */
    $registerCoins = round((float)adm_input('register_coins', '0'), 2);
    if ($registerCoins < 0) $registerCoins = 0;
    if ($registerCoins > 100000) $registerCoins = 100000;

    $pageSize = adm_int('page_size', 20);
    if ($pageSize < 6) $pageSize = 6;
    if ($pageSize > 120) $pageSize = 120;

    /* 收款渠道：白名单校验（含 auto = 智能匹配全部已配置渠道） */
    $payMode = (string)adm_input('cash_pay_mode', 'demo');
    if (!in_array($payMode, PayFactory::modeNames(), true)) {
        $payMode = 'demo';
    }
    /* 演示收银台独立开关：关闭后用户端不再出现演示充值/演示支付 */
    $demoEnabled = adm_input('demo_pay_enabled', '1');
    $site['demo_pay_enabled'] = $demoEnabled === '0' ? '0' : '1';

    /* 3.4 首页导航：文字 / 链接两列，空行丢弃 */
    $navLinks = array();
    $navRaw = isset($_POST['nav_links']) && is_array($_POST['nav_links']) ? $_POST['nav_links'] : array();
    foreach ($navRaw as $row) {
        if (!is_array($row)) continue;
        $text = trim((string)($row['text'] ?? ''));
        $url  = trim((string)($row['url'] ?? ''));
        if ($text === '') continue;
        if (preg_match('/^\s*(javascript|data|vbscript):/i', $url)) $url = '#';
        $navLinks[] = array('text' => xm_cut($text, 10), 'url' => xm_cut($url, 200));
    }

    /* 3.4a 全部分类开关 + 顶部文字导航字体样式（2026-12-10） */
    $site['show_cat_menu']   = adm_input('show_cat_menu', '1') === '0' ? '0' : '1';
    $navColor = trim((string)adm_input('nav_font_color'));
    if ($navColor !== '' && !preg_match('/^#[0-9a-fA-F]{6}$/', $navColor)) {
        $navColor = '';   // 非法色值一律回退到默认，避免注入奇怪 CSS
    }
    $site['nav_font_color']  = $navColor;
    $site['nav_font_bold']   = adm_input('nav_font_bold', '0') === '1' ? '1' : '0';
    $site['nav_font_italic'] = adm_input('nav_font_italic', '0') === '1' ? '1' : '0';
    $navFontKeys = array('', 'yahei', 'hei', 'song', 'kai', 'fangsong', 'sourcehan', 'arial');
    $navFontKey  = (string)adm_input('nav_font_family');
    $site['nav_font_family'] = in_array($navFontKey, $navFontKeys, true) ? $navFontKey : '';

    /* 3.4b 销售开关 + 二维码开关（字符串 '0'/'1'，前台用 !== '0' 判断，默认开） */
    $site['sales_enabled'] = adm_input('sales_enabled', '1') === '0' ? '0' : '1';
    $site['qr_enabled']    = adm_input('qr_enabled', '1')    === '0' ? '0' : '1';

    $qrBase = trim((string)adm_input('qr_base'));
    if ($qrBase !== '') {
        if (!preg_match('#^https?://[^\s/]+#i', $qrBase)) {
            adm_redirect('settings.php', '站点根地址必须以 http:// 或 https:// 开头，例如 https://www.example.com', 'err');
        }
        $qrBase = rtrim($qrBase, '/');
    }
    $site['qr_base'] = $qrBase;

    $site['register_coins'] = $registerCoins;
    $site['page_size']      = $pageSize;
    $site['default_title']  = xm_cut(trim((string)adm_input('default_title')), 30);
    $site['cash_pay_mode']  = $payMode;
    $site['nav_links']      = $navLinks;

    /* 3.5 校验 */
    if ($site['site_name'] === '') {
        $site['site_name'] = $defaults['site_name'];
    }
    if ($site['default_title'] === '') {
        $site['default_title'] = $defaults['default_title'];
    }
    if ($site['service_email'] !== '' && !filter_var($site['service_email'], FILTER_VALIDATE_EMAIL)) {
        adm_redirect('settings.php', '客服邮箱格式不正确。', 'err');
    }
    if ($site['service_phone'] !== '' && !preg_match('/^[0-9+\-() ]{6,30}$/', $site['service_phone'])) {
        adm_redirect('settings.php', '客服电话只能包含数字、空格和 + - ( ) 符号。', 'err');
    }
    if ($site['service_qq'] !== '' && !preg_match('/^[0-9]{5,15}$/', $site['service_qq'])) {
        adm_redirect('settings.php', '客服 QQ 应为 5~15 位数字。', 'err');
    }

    if (SettingRepository::setJson('site', $site)) {
        AdminAuth::log('settings', 'save',
            '保存基础设置：' . $site['site_name']
            . '｜送币 ' . $registerCoins . '｜每页 ' . $pageSize
            . '｜支付 ' . $payMode . '｜导航 ' . count($navLinks) . ' 项'
            . '｜全部分类 ' . ($site['show_cat_menu'] === '1' ? '显示' : '隐藏')
            . '｜销售 ' . ($site['sales_enabled'] === '1' ? '开' : '关')
            . '｜二维码 ' . ($site['qr_enabled'] === '1' ? '开' : '关'));
        adm_redirect('settings.php', '基础设置已保存，前台刷新即可看到效果。');
    }
    adm_redirect('settings.php', '保存失败：数据库写入异常（请确认已执行 admin/sql/install.sql）。', 'err');
}

/* ---------------------------------------------------------------------------
 * 四、读取当前值（数据库 > 默认值）
 * ------------------------------------------------------------------------- */
if (empty($site['nav_links']) || !is_array($site['nav_links'])) {
    $site['nav_links'] = $defaults['nav_links'];
}
$hasLogo    = ($site['logo'] !== '' && is_file(XM_ROOT . '/img/' . $site['logo']));
$hasFavicon = ($site['favicon'] !== '' && is_file(XM_ROOT . '/img/' . $site['favicon']));

adm_page_start(
    '基础设置',
    'settings.php',
    '站点名称、Logo、联系方式、备案与 SEO 都在这里统一维护，保存后前台立即生效。',
    '<a class="adm-btn adm-btn--ghost" href="../index.php" target="_blank" rel="noopener">🔍 打开首页看效果</a>'
);

adm_note('
    <strong>换一套站点？</strong>把下面 ①~④ 四组按自己公司信息改一遍就够了，不用动任何代码文件。' . '<br>
    <strong>优先级：</strong>本页保存的值会覆盖 <code>inc/config.php</code> 的默认值，前台刷新即生效。' . '<br>
    <strong>注册送币：</strong>只影响之后新注册的用户，已注册用户的金币不会变化。' . '<br>
    <strong>每页条数：</strong>首页与分类页共用（建议 18 / 24 / 30，正好排满整行）。
');

/* 页面局部样式：图片预览框（只在本页用，不污染全局样式） */
?>
<style>
.adm-media-row{display:flex;gap:16px;align-items:flex-start;flex-wrap:wrap}
.adm-media-preview{width:180px;height:80px;border:1px dashed #d8dde6;border-radius:6px;display:flex;align-items:center;justify-content:center;background:#fafbfc;overflow:hidden;flex:0 0 auto}
.adm-media-preview.is-icon{width:64px;height:64px}
.adm-media-preview img{max-width:100%;max-height:100%;object-fit:contain;display:block}
.adm-media-preview .adm-media-empty{font-size:12px;color:#9aa5b1}
.adm-media-body{flex:1 1 260px;min-width:220px}
.adm-media-actions{display:flex;gap:8px;align-items:center;margin-top:8px;flex-wrap:wrap}
.adm-field-sep{height:1px;background:#eef1f5;margin:6px 0 18px}
</style>
<?php

?>
<form method="post" action="settings.php" enctype="multipart/form-data">
    <?php echo AdminAuth::csrfField(); ?>

    <!-- ══════════ A. 品牌形象 ══════════ -->
    <div class="adm-card">
        <div class="adm-card-head">
            <h2>① 品牌形象</h2>
            <span class="adm-tip">头部 Logo、浏览器标签图标、页脚与后台标题</span>
        </div>
        <div class="adm-card-body">
            <div class="adm-grid adm-grid--2">
                <div class="adm-field">
                    <label for="site_name">站点名称 <span style="color:#e34d59">*</span></label>
                    <input class="adm-input" id="site_name" type="text" name="site_name" maxlength="40"
                           value="<?php echo adm_h($site['site_name']); ?>" placeholder="西美市集">
                    <span class="adm-hint">显示在头部 Logo、页脚、浏览器标题与后台左上角。</span>
                </div>
                <div class="adm-field">
                    <label for="slogan">站点标语</label>
                    <input class="adm-input" id="slogan" type="text" name="slogan" maxlength="80"
                           value="<?php echo adm_h($site['slogan']); ?>" placeholder="西安装修选材 · 一站式建材市集">
                    <span class="adm-hint">页脚品牌栏的一行简介；SEO 描述留空时也会用它。</span>
                </div>
                <div class="adm-field">
                    <label for="footer_tagline">页脚品牌简介（第二行）</label>
                    <input class="adm-input" id="footer_tagline" type="text" name="footer_tagline" maxlength="200"
                           value="<?php echo adm_h($site['footer_tagline']); ?>" placeholder="商户口碑透明可查，装修选材不踩坑。">
                    <span class="adm-hint">页脚站点名称下面的那行小字，可自由修改；留空则该行不显示。</span>
                </div>
                <div class="adm-field">
                    <label for="site_full_name">公司 / 经营主体全称</label>
                    <input class="adm-input" id="site_full_name" type="text" name="site_full_name" maxlength="80"
                           value="<?php echo adm_h($site['site_full_name']); ?>" placeholder="如：西安西美建材有限公司">
                    <span class="adm-hint">显示在页脚底部版权行前；没有可留空。</span>
                </div>
                <div class="adm-field">
                    <label for="logo_width">Logo 显示宽度（像素）</label>
                    <input class="adm-input" id="logo_width" type="number" min="0" max="400" name="logo_width"
                           value="<?php echo adm_h($site['logo_width']); ?>" placeholder="0">
                    <span class="adm-hint">填 <b>0</b> 表示按图片原比例自适应（最大高度 42px，与原文字 Logo 等高）；图片太宽可填 200 左右。</span>
                </div>
            </div>

            <div class="adm-field-sep"></div>

            <!-- Logo 上传 -->
            <div class="adm-field">
                <label>站点 Logo</label>
                <div class="adm-media-row">
                    <div class="adm-media-preview">
                        <?php if ($hasLogo): ?>
                            <img src="../img/<?php echo adm_h($site['logo']); ?>" alt="当前 Logo">
                        <?php else: ?>
                            <span class="adm-media-empty">未上传<br>用文字 Logo</span>
                        <?php endif; ?>
                    </div>
                    <div class="adm-media-body">
                        <input class="adm-input" type="file" name="logo" accept=".jpg,.jpeg,.png,.gif,.webp">
                        <span class="adm-hint">
                            建议 <b>透明背景 PNG</b>，高度 60~120px、宽高比 3:1 ~ 5:1 最合适；单张不超过 4MB。<br>
                            上传后头部会用它替代文字 Logo；<b>不传则继续用文字形式的站点名称</b>。
                        </span>
                        <?php if ($hasLogo): ?>
                            <div class="adm-media-actions">
                                <span class="adm-hint" style="margin:0">当前：<?php echo adm_h($site['logo']); ?></span>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Favicon 上传 -->
            <div class="adm-field">
                <label>站点图标（浏览器标签页的小图标 favicon）</label>
                <div class="adm-media-row">
                    <div class="adm-media-preview is-icon">
                        <?php if ($hasFavicon): ?>
                            <img src="../img/<?php echo adm_h($site['favicon']); ?>" alt="当前图标">
                        <?php else: ?>
                            <span class="adm-media-empty">未上传</span>
                        <?php endif; ?>
                    </div>
                    <div class="adm-media-body">
                        <input class="adm-input" type="file" name="favicon" accept=".png,.ico,.jpg,.jpeg,.gif,.webp">
                        <span class="adm-hint">
                            建议 <b>正方形 PNG</b>（如 64×64 或 128×128），也支持 .ico；单张不超过 4MB。<br>
                            不传则浏览器显示默认空白图标。
                        </span>
                        <?php if ($hasFavicon): ?>
                            <div class="adm-media-actions">
                                <span class="adm-hint" style="margin:0">当前：<?php echo adm_h($site['favicon']); ?></span>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- ══════════ B. 联系方式 ══════════ -->
    <div class="adm-card">
        <div class="adm-card-head">
            <h2>② 联系方式</h2>
            <span class="adm-tip">显示在页脚与「关于市集」页，用户找不到客服时会看这里</span>
        </div>
        <div class="adm-card-body">
            <div class="adm-grid adm-grid--2">
                <div class="adm-field">
                    <label for="service_phone">客服电话</label>
                    <input class="adm-input" id="service_phone" type="text" name="service_phone" maxlength="30"
                           value="<?php echo adm_h($site['service_phone']); ?>" placeholder="如：029-8888 6666">
                    <span class="adm-hint">只能填数字、空格和 + - ( ) ；留空则不显示。</span>
                </div>
                <div class="adm-field">
                    <label for="service_wechat">客服微信</label>
                    <input class="adm-input" id="service_wechat" type="text" name="service_wechat" maxlength="50"
                           value="<?php echo adm_h($site['service_wechat']); ?>" placeholder="如：ximei-service">
                </div>
                <div class="adm-field">
                    <label for="service_qq">客服 QQ</label>
                    <input class="adm-input" id="service_qq" type="text" name="service_qq" maxlength="15"
                           value="<?php echo adm_h($site['service_qq']); ?>" placeholder="如：800123456">
                    <span class="adm-hint">5~15 位数字。</span>
                </div>
                <div class="adm-field">
                    <label for="service_email">客服邮箱</label>
                    <input class="adm-input" id="service_email" type="email" name="service_email" maxlength="80"
                           value="<?php echo adm_h($site['service_email']); ?>" placeholder="service@example.com">
                </div>
                <div class="adm-field">
                    <label for="service_hours">服务时间</label>
                    <input class="adm-input" id="service_hours" type="text" name="service_hours" maxlength="60"
                           value="<?php echo adm_h($site['service_hours']); ?>" placeholder="工作日 9:00 - 18:00">
                </div>
                <div class="adm-field">
                    <label for="address">公司地址</label>
                    <input class="adm-input" id="address" type="text" name="address" maxlength="120"
                           value="<?php echo adm_h($site['address']); ?>" placeholder="如：西安市雁塔区××路××号">
                    <span class="adm-hint">显示在页脚与关于页；留空则不显示。</span>
                </div>
            </div>
        </div>
    </div>

    <!-- ══════════ C. 合规备案 ══════════ -->
    <div class="adm-card">
        <div class="adm-card-head">
            <h2>③ 合规备案</h2>
            <span class="adm-tip">页脚最底部；国内主机上线必须填 ICP 备案号</span>
        </div>
        <div class="adm-card-body">
            <div class="adm-grid adm-grid--2">
                <div class="adm-field">
                    <label for="copyright">版权文字</label>
                    <input class="adm-input" id="copyright" type="text" name="copyright" maxlength="160"
                           value="<?php echo adm_h($site['copyright']); ?>">
                    <span class="adm-hint">页脚最底部的版权行，可写 © 2026 公司名。</span>
                </div>
                <div class="adm-field">
                    <label for="icp">ICP 备案号</label>
                    <input class="adm-input" id="icp" type="text" name="icp" maxlength="60"
                           value="<?php echo adm_h($site['icp']); ?>" placeholder="如：陕ICP备16007597号-1">
                </div>
                <div class="adm-field">
                    <label for="police_icp">公安备案号</label>
                    <input class="adm-input" id="police_icp" type="text" name="police_icp" maxlength="60"
                           value="<?php echo adm_h($site['police_icp']); ?>" placeholder="如：陕公网安备 61011302000000号">
                    <span class="adm-hint">有就填，没有留空；填了会显示在页脚备案号后面。</span>
                </div>
            </div>
        </div>
    </div>

    <!-- ══════════ D. 搜索优化 ══════════ -->
    <div class="adm-card">
        <div class="adm-card-head">
            <h2>④ 搜索优化（SEO）</h2>
            <span class="adm-tip">影响百度 / 微信 / 搜索引擎里看到的标题与描述</span>
        </div>
        <div class="adm-card-body">
            <div class="adm-field">
                <label for="seo_title">首页标题</label>
                <input class="adm-input" id="seo_title" type="text" name="seo_title" maxlength="80"
                       value="<?php echo adm_h($site['seo_title']); ?>"
                       placeholder="如：西美市集 - 西安建材市场一站式选材平台">
                <span class="adm-hint">留空则自动用「站点名称 - 站点标语」。</span>
            </div>
            <div class="adm-field">
                <label for="seo_keywords">关键词</label>
                <input class="adm-input" id="seo_keywords" type="text" name="seo_keywords" maxlength="200"
                       value="<?php echo adm_h($site['seo_keywords']); ?>"
                       placeholder="建材,五金,板材,卫浴,西安装修">
                <span class="adm-hint">用英文逗号分隔，5~10 个即可，太多反而不利。</span>
            </div>
            <div class="adm-field">
                <label for="seo_desc">站点描述</label>
                <textarea class="adm-input" id="seo_desc" name="seo_desc" rows="3" maxlength="300"
                          placeholder="一句话说清你是做什么的、服务哪个地区、有什么优势"><?php echo adm_h($site['seo_desc']); ?></textarea>
                <span class="adm-hint">建议 60~120 字；留空则用站点标语。</span>
            </div>
        </div>
    </div>

    <!-- ══════════ E. 运营参数 ══════════ -->
    <div class="adm-card">
        <div class="adm-card-head">
            <h2>⑤ 运营参数</h2>
            <span class="adm-tip">影响注册、商品列表与下单流程</span>
        </div>
        <div class="adm-card-body">
            <div class="adm-grid adm-grid--2">
                <div class="adm-field">
                    <label for="register_coins">新用户注册赠送金币</label>
                    <input class="adm-input" id="register_coins" type="number" step="0.01" min="0" name="register_coins"
                           value="<?php echo adm_h($site['register_coins']); ?>">
                    <span class="adm-hint">只影响新注册用户；填 0 表示不赠送。</span>
                </div>
                <div class="adm-field">
                    <label for="page_size">商品列表每页条数</label>
                    <input class="adm-input" id="page_size" type="number" min="6" max="120" name="page_size"
                           value="<?php echo adm_h($site['page_size']); ?>">
                    <span class="adm-hint">首页与分类页共用，建议 18 / 24 / 30（按整行排列）。</span>
                </div>
                <div class="adm-field">
                    <label for="default_title">首页商品区标题</label>
                    <input class="adm-input" id="default_title" type="text" name="default_title" maxlength="30"
                           value="<?php echo adm_h($site['default_title']); ?>" placeholder="每日热销">
                    <span class="adm-hint">进入分类页后会自动换成分类名。</span>
                </div>
                <div class="adm-field">
                    <label>收款渠道（在线支付用哪个）</label>
                    <div class="adm-radios adm-pay-channels">
                        <label class="adm-pay-channel" title="把所有配置齐备的真实渠道都用起来：微信用户走微信渠道，支付宝用户走支付宝渠道">
                            <input type="radio" name="cash_pay_mode" value="auto"
                                <?php echo $site['cash_pay_mode'] === 'auto' ? 'checked' : ''; ?>>
                            <span class="adm-pay-name">⚡ 智能匹配（全部已配置渠道）</span>
                            <span class="adm-pay-badge ok">推荐</span>
                        </label>
                        <?php foreach (PayFactory::all() as $chName => $ch): ?>
                            <?php $chReady = $ch->available(); ?>
                            <label class="adm-pay-channel" title="<?php echo adm_h($ch->desc()); ?>">
                                <input type="radio" name="cash_pay_mode" value="<?php echo adm_h($chName); ?>"
                                    <?php echo $site['cash_pay_mode'] === $chName ? 'checked' : ''; ?>>
                                <span class="adm-pay-name"><?php echo adm_h($ch->label()); ?></span>
                                <span class="adm-pay-badge <?php echo $chReady ? 'ok' : 'bad'; ?>">
                                    <?php echo $chReady ? '✔ 配置齐备' : '✘ 未配置'; ?>
                                </span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <span class="adm-hint">
                        商户号、密钥等凭据统一在 <b>pay/config.php</b> 里填写（文件内有逐项中文注释，
                        详细开通步骤见 <b>pay/README.md</b>）。切换渠道后<b>新订单</b>走新渠道，
                        未付完的旧订单仍按下单时的渠道走，互不影响。<br />
                        微信个人收款码模式：买家扫码付款后需在「订单管理」人工确认到账。<br />
                        「智能匹配」会把所有配置齐备的真实渠道同时启用；未配置真实渠道时仍走演示。
                    </span>
                </div>
                <div class="adm-field">
                    <label>演示收银台开关</label>
                    <div class="adm-radios">
                        <label><input type="radio" name="demo_pay_enabled" value="1"
                            <?php echo $site['demo_pay_enabled'] !== '0' ? 'checked' : ''; ?>> 🟡 开启（可演示充值，不真实收款）</label>
                        <label><input type="radio" name="demo_pay_enabled" value="0"
                            <?php echo $site['demo_pay_enabled'] === '0' ? 'checked' : ''; ?>> 🔴 关闭（用户不能再演示充值/演示支付）</label>
                    </div>
                    <span class="adm-hint">正式上线请关闭。关闭后已生成的演示订单也无法再点「模拟支付成功」；演示记录可在「充值管理」一键清空。</span>
                </div>
            </div>
        </div>
    </div>

    <!-- ══════════ F. 首页导航 ══════════ -->
    <div class="adm-card">
        <div class="adm-card-head">
            <h2>⑥ 首页顶部导航</h2>
            <span class="adm-tip">头部「全部分类」左侧的快捷入口，一般 4 个最合适</span>
        </div>
        <div class="adm-card-body">
            <!-- ★ 全部分类开关 + 文字导航字体设置（2026-12-10） -->
            <div class="adm-field" style="margin-bottom:14px">
                <label>「全部分类」下拉按钮</label>
                <div class="adm-radios">
                    <label><input type="radio" name="show_cat_menu" value="1"
                        <?php echo $site['show_cat_menu'] !== '0' ? 'checked' : ''; ?>> 🟢 显示（默认）</label>
                    <label><input type="radio" name="show_cat_menu" value="0"
                        <?php echo $site['show_cat_menu'] === '0' ? 'checked' : ''; ?>> 🔴 隐藏（分类少时只用文字导航）</label>
                </div>
                <span class="adm-hint">关闭后头部不再显示「📋 全部分类」按钮和它的分类面板，左侧文字导航不受影响。</span>
            </div>
            <div class="adm-grid adm-grid--2" style="margin-bottom:14px">
                <div class="adm-field">
                    <label>文字导航颜色 <small>（留空 = 跟随主题默认色）</small></label>
                    <div style="display:flex;gap:8px;align-items:center">
                        <input type="color" id="navFontColorPicker" aria-label="取色器"
                               value="<?php echo adm_h($site['nav_font_color'] !== '' ? $site['nav_font_color'] : '#FF5000'); ?>"
                               style="width:48px;height:34px;padding:2px;border:1px solid #E4EAF0;border-radius:6px;background:#fff;cursor:pointer">
                        <input class="adm-input" type="text" name="nav_font_color" id="navFontColor"
                               value="<?php echo adm_h($site['nav_font_color']); ?>" placeholder="留空=默认，如 #FF5000" style="flex:1">
                    </div>
                </div>
                <div class="adm-field">
                    <label>字体</label>
                    <select class="adm-input" name="nav_font_family">
                        <?php foreach (array(
                            '' => '默认（跟随主题）', 'yahei' => '微软雅黑', 'hei' => '黑体',
                            'song' => '宋体', 'kai' => '楷体', 'fangsong' => '仿宋',
                            'sourcehan' => '思源黑体 / 苹方', 'arial' => 'Arial（无衬线）',
                        ) as $fk => $fname): ?>
                            <option value="<?php echo adm_h($fk); ?>"
                                <?php echo (string)$site['nav_font_family'] === (string)$fk ? 'selected' : ''; ?>>
                                <?php echo adm_h($fname); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="adm-field">
                    <label>加粗</label>
                    <div class="adm-radios">
                        <label><input type="radio" name="nav_font_bold" value="0"
                            <?php echo $site['nav_font_bold'] !== '1' ? 'checked' : ''; ?>> 常规</label>
                        <label><input type="radio" name="nav_font_bold" value="1"
                            <?php echo $site['nav_font_bold'] === '1' ? 'checked' : ''; ?>> 加粗</label>
                    </div>
                </div>
                <div class="adm-field">
                    <label>斜体</label>
                    <div class="adm-radios">
                        <label><input type="radio" name="nav_font_italic" value="0"
                            <?php echo $site['nav_font_italic'] !== '1' ? 'checked' : ''; ?>> 否</label>
                        <label><input type="radio" name="nav_font_italic" value="1"
                            <?php echo $site['nav_font_italic'] === '1' ? 'checked' : ''; ?>> 是</label>
                    </div>
                </div>
            </div>
            <hr style="border:0;border-top:1px solid #E4EAF0;margin:0 0 14px">
            <?php
            /* 导航行编辑器（与 Banner 页的重复行控件同一套交互） */
            $rows = $site['nav_links'];
            if (empty($rows)) { $rows = array(array()); }
            ?>
            <div class="adm-repeat" data-next="<?php echo count($rows); ?>">
                <div class="adm-repeat-rows">
                    <?php foreach ($rows as $i => $row): ?>
                        <div class="adm-repeat-row" style="grid-template-columns:0.8fr 1.6fr auto">
                            <input class="adm-input" type="text" name="nav_links[<?php echo $i; ?>][text]"
                                   value="<?php echo adm_h($row['text'] ?? ''); ?>" placeholder="文字，如：五金">
                            <input class="adm-input" type="text" name="nav_links[<?php echo $i; ?>][url]"
                                   value="<?php echo adm_h($row['url'] ?? ''); ?>" placeholder="链接，如：catalog.php?mulu=8">
                            <div class="adm-repeat-row-actions">
                                <button type="button" class="adm-repeat-up" title="上移">↑</button>
                                <button type="button" class="adm-repeat-down" title="下移">↓</button>
                                <button type="button" class="adm-repeat-del" title="删除这一行">✕</button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <template class="adm-repeat-tpl">
                    <div class="adm-repeat-row" style="grid-template-columns:0.8fr 1.6fr auto">
                        <input class="adm-input" type="text" name="nav_links[__i__][text]" placeholder="文字，如：五金">
                        <input class="adm-input" type="text" name="nav_links[__i__][url]" placeholder="链接，如：catalog.php?mulu=8">
                        <div class="adm-repeat-row-actions">
                            <button type="button" class="adm-repeat-up" title="上移">↑</button>
                            <button type="button" class="adm-repeat-down" title="下移">↓</button>
                            <button type="button" class="adm-repeat-del" title="删除这一行">✕</button>
                        </div>
                    </div>
                </template>
                <button type="button" class="adm-repeat-add">+ 添加一行</button>
            </div>
            <span class="adm-hint">分类 ID 可在前台分类页地址里看到，如 <code>catalog.php?mulu=8</code> 对应「五金」。</span>
        </div>
    </div>

    <!-- ══════════ G. 销售与二维码 ══════════ -->
    <div class="adm-card">
        <div class="adm-card-head">
            <h2>⑦ 销售与二维码</h2>
            <span class="adm-tip">一键停售 / 详情页二维码</span>
        </div>
        <div class="adm-card-body">
            <div class="adm-grid adm-grid--2">
                <div class="adm-field">
                    <label>全站销售开关</label>
                    <div class="adm-radios">
                        <label><input type="radio" name="sales_enabled" value="1"
                            <?php echo $site['sales_enabled'] !== '0' ? 'checked' : ''; ?>> 🟢 正常销售</label>
                        <label><input type="radio" name="sales_enabled" value="0"
                            <?php echo $site['sales_enabled'] === '0' ? 'checked' : ''; ?>> 🔴 关闭销售</label>
                    </div>
                    <span class="adm-hint">
                        关闭后：首页/分类/详情页<b>不再显示价格</b>，详情页隐藏「立即购买」与数量选择，
                        改为显示<b>作者、地址、电话</b>；下单接口与收银台也会在服务端拦截，
                        无法被绕过。<br>
                        关闭前已生成的待支付订单仍可继续付款；已购买用户仍可下载虚拟商品。<br>
                        单个商品要「例外开售」：去商品编辑页勾选「单独开售」。
                    </span>
                </div>
                <div class="adm-field">
                    <label>商品二维码开关</label>
                    <div class="adm-radios">
                        <label><input type="radio" name="qr_enabled" value="1"
                            <?php echo $site['qr_enabled'] !== '0' ? 'checked' : ''; ?>> 🟢 显示</label>
                        <label><input type="radio" name="qr_enabled" value="0"
                            <?php echo $site['qr_enabled'] === '0' ? 'checked' : ''; ?>> 🔴 隐藏</label>
                    </div>
                    <span class="adm-hint">
                        二维码固定显示在详情页<b>标题右侧上方</b>，与销售开关独立：
                        即使关闭销售，二维码照常展示（扫码能看到商品详情与联系方式）。<br>
                        二维码内容 = 该商品详情页完整链接，本地生成 PNG 存在 <code>Qcode/</code> 目录。
                    </span>
                </div>
                <div class="adm-field">
                    <label for="qr_base">二维码里的站点根地址</label>
                    <input class="adm-input" id="qr_base" type="text" name="qr_base" maxlength="200"
                           value="<?php echo adm_h($site['qr_base']); ?>"
                           placeholder="留空自动识别，如 https://www.ximei.com">
                    <span class="adm-hint">
                        留空即按当前访问地址自动推断（子目录、https 都能算对）。<br>
                        <b>正式上线或换域名后</b>：在这里填死正式域名，再点下面的「重建全部二维码」，
                        否则旧二维码里还印着 localhost 或旧域名。
                    </span>
                </div>
                <div class="adm-field">
                    <label>已生成的二维码</label>
                    <?php
                    $qrCount = 0;
                    foreach ((array) glob(XM_ROOT . '/Qcode/*.png') as $qf) {
                        if (is_file($qf)) { $qrCount++; }
                    }
                    ?>
                    <p style="margin:6px 0 0;font-size:13.5px">
                        <b><?php echo $qrCount; ?></b> 个 PNG 文件在 <code>Qcode/</code> 目录
                    </p>
                    <span class="adm-hint">
                        新增/编辑商品时自动生成；商品识别码没变就不会重复生成。
                        换域名后需要全量刷新，用下面的按钮。
                    </span>
                </div>
            </div>
        </div>
    </div>

    <div class="adm-card">
        <div class="adm-card-body" style="display:flex;gap:12px;align-items:center;flex-wrap:wrap">
            <button type="submit" class="adm-btn">💾 保存设置</button>
            <span class="adm-hint" style="margin:0">保存后前台刷新立即生效。</span>
        </div>
    </div>
</form>
<script>
/* 顶部导航文字颜色：取色器 → 文本框（留空表示跟随主题默认色） */
(function(){
    var picker = document.getElementById('navFontColorPicker');
    var input  = document.getElementById('navFontColor');
    if (picker && input) {
        picker.addEventListener('input', function(){ input.value = picker.value; });
        input.addEventListener('input', function(){
            if (/^#[0-9a-fA-F]{6}$/.test(input.value)) picker.value = input.value;
        });
    }
})();
</script>

<!-- 批量重建二维码：单独表单，避免和主表单保存混在一起 -->
<div class="adm-card">
    <div class="adm-card-head">
        <h2>重建全部商品二维码</h2>
        <span class="adm-tip">换域名 / 改站点根地址后执行一次</span>
    </div>
    <div class="adm-card-body" style="display:flex;gap:12px;align-items:center;flex-wrap:wrap">
        <form method="post" action="settings.php" style="display:inline">
            <?php echo AdminAuth::csrfField(); ?>
            <input type="hidden" name="action" value="qr_rebuild">
            <button type="submit" class="adm-btn adm-btn--ghost"
                    data-confirm="将把所有在售商品的二维码按当前站点根地址重新生成（覆盖 Qcode/ 里的同名 PNG），确定继续？">🔄 重建全部二维码</button>
        </form>
        <span class="adm-hint" style="margin:0">
            逐个商品重新生成，商品多时可能要等几秒；识别码含特殊字符的商品会自动跳过。
        </span>
    </div>
</div>

<!-- ══════════ H. 官方平台导航（★ 写死，只读，不可删除） ══════════ -->
<div class="adm-card">
    <div class="adm-card-head">
        <h2>⑧ 官方平台导航</h2>
        <span class="adm-tip"><span class="adm-badge adm-badge--gray"><?php echo License::has('white_label') ? '🔓 已授权 · 可自定义' : '🔒 系统内置 · 需授权解锁'; ?></span></span>
    </div>
    <div class="adm-card-body">
        <p style="margin:0 0 10px;font-size:14px;color:#4A5A6A">
            本站内置官方平台入口与页脚版本信息，默认链接由程序写死为 <code>http://www.ximeishiji.com/</code>，点击在新窗口打开。
            <b>未开通授权时，官方导航与版本信息均不可隐藏或修改</b>；强行删除或篡改程序文件会导致网站停止运行（恢复文件即正常）。
        </p>
        <a class="adm-btn" href="<?php echo xm_text(XM_OFFICIAL_URL); ?>" target="_blank" rel="noopener noreferrer">
            🌐 <?php echo xm_text(XM_OFFICIAL_TEXT); ?>（新窗口打开）
        </a>
        <?php $brandingUnlocked = License::has('white_label'); ?>
        <?php if (!$brandingUnlocked): ?>
        <p class="adm-hint" style="margin-top:12px">
            开通「自定义域名 / 去品牌」授权后，可隐藏官方导航、自定义其文字与链接，以及修改或关闭页脚版本信息。
            <a href="license.php">前往开通码页 →</a>
        </p>
        <?php endif; ?>
        <form method="post" style="margin-top:14px">
            <?php echo AdminAuth::csrfField(); ?>
            <input type="hidden" name="action" value="toggle_official_nav">
            <label class="adm-switch">
                <input type="checkbox" name="hide_official_nav" value="1" <?php echo xm_setting('hide_official_nav','0') === '1' ? 'checked' : ''; ?>
                       <?php echo $brandingUnlocked ? '' : 'disabled'; ?> onchange="this.form.submit()">
                <span class="adm-switch-track"></span>
                <span class="adm-switch-text">在前台隐藏官方导航（去品牌功能，需开通）</span>
            </label>
        </form>
        <?php if ($brandingUnlocked): ?>
        <form method="post" style="margin-top:16px;border-top:1px solid #e6ebf0;padding-top:14px">
            <?php echo AdminAuth::csrfField(); ?>
            <input type="hidden" name="action" value="save_branding">
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:12px;max-width:960px">
                <div class="adm-field">
                    <label>官方导航文字 <small>（留空 = 用系统默认）</small></label>
                    <input class="adm-input" type="text" name="official_nav_text" maxlength="60"
                           value="<?php echo adm_h(xm_setting('official_nav_text', '')); ?>"
                           placeholder="官方平台 · ximeishiji.com">
                </div>
                <div class="adm-field">
                    <label>官方导航链接 <small>（http/https，留空 = 用系统默认）</small></label>
                    <input class="adm-input" type="url" name="official_nav_url" maxlength="300"
                           value="<?php echo adm_h(xm_setting('official_nav_url', '')); ?>"
                           placeholder="http://www.ximeishiji.com/">
                </div>
                <div class="adm-field">
                    <label>页脚版本信息文字 <small>（留空 = 用默认 ©西美市集 V2.0.1）</small></label>
                    <input class="adm-input" type="text" name="footer_version_text" maxlength="60"
                           value="<?php echo adm_h(xm_setting('footer_version_text', '')); ?>"
                           placeholder="©西美市集 V2.0.1">
                </div>
                <div class="adm-field">
                    <label>页脚版本信息链接 <small>（http/https，留空 = 用系统默认）</small></label>
                    <input class="adm-input" type="url" name="footer_version_url" maxlength="300"
                           value="<?php echo adm_h(xm_setting('footer_version_url', '')); ?>"
                           placeholder="http://www.ximeishiji.com/">
                </div>
            </div>
            <label class="adm-switch" style="margin-top:12px">
                <input type="checkbox" name="footer_version_show" value="1" <?php echo xm_setting('footer_version_show', '1') !== '0' ? 'checked' : ''; ?>>
                <span class="adm-switch-track"></span>
                <span class="adm-switch-text">前台页脚显示版本信息</span>
            </label>
            <div style="margin-top:12px">
                <button type="submit" class="adm-btn">💾 保存自定义设置</button>
            </div>
        </form>
        <?php endif; ?>
    </div>
</div>

<?php if ($hasLogo || $hasFavicon): ?>
<!-- 删除图片用独立表单，避免和主表单的保存混在一起 -->
<div class="adm-card">
    <div class="adm-card-head">
        <h2>移除已上传的图片</h2>
        <span class="adm-tip">只解除引用，img/ 里的文件不会被删除</span>
    </div>
    <div class="adm-card-body" style="display:flex;gap:10px;flex-wrap:wrap">
        <?php if ($hasLogo): ?>
        <form method="post" action="settings.php" style="display:inline">
            <?php echo AdminAuth::csrfField(); ?>
            <input type="hidden" name="action" value="del_media">
            <input type="hidden" name="which" value="logo">
            <button type="submit" class="adm-btn adm-btn--ghost"
                    data-confirm="确定移除 Logo？移除后头部会变回文字形式的站点名称。">🗑️ 移除 Logo</button>
        </form>
        <?php endif; ?>
        <?php if ($hasFavicon): ?>
        <form method="post" action="settings.php" style="display:inline">
            <?php echo AdminAuth::csrfField(); ?>
            <input type="hidden" name="action" value="del_media">
            <input type="hidden" name="which" value="favicon">
            <button type="submit" class="adm-btn adm-btn--ghost"
                    data-confirm="确定移除站点图标？浏览器标签页会变回默认图标。">🗑️ 移除站点图标</button>
        </form>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<?php adm_page_end(); ?>
