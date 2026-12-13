<?php

/**
 * ============================================================================
 *  版权所有 (c) amulet365
 *  联系邮箱：706306221@qq.com
 *  未经授权，不得复制、传播或用于商业用途。
 * ============================================================================
 *  admin/license.php —— 开通码授权管理
 * ----------------------------------------------------------------------------
 *  基础功能永久免费；增值功能需粘贴官方开通码激活后才能使用。
 *  一码绑一域名：首次激活会绑定当前网站域名，换域名需重新购买。
 * ============================================================================
 */
require_once __DIR__ . '/inc/init.php';
AdminAuth::requireLogin();
AdminAuth::requireSuper();

$msg = '';
$ok = false;

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    AdminAuth::csrfVerify();
    $action = adm_input('action');

    if ($action === 'activate') {
        list($ok, $msg) = License::activate($_POST['license_key'] ?? '');
        AdminAuth::log('license', 'activate', ($ok ? '激活成功：' : '激活失败：') . $msg);
    } elseif ($action === 'toggle') {
        $ok = License::setStatus(adm_int('id'), adm_int('status') === 1 ? 1 : 0);
        $msg = $ok ? '授权状态已更新' : '操作失败';
        AdminAuth::log('license', 'toggle', $msg . ' #' . adm_int('id'));
    } elseif ($action === 'delete') {
        $ok = License::remove(adm_int('id'));
        $msg = $ok ? '授权记录已删除，相关付费功能已关闭' : '删除失败';
        AdminAuth::log('license', 'delete', $msg . ' #' . adm_int('id'));
    }
    /* 【用户安装版 V2.0.1】已移除一键重置为未激活的功能，防止授权被随意清除。 */
}

$records = License::allRecords();
$defs = License::features();
$cur = License::current();

adm_page_start(
    '开通码授权',
    'license.php',
    '粘贴官方开通码解锁增值功能；基础功能永久免费，无需开通。',
    '<a class="adm-btn adm-btn--ghost" href="settings.php">← 返回系统设置</a>'
);
?>

<?php if ($msg !== ''): ?>
<div class="adm-note <?php echo $ok ? 'adm-note--ok' : 'adm-note--err'; ?>"><?php echo adm_h($msg); ?></div>
<?php endif; ?>

<div class="adm-card">
    <div class="adm-card-head">
        <h2>① 功能清单与开通状态</h2>
        <span class="adm-tip">绿色「已开通」表示当前网站可以正常使用该功能</span>
    </div>
    <div class="adm-card-body">
        <table class="adm-table">
            <thead><tr><th>功能</th><th>说明</th><th>类型</th><th>当前状态</th></tr></thead>
            <tbody>
            <?php foreach ($defs as $key => $def): ?>
                <?php $unlocked = License::has($key); ?>
                <tr>
                    <td><b><?php echo adm_h($def[0]); ?></b><br><code><?php echo adm_h($key); ?></code></td>
                    <td><?php echo adm_h($def[1]); ?></td>
                    <td><?php echo $def[2] ? '💰 付费增值' : '🆓 免费'; ?></td>
                    <td>
                        <?php if ($unlocked): ?>
                            <span class="adm-badge adm-badge--green">✔ 已开通</span>
                        <?php elseif (!$def[2]): ?>
                            <span class="adm-badge adm-badge--green">✔ 免费可用</span>
                        <?php else: ?>
                            <span class="adm-badge adm-badge--gray">🔒 未开通</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <p class="adm-hint" style="margin-top:12px">
            当前域名：<b><?php echo adm_h(License::host() !== '' ? License::host() : '未识别（本机命令行）'); ?></b>　
            本站安装ID：<b style="color:#FF5000"><?php echo adm_h(License::installId()); ?></b>
            <?php if ($cur): ?>　当前授权套餐：<b><?php echo adm_h($cur['package']); ?></b>，绑定域名 <b><?php echo adm_h($cur['bind_host']); ?></b><?php endif; ?>
        </p>
    </div>
</div>

<div class="adm-card">
    <div class="adm-card-head">
        <h2>② 激活开通码</h2>
        <span class="adm-tip">从官方平台购买后，把开通码粘贴到下面</span>
    </div>
    <div class="adm-card-body">
        <form method="post">
            <?php echo AdminAuth::csrfField(); ?>
            <input type="hidden" name="action" value="activate">
            <div class="adm-field">
                <label for="license_key">开通码</label>
                <input class="adm-input" id="license_key" name="license_key" required
                       placeholder="XM-xxxxxxxxxxxx-xxxxxxxxxxxxxxxx" style="font-family:monospace">
                <span class="adm-hint">
                    开通码格式为 <code>XM-…</code>。首次激活会绑定当前域名，一个开通码只能用于一个网站。
                    激活后对应功能立即解锁，前台刷新即可使用。
                </span>
            </div>
            <button type="submit" class="adm-btn">🔓 激活开通码</button>
        </form>
    </div>
</div>

<div class="adm-card">
    <div class="adm-card-head">
        <h2>③ 已激活的授权记录</h2>
        <span class="adm-tip">停用后对应付费功能立即失效，重新启用即可恢复</span>
    </div>
    <div class="adm-card-body">
        <?php if (empty($records)): ?>
            <p class="adm-hint">还没有激活任何开通码。基础功能不受影响，可正常使用。</p>
        <?php else: ?>
        <table class="adm-table">
            <thead><tr><th>开通码</th><th>套餐</th><th>已解锁功能</th><th>绑定域名</th><th>激活时间</th><th>状态</th><th>操作</th></tr></thead>
            <tbody>
            <?php foreach ($records as $r): ?>
                <tr>
                    <td style="font-family:monospace;font-size:12px"><?php echo adm_h(xm_cut($r['license_key'], 34)); ?></td>
                    <td><?php echo adm_h($r['package']); ?></td>
                    <td><?php echo adm_h(implode('、', $r['feature_names'])); ?></td>
                    <td><?php echo adm_h($r['bind_host'] !== '' ? $r['bind_host'] : '—'); ?></td>
                    <td><?php echo adm_h($r['activated_at']); ?></td>
                    <td>
                        <?php if (!$r['valid']): ?>
                            <span class="adm-badge adm-badge--red">无效签名</span>
                        <?php elseif ((int)$r['status'] === 1): ?>
                            <span class="adm-badge adm-badge--green">有效</span>
                        <?php else: ?>
                            <span class="adm-badge adm-badge--gray">已停用</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <form method="post" style="display:inline">
                            <?php echo AdminAuth::csrfField(); ?>
                            <input type="hidden" name="action" value="toggle">
                            <input type="hidden" name="id" value="<?php echo (int)$r['id']; ?>">
                            <input type="hidden" name="status" value="<?php echo (int)$r['status'] === 1 ? 0 : 1; ?>">
                            <button type="submit" class="adm-btn adm-btn--ghost adm-btn--sm"><?php echo (int)$r['status'] === 1 ? '停用' : '启用'; ?></button>
                        </form>
                        <form method="post" style="display:inline">
                            <?php echo AdminAuth::csrfField(); ?>
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?php echo (int)$r['id']; ?>">
                            <button type="submit" class="adm-btn adm-btn--ghost adm-btn--sm"
                                    data-confirm="确定删除这条授权？删除后对应付费功能将立即失效。">删除</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
</div>

<?php adm_page_end(); ?>
