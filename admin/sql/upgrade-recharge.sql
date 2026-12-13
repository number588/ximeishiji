-- ============================================================================
-- 版权所有 (c) amulet365
-- 联系邮箱：706306221@qq.com
-- 未经授权，不得复制、传播或用于商业用途。
-- ============================================================================

-- ============================================================================
-- 金币充值接入在线支付 —— xm_recharge 表升级（可重复执行，幂等）
-- 执行方式：phpMyAdmin 导入，或命令行 mysql < upgrade-recharge.sql
-- 新增字段：
--   pay_driver  收款渠道（wechat_official / wechat_qr / alipay / epay / demo）
--   claimed_at  用户申明已付款时间（个人收款码人工确认模式用）
--   paid_at     确认到账时间（回调自动确认或管理员人工确认时写入）
-- status 取值：pending=待付款  claimed=用户申明已付（待人工核实）  paid=已到账
-- ============================================================================

SET @have := (SELECT COUNT(*) FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'xm_recharge' AND COLUMN_NAME = 'pay_driver');
SET @sql := IF(@have = 0,
    'ALTER TABLE `xm_recharge` ADD COLUMN `pay_driver` VARCHAR(20) NOT NULL DEFAULT "" COMMENT "收款渠道" AFTER `status`',
    'SELECT "pay_driver exists"');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @have := (SELECT COUNT(*) FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'xm_recharge' AND COLUMN_NAME = 'claimed_at');
SET @sql := IF(@have = 0,
    'ALTER TABLE `xm_recharge` ADD COLUMN `claimed_at` DATETIME NULL DEFAULT NULL COMMENT "用户申明付款时间" AFTER `pay_driver`',
    'SELECT "claimed_at exists"');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @have := (SELECT COUNT(*) FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'xm_recharge' AND COLUMN_NAME = 'paid_at');
SET @sql := IF(@have = 0,
    'ALTER TABLE `xm_recharge` ADD COLUMN `paid_at` DATETIME NULL DEFAULT NULL COMMENT "到账时间" AFTER `claimed_at`',
    'SELECT "paid_at exists"');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
