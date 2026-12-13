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
 *  admin/goods_add.php —— 新增商品
 * ----------------------------------------------------------------------------
 *  这个页面解决两件事：
 *    1. 后台终于能「从零建一个商品」了（之前只能在采集来的商品上改字段）；
 *    2. 把「商品唯一编码」的规则讲清楚并自动生成，避免手写出错。
 *
 *  ★ 商品的两套 ID（很重要，先看懂再改代码）
 *    · id       数据库自增主键，内部用：订单/收藏/编辑都按它关联，用户看不到。
 *    · new_code 对外识别码，就是详情页地址 goods.php?code=xxxxxxxx 里的那串。
 *               它的作用是「不暴露自增 ID、迁移后外链不断、可人工指定」。
 *
 *    旧后台 guanligupiao/a_d_dgong.php 的做法是：
 *        $new_code = md5($codenumber . $title . $date_date);   // 32 位
 *    思路（双 ID）是对的，但 32 位太长、没查重、改标题会算出同码。
 *    本站保留双 ID 结构，把生成规则换成「8 位随机短码 + 入库查重 + 冲突重试」，
 *    老商品原有的 32 位码不动，详情页继续能访问（向后兼容）。
 *    详见 inc/GoodsRepository.php 的 create() 注释。
 *
 *  ★ 保存成功后跳到「商品管理 → 编辑」，方便立刻补图文详情或预览前台。
 *  ★ 所有写操作：CSRF 校验 + 字段白名单 + 参数绑定 + 操作日志。
 * ============================================================================
 */
require_once __DIR__ . '/inc/init.php';
require_once __DIR__ . '/inc/upload.php';
adm_guard();

/* ---------------------------------------------------------------------------
 * 一、分类数据（一级 xie_type + 二级 pro_tag）
 *    CategoryRepository::fetchMenuTree() 已经帮我们拼好了层级：
 *      array( array('id'=>1,'title'=>'装饰装修','subs'=>array(array('id'=>1,'name'=>'…'), …)), … )
 * ------------------------------------------------------------------------- */
/* ★ 按权限过滤：普通管理员只能给「自己能管的分类」新增商品 */
$catTree = AdminAuth::filterCategoryTree(CategoryRepository::fetchMenuTree());

/* 给前端 JS 用的「一级分类 → 二级标签」映射，用于联动下拉 */
$tagMap = array();
foreach ($catTree as $c) {
    $tagMap[(int)$c['id']] = array();
    foreach ($c['subs'] as $s) {
        $tagMap[(int)$c['id']][] = array('id' => (int)$s['id'], 'name' => $s['name']);
    }
}

/* 默认选中：第一个分类 + 它的第一个标签 */
$defaultType = !empty($catTree) ? (int) $catTree[0]['id'] : 0;
$defaultTag  = ($defaultType && !empty($tagMap[$defaultType])) ? (int) $tagMap[$defaultType][0]['id'] : 0;

/* ---------------------------------------------------------------------------
 * 二、表单默认值
 * ------------------------------------------------------------------------- */
$form = array(
    'title'            => '',
    'type'             => $defaultType,
    'key_biao'         => $defaultTag,
    'keywords'         => '',
    'xie_brief'        => '',
    'content'          => '',
    'xm_price'         => '0.00',
    'xm_stock'         => '-1',
    'xm_pay_type'      => 'cash',
    'xm_goods_type'    => 'physical',
    'xm_download_url'  => '',
    'xm_download_code' => '',
    'star1'            => 5,
    'lists'            => 0,
    'con_onoff'        => 1,
    'new_website'      => '',
    'addresss'         => '',
    'new_showpic'      => '',
    'xm_images'        => '',
    'new_code'         => '',    // 下面生成
    /* 销售与二维码（2026-11-02）：作者名 + 是否单独开售 */
    'xm_author'        => '',
    'xm_sales_on'      => 0,
);
$err = '';
$newId = 0;

/* ---------------------------------------------------------------------------
 * 三、提交处理
 * ------------------------------------------------------------------------- */
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    AdminAuth::csrfVerify();

    /* 3.1 收集（保持用户填过的内容，校验失败时回填） */
    foreach ($form as $k => $v) {
        if ($k === 'type' || $k === 'key_biao' || $k === 'star1' || $k === 'lists'
            || $k === 'con_onoff' || $k === 'xm_sales_on') {
            $form[$k] = adm_int($k, (int)$v);
        } else {
            $form[$k] = adm_input($k, (string)$v);
        }
    }

    /* 3.2 校验 */
    $form['title'] = trim($form['title']);
    if ($form['title'] === '') {
        $err = '商品标题不能为空。';
    } elseif (strlen($form['title']) > 200) {
        $err = '商品标题太长（最多 200 个字节，约 66 个汉字）。';
    } elseif (strlen($form['keywords']) > 480) {
        $err = '关键词字段太长（最多 480 字节，约 160 个汉字）。';
    } elseif (strlen($form['xie_brief']) > 990) {
        $err = '卖点简介太长（最多 990 字节，约 330 个汉字）。';
    } elseif (!isset($tagMap[$form['type']]) || empty($tagMap[$form['type']])) {
        $err = '请选择有效的一级分类（该分类下需要有二级标签）。';
    } elseif ($form['key_biao'] <= 0) {
        $err = '请选择二级标签（它决定商品出现在哪个分类页面）。';
    } elseif (!AdminAuth::canManageCategory($form['type'], $form['key_biao'])) {
        $err = '你没有所选分类的管理权限，请换一个分类。';
    } elseif ($form['xm_price'] < 0 || $form['xm_price'] > 99999999) {
        $err = '售价不合法（0 ~ 99999999）。';
    }

    /* 3.3 识别码校验：格式 + 唯一性（★ 这是新增商品最容易踩的坑） */
    $form['new_code'] = strtolower(trim($form['new_code']));
    if ($err === '') {
        if ($form['new_code'] === '') {
            $form['new_code'] = GoodsRepository::generateCode(8);
        } elseif (!preg_match('/^[a-z0-9][a-z0-9\-]{3,39}$/', $form['new_code'])) {
            $err = '识别码只能用小写字母 a-z、数字 0-9 和短横线 -，长度 4~40，且不能以短横线开头。';
        } elseif (GoodsRepository::codeExists($form['new_code'])) {
            $err = '识别码「' . $form['new_code'] . '」已经被其它商品占用了，请换一个或点「重新生成」。';
        }
    }

    /* 3.4 虚拟商品必须能交付：填下载地址 */
    if ($err === '' && $form['xm_goods_type'] === 'virtual' && $form['xm_download_url'] === '') {
        $err = '虚拟商品必须填写下载地址，否则用户付款后拿不到东西。';
    }

    /* 3.5 轮播图上传（校验通过后才落盘，避免产生无用文件；最多 10 张） */
    if ($err === '') {
        list($imgNames, $upErr) = adm_upload_images('images', 10);
        if ($upErr !== '') {
            $err = $upErr;
        } elseif (!empty($imgNames)) {
            $form['new_showpic'] = $imgNames[0];
        } else {
            /* 没上传就用手填的文件名（只保留文件名，防路径穿越） */
            if ($form['new_showpic'] !== '') {
                $form['new_showpic'] = basename($form['new_showpic']);
            }
        }
        $form['xm_images'] = json_encode($imgNames, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /* 3.6 入库 */
    if ($err === '') {
        $data = array(
            /* 分类归属 */
            'type'            => $form['type'],
            'key_biao'        => (string)$form['key_biao'],
            'followid'        => 0,
            'fid'             => 0,
            /* 基础信息 */
            'title'           => $form['title'],
            'keywords'        => $form['keywords'],
            'xie_brief'       => $form['xie_brief'],
            'content'         => adm_editor_normalize(adm_clean_html($form['content'])),   // 富文本：先是本站地址转相对，再过滤脚本
            'star1'           => max(1, min(5, (int)$form['star1'])),
            'lists'           => (int)$form['lists'],
            'con_onoff'       => $form['con_onoff'] === 2 ? 2 : 1,
            /* 门店信息 */
            'new_website'     => $form['new_website'],
            'addresss'        => $form['addresss'],
            'new_showpic'     => $form['new_showpic'],
            'xm_images'       => isset($form['xm_images']) ? $form['xm_images'] : '',
            'new_code'        => $form['new_code'],
            /* 价格与支付 */
            'xm_price'        => round((float)$form['xm_price'], 2),
            'xm_stock'        => max(-1, (int)$form['xm_stock']),
            /* 前台卡片的「价格」显示的是老的整数价格字段 xie_numbers，
               这里跟着售价取整同步，避免详情页 9.90、卡片却显示"面议" */
            'xie_numbers'     => (int)round((float)$form['xm_price']),
            'xm_pay_type'     => in_array($form['xm_pay_type'], array('coin', 'cash', 'reward'), true) ? $form['xm_pay_type'] : 'cash',
            'xm_goods_type'   => in_array($form['xm_goods_type'], array('physical', 'virtual', 'article'), true) ? $form['xm_goods_type'] : 'physical',
            'xm_download_url' => $form['xm_download_url'],
            'xm_download_code' => $form['xm_download_code'],
            /* 详情页模块开关：新增商品默认全开 */
            'xm_t_service'    => 1,
            'xm_t_enter'      => 1,
            'xm_t_fav'        => 1,
            'xm_t_gallery'    => 1,
            'xm_t_params'     => 1,
            /* 作者名 + 单独开售（全站停售时，只有开了这个的商品能卖） */
            'xm_author'       => trim((string)$form['xm_author']),
            'xm_sales_on'     => (int)$form['xm_sales_on'] === 1 ? 1 : 0,
        );

        list($ok, $id, $why) = GoodsRepository::create($data);
        if ($ok) {
            /* 新增商品自动生成二维码（内容 = 该商品详情页完整 URL，存 Qcode/识别码.png） */
            $fresh = GoodsRepository::fetchById($id);
            if ($fresh) {
                $qrFile = GoodsQr::ensure($fresh['new_code'], GoodsQr::detailUrl($fresh), false);
                if ($qrFile !== '') {
                    GoodsRepository::adminUpdate($id, array('xm_qr' => $qrFile));
                }
            }
            AdminAuth::log('goods', 'create',
                '新增商品 #' . $id . '《' . xm_cut($form['title'], 20) . '》 识别码 ' . $form['new_code']
                . ' 售价 ' . $form['xm_price'] . ($form['xm_pay_type'] === 'coin' ? ' 金币' : ' 元')
                . ($form['xm_goods_type'] === 'virtual' ? '｜虚拟' : '｜实物'));
            adm_redirect('goods.php?edit=' . $id, '商品已创建（#' . $id . '），可以继续补充图文详情或直接预览前台。');
        }
        $err = $why;
    }
}

/* 进入页面时先生成一个建议识别码（用户可改） */
if ($form['new_code'] === '') {
    $form['new_code'] = GoodsRepository::generateCode(8);
}

/* 主图预览路径（数据库只存文件名） */
$previewImg = $form['new_showpic'] !== '' ? '../img/' . rawurlencode(basename($form['new_showpic'])) : '';

adm_page_start(
    '新增商品',
    'goods_add.php',
    '填好标题、分类、价格就能发布。识别码（new_code）会自动生成，是商品详情页地址里的那串，不用手写。',
    '<a class="adm-btn adm-btn--ghost" href="goods.php">← 返回商品列表</a>'
);

adm_note('
    <strong>关于「商品唯一编码」：</strong>商品有两套编号，互不冲突 ——<br>
    ① <code>id</code>：数据库自增主键，只在本站内部用（订单、收藏、编辑都靠它），前台看不到；<br>
    ② <code>new_code</code>：对外识别码，详情页地址 <code>goods.php?code=<u>这里的短码</u></code> 就是它。<br>
    用短码而不是自增 ID，是为了不让别人用 id=1,2,3 遍历商品、也算不出你有多少货；
    以后换服务器/换数据库，已发出去的商品链接也不会失效。<br>
    <strong>什么时候需要手改：</strong>想印在名片/二维码上、或从旧站搬迁需要保持老链接时，
    可以手动填（4~40 位小写字母/数字/短横线），系统会自动查重。
');

if ($err !== ''):
?>
<div class="adm-flash adm-flash--err">⚠️ <?php echo adm_h($err); ?></div>
<?php endif; ?>

<div class="adm-card">
    <div class="adm-card-head">
        <h2>商品信息</h2>
        <span class="adm-tip">带 * 的是必填项</span>
    </div>
    <div class="adm-card-body">
        <form method="post" action="goods_add.php" enctype="multipart/form-data">
            <?php echo AdminAuth::csrfField(); ?>

            <div class="adm-grid adm-grid--2">
                <!-- 左列：文案 -->
                <div>
                    <div class="adm-field">
                        <label for="title">商品标题 *</label>
                        <input class="adm-input" id="title" type="text" name="title" required maxlength="66"
                               value="<?php echo adm_h($form['title']); ?>"
                               placeholder="如：静音不锈钢合页 4 寸（2 片装）">
                    </div>

                    <div class="adm-grid adm-grid--2">
                        <div class="adm-field">
                            <label for="type">一级分类 *</label>
                            <select class="adm-select" id="type" name="type">
                                <?php foreach ($catTree as $c): ?>
                                    <option value="<?php echo (int)$c['id']; ?>"
                                        <?php echo (int)$c['id'] === (int)$form['type'] ? 'selected' : ''; ?>>
                                        <?php echo adm_h($c['title']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="adm-field">
                            <label for="key_biao">二级标签 * <small>（决定出现在哪个分类页）</small></label>
                            <select class="adm-select" id="key_biao" name="key_biao">
                                <?php
                                $curTags = isset($tagMap[(int)$form['type']]) ? $tagMap[(int)$form['type']] : array();
                                foreach ($curTags as $t): ?>
                                    <option value="<?php echo (int)$t['id']; ?>"
                                        <?php echo (int)$t['id'] === (int)$form['key_biao'] ? 'selected' : ''; ?>>
                                        <?php echo adm_h($t['name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="adm-field">
                        <label for="keywords">关键词 / 标签 <small>（英文逗号分隔，前台卡片显示前 3 个）</small></label>
                        <input class="adm-input" id="keywords" type="text" name="keywords"
                               value="<?php echo adm_h($form['keywords']); ?>"
                               placeholder="如：五金,合页,静音,不锈钢">
                    </div>

                    <div class="adm-field">
                        <label for="xie_brief">卖点简介 <small>（详情页标题下方一句话）</small></label>
                        <textarea class="adm-textarea" id="xie_brief" name="xie_brief" rows="3"
                                  placeholder="如：304 不锈钢，10 万次开合测试，静音不响"><?php echo adm_h($form['xie_brief']); ?></textarea>
                    </div>

                    <div class="adm-field">
                        <label for="xm_author">作者 / 商户名 <small>（关闭销售后详情页显示）</small></label>
                        <input class="adm-input" id="xm_author" type="text" name="xm_author" maxlength="100"
                               value="<?php echo adm_h($form['xm_author']); ?>" placeholder="如：张师傅 / 西安××建材">
                    </div>

                    <div class="adm-field">
                        <label for="xm_sales_on">单独开售 <small>（全站停售时仍可卖）</small></label>
                        <select class="adm-select" id="xm_sales_on" name="xm_sales_on">
                            <option value="0" <?php echo (int)$form['xm_sales_on'] === 0 ? 'selected' : ''; ?>>跟随全站开关</option>
                            <option value="1" <?php echo (int)$form['xm_sales_on'] === 1 ? 'selected' : ''; ?>>✅ 强制开售</option>
                        </select>
                    </div>

                    <div class="adm-field">
                        <label for="new_website">联系电话 <small>（可选，内部记录）</small></label>
                        <input class="adm-input" id="new_website" type="text" name="new_website"
                               value="<?php echo adm_h($form['new_website']); ?>" placeholder="如：029-86180816">
                    </div>

                    <div class="adm-field">
                        <label for="addresss">门店地址 <small>（可选，详情页「参数信息」显示）</small></label>
                        <input class="adm-input" id="addresss" type="text" name="addresss"
                               value="<?php echo adm_h($form['addresss']); ?>" placeholder="如：西安大明宫建材市场板材区B区9排">
                    </div>
                </div>

                <!-- 右列：图片 + 编码 -->
                <div>
                    <div class="adm-field">
                        <label>商品轮播图 <small>（最多 10 张，第一张为主图；前台可点击/轮播/放大）</small></label>
                        <?php
                        /* 校验失败回填时，已选的新图无法还原到浏览器（安全限制），
                           但手填的文件名还能保留，做个提示即可 */
                        ?>
                        <div id="galleryEditor" class="xm-gallery-editor">
                            <?php if ($previewImg !== ''): ?>
                                <div class="xm-gallery-item" data-file="<?php echo adm_h(basename($form['new_showpic'])); ?>">
                                    <img src="<?php echo adm_h($previewImg); ?>" alt="商品图">
                                    <button type="button" class="xm-gallery-del" title="删除这张">×</button>
                                    <input type="hidden" name="keep_images[]" value="<?php echo adm_h(basename($form['new_showpic'])); ?>">
                                </div>
                            <?php endif; ?>
                            <label class="xm-gallery-add" id="galleryAdd" title="点击上传新图">
                                <span>＋</span>
                                <input type="file" name="images[]" id="galleryInput" accept="image/*" multiple hidden>
                            </label>
                        </div>
                        <span class="adm-hint" style="display:block;margin-top:6px">
                            已选 <b id="galleryCount"><?php echo ($previewImg !== '') ? 1 : 0; ?></b>/10 张。点「＋」可一次选多张；点 × 删除。
                        </span>
                    </div>

                    <div class="adm-field">
                        <label for="new_code">对外识别码 <small>（详情页地址里的那串，自动生成）</small></label>
                        <div class="adm-inline" style="gap:8px">
                            <input class="adm-input" id="new_code" type="text" name="new_code"
                                   value="<?php echo adm_h($form['new_code']); ?>"
                                   pattern="[a-z0-9][a-z0-9\-]{3,39}" maxlength="40">
                            <button type="button" class="adm-btn adm-btn--ghost adm-btn--sm" id="regenCode">重新生成</button>
                        </div>
                        <span class="adm-hint">
                            只用小写字母/数字/短横线。保存后详情页地址为
                            <code>goods.php?code=<span id="codePreview"><?php echo adm_h($form['new_code']); ?></span></code>
                        </span>
                    </div>
                </div>
            </div>

            <hr style="border:none;border-top:1px solid #E4EAF0;margin:6px 0 18px">

            <!-- 价格与交付方式 -->
            <div class="adm-grid adm-grid--3">
                <div class="adm-field">
                    <label for="xm_price">售价 * <small>（金币数或元）</small></label>
                    <input class="adm-input" id="xm_price" type="number" step="0.01" min="0" name="xm_price"
                           value="<?php echo adm_h($form['xm_price']); ?>">
                </div>
                <div class="adm-field">
                    <label for="xm_stock">库存数量 <small>（-1 = 不限库存）</small></label>
                    <input class="adm-input" id="xm_stock" type="number" min="-1" name="xm_stock"
                           value="<?php echo adm_h($form['xm_stock']); ?>">
                    <span class="adm-hint">支付成功自动减 1；减到 0 前台显示「已售罄」并停止购买。</span>
                </div>
                <div class="adm-field">
                    <label>支付方式</label>
                    <div class="adm-radios">
                        <label><input type="radio" name="xm_pay_type" value="coin"
                            <?php echo $form['xm_pay_type'] === 'coin' ? 'checked' : ''; ?>>金币支付</label>
                        <label><input type="radio" name="xm_pay_type" value="cash"
                            <?php echo $form['xm_pay_type'] === 'cash' ? 'checked' : ''; ?>>现金支付</label>
                        <label><input type="radio" name="xm_pay_type" value="reward"
                            <?php echo $form['xm_pay_type'] === 'reward' ? 'checked' : ''; ?>>打赏</label>
                    </div>
                    <span class="adm-hint" style="display:block">打赏按现金通道收款，金额用售价（前台显示「打赏」按钮）。</span>
                </div>
                <div class="adm-field">
                    <label>商品类型</label>
                    <div class="adm-radios">
                        <label><input type="radio" name="xm_goods_type" value="physical"
                            <?php echo $form['xm_goods_type'] === 'physical' ? 'checked' : ''; ?>>实物商品</label>
                        <label><input type="radio" name="xm_goods_type" value="virtual"
                            <?php echo $form['xm_goods_type'] === 'virtual' ? 'checked' : ''; ?>>虚拟商品</label>
                        <label><input type="radio" name="xm_goods_type" value="article"
                            <?php echo $form['xm_goods_type'] === 'article' ? 'checked' : ''; ?>>信息文章</label>
                    </div>
                    <span class="adm-hint" style="display:block">信息文章适合科普/博客，无需下载地址；售价默认 1.00 元，可改成打赏。</span>
                </div>
            </div>

            <div class="adm-grid adm-grid--2">
                <div class="adm-field">
                    <label for="xm_download_url">下载地址 <small>（虚拟商品必填）</small></label>
                    <input class="adm-input" id="xm_download_url" type="text" name="xm_download_url"
                           value="<?php echo adm_h($form['xm_download_url']); ?>"
                           placeholder="如：https://pan.xxx.com/s/abcd">
                </div>
                <div class="adm-field">
                    <label for="xm_download_code">提取码 <small>（可选）</small></label>
                    <input class="adm-input" id="xm_download_code" type="text" name="xm_download_code"
                           value="<?php echo adm_h($form['xm_download_code']); ?>" placeholder="如：x7k2">
                </div>
            </div>

            <!-- 展示与排序 -->
            <div class="adm-grid adm-grid--3">
                <div class="adm-field">
                    <label for="star1">星级 <small>（1~5，前台显示 ★）</small></label>
                    <select class="adm-select" id="star1" name="star1">
                        <?php for ($i = 5; $i >= 1; $i--): ?>
                            <option value="<?php echo $i; ?>" <?php echo (int)$form['star1'] === $i ? 'selected' : ''; ?>>
                                <?php echo str_repeat('★', $i) . '（' . $i . ' 星）'; ?>
                            </option>
                        <?php endfor; ?>
                    </select>
                </div>
                <div class="adm-field">
                    <label for="lists">排序权重 <small>（数字越大越靠前）</small></label>
                    <input class="adm-input" id="lists" type="number" name="lists"
                           value="<?php echo (int)$form['lists']; ?>">
                    <span class="adm-hint">前台按「权重从大到小」排；填 0 会排在老商品前面。</span>
                </div>
                <div class="adm-field">
                    <label for="con_onoff">上架状态</label>
                    <select class="adm-select" id="con_onoff" name="con_onoff">
                        <option value="1" style="color:#0a8f3c;font-weight:700;background:#eafaf0" <?php echo (int)$form['con_onoff'] === 1 ? 'selected' : ''; ?>>● 上架（前台可见）</option>
                        <option value="2" style="color:#d64541;font-weight:700;background:#fdeeee" <?php echo (int)$form['con_onoff'] === 2 ? 'selected' : ''; ?>>● 下架（先存草稿）</option>
                    </select>
                </div>
            </div>

            <!-- 图文详情（TinyMCE 富文本，封装见 admin/inc/editor.php） -->
            <div class="adm-field">
                <label for="content">图文详情 <small>（可加粗、插图、插表格；图片直接拖进编辑区就会自动上传）</small></label>
                <?php adm_editor('content', $form['content'], array(
                    'height'      => 480,
                    'placeholder' => '在这里写商品详情：材质、规格、适用场景……可直接从 Word 粘贴，或把图片拖进来',
                )); ?>
                <span class="adm-hint">
                    保存时会自动过滤 &lt;script&gt; 等危险代码；上传的图片统一放进站点 img/ 目录，
                    详情页会自动适应屏幕宽度。
                </span>
            </div>

            <div style="display:flex;gap:12px;margin-top:20px">
                <button type="submit" class="adm-btn">✅ 创建商品</button>
                <a class="adm-btn adm-btn--ghost" href="goods.php">取消</a>
            </div>
        </form>
    </div>
</div>

<script>
/* ---------------------------------------------------------------------------
 * 一级分类 → 二级标签 联动
 * 数据由 PHP 直接输出成 JSON（$tagMap），不额外发请求，切分类立刻刷新标签。
 * ------------------------------------------------------------------------- */
(function () {
    var TAG_MAP = <?php echo json_encode($tagMap, JSON_UNESCAPED_UNICODE); ?>;
    var typeSel = document.getElementById('type');
    var tagSel  = document.getElementById('key_biao');
    var curTag  = <?php echo (int)$form['key_biao']; ?>;

    function fillTags(keepCurrent) {
        var list = TAG_MAP[typeSel.value] || [];
        tagSel.innerHTML = '';
        list.forEach(function (t) {
            var opt = document.createElement('option');
            opt.value = t.id;
            opt.textContent = t.name;
            if (keepCurrent && Number(t.id) === curTag) { opt.selected = true; }
            tagSel.appendChild(opt);
        });
    }
    typeSel.addEventListener('change', function () { curTag = 0; fillTags(false); });

    /* 识别码：本地随机生成一个（服务端保存时仍会查重，重复会自动报错提示） */
    var CODE_CHARS = 'abcdefghjkmnpqrstuvwxyz23456789';
    document.getElementById('regenCode').addEventListener('click', function () {
        var out = '';
        for (var i = 0; i < 8; i++) {
            out += CODE_CHARS.charAt(Math.floor(Math.random() * CODE_CHARS.length));
        }
        var input = document.getElementById('new_code');
        input.value = out;
        document.getElementById('codePreview').textContent = out;
    });

    /* 识别码输入时同步地址预览（小写化，保持和后台一致） */
    var codeInput = document.getElementById('new_code');
    codeInput.addEventListener('input', function () {
        this.value = this.value.toLowerCase().replace(/[^a-z0-9\-]/g, '');
        document.getElementById('codePreview').textContent = this.value;
    });
})();
</script>

<?php adm_page_end(); ?>
