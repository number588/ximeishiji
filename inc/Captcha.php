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
 *  inc/Captcha.php —— 图形验证码（纯 SVG 实现，不依赖 GD 库）
 * ----------------------------------------------------------------------------
 *  为什么 SVG：本机 MAMP 的 PHP 8.3.1 没有启用 GD 扩展，
 *  SVG 方案零依赖、体积小、效果足够（扭曲字符 + 干扰线）。
 *
 *  用法（表单页）：
 *      <img src="user/captcha.php?sid=<?php echo uniqid(); ?>" id="captchaImg" />
 *      <input type="text" name="captcha" />
 *  提交校验（不区分大小写，校验后立即作废）：
 *      list($ok, $err) = Captcha::check($_POST['captcha'] ?? '');
 *
 *  ★ 防爆破：校验失败自动换新码；验证码 5 分钟有效。
 *  ★ 调试模式：inc/mail_config.php 里 $xm_mail_cfg['debug']=true 时（与邮件共用一个开关），
 *    验证码明文同时写入 storage/captcha.log，方便 curl/自动化测试；
 *    ★ 现在邮件配置是 debug=false（正式发信），所以不会再写明文日志。
 * ============================================================================
 */

if (!defined('XM_INC')) {
    exit('Access Denied');
}

class Captcha
{
    const LENGTH   = 4;      // 验证码位数
    const TTL      = 300;    // 有效期（秒）
    const CHARSETS = '23456789abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ'; // 去掉易混淆的 0/o/1/l/i

    /** 生成新验证码（写入 session），返回 SVG 字符串 */
    public static function generate()
    {
        UserRepository::startSession();

        $chars = self::CHARSETS;
        $code = '';
        for ($i = 0; $i < self::LENGTH; $i++) {
            $code .= $chars[random_int(0, strlen($chars) - 1)];
        }

        $_SESSION['xm_captcha']      = $code;
        $_SESSION['xm_captcha_time'] = time();

        self::debugLog($code);
        return self::render($code);
    }

    /** 输出 SVG（含禁止缓存头），直接 echo 用 */
    public static function output()
    {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: image/svg+xml; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        echo self::generate();
        exit;
    }

    /**
     * 校验用户输入（不区分大小写；无论成败都换新码，防重放）
     * @return array [bool, string错误信息]
     */
    public static function check($input)
    {
        UserRepository::startSession();

        $saved = isset($_SESSION['xm_captcha']) ? (string)$_SESSION['xm_captcha'] : '';
        $time  = isset($_SESSION['xm_captcha_time']) ? (int)$_SESSION['xm_captcha_time'] : 0;

        /* 立即作废（防重放/爆破） */
        unset($_SESSION['xm_captcha'], $_SESSION['xm_captcha_time']);

        if ($saved === '') {
            return array(false, '请先输入图形验证码');
        }
        if (time() - $time > self::TTL) {
            return array(false, '图形验证码已过期，请点击刷新后重试');
        }
        if (!hash_equals(strtolower($saved), strtolower(trim((string)$input)))) {
            return array(false, '图形验证码不正确');
        }
        return array(true, '');
    }

    /* ===================== 内部：SVG 渲染 ===================== */

    private static function render($code)
    {
        $w = 130; $h = 44;
        $colors = array('#FF5000', '#2F6CC8', '#2FA37A', '#8B5CF6', '#E4577A', '#37474F');

        /* 干扰弧线 */
        $noise = '';
        for ($i = 0; $i < 4; $i++) {
            $c = $colors[random_int(0, count($colors) - 1)];
            $noise .= '<path d="M' . random_int(0, 40) . ' ' . random_int(5, 40)
                    . ' Q ' . random_int(45, 85) . ' ' . random_int(0, 44)
                    . ' ' . random_int(95, 130) . ' ' . random_int(5, 40)
                    . '" fill="none" stroke="' . $c . '" stroke-width="1.2" opacity="0.45"/>';
        }
        /* 干扰点 */
        for ($i = 0; $i < 26; $i++) {
            $noise .= '<circle cx="' . random_int(2, 128) . '" cy="' . random_int(2, 42)
                    . '" r="' . (random_int(8, 16) / 10) . '" fill="'
                    . $colors[random_int(0, count($colors) - 1)] . '" opacity="0.30"/>';
        }

        /* 逐字符绘制：随机字体大小 / 旋转 / 垂直抖动 */
        $text = '';
        $len = strlen($code);
        for ($i = 0; $i < $len; $i++) {
            $ch = $code[$i];
            $x  = 14 + $i * (int)(($w - 24) / $len) + random_int(-2, 2);
            $y  = 30 + random_int(-5, 5);
            $rot = random_int(-28, 28);
            $size = random_int(20, 26);
            $color = $colors[random_int(0, count($colors) - 1)];
            $text .= '<text x="' . $x . '" y="' . $y . '" font-size="' . $size
                   . '" font-family="Georgia, Arial, sans-serif" font-weight="700" fill="' . $color
                   . '" transform="rotate(' . $rot . ' ' . $x . ' ' . $y . ')">' . $ch . '</text>';
        }

        $bg1 = '#FFF6F1'; $bg2 = '#FDFDFE';
        return '<svg xmlns="http://www.w3.org/2000/svg" width="' . $w . '" height="' . $h
             . '" viewBox="0 0 ' . $w . ' ' . $h . '">'
             . '<defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1">'
             . '<stop offset="0" stop-color="' . $bg1 . '"/><stop offset="1" stop-color="' . $bg2 . '"/>'
             . '</linearGradient></defs>'
             . '<rect width="' . $w . '" height="' . $h . '" rx="8" fill="url(#g)"/>'
             . $noise . $text . '</svg>';
    }

    private static function debugLog($code)
    {
        global $xm_mail_cfg;
        if (empty($xm_mail_cfg['debug'])) {
            return;
        }
        $dir = dirname(__DIR__) . '/storage';
        if (!is_dir($dir)) {
            @mkdir($dir, 0777, true);
        }
        @file_put_contents($dir . '/captcha.log', date('H:i:s') . ' ' . $code . "\n", FILE_APPEND);
    }
}
