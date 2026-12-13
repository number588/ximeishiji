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
 *  admin/logs.php —— 操作日志（仅超级管理员可访问）
 * ----------------------------------------------------------------------------
 *  记录内容：谁（管理员）、什么时间、在哪个模块、做了什么、涉及哪条数据、来源 IP。
 *  用途：多人协作时追查「这条内容是谁改的」，以及排查异常登录。
 *  保留策略：默认保留最近 90 天，可点右上角清理更早的记录。
 * ============================================================================
 */
require_once __DIR__ . '/inc/init.php';
AdminAuth::requireSuper();

/* ---------------------------------------------------------------------------
 * 一、清理旧日志
 * ------------------------------------------------------------------------- */
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    AdminAuth::csrfVerify();
    if (adm_input('action') === 'clean') {
        $days = max(7, adm_int('days', 90));
        mysqli_query($connect, "delete from `xm_admin_log` where `created_at` < date_sub(now(), interval {$days} day)");
        AdminAuth::log('logs', 'clean', '清理 ' . $days . ' 天前的操作日志');
        adm_redirect('logs.php', '已清理 ' . $days . ' 天前的日志。');
    }
}

/* ---------------------------------------------------------------------------
 * 二、筛选与列表
 * ------------------------------------------------------------------------- */
$module  = adm_input('module', '', 'get');
$admin   = adm_input('admin', '', 'get');
$page    = max(1, adm_int('page', 1, 'get'));
$size    = 30;

$where = "where 1";
$types = ''; $params = array();

if ($module !== '') {
    $where .= " and `module`=?";
    $types .= 's'; $params[] = $module;
}
if ($admin !== '') {
    $where .= " and `admin_name`=?";
    $types .= 's'; $params[] = $admin;
}

/* 总数 */
$sql = "select count(*) as c from `xm_admin_log` $where";
$stmt = mysqli_prepare($connect, $sql);
if ($types !== '') {
    $refs = array($types);
    foreach ($params as $k => $v) { $refs[] = &$params[$k]; }
    call_user_func_array(array($stmt, 'bind_param'), $refs);
}
mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);
$total = (int)(mysqli_fetch_assoc($res)['c'] ?? 0);
mysqli_stmt_close($stmt);

$pages  = max(1, (int)ceil($total / $size));
$page   = min($page, $pages);
$offset = ($page - 1) * $size;

$sql = "select * from `xm_admin_log` $where order by `id` desc limit ? offset ?";
$stmt = mysqli_prepare($connect, $sql);
$bindTypes = $types . 'ii';
$bindParams = $params;
$bindParams[] = $size;
$bindParams[] = $offset;
$refs = array($bindTypes);
foreach ($bindParams as $k => $v) { $refs[] = &$bindParams[$k]; }
call_user_func_array(array($stmt, 'bind_param'), $refs);
mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);
$list = array();
while ($row = mysqli_fetch_assoc($res)) { $list[] = $row; }
mysqli_stmt_close($stmt);

/* 模块名 → 中文，便于阅读 */
$moduleLabels = array(
    'auth'     => '登录退出',
    'banner'   => 'Banner',
    'goods'    => '商品',
    'orders'   => '订单',
    'users'    => '用户',
    'pages'    => '关于市集',
    'settings' => '站点设置',
    'admins'   => '管理员',
    'logs'     => '日志',
);
$actionLabels = array(
    'login' => '登录', 'logout' => '退出',
    'save' => '保存', 'create' => '新增', 'delete' => '删除',
    'reset' => '恢复默认', 'shelf' => '上下架', 'show' => '显示状态',
    'mark_paid' => '标记付款', 'ship' => '发货', 'coins' => '金币调整',
    'password' => '重置密码', 'status' => '启用停用', 'clean' => '清理',
);

/* 管理员下拉选项（去重） */
$adminOptions = array();
$res = mysqli_query($connect, "select distinct `admin_name` from `xm_admin_log` order by `admin_name` asc");
if ($res) { while ($row = mysqli_fetch_assoc($res)) { $adminOptions[] = $row['admin_name']; } }

$keepQuery = array_filter(array('module' => $module, 'admin' => $admin), function ($v) { return $v !== ''; });

adm_page_start(
    '操作日志',
    'logs.php',
    '共 ' . $total . ' 条记录，按时间倒序。建议定期查看，确认没有陌生账号或异常改动。',
    ''
);

adm_note('
    日志只记录后台的「写操作」和登录行为，不会记录浏览行为。'
    . '<br><strong>排查示例：</strong>发现首页 Banner 被人改错了？在本页筛选模块 <code>Banner</code>，就能看到是谁在什么时间保存的。'
);
?>

<div class="adm-card">
    <div class="adm-card-head">
        <h2>日志列表</h2>
        <span class="adm-tip">共 <?php echo $total; ?> 条</span>
        <div class="adm-card-tools">
            <form method="get" action="logs.php" class="adm-inline" style="gap:8px">
                <select class="adm-select adm-input--sm" name="module" style="width:130px">
                    <option value="">全部模块</option>
                    <?php foreach ($moduleLabels as $k => $label): ?>
                        <option value="<?php echo $k; ?>" <?php echo $module === $k ? 'selected' : ''; ?>><?php echo $label; ?></option>
                    <?php endforeach; ?>
                </select>
                <select class="adm-select adm-input--sm" name="admin" style="width:140px">
                    <option value="">全部管理员</option>
                    <?php foreach ($adminOptions as $a): ?>
                        <option value="<?php echo adm_h($a); ?>" <?php echo $admin === $a ? 'selected' : ''; ?>><?php echo adm_h($a); ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="adm-btn adm-btn--sm">筛选</button>
                <a class="adm-btn adm-btn--ghost adm-btn--sm" href="logs.php">重置</a>
            </form>
            <form method="post" action="logs.php" style="display:inline">
                <?php echo AdminAuth::csrfField(); ?>
                <input type="hidden" name="action" value="clean">
                <input type="hidden" name="days" value="90">
                <button type="submit" class="adm-btn adm-btn--ghost adm-btn--sm"
                        data-confirm="确定清理 90 天前的操作日志？清理后不可恢复。">清理旧日志</button>
            </form>
        </div>
    </div>

    <div class="adm-card-body adm-card-body--flush">
        <?php if (empty($list)): ?>
            <div class="adm-empty"><i>📝</i>暂无日志记录</div>
        <?php else: ?>
            <div class="adm-table-wrap">
                <table class="adm-table">
                    <tr>
                        <th style="width:150px">时间</th>
                        <th style="width:130px">管理员</th>
                        <th style="width:110px">模块</th>
                        <th style="width:100px">动作</th>
                        <th>详情</th>
                        <th style="width:130px">IP</th>
                    </tr>
                    <?php foreach ($list as $l): ?>
                        <tr>
                            <td class="adm-hint"><?php echo adm_h($l['created_at']); ?></td>
                            <td><?php echo adm_h($l['admin_name']); ?></td>
                            <td><?php echo adm_h($moduleLabels[$l['module']] ?? $l['module']); ?></td>
                            <td><?php echo adm_h($actionLabels[$l['action']] ?? $l['action']); ?></td>
                            <td class="adm-td-wrap"><?php echo adm_h($l['detail']); ?></td>
                            <td class="adm-hint"><?php echo adm_h($l['ip']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </table>
            </div>
            <?php echo adm_pager($page, $pages, $keepQuery); ?>
        <?php endif; ?>
    </div>
</div>

<?php adm_page_end(); ?>
