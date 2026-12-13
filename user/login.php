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
 *  user/login.php —— 用户登录（邮箱 + 密码 + 图形验证码）
 * ----------------------------------------------------------------------------
 *  防爆破：图形验证码 + 连续错 5 次锁 15 分钟（session 计数）
 *  登录成功跳 ?back= 指定的站内页面（默认用户后台 user/index.php）
 * ============================================================================
 */
require_once __DIR__ . '/../inc/bootstrap.php';
UserRepository::startSession();

if (UserRepository::currentUser()) {
    header('Location: index.php');
    exit;
}

$back = isset($_GET['back']) ? $_GET['back'] : '';
$err  = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    /* ⓪ CSRF：防止第三方页面借用户浏览器强制登录成攻击者账号（登录 CSRF） */
    if (!xm_csrf_check()) {
        xm_csrf_check(true);   /* 输出「页面已过期」并结束 */
    }
    /* ① 图形验证码（错一次就换新码，防重放） */
    list($cok, $cerr) = Captcha::check($_POST['captcha'] ?? '');
    if (!$cok) {
        $err = $cerr;
    } else {
        /* ② 连续失败锁定（服务器侧按 IP+账号计数，换浏览器也绕不过） */
        $loginName = trim((string)($_POST['username'] ?? ''));
        list($lock, $lockMsg) = UserRepository::loginLockCheck($loginName);
        if ($lock) {
            $err = $lockMsg;
        } else {
            list($ok, $ret) = UserRepository::login($loginName, $_POST['password'] ?? '');
            if ($ok) {
                UserRepository::loginFailClear($loginName);
                /* 只允许站内相对路径，防开放跳转。
                   ★ 原正则允许 //evil.com（协议相对 URL），会被浏览器当外站跳转；
                     现在额外拒绝以 // 开头和反斜杠的路径。 */
                $safeBack = 'index.php';
                if ($back !== '' && strpos($back, '//') !== 0 && strpos($back, '\\') === false
                    && preg_match('#^/?[\w.\-/]+(\?[\w=&%.-]*)?$#', $back)) {
                    $safeBack = $back;
                }
                header('Location: ' . $safeBack);
                exit;
            }
            UserRepository::loginFailAdd($loginName);
            $err = $ret . (UserRepository::loginFailCount() >= 5 ? '（连续错误 5 次，请 15 分钟后再试）' : '');
        }
    }
}
?>
<link href="../css/index.css" rel="stylesheet" type="text/css" />
<link href="../css/user.css" rel="stylesheet" type="text/css" />
<link href="../css/user-center.css" rel="stylesheet" type="text/css" />
<?php $xm_prefix = '../'; xm_render_header(CategoryRepository::fetchMenuTree()); ?>

<div class="user-wrap">
    <div class="user-card">
        <h1>登录西美市集</h1>
        <p class="user-sub">登录后可使用金币购买、收藏等服务</p>
        <?php if ($err !== ''): ?><div class="user-err"><?php echo xm_text($err); ?></div><?php endif; ?>
        <form method="post">
            <?php echo xm_csrf_field(); ?>
            <div class="user-field">
                <label>邮箱账号</label>
                <input type="text" name="username" required placeholder="you@example.com" />
            </div>
            <div class="user-field">
                <label>密码</label>
                <input type="password" name="password" required placeholder="请输入密码" />
            </div>
            <div class="user-field">
                <label>图形验证码（点击图片可刷新）</label>
                <div class="user-code-row">
                    <input type="text" name="captcha" required maxlength="4" placeholder="4 位字符" autocomplete="off" />
                    <img src="captcha.php?sid=<?php echo uniqid(); ?>" alt="验证码" id="captchaImg"
                         style="height:44px;border:1.5px solid #E2E8F0;border-radius:10px;cursor:pointer" title="看不清？点击刷新" />
                </div>
            </div>
            <button type="submit" class="user-btn">登 录</button>
        </form>
        <p class="user-foot">
            还没有账号？<a href="register.php">免费注册</a>　
            <a href="forgot.php">忘记密码？</a>　
            <a href="../index.php">回首页</a>
        </p>
    </div>
</div>
<script>
/* 点击图片刷新验证码 */
document.getElementById('captchaImg').addEventListener('click', function () {
    this.src = 'captcha.php?sid=' + Math.random();
});
</script>
<?php xm_render_footer(); ?>
<script src="../js/index.js"></script>
