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
 *  admin/inc/init.php —— 管理后台「统一入口」
 * ----------------------------------------------------------------------------
 *  所有后台页面第一行都写：require_once __DIR__ . '/inc/init.php';（子目录用 ../inc）
 *  本文件按顺序做四件事：
 *      1. 加载网站统一启动文件 inc/bootstrap.php（数据库、配置、工具函数）
 *      2. 加载后台认证类 inc/AdminAuth.php
 *      3. 定义后台通用小函数（转义、跳转、提示消息、分页条、下拉选项…）
 *      4. 声明菜单结构（左侧边栏由它渲染，新增页面只需在这里加一行）
 *
 *  ★ 目录约定（便于维护）：
 *      admin/inc/      后台公共代码（本文件、布局模板）
 *      admin/assets/   后台专用样式与脚本（不影响前台）
 *      admin/sql/      数据库安装脚本
 *      admin/*.php     各功能页面，一页一个模块
 * ============================================================================
 */

/* 站点根目录（admin 的上一级） */
define('XM_ROOT', dirname(__DIR__, 2));

/* 1. 网站统一启动文件 */
require_once XM_ROOT . '/inc/bootstrap.php';

/* 2. 后台认证 / 权限 / 日志 */
require_once XM_ROOT . '/inc/AdminAuth.php';

/* 3. 后台页面不缓存（改完立刻看到效果，也避免退出后回退看到旧页面） */
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

/* 后台会话：统一 session 参数 */
AdminAuth::startSession();

/**
 * HTML 转义助手。
 * ★ 移植说明：等价于 guanligupiao/global.php 里的 h() 函数（原名 h），
 *   本后台沿用网站统一的 xm_text() 实现，另起短名 adm_h() 方便页面书写。
 */
function adm_h($val)
{
    return xm_text($val);
}

/* ---------------------------------------------------------------------------
 * 提示消息（Flash）：写完数据 → 跳转 → 目标页显示一条绿色/红色提示
 * ------------------------------------------------------------------------- */
function adm_flash_set($msg, $type = 'ok')
{
    $_SESSION['xm_admin_flash'] = array('msg' => (string)$msg, 'type' => $type === 'err' ? 'err' : 'ok');
}

function adm_flash_get()
{
    if (empty($_SESSION['xm_admin_flash'])) {
        return null;
    }
    $f = $_SESSION['xm_admin_flash'];
    unset($_SESSION['xm_admin_flash']);
    return $f;
}

/** 跳转并结束（后台内部跳转统一走这里，避免 header 重复） */
function adm_redirect($url, $msg = '', $type = 'ok')
{
    if ($msg !== '') {
        adm_flash_set($msg, $type);
    }
    header('Location: ' . $url);
    exit;
}

/** 取 POST/GET 字符串（自动 trim，过滤数组注入） */
function adm_input($key, $default = '', $from = 'post')
{
    $src = $from === 'get' ? $_GET : $_POST;
    if (!isset($src[$key]) || is_array($src[$key])) {
        return $default;
    }
    return trim((string)$src[$key]);
}

/** 取 POST/GET 整数 */
function adm_int($key, $default = 0, $from = 'post')
{
    $v = adm_input($key, '', $from);
    return $v === '' ? (int)$default : (int)$v;
}

/**
 * 页面权限守卫（2026-12-09）：登录 + 模块权限一次搞定。
 * 各业务页面把原来的 AdminAuth::requireLogin() 换成 adm_guard() 即可。
 * 自动用当前脚本文件名作为模块 key（如 goods.php）。
 */
function adm_guard()
{
    AdminAuth::requireLogin();
    $script = basename($_SERVER['SCRIPT_NAME'] ?? 'index.php');
    /* 只保护登记在册的模块；不在清单里的页面（如自定义页）放行 */
    if (array_key_exists($script, AdminAuth::adminModules())) {
        AdminAuth::requireModule($script);
    }
}

/**
 * 分页链接生成（保留当前查询参数，只替换 page）。
 * @param int    $page    当前页
 * @param int    $pages   总页数
 * @param array  $query   其它参数（关键字、筛选等）
 */
function adm_pager($page, $pages, array $query = array())
{
    if ($pages <= 1) {
        return '';
    }
    $page = max(1, (int)$page);
    $pages = max(1, (int)$pages);

    /* 显示窗口：当前页 ±2 */
    $start = max(1, $page - 2);
    $end   = min($pages, $page + 2);

    $url = function ($p) use ($query) {
        $query['page'] = $p;
        return '?' . http_build_query($query);
    };

    $html = '<nav class="adm-pager">';
    $html .= $page > 1
        ? '<a href="' . adm_h($url($page - 1)) . '">上一页</a>'
        : '<span class="is-disabled">上一页</span>';

    if ($start > 1) {
        $html .= '<a href="' . adm_h($url(1)) . '">1</a>';
        if ($start > 2) $html .= '<span class="is-dots">…</span>';
    }
    for ($i = $start; $i <= $end; $i++) {
        $html .= $i === $page
            ? '<span class="is-active">' . $i . '</span>'
            : '<a href="' . adm_h($url($i)) . '">' . $i . '</a>';
    }
    if ($end < $pages) {
        if ($end < $pages - 1) $html .= '<span class="is-dots">…</span>';
        $html .= '<a href="' . adm_h($url($pages)) . '">' . $pages . '</a>';
    }

    $html .= $page < $pages
        ? '<a href="' . adm_h($url($page + 1)) . '">下一页</a>'
        : '<span class="is-disabled">下一页</span>';
    $html .= '<span class="adm-pager-total">共 ' . $pages . ' 页</span>';
    $html .= '</nav>';

    return $html;
}

/** 状态徽标（订单 / 商品 / 用户共用） */
function adm_badge($text, $type = 'gray')
{
    return '<span class="adm-badge adm-badge--' . adm_h($type) . '">' . adm_h($text) . '</span>';
}

/**
 * 富文本（图文详情）安全过滤
 * ----------------------------------------------------------------------------
 * 详情页的 content 字段是「原样输出 HTML」的（后台编辑器产出的富文本），
 * 对管理员本身很方便，但有两个隐患：
 *   ① 管理员账号被盗 → 攻击者能往商品详情塞 <script>，形成存储型 XSS；
 *   ② 从别处复制来的 HTML 常带 <iframe>、onerror=… 之类的东西。
 * 所以入库前做一次清理：只删危险标签/属性，正常排版（p/div/img/table/style）全部保留。
 *
 * ★ 为什么用正则而不是 DOMDocument：本机 PHP 未启用 dom 扩展；
 *   这里的目标是「去掉明显的危险片段」而非完整 HTML 解析，正则足够且无依赖。
 *
 * @param  string $html
 * @return string
 */
function adm_clean_html($html)
{
    $html = (string)$html;
    if ($html === '') {
        return '';
    }

    /* 0. 先「保护」白名单视频播放器 iframe。
     *    编辑器启用 media 插件后，插视频会产生 <iframe src="…player.bilibili.com…">，
     *    而下面第 1 步会把所有 iframe 当危险标签删掉 —— 这里先把主流视频站的
     *    播放器换成占位符藏起来，等清理完再还原；其它来源的 iframe 仍然照删。
     *    白名单只认播放域名，避免被塞进任意站点的钓鱼页面。 */
    $keptIframes = array();
    $html = preg_replace_callback('#<iframe\b[^>]*>.*?</iframe>#is', function ($m) use (&$keptIframes) {
        if (!preg_match('#\bsrc\s*=\s*["\']?https?://(?:player\.bilibili\.com|v\.qq\.com|player\.youku\.com|player\.vimeo\.com|www\.youtube\.com|map\.baidu\.com|api\.map\.baidu\.com)/#i', $m[0])) {
            return '';
        }
        /* 白名单 iframe 自身也要洗一遍事件属性（占位符藏起来后不会再被第 2 步扫到） */
        $clean = preg_replace('#\son[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)#is', '', $m[0]);

        $key = '<!--XMKEEP' . count($keptIframes) . '-->';
        $keptIframes[$key] = $clean;
        return $key;
    }, $html);

    /* 1. 整段删除危险容器（连内容一起删） */
    $html = preg_replace('#<\s*(script|style|iframe|object|embed|form|link|meta|base)\b[^>]*>.*?<\s*/\s*\1\s*>#is', '', $html);
    /* 自闭合 / 未闭合的单个危险标签也删掉 */
    $html = preg_replace('#<\s*/?\s*(script|iframe|object|embed|form|link|meta|base)\b[^>]*>#is', '', $html);

    /* 2. 删除所有 on* 事件属性（onclick / onerror / onload …） */
    $html = preg_replace('#\son[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)#is', '', $html);

    /* 3. 删除 javascript: / vbscript: 协议（href / src / action 里常见） */
    $html = preg_replace('#(href|src|action)\s*=\s*("|\')?\s*(javascript|vbscript)\s*:#is', '$1="#" data-xm-blocked="', $html);

    /* 4. data: 只允许图片（data:image/…），其它（如 data:text/html）一律掐掉 */
    $html = preg_replace('#(href|src)\s*=\s*("|\')?data:(?!image/)[^"\'\s>]*#is', '$1="#" data-xm-blocked="', $html);

    /* 5. 还原第 0 步保护下来的视频播放器 */
    if (!empty($keptIframes)) {
        $html = str_replace(array_keys($keptIframes), array_values($keptIframes), $html);
    }

    return $html;
}

/* 3. 富文本编辑器封装（TinyMCE 7，替代旧系统的 KindEditor；
 *    提供 adm_editor() / adm_editor_normalize()，详见本目录 editor.php） */
require_once __DIR__ . '/editor.php';

/* 3.1 后台页面骨架（侧边栏 / 顶栏 / 内容区 + 提示条 / 分页等渲染函数） */
require_once __DIR__ . '/layout.php';

/* 4. 菜单结构
 * ---------------------------------------------------------------------------
 * 分组 → 子项。新增功能页只要往对应分组里加一行：
 *   'text' 菜单文字  'url' 页面地址  'icon' 图标  'tip' 悬停说明
 * 'super' => true 表示仅超级管理员可见（会在布局里自动过滤）
 * ------------------------------------------------------------------------- */
function adm_menu()
{
    /* 客服未读留言数：左侧菜单红点用（表还没建时返回 0，不影响后台打开） */
    $chatUnread = class_exists('ChatRepository') ? ChatRepository::adminUnreadCount() : 0;

    return array(
        array(
            'group' => '总览',
            'icon'  => '📊',
            'items' => array(
                array('text' => '仪表盘', 'url' => 'index.php', 'icon' => '🏠', 'tip' => '数据概览与快捷入口'),
            ),
        ),
        array(
            'group' => '首页与内容',
            'icon'  => '🎨',
            'items' => array(
                array('text' => '首屏 Banner', 'url' => 'banner.php', 'icon' => '🖼️', 'tip' => '文字、按钮、链接、皮肤、轮播、广告'),
                array('text' => '导航与分类', 'url' => 'categories.php', 'icon' => '🗂️', 'tip' => '一级分类/二级标签/顶部导航的增删改查与隐藏'),
                array('text' => '关于市集', 'url' => 'pages.php', 'icon' => '📄', 'tip' => 'new_infor 栏目内容增删改查'),
            ),
        ),
        array(
            'group' => '商品与交易',
            'icon'  => '📦',
            'items' => array(
                array('text' => '商品管理', 'url' => 'goods.php', 'icon' => '🧱', 'tip' => '价格、支付方式、虚拟下载、显示开关'),
                array('text' => '新增商品', 'url' => 'goods_add.php', 'icon' => '➕', 'tip' => '新建商品，自动生成唯一识别码'),
                array('text' => '订单管理', 'url' => 'orders.php', 'icon' => '🧾', 'tip' => '查看订单、标记付款、填写快递单号'),
                array('text' => '充值管理', 'url' => 'recharges.php', 'icon' => '💰', 'tip' => '金币充值单、人工核实到账'),
                array('text' => '充值统计', 'url' => 'recharge_stats.php', 'icon' => '📈', 'tip' => '按时间段 / 按月 / 按用户统计充值、金币与现金购买'),
                array('text' => '评价管理', 'url' => 'reviews.php', 'icon' => '✍️', 'tip' => '查看买家评价、商家回复、隐藏违规评价'),
                array('text' => '优惠券', 'url' => 'coupons.php', 'icon' => '🎫', 'tip' => '创建券批次、停用/启用、查看领取与核销'),
            ),
        ),
        array(
            'group' => '用户与客服',
            'icon'  => '👥',
            'items' => array(
                array('text' => '用户管理', 'url' => 'users.php', 'icon' => '👤', 'tip' => '搜索用户、调整金币、查看订单/收藏'),
                array('text' => '客服消息', 'url' => 'messages.php', 'icon' => '💬', 'tip' => '用户留言、回复、结束会话', 'badge' => $chatUnread),
                array('text' => '消息群发', 'url' => 'notices.php', 'icon' => '📢', 'tip' => '给单个 / 多个 / 全部用户发通知，可禁回复，带已读统计'),
                array('text' => '已删除会话', 'url' => 'messages.php?view=deleted', 'icon' => '🗑️', 'tip' => '用户从自己列表删掉的会话（记录仍保留）'),
                array('text' => '红包发放', 'url' => 'redpackets.php', 'icon' => '🧧', 'tip' => '给单个 / 多个 / 全部用户发金币，可设有效期与发放说明'),
            ),
        ),
        array(
            'group' => '系统设置',
            'icon'  => '⚙️',
            'items' => array(
                array('text' => '站点设置', 'url' => 'settings.php', 'icon' => '🛠️', 'tip' => '站点名称、注册送币、每页条数、版权备案'),
                array('text' => '收款渠道配置', 'url' => 'pay_config.php', 'icon' => '💳', 'tip' => '在线填写商户号/密钥（需开通码），各渠道配置状态'),
                array('text' => '皮肤与升级包', 'url' => 'upgrade.php', 'icon' => '🎨', 'tip' => '上传官方皮肤/升级包自助更新（需开通码）'),
                array('text' => '数据备份', 'url' => 'backups.php', 'icon' => '📦', 'tip' => '立即备份 / 下载 / 删除，支持每日自动备份'),
                array('text' => '邮件通知', 'url' => 'mail.php', 'icon' => '✉️', 'tip' => 'SMTP 状态、发送测试邮件、查看发信日志'),
                array('text' => '管理员账号', 'url' => 'admins.php', 'icon' => '🔑', 'tip' => '新增/停用管理员、重置密码', 'super' => true),
                array('text' => '开通码授权', 'url' => 'license.php', 'icon' => '🔓', 'tip' => '激活官方开通码，解锁邮箱验证/在线收款/皮肤升级等增值功能', 'super' => true),
                array('text' => '操作日志', 'url' => 'logs.php', 'icon' => '📝', 'tip' => '谁在什么时间改了什么', 'super' => true),
            ),
        ),
    );
}
