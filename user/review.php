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
 *  user/review.php —— 写评价（一单一评）
 * ----------------------------------------------------------------------------
 *  入口：user/index.php「已购买/已发货」订单里的「评价」按钮
 *        ?order=订单id（必须是本人、已付款或已发货、未评价过）
 *  提交：星级 1~5 + 文字（或晒图，最多 3 张，单张 4MB 内）
 *  成功后跳回「已购买」列表。
 * ============================================================================
 */
require_once __DIR__ . '/../inc/bootstrap.php';
UserRepository::startSession();

$user = UserRepository::currentUser();
if (!$user) {
    header('Location: login.php?back=' . urlencode('review.php?' . ($_SERVER['QUERY_STRING'] ?? '')));
    exit;
}
$uid = (int)$user['id'];

$msg = ''; $msgType = 'ok';

/**
 * 评价晒图上传（用户端）。校验与后台 adm_upload_image 同一套：
 * 后缀白名单 + getimagesize 真图校验 + 4MB 上限 + 随机文件名。
 * 保存到站点根 img/review/（目录 .htaccess 禁止执行脚本）。
 * @return array [成功时的相对路径 review/xxx.jpg 或 '', 错误信息]
 */
function xm_review_upload($field)
{
    if (!isset($_FILES[$field]) || !is_array($_FILES[$field])) {
        return array('', '');
    }
    $f = $_FILES[$field];
    if ($f['error'] === UPLOAD_ERR_NO_FILE) {
        return array('', '');
    }
    if ($f['error'] !== UPLOAD_ERR_OK) {
        return array('', '图片上传失败（错误码 ' . (int)$f['error'] . '），可能是文件超过服务器限制');
    }
    if ($f['size'] <= 0 || $f['size'] > 4 * 1024 * 1024) {
        return array('', '每张图片必须在 4MB 以内');
    }
    $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, array('jpg', 'jpeg', 'png', 'gif', 'webp'), true)) {
        return array('', '只支持 jpg / jpeg / png / gif / webp 格式');
    }
    $info = @getimagesize($f['tmp_name']);
    if ($info === false) {
        return array('', '该文件不是有效图片，已拒绝上传');
    }
    $dir = XM_ROOT . '/img/review/';
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
        return array('', '晒图目录创建失败，请联系管理员');
    }
    $name = date('ymd') . substr(bin2hex(random_bytes(8)), 0, 16) . '.' . $ext;
    if (!@move_uploaded_file($f['tmp_name'], $dir . $name)) {
        return array('', '图片保存失败，请稍后重试');
    }
    @chmod($dir . $name, 0644);
    return array('review/' . $name, '');
}

/* ---------------------------------------------------------------------------
 * 一、提交评价
 * ------------------------------------------------------------------------- */
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!xm_csrf_check()) {
        $msg = '页面已过期，请刷新后重试（安全校验未通过）';
        $msgType = 'err';
    } else {
        $orderId = xm_int($_POST['order_id'] ?? 0, 0);

        /* 校验订单归属与状态（页面下方展示也用它） */
        global $connect;
        $stmt = mysqli_prepare($connect,
            "select o.*,g.`new_code`,g.`title` as g_title,g.`new_showpic`
             from `xm_order` o left join `xie_content` g on g.`id`=o.`goods_id`
             where o.`id`=? and o.`user_id`=? limit 1");
        $stmt->bind_param('ii', $orderId, $uid);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $order = mysqli_fetch_assoc($res);
        mysqli_stmt_close($stmt);

        if (!$order || !in_array($order['status'], array('paid', 'shipped'), true)) {
            $msg = '订单不存在或未付款，无法评价';
            $msgType = 'err';
        } elseif (ReviewRepository::hasReviewed($orderId)) {
            $msg = '该订单已评价过，无需重复评价';
            $msgType = 'err';
        } else {
            /* 上传晒图（最多 3 张，失败立即中止并提示） */
            $imgs = array(); $upErr = '';
            for ($i = 1; $i <= 3; $i++) {
                list($f, $err) = xm_review_upload('img' . $i);
                if ($err !== '') { $upErr = $err; break; }
                if ($f !== '') { $imgs[] = $f; }
            }

            if ($upErr !== '') {
                /* 已传成功的图片删掉，避免留垃圾文件 */
                foreach ($imgs as $f) { @unlink(XM_ROOT . '/img/' . $f); }
                $msg = $upErr; $msgType = 'err';
            } else {
                list($ok, $m) = ReviewRepository::create(
                    $uid, $orderId, xm_int($_POST['star'] ?? 5, 5),
                    (string)($_POST['content'] ?? ''), $imgs
                );
                if ($ok) {
                    header('Location: index.php?tab=bought&reviewed=1');
                    exit;
                }
                foreach ($imgs as $f) { @unlink(XM_ROOT . '/img/' . $f); }
                $msg = $m; $msgType = 'err';
            }
        }
    }
}

/* ---------------------------------------------------------------------------
 * 二、页面数据（GET / POST 失败回显都用 ?order=；?goods= 自动选可评订单）
 * ------------------------------------------------------------------------- */
$orderId = xm_int($_GET['order'] ?? $_POST['order_id'] ?? 0, 0);
$order = null;
if ($orderId <= 0 && isset($_GET['goods']) && trim((string)$_GET['goods']) !== '') {
    /* 从商品详情页点「写评价」过来：自动找该商品最近一笔可评订单 */
    $goodsCode = trim((string)$_GET['goods']);
    $g = GoodsRepository::fetchByCode($goodsCode);
    if ($g) {
        $orderId = (int)(ReviewRepository::latestReviewableOrder($uid, (int)$g['id']) ?: 0);
    }
}
if ($orderId > 0) {
    $stmt = mysqli_prepare($connect,
        "select o.*,g.`new_code`,g.`title` as g_title,g.`new_showpic`,g.`xm_price`
         from `xm_order` o left join `xie_content` g on g.`id`=o.`goods_id`
         where o.`id`=? and o.`user_id`=? limit 1");
    $stmt->bind_param('ii', $orderId, $uid);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $order = mysqli_fetch_assoc($res);
    mysqli_stmt_close($stmt);
}
$canReview = $order && in_array($order['status'], array('paid', 'shipped'), true)
          && !ReviewRepository::hasReviewed((int)$order['id']);

$avatarUrl = UserRepository::avatarUrl($user, '../');
$ucUser = $user; $ucTab = 'bought';
$ucBadges = array(
    'fav'  => count(UserRepository::favoriteIds($uid)),
    'chat' => ChatRepository::userUnreadCount($uid),
    'gift' => RedPacketRepository::userAvailableCount($uid),
);
?>
<link href="../css/index.css" rel="stylesheet" type="text/css" />
<link href="../css/user.css" rel="stylesheet" type="text/css" />
<link href="../css/user-center.css" rel="stylesheet" type="text/css" />
<?php $xm_prefix = '../'; xm_render_header(CategoryRepository::fetchMenuTree()); ?>

<div class="uc-wrap">
    <?php require __DIR__ . '/_side.php'; ?>

    <main class="uc-main">
        <h2>写评价<small>订单 <?php echo $order ? xm_text($order['order_no']) : '—'; ?></small></h2>

        <?php if ($msg !== ''): ?>
            <div class="uc-msg <?php echo $msgType === 'ok' ? 'uc-msg--ok' : 'uc-msg--err'; ?>"><?php echo xm_text($msg); ?></div>
        <?php endif; ?>

        <?php if (!$order): ?>
            <div class="uc-empty"><i>🧾</i>没有找到可评价的订单（付款后才能评价，且一单只能评一次），
                <a href="index.php?tab=bought" style="color:#FF5000">返回我的订单</a></div>
        <?php elseif (!$canReview): ?>
            <div class="uc-empty"><i>✍️</i>该订单无法评价（未付款或已评价过），
                <a href="index.php?tab=bought" style="color:#FF5000">返回我的订单</a></div>
        <?php else: ?>
            <!-- 订单信息条 -->
            <div class="rv-order">
                <?php if (!empty($order['new_code'])): ?>
                    <a href="../goods.php?code=<?php echo urlencode((string)$order['new_code']); ?>">
                        <img class="rv-order-img" src="<?php echo xm_image_url((string)$order['new_showpic']); ?>" alt="" />
                    </a>
                <?php endif; ?>
                <div class="rv-order-info">
                    <p class="rv-order-name"><?php echo xm_text($order['g_title'] !== '' ? $order['g_title'] : $order['goods_title']); ?></p>
                    <p class="rv-order-meta">
                        <?php echo xm_text(number_format((float)$order['amount'], 2)); ?> <?php echo $order['pay_type'] === 'coin' ? '金币' : '元'; ?>
                        · <?php echo $order['status'] === 'shipped' ? '已发货' : '已付款'; ?>
                        · 下单于 <?php echo xm_text($order['created_at']); ?>
                    </p>
                </div>
            </div>

            <form method="post" action="review.php" enctype="multipart/form-data" class="rv-form" id="rvForm">
                <?php echo xm_csrf_field(); ?>
                <input type="hidden" name="order_id" value="<?php echo (int)$order['id']; ?>" />

                <div class="rv-block">
                    <label class="rv-label">商品评分</label>
                    <div class="rv-stars" id="rvStars">
                        <?php for ($i = 1; $i <= 5; $i++): ?>
                            <span class="rv-star<?php echo $i <= 5 ? ' is-on' : ''; ?>" data-v="<?php echo $i; ?>" title="<?php echo xm_text(array(1=>'差评',2=>'不满意',3=>'一般',4=>'满意',5=>'超棒')[$i]); ?>">★</span>
                        <?php endfor; ?>
                        <em id="rvStarText">超棒</em>
                    </div>
                    <input type="hidden" name="star" id="rvStarInput" value="5" />
                </div>

                <div class="rv-block">
                    <label class="rv-label" for="rvContent">评价内容</label>
                    <textarea name="content" id="rvContent" class="rv-textarea" maxlength="500" rows="5"
                              placeholder="质量怎么样？物流快不快？写下来帮到更多买家吧（5~500 字，可只晒图不写字）"></textarea>
                    <p class="rv-count"><span id="rvCount">0</span>/500</p>
                </div>

                <div class="rv-block">
                    <label class="rv-label">晒图（可选，最多 3 张）</label>
                    <div class="rv-uploads">
                        <?php for ($i = 1; $i <= 3; $i++): ?>
                            <label class="rv-upload">
                                <input type="file" name="img<?php echo $i; ?>" accept="image/*" hidden />
                                <span class="rv-upload-plus">＋</span>
                                <span class="rv-upload-tip">添加图片</span>
                                <img class="rv-upload-preview" alt="" hidden />
                                <button type="button" class="rv-upload-del" hidden>×</button>
                            </label>
                        <?php endfor; ?>
                    </div>
                    <p class="rv-upload-note">支持 jpg / png / gif / webp，单张不超过 4MB</p>
                </div>

                <div class="rv-actions">
                    <button type="submit" class="user-btn">提交评价</button>
                    <a class="rv-cancel" href="index.php?tab=bought">先不评了</a>
                </div>
            </form>
        <?php endif; ?>
    </main>
</div>

<script>
/* 星级选择 + 字数统计 + 晒图本地预览 */
(function () {
    var stars = document.querySelectorAll('#rvStars .rv-star');
    var input = document.getElementById('rvStarInput');
    var text  = document.getElementById('rvStarText');
    var names = {1:'差评', 2:'不满意', 3:'一般', 4:'满意', 5:'超棒'};
    var cur = 5;

    stars.forEach(function (s) {
        s.addEventListener('click', function () {
            cur = parseInt(s.dataset.v, 10) || 5;
            input.value = cur;
            text.textContent = names[cur];
            stars.forEach(function (x) {
                x.classList.toggle('is-on', parseInt(x.dataset.v, 10) <= cur);
            });
        });
    });

    var ta = document.getElementById('rvContent');
    var cnt = document.getElementById('rvCount');
    if (ta && cnt) {
        ta.addEventListener('input', function () { cnt.textContent = ta.value.length; });
    }

    document.querySelectorAll('.rv-upload').forEach(function (box) {
        var file = box.querySelector('input[type=file]');
        var pre  = box.querySelector('.rv-upload-preview');
        var del  = box.querySelector('.rv-upload-del');
        var plus = box.querySelector('.rv-upload-plus');
        var tip  = box.querySelector('.rv-upload-tip');
        if (!file) return;

        file.addEventListener('change', function () {
            if (!file.files || !file.files[0]) return;
            var f = file.files[0];
            if (f.size > 4 * 1024 * 1024) { alert('这张图超过 4MB，请压缩后再传'); file.value = ''; return; }
            var url = URL.createObjectURL(f);
            pre.src = url; pre.hidden = false; del.hidden = false;
            plus.style.display = 'none'; tip.style.display = 'none';
        });
        del.addEventListener('click', function () {
            file.value = ''; pre.hidden = true; del.hidden = true;
            plus.style.display = ''; tip.style.display = '';
        });
    });
})();
</script>
<?php xm_render_footer(); ?>
<script src="../js/index.js"></script>
