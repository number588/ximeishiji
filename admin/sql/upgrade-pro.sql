-- ============================================================================
-- 版权所有 (c) amulet365
-- 联系邮箱：706306221@qq.com
-- 未经授权，不得复制、传播或用于商业用途。
-- ============================================================================
-- upgrade-pro.sql —— 专业版功能升级脚本（2026-12-06）
-- 新增：收货地址 / 订单地址快照 / 邮件群发记录 / 开通码授权
-- 执行方式：mysql -uroot -proot ximeishiji < admin/sql/upgrade-pro.sql
-- 可重复执行：表用 IF NOT EXISTS；字段用存储过程判断后添加。
-- ============================================================================

SET NAMES utf8mb4;

-- ---------- 1. 收货地址表（每用户最多 5 条，由代码限制） ----------
CREATE TABLE IF NOT EXISTS `xm_address` (
  `id`          int(11) NOT NULL AUTO_INCREMENT,
  `user_id`     int(11) NOT NULL COMMENT '所属用户 id',
  `receiver`    varchar(40)  NOT NULL DEFAULT '' COMMENT '收货人姓名',
  `phone`       varchar(30)  NOT NULL DEFAULT '' COMMENT '联系电话',
  `region`      varchar(120) NOT NULL DEFAULT '' COMMENT '省市区',
  `detail`      varchar(255) NOT NULL DEFAULT '' COMMENT '详细地址',
  `is_default`  tinyint(1) NOT NULL DEFAULT 0 COMMENT '1=默认地址',
  `created_at`  datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`  datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='用户收货地址';

-- ---------- 2. 订单增加收货地址快照 ----------
DROP PROCEDURE IF EXISTS xm_add_order_addr;
DELIMITER //
CREATE PROCEDURE xm_add_order_addr()
BEGIN
  IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='xm_order' AND COLUMN_NAME='address_id') THEN
    ALTER TABLE `xm_order` ADD COLUMN `address_id` int(11) NOT NULL DEFAULT 0 COMMENT '下单时选用的地址 id';
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='xm_order' AND COLUMN_NAME='address_snapshot') THEN
    ALTER TABLE `xm_order` ADD COLUMN `address_snapshot` text COMMENT '下单时地址快照：收货人/电话/地址（用户改地址后订单仍显示原值）';
  END IF;
END//
DELIMITER ;
CALL xm_add_order_addr();
DROP PROCEDURE IF EXISTS xm_add_order_addr;

-- ---------- 3. 邮件群发记录表 ----------
CREATE TABLE IF NOT EXISTS `xm_massmail` (
  `id`         int(11) NOT NULL AUTO_INCREMENT,
  `admin_id`   int(11) NOT NULL DEFAULT 0 COMMENT '操作管理员 id',
  `subject`    varchar(200) NOT NULL DEFAULT '' COMMENT '邮件标题',
  `content`    text COMMENT '邮件正文（HTML）',
  `scope`      varchar(20) NOT NULL DEFAULT 'all' COMMENT 'all=全部用户 selected=指定用户',
  `receivers`  int(11) NOT NULL DEFAULT 0 COMMENT '收件人数',
  `ok_count`   int(11) NOT NULL DEFAULT 0 COMMENT '发送成功数',
  `fail_count` int(11) NOT NULL DEFAULT 0 COMMENT '发送失败数',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='邮件群发记录';

-- ---------- 4. 开通码授权表 ----------
CREATE TABLE IF NOT EXISTS `xm_license` (
  `id`           int(11) NOT NULL AUTO_INCREMENT,
  `license_key`  varchar(512) NOT NULL DEFAULT '' COMMENT '开通码',
  `package`      varchar(40)  NOT NULL DEFAULT '' COMMENT '套餐名',
  `features`     text COMMENT '已解锁功能（JSON 数组）',
  `bind_host`    varchar(200) NOT NULL DEFAULT '' COMMENT '激活时绑定的域名',
  `activated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `status`       tinyint(1) NOT NULL DEFAULT 1 COMMENT '1=有效 0=已停用',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_key` (`license_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='开通码授权';

-- 完成
SELECT 'upgrade-pro.sql 执行完成' AS result;
