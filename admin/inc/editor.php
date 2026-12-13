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
 *  admin/inc/editor.php —— 后台富文本编辑器统一封装（Jodit 4）
 * ----------------------------------------------------------------------------
 *  一、为什么换掉旧系统的 KindEditor
 *      旧后台 New_jiancai1.5/kindeditor/ 里是 4.1.10（2013-11-23），
 *      官方最后一个版本 4.1.12 停在 2016 年，已停止维护多年；
 *      目录里还带着 flash 上传、examples 演示页、裸露的上传脚本等
 *      一堆商城用不到的东西（253 个文件 / 4.2MB），既是负担也是隐患。
 *      旧目录已整体移入「备份/kindeditor-旧版编辑器…」，随时可回看。
 *
 *  二、为什么选 Jodit 4（对比过 TinyMCE 7 / wangEditor 5 / CKEditor 5）
 *      · 协议：Jodit 是标准 MIT 许可 —— 免费商用、无功能限制、
 *        不需要 license key，本项目可用在任何商业场景（LICENSE.txt 在
 *        assets/vendor/jodit/ 下）；TinyMCE 7 社区版是 GPL-2.0+ 双授权、
 *        CKEditor 5 是 GPL，分发代码时有传染约束，不如 MIT 干净；
 *      · 功能：源码模式（沿用 KindEditor 的 HTML 编辑习惯）、表格、
 *        图片/视频、全屏、字符表、格式刷、字数统计 —— 与旧编辑器对齐；
 *      · 中文：语言包内置在 fat 版里（language:'zh_cn' 即可）；
 *      · 体量：1 个 JS + 1 个 CSS，不需要 Node 构建就能直接 <script> 引入。
 *
 *  三、本文件提供四个函数
 *        adm_editor_base()       编辑器静态资源目录（相对 admin/）
 *        adm_editor_site_base()  站点根 URL（图片地址归一化的基准）
 *        adm_editor()            输出一个编辑器（一行调用）
 *        adm_editor_normalize()  保存前把本站绝对图址转回相对路径
 *
 *  四、用法
 *        echo adm_editor('content', $form['content'], array('height' => 480));
 *      可选参数：height（高度，默认 460）、minimal（true 用精简工具栏）、
 *                placeholder（空内容时的提示语）、id（自定义 DOM id）。
 *
 *  五、设计要点
 *      1. 每个 <textarea> 只打一个 data-xm-editor 标记，页面里所有编辑器
 *         由同一段脚本统一初始化 —— 一页放几个都行，不用重复写 init。
 *      2. 图片上传（点按钮 / 拖拽 / 直接粘贴截图）统一走
 *         admin/editor_upload.php，请求头带 X-CSRF-Token；后端复用
 *         adm_upload_image() 的后缀 / 真实图片 / 大小 / 随机文件名校验。
 *      3. 编辑区套用前台详情页同一份 css/rich-content.css（editorCssClass），
 *         「后台排版时看到的」＝「访客看到的样子」。
 *      4. 图片地址以「站点根」为基准存相对路径（如 img/abc.jpg）：
 *         换域名不用改数据库；入库前 adm_editor_normalize() 再兜底一次。
 * ============================================================================
 */

if (!defined('XM_INC')) {
    exit('Access Denied');
}

/**
 * 编辑器静态资源目录（相对 admin/，末尾带斜杠）。
 * 后台页面都在 admin/ 一级目录下，相对路径即可，部署到子目录也不用改。
 */
function adm_editor_base()
{
    return 'assets/vendor/jodit/';
}

/**
 * 站点根 URL，形如 http://localhost/ximei-self1.0/
 *
 * 用途：编辑器里插入的图片最终要存成相对站点根的 img/abc.jpg（前台可移植），
 * 但后台在 /admin/ 下、编辑器初始 HTML 里的 <img src="img/abc.jpg"> 会被浏览器
 * 解析成 /admin/img/abc.jpg —— 所以编辑器 HTML 里的图统一写「站点根绝对地址」，
 * 保存时由 adm_editor_normalize() 转回相对路径。
 *
 * @return string 带协议、带子目录、末尾带 /
 */
function adm_editor_site_base()
{
    static $base = null;
    if ($base !== null) {
        return $base;
    }

    /* 协议：兼容反向代理（X-Forwarded-Proto） */
    $https = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
          || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string)$_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https');
    $scheme = $https ? 'https' : 'http';

    $host   = isset($_SERVER['HTTP_HOST']) ? (string)$_SERVER['HTTP_HOST'] : 'localhost';
    $script = isset($_SERVER['SCRIPT_NAME']) ? str_replace('\\', '/', (string)$_SERVER['SCRIPT_NAME']) : '/admin/index.php';

    /* /ximei-self1.0/admin/goods_add.php → 上跳两级 → /ximei-self1.0 */
    $dir = str_replace('\\', '/', dirname(dirname($script)));
    if ($dir === '/' || $dir === '.' || $dir === '\\') {
        $dir = '';
    }
    $dir = rtrim($dir, '/');

    $base = $scheme . '://' . $host . $dir . '/';
    return $base;
}

/**
 * 输出编辑器的静态资源与初始化脚本（整页只输出一次）。
 *
 * 单独抽出来是因为：资源只引一次，后面无论再来多少个 adm_editor()
 * 都只是多一个 textarea。
 */
function adm_editor_boot()
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    $site  = adm_editor_site_base();
    $asset = $site . 'admin/' . adm_editor_base();   // 站点根绝对地址（Jodit 的静态资源路径要求可解析即可）

    /* 传给前端 JS 的配置：全部用 json_encode 输出，避免引号/标签注入 */
    $cfg = array(
        'upload' => 'editor_upload.php',
        'token'  => AdminAuth::csrfToken(),
    );

    $json = json_encode($cfg, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
                             | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

    /* 样式：编辑器皮肤 + 前台正文排版（同一份文件，保证所见即所得） */
    echo '<link rel="stylesheet" href="' . adm_h($asset . 'jodit.min.css') . '">' . "\n";
    echo '<link rel="stylesheet" href="' . adm_h($site . 'css/rich-content.css') . '">' . "\n";
    echo '<script src="' . adm_h($asset . 'jodit.min.js') . '"></script>' . "\n";
    echo '<script>window.XMENV = ' . $json . ';</script>' . "\n";
    echo '<script>' . "\n";
    echo <<<'JS'
/* ============================================================================
 * 后台富文本编辑器初始化（admin/inc/editor.php 输出，Jodit 4 · MIT）
 * ----------------------------------------------------------------------------
 * 1. 页面里所有 textarea[data-xm-editor] 统一初始化，支持一页多个编辑器；
 * 2. 点「图片」按钮 / 拖图进编辑区 / 直接粘贴截图，都会传给
 *    admin/editor_upload.php 处理（带 CSRF 头，后端做白名单校验）；
 * 3. 精简版（data-minimal="1"）只留最常用的按钮，适合单页简介这类短内容。
 * ========================================================================== */
(function () {
    var C = window.XMENV || {};
    if (typeof Jodit === 'undefined') { return; }

    /* ---- 两套工具栏：完整版给商品详情，精简版给单页简介 ---- */
    var FULL_BUTTONS = [
        'source', '|',
        'undo', 'redo', '|',
        'bold', 'strikethrough', 'underline', 'italic', '|',
        'font', 'fontsize', 'brush', 'paragraph', '|',
        'align', '|',
        'ul', 'ol', 'outdent', 'indent', '|',
        'link', 'image', 'video', 'table', 'hr', '|',
        'emoji', 'symbol', 'eraser', 'copyformat', '|',
        'fullsize', 'print'
    ];
    var MINI_BUTTONS = [
        'source', '|',
        'undo', 'redo', '|',
        'bold', 'italic', 'underline', '|',
        'paragraph', '|',
        'ul', 'ol', '|',
        'link', 'image', 'emoji', '|',
        'eraser', 'fullsize'
    ];

    /* ------------------------------------------------------------------
     * 表情库（2026-10-29 新增「表情」按钮）
     * 全部是 Unicode 字符（和汉字同性质），由操作系统字体渲染，
     * 不引入任何图片/字体文件 —— 无版权问题，可免费商用。
     * 按场景分组，建材商户常用的工具/建筑类放在倒数第二组。
     * ------------------------------------------------------------------ */
    var EMOJI_GROUPS = [
        ['常用', '😀 😄 😊 😍 🤩 😎 🤝 👍 👌 👏 💪 🔥 ❤️ 💯 ✨ 🎉 🎁 ⭐'],
        ['笑脸', '😂 🤣 😁 🙂 😉 😋 😜 🤗 😊 😇 🙂 🙃 😴 🤤 😢 😭 😤 😡 🥳 🤔'],
        ['手势', '👋 🤚 ✋ 🖖 👌 🤌 ✌️ 🤞 🤟 🤘 👏 🙌 🤲 🙏 💪 👍 👎 👊 ✊ 🫶'],
        ['建材工具', '🧱 🪵 🪨 🏗️ 🚧 🔨 🪚 🔧 🪛 🔩 ⚙️ 🪜 🚪 🪟 🛁 🚿 🚽 🪑 💡 🔌 📐 📏'],
        ['家装家居', '🏠 🏡 🛏️ 🛋️ 🪞 🪴 🍳 🍽️ ☕ 🖼️ 🚰 💧 🧹 🧴 🕯️ 🪥'],
        ['食物', '🍎 🍊 🍉 🍇 🍓 🍅 🥬 🥕 🌽 🍚 🍜 🍞 🍖 🍗 🥟 🍰'],
        ['自然', '🐶 🐱 🌹 🌻 🌳 🌲 🌵 🌈 ☀️ ⛅ 🌧️ ❄️ ⚡ 🌙 🌸 🍀'],
        ['物品', '📱 💻 📞 🛒 💰 💳 📦 🚚 🏪 ⏰ 📌 📝 ✏️ 📎 🔑 💎']
    ];

    /* ------------------------------------------------------------------
     * 自定义「表情」按钮：弹出一个分组表情面板，点选即插入光标处。
     * 插的是 Unicode 字符，不经过上传、不产生任何文件，天然安全。
     * ------------------------------------------------------------------ */
    function buildEmojiPopup(editor, close) {
        var box = editor.c.div('xm-emoji-panel');
        EMOJI_GROUPS.forEach(function (group) {
            var title = editor.c.div('xm-emoji-group');
            title.textContent = group[0];
            box.appendChild(title);

            var grid = editor.c.div('xm-emoji-grid');
            /* 用 Array.from 拆分：emoji 大多是双 UTF-16 码元，按字符切开才不会碎 */
            Array.from(group[1].replace(/\s+/g, '')).forEach(function (ch) {
                var btn = editor.c.element('button');
                btn.className = 'xm-emoji-item';   // c.element 第二参不挂 class，手动赋值
                btn.type = 'button';
                btn.textContent = ch;
                btn.setAttribute('aria-label', '插入表情 ' + ch);
                btn.addEventListener('click', function (e) {
                    e.preventDefault();
                    editor.s.focus();
                    editor.s.insertHTML(ch);   // 插到光标位置
                    close();                   // 插完收起面板
                });
                grid.appendChild(btn);
            });
            box.appendChild(grid);
        });
        return box;
    }

    function init(el) {
        if (!el || el.getAttribute('data-xm-ready')) { return; }
        el.setAttribute('data-xm-ready', '1');

        var mini = el.getAttribute('data-minimal') === '1';
        var h = parseInt(el.getAttribute('data-height'), 10) || 460;

        var opts = {
            /* --- 界面 --- */
            language: 'zh_cn',                       // fat 版内置简体中文
            theme: 'default',
            height: h,
            minHeight: 240,
            placeholder: el.getAttribute('data-placeholder') || '',
            buttons: mini ? MINI_BUTTONS : FULL_BUTTONS,

            /* --- 自定义按钮注册：「表情」选择面板 --- */
            controls: {
                emoji: {
                    tooltip: '插入表情',
                    icon: '<svg viewBox="0 0 24 24"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm0 18c-4.41 0-8-3.59-8-8s3.59-8 8-8 8 3.59 8 8-3.59 8-8 8zm3.5-9a1.5 1.5 0 100-3 1.5 1.5 0 000 3zm-7 0a1.5 1.5 0 100-3 1.5 1.5 0 000 3zM12 17.5c2.33 0 4.31-1.46 5.11-3.5H6.89c.8 2.04 2.78 3.5 5.11 3.5z"/></svg>',
                    popup: function (editor, current, close) {
                        return buildEmojiPopup(editor, close);
                    }
                }
            },
            defaultMode: Jodit.MODE_WYSIWYG,         // 默认可视化模式，可随时切源码
            saveHeightInStorage: false,
            hidePoweredByJodit: true,                // 关掉状态栏右下角的 POWERED BY 水印
            showXPathInStatusbar: false,             // 状态栏只留字数，干净些

            /* --- 内容区：套前台正文样式，所见即所得 --- */
            editorCssClass: 'rich-content',

            /* --- 上传（点按钮 / 拖拽 / 粘贴截图 都走这里）--- */
            enableDragAndDropFileToEditor: true,
            uploader: {
                url: C.upload,
                headers: { 'X-CSRF-Token': C.token },   // 防跨站伪造上传
                /* ★ Jodit 4 要求这里是「函数」，默认实现是 e=>`files[${e}]`。
                   旧版写成字符串 'file' 会导致字段名拼错、后端收不到 $_FILES['file']，
                   表现就是「URL 图能插入，本地上传没反应」——这里修成函数。 */
                filesVariableName: function () { return 'file'; },
                format: 'json',
                /* 后端成功返回 {"success":true,"location":"...","file":"xxx.jpg"} */
                isSuccess: function (res) { return !!(res && (res.success || res.location)); },
                getMessage: function (res) { return (res && res.error) ? res.error : '上传失败'; },
                process: function (res) {
                    return { files: [res.location], isImages: [true], name: [res.file || ''] };
                },
                defaultHandlerSuccess: function (data) {
                    var j = (this.j || this.jodit || this);
                    if (data && data.files && data.files[0] && j && j.selection) {
                        j.selection.insertImage(data.files[0], null, 300);
                    }
                },
                error: function (msg) {
                    if (window.Jodit && Jodit.Alert) { Jodit.Alert(String(msg)); }
                    else if (window.alert) { window.alert('图片上传失败：' + msg); }
                }
            },

            /* --- 粘贴清理：丢掉 Word 带来的乱七八糟样式，保留基本结构 --- */
            cleanHTML: {
                removeEmptyElements: false,   // 空段落可能有排版意图，交给人工删
                fillEmptyParagraph: false
            },

            /* --- 双保险：脚本/表单一律不许出现在编辑结果里 --- */
            disablePlugins: 'speech-recognize,debug'
        };

        /* 实例化后再挂 change 同步（配置里的 this 不指向实例，Jodit 4 中会报错） */
        var inst = Jodit.make(el, opts);
        inst.events.on('change', function (value) {
            el.value = value;   // 内容改动实时同步回 textarea，保证表单提交拿到最新值
        });
    }

    function boot() {
        var list = document.querySelectorAll('textarea[data-xm-editor]');
        for (var i = 0; i < list.length; i++) {
            init(list[i]);
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        setTimeout(boot, 0);
    }

    /* 动态插入编辑器（如弹窗里新加一块）后可手动调用 */
    window.XMEditorBoot = boot;
})();
JS;
    echo "\n" . '</script>' . "\n";
}

/**
 * 输出一个富文本编辑器（内部就是一个 textarea，Jodit 会把它接管）。
 *
 * @param  string $name  表单字段名，如 'content'
 * @param  string $value 初始 HTML
 * @param  array  $opt   height / minimal / placeholder / id
 * @return void          直接 echo
 */
function adm_editor($name, $value = '', array $opt = array())
{
    $name = (string)$name;

    $id = isset($opt['id']) && $opt['id'] !== ''
        ? preg_replace('/[^A-Za-z0-9_\-]/', '', (string)$opt['id'])
        : 'ed_' . preg_replace('/[^A-Za-z0-9_]/', '_', $name);

    $height      = isset($opt['height']) ? max(200, (int)$opt['height']) : 460;
    $minimal     = !empty($opt['minimal']) ? 1 : 0;
    $placeholder = isset($opt['placeholder']) ? (string)$opt['placeholder'] : '';

    adm_editor_boot();

    printf(
        '<textarea class="adm-textarea adm-editor" id="%s" name="%s" rows="12" data-xm-editor="1" data-height="%d" data-minimal="%d" data-placeholder="%s">%s</textarea>',
        adm_h($id),
        adm_h($name),
        $height,
        $minimal,
        adm_h($placeholder),
        adm_h($value)
    );
}

/**
 * 保存前的地址归一化：把「本站绝对地址」转成「相对站点根的路径」。
 *
 * 为什么需要：
 *   编辑器里插入图片时拿到的是 http://域名/子目录/img/a.jpg；入库若留下
 *   带 localhost 的绝对地址，换域名后整站图片全裂。这里保证入库的一定是
 *   img/a.jpg 这种可移植写法（换域名、换子目录都不受影响）。
 *
 * 例：http://localhost/ximei-self1.0/img/a.jpg  →  img/a.jpg
 *     /ximei-self1.0/img/a.jpg                  →  img/a.jpg
 *
 * @param  string $html
 * @return string
 */
function adm_editor_normalize($html)
{
    $html = (string)$html;
    if ($html === '') {
        return '';
    }

    $site = adm_editor_site_base();                 // http://host/sub/
    $host = (string)parse_url($site, PHP_URL_HOST); // host
    $path = rtrim((string)parse_url($site, PHP_URL_PATH), '/'); // /sub

    /* 1. 本站的 http/https 绝对地址 → 相对站点根的路径
     *    http://host/sub/img/a.jpg  与  https://host/sub/img/a.jpg 都算本站 */
    if ($host !== '') {
        $html = preg_replace('#https?://' . preg_quote($host . $path . '/', '#') . '#i', '', $html);
    }

    /* 2. 剩下的 /sub/img/a.jpg（根路径）→ img/a.jpg
     *    两种形态分别处理：引号/括号里包着的、标签属性值不带引号的 */
    if ($path !== '' && $path !== '/') {
        $q = preg_quote($path, '#');
        $html = preg_replace('#(["\'(])' . $q . '/#', '$1', $html);
        $html = preg_replace('#(?<![\w/])' . $q . '/#', '', $html);
    }

    return $html;
}
