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
 *  inc/FriendRepository.php —— 好友关系
 * ----------------------------------------------------------------------------
 *  数据表 xm_friend（admin/sql/upgrade-imessage.sql）：
 *    双向两行存法：A 加 B 成功后有两行 (uid=A,friend_uid=B) + (uid=B,friend_uid=A)，
 *    状态同步。好处是所有查询都简单：
 *        我的好友     → uid=我 and status='accepted'
 *        发给我的申请 → friend_uid=我 and status='pending'
 *        我发出的申请 → uid=我 and status='pending' and initiator=我
 *
 *  规则：
 *    1. 不能加自己；已有 pending / accepted 关系时不能重复申请。
 *    2. 对方同意 → 两行变 accepted，同时开一条好友会话（ChatRepository::openFriendChat）。
 *    3. 拒绝 / 撤回 → 两行删除（可以重新申请）。
 *    4. 删除好友 → 两行删除，双方都无法再在该会话发消息（发送时校验 areFriends）；
 *       重新互加后会开一条新会话，旧会话保留为历史。
 * ============================================================================
 */

if (!defined('XM_INC')) {
    exit('Access Denied');
}

class FriendRepository
{
    /** 单向状态查询：$a 是否已把 $b 加为好友（看 $a→$b 这一行） */
    private static function rowStatus($a, $b)
    {
        global $connect;
        $a = (int)$a; $b = (int)$b;
        if ($a <= 0 || $b <= 0 || $a === $b) {
            return '';
        }
        $stmt = mysqli_prepare($connect,
            "select `status` from `xm_friend` where `uid`=? and `friend_uid`=? limit 1");
        $stmt->bind_param('ii', $a, $b);
        mysqli_stmt_execute($stmt);
        $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);
        return $row ? (string)$row['status'] : '';
    }

    /** 双方是否是好友（两行都 accepted 才算） */
    public static function areFriends($a, $b)
    {
        return self::rowStatus($a, $b) === 'accepted' && self::rowStatus($b, $a) === 'accepted';
    }

    /** 我与某人的当前关系：'' none | 'pending_out' 我申请了 | 'pending_in' 对方申请了 | 'friends' */
    public static function relation($me, $other)
    {
        $s1 = self::rowStatus($me, $other);
        $s2 = self::rowStatus($other, $me);
        if ($s1 === 'accepted' && $s2 === 'accepted') { return 'friends'; }
        if ($s1 === 'pending') { return 'pending_out'; }
        if ($s2 === 'pending') { return 'pending_in'; }
        return '';
    }

    /** 我的好友列表（含基本信息 + 最近一条消息时间） */
    public static function myFriends($uid)
    {
        global $connect;
        $uid = (int)$uid;
        $res = mysqli_query($connect,
            "select f.`friend_uid` as id, f.`created_at` as friends_since,
                    u.`zuser`, u.`xm_nickname`, u.`xm_coins`,
                    c.`id` as chat_id, c.`last_msg_at`, c.`last_msg_text`,
                    (select count(*) from `xm_chat_message` m
                      where m.`chat_id`=c.`id` and m.`sender_uid`<>{$uid}
                        and ((c.`user_id`={$uid} and m.`read_by_user`=0)
                          or (c.`peer_uid`={$uid} and m.`read_by_admin`=0))) as unread
             from `xm_friend` f
             join `news_user_vip_2` u on u.`id`=f.`friend_uid`
             left join `xm_chat` c on c.`type`='friend'
                  and ((c.`user_id`=least(f.`uid`,f.`friend_uid`) and c.`peer_uid`=greatest(f.`uid`,f.`friend_uid`))
                    or (c.`user_id`=greatest(f.`uid`,f.`friend_uid`) and c.`peer_uid`=least(f.`uid`,f.`friend_uid`)))
                  and c.`status`='open'
             where f.`uid`={$uid} and f.`status`='accepted'
             order by c.`last_msg_at` desc, u.`id` asc");
        $out = array();
        while ($res && ($row = mysqli_fetch_assoc($res))) {
            $out[] = $row;
        }
        return $out;
    }

    /** 发给我的好友申请（待我处理） */
    public static function pendingIncoming($uid)
    {
        global $connect;
        $uid = (int)$uid;
        $res = mysqli_query($connect,
            "select f.`id` as request_id, f.`uid` as from_uid, f.`note`, f.`created_at`,
                    u.`zuser`, u.`xm_nickname`
             from `xm_friend` f
             join `news_user_vip_2` u on u.`id`=f.`uid`
             where f.`friend_uid`={$uid} and f.`status`='pending' and f.`initiator`<>{$uid}
             order by f.`id` desc");
        $out = array();
        while ($res && ($row = mysqli_fetch_assoc($res))) {
            $out[] = $row;
        }
        return $out;
    }

    /** 我发出的、对方还没处理的申请 */
    public static function pendingOutgoing($uid)
    {
        global $connect;
        $uid = (int)$uid;
        $res = mysqli_query($connect,
            "select f.`id` as request_id, f.`friend_uid` as to_uid, f.`note`, f.`created_at`,
                    u.`zuser`, u.`xm_nickname`
             from `xm_friend` f
             join `news_user_vip_2` u on u.`id`=f.`friend_uid`
             where f.`uid`={$uid} and f.`status`='pending' and f.`initiator`={$uid}
             order by f.`id` desc");
        $out = array();
        while ($res && ($row = mysqli_fetch_assoc($res))) {
            $out[] = $row;
        }
        return $out;
    }

    /** 待我处理的好友申请数（侧边栏红点） */
    public static function pendingCount($uid)
    {
        global $connect;
        $uid = (int)$uid;
        $res = mysqli_query($connect,
            "select count(*) as c from `xm_friend`
             where `friend_uid`={$uid} and `status`='pending' and `initiator`<>{$uid}");
        return $res ? (int)mysqli_fetch_assoc($res)['c'] : 0;
    }

    /**
     * 搜索可加好友的用户：排除自己、已是好友、已在申请流程中的
     * @return array 最多 20 条
     */
    public static function searchUsers($me, $kw)
    {
        global $connect;
        $me = (int)$me;
        $kw = trim((string)$kw);
        if ($kw === '' || $me <= 0) {
            return array();
        }
        $like = '%' . str_replace(array('\\', '%', '_'), array('\\\\', '\\%', '\\_'), $kw) . '%';
        $safe = mysqli_real_escape_string($connect, $like);

        $res = mysqli_query($connect,
            "select u.`id`, u.`zuser`, u.`xm_nickname`
             from `news_user_vip_2` u
             where u.`id`<>{$me}
               and (u.`zuser` like '{$safe}' escape '\\\\' or u.`xm_nickname` like '{$safe}' escape '\\\\')
               and not exists (select 1 from `xm_friend` f
                                where (f.`uid`={$me} and f.`friend_uid`=u.`id`)
                                   or (f.`uid`=u.`id` and f.`friend_uid`={$me}))
             order by u.`id` asc limit 20");
        $out = array();
        while ($res && ($row = mysqli_fetch_assoc($res))) {
            $out[] = $row;
        }
        return $out;
    }

    /**
     * 发送好友申请
     * @return array [bool, string]
     */
    public static function request($me, $targetUid, $note)
    {
        global $connect;
        $me = (int)$me;
        $targetUid = (int)$targetUid;
        $note = xm_cut(trim((string)$note), 100);

        if ($me <= 0) { return array(false, '请先登录'); }
        if ($targetUid <= 0 || $targetUid === $me) { return array(false, '不能添加自己为好友'); }

        /* 目标用户必须存在 */
        $res = mysqli_query($connect, "select `id` from `news_user_vip_2` where `id`={$targetUid} limit 1");
        if (!$res || !mysqli_fetch_assoc($res)) {
            return array(false, '该用户不存在');
        }

        $rel = self::relation($me, $targetUid);
        if ($rel === 'friends')    { return array(false, '你们已经是好友了'); }
        if ($rel === 'pending_out'){ return array(false, '你已经发送过申请，等对方处理即可'); }
        if ($rel === 'pending_in') { return array(false, '对方已向你发送申请，请在「收到的申请」里直接同意'); }

        mysqli_begin_transaction($connect);

        $ok1 = self::insertRow($me, $targetUid, $me, $note);
        $ok2 = self::insertRow($targetUid, $me, $me, $note);
        if (!$ok1 || !$ok2) {
            mysqli_rollback($connect);
            return array(false, '发送申请失败，请重试');
        }
        mysqli_commit($connect);
        return array(true, '');
    }

    /** 内部：插一行关系 */
    private static function insertRow($uid, $friendUid, $initiator, $note)
    {
        global $connect;
        $stmt = mysqli_prepare($connect,
            "insert ignore into `xm_friend` (`uid`,`friend_uid`,`status`,`initiator`,`note`)
             values (?,?,'pending',?,?)");
        $stmt->bind_param('iiis', $uid, $friendUid, $initiator, $note);
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        return $ok;
    }

    /**
     * 同意好友申请（request_id 是发给我的 pending 行 id）
     * @return array [bool, string, int 新会话 id]
     */
    public static function accept($me, $requestId)
    {
        global $connect;
        $me = (int)$me;
        $requestId = (int)$requestId;

        $stmt = mysqli_prepare($connect,
            "select * from `xm_friend` where `id`=? and `friend_uid`=? and `status`='pending' and `initiator`<>? limit 1");
        $stmt->bind_param('iii', $requestId, $me, $me);
        mysqli_stmt_execute($stmt);
        $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);
        if (!$row) {
            return array(false, '申请不存在或已被处理', 0);
        }

        $from = (int)$row['uid'];
        mysqli_begin_transaction($connect);

        $stmt = mysqli_prepare($connect,
            "update `xm_friend` set `status`='accepted', `updated_at`=now()
             where `uid` in (?, ?) and `friend_uid` in (?, ?)");
        $stmt->bind_param('iiii', $from, $me, $me, $from);
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        if (!$ok) {
            mysqli_rollback($connect);
            return array(false, '操作失败，请重试', 0);
        }

        $chatId = ChatRepository::openFriendChat($me, $from);
        mysqli_commit($connect);
        return array(true, '', $chatId);
    }

    /**
     * 拒绝好友申请 / 撤回我发出的申请（两行都删，之后可以重新申请）
     * @return array [bool, string]
     */
    public static function reject($me, $requestId)
    {
        global $connect;
        $me = (int)$me;
        $requestId = (int)$requestId;

        /* 拒绝收到的：行是 friend_uid=我；撤回发出的：行是 uid=我 且 initiator=我 */
        $stmt = mysqli_prepare($connect,
            "select `uid`, `friend_uid` from `xm_friend`
             where `id`=? and ((`friend_uid`=? and `status`='pending' and `initiator`<>?)
                            or (`uid`=? and `status`='pending' and `initiator`=?)) limit 1");
        $stmt->bind_param('iiiii', $requestId, $me, $me, $me, $me);
        mysqli_stmt_execute($stmt);
        $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);
        if (!$row) {
            return array(false, '申请不存在或已被处理');
        }

        $a = min((int)$row['uid'], (int)$row['friend_uid']);
        $b = max((int)$row['uid'], (int)$row['friend_uid']);
        $stmt = mysqli_prepare($connect,
            "delete from `xm_friend` where (`uid`=? and `friend_uid`=?) or (`uid`=? and `friend_uid`=?)");
        $stmt->bind_param('iiii', $a, $b, $b, $a);
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        return array($ok, $ok ? '' : '操作失败，请重试');
    }

    /**
     * 删除好友：两行都删 → 双方都无法再在该会话发消息；重新互加后开新会话
     * @return array [bool, string]
     */
    public static function remove($me, $friendUid)
    {
        global $connect;
        $me = (int)$me;
        $friendUid = (int)$friendUid;
        if (!self::areFriends($me, $friendUid)) {
            return array(false, '你们本来就不是好友');
        }

        $a = min($me, $friendUid);
        $b = max($me, $friendUid);
        mysqli_begin_transaction($connect);

        $stmt = mysqli_prepare($connect,
            "delete from `xm_friend` where (`uid`=? and `friend_uid`=?) or (`uid`=? and `friend_uid`=?)");
        $stmt->bind_param('iiii', $a, $b, $b, $a);
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        if ($ok) {
            /* 好友会话置为结束（保留历史），列表里仍能看到但不能再发 */
            mysqli_query($connect,
                "update `xm_chat` set `status`='closed', `closed_at`=now()
                 where `type`='friend' and ((`user_id`={$a} and `peer_uid`={$b}) or (`user_id`={$b} and `peer_uid`={$a}))
                   and `status`='open'");
        }

        if (!$ok) {
            mysqli_rollback($connect);
            return array(false, '删除失败，请重试');
        }
        mysqli_commit($connect);
        return array(true, '');
    }
}
