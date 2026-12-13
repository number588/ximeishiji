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
 *  user/ajax_send_code.php —— 注册验证码发送接口（POST）
 * ----------------------------------------------------------------------------
 *  入参：email / captcha / _csrf / password / password2
 *  逻辑：CSRF + 两次密码一致校验 + 图形验证码 → 60 秒限频 → 生成 6 位码（10 分钟有效）→ SMTP 发信
 *  返回：JSON {ok, msg}
 *  ★ 邮件配置在 inc/mail_config.php；其中 debug=true 时不真发信，
 *    验证码写入 storage/mail.log，本地注册测试看日志即可。
 * ============================================================================
 */
require_once __DIR__ . '/../inc/bootstrap.php';

while (ob_get_level() > 0) {
    ob_end_clean();
}
header('Content-Type: application/json; charset=utf-8');

/* ★ 邮箱验证码注册是增值功能：本站未开通时不提供发码接口（防止绕过前端直接调用） */
if (!License::has('mail_verify')) {
    echo json_encode(array('ok' => false, 'msg' => '本站未开通邮箱验证功能，注册无需验证码'));
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    echo json_encode(array('ok' => false, 'msg' => '请求方式错误'));
    exit;
}

UserRepository::startSession();

/* CSRF：发码会消耗邮件额度，必须来自本站注册页（与表单共用同一令牌） */
if (!xm_csrf_check()) {
    echo json_encode(array('ok' => false, 'msg' => '页面已过期，请刷新注册页后重试'));
    exit;
}

/* ★ 服务端二次校验两次密码一致：防止绕过前端直接调接口刷验证码。
   与注册页提示保持一致：密码不足 6 位 / 两次不一致都不发码。 */
$pwd  = (string)($_POST['password'] ?? '');
$pwd2 = (string)($_POST['password2'] ?? '');
if ($pwd === '' || strlen($pwd) < 6 || $pwd !== $pwd2) {
    echo json_encode(array('ok' => false, 'msg' => '两次输入的密码不一致（或不足 6 位），请先检查密码'));
    exit;
}

/* 图形验证码校验（防脚本刷邮件接口） */
list($cok, $cerr) = Captcha::check($_POST['captcha'] ?? '');
if (!$cok) {
    echo json_encode(array('ok' => false, 'msg' => $cerr, 'refresh_captcha' => 1));
    exit;
}

$email = trim($_POST['email'] ?? '');
list($ok, $ret) = EmailCodeRepository::issue($email, 'register');
echo json_encode(array(
    'ok'  => $ok,
    'msg' => $ok ? '验证码已发送，请查收邮箱' : $ret,
));
