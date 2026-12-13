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
 *  user/service.php —— 消息中心（客服留言 + 官方通知 + 好友聊天）
 * ----------------------------------------------------------------------------
 *  功能：
 *    · 顶部类型筛选：全部 / 💬 客服 / 📢 通知 / 👥 好友
 *    · 左侧：会话列表（未读红点、类型徽标、状态、删除按钮）
 *    · 右侧：会话内容（我发的右对齐橙色、对方左对齐白色、系统提示居中）
 *    · 发起新咨询（客服会话）/ 官方通知按 allow_reply 决定能否回复 /
 *      好友会话要求双方仍是好友
 *    · 页面停留时每 6 秒轮询新消息（js/user-chat.js）
 *  数据层：inc/ChatRepository.php / inc/FriendRepository.php
 * ============================================================================
 */
require_once __DIR__ . '/../inc/bootstrap.php';
UserRepository::startSession();

$user = UserRepository::currentUser();
if (!$user) {
    header('Location: login.php?back=' . urlencode('service.php'));
    exit;
}
$uid = (int)$user['id'];

$msg     = '';
$msgType = 'ok';

/* ---------------------------------------------------------------------------
 * 一、表单提交（新建 / 追问 / 删除）—— AJAX 走 chat_api.php，这里是兜底
 * ------------------------------------------------------------------------- */
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!xm_csrf_check()) {
        $msg = '页面已过期，请刷新后重试（安全校验未通过）';
        $msgType = 'err';
    } else {
        $action = (string)($_POST['action'] ?? '');

        if ($action === 'chat_new') {
            list($newId, $err) = ChatRepository::createChat($uid, (string)($_POST['content'] ?? ''));
            if ($newId) {
                header('Location: service.php?id=' . (int)$newId . '&sent=1');
                exit;
            }
            $msg = $err; $msgType = 'err';
        } elseif ($action === 'chat_send') {
            $chatId = (int)($_POST['chat_id'] ?? 0);
            list($ok, $err) = ChatRepository::sendUserMessage($uid, $chatId, (string)($_POST['content'] ?? ''));
            if ($ok) {
                header('Location: service.php?id=' . $chatId . '#chatBottom');
                exit;
            }
            $msg = $err; $msgType = 'err';
        } elseif ($action === 'chat_delete') {
            $chatId = (int)($_POST['chat_id'] ?? 0);
            list($ok, $err) = ChatRepository::deleteByUser($uid, $chatId);
            if ($ok) {
                header('Location: service.php?deleted=1');
                exit;
            }
            $msg = $err; $msgType = 'err';
        }
    }
}

if ($msg === '') {
    if (isset($_GET['sent']))    { $msg = '留言已发送，客服回复后会在这里显示（有新回复时左侧导航会出现红色数字）。'; }
    if (isset($_GET['deleted'])) { $msg = '会话已从你的列表删除。'; }
}

/* ---------------------------------------------------------------------------
 * 二、会话列表与当前会话
 * ------------------------------------------------------------------------- */
$type  = isset($_GET['type']) ? (string)$_GET['type'] : '';
if (!in_array($type, array('service', 'system', 'friend'), true)) {
    $type = '';
}
$chats = ChatRepository::userChats($uid, $type);

$activeId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($activeId <= 0 && !empty($chats)) {
    $activeId = (int)$chats[0]['id'];
}

$chat     = $activeId > 0 ? ChatRepository::userChat($uid, $activeId) : null;
$messages = array();
if ($chat) {
    /* 打开即视为已读：先把对方消息标为已读，再取消息渲染 */
    ChatRepository::markReadByUser($activeId, $uid);
    $messages = ChatRepository::messages($activeId);
}

$lastId = 0;
foreach ($messages as $m) {
    $lastId = max($lastId, (int)$m['id']);
}

/* 当前会话的展示信息（标题 / 对方称呼 / 能否发言） */
$chatTitle  = '会话';
$peerLabel  = '西美客服';
$canSend    = true;
$lockReason = '';
$chatType   = $chat ? $chat['type'] : '';

if ($chat) {
    if ($chatType === 'friend') {
        $peerName  = ((int)$chat['user_id'] === $uid)
            ? ($chat['peer_nickname'] !== '' && $chat['peer_nickname'] !== null ? $chat['peer_nickname'] : ('用户 #' . $chat['peer_uid']))
            : ($chat['owner_nickname'] !== '' && $chat['owner_nickname'] !== null ? $chat['owner_nickname'] : ('用户 #' . $chat['user_id']));
        $chatTitle = $peerName;
        $peerLabel = $peerName;
        $peerUid   = ((int)$chat['user_id'] === $uid) ? (int)$chat['peer_uid'] : (int)$chat['user_id'];
        if (!FriendRepository::areFriends($uid, $peerUid)) {
            $canSend    = false;
            $lockReason = '你们已不是好友，无法继续发送消息。重新互加好友后可以开始新的聊天。';
        } elseif ($chat['status'] !== 'open') {
            $canSend    = false;
            $lockReason = '本次聊天已结束，重新添加好友后会开启新的聊天。';
        }
    } elseif ($chatType === 'system') {
        $chatTitle = $chat['subject'] !== '' ? $chat['subject'] : '官方通知';
        $peerLabel = '西美市集';
        if ((int)$chat['allow_reply'] !== 1) {
            $canSend    = false;
            $lockReason = '本条为官方通知，无需回复。如有问题请点「发起新咨询」联系客服。';
        } elseif ($chat['status'] !== 'open') {
            $canSend    = false;
            $lockReason = '该通知会话已关闭。';
        }
    } else {
        $chatTitle = $chat['subject'] !== '' ? $chat['subject'] : '客服咨询';
        if ($chat['status'] !== 'open') {
            $canSend    = false;
            $lockReason = '本次会话已结束，不能再发送新内容。';
        }
    }
}

/* 侧边栏角标：重新算一次（刚才可能已读过，数字要立刻变小） */
$ucUser   = $user;
$ucTab    = 'service';
$ucBadges = array(
    'fav'     => count(UserRepository::favoriteIds($uid)),
    'chat'    => ChatRepository::userUnreadCount($uid),
    'gift'    => RedPacketRepository::userAvailableCount($uid),
    'friends' => FriendRepository::pendingCount($uid),
);

function svc_time($t)
{
    $t = (string)$t;
    if ($t === '') { return ''; }
    $ts = strtotime($t);
    if (!$ts) { return $t; }
    /* 今天只显示时分，其余显示 月-日 时:分 */
    return date('Y-m-d', $ts) === date('Y-m-d') ? date('H:i', $ts) : date('m-d H:i', $ts);
}

/** 会话类型徽标 */
function svc_type_badge($t)
{
    if ($t === 'system') { return '<i class="uc-chat-tag uc-chat-tag--sys">通知</i>'; }
    if ($t === 'friend') { return '<i class="uc-chat-tag uc-chat-tag--fri">好友</i>'; }
    return '';
}
?>
<link href="../css/index.css" rel="stylesheet" type="text/css" />
<link href="../css/user.css" rel="stylesheet" type="text/css" />
<link href="../css/user-center.css" rel="stylesheet" type="text/css" />
<?php $xm_prefix = '../'; xm_render_header(CategoryRepository::fetchMenuTree()); ?>

<div class="uc-wrap">
    <?php require __DIR__ . '/_side.php'; ?>

    <main class="uc-main uc-main--chat">
        <h2>消息中心<small>客服留言、官方通知、好友聊天都在这里</small></h2>

        <?php if ($msg !== ''): ?>
            <div class="uc-msg <?php echo $msgType === 'ok' ? 'uc-msg--ok' : 'uc-msg--err'; ?>"><?php echo xm_text($msg); ?></div>
        <?php endif; ?>

        <div class="uc-chat" id="ucChat">
            <!-- ══════════ 左：会话列表 ══════════ -->
            <section class="uc-chat-list">
                <div class="uc-chat-list-head">
                    <strong>会话列表<em><?php echo count($chats); ?></em></strong>
                    <button type="button" class="uc-chat-newbtn" id="chatNewBtn">＋ 联系客服</button>
                </div>

                <!-- 类型筛选 -->
                <nav class="uc-chat-tabs">
                    <?php
                    $tabs = array(
                        ''        => '全部',
                        'service' => '💬 客服',
                        'system'  => '📢 通知',
                        'friend'  => '👥 好友',
                    );
                    foreach ($tabs as $k => $label):
                        $n = 0;
                        foreach ($chats as $c) {
                            if ($k === '' || $c['type'] === $k) { $n++; }
                        }
                        ?>
                        <a class="<?php echo $type === $k ? 'is-active' : ''; ?>"
                           href="service.php<?php echo $k !== '' ? '?type=' . $k : ''; ?>"><?php echo $label; ?><em><?php echo $n; ?></em></a>
                    <?php endforeach; ?>
                </nav>

                <!-- 新建客服会话表单（默认在没有任何会话时展开） -->
                <form method="post" class="uc-chat-newform" id="chatNewForm"<?php echo empty($chats) ? '' : ' hidden'; ?>>
                    <?php echo xm_csrf_field(); ?>
                    <input type="hidden" name="action" value="chat_new" />
                    <textarea name="content" rows="4" maxlength="1000" placeholder="描述你的问题，例如：订单没收到 / 商品怎么退换 / 想咨询某款材料…" required></textarea>
                    <div class="uc-chat-newform-foot">
                        <button type="submit" class="uc-chat-primary">发送留言</button>
                        <?php if (!empty($chats)): ?>
                            <button type="button" class="uc-chat-ghost" id="chatNewCancel">取消</button>
                        <?php endif; ?>
                    </div>
                </form>

                <?php if (empty($chats)): ?>
                    <div class="uc-chat-list-empty">
                        还没有消息记录<br>
                        <small>点上方「＋ 联系客服」开始第一次咨询<br>加好友后也能在这里和好友聊天</small>
                    </div>
                <?php else: ?>
                    <ul class="uc-chat-items">
                        <?php foreach ($chats as $c):
                            $isActive = $chat && (int)$chat['id'] === (int)$c['id'];
                            $unread   = (int)$c['unread'];
                            $closed   = $c['status'] === 'closed';
                            $cType    = $c['type'];

                            /* 列表标题：好友会话显示对方昵称，其余显示标题 */
                            if ($cType === 'friend') {
                                $itemTitle = ((int)$c['user_id'] === $uid)
                                    ? ($c['peer_nickname'] !== '' && $c['peer_nickname'] !== null ? $c['peer_nickname'] : ('用户 #' . $c['peer_uid']))
                                    : ($c['owner_nickname'] !== '' && $c['owner_nickname'] !== null ? $c['owner_nickname'] : ('用户 #' . $c['user_id']));
                            } else {
                                $itemTitle = $c['subject'] !== '' ? $c['subject'] : '（无标题）';
                            }
                            $stateText = $cType === 'system'
                                ? ((int)$c['allow_reply'] === 1 ? '可回复' : '仅通知')
                                : ($closed ? '已结束' : '进行中');
                            ?>
                            <li class="uc-chat-item<?php echo $isActive ? ' is-active' : ''; ?><?php echo $unread > 0 ? ' has-unread' : ''; ?>">
                                <a href="service.php?id=<?php echo (int)$c['id']; ?><?php echo $type !== '' ? '&type=' . $type : ''; ?>">
                                    <span class="uc-chat-item-top">
                                        <?php if ($unread > 0): ?><i class="uc-chat-dot"><?php echo $unread > 99 ? '99+' : $unread; ?></i><?php endif; ?>
                                        <b><?php echo xm_text($itemTitle); ?></b>
                                        <?php echo svc_type_badge($cType); ?>
                                    </span>
                                    <span class="uc-chat-item-mid"><?php echo xm_text($c['last_msg_text'] !== '' ? $c['last_msg_text'] : '—'); ?></span>
                                    <span class="uc-chat-item-foot">
                                        <em class="<?php echo $closed ? 'is-closed' : 'is-open'; ?>"><?php echo $stateText; ?></em>
                                        <time><?php echo xm_text(svc_time($c['last_msg_at'])); ?></time>
                                    </span>
                                </a>
                                <!-- 删除：逻辑删除，数据库仍在（后台可查） -->
                                <form method="post" class="uc-chat-del"
                                      onsubmit="return confirm('<?php echo $cType === 'friend' ? '删除后这条聊天不再显示在你的列表里，好友关系不受影响。确定删除？' : '删除后这条会话不再显示在你的列表里，确定删除？（客服仍可查看记录）'; ?>');">
                                    <?php echo xm_csrf_field(); ?>
                                    <input type="hidden" name="action" value="chat_delete" />
                                    <input type="hidden" name="chat_id" value="<?php echo (int)$c['id']; ?>" />
                                    <button type="submit" title="删除这条会话">×</button>
                                </form>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </section>

            <!-- ══════════ 右：会话内容 ══════════ -->
            <section class="uc-chat-panel">
                <?php if (!$chat): ?>
                    <div class="uc-chat-welcome">
                        <i>✉️</i>
                        <h3>消息中心</h3>
                        <p>客服留言、官方通知、好友聊天都在这里。<br>左侧选择一个会话，或点「＋ 联系客服」开始咨询。<br>有新消息时，左侧导航和首页都会显示红色数字提醒。</p>
                    </div>
                <?php else: ?>
                    <header class="uc-chat-head">
                        <div>
                            <strong><?php echo xm_text($chatTitle); ?></strong>
                            <?php echo svc_type_badge($chatType); ?>
                            <span class="uc-chat-state <?php echo $canSend ? 'is-open' : 'is-closed'; ?>">
                                <?php
                                if ($chatType === 'system') {
                                    echo (int)$chat['allow_reply'] === 1 ? '可回复' : '官方通知';
                                } elseif ($chatType === 'friend') {
                                    echo $canSend ? '好友聊天' : '已结束';
                                } else {
                                    echo $chat['status'] === 'closed' ? '已结束' : '进行中';
                                }
                                ?>
                            </span>
                        </div>
                        <time><?php echo $chatType === 'friend' ? '' : '发起于 '; echo xm_text($chat['created_at']); ?></time>
                    </header>

                    <div class="uc-chat-body" id="chatBody"
                         data-chat-id="<?php echo (int)$chat['id']; ?>"
                         data-last-id="<?php echo (int)$lastId; ?>"
                         data-can-send="<?php echo $canSend ? '1' : '0'; ?>"
                         data-peer-label="<?php echo xm_text($peerLabel); ?>">
                        <div class="uc-chat-day">— 聊天记录 —</div>
                        <?php foreach ($messages as $m):
                            if ($m['sender'] === 'system'): ?>
                                <div class="uc-chat-sys"><?php echo xm_text($m['content']); ?></div>
                            <?php else:
                                /* 好友消息按 sender_uid 判断是不是我发的；客服/通知消息 admin=对方 */
                                $isMine = $chatType === 'friend'
                                    ? (int)$m['sender_uid'] === $uid
                                    : $m['sender'] === 'user';
                                $who    = $isMine ? '我' : $peerLabel;
                                if ($chatType === 'system' && !$isMine) { $who = '西美市集'; }
                                ?>
                                <div class="uc-chat-row <?php echo $isMine ? 'is-user' : 'is-admin'; ?>">
                                    <div class="uc-chat-bubble"><?php echo xm_text($m['content']); ?></div>
                                    <div class="uc-chat-meta"><?php echo xm_text($who); ?> · <?php echo xm_text(svc_time($m['created_at'])); ?></div>
                                </div>
                            <?php endif;
                        endforeach; ?>
                        <div id="chatBottom"></div>
                    </div>

                    <?php if ($canSend): ?>
                        <form method="post" class="uc-chat-composer" id="chatSendForm" data-chat-id="<?php echo (int)$chat['id']; ?>">
                            <?php echo xm_csrf_field(); ?>
                            <input type="hidden" name="action" value="chat_send" />
                            <input type="hidden" name="chat_id" value="<?php echo (int)$chat['id']; ?>" />
                            <textarea name="content" id="chatInput" rows="3" maxlength="1000"
                                      placeholder="<?php echo $chatType === 'friend' ? '和 ' . xm_text($peerLabel) . ' 说点什么…' : ($chatType === 'system' ? '回复这条官方通知…' : '继续补充你的问题…'); ?>（Ctrl + Enter 发送）" required></textarea>
                            <div class="uc-chat-composer-foot">
                                <span class="uc-chat-hint" id="chatHint">最多 1000 字，请勿发送密码等敏感信息</span>
                                <button type="submit" class="uc-chat-primary" id="chatSendBtn">发送</button>
                            </div>
                        </form>
                    <?php else: ?>
                        <div class="uc-chat-closedbar">
                            <span><?php echo xm_text($lockReason); ?></span>
                            <?php if ($chatType !== 'system' || (int)$chat['allow_reply'] !== 1): ?>
                                <button type="button" class="uc-chat-primary" id="chatNewBtn2">发起新咨询</button>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
            </section>
        </div>
    </main>
</div>

<script>
/* 轮询/发送所需的接口地址（相对本页） */
window.XM_CHAT_API = 'chat_api.php';
</script>
<script src="../js/user-chat.js"></script>
<?php xm_render_footer(); ?>
