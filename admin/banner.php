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
 *  admin/banner.php —— 首页首屏 Banner 管理（★ 后台核心页面）
 * ----------------------------------------------------------------------------
 *  可以在这里修改的内容（保存后前台刷新立即生效，不需要改任何代码文件）：
 *    · 总开关          —— 显示 / 隐藏整个 Banner
 *    · 皮肤（风格）    —— 自动扫描 css/banner/skin-*.css，放新皮肤文件即自动出现
 *    · 左侧文案        —— 角标、大标题、副标题
 *    · 左侧按钮        —— 文字、链接、是否主按钮（可增删、可排序）
 *    · 数据条          —— 如 1000+ 入驻商户（可增删）
 *    · 右侧用户卡片    —— 问候语、提示语、登录/注册链接
 *    · 右侧快捷入口    —— 图标、文字、链接（我的订单、我的收藏、领红包…）
 *    · 轮播图          —— 标题、副标题、链接、图片、背景（carousel 皮肤用）
 *    · 广告位          —— 标题、说明、链接、图片、背景（carousel 皮肤用）
 *
 *  数据存储：xm_setting 表，键名 banner（JSON）。
 *            前台启动时由 inc/SettingRepository.php 覆盖 inc/config.php 的默认值，
 *            所以这里保存的内容优先级最高，config.php 只是「出厂默认值」。
 *
 *  恢复默认：页面底部「恢复出厂设置」会删掉数据库里的 banner 配置，
 *            前台立刻回到 inc/config.php 里写的原始文案。
 * ============================================================================
 */
require_once __DIR__ . '/inc/init.php';
adm_guard();

/* ---------------------------------------------------------------------------
 * 一、可选皮肤列表（自动扫描 css/banner/ 目录）
 * ------------------------------------------------------------------------- */
$skinDir = XM_ROOT . '/css/banner/';
$skins = array();
foreach (glob($skinDir . 'skin-*.css') ?: array() as $file) {
    $name = preg_replace('/^skin-|\.css$/', '', basename($file));
    $skins[$name] = $name;
}
/* 皮肤说明（按名字给出人话描述，新增皮肤可在此补一行，不补也能用） */
$skinDesc = array(
    'gradient' => '深蓝渐变商务风：左侧文案 + 右侧登录卡，正式稳重',
    'orange'   => '橙红活力风：主色更亮，适合促销氛围',
    'carousel' => '门户轮播风：轮播图 + 广告图 + 登录卡三栏（需填下面的轮播/广告）',
    'magazine' => '杂志卡片风：浅色底 + 光斑装饰，当前站点默认风格',
    'market'   => '★ 数字市集风（推荐）：深蓝金大气渐变 + 玻璃拟态登录卡，契合数字商品/服务平台',
);

/* ---------------------------------------------------------------------------
 * 二、工具函数
 * ------------------------------------------------------------------------- */

/**
 * 过滤链接：只允许站内相对地址、锚点、http(s)、mailto。
 * 防止有人在后台写入 javascript: 造成 XSS。
 */
function adm_safe_url($url)
{
    $url = trim((string)$url);
    if ($url === '') {
        return '';
    }
    if (preg_match('/^\s*(javascript|data|vbscript):/i', $url)) {
        return '#';
    }
    return $url;
}

/** 取一组重复行（buttons / stats / user_links / slides / ads）并重建索引 */
function adm_rows($key, array $fields)
{
    $src = isset($_POST[$key]) && is_array($_POST[$key]) ? $_POST[$key] : array();
    $rows = array();
    foreach ($src as $row) {
        if (!is_array($row)) {
            continue;
        }
        $item = array();
        $empty = true;
        foreach ($fields as $f) {
            $v = isset($row[$f]) ? (string)$row[$f] : '';
            $v = trim($v);
            if ($v !== '') {
                $empty = false;
            }
            $item[$f] = $v;
        }
        /* 整行都空 → 丢弃，避免保存一堆空按钮 */
        if (!$empty) {
            $rows[] = $item;
        }
    }
    return $rows;
}

/* ---------------------------------------------------------------------------
 * 三、处理提交
 * ------------------------------------------------------------------------- */
$msg = '';
$msgType = 'ok';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    AdminAuth::csrfVerify();
    $action = adm_input('action', 'save');

    /* ---------- 恢复出厂设置：删除数据库里的 banner 配置 ---------- */
    if ($action === 'reset') {
        global $connect;
        $stmt = mysqli_prepare($connect, "delete from `xm_setting` where `skey`='banner'");
        if ($stmt) {
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
        }
        AdminAuth::log('banner', 'reset', '恢复 Banner 出厂设置');
        adm_redirect('banner.php', '已恢复为 inc/config.php 里的默认 Banner 配置。');
    }

    /* ---------- 保存 ---------- */
    $style = adm_input('style', '');
    if (!isset($skins[$style])) {
        $style = 'magazine';   /* 非法值兜底，避免前台找不到皮肤文件 */
    }

    $cfg = array(
        'enabled'      => isset($_POST['enabled']) ? true : false,
        'style'        => $style,
        'badge'        => adm_input('badge'),
        'title'        => adm_input('title'),
        'subtitle'     => adm_input('subtitle'),
        'buttons'      => array(),
        'stats'        => array(),
        'user_hello'   => adm_input('user_hello'),
        'user_tip'     => adm_input('user_tip'),
        'login_url'    => adm_safe_url(adm_input('login_url', 'user/login.php')),
        'register_url' => adm_safe_url(adm_input('register_url', 'user/register.php')),
        'user_links'   => array(),
        'slides'       => array(),
        'ads'          => array(),
    );

    /* 按钮：primary 用 checkbox，未勾选时不在 POST 里，这里统一补 0/1 */
    $btnRaw = isset($_POST['buttons']) && is_array($_POST['buttons']) ? $_POST['buttons'] : array();
    foreach ($btnRaw as $row) {
        if (!is_array($row)) continue;
        $text = trim((string)($row['text'] ?? ''));
        if ($text === '') continue;
        $cfg['buttons'][] = array(
            'text'    => $text,
            'url'     => adm_safe_url($row['url'] ?? ''),
            'primary' => !empty($row['primary']),
        );
    }

    /* 数据条 */
    foreach (adm_rows('stats', array('num', 'label')) as $row) {
        if ($row['num'] === '' && $row['label'] === '') continue;
        $cfg['stats'][] = $row;
    }

    /* 右侧快捷入口 */
    foreach (adm_rows('user_links', array('icon', 'text', 'url')) as $row) {
        if ($row['text'] === '') continue;
        $row['url'] = adm_safe_url($row['url']);
        if ($row['icon'] === '') $row['icon'] = '🔗';
        $cfg['user_links'][] = $row;
    }

    /* 轮播图 */
    foreach (adm_rows('slides', array('title', 'sub', 'url', 'img', 'bg')) as $row) {
        if ($row['title'] === '' && $row['url'] === '') continue;
        $row['url'] = adm_safe_url($row['url']);
        if ($row['bg'] === '') $row['bg'] = 'linear-gradient(120deg,#FF7A2E,#E63F00)';
        $cfg['slides'][] = $row;
    }

    /* 广告位 */
    foreach (adm_rows('ads', array('title', 'text', 'url', 'img', 'bg')) as $row) {
        if ($row['title'] === '' && $row['url'] === '') continue;
        $row['url'] = adm_safe_url($row['url']);
        if ($row['bg'] === '') $row['bg'] = 'linear-gradient(135deg,#2C3E50,#1A252F)';
        $cfg['ads'][] = $row;
    }

    if (SettingRepository::saveBanner($cfg)) {
        AdminAuth::log('banner', 'save',
            '保存 Banner：' . $cfg['title'] . '｜皮肤 ' . $cfg['style']
            . '｜按钮 ' . count($cfg['buttons']) . ' 个｜快捷入口 ' . count($cfg['user_links']) . ' 个');
        adm_redirect('banner.php', 'Banner 配置已保存，前台刷新即可看到效果。');
    } else {
        $msg = '保存失败：数据库写入异常，请确认已执行 admin/sql/install.sql';
        $msgType = 'err';
    }
}

/* ---------------------------------------------------------------------------
 * 四、读取当前生效配置（数据库 > config.php 默认值）
 * ------------------------------------------------------------------------- */
$banner = SettingRepository::banner($xm_banner_cfg);

/* 保证下面模板里用到的键都存在（防止旧数据缺字段导致报错） */
$banner += array(
    'enabled' => true, 'style' => 'magazine', 'badge' => '', 'title' => '', 'subtitle' => '',
    'buttons' => array(), 'stats' => array(), 'user_hello' => '', 'user_tip' => '',
    'login_url' => 'user/login.php', 'register_url' => 'user/register.php',
    'user_links' => array(), 'slides' => array(), 'ads' => array(),
);
$isFromDb = (bool)SettingRepository::get('banner', '');

/**
 * 渲染重复行编辑器。
 * @param string $name    字段名（buttons / stats …）
 * @param array  $rows    现有数据
 * @param array  $cols    列定义：array('field'=>'text','label'=>'按钮文字','w'=>'1fr','ph'=>'如：立即逛市集')
 */
function adm_repeat($name, array $rows, array $cols)
{
    if (empty($rows)) {
        $rows = array(array());   /* 至少给一行空行，方便直接录入 */
    }
    $grid = implode(' ', array_map(function ($c) {
        return isset($c['w']) ? $c['w'] : '1fr';
    }, $cols));

    echo '<div class="adm-repeat" data-next="' . count($rows) . '">';
    echo '<div class="adm-repeat-rows">';

    $renderRow = function ($i, array $row) use ($name, $cols, $grid) {
        echo '<div class="adm-repeat-row" style="grid-template-columns:' . $grid . ' auto">';
        foreach ($cols as $c) {
            $field = $c['field'];
            $val = isset($row[$field]) ? (string)$row[$field] : '';
            $ph = $c['ph'] ?? '';
            $label = $c['label'] ?? $field;

            if (($c['type'] ?? 'text') === 'checkbox') {
                echo '<label class="adm-switch" title="' . adm_h($label) . '">'
                   . '<input type="checkbox" name="' . $name . '[' . $i . '][' . $field . ']" value="1"'
                   . (!empty($row[$field]) ? ' checked' : '') . '>'
                   . '<span class="adm-switch-track"></span>'
                   . '<span class="adm-switch-text">' . adm_h($label) . '</span></label>';
            } else {
                echo '<input class="adm-input" type="text" name="' . $name . '[' . $i . '][' . $field . ']"'
                   . ' value="' . adm_h($val) . '" placeholder="' . adm_h($ph) . '" aria-label="' . adm_h($label) . '">';
            }
        }
        echo '<div class="adm-repeat-row-actions">'
           . '<button type="button" class="adm-repeat-up" title="上移">↑</button>'
           . '<button type="button" class="adm-repeat-down" title="下移">↓</button>'
           . '<button type="button" class="adm-repeat-del" title="删除这一行">✕</button>'
           . '</div>';
        echo '</div>';
    };

    foreach ($rows as $i => $row) {
        $renderRow($i, $row);
    }
    echo '</div>';

    /* 模板行：i 用 __i__ 占位，由 admin.js 替换 */
    echo '<template class="adm-repeat-tpl">';
    $renderRow('__i__', array());
    echo '</template>';

    echo '<button type="button" class="adm-repeat-add">+ 添加一行</button>';
    echo '</div>';
}

adm_page_start(
    '首屏 Banner',
    'banner.php',
    '首页第一屏（Banner）的全部文字、按钮与链接都在这里改；保存后前台刷新即生效。',
    '<a class="adm-btn adm-btn--ghost" href="../index.php" target="_blank" rel="noopener">🔍 打开首页看效果</a>'
);

adm_note('
    <strong>操作步骤：</strong>
    ① 修改下面的文字 / 链接 → ② 点最底部「保存 Banner 配置」→ ③ 打开首页按 <code>Ctrl + F5</code> 强制刷新查看。<br>
    <strong>字段含义：</strong>「链接」可以填站内相对地址（如 <code>catalog.php</code>、<code>user/index.php?tab=buy</code>），
    也可以填 <code>https://</code> 开头的完整网址；填 <code>#</code> 表示暂时点击无跳转（占位）。<br>
    <strong>行顺序：</strong>用每行右侧的 ↑ ↓ 调整前后顺序，删除用 ✕（至少保留一行）。
');
?>

<?php if ($msg !== ''): ?>
    <div class="adm-flash adm-flash--<?php echo $msgType; ?>"><?php echo adm_h($msg); ?></div>
<?php endif; ?>

<form method="post" action="banner.php">
    <?php echo AdminAuth::csrfField(); ?>
    <input type="hidden" name="action" value="save">

    <!-- ══════════════ 1. 总开关 + 皮肤 ══════════════ -->
    <div class="adm-card" id="skin">
        <div class="adm-card-head">
            <h2>① 显示开关与风格皮肤</h2>
            <span class="adm-tip">当前配置来源：<?php echo $isFromDb ? '后台保存的配置（数据库）' : 'inc/config.php 默认值'; ?></span>
            <!-- 开关移到标题右侧空白区，用醒目配色，解决白底看不清的问题 -->
            <label class="adm-switch adm-switch--banner" title="在首页显示/隐藏首屏 Banner">
                <input type="checkbox" name="enabled" value="1" <?php echo !empty($banner['enabled']) ? 'checked' : ''; ?>>
                <span class="adm-switch-track"></span>
                <span class="adm-switch-text">显示 Banner</span>
            </label>
        </div>
        <div class="adm-card-body">
            <div class="adm-field" style="margin-bottom:0">
                <span class="adm-label">风格皮肤 <small>（每个皮肤是一份独立的 CSS，结构可能完全不同）</small></span>
                <div class="adm-radios">
                    <?php foreach ($skins as $name): ?>
                        <label>
                            <input type="radio" name="style" value="<?php echo adm_h($name); ?>"
                                <?php echo $banner['style'] === $name ? 'checked' : ''; ?>>
                            <?php echo adm_h($name); ?>
                        </label>
                    <?php endforeach; ?>
                </div>
                <span class="adm-hint">
                    <?php foreach ($skinDesc as $k => $d): ?>
                        <code><?php echo adm_h($k); ?></code> <?php echo adm_h($d); ?><br>
                    <?php endforeach; ?>
                    新增皮肤：把 <code>skin-你的名字.css</code> 放进 <code>css/banner/</code>，刷新本页即可在上面的选项里看到。
                    只有 <code>carousel</code> 皮肤会读取下面的「轮播图 / 广告位」，其它皮肤忽略这两块。
                </span>
            </div>
        </div>
    </div>

    <!-- ══════════════ 2. 左侧文案 ══════════════ -->
    <div class="adm-card">
        <div class="adm-card-head">
            <h2>② 左侧文案</h2>
            <span class="adm-tip">Banner 左侧的角标、标题、副标题</span>
        </div>
        <div class="adm-card-body">
            <div class="adm-grid adm-grid--2">
                <div class="adm-field">
                    <label for="badge">角标文字 <small>（标题上方的小标签，可留空）</small></label>
                    <input class="adm-input" id="badge" type="text" name="badge"
                           value="<?php echo adm_h($banner['badge']); ?>" placeholder="如：西美市集 · 建材严选">
                </div>
                <div class="adm-field">
                    <label for="title">大标题 <small>（最重要的一行，建议 8~16 字）</small></label>
                    <input class="adm-input" id="title" type="text" name="title"
                           value="<?php echo adm_h($banner['title']); ?>" placeholder="如：西安装修选材 · 避坑指南">
                </div>
            </div>
            <div class="adm-field" style="margin-bottom:0">
                <label for="subtitle">副标题 <small>（一句话说明，建议 15~30 字）</small></label>
                <input class="adm-input" id="subtitle" type="text" name="subtitle"
                       value="<?php echo adm_h($banner['subtitle']); ?>" placeholder="如：一站式解决装修选材难题，商家口碑透明可查">
            </div>
        </div>
    </div>

    <!-- ══════════════ 3. 左侧按钮 ══════════════ -->
    <div class="adm-card">
        <div class="adm-card-head">
            <h2>③ 左侧按钮</h2>
            <span class="adm-tip">一般来说放 2 个最协调：一个主按钮（实心）+ 一个次按钮（描边）</span>
        </div>
        <div class="adm-card-body">
            <?php adm_repeat('buttons', $banner['buttons'], array(
                array('field' => 'text', 'label' => '按钮文字', 'w' => '1fr', 'ph' => '如：立即逛市集'),
                array('field' => 'url',  'label' => '链接',     'w' => '1.2fr', 'ph' => '如：catalog.php'),
                array('field' => 'primary', 'label' => '主按钮', 'w' => 'auto', 'type' => 'checkbox'),
            )); ?>
            <span class="adm-hint">「主按钮」勾选 = 实心高亮；不勾 = 描边样式。整行都不填会被自动忽略。</span>
        </div>
    </div>

    <!-- ══════════════ 4. 数据条 ══════════════ -->
    <div class="adm-card">
        <div class="adm-card-head">
            <h2>④ 数据条</h2>
            <span class="adm-tip">标题下方的三个数字（如 1000+ 入驻商户），不需要可全部删掉</span>
        </div>
        <div class="adm-card-body">
            <?php adm_repeat('stats', $banner['stats'], array(
                array('field' => 'num',   'label' => '数字', 'w' => '0.6fr', 'ph' => '如：1000+'),
                array('field' => 'label', 'label' => '说明', 'w' => '1fr',   'ph' => '如：入驻商户'),
            )); ?>
        </div>
    </div>

    <!-- ══════════════ 5. 右侧用户卡片 ══════════════ -->
    <div class="adm-card">
        <div class="adm-card-head">
            <h2>⑤ 右侧用户卡片（未登录状态显示的文字）</h2>
            <span class="adm-tip">用户登录后，这里会自动变成「头像 + 网名 + 退出登录」，无需在此配置</span>
        </div>
        <div class="adm-card-body">
            <div class="adm-grid adm-grid--2">
                <div class="adm-field">
                    <label for="user_hello">问候语</label>
                    <input class="adm-input" id="user_hello" type="text" name="user_hello"
                           value="<?php echo adm_h($banner['user_hello']); ?>" placeholder="如：Hi，欢迎来到西美市集">
                </div>
                <div class="adm-field">
                    <label for="user_tip">提示语</label>
                    <input class="adm-input" id="user_tip" type="text" name="user_tip"
                           value="<?php echo adm_h($banner['user_tip']); ?>" placeholder="如：登录后享专属选材服务">
                </div>
                <div class="adm-field">
                    <label for="login_url">「登录」按钮链接</label>
                    <input class="adm-input" id="login_url" type="text" name="login_url"
                           value="<?php echo adm_h($banner['login_url']); ?>" placeholder="user/login.php">
                </div>
                <div class="adm-field">
                    <label for="register_url">「免费注册」按钮链接</label>
                    <input class="adm-input" id="register_url" type="text" name="register_url"
                           value="<?php echo adm_h($banner['register_url']); ?>" placeholder="user/register.php">
                </div>
            </div>
        </div>
    </div>

    <!-- ══════════════ 6. 右侧快捷入口 ══════════════ -->
    <div class="adm-card">
        <div class="adm-card-head">
            <h2>⑥ 右侧快捷入口</h2>
            <span class="adm-tip">登录卡片下方的图标入口，建议保持 6 个（3 列 × 2 行最整齐）</span>
        </div>
        <div class="adm-card-body">
            <?php adm_repeat('user_links', $banner['user_links'], array(
                array('field' => 'icon', 'label' => '图标', 'w' => '90px', 'ph' => '📋'),
                array('field' => 'text', 'label' => '文字', 'w' => '0.8fr', 'ph' => '如：我的订单'),
                array('field' => 'url',  'label' => '链接', 'w' => '1.6fr', 'ph' => '如：user/index.php?tab=bought'),
            )); ?>
            <span class="adm-hint">
                图标直接填 emoji 即可（📋 ❤️ 🎁 💬 🧭 ℹ️ 🛠️ 🏠 …）；链接填 <code>#</code> 表示暂时占位。
                常用链接：我的订单 <code>user/index.php?tab=bought</code>、我的收藏 <code>user/index.php?tab=fav</code>、
                账户信息 <code>user/index.php?tab=account</code>、关于市集 <code>about.php</code>。
            </span>
        </div>
    </div>

    <!-- ══════════════ 7. 轮播图（carousel 皮肤） ══════════════ -->
    <div class="adm-card">
        <div class="adm-card-head">
            <h2>⑦ 轮播图 <span class="adm-badge adm-badge--brand">仅 carousel 皮肤</span></h2>
            <span class="adm-tip">左侧自动轮播的大图，建议 3~5 张</span>
        </div>
        <div class="adm-card-body">
            <?php adm_repeat('slides', $banner['slides'], array(
                array('field' => 'title', 'label' => '标题',   'w' => '0.9fr', 'ph' => '如：建材一站购齐'),
                array('field' => 'sub',   'label' => '副标题', 'w' => '1fr',   'ph' => '如：13 大品类 · 1000+ 商户'),
                array('field' => 'url',   'label' => '链接',   'w' => '1fr',   'ph' => 'catalog.php'),
                array('field' => 'img',   'label' => '图片',   'w' => '1fr',   'ph' => 'img/b1.jpg（留空用背景色+图标）'),
                array('field' => 'bg',    'label' => '背景',   'w' => '1fr',   'ph' => 'linear-gradient(120deg,#FF7A2E,#E63F00)'),
            )); ?>
            <span class="adm-hint">图片留空时会用「背景」的渐变色 + 🏗️ 图标占位，先把页面跑起来，有图再填。</span>
        </div>
    </div>

    <!-- ══════════════ 8. 广告位（carousel 皮肤） ══════════════ -->
    <div class="adm-card">
        <div class="adm-card-head">
            <h2>⑧ 广告位 <span class="adm-badge adm-badge--brand">仅 carousel 皮肤</span></h2>
            <span class="adm-tip">轮播右侧的两个小广告位，建议 2 个</span>
        </div>
        <div class="adm-card-body">
            <?php adm_repeat('ads', $banner['ads'], array(
                array('field' => 'title', 'label' => '标题', 'w' => '0.9fr', 'ph' => '如：新人专享 · 领红包'),
                array('field' => 'text',  'label' => '说明', 'w' => '1fr',   'ph' => '如：注册即领选材补贴'),
                array('field' => 'url',   'label' => '链接', 'w' => '1fr',   'ph' => 'user/register.php'),
                array('field' => 'img',   'label' => '图片', 'w' => '1fr',   'ph' => 'img/ad1.jpg（可留空）'),
                array('field' => 'bg',    'label' => '背景', 'w' => '1fr',   'ph' => 'linear-gradient(135deg,#FF5000,#FF8A50)'),
            )); ?>
        </div>
    </div>

    <!-- ══════════════ 底部操作条 ══════════════ -->
    <div class="adm-card">
        <div class="adm-card-body" style="display:flex;gap:12px;align-items:center;flex-wrap:wrap">
            <button type="submit" class="adm-btn">💾 保存 Banner 配置</button>
            <a class="adm-btn adm-btn--ghost" href="../index.php" target="_blank" rel="noopener">预览首页</a>
            <span class="adm-hint" style="margin:0">保存后前台立即生效；如果没变化，请按 Ctrl + F5 清一下浏览器缓存。</span>
            <button type="button" class="adm-btn adm-btn--ghost" style="margin-left:auto;color:#D9363E;border-color:#F6D2D2"
                    onclick="if(confirm('确定恢复为 inc/config.php 里的出厂 Banner 配置？后台已保存的 Banner 设置会被删除。')){document.getElementById('resetForm').submit();}">
                ↩ 恢复出厂设置
            </button>
        </div>
    </div>
</form>

<!-- 恢复出厂设置（独立表单，避免和保存表单混在一起） -->
<form method="post" action="banner.php" id="resetForm" data-no-lock="1">
    <?php echo AdminAuth::csrfField(); ?>
    <input type="hidden" name="action" value="reset">
</form>

<?php adm_page_end(); ?>
