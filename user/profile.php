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
 *  user/profile.php —— 个人信息（修改网名 / 修改密码 / 头像入口）
 * ============================================================================
 */
require_once __DIR__ . '/../inc/bootstrap.php';
UserRepository::startSession();

$user = UserRepository::currentUser();
if (!$user) {
    header('Location: login.php?back=profile.php');
    exit;
}

$uid = (int)$user['id'];
$msg = ''; $ok = false;

/* 修改网名 */
if (($_POST['action'] ?? '') === 'nickname') {
    /* CSRF：改资料属于写操作，必须带本站令牌 */
    if (!xm_csrf_check()) {
        $msg = '页面已过期，请刷新后重试（安全校验未通过）';
    } else {
        list($ok, $ret) = UserRepository::updateNickname($uid, $_POST['nickname'] ?? '');
        $msg = $ok ? '网名已更新' : $ret;
        if ($ok) $user = UserRepository::currentUser();
    }
}
/* 修改密码 */
elseif (($_POST['action'] ?? '') === 'password') {
    if (!xm_csrf_check()) {
        $msg = '页面已过期，请刷新后重试（安全校验未通过）';
    } else {
        list($ok, $ret) = UserRepository::changePassword($uid, $_POST['old_pass'] ?? '', $_POST['new_pass'] ?? '');
        $msg = $ok ? '密码已修改，下次登录请使用新密码' : $ret;
    }
}
?>
<link href="../css/index.css" rel="stylesheet" type="text/css" />
<link href="../css/user.css" rel="stylesheet" type="text/css" />
<link href="../css/user-center.css" rel="stylesheet" type="text/css" />
<?php $xm_prefix = '../'; xm_render_header(CategoryRepository::fetchMenuTree()); ?>

<div class="uc-wrap">
    <aside class="uc-side">
        <div class="uc-side-head">
            <img src="<?php echo UserRepository::avatarUrl($user, '../'); ?>" alt="头像" />
            <strong><?php echo xm_text($user['nickname']); ?></strong>
            <span><?php echo xm_text($user['username']); ?></span>
        </div>
        <ul class="uc-nav">
            <li><a href="index.php">← 返回用户后台</a></li>
        </ul>
    </aside>

    <main class="uc-main">
        <h2>个人信息</h2>
        <?php if ($msg !== ''): ?>
            <div class="uc-msg <?php echo $ok ? 'uc-msg--ok' : 'uc-msg--err'; ?>"><?php echo xm_text($msg); ?></div>
        <?php endif; ?>

        <div class="uc-form">
            <!-- 头像 -->
            <div class="uc-avatar-line">
                <img src="<?php echo UserRepository::avatarUrl($user, '../'); ?>" alt="头像" />
                <div>
                    <p style="margin:0 0 4px;font-size:15px;color:#1E2A3A"><?php echo xm_text($user['nickname']); ?></p>
                    <a href="avatar.php">修改头像 →</a>
                </div>
            </div>

            <!-- 账号信息（只读） -->
            <h3 class="uc-block-title">账号</h3>
            <p style="font-size:14px;color:#4A5A6A;margin:0 0 6px">登录邮箱：<?php echo xm_text($user['username']); ?></p>
            <p style="font-size:14px;color:#4A5A6A;margin:0 0 6px">性别：<?php echo xm_text($user['sex']); ?></p>
            <p style="font-size:14px;color:#4A5A6A;margin:0">注册日期：<?php echo xm_text($user['regs_date'] ?? ''); ?></p>
            <p style="font-size:14px;margin:14px 0 0">
                <a href="address.php" style="color:#FF5000;font-weight:600">📍 管理收货地址（最多 5 个）→</a>
            </p>

            <!-- 修改网名 -->
            <h3 class="uc-block-title">修改网名</h3>
            <form method="post">
                <?php echo xm_csrf_field(); ?>
                <input type="hidden" name="action" value="nickname" />
                <div class="user-field">
                    <input type="text" name="nickname" required maxlength="20"
                           value="<?php echo htmlspecialchars($user['nickname'], ENT_QUOTES, 'UTF-8'); ?>" />
                </div>
                <button type="submit" class="user-btn" style="max-width:200px">保存网名</button>
            </form>

            <!-- 修改密码 -->
            <h3 class="uc-block-title">修改密码</h3>
            <form method="post">
                <?php echo xm_csrf_field(); ?>
                <input type="hidden" name="action" value="password" />
                <div class="user-field">
                    <label>旧密码</label>
                    <input type="password" name="old_pass" required placeholder="请输入当前密码" />
                </div>
                <div class="user-field">
                    <label>新密码（至少 6 位）</label>
                    <input type="password" name="new_pass" required minlength="6" placeholder="请设置新密码" />
                </div>
                <button type="submit" class="user-btn" style="max-width:200px">修改密码</button>
            </form>
        </div>
    </main>
</div>
<?php xm_render_footer(); ?>
<script src="../js/index.js"></script>
