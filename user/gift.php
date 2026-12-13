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
 *  user/gift.php —— 我的红包（领取管理员发放的金币）
 * ----------------------------------------------------------------------------
 *  功能：
 *    · 上方：待领取红包卡片（金额 / 说明 / 有效期倒计时），点「立即领取」到账
 *    · 下方：领取记录（已领取 / 已过期），含发放批次号与说明
 *  数据层：inc/RedPacketRepository.php（领取在一个事务里完成：改明细 → 批次计数
 *          → 加金币 → 写 xm_recharge 流水，重复点击只会成功一次）
 * ============================================================================
 */
require_once __DIR__ . '/../inc/bootstrap.php';
UserRepository::startSession();

$user = UserRepository::currentUser();
if (!$user) {
    header('Location: login.php?back=' . urlencode('gift.php'));
    exit;
}
$uid = (int)$user['id'];

$msg     = '';
$msgType = 'ok';

/* ---------------------------------------------------------------------------
 * 一、领取红包
 * ------------------------------------------------------------------------- */
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && ($_POST['action'] ?? '') === 'gift_claim') {
    if (!xm_csrf_check()) {
        $msg = '页面已过期，请刷新后重试（安全校验未通过）';
        $msgType = 'err';
    } else {
        $itemId = (int)($_POST['item_id'] ?? 0);
        list($ok, $err, $coins) = RedPacketRepository::claim($uid, $itemId);
        if ($ok) {
            header('Location: gift.php?ok=' . urlencode(number_format($coins, 2)));
            exit;
        }
        $msg = $err;
        $msgType = 'err';
    }
}

if ($msg === '' && isset($_GET['ok'])) {
    $msg = '领取成功，' . (float)$_GET['ok'] . ' 金币已到账，可在「账户信息 → 金币流水」查看。';
}

/* ---------------------------------------------------------------------------
 * 二、数据
 * ------------------------------------------------------------------------- */
$available = RedPacketRepository::userAvailable($uid);
$history   = RedPacketRepository::userHistory($uid);
$user      = UserRepository::currentUser();   /* 领取后余额变了，重新取一次 */

/* 侧边栏角标 */
$ucUser   = $user;
$ucTab    = 'gift';
$ucBadges = array(
    'fav'  => count(UserRepository::favoriteIds($uid)),
    'chat' => ChatRepository::userUnreadCount($uid),
    'gift' => count($available),
);

/** 有效期文案 */
function gift_expire_text($expireAt)
{
    if (empty($expireAt)) {
        return '永久有效';
    }
    $ts = strtotime($expireAt);
    if (!$ts) {
        return '有效期：' . $expireAt;
    }
    $left = $ts - time();
    if ($left <= 0) {
        return '已过期';
    }
    $days = (int)floor($left / 86400);
    $hour = (int)floor(($left % 86400) / 3600);
    $tip  = $days > 0 ? $days . ' 天后截止' : ($hour > 0 ? $hour . ' 小时后截止' : '即将截止');
    return date('Y-m-d H:i', $ts) . ' 截止（' . $tip . '）';
}
?>
<link href="../css/index.css" rel="stylesheet" type="text/css" />
<link href="../css/user.css" rel="stylesheet" type="text/css" />
<link href="../css/user-center.css" rel="stylesheet" type="text/css" />
<?php $xm_prefix = '../'; xm_render_header(CategoryRepository::fetchMenuTree()); ?>

<div class="uc-wrap">
    <?php require __DIR__ . '/_side.php'; ?>

    <main class="uc-main">
        <h2>我的红包<small><?php echo count($available) > 0 ? '有 ' . count($available) . ' 个红包待领取' : '暂无待领取红包'; ?></small></h2>

        <?php if ($msg !== ''): ?>
            <div class="uc-msg <?php echo $msgType === 'ok' ? 'uc-msg--ok' : 'uc-msg--err'; ?>"><?php echo xm_text($msg); ?></div>
        <?php endif; ?>

        <div class="uc-coins">
            <strong><?php echo xm_text(number_format((float)$user['coins'], 2)); ?></strong>
            <span>金币余额</span>
            <a class="uc-recharge-btn" href="index.php?tab=account" style="text-decoration:none">去充值</a>
        </div>

        <!-- ══════════ 待领取 ══════════ -->
        <?php if (empty($available)): ?>
            <div class="uc-empty"><i>🧧</i>暂时没有可领取的红包<br><small>管理员发放后会出现在这里，并显示红色数字提醒</small></div>
        <?php else: ?>
            <div class="uc-gift-grid">
                <?php foreach ($available as $g): ?>
                    <div class="uc-gift-card">
                        <div class="uc-gift-top">
                            <span class="uc-gift-icon">🧧</span>
                            <div class="uc-gift-coins">
                                <strong><?php echo xm_text(number_format((float)$g['coins'], 2)); ?></strong>
                                <span>金币</span>
                            </div>
                        </div>
                        <h3><?php echo xm_text($g['title'] !== '' ? $g['title'] : '西美市集红包'); ?></h3>
                        <?php if ($g['note'] !== ''): ?>
                            <p class="uc-gift-note"><?php echo xm_text($g['note']); ?></p>
                        <?php endif; ?>
                        <p class="uc-gift-expire">⏰ <?php echo xm_text(gift_expire_text($g['expire_at'])); ?></p>
                        <form method="post" onsubmit="return confirm('确认领取 <?php echo xm_text(number_format((float)$g['coins'], 2)); ?> 金币？领取后立即到账。');">
                            <?php echo xm_csrf_field(); ?>
                            <input type="hidden" name="action" value="gift_claim" />
                            <input type="hidden" name="item_id" value="<?php echo (int)$g['id']; ?>" />
                            <button type="submit" class="uc-gift-btn">立即领取</button>
                        </form>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <!-- ══════════ 领取记录 ══════════ -->
        <h3 class="uc-block-title">领取记录</h3>
        <?php if (empty($history)): ?>
            <div class="uc-empty"><i>🧾</i>还没有红包记录</div>
        <?php else: ?>
            <table class="uc-table">
                <tr><th>红包</th><th>金额</th><th>状态</th><th>发放说明</th><th>领取 / 到期时间</th></tr>
                <?php foreach ($history as $h):
                    $claimed = $h['status'] === 'claimed';
                ?>
                    <tr>
                        <td>
                            <?php echo xm_text($h['title'] !== '' ? $h['title'] : '红包'); ?>
                            <div class="uc-muted" style="font-size:11.5px"><?php echo xm_text($h['batch_no']); ?></div>
                        </td>
                        <td><strong style="color:#FF5000"><?php echo xm_text(number_format((float)$h['coins'], 2)); ?></strong> 金币</td>
                        <td class="uc-status"><?php echo $claimed ? '✅ 已领取' : '⏰ 已过期'; ?></td>
                        <td class="uc-muted"><?php echo xm_text($h['note'] !== '' ? $h['note'] : '—'); ?></td>
                        <td>
                            <?php echo $claimed ? xm_text($h['claimed_at']) : xm_text(gift_expire_text($h['expire_at'])); ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </table>
        <?php endif; ?>
    </main>
</div>

<?php xm_render_footer(); ?>
