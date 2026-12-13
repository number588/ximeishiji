<?php

/**
 * ============================================================================
 *  版权所有 (c) amulet365
 *  联系邮箱：706306221@qq.com
 *  未经授权，不得复制、传播或用于商业用途。
 * ============================================================================
 */
error_reporting(0);
ini_set('display_errors', 0);

////////////////////////////////////////////////////////////////////功能类文件类/////////////////////////////////////////////////////////////////////


//字符截取类开始
function cutstr($str,$cutleng)
{
$str = $str; //要截取字符串
$cutleng =
$cutleng; //要截取的长度
$strleng =
strlen($str); //字符串的长度
if($cutleng-->$strleng)return
$str;//字符串长度小于规定字数时，返回字符串本身
$notchinanum = 0;//初始不是汉子的字符串
for($i=0;$i<$cutleng;$i++)
{
if(ord(substr($str,$i,1))<=128)
{
$notchinanum++;
}
}
if(($cutleng%2==1)&&($notchinanum%2==0))//如果要截取的奇数个字符，所要截取长度范围内的字符必须含奇数个非汉字，否则截取的长度加一
{
$cutleng++;
}
if(($cutleng%2==0)&&($notchinanum%2==1))//如果要截取的偶数个字符，所要截取长度范围内的字符必须含偶数个非汉字，否则截取的长度加一
{
$cutleng++;
}
return substr($str,0,$cutleng);
}

//字符截取类结束

//简易字符截取类开始
function cuts($neirong,$shuzi)
{
	return mb_substr("$neirong", 0,$shuzi,'utf-8');


}
//简易字符截取类结束









//时间方法类开始
if(function_exists('date_default_timezone_set')) {
date_default_timezone_set('PRC');
}
$date=date("Y-m-d");

$date2=date("Y-m-d",strtotime("-1 day"));

$date_date=date("Y-m-d H:i:s");

$datetime=date("Y-m-d H:i:s");
//$datestart=date("Y-m-01");
//$datend=date("Y-m-31");
//$time=date("H:i:s");
//$month=date("Y-m");
//$time1=date("Y-m-d H:i:s");
//时间方法类结束





//传价防止注入过滤一 开始
function sxx($sxs){
global $connect;
$mess=trim($sxs ?? '');
$mess= strip_tags(addslashes($mess));
$mess= mysqli_real_escape_string($connect,$mess);
$mess= htmlspecialchars($mess);
$mess = preg_replace('/<(.*)s(.*)r(.*)i(.*)p(.*)t/i','',$mess);
return $mess;
}
//传价防止注入过滤一 结束

//传值防注入过滤二 开始
function sxxx($vols){
	global $connect;
$num = trim($vols);
//$num = strip_tags(addslashes($num));
//$num= mysqli_real_escape_string($connect,$num);
$num= htmlspecialchars($num);
$num = preg_replace('/<(.*)s(.*)r(.*)i(.*)p(.*)t/i','',$num);

	return $num;
}
//传价防止注入过滤一 结束

////前端防注入显示开始

//$valo 放输出的值, $font放字符编码 GBK/UTF-8
function fxx($valo){
$fx=htmlentities($valo,ENT_NOQUOTES,'UTF-8');
return $fx;
}
////前端防注入显示结束



 //随机数方法开始
 function GetRandStr($length){
$str='ABCDabcdefghijklmnopqEFGHIrstuvwxyzJKLMN23456OPQRSTUVWXYZ01789';
$len=strlen($str)-1;
$randstr='';
for($i=0;$i<$length;$i++){
$num=mt_rand(0,$len);
$randstr .= $str[$num];
}
return $randstr;
}
$codenumber=GetRandStr(8);
// echo $number;

 //随机数方法结束

//违法词语过滤开始
function dontlike($str){
	$array=array('盗版','出版');
	$repstr=implode($array);
	if(preg_match("/$str/", $repstr)){
		echo "使用了系统禁止词语";

	}else{

		echo "评论成功";
	        }
}
//非法词语过滤结束
//if (!empty($_POST['SBU'])){
//
//	str($_POST['sub']);
//}

//传价防止注入过滤三
function sanitizeInput($input) {
    return htmlspecialchars(trim($input ?? ''), ENT_QUOTES, 'UTF-8');
}

//$jiemi = decode(sanitizeInput($_GET['mulu']));



?>
