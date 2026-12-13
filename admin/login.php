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
 *  admin/login.php —— 管理后台登录
 * ----------------------------------------------------------------------------
 *  安全措施（逐条对应实现位置）：
 *    1. 图形验证码      —— Captcha::check()，5 分钟有效，一次性使用
 *    2. 密码只存哈希    —— 数据库 password（bcrypt），登录用 password_verify
 *    3. 连续失败锁定    —— AdminAuth::attempt()，5 次错 → 锁 15 分钟
 *    4. CSRF 令牌       —— AdminAuth::csrfVerify()
 *    5. 会话固定防护    —— 登录成功后 session_regenerate_id(true)
 *    6. 登录日志        —— 成功写入 xm_admin_log，便于追查异常登录
 *
 *  初始账号：admin（★ 初始密码在安装向导第 3 步自行设置；
 *            上线前请到「管理员账号」改成强密码，切勿沿用示例密码）
 * ============================================================================
 */
require_once __DIR__ . '/inc/init.php';

/* 已登录直接进后台 */
if (AdminAuth::check()) {
    header('Location: index.php');
    exit;
}

$err = '';
$username = '';

/* 回跳地址：只允许后台内部页面文件名，防止被利用做开放重定向 */
$back = adm_input('back', 'index.php', 'get');
if (!preg_match('/^[a-zA-Z0-9_\-]+\.php(\?[^\s]*)?$/', $back)) {
    $back = 'index.php';
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    AdminAuth::csrfVerify();

    $username = adm_input('username');
    $password = isset($_POST['password']) ? (string)$_POST['password'] : '';
    $captcha  = adm_input('captcha');

    if ($username === '' || $password === '') {
        $err = '请输入账号和密码';
    } elseif ($captcha === '') {
        $err = '请输入图形验证码';
    } elseif (!Captcha::check($captcha)) {
        $err = '验证码不正确或已过期，请重新输入';
    } else {
        list($ok, $msg) = AdminAuth::attempt($username, $password);
        if ($ok) {
            header('Location: ' . $back);
            exit;
        }
        $err = $msg;
    }
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>管理后台登录 · <?php echo adm_h(xm_setting('site_name', '西美市集')); ?></title>
<link rel="stylesheet" href="assets/css/admin.css">
</head>
<body>
<div class="adm-login-wrap">
    <div class="adm-login-card">
        <div class="adm-login-brand">
            <span class="adm-brand-logo">西</span>
            <div>
                <strong><?php echo adm_h(xm_setting('site_name', '西美市集')); ?></strong>
                <small>网站管理后台</small>
            </div>
        </div>

        <h1>管理员登录</h1>
        <p class="adm-login-sub">请使用管理员账号登录，登录后可管理首页 Banner、商品、订单与用户。</p>

        <?php if ($err !== ''): ?>
            <div class="adm-login-err">⚠️ <?php echo adm_h($err); ?></div>
        <?php endif; ?>

        <form method="post" action="login.php?back=<?php echo urlencode($back); ?>">
            <?php echo AdminAuth::csrfField(); ?>

            <div class="adm-field">
                <label for="username">管理员账号</label>
                <input class="adm-input" type="text" id="username" name="username"
                       value="<?php echo adm_h($username); ?>" placeholder="请输入管理员账号"
                       autocomplete="username" required autofocus>
            </div>

            <div class="adm-field">
                <label for="password">登录密码</label>
                <input class="adm-input" type="password" id="password" name="password"
                       placeholder="请输入密码" autocomplete="current-password" required>
            </div>

            <div class="adm-field">
                <label for="captcha">图形验证码</label>
                <div class="adm-login-cap">
                    <input class="adm-input" type="text" id="captcha" name="captcha" maxlength="4"
                           placeholder="4 位字符" autocomplete="off" required style="flex:1">
                    <!-- 点击图片刷新验证码（加随机参数避免浏览器缓存） -->
                    <img src="captcha.php?sid=<?php echo time(); ?>" alt="验证码" title="点击刷新"
                         onclick="this.src='captcha.php?sid=' + Date.now();">
                </div>
                <span class="adm-hint">看不清？点击右侧图片换一张（不区分大小写）</span>
            </div>

            <button type="submit" class="adm-btn adm-btn--block">登 录 后 台</button>
        </form>

        <p class="adm-login-foot">
            <a href="../index.php">← 返回网站首页</a>
        </p>
    </div>
</div>
<script src="assets/js/admin.js"></script>
</body>
</html>
