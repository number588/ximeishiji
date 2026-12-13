-- ============================================================================
-- 版权所有 (c) amulet365
-- 联系邮箱：706306221@qq.com
-- 未经授权，不得复制、传播或用于商业用途。
-- ============================================================================

-- ============================================================================
--  upgrade-imessage.sql —— 消息中心升级（2026-10-29 第六轮）
--  内容：
--    1. xm_chat         增加 type / allow_reply / peer_uid / peer_deleted / batch_id
--    2. xm_chat_message 增加 sender_uid（好友聊天里标记真实发送者）
--    3. 新建 xm_notice  管理员群发批次（已读统计用）
--    4. 新建 xm_friend  好友关系（双向两行，同步状态）
--  ★ 本脚本可重复执行（ALTER 前先判断列是否存在）
-- ============================================================================

-- ─────────────────────────── 1. xm_chat 扩展 ───────────────────────────
SET @dbname = DATABASE();

SET @col = (SELECT COUNT(*) FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA=@dbname AND TABLE_NAME='xm_chat' AND COLUMN_NAME='type');
SET @sql = IF(@col=0,
  "ALTER TABLE `xm_chat`
     ADD COLUMN `type` varchar(10) NOT NULL DEFAULT 'service' COMMENT 'service=客服 system=官方通知 friend=好友私聊' AFTER `user_id`,
     ADD COLUMN `allow_reply` tinyint(1) NOT NULL DEFAULT 1 COMMENT 'system 类型：是否允许用户回复',
     ADD COLUMN `peer_uid` int(11) NOT NULL DEFAULT 0 COMMENT 'friend 类型：对方用户 id（user_id 存较小 id，peer_uid 存较大 id）',
     ADD COLUMN `peer_deleted` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'friend 类型：peer 一方是否从自己列表删除',
     ADD COLUMN `batch_id` int(11) NOT NULL DEFAULT 0 COMMENT 'system 类型：对应 xm_notice 批次 id',
     ADD KEY `idx_peer` (`peer_uid`),
     ADD KEY `idx_batch` (`batch_id`)",
  'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- ─────────────────────── 2. xm_chat_message 扩展 ───────────────────────
SET @col = (SELECT COUNT(*) FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA=@dbname AND TABLE_NAME='xm_chat_message' AND COLUMN_NAME='sender_uid');
SET @sql = IF(@col=0,
  "ALTER TABLE `xm_chat_message`
     ADD COLUMN `sender_uid` int(11) NOT NULL DEFAULT 0 COMMENT '消息实际发送者用户 id（好友聊天用；客服/通知消息=0）' AFTER `admin_id`,
     ADD KEY `idx_sender_uid` (`sender_uid`)",
  'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- ─────────────────────────── 3. 群发批次表 ───────────────────────────
CREATE TABLE IF NOT EXISTS `xm_notice` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `title` varchar(80) NOT NULL DEFAULT '' COMMENT '通知标题，用户会话列表直接显示',
  `content` text NOT NULL COMMENT '通知正文',
  `allow_reply` tinyint(1) NOT NULL DEFAULT 1 COMMENT '1=允许用户回复 0=仅通知不可回复',
  `target_type` varchar(10) NOT NULL DEFAULT 'all' COMMENT 'all=全部用户 users=指定用户',
  `total_count` int(11) NOT NULL DEFAULT 0 COMMENT '发送份数（=收到通知的会话数）',
  `created_by` int(11) NOT NULL DEFAULT 0 COMMENT '发送管理员 id',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='管理员消息群发批次';

-- ─────────────────────────── 4. 好友关系表 ───────────────────────────
-- 约定：好友关系存两行（A→B、B→A），状态同步；「我的好友」查 uid=自己
--       「发给我的申请」查 friend_uid=自己 且 status=pending
CREATE TABLE IF NOT EXISTS `xm_friend` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `uid` int(11) NOT NULL COMMENT '关系持有方',
  `friend_uid` int(11) NOT NULL COMMENT '对方用户 id',
  `status` varchar(10) NOT NULL DEFAULT 'pending' COMMENT 'pending=待处理 accepted=已是好友',
  `initiator` int(11) NOT NULL DEFAULT 0 COMMENT '发起申请的用户 id',
  `note` varchar(100) NOT NULL DEFAULT '' COMMENT '申请附言',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_pair` (`uid`,`friend_uid`),
  KEY `idx_friend` (`friend_uid`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='好友关系（双向两行）';
