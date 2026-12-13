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
 *  inc/Mailer.php —— 站点邮件发送（轻量 SMTP，无第三方依赖）
 * ----------------------------------------------------------------------------
 *  为什么自己写：旧版用的 PHPMailer 是老版本（PHP 8.3 下不兼容），
 *  这里用原生 stream_socket_client 实现 SMTP 发信，支持 25 / 465(SSL) / 587(STARTTLS)。
 *
 *  ★ 配置来源（唯一）：inc/mail_config.php 的 $xm_mail_cfg
 *     —— 已不再读取数据库 mailsss 表（2026-10-28 迁移，原因见 mail_config.php）。
 *
 *  用法：
 *    list($ok, $err) = Mailer::send('someone@qq.com', '标题', '<h1>正文HTML</h1>');
 *    list($ok, $err) = Mailer::test('someone@qq.com');   // 后台「发送测试邮件」用
 *
 *  ★ 调试模式：mail_config.php 里 debug = true 时不真的发信，
 *    邮件内容写入 storage/mail.log（本地开发 / 断网时用）。
 * ============================================================================
 */

if (!defined('XM_INC')) {
    exit('Access Denied');
}

class Mailer
{
    /**
     * 读取 SMTP 配置
     * ------------------------------------------------------------------------
     * 顺序：默认值 → inc/mail_config.php 的 $xm_mail_cfg 覆盖。
     * ★ 只读文件配置，不碰数据库（mailsss 表已弃用，仅作历史备份）。
     *
     * @return array
     */
    public static function config()
    {
        global $xm_mail_cfg;

        /* 默认值：任何一项没配都不会报错，只会发信失败并给出明确提示 */
        $cfg = array(
            'enabled'   => true,        // 总开关
            'host'      => '',          // smtp.yeah.net
            'port'      => 25,          // 25 / 465(SSL) / 587(STARTTLS)
            'user'      => '',          // 发件邮箱账号
            'pass'      => '',          // SMTP 授权码（不是登录密码）
            'from'      => '',          // 发件人地址
            'from_name' => '西美市集',   // 发件人显示名（中文自动编码）
            'reply'     => '',          // 回复地址（留空用 from）
            'reply_name' => '',         // 回复地址显示名
            'secure'    => '',          // '' | 'ssl' | 'tls'，留空按端口判断
            'timeout'   => 15,          // 超时（秒）
            'debug'     => false,       // true = 只写日志不发信
            'site_name' => '西美市集',   // 正文兜底站点名
        );

        if (isset($xm_mail_cfg) && is_array($xm_mail_cfg)) {
            foreach ($cfg as $k => $v) {
                if (array_key_exists($k, $xm_mail_cfg)) {
                    $cfg[$k] = $xm_mail_cfg[$k];
                }
            }
        }

        /* ★ 2026-12-06：后台「邮件通知」页保存的配置优先（xm_setting 的 mail_cfg JSON）。
             文件里的值作为保底，后台没配过时全站行为不变。 */
        if (function_exists('xm_setting')) {
            $dbCfg = xm_setting('mail_cfg', '');
            if (is_string($dbCfg) && $dbCfg !== '') {
                $decoded = json_decode($dbCfg, true);
                if (is_array($decoded)) {
                    foreach ($cfg as $k => $v) {
                        if (array_key_exists($k, $decoded) && $decoded[$k] !== '') {
                            $cfg[$k] = $decoded[$k];
                        }
                    }
                }
            }
        }

        /* 发件人地址缺省时用登录账号（多数邮箱要求两者一致） */
        if ($cfg['from'] === '') {
            $cfg['from'] = $cfg['user'];
        }
        if ($cfg['reply'] === '') {
            $cfg['reply'] = $cfg['from'];
        }

        return $cfg;
    }

    /**
     * 配置是否「看起来可用」（后台状态展示用，不做网络连接）
     *
     * @return array [bool, string] 不可用原因
     */
    public static function isReady()
    {
        $cfg = self::config();
        if (empty($cfg['enabled'])) {
            return array(false, '邮件总开关已关闭（mail_config.php 的 enabled）');
        }
        if ($cfg['host'] === '' || $cfg['user'] === '') {
            return array(false, 'SMTP 未配置（host / user 为空）');
        }
        if ($cfg['pass'] === '') {
            return array(false, 'SMTP 授权码未填写（mail_config.php 的 pass）');
        }
        return array(true, '');
    }

    /**
     * 发送 HTML 邮件
     * ------------------------------------------------------------------------
     * @param  string $to       收件人
     * @param  string $subject  标题（中文会自动 Base64 编码）
     * @param  string $htmlBody 正文（HTML）
     * @return array  [bool 是否成功, string 失败原因]
     */
    public static function send($to, $subject, $htmlBody)
    {
        $cfg = self::config();

        /* 0. 基础校验：收件人格式 / 总开关 / 必填项 */
        $to = trim((string)$to);
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return array(false, '收件人邮箱格式不正确');
        }
        if (empty($cfg['enabled'])) {
            return array(false, '邮件服务未启用（inc/mail_config.php 的 enabled）');
        }
        list($ready, $why) = self::isReady();
        if (!$ready) {
            return array(false, $why);
        }

        /* 1. 调试模式：不真发，写日志（方便本地看验证码） */
        if (!empty($cfg['debug'])) {
            self::debugLog($to, $subject, $htmlBody);
            return array(true, '');
        }

        /* 2. 端口与加密方式（secure 留空时按端口推断） */
        $port    = (int)$cfg['port'] > 0 ? (int)$cfg['port'] : 25;
        $secure  = $cfg['secure'] !== '' ? $cfg['secure'] : ($port === 465 ? 'ssl' : ($port === 587 ? 'tls' : ''));
        $timeout = (int)$cfg['timeout'] > 0 ? (int)$cfg['timeout'] : 15;
        $remote  = ($secure === 'ssl' ? 'ssl://' : '') . $cfg['host'] . ':' . $port;

        /* 3. 连接（超时受 timeout 控制，避免 SMTP 卡住整页） */
        $sock = @stream_socket_client($remote, $errno, $errstr, $timeout);
        if (!$sock) {
            return array(false, "SMTP 连接失败：{$errstr}（{$errno}）");
        }
        stream_set_timeout($sock, $timeout);

        try {
            self::expect($sock, '220');

            /* EHLO 用域名更不容易被判垃圾邮件；没有 SERVER_NAME 时退回默认值 */
            $ehloHost = isset($_SERVER['SERVER_NAME']) && $_SERVER['SERVER_NAME'] !== ''
                ? $_SERVER['SERVER_NAME'] : 'ximei.local';
            self::cmd($sock, 'EHLO ' . $ehloHost, '250');

            /* STARTTLS（587 端口）：握手成功后要重新 EHLO */
            if ($secure === 'tls') {
                self::cmd($sock, 'STARTTLS', '220');
                if (!stream_socket_enable_crypto($sock, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                    return array(false, 'STARTTLS 加密协商失败（可尝试把端口改为 25）');
                }
                self::cmd($sock, 'EHLO ' . $ehloHost, '250');
            }

            /* 登录（AUTH LOGIN 是网易/QQ/腾讯企业邮都支持的通用方式） */
            self::cmd($sock, 'AUTH LOGIN', '334');
            self::cmd($sock, base64_encode($cfg['user']), '334');
            self::cmd($sock, base64_encode($cfg['pass']), '235');

            /* 信封：发件人必须是登录账号（否则多数邮箱报 553） */
            self::cmd($sock, 'MAIL FROM:<' . $cfg['from'] . '>', '250');
            self::cmd($sock, 'RCPT TO:<' . $to . '>', '250');
            self::cmd($sock, 'DATA', '354');

            /* 信头：中文用 UTF-8 Base64；补 Date / Message-ID / Reply-To，
               这几个头能让邮件更难被判为垃圾邮件（旧版缺这几个） */
            $msgId = '<' . bin2hex(random_bytes(8)) . '.' . time() . '@' . $cfg['host'] . '>';
            $headers = 'Date: ' . date('r') . "\r\n"
                     . 'From: =?UTF-8?B?' . base64_encode($cfg['from_name']) . "?= <{$cfg['from']}>\r\n"
                     . 'To: <' . $to . ">\r\n"
                     . 'Reply-To: =?UTF-8?B?' . base64_encode($cfg['reply_name'] !== '' ? $cfg['reply_name'] : $cfg['from_name'])
                     . "?= <{$cfg['reply']}>\r\n"
                     . 'Subject: =?UTF-8?B?' . base64_encode((string)$subject) . "?=\r\n"
                     . 'Message-ID: ' . $msgId . "\r\n"
                     . "MIME-Version: 1.0\r\n"
                     . "Content-Type: text/html; charset=UTF-8\r\n"
                     . "Content-Transfer-Encoding: base64\r\n"
                     . "X-Mailer: Ximei-Mailer (PHP)\r\n\r\n"
                     . chunk_split(base64_encode((string)$htmlBody));

            /* DATA 里以 "." 开头的行要加点转义（SMTP 协议要求） */
            $data = preg_replace('/^\./m', '..', $headers);
            fwrite($sock, $data . "\r\n.\r\n");
            self::expect($sock, '250');
            self::cmd($sock, 'QUIT', '221');

            return array(true, '');
        } catch (Throwable $e) {
            return array(false, '发送失败：' . $e->getMessage());
        } finally {
            if (is_resource($sock)) {
                fclose($sock);
            }
        }
    }

    /**
     * 发送测试邮件（后台「邮件通知」页用）
     * ------------------------------------------------------------------------
     * 与 send() 使用完全相同的链路，只是正文固定为一段测试内容，
     * 这样测通了就说明注册/找回密码的验证码也能发出去。
     *
     * @param  string $to 收件邮箱
     * @return array  [bool, string]
     */
    public static function test($to)
    {
        $cfg  = self::config();
        $name = $cfg['site_name'] !== '' ? $cfg['site_name'] : '西美市集';

        $html = '<div style="max-width:520px;margin:0 auto;font-family:Microsoft YaHei,Arial,sans-serif">'
              . '<div style="background:#FF5000;color:#fff;padding:18px 24px;font-size:18px;font-weight:700;'
              . 'border-radius:8px 8px 0 0">' . self::esc($name) . ' · 邮件测试</div>'
              . '<div style="border:1px solid #E2E8F0;border-top:none;border-radius:0 0 8px 8px;'
              . 'padding:26px 24px;font-size:15px;color:#1E2A3A;line-height:1.9">'
              . '<p>这封邮件由后台「邮件通知」页面发出，收到说明 SMTP 配置可用。</p>'
              . '<table style="font-size:13px;color:#5A6B7B;border-collapse:collapse">'
              . '<tr><td style="padding:3px 10px 3px 0">SMTP 服务器</td><td>' . self::esc($cfg['host'] . ':' . $cfg['port']) . '</td></tr>'
              . '<tr><td style="padding:3px 10px 3px 0">发件账号</td><td>' . self::esc($cfg['user']) . '</td></tr>'
              . '<tr><td style="padding:3px 10px 3px 0">发送时间</td><td>' . date('Y-m-d H:i:s') . '</td></tr>'
              . '</table>'
              . '<p style="color:#8A99A8;font-size:12px;margin-top:18px">'
              . '如果这是误发，请忽略本邮件。</p>'
              . '</div></div>';

        return self::send($to, $name . ' 邮件配置测试', $html);
    }

    /* ========================================================================
     *  以下为内部工具
     * ====================================================================== */

    /** SMTP 多行响应读取 + 状态码校验 */
    private static function expect($sock, $code)
    {
        $data = '';
        while (($line = fgets($sock, 512)) !== false) {
            $data .= $line;
            /* SMTP 多行响应用 "250-" 续行、最后一行 "250 " 结束 */
            if (isset($line[3]) && $line[3] === ' ') {
                break;
            }
        }
        if (substr($data, 0, 3) !== $code) {
            throw new RuntimeException("SMTP 响应异常，期望 {$code}，实际：" . trim($data));
        }
    }

    /** 发送一行命令并校验响应码 */
    private static function cmd($sock, $cmd, $code)
    {
        fwrite($sock, $cmd . "\r\n");
        self::expect($sock, $code);
    }

    /** 调试模式写日志（storage/mail.log） */
    private static function debugLog($to, $subject, $body)
    {
        $dir = dirname(__DIR__) . '/storage';
        if (!is_dir($dir)) {
            @mkdir($dir, 0777, true);
        }
        @file_put_contents(
            $dir . '/mail.log',
            date('Y-m-d H:i:s') . " [调试模式] TO:{$to} SUBJ:{$subject}\n{$body}\n----\n",
            FILE_APPEND
        );
    }

    /** 邮件正文里的少量转义（正文是我们自己拼的，这里防站点名被填入 HTML） */
    private static function esc($str)
    {
        return htmlspecialchars((string)$str, ENT_QUOTES, 'UTF-8');
    }
}
