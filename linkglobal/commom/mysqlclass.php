<?php

/**
 * ============================================================================
 *  版权所有 (c) amulet365
 *  联系邮箱：706306221@qq.com
 *  未经授权，不得复制、传播或用于商业用途。
 * ============================================================================
 */
/* ============================================================================
 * linkglobal/commom/mysqlclass.php —— 数据库连接（全站唯一的 $connect）
 * ----------------------------------------------------------------------------
 * 2026-10-29 改造：
 *   1. 账号密码改从 linkglobal/configs/db.config.php 读取（安装向导自动生成）；
 *      该文件不存在时回落到下面写死的默认值（保留旧版行为，方便救急）。
 *   2. 连接失败不再把 mysqli_connect_error() 的原始报错直接打印给访客
 *      （原始报错可能暴露数据库地址/账号），改为：写日志 + 显示友好提示。
 *   3. 删掉了没人调用的 encryptDecrypt()（用到的 mcrypt_* 扩展在 PHP 7.2
 *      之后已被移除，谁调用谁 fatal）。
 * ========================================================================== */

/* ---- 读配置 ---- */
/* 【用户安装版】默认值为空，强制通过 install/ 安装向导填写，避免沿用任何测试库。 */
$dbCfg = array(
    'host'    => 'localhost',
    'port'    => 3306,
    'user'    => '',
    'pass'    => '',
    'name'    => '',
    'charset' => 'utf8mb4',
);
$dbCfgFile = dirname(__DIR__) . '/configs/db.config.php';
if (is_file($dbCfgFile)) {
    $userDbCfg = include $dbCfgFile;
    if (is_array($userDbCfg)) {
        foreach ($userDbCfg as $k => $v) {
            if (array_key_exists($k, $dbCfg) && $v !== '' && $v !== null) {
                $dbCfg[$k] = $v;
            }
        }
    }
}

/* ---- 连接 ---- */
/* PHP 8.1+ 的 mysqli 默认开异常模式，连不上会抛 mysqli_sql_exception（未捕获 = 白屏 500），
   这里兜住，统一走下面的友好提示。查询仍保持异常模式不变。 */
try {
    $connect    = mysqli_connect($dbCfg['host'], $dbCfg['user'], $dbCfg['pass'], $dbCfg['name'], (int)$dbCfg['port']);
    $connectErr = '';
} catch (Throwable $e) {
    $connect    = false;
    $connectErr = $e->getMessage();
}

if (!$connect || mysqli_connect_errno()) {
    /* 错误详情只写日志（站点根 storage/ 目录），不展示给访客 */
    $errMsg  = $connectErr !== '' ? $connectErr : mysqli_connect_error();
    $errLine = date('[Y-m-d H:i:s] ') . 'MySQL 连接失败: ' . $errMsg . "\n";
    @file_put_contents(dirname(__DIR__, 2) . '/storage/db_error.log', $errLine, FILE_APPEND);

    /* 还没装过（有 install/ 但没有 installed.lock）→ 直接引导去安装向导，而不是甩一句“维护中” */
    $root = dirname(__DIR__, 2);
    if (is_dir($root . '/install') && !is_file($root . '/install/installed.lock')) {
        http_response_code(503);
        header('Content-Type: text/html; charset=utf-8');
        die('<!doctype html><meta charset="utf-8"><title>站点尚未安装</title>'
          . '<div style="max-width:560px;margin:80px auto;font:15px/1.8 -apple-system,Segoe UI,微软雅黑,sans-serif;color:#1e2a3a">'
          . '<h1 style="font-size:20px">站点还没有安装</h1>'
          . '<p>数据库里没有本站的数据表，先跑一遍安装向导即可。</p>'
          . '<p><a href="install/" style="display:inline-block;padding:10px 20px;background:#ff5000;color:#fff;border-radius:8px;text-decoration:none">'
          . '前往安装向导 →</a></p>'
          . '<p style="color:#8a99a8;font-size:13px">已经装过的话，请检查 <code>linkglobal/configs/db.config.php</code> 里的数据库名/账号是否正确。</p>'
          . '</div>');
    }

    http_response_code(503);
    die('网站维护中：数据库暂时无法连接，请稍后再试。（详情见 storage/db_error.log）');
}

/* ---- 字符集 ---- */
mysqli_set_charset($connect, $dbCfg['charset']);
