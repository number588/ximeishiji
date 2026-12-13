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
 *  user/avatar.php —— 头像选择（男 25 / 女 25，共 50 个）
 * ----------------------------------------------------------------------------
 *  ?first=1  首次注册引导模式（顶部显示提示）
 *  单选 → 保存 → 更新 session 数据并回用户后台
 * ============================================================================
 */
require_once __DIR__ . '/../inc/bootstrap.php';
UserRepository::startSession();

$user = UserRepository::currentUser();
if (!$user) {
    header('Location: login.php?back=avatar.php');
    exit;
}

$first = isset($_GET['first']);
$msg = ''; $ok = false;

/* 保存选择 */
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && !empty($_POST['avatar'])) {
    /* CSRF：换头像会改资料，必须带本站令牌 */
    if (!xm_csrf_check()) {
        $msg = '页面已过期，请刷新后重试（安全校验未通过）';
    } else {
        list($ok, $ret) = UserRepository::updateAvatar((int)$user['id'], $_POST['avatar']);
        $msg = $ok ? '头像已更新' : $ret;
        if ($ok) {
            $user = UserRepository::currentUser();
            if ($first) {
                header('Location: index.php?tab=account');
                exit;
            }
        }
    }
}

$sexTab = $_GET['sex'] ?? ($user['sex'] === '女' ? 'f' : 'm');
if (!in_array($sexTab, array('m', 'f'), true)) {
    $sexTab = 'm';
}
?>
<link href="../css/index.css" rel="stylesheet" type="text/css" />
<link href="../css/user.css" rel="stylesheet" type="text/css" />
<link href="../css/user-center.css" rel="stylesheet" type="text/css" />
<?php $xm_prefix = '../'; xm_render_header(CategoryRepository::fetchMenuTree()); ?>

<div class="uc-wrap">
    <aside class="uc-side">
        <div class="uc-side-head">
            <img src="<?php echo UserRepository::avatarUrl($user, '../'); ?>" alt="头像" />
            <strong><?php echo xm_text($user['nickname']); ?></strong>
            <span><?php echo xm_text($user['username']); ?></span>
        </div>
        <ul class="uc-nav">
            <li><a href="index.php">← 返回用户后台</a></li>
        </ul>
    </aside>

    <main class="uc-main">
        <h2>选择头像<small>男 25 款 · 女 25 款，点击单选后保存</small></h2>

        <?php if ($first): ?>
            <div class="uc-msg uc-msg--ok">🎉 欢迎加入西美市集！先挑一个喜欢的头像吧。</div>
        <?php elseif ($msg !== ''): ?>
            <div class="uc-msg <?php echo $ok ? 'uc-msg--ok' : 'uc-msg--err'; ?>"><?php echo xm_text($msg); ?></div>
        <?php endif; ?>

        <div class="uc-avatar-current">
            <img src="<?php echo UserRepository::avatarUrl($user, '../'); ?>" alt="当前头像" id="avatarPreview" />
            <p>当前头像</p>
        </div>

        <div class="uc-avatar-tabs">
            <button type="button" class="<?php echo $sexTab === 'm' ? 'is-active' : ''; ?>" data-sex="m">♂ 男性头像</button>
            <button type="button" class="<?php echo $sexTab === 'f' ? 'is-active' : ''; ?>" data-sex="f">♀ 女性头像</button>
        </div>

        <form method="post" id="avatarForm">
            <?php echo xm_csrf_field(); ?>
            <div class="uc-avatar-grid" id="avatarGrid">
                <?php for ($i = 1; $i <= 25; $i++):
                    $n = str_pad((string)$i, 2, '0', STR_PAD_LEFT);
                    $file = $sexTab . $n . '.svg';
                    $checked = ($user['avatar'] === $file) ? ' checked' : ''; ?>
                    <label>
                        <input type="radio" name="avatar" value="<?php echo $file; ?>"<?php echo $checked; ?> />
                        <img src="../assets/avatars/<?php echo $file; ?>" alt="<?php echo $file; ?>" />
                    </label>
                <?php endfor; ?>
            </div>
            <button type="submit" class="user-btn" style="max-width:260px;margin-top:22px">保存头像</button>
        </form>
    </main>
</div>

<script>
/* 性别组切换（重排网格，不刷新页面） */
(function () {
    var tabs = document.querySelectorAll('.uc-avatar-tabs button');
    var grid = document.getElementById('avatarGrid');

    tabs.forEach(function (btn) {
        btn.addEventListener('click', function () {
            tabs.forEach(function (b) { b.classList.remove('is-active'); });
            btn.classList.add('is-active');
            var sex = btn.dataset.sex, html = '';
            for (var i = 1; i <= 25; i++) {
                var n = (i < 10 ? '0' : '') + i, file = sex + n + '.svg';
                html += '<label><input type="radio" name="avatar" value="' + file + '" />'
                      + '<img src="../assets/avatars/' + file + '" alt="' + file + '" /></label>';
            }
            grid.innerHTML = html;
        });
    });

    /* 点击头像即时预览 */
    grid.addEventListener('click', function (e) {
        var img = e.target.closest('label');
        if (img) {
            document.getElementById('avatarPreview').src = img.querySelector('img').src;
        }
    });
})();
</script>
<?php xm_render_footer(); ?>
<script src="../js/index.js"></script>
