-- ============================================================================
-- 版权所有 (c) amulet365
-- 联系邮箱：706306221@qq.com
-- 未经授权，不得复制、传播或用于商业用途。
-- ============================================================================

-- ============================================================================
--  upgrade-index.sql —— 索引优化（2026-10-29 全站体检新增）
-- ----------------------------------------------------------------------------
--  作用：给「高频查询但没有索引」的字段补索引。
--        数据量小的时候感觉不到，用户/订单上万以后会明显变快。
--
--  能重复执行：每条语句前都会先判断索引是否已存在（用 information_schema 查）。
--  执行方式：
--      mysql -uroot -p 库名 < admin/sql/upgrade-index.sql
--    或在 phpMyAdmin 里整段粘贴执行。
-- ============================================================================

-- ---------------------------------------------------------------------------
-- 1. 用户表：登录按邮箱查（findByEmail），现在没有索引 → 每次登录全表扫描
--    加唯一索引顺带防止并发注册出现两个同邮箱账号
-- ---------------------------------------------------------------------------
SET @s = (SELECT IF(
    (SELECT COUNT(*) FROM information_schema.STATISTICS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'news_user_vip_2' AND INDEX_NAME = 'uk_zuser') > 0,
    'SELECT "uk_zuser 已存在" AS msg',
    'ALTER TABLE `news_user_vip_2` ADD UNIQUE KEY `uk_zuser` (`zuser`)'
));
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- ---------------------------------------------------------------------------
-- 2. 商品表：详情页按 new_code 查、列表按 上架状态 + 分类 查
-- ---------------------------------------------------------------------------
SET @s = (SELECT IF(
    (SELECT COUNT(*) FROM information_schema.STATISTICS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'xie_content' AND INDEX_NAME = 'idx_new_code') > 0,
    'SELECT "idx_new_code 已存在" AS msg',
    'ALTER TABLE `xie_content` ADD KEY `idx_new_code` (`new_code`)'
));
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(
    (SELECT COUNT(*) FROM information_schema.STATISTICS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'xie_content' AND INDEX_NAME = 'idx_onoff_type') > 0,
    'SELECT "idx_onoff_type 已存在" AS msg',
    'ALTER TABLE `xie_content` ADD KEY `idx_onoff_type` (`con_onoff`,`type`)'
));
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(
    (SELECT COUNT(*) FROM information_schema.STATISTICS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'xie_content' AND INDEX_NAME = 'idx_key_biao') > 0,
    'SELECT "idx_key_biao 已存在" AS msg',
    'ALTER TABLE `xie_content` ADD KEY `idx_key_biao` (`key_biao`)'
));
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- ---------------------------------------------------------------------------
-- 3. 充值表：收银台 / 支付回调都按 trade_no 查（每一笔支付都要查一次）
-- ---------------------------------------------------------------------------
SET @s = (SELECT IF(
    (SELECT COUNT(*) FROM information_schema.STATISTICS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'xm_recharge' AND INDEX_NAME = 'idx_trade_no') > 0,
    'SELECT "idx_trade_no 已存在" AS msg',
    'ALTER TABLE `xm_recharge` ADD KEY `idx_trade_no` (`trade_no`)'
));
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(
    (SELECT COUNT(*) FROM information_schema.STATISTICS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'xm_recharge' AND INDEX_NAME = 'idx_status_created') > 0,
    'SELECT "idx_status_created 已存在" AS msg',
    'ALTER TABLE `xm_recharge` ADD KEY `idx_status_created` (`status`,`created_at`)'
));
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- ---------------------------------------------------------------------------
-- 4. 订单表：后台按状态筛选、用户中心按「用户 + 状态」查
-- ---------------------------------------------------------------------------
SET @s = (SELECT IF(
    (SELECT COUNT(*) FROM information_schema.STATISTICS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'xm_order' AND INDEX_NAME = 'idx_user_status') > 0,
    'SELECT "idx_user_status 已存在" AS msg',
    'ALTER TABLE `xm_order` ADD KEY `idx_user_status` (`user_id`,`status`)'
));
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(
    (SELECT COUNT(*) FROM information_schema.STATISTICS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'xm_order' AND INDEX_NAME = 'idx_status_created') > 0,
    'SELECT "idx_status_created 已存在" AS msg',
    'ALTER TABLE `xm_order` ADD KEY `idx_status_created` (`status`,`created_at`)'
));
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- ---------------------------------------------------------------------------
-- 5. 客服消息表：后台「未读优先」排序 + 用户端按会话取消息
-- ---------------------------------------------------------------------------
SET @s = (SELECT IF(
    (SELECT COUNT(*) FROM information_schema.STATISTICS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'xm_chat_message' AND INDEX_NAME = 'idx_chat_read') > 0,
    'SELECT "idx_chat_read 已存在" AS msg',
    'ALTER TABLE `xm_chat_message` ADD KEY `idx_chat_read` (`chat_id`,`read_by_user`)'
));
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
