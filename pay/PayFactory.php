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
 *  pay/PayFactory.php —— 渠道工厂
 * ----------------------------------------------------------------------------
 *  职责：
 *    1. 读 pay/config.php 的静态配置；
 *    2. 读后台当前启用的渠道（xm_setting: cash_pay_mode，白名单过滤）；
 *    3. 实例化 drivers/{渠道}.php；渠道文件缺失时回落 demo，保证前台永不白屏。
 *  后台订单页/设置页展示渠道状态也走这里（all()）。
 * ============================================================================
 */

if (!defined('XM_INC')) {
    exit('Access Denied');
}

require_once __DIR__ . '/PayHttp.php';   // 驱动里的网关请求都依赖这个助手

class PayFactory
{
    /** @var array|null config.php 内容缓存 */
    private static $cfg = null;

    /** 合法渠道标识（drivers/ 目录文件名一一对应） */
    public static function channelNames()
    {
        return array('demo', 'wechat_qr', 'wechat_official', 'alipay', 'epay');
    }

    /** 可选模式 = 真实渠道 + auto（智能匹配全部已配置渠道） */
    public static function modeNames()
    {
        return array_merge(array('auto'), self::channelNames());
    }

    /** 渠道中文名（后台下拉/订单列表用） */
    public static function channelLabels()
    {
        return array(
            'auto'            => '智能匹配（全部已配置渠道）',
            'demo'            => '演示收银台（不真实收款）',
            'wechat_qr'       => '微信收款码（个人·人工确认）',
            'wechat_official' => '微信支付官方（企业/个体户）',
            'alipay'          => '支付宝官方（企业/个体户）',
            'epay'            => '第三方易支付（个人可用）',
        );
    }

    /**
     * 演示收银台独立开关（默认开启，保持老站行为）。
     * 关闭后：用户端不再出现演示充值/演示支付入口，已有演示订单也拒绝「模拟支付成功」。
     * 存后台「站点设置」JSON 的 demo_pay_enabled 字段（'0'=关闭）。
     */
    public static function demoEnabled()
    {
        if (function_exists('xm_setting')) {
            $flat = xm_setting('demo_pay_enabled', '');
            if ($flat !== '') return $flat !== '0';
        }
        $site = (class_exists('SettingRepository') && function_exists('xm_setting'))
            ? SettingRepository::getJson('site') : array();
        return !isset($site['demo_pay_enabled']) || (string)$site['demo_pay_enabled'] !== '0';
    }

    /** 是否还有可用的收款渠道（演示关闭时按真实渠道判断） */
    public static function cashEnabled()
    {
        if (self::demoEnabled()) return true;
        foreach (self::channelNames() as $name) {
            if ($name !== 'demo' && self::make($name)->available()) return true;
        }
        return false;
    }

    /** auto 模式实际使用的渠道：按优先级取第一个配置齐备的真实渠道 */
    public static function autoDriver()
    {
        foreach (array('wechat_official', 'alipay', 'wechat_qr', 'epay') as $name) {
            if (self::make($name)->available()) return $name;
        }
        return 'demo';   /* 没有任何真实渠道时的兜底（cashEnabled() 会提前拦住新单） */
    }

    /** config.php 内容（带缓存） */
    public static function config($section = null, $key = null, $default = null)
    {
        if (self::$cfg === null) {
            self::$cfg = require __DIR__ . '/config.php';

            /* ★ 2026-12-06：后台「收款渠道配置」保存的凭据覆盖文件默认值（xm_setting 的 pay_cfg JSON）。
                 需开通 pay_online 功能才生效；未开通时完全按 pay/config.php 文件配置，行为不变。 */
            if (class_exists('License') && License::has('pay_online')
                && function_exists('xm_setting')) {
                $dbRaw = xm_setting('pay_cfg', '');
                if (is_string($dbRaw) && $dbRaw !== '') {
                    $dbCfg = json_decode($dbRaw, true);
                    if (is_array($dbCfg)) {
                        foreach ($dbCfg as $sec => $kv) {
                            if (!is_array($kv) || !isset(self::$cfg[$sec])) continue;
                            foreach ($kv as $k => $val) {
                                if ($val !== '') self::$cfg[$sec][$k] = $val;
                            }
                        }
                    }
                }
            }
        }
        $v = self::$cfg;
        if ($section !== null) {
            $v = isset($v[$section]) ? $v[$section] : array();
            if ($key !== null) {
                return isset($v[$key]) ? $v[$key] : $default;
            }
        }
        return $v;
    }

    /** 后台在线配置页可编辑的字段定义（section => 字段列表） */
    public static function editableFields()
    {
        return array(
            'wechat_qr'       => array('account_name', 'qr_image', 'pay_note'),
            'wechat_official' => array('mchid', 'appid', 'serial_no', 'private_key', 'api_v3_key'),
            'alipay'          => array('app_id', 'gateway', 'app_private_key', 'alipay_public_key'),
            'epay'            => array('gateway', 'pid', 'key', 'type'),
        );
    }

    /**
     * 当前启用的渠道标识。
     * 优先级：后台「收款渠道配置 / 站点设置」（site JSON / xm_goods_cfg 全局，
     * bootstrap 时已被 applyOverrides 合并）> config 默认 demo。
     * 支持 auto = 智能匹配全部已配置渠道；值不在白名单一律按 demo 处理。
     */
    public static function currentMode()
    {
        $mode = '';
        if (isset($GLOBALS['xm_goods_cfg']['cash_pay_mode'])) {
            $mode = (string)$GLOBALS['xm_goods_cfg']['cash_pay_mode'];
        } elseif (function_exists('xm_setting')) {
            $site  = function_exists('SettingRepository') ? SettingRepository::getJson('site') : array();
            $mode  = is_array($site) && isset($site['cash_pay_mode']) ? (string)$site['cash_pay_mode'] : '';
        }
        return in_array($mode, self::modeNames(), true) ? $mode : 'demo';
    }

    /** 实例化渠道驱动；$name 为空取当前启用渠道；auto 解析为实际渠道；失败回落 demo */
    public static function make($name = null)
    {
        $name = $name === null ? self::currentMode() : (string)$name;
        if ($name === 'auto') {
            $name = self::autoDriver();
        }
        if (!in_array($name, self::channelNames(), true)) {
            $name = 'demo';
        }

        $file = __DIR__ . '/drivers/' . $name . '.php';
        if (!is_file($file)) {
            $name = 'demo';
            $file = __DIR__ . '/drivers/demo.php';
        }
        require_once __DIR__ . '/PayDriverInterface.php';   // 必须先于驱动加载
        require_once $file;

        $class = 'PayDriver_' . $name;   // 驱动类名约定：PayDriver_渠道标识
        return new $class();
    }

    /** 全部驱动实例（后台设置页展示各渠道配置状态用） */
    public static function all()
    {
        $list = array();
        foreach (self::channelNames() as $name) {
            $list[$name] = self::make($name);
        }
        return $list;
    }

    /* ------------------------------------------------------------------
     * 商品订单 / 金币充值单 结算路由
     * ------------------------------------------------------------------
     * 充值复用同一套渠道驱动与回调，单号以 RCH 开头区分。
     * 各驱动 handleNotify / 查单里不要直接调 OrderRepository::markPaid，
     * 统一走 settle()：自动分流到订单表或充值表（充值到账自动加金币）。
     * ------------------------------------------------------------------ */

    /** 是否充值单号（xm_recharge.trade_no 以 RCH 开头） */
    public static function isRecharge($tradeNo)
    {
        return stripos((string)$tradeNo, 'RCH') === 0;
    }

    /** 验签后的最终结算：充值单 → 加金币；商品订单 → 标记发货 */
    public static function settle($tradeNo)
    {
        require_once __DIR__ . '/RechargeRepository.php';
        return self::isRecharge($tradeNo)
            ? RechargeRepository::markPaid($tradeNo)
            : OrderRepository::markPaid($tradeNo);
    }

    /**
     * 按单号查应付金额（回调金额核对用，两边表都查）。
     * @return string|null '17.00' 这样的两位小数字符串；单号不存在返回 null
     */
    public static function payableAmount($tradeNo)
    {
        require_once __DIR__ . '/RechargeRepository.php';
        if (self::isRecharge($tradeNo)) {
            $rec = RechargeRepository::findByNo($tradeNo);
            return $rec ? (string)$rec['amount'] : null;
        }
        $order = OrderRepository::findByNo($tradeNo);
        return $order ? (string)$order['amount'] : null;
    }

    /* ------------------------------------------------------------------
     * 站点根 URL（http://host/子目录/）—— notify_url / return_url 必须
     * 是公网可访问的绝对地址，本地演示时是 http://localhost/ximei-self1.0/
     * 上线后自动跟随真实域名，无需改配置。
     * ------------------------------------------------------------------ */
    public static function siteUrl()
    {
        static $base = null;
        if ($base !== null) {
            return $base;
        }

        $https = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
              || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string)$_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https');
        $scheme = $https ? 'https' : 'http';
        $host   = isset($_SERVER['HTTP_HOST']) ? (string)$_SERVER['HTTP_HOST'] : 'localhost';
        $script = isset($_SERVER['SCRIPT_NAME']) ? str_replace('\\', '/', (string)$_SERVER['SCRIPT_NAME']) : '/pay/cashier.php';

        $dir = str_replace('\\', '/', dirname(dirname($script)));   // /pay/xxx.php → 站点根
        if ($dir === '/' || $dir === '.' || $dir === '\\') {
            $dir = '';
        }
        $dir = rtrim($dir, '/');

        $base = $scheme . '://' . $host . $dir . '/';
        return $base;
    }

    /** 异步通知地址（公网绝对地址，传给各网关） */
    public static function notifyUrl($driverName)
    {
        return self::siteUrl() . 'pay/notify.php?driver=' . urlencode($driverName);
    }

    /** 同步回跳地址 */
    public static function returnUrl($driverName)
    {
        return self::siteUrl() . 'pay/return.php?driver=' . urlencode($driverName);
    }

    /** 收银台地址（建单后跳过来用） */
    public static function cashierUrl($orderNo)
    {
        return self::siteUrl() . 'pay/cashier.php?no=' . urlencode($orderNo);
    }

    /** 支付日志：追加一行（时间 + 级别 + 内容），失败静默不影响交易 */
    public static function log($level, $msg)
    {
        $file = self::config('common', 'log_file', '');
        if ($file === '') {
            return;
        }
        $line = date('[Y-m-d H:i:s] ') . strtoupper($level) . ' ' . (string)$msg . "\n";
        @file_put_contents($file, $line, FILE_APPEND | LOCK_EX);
    }
}
