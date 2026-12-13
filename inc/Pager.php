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
 *  inc/Pager.php —— 分页渲染器（两种模式，由 global.php 的开关决定）
 * ----------------------------------------------------------------------------
 *  ★ 模式开关在 global.php：
 *        define('XM_PAGE_MODE', 'classic');    // 经典翻页（点页码跳转）
 *        define('XM_PAGE_MODE', 'infinite');   // 下滑自动加载（不刷新页面）
 *
 *  ★ 两种模式分别用什么：
 *      classic  → 根目录 page.class.php 生成页码 + css/fenye.css 样式
 *      infinite → 页面底部输出一条"下滑加载"提示条，
 *                 前端 js/index.js 模块 5 监听滚动，
 *                 到底时请求 inc/ajax_products.php 拿下一页 HTML 追加进网格
 *
 *  ★ 用法（页面里两行）：
 *        $pager_html = Pager::render($total, $page, $size, $url, $filters);
 *        echo Pager::renderStyleTag();      // 放在 </head> 前或页面顶部
 * ============================================================================
 */

if (!defined('XM_INC')) {
    exit('Access Denied');
}

class Pager
{
    /**
     * 当前分页模式
     *
     * @return string 'classic' 或 'infinite'
     */
    public static function mode()
    {
        $mode = defined('XM_PAGE_MODE') ? strtolower((string)XM_PAGE_MODE) : 'classic';
        return $mode === 'infinite' ? 'infinite' : 'classic';
    }

    /**
     * 每页条数（来自 inc/config.php 的 $xm_page_cfg['size']）
     *
     * @return int
     */
    public static function pageSize()
    {
        global $xm_page_cfg;
        return isset($xm_page_cfg['size']) ? xm_int($xm_page_cfg['size'], 18) : 18;
    }

    /**
     * 输出分页相关的样式标签
     * classic 模式需要 fenye.css；infinite 模式不需要额外文件（样式在 index.css 第 21 节）
     *
     * @return string HTML（<link> 标签或空字符串）
     */
    public static function renderStyleTag()
    {
        if (self::mode() === 'classic') {
            return '<link href="css/fenye.css" rel="stylesheet" type="text/css" />';
        }
        return '';
    }

    /**
     * 生成分页 HTML
     *
     * @param  int   $total   总条数
     * @param  int   $page    当前页
     * @param  int   $size    每页条数
     * @param  string $url    翻页 URL 模板，必须含 {page}，如 "catalog.php?mulu=8&page={page}"
     * @param  array  $filters 当前筛选条件（下滑加载时带过去，保证加载的还是同一分类）
     * @return string
     */
    public static function render($total, $page, $size, $url, array $filters = array())
    {
        $total = xm_int($total, 0);
        $page  = xm_int($page, 1);
        $size  = xm_int($size, 0);
        if ($size <= 0) {
            $size = self::pageSize();
        }
        if ($page < 1) {
            $page = 1;
        }

        // 只有一页时两种模式都不需要分页条
        if ($total <= $size) {
            return '';
        }

        return self::mode() === 'infinite'
            ? self::renderInfinite($total, $page, $size, $filters)
            : self::renderClassic($total, $page, $size, $url);
    }

    /**
     * 模式一：经典翻页条（page.class.php + css/fenye.css）
     *
     * @param  int    $total
     * @param  int    $page
     * @param  int    $size
     * @param  string $url
     * @return string
     */
    private static function renderClassic($total, $page, $size, $url)
    {
        // 引入项目自带的分页类（根目录 page.class.php，未做任何改动）
        require_once dirname(__DIR__) . '/page.class.php';

        $pager = new page($total, $size, $page, $url, 2);

        /* 注意：page.class.php 的 myde_write() 只输出开头的 <div id="page">，
           结尾的 </div> 在原类里被注释掉了，所以这里手动补上，避免 HTML 结构不闭合 */
        return '<div class="pager-wrap">' . $pager->myde_write('page') . '</div>' . "\n";
    }

    /**
     * 模式二：下滑自动加载（输出一条提示条 + 给 JS 的配置）
     *
     * @param  int   $total
     * @param  int   $page
     * @param  int   $size
     * @param  array $filters 当前筛选条件（mulu / keywords），加载下一页时要带上
     * @return string
     */
    private static function renderInfinite($total, $page, $size, array $filters)
    {
        $has_more = ($page * $size) < $total;

        // 下一页数据的接口地址（带上当前分类/关键词，保证加载的还是同一批内容）
        $ajax_url = xm_build_url('inc/ajax_products.php', $filters);

        $html  = '<div class="product-loadmore" id="xmLoadMore"'
               . ' data-url="' . xm_text($ajax_url) . '"'
               . ' data-next="' . ($page + 1) . '"'
               . ' data-hasmore="' . ($has_more ? '1' : '0') . '">';

        if ($has_more) {
            $html .= '<span class="loadmore-text">下滑加载更多</span>';
        } else {
            $html .= '<span class="loadmore-text is-end">已经到底啦</span>';
        }

        $html .= '</div>' . "\n";

        return $html;
    }
}
