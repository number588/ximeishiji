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
 *  inc/GoodsRepository.php —— 商品详情 / 后台管理 数据查询类
 * ----------------------------------------------------------------------------
 *  fetchByCode($code)   按 new_code 取上架商品（详情页用）
 *  fetchById($id)       按 id 取商品（订单/后台用）
 *  adminList($kw,$page,$size) / adminCount($kw)   后台商品列表（可搜索）
 *  adminUpdate($id,$data)                         后台保存商品扩展字段
 *  create($data)                                  后台新增商品（返回新 id）
 *  generateCode($len) / codeExists($code)         对外识别码 new_code 的生成与查重
 * ----------------------------------------------------------------------------
 *  扩展字段（xie_content 新增，原字段一律未动）：
 *    xm_price / xm_pay_type(coin|cash) / xm_goods_type(physical|virtual)
 *    xm_download_url / xm_download_code
 *    xm_t_service / xm_t_enter / xm_t_fav / xm_t_gallery / xm_t_params（显示开关 1/0）
 * ============================================================================
 */

if (!defined('XM_INC')) {
    exit('Access Denied');
}

class GoodsRepository
{
    /** 详情页要取的全部字段（含新增扩展字段） */
    const FIELDS = "`id`,`title`,`xie_brief`,`content`,`keywords`,`usersid`,`username`,"
                 . "`key_biao`,`da_ta`,`xie_numbers`,`xie_code`,`new_showpic`,`xm_images`,`new_code`,"
                 . "`addresss`,`star1`,`xm_price`,`xm_stock`,`xm_pay_type`,`xm_goods_type`,"
                 . "`xm_download_url`,`xm_download_code`,"
                 . "`xm_t_service`,`xm_t_enter`,`xm_t_fav`,`xm_t_gallery`,`xm_t_params`,"
                 . "`new_website`,`xm_author`,`xm_qr`,`xm_sales_on`";

    /** 按 new_code 取上架商品（详情页入口） */
    public static function fetchByCode($code)
    {
        return self::queryOne("where `con_onoff`='1' and `new_code`=? limit 1", 's', (string)$code);
    }

    /** 按 id 取商品（后台/订单用，不看上下架） */
    public static function fetchById($id)
    {
        return self::queryOne("where `id`=? limit 1", 'i', xm_int($id, 0));
    }

    /** 后台列表：可按标题/编码搜索，并支持支付方式 / 商品类型 / 上下架 筛选 */
    public static function adminList($kw = '', $page = 1, $size = 20, array $filters = array())
    {
        global $connect;

        $page = max(1, xm_int($page, 1));
        $size = max(1, xm_int($size, 20));
        $offset = ($page - 1) * $size;

        $types = ''; $params = array();
        $where = self::adminWhere($kw, $types, $params, $filters);
        $types .= 'ii'; $params[] = $size; $params[] = $offset;

        $sql = "select `id`,`title`,`new_code`,`key_biao`,`star1`,`con_onoff`,`new_showpic`,"
             . "`xm_price`,`xm_stock`,`xm_pay_type`,`xm_goods_type`,`xm_download_url`,`xm_download_code`"
             . " from `xie_content` $where order by `id` desc limit ? offset ?";

        return self::fetchAll($sql, $types, $params);
    }

    public static function adminCount($kw = '', array $filters = array())
    {
        global $connect;
        $types = ''; $params = array();
        $where = self::adminWhere($kw, $types, $params, $filters);
        $sql = "select count(*) as cnt from `xie_content` $where";
        try {
            $stmt = mysqli_prepare($connect, $sql);
            if (!$stmt) return 0;
            self::bind($stmt, $types, $params);
            mysqli_stmt_execute($stmt);
            $res = mysqli_stmt_get_result($stmt);
            $row = mysqli_fetch_assoc($res);
            mysqli_stmt_close($stmt);
            return $row ? xm_int($row['cnt'], 0) : 0;
        } catch (Throwable $e) {
            return 0;
        }
    }

    /** 后台保存：白名单字段，全部参数绑定 */
    public static function adminUpdate($id, array $data)
    {
        global $connect;

        $id = xm_int($id, 0);
        if ($id <= 0) return false;

        $allow = array(
            /* 商品基础信息（原表字段，后台可改） */
            'title', 'keywords', 'xie_brief', 'content', 'star1', 'con_onoff', 'new_showpic', 'xm_images',
            /* 分类归属：type = 一级分类 id（xie_type.xie_id）
                          key_biao = 二级标签 id（pro_tag.tag_id，决定 catalog.php?mulu= 归属） */
            'type', 'key_biao',
            /* 门店信息：电话 / 地址（详情页「参数信息」里显示地址） */
            'new_website', 'addresss',
            /* 排序权重：数字越大越靠前（前台按 lists DESC 排） */
            'lists',
            /* 前台卡片显示的价格（老字段，整数）；保存时与 xm_price 取整同步 */
            'xie_numbers',
            /* 商品扩展信息（本站新增字段） */
            'xm_price', 'xm_pay_type', 'xm_goods_type', 'xm_download_url',
            'xm_download_code', 'xm_t_service', 'xm_t_enter', 'xm_t_fav',
            'xm_t_gallery', 'xm_t_params', 'xm_stock',
            /* 销售与二维码（2026-11-02）：xm_author=作者名 xm_sales_on=单独开售 xm_qr=二维码文件名 */
            'xm_author', 'xm_sales_on', 'xm_qr',
        );

        $sets = array(); $types = ''; $params = array();
        foreach ($allow as $f) {
            if (!array_key_exists($f, $data)) continue;
            if ($f === 'xm_price') {
                $sets[] = "`xm_price`=?"; $types .= 'd';
                $params[] = round((float)$data[$f], 2);
            } elseif ($f === 'xm_stock') {
                /* 库存：-1=不限，0=售罄，>0=剩余件数 */
                $stock = (int)$data[$f];
                $sets[] = "`xm_stock`=?"; $types .= 'i';
                $params[] = max(-1, $stock);
            } elseif (strpos($f, 'xm_t_') === 0) {
                $sets[] = "`$f`=?"; $types .= 'i';
                $params[] = empty($data[$f]) ? 0 : 1;
            } elseif ($f === 'star1' || $f === 'con_onoff' || $f === 'type' || $f === 'lists'
                   || $f === 'xie_numbers' || $f === 'xm_sales_on') {
                $sets[] = "`$f`=?"; $types .= 'i';
                $params[] = (int)$data[$f];
            } elseif ($f === 'xm_pay_type') {
                $sets[] = "`xm_pay_type`=?"; $types .= 's';
                $pt = (string)$data[$f];
                $params[] = in_array($pt, array('coin', 'cash', 'reward'), true) ? $pt : 'cash';
            } elseif ($f === 'xm_goods_type') {
                $sets[] = "`xm_goods_type`=?"; $types .= 's';
                $gt = (string)$data[$f];
                $params[] = in_array($gt, array('physical', 'virtual', 'article'), true) ? $gt : 'physical';
            } else {
                $sets[] = "`$f`=?"; $types .= 's';
                $params[] = trim((string)$data[$f]);
            }
        }
        if (empty($sets)) return false;

        $sql = "update `xie_content` set " . implode(',', $sets) . " where `id`=?";
        $types .= 'i'; $params[] = $id;

        try {
            $stmt = mysqli_prepare($connect, $sql);
            if (!$stmt) return false;
            self::bind($stmt, $types, $params);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
            return true;
        } catch (Throwable $e) {
            return false;
        }
    }

    /**
     * 单个商品上下架（后台列表上的快捷按钮）。
     * @param int $id     商品 id
     * @param int $onoff  1=上架（前台可见） 其它=下架
     */
    public static function adminSetShelf($id, $onoff)
    {
        return self::adminUpdate($id, array('con_onoff' => $onoff === 1 ? 1 : 2));
    }

    /**
     * 新增商品（后台「新增商品」页用）
     * ------------------------------------------------------------------------
     * ★ 两套 ID 的分工（这是本站商品编码的核心约定，务必理解）：
     *
     *   `id`        数据库自增主键。内部唯一身份，**不可改、不要外露**：
     *               订单 xm_order.goods_id、收藏 xm_favorite.goods_id、
     *               后台编辑 … 全部用它关联，稳定且不会变。
     *
     *   `new_code`  对外「识别码」，就是详情页 URL 里的那串：
     *               goods.php?code=xxxxxxxx
     *               它承担三个作用：
     *                 ① 不暴露自增 ID（别人没法用 id=1,2,3 遍历你的商品、也算不出你有多少商品）；
     *                 ② 商品迁移/换库时外链不断（老站就是 article-{new_code}-{type}.html）；
     *                 ③ 可以人工指定成有含义的短码，方便线下印刷/扫码。
     *
     *   旧后台（guanligupiao/a_d_dgong.php）用的是
     *       $new_code = md5($codenumber . $title . $date_date);
     *   也就是「32 位 md5」。思路（双 ID）是对的，但落点有三个毛病：
     *       ① 32 位太长，后台看不清、复制容易漏字符；
     *       ② md5(时间+标题) 没有唯一性校验，理论上会撞（撞了详情页就串商品）；
     *       ③ 标题里带空格/中文时 md5 结果和标题强相关，改了标题再新增会生成相同码。
     *   → 本站的做法：**保留双 ID 结构不变**，只把生成规则升级为
     *     「8 位随机短码（去掉易混字符）+ 入库前唯一性校验 + 冲突自动重试」，
     *     同时兼容老数据：老的 32 位 md5 码原样保留，详情页照常能访问。
     *
     * @param  array $d 已校验过的字段（见 admin/goods_add.php）
     * @return array [bool 成功, int 新商品 id, string 失败原因]
     */
    public static function create(array $d)
    {
        global $connect;

        /* 字段 → [绑定类型, 值]，类型只在内部使用，顺序即 INSERT 顺序 */
        $fields = array(
            /* ---- 原表必填字段（NOT NULL 的都要给值，否则插入失败） ---- */
            'followid'         => array('i', isset($d['followid']) ? (int)$d['followid'] : 0),
            'fid'              => array('i', isset($d['fid']) ? (int)$d['fid'] : 0),
            'type'             => array('i', isset($d['type']) ? (int)$d['type'] : 0),
            'title'            => array('s', (string)$d['title']),
            'xie_brief'        => array('s', (string)(isset($d['xie_brief']) ? $d['xie_brief'] : '')),
            'content'          => array('s', (string)(isset($d['content']) ? $d['content'] : '')),
            'keywords'         => array('s', (string)(isset($d['keywords']) ? $d['keywords'] : '')),
            'usersid'          => array('i', 0),
            'username'         => array('s', (string)(isset($d['xm_author']) && trim((string)$d['xm_author']) !== '' ? trim((string)$d['xm_author']) : 'admin')),
            'key_biao'         => array('s', (string)(isset($d['key_biao']) ? $d['key_biao'] : '')),
            'da_ta'            => array('s', date('Y-m-d')),
            'da_time'          => array('s', date('H:i:s')),
            'marks'            => array('i', 0),
            'xie_numbers'      => array('i', (int)(isset($d['xie_numbers']) ? $d['xie_numbers'] : 0)),
            'con_onoff'        => array('i', isset($d['con_onoff']) ? (int)$d['con_onoff'] : 1),
            'xie_code'         => array('s', md5(uniqid('', true) . mt_rand())),   // 内部辅助码，保持老格式
            'new_pic'          => array('s', '1'),
            'new_showpic'      => array('s', (string)(isset($d['new_showpic']) ? $d['new_showpic'] : '')),
            'xm_images'        => array('s', (string)(isset($d['xm_images']) ? $d['xm_images'] : '')),
            'new_rank'         => array('s', date('Y-m-d H:i:s')),
            'new_code'         => array('s', (string)$d['new_code']),
            'new_website'      => array('s', (string)(isset($d['new_website']) ? $d['new_website'] : '')),
            'addresss'         => array('s', (string)(isset($d['addresss']) ? $d['addresss'] : '')),
            'star1'            => array('i', isset($d['star1']) ? (int)$d['star1'] : 5),
            'lists'            => array('i', isset($d['lists']) ? (int)$d['lists'] : 0),
            /* ---- 本站新增的扩展字段 ---- */
            'xm_price'         => array('d', isset($d['xm_price']) ? round((float)$d['xm_price'], 2) : 0),
            'xm_stock'         => array('i', isset($d['xm_stock']) ? max(-1, (int)$d['xm_stock']) : -1),
            'xm_pay_type'      => array('s', (isset($d['xm_pay_type']) && in_array($d['xm_pay_type'], array('coin', 'reward'), true)) ? $d['xm_pay_type'] : 'cash'),
            'xm_goods_type'    => array('s', (isset($d['xm_goods_type']) && in_array($d['xm_goods_type'], array('virtual', 'article'), true)) ? $d['xm_goods_type'] : 'physical'),
            'xm_download_url'  => array('s', (string)(isset($d['xm_download_url']) ? $d['xm_download_url'] : '')),
            'xm_download_code' => array('s', (string)(isset($d['xm_download_code']) ? $d['xm_download_code'] : '')),
            'xm_t_service'     => array('i', !empty($d['xm_t_service']) ? 1 : 0),
            'xm_t_enter'       => array('i', !empty($d['xm_t_enter']) ? 1 : 0),
            'xm_t_fav'         => array('i', !empty($d['xm_t_fav']) ? 1 : 0),
            'xm_author'        => array('s', (string)(isset($d['xm_author']) ? $d['xm_author'] : '')),
            'xm_sales_on'      => array('i', !empty($d['xm_sales_on']) ? 1 : 0),
            'xm_qr'            => array('s', ''),
            'xm_t_gallery'     => array('i', !empty($d['xm_t_gallery']) ? 1 : 0),
            'xm_t_params'      => array('i', !empty($d['xm_t_params']) ? 1 : 0),
        );

        /* 拼 SQL：列名来自上面的白名单数组（不是用户输入），值全部走占位符 */
        $cols = array(); $phs = array(); $types = ''; $params = array();
        foreach ($fields as $col => $def) {
            $cols[]   = '`' . $col . '`';
            $phs[]    = '?';
            $types   .= $def[0];
            $params[] = $def[1];
        }

        $sql = 'insert into `xie_content` (' . implode(',', $cols) . ') values (' . implode(',', $phs) . ')';

        try {
            $stmt = mysqli_prepare($connect, $sql);
            if (!$stmt) {
                return array(false, 0, 'SQL 预处理失败：' . mysqli_error($connect));
            }
            self::bind($stmt, $types, $params);
            if (!mysqli_stmt_execute($stmt)) {
                $errNo = mysqli_stmt_errno($stmt);
                $errMsg = mysqli_stmt_error($stmt);
                mysqli_stmt_close($stmt);
                /* 1062 = 唯一键冲突：绝大多数情况是 new_code 撞了 */
                if ($errNo === 1062) {
                    return array(false, 0, '识别码已存在，请换一个');
                }
                return array(false, 0, '写入失败：' . $errMsg);
            }
            $newId = (int)mysqli_insert_id($connect);
            mysqli_stmt_close($stmt);
            return array(true, $newId, '');
        } catch (Throwable $e) {
            return array(false, 0, '写入异常：' . $e->getMessage());
        }
    }

    /**
     * 识别码（new_code）是否已被占用
     * @param  string $code
     * @param  int    $exceptId 排除某个商品 id（编辑时把「自己」排除掉）
     */
    public static function codeExists($code, $exceptId = 0)
    {
        global $connect;
        $sql = "select `id` from `xie_content` where `new_code`=? and `id`<>? limit 1";
        try {
            $stmt = mysqli_prepare($connect, $sql);
            if (!$stmt) return true;      // 查不了就当已存在，宁可让用户换一个
            $id = (int)$exceptId;
            $stmt->bind_param('si', $code, $id);
            mysqli_stmt_execute($stmt);
            $res = mysqli_stmt_get_result($stmt);
            $row = mysqli_fetch_assoc($res);
            mysqli_stmt_close($stmt);
            return !empty($row);
        } catch (Throwable $e) {
            return true;
        }
    }

    /**
     * 生成对外识别码：默认 8 位随机短码
     * ------------------------------------------------------------------------
     * 字符集去掉了 0/o/1/l/i 这些肉眼容易看错的字符（和验证码一个思路），
     * 只保留 a-z（去 o/l/i）+ 2-9，共 31 个字符 → 8 位约有 8.5×10^11 种组合，
     * 对一个商品库来说碰撞概率可以忽略；仍然每次入库前查重、冲突自动重试。
     *
     * @param  int $len 长度（4~40）
     * @return string
     */
    public static function generateCode($len = 8)
    {
        $len = max(4, min(40, (int)$len));
        $chars = 'abcdefghjkmnpqrstuvwxyz23456789';

        for ($try = 0; $try < 12; $try++) {
            $code = '';
            for ($i = 0; $i < $len; $i++) {
                $code .= $chars[random_int(0, strlen($chars) - 1)];
            }
            if (!self::codeExists($code)) {
                return $code;
            }
        }
        /* 极端兜底：加时间戳片段，保证不可能重复 */
        return substr(base_convert((string)time(), 10, 36), -5) . bin2hex(random_bytes(4));
    }

    /* ---------------- 库存（2026-10-30 新增） ---------------- */

    /**
     * 商品是否还有库存（-1=不限 → 永远有货）。
     * @param int|array $goods 商品 id 或 fetch 出来的商品数组
     */
    public static function hasStock($goods)
    {
        if (is_array($goods)) {
            $stock = xm_int($goods['xm_stock'] ?? -1, -1);
        } else {
            $row = self::fetchById($goods);
            $stock = $row ? xm_int($row['xm_stock'], -1) : -1;
        }
        return $stock === -1 || $stock > 0;
    }

    /**
     * 扣减 1 件库存（支付成功时调用）。原子操作，防超卖：
     * 只在「不限库存」或「剩余 > 0」时才扣。
     * @return bool 是否扣减成功（有限库存售罄时返回 false，不影响已收款订单）
     */
    public static function deductStock($goodsId)
    {
        global $connect;
        $goodsId = xm_int($goodsId, 0);
        if ($goodsId <= 0) return false;

        $stmt = mysqli_prepare($connect,
            "update `xie_content`
             set `xm_stock` = if(`xm_stock` = -1, -1, `xm_stock` - 1)
             where `id`=? and (`xm_stock`=-1 or `xm_stock`>0)");
        if (!$stmt) return false;
        $stmt->bind_param('i', $goodsId);
        mysqli_stmt_execute($stmt);
        $ok = mysqli_stmt_affected_rows($stmt) > 0;
        mysqli_stmt_close($stmt);
        return $ok;
    }

    /* ---------------- 内部 ---------------- */

    /**
     * 组装后台列表 WHERE。
     * @param string $kw      搜索词（标题 / 编码）
     * @param string $types   绑定类型串（引用传参）
     * @param array  $params  绑定参数（引用传参）
     * @param array  $filters 筛选：pay_type(coin|cash) goods_type(physical|virtual) shelf(1|2)
     */
    private static function adminWhere($kw, &$types, &$params, array $filters = array())
    {
        $where = "where 1";
        $kw = trim((string)$kw);
        if ($kw !== '') {
            $like = '%' . str_replace(array('\\', '%', '_'), array('\\\\', '\\%', '\\_'), $kw) . '%';
            $where .= " and (`title` like ? escape '\\\\' or `new_code` like ? escape '\\\\')";
            $types .= 'ss'; $params[] = $like; $params[] = $like;
        }

        /* 支付方式筛选 */
        if (!empty($filters['pay_type']) && in_array($filters['pay_type'], array('coin', 'cash'), true)) {
            $where .= " and `xm_pay_type`=?";
            $types .= 's'; $params[] = $filters['pay_type'];
        }
        /* 商品类型筛选 */
        if (!empty($filters['goods_type']) && in_array($filters['goods_type'], array('physical', 'virtual'), true)) {
            $where .= " and `xm_goods_type`=?";
            $types .= 's'; $params[] = $filters['goods_type'];
        }
        /* 上下架筛选：con_onoff = 1 为在售 */
        if (!empty($filters['shelf']) && in_array((string)$filters['shelf'], array('1', '2'), true)) {
            $where .= " and `con_onoff`=?";
            $types .= 'i'; $params[] = (int)$filters['shelf'];
        }

        /* 分类级权限（2026-12-10）：普通管理员只能看到被授权分类的商品。
           cat_type_ids = 授权的一级大类 ID；cat_tag_ids = 授权的二级标签 ID。
           两个都不传 = 不限制；传了但都为空 = 一条都看不到。 */
        if (isset($filters['cat_type_ids']) && is_array($filters['cat_type_ids'])) {
            $tids = array_values(array_filter(array_map('intval', $filters['cat_type_ids'])));
            $gids = isset($filters['cat_tag_ids']) && is_array($filters['cat_tag_ids'])
                ? array_values(array_filter(array_map('intval', $filters['cat_tag_ids']))) : array();
            $parts = array();
            if (!empty($tids)) {
                $parts[] = '`type` in (' . implode(',', array_fill(0, count($tids), '?')) . ')';
                foreach ($tids as $tid) { $types .= 'i'; $params[] = $tid; }
            }
            if (!empty($gids)) {
                $parts[] = '`key_biao` in (' . implode(',', array_fill(0, count($gids), '?')) . ')';
                foreach ($gids as $gid) { $types .= 's'; $params[] = (string)$gid; }
            }
            $where .= empty($parts) ? ' and 1=0' : ' and (' . implode(' or ', $parts) . ')';
        }

        return $where;
    }

    private static function queryOne($suffix, $type, $value)
    {
        global $connect;
        $sql = "select " . self::FIELDS . " from `xie_content` " . $suffix;
        try {
            $stmt = mysqli_prepare($connect, $sql);
            if (!$stmt) return null;
            $stmt->bind_param($type, $value);
            mysqli_stmt_execute($stmt);
            $res = mysqli_stmt_get_result($stmt);
            $row = mysqli_fetch_assoc($res);
            mysqli_stmt_close($stmt);
            return $row ?: null;
        } catch (Throwable $e) {
            return null;
        }
    }

    private static function fetchAll($sql, $types, $params)
    {
        global $connect;
        try {
            $stmt = mysqli_prepare($connect, $sql);
            if (!$stmt) return array();
            self::bind($stmt, $types, $params);
            mysqli_stmt_execute($stmt);
            $res = mysqli_stmt_get_result($stmt);
            $list = array();
            while ($row = mysqli_fetch_assoc($res)) { $list[] = $row; }
            mysqli_stmt_close($stmt);
            return $list;
        } catch (Throwable $e) {
            return array();
        }
    }

    private static function bind($stmt, $types, array $params)
    {
        if (empty($params)) return;
        $refs = array($types);
        foreach ($params as $k => $v) { $refs[] = &$params[$k]; }
        call_user_func_array(array($stmt, 'bind_param'), $refs);
    }
}
