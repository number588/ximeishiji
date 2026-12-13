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
 *  inc/helpers.php —— 通用小工具函数（只做「加工」，不做查询、不输出 HTML）
 * ----------------------------------------------------------------------------
 *  函数一览：
 *    xm_text()            安全输出文本（转义 HTML，防 XSS）
 *    xm_cut()             按「字符」截断中文，超出加省略号
 *    xm_split_tags()      把 "板材，五金，卫浴" 拆成标签数组
 *    xm_filter_tags()     剔除不要的标签（地区词）和过长的标签（多半是地址）
 *    xm_stars()           把 1~5 的星级数字转成 "★★★"
 *    xm_image_url()       拼出商品图片地址（文件不存在时返回占位图 data URI）
 *    xm_placeholder_svg() 生成内联 SVG 占位图（不依赖任何外部图片文件）
 *    xm_detail_url()      按配置规则生成详情页链接
 *    xm_int()             安全取整数（避免空值/非数字导致报错）
 * ============================================================================
 */

if (!defined('XM_INC')) {
    exit('Access Denied');
}

/**
 * 安全输出：把数据库内容里的 HTML 特殊字符转义后再打印到页面。
 * 用法：<?php echo xm_text($p['name']); ?>
 *
 * @param  mixed  $val 任意值（null 会输出空字符串）
 * @return string
 */
function xm_text($val)
{
    if ($val === null) {
        return '';
    }
    return htmlspecialchars((string)$val, ENT_QUOTES, 'UTF-8');
}

/**
 * 按字符数截断（中文按 1 个字算），超出部分用 "…" 结尾。
 * 优先使用 mbstring 扩展；没有 mbstring 时用正则按 UTF-8 字符切分，保证不乱码。
 *
 * @param  string $str 原字符串
 * @param  int    $len 最多保留几个字符；0 或负数表示不截断
 * @return string
 */
function xm_cut($str, $len = 0)
{
    $str = (string)$str;
    $len = (int)$len;

    if ($len <= 0) {
        return $str;
    }

    // 计算字符数（非字节数）
    if (function_exists('mb_strlen')) {
        $length = mb_strlen($str, 'UTF-8');
    } else {
        $length = count(preg_split('//u', $str, -1, PREG_SPLIT_NO_EMPTY));
    }

    if ($length <= $len) {
        return $str;
    }

    if (function_exists('mb_substr')) {
        return mb_substr($str, 0, $len, 'UTF-8') . '…';
    }

    $chars = preg_split('//u', $str, -1, PREG_SPLIT_NO_EMPTY);
    return implode('', array_slice($chars, 0, $len)) . '…';
}

/**
 * 把一串关键词拆成标签数组。
 * 支持的分隔符：中文逗号「，」、英文逗号「,」、中文顿号「、」、斜杠「/」、竖线「|」、空格。
 *
 * @param  string $str   原始关键词，如 "生态板，定制家居，辅料"
 * @param  int    $limit 最多返回几个；0 表示不限
 * @return array         如 array('生态板', '定制家居', '辅料')
 */
function xm_split_tags($str, $limit = 0)
{
    $str = trim((string)$str);
    if ($str === '') {
        return array();
    }

    // 统一分隔符后按逗号切分
    $normalized = str_replace(array('，', '、', '/', '|', ' ', '　'), ',', $str);
    $parts      = explode(',', $normalized);

    $tags = array();
    foreach ($parts as $part) {
        $part = trim($part);
        if ($part !== '') {
            $tags[] = $part;
        }
    }

    if ($limit > 0 && count($tags) > $limit) {
        $tags = array_slice($tags, 0, $limit);
    }

    return $tags;
}

/**
 * 过滤标签：去掉不要的词（如地区名）和过长的词（如整条地址）。
 *
 * @param  array $tags    待过滤的标签数组
 * @param  array $exclude 要剔除的词（精确匹配），如 array('陕西', '西安')
 * @param  int   $max_len 单个标签最多几个字；0 表示不限制长度
 * @return array
 */
function xm_filter_tags(array $tags, array $exclude = array(), $max_len = 0)
{
    $max_len = (int)$max_len;
    $result  = array();

    foreach ($tags as $tag) {
        // 命中排除词 → 跳过
        if (in_array($tag, $exclude, true)) {
            continue;
        }

        // 超过长度上限 → 跳过（按字符数算，不是字节数）
        if ($max_len > 0) {
            if (function_exists('mb_strlen')) {
                $len = mb_strlen($tag, 'UTF-8');
            } else {
                $len = count(preg_split('//u', $tag, -1, PREG_SPLIT_NO_EMPTY));
            }
            if ($len > $max_len) {
                continue;
            }
        }

        $result[] = $tag;
    }

    return $result;
}

/**
 * 星级数字 → 星级文字。
 * 例：3 → "★★★"；0 或非法值 → ""
 *
 * @param  mixed $num
 * @return string
 */
function xm_stars($num)
{
    $num = (int)$num;
    if ($num <= 0) {
        return '';
    }
    if ($num > 5) {
        $num = 5;
    }
    return str_repeat('★', $num);
}

/**
 * 生成内联 SVG 占位图（底色 + 居中 emoji）。
 * 返回的是 data URI，可直接塞进 <img src="...">，不依赖任何外部文件。
 *
 * @param  string $icon 显示的字符/emoji
 * @param  string $bg   背景色（#RRGGBB）
 * @return string
 */
function xm_placeholder_svg($icon = '📦', $bg = '#F3F4F6')
{
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="300" height="300">'
         . '<rect width="300" height="300" fill="' . $bg . '"/>'
         . '<text x="150" y="195" font-size="130" text-anchor="middle">' . $icon . '</text>'
         . '</svg>';

    return 'data:image/svg+xml;utf8,' . rawurlencode($svg);
}

/**
 * 拼出商品图片地址。
 * 规则：
 *   1. 数据库字段有文件名 → 拼成  "img/xxx.jpg"
 *   2. 该文件在磁盘上不存在（或没配 img_dir）→ 返回占位图，避免页面出现破图
 *
 * @param  string $file    数据库里的图片文件名（new_showpic）
 * @param  string $dir     图片目录，如 "img/"
 * @param  string $fallback_icon 占位图上的图标
 * @param  string $fallback_bg   占位图背景色
 * @return string 可直接用于 <img src=""> 的地址
 */
function xm_image_url($file, $dir = 'img/', $fallback_icon = '📦', $fallback_bg = '#F3F4F6')
{
    $file = trim((string)$file);
    $dir  = trim((string)$dir);

    if ($file !== '' && $dir !== '') {
        $relative = rtrim($dir, '/') . '/' . ltrim($file, '/');     // 如 img/c79217.jpg
        $absolute = dirname(__DIR__) . '/' . $relative;             // 站点根目录下的真实路径

        if (is_file($absolute)) {
            return $relative;
        }
    }

    // 图片不存在：用占位图兜底，保证卡片排版不变形
    return xm_placeholder_svg($fallback_icon, $fallback_bg);
}

/**
 * 取商品的轮播图 URL 列表（2026-12-09 多图功能）。
 * 优先读 xm_images 的 JSON 数组；为空则回落到单张 new_showpic；再空则空数组。
 * 只返回真实存在的文件（相对路径 img/xxx），过滤掉失效文件。
 *
 * @param  array  $goods    商品行（含 new_showpic / xm_images）
 * @param  string $dir      图片目录
 * @return array            图片 URL 数组（0~10 张）
 */
function xm_gallery_urls($goods, $dir = 'img/')
{
    $files = array();
    $raw = trim((string)(isset($goods['xm_images']) ? $goods['xm_images'] : ''));
    if ($raw !== '') {
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            foreach ($decoded as $f) {
                $f = basename((string)$f);
                if ($f !== '' && !in_array($f, $files, true)) {
                    $files[] = $f;
                }
            }
        }
    }
    if (empty($files)) {
        $one = basename((string)(isset($goods['new_showpic']) ? $goods['new_showpic'] : ''));
        if ($one !== '' && $one !== '.') {
            $files[] = $one;
        }
    }
    $files = array_slice($files, 0, 10);

    $urls = array();
    $dir = rtrim((string)$dir, '/');
    foreach ($files as $f) {
        $abs = dirname(__DIR__) . '/' . $dir . '/' . $f;
        if (is_file($abs)) {
            $urls[] = $dir . '/' . rawurlencode($f);
        }
    }
    return $urls;
}

/**
 * 按配置规则生成详情页链接。
 * 规则形如：'article_1-{code}-{type}.html'
 * 其中 {code} 替换为 new_code，{type} 替换为内容 type。
 *
 * @param  array  $row   数据库一行（需含 new_code、type）
 * @param  array  $rules 规则数组，键为 type 值，'_default' 为兜底
 * @return string        如 "article_1-9cd2e963587b75d77f72c6e993860e04-1.html"
 */
function xm_detail_url(array $row, array $rules)
{
    $type = isset($row['type']) ? (string)$row['type'] : '';
    $code = isset($row['new_code']) ? (string)$row['new_code'] : '';

    $tpl = isset($rules[$type]) ? $rules[$type] : (isset($rules['_default']) ? $rules['_default'] : '#');

    return str_replace(array('{code}', '{type}'), array($code, $type), $tpl);
}

/**
 * 拼分页 / 接口用的 URL（末尾固定带 page={page} 占位符）
 * 例：xm_build_url('catalog.php', array('mulu' => 8))
 *     → "catalog.php?mulu=8&page={page}"
 *
 * @param  string $base   基础文件名，如 'index.php'
 * @param  array  $params 其它参数（不含 page）
 * @param  string $page   页码占位符；page.class.php 会把 {page} 换成真实页码
 * @return string
 */
function xm_build_url($base, array $params = array(), $page = '{page}')
{
    $query = array();

    foreach ($params as $key => $value) {
        if ($value === '' || $value === null) {
            continue;
        }
        $query[] = rawurlencode((string)$key) . '=' . rawurlencode((string)$value);
    }

    $query[] = 'page=' . $page;

    return $base . '?' . implode('&', $query);
}

/**
 * 当前页码：从 URL 的 ?page=N 里取，非法值一律当第 1 页
 *
 * @param  string $key URL 参数名
 * @return int
 */
function xm_current_page($key = 'page')
{
    $page = isset($_GET[$key]) ? xm_int($_GET[$key], 1) : 1;
    return $page < 1 ? 1 : $page;
}

/**
 * 安全取整数：空值 / 非数字一律返回默认值，避免 PHP 8 下出现警告打断页面。
 *
 * @param  mixed $val
 * @param  int   $default
 * @return int
 */
function xm_int($val, $default = 0)
{
    if ($val === null || $val === '' || !is_numeric($val)) {
        return $default;
    }
    return (int)$val;
}

/* ==========================================================================
 *  十二、CSRF 防护（跨站请求伪造）
 *  --------------------------------------------------------------------------
 *  背景：仅靠 session 判断「已登录」是不够的 —— 用户登录着本站时，
 *  打开一个恶意页面，对方也能让浏览器带着本站 cookie 提交表单（如扣金币买商品）。
 *  解决办法：所有「会改数据」的请求都要带一个只有本站页面才知道的随机令牌。
 *
 *  用法（表单）：
 *      <form method="post"><?php echo xm_csrf_field(); ?> ... </form>
 *  用法（AJAX）：
 *      fetch('xxx.php', { body: fd.append('_csrf', document.querySelector('meta[name=xm-csrf]').content) })
 *  校验：
 *      if (!xm_csrf_check()) { 提示/返回 JSON 错误 }
 *
 *  ★ 令牌存在 session 里、整场会话复用；校验用 hash_equals 防时序攻击。
 * ========================================================================== */

/**
 * 当前请求是否为 HTTPS（含反向代理场景）。
 * 全站统一用这一个函数判断：cookie secure 标记、支付网关回调地址等。
 * @return bool
 */
function xm_is_https()
{
    return (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string)$_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https');
}

/**
 * 取（或生成）当前会话的 CSRF 令牌
 * @return string 32 位十六进制
 */
function xm_csrf_token()
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        if (class_exists('UserRepository')) {
            UserRepository::startSession();
        } else {
            @session_start();
        }
    }
    if (empty($_SESSION['xm_csrf'])) {
        $_SESSION['xm_csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['xm_csrf'];
}

/**
 * 表单里的隐藏令牌字段（直接 echo 到 form 内）
 * @return string
 */
function xm_csrf_field()
{
    return '<input type="hidden" name="_csrf" value="' . xm_text(xm_csrf_token()) . '" />';
}

/**
 * 校验 POST 过来的令牌
 * @param  bool $auto 校验失败时是否自动输出提示并结束
 * @return bool
 */
function xm_csrf_check($auto = false)
{
    $sent = isset($_POST['_csrf']) ? (string)$_POST['_csrf'] : '';
    $saved = isset($_SESSION['xm_csrf']) ? (string)$_SESSION['xm_csrf'] : '';
    $ok = ($saved !== '' && $sent !== '' && hash_equals($saved, $sent));

    if (!$ok && $auto) {
        /* 用 403 而不是 419：419 是 Laravel 自定义码，Apache/Nginx 会当成 500
           处理，日志里看起来像程序崩溃。403 语义正确（拒绝执行）且各服务器都认。 */
        header('Content-Type: text/html; charset=utf-8', true, 403);
        echo '<div style="font-family:sans-serif;padding:40px;text-align:center">'
           . '<h2>页面已过期</h2><p>安全校验未通过，请返回上一页刷新后重新提交。</p>'
           . '<p><a href="javascript:history.back()">← 返回</a></p></div>';
        exit;
    }
    return $ok;
}

/* ============================================================================
 *  销售开关 / 商品联系信息（2026-11-02 新增）
 * ----------------------------------------------------------------------------
 *  规则（三级优先）：
 *    1. 后台「销售与二维码」里的全站销售开关关闭时，默认全部商品停售；
 *    2. 但单个商品若在编辑页勾了「单独开售」（xie_content.xm_sales_on = 1），
 *       这个商品照常显示价格、照常能下单；
 *    3. 全站开关开启时，所有商品都正常销售（单商品开关不起作用）。
 * ========================================================================== */

/**
 * 当前商品是否可以销售
 *
 * @param  array|null $goods 商品行（含 xm_sales_on）；null = 只判断全站开关
 * @return bool
 */
function xm_sales_on($goods = null)
{
    /* 没配置过也当开启：装完站不设置就能正常卖，不会"莫名其妙不能买" */
    $global = (string) xm_setting('site.sales_enabled', '1');

    if ($global !== '0') {
        return true;
    }

    return is_array($goods) && !empty($goods['xm_sales_on']);
}

/**
 * 商品作者 / 商户名
 * 优先取后台填的「作者名」，其次老字段 username（历史数据多为 Internet，视为空），
 * 最后回退成商品标题，保证详情页永远有字显示。
 *
 * @param  array $goods
 * @return string
 */
function xm_goods_author($goods)
{
    if (!is_array($goods)) {
        return '';
    }

    foreach (array('xm_author', 'username') as $f) {
        $v = isset($goods[$f]) ? trim((string) $goods[$f]) : '';
        if ($v !== '' && !in_array(strtolower($v), array('internet', 'admin', 'root'), true)) {
            return $v;
        }
    }

    return isset($goods['title']) ? trim((string) $goods['title']) : '';
}
