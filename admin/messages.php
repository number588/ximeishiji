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
 *  admin/messages.php —— 客服留言工作台（查看 / 回复 / 结束会话）
 * ----------------------------------------------------------------------------
 *  两种视图（左侧菜单两个入口，同一个文件）：
 *      messages.php                 正常会话（用户还没删除的）
 *      messages.php?view=deleted    用户已删除的会话（数据库仍在，只是用户看不到）
 *
 *  功能：
 *    · 会话列表：未读优先排序、红点数字、进行中/已结束、用户已删除标记
 *    · 筛选：全部 / 有未读 / 进行中 / 已结束，按用户邮箱·网名·标题搜索
 *    · 打开会话：右侧完整历史（用户留言在左，客服回复在右），自动标为已读
 *    · 回复：POST 到本页；结束会话后用户不能再发，只能新建会话
 *    · 「重新打开」：手滑结束时补救，会把会话恢复成进行中
 *  数据层：inc/ChatRepository.php
 * ============================================================================
 */
require_once __DIR__ . '/inc/init.php';
adm_guard();

$me      = AdminAuth::user();
$adminId = (int)($me['id'] ?? 0);

$view   = adm_input('view', 'active', 'get') === 'deleted' ? 'deleted' : 'active';
$filter = adm_input('filter', '', 'get');
$kw     = adm_input('q', '', 'get');
$page   = max(1, adm_int('page', 1, 'get'));
$openId = adm_int('open', 0, 'get');
$size   = 15;

/* ---------------------------------------------------------------------------
 * 一、写操作：回复 / 结束 / 重新打开
 * ------------------------------------------------------------------------- */
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    AdminAuth::csrfVerify();

    $action = adm_input('action', '');
    $chatId = adm_int('chat_id', 0);

    /* 操作完回到原来的列表位置（视图/筛选/搜索/打开的会话都保留） */
    $backQuery = array();
    foreach (array('view' => 'active', 'filter' => '', 'q' => '', 'open' => 0) as $k => $default) {
        $v = adm_input($k, (string)$default);
        if ($v !== '' && $v !== (string)$default) {
            $backQuery[$k] = $v;
        }
    }
    $backQuery['open'] = $chatId;
    $back = 'messages.php?' . http_build_query($backQuery);

    if ($action === 'reply' && $chatId > 0) {
        list($ok, $err) = ChatRepository::reply($chatId, $adminId, adm_input('content', ''));
        if ($ok) {
            AdminAuth::log('messages', 'reply', '回复客服会话 #' . $chatId);
            adm_redirect($back . '#chatBottom', '回复已发送，用户打开客服中心就能看到。');
        }
        adm_redirect($back, $err, 'err');
    }

    if ($action === 'close' && $chatId > 0) {
        list($ok, $err) = ChatRepository::closeChat($chatId, $adminId);
        if ($ok) {
            AdminAuth::log('messages', 'close', '结束客服会话 #' . $chatId);
            adm_redirect($back, '会话已结束：用户不能再在该会话发言，只能新建咨询。');
        }
        adm_redirect($back, $err, 'err');
    }

    if ($action === 'reopen' && $chatId > 0) {
        list($ok, $err) = ChatRepository::reopenChat($chatId, $adminId);
        if ($ok) {
            AdminAuth::log('messages', 'reopen', '重新打开客服会话 #' . $chatId);
            adm_redirect($back, '会话已重新打开，用户可以继续留言。');
        }
        adm_redirect($back, $err, 'err');
    }

    adm_redirect('messages.php', '未知操作。', 'err');
}

/* ---------------------------------------------------------------------------
 * 二、列表与当前会话
 * ------------------------------------------------------------------------- */
$total = 0;
$list  = ChatRepository::adminChats($view, $filter, $kw, $page, $size, $total);
$pages = max(1, (int)ceil($total / $size));

/* 当前打开的会话：默认打开列表第一条（有未读时就是最需要处理的那条） */
if ($openId <= 0 && !empty($list)) {
    $openId = (int)$list[0]['id'];
}
$chat     = $openId > 0 ? ChatRepository::adminChat($openId) : null;
$messages = array();

/* 概览数字取在「标为已读」之前，页面顶部的待处理数才是真实的待办量 */
$stats = ChatRepository::stats();

if ($chat) {
    ChatRepository::markReadByAdmin($openId);   /* 打开即已读 */
    $messages = ChatRepository::messages($openId, 0, 500);

    /* 当前会话刚被标为已读，列表里那颗红点要同步消失（避免同页显示矛盾） */
    foreach ($list as $k => $row) {
        if ((int)$row['id'] === $openId) {
            $list[$k]['unread'] = 0;
        }
    }
}

$keepQuery = array();
if ($view === 'deleted') { $keepQuery['view'] = 'deleted'; }
if ($filter !== '')      { $keepQuery['filter'] = $filter; }
if ($kw !== '')          { $keepQuery['q'] = $kw; }

$isDeletedView = $view === 'deleted';

adm_page_start(
    $isDeletedView ? '用户已删除的会话' : '客服消息',
    $isDeletedView ? 'messages.php?view=deleted' : 'messages.php',
    $isDeletedView
        ? '这些会话被用户从自己的列表里删除了，数据库完整保留。用户看不到你的回复，如需联系请改用邮箱。'
        : '用户在前台「联系客服」提交的留言都在这里。打开会话即标为已读，回复后用户端会出现红色数字提醒。',
    '<span class="adm-tip">待处理 <strong style="color:#FF5000">' . (int)$stats['unread'] . '</strong> 条 · 进行中 ' . (int)$stats['chat_open'] . ' 个 · 今日新留言 ' . (int)$stats['today'] . ' 条</span>'
);

if ($isDeletedView) {
    adm_note('这里显示的是<strong>用户已删除</strong>的会话：用户自己的「联系客服」列表里看不到，但记录不会被真正删除，方便你<strong>查历史、处理纠纷</strong>。此类会话不能回复（用户收不到）。', 'warn');
}
?>

<style>
/* 本页专用：两栏聊天工作台（后台样式表只管通用组件，聊天布局放这里更好维护） */
.adm-chat { display: grid; grid-template-columns: 360px minmax(0, 1fr); gap: 16px; align-items: start; }
.adm-chat-list { background: #fff; border: 1px solid var(--a-border); border-radius: 12px; overflow: hidden; }
.adm-chat-list-head { padding: 12px 14px; border-bottom: 1px solid var(--a-border); display: flex; align-items: center; gap: 8px; }
.adm-chat-list-head strong { font-size: 14px; }
.adm-chat-items { max-height: 620px; overflow-y: auto; }
.adm-chat-item { display: block; padding: 11px 14px; border-bottom: 1px solid #F1F4F8; text-decoration: none; position: relative; }
.adm-chat-item:hover { background: #FAFBFD; }
.adm-chat-item.is-active { background: #FFF5F0; box-shadow: inset 3px 0 0 var(--a-primary); }
.adm-chat-item-top { display: flex; align-items: center; gap: 6px; }
.adm-chat-item-top b { font-size: 13px; color: var(--a-text); font-weight: 600; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.adm-chat-item.has-unread .adm-chat-item-top b { color: #B92A32; }
.adm-chat-unread { flex: none; background: #FF3B30; color: #fff; font-size: 10.5px; line-height: 17px; min-width: 17px; padding: 0 5px; border-radius: 999px; text-align: center; font-weight: 700; }
.adm-chat-item-mid { font-size: 12px; color: var(--a-text-muted); margin: 4px 0 6px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.adm-chat-item-foot { display: flex; align-items: center; justify-content: space-between; font-size: 11.5px; color: #A6B2BE; }
.adm-chat-panel { background: #fff; border: 1px solid var(--a-border); border-radius: 12px; overflow: hidden; display: flex; flex-direction: column; }
.adm-chat-panel-head { padding: 12px 16px; border-bottom: 1px solid var(--a-border); display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
.adm-chat-panel-head h3 { font-size: 14.5px; margin: 0; }
.adm-chat-panel-head .adm-chat-user { font-size: 12px; color: var(--a-text-muted); margin-left: auto; }
.adm-chat-body { padding: 16px; background: #FAFBFD; max-height: 430px; min-height: 260px; overflow-y: auto; }
.adm-chat-row { display: flex; flex-direction: column; align-items: flex-start; margin-bottom: 13px; }
.adm-chat-row.is-admin { align-items: flex-end; }
.adm-chat-bubble { max-width: 74%; padding: 9px 13px; border-radius: 12px; background: #fff; border: 1px solid #E7ECF2; font-size: 13.5px; line-height: 1.7; white-space: pre-wrap; word-break: break-word; color: var(--a-text); }
.adm-chat-row.is-admin .adm-chat-bubble { background: var(--a-primary); border-color: transparent; color: #fff; }
.adm-chat-meta { font-size: 11px; color: #A6B2BE; margin-top: 4px; }
.adm-chat-sys { width: fit-content; margin: 0 auto 13px; padding: 4px 12px; border-radius: 999px; background: #EEF1F5; color: #7C8B9C; font-size: 11.5px; }
.adm-chat-composer { border-top: 1px solid var(--a-border); padding: 12px 14px 14px; }
.adm-chat-composer textarea { width: 100%; box-sizing: border-box; min-height: 84px; border: 1.5px solid var(--a-border); border-radius: 10px; padding: 9px 11px; font-size: 13.5px; line-height: 1.65; font-family: inherit; resize: vertical; }
.adm-chat-composer textarea:focus { outline: none; border-color: var(--a-primary); }
.adm-chat-composer-foot { display: flex; align-items: center; gap: 8px; margin-top: 9px; }
.adm-chat-composer-foot .adm-hint { margin: 0; }
.adm-chat-actions { margin-left: auto; display: flex; gap: 8px; }
.adm-chat-locked { padding: 14px 16px; border-top: 1px solid var(--a-border); background: #FAFBFD; font-size: 12.5px; color: var(--a-text-muted); display: flex; align-items: center; gap: 10px; }
.adm-chat-empty { padding: 70px 20px; text-align: center; color: var(--a-text-muted); font-size: 13px; }
@media (max-width: 1100px) { .adm-chat { grid-template-columns: 1fr; } .adm-chat-items { max-height: 300px; } }
</style>

<div class="adm-chat">
    <!-- ══════════ 左：会话列表 ══════════ -->
    <div class="adm-chat-list">
        <div class="adm-chat-list-head">
            <strong><?php echo $isDeletedView ? '已删除会话' : '会话列表'; ?></strong>
            <span class="adm-hint" style="margin:0">共 <?php echo (int)$total; ?> 个</span>
        </div>

        <div style="padding:10px 12px;border-bottom:1px solid var(--a-border)">
            <form method="get" action="messages.php" class="adm-inline" style="gap:6px">
                <?php if ($isDeletedView): ?><input type="hidden" name="view" value="deleted"><?php endif; ?>
                <select class="adm-select adm-input--sm" name="filter" style="width:96px">
                    <?php foreach (array('' => '全部', 'unread' => '有未读', 'open' => '进行中', 'closed' => '已结束') as $k => $label): ?>
                        <option value="<?php echo $k; ?>" <?php echo $filter === $k ? 'selected' : ''; ?>><?php echo $label; ?></option>
                    <?php endforeach; ?>
                </select>
                <input class="adm-input adm-input--sm" type="text" name="q" value="<?php echo adm_h($kw); ?>"
                       placeholder="邮箱 / 网名 / 标题" style="flex:1;min-width:90px">
                <button type="submit" class="adm-btn adm-btn--sm">筛选</button>
            </form>
        </div>

        <?php if (empty($list)): ?>
            <div class="adm-chat-empty">
                <?php echo $isDeletedView ? '没有用户删除过会话' : '暂无用户留言'; ?>
            </div>
        <?php else: ?>
            <div class="adm-chat-items">
                <?php foreach ($list as $c):
                    $unread   = (int)$c['unread'];
                    $isActive = $chat && (int)$chat['id'] === (int)$c['id'];
                    $closed   = $c['status'] === 'closed';
                    $q = $keepQuery; $q['open'] = (int)$c['id'];
                ?>
                    <a class="adm-chat-item<?php echo $isActive ? ' is-active' : ''; ?><?php echo $unread > 0 ? ' has-unread' : ''; ?>"
                       href="messages.php?<?php echo adm_h(http_build_query($q)); ?>">
                        <span class="adm-chat-item-top">
                            <?php if ($unread > 0): ?><i class="adm-chat-unread"><?php echo $unread > 99 ? '99+' : $unread; ?></i><?php endif; ?>
                            <b><?php echo adm_h($c['subject'] !== '' ? $c['subject'] : '（无标题）'); ?></b>
                        </span>
                        <span class="adm-chat-item-mid"><?php echo adm_h($c['last_msg_text'] !== '' ? $c['last_msg_text'] : '—'); ?></span>
                        <span class="adm-chat-item-foot">
                            <span>
                                <?php if ($c['type'] === 'system'): ?><strong style="color:#B26A00">📢 通知</strong> · <?php endif; ?>
                                <?php echo adm_h($c['xm_nickname'] !== '' && $c['xm_nickname'] !== null ? $c['xm_nickname'] : ($c['zuser'] ?? ('用户 #' . $c['user_id']))); ?>
                                <?php if ($closed): ?>· 已结束<?php endif; ?>
                                <?php if ((int)$c['user_deleted'] === 1): ?>· <strong style="color:#B92A32">用户已删除</strong><?php endif; ?>
                            </span>
                            <time><?php echo adm_h($c['last_msg_at'] ?? $c['created_at']); ?></time>
                        </span>
                    </a>
                <?php endforeach; ?>
            </div>
            <?php echo adm_pager($page, $pages, $keepQuery); ?>
        <?php endif; ?>
    </div>

    <!-- ══════════ 右：会话内容 ══════════ -->
    <div class="adm-chat-panel">
        <?php if (!$chat): ?>
            <div class="adm-chat-empty">左侧选择一个会话查看留言</div>
        <?php else:
            $q = $keepQuery; $q['open'] = (int)$chat['id'];
            $backUrl = 'messages.php?' . http_build_query($q);
            $canReply = ((int)$chat['user_deleted'] === 0) && $chat['status'] === 'open';
        ?>
            <div class="adm-chat-panel-head">
                <h3><?php echo adm_h($chat['subject'] !== '' ? $chat['subject'] : '咨询'); ?></h3>
                <?php if ($chat['status'] === 'closed'): ?>
                    <?php echo adm_badge('已结束', 'gray'); ?>
                <?php else: ?>
                    <?php echo adm_badge('进行中', 'ok'); ?>
                <?php endif; ?>
                <?php if ((int)$chat['user_deleted'] === 1): ?>
                    <?php echo adm_badge('用户已删除', 'err'); ?>
                <?php endif; ?>
                <span class="adm-chat-user">
                    用户：<?php echo adm_h($chat['xm_nickname'] !== '' && $chat['xm_nickname'] !== null ? $chat['xm_nickname'] : ($chat['zuser'] ?? ('#' . $chat['user_id']))); ?>
                    · 金币 <?php echo number_format((float)($chat['xm_coins'] ?? 0), 2); ?>
                    · 发起 <?php echo adm_h($chat['created_at']); ?>
                    <?php if (!empty($chat['closed_at'])): ?>· 结束 <?php echo adm_h($chat['closed_at']); ?><?php endif; ?>
                </span>
            </div>

            <div class="adm-chat-body" id="chatBody">
                <?php foreach ($messages as $m):
                    if ($m['sender'] === 'system'): ?>
                        <div class="adm-chat-sys"><?php echo adm_h($m['content']); ?></div>
                    <?php else: ?>
                        <div class="adm-chat-row <?php echo $m['sender'] === 'admin' ? 'is-admin' : 'is-user'; ?>">
                            <div class="adm-chat-bubble"><?php echo adm_h($m['content']); ?></div>
                            <div class="adm-chat-meta">
                                <?php echo $m['sender'] === 'admin' ? '客服' : '用户'; ?> · <?php echo adm_h($m['created_at']); ?>
                            </div>
                        </div>
                    <?php endif;
                endforeach; ?>
                <div id="chatBottom"></div>
            </div>

            <?php if ($canReply): ?>
                <form method="post" action="<?php echo adm_h($backUrl); ?>" class="adm-chat-composer">
                    <?php echo AdminAuth::csrfField(); ?>
                    <input type="hidden" name="action" value="reply">
                    <input type="hidden" name="chat_id" value="<?php echo (int)$chat['id']; ?>">
                    <?php foreach ($keepQuery as $k => $v): ?>
                        <input type="hidden" name="<?php echo adm_h($k); ?>" value="<?php echo adm_h($v); ?>">
                    <?php endforeach; ?>
                    <textarea name="content" id="replyInput" maxlength="1000" placeholder="输入回复内容…（Ctrl + Enter 发送）" required></textarea>
                    <div class="adm-chat-composer-foot">
                        <span class="adm-hint">回复后用户端「联系客服」会出现红色数字提醒</span>
                        <div class="adm-chat-actions">
                            <button type="submit" class="adm-btn">发送回复</button>
                            <button type="submit" name="action" value="close" class="adm-btn adm-btn--ghost" formnovalidate
                                    data-confirm="结束本次会话？结束后用户不能再在该会话发言，只能新建咨询。">结束聊天</button>
                        </div>
                    </div>
                </form>
            <?php elseif ((int)$chat['user_deleted'] === 1): ?>
                <div class="adm-chat-locked">
                    <span>⚠️ 用户已删除该会话，回复不会被看到。如需联系请通过用户邮箱（<?php echo adm_h($chat['zuser'] ?? ''); ?>）。</span>
                    <?php if ($chat['status'] === 'open'): ?>
                        <form method="post" action="<?php echo adm_h($backUrl); ?>" style="margin-left:auto">
                            <?php echo AdminAuth::csrfField(); ?>
                            <input type="hidden" name="action" value="close">
                            <input type="hidden" name="chat_id" value="<?php echo (int)$chat['id']; ?>">
                            <?php foreach ($keepQuery as $k => $v): ?>
                                <input type="hidden" name="<?php echo adm_h($k); ?>" value="<?php echo adm_h($v); ?>">
                            <?php endforeach; ?>
                            <button type="submit" class="adm-btn adm-btn--sm adm-btn--ghost">标记结束</button>
                        </form>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="adm-chat-locked">
                    <span>本次会话已结束，用户只能新建咨询。</span>
                    <form method="post" action="<?php echo adm_h($backUrl); ?>" style="margin-left:auto">
                        <?php echo AdminAuth::csrfField(); ?>
                        <input type="hidden" name="action" value="reopen">
                        <input type="hidden" name="chat_id" value="<?php echo (int)$chat['id']; ?>">
                        <?php foreach ($keepQuery as $k => $v): ?>
                            <input type="hidden" name="<?php echo adm_h($k); ?>" value="<?php echo adm_h($v); ?>">
                        <?php endforeach; ?>
                        <button type="submit" class="adm-btn adm-btn--sm adm-btn--ghost"
                                data-confirm="重新打开后用户可以继续在这个会话留言，确定吗？">重新打开会话</button>
                    </form>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<script>
/* 打开会话滚到底部 + Ctrl+Enter 发送（本页小交互，不额外引文件） */
(function () {
    var body = document.getElementById('chatBody');
    if (body) { body.scrollTop = body.scrollHeight; }

    var ta = document.getElementById('replyInput');
    if (ta) {
        ta.addEventListener('keydown', function (e) {
            if ((e.ctrlKey || e.metaKey) && e.key === 'Enter') {
                e.preventDefault();
                ta.form.submit();
            }
        });
    }
})();
</script>

<?php adm_page_end(); ?>
