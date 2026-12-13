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
 *  inc/CategoryRepository.php —— 顶部「全部分类」菜单数据查询类
 * ----------------------------------------------------------------------------
 *  ★ 职责：只负责查分类数据，不输出 HTML。
 *  ★ 用法（页面里只有这一行）：
 *        $all_first_categories = CategoryRepository::fetchMenuTree();
 *
 *  ★ 返回结构（一级分类 + 各自下面的二级标签）：
 *        array(
 *          array(
 *            'id'     => 一级分类 ID（xie_type.xie_id）
 *            'index'  => 面板序号，从 1 开始（对应页面里的 panel-1 / panel-2 ...）
 *            'title'  => 分类名称
 *            'icon'   => 分类前面的图标（emoji）
 *            'url'    => 分类列表页地址
 *            'subs'   => array( array('id'=>…, 'name'=>…, 'url'=>…), … )  二级标签
 *          ), …
 *        )
 *
 *  ★ 涉及数据表：
 *        xie_type  一级分类（xie_id / xie_ty / xie_sec / xie_code / xie_onoff）
 *        pro_tag   二级标签（tag_id / tag_fid / tag_name / open_c）
 * ============================================================================
 */

if (!defined('XM_INC')) {
    exit('Access Denied');
}

class CategoryRepository
{
    /**
     * 取完整的菜单树（一级分类 + 二级标签）
     *
     * @return array 结构见文件头说明
     */
    public static function fetchMenuTree()
    {
        $first = self::fetchFirstLevel();
        $subs  = self::fetchAllSubTags();

        // 把二级标签按 tag_fid 挂到对应的一级分类下面
        foreach ($first as $key => $cat) {
            $first[$key]['subs'] = isset($subs[$cat['id']]) ? $subs[$cat['id']] : array();
        }

        return $first;
    }

    /**
     * 取一级分类
     * 条件：xie_onoff = 1（开启），按后台排序号 xie_code 升序
     *
     * @return array
     */
    public static function fetchFirstLevel()
    {
        global $connect, $xm_category_cfg;

        if (!isset($connect) || !$connect) {
            return array();
        }

        $icons   = isset($xm_category_cfg['icons'])   ? $xm_category_cfg['icons']   : array();
        $url_map = isset($xm_category_cfg['url_map']) ? $xm_category_cfg['url_map'] : array();

        $list  = array();
        $index = 1;   // 面板序号从 1 开始（页面里的 panel-1、panel-2 …）

        $sql = "select * from `xie_type` where `xie_onoff`=? order by `xie_code` ASC";

        try {
            $onoff = 1;   // 1 = 开启的分类
            $stmt  = mysqli_prepare($connect, $sql);
            if (!$stmt) {
                return array();
            }
            mysqli_stmt_bind_param($stmt, 'i', $onoff);
            mysqli_stmt_execute($stmt);
            $result = mysqli_stmt_get_result($stmt);

            while ($row = mysqli_fetch_assoc($result)) {
                $id    = xm_int($row['xie_id'], 0);
                $title = isset($row['xie_ty']) ? (string)$row['xie_ty'] : '';

                $list[] = array(
                    'id'    => $id,
                    'index' => $index,
                    'title' => $title,
                    'icon'  => isset($icons[$index]) ? $icons[$index] : '🔩',
                    'url'   => self::buildTypeUrl($id, isset($row['xie_sec']) ? $row['xie_sec'] : '', $url_map),
                    'subs'  => array(),   // 占位，稍后由 fetchMenuTree() 填充
                );

                $index++;
            }

            mysqli_stmt_close($stmt);
        } catch (Throwable $e) {
            return $list;
        }

        return $list;
    }

    /**
     * 一次性取回全部二级标签，并按所属一级分类 ID 分组
     * 条件：open_c = 1（开启），按 tag_rank 升序
     *
     * @return array  形如 array( 一级ID => array( 标签, 标签, … ), … )
     */
    public static function fetchAllSubTags()
    {
        global $connect;

        $grouped = array();

        if (!isset($connect) || !$connect) {
            return $grouped;
        }

        $sql = "select `tag_id`,`tag_fid`,`tag_name` from `pro_tag` where `open_c`=? order by `tag_rank` ASC";

        try {
            $open = 1;   // 1 = 开启的标签
            $stmt = mysqli_prepare($connect, $sql);
            if (!$stmt) {
                return $grouped;
            }
            mysqli_stmt_bind_param($stmt, 'i', $open);
            mysqli_stmt_execute($stmt);
            $result = mysqli_stmt_get_result($stmt);

            while ($row = mysqli_fetch_assoc($result)) {
                $fid = xm_int($row['tag_fid'], 0);

                $grouped[$fid][] = array(
                    'id'   => xm_int($row['tag_id'], 0),
                    'name' => isset($row['tag_name']) ? (string)$row['tag_name'] : '',
                    'url'  => 'catalog.php?mulu=' . xm_int($row['tag_id'], 0),
                );
            }

            mysqli_stmt_close($stmt);
        } catch (Throwable $e) {
            return $grouped;
        }

        return $grouped;
    }

    /**
     * 取单个二级标签（分类）的信息
     * 分类页用它拿当前分类名，显示在商品区标题位置（如"五金装饰/门锁"）
     *
     * @param  int $tag_id 即 URL 里的 ?mulu=8
     * @return array|null  array('id'=>…, 'fid'=>…, 'name'=>…, 'url'=>…)；查不到返回 null
     */
    public static function fetchTag($tag_id)
    {
        global $connect;

        $tag_id = xm_int($tag_id, 0);
        if ($tag_id <= 0 || !isset($connect) || !$connect) {
            return null;
        }

        $sql = "select `tag_id`,`tag_fid`,`tag_name` from `pro_tag` where `tag_id`=? limit 1";

        try {
            $stmt = mysqli_prepare($connect, $sql);
            if (!$stmt) {
                return null;
            }
            mysqli_stmt_bind_param($stmt, 'i', $tag_id);
            mysqli_stmt_execute($stmt);
            $result = mysqli_stmt_get_result($stmt);
            $row    = mysqli_fetch_assoc($result);
            mysqli_stmt_close($stmt);

            if (!$row) {
                return null;
            }

            return array(
                'id'   => xm_int($row['tag_id'], 0),
                'fid'  => xm_int($row['tag_fid'], 0),
                'name' => isset($row['tag_name']) ? (string)$row['tag_name'] : '',
                'url'  => 'catalog.php?mulu=' . xm_int($row['tag_id'], 0),
            );
        } catch (Throwable $e) {
            return null;
        }
    }

    /**
     * 只取分类名（查不到返回空字符串，页面可直接拼标题）
     *
     * @param  int $tag_id
     * @return string
     */
    public static function fetchTagName($tag_id)
    {
        $tag = self::fetchTag($tag_id);
        return $tag ? $tag['name'] : '';
    }

    /**
     * 生成一级分类的跳转地址
     * 优先用数据表里的加密串 xie_sec（如 MmQeabdedfiabdedfe），
     * 为空时再用 inc/config.php 里的 url_map 兜底。
     *
     * @param  int    $id      分类 ID
     * @param  string $sec     数据表 xie_sec 字段
     * @param  array  $url_map 兜底映射表
     * @return string          形如 "index-MmQeabdedfiabdedfe.html"
     */
    private static function buildTypeUrl($id, $sec, array $url_map)
    {
        /* 新站直接走 catalog.php?type=一级分类ID，不依赖 Rewrite。
           老站的 index-{xie_sec}.html 由根 .htaccess 重写到同一个入口，老链接不会 404。 */
        $id = xm_int($id, 0);

        return 'catalog.php?type=' . $id;
    }

    /**
     * 取一级分类名（分类页标题用）
     *
     * @param  int $type_id xie_type.xie_id
     * @return string
     */
    public static function fetchTypeName($type_id)
    {
        global $connect;

        $type_id = xm_int($type_id, 0);
        if ($type_id <= 0 || !isset($connect) || !$connect) {
            return '';
        }

        try {
            $stmt = mysqli_prepare($connect, "select `xie_ty` from `xie_type` where `xie_id`=? limit 1");
            if (!$stmt) {
                return '';
            }
            mysqli_stmt_bind_param($stmt, 'i', $type_id);
            mysqli_stmt_execute($stmt);
            $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
            mysqli_stmt_close($stmt);

            return $row && isset($row['xie_ty']) ? (string)$row['xie_ty'] : '';
        } catch (Throwable $e) {
            return '';
        }
    }

    /**
     * 老站 URL index-{xie_sec}.html 反查一级分类 ID
     *
     * @param  string $sec xie_type.xie_sec
     * @return int         查不到返回 0
     */
    public static function fetchTypeIdBySec($sec)
    {
        global $connect;

        $sec = trim((string)$sec);
        if ($sec === '' || !isset($connect) || !$connect) {
            return 0;
        }

        try {
            $stmt = mysqli_prepare($connect, "select `xie_id` from `xie_type` where `xie_sec`=? limit 1");
            if (!$stmt) {
                return 0;
            }
            mysqli_stmt_bind_param($stmt, 's', $sec);
            mysqli_stmt_execute($stmt);
            $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
            mysqli_stmt_close($stmt);

            return $row ? xm_int($row['xie_id'], 0) : 0;
        } catch (Throwable $e) {
            return 0;
        }
    }
}
