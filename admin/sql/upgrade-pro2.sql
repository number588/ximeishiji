-- ============================================================================
--  版权所有 (c) amulet365
--  联系邮箱：706306221@qq.com
--  未经授权，不得复制、传播或用于商业用途。
-- ============================================================================
--  upgrade-pro2.sql —— 第二次功能升级（2026-12-09）
--  执行方式：mysql --default-character-set=utf8mb4 -uroot -p ximeishiji < upgrade-pro2.sql
--  说明：ALTER 用 information_schema 动态判断，可重复执行不会报错。
--  新增内容：
--    1. xie_content 增加 xm_images（商品轮播图 JSON 数组，最多 10 张）
--    2. xm_admin    增加 perms（管理员模块权限 JSON 数组，NULL=全部）
--    3. xm_setting  写入 page_mode 默认值（classic=点击翻页 / infinite=下滑加载）
-- ============================================================================

-- 1. 商品多图（列不存在才加）
SET @col_exists = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'xie_content' AND COLUMN_NAME = 'xm_images'
);
SET @sql = IF(@col_exists = 0,
    'ALTER TABLE `xie_content` ADD COLUMN `xm_images` TEXT NULL COMMENT ''商品轮播图文件名JSON数组(最多10张)'' AFTER `new_showpic`',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 2. 管理员模块权限
SET @col_exists = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'xm_admin' AND COLUMN_NAME = 'perms'
);
SET @sql = IF(@col_exists = 0,
    'ALTER TABLE `xm_admin` ADD COLUMN `perms` TEXT NULL COMMENT ''允许访问的后台模块key JSON数组,NULL表示全部'' AFTER `role`',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 3. 分页模式默认值（已存在则不覆盖）
INSERT INTO `xm_setting` (`skey`, `svalue`, `updated_at`)
    SELECT 'page_mode', 'infinite', NOW()
    WHERE NOT EXISTS (SELECT 1 FROM `xm_setting` WHERE `skey` = 'page_mode');

-- 4. 授权记录增加「安装ID绑定」（一码绑一站点，比域名更难绕过）
SET @col_exists = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'xm_license' AND COLUMN_NAME = 'bind_mid'
);
SET @sql = IF(@col_exists = 0,
    'ALTER TABLE `xm_license` ADD COLUMN `bind_mid` varchar(64) NOT NULL DEFAULT '''' COMMENT ''绑定安装ID(一码一站点)'' AFTER `bind_host`',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 5. 站点安装ID（首次生成，用于授权绑定；存于 xm_setting）
INSERT INTO `xm_setting` (`skey`, `svalue`, `updated_at`)
    SELECT 'install_id', CONCAT('XM', UPPER(SUBSTRING(MD5(CONCAT(DATABASE(), NOW(), RAND())), 1, 12))), NOW()
    WHERE NOT EXISTS (SELECT 1 FROM `xm_setting` WHERE `skey` = 'install_id');
