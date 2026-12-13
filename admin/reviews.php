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
 *  admin/reviews.php —— 评价管理
 * ----------------------------------------------------------------------------
 *  能做的事：
 *    · 查看全部评价（可按 显示/隐藏、星级、内容/用户 筛选）
 *    · 回复评价（前台商品页会显示「商家回复」，可覆盖修改）
 *    · 隐藏 / 显示：违规评价隐藏后前台不再显示，数据保留
 *    · 删除：连数据带晒图文件一起删（不可恢复）
 * ============================================================================
 */
require_once __DIR__ . '/inc/init.php';
adm_guard();

/* ---------------------------------------------------------------------------
 * 一、写操作：回复 / 隐藏显示 / 删除
 * ------------------------------------------------------------------------- */
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    AdminAuth::csrfVerify();

    $action = adm_input('action', '');
    $id     = adm_int('id', 0);
    $review = ReviewRepository::adminFind($id);

    if (!$review) {
        adm_redirect('reviews.php?' . http_build_query($_GET), '评价不存在。', 'err');
    }

    if ($action === 'reply') {
        $reply = adm_input('reply');
        if ($reply === '') {
            adm_redirect('reviews.php?' . http_build_query($_GET), '回复内容不能为空（要清空回复请直接改短再提交，或用隐藏）。', 'err');
        }
        $admin = AdminAuth::user();
        if (ReviewRepository::adminReply($id, (int)($admin['id'] ?? 0), $reply)) {
            AdminAuth::log('reviews', 'reply', '回复评价 #' . $id);
            adm_redirect('reviews.php?' . http_build_query($_GET), '回复已保存，前台商品页立即可见。');
        }
        adm_redirect('reviews.php?' . http_build_query($_GET), '回复失败（内容过长，限 500 字）。', 'err');
    }

    if ($action === 'toggle') {
        if (ReviewRepository::adminToggle($id)) {
            $hidden = (int)$review['status'] === 1;
            AdminAuth::log('reviews', 'toggle', ($hidden ? '隐藏' : '恢复显示') . '评价 #' . $id);
            adm_redirect('reviews.php?' . http_build_query($_GET), $hidden ? '该评价已隐藏，前台不再显示。' : '该评价已恢复显示。');
        }
        adm_redirect('reviews.php?' . http_build_query($_GET), '操作失败。', 'err');
    }

    if ($action === 'delete') {
        if (ReviewRepository::adminDelete($id)) {
            AdminAuth::log('reviews', 'delete', '删除评价 #' . $id);
            adm_redirect('reviews.php?' . http_build_query($_GET), '评价已删除（含晒图文件）。');
        }
        adm_redirect('reviews.php?' . http_build_query($_GET), '删除失败。', 'err');
    }

    adm_redirect('reviews.php', '未知操作。', 'err');
}

/* ---------------------------------------------------------------------------
 * 二、筛选与列表
 * ------------------------------------------------------------------------- */
$status = adm_input('status', '', 'get');
$star   = adm_input('star', '', 'get');
$kw     = adm_input('kw', '', 'get');
$page   = max(1, adm_int('page', 1, 'get'));
$size   = 20;

$filters = array();
if ($status !== '') { $filters['status'] = $status; }
if ($star !== '')   { $filters['star'] = $star; }
if ($kw !== '')     { $filters['kw'] = $kw; }

$total = ReviewRepository::adminCount($filters);
$pages = max(1, (int)ceil($total / $size));
$page  = min($page, $pages);
$list  = ReviewRepository::adminList($filters, $page, $size);

/* 批量取商品标题 / 订单号（列表展示用） */
$goodsMap = array();
$gids = array_values(array_unique(array_map(function ($r) { return (int)$r['goods_id']; }, $list)));
if (!empty($gids)) {
    $in = implode(',', $gids);
    $res = mysqli_query($connect, "select `id`,`title`,`new_code` from `xie_content` where `id` in ($in)");
    if ($res) {
        while ($row = mysqli_fetch_assoc($res)) { $goodsMap[(int)$row['id']] = $row; }
    }
}
$starNames = array(1 => '差评', 2 => '不满意', 3 => '一般', 4 => '满意', 5 => '超棒');

$keepQuery = array_filter(array('status' => $status, 'star' => $star, 'kw' => $kw), function ($v) { return $v !== ''; });

adm_page_start(
    '评价管理',
    'reviews.php',
    '共 ' . $total . ' 条评价。回复会显示在商品详情页；隐藏违规评价比删除更稳妥（保留证据）。',
    '<a class="adm-btn adm-btn--ghost" href="goods.php">🧱 去商品管理</a>'
);

adm_note('
    <strong>评价规则：</strong>买家每笔「已付款」订单可评价一次（1~5 星 + 文字 + 最多 3 张晒图）。<br>
    <strong>回复：</strong>填好后保存即生效，前台显示为「商家回复」；再次提交会覆盖。<br>
    <strong>隐藏：</strong>违规评价建议「隐藏」而不是删除，前台立即不可见，记录仍保留可追溯。
');
?>

<div class="adm-card">
    <div class="adm-card-head">
        <h2>评价列表</h2>
        <span class="adm-tip">共 <?php echo $total; ?> 条</span>
        <div class="adm-card-tools">
            <form method="get" action="reviews.php" class="adm-inline" style="gap:8px">
                <select class="adm-select adm-input--sm" name="status" style="width:100px">
                    <option value="">全部状态</option>
                    <option value="1" <?php echo $status === '1' ? 'selected' : ''; ?>>显示中</option>
                    <option value="0" <?php echo $status === '0' ? 'selected' : ''; ?>>已隐藏</option>
                </select>
                <select class="adm-select adm-input--sm" name="star" style="width:90px">
                    <option value="">全部星级</option>
                    <?php for ($s = 5; $s >= 1; $s--): ?>
                        <option value="<?php echo $s; ?>" <?php echo (string)$star === (string)$s ? 'selected' : ''; ?>><?php echo $s; ?> 星</option>
                    <?php endfor; ?>
                </select>
                <input class="adm-input adm-input--sm" type="text" name="kw" value="<?php echo adm_h($kw); ?>"
                       placeholder="评价内容 / 用户" style="width:160px">
                <button type="submit" class="adm-btn adm-btn--sm">筛选</button>
                <a class="adm-btn adm-btn--ghost adm-btn--sm" href="reviews.php">重置</a>
            </form>
        </div>
    </div>

    <div class="adm-card-body adm-card-body--flush">
        <?php if (empty($list)): ?>
            <div class="adm-empty"><i>✍️</i>暂无评价</div>
        <?php else: ?>
            <div class="adm-table-wrap">
                <table class="adm-table">
                    <tr>
                        <th style="width:190px">用户 / 星级</th>
                        <th>评价内容</th>
                        <th style="width:160px">商品</th>
                        <th style="width:140px">时间</th>
                        <th style="width:250px">操作</th>
                    </tr>
                    <?php foreach ($list as $r): ?>
                        <?php $g = $goodsMap[(int)$r['goods_id']] ?? null; ?>
                        <tr<?php echo (int)$r['status'] === 0 ? ' style="opacity:.55"' : ''; ?>>
                            <td class="adm-td-wrap">
                                <strong><?php echo adm_h($r['xm_nickname'] !== '' ? $r['xm_nickname'] : $r['zuser']); ?></strong>
                                <div class="adm-hint" style="display:block">
                                    <?php echo (int)$r['star']; ?> 星 · <?php echo adm_h($starNames[(int)$r['star']] ?? ''); ?>
                                </div>
                            </td>
                            <td class="adm-td-wrap">
                                <?php echo $r['content'] !== '' ? adm_h(xm_cut($r["content"], 80)) : '<span class="adm-hint">（无文字，仅晒图）</span>'; ?>
                                <?php if ($r['images'] !== ''): ?>
                                    <div class="adm-hint" style="display:block">
                                        🖼️ <?php echo count(explode(',', $r['images'])); ?> 张晒图
                                        <?php foreach (explode(',', $r['images']) as $img): ?>
                                            <a href="../img/<?php echo adm_h(trim($img)); ?>" target="_blank" rel="noopener">[看]</a>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                                <?php if ((string)$r['reply'] !== ''): ?>
                                    <div class="adm-hint" style="display:block;margin-top:4px">
                                        ↩ 已回复：<?php echo adm_h(xm_cut($r["reply"], 40)); ?>
                                    </div>
                                <?php endif; ?>
                                <?php if ((int)$r['status'] === 0): ?>
                                    <div style="margin-top:4px"><?php echo adm_badge('已隐藏', 'warn'); ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="adm-td-wrap">
                                <?php if ($g): ?>
                                    <a href="../goods.php?code=<?php echo urlencode($g['new_code']); ?>" target="_blank" rel="noopener">
                                        <?php echo adm_h(xm_cut($g['title'], 14)); ?>
                                    </a>
                                <?php else: ?>
                                    <span class="adm-hint">商品 #<?php echo (int)$r['goods_id']; ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="adm-hint"><?php echo adm_h($r['created_at']); ?></td>
                            <td>
                                <div class="adm-inline" style="gap:6px">
                                    <form method="post" action="reviews.php?<?php echo adm_h(http_build_query($keepQuery)); ?>"
                                          style="display:flex;gap:6px;flex-wrap:wrap">
                                        <?php echo AdminAuth::csrfField(); ?>
                                        <input type="hidden" name="action" value="reply">
                                        <input type="hidden" name="id" value="<?php echo (int)$r['id']; ?>">
                                        <input class="adm-input adm-input--sm" type="text" name="reply"
                                               value="<?php echo adm_h($r['reply']); ?>" placeholder="商家回复…" style="width:130px">
                                        <button type="submit" class="adm-btn adm-btn--sm">回复</button>
                                    </form>
                                    <form method="post" action="reviews.php?<?php echo adm_h(http_build_query($keepQuery)); ?>" style="display:inline">
                                        <?php echo AdminAuth::csrfField(); ?>
                                        <input type="hidden" name="action" value="toggle">
                                        <input type="hidden" name="id" value="<?php echo (int)$r['id']; ?>">
                                        <button type="submit" class="adm-btn adm-btn--sm adm-btn--ghost">
                                            <?php echo (int)$r['status'] === 1 ? '隐藏' : '恢复'; ?>
                                        </button>
                                    </form>
                                    <form method="post" action="reviews.php?<?php echo adm_h(http_build_query($keepQuery)); ?>" style="display:inline">
                                        <?php echo AdminAuth::csrfField(); ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?php echo (int)$r['id']; ?>">
                                        <button type="submit" class="adm-btn adm-btn--sm adm-btn--ghost"
                                                data-confirm="删除后不可恢复（含晒图文件），确定删除该评价？">删除</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </table>
            </div>
            <?php echo adm_pager($page, $pages, $keepQuery); ?>
        <?php endif; ?>
    </div>
</div>

<?php adm_page_end(); ?>
