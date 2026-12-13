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
 *  user/_side.php —— 用户中心左侧导航（index.php / service.php / gift.php 共用）
 * ----------------------------------------------------------------------------
 *  使用前准备好三个变量（没准备也不会报错，角标显示 0）：
 *      $ucUser    当前登录用户（UserRepository::currentUser() 的返回值）
 *      $ucTab     当前所在 tab：fav | bought | pending | shipped | account |
 *                 gift | service | profile
 *      $ucBadges  角标数字：array('fav'=>, 'chat'=>, 'gift'=>)
 *
 *  ★ 红色数字角标只在该项有「新内容」时出现：
 *      chat  = 客服回复了但用户还没打开看
 *      gift  = 有还没领的红包
 *      fav   = 收藏数量（灰色角标，不是提醒）
 * ============================================================================
 */

if (!function_exists('uc_badge_html')) {
    /**
     * 角标 HTML
     * @param int  $n     数量，<=0 不输出
     * @param bool $alert true=红色提醒（新消息/待领取），false=灰色计数
     */
    function uc_badge_html($n, $alert = false)
    {
        $n = (int)$n;
        if ($n <= 0) {
            return '';
        }
        $text = $n > 99 ? '99+' : (string)$n;
        return '<span class="uc-badge' . ($alert ? ' uc-badge--dot' : '') . '">' . $text . '</span>';
    }
}

$ucTab    = isset($ucTab) ? $ucTab : '';
$ucUser   = isset($ucUser) ? $ucUser : null;
$ucBadges = isset($ucBadges) ? $ucBadges : array();
$ucBadges += array('fav' => 0, 'chat' => 0, 'gift' => 0, 'friends' => 0);

$ucAvatar = $ucUser ? UserRepository::avatarUrl($ucUser, '../') : '';
$ucName   = $ucUser ? xm_text($ucUser['nickname']) : '';
$ucMail   = $ucUser ? xm_text($ucUser['username']) : '';
?>
<aside class="uc-side">
    <div class="uc-side-head">
        <img src="<?php echo $ucAvatar; ?>" alt="头像" />
        <strong><?php echo $ucName; ?></strong>
        <span><?php echo $ucMail; ?></span>
    </div>
    <ul class="uc-nav">
        <li><a class="<?php echo $ucTab === 'fav' ? 'is-active' : ''; ?>" href="index.php?tab=fav">❤️ 我的收藏<?php echo uc_badge_html($ucBadges['fav']); ?></a></li>
        <li><a class="<?php echo $ucTab === 'bought' ? 'is-active' : ''; ?>" href="index.php?tab=bought">🛍️ 已购买</a></li>
        <li><a class="<?php echo $ucTab === 'pending' ? 'is-active' : ''; ?>" href="index.php?tab=pending">⏳ 待付款</a></li>
        <li><a class="<?php echo $ucTab === 'shipped' ? 'is-active' : ''; ?>" href="index.php?tab=shipped">🚚 已发货</a></li>
        <li><a class="<?php echo $ucTab === 'coupon' ? 'is-active' : ''; ?>" href="index.php?tab=coupon">🎫 优惠券<?php echo uc_badge_html($ucBadges['coupon'] ?? 0, true); ?></a></li>
        <li><a class="<?php echo $ucTab === 'gift' ? 'is-active' : ''; ?>" href="gift.php">🧧 我的红包<?php echo uc_badge_html($ucBadges['gift'], true); ?></a></li>
        <li><a class="<?php echo $ucTab === 'service' ? 'is-active' : ''; ?>" href="service.php">✉️ 消息中心<?php echo uc_badge_html($ucBadges['chat'], true); ?></a></li>
        <li><a class="<?php echo $ucTab === 'friends' ? 'is-active' : ''; ?>" href="friends.php">👥 市集好友<?php echo uc_badge_html($ucBadges['friends'], true); ?></a></li>
        <li><a class="<?php echo $ucTab === 'account' ? 'is-active' : ''; ?>" href="index.php?tab=account">🪙 账户信息</a></li>
        <li><a class="<?php echo $ucTab === 'profile' ? 'is-active' : ''; ?>" href="profile.php">👤 个人信息</a></li>
        <li><a class="<?php echo $ucTab === 'address' ? 'is-active' : ''; ?>" href="address.php">📍 收货地址</a></li>
        <li><a href="logout.php">🚪 退出登录</a></li>
    </ul>
</aside>
