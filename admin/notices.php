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
 *  admin/notices.php —— 消息群发（给用户发官方通知）
 * ----------------------------------------------------------------------------
 *  功能：
 *    · 发送对象：全部用户 / 指定用户（可多选、可搜索）
 *    · 允许回复开关：关闭后用户在消息中心只能看不能回
 *    · 发送记录：每批次 已读 / 未读 / 回复数 / 阅读率
 *    · 阅读明细：?id=批次 → 每个收件人读了没、有没有回复、一键进会话回复
 *
 *  原理：发送时给每个收件人建一条 type='system' 的会话（xm_chat）+ 一条消息，
 *        用户在「消息中心」看到的就是一条通知会话；用户回复会回到「客服消息」。
 *  数据层：inc/ChatRepository::sendNotice / adminNotices / noticeItems
 * ============================================================================
 */
require_once __DIR__ . '/inc/init.php';
adm_guard();

$me      = AdminAuth::user();
$adminId = (int)($me['id'] ?? 0);

/* ---------------------------------------------------------------------------
 * 一、发送
 * ------------------------------------------------------------------------- */
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    AdminAuth::csrfVerify();

    if (adm_input('action') === 'send') {
        $title      = adm_input('title');
        $content    = adm_input('content');
        $scope      = adm_input('scope', 'all') === 'users' ? 'users' : 'all';
        $allowReply = adm_input('allow_reply', '1') === '1';

        $userIds = array();
        if ($scope === 'users') {
            $raw = isset($_POST['user_ids']) && is_array($_POST['user_ids']) ? $_POST['user_ids'] : array();
            foreach ($raw as $v) {
                $v = (int)$v;
                if ($v > 0) { $userIds[] = $v; }
            }
        }

        list($count, $err) = ChatRepository::sendNotice($adminId, $title, $content, $scope, $userIds, $allowReply);
        if ($count > 0) {
            AdminAuth::log('notices', 'send',
                '群发通知「' . $title . '」（' . ($scope === 'all' ? '全部用户' : '指定 ' . $count . ' 人') . '）');
            adm_redirect('notices.php',
                '发送成功：' . $count . ' 位用户已收到通知，用户端「消息中心」会出现红色数字提醒。');
        }
        adm_redirect('notices.php', $err, 'err');
    }

    adm_redirect('notices.php', '未知操作。', 'err');
}

/* ---------------------------------------------------------------------------
 * 二、页面数据
 * ------------------------------------------------------------------------- */
$q  = adm_input('q', '', 'get');
$nd = adm_int('id', 0, 'get');     /* 阅读明细 */
$preset = adm_int('uid', 0, 'get');/* 从用户管理跳过来预选 */

/* 明细视图 */
$detail = null;
$items  = array();
$readN  = 0; $unreadN = 0; $deletedN = 0;
if ($nd > 0) {
    $detail = ChatRepository::adminNotice($nd);
    if ($detail) {
        $items = ChatRepository::noticeItems($nd);
        foreach ($items as $it) {
            if ((int)$it['user_deleted'] === 1) { $deletedN++; continue; }
            if ((int)$it['unread'] === 0) { $readN++; } else { $unreadN++; }
        }
    }
}

/* 用户选择列表 */
$users = array();
$uw = '1';
if ($q !== '') {
    $like = '%' . str_replace(array('\\', '%', '_'), array('\\\\', '\\%', '\\_'), $q) . '%';
    $uw = "(u.`zuser` like '" . mysqli_real_escape_string($connect, $like) . "' escape '\\\\'
           or u.`xm_nickname` like '" . mysqli_real_escape_string($connect, $like) . "' escape '\\\\')";
}
$res = mysqli_query($connect,
    "select u.`id`,u.`zuser`,u.`xm_nickname` from `news_user_vip_2` u where {$uw} order by u.`id` desc limit 200");
while ($res && ($row = mysqli_fetch_assoc($res))) {
    $users[] = $row;
}

/* 发送记录 */
$page  = max(1, adm_int('page', 1, 'get'));
$size  = 15;
$total = 0;
$batches = ChatRepository::adminNotices($page, $size, $total);
$pages   = max(1, (int)ceil($total / $size));

adm_page_start(
    '消息群发',
    'notices.php',
    '给用户发官方通知。用户端「消息中心」会显示红色数字提醒；关闭「允许回复」后用户只能查看不能回复。',
    '<a class="adm-btn adm-btn--ghost" href="messages.php">💬 去客服消息</a>'
);

if ($detail) {
    adm_note('这是「' . adm_h($detail['title']) . '」的阅读明细。已读 = 用户打开过这条通知；用户删除后自己看不到了，仍计入列表并单独标注。', 'info');
}
?>
<?php if ($detail): ?>
<!-- ══════════ 阅读明细 ══════════ -->
<div class="adm-card">
    <div class="adm-card-head">
        <h2>📖 阅读明细：<?php echo adm_h($detail['title']); ?></h2>
        <span class="adm-tip">
            应到 <strong><?php echo count($items); ?></strong> 人 ·
            已读 <strong style="color:#14804F"><?php echo $readN; ?></strong> ·
            未读 <strong style="color:#D9480F"><?php echo $unreadN; ?></strong> ·
            用户已删除 <?php echo $deletedN; ?> ·
            阅读率 <strong><?php echo count($items) - $deletedN > 0 ? round($readN / (count($items) - $deletedN) * 100, 1) : 0; ?>%</strong>
        </span>
        <div class="adm-card-tools"><a class="adm-btn adm-btn--sm adm-btn--ghost" href="notices.php">← 返回列表</a></div>
    </div>

    <table class="adm-table">
        <tr><th>用户</th><th>状态</th><th>回复</th><th>发送时间</th><th>操作</th></tr>
        <?php if (empty($items)): ?>
            <tr><td colspan="5" class="adm-hint">没有收件人</td></tr>
        <?php else: foreach ($items as $it):
            $name = $it['xm_nickname'] !== '' && $it['xm_nickname'] !== null ? $it['xm_nickname'] : ($it['zuser'] ?? ('#' . $it['user_id']));
            $isDeleted = (int)$it['user_deleted'] === 1;
        ?>
            <tr>
                <td><strong><?php echo adm_h($name); ?></strong><div class="adm-hint"><?php echo adm_h($it['zuser'] ?? ''); ?></div></td>
                <td>
                    <?php if ($isDeleted): ?>
                        <?php echo adm_badge('用户已删除', 'err'); ?>
                    <?php elseif ((int)$it['unread'] === 0): ?>
                        <?php echo adm_badge('已读', 'ok'); ?>
                    <?php else: ?>
                        <?php echo adm_badge('未读', 'warn'); ?>
                    <?php endif; ?>
                </td>
                <td><?php echo (int)$it['reply_count'] > 0 ? '<strong style="color:#FF5000">' . (int)$it['reply_count'] . ' 条</strong>' : '—'; ?></td>
                <td><?php echo adm_h($it['sent_at']); ?></td>
                <td>
                    <a class="adm-btn adm-btn--sm adm-btn--ghost" href="messages.php?open=<?php echo (int)$it['chat_id']; ?>">查看会话</a>
                </td>
            </tr>
        <?php endforeach; endif; ?>
    </table>
</div>

<?php else: ?>
<!-- ══════════ 发送表单 + 记录列表 ══════════ -->
<div class="adm-grid-2">
    <!-- 左：发送表单 -->
    <div class="adm-card">
        <div class="adm-card-head"><h2>📢 发送新通知</h2></div>
        <form method="post" action="notices.php" id="ntForm">
            <?php echo AdminAuth::csrfField(); ?>
            <input type="hidden" name="action" value="send">

            <div class="adm-field">
                <label>通知标题 <span class="adm-hint">（用户会话列表直接显示，1~80 字）</span></label>
                <input class="adm-input" type="text" name="title" maxlength="80" required placeholder="例如：双十一全场满减活动开始啦">
            </div>

            <div class="adm-field">
                <label>通知内容</label>
                <textarea class="adm-input" name="content" rows="6" maxlength="1000" required
                          placeholder="写清楚活动内容 / 注意事项…（最多 1000 字，换行会保留）"></textarea>
            </div>

            <div class="adm-field">
                <label>允许用户回复</label>
                <div class="adm-radios">
                    <label><input type="radio" name="allow_reply" value="1" checked> 允许回复（回复进「客服消息」）</label>
                    <label><input type="radio" name="allow_reply" value="0"> 仅通知（用户不能回复）</label>
                </div>
            </div>

            <div class="adm-field">
                <label>发送对象</label>
                <div class="adm-radios" id="ntScope">
                    <label><input type="radio" name="scope" value="all" checked> 全部用户</label>
                    <label><input type="radio" name="scope" value="users"> 指定用户</label>
                </div>
            </div>

            <div class="adm-field" id="ntUserBox" hidden>
                <div class="adm-inline" style="margin-bottom:8px">
                    <input class="adm-input adm-input--sm" type="text" name="q" id="ntUserSearch" value="<?php echo adm_h($q); ?>"
                           placeholder="搜索邮箱 / 网名后回车" style="flex:1">
                    <button type="button" class="adm-btn adm-btn--sm adm-btn--ghost"
                            onclick="var q=document.getElementById('ntUserSearch').value;location.href='notices.php?uid=<?php echo $preset; ?>&'+(q?'q='+encodeURIComponent(q):'')">搜索</button>
                    <label class="adm-switch" style="margin-left:auto">
                        <input type="checkbox" id="ntAllUsers">
                        <span class="adm-switch-track"></span>
                        <span class="adm-switch-text">全选</span>
                    </label>
                </div>
                <div class="adm-rp-users" id="ntUserList">
                    <?php if (empty($users)): ?>
                        <p class="adm-hint">没有匹配的用户</p>
                    <?php else: foreach ($users as $u):
                        $checked = ($preset > 0 && (int)$u['id'] === $preset);
                    ?>
                        <label class="adm-rp-user<?php echo $checked ? ' is-checked' : ''; ?>">
                            <input type="checkbox" name="user_ids[]" value="<?php echo (int)$u['id']; ?>"<?php echo $checked ? ' checked' : ''; ?>>
                            <span class="adm-rp-user-name">
                                <?php echo adm_h($u['xm_nickname'] !== '' ? $u['xm_nickname'] : $u['zuser']); ?>
                                <small><?php echo adm_h($u['zuser']); ?></small>
                            </span>
                        </label>
                    <?php endforeach; endif; ?>
                </div>
                <span class="adm-hint">列表最多显示 200 位用户，可先搜索再勾选；从「用户管理」点「发通知」进来会自动勾选该用户。</span>
            </div>

            <div class="adm-inline" style="margin-top:8px">
                <button type="submit" class="adm-btn" data-confirm="确认发送？发送后用户端立即出现红色数字提醒，无法撤回。">📢 立即发送</button>
                <span class="adm-hint" style="margin:0">发送后每位用户收到一条独立通知，已读情况可精确统计。</span>
            </div>
        </form>
    </div>

    <!-- 右：发送记录 -->
    <div class="adm-card">
        <div class="adm-card-head">
            <h2>📋 发送记录</h2>
            <span class="adm-tip">共 <?php echo (int)$total; ?> 次</span>
        </div>

        <?php if (empty($batches)): ?>
            <div class="adm-chat-empty" style="padding:50px 20px">还没有发送过通知</div>
        <?php else: ?>
        <table class="adm-table">
            <tr><th>标题</th><th>对象</th><th>已读 / 未读</th><th>回复</th><th>时间</th><th></th></tr>
            <?php foreach ($batches as $b):
                $recv   = (int)$b['recv_count'];
                $read   = (int)$b['read_count'];
                $alive  = (int)$b['alive_count'];
                $unread = $alive - $read;
                $rate   = $alive > 0 ? round($read / $alive * 100, 1) : 0;
            ?>
                <tr>
                    <td><strong><?php echo adm_h($b['title']); ?></strong>
                        <?php echo (int)$b['allow_reply'] === 1 ? '' : adm_badge('禁回复', 'gray'); ?>
                        <div class="adm-hint">by <?php echo adm_h($b['admin_name'] ?? ('管理员#' . $b['created_by'])); ?></div>
                    </td>
                    <td><?php echo $b['target_type'] === 'all' ? '全部用户' : '指定用户'; ?><div class="adm-hint"><?php echo $recv; ?> 人</div></td>
                    <td>
                        <strong style="color:#14804F"><?php echo $read; ?></strong> /
                        <strong style="color:#D9480F"><?php echo max(0, $unread); ?></strong>
                        <div class="adm-hint">阅读率 <?php echo $rate; ?>%</div>
                    </td>
                    <td><?php echo (int)$b['reply_count'] > 0 ? '<strong style="color:#FF5000">' . (int)$b['reply_count'] . '</strong>' : '0'; ?></td>
                    <td><?php echo adm_h($b['created_at']); ?></td>
                    <td><a class="adm-btn adm-btn--sm adm-btn--ghost" href="notices.php?id=<?php echo (int)$b['id']; ?>">明细</a></td>
                </tr>
            <?php endforeach; ?>
        </table>
        <?php echo adm_pager($page, $pages, array()); ?>
        <?php endif; ?>
    </div>
</div>

<script>
/* 发送对象切换 + 全选（与红包页同款交互） */
(function () {
    var scopeAll  = document.querySelector('#ntScope input[value="all"]');
    var scopeUser = document.querySelector('#ntScope input[value="users"]');
    var userBox   = document.getElementById('ntUserBox');
    function sync() {
        if (!scopeUser) { return; }
        userBox.hidden = !scopeUser.checked;
    }
    if (scopeAll && scopeUser) {
        scopeAll.addEventListener('change', sync);
        scopeUser.addEventListener('change', sync);
        sync();
    }
    var all = document.getElementById('ntAllUsers');
    if (all) {
        all.addEventListener('change', function () {
            var boxes = document.querySelectorAll('#ntUserList input[type="checkbox"]');
            for (var i = 0; i < boxes.length; i++) { boxes[i].checked = all.checked; }
        });
    }
})();
</script>
<?php endif; ?>

<?php adm_page_end(); ?>
