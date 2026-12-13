<?php

/**
 * ============================================================================
 *  版权所有 (c) amulet365
 *  联系邮箱：706306221@qq.com
 *  未经授权，不得复制、传播或用于商业用途。
 * ============================================================================
 *  inc/License.php —— 开通码授权（RSA 非对称签名 + 安装ID绑定 + 功能门控）
 * ----------------------------------------------------------------------------
 *  商业模式：基础功能永久免费；增值功能需购买开通码解锁。
 *
 *  ★ 2026-12-09 升级为 RSA 非对称签名（防破解）：
 *     新码格式 XM2-<payload base64url>.<RSA签名 base64url>
 *     验签用程序内公钥（inc/license_pubkey.php，可公开）；
 *     签发用作者本机私钥（不随程序分发）——别人拿到全部源码也无法伪造。
 *     旧 HMAC 码（XM- 开头）继续兼容，方便历史测试码过渡。
 *
 *     payload = "p=套餐;f=功能1,功能2;e=有效期YYYYMMDD或0;n=随机串;m=安装ID或*"
 *     m=* 表示不绑安装ID（通用测试码）；否则首次激活绑定该安装ID，一码一站点。
 *
 *  激活规则：
 *    1. RSA 签名必须用公钥验证通过（新码）；或旧 HMAC 校验通过（兼容码）；
 *    2. 有效期内（e=0 表示永久）；
 *    3. 首次激活绑定安装ID（若码里指定了 m），换站点需重新购买；
 *    4. 可重复激活同码（同安装ID），用于找回授权记录。
 *
 *  对外方法：
 *    License::features()            所有功能定义（键 => 名称/说明/是否免费）
 *    License::has($feature)         当前站点是否已开通某功能（核心门控）
 *    License::anyPaid()             是否有任意付费功能已开通
 *    License::activate($code)       激活开通码，返回 array(ok, msg)
 *    License::current()             当前生效的授权记录（数组或 null）
 *    License::allRecords()          全部激活记录（后台展示）
 *    License::setStatus/remove      停用/删除授权
 *    License::installId()           本站安装ID
 *    License::sign($payload)        旧 HMAC 签发（仅兼容工具用）
 *    License::signRsa($payload,...) 新 RSA 签发（仅作者本机工具用，需私钥）
 * ============================================================================
 */

if (!defined('XM_INC')) {
    exit('Access Denied');
}
require_once __DIR__ . '/license_secret.php';
require_once __DIR__ . '/license_pubkey.php';

class License
{
    /** current() 的缓存（用类静态属性，便于 flush() 真正清除，切换授权后立即生效） */
    private static $currentCache = null;

    /** 是否已查过库。★ 修复历史 bug：原来「查过但没有有效授权」时缓存成空数组，
     *  导致 anyPaid() 用 !== null 判断时把空数组当成已开通，未授权站点也会误判为已激活。 */
    private static $currentLoaded = false;

    /** 功能定义：key => array(name, desc, paid) */
    public static function features()
    {
        return array(
            'mail_verify'   => array('邮箱验证码注册', '注册时强制邮箱验证码验证（防机器人/虚假注册）', true),
            'mail_bulk'     => array('邮件群发高级版', '批量群发 + 定时发送 + 模板 + 发送存档', true),
            'pay_online'    => array('收款渠道在线配置', '在后台直接填写商户号/密钥，无需改 pay/config.php 文件', true),
            'skin_upload'   => array('皮肤/升级包上传', '在后台上传官方发布的皮肤与升级包并自助更新', true),
            'white_label'   => array('自定义域名 / 去品牌', '绑定自有域名、隐藏官方导航与品牌标识', true),
        );
    }

    /** 当前站点是否已开通某功能（免费功能恒为 true） */
    public static function has($feature)
    {
        $defs = self::features();
        if (!isset($defs[$feature])) {
            return false;
        }
        /* features 定义用数字键 [2] 表示是否付费（修复历史 bug：原误读 ['paid'] 导致门控失效） */
        if (empty($defs[$feature][2])) {
            return true;
        }
        $cur = self::current();
        if (!$cur) {
            return false;
        }
        return in_array($feature, (array)$cur['features'], true);
    }

    /** 是否开通了任意付费功能（即当前是否有生效授权） */
    public static function anyPaid()
    {
        $cur = self::current();
        return is_array($cur) && !empty($cur);
    }

    /** 当前域名（用于展示，去掉端口和 www，统一小写） */
    public static function host()
    {
        $host = isset($_SERVER['HTTP_HOST']) ? (string)$_SERVER['HTTP_HOST'] : '';
        if ($host === '') {
            $host = isset($_SERVER['SERVER_NAME']) ? (string)$_SERVER['SERVER_NAME'] : '';
        }
        $host = strtolower(trim(explode(':', $host)[0]));
        if ($host === '' || $host === 'cli') {
            return '';
        }
        if (in_array($host, array('localhost', '127.0.0.1', '::1'), true)) {
            return 'localhost';
        }
        return preg_replace('/^www\./', '', $host);
    }

    /**
     * 本站安装ID：存 xm_setting 的 install_id，首次自动生成。
     * 用于「一码绑一站点」——比域名更可靠（域名可随便改，安装ID跟着数据库走）。
     */
    public static function installId()
    {
        global $connect;
        static $mid = null;
        if ($mid !== null) {
            return $mid;
        }
        if (!isset($connect) || !$connect) {
            return '';
        }
        /* 直接读数据库，不依赖 xm_setting() 是否已加载，避免测试脚本误覆盖 */
        $stmt = mysqli_prepare($connect, "select `svalue` from `xm_setting` where `skey`='install_id' limit 1");
        if ($stmt) {
            mysqli_stmt_execute($stmt);
            $res = mysqli_stmt_get_result($stmt);
            $row = mysqli_fetch_assoc($res);
            mysqli_stmt_close($stmt);
            if ($row && trim((string)$row['svalue']) !== '') {
                $mid = trim((string)$row['svalue']);
                return $mid;
            }
        }
        /* 确实没有才生成一次 */
        $seed = uniqid('', true) . DATABASE_NAME_FALLBACK();
        $mid = 'XM' . strtoupper(substr(md5($seed), 0, 12));
        $stmt = mysqli_prepare($connect, "insert into `xm_setting` (`skey`,`svalue`) values ('install_id',?) on duplicate key update `svalue`=values(`svalue`)");
        if ($stmt) {
            $stmt->bind_param('s', $mid);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
        }
        return $mid;
    }

    /** 解析并验证开通码，返回 array(bool, array信息|string错误) */
    public static function verify($code)
    {
        $code = trim((string)$code);

        /* ---------- 新码：RSA 非对称签名（XM2- 开头） ---------- */
        if (strpos($code, 'XM2-') === 0) {
            return self::verifyRsa($code);
        }

        /* 【用户安装版 V2.0.1】旧 HMAC 码（XM- 开头）已停用，仅接受 RSA 签发的 XM2- 码，
           杜绝任何人用公开算法自行伪造开通码。 */
        return array(false, '该开通码格式已停用，请使用官方 XM2- 开头的开通码。');
    }

    /** 新码验签：XM2-<payloadB64>.<sigB64> */
    private static function verifyRsa($code)
    {
        if (!function_exists('openssl_verify') || !extension_loaded('openssl')) {
            return array(false, '服务器未启用 openssl 扩展，无法验证新版开通码，请联系空间商开启。');
        }
        $rest = substr($code, 4);
        if (substr_count($rest, '.') !== 1) {
            return array(false, '开通码格式不正确（XM2）');
        }
        list($body, $sigB64) = explode('.', $rest, 2);
        $payload = self::b64urlDecode($body);
        $sig     = self::b64urlDecode($sigB64);
        if ($payload === false || $sig === false) {
            return array(false, '开通码内容无法解析');
        }
        $pubKey = openssl_pkey_get_public(XM_LICENSE_PUBKEY);
        if ($pubKey === false) {
            return array(false, '验签公钥加载失败');
        }
        $ok = openssl_verify($payload, $sig, $pubKey, OPENSSL_ALGO_SHA256);
        openssl_free_key($pubKey);
        if ($ok !== 1) {
            return array(false, '开通码签名校验失败（伪造或已损坏）');
        }
        return self::parsePayload($payload);
    }

    /** 旧码验签（HMAC），兼容历史测试码 */
    private static function verifyLegacy($code)
    {
        if (!preg_match('/^XM-([A-Za-z0-9_\-]+)-([a-f0-9]{16})$/', $code, $m)) {
            return array(false, '开通码格式不正确');
        }
        $body = $m[1];
        $sign = $m[2];
        $expect = substr(hash_hmac('sha256', $body, XM_LICENSE_SECRET), 0, 16);
        if (!hash_equals($expect, $sign)) {
            return array(false, '开通码校验失败（签名不匹配，可能是伪造或输错）');
        }
        $payload = self::b64urlDecode($body);
        if ($payload === false) {
            return array(false, '开通码内容无法解析');
        }
        return self::parsePayload($payload);
    }

    /** 解析 payload 公共逻辑 */
    private static function parsePayload($payload)
    {
        $kv = array();
        foreach (explode(';', $payload) as $seg) {
            if (strpos($seg, '=') !== false) {
                list($k, $v) = explode('=', $seg, 2);
                $kv[trim($k)] = trim($v);
            }
        }
        if (!isset($kv['f'])) {
            return array(false, '开通码缺少功能信息');
        }
        $features = array_values(array_filter(explode(',', $kv['f']), 'strlen'));
        $valid = array_keys(self::features());
        foreach ($features as $f) {
            if (!in_array($f, $valid, true)) {
                return array(false, '开通码包含未知功能：' . $f);
            }
        }
        $expire = isset($kv['e']) ? (string)$kv['e'] : '0';
        if ($expire !== '0' && $expire !== '') {
            if (!preg_match('/^\d{8}$/', $expire) || strtotime($expire) < strtotime(date('Ymd'))) {
                return array(false, '开通码已过期');
            }
        }
        return array(true, array(
            'package'  => isset($kv['p']) ? (string)$kv['p'] : 'custom',
            'features' => $features,
            'expire'   => $expire,
            'nonce'    => isset($kv['n']) ? (string)$kv['n'] : '',
            'mid'      => isset($kv['m']) ? (string)$kv['m'] : '*',
        ));
    }

    /** 激活开通码 */
    public static function activate($code)
    {
        global $connect;

        if (!isset($connect) || !$connect) {
            return array(false, '数据库未连接');
        }
        list($ok, $info) = self::verify($code);
        if (!$ok) {
            return array(false, $info);
        }
        $code    = trim((string)$code);
        $host    = self::host();
        $mid     = self::installId();
        $bindMid = ($info['mid'] !== '' && $info['mid'] !== '*') ? $info['mid'] : '';

        /* 码里指定了安装ID：必须与本站一致 */
        if ($bindMid !== '' && $mid !== '' && $bindMid !== $mid) {
            return array(false, '该开通码绑定了另一套站点（安装ID ' . $bindMid . '），不能在本站使用。一码只能激活一个网站。');
        }

        $featuresJson = json_encode($info['features'], JSON_UNESCAPED_UNICODE);

        /* 查是否已激活过该码 */
        $stmt = mysqli_prepare($connect, "select `id`,`bind_host`,`bind_mid` from `xm_license` where `license_key`=? limit 1");
        $stmt->bind_param('s', $code);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $old = mysqli_fetch_assoc($res);
        mysqli_stmt_close($stmt);

        if ($old) {
            $oldMid = (string)($old['bind_mid'] ?? '');
            if ($bindMid !== '' && $oldMid !== '' && $oldMid !== $mid) {
                return array(false, '该开通码已绑定到另一套站点，不能在本站使用。');
            }
            $stmt = mysqli_prepare($connect,
                "update `xm_license` set `package`=?,`features`=?,`status`=1 where `license_key`=?");
            $stmt->bind_param('sss', $info['package'], $featuresJson, $code);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
            self::flush();
            return array(true, '开通码已重新激活，功能已解锁');
        }

        $stmt = mysqli_prepare($connect,
            "insert into `xm_license` (`license_key`,`package`,`features`,`bind_host`,`bind_mid`,`status`) values (?,?,?,?,?,1)");
        $stmt->bind_param('sssss', $code, $info['package'], $featuresJson, $host, $bindMid);
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        self::flush();
        return $ok
            ? array(true, '开通成功！' . ($bindMid !== '' ? '已绑定本站安装ID。' : ($host !== '' ? '已绑定域名 ' . $host : '')))
            : array(false, '写入授权记录失败，请检查 xm_license 表是否存在');
    }

    /** 当前生效的授权记录 */
    public static function current()
    {
        global $connect;
        if (self::$currentLoaded) {
            return self::$currentCache;
        }
        self::$currentLoaded = true;
        self::$currentCache = null;
        if (!isset($connect) || !$connect) {
            return null;
        }
        $res = mysqli_query($connect, "select * from `xm_license` where `status`=1 order by `id` desc");
        if (!$res) {
            return null;
        }
        $host = self::host();
        $mid  = self::installId();
        while ($row = mysqli_fetch_assoc($res)) {
            list($ok, $info) = self::verify($row['license_key']);
            if (!$ok) continue;
            $bindMid = (string)($row['bind_mid'] ?? '');
            if ($bindMid !== '' && $mid !== '' && $bindMid !== $mid) continue;
            if ($host !== '' && $row['bind_host'] !== '' && $row['bind_host'] !== $host) continue;
            $row['features'] = is_array($info['features']) ? $info['features'] : array();
            $row['package']  = $info['package'];
            $row['expire']   = $info['expire'];
            self::$currentCache = $row;
            break;
        }
        return self::$currentCache;
    }

    /** 全部激活记录（后台展示用） */
    public static function allRecords()
    {
        global $connect;
        if (!isset($connect) || !$connect) return array();
        $res = mysqli_query($connect, "select * from `xm_license` order by `id` desc");
        $rows = array();
        if ($res) {
            while ($row = mysqli_fetch_assoc($res)) {
                list($ok, $info) = self::verify($row['license_key']);
                $row['valid'] = $ok;
                $row['feature_names'] = array();
                foreach ((array)($info['features'] ?? array()) as $f) {
                    $defs = self::features();
                    $row['feature_names'][] = isset($defs[$f]) ? $defs[$f][0] : $f;
                }
                $row['expire'] = $info['expire'] ?? '0';
                $rows[] = $row;
            }
        }
        return $rows;
    }

    /** 停用/启用授权 */
    public static function setStatus($id, $status)
    {
        global $connect;
        $id = (int)$id;
        $status = $status ? 1 : 0;
        $stmt = mysqli_prepare($connect, "update `xm_license` set `status`=? where `id`=?");
        $stmt->bind_param('ii', $status, $id);
        mysqli_stmt_execute($stmt);
        $ok = mysqli_stmt_affected_rows($stmt) >= 0;
        mysqli_stmt_close($stmt);
        self::flush();
        return $ok;
    }

    /** 删除授权记录 */
    public static function remove($id)
    {
        global $connect;
        $id = (int)$id;
        $stmt = mysqli_prepare($connect, "delete from `xm_license` where `id`=?");
        $stmt->bind_param('i', $id);
        mysqli_stmt_execute($stmt);
        $ok = mysqli_stmt_affected_rows($stmt) > 0;
        mysqli_stmt_close($stmt);
        self::flush();
        return $ok;
    }

    /* 【用户安装版 V2.0.1】已移除 resetAll() 一键清空授权方法。 */

    /** 清 current() 静态缓存 */
    public static function flush()
    {
        self::$currentCache = null;
        self::$currentLoaded = false;
    }

    /** 旧 HMAC 签发（仅兼容工具用，新码请用 signRsa） */
    public static function sign($payload)
    {
        $body = self::b64urlEncode($payload);
        return 'XM-' . $body . '-' . substr(hash_hmac('sha256', $body, XM_LICENSE_SECRET), 0, 16);
    }

    /** 新 RSA 签发：需传入作者本机私钥 PEM */
    public static function signRsa($payload, $privKeyPem)
    {
        if (!function_exists('openssl_sign') || !extension_loaded('openssl')) {
            return false;
        }
        $key = openssl_pkey_get_private($privKeyPem);
        if ($key === false) {
            return false;
        }
        $sig = '';
        $ok = openssl_sign($payload, $sig, $key, OPENSSL_ALGO_SHA256);
        openssl_free_key($key);
        if (!$ok) {
            return false;
        }
        return 'XM2-' . self::b64urlEncode($payload) . '.' . self::b64urlEncode($sig);
    }

    private static function b64urlEncode($str)
    {
        return rtrim(strtr(base64_encode($str), '+/', '-_'), '=');
    }

    private static function b64urlDecode($str)
    {
        $raw = base64_decode(strtr($str, '-_', '+/'), true);
        return $raw === false ? false : $raw;
    }
}

/** 安装ID生成兜底：避免依赖未定义常量 */
if (!function_exists('DATABASE_NAME_FALLBACK')) {
    function DATABASE_NAME_FALLBACK()
    {
        global $connect;
        if (isset($connect) && $connect) {
            $r = mysqli_query($connect, 'select database() as d');
            if ($r && ($row = mysqli_fetch_assoc($r))) {
                return $row['d'];
            }
        }
        return 'ximeishiji';
    }
}
