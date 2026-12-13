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
 *  about.php —— 关于市集（类似"关于我们"的单页）
 * ----------------------------------------------------------------------------
 *  数据表：new_infor（后台 admin/pages.php 可增删改查）
 *    infor_id      主键
 *    infor_title   标题（左侧树形导航）
 *    infor_content 内容（右侧展示，支持 HTML）
 *    infor_show    1=上架显示
 *    rank          排序（小的在前）
 *  URL：about.php?id=2  不传 id 默认显示第一条
 * ============================================================================
 */
require_once __DIR__ . '/inc/bootstrap.php';
UserRepository::startSession();

/* 读取所有上架条目（左侧导航） */
$pages = array();
$res = mysqli_query($connect,
    "select `infor_id`,`infor_title` from `new_infor`
     where `infor_show`=1 order by `rank` asc, `infor_id` asc");
while ($row = mysqli_fetch_assoc($res)) {
    $pages[] = $row;
}

/* 当前选中的条目 */
$currentId = xm_int($_GET['id'] ?? 0, 0);
$current = null;
if (!empty($pages)) {
    if ($currentId <= 0) {
        $currentId = (int)$pages[0]['infor_id'];
    }
    $stmt = mysqli_prepare($connect,
        "select `infor_id`,`infor_title`,`infor_content`,`ti_me`
         from `new_infor` where `infor_id`=? and `infor_show`=1 limit 1");
    $stmt->bind_param('i', $currentId);
    mysqli_stmt_execute($stmt);
    $res2 = mysqli_stmt_get_result($stmt);
    $current = mysqli_fetch_assoc($res2);
    mysqli_stmt_close($stmt);
}
?>
<link href="css/index.css" rel="stylesheet" type="text/css" />
<link href="css/about.css" rel="stylesheet" type="text/css" />
<!-- 富文本正文样式（与后台编辑器共用，见 css/rich-content.css） -->
<link href="css/rich-content.css" rel="stylesheet" type="text/css" />
<?php
/* 浏览器标题：优先用当前栏目名（后台「基础设置」④ 的首页标题只用于首页） */
if (!empty($current['infor_title'])) {
    $GLOBALS['xm_seo_title'] = $current['infor_title'] . ' - ' . xm_setting('site.site_name', '西美市集');
}
xm_render_header(CategoryRepository::fetchMenuTree());
?>

<div class="about-wrap">
    <div class="about-crumb">
        <a href="index.php">首页</a><span>›</span><em>关于市集</em>
    </div>

    <div class="about-main">
        <!-- ══════════ 左：树形导航 ══════════ -->
        <aside class="about-nav">
            <h3>关于市集</h3>
            <ul>
                <?php foreach ($pages as $p): ?>
                    <li>
                        <a href="about.php?id=<?php echo (int)$p['infor_id']; ?>"
                           class="<?php echo (int)$p['infor_id'] === $currentId ? 'is-active' : ''; ?>">
                            <i>›</i><?php echo xm_text($p['infor_title']); ?>
                        </a>
                    </li>
                <?php endforeach; ?>
                <?php if (empty($pages)): ?>
                    <li><span class="about-nav-empty">暂无内容</span></li>
                <?php endif; ?>
            </ul>
            <div class="about-nav-contact">
                <p class="t">需要帮助？</p>
                <?php
                /* 联系信息全部来自后台「基础设置 → ② 联系方式」，没填的不显示 */
                $aPhone  = trim((string)xm_setting('site.service_phone', ''));
                $aWechat = trim((string)xm_setting('site.service_wechat', ''));
                $aQq     = trim((string)xm_setting('site.service_qq', ''));
                $aEmail  = trim((string)xm_setting('site.service_email', ''));
                $aHours  = trim((string)xm_setting('site.service_hours', ''));
                $aAddr   = trim((string)xm_setting('site.address', ''));
                ?>
                <?php if ($aPhone !== ''): ?><p>电话：<?php echo xm_text($aPhone); ?></p><?php endif; ?>
                <?php if ($aWechat !== ''): ?><p>微信：<?php echo xm_text($aWechat); ?></p><?php endif; ?>
                <?php if ($aQq !== ''): ?><p>QQ：<?php echo xm_text($aQq); ?></p><?php endif; ?>
                <?php if ($aEmail !== ''): ?><p>邮箱：<?php echo xm_text($aEmail); ?></p><?php endif; ?>
                <?php if ($aAddr !== ''): ?><p>地址：<?php echo xm_text($aAddr); ?></p><?php endif; ?>
                <?php if ($aHours !== ''): ?><p><?php echo xm_text($aHours); ?></p><?php endif; ?>
                <?php if ($aPhone === '' && $aWechat === '' && $aQq === '' && $aEmail === '' && $aAddr === '' && $aHours === ''): ?>
                    <p>联系信息待完善</p>
                <?php endif; ?>
            </div>
        </aside>

        <!-- ══════════ 右：内容区 ══════════ -->
        <main class="about-content">
            <?php if ($current): ?>
                <h1><?php echo xm_text($current['infor_title']); ?></h1>
                <p class="about-meta">发布时间：<?php echo xm_text($current['ti_me']); ?></p>
                <div class="about-rich rich-content">
                    <?php echo (string)$current['infor_content']; /* 后台编辑器产出的 HTML，信任来源 */ ?>
                </div>
            <?php else: ?>
                <div class="about-empty">
                    <i>📄</i>
                    <p>内容暂未发布</p>
                </div>
            <?php endif; ?>
        </main>
    </div>
</div>

<?php xm_render_footer(); ?>
<script src="js/index.js"></script>
