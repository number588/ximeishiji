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
 *  tools/backup.php —— 每日自动备份数据库（命令行脚本）
 * ----------------------------------------------------------------------------
 *  用法（Windows 计划任务 / 手动执行）：
 *    "D:\MAMP\bin\php\php8.3.1\php.exe" "D:\MAMP\htdocs\ximei-self1.0\tools\backup.php"
 *
 *  可选参数：
 *    --keep=30   保留最近多少份（默认 30，超出自动删最旧）
 *
 *  行为：
 *    1. 导出全库为 storage/backups/backup-YYYYmmdd-HHiiss.sql（纯 PHP，不依赖 mysqldump）；
 *    2. 备份成功追加一行日志到 storage/backup.log，失败同样记录（含原因）；
 *    3. 适合挂 Windows 计划任务每天凌晨跑一次（建议 03:30，见操作手册）。
 * ============================================================================
 */

error_reporting(E_ALL & ~E_DEPRECATED);
ini_set('display_errors', '1');

/* 命令行专用：浏览器访问一律拒绝 */
if (PHP_SAPI !== 'cli') {
    header('HTTP/1.1 403 Forbidden');
    exit('CLI only');
}

require dirname(__DIR__) . '/inc/bootstrap.php';

/* 解析 --keep=N */
$keep = BackupRepository::KEEP;
foreach ($_SERVER['argv'] ?? array() as $arg) {
    if (preg_match('/^--keep=(\d+)$/', $arg, $m)) {
        $keep = max(1, (int)$m[1]);
    }
}

$logFile = XM_ROOT . '/storage/backup.log';
$line = '[' . date('Y-m-d H:i:s') . '] ';

list($ok, $fileOrErr, $size) = BackupRepository::dump($keep);

if ($ok) {
    $line .= 'OK ' . $fileOrErr . ' (' . BackupRepository::formatSize($size) . ") 保留 {$keep} 份";
    echo $line . PHP_EOL;
} else {
    $line .= 'FAIL ' . $fileOrErr;
    echo $line . PHP_EOL;
    @file_put_contents($logFile, $line . PHP_EOL, FILE_APPEND);
    exit(1);   // 让计划任务能感知失败
}

@file_put_contents($logFile, $line . PHP_EOL, FILE_APPEND);

/* 同步自动备份状态：后台「数据备份」页能看到计划任务的执行结果，
   且当天站内触发器不会再重复备份 */
BackupRepository::autoStateWrite(array(
    'date'   => date('Y-m-d'),
    'status' => $ok ? 'ok' : 'fail',
    'at'     => date('Y-m-d H:i:s'),
    'file'   => $ok ? $fileOrErr : '',
    'size'   => $size,
    'error'  => $ok ? '' : (string)$fileOrErr,
));
