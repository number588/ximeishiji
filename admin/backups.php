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
 *  admin/backups.php —— 数据库备份管理
 * ----------------------------------------------------------------------------
 *  能做的事：
 *    · 立即备份：一键导出全库为 .sql（纯 PHP 导出，不依赖 mysqldump）
 *    · 备份列表：文件名 / 大小 / 时间，自动轮转只保留最近 30 份
 *    · 下载：走 PHP 鉴权输出（storage/ 目录本身禁止浏览器直连）
 *    · 删除：误建的备份可手动清理
 *  每日自动备份：两种方式任选（可并用，同一天最多各一次）——
 *    ① 本页「每日自动备份」卡片：后台设时间，靠网站访问触发；
 *    ② 系统计划任务跑 tools/backup.php：无人访问也准点执行。
 * ============================================================================
 */
require_once __DIR__ . '/inc/init.php';
adm_guard();

/* ---------------------------------------------------------------------------
 * 一、写操作：备份 / 下载 / 删除
 * ------------------------------------------------------------------------- */
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    AdminAuth::csrfVerify();

    $action = adm_input('action', '');

    if ($action === 'create') {
        list($ok, $file, $size) = BackupRepository::dump();
        if ($ok) {
            AdminAuth::log('backups', 'create', '手动备份数据库 ' . $file . '（' . BackupRepository::formatSize($size) . '）');
            adm_redirect('backups.php', '备份完成：' . $file . '（' . BackupRepository::formatSize($size) . '）');
        }
        adm_redirect('backups.php', '备份失败：' . $file, 'err');
    }

    if ($action === 'delete') {
        $file = adm_input('file');
        if (BackupRepository::delete($file)) {
            AdminAuth::log('backups', 'delete', '删除备份 ' . $file);
            adm_redirect('backups.php', '备份已删除。');
        }
        adm_redirect('backups.php', '删除失败（文件名不合法或文件不存在）。', 'err');
    }

    /* 每日自动备份：开关 + 时间 + 保留份数 */
    if ($action === 'auto_save') {
        $on   = adm_input('auto_on', '') === '1' ? 1 : 0;
        $time = BackupRepository::safeTime(adm_input('auto_time', '03:30'));
        $keep = (int)adm_input('auto_keep', (string)BackupRepository::KEEP);
        BackupRepository::saveAutoCfg($on, $time, $keep);
        AdminAuth::log('backups', 'auto_save', $on
            ? "开启每日自动备份（每天 {$time}，保留 {$keep} 份）"
            : '关闭每日自动备份');
        adm_redirect('backups.php', $on
            ? "已开启：每天 {$time} 自动备份（当天到点后的第一次访问触发）。"
            : '已关闭每日自动备份。');
    }

    adm_redirect('backups.php', '未知操作。', 'err');
}

/* 下载走 GET（浏览器另存为），同样鉴权 + 防穿越 */
if (adm_input('action', '', 'get') === 'download') {
    $path = BackupRepository::path(adm_input('file', '', 'get'));
    if ($path === '' || !is_file($path)) {
        adm_redirect('backups.php', '备份文件不存在。', 'err');
    }
    AdminAuth::log('backups', 'download', '下载备份 ' . basename($path));
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . basename($path) . '"');
    header('Content-Length: ' . filesize($path));
    readfile($path);
    exit;
}

$list = BackupRepository::listBackups();
$totalSize = 0;
foreach ($list as $b) { $totalSize += $b['size']; }

$autoCfg   = BackupRepository::autoCfg();
$autoState = BackupRepository::autoState();

adm_page_start(
    '数据库备份',
    'backups.php',
    '共 ' . count($list) . ' 份备份，合计 ' . BackupRepository::formatSize($totalSize) . '。自动保留最近 ' . BackupRepository::KEEP . ' 份。',
    '<a class="adm-btn adm-btn--ghost" href="settings.php">🛠️ 去站点设置</a>'
);

adm_note('
    <strong>还原：</strong>用 phpMyAdmin 导入 .sql，或命令行
    <code>mysql -u用户 -p 数据库名 &lt; backup-xxx.sql</code>。重要：还原会覆盖现有数据，请先再备份一次。
');
?>

<div class="adm-card">
    <div class="adm-card-head">
        <h2>每日自动备份</h2>
        <span class="adm-tip">
            到点后的第一次页面访问自动执行；当天没人访问会顺延到下次访问时补跑。
            需要严格准点可用系统计划任务跑 <code>tools/backup.php</code>（两者兼容，同一天最多各跑一次）。
        </span>
    </div>
    <div class="adm-card-body">
        <form method="post" action="backups.php">
            <?php echo AdminAuth::csrfField(); ?>
            <input type="hidden" name="action" value="auto_save">
            <div style="display:flex;flex-wrap:wrap;gap:24px;align-items:flex-end">
                <label style="display:flex;align-items:center;gap:8px;font-size:14px">
                    <input type="checkbox" name="auto_on" value="1" <?php echo $autoCfg['on'] ? 'checked' : ''; ?> style="width:auto">
                    开启每日自动备份
                </label>
                <label style="font-size:14px">
                    每天备份时间
                    <input type="time" name="auto_time" value="<?php echo adm_h($autoCfg['time']); ?>"
                           style="margin-left:8px;border:1.5px solid #DDE5EC;border-radius:8px;padding:6px 10px;font-size:14px">
                </label>
                <label style="font-size:14px">
                    保留份数
                    <input type="number" name="auto_keep" min="1" max="365" value="<?php echo (int)$autoCfg['keep']; ?>"
                           style="margin-left:8px;width:80px;border:1.5px solid #DDE5EC;border-radius:8px;padding:6px 10px;font-size:14px">
                </label>
                <button type="submit" class="adm-btn">💾 保存设置</button>
            </div>
        </form>
        <div style="margin-top:14px;font-size:13px;color:#8A99A8">
            <?php if (empty($autoState)): ?>
                状态：尚未执行过自动备份。
            <?php elseif ($autoState['status'] === 'ok'): ?>
                状态：<span style="color:#14804F;font-weight:700">正常</span> ——
                上次自动备份 <?php echo adm_h($autoState['at']); ?>，
                文件 <code><?php echo adm_h($autoState['file']); ?></code>
                （<?php echo BackupRepository::formatSize((int)$autoState['size']); ?>）
            <?php elseif ($autoState['status'] === 'fail'): ?>
                状态：<span style="color:#C0392B;font-weight:700">失败</span> ——
                <?php echo adm_h($autoState['at']); ?>：<?php echo adm_h($autoState['error']); ?>（下次访问会自动重试）
            <?php else: ?>
                状态：正在执行备份……
            <?php endif; ?>
            ｜执行日志：<code>storage/backup.log</code>
        </div>
    </div>
</div>

<div class="adm-card">
    <div class="adm-card-head">
        <h2>备份列表</h2>
        <span class="adm-tip">保存位置 storage/backups/（外部无法访问）</span>
        <div class="adm-card-tools">
            <form method="post" action="backups.php" style="display:inline">
                <?php echo AdminAuth::csrfField(); ?>
                <input type="hidden" name="action" value="create">
                <button type="submit" class="adm-btn" data-confirm="立即备份一次全库数据？数据量大时需要几秒到几十秒。">📦 立即备份</button>
            </form>
        </div>
    </div>

    <div class="adm-card-body adm-card-body--flush">
        <?php if (empty($list)): ?>
            <div class="adm-empty"><i>📦</i>还没有备份，点右上角「立即备份」生成第一份</div>
        <?php else: ?>
            <div class="adm-table-wrap">
                <table class="adm-table">
                    <tr>
                        <th>文件名</th>
                        <th style="width:110px">大小</th>
                        <th style="width:160px">生成时间</th>
                        <th style="width:170px">操作</th>
                    </tr>
                    <?php foreach ($list as $i => $b): ?>
                        <tr>
                            <td><span style="font-family:Consolas,monospace;font-size:12.5px"><?php echo adm_h($b['name']); ?></span></td>
                            <td><?php echo BackupRepository::formatSize($b['size']); ?></td>
                            <td class="adm-hint"><?php echo date('Y-m-d H:i:s', $b['time']); ?></td>
                            <td>
                                <a class="adm-btn adm-btn--sm adm-btn--ghost"
                                   href="backups.php?action=download&file=<?php echo urlencode($b['name']); ?>">下载</a>
                                <form method="post" action="backups.php" style="display:inline">
                                    <?php echo AdminAuth::csrfField(); ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="file" value="<?php echo adm_h($b['name']); ?>">
                                    <button type="submit" class="adm-btn adm-btn--sm adm-btn--ghost"
                                            data-confirm="确定删除备份 <?php echo adm_h($b['name']); ?>？不可恢复。">删除</button>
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
