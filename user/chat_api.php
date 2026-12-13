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
 *  user/chat_api.php —— 用户端客服接口（JSON）
 * ----------------------------------------------------------------------------
 *  room / 轮询用，页面在 user/service.php（脚本 js/user-chat.js）。
 *
 *  接口：
 *    GET  ?action=poll&id=会话id&after=最后一条消息id
 *         → 取该会话里比 after 更新的消息（同时把客服回复标为已读）
 *    POST ?action=send   表单：chat_id、content、_csrf
 *         → 发送一条留言，返回新消息体
 *
 *  安全：未登录直接 401；只能操作自己的会话（ChatRepository 内部校验 user_id）；
 *        写操作校验 CSRF 令牌（令牌由页面的隐藏域提供，脚本从表单里读）。
 * ============================================================================
 */
require_once __DIR__ . '/../inc/bootstrap.php';
UserRepository::startSession();

header('Content-Type: application/json; charset=utf-8');

function chat_json($data, $code = 200)
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

$user = UserRepository::currentUser();
if (!$user) {
    chat_json(array('ok' => false, 'msg' => '登录已过期，请重新登录', 'login' => 1), 401);
}
$uid = (int)$user['id'];

$action = (string)($_GET['action'] ?? $_POST['action'] ?? 'poll');

/** 短时间显示：今天只显示时:分 */
function chat_api_time($t)
{
    $ts = strtotime((string)$t);
    if (!$ts) { return (string)$t; }
    return date('Y-m-d', $ts) === date('Y-m-d') ? date('H:i', $ts) : date('m-d H:i', $ts);
}

/* ---------------------------------------------------------------------------
 * 一、轮询新消息
 * ------------------------------------------------------------------------- */
if ($action === 'poll') {
    $chatId = (int)($_GET['id'] ?? 0);
    $after  = (int)($_GET['after'] ?? 0);

    $chat = ChatRepository::userChat($uid, $chatId);
    if (!$chat) {
        chat_json(array('ok' => false, 'msg' => '会话不存在'));
    }

    /* 用户正开着这个会话 → 对方消息算已读 */
    ChatRepository::markReadByUser($chatId, $uid);
    $msgs = ChatRepository::messages($chatId, $after, 100);

    $isFriend = $chat['type'] === 'friend';
    $peerLabel = '西美客服';
    if ($isFriend) {
        $peerLabel = ((int)$chat['user_id'] === $uid)
            ? ($chat['peer_nickname'] !== '' && $chat['peer_nickname'] !== null ? $chat['peer_nickname'] : '好友')
            : ($chat['owner_nickname'] !== '' && $chat['owner_nickname'] !== null ? $chat['owner_nickname'] : '好友');
    } elseif ($chat['type'] === 'system') {
        $peerLabel = '西美市集';
    }

    $out = array();
    foreach ($msgs as $m) {
        if ($m['sender'] === 'system') {
            continue;   /* 系统提示在刷新时才显示，不在增量里追加，避免重复 */
        }
        /* 好友消息按 sender_uid 判断归属；客服/通知消息 admin=对方 */
        $mine = $isFriend ? ((int)$m['sender_uid'] === $uid) : ($m['sender'] === 'user');
        $out[] = array(
            'id'      => (int)$m['id'],
            'sender'  => $mine ? 'user' : 'admin',
            'mine'    => $mine ? 1 : 0,
            'content' => $m['content'],
            'time'    => chat_api_time($m['created_at']),
        );
    }

    chat_json(array(
        'ok'      => true,
        'status'  => $chat['status'],
        'type'    => $chat['type'],
        'peer'    => $peerLabel,
        'msgs'    => $out,
        'unread'  => ChatRepository::userUnreadCount($uid),
    ));
}

/* ---------------------------------------------------------------------------
 * 二、发送留言
 * ------------------------------------------------------------------------- */
if ($action === 'send') {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        chat_json(array('ok' => false, 'msg' => '请用 POST 提交'));
    }
    if (!xm_csrf_check()) {
        chat_json(array('ok' => false, 'msg' => '页面已过期，请刷新后重试'));
    }

    $chatId  = (int)($_POST['chat_id'] ?? 0);
    $content = (string)($_POST['content'] ?? '');

    list($ok, $err) = ChatRepository::sendUserMessage($uid, $chatId, $content);
    if (!$ok) {
        chat_json(array('ok' => false, 'msg' => $err));
    }

    /* 取回刚插入的那条（按 id 倒序取第一条），返回给前端立即渲染 */
    global $connect;
    $res  = mysqli_query($connect,
        "select * from `xm_chat_message` where `chat_id`={$chatId} order by `id` desc limit 1");
    $last = $res ? mysqli_fetch_assoc($res) : null;

    chat_json(array(
        'ok'   => true,
        'msg'  => array(
            'id'      => (int)($last['id'] ?? 0),
            'sender'  => 'user',
            'content' => (string)($last['content'] ?? $content),
            'time'    => chat_api_time($last['created_at'] ?? date('Y-m-d H:i:s')),
        ),
    ));
}

chat_json(array('ok' => false, 'msg' => '未知操作'));
