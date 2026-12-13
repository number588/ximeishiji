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
 *  inc/UserRepository.php —— 用户账户（数据表：news_user_vip_2）
 * ----------------------------------------------------------------------------
 *  ★ 用户体系统一使用数据库 jiancai168 的 news_user_vip_2 表：
 *      zuser          登录邮箱
 *      pssw           密码（老用户 md5，新用户 bcrypt，登录时自动升级，见 verifyPassword）
 *      xm_nickname    网名（站内显示名）
 *      xm_avatar      头像文件名（assets/avatars/ 下的 svg，如 m03.svg）
 *      xm_coins       金币余额（decimal，购物/充值用）
 *      xm_last_login  最后登录时间
 *      regs_date      注册日期
 *
 *  常用方法：
 *    startSession()              启动 session
 *    register(...)               注册（需要邮箱验证码）
 *    login($email,$password)     登录
 *    currentUser()               当前登录用户（null = 未登录）
 *    logout()
 *    displayName($user)          显示名：网名优先，其次邮箱前缀
 *    avatarUrl($user)            头像地址（默认男 01）
 *    addCoins / trySpendCoins    金币充值 / 购物扣款（原子）
 *    updateNickname / updateAvatar / changePassword
 *    favoriteIds / toggleFavorite / listFavorites
 * ============================================================================
 */

if (!defined('XM_INC')) {
    exit('Access Denied');
}

class UserRepository
{
    const AVATAR_DIR = 'assets/avatars/';   // 头像目录（相对站点根）

    /* ===================== session ===================== */

    public static function startSession()
    {
        if (session_status() === PHP_SESSION_NONE) {
            /* HTTPS 环境下 cookie 带 secure 标记（HTTP 本地调试自动关闭，见 xm_is_https） */
            session_set_cookie_params(array(
                'httponly' => true,
                'samesite' => 'Lax',
                'secure'   => function_exists('xm_is_https') ? xm_is_https() : false,
            ));
            session_start();
        }
    }

    public static function logout()
    {
        self::startSession();
        unset($_SESSION['xm_uid'], $_SESSION['xm_uname']);
    }

    /* ===================== 注册 / 登录 ===================== */

    /**
     * 注册（需要邮箱验证码）
     * @param string $email    邮箱（即登录账号）
     * @param string $password 密码（≥6 位）
     * @param string $nickname 网名
     * @param string $sex      '男' / '女'
     * @param string $code     邮箱验证码
     * @return array [bool, int|string] 成功时第二个值是新用户 id
     */
    public static function register($email, $password, $nickname, $sex, $code)
    {
        global $connect, $xm_goods_cfg;

        $email = strtolower(trim((string)$email));
        $password = (string)$password;
        $nickname = trim((string)$nickname);
        $sex = $sex === '女' ? '女' : '男';

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return array(false, '邮箱格式不正确');
        }
        if (strlen($password) < 6) {
            return array(false, '密码至少 6 位');
        }
        if ($nickname === '' || mb_strlen_safe($nickname) > 20) {
            return array(false, '请填写网名（20 字以内）');
        }

        /* 邮箱是否已注册（先查重，避免重复注册时白白消耗一条邮箱验证码） */
        if (self::findByEmail($email)) {
            return array(false, '该邮箱已注册，请直接登录');
        }

        /* ★ 邮箱验证码：基础功能免费注册（不验证邮箱）；仅当本站开通 mail_verify 功能时才强制校验。
             这样免费版用户可直接注册，开通了「邮箱验证码注册」增值功能的站点才要求验证码。 */
        if (class_exists('License') && License::has('mail_verify')) {
            list($ok, $err) = EmailCodeRepository::verify($email, 'register', $code);
            if (!$ok) {
                return array(false, $err);
            }
        }

        $hash = password_hash($password, PASSWORD_DEFAULT);
        $today = date('Y-m-d');
        /* 注册赠送金币（inc/config.php $xm_goods_cfg['register_coins']） */
        $giftCoins = isset($xm_goods_cfg['register_coins']) ? round((float)$xm_goods_cfg['register_coins'], 2) : 0;

        $stmt = mysqli_prepare($connect,
            "insert into `news_user_vip_2`
             (`zuser`,`pssw`,`qq`,`sex`,`regs_date`,`head_img`,`us_marks`,`us_level`,
              `open_close`,`yanma`,`statecondition`,`xm_nickname`,`xm_avatar`,`xm_coins`)
             values (?,?,?,?,?,'',0,0,1,'',0,?,'',?)");
        /* 占位符：zuser / pssw / qq(暂存邮箱) / sex / regs_date / xm_nickname / xm_coins */
        $stmt->bind_param('ssssssd', $email, $hash, $email, $sex, $today, $nickname, $giftCoins);
        $ok = mysqli_stmt_execute($stmt);
        $uid = $ok ? mysqli_insert_id($connect) : 0;
        mysqli_stmt_close($stmt);

        if (!$ok) {
            return array(false, '注册失败，请稍后重试');
        }
        return array(true, (int)$uid);
    }

    /**
     * 登录（兼容老用户 md5 密码，登录成功自动升级为 bcrypt）
     * @return array [bool, string] 成功时第二个值是用户 id
     */
    public static function login($email, $password)
    {
        $user = self::findByEmail((string)$email);
        if (!$user || !self::verifyPassword((string)$password, $user['pssw'], (int)$user['id'])) {
            return array(false, '邮箱或密码不正确');
        }

        /* 封禁检查：有效期内不允许登录（到期自动解封后可正常登录） */
        $ban = self::banInfo($user);
        if ($ban !== null) {
            return array(false, self::banMessage($ban));
        }

        /* 最后登录时间 */
        global $connect;
        $uid = (int)$user['id'];
        mysqli_query($connect, "update `news_user_vip_2` set `xm_last_login`=now() where `id`={$uid}");

        self::startSession();
        /* 防会话固定攻击：登录成功后换会话 ID（保留 session 数据，如 CSRF 令牌） */
        if (session_status() === PHP_SESSION_ACTIVE) {
            @session_regenerate_id(true);
        }
        $_SESSION['xm_uid']   = $uid;
        $_SESSION['xm_uname'] = self::displayName($user);
        return array(true, $uid);
    }

    /** 当前登录用户（含 id/username/nickname/coins/avatar/sex），未登录返回 null。
     *  ★ 被封禁（且未到期）的用户在这里直接踢下线：清 session 返回 null，
     *    全站所有需要登录的操作（购买/评价/留言/充值…）自动全部拦截。 */
    public static function currentUser()
    {
        global $connect;

        self::startSession();
        if (empty($_SESSION['xm_uid'])) {
            return null;
        }
        $uid = (int)$_SESSION['xm_uid'];
        $stmt = mysqli_prepare($connect,
            "select `id`,`zuser`,`sex`,`xm_nickname`,`xm_avatar`,`xm_coins`,`regs_date`,
                    `xm_banned`,`xm_banned_reason`,`xm_banned_until`
             from `news_user_vip_2` where `id`=? limit 1");
        $stmt->bind_param('i', $uid);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $row = mysqli_fetch_assoc($res);
        mysqli_stmt_close($stmt);
        if (!$row) {
            return null;
        }

        /* 封禁检查：有效期内 → 注销会话；已到期 → 自动解封放行 */
        $ban = self::banInfo($row);
        if ($ban !== null) {
            unset($_SESSION['xm_uid'], $_SESSION['xm_uname']);
            return null;
        }

        return array(
            'id'       => (int)$row['id'],
            'username' => $row['zuser'],
            'nickname' => $row['xm_nickname'] !== '' ? $row['xm_nickname'] : strstr($row['zuser'], '@', true),
            'coins'    => (float)$row['xm_coins'],
            'avatar'   => $row['xm_avatar'],
            'sex'      => $row['sex'],
        );
    }

    /* ===================== 封禁 / 解封（2026-10-30 新增） ===================== */

    /**
     * 判断一行用户数据是否「封禁有效」。
     * @param array $row 含 xm_banned* 字段的用户行（缺字段视为未封禁）
     * @return array|null 有效 → array('reason'=>…,'until'=>…)；未封禁/已到期 → null（到期自动解封）
     */
    public static function banInfo(array $row)
    {
        if (empty($row['xm_banned'])) {
            return null;
        }
        $until = $row['xm_banned_until'] ?? null;
        if ($until !== null && $until !== '' && strtotime((string)$until) <= time()) {
            self::liftBan((int)$row['id']);   // 到期自动解封
            return null;
        }
        return array(
            'reason' => (string)($row['xm_banned_reason'] ?? ''),
            'until'  => ($until !== null && $until !== '') ? (string)$until : '',
        );
    }

    /** 按 id 查用户（含封禁字段，登录页用） */
    public static function findByIdFull($uid)
    {
        global $connect;
        $uid = xm_int($uid, 0);
        if ($uid <= 0) return null;
        $stmt = mysqli_prepare($connect,
            "select * from `news_user_vip_2` where `id`=? limit 1");
        $stmt->bind_param('i', $uid);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $row = mysqli_fetch_assoc($res);
        mysqli_stmt_close($stmt);
        return $row ?: null;
    }

    /**
     * 封禁用户。
     * @param int         $uid
     * @param string      $reason 封禁原因（展示给用户）
     * @param string|null $until  解封时间 'Y-m-d H:i:s'；null=永久
     * @return bool
     */
    public static function ban($uid, $reason = '', $until = null)
    {
        global $connect;
        $uid = xm_int($uid, 0);
        if ($uid <= 0) return false;
        $reason = xm_cut(trim((string)$reason), 200);   // utf8 安全截断（超长补 …）
        $stmt = mysqli_prepare($connect,
            "update `news_user_vip_2`
             set `xm_banned`=1, `xm_banned_reason`=?, `xm_banned_until`=?, `xm_banned_at`=now()
             where `id`=?");
        if (!$stmt) return false;
        $u = ($until !== null && $until !== '') ? (string)$until : null;
        $stmt->bind_param('ssi', $reason, $u, $uid);
        mysqli_stmt_execute($stmt);
        $ok = mysqli_stmt_affected_rows($stmt) >= 0;
        mysqli_stmt_close($stmt);
        return $ok;
    }

    /** 解封 */
    public static function liftBan($uid)
    {
        global $connect;
        $uid = xm_int($uid, 0);
        if ($uid <= 0) return false;
        $stmt = mysqli_prepare($connect,
            "update `news_user_vip_2`
             set `xm_banned`=0, `xm_banned_reason`='', `xm_banned_until`=NULL, `xm_banned_at`=NULL
             where `id`=?");
        if (!$stmt) return false;
        $stmt->bind_param('i', $uid);
        mysqli_stmt_execute($stmt);
        $ok = mysqli_stmt_affected_rows($stmt) >= 0;
        mysqli_stmt_close($stmt);
        return $ok;
    }

    /** 封禁提示文案（登录页展示） */
    public static function banMessage(array $ban)
    {
        $msg = '该账号已被封禁';
        if ($ban['reason'] !== '') {
            $msg .= '：' . $ban['reason'];
        }
        $msg .= $ban['until'] !== ''
            ? '（' . date('Y-m-d H:i', strtotime($ban['until'])) . ' 自动解封）'
            : '（永久封禁）';
        return $msg . '。如有疑问请联系客服。';
    }

    /* ===================== 登录防爆破 ===================== */

    /** 连续失败计数（session 内），5 次锁 15 分钟 */
    /**
     * 记录一次登录失败
     * ------------------------------------------------------------------------
     * ★ 双保险：
     *    ① session 计数（当前浏览器连续错 5 次提示更友好）
     *    ② LoginThrottle（服务器侧按 IP+账号计数）—— 换 cookie 也绕不过去。
     *
     * @param string $account 本次尝试的账号（邮箱），用于服务器侧计数
     */
    public static function loginFailAdd($account = '')
    {
        self::startSession();
        $_SESSION['xm_login_fails'] = (isset($_SESSION['xm_login_fails']) ? (int)$_SESSION['xm_login_fails'] : 0) + 1;
        if (!isset($_SESSION['xm_login_first_fail'])) {
            $_SESSION['xm_login_first_fail'] = time();
        }
        if ($account !== '') {
            LoginThrottle::fail('user', $account);
            LoginThrottle::gc();
        }
    }

    /**
     * 登录成功：清空失败计数
     * @param string $account 账号（邮箱）
     */
    public static function loginFailClear($account = '')
    {
        self::startSession();
        unset($_SESSION['xm_login_fails'], $_SESSION['xm_login_first_fail']);
        if ($account !== '') {
            LoginThrottle::clear('user', $account);
        }
    }

    public static function loginFailCount()
    {
        self::startSession();
        return isset($_SESSION['xm_login_fails']) ? (int)$_SESSION['xm_login_fails'] : 0;
    }

    /**
     * 是否处于锁定状态：连续错 5 次后 15 分钟内禁止登录
     * ------------------------------------------------------------------------
     * 先看服务器侧（IP+账号，跨浏览器有效），再看当前 session。
     *
     * @param string $account 本次尝试的账号（邮箱）
     * @return array [bool 是否锁定, string 提示]
     */
    public static function loginLockCheck($account = '')
    {
        self::startSession();

        /* ① 服务器侧锁定（换浏览器 / 清 cookie 也有效） */
        if ($account !== '') {
            list($dbLocked, $left) = LoginThrottle::status('user', $account);
            if ($dbLocked) {
                return array(true, '登录错误次数过多，请 ' . (int)ceil($left / 60) . ' 分钟后再试');
            }
        }

        /* ② 当前会话计数 */
        $fails = self::loginFailCount();
        if ($fails < 5) {
            return array(false, '');
        }
        $first = isset($_SESSION['xm_login_first_fail']) ? (int)$_SESSION['xm_login_first_fail'] : 0;
        $elapsed = time() - $first;
        if ($elapsed < 900) {
            $left = (int)ceil((900 - $elapsed) / 60);
            return array(true, '登录错误次数过多，请 ' . $left . ' 分钟后再试');
        }
        /* 超过 15 分钟自动解锁 */
        self::loginFailClear();
        return array(false, '');
    }

    /* ===================== 找回密码 ===================== */

    /**
     * 通过邮箱验证码重置密码（forgot.php 用，purpose='reset'）
     * @return array [bool, string]
     */
    public static function resetPassword($email, $code, $newPass)
    {
        global $connect;

        $email = strtolower(trim((string)$email));
        if (strlen((string)$newPass) < 6) {
            return array(false, '新密码至少 6 位');
        }

        /* 校验重置验证码（错误次数限制与过期逻辑在 EmailCodeRepository 内） */
        list($ok, $err) = EmailCodeRepository::verify($email, 'reset', $code);
        if (!$ok) {
            return array(false, $err);
        }

        $user = self::findByEmail($email);
        if (!$user) {
            return array(false, '该邮箱未注册');
        }

        $hash = password_hash((string)$newPass, PASSWORD_DEFAULT);
        $stmt = mysqli_prepare($connect, "update `news_user_vip_2` set `pssw`=? where `id`=" . (int)$user['id']);
        $stmt->bind_param('s', $hash);
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        /* 密码重置后清空登录失败计数 */
        self::loginFailClear();
        return array($ok, $ok ? '' : '重置失败，请重试');
    }

    /* ===================== 金币 ===================== */

    /** 加金币（充值） */
    public static function addCoins($uid, $amount)
    {
        global $connect;
        $uid = (int)$uid;
        $amount = round((float)$amount, 2);
        if ($uid <= 0 || $amount <= 0) return false;

        $stmt = mysqli_prepare($connect, "update `news_user_vip_2` set `xm_coins`=`xm_coins`+? where `id`=?");
        $stmt->bind_param('di', $amount, $uid);
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        return $ok;
    }

    /**
     * 扣金币（购物，原子操作；余额不足自动回滚）
     * @return array [bool, string失败原因]
     */
    public static function trySpendCoins($uid, $amount)
    {
        global $connect;

        $uid = (int)$uid;
        $amount = round((float)$amount, 2);
        if ($uid <= 0 || $amount <= 0) {
            return array(false, '扣款金额无效');
        }

        mysqli_begin_transaction($connect);
        $stmt = mysqli_prepare($connect,
            "update `news_user_vip_2` set `xm_coins`=`xm_coins`-? where `id`=? and `xm_coins`>=?");
        $stmt->bind_param('did', $amount, $uid, $amount);
        mysqli_stmt_execute($stmt);
        $affected = mysqli_stmt_affected_rows($stmt);
        mysqli_stmt_close($stmt);

        if ($affected < 1) {
            mysqli_rollback($connect);
            return array(false, '金币余额不足，请先充值');
        }
        mysqli_commit($connect);
        return array(true, '');
    }

    /* ===================== 个人信息 ===================== */

    public static function updateNickname($uid, $nickname)
    {
        global $connect;
        $nickname = trim((string)$nickname);
        if ($nickname === '' || mb_strlen_safe($nickname) > 20) {
            return array(false, '网名需 1~20 个字');
        }
        $stmt = mysqli_prepare($connect, "update `news_user_vip_2` set `xm_nickname`=? where `id`=?");
        $stmt->bind_param('si', $nickname, $uid);
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        if ($ok) $_SESSION['xm_uname'] = $nickname;
        return array($ok, $ok ? '' : '保存失败');
    }

    public static function updateAvatar($uid, $avatarFile)
    {
        global $connect;

        /* 只允许 assets/avatars 里真实存在的文件，防路径穿越 */
        $file = basename(trim((string)$avatarFile));
        if (!preg_match('/^[mf]\d{2}\.svg$/', $file) || !is_file(dirname(__DIR__) . '/' . self::AVATAR_DIR . $file)) {
            return array(false, '头像文件无效');
        }
        $stmt = mysqli_prepare($connect, "update `news_user_vip_2` set `xm_avatar`=? where `id`=?");
        $stmt->bind_param('si', $file, $uid);
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        return array($ok, $ok ? '' : '保存失败');
    }

    /**
     * 修改密码（需要旧密码）
     * @return array [bool, string]
     */
    public static function changePassword($uid, $oldPass, $newPass)
    {
        global $connect;

        $uid = (int)$uid;
        if (strlen((string)$newPass) < 6) {
            return array(false, '新密码至少 6 位');
        }

        $stmt = mysqli_prepare($connect, "select `pssw` from `news_user_vip_2` where `id`=? limit 1");
        $stmt->bind_param('i', $uid);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $row = mysqli_fetch_assoc($res);
        mysqli_stmt_close($stmt);

        if (!$row || !self::verifyPassword((string)$oldPass, $row['pssw'], $uid)) {
            return array(false, '旧密码不正确');
        }

        $hash = password_hash((string)$newPass, PASSWORD_DEFAULT);
        $stmt = mysqli_prepare($connect, "update `news_user_vip_2` set `pssw`=? where `id`=?");
        $stmt->bind_param('si', $hash, $uid);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        return array(true, '');
    }

    /* ===================== 收藏 ===================== */

    /** 当前用户收藏的商品 id 集合 */
    public static function favoriteIds($uid)
    {
        global $connect;

        $uid = (int)$uid;
        if ($uid <= 0) return array();
        $res = mysqli_query($connect, "select `goods_id` from `xm_favorite` where `user_id`={$uid}");
        $ids = array();
        while ($row = mysqli_fetch_assoc($res)) {
            $ids[] = (int)$row['goods_id'];
        }
        return $ids;
    }

    /** 切换收藏（已收藏→取消；未收藏→添加）。返回 [bool成功, bool是否已收藏] */
    public static function toggleFavorite($uid, $goodsId)
    {
        global $connect;

        $uid = (int)$uid;
        $goodsId = (int)$goodsId;
        if ($uid <= 0 || $goodsId <= 0) return array(false, false);

        $stmt = mysqli_prepare($connect, "select `id` from `xm_favorite` where `user_id`=? and `goods_id`=?");
        $stmt->bind_param('ii', $uid, $goodsId);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $exists = mysqli_fetch_assoc($res);
        mysqli_stmt_close($stmt);

        if ($exists) {
            $stmt = mysqli_prepare($connect, "delete from `xm_favorite` where `id`=" . (int)$exists['id']);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
            return array(true, false);
        }

        $stmt = mysqli_prepare($connect, "insert ignore into `xm_favorite` (`user_id`,`goods_id`) values (?,?)");
        $stmt->bind_param('ii', $uid, $goodsId);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        return array(true, true);
    }

    /** 收藏的商品列表（复用 ShowcaseRepository 的卡片结构） */
    public static function listFavorites($uid, $limit = 60)
    {
        global $connect;

        $uid = (int)$uid;
        if ($uid <= 0) return array();
        $limit = max(1, (int)$limit);

        $sql = "select " . ShowcaseRepository::FIELDS . " from `xie_content`
                where `id` in (select `goods_id` from `xm_favorite` where `user_id`={$uid})
                limit {$limit}";
        $res = mysqli_query($connect, $sql);
        $list = array();
        $i = 0;
        if ($res) {
            while ($row = mysqli_fetch_assoc($res)) {
                /* ShowcaseRepository::fetchPaged 的行结构整理逻辑在此复用（手工内联，保持字段一致） */
                global $xm_showcase_cfg, $xm_field_map;
                $cfg = $xm_showcase_cfg;
                $icon = $cfg['placeholder']['icons'][$i % count($cfg['placeholder']['icons'])];
                $bg   = $cfg['placeholder']['bgs'][$i % count($cfg['placeholder']['bgs'])];
                $list[] = array(
                    'id'    => (int)$row['id'],
                    'name'  => xm_cut(trim((string)$row['title']), (int)$cfg['title_limit']),
                    'tags'  => xm_filter_tags(xm_split_tags($row['keywords'], 0), $cfg['tags_exclude'], (int)$cfg['tags_max_len']),
                    'price' => xm_int($row['xie_numbers'], 0) > 0 ? (string)xm_int($row['xie_numbers'], 0) : '',
                    'sales' => xm_stars($row['star1']),
                    'link'  => xm_detail_url($row, $cfg['detail_rules']),
                    'image' => xm_image_url($row['new_showpic'], $cfg['img_dir'], $icon, $bg),
                    'icon'  => $icon,
                    'bg'    => $bg,
                    'raw'   => $row,
                );
                $i++;
            }
        }
        return $list;
    }

    /* ===================== 内部工具 ===================== */

    private static function findByEmail($email)
    {
        global $connect;
        $email = strtolower(trim((string)$email));
        if ($email === '') return null;

        $stmt = mysqli_prepare($connect, "select * from `news_user_vip_2` where `zuser`=? limit 1");
        $stmt->bind_param('s', $email);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $row = mysqli_fetch_assoc($res);
        mysqli_stmt_close($stmt);
        return $row ?: null;
    }

    /**
     * 密码校验：兼容 bcrypt（password_hash）与旧站 md5
     * 旧 md5 用户校验通过后自动升级为 bcrypt（更安全）
     * ★ $uid 必须传入：旧版按「哈希值」反查用户来升级，两人密码相同时会升级错账号。
     */
    private static function verifyPassword($plain, $stored, $uid = 0)
    {
        $stored = (string)$stored;

        /* bcrypt / argon2：$2y$ / $argon2 开头 */
        if (strlen($stored) >= 60 && $stored[0] === '$') {
            return password_verify($plain, $stored);
        }
        /* 旧站 32 位 md5 */
        if (strlen($stored) === 32) {
            if (hash_equals($stored, md5($plain))) {
                self::upgradeHash($plain, (int)$uid);
                return true;
            }
            return false;
        }
        return false;
    }

    /** 把当前登录用户的旧 md5 密码升级为 bcrypt（按 id 精确升级） */
    private static function upgradeHash($plain, $uid)
    {
        global $connect;
        $uid = (int)$uid;
        if ($uid <= 0) return;

        $hash = password_hash((string)$plain, PASSWORD_DEFAULT);
        $stmt = mysqli_prepare($connect, "update `news_user_vip_2` set `pssw`=? where `id`=?");
        if (!$stmt) return;
        $stmt->bind_param('si', $hash, $uid);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    }

    /** 显示名：网名优先，其次邮箱前缀 */
    public static function displayName($user)
    {
        if (!empty($user['xm_nickname'])) {
            return $user['xm_nickname'];
        }
        return strstr((string)$user['zuser'], '@', true) ?: (string)$user['zuser'];
    }

    /** 头像完整地址（$prefix 用于子目录页面传 '../'） */
    public static function avatarUrl($user, $prefix = '')
    {
        $file = !empty($user['avatar']) ? $user['avatar'] : 'm01.svg';
        return $prefix . self::AVATAR_DIR . $file;
    }
}

/**
 * 安全的「字符长度」估算（服务器未启用 mbstring）
 * ASCII 按 1，中文等按 1 —— 只用于昵称长度限制
 */
if (!function_exists('mb_strlen_safe')) {
    function mb_strlen_safe($str)
    {
        $len = 0;
        $n = strlen($str);
        for ($i = 0; $i < $n; ) {
            $c = ord($str[$i]);
            if ($c < 128)      { $len += 1; $i += 1; }
            elseif ($c < 224)  { $len += 1; $i += 2; }
            elseif ($c < 240)  { $len += 1; $i += 3; }
            else               { $len += 1; $i += 4; }
        }
        return $len;
    }
}
