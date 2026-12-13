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
 *  admin/orders.php —— 订单管理
 * ----------------------------------------------------------------------------
 *  能做的事：
 *    · 按状态 / 支付方式 / 订单号（或商品名）筛选，分页浏览
 *    · 标记已付款：把「待付款」改成「已付款」（线下收款、演示环境补单用）
 *    · 发货：给「已付款」订单填快递单号，状态改为「已发货」
 *    · 「购买详情」弹窗：商品 / 日期时间 / 费用 / 购买与支付方式 / 默认地址 / 货单号
 *    · 直达商品前台页面，方便核对
 *  状态流转：pending(待付款) → paid(已付款) → shipped(已发货)
 *  ★ 虚拟商品支付成功后自动 shipped，货单号显示「虚拟商品」，无需人工发货
 *  ★ 状态只能往前走，不能倒退（SQL 里带 status 条件，防误操作）
 * ============================================================================
 */
require_once __DIR__ . '/inc/init.php';
adm_guard();

/* ---------------------------------------------------------------------------
 * 一、写操作：标记付款 / 发货
 * ------------------------------------------------------------------------- */
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    AdminAuth::csrfVerify();

    $action = adm_input('action', '');
    $id     = adm_int('id', 0);
    $order  = $id > 0 ? OrderRepository::adminFind($id) : null;

    if (!$order) {
        adm_redirect('orders.php', '订单不存在。', 'err');
    }

    if ($action === 'paid') {
        if (OrderRepository::adminMarkPaid($id)) {
            AdminAuth::log('orders', 'mark_paid', '订单 ' . $order['order_no'] . ' 标记为已付款');
            adm_redirect('orders.php?' . http_build_query($_GET), '订单已标记为「已付款」。');
        }
        adm_redirect('orders.php?' . http_build_query($_GET), '只有「待付款」订单可以标记付款。', 'err');
    }

    if ($action === 'ship') {
        $express = adm_input('express_no');
        if (OrderRepository::adminShip($id, $express)) {
            AdminAuth::log('orders', 'ship', '订单 ' . $order['order_no'] . ' 已发货，单号 ' . ($express !== '' ? $express : '（未填）'));
            adm_redirect('orders.php?' . http_build_query($_GET), '已发货，快递单号已保存。');
        }
        adm_redirect('orders.php?' . http_build_query($_GET), '只有「已付款」订单可以发货（待付款订单请先标记付款）。', 'err');
    }

    adm_redirect('orders.php', '未知操作。', 'err');
}

/* ---------------------------------------------------------------------------
 * 二、筛选与列表
 * ------------------------------------------------------------------------- */
$status  = adm_input('status', '', 'get');
$payType = adm_input('pay_type', '', 'get');
$kw      = adm_input('kw', '', 'get');
$page    = max(1, adm_int('page', 1, 'get'));
$size    = 20;

$filters = array('status' => $status, 'pay_type' => $payType, 'kw' => $kw);
$total   = OrderRepository::adminCount($filters);
$pages   = max(1, (int)ceil($total / $size));
$page    = min($page, $pages);
$list    = OrderRepository::adminList($filters, $page, $size);

/* 订单里只有 user_id，这里批量取用户邮箱，避免逐条查询 */
$userMap = array();
$uids = array();
foreach ($list as $o) { $uids[] = (int)$o['user_id']; }
$uids = array_values(array_unique($uids));
if (!empty($uids)) {
    $in = implode(',', array_map('intval', $uids));
    $res = mysqli_query($connect,
        "select `id`,`zuser`,`xm_nickname` from `news_user_vip_2` where `id` in ($in)");
    if ($res) {
        while ($row = mysqli_fetch_assoc($res)) {
            $userMap[(int)$row['id']] = $row;
        }
    }
}

$keepQuery = array_filter(array(
    'status' => $status, 'pay_type' => $payType, 'kw' => $kw,
), function ($v) { return $v !== ''; });

/* 顶部状态快捷入口 */
$statusTabs = array(
    ''        => '全部订单',
    'pending' => '待付款',
    'paid'    => '已付款',
    'shipped' => '已发货',
);

adm_page_start(
    '订单管理',
    'orders.php',
    '共 ' . $total . ' 单。状态流转：待付款 →（标记付款）→ 已付款 →（填单号发货）→ 已发货。',
    '<a class="adm-btn adm-btn--ghost" href="goods.php">🧱 去商品管理</a>'
);

adm_note('
    <strong>发货流程：</strong>顾客下单 → 你在本页找到「待付款」订单（金币支付会自动变「已付款」）→
    现金订单确认收款后点「标记付款」→ 状态变「已付款」后出现输入框，填快递单号点「发货」即可。<br>
    <strong>用户端：</strong>顾客在「用户后台 → 已购买 / 已发货」能看到这里填写的状态与快递单号。
');
?>

<div class="adm-card">
    <div class="adm-card-head">
        <h2>订单列表</h2>
        <span class="adm-tip">共 <?php echo $total; ?> 单</span>
        <div class="adm-card-tools">
            <form method="get" action="orders.php" class="adm-inline" style="gap:8px">
                <select class="adm-select adm-input--sm" name="status" style="width:110px">
                    <?php foreach ($statusTabs as $k => $label): ?>
                        <option value="<?php echo $k; ?>" <?php echo $status === $k ? 'selected' : ''; ?>><?php echo $label; ?></option>
                    <?php endforeach; ?>
                </select>
                <select class="adm-select adm-input--sm" name="pay_type" style="width:110px">
                    <option value="">全部支付</option>
                    <option value="coin" <?php echo $payType === 'coin' ? 'selected' : ''; ?>>金币</option>
                    <option value="cash" <?php echo $payType === 'cash' ? 'selected' : ''; ?>>现金</option>
                </select>
                <input class="adm-input adm-input--sm" type="text" name="kw" value="<?php echo adm_h($kw); ?>"
                       placeholder="订单号 / 商品名" style="width:170px">
                <button type="submit" class="adm-btn adm-btn--sm">筛选</button>
                <a class="adm-btn adm-btn--ghost adm-btn--sm" href="orders.php">重置</a>
            </form>
        </div>
    </div>

    <div class="adm-card-body adm-card-body--flush">
        <?php if (empty($list)): ?>
            <div class="adm-empty"><i>🧾</i>没有符合条件的订单</div>
        <?php else: ?>
            <div class="adm-table-wrap adm-table-wrap--orders">
                <table class="adm-table adm-table--orders">
                    <tr>
                        <th>商品图</th>
                        <th>订单号</th>
                        <th>下单用户</th>
                        <th>商品</th>
                        <th>收货地址</th>
                        <th>金额</th>
                        <th>支付</th>
                        <th>状态</th>
                        <th>下单时间</th>
                        <th>操作</th>
                    </tr>
                    <?php foreach ($list as $o):
                        $u = $userMap[(int)$o['user_id']] ?? null;
                        $g = GoodsRepository::fetchById($o['goods_id']);
                        $thumbRaw = xm_image_url((string)($g['new_showpic'] ?? ''), 'img/', ($o['goods_type'] ?? '') === 'virtual' ? '📦' : '🛍️', '#FFF1E6');
                        $thumbSrc = strpos($thumbRaw, 'data:') === 0 ? $thumbRaw : '../' . $thumbRaw; ?>
                        <tr>
                            <td class="ord-thumb"><img src="<?php echo adm_h($thumbSrc); ?>" alt="" title="<?php echo adm_h($o['goods_title']); ?>" /></td>
                            <td class="ord-no"><span><?php echo adm_h($o['order_no']); ?></span></td>
                            <td class="adm-td-wrap">
                                <?php if ($u): ?>
                                    <a href="users.php?q=<?php echo urlencode($u['zuser']); ?>"><?php echo adm_h($u['zuser']); ?></a>
                                    <?php if ($u['xm_nickname'] !== ''): ?>
                                        <span class="adm-hint" style="display:inline">（<?php echo adm_h($u['xm_nickname']); ?>）</span>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="adm-hint">用户 #<?php echo (int)$o['user_id']; ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="adm-td-wrap">
                                <?php echo adm_h(xm_cut($o['goods_title'], 22)); ?>
                                <span class="adm-hint" style="display:inline">
                                    · <?php echo $o['goods_type'] === 'virtual' ? '虚拟' : '实物'; ?>
                                </span>
                            </td>
                            <td class="ord-addr">
                                <?php if (!empty($o['address_snapshot'])): ?>
                                    <span title="<?php echo adm_h($o['address_snapshot']); ?>"><?php echo adm_h($o['address_snapshot']); ?></span>
                                <?php else: ?>
                                    <span class="adm-hint">—</span>
                                <?php endif; ?>
                            </td>
                            <td><strong style="color:#FF5000"><?php echo number_format((float)$o['amount'], 2); ?></strong>
                                <?php echo $o['pay_type'] === 'coin' ? ' 金币' : ' 元'; ?></td>
                            <td><?php echo $o['pay_type'] === 'coin' ? adm_badge('金币', 'brand') : adm_badge('现金', 'info'); ?>
                                <?php if ($o['pay_type'] === 'cash' && (string)$o['pay_driver'] !== '' && isset(PayFactory::channelLabels()[$o['pay_driver']])): ?>
                                    <div class="adm-hint" style="display:block"><?php echo adm_h(PayFactory::channelLabels()[$o['pay_driver']]); ?></div>
                                <?php endif; ?>
                                <?php if ($o['pay_type'] === 'cash' && !empty($o['claimed_at'])): ?>
                                    <div class="adm-hint" style="display:block">用户申明已付 <?php echo adm_h($o['claimed_at']); ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($o['status'] === 'pending'): ?>
                                    <?php echo adm_badge('待付款', 'warn'); ?>
                                <?php elseif ($o['status'] === 'paid'): ?>
                                    <?php echo adm_badge('已付款', 'ok'); ?>
                                <?php else: ?>
                                    <?php echo adm_badge('已发货', 'info'); ?>
                                    <?php if (!empty($o['express_no'])): ?>
                                        <div class="adm-hint" style="display:block"><?php echo adm_h($o['express_no']); ?></div>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>
                            <td class="ord-time"><?php echo adm_h($o['created_at']); ?></td>
                            <td>
                                <div class="ord-actions">
                                    <?php if ($o['status'] === 'pending'): ?>
                                        <form method="post" action="orders.php?<?php echo adm_h(http_build_query($keepQuery)); ?>" style="display:inline">
                                            <?php echo AdminAuth::csrfField(); ?>
                                            <input type="hidden" name="action" value="paid">
                                            <input type="hidden" name="id" value="<?php echo (int)$o['id']; ?>">
                                            <button type="submit" class="adm-btn adm-btn--sm adm-btn--ghost"
                                                    data-confirm="确认已收到该订单款项？标记后不可撤销。">标记已付款</button>
                                        </form>
                                    <?php elseif ($o['status'] === 'paid'): ?>
                                        <?php if ($o['goods_type'] === 'virtual'): ?>
                                            <span class="adm-hint">虚拟商品 · 支付后自动发货</span>
                                        <?php else: ?>
                                            <form method="post" action="orders.php?<?php echo adm_h(http_build_query($keepQuery)); ?>" class="ord-ship-form">
                                                <?php echo AdminAuth::csrfField(); ?>
                                                <input type="hidden" name="action" value="ship">
                                                <input type="hidden" name="id" value="<?php echo (int)$o['id']; ?>">
                                                <input class="adm-input adm-input--sm" type="text" name="express_no" placeholder="快递单号">
                                                <button type="submit" class="adm-btn adm-btn--sm">发货</button>
                                            </form>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="adm-hint">已完成</span>
                                    <?php endif; ?>
                                    <?php if ($g && !empty($g['new_code'])): ?>
                                        <a class="adm-link-btn" target="_blank" rel="noopener"
                                           href="../goods.php?code=<?php echo urlencode($g['new_code']); ?>">商品</a>
                                    <?php endif; ?>
                                    <?php
                                        $isVirtual = ($o['goods_type'] ?? '') === 'virtual';
                                        $payLabel = $o['pay_type'] === 'coin'
                                            ? '金币支付'
                                            : (PayFactory::channelLabels()[$o['pay_driver']] ?? '现金支付');
                                        $created = (string)$o['created_at'];
                                        $addrText = $isVirtual
                                            ? '虚拟商品，无需收货地址'
                                            : ((string)$o['address_snapshot'] !== '' ? (string)$o['address_snapshot'] : '未填写收货地址');
                                        $expressText = $isVirtual
                                            ? '虚拟商品（支付成功后统一默认发货）'
                                            : ((string)$o['express_no'] !== '' ? (string)$o['express_no'] : '尚未发货');
                                    ?>
                                    <button type="button" class="adm-link-btn ord-detail-open"
                                        data-no="<?php echo adm_h($o['order_no']); ?>"
                                        data-goods="<?php echo adm_h($o['goods_title']); ?>"
                                        data-date="<?php echo adm_h(substr($created, 0, 10)); ?>"
                                        data-time="<?php echo adm_h(substr($created, 11, 8)); ?>"
                                        data-amount="<?php echo adm_h(number_format((float)$o['amount'], 2)); ?>"
                                        data-unit="<?php echo $o['pay_type'] === 'coin' ? '金币' : '元'; ?>"
                                        data-buytype="<?php echo $o['pay_type'] === 'coin' ? '金币支付' : '现金购买'; ?>"
                                        data-pay="<?php echo adm_h($payLabel); ?>"
                                        data-addr="<?php echo adm_h($addrText); ?>"
                                        data-express="<?php echo adm_h($expressText); ?>"
                                        data-status="<?php echo $o['status'] === 'pending' ? '待付款' : ($o['status'] === 'paid' ? '已付款' : '已发货'); ?>">购买详情</button>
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

<!-- 购买详情弹窗：用户 / 商品 / 时间 / 金额 / 购买方式 / 支付方式 / 地址 / 货单号 -->
<div class="adm-modal-mask" id="ordDetailMask" hidden>
    <div class="adm-modal">
        <div class="adm-modal-head">
            <strong>购买详情</strong>
            <button type="button" class="adm-modal-close" data-close>&times;</button>
        </div>
        <div class="adm-modal-body">
            <p class="adm-detail-no">订单号：<span id="odNo"></span></p>
            <table class="adm-detail-table">
                <tr><th>商品</th><td id="odGoods"></td></tr>
                <tr><th>购买日期</th><td id="odDate"></td></tr>
                <tr><th>购买时间</th><td id="odTime"></td></tr>
                <tr><th>费用</th><td id="odAmount"></td></tr>
                <tr><th>购买方式</th><td id="odBuyType"></td></tr>
                <tr><th>支付方式</th><td id="odPay"></td></tr>
                <tr><th>订单状态</th><td id="odStatus"></td></tr>
                <tr><th>默认收货地址</th><td id="odAddr"></td></tr>
                <tr><th>发货货单号</th><td id="odExpress"></td></tr>
            </table>
        </div>
        <div class="adm-modal-foot">
            <button type="button" class="adm-btn adm-btn--ghost" data-close>关闭</button>
        </div>
    </div>
</div>
<script>
(function () {
    var mask = document.getElementById('ordDetailMask');
    if (!mask) return;
    var map = {
        no: 'odNo', goods: 'odGoods', date: 'odDate', time: 'odTime',
        amount: 'odAmount', buytype: 'odBuyType', pay: 'odPay',
        status: 'odStatus', addr: 'odAddr', express: 'odExpress'
    };
    function close() { mask.hidden = true; }
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('.ord-detail-open');
        if (!btn) return;
        Object.keys(map).forEach(function (k) {
            var el = document.getElementById(map[k]);
            if (el) el.textContent = btn.dataset[k] || '';
        });
        var amt = document.getElementById('odAmount');
        if (amt) amt.textContent = '¥ ' + (btn.dataset.amount || '0.00') + ' ' + (btn.dataset.unit || '');
        mask.hidden = false;
    });
    mask.querySelectorAll('[data-close]').forEach(function (b) { b.addEventListener('click', close); });
    mask.addEventListener('click', function (e) { if (e.target === mask) close(); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(); });
})();
</script>

<?php adm_page_end(); ?>
