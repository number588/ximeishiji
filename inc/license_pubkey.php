<?php

/**
 * ============================================================================
 *  版权所有 (c) amulet365
 *  联系邮箱：706306221@qq.com
 *  未经授权，不得复制、传播或用于商业用途。
 * ============================================================================
 *  inc/license_pubkey.php —— 开通码 RSA 验签公钥（可公开，随程序分发）
 * ----------------------------------------------------------------------------
 *  ★ 这是 RSA 公钥，只能「验证」不能「签发」。
 *    私钥在作者本机（ximeishiji-license-private.pem），绝不随程序分发、
 *    绝不上 GitHub。别人即便拿到全部源码，也只有公钥，无法伪造开通码。
 *
 *  开通码由作者用私钥离线签发（XM2- 开头）；本用户版不含签发工具。
 *  验证逻辑：inc/License.php 用本公钥 openssl_verify()。
 *
 *  ★ 运行环境要求：PHP 需启用 openssl 扩展（正式服务器务必开启）。
 *    本机 MAMP 的 php.ini 已启用；若未启用，verify 会给出明确提示。
 * ============================================================================
 */

if (!defined('XM_INC')) {
    exit('Access Denied');
}

if (!defined('XM_LICENSE_PUBKEY')) {
    define('XM_LICENSE_PUBKEY', <<<'XM_PUBKEY'
-----BEGIN PUBLIC KEY-----
MIIBIjANBgkqhkiG9w0BAQEFAAOCAQ8AMIIBCgKCAQEApAy0t/sSIiM8ymzJlvnC
1zF/M90icanVmRCISSUNWLF7l0ByRIxN23up/jjFPPPPzxQlh0aBunZnnmUNU4Rf
mN2Sco0Ub/6atXGOFjntDPtzdJRBo2tz+kKBV9niYS09vFAv48Q4dP8NNoBeHZA+
RFGM3TJzMlZyO7Am8AzQy9Ch8wMEccA3K+Ru+afuUtESyScsxhjh6KBUE+eqtmRg
ohz3w8Pw9LEBvFiEvcDn/z+I0XWmjPenbQ7i23SlocNP6tptHoyMtYXnyHc8MRtf
utpA3tR/BmHshpx2PG3ohfidHxJH+0ICdamtnhAt29Fi9g5caxkCiP26DCQ3FdrC
CQIDAQAB
-----END PUBLIC KEY-----
XM_PUBKEY
    );
}
