<?php

/**
 * ============================================================================
 *  版权所有 (c) amulet365
 *  联系邮箱：706306221@qq.com
 *  未经授权，不得复制、传播或用于商业用途。
 * ============================================================================
 *  install/sql/seed_settings.php —— 【用户安装版 V2.0.1】预置站点配置
 * ----------------------------------------------------------------------------
 *  安装向导在安装完成后写入两份初始配置，用户可在后台自行修改：
 *    · site   ：站点名称/标语/页脚标语/顶部导航菜单/字体样式/备案等
 *    · banner ：首页 Banner 全部内容（文字、按钮、幻灯片、广告位）
 *  这里只保留"展示型"配置，不含任何 SMTP / 支付密钥 / 授权 / 测试数据。
 *  返回：array('site' => array(...), 'banner' => array(...))
 * ============================================================================
 */

return array(

    /* ---------- 站点配置（后台「基础设置」可改） ---------- */
    'site' => array(
        'site_name'      => '西美市集',
        'slogan'         => '市集小品尽在西美',
        'footer_tagline' => '商户口碑透明可查，装修选材不踩坑。',
        'logo'           => '',
        'logo_width'     => '0',
        'favicon'        => '',
        'site_full_name' => '',
        'service_phone'  => '',
        'service_wechat' => '',
        'service_qq'     => '',
        'service_email'  => '',
        'service_hours'  => '工作日 9:00 - 18:00',
        'address'        => '',
        'copyright'      => '',
        'icp'            => '',
        'police_icp'     => '',
        'seo_title'      => '',
        'seo_keywords'   => '',
        'seo_desc'       => '',
        'register_coins' => 5,
        'page_size'      => 30,
        'default_title'  => '每日热销',
        'cash_pay_mode'  => 'demo',
        'demo_pay_enabled' => '1',   // 演示收银台开关：1=开启（上线后建议在后台关闭）
        /* 顶部文字导航（用户可自行修改，见「导航与分类管理」） */
        'nav_links'      => array(
            array('text' => '五金', 'url' => 'catalog.php?mulu=8'),
            array('text' => '板材', 'url' => 'catalog.php?mulu=1'),
            array('text' => '卫浴', 'url' => 'catalog.php?mulu=11'),
            array('text' => '避坑', 'url' => 'catalog.php?mulu=54'),
        ),
        'show_cat_menu'   => '1',
        'nav_font_color'  => '',
        'nav_font_bold'   => '1',
        'nav_font_italic' => '0',
        'nav_font_family' => 'sourcehan',
        'sales_enabled'   => '1',
        'qr_enabled'      => '1',
        'qr_base'         => '',
    ),

    /* ---------- 首页 Banner（后台「首屏 Banner」可改） ---------- */
    'banner' => array(
        'enabled'   => true,
        'style'     => 'magazine',
        'badge'     => '寻好品 · 逛西美',
        'title'     => '杂物小品 · 尽在西美',
        'subtitle'  => '汇集各色零散资源与趣味小品，发现不一样的好东西',
        'buttons'   => array(
            array('text' => '立即逛市集', 'url' => 'catalog.php', 'primary' => true),
            array('text' => '查看避坑指南', 'url' => 'catalog.php?mulu=54', 'primary' => false),
            array('text' => '最新消息', 'url' => '', 'primary' => false),
        ),
        'stats'     => array(
            array('num' => '1000+', 'label' => '入驻商户'),
            array('num' => '13', 'label' => '建材品类'),
            array('num' => '24h', 'label' => '口碑更新'),
        ),
        'user_hello'  => 'Hi，欢迎来到西美市集',
        'user_tip'    => '登录后开启西美之旅',
        'login_url'   => 'user/login.php',
        'register_url'=> 'user/register.php',
        'user_links'  => array(
            array('icon' => '📋', 'text' => '我的订单', 'url' => 'user/index.php?tab=bought'),
            array('icon' => '❤️', 'text' => '我的收藏', 'url' => 'user/index.php?tab=fav'),
            array('icon' => '🎁', 'text' => '领红包', 'url' => 'user/gift.php'),
            array('icon' => '✉️', 'text' => '消息中心', 'url' => 'user/service.php'),
            array('icon' => '👥', 'text' => '市集好友', 'url' => 'user/friends.php'),
            array('icon' => '🧭', 'text' => '集市茶馆', 'url' => 'catalog.php?mulu=54'),
            array('icon' => 'ℹ️', 'text' => '关于市集', 'url' => 'about.php'),
        ),
        'slides'    => array(
            array('title' => '西美市集 ·资源汇聚', 'sub' => '13 大品类 · 1000+ 口碑商户', 'url' => 'catalog.php', 'img' => '', 'bg' => 'linear-gradient(120deg,#FF7A2E,#E63F00)'),
            array('title' => '避坑指南', 'sub' => '过来人的经验，帮你省下真金白银', 'url' => 'catalog.php?mulu=54', 'img' => '', 'bg' => 'linear-gradient(120deg,#2C3E50,#1A252F)'),
            array('title' => '严选好物榜', 'sub' => '按口碑排序，闭眼跟着买', 'url' => 'catalog.php', 'img' => '', 'bg' => 'linear-gradient(120deg,#2F6CC8,#1B3F76)'),
        ),
        'ads'       => array(
            array('title' => '新人专享 · 领红包', 'text' => '注册即领选材补贴', 'url' => 'register.php', 'img' => '', 'bg' => 'linear-gradient(135deg,#FF5000,#FF8A50)'),
            array('title' => '商户入驻通道', 'text' => '免费开店，接单更轻松', 'url' => '#', 'img' => '', 'bg' => 'linear-gradient(135deg,#1E2A3A,#42566E)'),
        ),
    ),
);
