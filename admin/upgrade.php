<?php

/**
 * ============================================================================
 *  版权所有 (c) amulet365
 *  联系邮箱：706306221@qq.com
 *  未经授权，不得复制、传播或用于商业用途。
 * ============================================================================
 *  admin/upgrade.php —— 皮肤 / 升级包上传更新（增值功能，需开通码）
 * ----------------------------------------------------------------------------
 *  ★ 未开通 skin_upload 时只读引导去开通码页。
 *  ★ 已开通时支持：
 *      1. 上传皮肤 CSS → css/banner/skin-xxx.css（文件名白名单校验）
 *      2. 上传升级包 ZIP → 解压前逐项校验扩展名，禁止 php/可执行/隐藏文件，
 *         只允许 css/js/html/txt/md/png/jpg/jpeg/gif/svg/webp/ico，且解压后
 *         不能跳出目标目录（防目录穿越）。
 *
 *  官方平台 http://www.ximeishiji.com/ 发布皮肤/升级包后，用户下载到这里上传即可。
 * ============================================================================
 */
require_once __DIR__ . '/inc/init.php';
adm_guard();

$unlocked = License::has('skin_upload');
$msg = ''; $ok = false;

/* 允许上传的文件扩展名（升级包内文件同样受限） */
$ALLOW = array('css', 'js', 'html', 'htm', 'txt', 'md', 'png', 'jpg', 'jpeg', 'gif', 'svg', 'webp', 'ico', 'json');

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    AdminAuth::csrfVerify();
    if (!$unlocked) {
        adm_redirect('upgrade.php', '皮肤/升级包上传是增值功能，请先激活开通码。', 'err');
    }
    $action = adm_input('action');

    /* ---- 1) 上传皮肤 CSS ---- */
    if ($action === 'skin') {
        if (!isset($_FILES['skin_file']) || $_FILES['skin_file']['error'] !== UPLOAD_ERR_OK) {
            adm_redirect('upgrade.php', '请选择要上传的皮肤文件。', 'err');
        }
        $orig = basename($_FILES['skin_file']['name']);
        /* 文件名必须是 skin-合法名.css */
        if (!preg_match('/^skin-[a-zA-Z0-9_-]+\.css$/', $orig)) {
            adm_redirect('upgrade.php', '皮肤文件名格式应为 skin-名称.css（仅字母/数字/下划线/横线）。', 'err');
        }
        $dest = XM_ROOT . '/css/banner/' . $orig;
        if (!@move_uploaded_file($_FILES['skin_file']['tmp_name'], $dest)) {
            adm_redirect('upgrade.php', '皮肤上传失败，请检查 css/banner/ 目录权限。', 'err');
        }
        AdminAuth::log('upgrade', 'skin_upload', '上传皮肤：' . $orig);
        adm_redirect('upgrade.php', '皮肤「' . $orig . '」已上传，可在「首屏 Banner」页选择该皮肤。');
    }

    /* ---- 2) 上传升级包 ZIP ---- */
    if ($action === 'zip') {
        if (!isset($_FILES['zip_file']) || $_FILES['zip_file']['error'] !== UPLOAD_ERR_OK) {
            adm_redirect('upgrade.php', '请选择要上传的升级包。', 'err');
        }
        if (strtolower(pathinfo($_FILES['zip_file']['name'], PATHINFO_EXTENSION)) !== 'zip') {
            adm_redirect('upgrade.php', '升级包必须是 .zip 格式。', 'err');
        }
        $zip = new ZipArchive();
        if ($zip->open($_FILES['zip_file']['tmp_name']) !== true) {
            adm_redirect('upgrade.php', '升级包无法打开，可能已损坏。', 'err');
        }

        /* 先整体校验：禁止危险扩展名、目录穿越、隐藏文件、超大类文件 */
        $bad = array();
        $entries = array();
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            $entries[] = $name;
            if ($name === false) { $bad[] = '无法读取的条目'; continue; }
            $norm = str_replace('\\', '/', $name);
            if (substr($norm, 0, 1) === '/' || preg_match('#\.\.#', $norm) || preg_match('#(^|/)\.#', $norm)) {
                $bad[] = $name . '（路径非法）';
                continue;
            }
            $ext = strtolower(pathinfo($norm, PATHINFO_EXTENSION));
            if ($ext === '' || !in_array($ext, $ALLOW, true)) {
                $bad[] = $name . '（扩展名 .' . $ext . ' 不允许）';
            }
        }
        if (!empty($bad)) {
            $zip->close();
            adm_redirect('upgrade.php', '升级包含禁止的文件，已拒绝：' . implode('；', array_slice($bad, 0, 5)), 'err');
        }

        /* 校验通过，解压覆盖到站点根目录 */
        $done = 0;
        foreach ($entries as $name) {
            $norm = str_replace('\\', '/', $name);
            if (substr($norm, -1) === '/') continue; // 目录条目
            $target = XM_ROOT . '/' . $norm;
            $parent = dirname($target);
            if (!is_dir($parent)) @mkdir($parent, 0755, true);
            $data = $zip->getFromName($name);
            if ($data !== false && @file_put_contents($target, $data) !== false) {
                $done++;
            }
        }
        $zip->close();
        AdminAuth::log('upgrade', 'zip_apply', '应用升级包：写入 ' . $done . ' 个文件');
        adm_redirect('upgrade.php', '升级包已应用：成功写入 ' . $done . ' 个文件，请刷新前台查看效果。');
    }
}

/* 已安装皮肤列表 */
$skins = array();
foreach (glob(XM_ROOT . '/css/banner/skin-*.css') ?: array() as $f) {
    $skins[] = preg_replace('/^skin-|\.css$/', '', basename($f));
}
sort($skins);

adm_page_start(
    '皮肤与升级包',
    'upgrade.php',
    '上传官方发布的皮肤 CSS 或升级包 ZIP，自助更新网站外观与功能（需开通码）。',
    '<a class="adm-btn adm-btn--ghost" href="' . xm_text(XM_OFFICIAL_URL) . '" target="_blank" rel="noopener">🌐 前往官方平台下载</a>'
);

if (!$unlocked):
    adm_note('<strong>🔒 增值功能未开通</strong><br>皮肤/升级包上传需要开通「皮肤/升级包上传」功能。<br>'
        . '<a href="license.php" class="adm-btn adm-btn--sm">前往开通码页 →</a>');
endif;
?>

<div class="adm-grid adm-grid--2">
    <div class="adm-card">
        <div class="adm-card-head"><h2>当前已安装皮肤</h2><span class="adm-tip">共 <?php echo count($skins); ?> 款</span></div>
        <div class="adm-card-body">
            <p style="margin:0;font-size:14px;line-height:2">
                <?php if (empty($skins)): ?>
                    <span class="adm-hint">暂无皮肤</span>
                <?php else: foreach ($skins as $s): ?>
                    <code style="margin-right:10px"><?php echo adm_h($s); ?></code>
                <?php endforeach; endif; ?>
            </p>
            <span class="adm-hint">在「首屏 Banner → 风格皮肤」里切换。</span>
        </div>
    </div>
    <div class="adm-card">
        <div class="adm-card-head"><h2>安全说明</h2></div>
        <div class="adm-card-body">
            <p class="adm-hint" style="margin:0">
                升级包内只允许 css/js/html/图片等前端文件；<b>禁止 PHP、可执行文件和目录穿越</b>。
                <code>pay/keys/</code> 等密钥目录请仍用 FTP 单独上传。<br>
                建议升级前先在「数据备份」页备份站点文件。
            </p>
        </div>
    </div>
</div>

<?php if ($unlocked): ?>
<div class="adm-card">
    <div class="adm-card-head"><h2>① 上传皮肤 CSS</h2><span class="adm-tip">文件名需为 skin-名称.css</span></div>
    <div class="adm-card-body">
        <form method="post" enctype="multipart/form-data">
            <?php echo AdminAuth::csrfField(); ?>
            <input type="hidden" name="action" value="skin">
            <div class="adm-field">
                <input class="adm-input" type="file" name="skin_file" accept=".css" required>
                <span class="adm-hint">从官方平台下载的皮肤 CSS，上传后自动出现在 Banner 皮肤选项中。</span>
            </div>
            <button type="submit" class="adm-btn">📤 上传皮肤</button>
        </form>
    </div>
</div>

<div class="adm-card">
    <div class="adm-card-head"><h2>② 上传升级包 ZIP</h2><span class="adm-tip">解压覆盖，自动安全校验</span></div>
    <div class="adm-card-body">
        <form method="post" enctype="multipart/form-data">
            <?php echo AdminAuth::csrfField(); ?>
            <input type="hidden" name="action" value="zip">
            <div class="adm-field">
                <input class="adm-input" type="file" name="zip_file" accept=".zip" required>
                <span class="adm-hint">升级包为 ZIP，内含相对路径的前端文件；校验通过后解压覆盖到站点根目录。</span>
            </div>
            <button type="submit" class="adm-btn" data-confirm="确定应用此升级包？将覆盖站点内同名文件，建议先备份。">📦 应用升级包</button>
        </form>
    </div>
</div>
<?php endif; ?>

<?php adm_page_end(); ?>
