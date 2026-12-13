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
 *  admin/pay_config.php —— 收款渠道在线配置（增值功能，需开通码）
 * ----------------------------------------------------------------------------
 *  ★ 未开通 pay_online 功能时：凭据表单只读展示；但仍可在「各渠道配置状态」
 *    点击切换/一键智能匹配已配置渠道（切换模式本身不属于增值功能）。
 *  ★ 已开通时：可直接填写商户号 / 密钥，并可在页面里上传收款码与 .pem 密钥文件，
 *    保存到 xm_setting 的 pay_cfg；PayFactory::config() 优先读取这里的配置。
 *  ★ 新增：一键使用全部已配置渠道（auto 智能匹配）、演示收银台独立开关入口、
 *    微信个人收款码「手把手」配置向导与详细 md 说明。
 * ============================================================================
 */
require_once __DIR__ . '/inc/init.php';
require_once XM_ROOT . '/pay/PayFactory.php';
adm_guard();

$unlocked = License::has('pay_online');

/* 站点设置（模式 / 演示开关都存这里） */
$siteRaw = SettingRepository::getJson('site');
$site    = is_array($siteRaw) ? $siteRaw : array();
$site['cash_pay_mode']   = (string)($site['cash_pay_mode'] ?? 'demo');
$site['demo_pay_enabled'] = (string)($site['demo_pay_enabled'] ?? '1');

/* ---------------------------------------------------------------------------
 * 一、写操作
 * ------------------------------------------------------------------------- */
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    AdminAuth::csrfVerify();
    $action = adm_input('action', '');

    /* 切换当前收款模式：只认配置齐备的渠道（auto 至少有一个真实渠道） */
    if ($action === 'switch' || $action === 'use_all') {
        $mode = $action === 'use_all' ? 'auto' : (string)adm_input('channel', '');
        if (!in_array($mode, PayFactory::modeNames(), true)) {
            adm_redirect('pay_config.php', '无效的收款渠道。', 'err');
        }
        if ($mode === 'demo' && !PayFactory::demoEnabled()) {
            adm_redirect('pay_config.php', '演示收银台已被关闭，请先在「站点设置」开启后再切换。', 'err');
        }
        if ($mode !== 'demo' && $mode !== 'auto' && !PayFactory::make($mode)->available()) {
            adm_redirect('pay_config.php', '该渠道尚未配置齐备，请先在下方填写凭据并保存。', 'err');
        }
        $realReady = false;
        foreach (array('wechat_official', 'alipay', 'wechat_qr', 'epay') as $n) {
            if (PayFactory::make($n)->available()) { $realReady = true; break; }
        }
        if ($mode === 'auto' && !$realReady) {
            adm_redirect('pay_config.php', '还没有任何真实渠道配置齐备，请先完成一个渠道的配置。', 'err');
        }
        $site['cash_pay_mode'] = $mode;
        if (!SettingRepository::setJson('site', $site)) {
            adm_redirect('pay_config.php', '保存失败：数据库写入异常。', 'err');
        }
        AdminAuth::log('pay', 'mode_switch', '收款模式切换为 ' . $mode);
        adm_redirect('pay_config.php', $mode === 'auto'
            ? '已启用「智能匹配」，所有配置齐备的真实渠道都会投入使用。'
            : '已切换为「' . (PayFactory::channelLabels()[$mode] ?? $mode) . '」，新订单立即生效。');
    }

    if (!$unlocked) {
        adm_redirect('pay_config.php', '收款渠道在线配置是增值功能，请先激活开通码。', 'err');
    }

    if ($action === 'save') {
        $saved = json_decode((string)xm_setting('pay_cfg', ''), true);
        if (!is_array($saved)) $saved = array();

        /* 文本字段：密钥类留空 = 沿用旧值 */
        foreach (PayFactory::editableFields() as $section => $fields) {
            foreach ($fields as $f) {
                $key = $section . '__' . $f;
                if (isset($_POST[$key])) {
                    $val = trim((string)$_POST[$key]);
                    if ($val === '' && isset($saved[$section][$f])) continue;
                    $saved[$section][$f] = $val;
                }
            }
        }

        /* 文件上传①：微信收款码图片 → pay/qr/（后台直接传，不用 FTP） */
        if (!empty($_FILES['qr_upload']['name'])) {
            $f = $_FILES['qr_upload'];
            if ($f['error'] !== UPLOAD_ERR_OK || $f['size'] <= 0 || $f['size'] > 4 * 1024 * 1024) {
                adm_redirect('pay_config.php', '收款码图片需在 4MB 以内，且上传成功。', 'err');
            }
            $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
            if (!in_array($ext, array('jpg', 'jpeg', 'png'), true) || @getimagesize($f['tmp_name']) === false) {
                adm_redirect('pay_config.php', '收款码只支持 jpg / png 真实图片。', 'err');
            }
            $dir = XM_ROOT . '/pay/qr/';
            if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
                adm_redirect('pay_config.php', 'pay/qr/ 目录不存在且创建失败，请检查目录权限。', 'err');
            }
            $name = 'wxqr_' . substr(bin2hex(random_bytes(8)), 0, 12) . '.' . $ext;
            if (!@move_uploaded_file($f['tmp_name'], $dir . $name)) {
                adm_redirect('pay_config.php', '收款码保存失败，请检查 pay/qr/ 目录写入权限。', 'err');
            }
            @chmod($dir . $name, 0644);
            $saved['wechat_qr']['qr_image'] = 'pay/qr/' . $name;
        }

        /* 文件上传②：私钥 / 公钥 .pem → pay/keys/（固定文件名，小白不用记名字） */
        $keyTargets = array(
            'key_wechat_private' => 'apiclient_key.pem',
            'key_alipay_private' => 'alipay_app_private.pem',
            'key_alipay_public'  => 'alipay_public.pem',
        );
        foreach ($keyTargets as $field => $target) {
            if (empty($_FILES[$field]['name'])) continue;
            $f = $_FILES[$field];
            if ($f['error'] !== UPLOAD_ERR_OK || $f['size'] <= 0 || $f['size'] > 2 * 1024 * 1024) {
                adm_redirect('pay_config.php', '密钥文件需在 2MB 以内，且上传成功。', 'err');
            }
            if (strtolower(pathinfo($f['name'], PATHINFO_EXTENSION)) !== 'pem') {
                adm_redirect('pay_config.php', '密钥文件必须是 .pem 格式。', 'err');
            }
            $content = (string)@file_get_contents($f['tmp_name']);
            if (strpos($content, '-----BEGIN') === false || strpos($content, '-----END') === false
                || strpos($content, '<?php') !== false) {
                adm_redirect('pay_config.php', '密钥文件内容不合法（需包含 -----BEGIN/-----END 标记）。', 'err');
            }
            $dir = XM_ROOT . '/pay/keys/';
            if (!is_dir($dir) && !@mkdir($dir, 0700, true)) {
                adm_redirect('pay_config.php', 'pay/keys/ 目录不存在且创建失败，请检查目录权限。', 'err');
            }
            if (!@move_uploaded_file($f['tmp_name'], $dir . $target)) {
                adm_redirect('pay_config.php', '密钥保存失败，请检查 pay/keys/ 目录写入权限。', 'err');
            }
            @chmod($dir . $target, 0600);
        }

        if (!SettingRepository::setJson('pay_cfg', $saved)) {
            adm_redirect('pay_config.php', '保存失败：数据库写入异常。', 'err');
        }
        AdminAuth::log('pay', 'config_save', '保存收款渠道在线配置');
        adm_redirect('pay_config.php', '收款渠道配置已保存，立即生效。');
    }

    if ($action === 'reset') {
        SettingRepository::set('pay_cfg', '');
        AdminAuth::log('pay', 'config_reset', '清空在线配置，回退到 pay/config.php 文件值');
        adm_redirect('pay_config.php', '已清空在线配置，现按 pay/config.php 文件配置运行。');
    }

    adm_redirect('pay_config.php', '未知操作。', 'err');
}

/* ---------------------------------------------------------------------------
 * 二、读取生效配置
 * ------------------------------------------------------------------------- */
$cfgSections = PayFactory::editableFields();
$onlineRaw = json_decode((string)xm_setting('pay_cfg', ''), true);
$online = is_array($onlineRaw) ? $onlineRaw : array();
$labels = PayFactory::channelLabels();
$readyCount = 0;
foreach (array('wechat_official', 'alipay', 'wechat_qr', 'epay') as $n) {
    if (PayFactory::make($n)->available()) $readyCount++;
}

adm_page_start(
    '收款渠道配置',
    'pay_config.php',
    '点状态表里的「启用此渠道」即可切换；一键智能匹配会用上所有配置齐备的渠道。凭据可在本页直接填写与上传。',
    '<a class="adm-btn adm-btn--ghost" href="settings.php">← 返回系统设置</a>'
);
?>

<?php if (!$unlocked): ?>
<div class="adm-note">
    <strong>🔒 凭据在线填写需开通「收款渠道在线配置」增值功能</strong><br>
    未开通时仍可切换/智能匹配已配置渠道；凭据请按 <code>pay/config.php</code> 文件注释填写。<br>
    <a href="license.php" class="adm-btn adm-btn--sm">前往开通码页 →</a>
</div>
<?php endif; ?>

<!-- ═══ 一键操作 ═══ -->
<div class="adm-card" style="margin-bottom:16px">
    <div class="adm-card-head">
        <h2>快速切换</h2>
        <span class="adm-tip">当前模式：<code><?php echo adm_h($site['cash_pay_mode']); ?></code>
            · <?php echo adm_h($labels[$site['cash_pay_mode']] ?? ''); ?></span>
    </div>
    <div class="adm-card-body">
        <div class="adm-inline" style="gap:12px;flex-wrap:wrap">
            <form method="post" action="pay_config.php" style="display:inline">
                <?php echo AdminAuth::csrfField(); ?>
                <input type="hidden" name="action" value="use_all">
                <button type="submit" class="adm-btn"
                    <?php echo $readyCount === 0 ? 'disabled title="请先配置至少一个真实渠道"' : ''; ?>>
                    ⚡ 一键全部使用配置好的渠道（<?php echo $readyCount; ?> 个已就绪）
                </button>
            </form>
            <a class="adm-btn adm-btn--ghost" href="settings.php">🟡 演示收银台开关在「站点设置」</a>
            <a class="adm-btn adm-btn--ghost" href="../微信收款码配置说明.md" target="_blank" rel="noopener">📖 微信收款码详细配置说明</a>
        </div>
        <div class="adm-hint" style="margin-top:10px">
            「智能匹配」= 微信用户自动走微信渠道、支付宝用户自动走支付宝渠道；
            商品现金订单按优先级选择第一个已配置渠道。切换只影响新订单，老订单仍按付款时的渠道走。
        </div>
    </div>
</div>

<div class="adm-grid adm-grid--2">
    <div class="adm-card">
        <div class="adm-card-head"><h2>运行状态</h2></div>
        <div class="adm-card-body">
            <table class="adm-table adm-table--plain">
                <tr><th style="width:140px">功能状态</th><td><?php echo $unlocked ? adm_badge('已开通', 'ok') : adm_badge('未开通', 'warn'); ?></td></tr>
                <tr><th>当前启用渠道</th><td><code><?php echo adm_h($site['cash_pay_mode']); ?></code> · <?php echo adm_h($labels[$site['cash_pay_mode']] ?? ''); ?></td></tr>
                <tr><th>演示收银台</th><td><?php echo PayFactory::demoEnabled() ? adm_badge('开启', 'warn') : adm_badge('已关闭', 'gray'); ?></td></tr>
                <tr><th>配置来源</th><td><?php echo $unlocked ? '后台在线配置优先，文件值兜底' : '仅 pay/config.php 文件'; ?></td></tr>
                <tr><th>密钥目录</th><td><code>pay/keys/</code><div class="adm-hint">本页可直接上传 .pem 文件，无需 FTP。</div></td></tr>
            </table>
        </div>
    </div>
    <div class="adm-card">
        <div class="adm-card-head"><h2>各渠道配置状态</h2><span class="adm-tip">点「启用」即可切换</span></div>
        <div class="adm-card-body adm-card-body--flush">
            <div class="adm-table-wrap">
                <table class="adm-table">
                    <tr><th>渠道</th><th>状态</th><th style="width:110px">操作</th></tr>
                    <tr>
                        <td><strong>⚡ 智能匹配（全部已配置渠道）</strong></td>
                        <td><?php echo $readyCount > 0 ? adm_badge($readyCount . ' 个渠道就绪', 'ok') : adm_badge('无可用渠道', 'gray'); ?></td>
                        <td>
                            <form method="post" action="pay_config.php">
                                <?php echo AdminAuth::csrfField(); ?>
                                <input type="hidden" name="action" value="use_all">
                                <button type="submit" class="adm-btn adm-btn--sm adm-btn--ghost"
                                    <?php echo $readyCount === 0 ? 'disabled' : ''; ?>>启用</button>
                            </form>
                        </td>
                    </tr>
                    <?php foreach (PayFactory::all() as $name => $driver): ?>
                    <?php
                        $ready = $driver->available();
                        if ($name === 'demo') $ready = $ready && PayFactory::demoEnabled();
                        $isCurrent = $site['cash_pay_mode'] === $name;
                    ?>
                    <tr>
                        <td><?php echo adm_h($labels[$name] ?? $name); ?>
                            <?php if ($isCurrent): ?><?php echo adm_badge('当前', 'brand'); ?><?php endif; ?></td>
                        <td>
                            <?php if ($name === 'demo' && !PayFactory::demoEnabled()): ?>
                                <?php echo adm_badge('管理员已关闭', 'gray'); ?>
                            <?php else: ?>
                                <?php echo $ready ? adm_badge('配置齐备', 'ok') : adm_badge('未配置', 'gray'); ?>
                            <?php endif; ?>
                        </td>
                        <td>
                            <form method="post" action="pay_config.php">
                                <?php echo AdminAuth::csrfField(); ?>
                                <input type="hidden" name="action" value="switch">
                                <input type="hidden" name="channel" value="<?php echo adm_h($name); ?>">
                                <button type="submit" class="adm-btn adm-btn--sm adm-btn--ghost"
                                    <?php echo (!$ready || $isCurrent) ? 'disabled' : ''; ?>>
                                    <?php echo $isCurrent ? '使用中' : '启用'; ?></button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- ═══ 小白配置向导 ═══ -->
<div class="adm-card" style="margin-bottom:16px">
    <div class="adm-card-head"><h2>📖 配置向导（照着做就行）</h2><span class="adm-tip">展开对应渠道 → 按步骤填下面的表单</span></div>
    <div class="adm-card-body">
        <details open>
            <summary><strong>① 微信收款码（个人·人工确认）—— 没有营业执照也能用，推荐个人站长</strong></summary>
            <ol class="adm-guide-steps">
                <li>打开手机微信 → <b>我 → 服务 → 收付款 → 二维码收款</b>，把收款码截图保存到电脑。</li>
                <li>展开下方「微信收款码（个人·人工确认）」卡片，在 <code>收款人显示名</code> 填你的名字/店铺名。</li>
                <li>在 <code>上传收款码图片</code> 选刚才的截图，点「保存收款配置」。保存后状态表会变成「配置齐备」。</li>
                <li>回到上面状态表点「启用」，或点「⚡ 一键全部使用配置好的渠道」。</li>
                <li>顾客扫码付款后在收银台点「我已完成付款」；你在微信 → 我 → 服务 → 钱包 → 账单里按<strong>金额 + 付款参考号</strong>核对，再去「订单管理 / 充值管理」点确认到账。</li>
            </ol>
            <p class="adm-hint">更详细的图文说明（含对账与常见问题）：<a href="../微信收款码配置说明.md" target="_blank" rel="noopener">微信收款码配置说明.md</a></p>
        </details>
        <details>
            <summary><strong>② 微信支付官方（企业 / 个体户）</strong></summary>
            <ol class="adm-guide-steps">
                <li>到 <a href="https://pay.weixin.qq.com" target="_blank" rel="noopener">微信支付商户平台</a> 注册商户号，并完成 APPID 绑定。</li>
                <li>账户中心 → API 安全 → 申请 API 证书，下载 zip；设置 32 位 APIv3 密钥。</li>
                <li>在下方卡片填商户号 / APPID / 证书序列号 / APIv3 密钥，并上传 <code>apiclient_key.pem</code>。</li>
                <li>保存 → 状态表点「启用」。回调地址系统自动用本站域名，无需手填。</li>
            </ol>
        </details>
        <details>
            <summary><strong>③ 支付宝官方（企业 / 个体户）</strong></summary>
            <ol class="adm-guide-steps">
                <li>到 <a href="https://open.alipay.com" target="_blank" rel="noopener">支付宝开放平台</a> 创建网页/移动应用，签约「电脑网站支付」，拿到 APPID。</li>
                <li>用支付宝密钥生成工具生成应用私钥/公钥，把应用公钥填到开放平台，拿到支付宝公钥。</li>
                <li>在下方卡片填 APPID，上传 <code>alipay_app_private.pem</code>（你的应用私钥）和 <code>alipay_public.pem</code>（支付宝公钥）。</li>
                <li>保存 → 状态表点「启用」。</li>
            </ol>
        </details>
        <details>
            <summary><strong>④ 第三方易支付（个人可用）</strong></summary>
            <ol class="adm-guide-steps">
                <li>选一家可靠的易支付平台注册实名，拿到商户 ID(pid)、商户密钥(key) 和网关地址。</li>
                <li>在下方卡片填网关（以 / 结尾）、pid、key，并选择 type（alipay=支付宝 / wxpay=微信）。</li>
                <li>保存 → 状态表点「启用」。资金由第三方结算给你，注意手续费与到账周期。</li>
            </ol>
        </details>
    </div>
</div>

<!-- ═══ 凭据表单 ═══ -->
<form method="post" action="pay_config.php" enctype="multipart/form-data">
    <?php echo AdminAuth::csrfField(); ?>
    <input type="hidden" name="action" value="save">
    <?php foreach ($cfgSections as $section => $fields): ?>
    <?php $label = $labels[$section] ?? $section; ?>
    <div class="adm-card" id="cfg-<?php echo adm_h($section); ?>">
        <div class="adm-card-head">
            <h2><?php echo adm_h($label); ?></h2>
            <span class="adm-tip"><code><?php echo adm_h($section); ?></code></span>
        </div>
        <div class="adm-card-body">
            <div class="adm-grid adm-grid--2">
                <?php foreach ($fields as $f): ?>
                <?php
                    $fileVal = PayFactory::config($section, $f, '');
                    $val = isset($online[$section][$f]) && $online[$section][$f] !== '' ? $online[$section][$f] : $fileVal;
                    $isSecret = in_array($f, array('key', 'api_v3_key', 'private_key'), true);
                ?>
                <div class="adm-field">
                    <label><?php echo adm_h($f); ?></label>
                    <input class="adm-input" name="<?php echo adm_h($section . '__' . $f); ?>"
                           value="<?php echo $isSecret ? '' : adm_h($val); ?>"
                           <?php echo $isSecret ? 'type="password" placeholder="留空表示不修改"' : ''; ?>>
                    <?php if ($isSecret && $val !== ''): ?>
                        <span class="adm-hint">已配置（出于安全不显示；留空表示保持原值）</span>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>
            </div>

            <?php if ($section === 'wechat_qr'): ?>
            <div class="adm-field adm-pay-upload">
                <label>📷 上传收款码图片（推荐，不用 FTP）</label>
                <input class="adm-input" type="file" name="qr_upload" accept="image/png,image/jpeg">
                <span class="adm-hint">
                    当前图片：<code><?php echo adm_h((string)PayFactory::config('wechat_qr', 'qr_image', '未设置')); ?></code>
                    <?php if (PayFactory::make('wechat_qr')->available()): ?>
                        <a href="../<?php echo adm_h((string)PayFactory::config('wechat_qr', 'qr_image', '')); ?>" target="_blank" rel="noopener">查看当前收款码</a>
                    <?php endif; ?>
                    <br>支持 jpg / png，4MB 以内；上传后自动生效。
                </span>
            </div>
            <?php endif; ?>

            <?php if ($section === 'wechat_official'): ?>
            <div class="adm-field adm-pay-upload">
                <label>🔐 上传商户私钥 apiclient_key.pem</label>
                <input class="adm-input" type="file" name="key_wechat_private" accept=".pem">
                <span class="adm-hint">从微信支付证书 zip 里取出，上传后自动保存到 pay/keys/apiclient_key.pem（不显示内容）。</span>
            </div>
            <?php endif; ?>

            <?php if ($section === 'alipay'): ?>
            <div class="adm-grid adm-grid--2 adm-pay-upload">
                <div class="adm-field">
                    <label>🔐 上传应用私钥</label>
                    <input class="adm-input" type="file" name="key_alipay_private" accept=".pem">
                    <span class="adm-hint">保存到 pay/keys/alipay_app_private.pem</span>
                </div>
                <div class="adm-field">
                    <label>🔐 上传支付宝公钥</label>
                    <input class="adm-input" type="file" name="key_alipay_public" accept=".pem">
                    <span class="adm-hint">保存到 pay/keys/alipay_public.pem（注意不是你的应用公钥）</span>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>
    <?php endforeach; ?>

    <?php if ($unlocked): ?>
    <div class="adm-card">
        <div class="adm-card-body" style="display:flex;gap:12px;flex-wrap:wrap">
            <button type="submit" class="adm-btn">💾 保存收款配置（含上传文件）</button>
        </div>
    </div>
    <?php endif; ?>
</form>

<?php if ($unlocked): ?>
<div class="adm-card">
    <div class="adm-card-head"><h2>清空在线配置</h2><span class="adm-tip">回退到 pay/config.php 文件值</span></div>
    <div class="adm-card-body">
        <form method="post" action="pay_config.php">
            <?php echo AdminAuth::csrfField(); ?>
            <input type="hidden" name="action" value="reset">
            <button type="submit" class="adm-btn adm-btn--ghost"
                    data-confirm="确定清空后台在线配置？清空后各渠道将按 pay/config.php 文件里的值运行。">↩️ 清空并回退到文件配置</button>
        </form>
    </div>
</div>
<?php endif; ?>

<?php adm_page_end(); ?>
