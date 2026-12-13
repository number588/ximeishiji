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
 *  inc/bootstrap.php —— 统一入口（页面只需要 require 这一个文件）
 * ----------------------------------------------------------------------------
 *  加载顺序（有依赖关系，不要调换）：
 *     1. global.php       数据库连接 + 全站变量（原有文件，未改动）
 *     2. zz_cracker.php   encode/decode 加密工具（原有文件，未改动）
 *     3. config.php       首页展示配置（数量、字段映射、图片目录、链接规则…）
 *     4. helpers.php      通用小工具函数
 *     5. ShowcaseRepository.php   商品流数据查询（首页 + 分类页共用）
 *     6. CategoryRepository.php   顶部分类菜单数据查询
 *     7. Pager.php        分页渲染器（经典翻页 / 下滑加载，开关在 global.php）
 *     8. tpl_header.php        公共头部模板函数
 *     9. tpl_product_card.php  商品卡模板函数（唯一来源，三处共用）
 *    10. tpl_showcase.php      商品展示区模板函数（含分页区）
 *
 *  ★ 页面里怎么用（index.php / catalog.php 顶部就这几行）：
 *        require_once __DIR__ . '/inc/bootstrap.php';
 *        $all_first_categories = CategoryRepository::fetchMenuTree();
 *        $products  = ShowcaseRepository::fetchPaged($filters, $page, $size);
 *        $pagerHtml = Pager::render($total, $page, $size, $url, $filters);
 *        xm_render_header($all_first_categories);
 *        xm_render_showcase($products, $title, $moreUrl, $pagerHtml);
 * ============================================================================
 */

/* 标记：允许 inc 目录下的文件被加载（防止被浏览器直接访问） */
define('XM_INC', true);

/* 站点根目录绝对路径（admin/inc/init.php 也会定义，加防重定义保护） */
if (!defined('XM_ROOT')) {
    define('XM_ROOT', dirname(__DIR__));
}

$inc_dir = __DIR__ . '/';

/* 0. 官方平台导航完整性校验（★ 防篡改：删除/修改官方导航会导致全站停机）
       inc/official.php 定义了写死的官方入口与哨兵值；
       本段在任何页面加载初期执行，一旦发现常量缺失/被改，立即停机并提示恢复方法。 */
require_once $inc_dir . 'official.php';
if (!defined('XM_OFFICIAL_URL') || !defined('XM_OFFICIAL_TEXT') || !defined('XM_OFFICIAL_SENTINEL')
    || XM_OFFICIAL_URL !== 'http://www.ximeishiji.com/'
    || XM_OFFICIAL_SENTINEL !== 'xm-official-8f3a2c91d7e64b05a9c2') {
    http_response_code(500);
    header('Content-Type: text/html; charset=utf-8');
    die('<!doctype html><meta charset="utf-8"><title>程序完整性校验失败</title>'
      . '<div style="max-width:620px;margin:80px auto;font:15px/1.9 -apple-system,Segoe UI,微软雅黑,sans-serif;color:#1e2a3a">'
      . '<h1 style="font-size:21px;color:#d64541">⚠️ 程序完整性校验失败</h1>'
      . '<p>检测到官方平台导航配置（<code>inc/official.php</code>）被删除或篡改，为保护程序完整性，已停止运行。</p>'
      . '<p><b>恢复方法：</b>用原始备份还原 <code>inc/official.php</code> 文件即可，数据库和业务数据均未受影响。</p>'
      . '<p style="color:#8a99a8;font-size:13px">官方平台地址：<code>http://www.ximeishiji.com/</code>　联系：706306221@qq.com</p>'
      . '</div>');
}

/* 1~2. 站点基础环境（数据库连接、加密函数） */
require_once dirname(__DIR__) . '/global.php';
require_once dirname(__DIR__) . '/zz_cracker.php';

/* 3~4. 配置 + 工具函数 */
require_once $inc_dir . 'config.php';
require_once $inc_dir . 'helpers.php';

/* 4.5 后台可改的配置（xm_setting 表）→ 覆盖上面 config.php 的默认值
       ★ 顺序很重要：必须在 config.php 之后、模板加载之前执行，
         这样首页 Banner、注册送币、每页条数等全部以后台设置为准。
       ★ 没跑过 admin/sql/install.sql（表不存在）时自动跳过，不影响网站运行。 */
require_once $inc_dir . 'SettingRepository.php';
SettingRepository::applyOverrides();

/* 5~6. 数据查询类 */
require_once $inc_dir . 'ShowcaseRepository.php';
require_once $inc_dir . 'CategoryRepository.php';
require_once $inc_dir . 'GoodsRepository.php';    /* 商品详情（goods.php / admin） */
require_once $inc_dir . 'LoginThrottle.php';      /* 登录失败限速（防爆破，服务器侧计数） */
require_once $inc_dir . 'UserRepository.php';     /* 用户账户（news_user_vip_2） */
require_once $inc_dir . 'OrderRepository.php';    /* 订单 */
require_once $inc_dir . 'ReviewRepository.php';   /* 商品评价（2026-10-30 新增） */
require_once $inc_dir . 'CouponRepository.php';   /* 优惠券（2026-10-30 新增） */
require_once $inc_dir . 'BackupRepository.php';   /* 数据库备份（2026-10-30 新增） */
require_once $inc_dir . 'Mailer.php';             /* SMTP 邮件发送 */
require_once $inc_dir . 'EmailCodeRepository.php';/* 邮箱验证码 */
require_once $inc_dir . 'Captcha.php';            /* 图形验证码（SVG，无 GD 依赖） */
require_once $inc_dir . 'ChatRepository.php';     /* 客服留言（会话 / 消息 / 已读未读） */
require_once $inc_dir . 'RedPacketRepository.php';/* 红包（管理员发放 → 用户领取） */
require_once $inc_dir . 'FriendRepository.php';  /* 好友关系（申请/通过/删除） */
require_once $inc_dir . 'GoodsQr.php';            /* 商品二维码（2026-11-02 新增，本地生成） */
require_once $inc_dir . 'AddressRepository.php';  /* 用户收货地址（2026-12-06 新增，最多 5 条） */
require_once $inc_dir . 'License.php';            /* 开通码授权 / 功能门控（2026-12-06 新增） */

/* 7. 分页渲染器（依赖 page.class.php，只在经典翻页模式下才会真的加载它） */
require_once $inc_dir . 'Pager.php';

/* 8~10. 页面模板函数（只定义函数，加载时不输出任何 HTML） */
require_once $inc_dir . 'tpl_header.php';
require_once $inc_dir . 'tpl_footer.php';         /* 公共页脚 */
require_once $inc_dir . 'tpl_product_card.php';
require_once $inc_dir . 'tpl_showcase.php';

/* 11. 在线支付模块（pay/ 多渠道收款，渠道工厂 + HTTP 助手；
       只加载类定义不产生任何输出，页面用到时走 PayFactory::make()） */
require_once dirname($inc_dir) . '/pay/PayDriverInterface.php';
require_once dirname($inc_dir) . '/pay/PayFactory.php';

/* 12. 每日自动备份触发器（搭车式 cron，2026-10-30 新增）：
       后台「数据备份」页可开启并设定时间；正常访问只做毫秒级的
       「读配置+比对日期」，到点未备份的那一次请求才会真正执行导出。
       需要严格准点、且不依赖访问量的场景，仍可另配系统计划任务跑 tools/backup.php。 */
if (defined('XM_INC')) {
    BackupRepository::autoCheck();
}
