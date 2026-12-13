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
 *  pay/cashier.php —— 统一收银台（商品订单 + 金币充值单共用）
 * ----------------------------------------------------------------------------
 *  入口：
 *    商品订单：建单后由根目录 pay.php 跳转过来（?no=订单号）；
 *    金币充值：pay/recharge.php 建单后跳过来（?no=RCH 开头的充值单号）。
 *  职责：
 *    1. 校验登录 + 单据归属（只能看自己的单）；
 *    2. 绑定收款渠道：单据上没记录过渠道 → 商品订单取后台当前启用渠道 /
 *       充值单在建单时已绑定 → 写回（以后切渠道，老单据走它下单时的渠道）；
 *    3. 渠道内联型（demo / 个人收款码）：渲染页面 + 处理表单动作
 *       （demo: confirm=1 直接到账；wechat_qr: claim=1 记录用户申明已付款）；
 *    4. 渠道跳转型（微信官方 / 支付宝 / 易支付）：driver->pay() 内部
 *       渲染二维码或直接跳网关，不会 return；
 *    5. ?check=单号 —— 微信官方扫码页的轮询查单接口（JSON）。
 *
 *  充值单与商品订单的差异只在：数据表（xm_recharge / xm_order）、
 *  到账动作（加金币 / 发货）、支付完成后的跳转页，其余全部共用。
 * ============================================================================
 */

require_once __DIR__ . '/../inc/bootstrap.php';
require_once __DIR__ . '/RechargeRepository.php';
UserRepository::startSession();

$user = UserRepository::currentUser();
if (!$user) {
    header('Location: ../user/login.php?back=' . urlencode('pay/cashier.php?' . ($_SERVER['QUERY_STRING'] ?? '')));
    exit;
}

/* ---------- 1. 单据校验（充值单 RCH 开头，商品订单走订单表） ---------- */
$no       = trim((string)($_GET['no'] ?? $_POST['no'] ?? ''));
$check    = trim((string)($_GET['check'] ?? ''));   // 微信扫码轮询查单
$isRecharge = PayFactory::isRecharge($no);

$order = null;
if ($isRecharge) {
    $rec = RechargeRepository::findByNo($no);
    if ($rec && (int)$rec['user_id'] === (int)$user['id']) {
        /* 拼成驱动认识的「订单」形状（goods_title 用于网关商品名展示） */
        $coins  = rtrim(rtrim(number_format((float)$rec['coins'], 2, '.', ''), '0'), '.');
        $order  = array(
            'order_no'   => (string)$rec['trade_no'],
            'amount'     => (string)$rec['amount'],
            'goods_title' => '金币充值 ' . $coins . ' 金币',
            'user_id'    => (int)$rec['user_id'],
            'status'     => (string)$rec['status'],
            'pay_driver' => (string)$rec['pay_driver'],
            'claimed_at' => $rec['claimed_at'],
        );
    }
} else {
    $order = $no !== '' ? OrderRepository::findByNo($no) : null;
    if ($order && (int)$order['user_id'] !== (int)$user['id']) {
        $order = null;
    }
}

if (!$order) {
    header('Location: ../index.php');
    exit;
}

/* 支付完成后的去向：充值 → 用户中心账户 tab；商品 → 商品详情页 */
$code  = '';
$goods = array();
if (!$isRecharge) {
    $code  = isset($_GET['code']) ? trim((string)$_GET['code']) : '';
    $goods = $code !== '' ? GoodsRepository::fetchByCode($code) : ($order['goods_id'] > 0 ? GoodsRepository::fetchById((int)$order['goods_id']) : array());
    if (is_array($goods) && isset($goods['new_code'])) {
        $code = (string)$goods['new_code'];
    }
}
$paidRedirect = $isRecharge
    ? '../user/index.php?tab=account&paid=1'
    : '../goods.php?code=' . urlencode($code) . '&paid=1';

/* ---------- 2. 轮询查单（微信官方扫码页用，JSON 返回） ---------- */
if ($check !== '' && $check === $order['order_no']) {
    header('Content-Type: application/json; charset=utf-8');

    if ($order['status'] === 'paid') {
        echo json_encode(array('paid' => true, 'goto' => $paidRedirect));
        exit;
    }

    $driver = PayFactory::make($order['pay_driver'] ?: null);
    /* 只有实现了 query() 的驱动支持主动查单（目前是微信官方） */
    if (method_exists($driver, 'query')) {
        $state = $driver->query((string)$order['order_no']);
        if ($state === 'SUCCESS' && PayFactory::settle((string)$order['order_no'])) {
            PayFactory::log('info', '[cashier] 主动查单结算 ' . $order['order_no']);
            echo json_encode(array('paid' => true, 'goto' => $paidRedirect));
            exit;
        }
    }
    echo json_encode(array('paid' => false));
    exit;
}

/* ---------- 3. 已支付：充值回用户中心 / 商品回详情页 ---------- */
if ($order['status'] === 'paid') {
    header('Location: ' . $paidRedirect);
    exit;
}

/* ---------- 3.5 优惠券（仅商品订单、待付款） ----------
 * 用券后订单 amount 变为优惠价，券被这笔待付款订单占用；
 * 支付成功（settle→markPaid）时正式核销；支付前可撤销（释放占用）。 */
$couponBackUrl = 'cashier.php?no=' . urlencode($no) . ($code !== '' ? '&code=' . urlencode($code) : '');
if (!$isRecharge && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'
    && (($_POST['apply_coupon'] ?? '') === '1' || ($_POST['release_coupon'] ?? '') === '1')) {
    if (xm_csrf_check()) {
        $itemId   = xm_int($_POST['coupon_item_id'] ?? 0, 0);
        $original = round((float)$order['amount'] + (float)$order['coupon_amount'], 2);   // 用券前原价

        if (($_POST['apply_coupon'] ?? '') === '1' && $itemId > 0) {
            /* 换券：先把旧券释放 */
            if ((int)$order['coupon_item_id'] > 0 && (int)$order['coupon_item_id'] !== $itemId) {
                CouponRepository::release((int)$order['coupon_item_id']);
            }
            list($okC, $coupon, $errC) = CouponRepository::usableFor((int)$user['id'], $itemId, $original);
            if ($okC) {
                $disc  = min((float)$coupon['amount'], $original);
                $final = round($original - $disc, 2);
                $stmt = mysqli_prepare($connect,
                    "update `xm_order` set `coupon_item_id`=?, `coupon_amount`=?, `amount`=? where `order_no`=?");
                $stmt->bind_param('idds', $itemId, $disc, $final, $no);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
            }
        } elseif (($_POST['release_coupon'] ?? '') === '1') {
            if ((int)$order['coupon_item_id'] > 0) {
                CouponRepository::release((int)$order['coupon_item_id']);
            }
        }
    }
    header('Location: ' . $couponBackUrl);
    exit;
}

/* ---------- 4. 绑定收款渠道（首次进收银台时记下，之后不再变） ----------
 * 充值单在建单时（recharge.php）就已按用户所选品牌绑定渠道；
 * 这里只对没有渠道的旧数据兜底取当前启用渠道。 */
$driverName = (string)$order['pay_driver'];
if ($driverName === '') {
    $driverName = PayFactory::currentMode();
    if ($isRecharge) {
        global $connect;
        $stmt = mysqli_prepare($connect, "update `xm_recharge` set `pay_driver`=? where `trade_no`=?");
        $stmt->bind_param('ss', $driverName, $no);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    } else {
        OrderRepository::setPayDriver((string)$order['order_no'], $driverName);
    }
    $order['pay_driver'] = $driverName;
}
$driver = PayFactory::make($driverName);

/* ★ 演示开关：管理员关闭后，老演示订单也不能再点「模拟支付成功」 */
if ($driverName === 'demo' && !PayFactory::demoEnabled()) {
    header('Content-Type: text/html; charset=utf-8');
    echo '<link href="../css/index.css" rel="stylesheet" type="text/css" />'
       . '<div style="max-width:600px;margin:120px auto;text-align:center;font-size:16px;color:#4A5A6A">'
       . '<p style="font-size:52px;margin-bottom:16px">🔒</p>'
       . '<p>演示支付已由管理员关闭，本单无法继续以演示方式付款。</p>'
       . '<p style="margin-top:20px"><a href="../index.php" style="color:#FF5000">← 返回首页</a></p></div>';
    exit;
}

/* ---------- 5. 表单动作（仅内联渠道） ---------- */
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {

    /* demo：模拟支付成功 */
    if (($_POST['confirm'] ?? '') === '1' && $driverName === 'demo') {
        if (!xm_csrf_check()) {
            header('Location: cashier.php?no=' . urlencode($no) . '&csrf=0');
            exit;
        }
        PayFactory::settle($no);   // 充值单自动加金币 / 订单标记发货
        header('Location: ' . $paidRedirect);
        exit;
    }

    /* 微信个人收款码：买家申明已付款，等管理员核实 */
    if (($_POST['claim'] ?? '') === '1' && $driverName === 'wechat_qr') {
        if (!xm_csrf_check()) {
            header('Location: cashier.php?no=' . urlencode($no) . '&csrf=0');
            exit;
        }
        if ($isRecharge) {
            RechargeRepository::setClaimed($no);
            $rec = RechargeRepository::findByNo($no);
            $order['claimed_at'] = $rec ? $rec['claimed_at'] : date('Y-m-d H:i:s');
        } else {
            OrderRepository::setClaimed($no);
            $order = OrderRepository::findByNo($no);   // 刷新 claimed_at 供渲染
        }
    }
}

/* 应付金额展示：用券后金额 + 原价 */
$finalAmount   = round((float)$order['amount'], 2);
$originalAmount = round($finalAmount + (float)$order['coupon_amount'], 2);
$amount = number_format($finalAmount, 2);

/* 待付款商品订单：可用券列表（收银台选券用） */
$couponList = array();
if (!$isRecharge && $order['status'] === 'pending') {
    foreach (CouponRepository::listByUser((int)$user['id'], 'unused') as $ci) {
        list($okC, , ) = CouponRepository::usableFor((int)$user['id'], (int)$ci['id'], $originalAmount);
        if ($okC) { $couponList[] = $ci; }
    }
}
?>
<link href="../css/index.css" rel="stylesheet" type="text/css" />
<link href="../css/user.css" rel="stylesheet" type="text/css" />
<link href="../css/pay.css" rel="stylesheet" type="text/css" />
<?php xm_render_header(CategoryRepository::fetchMenuTree()); ?>

<div class="user-wrap">
    <div class="user-card xm-pay-card">
        <h1><?php echo $isRecharge ? '金币充值' : '收银台'; ?></h1>
        <p class="user-sub">西美市集 · <?php echo xm_text($driver->label()); ?></p>

        <p class="pay-amount"><?php echo $isRecharge ? '充值金额' : '应付金额'; ?><strong>¥ <?php echo $amount; ?></strong></p>
        <?php if (!$isRecharge && $originalAmount > $finalAmount): ?>
            <p class="pay-origin">原价 <s>¥ <?php echo number_format($originalAmount, 2); ?></s>
               优惠券已抵扣 <strong>¥ <?php echo number_format($originalAmount - $finalAmount, 2); ?></strong></p>
        <?php endif; ?>
        <p class="pay-no">单号：<?php echo xm_text($order['order_no']); ?><br />
           <?php echo $isRecharge
                 ? '内容：' . xm_text($order['goods_title']) . '（1 金币 = 1 元）'
                 : '商品：' . xm_text(xm_cut($order['goods_title'], 24)); ?></p>

        <?php /* ---- 优惠券（仅商品订单、待付款时显示） ---- */ ?>
        <?php if (!$isRecharge && $order['status'] === 'pending'): ?>
            <div class="xm-coupon-box">
                <?php if ((float)$order['coupon_amount'] > 0): ?>
                    <form method="post" action="cashier.php?<?php echo htmlspecialchars($_SERVER['QUERY_STRING'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" class="xm-coupon-used">
                        <?php echo xm_csrf_field(); ?>
                        <input type="hidden" name="release_coupon" value="1" />
                        <input type="hidden" name="coupon_item_id" value="<?php echo (int)$order['coupon_item_id']; ?>" />
                        <span>🎫 已使用优惠券，抵扣 ¥ <?php echo number_format((float)$order['coupon_amount'], 2); ?></span>
                        <button type="submit" class="xm-coupon-btn">取消用券</button>
                    </form>
                <?php elseif (!empty($couponList)): ?>
                    <form method="post" action="cashier.php?<?php echo htmlspecialchars($_SERVER['QUERY_STRING'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" class="xm-coupon-form">
                        <?php echo xm_csrf_field(); ?>
                        <p class="xm-coupon-title">🎫 选择优惠券</p>
                        <?php foreach ($couponList as $ci): ?>
                            <label class="xm-coupon-row">
                                <input type="radio" name="coupon_item_id" value="<?php echo (int)$ci['id']; ?>" required />
                                <span class="xm-coupon-amt">¥<?php echo number_format((float)$ci['amount'], 2); ?></span>
                                <span class="xm-coupon-name"><?php echo xm_text($ci['title']); ?></span>
                                <span class="xm-coupon-cond"><?php echo (float)$ci['min_spend'] > 0 ? '满 ' . number_format((float)$ci['min_spend'], 2) . ' 可用' : '无门槛'; ?></span>
                            </label>
                        <?php endforeach; ?>
                        <button type="submit" name="apply_coupon" value="1" class="xm-coupon-btn">使用优惠券</button>
                    </form>
                <?php else: ?>
                    <p class="xm-coupon-none">暂无可用优惠券（可在用户后台「优惠券」领取）</p>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php
        /* 渠道渲染。跳转型驱动（微信官方/支付宝/易支付）在这里直接
           输出跳转页或二维码并 exit，不会走到下面的返回按钮。 */
        $driverHtml = $driver->pay($order, is_array($goods) ? $goods : array());
        if (is_string($driverHtml) && $driverHtml !== '') {
            echo $driverHtml;
        }
        ?>

        <a class="user-btn" style="background:#F2F4F7;color:#4A5A6A;text-decoration:none;text-align:center"
           href="<?php echo $isRecharge ? '../user/index.php?tab=account' : '../goods.php?code=' . urlencode($code); ?>">暂不支付，返回</a>
    </div>
</div>
