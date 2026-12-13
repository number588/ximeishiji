-- ============================================================================
-- 版权所有 (c) amulet365
-- 联系邮箱：706306221@qq.com
-- 未经授权，不得复制、传播或用于商业用途。
-- ============================================================================

-- ============================================================================
--  admin/sql/install.sql —— 管理后台数据库安装脚本（MySQL 5.7+）
-- ----------------------------------------------------------------------------
--  执行方式（命令行）：
--    mysql -uroot -p jiancai168 < admin/sql/install.sql
--  或在 phpMyAdmin 中选中 jiancai168 库 → 导入本文件。
--
--  ★ 本脚本只「新建」三张后台专用表，不会修改网站原有任何表结构。
--    重复执行是安全的（全部使用 create table if not exists）。
--
--  表说明：
--    xm_setting     键值配置表：Banner 全部文案/链接、站点基础设置都存在这里，
--                   网站前台启动时读取并覆盖 inc/config.php 里的默认值。
--    xm_admin       管理员账号表：密码使用 password_hash（bcrypt），不存明文。
--    xm_admin_log   后台操作日志表：谁在什么时候改了什么，便于追溯。
-- ============================================================================

-- ---------------------------------------------------------------------------
-- 1. 键值配置表
--    skey   配置键（如 'banner' / 'site'）
--    svalue 配置值（统一存 JSON 字符串，方便整组读写）
-- ---------------------------------------------------------------------------
create table if not exists `xm_setting` (
    `skey`       varchar(64)  not null comment '配置键',
    `svalue`     longtext     not null comment '配置值（JSON）',
    `updated_at` datetime     not null default current_timestamp on update current_timestamp,
    primary key (`skey`)
) engine=InnoDB default charset=utf8mb4 comment='后台-键值配置';

-- ---------------------------------------------------------------------------
-- 2. 管理员账号表
--    role: admin = 超级管理员（可管理管理员账号）；editor = 内容管理员
--    status: 1 = 正常；0 = 停用（停用后无法登录）
-- ---------------------------------------------------------------------------
create table if not exists `xm_admin` (
    `id`            int(11)      not null auto_increment,
    `username`      varchar(50)  not null comment '登录账号',
    `password`      varchar(255) not null comment 'password_hash 加密后的密码',
    `real_name`     varchar(50)  not null default '' comment '显示名称',
    `role`          varchar(20)  not null default 'editor' comment 'admin/editor',
    `status`        tinyint(1)   not null default 1 comment '1正常 0停用',
    `last_login_at` datetime              default null,
    `last_login_ip` varchar(45)  not null default '',
    `created_at`    datetime     not null default current_timestamp,
    primary key (`id`),
    unique key `uk_admin_username` (`username`)
) engine=InnoDB default charset=utf8mb4 comment='后台-管理员账号';

-- ---------------------------------------------------------------------------
-- 3. 操作日志表
-- ---------------------------------------------------------------------------
create table if not exists `xm_admin_log` (
    `id`         bigint(20)   not null auto_increment,
    `admin_id`   int(11)      not null default 0,
    `admin_name` varchar(50)  not null default '',
    `module`     varchar(30)  not null default ''  comment '模块：banner/goods/orders…',
    `action`     varchar(50)  not null default ''  comment '动作：save/ship/delete…',
    `detail`     varchar(500) not null default ''  comment '操作明细',
    `ip`         varchar(45)  not null default '',
    `created_at` datetime     not null default current_timestamp,
    primary key (`id`),
    key `idx_admin_log_time` (`created_at`),
    key `idx_admin_log_admin` (`admin_id`)
) engine=InnoDB default charset=utf8mb4 comment='后台-操作日志';

-- ---------------------------------------------------------------------------
-- 4. 初始管理员账号
--    账号：admin
--    密码：ximei168
--    ★ 密码由下面的 hash 值写入（bcrypt），登录后请立刻在「管理员账号」页修改。
--    ★ 若账号已存在则跳过，不会覆盖你改过的密码。
-- ---------------------------------------------------------------------------
insert ignore into `xm_admin` (`username`,`password`,`real_name`,`role`,`status`)
values ('admin',
        '$2y$10$T2M.l9kz4U/S/ejACtXlbOtvrI.4iXPfwReWvmYbfMLGAuUkFWAFG',
        '超级管理员',
        'admin',
        1);

/* ---------------------------------------------------------------------------
 * 4. 登录失败限速表（2026-10-28 新增）
 *    作用：把「连续错 5 次锁 15 分钟」从 session 改成服务器侧记录，
 *    按「IP + 账号」统计，避免攻击者换 cookie 绕过。
 *    记录用 sha1 存键，账号名只作排错参考；7 天后由 LoginThrottle::gc() 清理。
 * ------------------------------------------------------------------------- */
create table if not exists `xm_login_attempt` (
    `id`           int(11)      not null auto_increment,
    `akey`         char(40)     not null comment 'sha1(scope|ip|account)',
    `ip`           varchar(45)  not null default '' comment '来源 IP',
    `account`      varchar(190) not null default '' comment '登录账号（排错用）',
    `fails`        int(11)      not null default 0  comment '窗口内失败次数',
    `first_at`     datetime     not null comment '窗口起点',
    `locked_until` datetime     default null comment '锁定到期时间',
    primary key (`id`),
    unique key `uk_akey` (`akey`),
    key `idx_locked` (`locked_until`)
) engine=InnoDB default charset=utf8mb4 comment='登录失败限速';
