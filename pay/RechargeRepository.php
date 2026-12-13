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
 *  pay/RechargeRepository.php —— 金币充值单
 * ----------------------------------------------------------------------------
 *  充值与商品订单分离：xm_recharge 表（trade_no 以 RCH 开头），
 *  汇率固定 1 金币 = 1 元（coins = amount），改汇率只动这一个方法。
 *
 *  流程（与商品订单同一套支付模块）：
 *    用户中心选「微信充值 / 支付宝充值」→ recharge.php 建单（status=pending）
 *    → 跳 pay/cashier.php 收银台（复用全部渠道驱动与验签）
 *    → 渠道回调 notify 验签后 settle → markPaid 自动加金币；
 *    个人收款码（wechat_qr）无回调：用户点「我已完成付款」（claimed）
 *    → 管理员后台「充值管理」核对微信账单 → 标记到账 → 加金币。
 *
 *  幂等：markPaid 以 UPDATE 影响行数为准，重复回调只会加一次币。
 * ============================================================================
 */

if (!defined('XM_INC')) {
    exit('Access Denied');
}

class RechargeRepository
{
    /** 充值单号前缀（回调/收银台按它区分「充值单」和「商品订单」） */
    const PREFIX = 'RCH';

    /** 金币汇率：1 金币 = 1 元。以后要改活动汇率（如 1 元 = 1.2 币）改这里 */
    const RATE = 1.0;

    /** 单笔充值限额（元），与用户中心表单 min/max 一致 */
    const MIN_AMOUNT = 1;
    const MAX_AMOUNT = 100000;

    /**
     * 建充值单。$driver 在建单时就绑定（用户选了哪个品牌就用哪个渠道），
     * 之后切配置不影响已建充值单。
     * @return string|null trade_no（RCH 开头）
     */
    public static function create($userId, $amount, $driver)
    {
        global $connect;

        $userId = (int)$userId;
        $amount = round((float)$amount, 2);
        if ($userId <= 0 || $amount < self::MIN_AMOUNT || $amount > self::MAX_AMOUNT) {
            return null;
        }

        $no     = self::PREFIX . date('ymdHis') . strtoupper(substr(md5(uniqid('', true)), 0, 8));
        $coins  = round($amount * self::RATE, 2);
        $driver = (string)$driver;

        $stmt = mysqli_prepare($connect,
            "insert into `xm_recharge` (`user_id`,`amount`,`coins`,`status`,`pay_driver`,`trade_no`)
             values (?,?,?,'pending',?,?)");
        $stmt->bind_param('iddss', $userId, $amount, $coins, $driver, $no);
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        return $ok ? $no : null;
    }

    public static function findByNo($tradeNo)
    {
        global $connect;
        $tradeNo = (string)$tradeNo;
        if ($tradeNo === '' || stripos($tradeNo, self::PREFIX) !== 0) {
            return null;
        }
        $stmt = mysqli_prepare($connect, "select * from `xm_recharge` where `trade_no`=? limit 1");
        $stmt->bind_param('s', $tradeNo);
        mysqli_stmt_execute($stmt);
        $row  = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);
        return $row ?: null;
    }

    /** 个人收款码模式：用户点「我已完成付款」（pending → claimed，等管理员核实） */
    public static function setClaimed($tradeNo)
    {
        global $connect;
        $stmt = mysqli_prepare($connect,
            "update `xm_recharge` set `status`='claimed', `claimed_at`=now() where `trade_no`=? and `status`='pending'");
        $stmt->bind_param('s', $tradeNo);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    }

    /**
     * 标记到账并加金币（回调 / 主动查单 / 管理员确认共用）。
     * 只有 pending/claimed → paid 这一跳会加币，天然防重复回调。
     * @return bool 是否本次调用完成加币
     */
    public static function markPaid($tradeNo)
    {
        global $connect;

        $tradeNo = (string)$tradeNo;
        $stmt = mysqli_prepare($connect,
            "update `xm_recharge` set `status`='paid', `paid_at`=now()
             where `trade_no`=? and `status` in ('pending','claimed')");
        $stmt->bind_param('s', $tradeNo);
        mysqli_stmt_execute($stmt);
        $affected = mysqli_stmt_affected_rows($stmt);
        mysqli_stmt_close($stmt);

        if ($affected <= 0) {
            return false;   // 已经是 paid：重复回调，不重复加币
        }

        $rec = self::findByNo($tradeNo);
        if ($rec) {
            UserRepository::addCoins((int)$rec['user_id'], (float)$rec['coins']);
            PayFactory::log('info', '[recharge] 金币到账 ' . $tradeNo . ' +' . $rec['coins'] . ' 币');
        }
        return true;
    }

    /**
     * 后台「充值管理」列表（带用户名）
     * @param string $status 状态筛选（空=全部；paid/pending/claimed；也可传 gift/adjust 看红包和手动调整）
     * @param int    $limit  条数
     * @param string $from   起始日期 Y-m-d（含当天）
     * @param string $to     截止日期 Y-m-d（含当天）
     * @param string $kw     用户关键字（邮箱 / 网名）
     */
    public static function listAll($status = '', $limit = 100, $from = '', $to = '', $kw = '')
    {
        global $connect;
        $limit = (int)$limit;

        $where = array('1');

        if ($status !== '') {
            $where[] = "r.`status`='" . mysqli_real_escape_string($connect, $status) . "'";
        }
        if ($from !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
            $where[] = "r.`created_at` >= '{$from} 00:00:00'";
        }
        if ($to !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
            $where[] = "r.`created_at` <= '{$to} 23:59:59'";
        }
        if ($kw !== '') {
            $like = '%' . str_replace(array('\\', '%', '_'), array('\\\\', '\\%', '\\_'), $kw) . '%';
            $like = mysqli_real_escape_string($connect, $like);
            $where[] = "(u.`zuser` like '{$like}' escape '\\\\' or u.`xm_nickname` like '{$like}' escape '\\\\')";
        }

        $w = 'where ' . implode(' and ', $where);

        $res = mysqli_query($connect,
            "select r.*, u.`zuser`, u.`xm_nickname` from `xm_recharge` r
             left join `news_user_vip_2` u on u.`id` = r.`user_id`
             {$w} order by r.`id` desc limit {$limit}");
        $out = array();
        while ($res && ($row = mysqli_fetch_assoc($res))) {
            $out[] = $row;
        }
        return $out;
    }

    /** 按状态统计条数（菜单/页面顶部提示用） */
    public static function countByStatus()
    {
        global $connect;
        $out = array('all' => 0, 'pending' => 0, 'claimed' => 0, 'paid' => 0);
        $res = mysqli_query($connect, "select `status`,count(*) as c from `xm_recharge` group by `status`");
        while ($res && ($row = mysqli_fetch_assoc($res))) {
            $out['all'] += (int)$row['c'];
            if (isset($out[$row['status']])) {
                $out[$row['status']] = (int)$row['c'];
            }
        }
        return $out;
    }

    /**
     * 充值可用品牌 → 渠道解析（用户中心按钮显隐用）。
     * 返回 array('wechat' => 渠道标识|'', 'alipay' => 渠道标识|'')
     * 解析顺序（auto / 任意真实渠道模式下都会把所有已配置渠道用起来）：
     *   微信：微信官方 Native（配置齐备）→ 微信个人收款码 → 易支付(type=wxpay)
     *   支付宝：支付宝官方 → 易支付(type=alipay)
     * 都不可用时值为 ''，前端不显示该按钮。演示开关关闭后不再返回 demo。
     */
    public static function availableBrands()
    {
        $brands = array('wechat' => '', 'alipay' => '');

        /* 演示渠道：只有「管理员未关闭演示」且当前模式明确选了 demo 时才兜底。
           关闭演示开关后，即使模式还是 demo 也不给用户任何演示充值入口。 */
        if (PayFactory::currentMode() === 'demo' && PayFactory::demoEnabled()) {
            return array('wechat' => 'demo', 'alipay' => 'demo');
        }

        foreach (array('wechat_official', 'wechat_qr') as $d) {
            if (PayFactory::make($d)->available()) {
                $brands['wechat'] = $d;
                break;
            }
        }
        if (PayFactory::make('alipay')->available()) {
            $brands['alipay'] = 'alipay';
        }

        /* 官方渠道都没配、而第三方易支付配置了 → 按它配置的支付方式顶上 */
        if (PayFactory::make('epay')->available()) {
            $type = (string)PayFactory::config('epay', 'type', '');
            if ($brands['wechat'] === '' && $type === 'wxpay')  { $brands['wechat'] = 'epay'; }
            if ($brands['alipay'] === '' && $type === 'alipay') { $brands['alipay'] = 'epay'; }
        }

        return $brands;
    }
}
