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
 *  inc/EmailCodeRepository.php —— 邮箱验证码（注册等场景）
 * ----------------------------------------------------------------------------
 *  规则：
 *    · 6 位纯数字验证码，10 分钟有效
 *    · 同一邮箱同一用途 60 秒内只能发一次（防轰炸）
 *    · 验证最多错 5 次，错完作废需重新发送
 *    · 验证通过后立即标记 used，不能重复使用
 *
 *  用法：
 *    list($ok, $ret) = EmailCodeRepository::issue($email, 'register');
 *    // $ok=true 时 $ret 是验证码（调试模式下也会写进 storage/mail.log）
 *    list($ok, $ret) = EmailCodeRepository::verify($email, 'register', $code);
 * ============================================================================
 */

if (!defined('XM_INC')) {
    exit('Access Denied');
}

class EmailCodeRepository
{
    const TTL_MINUTES = 10;   // 有效期（分钟）
    const RESEND_GAP  = 60;   // 重发间隔（秒）
    const MAX_ATTEMPT = 5;    // 最大验证错误次数
    const MAX_PER_EMAIL_DAY = 5;    // 同一邮箱每天最多发 5 封（防轰炸）
    const MAX_PER_IP_HOUR   = 10;   // 同一 IP 每小时最多发 10 封（防恶意注册）

    /**
     * 生成并发送验证码
     * @return array [bool, string] 成功时第二个值是验证码；失败时是错误信息
     */
    public static function issue($email, $purpose = 'register')
    {
        global $connect;

        $email = strtolower(trim((string)$email));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return array(false, '邮箱格式不正确');
        }

        $ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);

        /* ① IP 限频：每小时最多 MAX_PER_IP_HOUR 封（防恶意注册攻击） */
        $stmt = mysqli_prepare($connect,
            "select count(*) as cnt from `xm_email_code`
             where `ip`=? and `created_at` > date_sub(now(), interval 1 hour)");
        $stmt->bind_param('s', $ip);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $row = mysqli_fetch_assoc($res);
        mysqli_stmt_close($stmt);
        if ((int)$row['cnt'] >= self::MAX_PER_IP_HOUR) {
            return array(false, '操作过于频繁，请一小时后再试');
        }

        /* ② 邮箱日上限：防轰炸 */
        $stmt = mysqli_prepare($connect,
            "select count(*) as cnt from `xm_email_code`
             where `email`=? and `created_at` > date_sub(now(), interval 24 hour)");
        $stmt->bind_param('s', $email);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $row = mysqli_fetch_assoc($res);
        mysqli_stmt_close($stmt);
        if ((int)$row['cnt'] >= self::MAX_PER_EMAIL_DAY) {
            return array(false, '该邮箱今日发送次数已达上限，请明天再试');
        }

        /* ③ 重发间隔限制 */
        $stmt = mysqli_prepare($connect,
            "select `created_at` from `xm_email_code`
             where `email`=? and `purpose`=?
             order by `id` desc limit 1");
        $stmt->bind_param('ss', $email, $purpose);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $last = mysqli_fetch_assoc($res);
        mysqli_stmt_close($stmt);

        if ($last && (time() - strtotime($last['created_at'])) < self::RESEND_GAP) {
            return array(false, '发送太频繁，请 1 分钟后再试');
        }

        /* ④ 立即作废该邮箱该用途的所有旧码（旧验证码即时失效，以最新一次为准）
              ★ 用预处理而不是拼接字符串，保持全项目「零拼接」的口径 */
        $stmt = mysqli_prepare($connect,
            "update `xm_email_code` set `used`=1 where `email`=? and `purpose`=? and `used`=0");
        $stmt->bind_param('ss', $email, $purpose);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        /* 生成 6 位数字码 */
        $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        $expire = date('Y-m-d H:i:s', time() + self::TTL_MINUTES * 60);
        $stmt = mysqli_prepare($connect,
            "insert into `xm_email_code` (`email`,`code`,`purpose`,`ip`,`expire_at`) values (?,?,?,?,?)");
        $stmt->bind_param('sssss', $email, $code, $purpose, $ip, $expire);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        /* ⑤ 发邮件（主题、正文按用途区分：注册 / 找回密码 / 其它） */
        $siteName = function_exists('xm_setting') ? xm_setting('site_name', '西美市集') : '西美市集';
        if ($siteName === '') {
            $siteName = '西美市集';
        }
        list($subject, $html) = self::buildMail($siteName, $purpose, $code);

        list($sent, $err) = Mailer::send($email, $subject, $html);

        if (!$sent) {
            /* ★ 发信失败要把这条验证码记录删掉：
                  否则 ① 用户看不到码却要等 60 秒才能重发；
                       ② 失败记录还会占用「每邮箱每天 5 封 / 每 IP 每小时 10 封」的额度，
                          连续失败几次就把自己锁死了。 */
            $stmt = mysqli_prepare($connect,
                "delete from `xm_email_code` where `email`=? and `code`=? and `purpose`=?");
            $stmt->bind_param('sss', $email, $code, $purpose);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            return array(false, '验证码邮件发送失败：' . $err);
        }

        return array(true, $code);
    }

    /**
     * 按用途拼邮件主题与正文（HTML）
     * ------------------------------------------------------------------------
     * ★ 旧版这里写死了「您正在注册」，导致找回密码的邮件也说"注册"，
     *   现在按 $purpose 区分文案，以后加新场景只要在 $map 里加一行。
     *
     * @param  string $siteName 站点名（取自后台设置）
     * @param  string $purpose  register | reset | 其它
     * @param  string $code     6 位验证码
     * @return array  [subject, html]
     */
    private static function buildMail($siteName, $purpose, $code)
    {
        /* 用途 → 标题后缀 + 正文里的动作说明 */
        $map = array(
            'register' => array(
                'title'  => '注册验证码',
                'action' => '您正在注册 ' . $siteName . ' 账号',
                'tip'    => '如果这不是您本人的操作，请忽略本邮件，您的邮箱不会被注册。',
            ),
            'reset'    => array(
                'title'  => '找回密码验证码',
                'action' => '您正在找回 ' . $siteName . ' 账号的登录密码',
                'tip'    => '如果您没有申请找回密码，请忽略本邮件，原密码不受影响。',
            ),
        );
        if (!isset($map[$purpose])) {
            $map[$purpose] = array(
                'title'  => '邮箱验证码',
                'action' => '您正在进行邮箱验证',
                'tip'    => '如果这不是您本人的操作，请忽略本邮件。',
            );
        }
        $m = $map[$purpose];

        $safeName = htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8');

        $html = '<div style="max-width:520px;margin:0 auto;font-family:Microsoft YaHei,Arial,sans-serif">'
              . '<div style="background:#FF5000;color:#fff;padding:18px 24px;font-size:18px;font-weight:700;'
              . 'border-radius:8px 8px 0 0">' . $safeName . '</div>'
              . '<div style="border:1px solid #E2E8F0;border-top:none;border-radius:0 0 8px 8px;'
              . 'padding:28px 24px;font-size:15px;color:#1E2A3A;line-height:1.8">'
              . '<p>您好！' . $m['action'] . '，本次验证码为：</p>'
              . '<p style="font-size:32px;font-weight:800;letter-spacing:8px;color:#FF5000;margin:14px 0">'
              . $code . '</p>'
              . '<p style="color:#8A99A8;font-size:13px">验证码 ' . self::TTL_MINUTES . ' 分钟内有效，'
              . '请勿将验证码告诉任何人。</p>'
              . '<p style="color:#8A99A8;font-size:12px;margin-top:16px">' . $m['tip'] . '</p>'
              . '</div></div>';

        return array($siteName . ' ' . $m['title'], $html);
    }

    /**
     * 校验验证码（通过后立即作废）
     * @return array [bool, string] 失败时第二个值是错误信息
     */
    public static function verify($email, $purpose, $code)
    {
        global $connect;

        $email = strtolower(trim((string)$email));
        $code  = trim((string)$code);

        $stmt = mysqli_prepare($connect,
            "select * from `xm_email_code`
             where `email`=? and `purpose`=? and `used`=0
             order by `id` desc limit 1");
        $stmt->bind_param('ss', $email, $purpose);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $row = mysqli_fetch_assoc($res);
        mysqli_stmt_close($stmt);

        if (!$row) {
            return array(false, '请先获取验证码');
        }
        if (strtotime($row['expire_at']) < time()) {
            return array(false, '验证码已过期，请重新获取');
        }
        if ((int)$row['attempts'] >= self::MAX_ATTEMPT) {
            return array(false, '错误次数过多，请重新获取验证码');
        }

        if (!hash_equals((string)$row['code'], $code)) {
            mysqli_query($connect, "update `xm_email_code` set `attempts`=`attempts`+1 where `id`=" . (int)$row['id']);
            return array(false, '验证码不正确');
        }

        mysqli_query($connect, "update `xm_email_code` set `used`=1 where `id`=" . (int)$row['id']);
        return array(true, '');
    }
}
