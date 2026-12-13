<?php

/**
 * ============================================================================
 *  版权所有 (c) amulet365
 *  联系邮箱：706306221@qq.com
 *  未经授权，不得复制、传播或用于商业用途。
 * ============================================================================
 *  admin/categories.php —— 导航与分类管理（2026-12-10 新增）
 * ----------------------------------------------------------------------------
 *  一个页面管理三类"导航"数据：
 *    ① 一级分类   xie_type   （xie_id / xie_ty / xie_code / xie_onoff）
 *    ② 二级标签   pro_tag    （tag_id / tag_fid / tag_name / tag_rank / open_c）
 *    ③ 顶部文字导航 site.nav_links（存于 xm_setting 的 site JSON）
 *  每类都支持：查询 / 新增 / 修改 / 隐藏（显示开关）/ 删除。
 *  ★ 删除保护：
 *    · 一级分类下有二级标签、或已被商品引用时，禁止删除（提示先处理下级）。
 *    · 二级标签已被商品（xie_content.key_biao）引用时，禁止删除，避免商品变成孤儿。
 * ============================================================================
 */
require_once __DIR__ . '/inc/init.php';
adm_guard();

$tab = adm_input('tab', 'first', 'get');
if (!in_array($tab, array('first', 'sub', 'nav'), true)) {
    $tab = 'first';
}

/* ---------------------------------------------------------------------------
 * 一、写操作
 * ------------------------------------------------------------------------- */
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    AdminAuth::csrfVerify();
    $action = adm_input('action');
    $id     = adm_int('id', 0);

    /* ===== 一级分类 ===== */
    if ($action === 'first_save') {
        $name  = xm_cut(trim((string)adm_input('xie_ty')), 100);
        $code  = adm_int('xie_code', 0);
        $onoff = adm_int('xie_onoff', 1) === 1 ? 1 : 0;
        if ($name === '') {
            adm_redirect('categories.php?tab=first', '分类名称不能为空。', 'err');
        }
        if ($id > 0) {
            $stmt = mysqli_prepare($connect,
                "update `xie_type` set `xie_ty`=?,`xie_code`=?,`xie_onoff`=? where `xie_id`=?");
            $stmt->bind_param('siii', $name, $code, $onoff, $id);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
            AdminAuth::log('categories', 'first_save', '修改一级分类 #' . $id . '《' . xm_cut($name, 20) . '》');
            adm_redirect('categories.php?tab=first', '一级分类已保存。');
        }
        /* 新增：xie_sec 必填但前台已改用 catalog.php?type=id，这里给个唯一占位串 */
        $sec = 'XM' . strtoupper(bin2hex(random_bytes(8)));
        $stmt = mysqli_prepare($connect,
            "insert into `xie_type` (`xie_fid`,`xie_ty`,`type_pinyin`,`xie_code`,`xie_sec`,`xie_onoff`)
             values (0,?,'',?,?,?)");
        $stmt->bind_param('sisi', $name, $code, $sec, $onoff);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        AdminAuth::log('categories', 'first_new', '新增一级分类《' . xm_cut($name, 20) . '》');
        adm_redirect('categories.php?tab=first', '一级分类已新增，记得为它添加二级标签。');
    }

    if ($action === 'first_toggle' && $id > 0) {
        $onoff = adm_int('onoff', 0) === 1 ? 1 : 0;
        $stmt = mysqli_prepare($connect, "update `xie_type` set `xie_onoff`=? where `xie_id`=?");
        $stmt->bind_param('ii', $onoff, $id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        AdminAuth::log('categories', 'first_toggle', '一级分类 #' . $id . ' → ' . ($onoff === 1 ? '显示' : '隐藏'));
        adm_redirect('categories.php?tab=first', '显示状态已更新。');
    }

    if ($action === 'first_delete' && $id > 0) {
        /* 有二级标签 → 禁止删除 */
        $stmt = mysqli_prepare($connect, "select count(*) from `pro_tag` where `tag_fid`=?");
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $subCount = 0;
        $stmt->bind_result($subCount);
        $stmt->fetch();
        $stmt->close();
        if ($subCount > 0) {
            adm_redirect('categories.php?tab=first', '该分类下还有 ' . $subCount . ' 个二级标签，请先删除或转移它们。', 'err');
        }
        /* 已被商品引用 → 禁止删除 */
        $stmt = mysqli_prepare($connect, "select count(*) from `xie_content` where `type`=?");
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $goodsCount = 0;
        $stmt->bind_result($goodsCount);
        $stmt->fetch();
        $stmt->close();
        if ($goodsCount > 0) {
            adm_redirect('categories.php?tab=first', '该分类下还有 ' . $goodsCount . ' 件商品，请先下架或转移它们。', 'err');
        }
        $stmt = mysqli_prepare($connect, "delete from `xie_type` where `xie_id`=?");
        $stmt->bind_param('i', $id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        AdminAuth::log('categories', 'first_delete', '删除一级分类 #' . $id);
        adm_redirect('categories.php?tab=first', '一级分类已删除。');
    }

    /* ===== 二级标签 ===== */
    if ($action === 'sub_save') {
        $fid   = adm_int('tag_fid', 0);
        $name  = xm_cut(trim((string)adm_input('tag_name')), 100);
        $rank  = adm_int('tag_rank', 0);
        $open  = adm_int('open_c', 1) === 1 ? 1 : 0;
        if ($fid <= 0) {
            adm_redirect('categories.php?tab=sub', '请选择所属一级分类。', 'err');
        }
        if ($name === '') {
            adm_redirect('categories.php?tab=sub', '标签名称不能为空。', 'err');
        }
        if ($id > 0) {
            $stmt = mysqli_prepare($connect,
                "update `pro_tag` set `tag_fid`=?,`tag_name`=?,`tag_rank`=?,`open_c`=? where `tag_id`=?");
            $stmt->bind_param('isiii', $fid, $name, $rank, $open, $id);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
            AdminAuth::log('categories', 'sub_save', '修改二级标签 #' . $id . '《' . xm_cut($name, 20) . '》');
            adm_redirect('categories.php?tab=sub', '二级标签已保存。');
        }
        $stmt = mysqli_prepare($connect,
            "insert into `pro_tag` (`tag_fid`,`tag_name`,`tag_rank`,`rag_ckick`,`open_c`)
             values (?,?,?,0,?)");
        $stmt->bind_param('isii', $fid, $name, $rank, $open);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        AdminAuth::log('categories', 'sub_new', '新增二级标签《' . xm_cut($name, 20) . '》');
        adm_redirect('categories.php?tab=sub', '二级标签已新增。');
    }

    if ($action === 'sub_toggle' && $id > 0) {
        $open = adm_int('onoff', 0) === 1 ? 1 : 0;
        $stmt = mysqli_prepare($connect, "update `pro_tag` set `open_c`=? where `tag_id`=?");
        $stmt->bind_param('ii', $open, $id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        AdminAuth::log('categories', 'sub_toggle', '二级标签 #' . $id . ' → ' . ($open === 1 ? '显示' : '隐藏'));
        adm_redirect('categories.php?tab=sub', '显示状态已更新。');
    }

    if ($action === 'sub_delete' && $id > 0) {
        /* 被商品引用（key_biao 可能是逗号分隔）→ 禁止删除 */
        $stmt = mysqli_prepare($connect,
            "select count(*) from `xie_content` where `key_biao`=? or `key_biao` like concat(?,',%')
             or `key_biao` like concat('%,',?,',%') or `key_biao` like concat('%,',?)");
        $sid = (string)$id;
        $stmt->bind_param('ssss', $sid, $sid, $sid, $sid);
        $stmt->execute();
        $goodsCount = 0;
        $stmt->bind_result($goodsCount);
        $stmt->fetch();
        $stmt->close();
        if ($goodsCount > 0) {
            adm_redirect('categories.php?tab=sub', '该标签下还有 ' . $goodsCount . ' 件商品，请先转移商品后再删除。', 'err');
        }
        $stmt = mysqli_prepare($connect, "delete from `pro_tag` where `tag_id`=?");
        $stmt->bind_param('i', $id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        AdminAuth::log('categories', 'sub_delete', '删除二级标签 #' . $id);
        adm_redirect('categories.php?tab=sub', '二级标签已删除。');
    }

    /* ===== 顶部文字导航（site.nav_links） ===== */
    if ($action === 'nav_save') {
        $navText = xm_cut(trim((string)adm_input('nav_text')), 10);
        $navUrl  = xm_cut(trim((string)adm_input('nav_url')), 200);
        $navIdx  = adm_int('nav_idx', -1);
        if (preg_match('/^\s*(javascript|data|vbscript):/i', $navUrl)) $navUrl = '#';
        if ($navText === '') {
            adm_redirect('categories.php?tab=nav', '导航文字不能为空。', 'err');
        }
        $site = SettingRepository::getJson('site');
        if (!is_array($site)) $site = array();
        $links = isset($site['nav_links']) && is_array($site['nav_links']) ? $site['nav_links'] : array();
        $row = array('text' => $navText, 'url' => $navUrl);
        if ($navIdx >= 0 && isset($links[$navIdx])) {
            $links[$navIdx] = $row;
        } else {
            $links[] = $row;
        }
        $site['nav_links'] = array_values($links);
        SettingRepository::setJson('site', $site);
        AdminAuth::log('categories', 'nav_save', ($navIdx >= 0 ? '修改' : '新增') . '顶部导航《' . xm_cut($navText, 10) . '》');
        adm_redirect('categories.php?tab=nav', '顶部导航已保存。');
    }

    if ($action === 'nav_delete') {
        $navIdx = adm_int('nav_idx', -1);
        $site = SettingRepository::getJson('site');
        if (!is_array($site)) $site = array();
        $links = isset($site['nav_links']) && is_array($site['nav_links']) ? $site['nav_links'] : array();
        if ($navIdx >= 0 && isset($links[$navIdx])) {
            $removed = $links[$navIdx];
            unset($links[$navIdx]);
            $site['nav_links'] = array_values($links);
            SettingRepository::setJson('site', $site);
            AdminAuth::log('categories', 'nav_delete', '删除顶部导航《' . xm_cut($removed['text'], 10) . '》');
        }
        adm_redirect('categories.php?tab=nav', '顶部导航已删除。');
    }

    if ($action === 'nav_move') {
        $navIdx = adm_int('nav_idx', -1);
        $dir    = adm_input('dir');
        $site = SettingRepository::getJson('site');
        if (!is_array($site)) $site = array();
        $links = isset($site['nav_links']) && is_array($site['nav_links']) ? $site['nav_links'] : array();
        $to = $navIdx + ($dir === 'up' ? -1 : 1);
        if ($navIdx >= 0 && $to >= 0 && $to < count($links)) {
            $tmp = $links[$navIdx];
            $links[$navIdx] = $links[$to];
            $links[$to] = $tmp;
            $site['nav_links'] = array_values($links);
            SettingRepository::setJson('site', $site);
        }
        adm_redirect('categories.php?tab=nav', '顺序已调整。');
    }
}

/* ---------------------------------------------------------------------------
 * 二、数据
 * ------------------------------------------------------------------------- */
$kw = trim((string)adm_input('kw', '', 'get'));

/* 一级分类 */
$firstList = array();
$where = '';
$params = array();
if ($kw !== '') {
    $where = " where `xie_ty` like ?";
    $like = '%' . $kw . '%';
    $params[] = $like;
}
$sql = "select `xie_id`,`xie_ty`,`xie_code`,`xie_onoff` from `xie_type`" . $where
     . " order by `xie_code` asc, `xie_id` asc";
$stmt = mysqli_prepare($connect, $sql);
if ($params) {
    $stmt->bind_param('s', $params[0]);
}
mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);
while ($row = mysqli_fetch_assoc($res)) { $firstList[] = $row; }
mysqli_stmt_close($stmt);

/* 二级标签（带所属一级分类名） */
$subList = array();
$filterFid = adm_int('fid', 0, 'get');
$subWhere = array();
$subParams = array();
$subTypes = '';
if ($filterFid > 0) {
    $subWhere[] = 'p.`tag_fid`=?';
    $subParams[] = $filterFid;
    $subTypes .= 'i';
}
if ($kw !== '') {
    $subWhere[] = 'p.`tag_name` like ?';
    $subParams[] = '%' . $kw . '%';
    $subTypes .= 's';
}
$subSql = "select p.`tag_id`,p.`tag_fid`,p.`tag_name`,p.`tag_rank`,p.`open_c`,t.`xie_ty`
           from `pro_tag` p left join `xie_type` t on t.`xie_id`=p.`tag_fid`";
if ($subWhere) {
    $subSql .= ' where ' . implode(' and ', $subWhere);
}
$subSql .= " order by p.`tag_fid` asc, p.`tag_rank` asc, p.`tag_id` asc";
$stmt = mysqli_prepare($connect, $subSql);
if ($subParams) {
    $refs = array();
    foreach ($subParams as &$v) { $refs[] = &$v; }
    array_unshift($refs, $subTypes);
    call_user_func_array(array($stmt, 'bind_param'), $refs);
}
mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);
while ($row = mysqli_fetch_assoc($res)) { $subList[] = $row; }
mysqli_stmt_close($stmt);

/* 一级分类下拉数据（二级表单用） */
$allFirst = array();
$res = mysqli_query($connect, "select `xie_id`,`xie_ty` from `xie_type` order by `xie_code` asc, `xie_id` asc");
if ($res) { while ($row = mysqli_fetch_assoc($res)) { $allFirst[] = $row; } }

/* 顶部文字导航 */
$siteCfg = SettingRepository::getJson('site');
$navLinks = (is_array($siteCfg) && isset($siteCfg['nav_links']) && is_array($siteCfg['nav_links']))
    ? $siteCfg['nav_links'] : array();

/* 编辑对象
 * ★ 修复：编辑链接是 GET 传 id（categories.php?tab=first&id=xxx），
 *   而 $id 只在 POST 分支里定义过，GET 请求时它是未定义的，导致
 *   $id > 0 恒为 false，编辑对象永远取不到、表单不回填 —— 表现为"点编辑没反应"。
 *   这里统一从 GET 读取 id 再做判断。
 */
$editFirst = null;
$editSub = null;
$editNavIdx = adm_int('edit', -1, 'get');
$editId = adm_int('id', 0, 'get');
if ($tab === 'first' && $editId > 0) {
    $stmt = mysqli_prepare($connect, "select * from `xie_type` where `xie_id`=? limit 1");
    $stmt->bind_param('i', $editId);
    mysqli_stmt_execute($stmt);
    $r = mysqli_stmt_get_result($stmt);
    $editFirst = mysqli_fetch_assoc($r);
    mysqli_stmt_close($stmt);
} elseif ($tab === 'sub' && $editId > 0) {
    $stmt = mysqli_prepare($connect, "select * from `pro_tag` where `tag_id`=? limit 1");
    $stmt->bind_param('i', $editId);
    mysqli_stmt_execute($stmt);
    $r = mysqli_stmt_get_result($stmt);
    $editSub = mysqli_fetch_assoc($r);
    mysqli_stmt_close($stmt);
}

adm_page_start(
    '导航与分类管理',
    'categories.php',
    '管理一级分类、二级标签与顶部文字导航：新增 / 修改 / 隐藏 / 删除 / 查询。',
    '<a class="adm-btn adm-btn--ghost" href="settings.php">← 返回站点设置</a>'
);
?>

<div class="adm-card" style="margin-bottom:16px">
    <div class="adm-card-body" style="padding:10px 14px">
        <?php foreach (array('first' => '① 一级分类', 'sub' => '② 二级标签', 'nav' => '③ 顶部文字导航') as $k => $label): ?>
            <a href="categories.php?tab=<?php echo $k; ?>"
               class="adm-btn adm-btn--sm <?php echo $tab === $k ? '' : 'adm-btn--ghost'; ?>"
               style="margin-right:6px"><?php echo $label; ?></a>
        <?php endforeach; ?>
    </div>
</div>

<?php if ($tab === 'first'): ?>
<!-- ============ 一级分类 ============ -->
<div class="adm-card">
    <div class="adm-card-head"><h2>一级分类</h2><span class="adm-tip">共 <?php echo count($firstList); ?> 个</span></div>
    <div class="adm-card-body">
        <form method="get" action="categories.php" class="adm-inline" style="margin-bottom:12px">
            <input type="hidden" name="tab" value="first">
            <input class="adm-input" type="text" name="kw" value="<?php echo adm_h($kw); ?>" placeholder="搜索分类名称" style="width:220px">
            <button type="submit" class="adm-btn adm-btn--ghost">🔍 查询</button>
            <a href="categories.php?tab=first" class="adm-btn adm-btn--ghost">全部</a>
        </form>
        <form method="post" action="categories.php" id="catEditForm" class="adm-inline" style="margin-bottom:16px;gap:8px;flex-wrap:wrap;<?php echo $editFirst ? 'background:#FFF6EE;padding:12px;border-radius:8px;border:1px solid #FFD9BF;' : ''; ?>">
            <?php echo AdminAuth::csrfField(); ?>
            <input type="hidden" name="action" value="first_save">
            <?php if ($editFirst): ?><input type="hidden" name="id" value="<?php echo (int)$editFirst['xie_id']; ?>"><span class="adm-tip" style="width:100%;color:#FF5000">正在编辑一级分类 #<?php echo (int)$editFirst['xie_id']; ?>，修改名称和排序后点"保存修改"</span><?php endif; ?>
            <input class="adm-input" type="text" name="xie_ty" required maxlength="100"
                   value="<?php echo adm_h($editFirst['xie_ty'] ?? ''); ?>" placeholder="分类名称，如：给排水" style="width:200px">
            <input class="adm-input" type="number" name="xie_code" value="<?php echo adm_h($editFirst['xie_code'] ?? 0); ?>"
                   placeholder="排序" style="width:90px">
            <label style="display:inline-flex;align-items:center;gap:4px">
                <input type="checkbox" name="xie_onoff" value="1" <?php echo (!isset($editFirst['xie_onoff']) || (int)$editFirst['xie_onoff'] === 1) ? 'checked' : ''; ?>>
                <span>显示</span>
            </label>
            <button type="submit" class="adm-btn"><?php echo $editFirst ? '💾 保存修改' : '＋ 新增分类'; ?></button>
            <?php if ($editFirst): ?><a href="categories.php?tab=first" class="adm-btn adm-btn--ghost">取消编辑</a><?php endif; ?>
        </form>
        <table class="adm-table">
            <thead><tr><th>ID</th><th>名称</th><th>排序</th><th>状态</th><th>二级标签</th><th>操作</th></tr></thead>
            <tbody>
            <?php foreach ($firstList as $row): ?>
                <?php
                $cid = (int)$row['xie_id'];
                $cnt = 0;
                $st = mysqli_prepare($connect, "select count(*) from `pro_tag` where `tag_fid`=?");
                $st->bind_param('i', $cid);
                $st->execute();
                $st->bind_result($cnt);
                $st->fetch();
                $st->close();
                ?>
                <tr>
                    <td><?php echo $cid; ?></td>
                    <td><b><?php echo adm_h($row['xie_ty']); ?></b></td>
                    <td><?php echo (int)$row['xie_code']; ?></td>
                    <td><?php echo (int)$row['xie_onoff'] === 1 ? adm_badge('显示', 'ok') : adm_badge('隐藏', 'gray'); ?></td>
                    <td><?php echo $cnt; ?> 个 <a href="categories.php?tab=sub&fid=<?php echo $cid; ?>">查看</a></td>
                    <td>
                        <a href="categories.php?tab=first&id=<?php echo $cid; ?>#catEditForm" class="adm-btn adm-btn--sm adm-btn--ghost">编辑</a>
                        <form method="post" style="display:inline" onsubmit="return confirm('确定切换显示状态？');">
                            <?php echo AdminAuth::csrfField(); ?>
                            <input type="hidden" name="action" value="first_toggle">
                            <input type="hidden" name="id" value="<?php echo $cid; ?>">
                            <input type="hidden" name="onoff" value="<?php echo (int)$row['xie_onoff'] === 1 ? 0 : 1; ?>">
                            <button type="submit" class="adm-btn adm-btn--sm adm-btn--ghost"><?php echo (int)$row['xie_onoff'] === 1 ? '隐藏' : '显示'; ?></button>
                        </form>
                        <form method="post" style="display:inline" onsubmit="return confirm('确定删除该一级分类？若还有二级标签或商品将无法删除。');">
                            <?php echo AdminAuth::csrfField(); ?>
                            <input type="hidden" name="action" value="first_delete">
                            <input type="hidden" name="id" value="<?php echo $cid; ?>">
                            <button type="submit" class="adm-btn adm-btn--sm adm-btn--ghost">删除</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (empty($firstList)): ?><tr><td colspan="6" class="adm-empty">没有匹配的一级分类</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<?php if ($tab === 'sub'): ?>
<!-- ============ 二级标签 ============ -->
<div class="adm-card">
    <div class="adm-card-head"><h2>二级标签</h2><span class="adm-tip">共 <?php echo count($subList); ?> 个</span></div>
    <div class="adm-card-body">
        <form method="get" action="categories.php" class="adm-inline" style="margin-bottom:12px">
            <input type="hidden" name="tab" value="sub">
            <select class="adm-input" name="fid" style="width:180px">
                <option value="0">全部一级分类</option>
                <?php foreach ($allFirst as $f): ?>
                    <option value="<?php echo (int)$f['xie_id']; ?>" <?php echo $filterFid === (int)$f['xie_id'] ? 'selected' : ''; ?>>
                        <?php echo adm_h($f['xie_ty']); ?></option>
                <?php endforeach; ?>
            </select>
            <input class="adm-input" type="text" name="kw" value="<?php echo adm_h($kw); ?>" placeholder="搜索标签名称" style="width:180px">
            <button type="submit" class="adm-btn adm-btn--ghost">🔍 查询</button>
            <a href="categories.php?tab=sub" class="adm-btn adm-btn--ghost">全部</a>
        </form>
        <form method="post" action="categories.php" id="catEditForm" class="adm-inline" style="margin-bottom:16px;gap:8px;flex-wrap:wrap;<?php echo $editSub ? 'background:#FFF6EE;padding:12px;border-radius:8px;border:1px solid #FFD9BF;' : ''; ?>">
            <?php echo AdminAuth::csrfField(); ?>
            <input type="hidden" name="action" value="sub_save">
            <?php if ($editSub): ?><input type="hidden" name="id" value="<?php echo (int)$editSub['tag_id']; ?>"><span class="adm-tip" style="width:100%;color:#FF5000">正在编辑二级标签 #<?php echo (int)$editSub['tag_id']; ?>，修改名称/所属/排序后点"保存修改"</span><?php endif; ?>
            <select class="adm-input" name="tag_fid" required style="width:180px">
                <option value="0">-- 选择一级分类 --</option>
                <?php foreach ($allFirst as $f): ?>
                    <option value="<?php echo (int)$f['xie_id']; ?>"
                        <?php echo ((int)($editSub['tag_fid'] ?? $filterFid) === (int)$f['xie_id']) ? 'selected' : ''; ?>>
                        <?php echo adm_h($f['xie_ty']); ?></option>
                <?php endforeach; ?>
            </select>
            <input class="adm-input" type="text" name="tag_name" required maxlength="100"
                   value="<?php echo adm_h($editSub['tag_name'] ?? ''); ?>" placeholder="标签名称，如：灯具光源" style="width:200px">
            <input class="adm-input" type="number" name="tag_rank" value="<?php echo adm_h($editSub['tag_rank'] ?? 0); ?>"
                   placeholder="排序" style="width:80px">
            <label style="display:inline-flex;align-items:center;gap:4px">
                <input type="checkbox" name="open_c" value="1" <?php echo (!isset($editSub['open_c']) || (int)$editSub['open_c'] === 1) ? 'checked' : ''; ?>>
                <span>显示</span>
            </label>
            <button type="submit" class="adm-btn"><?php echo $editSub ? '💾 保存修改' : '＋ 新增标签'; ?></button>
            <?php if ($editSub): ?><a href="categories.php?tab=sub" class="adm-btn adm-btn--ghost">取消编辑</a><?php endif; ?>
        </form>
        <table class="adm-table">
            <thead><tr><th>ID</th><th>标签名称</th><th>所属一级</th><th>排序</th><th>状态</th><th>操作</th></tr></thead>
            <tbody>
            <?php foreach ($subList as $row): ?>
                <tr>
                    <td><?php echo (int)$row['tag_id']; ?></td>
                    <td><b><?php echo adm_h($row['tag_name']); ?></b></td>
                    <td><?php echo adm_h($row['xie_ty'] ?? '—'); ?></td>
                    <td><?php echo (int)$row['tag_rank']; ?></td>
                    <td><?php echo (int)$row['open_c'] === 1 ? adm_badge('显示', 'ok') : adm_badge('隐藏', 'gray'); ?></td>
                    <td>
                        <a href="categories.php?tab=sub&id=<?php echo (int)$row['tag_id']; ?>#catEditForm" class="adm-btn adm-btn--sm adm-btn--ghost">编辑</a>
                        <form method="post" style="display:inline" onsubmit="return confirm('确定切换显示状态？');">
                            <?php echo AdminAuth::csrfField(); ?>
                            <input type="hidden" name="action" value="sub_toggle">
                            <input type="hidden" name="id" value="<?php echo (int)$row['tag_id']; ?>">
                            <input type="hidden" name="onoff" value="<?php echo (int)$row['open_c'] === 1 ? 0 : 1; ?>">
                            <button type="submit" class="adm-btn adm-btn--sm adm-btn--ghost"><?php echo (int)$row['open_c'] === 1 ? '隐藏' : '显示'; ?></button>
                        </form>
                        <form method="post" style="display:inline" onsubmit="return confirm('确定删除该标签？若已有商品使用该标签将无法删除。');">
                            <?php echo AdminAuth::csrfField(); ?>
                            <input type="hidden" name="action" value="sub_delete">
                            <input type="hidden" name="id" value="<?php echo (int)$row['tag_id']; ?>">
                            <button type="submit" class="adm-btn adm-btn--sm adm-btn--ghost">删除</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (empty($subList)): ?><tr><td colspan="6" class="adm-empty">没有匹配的二级标签</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<?php if ($tab === 'nav'): ?>
<!-- ============ 顶部文字导航 ============ -->
<div class="adm-card">
    <div class="adm-card-head"><h2>顶部文字导航</h2><span class="adm-tip">共 <?php echo count($navLinks); ?> 项 · 显示在「全部分类」左侧</span></div>
    <div class="adm-card-body">
        <form method="post" action="categories.php" class="adm-inline" style="margin-bottom:16px;gap:8px;flex-wrap:wrap">
            <?php echo AdminAuth::csrfField(); ?>
            <input type="hidden" name="action" value="nav_save">
            <?php if ($editNavIdx >= 0 && isset($navLinks[$editNavIdx])): ?>
                <input type="hidden" name="nav_idx" value="<?php echo $editNavIdx; ?>">
            <?php endif; ?>
            <input class="adm-input" type="text" name="nav_text" required maxlength="10"
                   value="<?php echo adm_h($navLinks[$editNavIdx]['text'] ?? ''); ?>" placeholder="文字（≤10字）" style="width:150px">
            <input class="adm-input" type="text" name="nav_url" maxlength="200"
                   value="<?php echo adm_h($navLinks[$editNavIdx]['url'] ?? ''); ?>" placeholder="链接，如 catalog.php?mulu=8" style="width:280px">
            <button type="submit" class="adm-btn"><?php echo ($editNavIdx >= 0 && isset($navLinks[$editNavIdx])) ? '💾 保存修改' : '＋ 新增导航'; ?></button>
            <?php if ($editNavIdx >= 0 && isset($navLinks[$editNavIdx])): ?><a href="categories.php?tab=nav" class="adm-btn adm-btn--ghost">取消编辑</a><?php endif; ?>
        </form>
        <table class="adm-table">
            <thead><tr><th>顺序</th><th>文字</th><th>链接</th><th>操作</th></tr></thead>
            <tbody>
            <?php foreach ($navLinks as $i => $link): ?>
                <tr>
                    <td><?php echo $i + 1; ?></td>
                    <td><b><?php echo adm_h($link['text']); ?></b></td>
                    <td><?php echo adm_h($link['url']); ?></td>
                    <td>
                        <a href="categories.php?tab=nav&edit=<?php echo $i; ?>" class="adm-btn adm-btn--sm adm-btn--ghost">编辑</a>
                        <?php if ($i > 0): ?>
                        <form method="post" style="display:inline">
                            <?php echo AdminAuth::csrfField(); ?>
                            <input type="hidden" name="action" value="nav_move">
                            <input type="hidden" name="nav_idx" value="<?php echo $i; ?>">
                            <input type="hidden" name="dir" value="up">
                            <button type="submit" class="adm-btn adm-btn--sm adm-btn--ghost">↑</button>
                        </form>
                        <?php endif; ?>
                        <?php if ($i < count($navLinks) - 1): ?>
                        <form method="post" style="display:inline">
                            <?php echo AdminAuth::csrfField(); ?>
                            <input type="hidden" name="action" value="nav_move">
                            <input type="hidden" name="nav_idx" value="<?php echo $i; ?>">
                            <input type="hidden" name="dir" value="down">
                            <button type="submit" class="adm-btn adm-btn--sm adm-btn--ghost">↓</button>
                        </form>
                        <?php endif; ?>
                        <form method="post" style="display:inline" onsubmit="return confirm('确定删除这条导航？');">
                            <?php echo AdminAuth::csrfField(); ?>
                            <input type="hidden" name="action" value="nav_delete">
                            <input type="hidden" name="nav_idx" value="<?php echo $i; ?>">
                            <button type="submit" class="adm-btn adm-btn--sm adm-btn--ghost">删除</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (empty($navLinks)): ?><tr><td colspan="4" class="adm-empty">还没有顶部导航，可在上方添加</td></tr><?php endif; ?>
            </tbody>
        </table>
        <p class="adm-hint" style="margin-top:12px">此处与「站点设置 → ⑥ 首页顶部导航」共用同一份数据，任一端修改都会同步。字体颜色 / 加粗等样式仍在站点设置里调整。</p>
    </div>
</div>
<?php endif; ?>

<?php adm_page_end(); ?>
