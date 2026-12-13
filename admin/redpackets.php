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
 *  admin/redpackets.php —— 红包发放（给用户发金币）
 * ----------------------------------------------------------------------------
 *  发放方式：单个用户 / 多个用户 / 全部用户
 *  有效期　：永久 / N 天后截止 / 指定日期截止
 *  发放说明：用户领取时在红包卡片上能看到（写清发放原因，避免用户疑惑）
 *
 *  流程：发放只生成「待领取」记录 → 用户到「我的红包」点领取才到账
 *        → 到账同时写一条 xm_recharge 流水（status=gift），可对账、可追溯。
 *
 *  本页还提供：
 *    · 统计卡：总发放份数 / 已领取 / 待领取 / 已发金币 / 已领金币
 *    · 发放记录：每批次的领取率、有效期
 *    · 领取明细：?id=批次号，看谁领了、谁还没领
 *    · 作废：批次发错时，把「还没领的」一次性作废（已领的不动）
 *  数据层：inc/RedPacketRepository.php
 * ============================================================================
 */
require_once __DIR__ . '/inc/init.php';
adm_guard();

$me      = AdminAuth::user();
$adminId = (int)($me['id'] ?? 0);

/* ---------------------------------------------------------------------------
 * 一、发放 / 作废
 * ------------------------------------------------------------------------- */
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    AdminAuth::csrfVerify();
    $action = adm_input('action', '');

    if ($action === 'send') {
        $title  = adm_input('title');
        $note   = adm_input('note');
        $coins  = adm_input('coins');
        $scope  = adm_input('scope', 'all');
        $expire = adm_input('expire_type', 'forever');
        $days   = adm_int('expire_days', 7);
        $date   = adm_input('expire_date');

        $userIds = null;
        if ($scope !== 'all') {
            $raw = isset($_POST['user_ids']) && is_array($_POST['user_ids']) ? $_POST['user_ids'] : array();
            $userIds = array();
            foreach ($raw as $v) {
                $v = (int)$v;
                if ($v > 0) { $userIds[] = $v; }
            }
        }

        list($ok, $err, $batchNo, $count) = RedPacketRepository::create(
            $title, $note, (float)$coins, $userIds, $expire, $days, $date, $adminId
        );

        if ($ok) {
            AdminAuth::log('redpackets', 'send',
                '发放红包 ' . $batchNo . '（' . $title . '）每人 ' . $coins . ' 金币，共 ' . $count . ' 份');
            adm_redirect('redpackets.php?batch=' . urlencode($batchNo),
                '发放成功：' . $count . ' 份，每份 ' . number_format((float)$coins, 2) . ' 金币。用户到「我的红包」领取后到账。');
        }
        adm_redirect('redpackets.php', $err, 'err');
    }

    if ($action === 'void') {
        global $connect;
        $pid = adm_int('id', 0);
        $b   = RedPacketRepository::batch($pid);
        if (!$b) {
            adm_redirect('redpackets.php', '批次不存在。', 'err');
        }
        $stmt = mysqli_prepare($connect,
            "update `xm_red_packet_item` set `status`='expired' where `packet_id`=? and `status`='pending'");
        $stmt->bind_param('i', $pid);
        mysqli_stmt_execute($stmt);
        $n = mysqli_stmt_affected_rows($stmt);
        mysqli_stmt_close($stmt);

        AdminAuth::log('redpackets', 'void', '作废红包 ' . $b['batch_no'] . ' 未领取 ' . $n . ' 份');
        adm_redirect('redpackets.php?id=' . $pid, '已作废 ' . $n . ' 份未领取的红包。');
    }

    adm_redirect('redpackets.php', '未知操作。', 'err');
}

/* ---------------------------------------------------------------------------
 * 二、页面数据
 * ------------------------------------------------------------------------- */
$q       = adm_input('q', '', 'get');
$pid     = adm_int('id', 0, 'get');
$batchNo = adm_input('batch', '', 'get');
$preset  = adm_int('uid', 0, 'get');      /* 从用户管理页「发红包」跳过来时预选该用户 */

/* 用户列表（勾选用，最多 200 个，可按邮箱/网名搜索） */
$users = array();
$uw = '1';
if ($q !== '') {
    $like = '%' . str_replace(array('\\', '%', '_'), array('\\\\', '\\%', '\\_'), $q) . '%';
    $uw = "(u.`zuser` like '" . mysqli_real_escape_string($connect, $like) . "' escape '\\\\'
           or u.`xm_nickname` like '" . mysqli_real_escape_string($connect, $like) . "' escape '\\\\')";
}
$res = mysqli_query($connect,
    "select u.`id`,u.`zuser`,u.`xm_nickname`,u.`xm_coins`,
            (select count(*) from `xm_red_packet_item` i where i.`user_id`=u.`id` and i.`status`='pending') as gift_pending
     from `news_user_vip_2` u where {$uw} order by u.`id` desc limit 200");
while ($res && ($row = mysqli_fetch_assoc($res))) {
    $users[] = $row;
}
$userTotal = 0;
$res = mysqli_query($connect, "select count(*) as c from `news_user_vip_2`");
if ($res) { $userTotal = (int)mysqli_fetch_assoc($res)['c']; }

$batches = RedPacketRepository::listBatches(100);
$stats   = RedPacketRepository::stats();

/* 明细：?id= / ?batch= */
$detail = null;
$items  = array();
if ($pid <= 0 && $batchNo !== '') {
    $res = mysqli_query($connect,
        "select `id` from `xm_red_packet` where `batch_no`='" . mysqli_real_escape_string($connect, $batchNo) . "' limit 1");
    if ($res && ($row = mysqli_fetch_assoc($res))) { $pid = (int)$row['id']; }
}
if ($pid > 0) {
    $detail = RedPacketRepository::batch($pid);
    if ($detail) {
        $items = RedPacketRepository::items($pid, '', 500);
    }
}

adm_page_start(
    '红包发放',
    'redpackets.php',
    '给用户发金币红包：可选单个 / 多个 / 全部用户，可设置有效期与发放说明。用户领取后才到账，可查谁领了、谁还没领。',
    '<a class="adm-btn adm-btn--ghost" href="recharge_stats.php">📈 充值统计</a>'
);

adm_note('
    <strong>怎么发：</strong>填标题和金额 → 选发放对象（全部用户 / 勾选指定用户）→ 选有效期 → 填一句发放说明 →
    点「立即发放」。<br>
    <strong>用户怎么领：</strong>用户登录后左侧「🧧 我的红包」会亮起红色数字，点「立即领取」金币立即到账，
    同时在「账户信息 → 金币流水」留一条 <code>红包到账</code> 记录。<br>
    <strong>有效期：</strong>过期没领的红包会自动变为「已过期」，不会到账；发错了可以用「作废」把<strong>未领取的</strong>一次性收掉（已领取的不受影响）。
');
?>

<!-- ══════════ 统计卡 ══════════ -->
<div class="adm-grid adm-grid--4" style="margin-bottom:16px">
    <div class="adm-card"><div class="adm-card-body">
        <div class="adm-hint" style="margin:0">总发放份数</div>
        <div style="font-size:26px;font-weight:800;color:#1E2A3A"><?php echo (int)$stats['items']; ?><small style="font-size:13px;color:#8A99A8;font-weight:400"> 份</small></div>
        <div class="adm-hint" style="margin:0">已领 <?php echo (int)$stats['claimed']; ?> · 待领 <?php echo (int)$stats['pending']; ?> · 过期 <?php echo (int)$stats['expired']; ?></div>
    </div></div>
    <div class="adm-card"><div class="adm-card-body">
        <div class="adm-hint" style="margin:0">已发金币（应发）</div>
        <div style="font-size:26px;font-weight:800;color:#FF5000"><?php echo number_format((float)$stats['coins_issued'], 2); ?></div>
        <div class="adm-hint" style="margin:0">共 <?php echo (int)$stats['batches']; ?> 个发放批次</div>
    </div></div>
    <div class="adm-card"><div class="adm-card-body">
        <div class="adm-hint" style="margin:0">已领金币（实发）</div>
        <div style="font-size:26px;font-weight:800;color:#14804F"><?php echo number_format((float)$stats['coins_claimed'], 2); ?></div>
        <div class="adm-hint" style="margin:0">
            领取率 <?php echo (int)$stats['items'] > 0 ? round($stats['claimed'] * 100 / max(1, $stats['items']), 1) . '%' : '—'; ?>
        </div>
    </div></div>
    <div class="adm-card"><div class="adm-card-body">
        <div class="adm-hint" style="margin:0">未领取金币（待发）</div>
        <div style="font-size:26px;font-weight:800;color:#A86A12"><?php echo number_format(max(0, (float)$stats['coins_issued'] - (float)$stats['coins_claimed']), 2); ?></div>
        <div class="adm-hint" style="margin:0">含已过期未领的部分</div>
    </div></div>
</div>

<!-- ══════════ 发放表单 ══════════ -->
<div class="adm-card" style="margin-bottom:16px">
    <div class="adm-card-head">
        <h2>发放红包</h2>
        <span class="adm-tip">1 金币 = 1 元，发放不扣现金，只加金币</span>
    </div>
    <div class="adm-card-body">
        <form method="post" action="redpackets.php" id="rpForm">
            <?php echo AdminAuth::csrfField(); ?>
            <input type="hidden" name="action" value="send">
            <?php if ($q !== ''): ?><input type="hidden" name="q" value="<?php echo adm_h($q); ?>"><?php endif; ?>

            <div class="adm-grid adm-grid--2" style="gap:18px">
                <div>
                    <div class="adm-field">
                        <label for="rpTitle">红包标题 <small>（用户能看到，建议写清活动名）</small></label>
                        <input class="adm-input" type="text" id="rpTitle" name="title" maxlength="80"
                               value="选材补贴红包" placeholder="例如：双十一选材补贴" required>
                    </div>

                    <div class="adm-field">
                        <label for="rpCoins">每人金币 <small>（0.01 ~ 100000）</small></label>
                        <input class="adm-input" type="number" id="rpCoins" name="coins" step="0.01" min="0.01" max="100000"
                               value="10" required>
                    </div>

                    <div class="adm-field">
                        <label for="rpNote">发放说明 <small>（用户领取时显示，建议写清原因）</small></label>
                        <input class="adm-input" type="text" id="rpNote" name="note" maxlength="120"
                               value="感谢支持西美市集，金币可直接抵扣订单金额。">
                    </div>

                    <div class="adm-field">
                        <label>有效期</label>
                        <div class="adm-radios" id="rpExpire">
                            <label><input type="radio" name="expire_type" value="forever" checked> 永久有效</label>
                            <label><input type="radio" name="expire_type" value="days"> 指定天数</label>
                            <label><input type="radio" name="expire_type" value="date"> 指定日期</label>
                        </div>
                        <div class="adm-inline" style="margin-top:10px">
                            <input class="adm-input adm-input--sm" type="number" name="expire_days" min="1" max="3650" value="7" style="width:96px">
                            <span class="adm-hint" style="margin:0">天内有效（选「指定天数」时生效）</span>
                            <input class="adm-input adm-input--sm" type="date" name="expire_date" style="width:170px">
                            <span class="adm-hint" style="margin:0">当天 23:59 截止（选「指定日期」时生效）</span>
                        </div>
                    </div>
                </div>

                <div>
                    <div class="adm-field">
                        <label>发放对象 <small>当前共 <?php echo $userTotal; ?> 位注册用户</small></label>
                        <div class="adm-radios" id="rpScope">
                            <label><input type="radio" name="scope" value="all" checked> 全部用户</label>
                            <label><input type="radio" name="scope" value="users"> 指定用户</label>
                        </div>
                    </div>

                    <div class="adm-field" id="rpUserBox" hidden>
                        <div class="adm-inline" style="margin-bottom:8px">
                            <input class="adm-input adm-input--sm" type="text" id="rpUserSearch" value="<?php echo adm_h($q); ?>"
                                   placeholder="搜索邮箱 / 网名" style="flex:1">
                            <button type="button" class="adm-btn adm-btn--sm adm-btn--ghost" id="rpUserSearchBtn">搜索</button>
                            <label class="adm-switch" style="margin-left:auto">
                                <input type="checkbox" id="rpAllUsers">
                                <span class="adm-switch-track"></span>
                                <span class="adm-switch-text">全选</span>
                            </label>
                        </div>
                        <div class="adm-rp-users" id="rpUserList">
                            <?php if (empty($users)): ?>
                                <p class="adm-hint">没有匹配的用户</p>
                            <?php else: foreach ($users as $u):
                                $checked = ($preset > 0 && (int)$u['id'] === $preset);
                            ?>
                                <label class="adm-rp-user<?php echo $checked ? ' is-checked' : ''; ?>">
                                    <input type="checkbox" name="user_ids[]" value="<?php echo (int)$u['id']; ?>"<?php echo $checked ? ' checked' : ''; ?>>
                                    <span class="adm-rp-user-name">
                                        <?php echo adm_h($u['xm_nickname'] !== '' ? $u['xm_nickname'] : $u['zuser']); ?>
                                        <small><?php echo adm_h($u['zuser']); ?> · <?php echo number_format((float)$u['xm_coins'], 2); ?> 金币</small>
                                    </span>
                                    <?php if ((int)$u['gift_pending'] > 0): ?>
                                        <em class="adm-rp-tag">待领 <?php echo (int)$u['gift_pending']; ?></em>
                                    <?php endif; ?>
                                </label>
                            <?php endforeach; endif; ?>
                        </div>
                        <span class="adm-hint">列表最多显示 200 位用户；从「用户管理」点「发红包」进来会自动勾选该用户。</span>
                    </div>
                </div>
            </div>

            <div class="adm-inline" style="margin-top:8px">
                <button type="submit" class="adm-btn" data-confirm="确认发放？发放后用户可在「我的红包」领取。">🧧 立即发放</button>
                <span class="adm-hint" style="margin:0">发放只生成待领取记录，用户领取后才加金币。</span>
            </div>
        </form>
    </div>
</div>

<style>
/* 用户勾选列表（本页专用，避免污染后台通用样式） */
.adm-rp-users { max-height: 260px; overflow-y: auto; border: 1px solid var(--a-border); border-radius: 10px; padding: 6px; background: #FAFBFD; }
.adm-rp-user { display: flex; align-items: center; gap: 8px; padding: 7px 9px; border-radius: 8px; cursor: pointer; }
.adm-rp-user:hover { background: #fff; }
.adm-rp-user.is-checked { background: #FFF5F0; }
.adm-rp-user input { margin: 0; }
.adm-rp-user-name { font-size: 13px; color: var(--a-text); line-height: 1.35; flex: 1; min-width: 0; }
.adm-rp-user-name small { display: block; color: var(--a-text-muted); font-size: 11.5px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.adm-rp-tag { font-style: normal; font-size: 11px; background: #FEF4E6; color: #A86A12; border-radius: 999px; padding: 1px 8px; }
</style>

<!-- ══════════ 发放记录 ══════════ -->
<div class="adm-card">
    <div class="adm-card-head">
        <h2>发放记录</h2>
        <span class="adm-tip">最近 <?php echo count($batches); ?> 个批次</span>
    </div>
    <div class="adm-card-body adm-card-body--flush">
        <?php if (empty($batches)): ?>
            <div class="adm-empty"><i>🧧</i>还没有发放过红包</div>
        <?php else: ?>
            <div class="adm-table-wrap">
                <table class="adm-table">
                    <tr>
                        <th style="width:160px">批次号</th>
                        <th>红包 / 说明</th>
                        <th style="width:100px">每人金币</th>
                        <th style="width:150px">发放对象</th>
                        <th style="width:150px">领取情况</th>
                        <th style="width:170px">有效期</th>
                        <th style="width:140px">操作</th>
                    </tr>
                    <?php foreach ($batches as $b):
                        $itemCnt    = (int)$b['item_count'];
                        $claimedCnt = (int)$b['claimed_count_live'];
                        $rate       = $itemCnt > 0 ? round($claimedCnt * 100 / $itemCnt, 1) : 0;
                        $expired    = !empty($b['expire_at']) && strtotime($b['expire_at']) < time();
                    ?>
                        <tr>
                            <td>
                                <span style="font-family:Consolas,monospace;font-size:12px"><?php echo adm_h($b['batch_no']); ?></span>
                                <div class="adm-hint" style="margin:0"><?php echo adm_h($b['created_at']); ?></div>
                            </td>
                            <td class="adm-td-wrap">
                                <strong><?php echo adm_h($b['title']); ?></strong>
                                <?php if ($b['note'] !== ''): ?>
                                    <div class="adm-hint" style="margin:0"><?php echo adm_h($b['note']); ?></div>
                                <?php endif; ?>
                            </td>
                            <td><strong style="color:#FF5000"><?php echo number_format((float)$b['coins'], 2); ?></strong></td>
                            <td>
                                <?php echo $b['target_type'] === 'all' ? '全部用户' : '指定用户'; ?>
                                <div class="adm-hint" style="margin:0">共 <?php echo $itemCnt; ?> 份</div>
                            </td>
                            <td>
                                <?php echo adm_badge('已领 ' . $claimedCnt, $claimedCnt > 0 ? 'ok' : 'gray'); ?>
                                <?php echo adm_badge('待领 ' . (int)$b['pending_count'], (int)$b['pending_count'] > 0 ? 'warn' : 'gray'); ?>
                                <div class="adm-hint" style="margin:0">领取率 <?php echo $rate; ?>%<?php if ((int)$b['expired_count'] > 0): ?> · 过期 <?php echo (int)$b['expired_count']; ?><?php endif; ?></div>
                            </td>
                            <td class="adm-hint">
                                <?php if (empty($b['expire_at'])): ?>
                                    永久有效
                                <?php else: ?>
                                    <?php echo adm_h($b['expire_at']); ?>
                                    <div style="display:block"><?php echo $expired ? '已过期' : '截止前可领'; ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <a class="adm-btn adm-btn--sm adm-btn--ghost" href="redpackets.php?id=<?php echo (int)$b['id']; ?>">领取明细</a>
                                <?php if ((int)$b['pending_count'] > 0): ?>
                                    <form method="post" action="redpackets.php" style="display:inline">
                                        <?php echo AdminAuth::csrfField(); ?>
                                        <input type="hidden" name="action" value="void">
                                        <input type="hidden" name="id" value="<?php echo (int)$b['id']; ?>">
                                        <button type="submit" class="adm-btn adm-btn--sm adm-btn--ghost"
                                                data-confirm="作废该批次所有未领取的红包？已领取的不受影响，作废后无法恢复。">作废</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- ══════════ 领取明细 ══════════ -->
<?php if ($detail): ?>
    <div class="adm-card" style="margin-top:16px">
        <div class="adm-card-head">
            <h2>领取明细 · <?php echo adm_h($detail['title']); ?></h2>
            <span class="adm-tip"><?php echo adm_h($detail['batch_no']); ?> · 共 <?php echo count($items); ?> 人</span>
            <div class="adm-card-tools">
                <a class="adm-btn adm-btn--sm adm-btn--ghost" href="redpackets.php">收起</a>
            </div>
        </div>
        <div class="adm-card-body adm-card-body--flush">
            <?php if (empty($items)): ?>
                <div class="adm-empty"><i>🧾</i>没有明细</div>
            <?php else: ?>
                <div class="adm-table-wrap">
                    <table class="adm-table">
                        <tr>
                            <th style="width:60px">#</th>
                            <th>用户</th>
                            <th style="width:110px">金币</th>
                            <th style="width:110px">状态</th>
                            <th style="width:170px">领取时间</th>
                        </tr>
                        <?php foreach ($items as $i => $it): ?>
                            <tr>
                                <td><?php echo $i + 1; ?></td>
                                <td>
                                    <strong><?php echo adm_h($it['xm_nickname'] !== '' && $it['xm_nickname'] !== null ? $it['xm_nickname'] : ($it['zuser'] ?? ('用户 #' . $it['user_id']))); ?></strong>
                                    <div class="adm-hint" style="margin:0"><?php echo adm_h($it['zuser'] ?? ''); ?></div>
                                </td>
                                <td><?php echo number_format((float)$it['coins'], 2); ?></td>
                                <td>
                                    <?php if ($it['status'] === 'claimed'): ?>
                                        <?php echo adm_badge('已领取', 'ok'); ?>
                                    <?php elseif ($it['status'] === 'expired'): ?>
                                        <?php echo adm_badge('已过期', 'gray'); ?>
                                    <?php else: ?>
                                        <?php echo adm_badge('待领取', 'warn'); ?>
                                    <?php endif; ?>
                                </td>
                                <td class="adm-hint"><?php echo adm_h($it['claimed_at'] ?? '—'); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<script>
/* 发放对象 / 有效期联动 + 用户搜索（纯前端，不需要额外文件） */
(function () {
    var scopeRadios = document.querySelectorAll('#rpScope input[name="scope"]');
    var userBox = document.getElementById('rpUserBox');
    var allUsers = document.getElementById('rpAllUsers');
    var list = document.getElementById('rpUserList');

    function syncUserBox() {
        var val = document.querySelector('#rpScope input[name="scope"]:checked').value;
        userBox.hidden = (val !== 'users');
    }
    Array.prototype.forEach.call(scopeRadios, function (r) { r.addEventListener('change', syncUserBox); });
    syncUserBox();

    if (allUsers) {
        allUsers.addEventListener('change', function () {
            var boxes = list.querySelectorAll('input[name="user_ids[]"]');
            Array.prototype.forEach.call(boxes, function (b) {
                b.checked = allUsers.checked;
                b.closest('.adm-rp-user').classList.toggle('is-checked', allUsers.checked);
            });
        });
    }
    if (list) {
        list.addEventListener('change', function (e) {
            var box = e.target.closest('input[name="user_ids[]"]');
            if (!box) { return; }
            box.closest('.adm-rp-user').classList.toggle('is-checked', box.checked);
        });
    }

    /* 搜索：带 q 重新打开本页（已勾选的会丢，属于已知限制，发放前一次搜完再勾） */
    var searchBtn = document.getElementById('rpUserSearchBtn');
    var searchInput = document.getElementById('rpUserSearch');
    if (searchBtn) {
        searchBtn.addEventListener('click', function () {
            var v = (searchInput.value || '').trim();
            location.href = 'redpackets.php' + (v ? '?q=' + encodeURIComponent(v) : '') + '#rpForm';
        });
    }
    if (searchInput) {
        searchInput.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') { e.preventDefault(); searchBtn.click(); }
        });
    }

    /* 有效期：选「指定天数」时把焦点给天数输入框 */
    document.querySelectorAll('#rpExpire input[name="expire_type"]').forEach(function (r) {
        r.addEventListener('change', function () {
            if (r.checked && r.value === 'days') {
                document.querySelector('input[name="expire_days"]').focus();
            }
            if (r.checked && r.value === 'date') {
                document.querySelector('input[name="expire_date"]').focus();
            }
        });
    });
})();
</script>

<?php adm_page_end(); ?>
