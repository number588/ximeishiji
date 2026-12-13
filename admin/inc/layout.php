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
 *  admin/inc/layout.php —— 后台页面骨架（侧边栏 + 顶栏 + 内容区 + 页脚）
 * ----------------------------------------------------------------------------
 *  用法（每个后台页面只需两行包起来）：
 *      adm_page_start('首屏 Banner', 'banner.php', '说明文字', '右侧按钮HTML');
 *      ... 页面内容 ...
 *      adm_page_end();
 *
 *  说明：
 *    - 侧边栏菜单来自 init.php 的 adm_menu()，新增页面只需改那一处；
 *    - 当前页面高亮：用 $active 与菜单里的 url 比对；
 *    - 「操作说明」提示条：页面里调用 adm_note('文字') 即可，统一样式。
 *    - 布局结构参考了旧后台 guanligupiao/menu.php 的「分组 + 子项」两层级导航
 *      （旧版是 frameset 左侧菜单 + iframe 右侧内容），本版改成现代单页布局，
 *      但保留了同样的分组逻辑，方便你按老习惯找功能。
 * ============================================================================
 */

if (!defined('XM_INC')) {
    exit('Access Denied');
}

/**
 * 安全版「取首字符」（服务器没有 mbstring，中文首字要按 UTF-8 切）。
 * ★ 本站环境未启用 mbstring 扩展，不能直接用 mb_substr。
 */
if (!function_exists('mb_substr_safe')) {
    function mb_substr_safe($str, $start = 0, $len = 1)
    {
        $chars = preg_split('//u', (string)$str, -1, PREG_SPLIT_NO_EMPTY);
        if (!$chars) {
            return '';
        }
        return implode('', array_slice($chars, (int)$start, (int)$len));
    }
}

/**
 * 页面开始：输出 <html>…侧边栏…顶栏…内容区开头
 *
 * @param string $title   页面标题（浏览器标题 + 页面大标题）
 * @param string $active  当前菜单标识（一般传本页文件名，如 'banner.php'）
 * @param string $desc    标题下的一行说明
 * @param string $actions 标题右侧的操作按钮 HTML（可空）
 */
function adm_page_start($title, $active = '', $desc = '', $actions = '')
{
    $me     = AdminAuth::user();
    $menus  = adm_menu();
    $flash  = adm_flash_get();
    $site   = xm_setting('site_name', '西美市集');
    ?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo adm_h($title); ?> · <?php echo adm_h($site); ?>管理后台</title>
<link rel="stylesheet" href="assets/css/admin.css">
</head>
<body>
<div class="adm-shell">

    <!-- ══════════════ 左侧边栏 ══════════════ -->
    <aside class="adm-side" id="admSide">
        <div class="adm-brand">
            <span class="adm-brand-logo">西</span>
            <div class="adm-brand-txt">
                <strong><?php echo adm_h($site); ?></strong>
                <small>管理后台 V2.0.1</small>
            </div>
        </div>

        <nav class="adm-nav">
            <?php foreach ($menus as $group):
                /* 过滤：① 仅超管可见的菜单项 ② 按模块权限(can)过滤（2026-12-09） */
                $items = array();
                foreach ($group['items'] as $it) {
                    if (!empty($it['super']) && !AdminAuth::isSuper()) {
                        continue;
                    }
                    /* 模块级权限：非超管只看到自己被授权的页面 */
                    if (!AdminAuth::can($it['url'])) {
                        continue;
                    }
                    $items[] = $it;
                }
                if (empty($items)) {
                    continue;
                }
                ?>
                <div class="adm-nav-group">
                    <p class="adm-nav-title"><span><?php echo $group['icon']; ?></span><?php echo adm_h($group['group']); ?></p>
                    <ul class="adm-nav-list">
                        <?php foreach ($items as $it): ?>
                            <li>
                                <a class="adm-nav-link<?php echo $it['url'] === $active ? ' is-active' : ''; ?>"
                                   href="<?php echo adm_h($it['url']); ?>"
                                   title="<?php echo adm_h($it['tip'] ?? ''); ?>">
                                    <span class="adm-nav-ico"><?php echo $it['icon']; ?></span>
                                    <span><?php echo adm_h($it['text']); ?></span>
                                    <?php if (!empty($it['badge'])): ?>
                                        <span class="adm-nav-badge"><?php echo (int)$it['badge'] > 99 ? '99+' : (int)$it['badge']; ?></span>
                                    <?php endif; ?>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endforeach; ?>
        </nav>

        <div class="adm-side-foot">
            <a href="../index.php" target="_blank" rel="noopener">🌐 查看网站</a>
            <a href="logout.php" class="adm-logout" onclick="return confirm('确定退出管理后台？');">🚪 退出</a>
        </div>
    </aside>

    <!-- ══════════════ 右侧主区 ══════════════ -->
    <div class="adm-main">
        <header class="adm-topbar">
            <button type="button" class="adm-menu-btn" id="admMenuBtn" aria-label="展开菜单">☰</button>
            <div class="adm-crumb">
                <a href="index.php">管理后台</a>
                <span>/</span>
                <em><?php echo adm_h($title); ?></em>
            </div>
            <div class="adm-topbar-right">
                <?php
                /* 显示名：real_name 优先，空则用账号名。
                   ★ 兜底：如果数据库里的 real_name 是乱码（不是合法 UTF-8，
                     例如旧数据用 GBK 控制台导进去的），就退回显示账号名，
                     避免顶栏出现「超级管理�」这种方块字。 */
                $meName = (string)($me['real_name'] ?? '');
                if ($meName === '' || !preg_match('//u', $meName)) {
                    $meName = (string)($me['username'] ?? 'admin');
                }
                ?>
                <span class="adm-user">
                    <span class="adm-user-avatar"><?php echo adm_h(mb_substr_safe($meName, 0, 1)); ?></span>
                    <span class="adm-user-name"><?php echo adm_h($meName); ?>
                        <small><?php echo $me['role'] === 'admin' ? '超级管理员' : '内容管理员'; ?></small>
                    </span>
                </span>
            </div>
        </header>

        <main class="adm-content">
            <div class="adm-page-head">
                <div>
                    <h1><?php echo adm_h($title); ?></h1>
                    <?php if ($desc !== ''): ?><p class="adm-page-desc"><?php echo $desc; ?></p><?php endif; ?>
                </div>
                <?php if ($actions !== ''): ?><div class="adm-page-actions"><?php echo $actions; ?></div><?php endif; ?>
            </div>

            <?php if ($flash): ?>
                <div class="adm-flash adm-flash--<?php echo $flash['type'] === 'err' ? 'err' : 'ok'; ?>">
                    <?php echo $flash['type'] === 'err' ? '⚠️' : '✅'; ?> <?php echo adm_h($flash['msg']); ?>
                </div>
            <?php endif; ?>
    <?php
}

/** 页面结束：关闭容器 + 脚本 */
function adm_page_end()
{
    ?>
        </main>
        <footer class="adm-foot">
            <span><?php echo adm_h(xm_setting('site_name', '西美市集')); ?> 管理后台 · 建议使用 Chrome / Edge 浏览器 · 修改内容后前台刷新即可看到</span>
        </footer>
    </div>
</div>
<script src="assets/js/admin.js"></script>
</body>
</html>
    <?php
}

/**
 * 操作说明提示条（蓝色信息框）。
 * 用法：adm_note('这里的文字会显示在页面上，用来提示操作方式。');
 */
function adm_note($text, $type = 'info')
{
    $icon = $type === 'warn' ? '⚠️' : ($type === 'tip' ? '💡' : 'ℹ️');
    echo '<div class="adm-note adm-note--' . adm_h($type) . '"><span class="adm-note-ico">' . $icon . '</span><div>' . $text . '</div></div>';
}
