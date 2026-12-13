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
 *  admin/pages.php —— 「关于市集」内容管理（数据表 new_infor）
 * ----------------------------------------------------------------------------
 *  对应前台页面：about.php（左树形导航 + 右内容区）
 *  字段说明：
 *    infor_title    标题（也会显示在页脚「关于市集」栏目里）
 *    infor_content  正文，支持 HTML（前台按原样输出，可写 <p> <h3> <ul> 等）
 *    infor_show     1 = 上架显示；0 = 隐藏
 *    rank           排序，数字小的排在前面
 *    ti_me          发布日期（新建时默认今天）
 *  功能：新增 / 编辑 / 删除 / 上下架 / 排序
 * ============================================================================
 */
require_once __DIR__ . '/inc/init.php';
adm_guard();

/* ---------------------------------------------------------------------------
 * 一、写操作
 * ------------------------------------------------------------------------- */
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    AdminAuth::csrfVerify();
    $action = adm_input('action', 'save');
    $id     = adm_int('id', 0);

    /* ---------- 删除 ---------- */
    if ($action === 'delete' && $id > 0) {
        $stmt = mysqli_prepare($connect, "delete from `new_infor` where `infor_id`=?");
        $stmt->bind_param('i', $id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        AdminAuth::log('pages', 'delete', '删除关于市集内容 #' . $id);
        adm_redirect('pages.php', '内容已删除。');
    }

    /* ---------- 上下架 ---------- */
    if ($action === 'show' && $id > 0) {
        $show = adm_int('show', 0) === 1 ? 1 : 0;
        $stmt = mysqli_prepare($connect, "update `new_infor` set `infor_show`=? where `infor_id`=?");
        $stmt->bind_param('ii', $show, $id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        AdminAuth::log('pages', 'show', '关于市集内容 #' . $id . ' → ' . ($show === 1 ? '显示' : '隐藏'));
        adm_redirect('pages.php', '显示状态已更新。');
    }

    /* ---------- 新增 / 保存 ---------- */
    if ($action === 'save') {
        $title   = adm_input('infor_title');
        /* 正文由富文本编辑器提交：先做地址归一化，再统一过滤危险标签
         * （原版是直接入库、前台原样输出，等于给后台账号留了一个 XSS 口子） */
        $content = adm_editor_normalize(adm_clean_html(isset($_POST['infor_content']) ? (string)$_POST['infor_content'] : ''));
        $show    = adm_int('infor_show', 1) === 1 ? 1 : 0;
        $rank    = adm_int('rank', 0);
        $time    = adm_input('ti_me', date('Y-m-d'));

        if ($title === '') {
            adm_redirect('pages.php' . ($id > 0 ? '?edit=' . $id : '?new=1'), '标题不能为空。', 'err');
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $time)) {
            $time = date('Y-m-d');
        }

        if ($id > 0) {
            $stmt = mysqli_prepare($connect,
                "update `new_infor` set `infor_title`=?, `infor_content`=?, `infor_show`=?, `rank`=?, `ti_me`=?
                 where `infor_id`=?");
            $stmt->bind_param('ssiisi', $title, $content, $show, $rank, $time, $id);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
            AdminAuth::log('pages', 'save', '保存关于市集内容 #' . $id . '《' . xm_cut($title, 20) . '》');
            adm_redirect('pages.php?edit=' . $id, '内容已保存。');
        }

        $stmt = mysqli_prepare($connect,
            "insert into `new_infor` (`infor_title`,`infor_content`,`infor_show`,`rank`,`ti_me`)
             values (?,?,?,?,?)");
        $stmt->bind_param('ssiis', $title, $content, $show, $rank, $time);
        mysqli_stmt_execute($stmt);
        $newId = mysqli_insert_id($connect);
        mysqli_stmt_close($stmt);
        AdminAuth::log('pages', 'create', '新增关于市集内容《' . xm_cut($title, 20) . '》');
        adm_redirect('pages.php?edit=' . $newId, '内容已新增。');
    }
}

/* ---------------------------------------------------------------------------
 * 二、数据
 * ------------------------------------------------------------------------- */
$list = array();
$res = mysqli_query($connect,
    "select `infor_id`,`infor_title`,`infor_show`,`rank`,`ti_me` from `new_infor`
     order by `rank` asc, `infor_id` asc");
if ($res) { while ($row = mysqli_fetch_assoc($res)) { $list[] = $row; } }

$editId = adm_int('edit', 0, 'get');
$isNew  = isset($_GET['new']);
$edit   = null;
if ($editId > 0) {
    $stmt = mysqli_prepare($connect, "select * from `new_infor` where `infor_id`=? limit 1");
    $stmt->bind_param('i', $editId);
    mysqli_stmt_execute($stmt);
    $res2 = mysqli_stmt_get_result($stmt);
    $edit = mysqli_fetch_assoc($res2);
    mysqli_stmt_close($stmt);
}

$showForm = $isNew || $edit;

adm_page_start(
    '关于市集',
    'pages.php',
    '管理前台「关于市集」（about.php）左侧导航与右侧正文，也会同步到页脚「关于市集」栏目。',
    '<a class="adm-btn" href="pages.php?new=1">＋ 新增内容</a>'
);

adm_note('
    <strong>正文写法：</strong>支持 HTML 标签，例如 <code>&lt;p&gt;段落&lt;/p&gt;</code>、
    <code>&lt;h3&gt;小标题&lt;/h3&gt;</code>、<code>&lt;ul&gt;&lt;li&gt;要点&lt;/li&gt;&lt;/ul&gt;</code>。' . '<br>
    <strong>排序：</strong>rank 数字越小越靠前（0 最前）。<strong>隐藏：</strong>把「显示」关掉后，前台导航和页脚都不再出现该条。
');
?>

<?php if ($showForm): ?>
<!-- ══════════════ 编辑 / 新增 ══════════════ -->
<div class="adm-card">
    <div class="adm-card-head">
        <h2><?php echo $edit ? '编辑内容 #' . (int)$edit['infor_id'] : '新增内容'; ?></h2>
        <div class="adm-card-tools">
            <a class="adm-btn adm-btn--ghost adm-btn--sm" href="pages.php">← 返回列表</a>
            <?php if ($edit): ?>
                <a class="adm-btn adm-btn--ghost adm-btn--sm" target="_blank" rel="noopener"
                   href="../about.php?id=<?php echo (int)$edit['infor_id']; ?>">查看前台页面</a>
            <?php endif; ?>
        </div>
    </div>
    <div class="adm-card-body">
        <form method="post" action="pages.php">
            <?php echo AdminAuth::csrfField(); ?>
            <input type="hidden" name="action" value="save">
            <?php if ($edit): ?><input type="hidden" name="id" value="<?php echo (int)$edit['infor_id']; ?>"><?php endif; ?>

            <div class="adm-grid adm-grid--3">
                <div class="adm-field" style="grid-column:span 2">
                    <label for="infor_title">标题</label>
                    <input class="adm-input" id="infor_title" type="text" name="infor_title" required
                           value="<?php echo adm_h($edit['infor_title'] ?? ''); ?>" placeholder="如：关于西美市集">
                </div>
                <div class="adm-field">
                    <label for="rank">排序 <small>（小的在前）</small></label>
                    <input class="adm-input" id="rank" type="number" name="rank"
                           value="<?php echo adm_h($edit['rank'] ?? 0); ?>">
                </div>
            </div>

            <div class="adm-grid adm-grid--2">
                <div class="adm-field">
                    <label for="ti_me">发布日期</label>
                    <input class="adm-input" id="ti_me" type="date" name="ti_me"
                           value="<?php echo adm_h($edit['ti_me'] ?? date('Y-m-d')); ?>">
                </div>
                <div class="adm-field">
                    <label>显示状态</label>
                    <label class="adm-switch">
                        <input type="checkbox" name="infor_show" value="1"
                            <?php echo (!$edit || (int)$edit['infor_show'] === 1) ? 'checked' : ''; ?>>
                        <span class="adm-switch-track"></span>
                        <span class="adm-switch-text">在前台显示（导航 + 页脚）</span>
                    </label>
                </div>
            </div>

            <div class="adm-field">
                <label for="infor_content">正文内容 <small>（富文本，支持标题、列表、表格、插图）</small></label>
                <?php adm_editor('infor_content', isset($edit['infor_content']) ? $edit['infor_content'] : '', array(
                    'height'      => 420,
                    'minimal'     => true,   // 单页正文用精简工具栏，按钮少不容易点错
                    'placeholder' => '西美市集是西安本地建材选材平台……',
                )); ?>
                <span class="adm-hint">
                    前台「关于我们 / 帮助中心」等页面会原样显示这里的内容；
                    样式与商品详情页一致（段落、表格、图片都自动排版）。
                </span>
            </div>

            <div style="display:flex;gap:12px">
                <button type="submit" class="adm-btn">💾 保存内容</button>
                <a class="adm-btn adm-btn--ghost" href="pages.php">取消</a>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<!-- ══════════════ 列表 ══════════════ -->
<div class="adm-card">
    <div class="adm-card-head">
        <h2>内容列表</h2>
        <span class="adm-tip">共 <?php echo count($list); ?> 条，前台按 rank 从小到大显示</span>
    </div>
    <div class="adm-card-body adm-card-body--flush">
        <?php if (empty($list)): ?>
            <div class="adm-empty"><i>📄</i>还没有内容，点右上角「新增内容」开始</div>
        <?php else: ?>
            <div class="adm-table-wrap">
                <table class="adm-table">
                    <tr>
                        <th style="width:60px">排序</th>
                        <th>标题</th>
                        <th style="width:110px">发布日期</th>
                        <th style="width:100px">状态</th>
                        <th style="width:210px">操作</th>
                    </tr>
                    <?php foreach ($list as $p): ?>
                        <tr>
                            <td><?php echo (int)$p['rank']; ?></td>
                            <td class="adm-td-wrap">
                                <strong><?php echo adm_h($p['infor_title']); ?></strong>
                                <span class="adm-hint" style="display:inline">#<?php echo (int)$p['infor_id']; ?></span>
                            </td>
                            <td class="adm-hint"><?php echo adm_h($p['ti_me']); ?></td>
                            <td><?php echo (int)$p['infor_show'] === 1 ? adm_badge('显示中', 'ok') : adm_badge('已隐藏', 'gray'); ?></td>
                            <td>
                                <a class="adm-link-btn" href="pages.php?edit=<?php echo (int)$p['infor_id']; ?>">编辑</a>
                                <span style="color:#DDE5EC">|</span>
                                <a class="adm-link-btn" target="_blank" rel="noopener"
                                   href="../about.php?id=<?php echo (int)$p['infor_id']; ?>">预览</a>
                                <span style="color:#DDE5EC">|</span>
                                <form method="post" action="pages.php" style="display:inline">
                                    <?php echo AdminAuth::csrfField(); ?>
                                    <input type="hidden" name="action" value="show">
                                    <input type="hidden" name="id" value="<?php echo (int)$p['infor_id']; ?>">
                                    <input type="hidden" name="show" value="<?php echo (int)$p['infor_show'] === 1 ? 0 : 1; ?>">
                                    <button type="submit" class="adm-link-btn"><?php echo (int)$p['infor_show'] === 1 ? '隐藏' : '显示'; ?></button>
                                </form>
                                <span style="color:#DDE5EC">|</span>
                                <form method="post" action="pages.php" style="display:inline">
                                    <?php echo AdminAuth::csrfField(); ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?php echo (int)$p['infor_id']; ?>">
                                    <button type="submit" class="adm-link-btn adm-link-btn--danger"
                                            data-confirm="确定删除《<?php echo adm_h($p['infor_title']); ?>》？删除后不可恢复。">删除</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php adm_page_end(); ?>
