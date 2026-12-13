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
 *  admin/users.php —— 用户管理
 * ----------------------------------------------------------------------------
 *  功能：
 *    · 按邮箱 / 网名搜索用户，分页浏览
 *    · 查看每个用户的金币、注册日期、订单数、收藏数
 *    · 金币调整：正数=增加（奖励/补偿），负数=扣减（不多扣，余额不足会拒绝）
 *    · 改动都会写一条 xm_recharge 流水（status=adjust），并在用户后台「充值记录」里可见
 *  ★ 用户密码不可在后台查看（数据库只存哈希），如用户忘记密码请让他在前台「找回密码」。
 * ============================================================================
 */
require_once __DIR__ . '/inc/init.php';
adm_guard();

/* ---------------------------------------------------------------------------
 * 一、写操作：金币调整 / 封禁 / 解封
 * ------------------------------------------------------------------------- */
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    AdminAuth::csrfVerify();

    $action = adm_input('action', 'coins');
    $uid    = adm_int('user_id', 0);
    $back   = 'users.php?' . http_build_query($_GET);

    if ($action === 'ban') {
        /* ---- 封禁：原因 + 期限（days / permanent / custom） ---- */
        $reason   = adm_input('reason');
        $duration = adm_input('duration', 'permanent');

        if ($uid <= 0) {
            adm_redirect($back, '请指定要封禁的用户。', 'err');
        }
        $until = null;
        if ($duration === 'days1')     { $until = date('Y-m-d H:i:s', time() + 1   * 86400); }
        elseif ($duration === 'days7') { $until = date('Y-m-d H:i:s', time() + 7   * 86400); }
        elseif ($duration === 'days30'){ $until = date('Y-m-d H:i:s', time() + 30  * 86400); }
        elseif ($duration === 'custom') {
            $custom = trim(adm_input('ban_until'));
            $ts = strtotime($custom);
            if ($ts === false || $ts <= time()) {
                adm_redirect($back, '自定义解封时间无效（需晚于现在），格式如 2026-12-31 23:59。', 'err');
            }
            $until = date('Y-m-d H:i:s', $ts);
        }

        if (UserRepository::ban($uid, $reason, $until)) {
            AdminAuth::log('users', 'ban',
                '封禁用户 #' . $uid . ($reason !== '' ? '（' . $reason . '）' : '')
                . ($until !== null ? ' 至 ' . $until : '（永久）'));
            adm_redirect($back, '已封禁该用户' . ($until !== null ? '，' . $until . ' 自动解封' : '（永久）') . '。');
        }
        adm_redirect($back, '封禁操作失败。', 'err');
    }

    if ($action === 'unban') {
        if ($uid <= 0) {
            adm_redirect($back, '请指定要解封的用户。', 'err');
        }
        if (UserRepository::liftBan($uid)) {
            AdminAuth::log('users', 'unban', '解封用户 #' . $uid);
            adm_redirect($back, '已解封，该用户可以正常登录使用。');
        }
        adm_redirect($back, '解封操作失败。', 'err');
    }

    /* ---- 金币调整 ---- */
    $delta  = round((float)adm_input('delta', '0'), 2);
    $reason = adm_input('reason');

    if ($uid <= 0 || $delta == 0.0) {
        adm_redirect('users.php?' . http_build_query($_GET), '请填写要增减的金币数量（不能为 0）。', 'err');
    }
    if (abs($delta) > 100000) {
        adm_redirect('users.php?' . http_build_query($_GET), '单次调整不能超过 100000 金币。', 'err');
    }

    /* 取用户当前信息（同时确认用户存在） */
    $stmt = mysqli_prepare($connect, "select `id`,`zuser`,`xm_coins` from `news_user_vip_2` where `id`=? limit 1");
    $stmt->bind_param('i', $uid);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $target = mysqli_fetch_assoc($res);
    mysqli_stmt_close($stmt);

    if (!$target) {
        adm_redirect('users.php', '用户不存在。', 'err');
    }

    /* 正数增加 / 负数扣减（扣减走 trySpendCoins，余额不足会失败，不会出现负数） */
    $ok = $delta > 0
        ? UserRepository::addCoins($uid, $delta)
        : UserRepository::trySpendCoins($uid, abs($delta));

    if ($ok) {
        /* 写一条调整流水，方便用户和你在「充值记录」里对账 */
        $tradeNo = 'ADM' . date('ymdHis') . strtoupper(substr(md5(uniqid('', true)), 0, 6));
        $amountZero = 0.0;
        $status = 'adjust';
        $stmt = mysqli_prepare($connect,
            "insert into `xm_recharge` (`user_id`,`amount`,`coins`,`status`,`trade_no`) values (?,?,?,?,?)");
        if ($stmt) {
            $stmt->bind_param('iddss', $uid, $amountZero, $delta, $status, $tradeNo);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
        }
        AdminAuth::log('users', 'coins',
            '调整用户 ' . $target['zuser'] . ' 金币 ' . ($delta > 0 ? '+' : '') . $delta
            . ($reason !== '' ? '（' . $reason . '）' : ''));
        adm_redirect('users.php?' . http_build_query($_GET), '金币已调整：' . ($delta > 0 ? '+' : '') . number_format($delta, 2));
    }

    adm_redirect('users.php?' . http_build_query($_GET), '扣减失败：该用户金币余额不足。', 'err');
}

/* ---------------------------------------------------------------------------
 * 二、列表查询
 * ------------------------------------------------------------------------- */
$kw   = adm_input('q', '', 'get');
$page = max(1, adm_int('page', 1, 'get'));
$size = 20;

$where = "where 1";
$types = ''; $params = array();
if ($kw !== '') {
    $like = '%' . str_replace(array('\\', '%', '_'), array('\\\\', '\\%', '\\_'), $kw) . '%';
    $where .= " and (`zuser` like ? escape '\\\\' or `xm_nickname` like ? escape '\\\\')";
    $types = 'ss'; $params = array($like, $like);
}

/* 总数 */
$stmt = mysqli_prepare($connect, "select count(*) as c from `news_user_vip_2` $where");
if ($types !== '') {
    $refs = array($types);
    foreach ($params as $k => $v) { $refs[] = &$params[$k]; }
    call_user_func_array(array($stmt, 'bind_param'), $refs);
}
mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);
$total = (int)(mysqli_fetch_assoc($res)['c'] ?? 0);
mysqli_stmt_close($stmt);

$pages = max(1, (int)ceil($total / $size));
$page  = min($page, $pages);
$offset = ($page - 1) * $size;

/* 列表：按 id 倒序，带订单数 / 收藏数（子查询，一次查完避免 N+1） */
$sql = "select u.`id`,u.`zuser`,u.`xm_nickname`,u.`xm_coins`,u.`regs_date`,u.`xm_last_login`,
               u.`xm_banned`,u.`xm_banned_reason`,u.`xm_banned_until`,u.`xm_banned_at`,
               (select count(*) from `xm_order` o where o.`user_id`=u.`id`) as order_cnt,
               (select count(*) from `xm_favorite` f where f.`user_id`=u.`id`) as fav_cnt
        from `news_user_vip_2` u $where
        order by u.`id` desc limit ? offset ?";
$stmt = mysqli_prepare($connect, $sql);
$bindTypes = $types . 'ii';
$bindParams = $params;
$bindParams[] = $size;
$bindParams[] = $offset;
$refs = array($bindTypes);
foreach ($bindParams as $k => $v) { $refs[] = &$bindParams[$k]; }
call_user_func_array(array($stmt, 'bind_param'), $refs);
mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);
$list = array();
while ($row = mysqli_fetch_assoc($res)) { $list[] = $row; }
mysqli_stmt_close($stmt);

$keepQuery = $kw !== '' ? array('q' => $kw) : array();

adm_page_start(
    '用户管理',
    'users.php',
    '共 ' . $total . ' 位注册用户。金币可直接增减，调整记录会同步到用户的「账户信息 → 充值记录」。',
    '<a class="adm-btn adm-btn--ghost" href="../user/register.php" target="_blank" rel="noopener">查看注册页</a>'
);

adm_note('
    <strong>金币调整说明：</strong>填 <code>50</code> = 加 50 金币；填 <code>-20</code> = 扣 20 金币（余额不足会失败，不会扣成负数）。' . '<br>
    <strong>用户密码：</strong>后台只能看账号，看不到密码（数据库存的是加密哈希）。用户忘记密码请让他到前台
    <a href="../user/forgot.php" target="_blank" rel="noopener">找回密码</a> 页通过邮箱验证码重置。
');
?>

<div class="adm-card">
    <div class="adm-card-head">
        <h2>用户列表</h2>
        <span class="adm-tip">共 <?php echo $total; ?> 人</span>
        <div class="adm-card-tools">
            <form method="get" action="users.php" class="adm-inline" style="gap:8px">
                <input class="adm-input adm-input--sm" type="text" name="q" value="<?php echo adm_h($kw); ?>"
                       placeholder="邮箱 / 网名" style="width:200px">
                <button type="submit" class="adm-btn adm-btn--sm">搜索</button>
                <a class="adm-btn adm-btn--ghost adm-btn--sm" href="users.php">重置</a>
            </form>
        </div>
    </div>

    <div class="adm-card-body adm-card-body--flush">
        <?php if (empty($list)): ?>
            <div class="adm-empty"><i>👤</i>没有符合条件的用户</div>
        <?php else: ?>
            <div class="adm-table-wrap">
                <table class="adm-table">
                    <tr>
                        <th style="width:50px">ID</th>
                        <th>用户</th>
                        <th style="width:110px">金币余额</th>
                        <th style="width:90px">订单</th>
                        <th style="width:90px">收藏</th>
                        <th style="width:120px">注册日期</th>
                        <th style="width:260px">金币调整</th>
                    </tr>
                    <?php foreach ($list as $u): ?>
                        <tr<?php echo !empty($u['xm_banned']) ? ' style="background:#FFF6F5"' : ''; ?>>
                            <td><?php echo (int)$u['id']; ?></td>
                            <td class="adm-td-wrap">
                                <strong><?php echo adm_h($u['xm_nickname'] !== '' ? $u['xm_nickname'] : $u['zuser']); ?></strong>
                                <div class="adm-hint" style="display:block"><?php echo adm_h($u['zuser']); ?></div>
                                <?php if (!empty($u['xm_banned'])): ?>
                                    <div style="margin-top:4px">
                                        <?php echo adm_badge('已封禁', 'err'); ?>
                                        <span class="adm-hint" style="display:inline">
                                            <?php echo adm_h($u['xm_banned_reason'] !== '' ? $u['xm_banned_reason'] : '（未填原因）'); ?>
                                            · <?php echo $u['xm_banned_until'] !== null && $u['xm_banned_until'] !== '' ? '至 ' . adm_h($u['xm_banned_until']) : '永久'; ?>
                                        </span>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td><strong style="color:#FF5000"><?php echo number_format((float)$u['xm_coins'], 2); ?></strong></td>
                            <td><?php echo (int)$u['order_cnt']; ?> 单</td>
                            <td><?php echo (int)$u['fav_cnt']; ?> 件</td>
                            <td class="adm-hint"><?php echo adm_h($u['regs_date']); ?></td>
                            <td>
                                <form method="post" action="users.php?<?php echo adm_h(http_build_query($keepQuery)); ?>"
                                      style="display:flex;gap:6px">
                                    <?php echo AdminAuth::csrfField(); ?>
                                    <input type="hidden" name="user_id" value="<?php echo (int)$u['id']; ?>">
                                    <input class="adm-input adm-input--sm" type="number" step="0.01" name="delta"
                                           placeholder="+50 / -20" style="width:92px" required>
                                    <input class="adm-input adm-input--sm" type="text" name="reason"
                                           placeholder="原因（备注）" style="width:110px">
                                    <button type="submit" class="adm-btn adm-btn--sm"
                                            data-confirm="确认调整该用户的金币？">调整</button>
                                </form>
                                <div style="margin-top:6px;display:flex;gap:10px">
                                    <a class="adm-link-btn" href="redpackets.php?uid=<?php echo (int)$u['id']; ?>">🧧 发红包</a>
                                    <a class="adm-link-btn" href="notices.php?uid=<?php echo (int)$u['id']; ?>">📢 发通知</a>
                                    <a class="adm-link-btn" href="messages.php?q=<?php echo urlencode($u['zuser']); ?>">💬 客服记录</a>
                                </div>
                                <div style="margin-top:8px;border-top:1px dashed #E4EAF0;padding-top:8px">
                                    <?php if (!empty($u['xm_banned'])): ?>
                                        <form method="post" action="users.php?<?php echo adm_h(http_build_query($keepQuery)); ?>" style="display:inline">
                                            <?php echo AdminAuth::csrfField(); ?>
                                            <input type="hidden" name="action" value="unban">
                                            <input type="hidden" name="user_id" value="<?php echo (int)$u['id']; ?>">
                                            <button type="submit" class="adm-btn adm-btn--sm"
                                                    data-confirm="确认解封该用户？解封后立即可正常登录。">🔓 解封</button>
                                        </form>
                                        <span class="adm-hint" style="display:inline">
                                            封禁于 <?php echo adm_h($u['xm_banned_at'] ?: '—'); ?>
                                        </span>
                                    <?php else: ?>
                                        <form method="post" action="users.php?<?php echo adm_h(http_build_query($keepQuery)); ?>"
                                              style="display:flex;gap:6px;flex-wrap:wrap">
                                            <?php echo AdminAuth::csrfField(); ?>
                                            <input type="hidden" name="action" value="ban">
                                            <input type="hidden" name="user_id" value="<?php echo (int)$u['id']; ?>">
                                            <input class="adm-input adm-input--sm" type="text" name="reason"
                                                   placeholder="封禁原因（用户可见）" style="width:130px">
                                            <select class="adm-select adm-input--sm" name="duration" style="width:96px">
                                                <option value="days1">1 天</option>
                                                <option value="days7">7 天</option>
                                                <option value="days30">30 天</option>
                                                <option value="permanent" selected>永久</option>
                                                <option value="custom">自定义…</option>
                                            </select>
                                            <input class="adm-input adm-input--sm" type="text" name="ban_until"
                                                   placeholder="2026-12-31 23:59" style="width:118px"
                                                   onfocus="this.previousElementSibling.value='custom'">
                                            <button type="submit" class="adm-btn adm-btn--sm adm-btn--ghost"
                                                    data-confirm="确认封禁该用户？封禁后立即被踢下线且无法登录。">🚫 封禁</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </table>
            </div>
            <?php echo adm_pager($page, $pages, $keepQuery); ?>
        <?php endif; ?>
    </div>
</div>

<?php adm_page_end(); ?>
