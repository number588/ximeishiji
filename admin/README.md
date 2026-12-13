<!--
版权所有 (c) amulet365
联系邮箱：706306221@qq.com
未经授权，不得复制、传播或用于商业用途。
-->

# admin/ —— 西美市集 · 网站管理后台

> 独立的管理员程序目录，与前台、用户程序（user/）完全隔离。
> 视觉与网站同一套设计语言（主色 #FF5000 橙红 + 白色卡片），登录后所有修改**前台刷新即生效**。

## 一、怎么进入

浏览器打开：<http://localhost/ximei-self1.0/admin/login.php>

- 初始账号：**ximei**
- 初始密码：**ximeishiji.com**（★ 登录后请立刻到「管理员账号」页修改）
- 登录需要输入图形验证码；连续输错 5 次密码会锁定 15 分钟。

## 二、功能总览（左侧菜单顺序）

| 菜单 | 页面 | 能做什么 |
| --- | --- | --- |
| 仪表盘 | `index.php` | 商品/订单/用户/收入数据总览、系统状态、常用操作直达 |
| **首屏 Banner** | `banner.php` | ★ 首页 Banner 全部文字、按钮、链接、皮肤、轮播图、广告位、快捷入口、显示开关 |
| 关于市集 | `pages.php` | new_infor 内容新增/编辑/删除/显示隐藏/排序（驱动 about.php 和页脚） |
| 商品管理 | `goods.php` | 搜索/筛选商品、改价格与支付方式、实物/虚拟与下载地址、主图上传、上下架 |
| 订单管理 | `orders.php` | 状态筛选、标记已付款、填快递单号发货 |
| 用户管理 | `users.php` | 搜索用户、金币增减（写流水）、查看订单/收藏数 |
| 站点设置 | `settings.php` | 站点名称/标语/版权/备案/客服邮箱、注册送币、每页条数、首页导航 |
| 管理员账号 | `admins.php` | 仅超级管理员：新增/停用/删除账号、重置密码（admin / editor 两种角色） |
| 操作日志 | `logs.php` | 仅超级管理员：谁在什么时间改了什么，可按模块/管理员筛选 |

## 三、文件结构

```
admin/
├── inc/
│   ├── init.php        后台统一入口（页面第一行 require 它）
│   ├── layout.php      页面骨架：侧边栏 + 顶栏 + 内容区 + 提示条
│   └── upload.php      图片上传（白名单后缀 + 真图片校验 + 随机改名）
├── assets/
│   ├── css/admin.css   后台专用样式（与前台同一视觉语言，但样式独立）
│   └── js/admin.js     重复行增删排序、图片预览、删除确认、防重复提交
├── sql/
│   └── install.sql     建表脚本：xm_setting / xm_admin / xm_admin_log（可重复执行）
├── login.php / logout.php / captcha.php   登录（含验证码）
└── index.php / banner.php / goods.php / orders.php / users.php / pages.php / settings.php / admins.php / logs.php
```

配套的公共代码（`inc/` 下）：

- `inc/SettingRepository.php` —— 键值配置读写：后台保存的 Banner / 站点设置存到
  `xm_setting` 表，前台启动时（`inc/bootstrap.php`）覆盖 `inc/config.php` 的默认值。
- `inc/AdminAuth.php` —— 登录认证 / 角色权限 / CSRF 令牌 / 操作日志。
- `inc/GoodsRepository.php`、`inc/OrderRepository.php` —— 新增了后台用的查询与改状态方法。

## 四、安全措施（重点）

1. **密码**：只存 bcrypt 哈希（`password_hash`），数据库里没有明文，后台也无法查看用户/管理员密码。
2. **回库校验**：每次请求都重新查数据库确认管理员状态——停用账号立即生效
   （这个做法迁移自你以前的 `guanligupiao/global.php` 里 `user_shell()` 的思路）。
3. **CSRF**：所有写操作（保存/删除/发货…）必须带隐藏令牌 `_token`，防跨站伪造。
4. **登录防爆破**：图形验证码 + 连续 5 次错误锁 15 分钟。
5. **SQL 注入**：全部查询使用 mysqli 预处理 + 参数绑定。
6. **XSS**：所有输出经 `adm_h()`（htmlspecialchars）转义；Banner 链接过滤 `javascript:` 等协议。
7. **上传**：只允许图片后缀 + `getimagesize()` 二次校验 + 随机文件名。
8. **日志**：所有写操作写 `xm_admin_log`，可追溯。

## 五、常见问题

- **保存后前台没变化？** 按 `Ctrl + F5` 强刷浏览器（前台 HTML/CSS 有缓存）。
- **后台打不开提示 500？** 确认执行过 `admin/sql/install.sql`（缺少 `xm_setting` 等表时部分功能会失败）。
- **想新增 Banner 皮肤？** 往 `css/banner/` 放一个 `skin-你的名字.css`，刷新后台即可在皮肤选项中选到。
- **用户忘记密码？** 后台无法查看密码，让用户走前台 `user/forgot.php` 邮箱验证码重置。

## 六、与旧后台（guanligupiao/）的关系

旧后台保留在原位置未删除，仅供参考。新后台已完整覆盖其功能（内容、用户、充值、
权限、日志），且全部页面重新设计、统一与网站风格一致。
旧后台里值得保留的设计已迁移并在代码注释中标注了出处（如每请求回库校验、`h()` 转义助手思路）。

---

## 七、2026-10-28 第二轮更新

### 新页面
| 页面 | 说明 |
| --- | --- |
| `goods_add.php` | 新增商品：分类/二级标签联动、价格、支付方式、实物/虚拟、主图上传、排序权重、上下架、图文详情。保存成功跳到编辑页。 |
| `mail.php` | 邮件通知：SMTP 状态与配置只读展示（授权码打码）、发送测试邮件、最近验证码记录。 |

### 菜单
- 「商品与交易」新增「新增商品」；「系统设置」新增「邮件通知」。

### 商品编码约定（重要）
- `xie_content.id`：自增主键，内部关联（订单/收藏/编辑），**不要外露**。
- `xie_content.new_code`：对外识别码，详情页 `goods.php?code=…` 用它。
- 新商品由 `GoodsRepository::generateCode()` 生成 8 位短码（去易混字符 + 查重重试），
  也可手工指定（4~40 位小写字母/数字/短横线，`^[a-z0-9][a-z0-9\-]{3,39}$`）。
- 旧数据的 32 位 md5 码不动，详情页照常访问（向后兼容）。
- **创建后不要改 new_code**：改了 = 已发出去的商品链接全部失效。

### 邮件配置
- 全站 SMTP 配置只在 `inc/mail_config.php`（不再读数据库 mailsss 表）。
- 后台 mail.php 只读展示 + 发测试邮件；改配置直接编辑文件，保存即生效。

### 相关新增/变更文件
- `inc/mail_config.php`（新增）　`inc/Mailer.php`（重写：不再读库、补信头、test()）
- `inc/EmailCodeRepository.php`（按用途出邮件文案、失败回滚验证码）
- `inc/LoginThrottle.php` + `xm_login_attempt` 表（登录限速，服务器侧计数）
- `inc/GoodsRepository.php`（create / generateCode / codeExists，adminUpdate 白名单扩充）
- `admin/goods_add.php`（新增）　`admin/goods.php`（编辑页扩充 + 新增入口）
- `admin/inc/init.php`（菜单 + `adm_clean_html()` 富文本过滤）
- `.htaccess`（根/storage/inc/admin/sql/img：目录浏览、日志、脚本执行防护）
- `inc/helpers.php`（`xm_csrf_token/field/check` CSRF 助手）

## 八、富文本编辑器（2026-10-28 第三轮：Jodit 4 替换 KindEditor）

### 为什么换
旧系统的 kindeditor/ 是 4.1.10（2013 年发布），官方早已停止维护，目录里还带着
演示上传脚本等隐患文件（253 个 / 4.2MB），已整体移入
「备份/kindeditor-旧版编辑器…」。新编辑器 **Jodit 4.18**：
- 标准 MIT 协议，免费商用无任何限制（TinyMCE 7 社区版是 GPL-2.0+、CKEditor 5 是 GPL，
  分发代码时有传染约束，不如 MIT 干净）；
- 有源码模式（旧习惯不丢）、表格、插图/视频、全屏、格式刷、字符表、字数统计，中文内置。

### 文件都在哪
| 事项 | 位置 |
| --- | --- |
| 封装 / 初始化 / 工具栏 / 上传逻辑 | `admin/inc/editor.php`（页面里 `adm_editor()` 一行调用） |
| 编辑器本体 | `admin/assets/vendor/jodit/`（1 个 JS + 1 个 CSS，版本与许可说明见目录内 LICENSE-说明.txt） |
| 上传接口 | `admin/editor_upload.php`（登录 + CSRF 头 + 图片白名单 + 服务端随机文件名） |
| 正文排版（前台详情页与编辑器共用） | `css/rich-content.css` |
| 外观微调 | `admin/assets/css/admin.css` 第 16 节 |
| 接入页面 | 商品新增/编辑（完整工具栏）、单页管理（精简工具栏） |

### 使用要点
- 点「图片」按钮 / 直接把图片拖进编辑区 / 粘贴截图，都会自动上传到站点 `img/` 目录；
- 编辑区套的是前台详情页同一份排版样式，所见即所得；
- 图片入库统一存相对路径（`img/xxx.jpg`），换域名不用改数据库；
- 保存前自动处理：本站绝对地址转相对（`adm_editor_normalize()`）
  → 过滤 `<script>` / `onerror` / `javascript:` 等（`adm_clean_html()`）
  → 视频只放行 B 站 / 腾讯视频 / 优酷 / Vimeo / YouTube / 百度地图播放器
    （iframe 白名单在 `admin/inc/init.php` 的 `adm_clean_html()` 里）；
- `adm_upload_image()` 的引用：以前只有商品两个页面各自引入，
  现在 `editor_upload.php` 也直接引入该文件，新增上传类页面记得照做。

### 表情功能（2026-10-29 追加）
- 工具栏「😀 插入表情」按钮（完整版/精简版都有）是 `admin/inc/editor.php`
  里自写的 Jodit 自定义控件（controls.emoji + buildEmojiPopup），Jodit 官方无此插件；
- 表情库 `EMOJI_GROUPS` 就在 editor.php 里，8 组约 157 个，想增删表情直接改那个数组；
- **版权**：插的全是 Unicode 字符（和汉字同性质，操作系统字体渲染），
  不引入任何图片/字体资源，无版权问题、免费商用；
- 插入即写进正文文本，不走上传、不产生文件，`adm_clean_html()` 不会拦截；
- 改动同步回 textarea 的逻辑顺手修了一处既有 bug：原来配置里
  `events.change` 的 this 在 Jodit 4 中不指向实例（getEditorValue 报错），
  已改为实例化后 `inst.events.on('change', ...)` 显式同步。

## 九、在线支付模块（2026-10-29 第四轮：pay/ 多渠道收款）
- 独立目录 **pay/**：驱动接口 + 工厂 + 统一收银台（cashier.php）+ 统一回调（notify.php）
  + 同步回跳（return.php）+ 5 个渠道驱动（drivers/ 一渠道一文件）。
- **渠道**：demo 演示 / wechat_qr 微信个人收款码（无营业执照，人工确认）/
  wechat_official 微信官方 Native（企业/个体户，APIv3）/
  alipay 支付宝官方（企业/个体户，RSA2）/ epay 易支付协议（个人可用第三方）。
- **开关**：后台「站点设置 → 收款渠道」单选（写 site JSON 的 cash_pay_mode，
  PayFactory::currentMode() 读 $GLOBALS['xm_goods_cfg'] 生效值）；渠道凭据在 pay/config.php（文件即文档）。
- 订单绑定渠道后不变（pay_driver 字段），切渠道只影响新订单；个人码模式后台订单页显示
  「用户申明已付 + 渠道」，人工「标记已付款」后发货。
- 安全：回调一律先验签（微信平台证书 RSA+AES-GCM / 支付宝 RSA2 / 易支付 MD5）+
  金额双核对；密钥放 pay/keys/（.htaccess 拦截）；支付日志 storage/pay.log。
- DB：xm_order 新增 pay_driver / claimed_at（admin/sql/upgrade-pay.sql，可重复执行）。
- 已测：demo 全流程、个人码申明+人工确认全流程、未配置渠道友好提示、
  notify 非法驱动 400、伪造回调 fail、签名算法 round-trip 21 项 CLI 自检全过。
- 金币充值（user/index.php 演示直加币）尚未接渠道，列为下一步。

### 金币充值接入（2026-10-30 追加）
- 新页面 **充值管理 recharges.php**（菜单：商品与交易 → 充值管理）：
  充值单列表（带用户/渠道/状态筛选）+「标记到账」。个人收款码渠道的人工
  核实就在这里做；官方渠道回调自动到账无需操作。
- 充值单 xm_recharge 加 pay_driver/claimed_at/paid_at 三列
  （admin/sql/upgrade-recharge.sql），单号 RCH 开头；到账加币以 UPDATE
  影响行数判定，天然防重复。技术细节见 pay/README.md 充值章节。

## 十、客服留言 + 红包 + 充值统计（2026-10-29 第五轮）

本轮把前台原来「联系客服」的假链接做成了完整的留言系统，同时补上红包发放与充值统计。

### 10.1 数据表（`admin/sql/upgrade-chat.sql`，可重复执行）

| 表 | 作用 |
|---|---|
| `xm_chat` | 一个会话 = 用户发起的一次咨询（状态、是否被用户删除、最后一条消息摘要） |
| `xm_chat_message` | 会话里的每条留言 / 回复，逐条记录「用户已读」「管理员已读」 |
| `xm_red_packet` | 一次红包发放 = 一个批次（标题、说明、每人金币、有效期、总份数） |
| `xm_red_packet_item` | 每个用户一条待领取记录（唯一键 `packet_id+user_id`，不会重复发） |

### 10.2 用户端入口

- 首页用户卡「💬 联系客服」→ `user/service.php`；「🎁 领红包」→ `user/gift.php`
- 商品详情页「客服」按钮 → 同上
- 用户中心左侧导航新增「🧧 我的红包」「💬 联系客服」，有未读回复 / 待领红包时显示**红色数字角标**

### 10.3 后台入口

| 菜单 | 文件 | 能做什么 |
|---|---|---|
| 用户与客服 → 客服消息 | `messages.php` | 会话列表（未读优先）、回复、结束聊天、重新打开；菜单上带未读红点 |
| 用户与客服 → 已删除会话 | `messages.php?view=deleted` | 用户从自己列表删掉的会话，记录完整保留，仅查看（不能回复，用户收不到） |
| 用户与客服 → 红包发放 | `redpackets.php` | 给单个/多个/全部用户发金币，设有效期与发放说明；发放记录、领取明细、作废未领取 |
| 商品与交易 → 充值统计 | `recharge_stats.php` | 按时间段/按月/按用户统计充值金额、金币、现金购买，导出 CSV |

### 10.4 规则（改需求先看这里）

- **会话状态**：`open` 进行中 / `closed` 已结束。管理员点「结束聊天」后用户输入框消失，只能「发起新咨询」新建会话；手滑结束可「重新打开」。
- **已读/未读**：打开会话即把对方消息标为已读。未读数 = 对方发的、自己没读的条数，用户端与后台菜单都用它做红点。
- **用户删除**：只写 `user_deleted=1`，数据库不删；用户列表看不到，后台「已删除会话」单独列出并标注。
- **红包**：发放只生成待领取记录，用户点「领取」才加金币；领取在一个事务里完成（明细置已领 → 批次 `claimed_count+1` → 加金币 → 写 `xm_recharge` 流水 `status='gift'`），双击 / 并发只会成功一次。
- **有效期**：`forever` 永久 / `days` N 天后 / `date` 指定日 23:59 截止。过期在读取时惰性标记为 `expired`，不依赖定时任务。
- **作废**：只把该批次 `pending` 的明细改成 `expired`，已领取的不受影响。

### 10.5 新增/变更文件

```
inc/ChatRepository.php          会话 / 消息 / 未读 / 结束 / 用户删除（唯一数据入口）
inc/RedPacketRepository.php     发放 / 领取 / 过期 / 统计
user/_side.php                  用户中心侧边栏（三个页面共用，含红色角标）
user/service.php                客服留言页（会话列表 + 聊天窗口）
user/gift.php                   我的红包（领取 + 领取记录）
user/chat_api.php               用户端 JSON 接口：poll 轮询 / send 发送
js/user-chat.js                 发送、轮询、角标更新、结束后禁用输入
admin/messages.php              后台客服工作台（含已删除视图）
admin/redpackets.php            后台红包发放
admin/recharge_stats.php        后台充值统计 + CSV 导出
admin/sql/upgrade-chat.sql      建表脚本
css/user-center.css             新增第 5~6 节：聊天、红包、红色角标
admin/assets/css/admin.css      新增第 17 节：后台菜单未读角标
pay/RechargeRepository.php      listAll() 支持日期 / 用户筛选，新增 countByStatus()
```

### 10.6 二次开发提示

- 改留言长度上限：`ChatRepository::MAX_LEN`（默认 1000 字）；同时要改 `service.php` 里的 `maxlength`。
- 改「同时进行中的会话数」上限：`ChatRepository::MAX_OPEN_PER_USER`（默认 5）。
- 改红包单人上限：`RedPacketRepository::MAX_COINS`。
- 改聊天气泡样式：`css/user-center.css` 的 `.uc-chat-*`；后台聊天样式在 `admin/messages.php` 顶部 `<style>`（后台样式表只管通用组件）。
- 想加「客服回复后发邮件提醒」，在 `ChatRepository::reply()` 之后调用 `Mailer`（参考 `pay/` 的日志写法）。

## 十一、消息中心 + 消息群发 + 好友系统（2026-10-29 第六轮）

### 11.1 消息体系升级

`xm_chat` 现在承载三类会话（`type` 字段）：

| type | 场景 | 可见性 |
|---|---|---|
| `service` | 用户 ↔ 客服（原有） | 本人 + 后台 |
| `system` | 管理员群发/单发的官方通知 | 本人 + 后台；`allow_reply=0` 时用户只能看不能回 |
| `friend` | 好友私聊 | 仅聊天双方；**后台看不到（隐私）** |

- 好友会话：`user_id`=较小 id，`peer_uid`=较大 id；消息 `sender='user'` + `sender_uid`=真实发送者
- 已读字段角色约定：`read_by_user`=user_id 一方已读；`read_by_admin`=对方（客服/peer）已读
- 未读数全部走 ChatRepository 的角色感知 SQL（用户端红点、后台菜单红点互不干扰）

### 11.2 用户端

| 页面 | 说明 |
|---|---|
| `user/service.php` | 消息中心：全部/客服/通知/好友四类筛选 tab；界面与后台工作台同款（白卡片+橙色内阴影选中+左白右橙气泡） |
| `user/friends.php` | 市集好友：搜索加好友（带附言）、收到申请同意/拒绝、撤回、删除好友、发消息 |
| 首页 Banner 用户卡 | 用户名下方「✉️ 未读消息 红色数字」（原金币/欢迎回来已去掉），点击直达消息中心；「消息中心」快捷入口也有小红点角标 |

### 11.3 后台

| 菜单 | 文件 | 说明 |
|---|---|---|
| 用户与客服 → 消息群发 | `notices.php` | 全部/指定用户发通知；允许回复开关；每批次已读/未读/阅读率/回复数；明细页可看谁读了、直达会话 |
| 用户管理 | users.php | 每行新增「📢 发通知」快捷入口（自动勾选该用户） |

### 11.4 好友规则

- 申请 = `xm_friend` 插两行（双向），同意后 `status='accepted'` 并自动开一条好友会话
- 删除好友 = 两行删除 + 好友会话关闭：**双方都不能再发**（发送时校验 areFriends），旧会话保留为历史
- 重新互加后开一条**新**会话，旧会话仍能在消息中心看到（已结束状态）

### 11.5 二次开发提示

- 改群发上限：`ChatRepository::sendNotice()` 里 500 人上限
- 好友附言长度：`FriendRepository::request()` 里 `xm_cut(...,100)`
- 想给好友聊天加表情/图片：扩展 `sendUserMessage()` 的 normalize 白名单即可，读字段不用动

## 十二、全站体检与安装程序（2026-10-30）

- **索引升级**：`admin/sql/upgrade-index.sql`（可重复执行）给登录邮箱、商品识别码、支付流水号等 8 个高频查询补了索引；新装库由 install/sql/schema.sql 直接自带。
- **数据库配置**：全站只认 `linkglobal/configs/db.config.php`（安装向导自动生成）；`mysqlclass.php` 连接失败写 `storage/db_error.log`，不再向访客泄露报错。
- **安装向导**：`install/index.php`，5 步安装，装完写 `install/installed.lock` 锁定；重装需删锁（会清空数据，向导里有二次警告）。
- **封禁加固**：guanligupiao/（旧后台）、备份/、linkglobal/ 整目录 403；global.php 等 4 个内部文件禁止直连（见根 .htaccess）。
- 会话加固与三处 CSRF 补齐、demo 渠道充值修复、站点名称全局生效修复，详见《操作手册.md》末章。
