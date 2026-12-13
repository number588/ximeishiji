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
 *  inc/CouponRepository.php —— 优惠券（2026-10-30 新增）
 * ----------------------------------------------------------------------------
 *  模型：
 *    xm_coupon        券批次（后台创建：面额 / 满减门槛 / 数量 / 有效期）
 *    xm_coupon_item   领取明细（每人每券限领 1 张，唯一键兜底）
 *    xm_order.coupon_item_id / coupon_amount   订单上记录用的哪张券、优惠了多少
 *  规则：
 *    · 一券一订单（金币购买在支付成功时核销；现金订单在到账 markPaid 时核销）；
 *    · 「满 X 可用」按订单商品原价判断（不含运费，本站无运费）；
 *    · 抵扣不能把应付金额变成负数（最多减到 0）；
 *    · 现金订单在收银台用券后：券被「待付款订单」占用，其它订单不可再用，
 *      支付成功即核销；到账前可在收银台取消用券（释放占用）。
 * ============================================================================
 */

if (!defined('XM_INC')) {
    exit('Access Denied');
}

class CouponRepository
{
    /* ===================== 用户端 ===================== */

    /** 券批次是否可用（发放中 + 未过期 + 有余量） */
    public static function batchAvailable(array $c)
    {
        if (($c['status'] ?? '') !== 'on') return false;
        if (!empty($c['valid_until']) && strtotime((string)$c['valid_until']) <= time()) return false;
        if ((int)$c['total_count'] > 0 && (int)$c['received_count'] >= (int)$c['total_count']) return false;
        return true;
    }

    /**
     * 用户「我的优惠券」列表（含所属批次信息）。
     * @param string $status 'unused' | 'used' | '' 全部
     */
    public static function listByUser($userId, $status = '')
    {
        global $connect;
        $userId = xm_int($userId, 0);
        if ($userId <= 0) return array();

        $where = "where ci.`user_id`=?";
        $types = 'i'; $params = array($userId);
        if ($status === 'unused' || $status === 'used') {
            $where .= " and ci.`status`=?";
            $types .= 's'; $params[] = $status;
        }
        $sql = "select ci.`id`,ci.`coupon_id`,ci.`status`,ci.`order_no`,ci.`claimed_at`,ci.`used_at`,
                       c.`title`,c.`amount`,c.`min_spend`,c.`valid_until`,c.`status` as batch_status
                from `xm_coupon_item` ci join `xm_coupon` c on c.`id`=ci.`coupon_id`
                $where order by ci.`id` desc limit 100";

        $stmt = mysqli_prepare($connect, $sql);
        if (!$stmt) return array();
        self::bind($stmt, $types, $params);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $list = array();
        while ($row = mysqli_fetch_assoc($res)) { $list[] = $row; }
        mysqli_stmt_close($stmt);
        return $list;
    }

    /**
     * 用户可领取的券批次（排除已领过 / 已停用 / 已过期 / 已领完）。
     */
    public static function claimableBatches($userId)
    {
        global $connect;
        $userId = xm_int($userId, 0);
        if ($userId <= 0) return array();

        $stmt = mysqli_prepare($connect,
            "select c.* from `xm_coupon` c
             left join `xm_coupon_item` ci on ci.`coupon_id`=c.`id` and ci.`user_id`=?
             where c.`status`='on' and ci.`id` is null
             order by c.`id` desc limit 50");
        $stmt->bind_param('i', $userId);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $list = array();
        while ($row = mysqli_fetch_assoc($res)) {
            if (self::batchAvailable($row)) { $list[] = $row; }
        }
        mysqli_stmt_close($stmt);
        return $list;
    }

    /** 领取（每人每券 1 张）。返回 [ok, msg] */
    public static function claim($userId, $couponId)
    {
        global $connect;
        $userId = xm_int($userId, 0);
        $couponId = xm_int($couponId, 0);
        if ($userId <= 0 || $couponId <= 0) return array(false, '参数错误');

        /* 原子领取：批次余量 guard + 唯一键兜底 */
        $stmt = mysqli_prepare($connect,
            "update `xm_coupon` set `received_count`=`received_count`+1
             where `id`=? and `status`='on'
               and (`total_count`=0 or `received_count`<`total_count`)
               and (`valid_until` is null or `valid_until`>now())");
        $stmt->bind_param('i', $couponId);
        mysqli_stmt_execute($stmt);
        $ok = mysqli_stmt_affected_rows($stmt) > 0;
        mysqli_stmt_close($stmt);
        if (!$ok) {
            return array(false, '该券已领完、已停用或已过期');
        }

        $stmt = mysqli_prepare($connect,
            "insert ignore into `xm_coupon_item` (`coupon_id`,`user_id`) values (?,?)");
        $stmt->bind_param('ii', $couponId, $userId);
        mysqli_stmt_execute($stmt);
        $ok = mysqli_stmt_affected_rows($stmt) > 0;
        mysqli_stmt_close($stmt);

        if (!$ok) {
            /* 已领过：把刚加的余量退回去 */
            mysqli_query($connect, "update `xm_coupon` set `received_count`=`received_count`-1 where `id`=" . $couponId);
            return array(false, '您已领取过该券');
        }
        return array(true, '领取成功！');
    }

    /**
     * 某张券是否可用于指定金额（本人、未使用、批次有效、未被待付款订单占用、满减门槛达标）。
     * @return array [bool 可用, array|null 券信息, string 不可用原因]
     */
    public static function usableFor($userId, $itemId, $spend)
    {
        global $connect;
        $userId = xm_int($userId, 0);
        $itemId = xm_int($itemId, 0);
        $spend = round((float)$spend, 2);
        if ($userId <= 0 || $itemId <= 0) return array(false, null, '请先登录');

        $stmt = mysqli_prepare($connect,
            "select ci.`id`,ci.`user_id`,ci.`status`,c.`title`,c.`amount`,c.`min_spend`,c.`valid_until`,c.`status` as batch_status
             from `xm_coupon_item` ci join `xm_coupon` c on c.`id`=ci.`coupon_id`
             where ci.`id`=? limit 1");
        $stmt->bind_param('i', $itemId);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $item = mysqli_fetch_assoc($res);
        mysqli_stmt_close($stmt);

        if (!$item || (int)$item['user_id'] !== $userId) {
            return array(false, null, '优惠券不存在');
        }
        if ($item['status'] !== 'unused') {
            return array(false, null, '该券已使用');
        }
        if ($item['batch_status'] !== 'on') {
            return array(false, null, '该券已停用');
        }
        if (!empty($item['valid_until']) && strtotime((string)$item['valid_until']) <= time()) {
            return array(false, null, '该券已过期');
        }
        /* 已被某笔待付款订单占用 → 不可用 */
        $occ = mysqli_prepare($connect,
            "select `order_no` from `xm_order`
             where `coupon_item_id`=? and `status`='pending' limit 1");
        $occ->bind_param('i', $itemId);
        mysqli_stmt_execute($occ);
        $res = mysqli_stmt_get_result($occ);
        $pending = mysqli_fetch_assoc($res);
        mysqli_stmt_close($occ);
        if ($pending) {
            return array(false, null, '该券已用于待付款订单 ' . $pending['order_no']);
        }
        if ($item['min_spend'] > 0 && $spend < (float)$item['min_spend']) {
            return array(false, null, '需满 ' . number_format((float)$item['min_spend'], 2) . ' 元才能使用');
        }
        return array(true, $item, '');
    }

    /** 核销（支付成功时调用）：unused → used，记录订单号 */
    public static function redeem($itemId, $orderNo)
    {
        global $connect;
        $itemId = xm_int($itemId, 0);
        $orderNo = (string)$orderNo;
        if ($itemId <= 0 || $orderNo === '') return false;

        $stmt = mysqli_prepare($connect,
            "update `xm_coupon_item` set `status`='used', `order_no`=?, `used_at`=now()
             where `id`=? and `status`='unused'");
        $stmt->bind_param('si', $orderNo, $itemId);
        mysqli_stmt_execute($stmt);
        $ok = mysqli_stmt_affected_rows($stmt) > 0;
        mysqli_stmt_close($stmt);
        return $ok;
    }

    /** 取消占用（收银台撤销用券 / 订单落库失败回滚用）。
     *  MySQL 的 SET 从左到右用旧值求值：先把优惠金额加回应付，再把券字段清零。 */
    public static function release($itemId, $orderNo = '')
    {
        global $connect;
        $itemId = xm_int($itemId, 0);
        if ($itemId <= 0) return false;

        $stmt = mysqli_prepare($connect,
            "update `xm_order`
             set `amount`=`amount`+`coupon_amount`, `coupon_amount`=0, `coupon_item_id`=0
             where `coupon_item_id`=? and `status`='pending'");
        if (!$stmt) return false;
        $stmt->bind_param('i', $itemId);
        mysqli_stmt_execute($stmt);
        $ok = mysqli_stmt_affected_rows($stmt) > 0;
        mysqli_stmt_close($stmt);
        return $ok;
    }

    /* ===================== 后台 ===================== */

    /** 创建券批次。返回 [ok, id, msg] */
    public static function adminCreate(array $d)
    {
        global $connect;
        $title = trim((string)($d['title'] ?? ''));
        $amount = round((float)($d['amount'] ?? 0), 2);
        $minSpend = round((float)($d['min_spend'] ?? 0), 2);
        $totalCount = xm_int($d['total_count'] ?? 0, 0);
        $validUntil = trim((string)($d['valid_until'] ?? ''));

        if ($title === '') return array(false, 0, '请填写券名');
        if (mb_strlen_safe($title) > 40) return array(false, 0, '券名过长（40 字以内）');
        if ($amount <= 0 || $amount > 100000) return array(false, 0, '面额必须大于 0 且不超过 100000');
        if ($minSpend < 0 || $minSpend > 100000) return array(false, 0, '满减门槛不合法');
        if ($totalCount < 0 || $totalCount > 1000000) return array(false, 0, '发放数量不合法（0=不限量）');
        $until = null;
        if ($validUntil !== '') {
            $ts = strtotime($validUntil);
            if ($ts === false || $ts <= time()) return array(false, 0, '有效期需晚于当前时间');
            $until = date('Y-m-d H:i:s', $ts);
        }

        $stmt = mysqli_prepare($connect,
            "insert into `xm_coupon` (`title`,`amount`,`min_spend`,`total_count`,`valid_until`,`created_by`)
             values (?,?,?,?,?,?)");
        if (!$stmt) return array(false, 0, '写入失败');
        $adminId = xm_int($d['created_by'] ?? 0, 0);
        $stmt->bind_param('sddisi', $title, $amount, $minSpend, $totalCount, $until, $adminId);
        $ok = mysqli_stmt_execute($stmt);
        $newId = $ok ? (int)mysqli_insert_id($connect) : 0;
        mysqli_stmt_close($stmt);
        return $ok ? array(true, $newId, '') : array(false, 0, '写入失败，请稍后重试');
    }

    /** 批次列表（带核销统计） */
    public static function adminList($page = 1, $size = 20)
    {
        global $connect;
        $page = max(1, xm_int($page, 1));
        $size = max(1, xm_int($size, 20));
        $offset = ($page - 1) * $size;

        $sql = "select c.*,
                  (select count(*) from `xm_coupon_item` ci where ci.`coupon_id`=c.`id`) as claimed_cnt,
                  (select count(*) from `xm_coupon_item` ci where ci.`coupon_id`=c.`id` and ci.`status`='used') as used_cnt
                from `xm_coupon` c order by c.`id` desc limit ? offset ?";
        try {
            $stmt = mysqli_prepare($connect, $sql);
            if (!$stmt) return array();
            $stmt->bind_param('ii', $size, $offset);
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

    public static function adminCount()
    {
        global $connect;
        $res = mysqli_query($connect, "select count(*) as c from `xm_coupon`");
        $row = $res ? mysqli_fetch_assoc($res) : null;
        return $row ? (int)$row['c'] : 0;
    }

    /** 停用 / 启用 */
    public static function adminToggle($id)
    {
        global $connect;
        $id = xm_int($id, 0);
        if ($id <= 0) return false;
        $stmt = mysqli_prepare($connect, "update `xm_coupon` set `status`=if(`status`='on','off','on') where `id`=?");
        $stmt->bind_param('i', $id);
        mysqli_stmt_execute($stmt);
        $ok = mysqli_stmt_affected_rows($stmt) > 0;
        mysqli_stmt_close($stmt);
        return $ok;
    }

    /** 删除批次（仅无人领取时可删；有领取记录只能停用） */
    public static function adminDelete($id)
    {
        global $connect;
        $id = xm_int($id, 0);
        if ($id <= 0) return false;

        $cnt = mysqli_prepare($connect, "select count(*) as c from `xm_coupon_item` where `coupon_id`=?");
        $cnt->bind_param('i', $id);
        mysqli_stmt_execute($cnt);
        $res = mysqli_stmt_get_result($cnt);
        $row = mysqli_fetch_assoc($res);
        mysqli_stmt_close($cnt);
        if ((int)($row['c'] ?? 0) > 0) return false;

        $stmt = mysqli_prepare($connect, "delete from `xm_coupon` where `id`=?");
        $stmt->bind_param('i', $id);
        mysqli_stmt_execute($stmt);
        $ok = mysqli_stmt_affected_rows($stmt) > 0;
        mysqli_stmt_close($stmt);
        return $ok;
    }

    private static function bind($stmt, $types, array $params)
    {
        if (empty($params)) return;
        $refs = array($types);
        foreach ($params as $k => $v) { $refs[] = &$params[$k]; }
        call_user_func_array(array($stmt, 'bind_param'), $refs);
    }
}
