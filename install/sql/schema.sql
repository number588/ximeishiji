-- ============================================================================
-- 版权所有 (c) amulet365
-- 联系邮箱：706306221@qq.com
-- 未经授权，不得复制、传播或用于商业用途。
-- ============================================================================


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;
DROP TABLE IF EXISTS `xie_type`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `xie_type` (
  `xie_id` int(11) NOT NULL AUTO_INCREMENT COMMENT '自增ID',
  `xie_fid` int(11) DEFAULT NULL COMMENT '固定编号',
  `xie_ty` varchar(100) NOT NULL COMMENT '目录名称',
  `type_pinyin` varchar(100) DEFAULT NULL COMMENT '名称拼音',
  `xie_code` int(11) DEFAULT NULL COMMENT '排序',
  `xie_sec` varchar(100) NOT NULL COMMENT '导航密钥',
  `xie_onoff` int(11) DEFAULT NULL COMMENT '显示开关',
  PRIMARY KEY (`xie_id`),
  UNIQUE KEY `xie_id` (`xie_id`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8 COMMENT='文章信息分类';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `pro_tag`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `pro_tag` (
  `tag_id` int(11) NOT NULL AUTO_INCREMENT COMMENT '自增id',
  `tag_fid` int(11) DEFAULT NULL COMMENT '跟随fid',
  `tag_name` varchar(100) NOT NULL COMMENT '名称',
  `tag_rank` int(11) DEFAULT NULL COMMENT '排序',
  `rag_ckick` int(11) DEFAULT NULL COMMENT '点击量',
  `open_c` int(11) NOT NULL COMMENT '开关',
  PRIMARY KEY (`tag_id`),
  UNIQUE KEY `tag_id` (`tag_id`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8 COMMENT='标签表';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xie_content`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `xie_content` (
  `id` int(11) NOT NULL AUTO_INCREMENT COMMENT '自增ID',
  `followid` int(11) NOT NULL COMMENT '跟随标题ID',
  `fid` int(11) DEFAULT NULL COMMENT '跟随目录类别id',
  `type` int(11) DEFAULT NULL COMMENT '出自那本书',
  `title` varchar(200) NOT NULL COMMENT '标题',
  `xie_brief` varchar(1000) DEFAULT NULL COMMENT '积分查看简介',
  `content` longtext CHARACTER SET gb2312 COLLATE gb2312_bin COMMENT '内容',
  `keywords` varchar(500) NOT NULL COMMENT '关键词',
  `usersid` int(11) NOT NULL COMMENT '用户ID',
  `username` varchar(200) NOT NULL COMMENT '用户名',
  `key_biao` varchar(200) NOT NULL COMMENT '标签',
  `da_ta` date NOT NULL COMMENT '日期',
  `da_time` time NOT NULL COMMENT '时间',
  `marks` int(11) DEFAULT NULL COMMENT '分值',
  `xie_numbers` int(11) DEFAULT NULL COMMENT '点击量',
  `con_onoff` int(11) NOT NULL COMMENT '开关',
  `xie_code` varchar(100) NOT NULL COMMENT '积分查看简介密码匹配',
  `new_pic` varchar(100) NOT NULL COMMENT '文章所属类目图片',
  `new_showpic` varchar(300) DEFAULT NULL COMMENT '展示图片(主图/第一张)',
  `xm_images` text DEFAULT NULL COMMENT '商品轮播图文件名JSON数组(最多10张)',
  `new_rank` datetime(6) DEFAULT NULL COMMENT '时间排序',
  `new_code` varchar(100) NOT NULL COMMENT '编码序号',
  `new_website` varchar(300) DEFAULT NULL COMMENT '链接地址',
  `addresss` varchar(500) NOT NULL COMMENT '地址',
  `star1` int(11) NOT NULL COMMENT '星级',
  `fujia1` int(11) DEFAULT NULL COMMENT '判断字段1',
  `fujia2` int(11) DEFAULT NULL COMMENT '判断字段2',
  `fujia3` int(11) DEFAULT NULL COMMENT '判断字段3',
  `lists` int(11) DEFAULT NULL COMMENT '排序',
  `xm_price` decimal(10,2) NOT NULL DEFAULT '0.00' COMMENT '详情页售价',
  `xm_stock` int(11) NOT NULL DEFAULT '-1' COMMENT '-1=不限库存 0=售罄 >0=剩余件数',
  `xm_pay_type` varchar(10) NOT NULL DEFAULT 'cash' COMMENT 'coin=金币 cash=现金',
  `xm_goods_type` varchar(10) NOT NULL DEFAULT 'physical' COMMENT 'physical=实物 virtual=虚拟',
  `xm_download_url` varchar(500) NOT NULL DEFAULT '' COMMENT '虚拟商品下载地址',
  `xm_download_code` varchar(20) NOT NULL DEFAULT '' COMMENT '提取码',
  `xm_t_service` tinyint(4) NOT NULL DEFAULT '1' COMMENT '右侧显示客服',
  `xm_t_enter` tinyint(4) NOT NULL DEFAULT '1' COMMENT '右侧显示进店',
  `xm_t_fav` tinyint(4) NOT NULL DEFAULT '1' COMMENT '右侧显示收藏',
  `xm_t_gallery` tinyint(4) NOT NULL DEFAULT '1' COMMENT '显示缩略图',
  `xm_t_params` tinyint(4) NOT NULL DEFAULT '1' COMMENT '显示参数信息',
  `xm_sales_on` tinyint(4) NOT NULL DEFAULT '0' COMMENT '单商品强制开售 0=跟随全站开关 1=开售',
  `xm_qr` varchar(255) NOT NULL DEFAULT '' COMMENT '商品二维码文件名（Qcode/ 目录）',
  `xm_author` varchar(100) NOT NULL DEFAULT '' COMMENT '作者/商户名（关闭销售后详情页显示）',
  PRIMARY KEY (`id`),
  UNIQUE KEY `id` (`id`),
  KEY `idx_new_code` (`new_code`),
  KEY `idx_onoff_type` (`con_onoff`,`type`),
  KEY `idx_key_biao` (`key_biao`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8 COMMENT='文章新闻信息表';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `news_user_vip_2`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `news_user_vip_2` (
  `id` int(11) NOT NULL AUTO_INCREMENT COMMENT '自增ID',
  `zuser` varchar(100) NOT NULL COMMENT '登录用户名email',
  `pssw` varchar(100) NOT NULL COMMENT '登录密码',
  `qq` varchar(100) NOT NULL COMMENT '网名',
  `sex` varchar(100) NOT NULL COMMENT '加密邮箱',
  `regs_date` date NOT NULL COMMENT '注册时间',
  `head_img` varchar(100) DEFAULT NULL COMMENT '验证码',
  `us_marks` int(11) NOT NULL COMMENT '分值',
  `us_level` int(11) NOT NULL COMMENT '用户等级',
  `open_close` int(11) DEFAULT NULL COMMENT '开关权限',
  `yanma` varchar(100) NOT NULL COMMENT '验证链接key',
  `statecondition` int(11) NOT NULL COMMENT '添加状态',
  `xm_nickname` varchar(50) NOT NULL DEFAULT '' COMMENT '网名',
  `xm_avatar` varchar(20) NOT NULL DEFAULT '' COMMENT '头像文件名，如 m03.svg',
  `xm_coins` decimal(10,2) NOT NULL DEFAULT '0.00' COMMENT '金币余额',
  `xm_banned` tinyint(1) NOT NULL DEFAULT '0' COMMENT '1=封禁中',
  `xm_banned_reason` varchar(200) NOT NULL DEFAULT '' COMMENT '封禁原因',
  `xm_banned_until` datetime DEFAULT NULL COMMENT '解封时间 NULL=永久',
  `xm_banned_at` datetime DEFAULT NULL COMMENT '封禁时间',
  `xm_last_login` datetime DEFAULT NULL COMMENT '最后登录时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `id` (`id`),
  UNIQUE KEY `uk_zuser` (`zuser`),
  KEY `yanma` (`yanma`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8 COMMENT='用户注册表';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `new_infor`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `new_infor` (
  `infor_id` int(11) NOT NULL AUTO_INCREMENT COMMENT '自增id',
  `infor_fid` int(11) DEFAULT NULL COMMENT '暂时无用',
  `infor_title` varchar(200) NOT NULL COMMENT '标题',
  `infor_content` varchar(5000) NOT NULL COMMENT '内容',
  `infor_show` int(11) NOT NULL COMMENT '显示开关',
  `ti_me` date NOT NULL COMMENT '发布时间',
  `rank` int(11) DEFAULT NULL COMMENT '排序',
  PRIMARY KEY (`infor_id`),
  UNIQUE KEY `infor_id` (`infor_id`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8 COMMENT='通告说明';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xm_admin`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `xm_admin` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `username` varchar(50) NOT NULL COMMENT '登录账号',
  `password` varchar(255) NOT NULL COMMENT 'password_hash 加密后的密码',
  `real_name` varchar(50) NOT NULL DEFAULT '' COMMENT '显示名称',
  `role` varchar(20) NOT NULL DEFAULT 'editor' COMMENT 'admin/editor',
  `perms` text DEFAULT NULL COMMENT '允许访问的后台模块key JSON数组,NULL表示全部',
  `status` tinyint(1) NOT NULL DEFAULT '1' COMMENT '1正常 0停用',
  `last_login_at` datetime DEFAULT NULL,
  `last_login_ip` varchar(45) NOT NULL DEFAULT '',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_admin_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='后台-管理员账号';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xm_admin_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `xm_admin_log` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `admin_id` int(11) NOT NULL DEFAULT '0',
  `admin_name` varchar(50) NOT NULL DEFAULT '',
  `module` varchar(30) NOT NULL DEFAULT '' COMMENT '模块：banner/goods/orders…',
  `action` varchar(50) NOT NULL DEFAULT '' COMMENT '动作：save/ship/delete…',
  `detail` varchar(500) NOT NULL DEFAULT '' COMMENT '操作明细',
  `ip` varchar(45) NOT NULL DEFAULT '',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_admin_log_time` (`created_at`),
  KEY `idx_admin_log_admin` (`admin_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='后台-操作日志';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xm_chat`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `xm_chat` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL COMMENT '发起咨询的用户id（news_user_vip_2.id）',
  `type` varchar(10) NOT NULL DEFAULT 'service' COMMENT 'service=客服 system=官方通知 friend=好友私聊',
  `subject` varchar(120) NOT NULL DEFAULT '' COMMENT '会话标题，取首条留言前40字',
  `status` varchar(10) NOT NULL DEFAULT 'open' COMMENT 'open=进行中 closed=已结束（用户不能再发言）',
  `user_deleted` tinyint(1) NOT NULL DEFAULT '0' COMMENT '1=用户已从自己的列表删除（数据库仍保留，后台单独查看）',
  `user_deleted_at` datetime DEFAULT NULL,
  `last_msg_at` datetime DEFAULT NULL COMMENT '最后一条消息时间（列表排序用）',
  `last_msg_role` varchar(10) NOT NULL DEFAULT '' COMMENT '最后一条消息是谁发的：user/admin',
  `last_msg_text` varchar(200) NOT NULL DEFAULT '' COMMENT '最后一条消息摘要（列表预览用）',
  `closed_at` datetime DEFAULT NULL COMMENT '结束时间',
  `closed_by` int(11) NOT NULL DEFAULT '0' COMMENT '结束操作的管理员 id',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `allow_reply` tinyint(1) NOT NULL DEFAULT '1' COMMENT 'system 类型：是否允许用户回复',
  `peer_uid` int(11) NOT NULL DEFAULT '0' COMMENT 'friend 类型：对方用户id（user_id 存较小id，peer_uid 存较大id）',
  `peer_deleted` tinyint(1) NOT NULL DEFAULT '0' COMMENT 'friend 类型：peer 一方是否从自己列表删除',
  `batch_id` int(11) NOT NULL DEFAULT '0' COMMENT 'system 类型：对应 xm_notice 批次 id',
  PRIMARY KEY (`id`),
  KEY `idx_user` (`user_id`,`user_deleted`,`last_msg_at`),
  KEY `idx_status` (`status`),
  KEY `idx_last` (`last_msg_at`),
  KEY `idx_peer` (`peer_uid`),
  KEY `idx_batch` (`batch_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='客服会话';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xm_chat_message`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `xm_chat_message` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `chat_id` int(11) NOT NULL,
  `sender` varchar(10) NOT NULL DEFAULT 'user' COMMENT 'user=用户 admin=客服',
  `admin_id` int(11) NOT NULL DEFAULT '0' COMMENT '客服回复时记录管理员 id',
  `sender_uid` int(11) NOT NULL DEFAULT '0' COMMENT '消息实际发送者用户id（好友聊天用；系统通知消息=0）',
  `content` text NOT NULL COMMENT '纯文本留言内容（输出时统一转义 + 换行转 <br>）',
  `read_by_user` tinyint(1) NOT NULL DEFAULT '0' COMMENT '用户是否已读（只对客服回复有意义）',
  `read_by_admin` tinyint(1) NOT NULL DEFAULT '0' COMMENT '管理员是否已读（只有用户留言有意义）',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_chat` (`chat_id`,`id`),
  KEY `idx_admin_unread` (`read_by_admin`,`sender`),
  KEY `idx_user_unread` (`read_by_user`,`sender`),
  KEY `idx_sender_uid` (`sender_uid`),
  KEY `idx_chat_read` (`chat_id`,`read_by_user`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='客服消息';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xm_email_code`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `xm_email_code` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `email` varchar(120) NOT NULL,
  `code` varchar(10) NOT NULL,
  `purpose` varchar(20) NOT NULL DEFAULT 'register',
  `attempts` tinyint(4) NOT NULL DEFAULT '0',
  `used` tinyint(4) NOT NULL DEFAULT '0',
  `ip` varchar(45) NOT NULL DEFAULT '',
  `expire_at` datetime NOT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_email` (`email`,`purpose`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='邮箱验证码';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xm_favorite`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `xm_favorite` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `goods_id` int(11) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_user_goods` (`user_id`,`goods_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='商品收藏';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xm_friend`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `xm_friend` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `uid` int(11) NOT NULL COMMENT '关系持有方',
  `friend_uid` int(11) NOT NULL COMMENT '对方用户 id',
  `status` varchar(10) NOT NULL DEFAULT 'pending' COMMENT 'pending=待处理 accepted=已是好友',
  `initiator` int(11) NOT NULL DEFAULT '0' COMMENT '发起申请的用户id',
  `note` varchar(100) NOT NULL DEFAULT '' COMMENT '申请附言',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_pair` (`uid`,`friend_uid`),
  KEY `idx_friend` (`friend_uid`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='好友关系（双向两行）';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xm_login_attempt`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `xm_login_attempt` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `akey` char(40) NOT NULL,
  `ip` varchar(45) NOT NULL DEFAULT '',
  `account` varchar(190) NOT NULL DEFAULT '',
  `fails` int(11) NOT NULL DEFAULT '0',
  `first_at` datetime NOT NULL,
  `locked_until` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_akey` (`akey`),
  KEY `idx_locked` (`locked_until`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='登录失败限速';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xm_notice`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `xm_notice` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `title` varchar(80) NOT NULL DEFAULT '' COMMENT '通知标题，用户会话列表直接显示',
  `content` text NOT NULL COMMENT '通知正文',
  `allow_reply` tinyint(1) NOT NULL DEFAULT '1' COMMENT '1=允许用户回复 0=仅通知不可回复',
  `target_type` varchar(10) NOT NULL DEFAULT 'all' COMMENT 'all=全部用户 users=指定用户',
  `total_count` int(11) NOT NULL DEFAULT '0' COMMENT '发放份数（收到通知的会话数）',
  `created_by` int(11) NOT NULL DEFAULT '0' COMMENT '发放管理员id',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='管理员消息/群发批次';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xm_order`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `xm_order` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `order_no` varchar(32) NOT NULL,
  `user_id` int(11) NOT NULL,
  `goods_id` int(11) NOT NULL,
  `goods_title` varchar(200) NOT NULL DEFAULT '',
  `goods_type` varchar(10) NOT NULL DEFAULT 'physical',
  `pay_type` varchar(10) NOT NULL DEFAULT 'coin',
  `pay_driver` varchar(20) NOT NULL DEFAULT '' COMMENT '收款渠道',
  `amount` decimal(10,2) NOT NULL DEFAULT '0.00',
  `coupon_item_id` int(11) NOT NULL DEFAULT '0' COMMENT '使用的优惠券明细 id',
  `coupon_amount` decimal(10,2) NOT NULL DEFAULT '0.00' COMMENT '优惠金额',
  `status` varchar(10) NOT NULL DEFAULT 'pending',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `paid_at` datetime DEFAULT NULL,
  `claimed_at` datetime DEFAULT NULL COMMENT '用户申明付款时间',
  `ship_time` datetime DEFAULT NULL COMMENT '发货时间',
  `express_no` varchar(100) NOT NULL DEFAULT '' COMMENT '充值单号',
  `address_id` int(11) NOT NULL DEFAULT 0 COMMENT '下单时选用的收货地址 id',
  `address_snapshot` text COMMENT '下单时地址快照（收货人/电话/地址）',
  PRIMARY KEY (`id`),
  UNIQUE KEY `order_no` (`order_no`),
  KEY `idx_user` (`user_id`),
  KEY `idx_goods` (`goods_id`),
  KEY `idx_user_status` (`user_id`,`status`),
  KEY `idx_status_created` (`status`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xm_recharge`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `xm_recharge` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `amount` decimal(10,2) NOT NULL DEFAULT '0.00' COMMENT '充值金额（元）',
  `coins` decimal(10,2) NOT NULL DEFAULT '0.00' COMMENT '到账金币',
  `status` varchar(10) NOT NULL DEFAULT 'paid',
  `pay_driver` varchar(20) NOT NULL DEFAULT '' COMMENT '收款渠道',
  `claimed_at` datetime DEFAULT NULL COMMENT '用户申明付款时间',
  `paid_at` datetime DEFAULT NULL COMMENT '到账时间',
  `trade_no` varchar(40) NOT NULL DEFAULT '',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_user` (`user_id`),
  KEY `idx_trade_no` (`trade_no`),
  KEY `idx_status_created` (`status`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='金币充值记录';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xm_red_packet`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `xm_red_packet` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `batch_no` varchar(32) NOT NULL COMMENT '批次号 RPT+时间+随机，便于对账',
  `title` varchar(80) NOT NULL DEFAULT '' COMMENT '红包标题，如「双十一选材补贴」',
  `note` varchar(255) NOT NULL DEFAULT '' COMMENT '发放说明（用户领取时可见）',
  `coins` decimal(10,2) NOT NULL DEFAULT '0.00' COMMENT '每人金币金额',
  `target_type` varchar(10) NOT NULL DEFAULT 'user' COMMENT 'all=全部用户 user=指定用户',
  `total_count` int(11) NOT NULL DEFAULT '0' COMMENT '总发放份数',
  `claimed_count` int(11) NOT NULL DEFAULT '0' COMMENT '已领取份数（领取时+1，作废时同步减少）',
  `expire_type` varchar(10) NOT NULL DEFAULT 'forever' COMMENT 'forever / days / date',
  `expire_at` datetime DEFAULT NULL COMMENT 'NULL=永久有效',
  `created_by` int(11) NOT NULL DEFAULT '0' COMMENT '鍙戞斁绠＄悊鍛?id',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_batch` (`batch_no`),
  KEY `idx_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='红包发放批次';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xm_red_packet_item`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `xm_red_packet_item` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `packet_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `coins` decimal(10,2) NOT NULL DEFAULT '0.00',
  `status` varchar(10) NOT NULL DEFAULT 'pending' COMMENT 'pending=待领取 claimed=已领取 expired=已过期',
  `claimed_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_packet_user` (`packet_id`,`user_id`),
  KEY `idx_user` (`user_id`,`status`),
  KEY `idx_packet` (`packet_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='红包领取明细';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xm_setting`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `xm_setting` (
  `skey` varchar(64) NOT NULL COMMENT '配置键',
  `svalue` longtext NOT NULL COMMENT '配置值（JSON）',
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`skey`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='后台-站点配置';
/*!40101 SET character_set_client = @saved_cs_client */;
INSERT INTO `xm_setting` (`skey`, `svalue`) VALUES ('page_mode', 'infinite');
DROP TABLE IF EXISTS `xm_review`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `xm_review` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `order_id` int(11) NOT NULL COMMENT '订单 xm_order.id，一单一评',
  `user_id` int(11) NOT NULL,
  `goods_id` int(11) NOT NULL,
  `star` tinyint(4) NOT NULL DEFAULT '5' COMMENT '1-5 星',
  `content` varchar(1000) NOT NULL DEFAULT '' COMMENT '评价内容',
  `images` varchar(500) NOT NULL DEFAULT '' COMMENT '晒图，逗号分隔，相对 img/ 目录',
  `reply` varchar(1000) NOT NULL DEFAULT '' COMMENT '商家/管理员回复',
  `reply_at` datetime DEFAULT NULL,
  `reply_by` int(11) NOT NULL DEFAULT '0' COMMENT '回复的管理员 id',
  `status` tinyint(4) NOT NULL DEFAULT '1' COMMENT '1=显示 0=隐藏（违规）',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_order` (`order_id`),
  KEY `idx_goods` (`goods_id`,`status`),
  KEY `idx_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='商品评价';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xm_coupon`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `xm_coupon` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `title` varchar(80) NOT NULL COMMENT '券名，如：新客立减券',
  `amount` decimal(10,2) NOT NULL DEFAULT '0.00' COMMENT '抵扣金额',
  `min_spend` decimal(10,2) NOT NULL DEFAULT '0.00' COMMENT '满 X 可用，0=无门槛',
  `total_count` int(11) NOT NULL DEFAULT '0' COMMENT '发放总量',
  `received_count` int(11) NOT NULL DEFAULT '0' COMMENT '已领取数',
  `valid_until` datetime DEFAULT NULL COMMENT '有效期至 NULL=长期',
  `status` varchar(10) NOT NULL DEFAULT 'on' COMMENT 'on=发放中 off=已停用',
  `created_by` int(11) NOT NULL DEFAULT '0',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='优惠券批次';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xm_coupon_item`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `xm_coupon_item` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `coupon_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `status` varchar(10) NOT NULL DEFAULT 'unused' COMMENT 'unused=未使用 used=已核销',
  `order_no` varchar(32) NOT NULL DEFAULT '' COMMENT '核销订单号',
  `claimed_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `used_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_coupon_user` (`coupon_id`,`user_id`),
  KEY `idx_user` (`user_id`,`status`),
  KEY `idx_coupon` (`coupon_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='优惠券领取明细';
/*!40101 SET character_set_client = @saved_cs_client */;

-- 收货地址表（每用户最多 5 条，由代码限制）
DROP TABLE IF EXISTS `xm_address`;
CREATE TABLE `xm_address` (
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

-- 邮件群发记录表
DROP TABLE IF EXISTS `xm_massmail`;
CREATE TABLE `xm_massmail` (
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

-- 开通码授权表
DROP TABLE IF EXISTS `xm_license`;
CREATE TABLE `xm_license` (
  `id`           int(11) NOT NULL AUTO_INCREMENT,
  `license_key`  varchar(512) NOT NULL DEFAULT '' COMMENT '开通码',
  `package`      varchar(40)  NOT NULL DEFAULT '' COMMENT '套餐名',
  `features`     text COMMENT '已解锁功能（JSON 数组）',
  `bind_host`    varchar(200) NOT NULL DEFAULT '' COMMENT '激活时绑定的域名',
  `bind_mid`     varchar(64)  NOT NULL DEFAULT '' COMMENT '激活时绑定的安装ID(一码一站点)',
  `activated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `status`       tinyint(1) NOT NULL DEFAULT 1 COMMENT '1=有效 0=已停用',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_key` (`license_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='开通码授权';

/*!40101 SET character_set_client = @saved_cs_client */;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

