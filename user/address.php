<?php

/**
 * ============================================================================
 *  版权所有 (c) amulet365
 *  联系邮箱：706306221@qq.com
 *  未经授权，不得复制、传播或用于商业用途。
 * ============================================================================
 *  user/address.php —— 收货地址管理（最多 5 个，可设默认）
 * ----------------------------------------------------------------------------
 *  用户填写的收货地址在下单时选用，订单会生成地址快照，
 *  以后改地址不影响历史订单显示。
 * ============================================================================
 */
require_once __DIR__ . '/../inc/bootstrap.php';
UserRepository::startSession();

$user = UserRepository::currentUser();
if (!$user) {
    header('Location: login.php?back=address.php');
    exit;
}
$uid = (int)$user['id'];

$msg = ''; $ok = false;

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!xm_csrf_check()) {
        $msg = '页面已过期，请刷新后重试（安全校验未通过）';
    } else {
        $action = $_POST['action'] ?? '';
        if ($action === 'add') {
            list($ok, $ret) = AddressRepository::add($uid, $_POST);
            $msg = $ok ? '收货地址已添加' : $ret;
        } elseif ($action === 'edit') {
            list($ok, $ret) = AddressRepository::update($uid, (int)($_POST['id'] ?? 0), $_POST);
            $msg = $ok ? $ret : $ret;
        } elseif ($action === 'delete') {
            list($ok, $ret) = AddressRepository::remove($uid, (int)($_POST['id'] ?? 0));
            $msg = $ok ? $ret : $ret;
        } elseif ($action === 'default') {
            list($ok, $ret) = AddressRepository::setDefault($uid, (int)($_POST['id'] ?? 0));
            $msg = $ok ? $ret : $ret;
        }
    }
}

$list = AddressRepository::listOf($uid);
$canAdd = count($list) < AddressRepository::MAX;

/* 编辑目标 */
$editId = (int)($_GET['edit'] ?? 0);
$edit = $editId > 0 ? AddressRepository::get($uid, $editId) : null;

?>
<link href="../css/index.css" rel="stylesheet" type="text/css" />
<link href="../css/user.css" rel="stylesheet" type="text/css" />
<link href="../css/user-center.css" rel="stylesheet" type="text/css" />
<?php $xm_prefix = '../'; xm_render_header(CategoryRepository::fetchMenuTree()); ?>

<div class="uc-wrap">
    <?php
    $ucUser = $user;
    $ucTab = 'address';
    include __DIR__ . '/_side.php';
    ?>
    <main class="uc-main">
        <h2>收货地址</h2>
        <?php if ($msg !== ''): ?>
            <div class="uc-msg <?php echo $ok ? 'uc-msg--ok' : 'uc-msg--err'; ?>"><?php echo xm_text($msg); ?></div>
        <?php endif; ?>

        <div class="uc-form">
            <p class="adm-hint" style="margin:0 0 16px">
                最多可保存 <b><?php echo AddressRepository::MAX; ?></b> 个收货地址（当前 <?php echo count($list); ?> 个）。
                下单时选用其一，订单会记录该地址，方便发货。
            </p>

            <!-- 地址列表 -->
            <?php if (empty($list)): ?>
                <div class="adm-empty" style="padding:26px"><i>📍</i>还没有收货地址，请在下面添加一个</div>
            <?php else: foreach ($list as $a): ?>
                <div class="addr-card">
                    <div class="addr-card-main">
                        <p class="addr-line1">
                            <b><?php echo xm_text($a['receiver']); ?></b>
                            <span><?php echo xm_text($a['phone']); ?></span>
                            <?php if ((int)$a['is_default'] === 1): ?>
                                <span class="addr-default">默认</span>
                            <?php endif; ?>
                        </p>
                        <p class="addr-line2"><?php echo xm_text($a['region'] . ' ' . $a['detail']); ?></p>
                    </div>
                    <div class="addr-card-ops">
                        <?php if ((int)$a['is_default'] !== 1): ?>
                        <form method="post" style="display:inline">
                            <?php echo xm_csrf_field(); ?>
                            <input type="hidden" name="action" value="default">
                            <input type="hidden" name="id" value="<?php echo (int)$a['id']; ?>">
                            <button type="submit" class="addr-op">设为默认</button>
                        </form>
                        <?php endif; ?>
                        <a class="addr-op" href="address.php?edit=<?php echo (int)$a['id']; ?>">编辑</a>
                        <form method="post" style="display:inline" onsubmit="return confirm('确定删除这个地址？');">
                            <?php echo xm_csrf_field(); ?>
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?php echo (int)$a['id']; ?>">
                            <button type="submit" class="addr-op addr-op--del">删除</button>
                        </form>
                    </div>
                </div>
            <?php endforeach; endif; ?>

            <!-- 添加 / 编辑表单 -->
            <?php if ($canAdd || $edit): ?>
            <h3 class="uc-block-title" style="margin-top:22px"><?php echo $edit ? '编辑收货地址' : '新增收货地址'; ?></h3>
            <form method="post" class="addr-form">
                <?php echo xm_csrf_field(); ?>
                <input type="hidden" name="action" value="<?php echo $edit ? 'edit' : 'add'; ?>">
                <?php if ($edit): ?><input type="hidden" name="id" value="<?php echo (int)$edit['id']; ?>"><?php endif; ?>
                <div class="user-field">
                    <label>收货人</label>
                    <input type="text" name="receiver" required maxlength="40" value="<?php echo xm_text($edit['receiver'] ?? ''); ?>" placeholder="请输入收货人姓名">
                </div>
                <div class="user-field">
                    <label>联系电话</label>
                    <input type="text" name="phone" required maxlength="30" value="<?php echo xm_text($edit['phone'] ?? ''); ?>" placeholder="请输入手机号或座机">
                </div>
                <div class="user-field">
                    <label>省 / 市 / 区</label>
                    <input type="text" name="region" required maxlength="120" value="<?php echo xm_text($edit['region'] ?? ''); ?>" placeholder="如：陕西省西安市雁塔区">
                </div>
                <div class="user-field">
                    <label>详细地址</label>
                    <input type="text" name="detail" required maxlength="255" value="<?php echo xm_text($edit['detail'] ?? ''); ?>" placeholder="街道、门牌号、小区楼栋等">
                </div>
                <label class="addr-default-check">
                    <input type="checkbox" name="is_default" value="1" <?php echo (($edit['is_default'] ?? 0) == 1) ? 'checked' : ''; ?>>
                    设为默认收货地址
                </label>
                <button type="submit" class="user-btn" style="max-width:200px"><?php echo $edit ? '保存修改' : '添加地址'; ?></button>
                <?php if ($edit): ?><a class="addr-op" href="address.php" style="margin-left:12px">取消编辑</a><?php endif; ?>
            </form>
            <?php elseif (!$canAdd): ?>
                <p class="adm-hint">已达到 <?php echo AddressRepository::MAX; ?> 个地址上限，如需添加请先删除一个。</p>
            <?php endif; ?>
        </div>
    </main>
</div>

<style>
.addr-card{display:flex;gap:14px;justify-content:space-between;align-items:flex-start;padding:14px 16px;border:1px solid #E2E8F0;border-radius:12px;margin-bottom:10px;background:#fff;flex-wrap:wrap}
.addr-card-main{flex:1 1 260px}
.addr-line1{margin:0 0 6px;font-size:15px;color:#1E2A3A}
.addr-line1 span{color:#5A6B7B;margin-left:10px;font-weight:400}
.addr-line1 .addr-default{background:#FFF0E8;color:#FF5000;font-size:12px;padding:2px 8px;border-radius:6px;margin-left:10px}
.addr-line2{margin:0;font-size:13px;color:#6B7A8A;line-height:1.6}
.addr-card-ops{display:flex;gap:8px;align-items:center;flex-shrink:0}
.addr-op{font-size:13px;color:#2F6CC8;background:none;border:none;cursor:pointer;text-decoration:none;padding:4px 6px}
.addr-op:hover{text-decoration:underline}
.addr-op--del{color:#D64541}
.addr-form .user-field{margin-bottom:12px}
.addr-default-check{display:inline-flex;align-items:center;gap:6px;font-size:14px;color:#4A5A6A;margin:4px 0 14px;cursor:pointer}
</style>
<?php xm_render_footer(); ?>
<script src="../js/index.js"></script>
