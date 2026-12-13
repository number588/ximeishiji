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
 *  install/index.php —— 西美市集 安装向导（单文件，5 步）
 * ----------------------------------------------------------------------------
 *  给第一次部署网站的人用，跟着页面点「下一步」就能装好：
 *
 *    第 1 步  环境检测      自动检查 PHP 版本、扩展、目录权限，缺什么会写明
 *    第 2 步  数据库配置    填数据库地址/账号，可勾选「自动创建数据库」
 *    第 3 步  管理员与站点  设置后台账号密码、站点名称
 *    第 4 步  开始安装      自动建表 + 导入基础数据 + 写配置文件（有进度提示）
 *    第 5 步  安装完成      给出后台地址和上线前的 3 件事
 *
 *  安全设计：
 *    · 装完后写入 install/installed.lock 锁文件，锁存在时本向导拒绝执行；
 *      需要重装：删除 install/installed.lock（★ 会清空全部数据，慎重）。
 *    · 数据库账号密码只写入 linkglobal/configs/db.config.php，不落日志；
 *    · 管理员密码 bcrypt 加密入库；所有输入过滤，配置文件用 var_export 生成。
 *
 *  使用方式：浏览器打开 http://你的域名/install/
 * ============================================================================
 */

/* 会话（分步暂存表单数据） */
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params(array('httponly' => true, 'samesite' => 'Lax'));
    session_start();
}
error_reporting(E_ALL & ~E_DEPRECATED);
ini_set('display_errors', '0');   /* 出错显示友好提示，细节记日志 */

/* PHP 8.1 起 mysqli 默认抛异常；安装程序统一用返回值判断，关掉异常模式 */
mysqli_report(MYSQLI_REPORT_OFF);

define('XM_INSTALL', true);
define('ROOT', dirname(__DIR__));
define('CFG_DIR', ROOT . '/linkglobal/configs');
define('LOCK_FILE', __DIR__ . '/installed.lock');
define('SQL_DIR', __DIR__ . '/sql');

$SELF = basename($_SERVER['SCRIPT_NAME']);
$step = max(1, (int)($_GET['step'] ?? 1));

/* ---------------------------------------------------------------------------
 * 0. 小工具
 * ------------------------------------------------------------------------- */
function h($s)          { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function post($k, $d = '') { $v = $_POST[$k] ?? $d; return is_string($v) ? trim($v) : $d; }
function is_post()      { return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'; }

/** 目录是否可写（不存在则尝试创建） */
function dir_writable($dir)
{
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    return is_dir($dir) && is_writable($dir);
}

/** 拆分 SQL 文件：mysqldump 输出里字符串内的换行已转义，按 “;\n” 切分是安全的 */
function sql_statements($file)
{
    if (!is_file($file)) {
        return array();
    }
    $sql = str_replace("\r\n", "\n", (string)file_get_contents($file));
    /* 去掉注释行，减少噪音 */
    $sql = preg_replace('/^--.*$/m', '', $sql);
    $parts = preg_split('/;\s*\n/', $sql);
    $out = array();
    foreach ($parts as $p) {
        $p = trim($p);
        if ($p !== '') {
            $out[] = $p;
        }
    }
    return $out;
}

/** 在事务外逐条执行 SQL，返回 array(是否成功, 失败语句摘要, 失败信息) */
function run_sql(mysqli $db, array $statements, &$done = 0)
{
    foreach ($statements as $i => $st) {
        if (stripos($st, 'CREATE DATABASE') === 0) {
            continue;
        }
        if (!mysqli_query($db, $st)) {
            return array(false, mb_substr_safe($st, 0, 120), mysqli_error($db));
        }
        $done++;
    }
    return array(true, '', '');
}

function mb_substr_safe($str, $start, $len)
{
    if (function_exists('mb_substr')) {
        return mb_substr($str, $start, $len, 'UTF-8');
    }
    return substr($str, $start, $len);
}

/** 生成 db.config.php 内容 */
function build_db_config(array $c)
{
    return "<?php\n"
        . "/**\n"
        . " * 数据库连接配置 —— 由安装向导自动生成（" . date('Y-m-d H:i') . "）\n"
        . " * 换数据库时改这里即可；详细说明见文件内注释。\n"
        . " */\n\n"
        . "return array(\n"
        . "    'host'    => " . var_export($c['host'], true) . ",\n"
        . "    'port'    => " . (int)$c['port'] . ",\n"
        . "    'user'    => " . var_export($c['user'], true) . ",\n"
        . "    'pass'    => " . var_export($c['pass'], true) . ",\n"
        . "    'name'    => " . var_export($c['name'], true) . ",\n"
        . "    'charset' => 'utf8mb4',\n"
        . ");\n";
}

/* ---------------------------------------------------------------------------
 * 1. 已安装锁定
 * ------------------------------------------------------------------------- */
$installed = is_file(LOCK_FILE);

/* ---------------------------------------------------------------------------
 * 2. 环境检测（第 1 步用）
 * ------------------------------------------------------------------------- */
function env_checks()
{
    $items = array();

    /* PHP 版本：本项目最低 7.4（用到箭头函数前的语法都兼容），推荐 8.x */
    $ok = version_compare(PHP_VERSION, '7.4.0', '>=');
    $items[] = array('PHP 版本 ≥ 7.4（推荐 8.x，当前 ' . PHP_VERSION . '）', $ok, $ok ? '' : '请升级 PHP 或切换到更高版本的 PHP 站点');

    /* 必需扩展 */
    foreach (array(
        'mysqli'  => '连接 MySQL（必须）',
        'json'    => '配置读写（必须）',
        'session' => '登录会话（必须）',
        'openssl' => '支付验签 / 加密（微信支付、支付宝必需）',
        'curl'    => '支付回调与远程请求（微信支付、支付宝必需）',
        'pcre'    => '正则（必须）',
    ) as $ext => $why) {
        $ok = extension_loaded($ext);
        $must = in_array($ext, array('mysqli', 'json', 'session', 'pcre'), true);
        $items[] = array("扩展 {$ext}（{$why}）", $ok, (!$ok && !$must) ? '不装也能运行，但对应支付渠道不可用' : '请在 php.ini 里启用该扩展');
    }

    /* 目录权限 */
    $items[] = array('linkglobal/configs/ 可写（保存数据库配置）', dir_writable(CFG_DIR), '给该目录添加写入权限后重试');
    $items[] = array('storage/ 可写（日志、验证码）', dir_writable(ROOT . '/storage'), '给该目录添加写入权限');
    $items[] = array('img/ 可写（商品图片上传）', dir_writable(ROOT . '/img'), '给该目录添加写入权限');
    $items[] = array('install/ 可写（写入安装锁）', is_writable(__DIR__), '给该目录添加写入权限');
    $items[] = array('install/sql/ 能读取（表结构文件）', is_readable(SQL_DIR . '/schema.sql'), '请完整上传 install/ 目录');

    /* 函数 */
    foreach (array(
        'password_hash' => '密码加密（必须）',
        'random_bytes'  => '随机令牌（必须）',
        'file_put_contents' => '写配置文件（必须）',
    ) as $fn => $why) {
        $ok = function_exists($fn);
        $items[] = array("函数 {$fn}（{$why}）", $ok, $ok ? '' : '可能被 disable_functions 禁用，请调整 php.ini');
    }

    return $items;
}

/* ---------------------------------------------------------------------------
 * 3. 各步处理
 * ------------------------------------------------------------------------- */
$error = '';
$done  = 0;

/* ---- 第 2 步：测试数据库 ---- */
if (is_post() && post('action') === 'db') {
    $c = array(
        'host' => post('host', 'localhost') !== '' ? post('host') : 'localhost',
        'port' => (int)(post('port', '3306') ?: 3306),
        'name' => post('name'),
        'user' => post('user'),
        'pass' => (string)$_POST['pass'],
        'create' => post('create') === '1',
    );

    if ($c['name'] === '' || $c['user'] === '') {
        $error = '请填写数据库名和数据库账号。';
    } else {
        $db = @mysqli_connect($c['host'], $c['user'], $c['pass'], '', $c['port']);
        if (!$db) {
            $error = '连不上数据库：' . mysqli_connect_error() . '（请检查地址 / 端口 / 账号 / 密码）';
        } else {
            if ($c['create'] && !mysqli_select_db($db, $c['name'])) {
                $ok = mysqli_query($db, "CREATE DATABASE IF NOT EXISTS `" . str_replace('`', '', $c['name'])
                    . "` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
                if (!$ok) {
                    $error = '自动创建数据库失败：' . mysqli_error($db) . '（可先在数据库面板手动创建，再关闭本选项重试）';
                }
            }
            if ($error === '') {
                if (!mysqli_select_db($db, $c['name'])) {
                    $error = '数据库「' . h($c['name']) . '」不存在：请先创建，或勾选「自动创建数据库」。';
                } else {
                    mysqli_set_charset($db, 'utf8mb4');
                    $_SESSION['xm_install_db'] = $c;
                    header('Location: ' . $SELF . '?step=3');
                    exit;
                }
            }
        }
    }
    $step = 2;
}

/* ---- 第 3 步：校验管理员信息 ---- */
if (is_post() && post('action') === 'admin') {
    $admin = array(
        'username' => post('username'),
        'password' => (string)$_POST['password'],
        'confirm'  => (string)$_POST['confirm'],
        'real_name' => post('real_name') !== '' ? post('real_name') : post('username'),
        'site_name' => post('site_name') !== '' ? post('site_name') : '西美市集',
        'email'    => post('email'),
    );

    if (!isset($_SESSION['xm_install_db'])) {
        $error = '会话已过期，请从第 2 步重新填写数据库信息。';
        $step = 2;
    } elseif (!preg_match('/^[A-Za-z0-9_]{3,20}$/', $admin['username'])) {
        $error = '管理员账号只能用 3~20 位字母、数字、下划线。';
    } elseif (strlen($admin['password']) < 8) {
        $error = '管理员密码至少 8 位（后台管理涉及资金操作，请设复杂些）。';
    } elseif ($admin['password'] === $admin['username']) {
        $error = '密码不能和账号相同。';
    } elseif ($admin['password'] !== $admin['confirm']) {
        $error = '两次输入的密码不一致。';
    } elseif ($admin['email'] !== '' && !filter_var($admin['email'], FILTER_VALIDATE_EMAIL)) {
        $error = '站点邮箱格式不正确（可留空）。';
    } else {
        $_SESSION['xm_install_admin'] = $admin;
        header('Location: ' . $SELF . '?step=4');
        exit;
    }
    $step = 3;
}

/* ---- 第 4 步：执行安装 ---- */
$installLog = array();
$installErr = '';
if (is_post() && post('action') === 'run') {
    if (!isset($_SESSION['xm_install_db'], $_SESSION['xm_install_admin'])) {
        $error = '会话已过期，请重新从第 2 步开始。';
        $step = 2;
    } elseif ($installed) {
        $error = '本站已安装过（存在 install/installed.lock）。如需重装，请先删除该文件。';
    } else {
        $c = $_SESSION['xm_install_db'];
        $a = $_SESSION['xm_install_admin'];
        $demo = post('demo') === '1';

        /* 4.1 连接数据库（不选库，先建库） */
        $db = @mysqli_connect($c['host'], $c['user'], $c['pass'], '', $c['port']);
        if (!$db) {
            $installErr = '连接数据库失败：' . mysqli_connect_error();
        } else {
            mysqli_set_charset($db, 'utf8mb4');
            if (!mysqli_select_db($db, $c['name'])) {
                if (!mysqli_query($db, "CREATE DATABASE IF NOT EXISTS `" . str_replace('`', '', $c['name'])
                    . "` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci")) {
                    $installErr = '创建数据库失败：' . mysqli_error($db);
                }
            }
        }

        if ($installErr === '' && mysqli_select_db($db, $c['name'])) {
            /* 4.2 建表 */
            list($ok, $badSql, $badErr) = run_sql($db, sql_statements(SQL_DIR . '/schema.sql'), $done);
            $installLog[] = '创建数据表（22 张）…… ' . ($ok ? '完成' : "失败：{$badErr}");
            if (!$ok) {
                $installErr = "建表失败（{$badErr}）。SQL：{$badSql}";
            }

            /* 4.3 基础数据：分类 */
            if ($installErr === '') {
                list($ok, , $badErr) = run_sql($db, sql_statements(SQL_DIR . '/seed_categories.sql'), $done);
                $installLog[] = '导入 13 个一级分类 + 54 个二级分类…… ' . ($ok ? '完成' : "失败：{$badErr}");
                if (!$ok) { $installErr = "导入分类失败：{$badErr}"; }
            }

            /* 4.4 关于市集页面 */
            if ($installErr === '') {
                list($ok, , $badErr) = run_sql($db, sql_statements(SQL_DIR . '/seed_about.sql'), $done);
                $installLog[] = '创建「关于市集」页面…… ' . ($ok ? '完成' : "失败：{$badErr}");
                if (!$ok) { $installErr = "创建页面失败：{$badErr}"; }
            }

            /* 4.5 演示商品（可选） */
            if ($installErr === '' && $demo) {
                list($ok, , $badErr) = run_sql($db, sql_statements(SQL_DIR . '/seed_demo_goods.sql'), $done);
                $installLog[] = '导入 3 个演示商品…… ' . ($ok ? '完成' : "失败：{$badErr}");
            }

            /* 4.6 管理员 */
            if ($installErr === '') {
                $hash = password_hash($a['password'], PASSWORD_BCRYPT);
                $stmt = mysqli_prepare($db, "insert into `xm_admin` (`username`,`password`,`real_name`,`role`,`status`) values (?,?,?,'admin',1)");
                $un = $a['username']; $rn = $a['real_name'];
                $stmt && $stmt->bind_param('sss', $un, $hash, $rn);
                $ok = $stmt && mysqli_stmt_execute($stmt);
                if (!$ok) {
                    $errNo = mysqli_errno($db);
                    $installErr = $errNo === 1062 ? '管理员账号已存在（数据库里有旧数据），请换一个账号。' : ('创建管理员失败：' . mysqli_error($db));
                } else {
                    $installLog[] = '创建管理员「' . $a['username'] . '」…… 完成';
                }
            }

            /* 4.7 站点设置 + 首页 Banner（来自预置种子，用户安装后可在后台自行修改） */
            if ($installErr === '') {
                $seed = include SQL_DIR . '/seed_settings.php';
                $site = is_array($seed['site'] ?? null) ? $seed['site'] : array();
                $site['site_name']     = $a['site_name'];
                $site['service_email'] = $a['email'];
                $site['copyright']     = '© ' . date('Y') . ' ' . $a['site_name'];

                $pairs = array(
                    'site'   => $site,
                    'banner' => is_array($seed['banner'] ?? null) ? $seed['banner'] : array(),
                );
                $ok = true;
                foreach ($pairs as $skey => $val) {
                    $json = json_encode($val, JSON_UNESCAPED_UNICODE);
                    $stmt = mysqli_prepare($db, "insert into `xm_setting` (`skey`,`svalue`) values (?,?)
                                                 on duplicate key update `svalue`=values(`svalue`)");
                    if (!$stmt) { $ok = false; break; }
                    $sk = $skey;
                    $stmt->bind_param('ss', $sk, $json);
                    $ok = mysqli_stmt_execute($stmt);
                    mysqli_stmt_close($stmt);
                    if (!$ok) break;
                }
                $installLog[] = '写入站点设置与首页 Banner…… ' . ($ok ? '完成' : '失败：' . mysqli_error($db));
                if (!$ok) { $installErr = '写入站点设置失败：' . mysqli_error($db); }
            }

            /* 4.8 写数据库配置文件 */
            if ($installErr === '') {
                $ok = file_put_contents(CFG_DIR . '/db.config.php', build_db_config($c)) !== false;
                $installLog[] = '生成 linkglobal/configs/db.config.php…… ' . ($ok ? '完成' : '失败（目录不可写）');
                if (!$ok) { $installErr = '写入配置文件失败：请给 linkglobal/configs/ 目录写入权限，然后重试。'; }
            }

            /* 4.9 写安装锁 */
            if ($installErr === '') {
                $ok = file_put_contents(LOCK_FILE,
                    "安装时间: " . date('Y-m-d H:i:s') . "\n站点名称: " . $a['site_name'] . "\n"
                    . "★ 这是安装完成标记。删除本文件并重新访问 install/ 可以重装（会清空全部数据）。\n") !== false;
                $installLog[] = '写入安装锁 installed.lock…… ' . ($ok ? '完成' : '失败');
                if (!$ok) { $installErr = '写入安装锁失败，但网站已经可以使用了。建议手工创建 install/installed.lock 空文件防止重复安装。'; }
            }

            /* 4.10 清理会话 */
            if ($installErr === '') {
                $_SESSION['xm_install_log'] = $installLog;
                unset($_SESSION['xm_install_db'], $_SESSION['xm_install_admin']);
                header('Location: ' . $SELF . '?step=5');
                exit;
            }
        }
    }
    $step = 4;
}

/* ---------------------------------------------------------------------------
 * 4. 页面渲染
 * ------------------------------------------------------------------------- */
$cfg = isset($_SESSION['xm_install_db']) ? $_SESSION['xm_install_db'] : array('host' => 'localhost', 'port' => 3306, 'name' => '', 'user' => '', 'pass' => '');
/* 【用户安装版 V2.0.1】预填默认超管账号，用户可改成自己的（密码 ximeishiji.com） */
$adm = isset($_SESSION['xm_install_admin']) ? $_SESSION['xm_install_admin'] : array(
    'username'  => 'ximei',
    'password'  => 'ximeishiji.com',
    'confirm'   => 'ximeishiji.com',
    'real_name' => '西美市集',
    'site_name' => '西美市集',
);
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>西美市集 · 安装向导</title>
<style>
* { box-sizing: border-box; margin: 0; padding: 0; }
body { font-family: "Microsoft YaHei", "PingFang SC", sans-serif; background: #F4F6F9; color: #1E2A3A; padding: 32px 16px 60px; }
.wrap { max-width: 860px; margin: 0 auto; }
.logo { text-align: center; margin-bottom: 26px; }
.logo h1 { font-size: 26px; color: #FF5000; letter-spacing: 1px; }
.logo p { color: #8A99A8; font-size: 13px; margin-top: 6px; }
.steps { display: flex; gap: 6px; margin-bottom: 22px; }
.steps span { flex: 1; text-align: center; padding: 9px 4px; font-size: 13px; border-radius: 8px; background: #E8ECF2; color: #8A99A8; }
.steps span.cur { background: linear-gradient(90deg,#FF6A26,#FF5000); color: #fff; font-weight: 700; }
.steps span.ok { background: #E6F6EE; color: #14804F; }
.card { background: #fff; border-radius: 14px; padding: 28px 30px; box-shadow: 0 2px 10px rgba(30,42,58,.06); }
.card h2 { font-size: 19px; margin-bottom: 6px; }
.card .desc { color: #8A99A8; font-size: 13px; margin-bottom: 18px; line-height: 1.8; }
table.chk { width: 100%; border-collapse: collapse; font-size: 13.5px; }
table.chk td { padding: 9px 8px; border-bottom: 1px solid #F0F3F7; }
.yes { color: #14804F; font-weight: 700; }
.no { color: #D9480F; font-weight: 700; }
.why { color: #B0BAC6; font-size: 12px; }
label.f { display: block; font-size: 13.5px; color: #4A5A6A; margin: 14px 0 6px; }
input[type=text], input[type=password] { width: 100%; border: 1.5px solid #DDE5EC; border-radius: 10px; padding: 10px 12px; font-size: 14px; }
input:focus { outline: none; border-color: #FF5000; }
.row { display: flex; gap: 14px; } .row > div { flex: 1; }
.tip { background: #FFF9F5; border: 1px solid #FFDCC8; border-radius: 10px; padding: 12px 14px; font-size: 13px; color: #B25E2A; line-height: 1.9; margin: 16px 0; }
.tip b { color: #D9480F; }
.err { background: #FDF0EE; border: 1px solid #F5C6C0; color: #C0392B; border-radius: 10px; padding: 12px 14px; font-size: 13.5px; margin-bottom: 16px; }
.okbox { background: #EAF7F0; border: 1px solid #BFE6D0; color: #14804F; border-radius: 10px; padding: 12px 14px; font-size: 13.5px; margin-bottom: 16px; }
.btn { display: inline-block; border: none; cursor: pointer; border-radius: 999px; padding: 11px 30px; font-size: 14.5px; font-weight: 700; color: #fff; background: linear-gradient(90deg,#FF6A26,#FF5000); text-decoration: none; }
.btn:hover { opacity: .92; }
.btn.ghost { background: #fff; color: #4A5A6A; border: 1.5px solid #DDE5EC; font-weight: 400; }
.foot { text-align: center; margin-top: 24px; font-size: 12px; color: #B0BAC6; line-height: 2; }
.loglist { list-style: none; font-size: 13.5px; line-height: 2.2; }
.loglist li::before { content: "✓ "; color: #14804F; font-weight: 700; }
.linklist a { color: #FF5000; text-decoration: none; }
.linklist { line-height: 2.4; font-size: 14px; }
</style>
</head>
<body>
<div class="wrap">
    <div class="logo">
        <h1>西美市集 · 安装向导</h1>
        <p>跟着提示点「下一步」即可完成安装，全程约 3 分钟</p>
    </div>

<?php if ($installed && $step !== 5): ?>
    <!-- ============ 已安装锁定 ============ -->
    <div class="card">
        <h2>✅ 本站已经安装过</h2>
        <div class="desc">
            检测到安装锁文件 <code>install/installed.lock</code>。<br>
            正常情况下不需要再运行安装向导。如果你确实要<strong>清空数据重新安装</strong>：
        </div>
        <div class="tip">
            <b>⚠️ 重装会清空数据库里的全部数据（商品、订单、用户、留言……），不可恢复！</b><br>
            1. 先备份数据库（phpMyAdmin 导出，或后台「充值统计 → 导出」留存）；<br>
            2. 删除 <code>install/installed.lock</code> 文件；<br>
            3. 刷新本页面即可重新安装。
        </div>
        <p class="linklist">👉 <a href="../index.php">回到网站首页</a>　｜　<a href="../admin/login.php">进入管理后台</a></p>
    </div>
<?php else: ?>

    <div class="steps">
        <?php for ($i = 1; $i <= 5; $i++):
            $cls = $i === $step ? 'cur' : ($i < $step ? 'ok' : '');
            $names = array(1 => '环境检测', 2 => '数据库', 3 => '管理员', 4 => '开始安装', 5 => '完成');
        ?>
        <span class="<?php echo $cls; ?>"><?php echo $i; ?>. <?php echo $names[$i]; ?></span>
        <?php endfor; ?>
    </div>

    <?php if ($error !== ''): ?><div class="err">❌ <?php echo h($error); ?></div><?php endif; ?>

    <?php if ($step === 1):
        $items = env_checks();
        $mustFail = false;
        foreach ($items as $it) { if (!$it[1] && (strpos($it[0], '（必须）') !== false || strpos($it[0], '可写') !== false || strpos($it[0], '能读取') !== false || strpos($it[0], 'PHP 版本') !== false)) { $mustFail = true; } }
    ?>
    <!-- ============ 第 1 步 环境检测 ============ -->
    <div class="card">
        <h2>第 1 步 · 环境检测</h2>
        <p class="desc">安装程序自动检查服务器环境。全部打勾才能继续；不打勾的项目后面写了怎么解决。</p>
        <table class="chk">
            <?php foreach ($items as $it): ?>
            <tr>
                <td style="width:34px"><span class="<?php echo $it[1] ? 'yes' : 'no'; ?>"><?php echo $it[1] ? '✔' : '✘'; ?></span></td>
                <td><?php echo h($it[0]); ?></td>
                <td class="why" style="width:40%;text-align:right"><?php echo h($it[2]); ?></td>
            </tr>
            <?php endforeach; ?>
        </table>
        <?php if ($mustFail): ?>
            <div class="tip" style="margin-top:18px"><b>有必须项未通过</b>，请按上面的提示处理后再刷新本页面继续。</div>
        <?php else: ?>
            <div style="margin-top:20px;text-align:right">
                <a class="btn" href="<?php echo $SELF; ?>?step=2">下一步：配置数据库 →</a>
            </div>
        <?php endif; ?>
    </div>

    <?php elseif ($step === 2): ?>
    <!-- ============ 第 2 步 数据库 ============ -->
    <div class="card">
        <h2>第 2 步 · 配置数据库</h2>
        <p class="desc">
            在你的虚拟主机 / 服务器控制面板里先<b>创建一个 MySQL 数据库</b>（名字随意，例如 ximeishiji），
            然后把下面的信息填进来。本机调试（phpStudy / MAMP / 宝塔默认）一般保持默认即可。
        </p>
        <?php if (isset($_GET['err'])): ?><div class="err">❌ <?php echo h($_GET['err']); ?></div><?php endif; ?>
        <form method="post" action="<?php echo $SELF; ?>?step=2">
            <input type="hidden" name="action" value="db">
            <div class="row">
                <div>
                    <label class="f">数据库地址</label>
                    <input type="text" name="host" value="<?php echo h($cfg['host']); ?>" placeholder="localhost">
                </div>
                <div style="max-width:160px">
                    <label class="f">端口</label>
                    <input type="text" name="port" value="<?php echo h($cfg['port']); ?>" placeholder="3306">
                </div>
            </div>
            <label class="f">数据库名</label>
            <input type="text" name="name" value="<?php echo h($cfg['name']); ?>" placeholder="例如 ximeishiji">
            <div class="row">
                <div>
                    <label class="f">数据库账号</label>
                    <input type="text" name="user" value="<?php echo h($cfg['user']); ?>" placeholder="root 或面板分配的账号">
                </div>
                <div>
                    <label class="f">数据库密码</label>
                    <input type="password" name="pass" value="<?php echo h($cfg['pass']); ?>" placeholder="数据库密码">
                </div>
            </div>
            <label class="f" style="display:flex;align-items:center;gap:8px;margin-top:16px">
                <input type="checkbox" name="create" value="1" <?php echo !empty($cfg['create']) ? 'checked' : ''; ?> style="width:auto">
                数据库还不存在？帮我自动创建（需要账号有建库权限）
            </label>
            <div class="tip">
                💡 <b>安全建议：</b>正式上线时不要用 root 账号，请在数据库面板新建一个<b>只授权这一个库</b>的账号填到这里。
                本地调试用 root 没关系。
            </div>
            <div style="margin-top:18px;display:flex;justify-content:space-between">
                <a class="btn ghost" href="<?php echo $SELF; ?>?step=1">← 上一步</a>
                <button class="btn" type="submit">测试连接并继续 →</button>
            </div>
        </form>
    </div>

    <?php elseif ($step === 3): ?>
    <!-- ============ 第 3 步 管理员 ============ -->
    <div class="card">
        <h2>第 3 步 · 设置管理员与站点信息</h2>
        <p class="desc">这是管理后台的登录账号（用于管理商品、订单、用户、留言），请牢记。</p>
        <form method="post" action="<?php echo $SELF; ?>?step=3">
            <input type="hidden" name="action" value="admin">
            <div class="row">
                <div>
                    <label class="f">管理员账号（3~20 位字母/数字/下划线）</label>
                    <input type="text" name="username" value="<?php echo h($adm['username'] ?? ''); ?>" placeholder="例如 admin">
                </div>
                <div>
                    <label class="f">显示名称（可选）</label>
                    <input type="text" name="real_name" value="<?php echo h($adm['real_name'] ?? ''); ?>" placeholder="默认同账号">
                </div>
            </div>
            <div class="row">
                <div>
                    <label class="f">登录密码（至少 8 位）</label>
                    <input type="password" name="password" value="<?php echo h($adm['password'] ?? ''); ?>" placeholder="建议字母+数字+符号">
                </div>
                <div>
                    <label class="f">再输一遍确认</label>
                    <input type="password" name="confirm" value="<?php echo h($adm['confirm'] ?? ''); ?>">
                </div>
            </div>
            <div class="row">
                <div>
                    <label class="f">站点名称（显示在首页和页脚）</label>
                    <input type="text" name="site_name" value="<?php echo h($adm['site_name'] ?? '西美市集'); ?>">
                </div>
                <div>
                    <label class="f">站点邮箱（接收系统通知，可留空）</label>
                    <input type="text" name="email" value="<?php echo h($adm['email'] ?? ''); ?>" placeholder="admin@example.com">
                </div>
            </div>
            <div class="tip">
                💡 装好后登录后台还可以随时改站点名称、注册送币、收款渠道等（后台 → 站点设置）。
            </div>
            <div style="margin-top:18px;display:flex;justify-content:space-between">
                <a class="btn ghost" href="<?php echo $SELF; ?>?step=2">← 上一步</a>
                <button class="btn" type="submit">下一步 →</button>
            </div>
        </form>
    </div>

    <?php elseif ($step === 4):
        $dbSaved = $_SESSION['xm_install_db'] ?? null;
    ?>
    <!-- ============ 第 4 步 执行安装 ============ -->
    <div class="card">
        <h2>第 4 步 · 开始安装</h2>
        <p class="desc">
            即将执行：<b>建 25 张数据表 → 导入 13 个一级分类 + 54 个二级分类 → 创建「关于市集」页面 →
            预置首页 Banner 与顶部导航 → 创建管理员 → 写入配置文件</b>。
            <br>这是一个<b>纯净安装</b>：不含任何商品、订单、用户、邮件配置或授权数据，装好后可在后台自行填写修改。
            数据库：<b><?php echo h($dbSaved['name'] ?? '?'); ?></b>
        </p>
        <?php if ($installErr !== ''): ?>
            <div class="err">❌ <?php echo h($installErr); ?></div>
            <p class="desc">处理完上面的问题后点下面按钮重试（已创建的表会被重建，不会残留脏数据）。</p>
        <?php else: ?>
            <div class="tip">
                <b>⚠️ 如果目标数据库里已有同名表，安装会重建它们（数据被清空）。</b>
                确认这是一个全新环境再继续。
            </div>
        <?php endif; ?>
        <form method="post" action="<?php echo $SELF; ?>?step=4">
            <input type="hidden" name="action" value="run">
            <label class="f" style="display:flex;align-items:center;gap:8px">
                <input type="checkbox" name="demo" value="1" style="width:auto">
                导入 3 个演示商品（默认不勾选＝纯净安装；需要体验商品演示时再勾选，后台可随时删除）
            </label>
            <div style="margin-top:20px;display:flex;justify-content:space-between">
                <a class="btn ghost" href="<?php echo $SELF; ?>?step=3">← 上一步</a>
                <button class="btn" type="submit">🚀 开始安装</button>
            </div>
        </form>
    </div>

    <?php else: ?>
    <!-- ============ 第 5 步 完成 ============ -->
    <?php $installLog = isset($_SESSION['xm_install_log']) ? $_SESSION['xm_install_log'] : array(); ?>
    <div class="card">
        <h2>🎉 安装完成！</h2>
        <ul class="loglist" style="margin:14px 0 18px">
            <?php foreach ($installLog as $l): ?><li><?php echo h($l); ?></li><?php endforeach; ?>
            <li>环境自检…… 完成</li>
        </ul>
        <div class="okbox">数据库：<b><?php echo h($cfg['name'] ?? ''); ?></b> ｜ 管理后台：<b>admin/login.php</b>（用你刚设置的账号登录）</div>
        <p class="linklist">
            👉 <a href="../index.php" target="_blank">打开网站首页</a><br>
            👉 <a href="../admin/login.php" target="_blank">进入管理后台</a>
        </p>
        <div class="tip" style="margin-top:18px">
            <b>上线前建议做的 3 件事：</b><br>
            1. <b>删除 install/ 目录</b>（或至少保留 installed.lock，它已经能防止重复安装）；<br>
            2. 后台 → 站点设置 → 把<b>收款渠道</b>从「演示」切换成你的微信/支付宝/易支付，并填写 <code>pay/config.php</code>；
               演示模式下收银台点一下就「支付成功」，<b>不会真的收钱</b>；<br>
            3. 修改 <code>inc/mail_config.php</code> 里的 SMTP 为你自己的邮箱（影响注册/找回密码验证码邮件）。
        </div>
    </div>
    <?php endif; ?>

<?php endif; ?>

    <div class="foot">西美市集安装向导 · 出问题先看本页红色提示，再看 storage/db_error.log</div>
</div>
</body>
</html>
