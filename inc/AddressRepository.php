<?php

/**
 * ============================================================================
 *  版权所有 (c) amulet365
 *  联系邮箱：706306221@qq.com
 *  未经授权，不得复制、传播或用于商业用途。
 * ============================================================================
 *  inc/AddressRepository.php —— 用户收货地址（每用户最多 5 条）
 * ----------------------------------------------------------------------------
 *  对外方法：
 *    listOf($userId)              某用户的地址列表（默认地址排最前）
 *    get($userId, $id)            取单条（必须属于该用户）
 *    defaultOf($userId)           取默认地址（没有则取最近一条）
 *    add($userId, $data)          新增，返回 array(ok, msg/id)
 *    update($userId, $id, $data)  修改
 *    remove($userId, $id)         删除
 *    setDefault($userId, $id)     设为默认（同时清掉其它默认）
 *
 *  下单时：前台传 address_id → 下单逻辑读该地址并生成 address_snapshot 快照，
 *         用户以后改/删地址也不影响历史订单显示。
 * ============================================================================
 */

if (!defined('XM_INC')) {
    exit('Access Denied');
}

class AddressRepository
{
    const MAX = 5;

    /** 地址列表，默认地址排最前 */
    public static function listOf($userId)
    {
        global $connect;
        $userId = (int)$userId;
        if ($userId <= 0) return array();
        $stmt = mysqli_prepare($connect,
            "select * from `xm_address` where `user_id`=? order by `is_default` desc, `id` desc");
        $stmt->bind_param('i', $userId);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $rows = array();
        while ($row = mysqli_fetch_assoc($res)) {
            $rows[] = $row;
        }
        mysqli_stmt_close($stmt);
        return $rows;
    }

    /** 取单条（强制校验归属） */
    public static function get($userId, $id)
    {
        global $connect;
        $stmt = mysqli_prepare($connect,
            "select * from `xm_address` where `id`=? and `user_id`=? limit 1");
        $uid = (int)$userId;
        $aid = (int)$id;
        $stmt->bind_param('ii', $aid, $uid);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $row = mysqli_fetch_assoc($res);
        mysqli_stmt_close($stmt);
        return $row ? $row : null;
    }

    /** 默认地址（没有就返回最近一条，再没有返回 null） */
    public static function defaultOf($userId)
    {
        global $connect;
        $stmt = mysqli_prepare($connect,
            "select * from `xm_address` where `user_id`=? order by `is_default` desc, `id` desc limit 1");
        $uid = (int)$userId;
        $stmt->bind_param('i', $uid);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $row = mysqli_fetch_assoc($res);
        mysqli_stmt_close($stmt);
        return $row ? $row : null;
    }

    /** 把地址拼成一行文本（用于订单快照） */
    public static function snapshotText($addr)
    {
        if (!$addr) return '';
        return trim((string)($addr['receiver'] ?? '')) . ' | '
             . trim((string)($addr['phone'] ?? '')) . ' | '
             . trim((string)($addr['region'] ?? '')) . ' '
             . trim((string)($addr['detail'] ?? ''));
    }

    /** 校验并规范化字段，返回 array(数据, 错误) */
    private static function normalize($data)
    {
        $receiver = xm_cut(trim((string)($data['receiver'] ?? '')), 40);
        $phone    = xm_cut(trim((string)($data['phone'] ?? '')), 30);
        $region   = xm_cut(trim((string)($data['region'] ?? '')), 120);
        $detail   = xm_cut(trim((string)($data['detail'] ?? '')), 255);
        if ($receiver === '') return array(null, '请填写收货人姓名');
        if (!preg_match('/^[0-9+\-\s()]{6,30}$/', $phone)) return array(null, '联系电话格式不正确');
        if ($region === '') return array(null, '请填写省市区');
        if ($detail === '') return array(null, '请填写详细地址');
        return array(array(
            'receiver' => $receiver,
            'phone'    => $phone,
            'region'   => $region,
            'detail'   => $detail,
        ), '');
    }

    /** 新增（最多 5 条）；第一条自动设为默认 */
    public static function add($userId, array $data)
    {
        global $connect;
        $userId = (int)$userId;
        if ($userId <= 0) return array(false, '请先登录');
        $cnt = count(self::listOf($userId));
        if ($cnt >= self::MAX) return array(false, '最多只能添加 ' . self::MAX . ' 个收货地址，请先删除一个');

        list($v, $err) = self::normalize($data);
        if ($err !== '') return array(false, $err);
        $isDefault = (!empty($data['is_default']) || $cnt === 0) ? 1 : 0;

        if ($isDefault) {
            mysqli_query($connect, "update `xm_address` set `is_default`=0 where `user_id`=" . $userId);
        }
        $stmt = mysqli_prepare($connect,
            "insert into `xm_address` (`user_id`,`receiver`,`phone`,`region`,`detail`,`is_default`)
             values (?,?,?,?,?,?)");
        $stmt->bind_param('issssi', $userId, $v['receiver'], $v['phone'], $v['region'], $v['detail'], $isDefault);
        $ok = mysqli_stmt_execute($stmt);
        $newId = mysqli_insert_id($connect);
        mysqli_stmt_close($stmt);
        return $ok ? array(true, $newId) : array(false, '保存失败，请稍后重试');
    }

    /** 修改 */
    public static function update($userId, $id, array $data)
    {
        global $connect;
        $old = self::get($userId, $id);
        if (!$old) return array(false, '地址不存在');
        list($v, $err) = self::normalize($data);
        if ($err !== '') return array(false, $err);
        $isDefault = !empty($data['is_default']) ? 1 : 0;

        if ($isDefault) {
            mysqli_query($connect, "update `xm_address` set `is_default`=0 where `user_id`=" . (int)$userId);
        }
        $stmt = mysqli_prepare($connect,
            "update `xm_address` set `receiver`=?,`phone`=?,`region`=?,`detail`=?,`is_default`=? where `id`=? and `user_id`=?");
        $aid = (int)$id;
        $uid = (int)$userId;
        $stmt->bind_param('ssssiii', $v['receiver'], $v['phone'], $v['region'], $v['detail'], $isDefault, $aid, $uid);
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        return $ok ? array(true, '地址已更新') : array(false, '保存失败');
    }

    /** 删除；若删的是默认地址，自动把剩下最近的一条设为默认 */
    public static function remove($userId, $id)
    {
        global $connect;
        $old = self::get($userId, $id);
        if (!$old) return array(false, '地址不存在');
        $uid = (int)$userId;
        $aid = (int)$id;
        $stmt = mysqli_prepare($connect, "delete from `xm_address` where `id`=? and `user_id`=?");
        $stmt->bind_param('ii', $aid, $uid);
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        if ($ok && (int)$old['is_default'] === 1) {
            mysqli_query($connect,
                "update `xm_address` set `is_default`=1 where `user_id`=" . $uid . " order by `id` desc limit 1");
        }
        return $ok ? array(true, '地址已删除') : array(false, '删除失败');
    }

    /** 设为默认 */
    public static function setDefault($userId, $id)
    {
        global $connect;
        $old = self::get($userId, $id);
        if (!$old) return array(false, '地址不存在');
        $uid = (int)$userId;
        mysqli_query($connect, "update `xm_address` set `is_default`=0 where `user_id`=" . $uid);
        $stmt = mysqli_prepare($connect, "update `xm_address` set `is_default`=1 where `id`=? and `user_id`=?");
        $aid = (int)$id;
        $stmt->bind_param('ii', $aid, $uid);
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        return $ok ? array(true, '已设为默认地址') : array(false, '操作失败');
    }
}
