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
 *  inc/ShowcaseRepository.php —— 商品流数据查询类（首页 + 分类页共用）
 * ----------------------------------------------------------------------------
 *  ★ 职责：只负责「查数据库 + 整理成页面要用的数组」，不改任何 HTML、不输出标签。
 *
 *  ★ 三个常用方法：
 *      ShowcaseRepository::fetch()                      取前 N 条（不带分页）
 *      ShowcaseRepository::fetchPaged($filters,$page,$size)  取第 N 页（带筛选）
 *      ShowcaseRepository::countAll($filters)           取总条数（算总页数用）
 *
 *  ★ $filters 筛选条件（都可省略）：
 *      array('mulu' => 8)            按分类（对应 xie_content.key_biao）
 *      array('keywords' => '板材')   按关键词（匹配 title 或 keywords 字段）
 *      两个可以同时传，也可以都不传（不传 = 全部）
 *
 *  ★ 返回的每一项结构（页面模板直接用）：
 *        array(
 *          'id'      => 内容 ID
 *          'name'    => 标题（来自 title）
 *          'tags'    => 标签数组（来自 keywords，按逗号拆分）
 *          'price'   => 价格整数部分（来自 xie_numbers，见 inc/config.php 字段映射）
 *          'decimal' => 价格小数部分（本表无该字段，固定为空字符串）
 *          'sales'   => 右侧销量/评分文字（来自 star1，渲染成 ★★★）
 *          'link'    => 点击跳转的详情页地址
 *          'image'   => 图片地址（真实图片不存在时自动用占位图）
 *          'icon'    => 占位图图标
 *          'bg'      => 占位图背景色
 *          'raw'     => 数据库原始一行（要取电话/地址时用）
 *        )
 *
 *  ★ 想改显示几个、改字段映射、改图片目录、改详情页规则 → 去 inc/config.php
 *  ★ 想改 SQL（排序、筛选条件）→ 改本文件里的 buildWhere() 与 $fields
 * ============================================================================
 */

if (!defined('XM_INC')) {
    exit('Access Denied');
}

class ShowcaseRepository
{
    /** 查询字段（想多取字段在这里加，页面通过 $p['raw']['字段名'] 取用） */
    const FIELDS = "`id`,`followid`,`fid`,`type`,`title`,`keywords`,`da_ta`,`xie_numbers`,"
                 . "`xie_brief`,`key_biao`,`new_pic`,`new_rank`,`new_showpic`,`new_code`,"
                 . "`new_website`,`addresss`,`star1`,`xm_sales_on`";

    /**
     * 取前 N 条（不带分页，首页首屏或简单调用时用）
     *
     * @param  int $limit
     * @return array
     */
    public static function fetch($limit = 0)
    {
        $limit = xm_int($limit, 0);
        if ($limit <= 0) {
            global $xm_page_cfg;
            $limit = isset($xm_page_cfg['size']) ? xm_int($xm_page_cfg['size'], 18) : 18;
        }
        return self::fetchPaged(array(), 1, $limit);
    }

    /**
     * 分页查询
     *
     * @param  array $filters 筛选条件，见文件头说明
     * @param  int   $page    第几页（从 1 开始）
     * @param  int   $size    每页几条；不传用 inc/config.php 的 $xm_page_cfg['size']
     * @return array
     */
    public static function fetchPaged($filters = array(), $page = 1, $size = 0)
    {
        global $connect;

        $page = xm_int($page, 1);
        if ($page < 1) {
            $page = 1;
        }
        $size = xm_int($size, 0);
        if ($size <= 0) {
            global $xm_page_cfg;
            $size = isset($xm_page_cfg['size']) ? xm_int($xm_page_cfg['size'], 18) : 18;
        }
        $offset = ($page - 1) * $size;

        if (!isset($connect) || !$connect) {
            self::reportError('数据库连接不可用');
            return array();
        }

        $types  = '';
        $params = array();
        $where  = self::buildWhere($filters, $types, $params);

        $sql = "select " . self::FIELDS . " from `xie_content` " . $where
             . " order by `lists` DESC limit ? offset ?";

        // limit / offset 也走参数绑定（防注入），追加在筛选参数后面
        $types  .= 'ii';
        $params[] = $size;
        $params[] = $offset;

        try {
            $stmt = mysqli_prepare($connect, $sql);
            if (!$stmt) {
                self::reportError('SQL 预处理失败：' . mysqli_error($connect));
                return array();
            }

            self::bindParams($stmt, $types, $params);
            mysqli_stmt_execute($stmt);
            $result = mysqli_stmt_get_result($stmt);

            $list = array();
            $i    = 0;
            while ($row = mysqli_fetch_assoc($result)) {
                $list[] = self::normalize($row, $offset + $i);   // 用全局序号，占位图颜色连续不重复
                $i++;
            }
            mysqli_stmt_close($stmt);

            return $list;
        } catch (Throwable $e) {
            self::reportError('SQL 异常：' . $e->getMessage());
            return array();
        }
    }

    /**
     * 取符合条件的总条数（算总页数用）
     *
     * @param  array $filters 与 fetchPaged() 用同一套筛选条件
     * @return int
     */
    public static function countAll($filters = array())
    {
        global $connect;

        if (!isset($connect) || !$connect) {
            return 0;
        }

        $types  = '';
        $params = array();
        $where  = self::buildWhere($filters, $types, $params);

        $sql = "select count(*) as `cnt` from `xie_content` " . $where;

        try {
            $stmt = mysqli_prepare($connect, $sql);
            if (!$stmt) {
                return 0;
            }

            self::bindParams($stmt, $types, $params);
            mysqli_stmt_execute($stmt);
            $result = mysqli_stmt_get_result($stmt);
            $row    = mysqli_fetch_assoc($result);
            mysqli_stmt_close($stmt);

            return $row ? xm_int($row['cnt'], 0) : 0;
        } catch (Throwable $e) {
            self::reportError('统计异常：' . $e->getMessage());
            return 0;
        }
    }

    /* ======================================================================
       内部方法
       ====================================================================== */

    /**
     * 组装 WHERE 条件
     * 基础条件：con_onoff = 1（上架） 且 type <> 6（排除指定类型）
     * 可选条件：key_biao = 分类ID ；title/keywords LIKE 关键词
     *
     * @param  array  $filters
     * @param  string &$types  输出：绑定类型字符串
     * @param  array  &$params 输出：绑定参数数组
     * @return string          WHERE 子句（含 where 关键字）
     */
    private static function buildWhere($filters, &$types, &$params)
    {
        $where = "where `con_onoff`='1' and `type`<>'6'";

        if (!is_array($filters)) {
            return $where;
        }

        // ① 分类筛选：mulu 对应数据表的 key_biao 字段（分类页 URL 里的 ?mulu=8）
        $mulu = isset($filters['mulu']) ? xm_int($filters['mulu'], 0) : 0;
        if ($mulu > 0) {
            $where   .= " and `key_biao`=?";
            $types   .= 'i';
            $params[] = $mulu;
        }

        // ①-b 一级分类筛选：type 对应 xie_type.xie_id
        //     商品表 key_biao 存的是二级标签 tag_id，所以用子查询按 tag_fid 归到一级
        $type = isset($filters['type']) ? xm_int($filters['type'], 0) : 0;
        if ($type > 0) {
            $where   .= " and `key_biao` in (select `tag_id` from `pro_tag` where `tag_fid`=?)";
            $types   .= 'i';
            $params[] = $type;
        }

        // ② 关键词搜索：同时匹配标题和关键词字段（搜索框提交到这里）
        $kw = isset($filters['keywords']) ? trim((string)$filters['keywords']) : '';
        if ($kw !== '') {
            $like = '%' . self::escapeLike($kw) . '%';
            $where   .= " and (`title` like ? escape '\\\\' or `keywords` like ? escape '\\\\')";
            $types   .= 'ss';
            $params[] = $like;
            $params[] = $like;
        }

        return $where;
    }

    /**
     * 转义 LIKE 通配符（% 和 _），避免用户输入的符号被当成通配符
     *
     * @param  string $str
     * @return string
     */
    private static function escapeLike($str)
    {
        /* 反斜杠本身先转两个，% 和 _ 前面加反斜杠（SQL 里用 escape '\' 声明转义符） */
        return str_replace(array('\\', '%', '_'), array('\\\\', '\\%', '\\_'), (string)$str);
    }

    /**
     * 动态绑定参数（参数个数不固定时用）
     * mysqli 的 bind_param 要求引用传参，所以这里先造引用数组再回调
     *
     * @param mysqli_stmt $stmt
     * @param string      $types
     * @param array       $params
     */
    private static function bindParams($stmt, $types, array $params)
    {
        if (empty($params)) {
            return;
        }

        $refs   = array();
        $refs[] = $types;
        foreach ($params as $key => $value) {
            $refs[] = &$params[$key];
        }

        call_user_func_array(array($stmt, 'bind_param'), $refs);
    }

    /**
     * 把数据库的一行整理成页面模板要用的结构
     *
     * @param  array $row   数据库原始一行
     * @param  int   $index 全局序号（从 0 开始），用于轮换占位图的图标和背景色
     * @return array
     */
    private static function normalize(array $row, $index = 0)
    {
        global $xm_showcase_cfg, $xm_field_map;

        $cfg = is_array($xm_showcase_cfg) ? $xm_showcase_cfg : array();
        $map = is_array($xm_field_map)    ? $xm_field_map    : array();

        // 取配置（都带默认值，配置缺失也不会报错）
        $title_limit = isset($cfg['title_limit'])  ? xm_int($cfg['title_limit'], 0)  : 0;
        $tags_limit  = isset($cfg['tags_limit'])   ? xm_int($cfg['tags_limit'], 0)   : 0;
        $tags_skip   = isset($cfg['tags_exclude']) ? $cfg['tags_exclude']            : array();
        $tags_maxlen = isset($cfg['tags_max_len']) ? xm_int($cfg['tags_max_len'], 0) : 0;
        $img_dir     = isset($cfg['img_dir'])      ? $cfg['img_dir']                 : 'img/';
        $rules       = isset($cfg['detail_rules']) ? $cfg['detail_rules']            : array();
        $icons       = isset($cfg['placeholder']['icons']) ? $cfg['placeholder']['icons'] : array('📦');
        $bgs         = isset($cfg['placeholder']['bgs'])   ? $cfg['placeholder']['bgs']   : array('#F3F4F6');

        // 占位图样式：按序号轮换，保证一排卡片颜色不重样
        $icon = $icons[$index % count($icons)];
        $bg   = $bgs[$index % count($bgs)];

        /* ---- 字段映射（字段名在 inc/config.php 里改） ---- */
        $name_raw  = isset($row[$map['name']])  ? $row[$map['name']]  : '';   // title
        $tags_raw  = isset($row[$map['tags']])  ? $row[$map['tags']]  : '';   // keywords
        $price_raw = isset($row[$map['price']]) ? $row[$map['price']] : '';   // xie_numbers
        $star_raw  = isset($row[$map['sales']]) ? $row[$map['sales']] : 0;    // star1
        $pic_raw   = isset($row[$map['image']]) ? $row[$map['image']] : '';   // new_showpic

        // 标题（超出配置字数自动截断）
        $name = xm_cut(trim((string)$name_raw), $title_limit);

        // 标签数组：拆分后剔除地区词与超长词（地址），再按数量截取
        $tags = xm_split_tags($tags_raw, 0);
        $tags = xm_filter_tags($tags, is_array($tags_skip) ? $tags_skip : array(), $tags_maxlen);
        if ($tags_limit > 0) {
            $tags = array_slice($tags, 0, $tags_limit);
        }

        // 价格：只取整数部分；为 0 或空时留空，由模板显示"面议"
        $price_num = xm_int($price_raw, 0);
        $price     = $price_num > 0 ? (string)$price_num : '';

        // 右侧销量/评分文字：star1(1~5) → ★★★
        $sales = xm_stars($star_raw);

        return array(
            'id'      => xm_int(isset($row['id']) ? $row['id'] : 0, 0),
            'name'    => $name,
            'tags'    => $tags,
            'price'   => $price,
            'decimal' => '',                                    // 本表暂无小数价格字段
            'sales'   => $sales,
            'link'    => xm_detail_url($row, $rules),
            'image'   => xm_image_url($pic_raw, $img_dir, $icon, $bg),
            'sellable' => xm_sales_on($row),                   /* 全站关售后，单商品可单独开售 */
            'icon'    => $icon,
            'bg'      => $bg,
            'raw'     => $row,                                  // 备用：页面要取电话/地址时用
        );
    }

    /**
     * 出错提示（默认不打扰页面；想看提示把 inc/config.php 的
     * $xm_fallback_enabled 改成 true）
     *
     * @param string $msg
     */
    private static function reportError($msg)
    {
        global $xm_fallback_enabled;

        if (!empty($xm_fallback_enabled)) {
            echo '<!-- [ShowcaseRepository] ' . xm_text($msg) . ' -->';
        }
    }
}
