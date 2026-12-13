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
 *  user/friends.php —— 市集好友
 * ----------------------------------------------------------------------------
 *  功能：
 *    · 搜索用户并发送好友申请（附言可选）
 *    · 收到的申请：同意（自动开好友聊天）/ 拒绝
 *    · 我发出的申请：撤回
 *    · 好友列表：发消息（进入消息中心）/ 删除好友（双方都不能再发，需重新互加）
 *  数据层：inc/FriendRepository.php
 * ============================================================================
 */
require_once __DIR__ . '/../inc/bootstrap.php';
UserRepository::startSession();

$user = UserRepository::currentUser();
if (!$user) {
    header('Location: login.php?back=' . urlencode('friends.php'));
    exit;
}
$uid = (int)$user['id'];

$msg     = '';
$msgType = 'ok';

/* ---------------------------------------------------------------------------
 * 一、POST 操作
 * ------------------------------------------------------------------------- */
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!xm_csrf_check()) {
        $msg = '页面已过期，请刷新后重试';
        $msgType = 'err';
    } else {
        $action = (string)($_POST['action'] ?? '');

        if ($action === 'friend_request') {
            list($ok, $err) = FriendRepository::request($uid, (int)($_POST['target'] ?? 0), (string)($_POST['note'] ?? ''));
            $msg = $ok ? '好友申请已发送，等对方通过后就能聊天了。' : $err;
            $msgType = $ok ? 'ok' : 'err';
        } elseif ($action === 'friend_accept') {
            list($ok, $err, $chatId) = FriendRepository::accept($uid, (int)($_POST['request_id'] ?? 0));
            if ($ok && $chatId > 0) {
                header('Location: service.php?id=' . $chatId . '&hello=1');
                exit;
            }
            $msg = $ok ? '已通过好友申请。' : $err;
            $msgType = $ok ? 'ok' : 'err';
        } elseif ($action === 'friend_reject') {
            list($ok, $err) = FriendRepository::reject($uid, (int)($_POST['request_id'] ?? 0));
            $msg = $ok ? '已拒绝该好友申请。' : $err;
            $msgType = $ok ? 'ok' : 'err';
        } elseif ($action === 'friend_withdraw') {
            list($ok, $err) = FriendRepository::reject($uid, (int)($_POST['request_id'] ?? 0));
            $msg = $ok ? '已撤回好友申请。' : $err;
            $msgType = $ok ? 'ok' : 'err';
        } elseif ($action === 'friend_remove') {
            list($ok, $err) = FriendRepository::remove($uid, (int)($_POST['target'] ?? 0));
            $msg = $ok ? '好友已删除。历史聊天仍保留在消息中心，但双方都不能再发送消息。' : $err;
            $msgType = $ok ? 'ok' : 'err';
        }
    }
}

$kw       = trim((string)($_GET['q'] ?? ''));
$searched = $kw !== '';
$results  = $searched ? FriendRepository::searchUsers($uid, $kw) : array();

$friends   = FriendRepository::myFriends($uid);
$incoming  = FriendRepository::pendingIncoming($uid);
$outgoing  = FriendRepository::pendingOutgoing($uid);

$ucUser   = $user;
$ucTab    = 'friends';
$ucBadges = array(
    'fav'     => count(UserRepository::favoriteIds($uid)),
    'chat'    => ChatRepository::userUnreadCount($uid),
    'gift'    => RedPacketRepository::userAvailableCount($uid),
    'friends' => FriendRepository::pendingCount($uid),
);
?>
<link href="../css/index.css" rel="stylesheet" type="text/css" />
<link href="../css/user.css" rel="stylesheet" type="text/css" />
<link href="../css/user-center.css" rel="stylesheet" type="text/css" />
<?php $xm_prefix = '../'; xm_render_header(CategoryRepository::fetchMenuTree()); ?>

<div class="uc-wrap">
    <?php require __DIR__ . '/_side.php'; ?>

    <main class="uc-main uc-main--friends">
        <h2>市集好友<small>加好友后可以互相发消息，删除好友后双方都不能再发</small></h2>

        <?php if ($msg !== ''): ?>
            <div class="uc-msg <?php echo $msgType === 'ok' ? 'uc-msg--ok' : 'uc-msg--err'; ?>"><?php echo xm_text($msg); ?></div>
        <?php endif; ?>

        <!-- ══════════ 统计卡 ══════════ -->
        <div class="uc-friend-stats">
            <div class="uc-friend-stat"><strong><?php echo count($friends); ?></strong><span>市集好友</span></div>
            <div class="uc-friend-stat<?php echo count($incoming) > 0 ? ' is-alert' : ''; ?>">
                <strong><?php echo count($incoming); ?></strong><span>收到的申请</span>
            </div>
            <div class="uc-friend-stat"><strong><?php echo count($outgoing); ?></strong><span>等待对方处理</span></div>
        </div>

        <!-- ══════════ 收到的申请 ══════════ -->
        <?php if (!empty($incoming)): ?>
            <section class="uc-block uc-friend-block">
                <h3 class="uc-block-title">📨 收到的好友申请<small>同意后自动开启聊天</small></h3>
                <ul class="uc-friend-reqs">
                    <?php foreach ($incoming as $r): ?>
                        <li>
                            <div class="uc-friend-user">
                                <b><?php echo xm_text($r['xm_nickname'] !== '' && $r['xm_nickname'] !== null ? $r['xm_nickname'] : $r['zuser']); ?></b>
                                <span><?php echo xm_text($r['zuser']); ?></span>
                                <?php if ($r['note'] !== ''): ?>
                                    <p>附言：<?php echo xm_text($r['note']); ?></p>
                                <?php endif; ?>
                            </div>
                            <div class="uc-friend-ops">
                                <form method="post">
                                    <?php echo xm_csrf_field(); ?>
                                    <input type="hidden" name="action" value="friend_accept" />
                                    <input type="hidden" name="request_id" value="<?php echo (int)$r['request_id']; ?>" />
                                    <button type="submit" class="uc-chat-primary uc-chat-primary--sm">✓ 同意</button>
                                </form>
                                <form method="post" onsubmit="return confirm('拒绝后对方可以重新申请，确定拒绝？');">
                                    <?php echo xm_csrf_field(); ?>
                                    <input type="hidden" name="action" value="friend_reject" />
                                    <input type="hidden" name="request_id" value="<?php echo (int)$r['request_id']; ?>" />
                                    <button type="submit" class="uc-chat-ghost">拒绝</button>
                                </form>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endif; ?>

        <!-- ══════════ 我发出的申请 ══════════ -->
        <?php if (!empty($outgoing)): ?>
            <section class="uc-block uc-friend-block">
                <h3 class="uc-block-title">⏳ 等待对方处理</h3>
                <ul class="uc-friend-reqs">
                    <?php foreach ($outgoing as $r): ?>
                        <li>
                            <div class="uc-friend-user">
                                <b><?php echo xm_text($r['xm_nickname'] !== '' && $r['xm_nickname'] !== null ? $r['xm_nickname'] : $r['zuser']); ?></b>
                                <span><?php echo xm_text($r['zuser']); ?></span>
                            </div>
                            <div class="uc-friend-ops">
                                <form method="post" onsubmit="return confirm('撤回后对方就看不到这条申请了，确定撤回？');">
                                    <?php echo xm_csrf_field(); ?>
                                    <input type="hidden" name="action" value="friend_withdraw" />
                                    <input type="hidden" name="request_id" value="<?php echo (int)$r['request_id']; ?>" />
                                    <button type="submit" class="uc-chat-ghost">撤回申请</button>
                                </form>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endif; ?>

        <!-- ══════════ 好友列表 ══════════ -->
        <section class="uc-block uc-friend-block">
            <h3 class="uc-block-title">👥 好友列表</h3>
            <?php if (empty($friends)): ?>
                <div class="uc-empty"><i>👥</i>还没有好友，在下方搜索用户加个好友吧</div>
            <?php else: ?>
                <ul class="uc-friend-reqs">
                    <?php foreach ($friends as $f):
                        $name = $f['xm_nickname'] !== '' && $f['xm_nickname'] !== null ? $f['xm_nickname'] : $f['zuser'];
                        $unread = (int)$f['unread'];
                        ?>
                        <li>
                            <div class="uc-friend-user">
                                <span class="uc-friend-top">
                                    <?php if ($unread > 0): ?><i class="uc-chat-dot"><?php echo $unread > 99 ? '99+' : $unread; ?></i><?php endif; ?>
                                    <b><?php echo xm_text($name); ?></b>
                                </span>
                                <span><?php echo xm_text($f['zuser']); ?></span>
                                <?php if ($f['last_msg_text'] !== '' && $f['last_msg_text'] !== null): ?>
                                    <p><?php echo xm_text(xm_cut($f['last_msg_text'], 30)); ?></p>
                                <?php endif; ?>
                            </div>
                            <div class="uc-friend-ops">
                                <?php if ((int)$f['chat_id'] > 0): ?>
                                    <a class="uc-chat-primary uc-chat-primary--sm" href="service.php?id=<?php echo (int)$f['chat_id']; ?>">💬 发消息</a>
                                <?php endif; ?>
                                <form method="post"
                                      onsubmit="return confirm('删除好友后，双方都不能再互相发送消息；重新互加好友后才能继续聊。确定删除 <?php echo xm_text($name); ?> 吗？');">
                                    <?php echo xm_csrf_field(); ?>
                                    <input type="hidden" name="action" value="friend_remove" />
                                    <input type="hidden" name="target" value="<?php echo (int)$f['id']; ?>" />
                                    <button type="submit" class="uc-chat-ghost uc-chat-ghost--danger">删除好友</button>
                                </form>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>

        <!-- ══════════ 搜索加好友 ══════════ -->
        <section class="uc-block uc-friend-block">
            <h3 class="uc-block-title">🔍 添加好友<small>按注册邮箱或网名搜索</small></h3>
            <form method="get" action="friends.php" class="uc-friend-search">
                <input type="text" name="q" value="<?php echo xm_text($kw); ?>" maxlength="60"
                       placeholder="输入对方的注册邮箱或网名…" required />
                <button type="submit" class="uc-chat-primary uc-chat-primary--sm">搜索</button>
            </form>

            <?php if ($searched): ?>
                <?php if (empty($results)): ?>
                    <div class="uc-empty"><i>🔍</i>没找到可以添加的用户（可能已是好友或已提交申请）</div>
                <?php else: ?>
                    <ul class="uc-friend-reqs">
                        <?php foreach ($results as $u): ?>
                            <li>
                                <div class="uc-friend-user">
                                    <b><?php echo xm_text($u['xm_nickname'] !== '' && $u['xm_nickname'] !== null ? $u['xm_nickname'] : $u['zuser']); ?></b>
                                    <span><?php echo xm_text($u['zuser']); ?></span>
                                </div>
                                <form method="post" class="uc-friend-addform">
                                    <?php echo xm_csrf_field(); ?>
                                    <input type="hidden" name="action" value="friend_request" />
                                    <input type="hidden" name="target" value="<?php echo (int)$u['id']; ?>" />
                                    <input type="text" name="note" maxlength="100" placeholder="附言（选填，让对方知道你是谁）" />
                                    <button type="submit" class="uc-chat-primary uc-chat-primary--sm">＋ 加好友</button>
                                </form>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            <?php endif; ?>
        </section>
    </main>
</div>

<?php xm_render_footer(); ?>
