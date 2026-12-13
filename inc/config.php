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
 *  inc/config.php —— 首页「展示层」配置（改首页内容/数量/图片/链接，只改这里）
 * ----------------------------------------------------------------------------
 *  ★ 本文件只放「配置、开关、字段映射」，不写任何 HTML，也不写任何 SQL。
 *  ★ 目标：以后调整首页展示效果时，只动这个文件，不用碰 index.php 的页面结构，
 *    从而避免误改页面样式（样式全部在 css/index.css）。
 *
 *  被谁引用：inc/bootstrap.php → 自动加载，页面无需单独 require。
 * ============================================================================
 */

/* 防止被浏览器直接访问 */
if (!defined('XM_INC')) {
    exit('Access Denied');
}

/* ==========================================================================
   一、首页「今日特惠 / 产品展示区」配置
   --------------------------------------------------------------------------
   limit          不带分页时取几条（现在首页/分类页都走分页，
                  实际生效的是下面「一之二」的 $xm_page_cfg['size']；
                  一排几个由 css/index.css 的 --ps-cols 控制）
   title_limit    标题最多几个字，超出自动加"…"；填 0 表示不截断
   tags_limit     每张卡片最多显示几个标签（标签来自 keywords 字段，按逗号拆分）
   tags_exclude   需要剔除的标签词（keywords 里混有地区/地址时用，精确匹配）
   tags_max_len   单个标签最多几个字，超长的自动剔除（长句多半是地址，不是卖点）
   price_symbol   价格前缀，默认 "¥"；想显示成"人气 23"就把它改成 "人气 "；
                  不需要前缀就改成 ""
   price_empty    价格为空时显示的文字（如"面议"）
   img_dir        商品图片所在目录（相对站点根目录），数据库里 new_showpic 只存文件名
   placeholder    图片缺失时的占位图配置（图标轮播数组 + 背景色轮播数组）
   detail_rules   详情页 URL 规则：{code} 替换为 new_code，{type} 替换为 type。
                  数组键为内容的 type 值；'_default' 为兜底规则。
   ========================================================================== */
$xm_showcase_cfg = array(
    'limit'        => 6,
    'title_limit'  => 24,
    'tags_limit'   => 3,
    'tags_exclude' => array('陕西', '西安'),
    'tags_max_len' => 8,
    'price_symbol' => '¥',
    'price_empty'  => '面议',
    'img_dir'      => 'img/',
    'detail_rules' => array(
        '_default' => 'goods.php?code={code}',   /* 商品详情页（本站新页面） */
        13         => 'goods.php?code={code}',
    ),
    'placeholder'  => array(
        'icons' => array('🪵', '🔩', '🚿', '🧰', '💡', '🚪', '🧱', '🛠️', '🚽', '🪑', '🧹', '🌿', '📐'),
        'bgs'   => array('#FDEBD0', '#E8F0FE', '#E6F4F1', '#E9F7E6', '#FEF6D8', '#F3EAF8'),
    ),
);

/* ==========================================================================
   一之二、分页配置
   --------------------------------------------------------------------------
   size      每页显示几条（首页、分类页、下滑加载每次加载几条，都用它）
             一排 --ps-cols（默认 6）个，18 条 = 3 排，按排数的倍数改最整齐
   ★ 用「点击翻页」还是「下滑加载」不在这里改 —— 开关在 global.php：
       define('XM_PAGE_MODE', 'classic');    // 点击翻页（page.class.php + css/fenye.css）
       define('XM_PAGE_MODE', 'infinite');   // 下滑自动加载（inc/ajax_products.php）
   ========================================================================== */
$xm_page_cfg = array(
    'size' => 30,
);

/* ==========================================================================
   一之三、区块标题与顶部导航
   --------------------------------------------------------------------------
   $xm_default_title  首页商品区标题（默认"每日热销"）
                      ★ 进入分类页后，这个位置会自动换成当前分类名
                        （如"五金装饰/门锁"），逻辑在 catalog.php，不用手动改
   $xm_nav_links      顶部导航的快捷入口（文字 + 链接）
   ========================================================================== */
$xm_default_title = '每日热销';

$xm_nav_links = array(
    array('text' => '五金', 'url' => 'catalog.php?mulu=8'),
    array('text' => '板材', 'url' => 'catalog.php?mulu=1'),
    array('text' => '卫浴', 'url' => 'catalog.php?mulu=11'),
    array('text' => '避坑', 'url' => 'catalog.php?mulu=54'),
);

/* ==========================================================================
   二、数据库字段 → 页面展示字段 的映射
   --------------------------------------------------------------------------
   说明：本表(xie_content)存的是「商户/商品」信息，没有独立的售价、销量字段，
        所以这里用现有字段做等价映射。以后表里若新增了真实的价格 / 销量字段，
        只需把右边改成新字段名即可，页面模板不用动。
   --------------------------------------------------------------------------
   name     卡片标题      ← title        （商户/商品名称）
   tags     标签行        ← keywords     （经营品类，按逗号拆分）
   price    价格整数部分  ← xie_numbers  （本表语义：推荐值 / 在售数量，暂无真实价格）
   sales    右侧销量文字  ← star1        （星级 1~5，渲染成 ★★★ 这种形式）
   image    图片文件名    ← new_showpic  （配合上面的 img_dir 拼出完整路径）
   code     详情页识别码  ← new_code
   ========================================================================== */
$xm_field_map = array(
    'name'  => 'title',
    'tags'  => 'keywords',
    'price' => 'xie_numbers',
    'sales' => 'star1',
    'image' => 'new_showpic',
    'code'  => 'new_code',
);

/* ==========================================================================
   三、顶部分类菜单（MegaMenu）配置
   --------------------------------------------------------------------------
   icons           一级分类前面的图标（按分类出现顺序依次取用，用完循环取最后一个）
   url_map         分类 ID 加密串 → 列表页文件名的映射。
                   正常情况下直接用数据表 xie_type.xie_sec 字段生成 URL；
                   只有 xie_sec 为空时才用这张表兜底（键为 encode(xie_id) 的结果）。
   ========================================================================== */
$xm_category_cfg = array(
    'icons'   => array(1 => '', 2 => '🚽', 3 => '🧱', 4 => '🚪', 5 => '💡', 6 => '🛠️',
                       7 => '🪑', 8 => '🧰', 9 => '🚿', 10 => '🧹', 11 => '🌿', 12 => '📐', 13 => '🔩'),
    'url_map' => array(
        "MmQeabdedfiabdedfe" => "index", "Mmgeabdedfiabdedfe" => "index", "Mmweabdedfiabdedfe" => "index",
        "NmAeabdedfiabdedfe" => "index", "NmQeabdedfiabdedfe" => "index", "Nmgeabdedfiabdedfe" => "index",
        "Nmweabdedfiabdedfe" => "index", "OmAeabdedfiabdedfe" => "index", "OmQeabdedfiabdedfe" => "index",
        "MmTeAiabdedfe"      => "index", "MmTeEiabdedfe"      => "index", "MmTeIiabdedfe"      => "index",
        "MmTeMiabdedfe"      => "index",
    ),
);

/* ==========================================================================
   四、首屏 Banner（新版，皮肤机制）
   --------------------------------------------------------------------------
   ★ 控制 Banner 全部在这里改，页面文件不用动：

   enabled      true = 显示 Banner；false = 隐藏
   style        皮肤名 = css/banner/ 下的文件名（不含 skin- 前缀和 .css）：
                  'gradient'  深蓝商务风（css/banner/skin-gradient.css）
                  'orange'    橙红活力风（css/banner/skin-orange.css）
                  'carousel'  门户轮播风：轮播图 + 广告图×2 + 登录卡
                              （css/banner/skin-carousel.css，需配置下方 slides/ads）
                  'magazine'  杂志卡片风（css/banner/skin-magazine.css）
                  ''（空串）  不显示（等效 enabled = false）
                以后想加新皮肤：往 css/banner/ 放一个 skin-xxx.css，这里填 'xxx'。
   title / subtitle / badge  左侧文案
   buttons      左侧按钮数组（primary = 实心主按钮，否则描边按钮）
   stats        左侧数据数组（num / label），不需要就给空数组 array()
   user_*       右侧登录卡片文案与链接
   slides       轮播图（仅 carousel 皮肤用）：title/sub/url；
                img 留空则用 bg 渐变 + 装饰图标占位，填路径（如 'img/b1.jpg'）显示真图
   ads          广告图（仅 carousel 皮肤用）：title/text/url，同上
   ========================================================================== */
$xm_banner_cfg = array(
    'enabled'   => true,
    'style'     => 'magazine',        // ★ 换风格只改这里：'gradient' / 'orange' / 'carousel' / 'magazine' / ''
    'badge'     => '西美市集 · 建材严选',
    'title'     => '西安装修选材 · 避坑指南',
    'subtitle'  => '一站式解决装修选材难题，商家口碑透明可查，省钱又省心',
    'buttons'   => array(
        array('text' => '立即逛市集', 'url' => 'catalog.php', 'primary' => true),
        array('text' => '查看避坑指南', 'url' => 'catalog.php?mulu=54', 'primary' => false),
    ),
    'stats'     => array(
        array('num' => '1000+', 'label' => '入驻商户'),
        array('num' => '13',    'label' => '建材品类'),
        array('num' => '24h',   'label' => '口碑更新'),
    ),
    'user_hello' => 'Hi，欢迎来到西美市集',
    'user_tip'   => '登录后享专属选材服务',
    'login_url'    => 'user/login.php',
    'register_url' => 'user/register.php',
    'user_links' => array(
        array('icon' => '📋', 'text' => '我的订单', 'url' => 'user/index.php?tab=bought'),  // 关联用户后台「已购买」
        array('icon' => '❤️', 'text' => '我的收藏', 'url' => 'user/index.php?tab=fav'),    // 关联用户后台「我的收藏」
        array('icon' => '🎁', 'text' => '领红包',   'url' => 'user/gift.php'),                    // 我的红包（管理员发放后领取）
        array('icon' => '✉️', 'text' => '消息中心', 'url' => 'user/service.php', 'badge' => 'unread'),  // 消息中心（客服/通知/好友），badge=未读红色数字
        array('icon' => '👥', 'text' => '市集好友', 'url' => 'user/friends.php'),                       // 好友（申请/聊天/删除）
        array('icon' => '🧭', 'text' => '集市茶馆', 'url' => 'catalog.php?mulu=54'),       // 原「选材指南」改名
        array('icon' => 'ℹ️', 'text' => '关于市集', 'url' => 'about.php'),
    ),
    'slides' => array(
        array('title' => '西美市集 · 建材一站购齐', 'sub' => '13 大品类 · 1000+ 口碑商户',
              'url' => 'catalog.php', 'img' => '', 'bg' => 'linear-gradient(120deg,#FF7A2E,#E63F00)'),
        array('title' => '装修选材避坑指南', 'sub' => '过来人的经验，帮你省下真金白银',
              'url' => 'catalog.php?mulu=54', 'img' => '', 'bg' => 'linear-gradient(120deg,#2C3E50,#1A252F)'),
        array('title' => '本月严选好物榜', 'sub' => '按口碑排序，闭眼跟着买',
              'url' => 'catalog.php', 'img' => '', 'bg' => 'linear-gradient(120deg,#2F6CC8,#1B3F76)'),
    ),
    'ads' => array(
        array('title' => '新人专享 · 领红包', 'text' => '注册即领选材补贴',
              'url' => 'register.php', 'img' => '', 'bg' => 'linear-gradient(135deg,#FF5000,#FF8A50)'),
        array('title' => '商户入驻通道', 'text' => '免费开店，接单更轻松',
              'url' => '#', 'img' => '', 'bg' => 'linear-gradient(135deg,#1E2A3A,#42566E)'),
    ),
);

/* —— 旧版极简 Banner（已由上面的皮肤机制取代，保留开关以便随时切回） ——
   要切回旧版：$xm_banner_cfg['enabled'] = false; 同时把下面改成 true */
$xm_hero_enabled  = false;   // true = 显示旧版极简 Banner；false = 隐藏
$xm_hero_title    = '西安装修选材 · 避坑指南';
$xm_hero_subtitle = '一站式解决装修选材难题，省钱又省心';

/* ==========================================================================
   五、降级开关（数据库连不上时的兜底）
   --------------------------------------------------------------------------
   fallback_enabled  数据库异常时是否在页面上显示一行提示文字（false = 完全静默，
                     页面照常渲染，只是没有商品数据，不会破坏样式）
   ========================================================================== */
$xm_fallback_enabled = false;

/* ==========================================================================
   六、商品详情与交易（goods.php / 购买流程）
   --------------------------------------------------------------------------
   register_coins  新用户注册赠送金币数
   cash_pay_mode   现金收款渠道默认值：demo/wechat_qr/wechat_official/alipay/epay
                   （渠道凭据在 pay/config.php，后台设置页可随时切换）
   download_rules  虚拟商品「下载详情」弹窗底部的提示文字
   ========================================================================== */
$xm_goods_cfg = array(
    'register_coins'  => 20.00,             /* 注册送金币 */
    'cash_pay_mode'   => 'demo',            /* 现金收款渠道：demo/wechat_qr/wechat_official/alipay/epay
                                               ★ 渠道凭据在 pay/config.php；后台可随时切换（此值只是默认值） */
    'download_rules'  => array(
        '①禁止直接使用本站下载链接去外站分享',
        '②禁止将下载内容简单转存后去外站分享',
        '③重要！不要在网盘内直接解压，下载到本地再解压',
    ),
);

/* ==========================================================================
   七、邮件（SMTP）配置 —— 已迁到独立文件
   --------------------------------------------------------------------------
   ★ 现在邮件配置只放在 inc/mail_config.php 一个文件里（含详细注释），
     不再读数据库 mailsss 表，也不在这个文件里重复定义。
   ★ 要换发件邮箱 / 授权码 / 端口：改 inc/mail_config.php。
   ★ 为什么拆出去：邮件密码属于服务器级密钥，单独一个文件更好维护、
     也避免和商品/订单配置混在一起被误改。
   ========================================================================== */
require_once __DIR__ . '/mail_config.php';
