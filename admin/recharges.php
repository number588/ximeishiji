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
 *  admin/recharges.php —— 充值管理
 * ----------------------------------------------------------------------------
 *  能做的事：
 *    · 按状态筛选查看全部金币充值单（在线充值 + 演示充值）
 *    · 「标记到账」：把待付款/待核实的充值单确认到账，系统自动给用户加币
 *      （主要给「微信个人收款码」人工对账用：用户申明付款 →
 *        你在微信账单里核对金额+付款参考号 → 这里确认）
 *  状态流转：pending(待付款) → claimed(用户申明已付) → paid(已到账)
 *  ★ 到账动作（加金币）以 UPDATE 影响行数为准，重复点/重复回调只会加一次币。
 * ============================================================================
 */
require_once __DIR__ . '/inc/init.php';
require_once __DIR__ . '/../pay/RechargeRepository.php';
adm_guard();

/* ---------------------------------------------------------------------------
 * 一、写操作：标记到账
 * ------------------------------------------------------------------------- */
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    AdminAuth::csrfVerify();

    $action = adm_input('action', '');
    $id     = adm_int('id', 0);

    /* ★ 一键清空演示充值记录（只删记录，不回收已到账金币）：
       演示金币可能已被用户消费，强行扣回会出现负余额，因此只清理账目并保留金币现状。 */
    if ($action === 'clear_demo') {
        global $connect;
        $res = mysqli_query($connect, "select count(*) as c, ifnull(sum(`amount`),0) as cash, ifnull(sum(`coins`),0) as coins
                                       from `xm_recharge` where `pay_driver`='demo'");
        $row = $res ? mysqli_fetch_assoc($res) : array('c' => 0, 'cash' => 0, 'coins' => 0);
        mysqli_query($connect, "delete from `xm_recharge` where `pay_driver`='demo'");
        AdminAuth::log('recharges', 'clear_demo',
            '清空演示充值记录 ' . (int)$row['c'] . ' 条（原演示金额 ¥' . number_format((float)$row['cash'], 2)
            . '，金币 ' . number_format((float)$row['coins'], 2) . '；已到账金币不做回收）');
        adm_redirect('recharges.php', '已清空 ' . (int)$row['c'] . ' 条演示充值记录。已到账金币不回收，请知悉。');
    }

    if ($action === 'paid' && $id > 0) {
        global $connect;
        $stmt = mysqli_prepare($connect, "select * from `xm_recharge` where `id`=? limit 1");
        $stmt->bind_param('i', $id);
        mysqli_stmt_execute($stmt);
        $rec = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);

        if (!$rec) {
            adm_redirect('recharges.php', '充值单不存在。', 'err');
        }
        if (RechargeRepository::markPaid((string)$rec['trade_no'])) {
            AdminAuth::log('recharges', 'mark_paid',
                '充值单 ' . $rec['trade_no'] . ' 确认到账，+' . $rec['coins'] . ' 金币（用户 #' . $rec['user_id'] . '）');
            adm_redirect('recharges.php?' . http_build_query($_GET), '已确认到账，金币已加到用户账户。');
        }
        adm_redirect('recharges.php?' . http_build_query($_GET), '该充值单已经是「已到账」状态。', 'err');
    }

    adm_redirect('recharges.php', '未知操作。', 'err');
}

/* ---------------------------------------------------------------------------
 * 二、筛选与列表
 * ------------------------------------------------------------------------- */
$status = adm_input('status', '', 'get');
$from   = adm_input('from', '', 'get');
$to     = adm_input('to', '', 'get');
$kw     = adm_input('q', '', 'get');

/* 日期只接受 YYYY-MM-DD，避免拼进 SQL 出问题 */
if ($from !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) { $from = ''; }
if ($to !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $to))     { $to = ''; }

$statusTabs = array(
    ''        => '全部记录',
    'pending' => '待付款',
    'claimed' => '待核实',
    'paid'    => '已到账',
    'gift'    => '红包到账',
    'adjust'  => '手动调整',
);

$list    = RechargeRepository::listAll($status, 200, $from, $to, $kw);
$total   = count($list);
$counts  = RechargeRepository::countByStatus();
$labels  = PayFactory::channelLabels();
$keepQ   = array('status' => $status, 'from' => $from, 'to' => $to, 'q' => $kw);
$demoRow = mysqli_fetch_assoc(mysqli_query($connect,
    "select count(*) as c, ifnull(sum(`amount`),0) as cash, ifnull(sum(`coins`),0) as coins
     from `xm_recharge` where `pay_driver`='demo'"));
$demoCount = (int)($demoRow['c'] ?? 0);

adm_page_start(
    '充值管理',
    'recharges.php',
    '金币充值单（1 金币 = 1 元）。微信个人收款码的到账靠人工核实：核对微信账单金额 + 付款参考号后点「标记到账」。',
    '<a class="adm-btn adm-btn--ghost" href="recharge_stats.php?' . adm_h(http_build_query(array('from' => $from, 'to' => $to, 'q' => $kw))) . '">📈 充值统计</a>'
);

adm_note('
    <strong>人工核实流程（个人收款码渠道）：</strong>用户在收银台扫码付款并点「我已完成付款」→
    状态变「待核实」→ 打开微信（我 → 服务 → 钱包 → 账单）按<strong>金额 + 付款参考号</strong>核对 →
    能对上就点「标记到账」，金币立即到用户账户；对不上先别点，联系用户核实。<br>
    <strong>官方渠道（微信支付/支付宝/易支付）：</strong>回调验签后自动到账，无需人工操作。<br>
    <strong>演示记录：</strong>演示充值不计入现金收入统计。开启真实渠道后，可点右上「一键清空演示记录」清掉全部测试账目；
    已经加到用户账户的金币不回收（可能已被消费，强扣会造成负余额）。
');
?>

<div class="adm-card">
    <div class="adm-card-head">
        <h2>充值列表</h2>
        <span class="adm-tip">
            当前筛选 <?php echo $total; ?> 条 · 待核实 <strong style="color:#FF5000"><?php echo (int)$counts['claimed']; ?></strong> 笔
        </span>
        <div class="adm-card-tools">
            <?php if ($demoCount > 0): ?>
            <form method="post" action="recharges.php" style="display:inline">
                <?php echo AdminAuth::csrfField(); ?>
                <input type="hidden" name="action" value="clear_demo">
                <button type="submit" class="adm-btn adm-btn--ghost adm-btn--sm"
                        data-confirm="确定清空全部 <?php echo $demoCount; ?> 条演示充值记录？此操作不可恢复；已到账金币不会回收。">🧹 一键清空演示记录（<?php echo $demoCount; ?>）</button>
            </form>
            <?php endif; ?>
            <form method="get" action="recharges.php" class="adm-inline" style="gap:6px">
                <select class="adm-select adm-input--sm" name="status" style="width:110px">
                    <?php foreach ($statusTabs as $k => $label): ?>
                        <option value="<?php echo $k; ?>" <?php echo $status === $k ? 'selected' : ''; ?>><?php echo $label; ?></option>
                    <?php endforeach; ?>
                </select>
                <input class="adm-input adm-input--sm" type="date" name="from" value="<?php echo adm_h($from); ?>" style="width:142px" title="起始日期">
                <input class="adm-input adm-input--sm" type="date" name="to" value="<?php echo adm_h($to); ?>" style="width:142px" title="截止日期">
                <input class="adm-input adm-input--sm" type="text" name="q" value="<?php echo adm_h($kw); ?>"
                       placeholder="用户邮箱/网名" style="width:150px">
                <button type="submit" class="adm-btn adm-btn--sm">筛选</button>
                <a class="adm-btn adm-btn--ghost adm-btn--sm" href="recharges.php">重置</a>
            </form>
        </div>
    </div>

    <div class="adm-card-body adm-card-body--flush">
        <?php if (empty($list)): ?>
            <div class="adm-empty"><i>💰</i>没有符合条件的充值记录</div>
        <?php else: ?>
            <div class="adm-table-wrap">
                <table class="adm-table">
                    <tr>
                        <th>充值单号</th>
                        <th>用户</th>
                        <th style="width:110px">金额</th>
                        <th style="width:110px">到账金币</th>
                        <th style="width:150px">渠道</th>
                        <th style="width:100px">状态</th>
                        <th style="width:150px">时间</th>
                        <th style="width:140px">操作</th>
                    </tr>
                    <?php foreach ($list as $r): ?>
                        <tr>
                            <td><span style="font-family:Consolas,monospace;font-size:12px"><?php echo adm_h($r['trade_no']); ?></span></td>
                            <td class="adm-td-wrap">
                                <a href="users.php?q=<?php echo urlencode($r['zuser'] ?? ''); ?>"><?php echo adm_h($r['zuser'] ?? ('用户 #' . $r['user_id'])); ?></a>
                                <?php if (!empty($r['xm_nickname'])): ?>
                                    <span class="adm-hint" style="display:inline">（<?php echo adm_h($r['xm_nickname']); ?>）</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ((float)$r['amount'] > 0): ?>
                                    <strong style="color:#FF5000"><?php echo number_format((float)$r['amount'], 2); ?></strong> 元
                                <?php else: ?>
                                    <span class="adm-hint" style="margin:0">—</span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo number_format((float)$r['coins'], 2); ?> 金币</td>
                            <td><?php
                                $d = (string)$r['pay_driver'];
                                if ($r['status'] === 'gift') {
                                    echo '🧧 红包发放';
                                } elseif ($r['status'] === 'adjust') {
                                    echo '🎁 管理员调整';
                                } elseif ($d !== '' && isset($labels[$d])) {
                                    echo adm_h($labels[$d]);
                                } else {
                                    echo '（早期记录）';
                                }
                                if (!empty($r['claimed_at']) && $r['status'] !== 'paid') {
                                    echo '<div class="adm-hint" style="display:block">用户申明已付 ' . adm_h($r['claimed_at']) . '</div>';
                                }
                            ?></td>
                            <td>
                                <?php if ($r['status'] === 'pending'): ?>
                                    <?php echo adm_badge('待付款', 'warn'); ?>
                                <?php elseif ($r['status'] === 'claimed'): ?>
                                    <?php echo adm_badge('待核实', 'warn'); ?>
                                <?php elseif ($r['status'] === 'gift'): ?>
                                    <?php echo adm_badge('红包到账', 'brand'); ?>
                                <?php elseif ($r['status'] === 'adjust'): ?>
                                    <?php echo adm_badge('手动调整', 'info'); ?>
                                <?php else: ?>
                                    <?php echo adm_badge('已到账', 'ok'); ?>
                                <?php endif; ?>
                            </td>
                            <td class="adm-hint" style="white-space:normal">
                                <?php echo adm_h($r['created_at']); ?>
                                <?php if (!empty($r['paid_at'])): ?>
                                    <div style="display:block">到账：<?php echo adm_h($r['paid_at']); ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if (in_array($r['status'], array('pending', 'claimed'), true)): ?>
                                    <form method="post" action="recharges.php?<?php echo adm_h(http_build_query($keepQ)); ?>" style="display:inline">
                                        <?php echo AdminAuth::csrfField(); ?>
                                        <input type="hidden" name="action" value="paid">
                                        <input type="hidden" name="id" value="<?php echo (int)$r['id']; ?>">
                                        <button type="submit" class="adm-btn adm-btn--sm adm-btn--ghost"
                                                data-confirm="确认已收到该笔充值款项？确认后金币立即加到用户账户，不可撤销。">标记到账</button>
                                    </form>
                                <?php elseif ($r['status'] === 'gift' || $r['status'] === 'adjust'): ?>
                                    <span class="adm-hint">系统记录</span>
                                <?php else: ?>
                                    <span class="adm-hint">已完成</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php adm_page_end(); ?>
