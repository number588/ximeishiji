-- ============================================================================
--  版权所有 (c) amulet365
--  联系邮箱：706306221@qq.com
--  未经授权，不得复制、传播或用于商业用途。
-- ============================================================================
--  upgrade-pro3.sql —— 第三次功能升级（2026-12-10）
-- ----------------------------------------------------------------------------
--  1) 管理员分类级权限：给 xm_admin 增加 cat_perms 字段
--       JSON 数组：t{一级分类ID}=整个大类，g{二级标签ID}=某个二级分类
--       NULL / 空 = 不限制（老管理员保持原行为）
--  2) 首页「全部分类」开关 + 顶部文字导航字体设置
--       存在 xm_setting 的 site JSON 里（show_cat_menu / nav_font_*），无需加字段
--
--  ★ 可重复执行：先查 information_schema，字段已存在就跳过，不会报错。
--  ★ 程序里也做了自动迁移（admins.php 打开时补字段），本脚本供手工执行 / 交付新站用。
-- ============================================================================

SET @col_exists = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'xm_admin'
      AND COLUMN_NAME = 'cat_perms'
);

SET @sql = IF(@col_exists = 0,
    'ALTER TABLE `xm_admin` ADD COLUMN `cat_perms` TEXT NULL COMMENT ''可管理分类 JSON：t=大类ID g=二级标签ID，NULL=不限制'' AFTER `perms`',
    'SELECT ''cat_perms 字段已存在，跳过'' AS msg'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
