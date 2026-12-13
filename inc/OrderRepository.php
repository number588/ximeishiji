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
 *  inc/OrderRepository.php —— 订单
 * ----------------------------------------------------------------------------
 *  OrderRepository::create($userId,$goods,$payType,$status)
 *  OrderRepository::markPaid($orderNo)
 *  OrderRepository::findByNo($orderNo)
 *  OrderRepository::hasPaid($userId,$goodsId)     是否已购买（重复购买直接放行）
 *  OrderRepository::latestOfUserGoods($userId,$goodsId)
 *  OrderRepository::listByUser($userId,$limit)    我的订单
 * ============================================================================
 */

if (!defined('XM_INC')) {
    exit('Access Denied');
}

class OrderRepository
{
    public static function create($userId, array $goods, $payType, $status = 'pending', $amountOverride = null,
                                  $couponItemId = 0, $couponAmount = 0.0, $addressId = 0)
    {
        global $connect;

        $userId = xm_int($userId, 0);
        if ($userId <= 0 || empty($goods['id'])) {
            return null;
        }

        /* ★ 收货地址快照（2026-12-06）：优先用传入的 address_id（须属于该用户），
             否则用默认地址。把地址文本固化进订单，用户以后改/删地址也不影响历史订单。 */
        $addressId   = xm_int($addressId, 0);
        $addr        = $addressId > 0 ? AddressRepository::get($userId, $addressId) : null;
        if (!$addr) {
            $addr = AddressRepository::defaultOf($userId);
        }
        $addressSnapshot = $addr ? AddressRepository::snapshotText($addr) : '';

        $no = date('ymdHis') . strtoupper(substr(md5(uniqid('', true)), 0, 10));
        $price = $amountOverride !== null
            ? round((float)$amountOverride, 2)
            : round((float)$goods['xm_price'], 2);
        if ($price < 0) $price = 0;
        $gtype = ($goods['xm_goods_type'] ?? '') === 'virtual' ? 'virtual' : 'physical';
        $payType = $payType === 'coin' ? 'coin' : 'cash';
        $couponItemId = xm_int($couponItemId, 0);
        $couponAmount = round((float)$couponAmount, 2);

        $stmt = mysqli_prepare($connect,
            "insert into `xm_order`
             (`order_no`,`user_id`,`goods_id`,`goods_title`,`goods_type`,`pay_type`,`amount`,`coupon_item_id`,`coupon_amount`,`status`,`address_id`,`address_snapshot`)
             values (?,?,?,?,?,?,?,?,?,?,?,?)");
        $statusV = $status === 'paid' ? 'paid' : 'pending';
        $title = (string)$goods['title'];
        $addrId = $addr ? (int)$addr['id'] : 0;
        $stmt->bind_param('siisssdidsis', $no, $userId, $goods['id'], $title, $gtype, $payType,
                          $price, $couponItemId, $couponAmount, $statusV, $addrId, $addressSnapshot);
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        return $ok ? $no : null;
    }

    public static function markPaid($orderNo)
    {
        global $connect;

        $orderNo = (string)$orderNo;
        $stmt = mysqli_prepare($connect,
            "select `id`,`goods_id`,`goods_type`,`coupon_item_id` from `xm_order` where `order_no`=? and `status`='pending' limit 1");
        $stmt->bind_param('s', $orderNo);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $pending = mysqli_fetch_assoc($res);
        mysqli_stmt_close($stmt);
        if (!$pending) {
            return false;   // 不是待付款状态（可能已结算过），幂等返回失败
        }

        /* 先扣库存：售罄时订单照常放行（钱已收），但库存不会减成负数 */
        GoodsRepository::deductStock((int)$pending['goods_id']);

        /* ★ 虚拟商品：支付成功即默认发货成功，无需管理员填快递单号；
           货单号固定写「虚拟商品」，后台购买详情里也这样显示。 */
        $isVirtual = isset($pending['goods_type']) && $pending['goods_type'] === 'virtual';
        $sql = $isVirtual
            ? "update `xm_order` set `status`='shipped', `paid_at`=now(), `ship_time`=now(), `express_no`='虚拟商品' where `order_no`=? and `status`='pending'"
            : "update `xm_order` set `status`='paid', `paid_at`=now() where `order_no`=? and `status`='pending'";
        $stmt = mysqli_prepare($connect, $sql);
        $stmt->bind_param('s', $orderNo);
        mysqli_stmt_execute($stmt);
        $affected = mysqli_stmt_affected_rows($stmt);
        mysqli_stmt_close($stmt);

        /* 到账核销优惠券（若有） */
        if ($affected > 0 && (int)$pending['coupon_item_id'] > 0) {
            CouponRepository::redeem((int)$pending['coupon_item_id'], $orderNo);
        }
        return $affected > 0;
    }

    public static function findByNo($orderNo)
    {
        global $connect;
        $orderNo = (string)$orderNo;
        $stmt = mysqli_prepare($connect, "select * from `xm_order` where `order_no`=? limit 1");
        $stmt->bind_param('s', $orderNo);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $row = mysqli_fetch_assoc($res);
        mysqli_stmt_close($stmt);
        return $row ?: null;
    }

    public static function hasPaid($userId, $goodsId)
    {
        global $connect;
        $userId = xm_int($userId, 0);
        $goodsId = xm_int($goodsId, 0);
        if ($userId <= 0 || $goodsId <= 0) return false;

        /* ★ 虚拟商品支付成功后会自动置为 shipped（默认发货成功），
           所以「已购买」判定必须同时认 paid 和 shipped，否则用户会拿不到下载权限。 */
        $stmt = mysqli_prepare($connect,
            "select `id` from `xm_order`
             where `user_id`=? and `goods_id`=? and `status` in ('paid','shipped')
             order by `id` desc limit 1");
        $stmt->bind_param('ii', $userId, $goodsId);
        mysqli_stmt_execute($stmt);
        $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);
        return $row !== null;
    }

    public static function latestOfUserGoods($userId, $goodsId, $status = '')
    {
        global $connect;

        $userId = xm_int($userId, 0);
        $goodsId = xm_int($goodsId, 0);
        if ($userId <= 0 || $goodsId <= 0) return null;

        $sql = "select * from `xm_order` where `user_id`=? and `goods_id`=?";
        $types = 'ii'; $params = array($userId, $goodsId);
        if ($status !== '') {
            $sql .= " and `status`=?";
            $types .= 's'; $params[] = $status;
        }
        $sql .= " order by `id` desc limit 1";

        $stmt = mysqli_prepare($connect, $sql);
        self::bind($stmt, $types, $params);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $row = mysqli_fetch_assoc($res);
        mysqli_stmt_close($stmt);
        return $row ?: null;
    }

    public static function listByUser($userId, $limit = 20)
    {
        global $connect;

        $userId = xm_int($userId, 0);
        $limit = max(1, xm_int($limit, 20));
        $stmt = mysqli_prepare($connect,
            "select * from `xm_order` where `user_id`=? order by `id` desc limit ?");
        $stmt->bind_param('ii', $userId, $limit);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $list = array();
        while ($row = mysqli_fetch_assoc($res)) { $list[] = $row; }
        mysqli_stmt_close($stmt);
        return $list;
    }

    /* ========================================================================
       后台（admin/orders.php）用的查询 / 改状态方法
       ======================================================================== */

    /**
     * 后台订单列表。
     * @param array $filters status(pending|paid|shipped) / pay_type(coin|cash) / kw(订单号或商品名)
     */
    public static function adminList(array $filters = array(), $page = 1, $size = 20)
    {
        global $connect;

        $page = max(1, xm_int($page, 1));
        $size = max(1, xm_int($size, 20));
        $offset = ($page - 1) * $size;

        $types = ''; $params = array();
        $where = self::adminWhere($filters, $types, $params);

        $sql = "select * from `xm_order` $where order by `id` desc limit ? offset ?";
        $types .= 'ii'; $params[] = $size; $params[] = $offset;

        $stmt = mysqli_prepare($connect, $sql);
        self::bind($stmt, $types, $params);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $list = array();
        while ($row = mysqli_fetch_assoc($res)) { $list[] = $row; }
        mysqli_stmt_close($stmt);
        return $list;
    }

    /** 后台订单总数（与列表同一套筛选条件） */
    public static function adminCount(array $filters = array())
    {
        global $connect;

        $types = ''; $params = array();
        $where = self::adminWhere($filters, $types, $params);
        $sql = "select count(*) as c from `xm_order` $where";

        $stmt = mysqli_prepare($connect, $sql);
        if (empty($params)) {
            $res = mysqli_query($connect, $sql);
            $row = $res ? mysqli_fetch_assoc($res) : null;
            return $row ? (int)$row['c'] : 0;
        }
        self::bind($stmt, $types, $params);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $row = mysqli_fetch_assoc($res);
        mysqli_stmt_close($stmt);
        return $row ? (int)$row['c'] : 0;
    }

    /**
     * 后台把订单标记为已付款（用于线下收款 / 演示场景）。
     * 只允许 pending → paid，避免把已发货订单改回去。到账同时扣 1 件库存。
     * ★ 虚拟商品直接 pending → shipped（express_no=虚拟商品），无需人工发货。
     */
    public static function adminMarkPaid($id)
    {
        global $connect;

        $id = xm_int($id, 0);
        if ($id <= 0) return false;

        $order = self::adminFind($id);
        if (!$order || $order['status'] !== 'pending') return false;

        GoodsRepository::deductStock((int)$order['goods_id']);

        /* 虚拟商品人工标记收款后同样自动发货，避免管理员还要填快递单号 */
        $isVirtual = isset($order['goods_type']) && $order['goods_type'] === 'virtual';
        $sql = $isVirtual
            ? "update `xm_order` set `status`='shipped', `paid_at`=now(), `ship_time`=now(), `express_no`='虚拟商品' where `id`=? and `status`='pending'"
            : "update `xm_order` set `status`='paid', `paid_at`=now() where `id`=? and `status`='pending'";
        $stmt = mysqli_prepare($connect, $sql);
        if (!$stmt) return false;
        $stmt->bind_param('i', $id);
        mysqli_stmt_execute($stmt);
        $ok = mysqli_stmt_affected_rows($stmt) > 0;
        mysqli_stmt_close($stmt);

        if ($ok && (int)$order['coupon_item_id'] > 0) {
            CouponRepository::redeem((int)$order['coupon_item_id'], (string)$order['order_no']);
        }
        return $ok;
    }

    /** 后台发货：paid → shipped，记录快递单号与发货时间 */
    public static function adminShip($id, $expressNo)
    {
        global $connect;

        $id = xm_int($id, 0);
        if ($id <= 0) return false;

        $no = trim((string)$expressNo);
        $stmt = mysqli_prepare($connect,
            "update `xm_order` set `status`='shipped', `express_no`=?, `ship_time`=now()
             where `id`=? and `status`='paid'");
        if (!$stmt) return false;
        $stmt->bind_param('si', $no, $id);
        mysqli_stmt_execute($stmt);
        $ok = mysqli_stmt_affected_rows($stmt) > 0;
        mysqli_stmt_close($stmt);
        return $ok;
    }

    /** 后台按 id 取单条订单 */
    public static function adminFind($id)
    {
        global $connect;

        $id = xm_int($id, 0);
        if ($id <= 0) return null;

        $stmt = mysqli_prepare($connect, "select * from `xm_order` where `id`=? limit 1");
        $stmt->bind_param('i', $id);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $row = mysqli_fetch_assoc($res);
        mysqli_stmt_close($stmt);
        return $row ?: null;
    }

    /** 后台筛选 WHERE */
    private static function adminWhere(array $filters, &$types, &$params)
    {
        $where = "where 1";

        $status = isset($filters['status']) ? (string)$filters['status'] : '';
        if (in_array($status, array('pending', 'paid', 'shipped'), true)) {
            $where .= " and `status`=?";
            $types .= 's'; $params[] = $status;
        }

        $payType = isset($filters['pay_type']) ? (string)$filters['pay_type'] : '';
        if (in_array($payType, array('coin', 'cash'), true)) {
            $where .= " and `pay_type`=?";
            $types .= 's'; $params[] = $payType;
        }

        $kw = isset($filters['kw']) ? trim((string)$filters['kw']) : '';
        if ($kw !== '') {
            $like = '%' . str_replace(array('\\', '%', '_'), array('\\\\', '\\%', '\\_'), $kw) . '%';
            $where .= " and (`order_no` like ? escape '\\\\' or `goods_title` like ? escape '\\\\')";
            $types .= 'ss'; $params[] = $like; $params[] = $like;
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

    /* ------------------------------------------------------------------
     * 以下三个方法服务于 pay/ 在线支付模块（2026-10-29 新增）
     * ------------------------------------------------------------------ */

    /** 记录该订单用哪个渠道收款（首次进收银台时绑定，之后不变） */
    public static function setPayDriver($orderNo, $driver)
    {
        global $connect;
        $orderNo = (string)$orderNo;
        $driver  = (string)$driver;
        $stmt = mysqli_prepare($connect, "update `xm_order` set `pay_driver`=? where `order_no`=?");
        $stmt->bind_param('ss', $driver, $orderNo);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    }

    /** 微信个人收款码：买家点「我已完成付款」的时间（仅待付款订单） */
    public static function setClaimed($orderNo)
    {
        global $connect;
        $orderNo = (string)$orderNo;
        $stmt = mysqli_prepare($connect,
            "update `xm_order` set `claimed_at`=now() where `order_no`=? and `status`='pending'");
        $stmt->bind_param('s', $orderNo);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    }
}
