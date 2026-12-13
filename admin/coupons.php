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
 *  admin/coupons.php —— 优惠券管理
 * ----------------------------------------------------------------------------
 *  能做的事：
 *    · 创建券批次：券名 / 面额 / 满减门槛 / 发放数量 / 有效期
 *    · 列表：每批的领取数、核销数一目了然
 *    · 停用 / 启用：停用后用户端不可领、已领的不可用
 *    · 删除：只有没人领取过的批次才能删（有记录的请停用，保留对账依据）
 *  用户端：用户后台「优惠券」领取；购买商品时在收银台 / 支付弹窗使用。
 * ============================================================================
 */
require_once __DIR__ . '/inc/init.php';
adm_guard();

/* ---------------------------------------------------------------------------
 * 一、写操作
 * ------------------------------------------------------------------------- */
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    AdminAuth::csrfVerify();

    $action = adm_input('action', '');
    $back   = 'coupons.php?' . http_build_query($_GET);

    if ($action === 'create') {
        list($ok, $id, $msg) = CouponRepository::adminCreate(array(
            'title'       => adm_input('title'),
            'amount'      => adm_input('amount', '0'),
            'min_spend'   => adm_input('min_spend', '0'),
            'total_count' => adm_input('total_count', '0'),
            'valid_until' => adm_input('valid_until'),
            'created_by'  => AdminAuth::user()['id'] ?? 0,
        ));
        if ($ok) {
            AdminAuth::log('coupons', 'create', '创建优惠券「' . adm_input('title') . '」#' . $id);
            adm_redirect('coupons.php', '优惠券已创建，用户现在可以领取了。');
        }
        adm_redirect('coupons.php', $msg, 'err');
    }

    if ($action === 'toggle') {
        $id = adm_int('id', 0);
        if (CouponRepository::adminToggle($id)) {
            AdminAuth::log('coupons', 'toggle', '切换优惠券状态 #' . $id);
            adm_redirect($back, '状态已切换。');
        }
        adm_redirect($back, '操作失败。', 'err');
    }

    if ($action === 'delete') {
        $id = adm_int('id', 0);
        if (CouponRepository::adminDelete($id)) {
            AdminAuth::log('coupons', 'delete', '删除优惠券 #' . $id);
            adm_redirect('coupons.php', '已删除（该批次无人领取）。');
        }
        adm_redirect($back, '删除失败：已有人领取的批次不能删除，请改为「停用」。', 'err');
    }

    adm_redirect('coupons.php', '未知操作。', 'err');
}

/* ---------------------------------------------------------------------------
 * 二、列表
 * ------------------------------------------------------------------------- */
$page  = max(1, adm_int('page', 1, 'get'));
$size  = 20;
$total = CouponRepository::adminCount();
$pages = max(1, (int)ceil($total / $size));
$page  = min($page, $pages);
$list  = CouponRepository::adminList($page, $size);

adm_page_start(
    '优惠券管理',
    'coupons.php',
    '共 ' . $total . ' 个券批次。用户在「用户后台 → 优惠券」领取，购买商品时在收银台或支付弹窗使用。',
    '<a class="adm-btn adm-btn--ghost" href="orders.php">🧾 去订单管理</a>'
);

adm_note('
    <strong>券规则：</strong>每人每券限领 1 张；「满 X 可用」按商品原价判断；
    抵扣最多减到 0，不会把应付金额变成负数。<br>
    <strong>核销时机：</strong>金币购买支付成功即核销；现金订单在收银台用券后先「占用」，
    确认到账时正式核销（支付前用户可自行在收银台取消用券）。<br>
    <strong>停用：</strong>停用后用户不可再领取、已领的也不可再用；已核销的不受影响。
');
?>

<div class="adm-card">
    <div class="adm-card-head">
        <h2>新建优惠券</h2>
    </div>
    <div class="adm-card-body">
        <form method="post" action="coupons.php">
            <?php echo AdminAuth::csrfField(); ?>
            <input type="hidden" name="action" value="create">
            <div class="adm-grid adm-grid--3">
                <div class="adm-field">
                    <label for="title">券名 * <small>（用户可见）</small></label>
                    <input class="adm-input" id="title" type="text" name="title" required maxlength="40"
                           placeholder="如：新客立减券 / 国庆建材补贴">
                </div>
                <div class="adm-field">
                    <label for="amount">面额 * <small>（抵扣金额，元/金币）</small></label>
                    <input class="adm-input" id="amount" type="number" step="0.01" min="0.01" name="amount" required
                           placeholder="如：5">
                </div>
                <div class="adm-field">
                    <label for="min_spend">满减门槛 <small>（0 = 无门槛）</small></label>
                    <input class="adm-input" id="min_spend" type="number" step="0.01" min="0" name="min_spend"
                           placeholder="如：50">
                </div>
                <div class="adm-field">
                    <label for="total_count">发放数量 <small>（0 = 不限量）</small></label>
                    <input class="adm-input" id="total_count" type="number" min="0" name="total_count"
                           placeholder="如：100">
                </div>
                <div class="adm-field">
                    <label for="valid_until">有效期至 <small>（留空 = 长期）</small></label>
                    <input class="adm-input" id="valid_until" type="text" name="valid_until"
                           placeholder="如：2026-12-31 23:59">
                </div>
                <div class="adm-field" style="display:flex;align-items:flex-end">
                    <button type="submit" class="adm-btn">🎫 创建优惠券</button>
                </div>
            </div>
        </form>
    </div>
</div>

<div class="adm-card">
    <div class="adm-card-head">
        <h2>券批次列表</h2>
        <span class="adm-tip">共 <?php echo $total; ?> 个</span>
    </div>
    <div class="adm-card-body adm-card-body--flush">
        <?php if (empty($list)): ?>
            <div class="adm-empty"><i>🎫</i>还没有优惠券，先在上面创建一个吧</div>
        <?php else: ?>
            <div class="adm-table-wrap">
                <table class="adm-table">
                    <tr>
                        <th style="width:60px">ID</th>
                        <th>券名 / 门槛</th>
                        <th style="width:90px">面额</th>
                        <th style="width:130px">领取 / 核销</th>
                        <th style="width:140px">有效期</th>
                        <th style="width:90px">状态</th>
                        <th style="width:150px">创建时间</th>
                        <th style="width:170px">操作</th>
                    </tr>
                    <?php foreach ($list as $c):
                        $expired = !empty($c['valid_until']) && strtotime((string)$c['valid_until']) <= time();
                    ?>
                        <tr>
                            <td><?php echo (int)$c['id']; ?></td>
                            <td class="adm-td-wrap">
                                <strong><?php echo adm_h($c['title']); ?></strong>
                                <div class="adm-hint" style="display:block">
                                    <?php echo (float)$c['min_spend'] > 0 ? '满 ' . adm_h(number_format((float)$c['min_spend'], 2)) . ' 可用' : '无门槛'; ?>
                                    · <?php echo (int)$c['total_count'] > 0 ? '限 ' . (int)$c['total_count'] . ' 张' : '不限量'; ?>
                                </div>
                            </td>
                            <td><strong style="color:#FF5000"><?php echo number_format((float)$c['amount'], 2); ?></strong></td>
                            <td>
                                <?php echo (int)$c['claimed_cnt']; ?> 张已领
                                <div class="adm-hint" style="display:block"><?php echo (int)$c['used_cnt']; ?> 张已核销</div>
                            </td>
                            <td class="adm-hint"><?php echo !empty($c['valid_until']) ? adm_h($c['valid_until']) : '长期'; ?></td>
                            <td>
                                <?php if ($expired): ?>
                                    <?php echo adm_badge('已过期', 'warn'); ?>
                                <?php elseif ($c['status'] === 'on'): ?>
                                    <?php echo adm_badge('发放中', 'ok'); ?>
                                <?php else: ?>
                                    <?php echo adm_badge('已停用', 'err'); ?>
                                <?php endif; ?>
                            </td>
                            <td class="adm-hint"><?php echo adm_h($c['created_at']); ?></td>
                            <td>
                                <form method="post" action="coupons.php" style="display:inline">
                                    <?php echo AdminAuth::csrfField(); ?>
                                    <input type="hidden" name="action" value="toggle">
                                    <input type="hidden" name="id" value="<?php echo (int)$c['id']; ?>">
                                    <button type="submit" class="adm-btn adm-btn--sm adm-btn--ghost">
                                        <?php echo $c['status'] === 'on' ? '停用' : '启用'; ?>
                                    </button>
                                </form>
                                <?php if ((int)$c['claimed_cnt'] === 0): ?>
                                    <form method="post" action="coupons.php" style="display:inline">
                                        <?php echo AdminAuth::csrfField(); ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?php echo (int)$c['id']; ?>">
                                        <button type="submit" class="adm-btn adm-btn--sm adm-btn--ghost"
                                                data-confirm="确定删除该券批次？不可恢复。">删除</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </table>
            </div>
            <?php echo adm_pager($page, $pages); ?>
        <?php endif; ?>
    </div>
</div>

<?php adm_page_end(); ?>
