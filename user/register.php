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
 *  user/register.php —— 用户注册（邮箱 + 密码 + 验证密码 + 网名 + 验证码）
 * ----------------------------------------------------------------------------
 *  字段顺序：邮箱 → 密码 → 验证密码 → 网名 → 图形验证码 → 邮箱验证码（开通时）
 *  ★ 两次密码实时比对：不一致时即时提示，并禁用「注册」与「发送验证码」按钮。
 *  邮箱验证码为增值功能：开通 mail_verify 时才显示「发送验证码」按钮。
 *  成功后自动登录，并跳到头像选择页（首次引导选头像，性别在头像页可切换）。
 * ============================================================================
 */
require_once __DIR__ . '/../inc/bootstrap.php';
UserRepository::startSession();

if (UserRepository::currentUser()) {
    header('Location: index.php');
    exit;
}

$err = '';
/* ★ 邮箱验证码注册是增值功能：未开通时注册页不显示验证码字段，用户可直接注册 */
$needVerify = License::has('mail_verify');

/* ★ AJAX 提交标志：前端用 fetch 提交时带 ajax=1，校验失败只返回 JSON、
     页面不刷新，已填内容全部保留（仅两个验证码框需要重填）。
     无 JS 时降级为整页提交，用 $old 回填已填字段作兜底。 */
$isAjax = (($_POST['ajax'] ?? '') === '1');
$old = array(
    'username'  => (string)($_POST['username'] ?? ''),
    'password'  => (string)($_POST['password'] ?? ''),
    'password2' => (string)($_POST['password2'] ?? ''),
    'nickname'  => (string)($_POST['nickname'] ?? ''),
);

/* AJAX 统一回包：成功跳转 / 失败仅返回错误文字 */
if (!function_exists('xm_reg_json')) {
    function xm_reg_json($ok, $msg)
    {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(array('ok' => $ok, 'msg' => $msg, 'redirect' => $ok ? 'avatar.php?first=1' : ''),
            JSON_UNESCAPED_UNICODE);
        exit;
    }
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    /* CSRF：防止第三方页面替访客批量注册 / 覆盖表单 */
    if (!xm_csrf_check()) {
        if ($isAjax) xm_reg_json(false, '页面已过期，请刷新后重试');
        xm_csrf_check(true);
    }
    /* 验证密码：两次输入必须一致（服务端校验，防止绕过前端）。
       放在图形验证码之前：密码不一致时提示更准确，也不会白白消耗图形验证码。 */
    $pwd  = (string)($_POST['password'] ?? '');
    $pwd2 = (string)($_POST['password2'] ?? '');
    if ($pwd === '' || strlen($pwd) < 6) {
        $err = '密码至少 6 位，请重新填写';
    } elseif ($pwd !== $pwd2) {
        $err = '两次输入的密码不一致，请重新填写';
    } else {
        /* 图形验证码（防机器人恶意注册） */
        list($cok, $cerr) = Captcha::check($_POST['captcha'] ?? '');
        if (!$cok) {
            $err = $cerr;
        } else {
            list($ok, $ret) = UserRepository::register(
                $_POST['username'] ?? '',
                $pwd,
                $_POST['nickname'] ?? '',
                $_POST['sex'] ?? '男',   /* 性别默认男，注册后在头像页可随时切换 */
                $_POST['code'] ?? ''
            );
            if ($ok) {
                UserRepository::login($_POST['username'], $pwd);
                if ($isAjax) xm_reg_json(true, '注册成功');
                header('Location: avatar.php?first=1');   /* 首次注册引导选头像 */
                exit;
            }
            $err = $ret;
        }
    }

    /* AJAX 失败：只回错误信息，前端局部更新，不动其它已填字段 */
    if ($isAjax) xm_reg_json(false, $err);
}
?>
<link href="../css/index.css" rel="stylesheet" type="text/css" />
<link href="../css/user.css" rel="stylesheet" type="text/css" />
<link href="../css/user-center.css" rel="stylesheet" type="text/css" />
<?php $xm_prefix = '../'; xm_render_header(CategoryRepository::fetchMenuTree()); ?>

<div class="user-wrap">
    <div class="user-card">
        <h1>免费注册</h1>
        <p class="user-sub">注册即送 <?php echo xm_text(number_format((float)$xm_goods_cfg['register_coins'], 2)); ?> 金币</p>
        <div class="user-err" id="regErr" <?php echo $err !== '' ? '' : 'style="display:none"'; ?>><?php echo xm_text($err); ?></div>
        <form method="post" id="regForm">
            <?php echo xm_csrf_field(); ?>
            <div class="user-field">
                <label>邮箱（作为登录账号）</label>
                <input type="text" name="username" id="regEmail" required placeholder="you@example.com"
                       value="<?php echo xm_text($old['username']); ?>" />
            </div>
            <div class="user-field">
                <label>密码（至少 6 位）</label>
                <input type="password" name="password" id="regPwd" required minlength="6" placeholder="请设置密码"
                       value="<?php echo xm_text($old['password']); ?>" />
            </div>
            <div class="user-field">
                <label>验证密码（再输入一次）</label>
                <input type="password" name="password2" id="regPwd2" required minlength="6" placeholder="请再次输入密码"
                       value="<?php echo xm_text($old['password2']); ?>" />
                <div class="user-pwd-hint" id="regPwdHint" role="status" aria-live="polite" style="display:none"></div>
            </div>
            <div class="user-field">
                <label>网名（站内显示的昵称）</label>
                <input type="text" name="nickname" required maxlength="20" placeholder="给自己起个响亮的名字"
                       value="<?php echo xm_text($old['nickname']); ?>" />
            </div>
            <div class="user-field">
                <label>图形验证码（点击图片可刷新）</label>
                <div class="user-code-row">
                    <input type="text" name="captcha" required maxlength="4" placeholder="4 位字符" autocomplete="off" />
                    <img src="captcha.php?sid=<?php echo uniqid(); ?>" alt="验证码" id="captchaImg"
                         style="height:44px;border:1.5px solid #E2E8F0;border-radius:10px;cursor:pointer" title="看不清？点击刷新" />
                </div>
            </div>
            <?php if ($needVerify): ?>
            <div class="user-field">
                <label>邮箱验证码</label>
                <div class="user-code-row">
                    <input type="text" name="code" required maxlength="6" placeholder="6 位数字" />
                    <button type="button" id="sendCodeBtn">发送验证码</button>
                </div>
            </div>
            <?php else: ?>
            <input type="hidden" name="code" value="" />
            <?php endif; ?>
            <button type="submit" class="user-btn">注 册</button>
        </form>
        <p class="user-foot">已有账号？<a href="login.php">直接登录</a>　<a href="../index.php">回首页</a></p>
    </div>
</div>

<script>
/* 注册页交互：① 两次密码实时比对并提示；② 不一致时禁止提交与发送验证码；
   ③ 提交改 AJAX，失败只刷新两个验证码框，其它已填内容全部保留。 */
(function () {
    var form = document.getElementById('regForm');
    var errBox = document.getElementById('regErr');
    var submitBtn = form.querySelector('button[type=submit]');
    var pwd = document.getElementById('regPwd');
    var pwd2 = document.getElementById('regPwd2');
    var hint = document.getElementById('regPwdHint');
    var sendBtn = document.getElementById('sendCodeBtn');
    var email = document.getElementById('regEmail');
    var captcha = form.querySelector('input[name=captcha]');
    var csrf = form.querySelector('input[name=_csrf]');
    var img = document.getElementById('captchaImg');
    var submitting = false;   /* 表单提交中 */
    var sendingCode = false;  /* 发码请求中 */
    var countdown = 0;        /* 发码倒计时剩余秒数 */
    var timer = null;

    function showErr(msg) {
        if (!errBox) { alert(msg); return; }
        errBox.textContent = msg;
        errBox.style.display = '';
    }
    function clearErr() {
        if (errBox) errBox.style.display = 'none';
    }

    /* 是否处于「密码不一致 / 不足 6 位」状态（第二框为空时交给 required 处理） */
    function pwdMismatch() {
        return pwd2.value !== '' && (pwd.value !== pwd2.value || pwd.value.length < 6);
    }

    /* 统一同步按钮可用状态：倒计时期间发码按钮保持禁用 */
    function refreshButtons() {
        submitBtn.disabled = submitting || pwdMismatch();
        if (sendBtn) sendBtn.disabled = sendingCode || countdown > 0 || pwdMismatch();
    }

    /* 实时提示：输入/粘贴即触发；show=true 时同步写入顶部错误条 */
    function checkPwd(show) {
        var p1 = pwd.value, p2 = pwd2.value;
        if (hint) {
            if (p2 === '') {
                hint.style.display = 'none';
                hint.className = 'user-pwd-hint';
                hint.textContent = '';
            } else if (p1 === p2 && p1.length >= 6) {
                hint.style.display = '';
                hint.className = 'user-pwd-hint is-ok';
                hint.textContent = '✓ 两次密码一致';
            } else {
                hint.style.display = '';
                hint.className = 'user-pwd-hint is-error';
                hint.textContent = (p1 !== p2) ? '两次输入的密码不一致，请重新输入' : '密码至少 6 位';
                if (show) showErr(p1 !== p2 ? '两次输入的密码不一致，请重新填写' : '密码至少 6 位');
            }
        }
        refreshButtons();
        return !pwdMismatch();
    }

    function refreshCaptcha() {
        if (img) img.src = 'captcha.php?sid=' + Math.random();
    }
    if (img) img.addEventListener('click', refreshCaptcha);

    /* 浏览器自动填表也会触发 input；load + 延时各跑一次兜底 */
    pwd.addEventListener('input', function () { checkPwd(false); });
    pwd2.addEventListener('input', function () { checkPwd(false); });
    pwd.addEventListener('change', function () { checkPwd(false); });
    pwd2.addEventListener('change', function () { checkPwd(false); });
    window.addEventListener('load', function () { checkPwd(false); });
    setTimeout(function () { checkPwd(false); }, 300);

    /* 提交：前端先拦一道，服务端仍会再校验一次 */
    form.addEventListener('submit', function (e) {
        e.preventDefault();
        clearErr();
        if (!checkPwd(true)) {
            pwd2.focus();
            return;
        }
        var fd = new FormData(form);
        fd.append('ajax', '1');
        submitting = true;
        refreshButtons();
        var oldText = submitBtn.textContent;
        submitBtn.textContent = '提交中…';

        fetch(location.href, { method: 'POST', body: fd })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                submitting = false;
                refreshButtons();
                submitBtn.textContent = oldText;
                if (d.ok) {
                    location.href = d.redirect;   /* 注册成功：跳头像选择页 */
                    return;
                }
                /* 失败：只清空两个验证码框、刷新图形验证码图片；
                   邮箱/密码/验证密码/网名都不动，用户无需重填 */
                showErr(d.msg || '注册失败，请重试');
                var code = form.querySelector('input[name=code]');
                if (captcha) captcha.value = '';
                if (code) code.value = '';
                refreshCaptcha();
                (captcha || code) && (captcha || code).focus();
            })
            .catch(function () {
                submitting = false;
                refreshButtons();
                submitBtn.textContent = oldText;
                showErr('网络异常，请重试');
            });
    });

    /* 发送验证码：未开通邮箱验证码时没有该按钮，直接返回避免报错 */
    if (!sendBtn) return;

    sendBtn.addEventListener('click', function () {
        if (sendBtn.disabled) return;
        if (!checkPwd(true)) {
            pwd2.focus();
            return;
        }
        if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email.value.trim())) {
            alert('请先填写正确的邮箱地址');
            email.focus();
            return;
        }
        if (captcha.value.trim() === '') {
            alert('请先填写图形验证码');
            captcha.focus();
            return;
        }

        /* 发验证码同时带：图形验证码 + CSRF + 两次密码（服务端二次校验防绕过） */
        var fd = new FormData();
        fd.append('email', email.value.trim());
        fd.append('captcha', captcha.value.trim());
        if (csrf) fd.append('_csrf', csrf.value);
        fd.append('password', pwd.value);
        fd.append('password2', pwd2.value);
        sendingCode = true;
        refreshButtons();
        sendBtn.textContent = '发送中…';

        fetch('ajax_send_code.php', { method: 'POST', body: fd })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                sendingCode = false;
                alert(d.msg);
                if (!d.ok) {
                    sendBtn.textContent = '发送验证码';
                    refreshCaptcha();          /* 失败换新码 */
                    refreshButtons();
                    return;
                }
                countdown = 60;
                timer = setInterval(function () {
                    countdown--;
                    if (countdown <= 0) {
                        clearInterval(timer);
                        countdown = 0;
                        sendBtn.textContent = '发送验证码';
                    } else {
                        sendBtn.textContent = countdown + ' 秒后重发';
                    }
                    refreshButtons();
                }, 1000);
            })
            .catch(function () {
                sendingCode = false;
                sendBtn.textContent = '发送验证码';
                refreshButtons();
                alert('网络异常，请重试');
            });
    });
})();
</script>
<?php xm_render_footer(); ?>
<script src="../js/index.js"></script>
