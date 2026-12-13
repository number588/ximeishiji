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
 *  inc/BackupRepository.php —— 数据库备份（纯 PHP 导出，不依赖 mysqldump）
 * ----------------------------------------------------------------------------
 *  说明：
 *    · 用 SHOW CREATE TABLE + SELECT 逐表导出为标准 .sql 文件，任何 MySQL
 *      客户端都能直接导入还原（含本站安装向导的「导入已有数据」方式）；
 *    · 备份文件保存在 storage/backups/（该目录 .htaccess 禁止外部访问，
 *      后台下载走 PHP 鉴权，不走 URL 直连）；
 *    · 自带轮转：默认保留最近 30 份，超出自动删最旧。
 *  用法：
 *    BackupRepository::dump()            立即备份，返回 [ok, 文件名|错误, 大小]
 *    BackupRepository::listBackups()     备份列表（新→旧）
 *    BackupRepository::delete($file)     删除指定备份
 *    BackupRepository::path($file)       备份完整路径（下载/删除用，防目录穿越）
 * ============================================================================
 */

if (!defined('XM_INC')) {
    exit('Access Denied');
}

class BackupRepository
{
    const DIR       = 'storage/backups/';
    const KEEP      = 30;     // 默认保留份数
    const CHUNK     = 200;    // 每批 SELECT 的行数

    /** 备份目录绝对路径（不存在则创建并放保护文件） */
    public static function dir()
    {
        $dir = XM_ROOT . '/' . self::DIR;
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
            /* 与 storage/.htaccess 同级保护：备份文件含全部数据，绝不允许外部直连 */
            if (!file_exists($dir . '.htaccess')) {
                @file_put_contents($dir . '.htaccess', "Require all denied\n");
            }
            if (!file_exists($dir . 'index.html')) {
                @file_put_contents($dir . 'index.html', '');
            }
        }
        return $dir;
    }

    /** 防目录穿越：只允许合法备份文件名 */
    public static function safeName($file)
    {
        $file = basename(trim((string)$file));
        return preg_match('/^backup-\d{8}-\d{6}\.sql(\.gz)?$/', $file) ? $file : '';
    }

    public static function path($file)
    {
        $file = self::safeName($file);
        return $file !== '' ? self::dir() . $file : '';
    }

    /**
     * 立即备份。返回 array [bool 成功, string 文件名或错误信息, int 大小]
     * @param int $keep 保留份数（0 = 用默认）
     */
    public static function dump($keep = 0)
    {
        global $connect;

        $dir = self::dir();
        if (!is_dir($dir) || !is_writable($dir)) {
            return array(false, '备份目录不可写：' . self::DIR, 0);
        }

        $file = 'backup-' . date('Ymd-His') . '.sql';
        $dest = $dir . $file;
        $fp = @fopen($dest, 'wb');
        if (!$fp) {
            return array(false, '备份文件创建失败', 0);
        }

        $write = function ($s) use ($fp) { fwrite($fp, $s); };

        $write("-- 西美市集数据库备份\n"
             . '-- 生成时间: ' . date('Y-m-d H:i:s') . "\n"
             . "-- 还原方法: mysql -u用户 -p 数据库名 < 本文件\n"
             . "SET NAMES utf8mb4;\n"
             . "SET FOREIGN_KEY_CHECKS=0;\n\n");

        $res = mysqli_query($connect, 'SHOW TABLES');
        if (!$res) {
            fclose($fp);
            @unlink($dest);
            return array(false, '无法读取数据表列表', 0);
        }
        $tables = array();
        while ($row = mysqli_fetch_row($res)) { $tables[] = $row[0]; }

        foreach ($tables as $t) {
            $tSafe = '`' . str_replace('`', '``', $t) . '`';

            /* 表结构 */
            $cres = mysqli_query($connect, "SHOW CREATE TABLE $tSafe");
            $crow = $cres ? mysqli_fetch_row($cres) : null;
            if ($cres) mysqli_free_result($cres);
            if (!$crow) continue;

            $write("-- ----------------------------\n-- 表结构：{$t}\n-- ----------------------------\n");
            $write("DROP TABLE IF EXISTS $tSafe;\n" . $crow[1] . ";\n\n");

            /* 表数据（分批读，控制内存） */
            $countRes = mysqli_query($connect, "select count(*) from $tSafe");
            $total = $countRes ? (int)mysqli_fetch_row($countRes)[0] : 0;
            if ($countRes) mysqli_free_result($countRes);
            if ($total === 0) { $write("-- 表 {$t} 无数据\n\n"); continue; }

            $write("-- ----------------------------\n-- 表数据：{$t}（{$total} 行）\n-- ----------------------------\n");
            $offset = 0;
            while ($offset < $total) {
                $stmt = mysqli_prepare($connect, "select * from $tSafe limit ? offset ?");
                $chunk = self::CHUNK;
                $stmt->bind_param('ii', $chunk, $offset);
                mysqli_stmt_execute($stmt);
                $rres = mysqli_stmt_get_result($stmt);
                $rows = array();
                while ($r = mysqli_fetch_assoc($rres)) { $rows[] = $r; }
                mysqli_stmt_close($stmt);

                if (empty($rows)) break;

                $cols = array_keys($rows[0]);
                $colSql = '`' . implode('`,`', array_map(function ($c) { return str_replace('`', '``', $c); }, $cols)) . '`';

                $values = array();
                foreach ($rows as $r) {
                    $vals = array();
                    foreach ($cols as $c) {
                        $v = $r[$c];
                        $vals[] = $v === null ? 'NULL' : "'" . mysqli_real_escape_string($connect, (string)$v) . "'";
                    }
                    $values[] = '(' . implode(',', $vals) . ')';
                }
                $write("insert into $tSafe ($colSql) values\n" . implode(",\n", $values) . ";\n");
                $offset += self::CHUNK;
            }
            $write("\n");
        }

        $write("SET FOREIGN_KEY_CHECKS=1;\n-- 备份结束\n");
        fclose($fp);

        $size = (int)@filesize($dest);
        if ($size <= 0) {
            @unlink($dest);
            return array(false, '备份内容为空，已放弃', 0);
        }

        self::rotate($keep > 0 ? $keep : self::KEEP);
        return array(true, $file, $size);
    }

    /** 轮转：只保留最近 $keep 份 */
    public static function rotate($keep = self::KEEP)
    {
        $list = self::listBackups();
        for ($i = $keep; $i < count($list); $i++) {
            @unlink(self::dir() . $list[$i]['name']);
        }
    }

    /** 备份列表（新→旧）：name / size / time */
    public static function listBackups()
    {
        $dir = self::dir();
        $out = array();
        foreach (glob($dir . 'backup-*.sql') ?: array() as $f) {
            $out[] = array(
                'name' => basename($f),
                'size' => (int)@filesize($f),
                'time' => (int)@filemtime($f),
            );
        }
        usort($out, function ($a, $b) { return strcmp($b['name'], $a['name']); });
        return $out;
    }

    public static function delete($file)
    {
        $path = self::path($file);
        if ($path === '' || !is_file($path)) return false;
        return @unlink($path);
    }

    public static function formatSize($bytes)
    {
        if ($bytes >= 1048576) return number_format($bytes / 1048576, 2) . ' MB';
        if ($bytes >= 1024)    return number_format($bytes / 1024, 1) . ' KB';
        return $bytes . ' B';
    }

    /* ========================================================================
       二、每日自动备份（后台设置 + 网站访问触发，无需系统计划任务）
       ------------------------------------------------------------------------
       原理：每次有页面访问（前台 bootstrap / 后台 init 都会调用 autoCheck），
       检查「今天到设定时间了没跑过备份没」，到点就自动执行一次 dump。
       局限：当天没人访问网站就不会跑（会顺延到下次访问时补跑）；
             要严格准点，请另配系统计划任务跑 tools/backup.php（两者兼容）。
       ======================================================================== */
    const AUTO_STATE = 'storage/backups/auto_state.json';   // 运行状态
    const AUTO_LOCK  = 'storage/backups/auto.lock';         // 并发锁
    const AUTO_KEY   = 'backup_auto';                       // xm_setting 键名

    /** 读取自动备份配置：['on'=>0/1, 'time'=>'03:30', 'keep'=>30] */
    public static function autoCfg()
    {
        $saved = SettingRepository::getJson(self::AUTO_KEY);
        return array(
            'on'   => !empty($saved['on']) ? 1 : 0,
            'time' => self::safeTime(isset($saved['time']) ? $saved['time'] : '03:30'),
            'keep' => (isset($saved['keep']) && (int)$saved['keep'] > 0) ? (int)$saved['keep'] : self::KEEP,
        );
    }

    /** 保存自动备份配置（后台调用） */
    public static function saveAutoCfg($on, $time, $keep)
    {
        return SettingRepository::setJson(self::AUTO_KEY, array(
            'on'   => !empty($on) ? 1 : 0,
            'time' => self::safeTime($time),
            'keep' => max(1, min(365, (int)$keep > 0 ? (int)$keep : self::KEEP)),
        ));
    }

    /** 时间格式校验：只接受 H:i，非法则回退 03:30 */
    public static function safeTime($time)
    {
        return preg_match('/^([01]?\d|2[0-3]):[0-5]\d$/', trim((string)$time)) ? trim((string)$time) : '03:30';
    }

    /** 读取上次自动备份状态（后台展示用） */
    public static function autoState()
    {
        $f = XM_ROOT . '/' . self::AUTO_STATE;
        if (!is_file($f)) {
            return array();
        }
        $data = json_decode((string)@file_get_contents($f), true);
        return is_array($data) ? $data : array();
    }

    /** 写入自动备份状态（tools/backup.php 计划任务跑完也会调用来同步状态） */
    public static function autoStateWrite(array $state)
    {
        self::dir();   // 确保目录存在
        @file_put_contents(XM_ROOT . '/' . self::AUTO_STATE,
            json_encode($state, JSON_UNESCAPED_UNICODE));
    }

    /** 追加一行到 storage/backup.log（与 tools/backup.php 同格式） */
    private static function autoLog($line)
    {
        @file_put_contents(XM_ROOT . '/storage/backup.log',
            '[' . date('Y-m-d H:i:s') . '] ' . $line . PHP_EOL, FILE_APPEND);
    }

    /**
     * 自动备份触发器：在前台 bootstrap / 后台 init 各调用一次。
     * 正常路径只做「读配置 + 读状态文件 + 日期比较」，开销可忽略；
     * 只有到点未备份时才真正执行 dump。
     */
    public static function autoCheck()
    {
        if (PHP_SAPI === 'cli' || defined('XM_INSTALL')) {
            return;   // 命令行 / 安装向导不触发
        }
        $cfg = self::autoCfg();
        if (empty($cfg['on'])) {
            return;
        }

        $state = self::autoState();
        $today = date('Y-m-d');

        /* running 状态超过 15 分钟视为上次中途崩了，允许重试 */
        $staleRunning = (!empty($state['status']) && $state['status'] === 'running'
            && isset($state['at']) && (time() - strtotime($state['at'])) > 900);

        if (!$staleRunning && isset($state['date']) && $state['date'] === $today) {
            return;   // 今天已经跑过（或正在跑）
        }

        /* 到点判断：今天已到设定时间；或上次备份在两天以前（漏跑，补一次） */
        $missed = (!empty($state['date']) && $state['date'] < date('Y-m-d', strtotime('-1 day')));
        if (!$missed && date('H:i') < $cfg['time']) {
            return;
        }

        /* 并发锁：2 分钟内已有别的请求在备份就跳过 */
        $lock = XM_ROOT . '/' . self::AUTO_LOCK;
        if (is_file($lock) && (time() - (int)@filemtime($lock)) < 120) {
            return;
        }
        @file_put_contents($lock, date('Y-m-d H:i:s'));

        self::autoStateWrite(array('date' => $today, 'status' => 'running', 'at' => date('Y-m-d H:i:s')));

        list($ok, $fileOrErr, $size) = self::dump((int)$cfg['keep']);

        if ($ok) {
            $state = array('date' => $today, 'status' => 'ok', 'at' => date('Y-m-d H:i:s'),
                           'file' => $fileOrErr, 'size' => $size, 'error' => '');
            self::autoLog('AUTO OK ' . $fileOrErr . ' (' . self::formatSize($size) . ") 保留 {$cfg['keep']} 份");
        } else {
            $state = array('date' => $today, 'status' => 'fail', 'at' => date('Y-m-d H:i:s'),
                           'file' => '', 'size' => 0, 'error' => (string)$fileOrErr);
            self::autoLog('AUTO FAIL ' . $fileOrErr);
        }
        self::autoStateWrite($state);
        @unlink($lock);
    }
}
