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
 *  user/ajax_favorite.php —— 收藏切换接口（POST）
 * ----------------------------------------------------------------------------
 *  入参：goods_id
 *  逻辑：未登录返回 need_login；已登录切换收藏状态
 *  返回：JSON {ok, fav(bool 当前是否已收藏), msg}
 * ============================================================================
 */
require_once __DIR__ . '/../inc/bootstrap.php';

while (ob_get_level() > 0) {
    ob_end_clean();
}
header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    echo json_encode(array('ok' => false, 'msg' => '请求方式错误'));
    exit;
}

/* CSRF 校验：收藏/取消收藏会改数据，必须带本站令牌（页面里的 <meta name="xm-csrf">） */
if (!xm_csrf_check()) {
    echo json_encode(array('ok' => false, 'msg' => '安全校验已过期，请刷新页面后重试', 'csrf_fail' => 1));
    exit;
}

UserRepository::startSession();
$user = UserRepository::currentUser();
if (!$user) {
    echo json_encode(array('ok' => false, 'need_login' => 1, 'msg' => '请先登录'));
    exit;
}

$goodsId = xm_int($_POST['goods_id'] ?? 0, 0);
if ($goodsId <= 0) {
    echo json_encode(array('ok' => false, 'msg' => '参数错误'));
    exit;
}

list($ok, $fav) = UserRepository::toggleFavorite((int)$user['id'], $goodsId);
echo json_encode(array(
    'ok'  => $ok,
    'fav' => $fav,
    'msg' => $ok ? ($fav ? '已加入收藏' : '已取消收藏') : '操作失败',
));
