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
 *  user/forgot.php —— 忘记密码（两步：①邮箱+图形验证码发重置码 ②验证码+新密码+确认新密码）
 * ----------------------------------------------------------------------------
 *  安全设计：
 *    · 第一步必须过图形验证码（防邮箱枚举轰炸）
 *    · 无论邮箱是否存在，都提示同一句话（不暴露账号是否存在）
 *    · 重置验证码 10 分钟有效、错 5 次作废、重发即作废旧码
 *    · 重置成功后旧 session 不受影响，但建议用户重新登录
 * ============================================================================
 */
require_once __DIR__ . '/../inc/bootstrap.php';
UserRepository::startSession();

$step = 1;
$err = ''; $ok = false;
$email = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {

    /* CSRF：防止第三方页面诱导访客重置密码 / 刷验证码邮件 */
    if (!xm_csrf_check()) {
        xm_csrf_check(true);
    }

    /* ---- 第一步：发重置验证码 ---- */
    if (($_POST['action'] ?? '') === 'send') {
        list($cok, $cerr) = Captcha::check($_POST['captcha'] ?? '');
        if (!$cok) {
            $err = $cerr;
        } else {
            $email = strtolower(trim($_POST['email'] ?? ''));
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $err = '邮箱格式不正确';
            } else {
                list($sok, $sret) = EmailCodeRepository::issue($email, 'reset');
                if ($sok) {
                    $step = 2;   /* 进入第二步填验证码 */
                    $ok = true;
                } else {
                    $err = $sret;
                }
            }
        }
    }
    /* ---- 第二步：验证码 + 新密码 ---- */
    elseif (($_POST['action'] ?? '') === 'reset') {
        $step = 2;
        $email = strtolower(trim($_POST['email'] ?? ''));
        $newPass = (string)($_POST['new_pass'] ?? '');
        $newPass2 = (string)($_POST['new_pass2'] ?? '');
        /* 与注册页一致：两次新密码必须一致，服务端二次校验防绕过 */
        if ($newPass === '' || strlen($newPass) < 6 || $newPass !== $newPass2) {
            $err = '两次输入的新密码不一致（或不足 6 位），请重新填写';
        } else {
            list($ok, $ret) = UserRepository::resetPassword($email, $_POST['code'] ?? '', $newPass);
            if ($ok) {
                $step = 3;   /* 成功页 */
            } else {
                $err = $ret;
            }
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
        <h1>找回密码</h1>

        <?php if ($step === 3): ?>
            <p class="user-ok">✅ 密码已重置，请使用新密码<a href="login.php" style="color:#FF5000">登录</a></p>
            <p class="user-foot"><a href="../index.php">回首页</a></p>

        <?php else: ?>
            <?php if ($err !== ''): ?><div class="user-err"><?php echo xm_text($err); ?></div><?php endif; ?>

            <?php if ($step === 1): ?>
                <p class="user-sub">第一步：输入注册邮箱，我们将发送验证码</p>
                <form method="post">
                    <?php echo xm_csrf_field(); ?>
                    <input type="hidden" name="action" value="send" />
                    <div class="user-field">
                        <label>注册邮箱</label>
                        <input type="text" name="email" required placeholder="you@example.com"
                               value="<?php echo htmlspecialchars($email, ENT_QUOTES, 'UTF-8'); ?>" />
                    </div>
                    <div class="user-field">
                        <label>图形验证码（点击图片可刷新）</label>
                        <div class="user-code-row">
                            <input type="text" name="captcha" required maxlength="4" placeholder="4 位字符" autocomplete="off" />
                            <img src="captcha.php?sid=<?php echo uniqid(); ?>" alt="验证码" id="captchaImg"
                                 style="height:44px;border:1.5px solid #E2E8F0;border-radius:10px;cursor:pointer" title="看不清？点击刷新" />
                        </div>
                    </div>
                    <button type="submit" class="user-btn">发送验证码</button>
                </form>

            <?php else: ?>
                <p class="user-sub">第二步：输入邮箱收到的验证码，设置新密码</p>
                <form method="post">
                    <?php echo xm_csrf_field(); ?>
                    <input type="hidden" name="action" value="reset" />
                    <input type="hidden" name="email" value="<?php echo htmlspecialchars($email, ENT_QUOTES, 'UTF-8'); ?>" />
                    <div class="user-field">
                        <label>邮箱验证码（6 位数字，10 分钟内有效）</label>
                        <input type="text" name="code" required maxlength="6" placeholder="6 位数字" />
                    </div>
                    <div class="user-field">
                        <label>新密码（至少 6 位）</label>
                        <input type="password" name="new_pass" id="resetPwd" required minlength="6" placeholder="请设置新密码" />
                    </div>
                    <div class="user-field">
                        <label>确认新密码（再输入一次）</label>
                        <input type="password" name="new_pass2" id="resetPwd2" required minlength="6" placeholder="请再次输入新密码" />
                        <div class="user-pwd-hint" id="resetPwdHint" role="status" aria-live="polite" style="display:none"></div>
                    </div>
                    <button type="submit" class="user-btn">重置密码</button>
                </form>
                <p class="user-foot">没收到？<a href="forgot.php">重新开始</a>（重发会自动作废旧验证码）</p>
            <?php endif; ?>
        <?php endif; ?>

        <p class="user-foot"><a href="login.php">← 返回登录</a>　<a href="../index.php">回首页</a></p>
    </div>
</div>
<script>
var img = document.getElementById('captchaImg');
if (img) img.addEventListener('click', function () { this.src = 'captcha.php?sid=' + Math.random(); });
</script>
<script>
/* 找回密码：两次新密码实时比对，不一致时提示并禁止提交（服务端仍二次校验） */
(function () {
    var p1 = document.getElementById('resetPwd');
    var p2 = document.getElementById('resetPwd2');
    var hint = document.getElementById('resetPwdHint');
    if (!p1 || !p2) return;                 /* 第一步没有密码框，直接跳过 */
    var btn = p2.form.querySelector('button[type=submit]');

    function mismatch() {
        return p2.value !== '' && (p1.value !== p2.value || p1.value.length < 6);
    }
    function check() {
        if (hint) {
            if (p2.value === '') {
                hint.style.display = 'none';
                hint.className = 'user-pwd-hint';
                hint.textContent = '';
            } else if (!mismatch()) {
                hint.style.display = '';
                hint.className = 'user-pwd-hint is-ok';
                hint.textContent = '✓ 两次密码一致';
            } else {
                hint.style.display = '';
                hint.className = 'user-pwd-hint is-error';
                hint.textContent = (p1.value !== p2.value) ? '两次输入的密码不一致，请重新输入' : '密码至少 6 位';
            }
        }
        if (btn) btn.disabled = mismatch();
        return !mismatch();
    }
    p1.addEventListener('input', check);
    p2.addEventListener('input', check);
    p2.form.addEventListener('submit', function (e) {
        if (!check()) { e.preventDefault(); p2.focus(); }
    });
    check();
})();
</script>
<?php xm_render_footer(); ?>
<script src="../js/index.js"></script>
