<?php

/**
 * ============================================================================
 *  版权所有 (c) amulet365
 *  联系邮箱：706306221@qq.com
 *  未经授权，不得复制、传播或用于商业用途。
 * ============================================================================
 */
/**
 * ============================================================================
 *  pay/notify.php —— 支付异步通知统一入口
 * ----------------------------------------------------------------------------
 *  各支付网关的服务器回调都打到本文件：pay/notify.php?driver=渠道标识
 *  本文件只做分发，验签/发货逻辑在各驱动自己的 handleNotify() 里。
 *
 *  ★ 各渠道回调地址（后台切换渠道后，网关侧拿到的就是下面这些）：
 *    微信官方：https://你的域名/pay/notify.php?driver=wechat_official
 *    支付宝  ：https://你的域名/pay/notify.php?driver=alipay
 *    易支付  ：https://你的域名/pay/notify.php?driver=epay
 *  地址由 PayFactory::notifyUrl() 自动生成，换域名自动跟随，无需手填。
 *
 *  安全说明：回调不含用户会话，靠"驱动内验签 + 金额校验"保证真实性；
 *  所有异常都会写进 storage/pay.log 供排查。
 * ============================================================================
 */

require_once __DIR__ . '/../inc/bootstrap.php';

/* 回调只认 ?driver= 渠道标识，白名单外一律拒绝 */
$name = trim((string)($_GET['driver'] ?? ''));
if ($name === '' || !in_array($name, PayFactory::channelNames(), true)) {
    PayFactory::log('warn', '[notify] 非法回调 driver=' . $name);
    http_response_code(400);
    exit('bad request');
}

$driver = PayFactory::make($name);
$driver->handleNotify();   // 处理完由驱动输出应答并 exit
