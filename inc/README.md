<!--
版权所有 (c) amulet365
联系邮箱：706306221@qq.com
未经授权，不得复制、传播或用于商业用途。
-->

# inc/ 目录说明（首页 + 分类页 的 PHP 逻辑集中营）

> 目标：**以后改功能/改查询，只动 inc/ 里的文件；index.php / catalog.php 只保留页面骨架（HTML），样式不会被误改。**

## 一、文件清单

| 文件 | 作用 | 什么时候改它 |
| --- | --- | --- |
| `bootstrap.php` | 统一入口，按顺序加载下面所有文件 | 新增 PHP 文件时在这里加一行 require |
| `config.php` | 所有可调配置：每页条数、字段映射、图片目录、链接规则、标题文字、导航 | **改显示效果时，90% 的情况只改这里** |
| `helpers.php` | 通用小工具（安全输出、中文截断、标签拆分/过滤、占位图、星级、URL、页码） | 需要新的字符串/图片处理函数时 |
| `ShowcaseRepository.php` | 商品数据：查 `xie_content`，支持分页与筛选 | 改 SQL（排序、筛选、取哪些字段）时 |
| `CategoryRepository.php` | 分类数据：`xie_type`（一级）+ `pro_tag`（二级），可取单个分类名 | 改分类/标签查询条件时 |
| `Pager.php` | 分页渲染器：经典翻页 / 下滑加载（开关在 global.php） | 换分页逻辑时 |
| `ajax_products.php` | 「下滑加载」的数据接口，返回下一页商品卡 HTML | 一般不用改 |
| `tpl_header.php` | 公共头部模板函数 `xm_render_header()` | 改头部结构时 |
| `tpl_product_card.php` | 单张商品卡模板 `xm_render_product_card()`（三处共用） | 改卡片结构时 |
| `tpl_showcase.php` | 商品区模板 `xm_render_showcase()`（含分页区） | 改商品区结构时 |
| `README.md` | 本说明 | — |

页面骨架（index.php / catalog.php 都是这个套路）：

```php
require_once __DIR__ . '/inc/bootstrap.php';
$all_first_categories = CategoryRepository::fetchMenuTree();       // 分类菜单
$products   = ShowcaseRepository::fetchPaged($filters, $page, $size);
$pager_html = Pager::render($total, $page, $size, $url, $filters);
xm_render_header($all_first_categories);
xm_render_showcase($products, $title, $more_url, $pager_html);
```

## 二、两个页面怎么分工

| 页面 | 标题位置显示什么 | 数据源 |
| --- | --- | --- |
| `index.php` | 「每日热销」（`$xm_default_title`，在 config.php 改） | 全部上架内容 |
| `catalog.php?mulu=8` | 自动显示分类名，如「五金装饰/门锁」 | `key_biao = 8` 的内容 |
| `catalog.php?keywords=板材` | 自动显示「搜索：板材」 | 标题/关键词里含关键词的内容 |

> `mulu` 对应 `pro_tag.tag_id`，也就是 `xie_content.key_biao`（与后台分类一致）。

## 三、分页：两种模式，一个开关

开关在 **`global.php`**（不在 inc 里，方便一眼看到）：

```php
define('XM_PAGE_MODE', 'classic');    // ① 点击翻页
define('XM_PAGE_MODE', 'infinite');   // ② 下滑自动加载
```

| 模式 | 用什么实现 | 每页条数 |
| --- | --- | --- |
| `classic` | 根目录 `page.class.php` 生成页码 + `css/fenye.css` 样式 | `config.php` 的 `$xm_page_cfg['size']`（默认 18） |
| `infinite` | 底部一条 `.product-loadmore`，`js/index.js` 模块 5 监听滚动，请求 `inc/ajax_products.php` | 同上 |

两种模式都只在「数据多于一页」时才出现，只有一页时不显示任何分页条。

## 四、数据从哪来

商品流 SQL（在 `ShowcaseRepository` 里，分页与筛选都走参数绑定）：

```sql
select `id`,`followid`,`fid`,`type`,`title`,`keywords`,`da_ta`,`xie_numbers`,`xie_brief`,
       `key_biao`,`new_pic`,`new_rank`,`new_showpic`,`new_code`,`new_website`,`addresss`,`star1`
from `xie_content`
where `con_onoff`='1' and `type`<>'6' [and `key_biao`=?] [and (`title` like ? or `keywords` like ?)]
order by `lists` DESC
limit ? offset ?
```

### 数据库字段 → 卡片四组文字的对应关系

| 卡片位置 | CSS 类 | 取的字段 | 在 config.php 里改 |
| --- | --- | --- | --- |
| ① 图片 | `.product-media img` | `new_showpic`（拼上 `img/` 目录） | `img_dir` |
| ② 标题 | `.product-name` | `title` | `$xm_field_map['name']` |
| ③ 标签 | `.product-tag` | `keywords`（按逗号拆分，过滤地区词/超长词） | `tags_limit` / `tags_exclude` / `tags_max_len` |
| ④ 价格 | `.price-now` | `xie_numbers`（本表暂无真实售价，用它占位） | `$xm_field_map['price']`、`price_symbol` |
| ④ 右侧销量 | `.price-sales` | `star1`（1~5 → ★★★） | `$xm_field_map['sales']` |

> ⚠️ 表里目前**没有**真实的价格和销量字段。若以后新增了（如 `new_price`、`new_sales`），
> 只要把 `config.php` 里 `$xm_field_map` 对应值改成新字段名即可，页面模板不用动。

## 五、常用调整（改 config.php 一行即可）

```php
$xm_page_cfg['size']             = 18;      // 每页几条（翻页 / 每次下滑加载几条）
$xm_default_title                = '每日热销'; // 首页商品区标题（分类页会自动换成分类名）
$xm_showcase_cfg['title_limit']  = 24;      // 标题最多几个字，超出加"…"；0=不截断
$xm_showcase_cfg['tags_limit']   = 3;       // 每张卡片几个标签
$xm_showcase_cfg['price_symbol'] = '¥';     // 价格前缀；想显示"人气 23"就改成 '人气 '
$xm_showcase_cfg['img_dir']      = 'img/';  // 商品图片目录（相对站点根）
$xm_hero_enabled                 = false;   // 是否显示首屏 Banner
```

详情页链接规则：

```php
'detail_rules' => array(
    '_default' => 'article_1-{code}-{type}.html',  // {code}=new_code   {type}=type
    13         => 'topnews2-{code}-{type}.html',   // 特殊 type 走单独规则
),
```

## 六、图片说明

- 数据库 `new_showpic` 只存文件名（如 `c79217.jpg`），完整路径 = `img_dir + 文件名`。
- 站点根目录已有 `img/` 目录，卡片会显示真实图片；
  文件名对不上时自动回退成内置 SVG 占位图，不会破图。

## 七、安全与容错

- 所有输出到页面的内容都经过 `xm_text()` 转义（防 XSS）。
- 数量、ID、页码一律用 `xm_int()` 强转，SQL 全部用预处理 + 参数绑定（防注入）；
  关键词搜索里的 `%`、`_` 做了转义，不会被当成通配符。
- 数据库连不上或查询报错时：返回空数组（页面其它部分照常渲染，不破坏样式）；
  需要排查时把 `config.php` 的 `$xm_fallback_enabled` 改成 `true`，页面源码里会输出错误注释。
