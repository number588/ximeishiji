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

LOCK TABLES `xie_type` WRITE;
/*!40000 ALTER TABLE `xie_type` DISABLE KEYS */;
INSERT INTO `xie_type` (`xie_id`, `xie_fid`, `xie_ty`, `type_pinyin`, `xie_code`, `xie_sec`, `xie_onoff`) VALUES (1,0,'装饰装修','装饰装修',1,'MmQeabdedfiabdedfe',1),(2,0,'土建','土建',5,'Mmgeabdedfiabdedfe',1),(3,0,'给排水','给排水',2,'Mmweabdedfiabdedfe',1),(4,0,'暖通','暖通',3,'NmAeabdedfiabdedfe',1),(5,0,'电气','电气',4,'NmQeabdedfiabdedfe',1),(6,0,'仿古','仿古',6,'Nmgeabdedfiabdedfe',1),(7,0,'园林','园林',7,'Nmweabdedfiabdedfe',1),(8,0,'消防','消防',8,'OmAeabdedfiabdedfe',1),(9,0,'市政','市政',9,'OmQeabdedfiabdedfe',1),(10,0,'辅料','辅料',10,'MmTeAiabdedfe',1),(11,0,'其它','其它',11,'MmTeEiabdedfe',1),(12,0,'技术工','技术工',12,'MmTeIiabdedfe',1),(13,0,'文章','文章',13,'MmTeMiabdedfe',1);
/*!40000 ALTER TABLE `xie_type` ENABLE KEYS */;
UNLOCK TABLES;

LOCK TABLES `pro_tag` WRITE;
/*!40000 ALTER TABLE `pro_tag` DISABLE KEYS */;
INSERT INTO `pro_tag` (`tag_id`, `tag_fid`, `tag_name`, `tag_rank`, `rag_ckick`, `open_c`) VALUES (1,1,'木料-板材-雕刻',1,100,1),(2,1,'龙骨配件',2,100,1),(3,1,'地面-墙面',3,1,1),(4,1,'玻璃',4,1,1),(5,1,'石材',5,5,1),(6,1,'屋面顶面',6,100,1),(7,1,'门窗/楼梯/护栏',7,100,1),(8,1,'五金装饰/门锁',8,1,1),(9,1,'涂料油漆',9,1,1),(10,1,'吸音-抗辐-保温',10,1,1),(11,1,'家具/洁具',11,1,1),(12,1,'工具/设备',12,1,1),(13,3,'管件及管道',13,1,1),(14,3,'阀门',14,1,1),(15,3,'法兰及垫片',15,1,1),(16,3,'管材',16,100,1),(17,3,'其它',17,0,1),(18,4,'水暖',0,0,1),(19,4,'通风',0,0,1),(20,4,'空调',0,0,1),(21,1,'灯具-光源',0,0,1),(22,5,'开关-插座',0,0,1),(23,1,'电线电缆-空开',0,0,1),(24,5,'电线敷设材料',0,0,1),(25,5,'弱电器材',0,0,1),(26,1,'金属-钢材',0,0,1),(27,2,'水泥-砂-砖',0,0,1),(28,2,'防水-防腐',0,0,1),(29,2,'隔热-耐火-保温',0,0,1),(30,2,'构件-加工件',0,0,1),(31,2,'砼-砂浆',0,0,1),(32,2,'其它',0,0,1),(33,6,'仿古材料',0,0,1),(34,7,'园林绿化',0,0,1),(35,9,'道路桥梁',0,0,1),(36,9,'交通',0,0,1),(37,8,'消防器材',0,0,1),(38,10,'橡胶-塑料',0,0,1),(39,10,'五金制品',0,0,1),(40,10,'油品',0,0,1),(41,10,'劳保用品',0,0,1),(42,10,'周转材料',0,0,1),(43,10,'设备仪器',0,0,1),(44,12,'水电管道',0,0,1),(45,12,'木工',0,0,1),(46,12,'瓦工',0,0,1),(47,12,'油漆工',0,0,1),(48,12,'电焊工',0,0,1),(49,12,'钢架结构',0,0,1),(50,12,'小工杂工',0,0,1),(51,12,'专业拆除',0,0,1),(52,13,'装修避坑',0,0,1),(53,13,'行业热点',0,0,1),(54,13,'省钱攻略',0,0,1);
/*!40000 ALTER TABLE `pro_tag` ENABLE KEYS */;
UNLOCK TABLES;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

