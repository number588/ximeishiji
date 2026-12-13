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
 *  admin/editor_upload.php —— 富文本编辑器的图片上传接口
 * ----------------------------------------------------------------------------
 *  谁在调用：admin/inc/editor.php 里的 images_upload_handler（AJAX / XHR）。
 *  返回格式：JSON
 *      成功  {"location":"http://站点/子目录/img/240101ab12cd34ef.jpg"}
 *      失败  {"error":"具体原因，编辑器会直接弹给操作者看"}
 *
 *  安全检查（逐条对应）：
 *    1. 只接受 POST —— GET 请求一律 405，避免被 <img src> 之类顺手触发；
 *    2. 必须已登录后台（AdminAuth::check），否则 401；
 *    3. 必须带正确的 CSRF 令牌（请求头 X-CSRF-Token 或表单字段 _token），
 *       跨站页面伪造的请求会在这里被挡下（403）；
 *    4. 文件本身交给 adm_upload_image() 校验：后缀白名单、
 *       getimagesize() 确认真图片、4MB 上限、服务端随机文件名；
 *    5. 上传目录 img/ 里另有 .htaccess 禁止执行 PHP（见 img/.htaccess）。
 *
 *  ★ 与旧系统的区别：旧 KindEditor 的 upload_json.php 是「裸文件」——
 *    不校验登录、不校验来源、文件名沿用用户上传的名字，谁都能往站点里塞文件。
 * ============================================================================
 */

require_once __DIR__ . '/inc/init.php';
/* 图片校验函数 adm_upload_image() 在这里定义（goods_add / goods 也是各自引入的） */
require_once __DIR__ . '/inc/upload.php';

/* 统一按 JSON 回话（init.php 已先发过 text/html，这里覆盖即可） */
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

/**
 * 输出结果并结束。
 *
 * @param array $data
 * @param int   $status HTTP 状态码
 */
function adm_editor_json(array $data, $status = 200)
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/* ---- 1. 方法 ---- */
if (!isset($_SERVER['REQUEST_METHOD']) || strtoupper($_SERVER['REQUEST_METHOD']) !== 'POST') {
    header('Allow: POST');
    adm_editor_json(array('error' => '该接口只接受 POST 请求'), 405);
}

/* ---- 2. 登录 ---- */
if (!AdminAuth::check()) {
    adm_editor_json(array('error' => '登录状态已失效，请重新登录后台'), 401);
}

/* ---- 3. CSRF ---- */
$token = '';
if (isset($_SERVER['HTTP_X_CSRF_TOKEN'])) {
    $token = (string)$_SERVER['HTTP_X_CSRF_TOKEN'];
} elseif (isset($_POST['_token'])) {
    $token = (string)$_POST['_token'];
}
if (AdminAuth::csrfToken() === '' || $token === '' || !hash_equals(AdminAuth::csrfToken(), $token)) {
    adm_editor_json(array('error' => '页面令牌已过期，请刷新后台页面后重试'), 403);
}

/* ---- 4. 文件 ---- */
if (!isset($_FILES['file']) || !is_array($_FILES['file'])) {
    adm_editor_json(array('error' => '没有收到图片文件'), 400);
}

/* PHP 层面的配置限制（post_max_size / upload_max_filesize）单独给个明白话 */
$err = isset($_FILES['file']['error']) ? (int)$_FILES['file']['error'] : UPLOAD_ERR_NO_FILE;
if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
    adm_editor_json(array('error' => '图片超过服务器允许的大小（php.ini 的 upload_max_filesize），请压缩后再传'), 400);
}

list($fileName, $error) = adm_upload_image('file');

if ($error !== '') {
    adm_editor_json(array('error' => $error), 400);
}
if ($fileName === '') {
    adm_editor_json(array('error' => '图片保存失败，请检查 img/ 目录权限'), 500);
}

/* ---- 5. 成功：返回可直接放进 <img src> 的地址 ---- */
/* 用「站点根 + img/」的绝对地址回给编辑器，编辑器里立刻能看到图；
   保存时 TinyMCE 会按 document_base_url 转回 img/xxx.jpg，再由
   adm_editor_normalize() 兜底，数据库里不会留下 localhost。 */
$location = adm_editor_site_base() . 'img/' . $fileName;

AdminAuth::log('goods', 'editor_upload', '编辑器插图 ' . $fileName);

adm_editor_json(array(
    'success'  => true,
    'location' => $location,
    'file'     => $fileName,
));
