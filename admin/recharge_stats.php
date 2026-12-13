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
 *  admin/recharge_stats.php —— 充值统计（现金 / 金币 / 现金购买）
 * ----------------------------------------------------------------------------
 *  统计口径（写清楚，避免数字对不上时互相怀疑）：
 *    现金充值合计 = xm_recharge 里 status='paid' 且 pay_driver<>'demo' 的 amount 之和
 *                   （pending/claimed 不算，演示充值单独统计，不计真实收入）
 *    到账金币合计 = 同一批真实充值记录的 coins 之和（1 金币 = 1 元）
 *    现金购买合计 = xm_order 里 pay_type='cash'、status in (paid,shipped)
 *                   且 pay_driver<>'demo' 的 amount 之和（金币支付不算现金收入）
 *    现金收入合计 = 现金充值 + 现金购买（均不含演示数据）
 *    演示数据单独一块展示，可在「充值管理」页一键清空演示充值记录
 *
 *  查询方式：
 *    · 快捷区间：本月 / 上月 / 近 30 天 / 今年 / 全部（点一下即切换）
 *    · 自定义起止日期（含当天）
 *    · 按用户关键字（邮箱 / 网名）过滤，也可以点用户排行里的名字直接筛
 *    · 导出 CSV：把当前筛选条件下的充值明细导出来（Excel 可直接打开）
 * ============================================================================
 */
require_once __DIR__ . '/inc/init.php';
adm_guard();

/* ---------------------------------------------------------------------------
 * 一、筛选条件
 * ------------------------------------------------------------------------- */
$from = adm_input('from', '', 'get');
$to   = adm_input('to', '', 'get');
$kw   = adm_input('q', '', 'get');
$range = adm_input('range', '', 'get');   /* 快捷区间：this_month | last_month | 30d | this_year | all */

$today = date('Y-m-d');

/* 快捷区间换算成具体日期 */
if ($range === 'this_month') {
    $from = date('Y-m-01'); $to = $today;
} elseif ($range === 'last_month') {
    $from = date('Y-m-01', strtotime('first day of last month'));
    $to   = date('Y-m-t', strtotime('last day of last month'));
} elseif ($range === '30d') {
    $from = date('Y-m-d', strtotime('-29 days')); $to = $today;
} elseif ($range === 'this_year') {
    $from = date('Y-01-01'); $to = $today;
} elseif ($range === 'all') {
    $from = ''; $to = '';
}

/* 默认：本月 */
if ($from === '' && $to === '' && $range === '') {
    $from = date('Y-m-01');
    $to   = $today;
}

/* 日期合法性（只接受 YYYY-MM-DD，防止拼接注入） */
$isDate = function ($d) { return $d !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) === 1; };
if ($from !== '' && !$isDate($from)) { $from = date('Y-m-01'); }
if ($to !== '' && !$isDate($to))     { $to = $today; }
if ($from !== '' && $to !== '' && $from > $to) { $tmp = $from; $from = $to; $to = $tmp; }

/* 拼 WHERE（充值单 r / 订单 o 各一套） */
$whereR = "r.`status`='paid' and r.`pay_driver`<>'demo'";
$whereO = "o.`pay_type`='cash' and o.`status` in ('paid','shipped') and o.`pay_driver`<>'demo'";

if ($from !== '') {
    $whereR .= " and r.`created_at` >= '{$from} 00:00:00'";
    $whereO .= " and o.`created_at` >= '{$from} 00:00:00'";
}
if ($to !== '') {
    $whereR .= " and r.`created_at` <= '{$to} 23:59:59'";
    $whereO .= " and o.`created_at` <= '{$to} 23:59:59'";
}
if ($kw !== '') {
    $like = '%' . str_replace(array('\\', '%', '_'), array('\\\\', '\\%', '\\_'), $kw) . '%';
    $like = mysqli_real_escape_string($connect, $like);
    $whereR .= " and (u.`zuser` like '{$like}' escape '\\\\' or u.`xm_nickname` like '{$like}' escape '\\\\')";
    $whereO .= " and (u.`zuser` like '{$like}' escape '\\\\' or u.`xm_nickname` like '{$like}' escape '\\\\')";
}

/* ---------------------------------------------------------------------------
 * 二、导出 CSV（当前筛选条件下的充值明细）
 * ------------------------------------------------------------------------- */
if (adm_input('export', '', 'get') === '1') {
    $res = mysqli_query($connect,
        "select r.`trade_no`,r.`user_id`,u.`zuser`,u.`xm_nickname`,r.`amount`,r.`coins`,r.`pay_driver`,r.`status`,r.`paid_at`,r.`created_at`
         from `xm_recharge` r left join `news_user_vip_2` u on u.`id`=r.`user_id`
         where {$whereR} order by r.`id` desc");

    $name = '充值明细_' . ($from !== '' ? $from : '起始') . '_' . ($to !== '' ? $to : '至今') . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $name . '"');

    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");   /* BOM：Excel 打开不乱码 */
    fputcsv($out, array('充值单号', '用户ID', '账号', '网名', '现金金额', '金币', '渠道', '状态', '到账时间', '创建时间'));
    $labels = PayFactory::channelLabels();
    while ($res && ($row = mysqli_fetch_assoc($res))) {
        fputcsv($out, array(
            $row['trade_no'],
            $row['user_id'],
            $row['zuser'],
            $row['xm_nickname'],
            number_format((float)$row['amount'], 2, '.', ''),
            number_format((float)$row['coins'], 2, '.', ''),
            $labels[$row['pay_driver']] ?? $row['pay_driver'],
            $row['status'] === 'paid' ? '已到账' : $row['status'],
            $row['paid_at'],
            $row['created_at'],
        ));
    }
    fclose($out);
    exit;
}

/* ---------------------------------------------------------------------------
 * 三、汇总数字
 * ------------------------------------------------------------------------- */
$sum = array(
    'recharge_cnt' => 0, 'recharge_users' => 0, 'cash' => 0.0, 'coins' => 0.0, 'avg' => 0.0,
    'order_cnt' => 0, 'order_cash' => 0.0,
    'gift_coins' => 0.0, 'adjust_coins' => 0.0,
);

$res = mysqli_query($connect,
    "select count(*) as n, count(distinct r.`user_id`) as users,
            ifnull(sum(r.`amount`),0) as cash, ifnull(sum(r.`coins`),0) as coins, ifnull(avg(r.`amount`),0) as avg
     from `xm_recharge` r left join `news_user_vip_2` u on u.`id`=r.`user_id`
     where {$whereR}");
if ($res && ($row = mysqli_fetch_assoc($res))) {
    $sum['recharge_cnt']   = (int)$row['n'];
    $sum['recharge_users'] = (int)$row['users'];
    $sum['cash']           = (float)$row['cash'];
    $sum['coins']          = (float)$row['coins'];
    $sum['avg']            = (float)$row['avg'];
}

$res = mysqli_query($connect,
    "select count(*) as n, ifnull(sum(o.`amount`),0) as cash
     from `xm_order` o left join `news_user_vip_2` u on u.`id`=o.`user_id`
     where {$whereO}");
if ($res && ($row = mysqli_fetch_assoc($res))) {
    $sum['order_cnt']  = (int)$row['n'];
    $sum['order_cash'] = (float)$row['cash'];
}

/* 同期红包到账 / 管理员调整（金币侧的支出参考，不计入现金） */
$giftWhere = "`status`='gift'";
$adjWhere  = "`status`='adjust'";
if ($from !== '') { $giftWhere .= " and `created_at` >= '{$from} 00:00:00'"; $adjWhere .= " and `created_at` >= '{$from} 00:00:00'"; }
if ($to !== '')   { $giftWhere .= " and `created_at` <= '{$to} 23:59:59'";   $adjWhere .= " and `created_at` <= '{$to} 23:59:59'"; }
$res = mysqli_query($connect, "select ifnull(sum(`coins`),0) as s from `xm_recharge` where {$giftWhere}");
if ($res) { $sum['gift_coins'] = (float)mysqli_fetch_assoc($res)['s']; }
$res = mysqli_query($connect, "select ifnull(sum(`coins`),0) as s from `xm_recharge` where {$adjWhere}");
if ($res) { $sum['adjust_coins'] = (float)mysqli_fetch_assoc($res)['s']; }

/* 演示数据（不计入现金收入）：单独统计，方便上线前核对并一键清理 */
$demoRWhere = "`pay_driver`='demo' and `status`='paid'";
$demoOWhere = "`pay_type`='cash' and `pay_driver`='demo' and `status` in ('paid','shipped')";
if ($from !== '') { $demoRWhere .= " and `created_at` >= '{$from} 00:00:00'"; $demoOWhere .= " and `created_at` >= '{$from} 00:00:00'"; }
if ($to !== '')   { $demoRWhere .= " and `created_at` <= '{$to} 23:59:59'";   $demoOWhere .= " and `created_at` <= '{$to} 23:59:59'"; }
$demo = array('rec_cnt' => 0, 'rec_cash' => 0.0, 'rec_coins' => 0.0, 'order_cnt' => 0, 'order_cash' => 0.0);
$res = mysqli_query($connect,
    "select count(*) as n, ifnull(sum(`amount`),0) as cash, ifnull(sum(`coins`),0) as coins
     from `xm_recharge` where {$demoRWhere}");
if ($res && ($row = mysqli_fetch_assoc($res))) {
    $demo['rec_cnt']   = (int)$row['n'];
    $demo['rec_cash']  = (float)$row['cash'];
    $demo['rec_coins'] = (float)$row['coins'];
}
$res = mysqli_query($connect,
    "select count(*) as n, ifnull(sum(`amount`),0) as cash from `xm_order` where {$demoOWhere}");
if ($res && ($row = mysqli_fetch_assoc($res))) {
    $demo['order_cnt']  = (int)$row['n'];
    $demo['order_cash'] = (float)$row['cash'];
}

/* ---------------------------------------------------------------------------
 * 四、按月汇总（充值 + 现金购买按月份合并）
 * ------------------------------------------------------------------------- */
$months = array();

$res = mysqli_query($connect,
    "select date_format(r.`created_at`,'%Y-%m') as m, count(*) as n,
            ifnull(sum(r.`amount`),0) as cash, ifnull(sum(r.`coins`),0) as coins
     from `xm_recharge` r left join `news_user_vip_2` u on u.`id`=r.`user_id`
     where {$whereR} group by m order by m desc limit 36");
while ($res && ($row = mysqli_fetch_assoc($res))) {
    $months[$row['m']] = array(
        'm' => $row['m'],
        'recharge_cnt' => (int)$row['n'],
        'recharge_cash' => (float)$row['cash'],
        'coins' => (float)$row['coins'],
        'order_cnt' => 0,
        'order_cash' => 0.0,
    );
}

$res = mysqli_query($connect,
    "select date_format(o.`created_at`,'%Y-%m') as m, count(*) as n, ifnull(sum(o.`amount`),0) as cash
     from `xm_order` o left join `news_user_vip_2` u on u.`id`=o.`user_id`
     where {$whereO} group by m order by m desc limit 36");
while ($res && ($row = mysqli_fetch_assoc($res))) {
    $m = $row['m'];
    if (!isset($months[$m])) {
        $months[$m] = array('m' => $m, 'recharge_cnt' => 0, 'recharge_cash' => 0.0, 'coins' => 0.0, 'order_cnt' => 0, 'order_cash' => 0.0);
    }
    $months[$m]['order_cnt']  = (int)$row['n'];
    $months[$m]['order_cash'] = (float)$row['cash'];
}
krsort($months);

/* ---------------------------------------------------------------------------
 * 五、用户排行（谁充得多 / 谁买得多）
 * ------------------------------------------------------------------------- */
$userRows = array();
$res = mysqli_query($connect,
    "select r.`user_id`, u.`zuser`, u.`xm_nickname`, u.`xm_coins`,
            count(*) as n, ifnull(sum(r.`amount`),0) as cash, ifnull(sum(r.`coins`),0) as coins,
            max(r.`paid_at`) as last_paid,
            (select ifnull(sum(o.`amount`),0) from `xm_order` o
              where o.`user_id`=r.`user_id` and o.`pay_type`='cash' and o.`status` in ('paid','shipped')
              " . ($from !== '' ? "and o.`created_at` >= '{$from} 00:00:00'" : '') . "
              " . ($to !== '' ? "and o.`created_at` <= '{$to} 23:59:59'" : '') . "
            ) as order_cash
     from `xm_recharge` r left join `news_user_vip_2` u on u.`id`=r.`user_id`
     where {$whereR}
     group by r.`user_id`
     order by cash desc, n desc
     limit 50");
while ($res && ($row = mysqli_fetch_assoc($res))) {
    $userRows[] = $row;
}

/* 最近充值明细（20 条，方便快速核对） */
$recent = array();
$res = mysqli_query($connect,
    "select r.*, u.`zuser`, u.`xm_nickname`
     from `xm_recharge` r left join `news_user_vip_2` u on u.`id`=r.`user_id`
     where {$whereR} order by r.`id` desc limit 20");
while ($res && ($row = mysqli_fetch_assoc($res))) {
    $recent[] = $row;
}

$labels = PayFactory::channelLabels();

$qs = array('from' => $from, 'to' => $to, 'q' => $kw);
$exportUrl = 'recharge_stats.php?' . http_build_query($qs + array('export' => '1'));

adm_page_start(
    '充值统计',
    'recharge_stats.php',
    '按时间段统计充值金额、到账金币与现金购买，可查单个用户。当前口径：'
        . ($from !== '' ? $from : '最早') . ' ~ ' . ($to !== '' ? $to : '今天')
        . ($kw !== '' ? '，用户含「' . adm_h($kw) . '」' : ''),
    '<a class="adm-btn adm-btn--ghost" href="recharges.php">💰 去充值对账</a>'
        . ' <a class="adm-btn" href="' . adm_h($exportUrl) . '">⬇ 导出明细 CSV</a>'
);
?>

<!-- ══════════ 筛选 ══════════ -->
<div class="adm-card" style="margin-bottom:16px">
    <div class="adm-card-body">
        <form method="get" action="recharge_stats.php" class="adm-inline" style="gap:10px;flex-wrap:wrap">
            <span class="adm-hint" style="margin:0">时间</span>
            <input class="adm-input adm-input--sm" type="date" name="from" value="<?php echo adm_h($from); ?>" style="width:150px">
            <span class="adm-hint" style="margin:0">至</span>
            <input class="adm-input adm-input--sm" type="date" name="to" value="<?php echo adm_h($to); ?>" style="width:150px">
            <span class="adm-hint" style="margin:0">用户</span>
            <input class="adm-input adm-input--sm" type="text" name="q" value="<?php echo adm_h($kw); ?>"
                   placeholder="邮箱 / 网名" style="width:170px">
            <button type="submit" class="adm-btn adm-btn--sm">查询</button>
            <a class="adm-btn adm-btn--ghost adm-btn--sm" href="recharge_stats.php">重置</a>

            <span style="margin-left:auto;display:flex;gap:6px;flex-wrap:wrap">
                <?php
                $quick = array(
                    'this_month' => '本月',
                    'last_month' => '上月',
                    '30d'        => '近 30 天',
                    'this_year'  => '今年',
                    'all'        => '全部',
                );
                foreach ($quick as $k => $label):
                    $u = 'recharge_stats.php?' . http_build_query(array('range' => $k, 'q' => $kw));
                ?>
                    <a class="adm-btn adm-btn--sm <?php echo $range === $k ? '' : 'adm-btn--ghost'; ?>" href="<?php echo adm_h($u); ?>"><?php echo $label; ?></a>
                <?php endforeach; ?>
            </span>
        </form>
    </div>
</div>

<!-- ══════════ 汇总卡 ══════════ -->
<div class="adm-grid adm-grid--4" style="margin-bottom:16px">
    <div class="adm-card"><div class="adm-card-body">
        <div class="adm-hint" style="margin:0">现金充值合计</div>
        <div style="font-size:27px;font-weight:800;color:#FF5000">¥ <?php echo number_format($sum['cash'], 2); ?></div>
        <div class="adm-hint" style="margin:0"><?php echo $sum['recharge_cnt']; ?> 笔 · <?php echo $sum['recharge_users']; ?> 位用户 · 均价 ¥<?php echo number_format($sum['avg'], 2); ?></div>
    </div></div>
    <div class="adm-card"><div class="adm-card-body">
        <div class="adm-hint" style="margin:0">金币充值合计</div>
        <div style="font-size:27px;font-weight:800;color:#1E2A3A"><?php echo number_format($sum['coins'], 2); ?></div>
        <div class="adm-hint" style="margin:0">1 金币 = 1 元，不含演示充值</div>
    </div></div>
    <div class="adm-card"><div class="adm-card-body">
        <div class="adm-hint" style="margin:0">现金购买合计</div>
        <div style="font-size:27px;font-weight:800;color:#2258A8">¥ <?php echo number_format($sum['order_cash'], 2); ?></div>
        <div class="adm-hint" style="margin:0"><?php echo $sum['order_cnt']; ?> 单（只算现金支付订单）</div>
    </div></div>
    <div class="adm-card"><div class="adm-card-body">
        <div class="adm-hint" style="margin:0">现金收入合计</div>
        <div style="font-size:27px;font-weight:800;color:#14804F">¥ <?php echo number_format($sum['cash'] + $sum['order_cash'], 2); ?></div>
        <div class="adm-hint" style="margin:0">充值 + 购买</div>
    </div></div>
</div>

<div class="adm-card" style="margin-bottom:16px">
    <div class="adm-card-body" style="padding:14px 18px">
        <div class="adm-inline" style="gap:22px;flex-wrap:wrap;font-size:13px">
            <span>同期红包到账：<strong style="color:#B92A32"><?php echo number_format($sum['gift_coins'], 2); ?></strong> 金币</span>
            <span>管理员手动调整：<strong><?php echo number_format($sum['adjust_coins'], 2); ?></strong> 金币（正数=加，负数=扣）</span>
            <span class="adm-hint" style="margin:0">金币发放/调整为金币侧支出，不计入现金收入</span>
        </div>
    </div>
</div>

<!-- 演示数据：不计收入，可去清理 -->
<div class="adm-card" style="margin-bottom:16px">
    <div class="adm-card-body" style="padding:14px 18px">
        <div class="adm-inline" style="gap:22px;flex-wrap:wrap;font-size:13px">
            <span><strong>演示数据（不计入上方现金收入）</strong></span>
            <span>演示充值：<strong style="color:#8A97A6"><?php echo (int)$demo['rec_cnt']; ?></strong> 笔 · ¥<?php echo number_format($demo['rec_cash'], 2); ?> · <?php echo number_format($demo['rec_coins'], 2); ?> 金币</span>
            <span>演示订单：<strong style="color:#8A97A6"><?php echo (int)$demo['order_cnt']; ?></strong> 单 · ¥<?php echo number_format($demo['order_cash'], 2); ?></span>
            <a class="adm-btn adm-btn--ghost adm-btn--sm" href="recharges.php">去充值管理清空演示记录 →</a>
        </div>
    </div>
</div>

<div class="adm-grid adm-grid--2" style="margin-bottom:16px;align-items:start">
    <!-- 按月汇总 -->
    <div class="adm-card">
        <div class="adm-card-head">
            <h2>按月汇总</h2>
            <span class="adm-tip">最多 36 个月</span>
        </div>
        <div class="adm-card-body adm-card-body--flush">
            <?php if (empty($months)): ?>
                <div class="adm-empty"><i>📈</i>这段时间没有数据</div>
            <?php else: ?>
                <div class="adm-table-wrap">
                    <table class="adm-table">
                        <tr>
                            <th style="width:88px">月份</th>
                            <th>充值</th>
                            <th>金币</th>
                            <th>现金购买</th>
                            <th>合计（元）</th>
                        </tr>
                        <?php foreach ($months as $m): ?>
                            <tr>
                                <td><strong><?php echo adm_h($m['m']); ?></strong></td>
                                <td>
                                    ¥ <?php echo number_format($m['recharge_cash'], 2); ?>
                                    <div class="adm-hint" style="margin:0"><?php echo (int)$m['recharge_cnt']; ?> 笔</div>
                                </td>
                                <td><?php echo number_format($m['coins'], 2); ?></td>
                                <td>
                                    ¥ <?php echo number_format($m['order_cash'], 2); ?>
                                    <div class="adm-hint" style="margin:0"><?php echo (int)$m['order_cnt']; ?> 单</div>
                                </td>
                                <td><strong style="color:#FF5000">¥ <?php echo number_format($m['recharge_cash'] + $m['order_cash'], 2); ?></strong></td>
                            </tr>
                        <?php endforeach; ?>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- 用户排行 -->
    <div class="adm-card">
        <div class="adm-card-head">
            <h2>用户充值排行</h2>
            <span class="adm-tip">按充值金额排序 · 前 50 位</span>
        </div>
        <div class="adm-card-body adm-card-body--flush">
            <?php if (empty($userRows)): ?>
                <div class="adm-empty"><i>👤</i>这段时间没有用户充值</div>
            <?php else: ?>
                <div class="adm-table-wrap">
                    <table class="adm-table">
                        <tr>
                            <th>用户</th>
                            <th style="width:96px">充值金额</th>
                            <th style="width:80px">笔数</th>
                            <th style="width:110px">现金购买</th>
                            <th style="width:120px">最近到账</th>
                            <th style="width:70px">明细</th>
                        </tr>
                        <?php foreach ($userRows as $u): ?>
                            <tr>
                                <td>
                                    <strong><?php echo adm_h($u['xm_nickname'] !== '' && $u['xm_nickname'] !== null ? $u['xm_nickname'] : ($u['zuser'] ?? ('用户 #' . $u['user_id']))); ?></strong>
                                    <div class="adm-hint" style="margin:0"><?php echo adm_h($u['zuser'] ?? ''); ?></div>
                                </td>
                                <td><strong style="color:#FF5000">¥ <?php echo number_format((float)$u['cash'], 2); ?></strong></td>
                                <td><?php echo (int)$u['n']; ?></td>
                                <td>¥ <?php echo number_format((float)$u['order_cash'], 2); ?></td>
                                <td class="adm-hint"><?php echo adm_h($u['last_paid'] ?? '—'); ?></td>
                                <td>
                                    <a class="adm-btn adm-btn--sm adm-btn--ghost"
                                       href="recharge_stats.php?<?php echo adm_h(http_build_query(array('from' => $from, 'to' => $to, 'q' => $u['zuser'] ?? ''))); ?>">查看</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- 最近充值明细 -->
<div class="adm-card">
    <div class="adm-card-head">
        <h2>最近充值明细</h2>
        <span class="adm-tip">只显示已到账的 20 条，完整数据请点右上「导出明细 CSV」</span>
        <div class="adm-card-tools">
            <a class="adm-btn adm-btn--sm adm-btn--ghost" href="recharges.php?<?php echo adm_h(http_build_query(array('from' => $from, 'to' => $to, 'q' => $kw))); ?>">查看全部 →</a>
        </div>
    </div>
    <div class="adm-card-body adm-card-body--flush">
        <?php if (empty($recent)): ?>
            <div class="adm-empty"><i>💰</i>没有充值记录</div>
        <?php else: ?>
            <div class="adm-table-wrap">
                <table class="adm-table">
                    <tr>
                        <th style="width:170px">充值单号</th>
                        <th>用户</th>
                        <th style="width:100px">金额</th>
                        <th style="width:100px">金币</th>
                        <th style="width:130px">渠道</th>
                        <th style="width:150px">到账时间</th>
                    </tr>
                    <?php foreach ($recent as $r): ?>
                        <tr>
                            <td><span style="font-family:Consolas,monospace;font-size:12px"><?php echo adm_h($r['trade_no']); ?></span></td>
                            <td>
                                <?php echo adm_h($r['xm_nickname'] !== '' && $r['xm_nickname'] !== null ? $r['xm_nickname'] : ($r['zuser'] ?? ('用户 #' . $r['user_id']))); ?>
                                <div class="adm-hint" style="margin:0"><?php echo adm_h($r['zuser'] ?? ''); ?></div>
                            </td>
                            <td><strong style="color:#FF5000">¥ <?php echo number_format((float)$r['amount'], 2); ?></strong></td>
                            <td><?php echo number_format((float)$r['coins'], 2); ?></td>
                            <td class="adm-hint"><?php echo adm_h($labels[$r['pay_driver']] ?? ($r['pay_driver'] !== '' ? $r['pay_driver'] : '早期记录')); ?></td>
                            <td class="adm-hint"><?php echo adm_h($r['paid_at'] ?? $r['created_at']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php adm_page_end(); ?>
