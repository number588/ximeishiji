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
 *  inc/SettingRepository.php —— 键值配置读写（后台可改，前台即时生效）
 * ----------------------------------------------------------------------------
 *  为什么要有这个类？
 *    网站原来把 Banner 文案、注册送币等配置写死在 inc/config.php 里，
 *    后台无法修改。本类把这些配置搬到数据库表 xm_setting（键 → JSON 值），
 *    前台启动时读出来覆盖 config.php 的默认值：
 *        config.php 里的值 = 默认值（保底，数据库没数据也不影响网站运行）
 *        xm_setting 里的值 = 后台修改后的值（优先级更高）
 *
 *  表结构：xm_setting(skey, svalue, updated_at)，建表语句见 admin/sql/install.sql
 *
 *  对外方法：
 *    SettingRepository::all()                读取全部配置（静态缓存，一次请求只查一次）
 *    SettingRepository::get($key, $default)  读单个配置（字符串）
 *    SettingRepository::set($key, $value)    写单个配置
 *    SettingRepository::setMany($kv)         批量写
 *    SettingRepository::getJson($key)        读 JSON 配置（返回数组，失败返回空数组）
 *    SettingRepository::setJson($key, $data) 写 JSON 配置
 *    SettingRepository::applyOverrides()     把后台配置覆盖到全局 config 变量（bootstrap 调用）
 *
 *  全局助手函数：
 *    xm_setting('site_name', '西美市集')      模板里读配置，带默认值
 * ============================================================================
 */

if (!defined('XM_INC')) {
    exit('Access Denied');
}

class SettingRepository
{
    /** 静态缓存：一次请求内只查一次数据库 */
    private static $cache = null;

    /** 表是否可用（表不存在时全站仍能正常跑，只是后台配置不生效） */
    private static $tableOk = null;

    /**
     * 读取全部配置。
     * @return array skey => svalue（字符串）
     */
    public static function all()
    {
        global $connect;

        if (self::$cache !== null) {
            return self::$cache;
        }
        self::$cache = array();

        if (!isset($connect) || !$connect) {
            return self::$cache;
        }

        try {
            $res = mysqli_query($connect, "select `skey`,`svalue` from `xm_setting`");
            if ($res) {
                while ($row = mysqli_fetch_assoc($res)) {
                    self::$cache[$row['skey']] = $row['svalue'];
                }
                self::$tableOk = true;
            } else {
                self::$tableOk = false;
            }
        } catch (Throwable $e) {
            /* 表还没建（没跑 install.sql）时静默降级，前台不能因此白屏 */
            self::$tableOk = false;
        }

        return self::$cache;
    }

    /** 读取单个配置（字符串） */
    public static function get($key, $default = '')
    {
        $all = self::all();
        return array_key_exists($key, $all) ? $all[$key] : $default;
    }

    /** 写入单个配置（存在则更新） */
    public static function set($key, $value)
    {
        global $connect;

        $key = trim((string)$key);
        if ($key === '' || !isset($connect) || !$connect) {
            return false;
        }

        try {
            $stmt = mysqli_prepare($connect,
                "insert into `xm_setting` (`skey`,`svalue`) values (?,?)
                 on duplicate key update `svalue`=values(`svalue`), `updated_at`=now()");
            if (!$stmt) return false;
            $val = (string)$value;
            $stmt->bind_param('ss', $key, $val);
            $ok = mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
            self::$cache = null;      /* 清缓存，保证同一请求后续读取是新值 */
            return (bool)$ok;
        } catch (Throwable $e) {
            return false;
        }
    }

    /** 批量写入：array('site' => '...', 'banner' => '...') */
    public static function setMany(array $kv)
    {
        $ok = true;
        foreach ($kv as $k => $v) {
            if (!self::set($k, $v)) {
                $ok = false;
            }
        }
        return $ok;
    }

    /** 读取 JSON 配置，返回数组（解析失败返回空数组） */
    public static function getJson($key)
    {
        $raw = self::get($key, '');
        if ($raw === '') {
            return array();
        }
        $data = json_decode($raw, true);
        return is_array($data) ? $data : array();
    }

    /** 写入 JSON 配置 */
    public static function setJson($key, $data)
    {
        /* JSON_UNESCAPED_UNICODE：中文不转成 \uXXXX，后台/数据库里可读 */
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            return false;
        }
        return self::set($key, $json);
    }

    /* ========================================================================
       一、站点级覆盖：把后台配置合并进 config.php 默认值
       ------------------------------------------------------------------------
       在 inc/bootstrap.php 里调用一次，之后所有页面拿到的都是「后台改过的值」。
       ======================================================================== */
    public static function applyOverrides()
    {
        /* ---------- 1. Banner：整组覆盖（后台保存的是完整 Banner 配置 JSON） ---------- */
        $bannerSaved = self::getJson('banner');
        if (!empty($bannerSaved) && isset($GLOBALS['xm_banner_cfg']) && is_array($GLOBALS['xm_banner_cfg'])) {
            foreach ($bannerSaved as $k => $v) {
                $GLOBALS['xm_banner_cfg'][$k] = $v;
            }
        }

        /* ---------- 2. 站点基础设置：逐项覆盖（没设置过的项保留 config 默认值） ---------- */
        $site = self::getJson('site');
        if (empty($site)) {
            return;
        }

        /* 新用户注册赠送金币 */
        if (isset($site['register_coins']) && $site['register_coins'] !== '') {
            $GLOBALS['xm_goods_cfg']['register_coins'] = round((float)$site['register_coins'], 2);
        }
        /* 现金支付模式：demo = 模拟收银台 */
        if (!empty($site['cash_pay_mode'])) {
            $GLOBALS['xm_goods_cfg']['cash_pay_mode'] = (string)$site['cash_pay_mode'];
        }
        /* 商品列表每页条数（首页 / 分类页共用） */
        if (!empty($site['page_size'])) {
            $size = (int)$site['page_size'];
            if ($size >= 6 && $size <= 120) {
                $GLOBALS['xm_page_cfg']['size'] = $size;
            }
        }
        /* 首页商品区标题 */
        if (!empty($site['default_title'])) {
            $GLOBALS['xm_default_title'] = (string)$site['default_title'];
        }
        /* 首页顶部导航快捷入口（一行一个：文字|链接）由后台编辑，留空则用默认 */
        if (!empty($site['nav_links']) && is_array($site['nav_links'])) {
            $GLOBALS['xm_nav_links'] = $site['nav_links'];
        }
    }

    /* ========================================================================
       二、Banner 专用读写（后台 banner.php 用）
       ======================================================================== */

    /**
     * 取「当前生效的 Banner 配置」= config.php 默认值 + 数据库已保存值。
     * @param  array $defaults inc/config.php 里的 $xm_banner_cfg
     * @return array
     */
    public static function banner(array $defaults)
    {
        $saved = self::getJson('banner');
        if (empty($saved)) {
            return $defaults;
        }
        foreach ($saved as $k => $v) {
            $defaults[$k] = $v;
        }
        return $defaults;
    }

    /** 保存 Banner 配置 */
    public static function saveBanner(array $cfg)
    {
        return self::setJson('banner', $cfg);
    }
}

/* ============================================================================
 *  全局助手：模板里读站点配置（带默认值）
 *  用法：<?php echo xm_text(xm_setting('site_name', '西美市集')); ?>
 *  ★ 移植说明：本助手参照 guanligupiao/global.php 中 h() 的「一处定义、处处可用」
 *    思路封装，但本站统一走 Html 转义函数 xm_text()，不使用旧的 h()。
 * ========================================================================== */
if (!function_exists('xm_setting')) {
    function xm_setting($key, $default = '')
    {
        $all = SettingRepository::all();
        if (array_key_exists($key, $all)) {
            return $all[$key];
        }

        /* site 组里存的是 JSON，允许用 "site.xxx" 直接取子项 */
        if (strpos((string)$key, '.') !== false) {
            list($group, $sub) = explode('.', $key, 2);
            $json = SettingRepository::getJson($group);
            if (array_key_exists($sub, $json)) {
                return $json[$sub];
            }
        }

        /* 兼容写法：后台存的是 site JSON（skey='site'），但很多地方图省事直接写
           xm_setting('site_name')。这里补一次 site 组的兜底查找，
           否则「站点名称」在后台标题、邮件正文里永远是默认值（2026-10-29 修复）。 */
        $siteJson = SettingRepository::getJson('site');
        if (is_array($siteJson) && array_key_exists((string)$key, $siteJson)) {
            return $siteJson[$key];
        }

        return $default;
    }
}
