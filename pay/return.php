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
 *  pay/return.php —— 支付同步回跳页（买家付款后浏览器跳回来）
 * ----------------------------------------------------------------------------
 *  只负责"展示结果 + 跳回商品页"，【不改订单状态】——
 *  订单状态一律以异步回调（notify.php）为准，这是支付对接的标准做法：
 *  同步回跳可能被买家刷新/伪造/中断，不可作为发货依据。
 *
 *  各渠道会带回自己的参数（易支付 GET、支付宝 POST/GET），
 *  这里只做轻量展示：查订单当前状态 → 已付跳详情，未付提示等待。
 * ============================================================================
 */

require_once __DIR__ . '/../inc/bootstrap.php';
require_once __DIR__ . '/RechargeRepository.php';
UserRepository::startSession();

$user = UserRepository::currentUser();
$no   = trim((string)($_GET['out_trade_no'] ?? $_POST['out_trade_no'] ?? ''));
$isRecharge = PayFactory::isRecharge($no);

/* 充值单与商品订单分开取（单号前缀区分），校验归属后统一展示 */
if ($isRecharge) {
    $rec   = $no !== '' ? RechargeRepository::findByNo($no) : null;
    $order = ($rec && (int)$rec['user_id'] === (int)($user['id'] ?? 0))
        ? array('order_no' => $rec['trade_no'], 'status' => $rec['status']) : null;
} else {
    $order = $no !== '' ? OrderRepository::findByNo($no) : null;
    if ($order && (int)$order['user_id'] !== (int)($user['id'] ?? 0)) {
        $order = null;
    }
}

if (!$user || !$order) {
    header('Location: ../user/index.php');
    exit;
}

if ($order['status'] === 'paid') {
    /* 已确认到账：充值回账户页，商品回详情（虚拟商品自动出下载窗） */
    if ($isRecharge) {
        header('Location: ../user/index.php?tab=account&paid=1');
    } else {
        $g = GoodsRepository::fetchById((int)$order['goods_id']);
        header('Location: ../goods.php?code=' . urlencode((string)($g['new_code'] ?? '')) . '&paid=1');
    }
    exit;
}

/* 还没收到回调（微信/支付宝回调通常几秒内到）：给个等待提示页 */
?>
<link href="../css/index.css" rel="stylesheet" type="text/css" />
<link href="../css/user.css" rel="stylesheet" type="text/css" />
<link href="../css/pay.css" rel="stylesheet" type="text/css" />
<?php xm_render_header(CategoryRepository::fetchMenuTree()); ?>

<div class="user-wrap">
    <div class="user-card xm-pay-card">
        <h1>支付处理中</h1>
        <p class="user-sub">西美市集 · <?php echo $isRecharge ? '充值单' : '订单'; ?> <?php echo xm_text($order['order_no']); ?></p>
        <p class="xm-pay-tip">
            ✔ 已收到你的付款动作，系统正在确认到账（通常几秒钟）。<br />
            <?php echo $isRecharge
                  ? '确认后金币自动到账，可在 <a href="../user/index.php?tab=account">用户中心 → 账户信息</a> 查看。'
                  : '确认后订单自动变为「已付款」，可在 <a href="../user/index.php">用户中心 → 我的订单</a> 查看。'; ?>
        </p>
        <a class="user-btn" style="background:#F2F4F7;color:#4A5A6A;text-decoration:none;text-align:center"
           href="../user/index.php<?php echo $isRecharge ? '?tab=account' : ''; ?>">进入用户中心</a>
    </div>
</div>
