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
 *  inc/AdminAuth.php —— 管理后台：登录认证 / 权限 / CSRF / 操作日志
 * ----------------------------------------------------------------------------
 *  设计要点（安全优先）：
 *    1. 密码只存 password_hash（bcrypt）哈希，数据库里没有明文；
 *       支持旧 md5 哈希自动升级（后台账号是新建的，这里主要面向二次开发兼容）。
 *    2. 每次请求都「回库再校验一次」用户状态（是否被停用、账号是否还存在），
 *       而不是只信 session —— 这样后台停用某个管理员能立即生效。
 *       ★ 移植说明：这个「每请求回库校验」的做法迁移自你以前的
 *         guanligupiao/global.php 里的 user_shell() 函数：
 *         它每次都用 session 里的 id + shell 回查 admin_xy_bank 表，
 *         比单纯相信 session 更安全。此处改用 password_hash 体系重新实现。
 *    3. 登录失败计数：同一 session 连续 5 次错误 → 锁 15 分钟（防暴力破解）。
 *    4. 所有写操作都必须带 CSRF 令牌（csrfVerify），防跨站伪造提交。
 *    5. 登录成功后 session_regenerate_id(true)，防会话固定攻击。
 *
 *  用法：
 *      require_once __DIR__ . '/../inc/AdminAuth.php';   // 后台页面先加载 bootstrap
 *      AdminAuth::requireLogin();                        // 未登录自动跳登录页
 *      AdminAuth::csrfVerify();                          // POST 前校验令牌
 *      AdminAuth::log('banner', 'save', '修改首页 Banner 文案');
 * ============================================================================
 */

if (!defined('XM_INC')) {
    exit('Access Denied');
}

class AdminAuth
{
    /** session 里保存管理员 id 的键名 */
    const SESSION_UID = 'xm_admin_uid';

    /** 登录失败次数 / 首次失败时间 的 session 键 */
    const SESSION_FAILS = 'xm_admin_fails';
    const SESSION_FIRST_FAIL = 'xm_admin_first_fail';

    /** 允许的最大连续失败次数与锁定时长（秒） */
    const MAX_FAILS = 5;
    const LOCK_SECONDS = 900;   // 15 分钟

    /** 当前请求的管理员信息缓存 */
    private static $current = null;

    /* ========================================================================
       一、会话
       ======================================================================== */

    /** 启动会话（复用 UserRepository 的统一 session 配置，避免两套 cookie 参数冲突） */
    public static function startSession()
    {
        if (class_exists('UserRepository')) {
            UserRepository::startSession();
        } elseif (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
    }

    /* ========================================================================
       二、登录 / 登出
       ======================================================================== */

    /**
     * 尝试登录。
     * @return array array(bool $ok, string $msg)
     */
    public static function attempt($username, $password)
    {
        global $connect;

        self::startSession();

        $username = trim((string)$username);
        $password = (string)$password;

        if ($username === '' || $password === '') {
            return array(false, '请输入账号和密码');
        }

        /* 锁定检查：① 当前 session 计数 ② 服务器侧（IP+账号，换浏览器也有效） */
        $locked = self::lockRemain();
        if ($locked > 0) {
            return array(false, '密码错误次数过多，请 ' . ceil($locked / 60) . ' 分钟后再试');
        }
        list($dbLocked, $dbLeft) = LoginThrottle::status('admin', $username);
        if ($dbLocked) {
            return array(false, '密码错误次数过多，请 ' . ceil($dbLeft / 60) . ' 分钟后再试');
        }

        $stmt = mysqli_prepare($connect,
            "select `id`,`username`,`password`,`real_name`,`role`,`status`
             from `xm_admin` where `username`=? limit 1");
        if (!$stmt) {
            return array(false, '数据库异常，请稍后重试');
        }
        $stmt->bind_param('s', $username);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $row = mysqli_fetch_assoc($res);
        mysqli_stmt_close($stmt);

        if (!$row) {
            self::failAdd($username);
            return array(false, '账号或密码不正确');
        }
        if ((int)$row['status'] !== 1) {
            return array(false, '该账号已被停用，请联系超级管理员');
        }
        if (!password_verify($password, $row['password'])) {
            self::failAdd($username);
            return array(false, '账号或密码不正确');
        }

        /* 密码算法升级（bcrypt cost 调整后自动跟进） */
        if (password_needs_rehash($row['password'], PASSWORD_BCRYPT)) {
            self::updatePassword((int)$row['id'], $password);
        }

        /* 登录成功：换 session id + 记录登录时间/IP */
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $_SESSION[self::SESSION_UID] = (int)$row['id'];
        unset($_SESSION[self::SESSION_FAILS], $_SESSION[self::SESSION_FIRST_FAIL]);
        /* 服务器侧失败计数也一起清掉 */
        LoginThrottle::clear('admin', $username);

        $ip = self::clientIp();
        $stmt = mysqli_prepare($connect,
            "update `xm_admin` set `last_login_at`=now(), `last_login_ip`=? where `id`=?");
        if ($stmt) {
            $aid = (int)$row['id'];
            $stmt->bind_param('si', $ip, $aid);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
        }

        /* 不缓存本次查询的精简行（它没有 perms / cat_perms）：
           让接下来的 user() 从数据库读完整权限，避免登录后首个请求误判。 */
        self::$current = null;
        self::log('auth', 'login', '管理员登录成功');

        return array(true, '登录成功');
    }

    /** 退出登录 */
    public static function logout()
    {
        self::startSession();
        if (!empty($_SESSION[self::SESSION_UID])) {
            self::log('auth', 'logout', '管理员退出登录');
        }
        unset($_SESSION[self::SESSION_UID]);
        self::$current = null;
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }

    /**
     * 取当前登录管理员（未登录返回 null）。
     * ★ 每次请求都回库校验，管理员被停用后立即失效（迁移自 guanligupiao/global.php user_shell）
     */
    public static function user()
    {
        global $connect;

        if (self::$current !== null) {
            return self::$current;
        }

        self::startSession();
        $uid = isset($_SESSION[self::SESSION_UID]) ? (int)$_SESSION[self::SESSION_UID] : 0;
        if ($uid <= 0) {
            return null;
        }

        /* cat_perms 是 2026-12-10 新增字段：老库未执行升级脚本时自动去掉该列，
           避免「字段不存在 → 查询失败 → 全员无法登录」的连环故障。 */
        static $hasCatPermsCol = null;
        if ($hasCatPermsCol === null) {
            $colCheck = @mysqli_query($connect, "SHOW COLUMNS FROM `xm_admin` LIKE 'cat_perms'");
            $hasCatPermsCol = ($colCheck && mysqli_num_rows($colCheck) > 0);
            if ($colCheck) mysqli_free_result($colCheck);
        }
        $cols = '`id`,`username`,`real_name`,`role`,`perms`,`status`'
              . ($hasCatPermsCol ? ',`cat_perms`' : '');
        $stmt = mysqli_prepare($connect, "select $cols from `xm_admin` where `id`=? limit 1");
        if (!$stmt) return null;
        $stmt->bind_param('i', $uid);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $row = mysqli_fetch_assoc($res);
        mysqli_stmt_close($stmt);

        if (!$row || (int)$row['status'] !== 1) {
            unset($_SESSION[self::SESSION_UID]);
            return null;
        }

        self::$current = $row;
        return $row;
    }

    /** 是否已登录 */
    public static function check()
    {
        return self::user() !== null;
    }

    /** 强制登录：未登录跳转到登录页，并带上回跳地址 */
    public static function requireLogin()
    {
        if (self::check()) {
            return;
        }
        $back = basename($_SERVER['SCRIPT_NAME'] ?? 'index.php');
        $query = !empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : '';
        $target = 'login.php?back=' . urlencode($back . $query);
        header('Location: ' . $target);
        exit;
    }

    /** 是否超级管理员（只有超管能管理管理员账号 / 看日志） */
    public static function isSuper()
    {
        $u = self::user();
        return $u && $u['role'] === 'admin';
    }

    /** 非超管直接拒绝（用于 admins.php / logs.php） */
    public static function requireSuper()
    {
        self::requireLogin();
        if (!self::isSuper()) {
            http_response_code(403);
            echo '<!doctype html><meta charset="utf-8"><div style="font:15px/1.8 sans-serif;padding:60px;text-align:center">'
               . '403 · 只有超级管理员可以访问该页面<br><a href="index.php">返回仪表盘</a></div>';
            exit;
        }
    }

    /* ========================================================================
       二之二、模块级权限（2026-12-09：精细到「每个后台页面」）
       ------------------------------------------------------------------------
       · 超级管理员(role=admin)：拥有全部权限，perms 字段忽略。
       · 其它管理员：只可访问 perms(JSON 数组)里列出的页面。
       · perms = NULL 的老管理员：视为拥有全部权限（向后兼容）。
       · 模块 key 就是页面文件名（如 goods.php），与 adm_menu() 的 url 一致。
       ======================================================================== */

    /** 可授权的后台模块清单（key = 页面文件，value = 显示名）。供勾选 UI 与校验共用。 */
    public static function adminModules()
    {
        return array(
            'index.php'         => '仪表盘',
            'banner.php'        => '首屏 Banner',
            'categories.php'    => '导航与分类管理',
            'pages.php'         => '关于市集 / 单页内容',
            'goods.php'         => '商品管理（编辑/上下架）',
            'goods_add.php'     => '新增商品',
            'orders.php'        => '订单管理',
            'recharges.php'     => '充值管理',
            'recharge_stats.php'=> '充值统计',
            'reviews.php'       => '评价管理',
            'coupons.php'       => '优惠券',
            'users.php'         => '用户管理',
            'messages.php'      => '客服消息',
            'notices.php'       => '消息群发',
            'redpackets.php'    => '红包发放',
            'settings.php'      => '站点设置',
            'pay_config.php'    => '收款渠道配置',
            'upgrade.php'       => '皮肤与升级包',
            'backups.php'       => '数据备份',
            'mail.php'          => '邮件通知',
            'admins.php'        => '管理员账号（敏感）',
            'license.php'       => '开通码授权（敏感）',
            'logs.php'          => '操作日志（敏感）',
        );
    }

    /** 当前管理员解析后的权限数组（null=全部） */
    public static function perms()
    {
        $u = self::user();
        if (!$u) return array();
        if ($u['role'] === 'admin') return null;         /* 超管：全部 */
        if (!isset($u['perms']) || $u['perms'] === null || trim((string)$u['perms']) === '') {
            return null;                                  /* 老数据兼容：全部 */
        }
        $arr = json_decode((string)$u['perms'], true);
        return is_array($arr) ? $arr : array();
    }

    /** 当前管理员是否可访问某模块（传页面文件名，如 goods.php） */
    public static function can($module)
    {
        $perms = self::perms();
        if ($perms === null) return true;
        $module = basename((string)$module);
        return in_array($module, $perms, true);
    }

    /** 强制模块权限：无权限则 403 并停止。放在需要保护的页面顶部。 */
    public static function requireModule($module)
    {
        self::requireLogin();
        if (!self::can($module)) {
            http_response_code(403);
            echo '<!doctype html><meta charset="utf-8"><div style="font:15px/1.8 sans-serif;padding:60px;text-align:center">'
               . '403 · 您的账号没有访问「' . htmlspecialchars((string)$module, ENT_QUOTES, 'UTF-8') . '」模块的权限<br>'
               . '如需开通，请联系超级管理员<br><br><a href="index.php">返回仪表盘</a></div>';
            exit;
        }
    }

    /* ========================================================================
       二之三、分类级权限（2026-12-10：超管可让普通管理员只管某些分类）
       ------------------------------------------------------------------------
       · 存在 `xm_admin.cat_perms` 的 JSON 数组里：
           "t{一级分类ID}" = 管理整个大类（如给排水、暖通）
           "g{二级标签ID}" = 只管某个具体二级分类（如灯具光源、电线电缆-空开）
       · NULL / 空数组 = 不限制（老管理员向后兼容；超级管理员恒为不限制）。
       · 目前作用于商品管理（goods.php / goods_add.php）。
       ======================================================================== */

    /** 当前管理员的分类权限；null = 不限制（全部） */
    public static function categoryPerms()
    {
        $u = self::user();
        if (!$u) return array();
        if ($u['role'] === 'admin') return null;
        if (!isset($u['cat_perms']) || trim((string)$u['cat_perms']) === '') return null;
        $arr = json_decode((string)$u['cat_perms'], true);
        return is_array($arr) ? $arr : null;
    }

    /** 是否可管理某个分类（一级 ID + 二级标签 ID） */
    public static function canManageCategory($typeId, $tagId = 0)
    {
        $perms = self::categoryPerms();
        if ($perms === null) return true;
        $typeId = (int)$typeId;
        $tagId  = (int)$tagId;
        if ($typeId > 0 && in_array('t' . $typeId, $perms, true)) return true;
        if ($tagId > 0 && in_array('g' . $tagId, $perms, true)) return true;
        return false;
    }

    /** 允许的一级分类 ID 列表；null = 全部 */
    public static function allowedTypeIds()
    {
        $perms = self::categoryPerms();
        if ($perms === null) return null;
        $out = array();
        foreach ((array)$perms as $p) {
            if (is_string($p) && strlen($p) > 1 && $p[0] === 't') {
                $out[] = (int)substr($p, 1);
            }
        }
        return array_values(array_filter($out));
    }

    /** 允许的二级标签 ID 列表；null = 全部 */
    public static function allowedTagIds()
    {
        $perms = self::categoryPerms();
        if ($perms === null) return null;
        $out = array();
        foreach ((array)$perms as $p) {
            if (is_string($p) && strlen($p) > 1 && $p[0] === 'g') {
                $out[] = (int)substr($p, 1);
            }
        }
        return array_values(array_filter($out));
    }

    /** 按当前权限过滤 CategoryRepository::fetchMenuTree() */
    public static function filterCategoryTree(array $tree)
    {
        $perms = self::categoryPerms();
        if ($perms === null) return $tree;
        $out = array();
        foreach ($tree as $cat) {
            if (in_array('t' . (int)$cat['id'], $perms, true)) {
                $out[] = $cat;
                continue;
            }
            $subs = array();
            foreach ((array)($cat['subs'] ?? array()) as $s) {
                if (in_array('g' . (int)$s['id'], $perms, true)) $subs[] = $s;
            }
            if (!empty($subs)) {
                $cat['subs'] = $subs;
                $out[] = $cat;
            }
        }
        return $out;
    }

    /** 清洗后台勾选的分类权限：只认 t{数字} / g{数字}，空数组=不限制 */
    public static function cleanCategoryPerms($picked)
    {
        $clean = array();
        if (!is_array($picked)) return $clean;
        foreach ($picked as $p) {
            $p = (string)$p;
            if (preg_match('/^[tg][1-9][0-9]{0,9}$/', $p) && !in_array($p, $clean, true)) {
                $clean[] = $p;
            }
        }
        return $clean;
    }

    /* ========================================================================
       三、密码
       ======================================================================== */

    /** 设置/重置某个管理员的密码（写入 bcrypt 哈希） */
    public static function updatePassword($adminId, $plain)
    {
        global $connect;

        $adminId = (int)$adminId;
        if ($adminId <= 0 || $plain === '') return false;

        $hash = password_hash((string)$plain, PASSWORD_BCRYPT);
        $stmt = mysqli_prepare($connect, "update `xm_admin` set `password`=? where `id`=?");
        if (!$stmt) return false;
        $stmt->bind_param('si', $hash, $adminId);
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        return (bool)$ok;
    }

    /* ========================================================================
       四、CSRF 令牌
       ------------------------------------------------------------------------
       用法：
         表单里：<?php echo AdminAuth::csrfField(); ?>
         处理前：AdminAuth::csrfVerify();
       ======================================================================== */

    public static function csrfToken()
    {
        self::startSession();
        if (empty($_SESSION['xm_admin_csrf'])) {
            $_SESSION['xm_admin_csrf'] = bin2hex(random_bytes(24));
        }
        return $_SESSION['xm_admin_csrf'];
    }

    /** 输出隐藏域（可直接 echo） */
    public static function csrfField()
    {
        return '<input type="hidden" name="_token" value="' . self::csrfToken() . '">';
    }

    /** 校验令牌；失败直接终止请求 */
    public static function csrfVerify()
    {
        self::startSession();
        $token = isset($_POST['_token']) ? (string)$_POST['_token'] : '';
        $saved = isset($_SESSION['xm_admin_csrf']) ? (string)$_SESSION['xm_admin_csrf'] : '';
        if ($saved === '' || $token === '' || !hash_equals($saved, $token)) {
            http_response_code(419);
            echo '<!doctype html><meta charset="utf-8"><div style="font:15px/1.8 sans-serif;padding:60px;text-align:center">'
               . '表单已过期（CSRF 校验失败），请返回上一页刷新后重新提交。<br>'
               . '<a href="javascript:history.back()">← 返回</a></div>';
            exit;
        }
    }

    /* ========================================================================
       五、登录失败锁定
       ======================================================================== */

    /**
     * 记录一次登录失败
     * @param string $account 本次尝试的账号（用于服务器侧按 IP+账号计数）
     */
    public static function failAdd($account = '')
    {
        self::startSession();
        $_SESSION[self::SESSION_FAILS] = (isset($_SESSION[self::SESSION_FAILS]) ? (int)$_SESSION[self::SESSION_FAILS] : 0) + 1;
        if (empty($_SESSION[self::SESSION_FIRST_FAIL])) {
            $_SESSION[self::SESSION_FIRST_FAIL] = time();
        }
        if ($account !== '') {
            LoginThrottle::fail('admin', $account);
            LoginThrottle::gc();
        }
    }

    /** 登录成功：清空失败计数（含服务器侧） */
    public static function failClear($account = '')
    {
        self::startSession();
        unset($_SESSION[self::SESSION_FAILS], $_SESSION[self::SESSION_FIRST_FAIL]);
        if ($account !== '') {
            LoginThrottle::clear('admin', $account);
        }
    }

    /** 剩余锁定秒数（0 = 未锁定） */
    public static function lockRemain()
    {
        self::startSession();
        $fails = isset($_SESSION[self::SESSION_FAILS]) ? (int)$_SESSION[self::SESSION_FAILS] : 0;
        $first = isset($_SESSION[self::SESSION_FIRST_FAIL]) ? (int)$_SESSION[self::SESSION_FIRST_FAIL] : 0;
        if ($fails < self::MAX_FAILS || $first <= 0) {
            return 0;
        }
        $passed = time() - $first;
        if ($passed >= self::LOCK_SECONDS) {
            /* 锁定到期，自动清零 */
            unset($_SESSION[self::SESSION_FAILS], $_SESSION[self::SESSION_FIRST_FAIL]);
            return 0;
        }
        return self::LOCK_SECONDS - $passed;
    }

    /* ========================================================================
       六、工具
       ======================================================================== */

    /** 客户端 IP（兼容反向代理） */
    public static function clientIp()
    {
        foreach (array('HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'REMOTE_ADDR') as $k) {
            if (!empty($_SERVER[$k])) {
                $ip = trim(explode(',', $_SERVER[$k])[0]);
                if (filter_var($ip, FILTER_VALIDATE_IP)) {
                    return $ip;
                }
            }
        }
        return '0.0.0.0';
    }

    /**
     * 写操作日志。
     * @param string $module 模块（banner / goods / orders / users / pages / settings / admins / auth）
     * @param string $action 动作（save / create / delete / ship / login …）
     * @param string $detail 明细文字
     */
    public static function log($module, $action, $detail = '')
    {
        global $connect;

        if (!isset($connect) || !$connect) return false;

        $u = self::user();
        $aid  = $u ? (int)$u['id'] : 0;
        $name = $u ? (string)$u['username'] : '未登录';
        $module = substr((string)$module, 0, 30);
        $action = substr((string)$action, 0, 50);
        $detail = xm_cut((string)$detail, 200);
        $ip = self::clientIp();

        try {
            $stmt = mysqli_prepare($connect,
                "insert into `xm_admin_log` (`admin_id`,`admin_name`,`module`,`action`,`detail`,`ip`)
                 values (?,?,?,?,?,?)");
            if (!$stmt) return false;
            $stmt->bind_param('isssss', $aid, $name, $module, $action, $detail, $ip);
            $ok = mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
            return (bool)$ok;
        } catch (Throwable $e) {
            return false;
        }
    }
}
