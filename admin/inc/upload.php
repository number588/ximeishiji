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
 *  admin/inc/upload.php —— 后台图片上传（商品主图用）
 * ----------------------------------------------------------------------------
 *  安全措施：
 *    1. 只允许 jpg / jpeg / png / gif / webp 五种后缀；
 *    2. 用 getimagesize() 二次确认「真的是图片」，防止把 PHP 脚本改成 .jpg 上传；
 *    3. 单文件最大 4MB；
 *    4. 文件名重新随机生成（不沿用用户上传的名字，杜绝目录穿越 / 覆盖）；
 *    5. 上传目录必须是站点根下的 img/（不存在则尝试创建）。
 *
 *  返回：array($fileName, $errorMessage)
 *    $fileName 成功时返回「只含文件名」的字符串（与数据库 new_showpic 字段一致，
 *    前台会用 inc/config.php 的 img_dir 拼成 img/xxx.jpg）
 * ============================================================================
 */

if (!defined('XM_INC')) {
    exit('Access Denied');
}

/**
 * 处理一个上传字段。
 *
 * @param  string $field    表单字段名，如 'image'
 * @param  bool   $allowIco 是否允许 .ico（站点图标用；商品图不需要）
 * @return array             array(文件名, 错误信息)
 */
function adm_upload_image($field = 'image', $allowIco = false)
{
    if (!isset($_FILES[$field]) || !is_array($_FILES[$field])) {
        return array('', '');
    }

    $f = $_FILES[$field];

    /* 用户没选文件（上传表单为空）时不算错误 */
    if ($f['error'] === UPLOAD_ERR_NO_FILE) {
        return array('', '');
    }
    if ($f['error'] !== UPLOAD_ERR_OK) {
        return array('', '图片上传失败（错误码 ' . (int)$f['error'] . '），可能是文件超过服务器限制');
    }
    if ($f['size'] <= 0 || $f['size'] > 4 * 1024 * 1024) {
        return array('', '图片大小必须在 4MB 以内');
    }

    $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
    $allowed = array('jpg', 'jpeg', 'png', 'gif', 'webp');
    if ($allowIco) {
        $allowed[] = 'ico';
    }
    if (!in_array($ext, $allowed, true)) {
        return array('', '只支持 ' . implode(' / ', $allowed) . ' 格式');
    }

    /* 二次校验：真实图片才放行（防止伪造后缀） */
    $info = @getimagesize($f['tmp_name']);
    if ($info === false) {
        return array('', '该文件不是有效图片，已拒绝上传');
    }

    $dir = XM_ROOT . '/img/';
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
        return array('', '图片目录 img/ 不存在且创建失败，请检查目录权限');
    }

    /* 随机文件名：日期 + 16 位随机串，避免重名覆盖 */
    $name = date('ymd') . substr(bin2hex(random_bytes(8)), 0, 16) . '.' . $ext;
    $dest = $dir . $name;

    if (!@move_uploaded_file($f['tmp_name'], $dest)) {
        return array('', '图片保存失败，请检查 img/ 目录写入权限');
    }
    @chmod($dest, 0644);

    return array($name, '');
}

/**
 * 批量处理多图上传字段（表单字段名 images[]，最多 $max 张）。
 * 复用 adm_upload_image() 的全部安全检查（后缀白名单 / 真实图片 / 4MB / 随机名）。
 *
 * @param  string $field  表单字段名（默认 images）
 * @param  int    $max    最多接收几张
 * @return array           array(文件名数组, 错误信息)
 */
function adm_upload_images($field = 'images', $max = 10)
{
    $names = array();
    $errors = array();

    if (!isset($_FILES[$field]) || !is_array($_FILES[$field]['name'])) {
        return array($names, '');
    }

    $count = count($_FILES[$field]['name']);
    for ($i = 0; $i < $count; $i++) {
        /* 用户没选这一格就跳过 */
        if (!isset($_FILES[$field]['name'][$i]) || $_FILES[$field]['name'][$i] === '') {
            continue;
        }
        if (count($names) >= $max) {
            $errors[] = '最多上传 ' . $max . ' 张图片，多余的已忽略';
            break;
        }
        /* 把单格 $_FILES 拆出来喂给原来的单文件上传函数 */
        $single = array(
            'name'     => $_FILES[$field]['name'][$i],
            'type'     => isset($_FILES[$field]['type'][$i]) ? $_FILES[$field]['type'][$i] : '',
            'tmp_name' => $_FILES[$field]['tmp_name'][$i],
            'error'    => $_FILES[$field]['error'][$i],
            'size'     => $_FILES[$field]['size'][$i],
        );
        $_FILES['__single_tmp'] = $single;
        list($name, $err) = adm_upload_image('__single_tmp');
        unset($_FILES['__single_tmp']);
        if ($err !== '') {
            $errors[] = $err;
        } elseif ($name !== '') {
            $names[] = $name;
        }
    }
    return array($names, implode('；', $errors));
}
