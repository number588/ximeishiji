-- ============================================================================
-- 版权所有 (c) amulet365
-- 联系邮箱：706306221@qq.com
-- 未经授权，不得复制、传播或用于商业用途。
-- ============================================================================

-- ============================================================================
--  admin/sql/upgrade-pay.sql —— 在线支付模块升级（2026-10-29）
--  用途：xm_order 表增加两个字段，配合 pay/ 多渠道收款模块。
--  说明：可重复执行不报错（先判断列是否存在）。
-- ============================================================================

-- 收款渠道（demo / wechat_qr / wechat_official / alipay / epay）
SET @have_driver := (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'xm_order' AND COLUMN_NAME = 'pay_driver');
SET @sql := IF(@have_driver = 0,
    'ALTER TABLE `xm_order` ADD COLUMN `pay_driver` VARCHAR(20) NOT NULL DEFAULT '''' COMMENT ''收款渠道'' AFTER `pay_type`',
    'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- 用户申明已付款时间（微信个人收款码模式用）
SET @have_claim := (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'xm_order' AND COLUMN_NAME = 'claimed_at');
SET @sql := IF(@have_claim = 0,
    'ALTER TABLE `xm_order` ADD COLUMN `claimed_at` DATETIME NULL DEFAULT NULL COMMENT ''用户申明付款时间'' AFTER `paid_at`',
    'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
