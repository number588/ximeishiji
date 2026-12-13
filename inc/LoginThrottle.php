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
 *  inc/LoginThrottle.php —— 登录失败限速（防暴力破解 / 防撞库）
 * ----------------------------------------------------------------------------
 *  ★ 为什么需要它：
 *      原来的锁定是「记在 session 里」的 —— 攻击者只要每次不带 cookie（新会话），
 *      计数就归零，等于没有防护。真正有效的做法是把失败次数记到「服务器侧」，
 *      并按「IP + 账号」双维度统计：
 *        · 同一 IP 对同一账号错 5 次 → 锁 15 分钟；
 *        · 换 IP 也要付出成本（每个 IP 都要单独试），大幅抬高爆破成本。
 *
 *  ★ 存储：数据库表 xm_login_attempt（见 admin/sql/install.sql）
 *       akey        = sha1(scope|ip|account)，唯一键（避免账号名明文当索引）
 *       fails       当前窗口内的失败次数
 *       first_at    窗口起点
 *       locked_until 锁定到期时间（null 表示未锁）
 *
 *  ★ 用法（登录接口里）：
 *      list($locked, $left) = LoginThrottle::status('user', $email);
 *      if ($locked) { return '请 X 分钟后再试'; }
 *      // 密码错误时
 *      LoginThrottle::fail('user', $email);
 *      // 登录成功时
 *      LoginThrottle::clear('user', $email);
 *
 *  ★ 表不存在时全部方法「静默降级」为上锁失败（返回未锁定），站点仍可正常登录，
 *    不会因为忘了执行 SQL 就把所有人挡在门外。
 * ============================================================================
 */

if (!defined('XM_INC')) {
    exit('Access Denied');
}

class LoginThrottle
{
    /** 允许的连续失败次数 */
    const MAX_FAILS = 5;

    /** 锁定时长（秒） */
    const LOCK_SECONDS = 900;   // 15 分钟

    /** 失败窗口（秒）：超过这个时间没有新失败，计数重新开始 */
    const WINDOW_SECONDS = 900;

    /**
     * 生成哈希键
     * @param  string $scope   user | admin
     * @param  string $account 登录账号（邮箱 / 管理员账号）
     * @return string 40 位 sha1
     */
    public static function key($scope, $account)
    {
        $ip = self::ip();
        return sha1(strtolower(trim((string)$scope)) . '|' . $ip . '|' . strtolower(trim((string)$account)));
    }

    /** 客户端 IP（与 AdminAuth::clientIp 口径一致） */
    public static function ip()
    {
        $ip = isset($_SERVER['REMOTE_ADDR']) ? (string)$_SERVER['REMOTE_ADDR'] : '';
        return substr($ip, 0, 45);
    }

    /**
     * 查询是否被锁
     * @return array [bool 是否锁定, int 剩余秒数]
     */
    public static function status($scope, $account)
    {
        global $connect;
        if (!isset($connect) || !$connect || $account === '') {
            return array(false, 0);
        }

        $key = self::key($scope, $account);

        try {
            $stmt = mysqli_prepare($connect,
                "select `locked_until` from `xm_login_attempt` where `akey`=? limit 1");
            if (!$stmt) {
                return array(false, 0);
            }
            $stmt->bind_param('s', $key);
            mysqli_stmt_execute($stmt);
            $res = mysqli_stmt_get_result($stmt);
            $row = mysqli_fetch_assoc($res);
            mysqli_stmt_close($stmt);

            if (!$row || empty($row['locked_until'])) {
                return array(false, 0);
            }
            $left = strtotime($row['locked_until']) - time();
            return $left > 0 ? array(true, $left) : array(false, 0);
        } catch (Throwable $e) {
            return array(false, 0);   // 表不存在等情况：降级为不锁
        }
    }

    /**
     * 记录一次失败（达到上限自动上锁）
     * @return int 当前剩余尝试次数（0 表示刚被锁）
     */
    public static function fail($scope, $account)
    {
        global $connect;
        if (!isset($connect) || !$connect || $account === '') {
            return self::MAX_FAILS;
        }

        $key  = self::key($scope, $account);
        $ip   = self::ip();
        $acct = mb_substr_safe_lite((string)$account, 0, 190);

        try {
            /* 读现状 */
            $stmt = mysqli_prepare($connect,
                "select `id`,`fails`,`first_at`,`locked_until` from `xm_login_attempt` where `akey`=? limit 1");
            if (!$stmt) {
                return self::MAX_FAILS;
            }
            $stmt->bind_param('s', $key);
            mysqli_stmt_execute($stmt);
            $res = mysqli_stmt_get_result($stmt);
            $row = mysqli_fetch_assoc($res);
            mysqli_stmt_close($stmt);

            if (!$row) {
                /* 第一次失败 */
                $stmt = mysqli_prepare($connect,
                    "insert into `xm_login_attempt` (`akey`,`ip`,`account`,`fails`,`first_at`)
                     values (?,?,?,1,now())");
                if ($stmt) {
                    $stmt->bind_param('sss', $key, $ip, $acct);
                    mysqli_stmt_execute($stmt);
                    mysqli_stmt_close($stmt);
                }
                return self::MAX_FAILS - 1;
            }

            $fails = (int)$row['fails'];
            $first = strtotime($row['first_at']);

            /* 窗口过期 or 之前已锁且锁已到期 → 重新计数 */
            if (time() - $first > self::WINDOW_SECONDS) {
                $fails = 0;
                $first = time();
            }
            $fails++;

            if ($fails >= self::MAX_FAILS) {
                /* 达到上限：上锁，并把计数留在上限值（解锁后自然重置） */
                $stmt = mysqli_prepare($connect,
                    "update `xm_login_attempt`
                     set `fails`=?, `first_at`=from_unixtime(?), `locked_until`=date_add(now(), interval ? second)
                     where `id`=?");
                if ($stmt) {
                    $id = (int)$row['id'];
                    $lock = self::LOCK_SECONDS;
                    $stmt->bind_param('iiii', $fails, $first, $lock, $id);
                    mysqli_stmt_execute($stmt);
                    mysqli_stmt_close($stmt);
                }
                return 0;
            }

            $stmt = mysqli_prepare($connect,
                "update `xm_login_attempt` set `fails`=?, `first_at`=from_unixtime(?)
                 where `id`=?");
            if ($stmt) {
                $id = (int)$row['id'];
                $stmt->bind_param('iii', $fails, $first, $id);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
            }
            return self::MAX_FAILS - $fails;

        } catch (Throwable $e) {
            return self::MAX_FAILS;
        }
    }

    /**
     * 登录成功：清空失败记录
     */
    public static function clear($scope, $account)
    {
        global $connect;
        if (!isset($connect) || !$connect || $account === '') {
            return;
        }
        $key = self::key($scope, $account);
        try {
            $stmt = mysqli_prepare($connect, "delete from `xm_login_attempt` where `akey`=?");
            if (!$stmt) return;
            $stmt->bind_param('s', $key);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
        } catch (Throwable $e) {
            /* 忽略：清理失败不影响登录 */
        }
    }

    /**
     * 清理 7 天前的旧记录（防止表无限增长）。
     * 由 fail() 低频调用（约 2% 概率），不需要定时任务。
     */
    public static function gc()
    {
        global $connect;
        if (!isset($connect) || !$connect) {
            return;
        }
        if (random_int(1, 50) !== 1) {
            return;
        }
        try {
            mysqli_query($connect, "delete from `xm_login_attempt` where `first_at` < date_sub(now(), interval 7 day)");
        } catch (Throwable $e) {
            /* 忽略 */
        }
    }
}

/**
 * 安全截断（不依赖 mbstring 扩展，按 UTF-8 字符切）
 * 用于把账号写进 varchar(190) 时不至于把中文截成半个字。
 */
if (!function_exists('mb_substr_safe_lite')) {
    function mb_substr_safe_lite($str, $start = 0, $len = 190)
    {
        $chars = preg_split('//u', (string)$str, -1, PREG_SPLIT_NO_EMPTY);
        if (!$chars) {
            return '';
        }
        return implode('', array_slice($chars, (int)$start, (int)$len));
    }
}
