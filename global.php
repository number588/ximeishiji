<?php

/**
 * ============================================================================
 *  版权所有 (c) amulet365
 *  联系邮箱：706306221@qq.com
 *  未经授权，不得复制、传播或用于商业用途。
 * ============================================================================
 */
ob_start();

/* ==========================================================================
   会话安全参数（2026-10-29 体检加固）
   --------------------------------------------------------------------------
   必须在 session_start() 之前设置，否则不生效。之前这些参数完全依赖 php.ini
   默认值（cookie_httponly=Off），一旦出现 XSS，攻击者可直接用 JS 读出会话
   cookie 冒充登录用户。
     · use_strict_mode  客户端伪造的未知 session id 一律不认（防会话固定）
     · cookie_httponly  禁止 JS 读取 PHPSESSID
     · samesite=Lax      跨站 POST 不带 cookie（配合 CSRF 令牌双保险）
     · secure           仅 HTTPS 时带上，HTTP 环境（本地调试）自动关闭
   ========================================================================== */
if (session_status() === PHP_SESSION_NONE) {
    @ini_set('session.use_strict_mode', '1');
    @ini_set('session.use_only_cookies', '1');
    @ini_set('session.cookie_httponly', '1');

    $xm_is_https = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string)$_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https');

    session_set_cookie_params(array(
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $xm_is_https,
        'httponly' => true,
        'samesite' => 'Lax',
    ));
    session_start();
}

// 改为开发模式错误提示（上线可改为0）
//error_reporting(E_ALL);
header("Content-Type: text/html;charset=utf-8");

require_once(__DIR__ . '/linkglobal/configs/configs.php');
require_once(__DIR__ . '/linkglobal/commom/mysqlclass.php');





function user_shell($id,$shell){
    global $connect;

    // 前置判断：数据库连接是否存在
    if(!isset($connect) || !$connect){
        echo "<script>alert('数据库连接失败');location.href='login.php'</script>";
        exit();
    }

    $stmt = $connect->prepare("SELECT `id`,`zuser`,`pssw` FROM `news_user_vip` where `id`=?");
    // 预处理失败判断
    if(!$stmt){
        echo "<script>alert('SQL预处理失败');location.href='login.php'</script>";
        exit();
    }

    $stmt->bind_param('i', $id);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    $us=is_array($row);
    $shell=$us ? $shell==md5($row['zuser'].$row['pssw']):FALSE;

    if($shell){
        $stmt->close();
        return $row;
    }else{
        // ✅ 修复1：低版本PHP兼容清空SESSION（不再报错）
        $_SESSION = array();
        session_destroy();
        echo "<script>alert('权限注销或无权限访问');location.href='login.php'</script>";
        $stmt->close();
        exit();
    }
}

// ✅ 修复2：常量名必须加引号（语法错误）
define('ALL_PS',"guta1983neleemessage");


/* ==========================================================================
   ★★★ 分页模式总开关（首页 + 分类页同时生效）★★★
   --------------------------------------------------------------------------
   ★ 2026-12-09 起改为「后台仪表盘一点即切换」，不再手改本文件。
     配置存于 xm_setting 表的 page_mode 键：
       classic   —— 经典翻页（点页码跳转，page.class.php + css/fenye.css）
       infinite  —— 下滑自动加载（inc/ajax_products.php + js/index.js 模块5）
     数据库读不到时回落到默认值 'infinite'，保证老站点不白屏。
   ========================================================================== */
$xm_page_mode = 'infinite';  /* 默认值：数据库没配置或表不存在时用 */
if (isset($connect) && $connect) {
    $pmRes = @mysqli_query($connect, "select `svalue` from `xm_setting` where `skey`='page_mode' limit 1");
    if ($pmRes && ($pmRow = mysqli_fetch_assoc($pmRes))) {
        $pmVal = strtolower(trim((string)$pmRow['svalue']));
        if (in_array($pmVal, array('classic', 'infinite'), true)) {
            $xm_page_mode = $pmVal;
        }
    }
}
define('XM_PAGE_MODE', $xm_page_mode);


//标题
$titleindex="建材在线 · 西安站 | 装修选材指南";
$slogn="西安装修选材 避坑指南";
$slogn2="一站式解决装修选材难题，省钱又省心";

//关键词
$keyindex="建材,五金,玻璃,地板,装修信息平台,家装，工装";//关键词
//网站信息说明描述
$descrindex="快速寻找供货商，海量商家，货比三家，让信息更加流通，交流更加方便";

//底部备案号
$footwords ="2017-2022&copy;备案号:陕ICP备16007597号-1&nbsp;";
//$colors=array("1"=>"#ED1C24","2"=>"#B97A57","3"=>"#7F7F7F","4"=>"#FF7F27","5"=>"#7092BE","6"=>"#FF5B91","7"=>"#3F48CC","8"=>"#1C6F84","9"=>"#806AC8","10"=>"#22B14C","11"=>"#373737");

$star_lever11="★";
$star_lever12="★★";
$star_lever13="★★★";
$star_lever14="★★★★";
$star_lever15="★★★★★";
$star=array("1"=>"$star_lever11","2"=>"$star_lever12","3"=>"$star_lever13","4"=>"$star_lever14","5"=>"$star_lever15");

//前端页面内容标签
//$sql="select * from `xie_type`";
//$stmt = $connect->prepare($sql);
//$stmt->bind_param('i', $nums);
//$nums="1";
//$stmt->execute();
//$result = $stmt->get_result();
//while($row_mulu=$result->fetch_assoc()){
//$ary[]=$row_mulu[type_pinyin];
//}
 //$bq=array("1"=>"$ary[0]","2"=>"$ary[1]","3"=>"$ary[2]","4"=>"$ary[3]","5"=>"$ary[4]","6"=>"$ary[5]","7"=>"$ary[6]","8"=>"$ary[7]","9"=>"$ary[8]","10"=>"$ary[9]","11"=>"$ary[10]","12"=>"$ary[11]");



$sql = "SELECT * FROM xie_type";
$stmt = $connect->prepare($sql);
$stmt->execute();
$result = $stmt->get_result();
$ary = array();

while ($row_mulu = $result->fetch_assoc()) {
    $ary[] = $row_mulu['type_pinyin'];
}

$bq = array();
for ($i = 1; $i <= count($ary); $i++) {
    $bq[$i] = $ary[$i - 1];
}


//二级导航条
$sqlw = "SELECT * FROM pro_tag  ";
$stmt = $connect->prepare($sqlw);
$stmt->execute();
$result = $stmt->get_result();
$ary = array();

while ($row_mulu = $result->fetch_assoc()) {
    $ary[] = $row_mulu['tag_name'];
}

$bqd = array();
for ($i = 1; $i <= count($ary); $i++) {
   $bqd[$i] = $ary[$i - 1];
}


?>
