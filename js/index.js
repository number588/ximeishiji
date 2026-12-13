/*
 * ============================================================================
 *  版权所有 (c) amulet365
 *  联系邮箱：706306221@qq.com
 *  未经授权，不得复制、传播或用于商业用途。
 * ============================================================================
 */
/* ==========================================================================
   西美市集 · 首页脚本（js/index.js）
   --------------------------------------------------------------------------
   文件作用：首页 / 分类页的全部交互逻辑，共 5 个模块，互相独立、可分别删改
     模块 1  checkSearch()        搜索框空关键词拦截
     模块 2  syncHeaderHeight()   把头部真实高度同步给 CSS 变量 --header-h
     模块 3  Mega Menu 联动       全部分类面板：左侧 hover 切换右侧二级面板
     模块 4  产品区跟随红框       鼠标滑过产品卡，红框平滑跟随
     模块 5  下滑自动加载         仅「下滑加载」模式生效（global.php 的 XM_PAGE_MODE）

   加载方式：页面底部用 <script src="js/index.js"></script> 引入
   --------------------------------------------------------------------------
   ★ 依赖关系（改 HTML 时要注意）：
     · checkSearch 由搜索表单的 onsubmit 调用，所以必须是全局函数 ——
       本文件顶层声明的 function 自动挂到 window 上，直接可用
     · 模块 3 依赖 .mega-category-item[data-panel] 与 .subcat-panel#id 编号一一对应
     · 模块 4 依赖页面上存在唯一的 div.product-hover-ring（见 index.php）
   ★ 样式配合：相关视觉样式都在 css/index.css（红框在模块 19，产品区在模块 18）
   ========================================================================== */


/* --------------------------------------------------------------------------
   模块 1｜搜索框校验
   --------------------------------------------------------------------------
   作用：用户没填关键词就点搜索时，不跳转、不报错，
         让输入框抖一下（加 .is-empty 类，动画见 CSS）提示用户输入。
   返回 false 会阻止表单提交；返回 true 才放行。
   -------------------------------------------------------------------------- */
function checkSearch(form){
    var input = form.querySelector('.search-input');
    var val = (input.value || '').replace(/^\s+|\s+$/g, '');   // 去掉首尾空格
    if(val === ''){
        input.focus();                                         // 焦点回到输入框
        if(input.placeholder){
            input.setAttribute('data-tip','1');
            input.classList.add('is-empty');                   // 触发抖动动画
            setTimeout(function(){
                input.classList.remove('is-empty');            // 1.2 秒后自动取消
                input.removeAttribute('data-tip');
            }, 1200);
        }
        return false;                                          // 阻止提交
    }
    input.value = val;                                         // 去掉两端空格后再提交
    return true;
}


/* --------------------------------------------------------------------------
   模块 2｜头部高度同步
   --------------------------------------------------------------------------
   作用：Mega Menu 面板的 top 用的是 CSS 变量 --header-h（默认 74px）。
         头部内容一旦变化（加链接、换行、改字号），实际高度就未必是 74px，
         面板会出现缝隙或盖住头部。
         这里把 .header 的真实高度量出来写回变量，以后增删头部元素都不用改 CSS。
   时机：脚本执行时、页面 load 完成、窗口缩放时各执行一次。
   -------------------------------------------------------------------------- */
function syncHeaderHeight(){
    var hd = document.querySelector('.header');
    if(!hd) return;                                            // 页面没有头部就跳过
    document.documentElement.style.setProperty('--header-h', hd.offsetHeight + 'px');
}
syncHeaderHeight();
window.addEventListener('load', syncHeaderHeight);
window.addEventListener('resize', syncHeaderHeight);


/* --------------------------------------------------------------------------
   模块 3｜Mega Menu（全部分类）面板联动
   --------------------------------------------------------------------------
   作用：鼠标移到左侧任一分类上时，把右侧对应的二级面板显示出来，
         并给当前分类加 .active 高亮；其余面板隐藏。
   依赖：HTML 里
         .mega-category-item[data-panel="panel-1"]   ← 左侧分类项
         .subcat-panel#panel-1                       ← 右侧对应面板
         两边的编号必须一一对应。
   -------------------------------------------------------------------------- */
var allPanels = document.querySelectorAll('.subcat-panel');
var allItems  = document.querySelectorAll('.mega-category-item');

/* 只显示指定 id 的面板，其余全部隐藏 */
function showPanel(panelId) {
    allPanels.forEach(function(panel) {
        panel.style.display = (panel.id === panelId) ? 'grid' : 'none';
    });
}

/* 给每个左侧分类项绑定"鼠标进入"事件 */
allItems.forEach(function(item) {
    item.addEventListener('mouseenter', function() {
        showPanel(this.getAttribute('data-panel'));            // 切换右侧面板
        allItems.forEach(function(el){ el.classList.remove('active'); });  // 清掉别人的高亮
        this.classList.add('active');                          // 当前项高亮
    });
});

/* 初始状态：显示第一个面板，并高亮第一个分类（没有这一句面板会全空白）
   注意：必须先判断 allItems 是否有元素 —— 万一分类数据为空，
   allItems[0] 是 undefined，直接 .classList 会抛错，
   导致后面所有脚本（含产品区红框）全部不执行 */
showPanel('panel-1');
if (allItems.length > 0) {
    allItems[0].classList.add('active');
}


/* --------------------------------------------------------------------------
   模块 4｜产品区「跟随红框」
   --------------------------------------------------------------------------
   作用：鼠标滑过某张产品卡时，一个圆角红框会平滑移动到那张卡的位置，
         滑到下一张时红框跟过去；鼠标离开整个产品区时红框淡出。
   实现要点：
     · 红框是页面里唯一的 div.product-hover-ring，position:fixed + transform 定位
     · 用 transform 移动而不是改 left/top，走 GPU 合成，不触发重排，动画更顺
     · 滚动时红框不会自己跟着走（fixed 相对视口），所以滚动时要重新对齐一次
     · 用 mousemove 事件委托（不用给每张卡单独绑事件），
       配合 e.target.closest() 找到命中的卡片，卡片再多也只有一个监听器
   -------------------------------------------------------------------------- */
function initProductRing(){
    var grid = document.querySelector('.product-grid');        // 产品网格容器
    var ring = document.querySelector('.product-hover-ring');  // 全站唯一的红框
    if(!grid || !ring) return;                                 // 页面没有产品区就直接退出

    /* 记录当前红框对准的卡片：同一张卡重复触发时直接跳过，省去重复计算 */
    var currentCard = null;

    /* 把红框对准指定卡片（尺寸 + 位置 + 淡入） */
    function moveTo(card){
        var r = card.getBoundingClientRect();
        ring.style.width     = r.width  + 'px';
        ring.style.height    = r.height + 'px';
        /* 末尾的 translateY(var(--ps-lift)) 很关键：
           卡片悬停时会向上浮 --ps-lift，红框必须跟着浮同样的高度，
           否则会比卡片高出一截（两个值都取同一个 CSS 变量，永远同步） */
        ring.style.transform = 'translate(' + r.left + 'px, ' + r.top + 'px)'
                             + ' translateY(var(--ps-lift))';
        ring.classList.add('is-active');                       // 淡入显示
    }

    /* 焦点切到某张卡：只有"换了一张卡"才移动红框 */
    function focusCard(card){
        if(card === currentCard) return;
        currentCard = card;
        moveTo(card);
    }

    /* 鼠标在网格内滑动 → 找到所在卡片 → 红框跟过去 */
    grid.addEventListener('mousemove', function(e){
        var card = e.target.closest('.product-card');          // 从命中元素向上找卡片
        if(card) focusCard(card);
    });

    /* 鼠标离开整个网格 → 红框淡出 */
    grid.addEventListener('mouseleave', function(){
        currentCard = null;
        ring.classList.remove('is-active');
    });

    /* 滚动时红框是固定不动的，需要重新量一次位置（passive 提升滚动性能） */
    window.addEventListener('scroll', function(){
        if(!ring.classList.contains('is-active')) return;
        var current = grid.querySelector('.product-card:hover');   // 当前正悬停的卡
        if(current) moveTo(current);
    }, {passive: true});
}

/* 等 DOM 就绪后再初始化：即使这个 <script> 被挪到 <head> 或页面其他地方，
   产品卡片也一定已经存在，不会出现"绑定了 0 个卡片"的情况 */
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initProductRing);
} else {
    initProductRing();
}


/* --------------------------------------------------------------------------
   模块 5｜商品「下滑自动加载」（无限滚动）
   --------------------------------------------------------------------------
   生效条件：global.php 里 define('XM_PAGE_MODE', 'infinite')
             —— 经典翻页（classic）模式下页面不会输出 #xmLoadMore，本模块自动跳过。

   工作原理：
     1. 页面底部有一条 <div class="product-loadmore" id="xmLoadMore">，
        上面用 data-url / data-next / data-hasmore 记录了接口地址和下一页页码
     2. 用 IntersectionObserver 盯着这条提示，它一进视口（提前 200px）就加载下一页
     3. 请求 inc/ajax_products.php，拿回渲染好的商品卡 HTML，
        直接追加到 .product-grid 末尾（卡片模板与页面完全一致，样式不会跑偏）
     4. 没有更多数据时，把提示文案改成"已经到底啦"并停止监听

   与模块 4 的关系：红框用的是事件委托（绑在 .product-grid 上），
     所以新加载进来的卡片自动就有红框效果，不需要重新绑定。
   -------------------------------------------------------------------------- */
function initInfiniteScroll(){
    var sentinel = document.getElementById('xmLoadMore');   // 底部提示条
    var grid     = document.querySelector('.product-grid'); // 商品网格
    if(!sentinel || !grid) return;                          // 经典翻页模式没有这个元素，直接跳过

    var urlTpl   = sentinel.getAttribute('data-url') || '';
    var nextPage = parseInt(sentinel.getAttribute('data-next'), 10) || 2;
    var hasMore  = sentinel.getAttribute('data-hasmore') === '1';
    var loading  = false;                                   // 防止重复触发

    if(!hasMore) return;

    var textEl = sentinel.querySelector('.loadmore-text');

    /* 加载下一页 */
    function loadMore(){
        if(loading || !hasMore) return;
        loading = true;
        sentinel.classList.add('is-loading');
        if(textEl) textEl.textContent = '加载中…';

        var url = urlTpl.replace('{page}', nextPage);

        fetch(url, {headers: {'X-Requested-With': 'XMLHttpRequest'}})
            .then(function(res){ return res.json(); })
            .then(function(data){
                if(data && data.html){
                    grid.insertAdjacentHTML('beforeend', data.html);   // 追加到网格末尾
                }
                hasMore  = !!(data && data.hasMore);
                nextPage = (data && data.page ? data.page : nextPage) + 1;

                if(hasMore){
                    if(textEl) textEl.textContent = '下滑加载更多';
                }else{
                    if(textEl){ textEl.textContent = '已经到底啦'; textEl.classList.add('is-end'); }
                    if(observer) observer.disconnect();                 // 到底了就不用再监听
                }
            })
            .catch(function(){
                if(textEl) textEl.textContent = '加载失败，点我再试一次';
                /* 失败时允许点击重试 */
                sentinel.addEventListener('click', function handler(){
                    sentinel.removeEventListener('click', handler);
                    loading = false;
                    loadMore();
                });
            })
            .then(function(){
                loading = false;
                sentinel.classList.remove('is-loading');
            });
    }

    /* 盯着提示条：距离视口底部 200px 时提前开始加载，用户几乎感觉不到等待 */
    var observer = null;
    if(window.IntersectionObserver){
        observer = new IntersectionObserver(function(entries){
            if(entries[0].isIntersecting) loadMore();
        }, {rootMargin: '200px'});
        observer.observe(sentinel);
    }else{
        /* 老浏览器兜底：监听滚动，接近底部就加载 */
        window.addEventListener('scroll', function(){
            var rect = sentinel.getBoundingClientRect();
            if(rect.top < window.innerHeight + 200) loadMore();
        }, {passive: true});
    }
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initInfiniteScroll);
} else {
    initInfiniteScroll();
}
