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
 *  inc/ChatRepository.php —— 消息中心（会话 / 消息 / 已读未读）
 * ----------------------------------------------------------------------------
 *  数据表（建表脚本 admin/sql/upgrade-chat.sql + upgrade-imessage.sql）：
 *      xm_chat          一个会话；type 区分三类：
 *                         service=用户↔客服（原有）
 *                         system =管理员群发/单发的官方通知（每个收件人一条会话）
 *                         friend =好友私聊（user_id=较小 id，peer_uid=较大 id，两人共用一条）
 *      xm_chat_message  每条消息；好友消息 sender='user' + sender_uid=真实发送者
 *      xm_notice        群发批次（已读统计）
 *      xm_friend        好友关系（见 FriendRepository）
 *
 *  已读字段的角色约定（读代码时注意）：
 *      read_by_user = 「user_id 一方」是否已读
 *      read_by_admin= 「对方（客服 / peer 好友）」是否已读
 *    service/system：read_by_user 只对客服/通知消息有意义；
 *    friend        ：viewer 是 user_id 方看 read_by_user，是 peer 方看 read_by_admin。
 *
 *  业务规则：
 *    1. 客服会话：管理员结束(closed)后用户不能再发，只能新建；用户删除=逻辑删除。
 *    2. 官方通知：allow_reply=0 时用户只能看不能回；回复会进入后台「客服消息」。
 *    3. 好友私聊：双方必须是已通过的好友；任一方删除好友后都不能再发，重新互加后
 *       会开一条新会话（旧会话保留为历史）。
 *    4. 未读数 = 对方发的、自己还没读的条数（红色数字角标）。
 * ============================================================================
 */

if (!defined('XM_INC')) {
    exit('Access Denied');
}

class ChatRepository
{
    /** 单条留言最多多少字（按字符算，中文 1 个字 = 1） */
    const MAX_LEN = 1000;

    /** 同一用户同时进行中（open）的客服会话上限，防止刷屏 */
    const MAX_OPEN_PER_USER = 5;

    /** 列表里每条会话预览文字长度 */
    const SUBJECT_LEN = 40;
    const PREVIEW_LEN = 60;

    /** 按字符数计算长度（服务器没装 mbstring） */
    private static function len($str)
    {
        $str = (string)$str;
        if (function_exists('mb_strlen')) {
            return mb_strlen($str, 'UTF-8');
        }
        return count(preg_split('//u', $str, -1, PREG_SPLIT_NO_EMPTY));
    }

    /** 按字符截断（委托公共函数，保持与前台一致的省略号规则） */
    private static function cut($str, $len)
    {
        return xm_cut((string)$str, $len);
    }

    /** 规范化留言内容：去首尾空白、统一换行、限制长度 */
    private static function normalize($content)
    {
        $content = str_replace(array("\r\n", "\r"), "\n", (string)$content);
        $content = trim($content);
        if ($content === '') {
            return '';
        }
        if (self::len($content) > self::MAX_LEN) {
            return '';
        }
        return $content;
    }

    /** 会话行里「查看者是否就是 user_id 一方」 */
    private static function iAmOwner($chat, $uid)
    {
        return (int)$chat['user_id'] === (int)$uid;
    }

    /** 会话对某用户是否可见（自己的 service/system 会话，或自己是好友会话一方且未删） */
    private static function visibleTo($chat, $uid)
    {
        if (self::iAmOwner($chat, $uid)) {
            if ($chat['type'] === 'friend') {
                return (int)$chat['peer_uid'] !== 0 && (int)$chat['user_deleted'] === 0;
            }
            return (int)$chat['user_deleted'] === 0;
        }
        if ($chat['type'] === 'friend' && (int)$chat['peer_uid'] === (int)$uid) {
            return (int)$chat['peer_deleted'] === 0;
        }
        return false;
    }

    /* ======================= 用户端 ======================= */

    /**
     * 我的会话列表（三类都会返回，不含自己删除的）
     * @param string $type ''=全部 | service | system | friend
     * @return array 每行含 unread（未读数）/ msg_count / peer_nickname（好友会话对方昵称）
     */
    public static function userChats($uid, $type = '')
    {
        global $connect;
        $uid = (int)$uid;

        /* 可见范围：user_id=我 的普通会话；或 friend 且我是 peer 且没删 */
        $w = "((c.`user_id`={$uid} and c.`type`<>'friend' and c.`user_deleted`=0)
               or (c.`type`='friend' and c.`peer_uid`={$uid} and c.`peer_deleted`=0)
               or (c.`type`='friend' and c.`user_id`={$uid} and c.`user_deleted`=0))";
        if ($type !== '' && in_array($type, array('service', 'system', 'friend'), true)) {
            $w .= " and c.`type`='" . $type . "'";
        }

        /*
         * 未读数（分类型）：
         *   service/system：客服(通知)消息且我未读
         *   friend        ：sender_uid 不是我 且 我这一侧未读
         */
        $res = mysqli_query($connect,
            "select c.*, pu.`xm_nickname` as peer_nickname, pu.`zuser` as peer_zuser,
                    ou.`xm_nickname` as owner_nickname,
                    (case when c.`type`='friend' then
                        (select count(*) from `xm_chat_message` m
                          where m.`chat_id`=c.`id` and m.`sender_uid`<>{$uid}
                            and (case when c.`user_id`={$uid} then m.`read_by_user`=0 else m.`read_by_admin`=0 end))
                     else
                        (select count(*) from `xm_chat_message` m
                          where m.`chat_id`=c.`id` and m.`sender`='admin' and m.`read_by_user`=0)
                     end) as unread,
                    (select count(*) from `xm_chat_message` m where m.`chat_id`=c.`id`) as msg_count
             from `xm_chat` c
             left join `news_user_vip_2` pu on pu.`id`=c.`peer_uid`
             left join `news_user_vip_2` ou on ou.`id`=c.`user_id`
             where {$w}
             order by c.`last_msg_at` desc, c.`id` desc");

        $out = array();
        while ($res && ($row = mysqli_fetch_assoc($res))) {
            $out[] = $row;
        }
        return $out;
    }

    /** 我未读的消息总数（侧边栏 / 首页红色角标：客服回复 + 官方通知 + 好友消息） */
    public static function userUnreadCount($uid)
    {
        global $connect;
        $uid = (int)$uid;
        $res = mysqli_query($connect,
            "select count(*) as c from `xm_chat_message` m
             join `xm_chat` c on c.`id`=m.`chat_id`
             where ((c.`user_id`={$uid} and c.`type`<>'friend' and c.`user_deleted`=0)
                 or (c.`type`='friend' and c.`peer_uid`={$uid} and c.`peer_deleted`=0)
                 or (c.`type`='friend' and c.`user_id`={$uid} and c.`user_deleted`=0))
               and (
                 (c.`type`<>'friend' and m.`sender`='admin' and m.`read_by_user`=0)
                 or
                 (c.`type`='friend' and m.`sender_uid`<>{$uid}
                    and ((c.`user_id`={$uid} and m.`read_by_user`=0)
                      or (c.`peer_uid`={$uid} and m.`read_by_admin`=0)))
               )");
        return $res ? (int)mysqli_fetch_assoc($res)['c'] : 0;
    }

    /**
     * 取一个会话（校验我是 user_id 或 friend 的 peer，防止改 id 看别人的消息）
     */
    public static function userChat($uid, $chatId)
    {
        global $connect;
        $uid    = (int)$uid;
        $chatId = (int)$chatId;
        if ($uid <= 0 || $chatId <= 0) {
            return null;
        }
        $stmt = mysqli_prepare($connect,
            "select c.*, pu.`xm_nickname` as peer_nickname, pu.`zuser` as peer_zuser,
                    ou.`xm_nickname` as owner_nickname
             from `xm_chat` c
             left join `news_user_vip_2` pu on pu.`id`=c.`peer_uid`
             left join `news_user_vip_2` ou on ou.`id`=c.`user_id`
             where c.`id`=? and (c.`user_id`=? or (c.`type`='friend' and c.`peer_uid`=?))
             limit 1");
        $stmt->bind_param('iii', $chatId, $uid, $uid);
        mysqli_stmt_execute($stmt);
        $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);
        return ($row && self::visibleTo($row, $uid)) ? $row : null;
    }

    /** 会话内消息（$afterId > 0 时只取更新的，供前端轮询增量渲染） */
    public static function messages($chatId, $afterId = 0, $limit = 300)
    {
        global $connect;
        $chatId  = (int)$chatId;
        $afterId = (int)$afterId;
        $limit   = max(1, min(500, (int)$limit));

        $where = "`chat_id`={$chatId}";
        if ($afterId > 0) {
            $where .= " and `id`>{$afterId}";
        }
        $res = mysqli_query($connect,
            "select * from `xm_chat_message` where {$where} order by `id` asc limit {$limit}");
        $out = array();
        while ($res && ($row = mysqli_fetch_assoc($res))) {
            $out[] = $row;
        }
        return $out;
    }

    /**
     * 打开会话：把对方发的消息标为我已读（角色感知）
     */
    public static function markReadByUser($chatId, $uid)
    {
        global $connect;
        $chatId = (int)$chatId;
        $uid    = (int)$uid;
        $chat   = self::userChat($uid, $chatId);
        if (!$chat) {
            return;
        }
        if ($chat['type'] === 'friend') {
            if (self::iAmOwner($chat, $uid)) {
                mysqli_query($connect,
                    "update `xm_chat_message` set `read_by_user`=1
                     where `chat_id`={$chatId} and `sender_uid`<>{$uid} and `read_by_user`=0");
            } else {
                mysqli_query($connect,
                    "update `xm_chat_message` set `read_by_admin`=1
                     where `chat_id`={$chatId} and `sender_uid`<>{$uid} and `read_by_admin`=0");
            }
            return;
        }
        mysqli_query($connect,
            "update `xm_chat_message` set `read_by_user`=1
             where `chat_id`={$chatId} and `sender`='admin' and `read_by_user`=0");
    }

    /**
     * 用户发起新客服会话（首条留言同时入库）
     * @return array [int|null 会话id, string 错误信息]
     */
    public static function createChat($uid, $content)
    {
        global $connect;
        $uid = (int)$uid;
        $content = self::normalize($content);
        if ($uid <= 0) {
            return array(null, '请先登录');
        }
        if ($content === '') {
            return array(null, '请填写留言内容（1 ~ ' . self::MAX_LEN . ' 字）');
        }

        $res = mysqli_query($connect,
            "select count(*) as c from `xm_chat` where `user_id`={$uid} and `type`='service' and `status`='open' and `user_deleted`=0");
        if ($res && (int)mysqli_fetch_assoc($res)['c'] >= self::MAX_OPEN_PER_USER) {
            return array(null, '你还有 ' . self::MAX_OPEN_PER_USER . ' 个未结束的客服会话，请等客服回复结束或在原会话里继续追问');
        }

        $subject = self::cut(preg_replace('/\s+/u', ' ', $content), self::SUBJECT_LEN);
        $preview = self::cut(preg_replace('/\s+/u', ' ', $content), self::PREVIEW_LEN);

        mysqli_begin_transaction($connect);

        $stmt = mysqli_prepare($connect,
            "insert into `xm_chat` (`user_id`,`type`,`subject`,`status`,`last_msg_at`,`last_msg_role`,`last_msg_text`)
             values (?,'service',?,'open',now(),'user',?)");
        $stmt->bind_param('iss', $uid, $subject, $preview);
        $ok = mysqli_stmt_execute($stmt);
        $chatId = $ok ? (int)mysqli_insert_id($connect) : 0;
        mysqli_stmt_close($stmt);

        if ($chatId <= 0) {
            mysqli_rollback($connect);
            return array(null, '留言发送失败，请稍后重试');
        }

        $stmt = mysqli_prepare($connect,
            "insert into `xm_chat_message` (`chat_id`,`sender`,`content`) values (?,'user',?)");
        $stmt->bind_param('is', $chatId, $content);
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        if (!$ok) {
            mysqli_rollback($connect);
            return array(null, '留言发送失败，请稍后重试');
        }

        mysqli_commit($connect);
        return array($chatId, '');
    }

    /**
     * 用户在已有会话里继续发言（service / system / friend 通用入口，
     * 内部按会话类型校验：system 看 allow_reply，friend 看好友关系）
     * @return array [bool, string 错误信息]
     */
    public static function sendUserMessage($uid, $chatId, $content)
    {
        global $connect;
        $uid = (int)$uid;
        $chat = self::userChat($uid, $chatId);
        if (!$chat) {
            return array(false, '会话不存在');
        }

        $content = self::normalize($content);
        if ($content === '') {
            return array(false, '请输入内容（1 ~ ' . self::MAX_LEN . ' 字）');
        }

        /* ---- 按类型校验 ---- */
        if ($chat['type'] === 'system') {
            if ((int)$chat['allow_reply'] !== 1) {
                return array(false, '本条为官方通知，不支持回复');
            }
            if ($chat['status'] !== 'open') {
                return array(false, '该通知会话已关闭');
            }
        } elseif ($chat['type'] === 'friend') {
            $peer = self::iAmOwner($chat, $uid) ? (int)$chat['peer_uid'] : (int)$chat['user_id'];
            if (!class_exists('FriendRepository') || !FriendRepository::areFriends($uid, $peer)) {
                return array(false, '你们已不是好友，无法继续发送消息');
            }
        } else {
            if ($chat['status'] !== 'open') {
                return array(false, '本次会话已结束，请点击「发起新咨询」重新留言');
            }
        }

        $chatId  = (int)$chatId;
        $preview = self::cut(preg_replace('/\s+/u', ' ', $content), self::PREVIEW_LEN);

        $stmt = mysqli_prepare($connect,
            "insert into `xm_chat_message` (`chat_id`,`sender`,`sender_uid`,`content`) values (?,'user',?,?)");
        $stmt->bind_param('iis', $chatId, $uid, $content);
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        if (!$ok) {
            return array(false, '发送失败，请重试');
        }

        $stmt = mysqli_prepare($connect,
            "update `xm_chat` set `last_msg_at`=now(), `last_msg_role`='user', `last_msg_text`=? where `id`=?");
        $stmt->bind_param('si', $preview, $chatId);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        return array(true, '');
    }

    /**
     * 用户删除会话（逻辑删除：数据库保留，只是自己的列表不再显示）
     * 好友会话只删自己一侧的标记，对方仍可见。
     * @return array [bool, string]
     */
    public static function deleteByUser($uid, $chatId)
    {
        global $connect;
        $uid = (int)$uid;
        $chat = self::userChat($uid, $chatId);
        if (!$chat) {
            return array(false, '会话不存在');
        }

        $chatId = (int)$chatId;
        if ($chat['type'] === 'friend' && !self::iAmOwner($chat, $uid)) {
            if ((int)$chat['peer_deleted'] === 1) {
                return array(true, '');
            }
            $stmt = mysqli_prepare($connect,
                "update `xm_chat` set `peer_deleted`=1, `user_deleted_at`=now() where `id`=?");
        } else {
            if ((int)$chat['user_deleted'] === 1) {
                return array(true, '');
            }
            $stmt = mysqli_prepare($connect,
                "update `xm_chat` set `user_deleted`=1, `user_deleted_at`=now() where `id`=?");
        }
        $stmt->bind_param('i', $chatId);
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        return array($ok, $ok ? '' : '删除失败，请重试');
    }

    /* ======================= 好友会话 ======================= */

    /**
     * 建立（或复用）好友私聊会话；接受好友申请时调用。
     * 新的好友关系开新会话，旧的会话置为 closed 保留历史。
     * @return int 会话 id
     */
    public static function openFriendChat($uidA, $uidB)
    {
        global $connect;
        $a = min((int)$uidA, (int)$uidB);
        $b = max((int)$uidA, (int)$uidB);
        if ($a <= 0 || $b <= 0 || $a === $b) {
            return 0;
        }

        /* 已有进行中的好友会话就直接复用 */
        $res = mysqli_query($connect,
            "select `id` from `xm_chat`
             where `type`='friend' and `user_id`={$a} and `peer_uid`={$b} and `status`='open'
             order by `id` desc limit 1");
        if ($res && ($row = mysqli_fetch_assoc($res))) {
            return (int)$row['id'];
        }

        /* 旧会话全部关闭（保留历史，只是不能再发） */
        mysqli_query($connect,
            "update `xm_chat` set `status`='closed', `closed_at`=now()
             where `type`='friend' and `user_id`={$a} and `peer_uid`={$b} and `status`='open'");

        $stmt = mysqli_prepare($connect,
            "insert into `xm_chat` (`user_id`,`type`,`subject`,`peer_uid`,`status`,`last_msg_at`,`last_msg_role`,`last_msg_text`)
             values (?,'friend','好友聊天',?,'open',now(),'system','你们已成为好友，打个招呼吧～')");
        $stmt->bind_param('ii', $a, $b);
        $ok = mysqli_stmt_execute($stmt);
        $id = $ok ? (int)mysqli_insert_id($connect) : 0;
        mysqli_stmt_close($stmt);
        return $id;
    }

    /* ======================= 管理端 ======================= */

    /**
     * 后台会话列表（只含客服 + 官方通知，好友私聊互相看不见，保护隐私）
     * @param string $view   active=正常会话 deleted=用户已删除
     * @param string $filter ''=全部 unread=有未读 open=进行中 closed=已结束
     * @param string $kw     用户邮箱/网名/会话标题 关键字
     * @param int    $page
     * @param int    $size
     * @param int    $total  出参：总条数
     * @return array
     */
    public static function adminChats($view = 'active', $filter = '', $kw = '', $page = 1, $size = 20, &$total = 0)
    {
        global $connect;

        $w = "c.`type`<>'friend' and " . ($view === 'deleted' ? "c.`user_deleted`=1" : "c.`user_deleted`=0");

        if ($filter === 'open' || $filter === 'closed') {
            $w .= " and c.`status`='" . ($filter === 'open' ? 'open' : 'closed') . "'";
        } elseif ($filter === 'unread') {
            $w .= " and exists (select 1 from `xm_chat_message` m where m.`chat_id`=c.`id`
                                and m.`sender`='user' and m.`read_by_admin`=0)";
        }

        $kw = trim((string)$kw);
        if ($kw !== '') {
            $like = '%' . str_replace(array('\\', '%', '_'), array('\\\\', '\\%', '\\_'), $kw) . '%';
            $w .= " and (u.`zuser` like '" . mysqli_real_escape_string($connect, $like) . "' escape '\\\\'
                    or u.`xm_nickname` like '" . mysqli_real_escape_string($connect, $like) . "' escape '\\\\'
                    or c.`subject` like '" . mysqli_real_escape_string($connect, $like) . "' escape '\\\\')";
        }

        $res = mysqli_query($connect,
            "select count(*) as n from `xm_chat` c
             left join `news_user_vip_2` u on u.`id`=c.`user_id`
             where {$w}");
        $total = $res ? (int)mysqli_fetch_assoc($res)['n'] : 0;

        $page = max(1, (int)$page);
        $size = max(1, (int)$size);
        $offset = ($page - 1) * $size;

        $res = mysqli_query($connect,
            "select c.*, u.`zuser`, u.`xm_nickname`, u.`xm_coins`,
                    (select count(*) from `xm_chat_message` m
                      where m.`chat_id`=c.`id` and m.`sender`='user' and m.`read_by_admin`=0) as unread,
                    (select count(*) from `xm_chat_message` m where m.`chat_id`=c.`id`) as msg_count
             from `xm_chat` c
             left join `news_user_vip_2` u on u.`id`=c.`user_id`
             where {$w}
             order by (unread>0) desc, c.`last_msg_at` desc, c.`id` desc
             limit {$offset}, {$size}");

        $out = array();
        while ($res && ($row = mysqli_fetch_assoc($res))) {
            $out[] = $row;
        }
        return $out;
    }

    /** 单个会话（管理端，附带用户信息；好友会话不返回） */
    public static function adminChat($chatId)
    {
        global $connect;
        $chatId = (int)$chatId;
        if ($chatId <= 0) {
            return null;
        }
        $stmt = mysqli_prepare($connect,
            "select c.*, u.`zuser`, u.`xm_nickname`, u.`xm_coins`, u.`regs_date`
             from `xm_chat` c left join `news_user_vip_2` u on u.`id`=c.`user_id`
             where c.`id`=? and c.`type`<>'friend' limit 1");
        $stmt->bind_param('i', $chatId);
        mysqli_stmt_execute($stmt);
        $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);
        return $row ?: null;
    }

    /** 管理员打开会话：用户留言全部标为已读 */
    public static function markReadByAdmin($chatId)
    {
        global $connect;
        $chatId = (int)$chatId;
        mysqli_query($connect,
            "update `xm_chat_message` set `read_by_admin`=1
             where `chat_id`={$chatId} and `sender`='user' and `read_by_admin`=0");
    }

    /** 管理端未读留言总数（侧边栏红色角标；只统计用户未删除的会话，不含好友私聊） */
    public static function adminUnreadCount()
    {
        global $connect;
        $res = mysqli_query($connect,
            "select count(*) as c from `xm_chat_message` m
             join `xm_chat` c on c.`id`=m.`chat_id`
             where c.`user_deleted`=0 and c.`type`<>'friend' and m.`sender`='user' and m.`read_by_admin`=0");
        return $res ? (int)mysqli_fetch_assoc($res)['c'] : 0;
    }

    /** 有未读的会话数（仪表盘用） */
    public static function adminUnreadChats()
    {
        global $connect;
        $res = mysqli_query($connect,
            "select count(distinct m.`chat_id`) as c from `xm_chat_message` m
             join `xm_chat` c on c.`id`=m.`chat_id`
             where c.`user_deleted`=0 and c.`type`<>'friend' and m.`sender`='user' and m.`read_by_admin`=0");
        return $res ? (int)mysqli_fetch_assoc($res)['c'] : 0;
    }

    /** 内部：插一条系统提示（结束 / 重开） */
    private static function addSystemMessage($chatId, $text)
    {
        global $connect;
        $chatId = (int)$chatId;
        $stmt = mysqli_prepare($connect,
            "insert into `xm_chat_message` (`chat_id`,`sender`,`content`) values (?,'system',?)");
        $stmt->bind_param('is', $chatId, $text);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        $preview = self::cut($text, self::PREVIEW_LEN);
        $stmt = mysqli_prepare($connect,
            "update `xm_chat` set `last_msg_at`=now(), `last_msg_role`='system', `last_msg_text`=? where `id`=?");
        $stmt->bind_param('si', $preview, $chatId);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    }

    /**
     * 管理员回复（客服会话 / 用户对通知的回复，都在这里回）
     * @return array [bool, string]
     */
    public static function reply($chatId, $adminId, $content)
    {
        global $connect;
        $chat = self::adminChat($chatId);
        if (!$chat) {
            return array(false, '会话不存在');
        }
        if ((int)$chat['user_deleted'] === 1) {
            return array(false, '用户已删除该会话，回复也不会被看到；如确需联系请通过邮箱');
        }
        if ($chat['status'] !== 'open') {
            return array(false, '该会话已结束，如需继续沟通请先点「重新打开」');
        }

        $content = self::normalize($content);
        if ($content === '') {
            return array(false, '请输入回复内容（1 ~ ' . self::MAX_LEN . ' 字）');
        }

        $chatId  = (int)$chatId;
        $adminId = (int)$adminId;
        $preview = self::cut(preg_replace('/\s+/u', ' ', $content), self::PREVIEW_LEN);

        $stmt = mysqli_prepare($connect,
            "insert into `xm_chat_message` (`chat_id`,`sender`,`admin_id`,`content`)
             values (?,'admin',?,?)");
        $stmt->bind_param('iis', $chatId, $adminId, $content);
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        if (!$ok) {
            return array(false, '回复失败，请重试');
        }

        $stmt = mysqli_prepare($connect,
            "update `xm_chat` set `last_msg_at`=now(), `last_msg_role`='admin', `last_msg_text`=? where `id`=?");
        $stmt->bind_param('si', $preview, $chatId);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        return array(true, '');
    }

    /**
     * 结束会话：用户不能再发言，只能新建会话
     * @return array [bool, string]
     */
    public static function closeChat($chatId, $adminId)
    {
        global $connect;
        $chat = self::adminChat($chatId);
        if (!$chat) {
            return array(false, '会话不存在');
        }
        if ($chat['status'] === 'closed') {
            return array(false, '该会话已经是结束状态');
        }

        $chatId  = (int)$chatId;
        $adminId = (int)$adminId;
        $stmt = mysqli_prepare($connect,
            "update `xm_chat` set `status`='closed', `closed_at`=now(), `closed_by`=? where `id`=?");
        $stmt->bind_param('ii', $adminId, $chatId);
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        if ($ok) {
            self::addSystemMessage($chatId, '客服已结束本次会话。如需继续咨询，请点击「发起新咨询」新建一个会话。');
        }
        return array($ok, $ok ? '' : '操作失败，请重试');
    }

    /**
     * 重新打开已结束的会话（手滑结束时的补救）
     * @return array [bool, string]
     */
    public static function reopenChat($chatId, $adminId)
    {
        global $connect;
        $chat = self::adminChat($chatId);
        if (!$chat) {
            return array(false, '会话不存在');
        }
        if ($chat['status'] === 'open') {
            return array(false, '该会话本来就是进行中');
        }

        $chatId = (int)$chatId;
        $stmt = mysqli_prepare($connect,
            "update `xm_chat` set `status`='open', `closed_at`=NULL, `closed_by`=0 where `id`=?");
        $stmt->bind_param('i', $chatId);
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        if ($ok) {
            self::addSystemMessage($chatId, '客服已重新打开本次会话，可以继续留言了。');
        }
        return array($ok, $ok ? '' : '操作失败，请重试');
    }

    /** 全局概览（仪表盘卡片用；不含好友私聊） */
    public static function stats()
    {
        global $connect;
        $out = array('chat_all' => 0, 'chat_open' => 0, 'unread' => 0, 'today' => 0);

        $res = mysqli_query($connect, "select count(*) as c from `xm_chat` where `user_deleted`=0 and `type`<>'friend'");
        if ($res) { $out['chat_all'] = (int)mysqli_fetch_assoc($res)['c']; }
        $res = mysqli_query($connect, "select count(*) as c from `xm_chat` where `user_deleted`=0 and `type`<>'friend' and `status`='open'");
        if ($res) { $out['chat_open'] = (int)mysqli_fetch_assoc($res)['c']; }
        $res = mysqli_query($connect,
            "select count(*) as c from `xm_chat_message` m join `xm_chat` c on c.`id`=m.`chat_id`
             where c.`user_deleted`=0 and c.`type`<>'friend' and m.`sender`='user' and m.`read_by_admin`=0");
        if ($res) { $out['unread'] = (int)mysqli_fetch_assoc($res)['c']; }
        $res = mysqli_query($connect,
            "select count(*) as c from `xm_chat_message` m join `xm_chat` c on c.`id`=m.`chat_id`
             where c.`type`<>'friend' and m.`sender`='user' and date(m.`created_at`)=curdate()");
        if ($res) { $out['today'] = (int)mysqli_fetch_assoc($res)['c']; }

        return $out;
    }

    /* ======================= 官方通知（消息群发） ======================= */

    /**
     * 群发 / 单发官方通知：给每个收件人建一条 system 会话
     * @param int    $adminId    发送管理员
     * @param string $title      标题（会话列表直接显示）
     * @param string $content    正文
     * @param string $targetType all=全部启用用户 | users=指定用户
     * @param array  $userIds    指定用户 id 列表
     * @param bool   $allowReply 是否允许回复
     * @return array [int 收件人数, string 错误信息]
     */
    public static function sendNotice($adminId, $title, $content, $targetType, $userIds, $allowReply)
    {
        global $connect;
        $adminId = (int)$adminId;
        $title   = trim((string)$title);
        $content = self::normalize($content);
        $allowReply = $allowReply ? 1 : 0;

        if ($title === '' || self::len($title) > 80) {
            return array(0, '请填写标题（1 ~ 80 字）');
        }
        if ($content === '') {
            return array(0, '请填写通知内容（1 ~ ' . self::MAX_LEN . ' 字）');
        }

        /* 确定收件人 */
        if ($targetType === 'users') {
            $ids = array();
            foreach ((array)$userIds as $v) {
                $v = (int)$v;
                if ($v > 0) { $ids[$v] = $v; }
            }
            $ids = array_values($ids);
            if (empty($ids)) {
                return array(0, '请选择要发送的用户');
            }
            if (count($ids) > 500) {
                return array(0, '一次最多发给 500 个用户，人数多时请分批发送');
            }
            $in = implode(',', $ids);
            $res = mysqli_query($connect,
                "select `id` from `news_user_vip_2` where `id` in ({$in})");
        } else {
            $res = mysqli_query($connect, "select `id` from `news_user_vip_2`");
        }
        $targets = array();
        while ($res && ($row = mysqli_fetch_assoc($res))) {
            $targets[] = (int)$row['id'];
        }
        if (empty($targets)) {
            return array(0, '没有可发送的用户');
        }

        $preview = self::cut(preg_replace('/\s+/u', ' ', $content), self::PREVIEW_LEN);

        mysqli_begin_transaction($connect);

        $stmt = mysqli_prepare($connect,
            "insert into `xm_notice` (`title`,`content`,`allow_reply`,`target_type`,`total_count`,`created_by`)
             values (?,?,?,?,?,?)");
        $tt = $targetType === 'users' ? 'users' : 'all';
        $dummyTotal = count($targets);
        $stmt->bind_param('ssisii', $title, $content, $allowReply, $tt, $dummyTotal, $adminId);
        $ok = mysqli_stmt_execute($stmt);
        $batchId = $ok ? (int)mysqli_insert_id($connect) : 0;
        mysqli_stmt_close($stmt);

        if ($batchId <= 0) {
            mysqli_rollback($connect);
            return array(0, '保存通知失败，请重试');
        }

        $subject = self::cut($title, self::SUBJECT_LEN);
        $stmtChat = mysqli_prepare($connect,
            "insert into `xm_chat` (`user_id`,`type`,`subject`,`allow_reply`,`batch_id`,`status`,
                                    `last_msg_at`,`last_msg_role`,`last_msg_text`)
             values (?,'system',?,?,?,'open',now(),'admin',?)");
        $stmtMsg = mysqli_prepare($connect,
            "insert into `xm_chat_message` (`chat_id`,`sender`,`admin_id`,`content`) values (?,'admin',?,?)");

        $sent = 0;
        foreach ($targets as $tuid) {
            $stmtChat->bind_param('isiis', $tuid, $subject, $allowReply, $batchId, $preview);
            if (!$stmtChat->execute()) {
                continue;
            }
            $cid = (int)mysqli_insert_id($connect);
            $stmtMsg->bind_param('iis', $cid, $adminId, $content);
            $stmtMsg->execute();
            $sent++;
        }
        mysqli_stmt_close($stmtChat);
        mysqli_stmt_close($stmtMsg);

        if ($sent <= 0) {
            mysqli_rollback($connect);
            return array(0, '发送失败，请重试');
        }

        mysqli_commit($connect);
        return array($sent, '');
    }

    /**
     * 群发批次列表（带已读统计）
     * 已读 = 该批次会话里所有通知消息都被用户读过
     */
    public static function adminNotices($page = 1, $size = 15, &$total = 0)
    {
        global $connect;

        $res = mysqli_query($connect, "select count(*) as n from `xm_notice`");
        $total = $res ? (int)mysqli_fetch_assoc($res)['n'] : 0;

        $page = max(1, (int)$page);
        $size = max(1, (int)$size);
        $offset = ($page - 1) * $size;

        $res = mysqli_query($connect,
            "select n.*, a.`username` as admin_name,
                    (select count(*) from `xm_chat` c
                      where c.`batch_id`=n.`id` and c.`type`='system') as recv_count,
                    (select count(*) from `xm_chat` c
                      where c.`batch_id`=n.`id` and c.`type`='system'
                        and not exists (select 1 from `xm_chat_message` m
                                        where m.`chat_id`=c.`id` and m.`sender`='admin' and m.`read_by_user`=0)
                        and c.`user_deleted`=0) as read_count,
                    (select count(*) from `xm_chat` c
                      where c.`batch_id`=n.`id` and c.`type`='system' and c.`user_deleted`=0) as alive_count,
                    (select count(*) from `xm_chat_message` m
                      join `xm_chat` c on c.`id`=m.`chat_id`
                      where c.`batch_id`=n.`id` and m.`sender`='user') as reply_count
             from `xm_notice` n
             left join `xm_admin` a on a.`id`=n.`created_by`
             order by n.`id` desc
             limit {$offset}, {$size}");

        $out = array();
        while ($res && ($row = mysqli_fetch_assoc($res))) {
            $out[] = $row;
        }
        return $out;
    }

    /** 单个批次（校验存在） */
    public static function adminNotice($id)
    {
        global $connect;
        $id = (int)$id;
        if ($id <= 0) {
            return null;
        }
        $res = mysqli_query($connect, "select * from `xm_notice` where `id`={$id} limit 1");
        return $res ? mysqli_fetch_assoc($res) : null;
    }

    /**
     * 批次的收件人明细（谁读了谁没读、是否删除、是否回复）
     */
    public static function noticeItems($batchId)
    {
        global $connect;
        $batchId = (int)$batchId;
        $res = mysqli_query($connect,
            "select c.`id` as chat_id, c.`user_id`, c.`user_deleted`, c.`created_at` as sent_at,
                    u.`zuser`, u.`xm_nickname`,
                    (select count(*) from `xm_chat_message` m
                      where m.`chat_id`=c.`id` and m.`sender`='admin' and m.`read_by_user`=0) as unread,
                    (select count(*) from `xm_chat_message` m
                      where m.`chat_id`=c.`id` and m.`sender`='user') as reply_count
             from `xm_chat` c
             left join `news_user_vip_2` u on u.`id`=c.`user_id`
             where c.`batch_id`={$batchId} and c.`type`='system'
             order by c.`id` asc");
        $out = array();
        while ($res && ($row = mysqli_fetch_assoc($res))) {
            $out[] = $row;
        }
        return $out;
    }
}
