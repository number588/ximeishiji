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
 *  inc/RedPacketRepository.php —— 红包（管理员发金币 / 用户领取）
 * ----------------------------------------------------------------------------
 *  数据表（建表脚本 admin/sql/upgrade-chat.sql）：
 *      xm_red_packet       一次发放 = 一个批次（金额、说明、有效期、总份数）
 *      xm_red_packet_item  每个用户一条待领取记录（唯一键 packet_id+user_id 防重复发）
 *
 *  设计要点：
 *    1. 「发放」只写明细，不直接加金币 —— 用户必须自己点「领取」才到账，
 *       这样才有领取记录、领取率，也避免直接改余额无法追溯。
 *    2. 领取时在一个事务里做三件事：明细置 claimed → 批次 claimed_count+1 →
 *       加用户金币并写一条 xm_recharge 流水（status='gift'），可对账、可回查。
 *    3. 有效期：forever=永久；days=N 天后；date=指定日期当天 23:59:59 截止。
 *       过期判断在读的时候做（isExpired），列表查询顺带把超时的标成 expired，
 *       不依赖定时任务，本地/低配主机也能跑。
 * ============================================================================
 */

if (!defined('XM_INC')) {
    exit('Access Denied');
}

class RedPacketRepository
{
    /** 单人红包金额上限（金币） */
    const MAX_COINS = 100000;

    /** 一次发放最多覆盖多少用户（防止误操作一次给几十万人发） */
    const MAX_ITEMS = 200000;

    /* ------------------------------------------------------------------
     * 一、发放
     * ------------------------------------------------------------------ */

    /**
     * 发放红包
     *
     * @param string     $title      红包标题（用户可见）
     * @param string     $note       发放说明（用户可见）
     * @param float      $coins      每人金币
     * @param array|null $userIds    null=全部用户；数组=指定用户 id
     * @param string     $expireType forever / days / date
     * @param int        $expireDays expireType=days 时有效
     * @param string     $expireDate expireType=date 时的 Y-m-d
     * @param int        $adminId    操作管理员
     * @return array [bool 成功, string 提示, string 批次号, int 份数]
     */
    public static function create($title, $note, $coins, $userIds, $expireType, $expireDays, $expireDate, $adminId)
    {
        global $connect;

        $title = trim((string)$title);
        $note  = trim((string)$note);
        $coins = round((float)$coins, 2);

        if ($title === '') {
            return array(false, '请填写红包标题', '', 0);
        }
        if ($coins <= 0 || $coins > self::MAX_COINS) {
            return array(false, '红包金额需在 0.01 ~ ' . self::MAX_COINS . ' 金币之间', '', 0);
        }

        /* 有效期 → 截止时间 */
        $expireAt = null;
        if ($expireType === 'days') {
            $days = (int)$expireDays;
            if ($days < 1 || $days > 3650) {
                return array(false, '有效天数需在 1 ~ 3650 天之间', '', 0);
            }
            $expireAt = date('Y-m-d H:i:s', strtotime('+' . $days . ' days'));
        } elseif ($expireType === 'date') {
            $expireDate = trim((string)$expireDate);
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $expireDate)) {
                return array(false, '请选择有效的截止日期', '', 0);
            }
            $expireAt = $expireDate . ' 23:59:59';
            if (strtotime($expireAt) <= time()) {
                return array(false, '截止日期必须晚于今天', '', 0);
            }
        } else {
            $expireType = 'forever';
            $expireAt   = null;
        }

        /* 目标用户 → 统一成 id 数组；null 表示全部 */
        $all = ($userIds === null);
        $ids = array();
        if (!$all) {
            foreach ((array)$userIds as $v) {
                $v = (int)$v;
                if ($v > 0) { $ids[$v] = $v; }
            }
            $ids = array_values($ids);
            if (empty($ids)) {
                return array(false, '请至少选择一个用户', '', 0);
            }
            if (count($ids) > self::MAX_ITEMS) {
                return array(false, '一次最多发放给 ' . self::MAX_ITEMS . ' 位用户', '', 0);
            }
        }

        $batchNo = 'RPT' . date('ymdHis') . strtoupper(substr(md5(uniqid('', true)), 0, 6));
        $adminId = (int)$adminId;

        mysqli_begin_transaction($connect);

        $stmt = mysqli_prepare($connect,
            "insert into `xm_red_packet`
               (`batch_no`,`title`,`note`,`coins`,`target_type`,`total_count`,`claimed_count`,`expire_type`,`expire_at`,`created_by`)
             values (?,?,?,?,?,0,0,?,?,?)");
        $targetType = $all ? 'all' : 'user';
        $stmt->bind_param('sssdsssi', $batchNo, $title, $note, $coins, $targetType, $expireType, $expireAt, $adminId);
        $ok = mysqli_stmt_execute($stmt);
        $packetId = $ok ? (int)mysqli_insert_id($connect) : 0;
        mysqli_stmt_close($stmt);

        if ($packetId <= 0) {
            mysqli_rollback($connect);
            return array(false, '创建红包失败，请重试', '', 0);
        }

        $count = 0;

        if ($all) {
            /* 全部用户：一条 INSERT ... SELECT 搞定，避免循环 */
            $res = mysqli_query($connect,
                "insert into `xm_red_packet_item` (`packet_id`,`user_id`,`coins`,`status`)
                 select {$packetId}, `id`, {$coins}, 'pending' from `news_user_vip_2`");
            if (!$res) {
                mysqli_rollback($connect);
                return array(false, '发放失败：' . mysqli_error($connect), '', 0);
            }
            $count = (int)mysqli_affected_rows($connect);
        } else {
            /* 指定用户：先过滤掉不存在的 id，再逐条插入 */
            $safe = array();
            foreach ($ids as $id) { $safe[] = (int)$id; }
            $in = implode(',', $safe);
            $exist = array();
            $res = mysqli_query($connect, "select `id` from `news_user_vip_2` where `id` in ({$in})");
            while ($res && ($row = mysqli_fetch_assoc($res))) {
                $exist[] = (int)$row['id'];
            }
            if (empty($exist)) {
                mysqli_rollback($connect);
                return array(false, '选中的用户都不存在', '', 0);
            }
            if (count($exist) > self::MAX_ITEMS) {
                mysqli_rollback($connect);
                return array(false, '一次最多发放给 ' . self::MAX_ITEMS . ' 位用户', '', 0);
            }

            $stmt = mysqli_prepare($connect,
                "insert into `xm_red_packet_item` (`packet_id`,`user_id`,`coins`,`status`) values (?,?,?,'pending')");
            foreach ($exist as $uid) {
                $stmt->bind_param('iid', $packetId, $uid, $coins);
                if (mysqli_stmt_execute($stmt)) { $count++; }
            }
            mysqli_stmt_close($stmt);
        }

        if ($count <= 0) {
            mysqli_rollback($connect);
            return array(false, '没有可发放的用户', '', 0);
        }

        $stmt = mysqli_prepare($connect, "update `xm_red_packet` set `total_count`=? where `id`=?");
        $stmt->bind_param('ii', $count, $packetId);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        mysqli_commit($connect);
        return array(true, '', $batchNo, $count);
    }

    /* ------------------------------------------------------------------
     * 二、过期处理
     * ------------------------------------------------------------------ */

    /** 把已超时还没领的明细标成 expired（读取时顺带调用，无需定时任务） */
    public static function expireOld()
    {
        global $connect;
        mysqli_query($connect,
            "update `xm_red_packet_item` i
             join `xm_red_packet` p on p.`id`=i.`packet_id`
             set i.`status`='expired'
             where i.`status`='pending' and p.`expire_at` is not null and p.`expire_at` < now()");
    }

    /* ------------------------------------------------------------------
     * 三、用户端
     * ------------------------------------------------------------------ */

    /** 我可领取的红包（未过期、未领取；快到期的排前面） */
    public static function userAvailable($uid)
    {
        global $connect;
        $uid = (int)$uid;
        self::expireOld();

        $stmt = mysqli_prepare($connect,
            "select i.`id`, i.`coins`, i.`created_at`, p.`id` as packet_id, p.`batch_no`,
                    p.`title`, p.`note`, p.`expire_at`, p.`created_at` as packet_time
             from `xm_red_packet_item` i
             join `xm_red_packet` p on p.`id`=i.`packet_id`
             where i.`user_id`=? and i.`status`='pending'
               and (p.`expire_at` is null or p.`expire_at` > now())
             order by (p.`expire_at` is null) asc, p.`expire_at` asc, p.`id` desc");
        $stmt->bind_param('i', $uid);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $out = array();
        while ($res && ($row = mysqli_fetch_assoc($res))) {
            $out[] = $row;
        }
        mysqli_stmt_close($stmt);
        return $out;
    }

    /** 可领取红包数量（用户侧边栏角标） */
    public static function userAvailableCount($uid)
    {
        global $connect;
        $uid = (int)$uid;
        self::expireOld();
        $res = mysqli_query($connect,
            "select count(*) as c from `xm_red_packet_item` i
             join `xm_red_packet` p on p.`id`=i.`packet_id`
             where i.`user_id`={$uid} and i.`status`='pending'
               and (p.`expire_at` is null or p.`expire_at` > now())");
        return $res ? (int)mysqli_fetch_assoc($res)['c'] : 0;
    }

    /** 领取 / 已过期的历史记录 */
    public static function userHistory($uid, $limit = 60)
    {
        global $connect;
        $uid = (int)$uid;
        $limit = max(1, (int)$limit);
        self::expireOld();

        $stmt = mysqli_prepare($connect,
            "select i.`id`, i.`coins`, i.`status`, i.`claimed_at`, i.`created_at` as got_at,
                    p.`batch_no`, p.`title`, p.`note`, p.`expire_at`
             from `xm_red_packet_item` i
             join `xm_red_packet` p on p.`id`=i.`packet_id`
             where i.`user_id`=? and i.`status` in ('claimed','expired')
             order by i.`id` desc limit {$limit}");
        $stmt->bind_param('i', $uid);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $out = array();
        while ($res && ($row = mysqli_fetch_assoc($res))) {
            $out[] = $row;
        }
        mysqli_stmt_close($stmt);
        return $out;
    }

    /**
     * 领取红包（原子：明细锁定 → 置已领 → 批次计数 +1 → 加金币 + 写流水）
     * @return array [bool, string 提示, float 金额]
     */
    public static function claim($uid, $itemId)
    {
        global $connect;
        $uid    = (int)$uid;
        $itemId = (int)$itemId;
        if ($uid <= 0 || $itemId <= 0) {
            return array(false, '参数有误', 0);
        }

        mysqli_begin_transaction($connect);

        /* 加 FOR UPDATE 锁住这一行：双击 / 并发请求只会有一次成功 */
        $stmt = mysqli_prepare($connect,
            "select i.*, p.`expire_at`, p.`title`
             from `xm_red_packet_item` i
             join `xm_red_packet` p on p.`id`=i.`packet_id`
             where i.`id`=? and i.`user_id`=? limit 1 for update");
        $stmt->bind_param('ii', $itemId, $uid);
        mysqli_stmt_execute($stmt);
        $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);

        if (!$row) {
            mysqli_rollback($connect);
            return array(false, '红包不存在', 0);
        }
        if ($row['status'] !== 'pending') {
            mysqli_rollback($connect);
            return array(false, $row['status'] === 'claimed' ? '这个红包已经领过了' : '这个红包已过期', 0);
        }
        if (!empty($row['expire_at']) && strtotime($row['expire_at']) < time()) {
            $stmt = mysqli_prepare($connect, "update `xm_red_packet_item` set `status`='expired' where `id`=?");
            $stmt->bind_param('i', $itemId);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
            mysqli_commit($connect);
            return array(false, '这个红包已过期', 0);
        }

        $coins = (float)$row['coins'];

        $stmt = mysqli_prepare($connect,
            "update `xm_red_packet_item` set `status`='claimed', `claimed_at`=now() where `id`=? and `status`='pending'");
        $stmt->bind_param('i', $itemId);
        mysqli_stmt_execute($stmt);
        $affected = mysqli_stmt_affected_rows($stmt);
        mysqli_stmt_close($stmt);

        if ($affected < 1) {
            mysqli_rollback($connect);
            return array(false, '这个红包已经领过了', 0);
        }

        $packetId = (int)$row['packet_id'];
        mysqli_query($connect, "update `xm_red_packet` set `claimed_count`=`claimed_count`+1 where `id`={$packetId}");

        /* 金币到账 */
        if (!UserRepository::addCoins($uid, $coins)) {
            mysqli_rollback($connect);
            return array(false, '到账失败，请稍后重试', 0);
        }

        /* 写一条流水，用户「充值记录」与后台「充值管理」都能看到（amount=0，不算现金收入） */
        $tradeNo = 'GFT' . date('ymdHis') . strtoupper(substr(md5(uniqid('', true)), 0, 6));
        $zero    = 0.0;
        $status  = 'gift';
        $driver  = 'redpacket';
        $stmt = mysqli_prepare($connect,
            "insert into `xm_recharge` (`user_id`,`amount`,`coins`,`status`,`pay_driver`,`paid_at`,`trade_no`)
             values (?,?,?,?,?,now(),?)");
        $stmt->bind_param('iddsss', $uid, $zero, $coins, $status, $driver, $tradeNo);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        mysqli_commit($connect);
        return array(true, '', $coins);
    }

    /* ------------------------------------------------------------------
     * 四、管理端
     * ------------------------------------------------------------------ */

    /** 发放记录（带每批次的份数/已领/待领/过期统计） */
    public static function listBatches($limit = 100)
    {
        global $connect;
        $limit = max(1, (int)$limit);
        self::expireOld();

        $res = mysqli_query($connect,
            "select p.*,
                    (select count(*) from `xm_red_packet_item` i where i.`packet_id`=p.`id`) as item_count,
                    (select count(*) from `xm_red_packet_item` i where i.`packet_id`=p.`id` and i.`status`='claimed') as claimed_count_live,
                    (select count(*) from `xm_red_packet_item` i where i.`packet_id`=p.`id` and i.`status`='pending') as pending_count,
                    (select count(*) from `xm_red_packet_item` i where i.`packet_id`=p.`id` and i.`status`='expired') as expired_count
             from `xm_red_packet` p
             order by p.`id` desc limit {$limit}");
        $out = array();
        while ($res && ($row = mysqli_fetch_assoc($res))) {
            $out[] = $row;
        }
        return $out;
    }

    public static function batch($id)
    {
        global $connect;
        $id = (int)$id;
        $stmt = mysqli_prepare($connect,
            "select p.*, a.`username` as admin_name from `xm_red_packet` p
             left join `xm_admin` a on a.`id`=p.`created_by`
             where p.`id`=? limit 1");
        $stmt->bind_param('i', $id);
        mysqli_stmt_execute($stmt);
        $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);
        return $row ?: null;
    }

    /** 某批次的领取明细（可按状态过滤） */
    public static function items($packetId, $status = '', $limit = 500)
    {
        global $connect;
        $packetId = (int)$packetId;
        $limit = max(1, (int)$limit);
        $w = "i.`packet_id`={$packetId}";
        if ($status !== '') {
            $w .= " and i.`status`='" . mysqli_real_escape_string($connect, $status) . "'";
        }

        $res = mysqli_query($connect,
            "select i.*, u.`zuser`, u.`xm_nickname`
             from `xm_red_packet_item` i
             left join `news_user_vip_2` u on u.`id`=i.`user_id`
             where {$w}
             order by (i.`status`='claimed') desc, i.`claimed_at` desc, i.`id` desc
             limit {$limit}");
        $out = array();
        while ($res && ($row = mysqli_fetch_assoc($res))) {
            $out[] = $row;
        }
        return $out;
    }

    /** 全局统计：批次 / 总份数 / 已领 / 待领 / 过期 / 已发金币 / 已领金币 */
    public static function stats()
    {
        global $connect;
        self::expireOld();

        $out = array(
            'batches' => 0, 'items' => 0, 'claimed' => 0, 'pending' => 0, 'expired' => 0,
            'coins_issued' => 0.0, 'coins_claimed' => 0.0,
        );

        $res = mysqli_query($connect, "select count(*) as c from `xm_red_packet`");
        if ($res) { $out['batches'] = (int)mysqli_fetch_assoc($res)['c']; }

        $res = mysqli_query($connect,
            "select count(*) as items,
                    sum(`status`='claimed') as claimed,
                    sum(`status`='pending') as pending,
                    sum(`status`='expired') as expired,
                    ifnull(sum(`coins`),0) as coins_issued,
                    ifnull(sum(if(`status`='claimed',`coins`,0)),0) as coins_claimed
             from `xm_red_packet_item`");
        if ($res && ($row = mysqli_fetch_assoc($res))) {
            $out['items']         = (int)$row['items'];
            $out['claimed']       = (int)$row['claimed'];
            $out['pending']       = (int)$row['pending'];
            $out['expired']       = (int)$row['expired'];
            $out['coins_issued']  = (float)$row['coins_issued'];
            $out['coins_claimed'] = (float)$row['coins_claimed'];
        }
        return $out;
    }

    /** 某用户累计领到的红包金币（用户管理页可展示） */
    public static function userClaimedTotal($uid)
    {
        global $connect;
        $uid = (int)$uid;
        $res = mysqli_query($connect,
            "select ifnull(sum(`coins`),0) as s from `xm_red_packet_item`
             where `user_id`={$uid} and `status`='claimed'");
        return $res ? (float)mysqli_fetch_assoc($res)['s'] : 0.0;
    }
}
