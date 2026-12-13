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
 *  admin/mail.php —— 邮件通知（SMTP 配置 / 测试 / 群发 / 发信记录）
 * ----------------------------------------------------------------------------
 *  2026-12-06 升级：SMTP 配置改为后台可编辑（存 xm_setting 的 mail_cfg JSON，
 *  文件 inc/mail_config.php 作为保底默认值）。新增邮件群发：
 *    · 基础群发：给全部用户或指定用户发一封邮件（免费）
 *    · 高级群发：定时发送 + 模板 + 存档，需开通 mail_bulk 功能（付费）
 *
 *  页面包含：
 *      1. SMTP 配置表单（可保存）
 *      2. 状态卡：总开关 / 调试模式 / 是否就绪
 *      3. 测试发信：填收件邮箱 → 真实走一遍 Mailer::test()
 *      4. 群发邮件：全部 / 指定用户
 *      5. 记录：群发历史 + 最近验证码记录 + 调试日志
 *
 *  ★ 所有写操作：CSRF 校验 + 操作日志。
 * ============================================================================
 */
require_once __DIR__ . '/inc/init.php';
require_once XM_ROOT . '/inc/helpers.php';
adm_guard();

$cfg = Mailer::config();
list($ready, $why) = Mailer::isReady();
$bulkUnlocked = License::has('mail_bulk');
/* 2026-12-10：后台「主动发信」（测试邮件 / 群发）需要开通码授权。
   未授权时 SMTP 配置照常可改，只用于注册、找回密码、邮箱验证码等必要功能。 */
$outboundUnlocked = License::anyPaid();

/* ---------------------------------------------------------------------------
 * 一、表单处理：保存配置 / 测试 / 群发
 * ------------------------------------------------------------------------- */
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    AdminAuth::csrfVerify();
    $action = adm_input('action');

    /* 1) 保存 SMTP 配置 */
    if ($action === 'save_cfg') {
        $fields = array('enabled', 'debug', 'host', 'port', 'secure', 'timeout',
                        'user', 'pass', 'from', 'from_name', 'reply', 'reply_name');
        $newCfg = array();
        foreach ($fields as $f) {
            $newCfg[$f] = trim((string)($_POST['mail_' . $f] ?? ''));
        }
        $newCfg['enabled'] = isset($_POST['mail_enabled']) ? true : false;
        $newCfg['debug']   = isset($_POST['mail_debug']) ? true : false;
        $newCfg['port']    = (int)$newCfg['port'];
        $newCfg['timeout'] = max(5, min(60, (int)$newCfg['timeout']));
        /* 授权码留空 = 沿用旧值（打码显示时避免被星号覆盖） */
        if ($newCfg['pass'] === '' || strpos($newCfg['pass'], '*') !== false) {
            $savedOld = json_decode((string)xm_setting('mail_cfg', ''), true);
            $newCfg['pass'] = is_array($savedOld) ? (string)($savedOld['pass'] ?? $cfg['pass']) : $cfg['pass'];
        }
        if (!SettingRepository::setJson('mail_cfg', $newCfg)) {
            adm_redirect('mail.php', '保存失败：数据库写入异常。', 'err');
        }
        AdminAuth::log('mail', 'save_cfg', '保存 SMTP 配置（host=' . $newCfg['host'] . '）');
        adm_redirect('mail.php', 'SMTP 配置已保存，立即生效。');
    }

    /* 2) 发送测试邮件（需开通授权） */
    if ($action === 'test') {
        if (!$outboundUnlocked) {
            adm_redirect('mail.php', '发送测试邮件需要开通授权。未开通时仅可配置 SMTP，用于注册 / 找回密码 / 验证码。', 'err');
        }
        $to = adm_input('to');
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            adm_redirect('mail.php', '收件邮箱格式不正确。', 'err');
        }
        list($ok, $err) = Mailer::test($to);
        AdminAuth::log('mail', 'test', '发送测试邮件到 ' . $to . ($ok ? '（成功）' : '（失败：' . $err . '）'));
        if ($ok) {
            adm_redirect('mail.php', '测试邮件已发送到 ' . $to . '，请到收件箱（含垃圾箱）确认。');
        }
        adm_redirect('mail.php', '发送失败：' . $err, 'err');
    }

    /* 3) 群发邮件（需开通授权） */
    if ($action === 'bulk') {
        if (!$outboundUnlocked) {
            adm_redirect('mail.php', '后台群发邮件需要开通授权。未开通时仅可配置 SMTP，用于注册 / 找回密码 / 验证码。', 'err');
        }
        $subject = xm_cut(trim((string)adm_input('subject')), 200);
        $content = trim((string)($_POST['content'] ?? ''));
        $scope   = adm_input('scope', 'all');
        if ($subject === '' || $content === '') {
            adm_redirect('mail.php', '请填写邮件标题和正文。', 'err');
        }
        /* 高级选项需要开通码 */
        $delay   = $bulkUnlocked ? max(0, min(60, adm_int('delay', 0))) : 0;
        $tplId   = $bulkUnlocked ? adm_input('tpl_id') : '';
        if ($tplId !== '') {
            $tpl = xm_setting('mail_tpl_' . $tplId, '');
            if (is_string($tpl) && $tpl !== '') {
                $content = str_replace('{content}', $content, $tpl);
            }
        }

        /* 收件人列表 */
        $emails = array();
        if ($scope === 'selected') {
            $raw = trim((string)($_POST['emails'] ?? ''));
            foreach (preg_split('/[\s,;]+/', $raw) as $e) {
                $e = trim($e);
                if (filter_var($e, FILTER_VALIDATE_EMAIL)) $emails[$e] = 1;
            }
            $emails = array_keys($emails);
        } else {
            $res = mysqli_query($connect, "select `zuser` from `news_user_vip_2` where `zuser` like '%@%'");
            while ($res && ($row = mysqli_fetch_assoc($res))) {
                if (filter_var($row['zuser'], FILTER_VALIDATE_EMAIL)) $emails[] = $row['zuser'];
            }
        }
        if (empty($emails)) {
            adm_redirect('mail.php', '没有可发送的收件人。', 'err');
        }

        /* 逐封发送（delay 仅高级版生效），统计结果 */
        $okCount = 0; $failCount = 0;
        foreach ($emails as $i => $to) {
            if ($delay > 0 && $i > 0) sleep($delay);
            list($sent) = Mailer::send($to, $subject, $content);
            $sent ? $okCount++ : $failCount++;
        }
        $stmt = mysqli_prepare($connect,
            "insert into `xm_massmail` (`admin_id`,`subject`,`content`,`scope`,`receivers`,`ok_count`,`fail_count`)
             values (?,?,?,?,?,?,?)");
        $aid = (int)(AdminAuth::user()['id'] ?? 0);
        $n = count($emails);
        $stmt->bind_param('isssiii', $aid, $subject, $content, $scope, $n, $okCount, $failCount);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        AdminAuth::log('mail', 'bulk', '群发邮件：' . $n . ' 人，成功 ' . $okCount . '，失败 ' . $failCount);
        adm_redirect('mail.php', '群发完成：成功 ' . $okCount . ' 封，失败 ' . $failCount . ' 封。');
    }
}

/* ---------------------------------------------------------------------------
 * 二、辅助展示
 * ------------------------------------------------------------------------- */

/** 授权码打码：只留首尾各 2 位，中间用 * 代替（长度也一起隐藏具体位数） */
function adm_mask_secret($s)
{
    $s = (string)$s;
    $len = strlen($s);
    if ($len === 0) {
        return '（未填写）';
    }
    if ($len <= 4) {
        return str_repeat('*', $len);
    }
    return substr($s, 0, 2) . str_repeat('*', 8) . substr($s, -2);
}

/** 最近验证码记录（只显示统计信息，验证码本身打码） */
function adm_recent_codes($limit = 10)
{
    global $connect;
    $limit = (int)$limit;
    $sql = "select `email`,`purpose`,`ip`,`used`,`attempts`,`created_at`,`expire_at`
            from `xm_email_code` order by `id` desc limit {$limit}";
    $list = array();
    $res = mysqli_query($connect, $sql);
    while ($res && ($row = mysqli_fetch_assoc($res))) {
        $list[] = $row;
    }
    return $list;
}

/** 读调试日志最后 N 行（debug=true 时才会有内容） */
function adm_mail_log_tail($lines = 40)
{
    $file = XM_ROOT . '/storage/mail.log';
    if (!is_file($file)) {
        return '';
    }
    $all = @file($file, FILE_IGNORE_NEW_LINES);
    if (!$all) {
        return '';
    }
    return implode("\n", array_slice($all, -$lines));
}

$purposeMap = array('register' => '注册', 'reset' => '找回密码', 'bind' => '绑定邮箱');
$codeList   = adm_recent_codes(10);
$logTail    = adm_mail_log_tail(40);

adm_page_start(
    '邮件通知',
    'mail.php',
    $outboundUnlocked
        ? 'SMTP 配置可在本页直接修改；支持测试发信与给全部或指定用户群发邮件。注册验证码、找回密码验证码都走这套配置。'
        : '当前未开通授权：只能配置 SMTP（供注册 / 找回密码 / 验证码使用），后台测试发信与群发已锁定。',
    '<a class="adm-btn adm-btn--ghost" href="../user/register.php" target="_blank" rel="noopener">↗ 前台注册页</a>'
);

adm_note(
    '<strong>配置优先级：</strong>本页保存的配置（数据库）> <code>inc/mail_config.php</code> 文件默认值。'
    . '本页留空的授权码会自动沿用已保存值。<br>'
    . '<strong>功能门控：</strong>'
    . ($outboundUnlocked
        ? '已开通授权，可发送测试邮件和群发邮件；其中<b>定时发送 + 模板</b>属于「邮件群发高级版」（<a href="license.php">'
          . ($bulkUnlocked ? '已开通' : '未开通，点此查看') . '</a>）。'
        : '<b style="color:#D64541">未开通授权</b>：本页只能做 SMTP 配置，配置好后用于用户注册、找回密码、收发验证码；'
          . '后台测试发信与群发不可用，开通后自动解锁（<a href="license.php">点此前往开通码页</a>）。')
    . '<br><strong>安全提示：</strong>频繁群发可能触发邮箱服务商限频，建议分批发送。'
, 'warn');
?>

<!-- ══════════════ SMTP 配置表单 ══════════════ -->
<div class="adm-card">
    <div class="adm-card-head">
        <h2>① SMTP 配置（可修改）</h2>
        <span class="adm-tip">保存后立即生效，无需重启</span>
    </div>
    <div class="adm-card-body">
        <form method="post" action="mail.php">
            <?php echo AdminAuth::csrfField(); ?>
            <input type="hidden" name="action" value="save_cfg">
            <div class="adm-grid adm-grid--2">
                <div class="adm-field">
                    <label>SMTP 服务器</label>
                    <input class="adm-input" name="mail_host" value="<?php echo adm_h($cfg['host']); ?>" placeholder="smtp.yeah.net">
                </div>
                <div class="adm-field">
                    <label>端口</label>
                    <input class="adm-input" type="number" name="mail_port" value="<?php echo (int)$cfg['port']; ?>" placeholder="25 / 465 / 587">
                </div>
                <div class="adm-field">
                    <label>加密方式</label>
                    <select class="adm-input" name="mail_secure">
                        <?php foreach (array('' => '自动（按端口判断）', 'ssl' => 'SSL', 'tls' => 'STARTTLS') as $k => $v): ?>
                            <option value="<?php echo adm_h($k); ?>" <?php echo $cfg['secure'] === $k ? 'selected' : ''; ?>><?php echo adm_h($v); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="adm-field">
                    <label>超时（秒）</label>
                    <input class="adm-input" type="number" name="mail_timeout" value="<?php echo (int)$cfg['timeout']; ?>">
                </div>
                <div class="adm-field">
                    <label>发件邮箱账号</label>
                    <input class="adm-input" name="mail_user" value="<?php echo adm_h($cfg['user']); ?>" placeholder="service@example.com">
                </div>
                <div class="adm-field">
                    <label>SMTP 授权码 <small>（不是登录密码；留空沿用旧值）</small></label>
                    <input class="adm-input" type="password" name="mail_pass" value="" placeholder="留空表示不修改">
                </div>
                <div class="adm-field">
                    <label>发件人地址</label>
                    <input class="adm-input" name="mail_from" value="<?php echo adm_h($cfg['from']); ?>">
                </div>
                <div class="adm-field">
                    <label>发件人显示名</label>
                    <input class="adm-input" name="mail_from_name" value="<?php echo adm_h($cfg['from_name']); ?>">
                </div>
                <div class="adm-field">
                    <label>回复地址</label>
                    <input class="adm-input" name="mail_reply" value="<?php echo adm_h($cfg['reply']); ?>">
                </div>
                <div class="adm-field">
                    <label>回复显示名</label>
                    <input class="adm-input" name="mail_reply_name" value="<?php echo adm_h($cfg['reply_name']); ?>">
                </div>
            </div>
            <div class="adm-field adm-card-head" style="margin-top:6px;border-top:1px solid #E4EAF0;padding-top:14px">
                <span class="adm-tip">服务开关</span>
                <div class="adm-card-tools" style="display:flex;gap:24px;align-items:center">
                    <label class="adm-switch adm-switch--mail">
                        <input type="checkbox" name="mail_enabled" value="1" <?php echo $cfg['enabled'] ? 'checked' : ''; ?>>
                        <span class="adm-switch-track"></span><span class="adm-switch-text">启用邮件服务</span>
                    </label>
                    <label class="adm-switch adm-switch--mail">
                        <input type="checkbox" name="mail_debug" value="1" <?php echo $cfg['debug'] ? 'checked' : ''; ?>>
                        <span class="adm-switch-track"></span><span class="adm-switch-text">调试模式（只写日志不发信）</span>
                    </label>
                </div>
            </div>
            <button type="submit" class="adm-btn">💾 保存 SMTP 配置</button>
        </form>
    </div>
</div>

<!-- ══════════════ 状态 + 配置 ══════════════ -->
<div class="adm-grid adm-grid--2">
    <div class="adm-card">
        <div class="adm-card-head">
            <h2>运行状态</h2>
            <?php echo $ready ? adm_badge('可发信', 'ok') : adm_badge('不可用', 'err'); ?>
        </div>
        <div class="adm-card-body">
            <table class="adm-table adm-table--plain">
                <tr>
                    <th style="width:130px">邮件总开关</th>
                    <td><?php echo $cfg['enabled'] ? adm_badge('已启用', 'ok') : adm_badge('已关闭', 'err'); ?></td>
                </tr>
                <tr>
                    <th>后台发信权限</th>
                    <td>
                        <?php echo $outboundUnlocked
                            ? adm_badge('已开通（可测试 / 群发）', 'ok')
                            : adm_badge('未开通（仅 SMTP 配置）', 'warn'); ?>
                        <?php if (!$outboundUnlocked): ?>
                            <div class="adm-hint">注册 / 找回密码 / 验证码不受影响，照常发信。</div>
                        <?php endif; ?>
                    </td>
                </tr>
                <tr>
                    <th>发送模式</th>
                    <td>
                        <?php if ($cfg['debug']): ?>
                            <?php echo adm_badge('调试（只写日志）', 'warn'); ?>
                            <div class="adm-hint">当前不会真的发信，验证码写入 <code>storage/mail.log</code>。</div>
                        <?php else: ?>
                            <?php echo adm_badge('真实发信', 'ok'); ?>
                            <div class="adm-hint">注册 / 找回密码会给用户真实发出验证码邮件。</div>
                        <?php endif; ?>
                    </td>
                </tr>
                <tr>
                    <th>连通性</th>
                    <td>
                        <?php if ($ready): ?>
                            配置完整，可点右侧「发送测试邮件」实测。
                        <?php else: ?>
                            <span style="color:#D64541"><?php echo adm_h($why); ?></span>
                        <?php endif; ?>
                    </td>
                </tr>
            </table>
        </div>
    </div>

    <div class="adm-card">
        <div class="adm-card-head">
            <h2>当前生效配置</h2>
            <span class="adm-tip">只读</span>
        </div>
        <div class="adm-card-body">
            <table class="adm-table adm-table--plain">
                <tr><th style="width:130px">SMTP 服务器</th><td><code><?php echo adm_h($cfg['host']); ?></code></td></tr>
                <tr><th>端口 / 加密</th><td>
                    <code><?php echo (int)$cfg['port']; ?></code>
                    <?php
                    $sec = $cfg['secure'];
                    if ($sec === '') {
                        $sec = ((int)$cfg['port'] === 465) ? 'ssl' : (((int)$cfg['port'] === 587) ? 'tls' : '无（明文）');
                    }
                    echo ' · ' . adm_h($sec);
                    ?>
                </td></tr>
                <tr><th>登录账号</th><td><code><?php echo adm_h($cfg['user']); ?></code></td></tr>
                <tr><th>授权码</th><td><code><?php echo adm_h(adm_mask_secret($cfg['pass'])); ?></code>
                    <div class="adm-hint">出于安全考虑只显示首尾，实际值在配置文件里。</div></td></tr>
                <tr><th>发件人</th><td><?php echo adm_h($cfg['from_name']); ?> &lt;<?php echo adm_h($cfg['from']); ?>&gt;</td></tr>
                <tr><th>回复地址</th><td><?php echo adm_h($cfg['reply_name']); ?> &lt;<?php echo adm_h($cfg['reply']); ?>&gt;</td></tr>
                <tr><th>超时</th><td><?php echo (int)$cfg['timeout']; ?> 秒</td></tr>
            </table>
        </div>
    </div>
</div>

<!-- ══════════════ 发送测试邮件 ══════════════ -->
<div class="adm-card">
    <div class="adm-card-head">
        <h2>发送测试邮件</h2>
        <span class="adm-tip">
            <?php echo $outboundUnlocked
                ? '会真实走一遍 SMTP，收到即说明注册/找回密码也能发出去'
                : adm_badge('需开通授权', 'warn'); ?>
        </span>
    </div>
    <div class="adm-card-body">
        <?php if ($outboundUnlocked): ?>
        <form method="post" action="mail.php" class="adm-inline" style="gap:10px;flex-wrap:wrap">
            <?php echo AdminAuth::csrfField(); ?>
            <input type="hidden" name="action" value="test">
            <input class="adm-input" type="email" name="to" required
                   placeholder="收件邮箱，如 you@example.com" style="width:320px">
            <button type="submit" class="adm-btn">✉️ 发送测试邮件</button>
        </form>
        <?php else: ?>
        <div class="adm-note adm-note--warn" style="margin:0 0 10px">
            🔒 发送测试邮件属于后台主动发信功能，需开通授权后使用。当前未开通：
            <b>SMTP 配置仍可保存，并正常用于用户注册 / 找回密码 / 收发验证码</b>。
            <a href="license.php">前往开通码页 →</a>
        </div>
        <?php endif; ?>
        <div class="adm-hint" style="margin-top:10px">
            提示：部分邮箱会把首次来信放进「垃圾邮件」，找不到时请一并查看。
            同一 IP 每小时最多发 10 封验证码（防刷），测试频繁时可能被限频挡住 —— 那是正常保护。
        </div>
    </div>
</div>

<!-- ══════════════ 邮件群发 ══════════════ -->
<div class="adm-card">
    <div class="adm-card-head">
        <h2>群发邮件</h2>
        <span class="adm-tip">
            <?php if (!$outboundUnlocked): ?>
                <?php echo adm_badge('需开通授权', 'warn'); ?>
            <?php else: ?>
                <?php echo $bulkUnlocked
                    ? adm_badge('高级版已开通', 'ok')
                    : adm_badge('基础群发已开通（定时/模板需高级版）', 'warn'); ?>
            <?php endif; ?>
        </span>
    </div>
    <div class="adm-card-body">
        <?php if (!$outboundUnlocked): ?>
        <div class="adm-note adm-note--warn" style="margin:0">
            🔒 群发邮件属于后台主动发信功能，需开通授权后使用。当前未开通：
            <b>SMTP 配置仍可保存，并正常用于用户注册 / 找回密码 / 收发验证码</b>。
            <a href="license.php">前往开通码页 →</a>
        </div>
        <?php else: ?>
        <form method="post" action="mail.php">
            <?php echo AdminAuth::csrfField(); ?>
            <input type="hidden" name="action" value="bulk">
            <div class="adm-grid adm-grid--2">
                <div class="adm-field">
                    <label>发送对象</label>
                    <select class="adm-input" name="scope" id="bulkScope">
                        <option value="all">全部用户</option>
                        <option value="selected">指定邮箱（手动填写）</option>
                    </select>
                </div>
                <div class="adm-field">
                    <label>邮件标题</label>
                    <input class="adm-input" name="subject" required maxlength="200" placeholder="如：西美市集新功能上线通知">
                </div>
            </div>
            <div class="adm-field" id="bulkEmailsField" style="display:none">
                <label>指定收件邮箱 <small>（多个用逗号、分号或空格分隔）</small></label>
                <textarea class="adm-input" name="emails" rows="3" placeholder="a@example.com, b@example.com"></textarea>
            </div>
            <div class="adm-field">
                <label>邮件正文 <small>（支持 HTML）</small></label>
                <textarea class="adm-input" name="content" rows="6" required placeholder="填写邮件正文，可含 HTML 标签"></textarea>
            </div>
            <?php if ($bulkUnlocked): ?>
            <div class="adm-grid adm-grid--2">
                <div class="adm-field">
                    <label>模板 <small>（高级版）</small></label>
                    <select class="adm-input" name="tpl_id">
                        <option value="">不使用模板</option>
                        <?php
                        $tplKeys = array('default' => '通用通知模板');
                        foreach ($tplKeys as $tk => $tn):
                            $tv = xm_setting('mail_tpl_' . $tk, '');
                            if (is_string($tv) && $tv !== ''):
                        ?>
                            <option value="<?php echo adm_h($tk); ?>"><?php echo adm_h($tn); ?></option>
                        <?php endif; endforeach; ?>
                    </select>
                    <span class="adm-hint">模板内容在 <code>xm_setting</code> 的 <code>mail_tpl_*</code> 键中维护；<code>{content}</code> 会替换为正文。</span>
                </div>
                <div class="adm-field">
                    <label>每封间隔秒数 <small>（高级版，防限频）</small></label>
                    <input class="adm-input" type="number" name="delay" min="0" max="60" value="0">
                </div>
            </div>
            <?php else: ?>
            <div class="adm-note adm-note--warn" style="margin:4px 0 12px">
                定时发送 / 模板 / 间隔控制属于<a href="license.php">「邮件群发高级版」</a>功能，当前未开通。
                基础群发可正常使用。
            </div>
            <?php endif; ?>
            <button type="submit" class="adm-btn" data-confirm="确定要群发邮件吗？发送后无法撤回。">📨 开始群发</button>
        </form>
        <?php endif; ?>
    </div>
</div>
<script>
(function(){
    var sel = document.getElementById('bulkScope');
    var fld = document.getElementById('bulkEmailsField');
    if (!sel || !fld) return;
    function sync(){ fld.style.display = sel.value === 'selected' ? '' : 'none'; }
    sel.addEventListener('change', sync); sync();
})();
</script>

<!-- ══════════════ 群发历史 ══════════════ -->
<?php
$massRows = array();
$res = mysqli_query($connect, "select * from `xm_massmail` order by `id` desc limit 10");
while ($res && ($r = mysqli_fetch_assoc($res))) { $massRows[] = $r; }
if (!empty($massRows)):
?>
<div class="adm-card">
    <div class="adm-card-head">
        <h2>群发历史</h2>
        <span class="adm-tip">最近 10 条，来自 xm_massmail 表</span>
    </div>
    <div class="adm-card-body adm-card-body--flush">
        <div class="adm-table-wrap">
            <table class="adm-table">
                <tr><th>标题</th><th>对象</th><th>人数</th><th>成功</th><th>失败</th><th>时间</th></tr>
                <?php foreach ($massRows as $m): ?>
                <tr>
                    <td><?php echo adm_h(xm_cut($m['subject'], 40)); ?></td>
                    <td><?php echo adm_h($m['scope'] === 'all' ? '全部用户' : '指定邮箱'); ?></td>
                    <td><?php echo (int)$m['receivers']; ?></td>
                    <td><?php echo adm_badge((int)$m['ok_count'], 'ok'); ?></td>
                    <td><?php echo (int)$m['fail_count'] > 0 ? adm_badge((int)$m['fail_count'], 'err') : '0'; ?></td>
                    <td><?php echo adm_h($m['created_at']); ?></td>
                </tr>
                <?php endforeach; ?>
            </table>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- ══════════════ 最近发信记录 ══════════════ -->
<div class="adm-card">
    <div class="adm-card-head">
        <h2>最近验证码记录</h2>
        <span class="adm-tip">最近 10 条，来自 xm_email_code 表</span>
    </div>
    <div class="adm-card-body adm-card-body--flush">
        <?php if (empty($codeList)): ?>
            <div class="adm-empty"><i>✉️</i>还没有发送记录</div>
        <?php else: ?>
            <div class="adm-table-wrap">
                <table class="adm-table">
                    <tr>
                        <th>邮箱</th>
                        <th style="width:100px">用途</th>
                        <th style="width:130px">来源 IP</th>
                        <th style="width:110px">状态</th>
                        <th style="width:160px">发送时间</th>
                        <th style="width:160px">过期时间</th>
                    </tr>
                    <?php foreach ($codeList as $c): ?>
                        <tr>
                            <td><?php echo adm_h($c['email']); ?></td>
                            <td><?php echo adm_h(isset($purposeMap[$c['purpose']]) ? $purposeMap[$c['purpose']] : $c['purpose']); ?></td>
                            <td><code><?php echo adm_h($c['ip']); ?></code></td>
                            <td>
                                <?php if ((int)$c['used'] === 1): ?>
                                    <?php echo adm_badge('已使用', 'gray'); ?>
                                <?php elseif (strtotime($c['expire_at']) < time()): ?>
                                    <?php echo adm_badge('已过期', 'warn'); ?>
                                <?php else: ?>
                                    <?php echo adm_badge('待使用', 'ok'); ?>
                                <?php endif; ?>
                                <?php if ((int)$c['attempts'] > 0): ?>
                                    <span class="adm-hint">错 <?php echo (int)$c['attempts']; ?> 次</span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo adm_h($c['created_at']); ?></td>
                            <td><?php echo adm_h($c['expire_at']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php if ($logTail !== ''): ?>
<!-- ══════════════ 调试日志 ══════════════ -->
<div class="adm-card">
    <div class="adm-card-head">
        <h2>调试日志（storage/mail.log）</h2>
        <span class="adm-tip">debug=true 时记录，最近 40 行</span>
    </div>
    <div class="adm-card-body">
        <pre style="max-height:320px;overflow:auto;background:#0F1720;color:#C7D3DF;padding:14px;border-radius:10px;font-size:12px;line-height:1.6"><?php echo adm_h($logTail); ?></pre>
    </div>
</div>
<?php endif; ?>

<?php adm_page_end(); ?>
