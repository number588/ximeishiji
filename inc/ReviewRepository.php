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
 *  inc/ReviewRepository.php —— 商品评价
 * ----------------------------------------------------------------------------
 *  规则：
 *    · 一张「已付款/已发货」订单只能评价一次（xm_review.uk_order 唯一键兜底）；
 *    · 星级 1~5，内容 5~1000 字，可带 0~3 张晒图（存 img/review/ 下文件名）；
 *    · 管理员可回复（每单一条回复）、可隐藏违规评价（用户端不再显示）。
 *  用法：
 *    ReviewRepository::hasReviewed($orderId)          是否已评价
 *    ReviewRepository::create($userId,$orderId,...)   提交评价 [ok, msg]
 *    ReviewRepository::statsForGoods($goodsId)        array(avg,count,dist)
 *    ReviewRepository::listForGoods($goodsId,$page,$size)  用户端评价列表
 *    ReviewRepository::reviewedOrderMap($orderIds)    订单id=>评价 概要（列表页打标用）
 *    ReviewRepository::adminList(...) / adminReply / adminToggle / adminDelete
 * ============================================================================
 */

if (!defined('XM_INC')) {
    exit('Access Denied');
}

class ReviewRepository
{
    const MAX_IMAGES = 3;
    const PAGE_SIZE  = 10;

    /* ===================== 用户端 ===================== */

    /** 该订单是否已评价 */
    public static function hasReviewed($orderId)
    {
        global $connect;
        $orderId = xm_int($orderId, 0);
        if ($orderId <= 0) return true;

        $stmt = mysqli_prepare($connect, "select `id` from `xm_review` where `order_id`=? limit 1");
        $stmt->bind_param('i', $orderId);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $row = mysqli_fetch_assoc($res);
        mysqli_stmt_close($stmt);
        return !empty($row);
    }

    /**
     * 提交评价。
     * @param int    $userId  当前用户
     * @param int    $orderId 订单 id（必须是本人、已付款/已发货）
     * @param int    $star    1~5
     * @param string $content 评价文字
     * @param array  $images  晒图文件名数组（相对 img/，如 review/xx.jpg）
     * @return array [bool, string msg]
     */
    public static function create($userId, $orderId, $star, $content, array $images = array())
    {
        global $connect;

        $userId = xm_int($userId, 0);
        $orderId = xm_int($orderId, 0);
        if ($userId <= 0 || $orderId <= 0) {
            return array(false, '参数错误');
        }

        /* 订单校验：本人 + 已付款/已发货 */
        $stmt = mysqli_prepare($connect,
            "select `id`,`goods_id`,`status` from `xm_order` where `id`=? and `user_id`=? limit 1");
        $stmt->bind_param('ii', $orderId, $userId);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $order = mysqli_fetch_assoc($res);
        mysqli_stmt_close($stmt);

        if (!$order) {
            return array(false, '订单不存在');
        }
        if (!in_array($order['status'], array('paid', 'shipped'), true)) {
            return array(false, '订单付款后才能评价');
        }

        $star = xm_int($star, 5);
        if ($star < 1 || $star > 5) $star = 5;

        $content = trim((string)$content);
        if ($content === '' && empty($images)) {
            return array(false, '请填写评价内容或上传晒图');
        }
        if (mb_strlen_safe($content) > 500) {
            return array(false, '评价内容不能超过 500 字');
        }

        /* 晒图：只保留合法路径（防目录穿越），最多 3 张 */
        $cleanImgs = array();
        foreach ($images as $img) {
            $img = trim((string)$img);
            if ($img !== '' && preg_match('#^review/[A-Za-z0-9]+\.(jpg|jpeg|png|gif|webp)$#', $img)) {
                $cleanImgs[] = $img;
            }
            if (count($cleanImgs) >= self::MAX_IMAGES) break;
        }

        /* 防重：先查一遍（唯一键是最后防线） */
        if (self::hasReviewed($orderId)) {
            return array(false, '该订单已评价过');
        }

        $imgsStr = implode(',', $cleanImgs);
        $stmt = mysqli_prepare($connect,
            "insert into `xm_review` (`order_id`,`user_id`,`goods_id`,`star`,`content`,`images`)
             values (?,?,?,?,?,?)");
        if (!$stmt) {
            return array(false, '写入失败，请稍后重试');
        }
        $gid = (int)$order['goods_id'];
        $stmt->bind_param('iiiiss', $orderId, $userId, $gid, $star, $content, $imgsStr);
        $ok = mysqli_stmt_execute($stmt);
        $err = mysqli_stmt_error($stmt);
        mysqli_stmt_close($stmt);

        if (!$ok) {
            /* 1062 = 唯一键冲突（并发下已评价过） */
            return array(false, strpos((string)$err, '1062') !== false || stripos((string)$err, 'Duplicate') !== false
                ? '该订单已评价过' : '评价提交失败，请稍后重试');
        }
        return array(true, '评价成功，感谢您的反馈！');
    }

    /**
     * 商品评价统计：平均分、总数、各星级条数。
     * @return array array('avg'=>4.8,'count'=>12,'dist'=>array(5=>9,4=>2,...))
     */
    public static function statsForGoods($goodsId)
    {
        global $connect;
        $goodsId = xm_int($goodsId, 0);
        $dist = array(1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0);
        if ($goodsId <= 0) {
            return array('avg' => 0.0, 'count' => 0, 'dist' => $dist);
        }

        $stmt = mysqli_prepare($connect,
            "select `star`, count(*) as c from `xm_review`
             where `goods_id`=? and `status`=1 group by `star`");
        $stmt->bind_param('i', $goodsId);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $count = 0; $sum = 0;
        while ($row = mysqli_fetch_assoc($res)) {
            $s = xm_int($row['star'], 0);
            if (!isset($dist[$s])) continue;
            $c = xm_int($row['c'], 0);
            $dist[$s] = $c;
            $count += $c;
            $sum += $s * $c;
        }
        mysqli_stmt_close($stmt);

        return array(
            'avg'   => $count > 0 ? round($sum / $count, 1) : 0.0,
            'count' => $count,
            'dist'  => $dist,
        );
    }

    /**
     * 用户端评价列表（只显示 status=1），带用户昵称头像。
     * @return array array('list'=>…,'hasMore'=>bool)
     */
    public static function listForGoods($goodsId, $page = 1, $size = self::PAGE_SIZE)
    {
        global $connect;
        $goodsId = xm_int($goodsId, 0);
        if ($goodsId <= 0) {
            return array('list' => array(), 'hasMore' => false);
        }
        $page = max(1, xm_int($page, 1));
        $size = max(1, xm_int($size, 10));

        $offset = ($page - 1) * $size;
        $stmt = mysqli_prepare($connect,
            "select r.`id`,r.`order_id`,r.`star`,r.`content`,r.`images`,r.`reply`,r.`reply_at`,r.`created_at`,
                    u.`id` as uid,u.`xm_nickname`,u.`xm_avatar`,u.`zuser`,u.`sex`
             from `xm_review` r left join `news_user_vip_2` u on u.`id`=r.`user_id`
             where r.`goods_id`=? and r.`status`=1
             order by r.`id` desc limit ? offset ?");
        $stmt->bind_param('iii', $goodsId, $size, $offset);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $list = array();
        while ($row = mysqli_fetch_assoc($res)) { $list[] = $row; }
        mysqli_stmt_close($stmt);

        return array('list' => $list, 'hasMore' => count($list) >= $size);
    }

    /**
     * 批量取订单是否已评价（我的订单列表打标用）。
     * @param array $orderIds
     * @return array orderId => true
     */
    public static function reviewedOrderMap(array $orderIds)
    {
        global $connect;
        $ids = array_values(array_filter(array_map('intval', $orderIds)));
        if (empty($ids)) return array();
        $in = implode(',', $ids);
        $map = array();
        $res = mysqli_query($connect, "select `order_id` from `xm_review` where `order_id` in ($in)");
        if ($res) {
            while ($row = mysqli_fetch_assoc($res)) {
                $map[(int)$row['order_id']] = true;
            }
        }
        return $map;
    }

    /**
     * 用户在某商品上「还能评价的最近一笔订单」id；没有返回 null。
     * 商品页「写评价」入口 / user/review.php?goods= 自动选单，都用它。
     */
    public static function latestReviewableOrder($userId, $goodsId)
    {
        global $connect;
        $userId = xm_int($userId, 0);
        $goodsId = xm_int($goodsId, 0);
        if ($userId <= 0 || $goodsId <= 0) return null;

        $stmt = mysqli_prepare($connect,
            "select o.`id` from `xm_order` o
             left join `xm_review` r on r.`order_id`=o.`id`
             where o.`user_id`=? and o.`goods_id`=? and o.`status` in ('paid','shipped')
               and r.`id` is null
             order by o.`id` desc limit 1");
        $stmt->bind_param('ii', $userId, $goodsId);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $row = mysqli_fetch_assoc($res);
        mysqli_stmt_close($stmt);
        return $row ? (int)$row['id'] : null;
    }

    /**
     * 渲染一条评价的 HTML（商品详情页 / ajax 加载更多共用，输出已转义）。
     * @param array  $r      xm_review 行 + join 出来的用户字段
     * @param string $prefix 页面位于子目录时的资源前缀（如 '../'）
     * @return string
     */
    public static function renderItem(array $r, $prefix = '')
    {
        $imgDir = $prefix . 'img/';
        $imgs = array();
        if (!empty($r['images'])) {
            foreach (explode(',', (string)$r['images']) as $f) {
                $f = trim($f);
                if ($f !== '') { $imgs[] = xm_image_url($f, $imgDir); }
            }
        }
        $nick = '';
        if (isset($r['xm_nickname']) && (string)$r['xm_nickname'] !== '') {
            $nick = (string)$r['xm_nickname'];
        } elseif (isset($r['zuser'])) {
            $nick = preg_replace('/(@.*)$/', '@***', (string)$r['zuser']);   // 邮箱打码
        }
        if ($nick === '') $nick = '市集买家';

        $avatar = '';
        if (isset($r['uid'])) {
            $u = array('xm_avatar' => $r['xm_avatar'] ?? '', 'sex' => $r['sex'] ?? '男');
            $avatar = UserRepository::avatarUrl($u, $prefix);
        }

        $h = '<div class="rv-item">'
           . '<div class="rv-item-head">'
           . '<img class="rv-item-avatar" src="' . htmlspecialchars($avatar, ENT_QUOTES, 'UTF-8') . '" alt="" />'
           . '<span class="rv-item-name">' . xm_text($nick) . '</span>'
           . '<span class="rv-item-stars">' . xm_stars($r['star']) . '</span>'
           . '<span class="rv-item-date">' . xm_text($r['created_at']) . '</span>'
           . '</div>'
           . '<p class="rv-item-content">' . nl2br(xm_text((string)$r['content'])) . '</p>';

        if (!empty($imgs)) {
            $h .= '<div class="rv-item-imgs">';
            foreach ($imgs as $src) {
                $h .= '<a href="' . htmlspecialchars($src, ENT_QUOTES, 'UTF-8') . '" target="_blank" rel="noopener">'
                    . '<img src="' . htmlspecialchars($src, ENT_QUOTES, 'UTF-8') . '" alt="晒图" loading="lazy" /></a>';
            }
            $h .= '</div>';
        }
        if ((string)$r['reply'] !== '') {
            $h .= '<div class="rv-item-reply"><em>商家回复：</em>' . nl2br(xm_text((string)$r['reply'])) . '</div>';
        }
        $h .= '</div>';
        return $h;
    }

    /* ===================== 后台 ===================== */

    /**
     * 后台评价列表。
     * @param array $filters status(1|0) star(1-5) kw(商品名/用户邮箱)
     */
    public static function adminList(array $filters = array(), $page = 1, $size = 20)
    {
        global $connect;

        $page = max(1, xm_int($page, 1));
        $size = max(1, xm_int($size, 20));
        $offset = ($page - 1) * $size;

        $types = ''; $params = array();
        $where = self::adminWhere($filters, $types, $params);

        $sql = "select r.*,u.`zuser`,u.`xm_nickname`
                from `xm_review` r left join `news_user_vip_2` u on u.`id`=r.`user_id`
                $where order by r.`id` desc limit ? offset ?";
        $types .= 'ii'; $params[] = $size; $params[] = $offset;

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

    public static function adminCount(array $filters = array())
    {
        global $connect;
        $types = ''; $params = array();
        $where = self::adminWhere($filters, $types, $params);
        $sql = "select count(*) as c from `xm_review` r left join `news_user_vip_2` u on u.`id`=r.`user_id` $where";
        try {
            $stmt = mysqli_prepare($connect, $sql);
            if (!$stmt) return 0;
            self::bind($stmt, $types, $params);
            mysqli_stmt_execute($stmt);
            $res = mysqli_stmt_get_result($stmt);
            $row = mysqli_fetch_assoc($res);
            mysqli_stmt_close($stmt);
            return $row ? (int)$row['c'] : 0;
        } catch (Throwable $e) {
            return 0;
        }
    }

    /** 按 id 取单条（后台操作前校验用） */
    public static function adminFind($id)
    {
        global $connect;
        $id = xm_int($id, 0);
        if ($id <= 0) return null;
        $stmt = mysqli_prepare($connect, "select * from `xm_review` where `id`=? limit 1");
        $stmt->bind_param('i', $id);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $row = mysqli_fetch_assoc($res);
        mysqli_stmt_close($stmt);
        return $row ?: null;
    }

    /** 后台回复（可覆盖上一条回复） */
    public static function adminReply($id, $adminId, $reply)
    {
        global $connect;
        $id = xm_int($id, 0);
        $adminId = xm_int($adminId, 0);
        $reply = trim((string)$reply);
        if ($id <= 0) return false;
        if (mb_strlen_safe($reply) > 500) return false;

        $stmt = mysqli_prepare($connect,
            "update `xm_review` set `reply`=?, `reply_at`=now(), `reply_by`=? where `id`=?");
        if (!$stmt) return false;
        $stmt->bind_param('sii', $reply, $adminId, $id);
        mysqli_stmt_execute($stmt);
        $ok = mysqli_stmt_affected_rows($stmt) >= 0;   // 内容没变 affected=0 也算成功
        mysqli_stmt_close($stmt);
        return $ok;
    }

    /** 显示 / 隐藏切换 */
    public static function adminToggle($id)
    {
        global $connect;
        $id = xm_int($id, 0);
        if ($id <= 0) return false;
        $stmt = mysqli_prepare($connect, "update `xm_review` set `status`=1-`status` where `id`=?");
        $stmt->bind_param('i', $id);
        mysqli_stmt_execute($stmt);
        $ok = mysqli_stmt_affected_rows($stmt) > 0;
        mysqli_stmt_close($stmt);
        return $ok;
    }

    /** 删除（连同晒图文件） */
    public static function adminDelete($id)
    {
        global $connect;
        $row = self::adminFind($id);
        if (!$row) return false;

        $stmt = mysqli_prepare($connect, "delete from `xm_review` where `id`=?");
        $stmt->bind_param('i', $row['id']);
        mysqli_stmt_execute($stmt);
        $ok = mysqli_stmt_affected_rows($stmt) > 0;
        mysqli_stmt_close($stmt);

        if ($ok && $row['images'] !== '') {
            foreach (explode(',', $row['images']) as $f) {
                $f = basename(trim($f));
                if ($f !== '') {
                    @unlink(XM_ROOT . '/img/review/' . $f);
                }
            }
        }
        return $ok;
    }

    private static function adminWhere(array $filters, &$types, &$params)
    {
        $where = "where 1";

        if (isset($filters['status']) && $filters['status'] !== '') {
            $where .= " and r.`status`=?";
            $types .= 'i'; $params[] = xm_int($filters['status'], 1);
        }
        if (!empty($filters['star']) && xm_int($filters['star'], 0) >= 1 && xm_int($filters['star'], 0) <= 5) {
            $where .= " and r.`star`=?";
            $types .= 'i'; $params[] = xm_int($filters['star'], 0);
        }
        $kw = isset($filters['kw']) ? trim((string)$filters['kw']) : '';
        if ($kw !== '') {
            $like = '%' . str_replace(array('\\', '%', '_'), array('\\\\', '\\%', '\\_'), $kw) . '%';
            $where .= " and (r.`content` like ? escape '\\\\' or u.`zuser` like ? escape '\\\\' or u.`xm_nickname` like ? escape '\\\\')";
            $types .= 'sss'; $params[] = $like; $params[] = $like; $params[] = $like;
        }
        return $where;
    }

    private static function bind($stmt, $types, array $params)
    {
        if (empty($params)) return;
        $refs = array($types);
        foreach ($params as $k => $v) { $refs[] = &$params[$k]; }
        call_user_func_array(array($stmt, 'bind_param'), $refs);
    }
}
