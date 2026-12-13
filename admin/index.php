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
 *  admin/index.php —— 管理后台 · 仪表盘（总览）
 * ----------------------------------------------------------------------------
 *  展示内容：
 *    1. 六个核心数据卡：商品总数 / 在售商品 / 订单总数 / 待付款 / 今日收入 / 注册用户
 *    2. 最近订单（5 单）+ 最近注册用户（5 人）
 *    3. 系统状态：Banner 皮肤与开关、分页模式、注册送币、数据库连接
 *    4. 常用功能快捷入口
 *  ★ 本页只读，不写任何数据；所有数字均为实时查询结果。
 * ============================================================================
 */
require_once __DIR__ . '/inc/init.php';
adm_guard();

/* ---------------------------------------------------------------------------
 * 零、分页模式切换（2026-12-09：从 global.php 挪到后台点击切换）
 * ------------------------------------------------------------------------- */
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    AdminAuth::csrfVerify();
    if (adm_input('action') === 'set_page_mode') {
        $mode = adm_input('page_mode') === 'classic' ? 'classic' : 'infinite';
        $okSet = SettingRepository::set('page_mode', $mode);
        AdminAuth::log('settings', 'page_mode', '分页模式切换为 ' . $mode);
        adm_redirect('index.php', $okSet ? '分页模式已切换为「' . ($mode === 'classic' ? '点击翻页' : '下滑加载') . '」，前台刷新即生效。' : '保存失败，请检查数据库。', $okSet ? 'ok' : 'err');
    }
}

/* ---------------------------------------------------------------------------
 * 一、统计数据
 * ------------------------------------------------------------------------- */
$stat = array(
    'goods_all'   => 0,
    'goods_on'    => 0,
    'order_all'   => 0,
    'order_pend'  => 0,
    'order_paid'  => 0,
    'order_ship'  => 0,
    'money_today' => 0.0,
    'user_all'    => 0,
    'fav_all'     => 0,
);

/* 商品：con_onoff = 1 为在售（前台只显示在售商品） */
$res = mysqli_query($connect, "select count(*) as c from `xie_content`");
if ($res) { $stat['goods_all'] = (int)mysqli_fetch_assoc($res)['c']; }
$res = mysqli_query($connect, "select count(*) as c from `xie_content` where `con_onoff`='1'");
if ($res) { $stat['goods_on'] = (int)mysqli_fetch_assoc($res)['c']; }

/* 订单：按状态分组统计 */
$res = mysqli_query($connect, "select `status`,count(*) as c from `xm_order` group by `status`");
if ($res) {
    while ($row = mysqli_fetch_assoc($res)) {
        $stat['order_all'] += (int)$row['c'];
        if ($row['status'] === 'pending') $stat['order_pend'] = (int)$row['c'];
        if ($row['status'] === 'paid')    $stat['order_paid'] = (int)$row['c'];
        if ($row['status'] === 'shipped') { $stat['order_ship'] = (int)$row['c']; $stat['order_paid'] += (int)$row['c']; }
    }
}

/* 今日现金收入（只算现金支付，金币支付不计入人民币收入） */
$res = mysqli_query($connect,
    "select ifnull(sum(`amount`),0) as s from `xm_order`
     where `pay_type`='cash' and `status` in ('paid','shipped') and date(`created_at`)=curdate()");
if ($res) { $stat['money_today'] = (float)mysqli_fetch_assoc($res)['s']; }

/* 用户与收藏 */
$res = mysqli_query($connect, "select count(*) as c from `news_user_vip_2`");
if ($res) { $stat['user_all'] = (int)mysqli_fetch_assoc($res)['c']; }
$res = mysqli_query($connect, "select count(*) as c from `xm_favorite`");
if ($res) { $stat['fav_all'] = (int)mysqli_fetch_assoc($res)['c']; }

/* ---------------------------------------------------------------------------
 * 二、最近订单 / 最近用户
 * ------------------------------------------------------------------------- */
$recentOrders = array();
$res = mysqli_query($connect, "select * from `xm_order` order by `id` desc limit 5");
if ($res) { while ($row = mysqli_fetch_assoc($res)) { $recentOrders[] = $row; } }

$recentUsers = array();
$res = mysqli_query($connect,
    "select `id`,`zuser`,`xm_nickname`,`xm_coins`,`regs_date` from `news_user_vip_2`
     order by `id` desc limit 5");
if ($res) { while ($row = mysqli_fetch_assoc($res)) { $recentUsers[] = $row; } }

/* ---------------------------------------------------------------------------
 * 三、系统状态
 * ------------------------------------------------------------------------- */
$bannerOn    = !empty($xm_banner_cfg['enabled']) && $xm_banner_cfg['style'] !== '';
$bannerStyle = $bannerOn ? $xm_banner_cfg['style'] : '未启用';
$pageMode    = xm_setting('page_mode', defined('XM_PAGE_MODE') ? XM_PAGE_MODE : 'infinite');
if ($pageMode !== 'classic') { $pageMode = 'infinite'; }
$dbOk        = isset($connect) && $connect;

/* 页面标题右侧操作 */
$actions = '<a class="adm-btn adm-btn--ghost" href="../index.php" target="_blank" rel="noopener">🌐 查看网站首页</a>'
         . '<a class="adm-btn" href="banner.php">🖼️ 编辑首页 Banner</a>';

adm_page_start('仪表盘', 'index.php', '这里是网站运营总览，数据实时读取自数据库。', $actions);

/* 待处理提醒：客服未读留言 + 待核实充值（有才有，没有不占位置） */
$todoChat  = class_exists('ChatRepository') ? ChatRepository::adminUnreadCount() : 0;
$todoRech  = 0;
$resTodo   = mysqli_query($connect, "select count(*) as c from `xm_recharge` where `status`='claimed'");
if ($resTodo) { $todoRech = (int)mysqli_fetch_assoc($resTodo)['c']; }
if ($todoChat > 0 || $todoRech > 0):
?>
<div class="adm-flash adm-flash--err" style="display:flex;gap:18px;flex-wrap:wrap;align-items:center">
    <span>🔔 待处理：</span>
    <?php if ($todoChat > 0): ?>
        <a href="messages.php?filter=unread" style="font-weight:700"><?php echo $todoChat; ?> 条客服未读留言 → 去回复</a>
    <?php endif; ?>
    <?php if ($todoRech > 0): ?>
        <a href="recharges.php?status=claimed" style="font-weight:700"><?php echo $todoRech; ?> 笔充值待核实 → 去对账</a>
    <?php endif; ?>
</div>
<?php endif; ?>

<!-- ══════════ 数据卡 ══════════ -->
<div class="adm-grid adm-grid--3" style="margin-bottom:18px">
    <div class="adm-stat">
        <span class="adm-stat-ico">🧱</span>
        <div>
            <div class="adm-stat-num"><?php echo $stat['goods_on']; ?></div>
            <div class="adm-stat-label">在售商品（共 <?php echo $stat['goods_all']; ?> 条，其余已下架）</div>
        </div>
    </div>
    <div class="adm-stat">
        <span class="adm-stat-ico" style="background:#E9F1FD">🧾</span>
        <div>
            <div class="adm-stat-num"><?php echo $stat['order_all']; ?></div>
            <div class="adm-stat-label">订单总数 · 待付款 <?php echo $stat['order_pend']; ?> · 已发货 <?php echo $stat['order_ship']; ?></div>
        </div>
    </div>
    <div class="adm-stat">
        <span class="adm-stat-ico" style="background:#E9F8F0">💰</span>
        <div>
            <div class="adm-stat-num">¥<?php echo number_format($stat['money_today'], 2); ?></div>
            <div class="adm-stat-label">今日现金收入（不含金币支付）</div>
        </div>
    </div>
    <div class="adm-stat">
        <span class="adm-stat-ico" style="background:#FEF4E6">👥</span>
        <div>
            <div class="adm-stat-num"><?php echo $stat['user_all']; ?></div>
            <div class="adm-stat-label">注册用户</div>
        </div>
    </div>
    <div class="adm-stat">
        <span class="adm-stat-ico" style="background:#FDECEC">❤️</span>
        <div>
            <div class="adm-stat-num"><?php echo $stat['fav_all']; ?></div>
            <div class="adm-stat-label">用户收藏总数</div>
        </div>
    </div>
    <div class="adm-stat">
        <span class="adm-stat-ico" style="background:#F1EDFB">🪙</span>
        <div>
            <div class="adm-stat-num"><?php echo number_format((float)$xm_goods_cfg['register_coins'], 2); ?></div>
            <div class="adm-stat-label">新用户注册赠送金币 <a href="settings.php">修改</a></div>
        </div>
    </div>
</div>

<!-- ══════════ 快捷入口 ══════════ -->
<div class="adm-card">
    <div class="adm-card-head">
        <h2>常用操作</h2>
        <span class="adm-tip">高频管理动作，一键直达</span>
    </div>
    <div class="adm-card-body">
        <div class="adm-quick">
            <a href="banner.php"><i>🖼️</i>改首页 Banner 文案</a>
            <a href="banner.php#skin"><i>🎨</i>切换 Banner 皮肤</a>
            <a href="goods.php"><i>🧱</i>修改商品价格</a>
            <a href="orders.php"><i>🚚</i>订单发货</a>
            <a href="users.php"><i>🪙</i>给用户加金币</a>
            <a href="messages.php"><i>💬</i>回复用户留言</a>
            <a href="redpackets.php"><i>🧧</i>发红包</a>
            <a href="pages.php"><i>📄</i>编辑关于市集</a>
            <a href="settings.php"><i>🛠️</i>站点基础设置</a>
            <a href="logs.php"><i>📝</i>查看操作日志</a>
        </div>
    </div>
</div>

<!-- ══════════ 系统状态 + 最近用户 ══════════ -->
<div class="adm-grid adm-grid--2">
    <div class="adm-card">
        <div class="adm-card-head">
            <h2>系统状态</h2>
            <span class="adm-tip">只读信息</span>
        </div>
        <div class="adm-card-body">
            <table class="adm-table">
                <tr><th style="width:130px">数据库</th>
                    <td><?php echo $dbOk ? adm_badge('连接正常', 'ok') : adm_badge('连接异常', 'err'); ?></td></tr>
                <tr><th>首页 Banner</th>
                    <td><?php echo $bannerOn ? adm_badge('已开启 · ' . $bannerStyle, 'ok') : adm_badge('未启用', 'warn'); ?>
                        <a href="banner.php" style="margin-left:8px">去设置</a></td></tr>
                <tr><th>商品列表分页</th>
                    <td>
                        <div class="adm-inline" style="gap:8px;align-items:center">
                            <?php foreach (array('infinite' => '下滑自动加载', 'classic' => '点击翻页') as $pmKey => $pmLabel): ?>
                                <form method="post" style="display:inline">
                                    <?php echo AdminAuth::csrfField(); ?>
                                    <input type="hidden" name="action" value="set_page_mode">
                                    <input type="hidden" name="page_mode" value="<?php echo $pmKey; ?>">
                                    <button type="submit" class="adm-btn adm-btn--sm <?php echo $pageMode === $pmKey ? '' : 'adm-btn--ghost'; ?>"
                                        <?php echo $pageMode === $pmKey ? 'disabled' : ''; ?>>
                                        <?php echo $pageMode === $pmKey ? '✔ ' : ''; ?><?php echo $pmLabel; ?>
                                    </button>
                                </form>
                            <?php endforeach; ?>
                        </div>
                        <span class="adm-hint" style="display:block;margin-top:6px">点一下即切换，无需改任何文件；前台刷新后生效。每页条数在「站点设置」里改。</span>
                    </td></tr>
                <tr><th>每页商品数</th>
                    <td><?php echo (int)$xm_page_cfg['size']; ?> 条 <a href="settings.php" style="margin-left:8px">修改</a></td></tr>
                <tr><th>现金支付模式</th>
                    <td><?php echo $xm_goods_cfg['cash_pay_mode'] === 'demo'
                        ? adm_badge('演示模式（不真实扣款）', 'warn')
                        : adm_badge('正式支付', 'ok'); ?></td></tr>
                <tr><th>PHP 版本</th><td><?php echo PHP_VERSION; ?>（mbstring <?php echo function_exists('mb_strlen') ? '已开启' : '未开启'; ?>）</td></tr>
                <tr><th>登录账号</th><td><?php echo adm_h(AdminAuth::user()['username']); ?></td></tr>
            </table>
        </div>
    </div>

    <div class="adm-card">
        <div class="adm-card-head">
            <h2>最近注册用户</h2>
            <a class="adm-card-tools" href="users.php" style="font-size:12px">全部用户 →</a>
        </div>
        <div class="adm-card-body adm-card-body--flush">
            <?php if (empty($recentUsers)): ?>
                <div class="adm-empty"><i>👤</i>暂无注册用户</div>
            <?php else: ?>
                <table class="adm-table">
                    <tr><th>用户</th><th>金币</th><th>注册日期</th></tr>
                    <?php foreach ($recentUsers as $u): ?>
                        <tr>
                            <td>
                                <a href="users.php?q=<?php echo urlencode($u['zuser']); ?>"><?php echo adm_h($u['zuser']); ?></a>
                                <?php if ($u['xm_nickname'] !== ''): ?>
                                    <span class="adm-hint" style="display:inline">（<?php echo adm_h($u['xm_nickname']); ?>）</span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo number_format((float)$u['xm_coins'], 2); ?></td>
                            <td><?php echo adm_h($u['regs_date']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </table>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- ══════════ 最近订单 ══════════ -->
<div class="adm-card">
    <div class="adm-card-head">
        <h2>最近订单</h2>
        <a class="adm-card-tools" href="orders.php" style="font-size:12px">全部订单 →</a>
    </div>
    <div class="adm-card-body adm-card-body--flush">
        <?php if (empty($recentOrders)): ?>
            <div class="adm-empty"><i>🧾</i>还没有订单</div>
        <?php else: ?>
            <div class="adm-table-wrap">
                <table class="adm-table">
                    <tr><th>订单号</th><th>商品</th><th>金额</th><th>支付</th><th>状态</th><th>时间</th></tr>
                    <?php foreach ($recentOrders as $o): ?>
                        <tr>
                            <td><?php echo adm_h($o['order_no']); ?></td>
                            <td class="adm-td-wrap"><?php echo adm_h(xm_cut($o['goods_title'], 20)); ?></td>
                            <td><?php echo number_format((float)$o['amount'], 2); ?><?php echo $o['pay_type'] === 'coin' ? ' 金币' : ' 元'; ?></td>
                            <td><?php echo $o['pay_type'] === 'coin' ? '金币' : '现金'; ?></td>
                            <td><?php
                                echo $o['status'] === 'pending' ? adm_badge('待付款', 'warn')
                                   : ($o['status'] === 'shipped' ? adm_badge('已发货', 'info') : adm_badge('已付款', 'ok'));
                            ?></td>
                            <td><?php echo adm_h($o['created_at']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php adm_page_end(); ?>
