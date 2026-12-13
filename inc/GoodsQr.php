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
 *  inc/GoodsQr.php —— 商品二维码生成（本地生成，不依赖第三方接口）
 * ----------------------------------------------------------------------------
 *  ★ 底层库：inc/lib/phpqrcode/（LGPL-3.0，纯 PHP + GD，离线可用，不上传任何数据）
 *  ★ 产物目录：站点根 Qcode/{商品识别码}.png
 *
 *  ★ 三个对外方法：
 *        QrCode::detailUrl($goods)        商品详情页的完整 URL（二维码内容）
 *        QrCode::ensure($code, $url, $force)  生成/复用 PNG，返回文件名（失败返回 ''）
 *        QrCode::urlOf($goods)            给 <img src> 用的相对地址（没图返回 ''）
 *
 *  ★ 站点根地址：优先后台「销售与二维码」里填的“站点根地址”，
 *    没填则自动按当前请求推断（子目录、https 都能算对）。
 *    换域名后：后台商品编辑页点「重新生成」即可刷新二维码内容。
 * ============================================================================
 */

if (!defined('XM_INC')) {
    exit('Access Denied');
}

class GoodsQr
{
    /** 二维码存放目录（相对站点根） */
    const DIR_NAME = 'Qcode';

    /** 绝对路径 */
    public static function dir()
    {
        return XM_ROOT . '/' . self::DIR_NAME;
    }

    /**
     * 站点根地址（不带结尾斜杠），如 http://localhost/ximei-self1.0
     *
     * @return string
     */
    public static function baseUrl()
    {
        $custom = trim((string) xm_setting('site.qr_base', ''));
        if ($custom !== '') {
            return rtrim($custom, '/');
        }

        $https = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
              || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string) $_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https');

        $host = isset($_SERVER['HTTP_HOST']) ? (string) $_SERVER['HTTP_HOST'] : 'localhost';

        /* 子目录：/ximei-self1.0/admin/goods.php → /ximei-self1.0 */
        $script = isset($_SERVER['SCRIPT_NAME']) ? str_replace('\\', '/', (string) $_SERVER['SCRIPT_NAME']) : '/index.php';
        $dir    = str_replace('\\', '/', dirname($script));
        $dir    = preg_replace('#/(admin|user|install|pay|tools)$#i', '', $dir);
        $dir    = rtrim($dir, '/.');
        if ($dir === '' || $dir === '/') {
            $dir = '';
        }

        return ($https ? 'https://' : 'http://') . $host . $dir;
    }

    /**
     * 商品详情页完整 URL（二维码内容）
     *
     * @param  array $goods 至少含 new_code
     * @return string
     */
    public static function detailUrl($goods)
    {
        $code = is_array($goods) && isset($goods['new_code']) ? trim((string) $goods['new_code']) : '';

        return $code === '' ? '' : self::baseUrl() . '/goods.php?code=' . rawurlencode($code);
    }

    /**
     * 商品识别码 → 安全文件名（杜绝路径穿越）
     *
     * @param  string $code
     * @return string
     */
    public static function safeName($code)
    {
        return preg_replace('/[^A-Za-z0-9_-]/', '', (string) $code);
    }

    /**
     * 生成（或复用）二维码 PNG
     *
     * @param  string $code  商品识别码 new_code
     * @param  string $url   二维码内容（一般是详情页 URL）
     * @param  bool   $force true = 覆盖重建（换域名后用）
     * @return string        文件名，如 "abc123.png"；失败返回 ''
     */
    public static function ensure($code, $url, $force = false)
    {
        $name = self::safeName($code);
        $url  = trim((string) $url);
        if ($name === '' || $url === '') {
            return '';
        }

        $dir = self::dir();
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            return '';
        }

        $file = $dir . '/' . $name . '.png';

        /* 已有且不是强制重建 → 直接复用，避免每次保存都写盘 */
        if (!$force && is_file($file) && filesize($file) > 200) {
            return $name . '.png';
        }

        /* GD 缺失时 phpqrcode 会抛 Error，这里兜住，页面不至于白屏 */
        try {
            require_once __DIR__ . '/lib/phpqrcode/qrlib.php';
            QRcode::png($url, $file, QR_ECLEVEL_M, 6, 2);
        } catch (Throwable $e) {
            return '';
        }

        return (is_file($file) && filesize($file) > 200) ? $name . '.png' : '';
    }

    /**
     * 给模板用的图片地址（文件不存在返回空字符串，模板据此决定显不显示）
     *
     * @param  array $goods
     * @return string 形如 "Qcode/abc123.png"
     */
    public static function urlOf($goods)
    {
        if (!is_array($goods)) {
            return '';
        }

        /* 数据库里记过文件名就直接用；没记过但磁盘有同名图也认（兼容旧站 Qcode 预置图） */
        $name = isset($goods['xm_qr']) ? trim((string) $goods['xm_qr']) : '';
        if ($name === '') {
            $safe = self::safeName(isset($goods['new_code']) ? $goods['new_code'] : '');
            $name = $safe !== '' ? $safe . '.png' : '';
        }

        if ($name === '' || !is_file(self::dir() . '/' . basename($name))) {
            /* 图还没生成（全新安装的演示商品、手工导入的老数据）→ 按当前站点地址现场补一次。
               失败（没开 GD / 目录不可写）就返回空，模板自动不显示，不影响页面。 */
            $name = self::ensure(
                isset($goods['new_code']) ? (string) $goods['new_code'] : '',
                self::detailUrl($goods),
                false
            );
            if ($name === '') {
                return '';
            }
        }

        return self::DIR_NAME . '/' . basename($name);
    }
}
