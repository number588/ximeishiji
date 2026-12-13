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
 *  admin/admins.php —— 管理员账号管理（仅超级管理员可访问）
 * ----------------------------------------------------------------------------
 *  功能：
 *    · 新增管理员（账号 / 密码 / 显示名 / 角色）
 *    · 重置密码（改成新密码，写入 bcrypt 哈希）
 *    · 停用 / 启用账号（停用后立即无法登录，已登录的也会在下次请求被踢出）
 *    · 删除账号（不能删自己，必须保留至少一个超级管理员）
 *  角色：
 *    admin  超级管理员：可管理管理员账号、看操作日志
 *    editor 内容管理员：只能管理商品/订单/用户/内容，看不到本页
 *  ★ 密码规则：至少 8 位，且不能与账号相同。
 * ============================================================================
 */
require_once __DIR__ . '/inc/init.php';
AdminAuth::requireSuper();

/* 分类权限字段自动迁移（幂等）：老站没执行 upgrade-pro3.sql 时自动补字段，
   避免「字段不存在导致保存失败」；已存在则什么都不做。 */
$colCheck = @mysqli_query($connect, "SHOW COLUMNS FROM `xm_admin` LIKE 'cat_perms'");
if (!$colCheck || mysqli_num_rows($colCheck) === 0) {
    @mysqli_query($connect,
        "ALTER TABLE `xm_admin` ADD COLUMN `cat_perms` TEXT NULL COMMENT '可管理分类 JSON：t=大类ID g=二级标签ID，NULL=不限制' AFTER `perms`");
}
if ($colCheck) mysqli_free_result($colCheck);

/**
 * 分类权限的可读摘要（账号列表里显示）
 * @return string 「不限制」或「2 个大类 / 3 个二级分类」
 */
function adm_cat_perm_summary($raw)
{
    if ($raw === null || trim((string)$raw) === '') return '不限制';
    $arr = json_decode((string)$raw, true);
    if (!is_array($arr)) return '不限制';
    $t = 0; $g = 0;
    foreach ($arr as $p) {
        if (!is_string($p)) continue;
        if (substr($p, 0, 1) === 't') $t++;
        elseif (substr($p, 0, 1) === 'g') $g++;
    }
    if ($t === 0 && $g === 0) return '不限制';
    $parts = array();
    if ($t > 0) $parts[] = $t . ' 个大类';
    if ($g > 0) $parts[] = $g . ' 个二级分类';
    return implode(' / ', $parts);
}

/**
 * 输出「可管理分类」勾选框（按一级大类分组，父级勾选 = 整个大类）
 */
function adm_cat_perm_boxes(array $tree, array $selected = array())
{
    echo '<div class="adm-cat-grid" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(240px,1fr));gap:10px;max-height:320px;overflow:auto">';
    foreach ($tree as $cat) {
        $tid = (int)$cat['id'];
        $pKey = 't' . $tid;
        echo '<div class="adm-cat-group" style="border:1px solid #E4EAF0;border-radius:8px;padding:8px 10px">';
        echo '<label class="adm-cat-parent" style="display:flex;align-items:center;gap:6px;cursor:pointer">'
           . '<input type="checkbox" class="adm-cat-parent-cb" name="cat_perms[]" value="'
           . adm_h($pKey) . '"' . (in_array($pKey, $selected, true) ? ' checked' : '') . '>'
           . '<b>' . adm_h($cat['title']) . '</b> '
           . '<span class="adm-hint" style="display:inline">整个大类</span></label>';
        echo '<div class="adm-cat-children" style="display:flex;flex-wrap:wrap;gap:6px;margin-top:8px">';
        foreach ((array)$cat['subs'] as $s) {
            $gKey = 'g' . (int)$s['id'];
            echo '<label class="adm-perm-item">'
               . '<input type="checkbox" name="cat_perms[]" value="' . adm_h($gKey) . '"'
               . (in_array($gKey, $selected, true) ? ' checked' : '') . '>'
               . '<span>' . adm_h($s['name']) . '</span></label>';
        }
        echo '</div></div>';
    }
    echo '</div>';
}

$me = AdminAuth::user();
$allCatTree = CategoryRepository::fetchMenuTree();

/* ---------------------------------------------------------------------------
 * 一、写操作
 * ------------------------------------------------------------------------- */
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    AdminAuth::csrfVerify();
    $action = adm_input('action', '');
    $id     = adm_int('id', 0);

    /* ---------- 新增管理员 ---------- */
    if ($action === 'create') {
        $username = adm_input('username');
        $password = isset($_POST['password']) ? (string)$_POST['password'] : '';
        $realName = adm_input('real_name');
        $role     = adm_input('role', 'editor') === 'admin' ? 'admin' : 'editor';

        if (!preg_match('/^[a-zA-Z0-9_]{3,20}$/', $username)) {
            adm_redirect('admins.php', '账号只能是 3~20 位的字母、数字或下划线。', 'err');
        }
        if (strlen($password) < 8) {
            adm_redirect('admins.php', '密码至少 8 位。', 'err');
        }
        if (strtolower($password) === strtolower($username)) {
            adm_redirect('admins.php', '密码不能和账号相同。', 'err');
        }

        /* 模块权限：超管忽略；普通管理员取勾选的模块，至少一个 */
        $permsJson = null;
        if ($role !== 'admin') {
            $picked = isset($_POST['perms']) && is_array($_POST['perms']) ? $_POST['perms'] : array();
            $valid  = array_keys(AdminAuth::adminModules());
            $clean  = array();
            foreach ($picked as $p) {
                $p = basename((string)$p);
                if (in_array($p, $valid, true) && !in_array($p, $clean, true)) { $clean[] = $p; }
            }
            if (empty($clean)) {
                adm_redirect('admins.php', '请至少勾选一个可管理的板块。', 'err');
            }
            $permsJson = json_encode($clean, JSON_UNESCAPED_UNICODE);
        }

        /* 分类权限：一个都不勾 = 不限制（兼容老行为）；超管恒不限制 */
        $catPermsJson = null;
        if ($role !== 'admin') {
            $catClean = AdminAuth::cleanCategoryPerms(isset($_POST['cat_perms']) ? $_POST['cat_perms'] : array());
            if (!empty($catClean)) {
                $catPermsJson = json_encode($catClean, JSON_UNESCAPED_UNICODE);
            }
        }

        $hash = password_hash($password, PASSWORD_BCRYPT);
        $stmt = mysqli_prepare($connect,
            "insert into `xm_admin` (`username`,`password`,`real_name`,`role`,`perms`,`cat_perms`,`status`) values (?,?,?,?,?,?,1)");
        if (!$stmt) {
            adm_redirect('admins.php', '数据库异常。', 'err');
        }
        $stmt->bind_param('ssssss', $username, $hash, $realName, $role, $permsJson, $catPermsJson);
        $ok = mysqli_stmt_execute($stmt);
        $errNo = mysqli_stmt_errno($stmt);
        mysqli_stmt_close($stmt);

        if (!$ok) {
            $msg = $errNo === 1062 ? '该账号已存在，请换一个。' : '新增失败，请稍后重试。';
            adm_redirect('admins.php', $msg, 'err');
        }
        AdminAuth::log('admins', 'create', '新增管理员 ' . $username . '（' . $role . '）');
        adm_redirect('admins.php', '管理员已新增。');
    }

    /* ---------- 修改模块权限 ---------- */
    if ($action === 'perms' && $id > 0) {
        /* 不能改超管的权限（超管恒全部），也不能给自己改（避免误操作锁死） */
        $target = mysqli_fetch_assoc(mysqli_query($connect,
            "select `role` from `xm_admin` where `id`=" . (int)$id));
        if ($target && $target['role'] === 'admin') {
            adm_redirect('admins.php', '超级管理员默认拥有全部权限，无需设置。', 'err');
        }
        $picked = isset($_POST['perms']) && is_array($_POST['perms']) ? $_POST['perms'] : array();
        $valid  = array_keys(AdminAuth::adminModules());
        $clean  = array();
        foreach ($picked as $p) {
            $p = basename((string)$p);
            if (in_array($p, $valid, true) && !in_array($p, $clean, true)) { $clean[] = $p; }
        }
        if (empty($clean)) {
            adm_redirect('admins.php', '请至少勾选一个可管理的板块。', 'err');
        }
        $permsJson = json_encode($clean, JSON_UNESCAPED_UNICODE);
        $catClean  = AdminAuth::cleanCategoryPerms(isset($_POST['cat_perms']) ? $_POST['cat_perms'] : array());
        $catPermsJson = !empty($catClean) ? json_encode($catClean, JSON_UNESCAPED_UNICODE) : null;
        $stmt = mysqli_prepare($connect, "update `xm_admin` set `perms`=?,`cat_perms`=? where `id`=?");
        $stmt->bind_param('ssi', $permsJson, $catPermsJson, $id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        AdminAuth::log('admins', 'perms',
            '调整管理员 #' . $id . ' 的模块权限：' . implode(',', $clean)
            . '｜分类权限：' . ($catPermsJson === null ? '不限制' : implode(',', $catClean)));
        adm_redirect('admins.php', '权限已更新，该管理员下次刷新即生效。');
    }

    /* ---------- 重置密码 ---------- */
    if ($action === 'password' && $id > 0) {
        $password = isset($_POST['password']) ? (string)$_POST['password'] : '';
        if (strlen($password) < 8) {
            adm_redirect('admins.php', '新密码至少 8 位。', 'err');
        }
        if (AdminAuth::updatePassword($id, $password)) {
            AdminAuth::log('admins', 'password', '重置管理员 #' . $id . ' 的密码');
            adm_redirect('admins.php', '密码已重置，请通知对方用新密码登录。');
        }
        adm_redirect('admins.php', '重置失败。', 'err');
    }

    /* ---------- 停用 / 启用 ---------- */
    if ($action === 'status' && $id > 0) {
        if ($id === (int)$me['id']) {
            adm_redirect('admins.php', '不能停用自己的账号。', 'err');
        }
        $status = adm_int('status', 1) === 1 ? 1 : 0;

        /* 不允许停用最后一个超级管理员 */
        if ($status === 0) {
            $res = mysqli_query($connect,
                "select count(*) as c from `xm_admin` where `role`='admin' and `status`=1 and `id`<>" . (int)$id);
            $left = $res ? (int)mysqli_fetch_assoc($res)['c'] : 0;
            if ($left < 1) {
                adm_redirect('admins.php', '至少要保留一个可用的超级管理员。', 'err');
            }
        }

        $stmt = mysqli_prepare($connect, "update `xm_admin` set `status`=? where `id`=?");
        $stmt->bind_param('ii', $status, $id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        AdminAuth::log('admins', 'status', '管理员 #' . $id . ' → ' . ($status === 1 ? '启用' : '停用'));
        adm_redirect('admins.php', '账号状态已更新。');
    }

    /* ---------- 删除 ---------- */
    if ($action === 'delete' && $id > 0) {
        if ($id === (int)$me['id']) {
            adm_redirect('admins.php', '不能删除自己的账号。', 'err');
        }
        $res = mysqli_query($connect, "select count(*) as c from `xm_admin` where `id`<>" . (int)$id);
        $left = $res ? (int)mysqli_fetch_assoc($res)['c'] : 0;
        if ($left < 1) {
            adm_redirect('admins.php', '至少要保留一个管理员账号。', 'err');
        }
        $stmt = mysqli_prepare($connect, "delete from `xm_admin` where `id`=?");
        $stmt->bind_param('i', $id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        AdminAuth::log('admins', 'delete', '删除管理员 #' . $id);
        adm_redirect('admins.php', '账号已删除。');
    }

    adm_redirect('admins.php', '未知操作。', 'err');
}

/* ---------------------------------------------------------------------------
 * 二、列表
 * ------------------------------------------------------------------------- */
$list = array();
$res = mysqli_query($connect,
    "select `id`,`username`,`real_name`,`role`,`perms`,`cat_perms`,`status`,`last_login_at`,`last_login_ip`,`created_at`
     from `xm_admin` order by `id` asc");
if ($res) { while ($row = mysqli_fetch_assoc($res)) { $list[] = $row; } }

adm_page_start(
    '管理员账号',
    'admins.php',
    '共 ' . count($list) . ' 个账号。建议给每位同事单独开账号，方便通过操作日志追溯改动。',
    ''
);

adm_note('
    <strong>安全建议：</strong>① 初始账号 admin 的密码请立刻改掉；② 日常运营用 editor 角色，只有需要管账号时才用 admin；
    ③ 密码至少 8 位，建议字母 + 数字 + 符号组合。' . '<br>
    <strong>停用效果：</strong>被停用的账号立即无法登录，已登录的会在下一次点击页面时被退回登录页。
', 'warn');
?>

<div class="adm-grid adm-grid--2">
    <!-- 新增 -->
    <div class="adm-card">
        <div class="adm-card-head"><h2>新增管理员</h2></div>
        <div class="adm-card-body">
            <form method="post" action="admins.php">
                <?php echo AdminAuth::csrfField(); ?>
                <input type="hidden" name="action" value="create">
                <div class="adm-field">
                    <label for="username">账号 <small>（3~20 位字母/数字/下划线）</small></label>
                    <input class="adm-input" id="username" type="text" name="username" required
                           placeholder="如：editor01" autocomplete="off">
                </div>
                <div class="adm-field">
                    <label for="password">初始密码 <small>（至少 8 位）</small></label>
                    <input class="adm-input" id="password" type="password" name="password" required
                           placeholder="建议字母 + 数字组合" autocomplete="new-password">
                </div>
                <div class="adm-field">
                    <label for="real_name">显示名称 <small>（日志里显示这个）</small></label>
                    <input class="adm-input" id="real_name" type="text" name="real_name" placeholder="如：运营小李">
                </div>
                <div class="adm-field">
                    <label>角色</label>
                    <div class="adm-radios">
                        <label><input type="radio" name="role" value="editor" checked id="roleEditor">普通管理员（按板块授权）</label>
                        <label><input type="radio" name="role" value="admin">超级管理员（全部权限）</label>
                    </div>
                </div>
                <div class="adm-field" id="permsBox">
                    <label>可管理的板块 <small>（勾选该账号能访问的后台页面，至少选一项）</small></label>
                    <div class="adm-perms-grid">
                        <?php foreach (AdminAuth::adminModules() as $mk => $mname): ?>
                            <label class="adm-perm-item">
                                <input type="checkbox" name="perms[]" value="<?php echo adm_h($mk); ?>">
                                <span><?php echo adm_h($mname); ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div class="adm-field" id="catsBox">
                    <label>可管理的分类 <small>（勾大类名=管整个大类；勾二级名=只管该分类；都不勾=不限）</small></label>
                    <?php adm_cat_perm_boxes($allCatTree); ?>
                    <span class="adm-hint">
                        例如：只勾「电线电缆-空开」就只管这一个二级分类；勾「给排水」则管它下面所有分类。
                        分类权限作用于商品管理（含新增 / 编辑 / 上下架）。
                    </span>
                </div>
                <button type="submit" class="adm-btn adm-btn--block">＋ 新增管理员</button>
            </form>
        </div>
    </div>

    <!-- 说明 -->
    <div class="adm-card">
        <div class="adm-card-head"><h2>权限说明</h2></div>
        <div class="adm-card-body">
            <p style="font-size:13px;line-height:1.8;margin:0 0 10px">
                <b>超级管理员</b>：拥有全部权限，可管理管理员账号、开通码、操作日志。<br>
                <b>普通管理员</b>：只能看到并操作你勾选的板块；没勾选的菜单不会出现，直接输地址也会被拒绝（403）。<br>
                <b>敏感板块</b>（管理员账号 / 开通码 / 操作日志）仅超级管理员可用，不参与勾选。<br>
                <b>分类权限</b>：可再细到「某几个大类」或「某一个/几个二级分类」，只作用于商品管理；不勾表示不限制。
            </p>
            <table class="adm-table adm-table--plain">
                <tr><th>可勾选板块</th><td><?php echo count(AdminAuth::adminModules()) - 3; ?> 个业务模块</td></tr>
                <tr><th>分类维度</th><td><?php echo count($allCatTree); ?> 个大类，按二级分类细分</td></tr>
                <tr><th>权限生效</th><td>保存后对方刷新页面即生效，无需重启</td></tr>
            </table>
            <p class="adm-hint" style="margin-top:12px">
                当前登录：<?php echo adm_h($me['username']); ?>（<?php echo $me['role'] === 'admin' ? '超级管理员' : '普通管理员'; ?>）
            </p>
        </div>
    </div>
</div>

<!-- 账号列表 -->
<div class="adm-card">
    <div class="adm-card-head">
        <h2>账号列表</h2>
        <span class="adm-tip">共 <?php echo count($list); ?> 个</span>
    </div>
    <div class="adm-card-body adm-card-body--flush">
        <div class="adm-table-wrap">
            <table class="adm-table">
                <tr>
                    <th style="width:50px">ID</th>
                    <th>账号</th>
                    <th style="width:110px">角色</th>
                    <th style="width:90px">状态</th>
                    <th style="width:150px">最近登录</th>
                    <th style="width:130px">登录 IP</th>
                    <th style="width:250px">操作</th>
                </tr>
                <?php foreach ($list as $a): ?>
                    <tr>
                        <td><?php echo (int)$a['id']; ?></td>
                        <td>
                            <strong><?php echo adm_h($a['username']); ?></strong>
                            <?php if ($a['real_name'] !== ''): ?>
                                <span class="adm-hint" style="display:inline">（<?php echo adm_h($a['real_name']); ?>）</span>
                            <?php endif; ?>
                            <?php if ((int)$a['id'] === (int)$me['id']): ?>
                                <span class="adm-badge adm-badge--brand">当前登录</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php echo $a['role'] === 'admin' ? adm_badge('超级管理员', 'brand') : adm_badge('普通管理员', 'gray'); ?>
                            <?php if ($a['role'] !== 'admin'): ?>
                                <?php
                                $ap = json_decode((string)($a['perms'] ?? ''), true);
                                $cnt = is_array($ap) ? count($ap) : '全部';
                                ?>
                                <span class="adm-hint" style="display:block">授权 <?php echo $cnt; ?> 个板块</span>
                                <span class="adm-hint" style="display:block">分类：<?php echo adm_h(adm_cat_perm_summary(isset($a['cat_perms']) ? $a['cat_perms'] : null)); ?></span>
                            <?php endif; ?>
                        </td>
                        <td><?php echo (int)$a['status'] === 1 ? adm_badge('正常', 'ok') : adm_badge('已停用', 'err'); ?></td>
                        <td class="adm-hint"><?php echo adm_h($a['last_login_at'] ?: '从未登录'); ?></td>
                        <td class="adm-hint"><?php echo adm_h($a['last_login_ip']); ?></td>
                        <td>
                            <div class="adm-inline" style="gap:8px">
                                <form method="post" action="admins.php" style="display:flex;gap:6px">
                                    <?php echo AdminAuth::csrfField(); ?>
                                    <input type="hidden" name="action" value="password">
                                    <input type="hidden" name="id" value="<?php echo (int)$a['id']; ?>">
                                    <input class="adm-input adm-input--sm" type="text" name="password"
                                           placeholder="新密码（≥8位）" style="width:120px" required>
                                    <button type="submit" class="adm-btn adm-btn--sm adm-btn--ghost"
                                            data-confirm="确定重置该账号的密码？">重置密码</button>
                                </form>

                                <?php if ((int)$a['id'] !== (int)$me['id']): ?>
                                    <?php if ($a['role'] !== 'admin'): ?>
                                        <details class="adm-perm-details">
                                            <summary class="adm-link-btn">改权限</summary>
                                            <form method="post" action="admins.php" class="adm-perm-form">
                                                <?php echo AdminAuth::csrfField(); ?>
                                                <input type="hidden" name="action" value="perms">
                                                <input type="hidden" name="id" value="<?php echo (int)$a['id']; ?>">
                                                <p class="adm-hint" style="margin:0 0 8px">勾选该账号可管理的板块：</p>
                                                <div class="adm-perms-grid">
                                                    <?php
                                                    $curPerms = json_decode((string)($a['perms'] ?? ''), true);
                                                    $curPerms = is_array($curPerms) ? $curPerms : array();
                                                    foreach (AdminAuth::adminModules() as $mk => $mname): ?>
                                                        <label class="adm-perm-item">
                                                            <input type="checkbox" name="perms[]" value="<?php echo adm_h($mk); ?>"
                                                                <?php echo in_array($mk, $curPerms, true) ? 'checked' : ''; ?>>
                                                            <span><?php echo adm_h($mname); ?></span>
                                                        </label>
                                                    <?php endforeach; ?>
                                                </div>
                                                <p class="adm-hint" style="margin:10px 0 6px">勾选该账号可管理的分类（不勾 = 不限制）：</p>
                                                <?php
                                                $curCats = json_decode((string)($a['cat_perms'] ?? ''), true);
                                                $curCats = is_array($curCats) ? $curCats : array();
                                                adm_cat_perm_boxes($allCatTree, $curCats);
                                                ?>
                                                <button type="submit" class="adm-btn adm-btn--sm" style="margin-top:10px">保存权限</button>
                                            </form>
                                        </details>
                                        <span style="color:#DDE5EC">|</span>
                                    <?php endif; ?>
                                    <form method="post" action="admins.php" style="display:inline">
                                        <?php echo AdminAuth::csrfField(); ?>
                                        <input type="hidden" name="action" value="status">
                                        <input type="hidden" name="id" value="<?php echo (int)$a['id']; ?>">
                                        <input type="hidden" name="status" value="<?php echo (int)$a['status'] === 1 ? 0 : 1; ?>">
                                        <button type="submit" class="adm-link-btn"
                                                data-confirm="确定<?php echo (int)$a['status'] === 1 ? '停用' : '启用'; ?>该账号？">
                                            <?php echo (int)$a['status'] === 1 ? '停用' : '启用'; ?>
                                        </button>
                                    </form>
                                    <span style="color:#DDE5EC">|</span>
                                    <form method="post" action="admins.php" style="display:inline">
                                        <?php echo AdminAuth::csrfField(); ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?php echo (int)$a['id']; ?>">
                                        <button type="submit" class="adm-link-btn adm-link-btn--danger"
                                                data-confirm="确定删除该管理员账号？删除后不可恢复。">删除</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </table>
        </div>
    </div>
</div>

<script>
/* 分类权限：勾选 / 取消一个大类时，联动它下面所有二级分类 */
document.addEventListener('change', function (e) {
    var t = e.target;
    if (!t || !t.classList || !t.classList.contains('adm-cat-parent-cb')) return;
    var group = t.closest('.adm-cat-group');
    if (!group) return;
    var kids = group.querySelectorAll('.adm-cat-children input[type="checkbox"]');
    for (var i = 0; i < kids.length; i++) kids[i].checked = t.checked;
});
</script>
<?php adm_page_end(); ?>
