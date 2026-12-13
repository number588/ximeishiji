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
 *  admin/goods.php —— 商品管理（列表 + 编辑）
 * ----------------------------------------------------------------------------
 *  列表功能：
 *    · 关键词搜索（标题 / 详情页识别码）
 *    · 筛选：支付方式（金币 / 现金）、商品类型（实物 / 虚拟）、上下架
 *    · 快捷上下架（con_onoff 1 = 上架，2 = 下架；前台只显示上架商品）
 *  编辑功能（点「编辑」）：
 *    · 基础：标题、卖点简介、关键词标签、星级
 *    · 价格与支付：xm_price 售价、xm_pay_type 金币/现金
 *    · 商品类型：实物 / 虚拟；虚拟商品可填下载地址与提取码
 *    · 详情页模块显示开关：客服 / 进店 / 收藏 / 缩略图 / 参数信息
 *    · 主图：上传新图或手动填写文件名（对应 new_showpic）
 *  ★ 所有写操作：CSRF 校验 + 字段白名单 + 参数绑定 + 操作日志
 * ============================================================================
 */
require_once __DIR__ . '/inc/init.php';
require_once __DIR__ . '/inc/upload.php';
adm_guard();

/**
 * 分类级权限守卫（2026-12-10）：普通管理员只能操作自己被授权分类下的商品。
 * 越权时跳回列表并给出提示，不暴露商品详情。
 */
function adm_require_category($goods)
{
    if ($goods && !AdminAuth::canManageCategory($goods['type'] ?? 0, $goods['key_biao'] ?? 0)) {
        adm_redirect('goods.php', '你没有该商品所属分类的管理权限。', 'err');
    }
}

/* ---------------------------------------------------------------------------
 * 一、写操作
 * ------------------------------------------------------------------------- */
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    AdminAuth::csrfVerify();
    $action = adm_input('action', 'save');
    $id = adm_int('id', 0);

    /* ---------- 快捷上下架 ---------- */
    if ($action === 'shelf' && $id > 0) {
        adm_require_category(GoodsRepository::fetchById($id));
        $shelf = adm_int('shelf', 2) === 1 ? 1 : 2;
        GoodsRepository::adminSetShelf($id, $shelf);
        AdminAuth::log('goods', 'shelf', '商品 #' . $id . ' → ' . ($shelf === 1 ? '上架' : '下架'));
        adm_redirect('goods.php?' . http_build_query($_GET), '商品状态已更新。');
    }

    /* ---------- 重新生成本商品二维码（换域名后用） ---------- */
    if ($action === 'qr_make' && $id > 0) {
        $g = GoodsRepository::fetchById($id);
        adm_require_category($g);
        if ($g) {
            $qrFile = GoodsQr::ensure($g['new_code'], GoodsQr::detailUrl($g), true);
            if ($qrFile !== '') {
                GoodsRepository::adminUpdate($id, array('xm_qr' => $qrFile));
                AdminAuth::log('goods', 'qr_make', '重建二维码 #' . $id . ' → ' . $qrFile);
                adm_redirect('goods.php?edit=' . $id, '二维码已重新生成（内容：' . GoodsQr::detailUrl($g) . '）。');
            }
        }
        adm_redirect('goods.php?edit=' . $id, '生成失败：请确认 PHP 已开启 GD 扩展、Qcode/ 目录可写。', 'err');
    }

    /* ---------- 保存编辑 ---------- */
    if ($action === 'save' && $id > 0) {
        /* 原商品 + 目标分类都必须在该管理员的权限范围内，防止改分类越权 */
        adm_require_category(GoodsRepository::fetchById($id));
        $data = array(
            'title'            => adm_input('title'),
            'keywords'         => adm_input('keywords'),
            'xie_brief'        => adm_input('xie_brief'),
            /* 图文详情：富文本原样保存，但入库前过滤 <script>/onerror 等危险内容 */
            'content'          => adm_editor_normalize(adm_clean_html(adm_input('content'))),
            /* 分类归属：type=一级分类 id，key_biao=二级标签 id（决定 catalog?mulu= 归属） */
            'type'             => adm_int('type', 0),
            'key_biao'         => adm_input('key_biao'),
            /* 门店信息 + 排序权重 */
            'new_website'      => adm_input('new_website'),
            'addresss'         => adm_input('addresss'),
            'lists'            => adm_int('lists', 0),
            'star1'            => min(5, max(1, adm_int('star1', 5))),
            'con_onoff'        => adm_int('con_onoff', 1) === 1 ? 1 : 2,
            'xm_price'         => round((float)adm_input('xm_price', '0'), 2),
            'xm_stock'         => max(-1, adm_int('xm_stock', -1)),
            /* 卡片价格字段（整数）与售价同步，避免详情页与列表中价格不一致 */
            'xie_numbers'      => (int)round((float)adm_input('xm_price', '0')),
            'xm_pay_type'      => in_array(adm_input('xm_pay_type', 'cash'), array('coin', 'cash', 'reward'), true) ? adm_input('xm_pay_type', 'cash') : 'cash',
            'xm_goods_type'    => in_array(adm_input('xm_goods_type', 'physical'), array('physical', 'virtual', 'article'), true) ? adm_input('xm_goods_type', 'physical') : 'physical',
            'xm_download_url'  => adm_input('xm_download_url'),
            'xm_download_code' => adm_input('xm_download_code'),
            'xm_t_service'     => isset($_POST['xm_t_service']) ? 1 : 0,
            'xm_t_enter'       => isset($_POST['xm_t_enter']) ? 1 : 0,
            'xm_t_fav'         => isset($_POST['xm_t_fav']) ? 1 : 0,
            'xm_t_gallery'     => isset($_POST['xm_t_gallery']) ? 1 : 0,
            'xm_t_params'      => isset($_POST['xm_t_params']) ? 1 : 0,
            /* 作者/商户名 + 单独开售（全站停售时，只有这里勾了「单独开售」的商品能卖） */
            'xm_author'        => adm_input('xm_author'),
            'xm_sales_on'      => adm_int('xm_sales_on', 0) === 1 ? 1 : 0,
        );

        if (!AdminAuth::canManageCategory($data['type'], $data['key_biao'])) {
            adm_redirect('goods.php?edit=' . $id, '保存失败：你没有所选分类的管理权限。', 'err');
        }

        /* 虚拟商品必须有下载地址（信息文章不需要，可纯文字/打赏） */
        if ($data['xm_goods_type'] === 'virtual' && $data['xm_download_url'] === '') {
            adm_redirect('goods.php?edit=' . $id, '虚拟商品必须填写下载地址。', 'err');
        }

        /* ---------- 轮播图：先取保留的旧图，再追加新上传的图，最多 10 张 ---------- */
        $kept = array();
        $keepRaw = isset($_POST['keep_images']) && is_array($_POST['keep_images']) ? $_POST['keep_images'] : array();
        foreach ($keepRaw as $kf) {
            $kf = basename((string)$kf);
            if ($kf !== '' && !in_array($kf, $kept, true) && count($kept) < 10) {
                $kept[] = $kf;
            }
        }
        list($newImgs, $upErr) = adm_upload_images('images', 10 - count($kept));
        if ($upErr !== '') {
            adm_redirect('goods.php?edit=' . $id, $upErr, 'err');
        }
        $allImgs = array_merge($kept, $newImgs);
        $allImgs = array_slice($allImgs, 0, 10);
        $data['xm_images'] = json_encode($allImgs, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        /* 主图 = 第一张（兼容旧字段与卡片展示） */
        if (!empty($allImgs)) {
            $data['new_showpic'] = $allImgs[0];
        } else {
            $manual = adm_input('new_showpic');
            if ($manual !== '') {
                $data['new_showpic'] = basename($manual);
            }
        }

        if ($data['title'] === '') {
            adm_redirect('goods.php?edit=' . $id, '商品标题不能为空。', 'err');
        }

        if (GoodsRepository::adminUpdate($id, $data)) {
            /* 自动生成/刷新本商品二维码（内容 = 详情页完整 URL，存 Qcode/识别码.png）。
               识别码没变且有图时直接复用，不重复写盘。 */
            $fresh = GoodsRepository::fetchById($id);
            if ($fresh) {
                $qrFile = GoodsQr::ensure($fresh['new_code'], GoodsQr::detailUrl($fresh), false);
                if ($qrFile !== '') {
                    GoodsRepository::adminUpdate($id, array('xm_qr' => $qrFile));
                }
            }
            AdminAuth::log('goods', 'save',
                '保存商品 #' . $id . '《' . xm_cut($data['title'], 20) . '》 价格 ' . $data['xm_price']
                . ' ' . ($data['xm_pay_type'] === 'coin' ? '金币' : '元')
                . ($data['xm_goods_type'] === 'virtual' ? '｜虚拟' : '｜实物'));
            adm_redirect('goods.php?edit=' . $id, '商品已保存。');
        }
        adm_redirect('goods.php?edit=' . $id, '保存失败：数据库写入异常。', 'err');
    }
}

/* ---------------------------------------------------------------------------
 * 二、查询条件 + 列表数据
 * ------------------------------------------------------------------------- */
$kw      = adm_input('q', '', 'get');
$payType = adm_input('pay_type', '', 'get');
$gType   = adm_input('goods_type', '', 'get');
$shelf   = adm_input('shelf', '', 'get');
$page    = max(1, adm_int('page', 1, 'get'));
$size    = 20;

$filters = array('pay_type' => $payType, 'goods_type' => $gType, 'shelf' => $shelf);
/* 分类级权限：普通管理员只统计 / 列出自己被授权分类的商品 */
$allowedTypes = AdminAuth::allowedTypeIds();
if ($allowedTypes !== null) {
    $filters['cat_type_ids'] = $allowedTypes;
    $filters['cat_tag_ids']  = AdminAuth::allowedTagIds();
}
$total   = GoodsRepository::adminCount($kw, $filters);
$pages   = max(1, (int)ceil($total / $size));
$page    = min($page, $pages);
$list    = GoodsRepository::adminList($kw, $page, $size, $filters);

/* 当前编辑的商品 */
$editId = adm_int('edit', 0, 'get');
$edit   = $editId > 0 ? GoodsRepository::fetchById($editId) : null;
adm_require_category($edit);

/* 分类数据：一级 xie_type + 二级 pro_tag（编辑页的分类下拉 + JS 联动用）
   ★ 按权限过滤：普通管理员在下拉里只能看到自己能管的分类 */
$catTree = AdminAuth::filterCategoryTree(CategoryRepository::fetchMenuTree());
$tagMap  = array();
foreach ($catTree as $c) {
    $tagMap[(int)$c['id']] = array();
    foreach ($c['subs'] as $s) {
        $tagMap[(int)$c['id']][] = array('id' => (int)$s['id'], 'name' => $s['name']);
    }
}

/* 图片路径：数据库只存文件名，前台按 img/ 目录拼 */
$imgUrl = function ($file) {
    $file = trim((string)$file);
    return $file === '' ? '' : '../img/' . rawurlencode(basename($file));
};

/* 保留筛选条件，供分页 / 上下架跳转使用 */
$keepQuery = array_filter(array(
    'q' => $kw, 'pay_type' => $payType, 'goods_type' => $gType, 'shelf' => $shelf,
), function ($v) { return $v !== ''; });

adm_page_start(
    '商品管理',
    'goods.php',
    '共 ' . $total . ' 条商品，前台只展示「上架」状态的商品。价格与支付方式改完立即影响详情页与下单。',
    '<a class="adm-btn" href="goods_add.php">➕ 新增商品</a>'
    . '<a class="adm-btn adm-btn--ghost" href="../catalog.php" target="_blank" rel="noopener">🔍 前台商品列表</a>'
);

adm_note('
    <strong>怎么改价格：</strong>在下方列表点某条商品的「编辑」→ 修改「售价」→ 保存。金币支付时数字代表金币数。' . '<br>
    <strong>虚拟商品：</strong>商品类型选「虚拟」后，务必填写下载地址（和提取码，可选）；用户付款成功后会自动弹出下载弹窗。' . '<br>
    <strong>上下架：</strong>点列表里的「下架」后，该商品在首页/分类页/详情页都不再展示（订单记录不受影响）。' . '<br>
    <strong>商品编码：</strong>列表里 <code>#id</code> 是数据库内部编号；后面那串是「对外识别码 new_code」，
    就是详情页地址 <code>goods.php?code=…</code> 用的。识别码创建后不建议改（改了下发出去的链接会失效）。'
);
?>

<?php if ($edit): ?>
<!-- ══════════════ 编辑商品 ══════════════ -->
<div class="adm-card">
    <div class="adm-card-head">
        <h2>编辑商品 #<?php echo (int)$edit['id']; ?></h2>
        <span class="adm-tip">识别码 <?php echo adm_h($edit['new_code']); ?></span>
        <div class="adm-card-tools">
            <a class="adm-btn adm-btn--ghost adm-btn--sm" href="goods.php?<?php echo adm_h(http_build_query($keepQuery)); ?>">← 返回列表</a>
            <?php if (!empty($edit['new_code'])): ?>
                <a class="adm-btn adm-btn--ghost adm-btn--sm" target="_blank" rel="noopener"
                   href="../goods.php?code=<?php echo urlencode($edit['new_code']); ?>">查看前台页面</a>
            <?php endif; ?>
            <form method="post" action="goods.php?edit=<?php echo (int)$edit['id']; ?>" style="display:inline">
                <?php echo AdminAuth::csrfField(); ?>
                <input type="hidden" name="action" value="qr_make">
                <input type="hidden" name="id" value="<?php echo (int)$edit['id']; ?>">
                <button type="submit" class="adm-btn adm-btn--ghost adm-btn--sm"
                        data-confirm="按当前域名重新生成本商品二维码？">🔄 重生成二维码</button>
            </form>
        </div>
    </div>
    <div class="adm-card-body">
        <form method="post" action="goods.php?edit=<?php echo (int)$edit['id']; ?>" enctype="multipart/form-data">
            <?php echo AdminAuth::csrfField(); ?>
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="id" value="<?php echo (int)$edit['id']; ?>">

            <div class="adm-grid adm-grid--2">
                <div>
                    <div class="adm-field">
                        <label for="title">商品标题</label>
                        <input class="adm-input" id="title" type="text" name="title" required
                               value="<?php echo adm_h($edit['title']); ?>">
                    </div>
                    <div class="adm-field">
                        <label for="keywords">关键词 / 标签 <small>（逗号分隔，前台卡片显示前几个）</small></label>
                        <input class="adm-input" id="keywords" type="text" name="keywords"
                               value="<?php echo adm_h($edit['keywords']); ?>" placeholder="如：五金,门锁,静音">
                    </div>
                    <div class="adm-field">
                        <label for="xie_brief">卖点简介 <small>（详情页标题下方的一句话）</small></label>
                        <textarea class="adm-textarea" id="xie_brief" name="xie_brief" rows="3"><?php echo adm_h($edit['xie_brief']); ?></textarea>
                    </div>
                    <div class="adm-grid adm-grid--2">
                        <div class="adm-field">
                            <label for="star1">星级 <small>（1~5，前台显示 ★）</small></label>
                            <select class="adm-select" id="star1" name="star1">
                                <?php for ($i = 5; $i >= 1; $i--): ?>
                                    <option value="<?php echo $i; ?>" <?php echo (int)$edit['star1'] === $i ? 'selected' : ''; ?>>
                                        <?php echo str_repeat('★', $i) . '（' . $i . ' 星）'; ?>
                                    </option>
                                <?php endfor; ?>
                            </select>
                        </div>
                        <div class="adm-field">
                            <label for="con_onoff">上架状态</label>
                            <select class="adm-select" id="con_onoff" name="con_onoff">
                                <option value="1" style="color:#0a8f3c;font-weight:700;background:#eafaf0" <?php echo (int)$edit['con_onoff'] === 1 ? 'selected' : ''; ?>>● 上架（前台可见）</option>
                                <option value="2" style="color:#d64541;font-weight:700;background:#fdeeee" <?php echo (int)$edit['con_onoff'] !== 1 ? 'selected' : ''; ?>>● 下架（前台隐藏）</option>
                            </select>
                        </div>
                    </div>
                </div>

                <div>
                    <div class="adm-field">
                        <label>商品轮播图 <small>（最多 10 张，第一张为主图；前台可点击/轮播/放大）</small></label>
                        <?php
                        $existImgs = function_exists('xm_gallery_urls')
                            ? xm_gallery_urls($edit, '../img/')
                            : array();
                        /* xm_gallery_urls 需要真实文件路径，这里用 basename 还原文件名 */
                        $existFiles = array();
                        if (function_exists('xm_gallery_urls')) {
                            $decoded = json_decode((string)($edit['xm_images'] ?? ''), true);
                            if (is_array($decoded)) {
                                foreach ($decoded as $f) { $existFiles[] = basename((string)$f); }
                            }
                        }
                        if (empty($existFiles) && !empty($edit['new_showpic'])) {
                            $existFiles[] = basename((string)$edit['new_showpic']);
                        }
                        ?>
                        <div id="galleryEditor" class="xm-gallery-editor">
                            <?php foreach ($existFiles as $ef): ?>
                                <div class="xm-gallery-item" data-file="<?php echo adm_h($ef); ?>">
                                    <img src="<?php echo adm_h($imgUrl($ef)); ?>" alt="商品图">
                                    <button type="button" class="xm-gallery-del" title="删除这张">×</button>
                                    <input type="hidden" name="keep_images[]" value="<?php echo adm_h($ef); ?>">
                                </div>
                            <?php endforeach; ?>
                            <label class="xm-gallery-add" id="galleryAdd" title="点击上传新图">
                                <span>＋</span>
                                <input type="file" name="images[]" id="galleryInput" accept="image/*" multiple hidden>
                            </label>
                        </div>
                        <span class="adm-hint" style="display:block;margin-top:6px">
                            已上传 <b id="galleryCount"><?php echo count($existFiles); ?></b>/10 张。点「＋」可一次选多张；点图片右上角 × 删除。保存后前台详情图片区生效。
                        </span>
                    </div>
                </div>
            </div>

            <hr style="border:none;border-top:1px solid #E4EAF0;margin:6px 0 18px">

            <div class="adm-grid adm-grid--3">
                <div class="adm-field">
                    <label for="xm_price">售价 <small>（金币数或元）</small></label>
                    <input class="adm-input" id="xm_price" type="number" step="0.01" min="0" name="xm_price"
                           value="<?php echo adm_h($edit['xm_price']); ?>">
                    <span class="adm-hint" style="display:block">支付成功自动减 1 件库存</span>
                </div>
                <div class="adm-field">
                    <label>支付方式</label>
                    <div class="adm-radios">
                        <label><input type="radio" name="xm_pay_type" value="coin"
                            <?php echo $edit['xm_pay_type'] === 'coin' ? 'checked' : ''; ?>>金币支付</label>
                        <label><input type="radio" name="xm_pay_type" value="cash"
                            <?php echo $edit['xm_pay_type'] === 'cash' ? 'checked' : ''; ?>>现金支付</label>
                        <label><input type="radio" name="xm_pay_type" value="reward"
                            <?php echo $edit['xm_pay_type'] === 'reward' ? 'checked' : ''; ?>>打赏</label>
                    </div>
                    <span class="adm-hint" style="display:block">打赏按现金通道收款，金额用售价（前台显示「打赏」按钮）。</span>
                </div>
                <div class="adm-field">
                    <label>商品类型</label>
                    <div class="adm-radios">
                        <label><input type="radio" name="xm_goods_type" value="physical"
                            <?php echo $edit['xm_goods_type'] === 'physical' ? 'checked' : ''; ?>>实物商品</label>
                        <label><input type="radio" name="xm_goods_type" value="virtual"
                            <?php echo $edit['xm_goods_type'] === 'virtual' ? 'checked' : ''; ?>>虚拟商品</label>
                        <label><input type="radio" name="xm_goods_type" value="article"
                            <?php echo $edit['xm_goods_type'] === 'article' ? 'checked' : ''; ?>>信息文章</label>
                    </div>
                    <span class="adm-hint" style="display:block">信息文章适合科普/博客，无需下载地址；可打赏。</span>
                </div>
                <div class="adm-field">
                    <label for="xm_stock">库存数量 <small>（-1 = 不限库存）</small></label>
                    <input class="adm-input" id="xm_stock" type="number" min="-1" name="xm_stock"
                           value="<?php echo adm_h(xm_int($edit['xm_stock'] ?? -1, -1)); ?>">
                    <span class="adm-hint" style="display:block">0 = 已售罄（前台停止购买）；补货后改回正数即可恢复。</span>
                </div>
            </div>

            <div class="adm-grid adm-grid--2">
                <div class="adm-field">
                    <label for="xm_download_url">下载地址 <small>（仅虚拟商品）</small></label>
                    <input class="adm-input" id="xm_download_url" type="text" name="xm_download_url"
                           value="<?php echo adm_h($edit['xm_download_url']); ?>" placeholder="如：https://pan.xxx.com/s/abcd">
                </div>
                <div class="adm-field">
                    <label for="xm_download_code">提取码 <small>（可选）</small></label>
                    <input class="adm-input" id="xm_download_code" type="text" name="xm_download_code"
                           value="<?php echo adm_h($edit['xm_download_code']); ?>" placeholder="如：x7k2">
                </div>
            </div>

            <!-- 分类归属 / 排序 / 门店信息 -->
            <div class="adm-grid adm-grid--2">
                <div class="adm-field">
                    <label for="type">一级分类 <small>（改这里会影响详情页面包屑）</small></label>
                    <select class="adm-select" id="type" name="type">
                        <?php foreach ($catTree as $c): ?>
                            <option value="<?php echo (int)$c['id']; ?>"
                                <?php echo (int)$c['id'] === (int)$edit['type'] ? 'selected' : ''; ?>>
                                <?php echo adm_h($c['title']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="adm-field">
                    <label for="key_biao">二级标签 <small>（决定出现在哪个分类页 catalog.php?mulu=）</small></label>
                    <select class="adm-select" id="key_biao" name="key_biao">
                        <?php
                        $curTags = isset($tagMap[(int)$edit['type']]) ? $tagMap[(int)$edit['type']] : array();
                        foreach ($curTags as $t): ?>
                            <option value="<?php echo (int)$t['id']; ?>"
                                <?php echo (string)$t['id'] === (string)$edit['key_biao'] ? 'selected' : ''; ?>>
                                <?php echo adm_h($t['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="adm-grid adm-grid--3">
                <div class="adm-field">
                    <label for="lists">排序权重 <small>（越大越靠前）</small></label>
                    <input class="adm-input" id="lists" type="number" name="lists"
                           value="<?php echo adm_h($edit['lists']); ?>">
                </div>
                <div class="adm-field">
                    <label for="xm_author">作者 / 商户名 <small>（关闭销售后详情页显示）</small></label>
                    <input class="adm-input" id="xm_author" type="text" name="xm_author" maxlength="100"
                           value="<?php echo adm_h($edit['xm_author'] ?? ''); ?>"
                           placeholder="如：张师傅 / 西安××建材">
                </div>
                <div class="adm-field">
                    <label for="xm_sales_on">单独开售 <small>（全站停售时仍可卖）</small></label>
                    <select class="adm-select" id="xm_sales_on" name="xm_sales_on">
                        <option value="0" <?php echo empty($edit['xm_sales_on']) ? 'selected' : ''; ?>>跟随全站开关</option>
                        <option value="1" <?php echo !empty($edit['xm_sales_on']) ? 'selected' : ''; ?>>✅ 强制开售（不受全站停售影响）</option>
                    </select>
                </div>
                <div class="adm-field">
                    <label for="new_website">联系电话</label>
                    <input class="adm-input" id="new_website" type="text" name="new_website"
                           value="<?php echo adm_h($edit['new_website']); ?>">
                </div>
                <div class="adm-field">
                    <label for="addresss">门店地址 <small>（详情页参数信息显示）</small></label>
                    <input class="adm-input" id="addresss" type="text" name="addresss"
                           value="<?php echo adm_h($edit['addresss']); ?>">
                </div>
            </div>

            <div class="adm-field">
                <span class="adm-label">商品二维码 <small>（详情页标题右侧显示，扫码直达本页；受后台「商品二维码开关」控制）</small></span>
                <div style="display:flex;gap:14px;align-items:flex-start;flex-wrap:wrap">
                    <?php $qrUrl = GoodsQr::urlOf($edit); ?>
                    <?php if ($qrUrl !== ''): ?>
                        <img src="../<?php echo adm_h($qrUrl); ?>?t=<?php echo (int)@filemtime(XM_ROOT . '/' . $qrUrl); ?>"
                             alt="商品二维码"
                             style="width:96px;height:96px;border:1px solid #e5e9f0;border-radius:6px;background:#fff;image-rendering:pixelated">
                    <?php else: ?>
                        <span class="adm-hint" style="margin:0">尚未生成 —— 保存商品时会自动生成。</span>
                    <?php endif; ?>
                    <span class="adm-hint" style="margin:0;flex:1 1 260px">
                        扫码内容：<code><?php echo adm_h(GoodsQr::detailUrl($edit)); ?></code><br>
                        换域名后点右上角「重生成二维码」，或到「基础设置 → ⑦ 销售与二维码」批量重建。
                    </span>
                </div>
            </div>

            <div class="adm-field">
                <label for="content">图文详情 <small>（富文本编辑器，保存时自动过滤 &lt;script&gt; / onerror 等危险内容）</small></label>
                <?php adm_editor('content', $edit['content'], array(
                    'height'      => 480,
                    'placeholder' => '在这里写商品详情：材质、规格、适用场景……可直接从 Word 粘贴，或把图片拖进来',
                )); ?>
                <span class="adm-hint">换行、加粗、插图都可以直接点工具栏；图片上传后与前台显示效果一致。</span>
            </div>

            <div class="adm-field">
                <span class="adm-label">详情页右侧模块显示开关</span>
                <div class="adm-inline" style="gap:22px">
                    <?php
                    $toggles = array(
                        'xm_t_service' => '客服',
                        'xm_t_enter'   => '进店',
                        'xm_t_fav'     => '收藏',
                        'xm_t_gallery' => '缩略图',
                        'xm_t_params'  => '参数信息',
                    );
                    foreach ($toggles as $f => $label): ?>
                        <label class="adm-switch">
                            <input type="checkbox" name="<?php echo $f; ?>" value="1"
                                <?php echo (int)$edit[$f] === 1 ? 'checked' : ''; ?>>
                            <span class="adm-switch-track"></span>
                            <span class="adm-switch-text"><?php echo adm_h($label); ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <div style="display:flex;gap:12px;margin-top:20px">
                <button type="submit" class="adm-btn">💾 保存商品</button>
                <a class="adm-btn adm-btn--ghost" href="goods.php?<?php echo adm_h(http_build_query($keepQuery)); ?>">取消</a>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<!-- ══════════════ 筛选 + 列表 ══════════════ -->
<div class="adm-card">
    <div class="adm-card-head">
        <h2>商品列表</h2>
        <span class="adm-tip">共 <?php echo $total; ?> 条</span>
        <div class="adm-card-tools">
            <form method="get" action="goods.php" class="adm-inline" style="gap:8px">
                <input class="adm-input adm-input--sm" type="text" name="q" value="<?php echo adm_h($kw); ?>"
                       placeholder="搜标题 / 识别码" style="width:170px">
                <select class="adm-select adm-input--sm" name="pay_type" style="width:110px">
                    <option value="">全部支付</option>
                    <option value="coin" <?php echo $payType === 'coin' ? 'selected' : ''; ?>>金币</option>
                    <option value="cash" <?php echo $payType === 'cash' ? 'selected' : ''; ?>>现金</option>
                </select>
                <select class="adm-select adm-input--sm" name="goods_type" style="width:110px">
                    <option value="">全部类型</option>
                    <option value="physical" <?php echo $gType === 'physical' ? 'selected' : ''; ?>>实物</option>
                    <option value="virtual" <?php echo $gType === 'virtual' ? 'selected' : ''; ?>>虚拟</option>
                </select>
                <select class="adm-select adm-input--sm" name="shelf" style="width:110px">
                    <option value="">全部状态</option>
                    <option value="1" <?php echo $shelf === '1' ? 'selected' : ''; ?>>已上架</option>
                    <option value="2" <?php echo $shelf === '2' ? 'selected' : ''; ?>>已下架</option>
                </select>
                <button type="submit" class="adm-btn adm-btn--sm">筛选</button>
                <a class="adm-btn adm-btn--ghost adm-btn--sm" href="goods.php">重置</a>
            </form>
        </div>
    </div>

    <div class="adm-card-body adm-card-body--flush">
        <?php if (empty($list)): ?>
            <div class="adm-empty"><i>🧱</i>没有符合条件的商品</div>
        <?php else: ?>
            <div class="adm-table-wrap">
                <table class="adm-table">
                    <tr>
                        <th style="width:60px">主图</th>
                        <th>商品</th>
                        <th style="width:110px">售价</th>
                        <th style="width:90px">支付</th>
                        <th style="width:90px">类型</th>
                        <th style="width:90px">状态</th>
                        <th style="width:150px">操作</th>
                    </tr>
                    <?php foreach ($list as $g): ?>
                        <tr>
                            <td>
                                <?php if ($imgUrl($g['new_showpic']) !== ''): ?>
                                    <img class="adm-thumb" src="<?php echo adm_h($imgUrl($g['new_showpic'])); ?>" alt="">
                                <?php else: ?>
                                    <span class="adm-thumb" style="display:flex;align-items:center;justify-content:center">🪵</span>
                                <?php endif; ?>
                            </td>
                            <td class="adm-td-wrap">
                                <strong><?php echo adm_h(xm_cut($g['title'], 26)); ?></strong><br>
                                <span class="adm-hint" style="display:inline">#<?php echo (int)$g['id']; ?> · <?php echo adm_h($g['new_code']); ?></span>
                            </td>
                            <td><strong style="color:#FF5000"><?php echo number_format((float)$g['xm_price'], 2); ?></strong>
                                <?php $gStock = xm_int($g['xm_stock'] ?? -1, -1);
                                if ($gStock === 0): ?>
                                    <div class="adm-hint"><?php echo adm_badge('售罄', 'err'); ?></div>
                                <?php elseif ($gStock > 0): ?>
                                    <div class="adm-hint">库存 <?php echo $gStock; ?></div>
                                <?php endif; ?></td>
                            <td><?php echo $g['xm_pay_type'] === 'coin' ? adm_badge('金币', 'brand') : adm_badge('现金', 'info'); ?></td>
                            <td><?php echo $g['xm_goods_type'] === 'virtual' ? adm_badge('虚拟', 'warn') : adm_badge('实物', 'gray'); ?></td>
                            <td><?php echo (int)$g['con_onoff'] === 1 ? adm_badge('已上架', 'ok') : adm_badge('已下架', 'err'); ?></td>
                            <td>
                                <a class="adm-link-btn" href="goods.php?edit=<?php echo (int)$g['id']; ?>&<?php echo adm_h(http_build_query($keepQuery)); ?>">编辑</a>
                                <span style="color:#DDE5EC">|</span>
                                <?php if (!empty($g['new_code'])): ?>
                                    <a class="adm-link-btn" target="_blank" rel="noopener"
                                       href="../goods.php?code=<?php echo urlencode($g['new_code']); ?>">预览</a>
                                    <span style="color:#DDE5EC">|</span>
                                <?php endif; ?>
                                <form method="post" action="goods.php?<?php echo adm_h(http_build_query($keepQuery)); ?>" style="display:inline">
                                    <?php echo AdminAuth::csrfField(); ?>
                                    <input type="hidden" name="action" value="shelf">
                                    <input type="hidden" name="id" value="<?php echo (int)$g['id']; ?>">
                                    <input type="hidden" name="shelf" value="<?php echo (int)$g['con_onoff'] === 1 ? 2 : 1; ?>">
                                    <button type="submit" class="adm-link-btn <?php echo (int)$g['con_onoff'] === 1 ? 'adm-link-btn--danger' : ''; ?>"
                                            data-confirm="确定要<?php echo (int)$g['con_onoff'] === 1 ? '下架' : '上架'; ?>该商品吗？">
                                        <?php echo (int)$g['con_onoff'] === 1 ? '下架' : '上架'; ?>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </table>
            </div>
            <?php echo adm_pager($page, $pages, $keepQuery); ?>
        <?php endif; ?>
    </div>
</div>

<?php if ($edit): ?>
<script>
/* ---------------------------------------------------------------------------
 * 一级分类 → 二级标签 联动（只在打开「编辑」表单时生效）
 * 数据由 PHP 直接输出成 JSON，切分类时本地重建下拉，不发请求。
 * ------------------------------------------------------------------------- */
(function () {
    var TAG_MAP = <?php echo json_encode($tagMap, JSON_UNESCAPED_UNICODE); ?>;
    var typeSel = document.getElementById('type');
    var tagSel  = document.getElementById('key_biao');
    if (!typeSel || !tagSel) { return; }
    var curTag = <?php echo (int)$edit['key_biao']; ?>;

    typeSel.addEventListener('change', function () {
        var list = TAG_MAP[typeSel.value] || [];
        tagSel.innerHTML = '';
        list.forEach(function (t) {
            var opt = document.createElement('option');
            opt.value = t.id;
            opt.textContent = t.name;
            tagSel.appendChild(opt);
        });
    });

    /* 已保存的标签如果不在当前分类下（历史数据），补一个选项，避免保存时被清空 */
    var exists = Array.prototype.some.call(tagSel.options, function (o) { return Number(o.value) === curTag; });
    if (!exists && curTag > 0) {
        var keep = document.createElement('option');
        keep.value = curTag;
        keep.textContent = '当前标签 #' + curTag;
        keep.selected = true;
        tagSel.appendChild(keep);
    }
})();
</script>
<?php endif; ?>

<?php adm_page_end(); ?>
