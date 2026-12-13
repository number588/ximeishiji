-- ============================================================================
-- 版权所有 (c) amulet365
-- 联系邮箱：706306221@qq.com
-- 未经授权，不得复制、传播或用于商业用途。
-- ============================================================================

-- ============================================================================
--  upgrade-chat.sql —— 客服留言（聊天）+ 红包发放 数据表
-- ----------------------------------------------------------------------------
--  可重复执行（全部使用 CREATE TABLE IF NOT EXISTS），不会清掉已有数据。
--  字符集统一 utf8mb4：聊天内容会有 emoji，utf8(3字节) 存不下会报错。
--
--  执行方式（任选其一）：
--    1) phpMyAdmin → 选库 jiancai168 → 导入本文件
--    2) 命令行：mysql -uroot -proot jiancai168 < admin/sql/upgrade-chat.sql
-- ============================================================================

-- ---------------------------------------------------------------------------
-- 1. xm_chat —— 会话（一个会话 = 用户发起的一次咨询，结束后不能再发言）
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `xm_chat` (
  `id`               int(11)      NOT NULL AUTO_INCREMENT,
  `user_id`          int(11)      NOT NULL COMMENT '发起咨询的用户 id（news_user_vip_2.id）',
  `subject`          varchar(120) NOT NULL DEFAULT '' COMMENT '会话标题，取首条留言前 40 字',
  `status`           varchar(10)  NOT NULL DEFAULT 'open' COMMENT 'open=进行中 closed=已结束（用户不能再发言）',
  `user_deleted`     tinyint(1)   NOT NULL DEFAULT 0 COMMENT '1=用户已从自己的列表删除（数据库仍保留，后台单独查看）',
  `user_deleted_at`  datetime     DEFAULT NULL,
  `last_msg_at`      datetime     DEFAULT NULL COMMENT '最后一条消息时间（列表排序用）',
  `last_msg_role`    varchar(10)  NOT NULL DEFAULT '' COMMENT '最后一条消息是谁发的：user/admin',
  `last_msg_text`    varchar(200) NOT NULL DEFAULT '' COMMENT '最后一条消息摘要（列表预览用）',
  `closed_at`        datetime     DEFAULT NULL COMMENT '结束时间',
  `closed_by`        int(11)      NOT NULL DEFAULT 0 COMMENT '结束操作的管理员 id',
  `created_at`       datetime     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_user`   (`user_id`, `user_deleted`, `last_msg_at`),
  KEY `idx_status` (`status`),
  KEY `idx_last`   (`last_msg_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='客服会话';

-- ---------------------------------------------------------------------------
-- 2. xm_chat_message —— 消息（用户留言 + 客服回复，逐条已读标记）
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `xm_chat_message` (
  `id`            int(11)     NOT NULL AUTO_INCREMENT,
  `chat_id`       int(11)     NOT NULL,
  `sender`        varchar(10) NOT NULL DEFAULT 'user' COMMENT 'user=用户 admin=客服',
  `admin_id`      int(11)     NOT NULL DEFAULT 0 COMMENT '客服回复时记录管理员 id',
  `content`       text        NOT NULL COMMENT '纯文本留言内容（输出时统一转义 + 换行转 <br>）',
  `read_by_user`  tinyint(1)  NOT NULL DEFAULT 0 COMMENT '用户是否已读（只对客服回复有意义）',
  `read_by_admin` tinyint(1)  NOT NULL DEFAULT 0 COMMENT '管理员是否已读（只对用户留言有意义）',
  `created_at`    datetime    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_chat`         (`chat_id`, `id`),
  KEY `idx_admin_unread` (`read_by_admin`, `sender`),
  KEY `idx_user_unread`  (`read_by_user`, `sender`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='客服消息';

-- ---------------------------------------------------------------------------
-- 3. xm_red_packet —— 红包发放批次（一次发放 = 一个批次）
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `xm_red_packet` (
  `id`            int(11)      NOT NULL AUTO_INCREMENT,
  `batch_no`      varchar(32)  NOT NULL COMMENT '批次号 RPT+时间+随机，便于对账',
  `title`         varchar(80)  NOT NULL DEFAULT '' COMMENT '红包标题，如「双十一选材补贴」',
  `note`          varchar(255) NOT NULL DEFAULT '' COMMENT '发放说明（用户领取时可见）',
  `coins`         decimal(10,2) NOT NULL DEFAULT 0.00 COMMENT '每人金币金额',
  `target_type`   varchar(10)  NOT NULL DEFAULT 'user' COMMENT 'all=全部用户 user=指定用户',
  `total_count`   int(11)      NOT NULL DEFAULT 0 COMMENT '总发放份数',
  `claimed_count` int(11)      NOT NULL DEFAULT 0 COMMENT '已领取份数（领取时 +1，作废时同步减少）',
  `expire_type`   varchar(10)  NOT NULL DEFAULT 'forever' COMMENT 'forever / days / date',
  `expire_at`     datetime     DEFAULT NULL COMMENT 'NULL=永久有效',
  `created_by`    int(11)      NOT NULL DEFAULT 0 COMMENT '发放管理员 id',
  `created_at`    datetime     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_batch` (`batch_no`),
  KEY `idx_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='红包发放批次';

-- ---------------------------------------------------------------------------
-- 4. xm_red_packet_item —— 红包明细（每人一条，领取状态独立）
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `xm_red_packet_item` (
  `id`         int(11)       NOT NULL AUTO_INCREMENT,
  `packet_id`  int(11)       NOT NULL,
  `user_id`    int(11)       NOT NULL,
  `coins`      decimal(10,2) NOT NULL DEFAULT 0.00,
  `status`     varchar(10)   NOT NULL DEFAULT 'pending' COMMENT 'pending=待领取 claimed=已领取 expired=已过期',
  `claimed_at` datetime      DEFAULT NULL,
  `created_at` datetime      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_packet_user` (`packet_id`, `user_id`),
  KEY `idx_user` (`user_id`, `status`),
  KEY `idx_packet` (`packet_id`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='红包领取明细';
