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
 *  user/index.php —— 用户后台（我的账户）
 * ----------------------------------------------------------------------------
 *  侧边栏功能：我的收藏 / 已购买 / 待付款 / 已发货 / 账户信息 / 个人信息
 *  ?tab=  fav | bought | pending | shipped | account | profile
 *  账户信息 tab 内含：金币余额 / 在线充值（微信/支付宝，1金币=1元） / 充值记录
 *  个人信息 tab → 跳 user/profile.php（网名/密码/头像）
 * ============================================================================
 */
require_once __DIR__ . '/../inc/bootstrap.php';
require_once __DIR__ . '/../pay/RechargeRepository.php';
UserRepository::startSession();

$user = UserRepository::currentUser();
if (!$user) {
    header('Location: login.php?back=index.php');
    exit;
}

$uid = (int)$user['id'];
$tab = $_GET['tab'] ?? 'fav';

/* 兼容老链接 / 手写地址：联系客服与红包已拆成独立页面，统一跳过去 */
if ($tab === 'service' || $tab === 'gift') {
    header('Location: ' . ($tab === 'service' ? 'service.php' : 'gift.php'));
    exit;
}

/* ---------- 充值（微信/支付宝在线支付走 pay/recharge.php 建单 → 收银台；
            都没配置渠道且管理员未关闭演示时，保留「演示充值」按钮便于本地测试） ---------- */
$rechargeMsg = ''; $rechargeOk = false;
$rechargeBrands = RechargeRepository::availableBrands();   // ['wechat'=>渠道|'', 'alipay'=>渠道|'']
$demoRecharge   = PayFactory::demoEnabled()
                  && $rechargeBrands['wechat'] === '' && $rechargeBrands['alipay'] === '';
$noPayChannel   = !$demoRecharge && $rechargeBrands['wechat'] === '' && $rechargeBrands['alipay'] === '';

/* 从收银台/建单入口跳回来的提示 */
if (isset($_GET['paid'])) {
    $rechargeOk  = true;
    $rechargeMsg = '充值成功，金币已到账！';
} elseif (isset($_GET['err'])) {
    $rechargeMsg = (string)$_GET['err'];
}

if ($tab === 'account' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && ($_POST['demo_recharge'] ?? '') === '1') {
    /* CSRF 校验：充值会直接加金币，必须确认是本站在正常表单里提交的 */
    if (!PayFactory::demoEnabled()) {
        $rechargeMsg = '管理员已关闭演示充值，请使用真实支付渠道。';
        $rechargeOk = false;
    } elseif (!xm_csrf_check()) {
        $rechargeMsg = '页面已过期，请刷新后重试（安全校验未通过）';
    } else {
        $amount = round((float)($_POST['amount'] ?? 0), 2);
        if ($amount < RechargeRepository::MIN_AMOUNT || $amount > RechargeRepository::MAX_AMOUNT) {
            $rechargeMsg = '请输入 1 ~ 100000 之间的金额';
        } else {
            global $connect;
            $tradeNo = 'R' . date('ymdHis') . strtoupper(substr(md5(uniqid('', true)), 0, 8));
            /* 演示充值：直接到账（不产生 RCH 单号、不走收银台），pay_driver=demo 供后台区分 */
            $stmt = mysqli_prepare($connect,
                "insert into `xm_recharge` (`user_id`,`amount`,`coins`,`status`,`pay_driver`,`paid_at`,`trade_no`) values (?,?,?,'paid','demo',now(),?)");
            $stmt->bind_param('idds', $uid, $amount, $amount, $tradeNo);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            UserRepository::addCoins($uid, $amount);
            $user = UserRepository::currentUser();
            $rechargeOk = true;
            $rechargeMsg = '充值成功，到账 ' . number_format($amount, 2) . ' 金币（演示模式，未接真实支付）';
        }
    }
}

/* ---------- 优惠券（2026-10-30 新增）：领取 tab 数据 ---------- */
$couponMsg = ''; $couponOk = false;
$claimableCoupons = array(); $myCoupons = array();

if ($tab === 'coupon') {
    /* 领取 */
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && ($_POST['claim_coupon'] ?? '') === '1') {
        if (!xm_csrf_check()) {
            $couponMsg = '页面已过期，请刷新后重试';
        } else {
            list($couponOk, $couponMsg) = CouponRepository::claim($uid, xm_int($_POST['coupon_id'] ?? 0, 0));
        }
    }
    $claimableCoupons = CouponRepository::claimableBatches($uid);
    $myCoupons        = CouponRepository::listByUser($uid);
}

/* ---------- 各 tab 数据 ---------- */
$favList = array();
$orders  = array();
/* 收藏数量：侧边栏角标需要，无论当前在哪个 tab 都取一次 */
$favCount = count(UserRepository::favoriteIds($uid));

if ($tab === 'fav') {
    $favList = UserRepository::listFavorites($uid);
} elseif (in_array($tab, array('bought', 'pending', 'shipped'), true)) {
    $where = $tab === 'pending' ? "`status`='pending'"
           : ($tab === 'shipped' ? "`status`='shipped'" : "`status` in ('paid','shipped')");
    $res = mysqli_query($connect,
        "select * from `xm_order` where `user_id`={$uid} and {$where} order by `id` desc limit 100");
    while ($row = mysqli_fetch_assoc($res)) {
        $orders[] = $row;
    }
} elseif ($tab === 'account') {
    $records = array();
    $res = mysqli_query($connect, "select * from `xm_recharge` where `user_id`={$uid} order by `id` desc limit 50");
    while ($row = mysqli_fetch_assoc($res)) {
        $records[] = $row;
    }
}

$avatarUrl = UserRepository::avatarUrl($user, '../');

/* 侧边栏角标：收藏数 / 客服未读回复 / 可领红包（_side.php 里渲染） */
$ucUser   = $user;
$ucTab    = $tab;
$ucBadges = array(
    'fav'    => $favCount,
    'chat'   => ChatRepository::userUnreadCount($uid),
    'gift'   => RedPacketRepository::userAvailableCount($uid),
    'coupon' => $tab === 'coupon' ? 0 : count(CouponRepository::claimableBatches($uid)),
);
?>
<link href="../css/index.css" rel="stylesheet" type="text/css" />
<link href="../css/user.css" rel="stylesheet" type="text/css" />
<link href="../css/user-center.css" rel="stylesheet" type="text/css" />
<?php $xm_prefix = '../'; xm_render_header(CategoryRepository::fetchMenuTree()); ?>

<div class="uc-wrap">
    <!-- ══════════ 左侧边栏（三个用户中心页面共用 user/_side.php） ══════════ -->
    <?php require __DIR__ . '/_side.php'; ?>

    <!-- ══════════ 右侧内容区 ══════════ -->
    <main class="uc-main">
    <?php if ($tab === 'fav'): ?>
        <h2>我的收藏<small>共 <?php echo count($favList); ?> 件</small></h2>
        <?php if (empty($favList)): ?>
            <div class="uc-empty"><i>🤍</i>还没有收藏商品，去<a href="../index.php" style="color:#FF5000">首页</a>逛逛吧</div>
        <?php else: ?>
            <div class="uc-fav-grid">
                <?php foreach ($favList as $g): ?>
                    <!-- 收藏卡片：listFavorites 返回的 link/image 是站点根目录相对路径，
                         本页位于 user/ 子目录，必须加 ../ 前缀，否则图片和商品链接都会 404 -->
                    <div class="uc-fav-card">
                        <a href="<?php echo xm_text('../' . $g['link']); ?>"><img src="<?php echo xm_text('../' . $g['image']); ?>" alt="" /></a>
                        <p class="uc-fav-name"><?php echo xm_text($g['name']); ?></p>
                        <div class="uc-fav-foot">
                            <span class="uc-fav-price"><?php echo $g['price'] !== '' ? '¥' . xm_text($g['price']) : xm_text($g['sales']); ?></span>
                            <!-- 取消收藏：先弹确认框，防止误点 -->
                            <button type="button" class="uc-unfav-btn" data-id="<?php echo (int)$g['id']; ?>">取消收藏</button>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

    <?php elseif (in_array($tab, array('bought', 'pending', 'shipped'), true)): ?>
        <?php if (isset($_GET['reviewed'])): ?>
            <div class="uc-msg uc-msg--ok">评价成功，感谢您的反馈！</div>
        <?php endif; ?>
        <?php
        /* 订单展示方式：list=仿后台表格（默认）/ card=纵向卡片，偏好存 localStorage */
        $orderView = 'list';
        ?>
        <div class="uc-orders-heading">
            <h2><?php echo $tab === 'bought' ? '已购买' : ($tab === 'pending' ? '待付款' : '已发货'); ?>
                <small>共 <?php echo count($orders); ?> 单</small></h2>
            <?php if (!empty($orders)): ?>
            <div class="uc-view-switch" role="group" aria-label="切换展示方式">
                <button type="button" class="uc-view-btn is-active" data-view="list" title="列表展示">☰ 列表</button>
                <button type="button" class="uc-view-btn" data-view="card" title="纵向展示">▤ 纵向</button>
            </div>
            <?php endif; ?>
        </div>
        <?php if (empty($orders)): ?>
            <div class="uc-empty"><i>📦</i><?php echo $tab === 'pending' ? '没有待付款订单' : '暂无订单'; ?></div>
        <?php else: ?>
            <?php /* 已付款/已发货订单批量查「是否已评价」，列表里打标 */
            $reviewMap = array();
            $canReviewIds = array();
            foreach ($orders as $o) {
                if (in_array($o['status'], array('paid', 'shipped'), true)) { $canReviewIds[] = (int)$o['id']; }
            }
            if (!empty($canReviewIds)) { $reviewMap = ReviewRepository::reviewedOrderMap($canReviewIds); }
            $selfName = (string)($user['nickname'] ?? ($user['zuser'] ?? '我'));

            /* 两种展示方式共用的视图数据：统一预处理，data-* 与卡片一致，弹窗脚本无需改动 */
            $orderVM = array();
            foreach ($orders as $oi):
                $g = GoodsRepository::fetchById($oi['goods_id']);
                $isV = ($oi['goods_type'] ?? '') === 'virtual';
                $pay = $oi['pay_type'] === 'coin' ? '金币支付' : (PayFactory::channelLabels()[(string)($oi['pay_driver'] ?? '')] ?? '现金支付');
                $crt = (string)$oi['created_at'];
                $adr = $isV ? '虚拟商品，无需收货地址' : ((string)($oi['address_snapshot'] ?? '') !== '' ? (string)$oi['address_snapshot'] : '未填写收货地址');
                $exp = $isV ? '虚拟商品（支付成功后统一默认发货）' : ((string)($oi['express_no'] ?? '') !== '' ? (string)$oi['express_no'] : '尚未发货');
                $slb = $oi['status'] === 'pending' ? '待付款' : ($oi['status'] === 'paid' ? '已付款' : '已发货');
                $scl = $oi['status'] === 'paid' ? 'paid' : ($oi['status'] === 'shipped' ? 'shipped' : 'pending');
                $stx = $oi['status'] === 'paid' ? '✅ 已付款' : ($oi['status'] === 'shipped' ? '🚚 已发货' : '⏳ 待付款');
                $amt = ($oi['pay_type'] === 'coin' ? '' : '¥ ') . number_format((float)$oi['amount'], 2) . ($oi['pay_type'] === 'coin' ? ' 金币' : ' 元');
                $ir = xm_image_url((string)($g['new_showpic'] ?? ''), 'img/', $isV ? '📦' : '🛍️', '#FFF1E6');
                $img = strpos($ir, 'data:') === 0 ? $ir : '../' . $ir;
                $du = ($isV && !empty($g['xm_download_url'])) ? (string)$g['xm_download_url'] : '';
                $dc = $du !== '' ? (string)($g['xm_download_code'] ?? '') : '';
                $dl = $du !== '' ? '../download.php?code=' . urlencode((string)$g['new_code']) : '';
                $attrs = 'data-no="' . xm_text($oi['order_no']) . '"'
                    . ' data-goods="' . xm_text($oi['goods_title']) . '"'
                    . ' data-date="' . xm_text(substr($crt, 0, 10)) . '"'
                    . ' data-time="' . xm_text(substr($crt, 11, 8)) . '"'
                    . ' data-amount="' . xm_text(number_format((float)$oi['amount'], 2)) . '"'
                    . ' data-unit="' . ($oi['pay_type'] === 'coin' ? '金币' : '元') . '"'
                    . ' data-buytype="' . ($oi['pay_type'] === 'coin' ? '金币支付' : '现金购买') . '"'
                    . ' data-pay="' . xm_text($pay) . '"'
                    . ' data-status="' . xm_text($slb) . '"'
                    . ' data-addr="' . xm_text($adr) . '"'
                    . ' data-express="' . xm_text($exp) . '"'
                    . ' data-virtual="' . ($isV ? '1' : '0') . '"'
                    . ' data-dl-url="' . xm_text($du) . '"'
                    . ' data-dl-code="' . xm_text($dc) . '"'
                    . ' data-dl-link="' . xm_text($dl) . '"';
                $channel = ($oi['pay_type'] === 'cash' && (string)($oi['pay_driver'] ?? '') !== ''
                    && isset(PayFactory::channelLabels()[$oi['pay_driver']]))
                    ? PayFactory::channelLabels()[$oi['pay_driver']] : '';
                $orderVM[] = array('o' => $oi, 'g' => $g, 'virtual' => $isV, 'pay' => $pay,
                    'scl' => $scl, 'stx' => $stx, 'amt' => $amt, 'img' => $img,
                    'addr' => $adr, 'paytype' => $oi['pay_type'], 'channel' => $channel,
                    'attrs' => $attrs, 'reviewed' => !empty($reviewMap[(int)$oi['id']]));
            endforeach;
            ?>
            <div class="uc-orders-wrap" id="ucOrdersWrap" data-view="list">
            <!-- ══ 视图一：列表（仿管理员后台订单表格，订单号前带小缩略图、内容并排）══ -->
            <div class="uc-view-pane uc-view-pane--list">
                <div class="uc-order-table-wrap">
                    <table class="uc-order-table">
                        <tr>
                            <th>商品图</th><th>订单号</th><th>下单用户</th><th>商品</th>
                            <th>收货地址</th><th>金额</th><th>支付</th><th>状态</th>
                            <th>下单时间</th><th>操作</th>
                        </tr>
                        <?php foreach ($orderVM as $v): ?>
                        <tr>
                            <td class="uc-ot-thumb"><img src="<?php echo xm_text($v['img']); ?>" alt="" title="<?php echo xm_text($v['o']['goods_title']); ?>" /></td>
                            <td class="uc-ot-no"><span class="uc-order-no uc-order-no--<?php echo $v['virtual'] ? 'virtual' : 'physical'; ?>" title="<?php echo $v['virtual'] ? '虚拟商品订单' : '实物商品订单'; ?>"><?php echo xm_text($v['o']['order_no']); ?></span></td>
                            <td class="uc-ot-user"><?php echo xm_text($selfName); ?></td>
                            <td class="uc-ot-goods">
                                <?php echo xm_text(xm_cut($v['o']['goods_title'], 22)); ?>
                                <span class="uc-order-kind uc-order-kind--<?php echo $v['virtual'] ? 'virtual' : 'physical'; ?>"><?php echo $v['virtual'] ? '虚拟' : '实物'; ?></span>
                                <?php if ((float)($v['o']['coupon_amount'] ?? 0) > 0): ?>
                                    <span class="uc-ot-coupon">券抵 <?php echo xm_text(number_format((float)$v['o']['coupon_amount'], 2)); ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="uc-ot-addr"><span title="<?php echo xm_text($v['addr']); ?>"><?php echo xm_text($v['addr']); ?></span></td>
                            <td class="uc-ot-amount"><strong><?php echo xm_text(number_format((float)$v['o']['amount'], 2)); ?></strong> <?php echo $v['paytype'] === 'coin' ? '金币' : '元'; ?></td>
                            <td class="uc-ot-pay">
                                <span class="uc-ot-badge uc-ot-badge--<?php echo $v['paytype'] === 'coin' ? 'brand' : 'info'; ?>"><?php echo $v['paytype'] === 'coin' ? '金币' : '现金'; ?></span>
                                <?php if ($v['channel'] !== ''): ?><span class="uc-ot-channel"><?php echo xm_text($v['channel']); ?></span><?php endif; ?>
                            </td>
                            <td><span class="uc-order-status uc-order-status--<?php echo $v['scl']; ?>"><?php echo $v['stx']; ?></span>
                                <?php if (!$v['virtual'] && $v['o']['status'] === 'shipped' && (string)($v['o']['express_no'] ?? '') !== ''): ?>
                                    <span class="uc-ot-channel" title="发货货单号"><?php echo xm_text($v['o']['express_no']); ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="uc-ot-time"><?php echo xm_text($v['o']['created_at']); ?></td>
                            <td class="uc-ot-ops">
                                <?php if ($v['g']): ?>
                                    <?php if ($v['o']['status'] === 'pending'): ?>
                                        <a href="../pay.php?code=<?php echo urlencode((string)$v['g']['new_code']); ?>">去支付</a>
                                    <?php else: ?>
                                        <a href="../goods.php?code=<?php echo urlencode((string)$v['g']['new_code']); ?>">商品</a>
                                    <?php endif; ?>
                                <?php endif; ?>
                                <button type="button" class="uc-order-detail-open uc-ot-detail" <?php echo $v['attrs']; ?>>📋 购买详情</button>
                                <?php if (in_array($v['o']['status'], array('paid', 'shipped'), true)): ?>
                                    <?php if ($v['reviewed']): ?>
                                        <span class="uc-ot-done">已评价</span>
                                    <?php else: ?>
                                        <a class="uc-ot-review" href="review.php?order=<?php echo (int)$v['o']['id']; ?>">写评价</a>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </table>
                </div>
            </div>
            <!-- ══ 视图二：纵向卡片 ══ -->
            <div class="uc-view-pane uc-view-pane--card">
            <div class="uc-order-list">
                <?php foreach ($orders as $o):
                    $g = GoodsRepository::fetchById($o['goods_id']);
                    $isVirtual   = ($o['goods_type'] ?? '') === 'virtual';
                    $payLabel    = $o['pay_type'] === 'coin'
                        ? '金币支付'
                        : (PayFactory::channelLabels()[(string)($o['pay_driver'] ?? '')] ?? '现金支付');
                    $created     = (string)$o['created_at'];
                    $addrText    = $isVirtual
                        ? '虚拟商品，无需收货地址'
                        : ((string)($o['address_snapshot'] ?? '') !== '' ? (string)$o['address_snapshot'] : '未填写收货地址');
                    $expressText = $isVirtual
                        ? '虚拟商品（支付成功后统一默认发货）'
                        : ((string)($o['express_no'] ?? '') !== '' ? (string)$o['express_no'] : '尚未发货');
                    $statusLabel = $o['status'] === 'pending' ? '待付款' : ($o['status'] === 'paid' ? '已付款' : '已发货');
                    $statusCls   = $o['status'] === 'paid' ? 'paid' : ($o['status'] === 'shipped' ? 'shipped' : 'pending');
                    $statusTx    = $o['status'] === 'paid' ? '✅ 已付款' : ($o['status'] === 'shipped' ? '🚚 已发货' : '⏳ 待付款');
                    $amountTx    = ($o['pay_type'] === 'coin' ? '' : '¥ ') . number_format((float)$o['amount'], 2) . ($o['pay_type'] === 'coin' ? ' 金币' : ' 元');
                    $imgRaw      = xm_image_url((string)($g['new_showpic'] ?? ''), 'img/', $isVirtual ? '📦' : '🛍️', '#FFF1E6');
                    $imgSrc      = strpos($imgRaw, 'data:') === 0 ? $imgRaw : '../' . $imgRaw;
                    $dlUrl  = ($isVirtual && !empty($g['xm_download_url'])) ? (string)$g['xm_download_url'] : '';
                    $dlCode = $dlUrl !== '' ? (string)($g['xm_download_code'] ?? '') : '';
                    $dlLink = $dlUrl !== '' ? '../download.php?code=' . urlencode((string)$g['new_code']) : '';
                    ?>
                    <article class="uc-order-card">
                        <div class="uc-order-card__head">
                            <div class="uc-order-thumb"><img src="<?php echo xm_text($imgSrc); ?>" alt="" /></div>
                            <div class="uc-order-card__titlebox">
                                <h3 class="uc-order-card__title"><?php echo xm_text($o['goods_title']); ?></h3>
                                <div class="uc-order-card__tags">
                                    <span class="uc-order-no uc-order-no--<?php echo $isVirtual ? 'virtual' : 'physical'; ?>" title="<?php echo $isVirtual ? '虚拟商品订单' : '实物商品订单'; ?>"><?php echo xm_text($o['order_no']); ?></span>
                                    <span class="uc-order-kind uc-order-kind--<?php echo $isVirtual ? 'virtual' : 'physical'; ?>"><?php echo $isVirtual ? '虚拟' : '实物'; ?></span>
                                </div>
                            </div>
                            <span class="uc-order-status uc-order-status--<?php echo $statusCls; ?>"><?php echo $statusTx; ?></span>
                        </div>
                        <div class="uc-order-card__body">
                            <div class="uc-order-amount"><?php echo xm_text($amountTx); ?></div>
                            <?php if ((float)($o['coupon_amount'] ?? 0) > 0): ?>
                                <span class="uc-order-coupon">券抵 <?php echo xm_text(number_format((float)$o['coupon_amount'], 2)); ?></span>
                            <?php endif; ?>
                            <div class="uc-order-meta">
                                <span>🧾 支付方式：<?php echo xm_text($payLabel); ?></span>
                                <span>🕒 下单时间：<?php echo xm_text($o['created_at']); ?></span>
                                <?php if (!$isVirtual && $o['status'] === 'shipped' && (string)($o['express_no'] ?? '') !== ''): ?>
                                    <span>🚚 货单号：<?php echo xm_text($o['express_no']); ?></span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="uc-order-card__ops">
                            <?php if ($g): ?>
                                <?php if ($o['status'] === 'pending'): ?>
                                    <a class="uc-op uc-op--primary" href="../pay.php?code=<?php echo urlencode((string)$g['new_code']); ?>">去支付</a>
                                <?php else: ?>
                                    <a class="uc-op" href="../goods.php?code=<?php echo urlencode((string)$g['new_code']); ?>">商品</a>
                                <?php endif; ?>
                                <button type="button" class="uc-order-detail-open uc-op uc-op--detail"
                                        data-no="<?php echo xm_text($o['order_no']); ?>"
                                        data-goods="<?php echo xm_text($o['goods_title']); ?>"
                                        data-date="<?php echo xm_text(substr($created, 0, 10)); ?>"
                                        data-time="<?php echo xm_text(substr($created, 11, 8)); ?>"
                                        data-amount="<?php echo xm_text(number_format((float)$o['amount'], 2)); ?>"
                                        data-unit="<?php echo $o['pay_type'] === 'coin' ? '金币' : '元'; ?>"
                                        data-buytype="<?php echo $o['pay_type'] === 'coin' ? '金币支付' : '现金购买'; ?>"
                                        data-pay="<?php echo xm_text($payLabel); ?>"
                                        data-status="<?php echo xm_text($statusLabel); ?>"
                                        data-addr="<?php echo xm_text($addrText); ?>"
                                        data-express="<?php echo xm_text($expressText); ?>"
                                        data-virtual="<?php echo $isVirtual ? '1' : '0'; ?>"
                                        data-dl-url="<?php echo xm_text($dlUrl); ?>"
                                        data-dl-code="<?php echo xm_text($dlCode); ?>"
                                        data-dl-link="<?php echo xm_text($dlLink); ?>">📋 购买详情</button>
                                <?php if (in_array($o['status'], array('paid', 'shipped'), true)): ?>
                                    <?php if (!empty($reviewMap[(int)$o['id']])): ?>
                                        <span class="uc-op uc-op--done">已评价</span>
                                    <?php else: ?>
                                        <a class="uc-op uc-op--review" href="review.php?order=<?php echo (int)$o['id']; ?>">写评价</a>
                                    <?php endif; ?>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
            </div><!-- /.uc-view-pane--card -->
            </div><!-- /.uc-orders-wrap -->

            <!-- 已购买列表：购买详情弹窗（含虚拟商品下载信息，与管理端购买详情口径一致） -->
            <div class="xm-modal-mask" id="ucOrderDetailModal" hidden>
                <div class="xm-modal uc-detail-modal">
                    <div class="xm-modal-head">
                        <strong>购买详情</strong>
                        <button type="button" class="xm-modal-close" data-close>&times;</button>
                    </div>
                    <div class="xm-modal-body">
                        <p class="uc-detail-no">订单号：<span id="ucOdNo"></span></p>
                        <table class="uc-detail-table">
                            <tr><th>商品</th><td id="ucOdGoods"></td></tr>
                            <tr><th>购买日期</th><td id="ucOdDate"></td></tr>
                            <tr><th>购买时间</th><td id="ucOdTime"></td></tr>
                            <tr><th>费用</th><td id="ucOdAmount"></td></tr>
                            <tr><th>购买方式</th><td id="ucOdBuyType"></td></tr>
                            <tr><th>支付方式</th><td id="ucOdPay"></td></tr>
                            <tr><th>订单状态</th><td id="ucOdStatus"></td></tr>
                            <tr><th>默认收货地址</th><td id="ucOdAddr"></td></tr>
                            <tr><th>发货货单号</th><td id="ucOdExpress"></td></tr>
                        </table>
                        <div class="uc-detail-dl" id="ucOdDlBox" hidden>
                            <p class="uc-dl-sectitle">下载信息</p>
                            <p class="uc-dl-link" id="ucDlUrl"></p>
                            <a class="uc-dl-btn" id="ucDlNow" href="#" target="_blank" rel="noopener">立即下载</a>
                            <p class="uc-dl-code" id="ucDlCodeRow">提取码：<em id="ucDlCode"></em>
                                <button type="button" id="ucDlCopy">复制</button></p>
                            <ol class="uc-dl-rules">
                                <?php foreach ((array)($xm_goods_cfg['download_rules'] ?? array()) as $rule): ?>
                                    <li><?php echo xm_text($rule); ?></li>
                                <?php endforeach; ?>
                            </ol>
                            <p class="uc-dl-thanks">感谢社区们的理解与配合，一起维护资源的有效性</p>
                        </div>
                    </div>
                    <div class="xm-modal-foot">
                        <button type="button" class="uc-btn-ghost" data-close>关闭</button>
                    </div>
                </div>
            </div>
        <?php endif; ?>

    <?php elseif ($tab === 'coupon'): ?>
        <h2>优惠券<small>可领 <?php echo count($claimableCoupons); ?> 张 · 我的 <?php echo count($myCoupons); ?> 张</small></h2>
        <?php if ($couponMsg !== ''): ?>
            <div class="uc-msg <?php echo $couponOk ? 'uc-msg--ok' : 'uc-msg--err'; ?>"><?php echo xm_text($couponMsg); ?></div>
        <?php endif; ?>

        <?php /* ---- 可领取 ---- */ ?>
        <?php if (empty($claimableCoupons) && empty($myCoupons)): ?>
            <div class="uc-empty"><i>🎫</i>暂无可领的优惠券，有活动时这里会第一时间出现</div>
        <?php endif; ?>

        <?php if (!empty($claimableCoupons)): ?>
            <h3 class="uc-block-title">可领取</h3>
            <div class="cp-grid">
                <?php foreach ($claimableCoupons as $c): ?>
                    <div class="cp-card cp-card--claim">
                        <div class="cp-card-main">
                            <span class="cp-card-amt"><em>¥</em><?php echo number_format((float)$c['amount'], 2); ?></span>
                            <span class="cp-card-cond"><?php echo (float)$c['min_spend'] > 0 ? '满 ' . number_format((float)$c['min_spend'], 2) . ' 可用' : '无门槛'; ?></span>
                        </div>
                        <div class="cp-card-side">
                            <p class="cp-card-title"><?php echo xm_text($c['title']); ?></p>
                            <p class="cp-card-meta">
                                <?php echo !empty($c['valid_until']) ? xm_text(date('Y-m-d', strtotime($c['valid_until']))) . ' 前有效' : '长期有效'; ?>
                                · <?php echo (int)$c['total_count'] > 0 ? '余 ' . max(0, (int)$c['total_count'] - (int)$c['received_count']) . ' 张' : '不限量'; ?>
                            </p>
                            <form method="post" action="index.php?tab=coupon">
                                <?php echo xm_csrf_field(); ?>
                                <input type="hidden" name="claim_coupon" value="1" />
                                <input type="hidden" name="coupon_id" value="<?php echo (int)$c['id']; ?>" />
                                <button type="submit" class="cp-btn">立即领取</button>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php /* ---- 我的券 ---- */ ?>
        <?php if (!empty($myCoupons)): ?>
            <h3 class="uc-block-title">我的优惠券</h3>
            <div class="cp-grid">
                <?php foreach ($myCoupons as $ci):
                    $used = $ci['status'] === 'used';
                    $expired = !$used && !empty($ci['valid_until']) && strtotime((string)$ci['valid_until']) <= time();
                ?>
                    <div class="cp-card<?php echo $used || $expired ? ' cp-card--gray' : ''; ?>">
                        <div class="cp-card-main">
                            <span class="cp-card-amt"><em>¥</em><?php echo number_format((float)$ci['amount'], 2); ?></span>
                            <span class="cp-card-cond"><?php echo (float)$ci['min_spend'] > 0 ? '满 ' . number_format((float)$ci['min_spend'], 2) . ' 可用' : '无门槛'; ?></span>
                        </div>
                        <div class="cp-card-side">
                            <p class="cp-card-title"><?php echo xm_text($ci['title']); ?></p>
                            <p class="cp-card-meta">
                                <?php if ($used): ?>
                                    已使用<?php echo $ci['order_no'] !== '' ? '（订单 ' . xm_text(xm_cut($ci['order_no'], 14)) . '）' : ''; ?>
                                <?php elseif ($expired): ?>
                                    已过期
                                <?php else: ?>
                                    <?php echo !empty($ci['valid_until']) ? xm_text(date('Y-m-d', strtotime($ci['valid_until']))) . ' 前有效' : '长期有效'; ?>
                                <?php endif; ?>
                            </p>
                            <?php if (!$used && !$expired): ?>
                                <p class="cp-card-tip">购买商品时在收银台/支付弹窗使用</p>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

    <?php elseif ($tab === 'account'): ?>
        <h2>账户信息</h2>
        <?php if ($rechargeMsg !== ''): ?>
            <div class="uc-msg <?php echo $rechargeOk ? 'uc-msg--ok' : 'uc-msg--err'; ?>"><?php echo xm_text($rechargeMsg); ?></div>
        <?php endif; ?>

        <div class="uc-coins">
            <strong><?php echo xm_text(number_format((float)$user['coins'], 2)); ?></strong>
            <span>金币</span>
        </div>

        <?php if ($noPayChannel): ?>
            <div class="uc-msg uc-msg--err">本站暂未开通在线充值渠道，演示充值也已关闭。如需充值请联系客服。</div>
        <?php endif; ?>

        <?php if (!$demoRecharge && !$noPayChannel): ?>
        <?php /* ---- 在线充值：微信 / 支付宝 二选一（POST 到 pay/recharge.php 建单 → 统一收银台） ---- */ ?>
        <form method="post" action="../pay/recharge.php" class="uc-recharge-row uc-recharge-online">
            <?php echo xm_csrf_field(); ?>
            <input type="number" name="amount" min="1" max="100000" step="1" value="50" required />
            <?php if ($rechargeBrands['wechat'] !== ''): ?>
                <button type="submit" name="channel" value="wechat" class="uc-pay-btn uc-pay-btn--wechat">微信充值</button>
            <?php endif; ?>
            <?php if ($rechargeBrands['alipay'] !== ''): ?>
                <button type="submit" name="channel" value="alipay" class="uc-pay-btn uc-pay-btn--alipay">支付宝充值</button>
            <?php endif; ?>
        </form>
        <?php endif; ?>

        <?php if ($demoRecharge): ?>
        <?php /* ---- 演示充值：没有任何真实渠道配置时的兜底（本地测试用） ---- */ ?>
        <form method="post" class="uc-recharge-row">
            <?php echo xm_csrf_field(); ?>
            <input type="hidden" name="demo_recharge" value="1" />
            <input type="number" name="amount" min="1" max="100000" step="1" value="50" required />
            <button type="submit">演示充值（立即到账）</button>
        </form>
        <?php endif; ?>

        <p class="uc-msg" style="background:#FAFBFD;color:#8A99A8">
            1 金币 = 1 元人民币，充值实时到账（微信个人收款码模式由管理员核实后到账）。</p>

        <h3 class="uc-block-title">金币流水</h3>
        <?php
        /* 充值单 + 管理员调整（adjust）+ 红包到账（gift）都在 xm_recharge 里，
           这里一起列出来，用户能自己核对每一笔金币的来源 */
        $records = array();
        $res = mysqli_query($connect, "select * from `xm_recharge` where `user_id`={$uid} order by `id` desc limit 50");
        while ($row = mysqli_fetch_assoc($res)) { $records[] = $row; }
        ?>
        <?php if (empty($records)): ?>
            <div class="uc-empty"><i>🧾</i>暂无金币记录</div>
        <?php else: ?>
            <table class="uc-table">
                <tr><th>流水号</th><th>支付金额</th><th>金币变动</th><th>来源 / 状态</th><th>时间</th></tr>
                <?php foreach ($records as $r):
                    $isGift   = $r['status'] === 'gift';
                    $isAdjust = $r['status'] === 'adjust';
                    $coins    = (float)$r['coins'];
                ?>
                    <tr>
                        <td><?php echo xm_text($r['trade_no']); ?></td>
                        <td><?php echo (float)$r['amount'] > 0 ? '¥ ' . xm_text(number_format((float)$r['amount'], 2)) : '<span class="uc-muted">—</span>'; ?></td>
                        <td>
                            <?php
                            /* 管理员扣减是负数，显示成 -20 而不是"-20 金币" */
                            $signed = ($coins > 0 ? '+' : '') . number_format($coins, 2);
                            echo '<strong style="color:' . ($coins < 0 ? '#1A7F37' : '#FF5000') . '">' . xm_text($signed) . '</strong> 金币';
                            ?>
                        </td>
                        <td class="uc-status"><?php
                            /* 状态：pending=待付款 / claimed=已申明待核实 / paid=已到账
                                     gift=红包到账 / adjust=管理员调整 */
                            if ($isGift) {
                                echo '🧧 红包到账';
                            } elseif ($isAdjust) {
                                echo '🎁 管理员调整';
                            } elseif ($r['status'] === 'paid') {
                                echo ($r['pay_driver'] ?? '') === 'demo' ? '✅ 已到账（演示）' : '✅ 已到账';
                            } elseif ($r['status'] === 'claimed') {
                                echo '🕓 已申明付款，待核实';
                            } else {
                                echo '⏳ <a href="../pay/cashier.php?no=' . urlencode($r['trade_no']) . '">继续支付</a>';
                            }
                        ?></td>
                        <td><?php echo xm_text($r['created_at']); ?></td>
                    </tr>
                <?php endforeach; ?>
            </table>
        <?php endif; ?>

    <?php elseif ($tab === 'profile'): ?>
        <h2>个人信息</h2>
        <div class="uc-form">
            <div class="uc-avatar-line">
                <img src="<?php echo $avatarUrl; ?>" alt="头像" />
                <div>
                    <p style="margin:0 0 4px;font-size:15px;color:#1E2A3A"><?php echo xm_text($user['nickname']); ?></p>
                    <a href="avatar.php">修改头像 →</a>
                </div>
            </div>
            <p class="uc-msg" style="background:#FAFBFD;color:#8A99A8">
                网名与密码的修改在 <a href="profile.php" style="color:#FF5000">个人信息页</a> 进行。</p>
        </div>
    <?php endif; ?>
    </main>
</div>

<!-- ═══ 取消收藏确认弹窗（防止误点） ═══ -->
<div class="xm-modal-mask" id="unfavMask" hidden>
    <div class="xm-modal">
        <button type="button" class="xm-modal-close" id="unfavClose" aria-label="关闭">×</button>
        <p class="unfav-icon">💔</p>
        <p class="unfav-text">确定要取消收藏该商品吗？</p>
        <p class="unfav-sub">取消后如需再次收藏，可到商品详情页重新点击收藏。</p>
        <div class="unfav-btns">
            <button type="button" class="unfav-btn unfav-btn--ghost" id="unfavCancel">再想想</button>
            <button type="button" class="unfav-btn unfav-btn--danger" id="unfavConfirm">确认取消</button>
        </div>
    </div>
</div>

<script>
/* ═══ 取消收藏：两步确认流程 ═══
   1. 点击「取消收藏」→ 弹出确认弹窗（不直接请求）
   2. 「确认取消」→ 调 ajax 删除并移除卡片；「再想想」/ 右上角 × → 关闭弹窗 */
(function () {
    var mask = document.getElementById('unfavMask');
    var pendingId = null; /* 当前等待确认的收藏 goods_id */

    function openMask(id) {
        pendingId = id;
        mask.hidden = false;
    }
    function closeMask() {
        pendingId = null;
        mask.hidden = true;
    }

    /* 第一步：点击卡片上的「取消收藏」按钮 → 弹窗 */
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('.uc-unfav-btn');
        if (btn) { openMask(btn.dataset.id); }
    });

    /* 第二步：确认 → 真正请求取消收藏 */
    document.getElementById('unfavConfirm').addEventListener('click', function () {
        if (!pendingId) { closeMask(); return; }
        var fd = new FormData();
        fd.append('goods_id', pendingId);
        /* CSRF 令牌：由公共头部输出（user/index.php 属子目录，token 仍取当前 session） */
        if (window.XM_CSRF) { fd.append('_csrf', window.XM_CSRF); }
        fetch('ajax_favorite.php', { method: 'POST', body: fd })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (d.ok) {
                    /* 找到对应卡片，淡出移除 */
                    var btn = document.querySelector('.uc-unfav-btn[data-id="' + pendingId + '"]');
                    if (btn) {
                        var card = btn.closest('.uc-fav-card');
                        card.style.opacity = '0';
                        setTimeout(function () { card.remove(); }, 200);
                    }
                    closeMask();
                } else {
                    alert(d.msg || '操作失败');
                    closeMask();
                }
            })
            .catch(function () { closeMask(); });
    });

    /* 取消 / 关闭 */
    document.getElementById('unfavCancel').addEventListener('click', closeMask);
    document.getElementById('unfavClose').addEventListener('click', closeMask);
    /* 点击遮罩空白处关闭 */
    mask.addEventListener('click', function (e) { if (e.target === mask) { closeMask(); } });
})();
</script>
<script>
/* 已购买订单：列表 / 纵向 两种展示方式切换，偏好存 localStorage */
(function () {
    var wrap = document.getElementById('ucOrdersWrap');
    if (!wrap) return;
    var KEY = 'xm_order_view';
    var btns = Array.prototype.slice.call(document.querySelectorAll('.uc-view-btn'));
    function apply(view) {
        wrap.setAttribute('data-view', view);
        btns.forEach(function (b) { b.classList.toggle('is-active', b.getAttribute('data-view') === view); });
    }
    var saved = 'list';
    try { saved = localStorage.getItem(KEY) || 'list'; } catch (e) {}
    if (saved !== 'list' && saved !== 'card') saved = 'list';
    apply(saved);
    btns.forEach(function (b) {
        b.addEventListener('click', function () {
            var v = b.getAttribute('data-view');
            apply(v);
            try { localStorage.setItem(KEY, v); } catch (e) {}
        });
    });
})();
</script>
<script>
/* 已购买列表「购买详情」弹窗：购买信息 + 虚拟商品下载信息 */
(function () {
    var mask = document.getElementById('ucOrderDetailModal');
    if (!mask) return;
    var map = {
        no: 'ucOdNo', goods: 'ucOdGoods', date: 'ucOdDate', time: 'ucOdTime',
        amount: 'ucOdAmount', buytype: 'ucOdBuyType', pay: 'ucOdPay',
        status: 'ucOdStatus', addr: 'ucOdAddr', express: 'ucOdExpress'
    };
    var dlBox = document.getElementById('ucOdDlBox');
    var urlBox = document.getElementById('ucDlUrl');
    var nowBtn = document.getElementById('ucDlNow');
    var codeRow = document.getElementById('ucDlCodeRow');
    var codeBox = document.getElementById('ucDlCode');
    var copyBtn = document.getElementById('ucDlCopy');

    function close() { mask.hidden = true; }
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('.uc-order-detail-open');
        if (!btn) return;
        Object.keys(map).forEach(function (k) {
            var el = document.getElementById(map[k]);
            if (el) el.textContent = btn.dataset[k] || '';
        });
        var amt = document.getElementById('ucOdAmount');
        if (amt) amt.textContent = (btn.dataset.unit === '金币' ? '' : '¥ ') + (btn.dataset.amount || '0.00') + ' ' + (btn.dataset.unit || '元');
        var url = btn.dataset.dlUrl || '';
        if (dlBox) dlBox.hidden = !url;
        if (url) {
            urlBox.textContent = url;
            nowBtn.href = btn.dataset.dlLink || '#';
            var code = btn.dataset.dlCode || '';
            codeBox.textContent = code;
            codeRow.style.display = code ? '' : 'none';
            copyBtn.dataset.copy = code;
        }
        mask.hidden = false;
    });
    mask.querySelectorAll('[data-close]').forEach(function (b) { b.addEventListener('click', close); });
    mask.addEventListener('click', function (e) { if (e.target === mask) close(); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(); });
    copyBtn.addEventListener('click', function () {
        var v = copyBtn.dataset.copy || '';
        if (!v) return;
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(v).then(function () { copyBtn.textContent = '已复制'; });
        } else {
            copyBtn.textContent = '请手动复制';
        }
        setTimeout(function () { copyBtn.textContent = '复制'; }, 1800);
    });
})();
</script>
<?php xm_render_footer(); ?>
<script src="../js/index.js"></script>
