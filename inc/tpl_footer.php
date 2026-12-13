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
 *  inc/tpl_footer.php —— 全站公共页脚
 * ----------------------------------------------------------------------------
 *  结构：四栏（品牌+简介 / 关于市集 / 快捷入口 / 帮助与声明）+ 版权条
 *  数据：「关于市集」栏目自动读取数据库 new_infor 表（后台可增删改查），
 *        点击进 about.php?id=xx 查看详情。
 *  用法：xm_render_footer();  子目录页面先设 $xm_prefix = '../';
 * ============================================================================
 */

if (!defined('XM_INC')) {
    exit('Access Denied');
}

function xm_render_footer()
{
    global $connect;

    /* 子目录前缀 */
    $prefix = isset($GLOBALS['xm_prefix']) ? $GLOBALS['xm_prefix'] : '';

    /* 「关于市集」栏目：new_infor 上架条目（最多 6 条） */
    $pages = array();
    try {
        $res = mysqli_query($connect,
            "select `infor_id`,`infor_title` from `new_infor`
             where `infor_show`=1 order by `rank` asc, `infor_id` asc limit 6");
        while ($row = mysqli_fetch_assoc($res)) {
            $pages[] = $row;
        }
    } catch (Throwable $e) { /* 表异常时页脚照常渲染 */ }

    /* 当前登录用户（决定快捷入口显示「用户后台」还是「登录」） */
    $footerUser = UserRepository::currentUser();

    /* 站点信息：后台「基础设置」可改（数据库没值时用这里写的默认值） */
    $siteName  = xm_setting('site.site_name', '西美市集');
    $siteSlogan = xm_setting('site.slogan', '西安装修选材 · 一站式建材市集');
    $footerTagline = xm_setting('site.footer_tagline', '商户口碑透明可查，装修选材不踩坑。');
    $copyright = xm_setting('site.copyright', '© ' . date('Y') . ' 西美市集 ximei.shiji · 西安本地建材选材平台');
    $icp       = xm_setting('site.icp', '陕ICP备16007597号-1');
    $policeIcp = trim((string)xm_setting('site.police_icp', ''));
    $fullName  = trim((string)xm_setting('site.site_full_name', ''));

    /* 联系信息（后台「② 联系方式」，没填的不显示） */
    $cPhone  = trim((string)xm_setting('site.service_phone', ''));
    $cWechat = trim((string)xm_setting('site.service_wechat', ''));
    $cQq     = trim((string)xm_setting('site.service_qq', ''));
    $cEmail  = trim((string)xm_setting('site.service_email', ''));
    $cHours  = trim((string)xm_setting('site.service_hours', ''));
    $cAddr   = trim((string)xm_setting('site.address', ''));
    $hasContact = ($cPhone !== '' || $cWechat !== '' || $cQq !== '' || $cEmail !== '' || $cHours !== '' || $cAddr !== '');
    ?>
<footer class="xm-footer">
    <div class="xm-footer-inner">
        <div class="xm-footer-cols">
            <div class="xm-footer-brand">
                <h3><?php echo xm_text($siteName); ?></h3>
                <p><?php echo xm_text($siteSlogan); ?><?php if ($footerTagline !== ''): ?><br /><?php echo xm_text($footerTagline); ?><?php endif; ?></p>
                <?php if ($fullName !== ''): ?>
                    <p class="xm-footer-company"><?php echo xm_text($fullName); ?></p>
                <?php endif; ?>
                <?php if ($hasContact): ?>
                <ul class="xm-footer-contact">
                    <?php if ($cPhone !== ''): ?><li><span>电话</span><?php echo xm_text($cPhone); ?></li><?php endif; ?>
                    <?php if ($cWechat !== ''): ?><li><span>微信</span><?php echo xm_text($cWechat); ?></li><?php endif; ?>
                    <?php if ($cQq !== ''): ?><li><span>QQ</span><?php echo xm_text($cQq); ?></li><?php endif; ?>
                    <?php if ($cEmail !== ''): ?><li><span>邮箱</span><?php echo xm_text($cEmail); ?></li><?php endif; ?>
                    <?php if ($cHours !== ''): ?><li><span>时间</span><?php echo xm_text($cHours); ?></li><?php endif; ?>
                    <?php if ($cAddr !== ''): ?><li><span>地址</span><?php echo xm_text($cAddr); ?></li><?php endif; ?>
                </ul>
                <?php endif; ?>
            </div>

            <div class="xm-footer-col">
                <h4>关于市集</h4>
                <ul>
                    <?php foreach ($pages as $p): ?>
                        <li><a href="<?php echo $prefix; ?>about.php?id=<?php echo (int)$p['infor_id']; ?>"><?php echo xm_text($p['infor_title']); ?></a></li>
                    <?php endforeach; ?>
                    <?php if (empty($pages)): ?>
                        <li><a href="<?php echo $prefix; ?>about.php">关于市集</a></li>
                    <?php endif; ?>
                </ul>
            </div>

            <div class="xm-footer-col">
                <h4>快捷入口</h4>
                <ul>
                    <li><a href="<?php echo $prefix; ?>index.php">市集首页</a></li>
                    <li><a href="<?php echo $prefix; ?>catalog.php">全部商品</a></li>
                    <?php if ($footerUser): ?>
                        <li><a href="<?php echo $prefix; ?>user/index.php">用户后台</a></li>
                        <li><a href="<?php echo $prefix; ?>user/index.php?tab=account">金币充值</a></li>
                    <?php else: ?>
                        <li><a href="<?php echo $prefix; ?>user/login.php">会员登录</a></li>
                        <li><a href="<?php echo $prefix; ?>user/register.php">免费注册</a></li>
                    <?php endif; ?>
                </ul>
            </div>

            <div class="xm-footer-col">
                <h4>会员服务</h4>
                <ul>
                    <li><a href="<?php echo $prefix; ?>user/index.php?tab=profile">个人信息</a></li>
                    <li><a href="<?php echo $prefix; ?>user/index.php?tab=fav">我的收藏</a></li>
                    <li><a href="<?php echo $prefix; ?>user/index.php?tab=shipped">物流查询</a></li>
                    <li><a href="<?php echo $prefix; ?>user/forgot.php">找回密码</a></li>
                </ul>
            </div>
        </div>
    </div>
    <div class="xm-footer-bar">
        <div class="xm-footer-inner">
            <span><?php echo xm_text($copyright); ?>
                <?php if ($icp !== ''): ?> · <?php echo xm_text($icp); ?><?php endif; ?>
                <?php if ($policeIcp !== ''): ?> · <?php echo xm_text($policeIcp); ?><?php endif; ?>
            </span>
            <span class="xm-footer-links">
                <a href="<?php echo $prefix; ?>about.php">关于我们</a>
                <a href="<?php echo $prefix; ?>about.php">联系方式</a>
                <?php
                /* 版本信息：默认锁死（©西美市集 V2.0.1 → www.ximeishiji.com）；
                   仅开通「自定义域名/去品牌」授权后，才允许在后台修改或关闭。 */
                $verText = '©西美市集 V2.0.1';
                $verUrl  = 'http://www.ximeishiji.com/';
                $verShow = true;
                if (class_exists('License') && License::has('white_label')) {
                    if (xm_setting('footer_version_show', '1') === '0') {
                        $verShow = false;
                    }
                    $vt = trim((string)xm_setting('footer_version_text', ''));
                    $vu = trim((string)xm_setting('footer_version_url', ''));
                    if ($vt !== '') $verText = $vt;
                    if ($vu !== '' && preg_match('#^https?://#i', $vu)) $verUrl = $vu;
                }
                if ($verShow):
                ?>
                <a href="<?php echo xm_text($verUrl); ?>" target="_blank" rel="noopener noreferrer"><?php echo xm_text($verText); ?></a>
                <?php endif; ?>
            </span>
        </div>
    </div>
</footer>
    <?php
}
