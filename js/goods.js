/*
 * ============================================================================
 *  版权所有 (c) amulet365
 *  联系邮箱：706306221@qq.com
 *  未经授权，不得复制、传播或用于商业用途。
 * ============================================================================
 */
/* ==========================================================================
   js/goods.js —— 商品详情页交互
   --------------------------------------------------------------------------
   模块 1  图片缩略图切换
   模块 2  数量加减（实物商品）
   模块 3  tabs 锚点高亮
   模块 4  立即购买流程
           金币商品 → 购买详情弹窗 → 余额支付(inc/ajax_buy.php)
             实物：成功提示；虚拟：自动弹出「下载详情」弹窗
           现金商品 → 跳转 pay.php 模拟收银台
           已购买(虚拟) → 页面打开时自动弹「下载详情」
   模块 5  收藏按钮（前端演示态）
   模块 6  弹窗开关 / 复制提取码 / 轻提示
   ========================================================================== */

(function () {
    'use strict';

    var page = document.getElementById('goodsPage');
    if (!page) return;

    var CODE    = page.dataset.code;
    var PRICE   = parseFloat(page.dataset.price) || 0;
    var PAY     = page.dataset.pay;      /* coin | cash */
    var GTYPE   = page.dataset.gtype;    /* physical | virtual */
    var LOGGED  = page.dataset.logged === '1';
    var PAID    = page.dataset.paid === '1';
    var SOLDOUT = page.dataset.soldout === '1';
    var PAYOFF  = page.dataset.payoff === '1';   /* 管理员关闭演示且未配置真实渠道 */

    var $ = function (sel) { return document.querySelector(sel); };

    /* ---------- CSRF：登录态下头部模板会输出 window.XM_CSRF ----------
       金币购买、收藏都会改数据，请求体里必须带令牌，否则后端返回「安全校验已过期」。 */
    var CSRF = window.XM_CSRF || '';
    function withCsrf(fd) {
        if (CSRF) { fd.append('_csrf', CSRF); }
        return fd;
    }

    /* ---------- 模块 6：轻提示 / 弹窗 ---------- */
    function toast(msg, isErr) {
        var t = $('#goodsToast');
        t.textContent = msg;
        t.classList.toggle('is-err', !!isErr);
        t.hidden = false;
        clearTimeout(t._timer);
        t._timer = setTimeout(function () { t.hidden = true; }, 2200);
    }

    function openModal(id)  { var m = $(id); if (m) m.hidden = false; }
    function closeModal(id) { var m = $(id); if (m) m.hidden = true; }

    document.addEventListener('click', function (e) {
        /* 点关闭按钮或遮罩空白处关闭 */
        if (e.target.matches('[data-close]')) {
            e.target.closest('.xm-modal-mask').hidden = true;
        } else if (e.target.classList && e.target.classList.contains('xm-modal-mask')) {
            e.target.hidden = true;
        }
        /* 复制按钮 */
        if (e.target.matches('[data-copy]')) {
            var text = e.target.dataset.copy;
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(text).then(function () { toast('提取码已复制'); });
            } else {
                toast('提取码：' + text);
            }
        }
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            closeModal('#buyModal');
            closeModal('#dlModal');
        }
    });

    /* ---------- 模块 1：缩略图切换 ---------- */
    var thumbs = document.querySelectorAll('.goods-thumb');
    var mainImg = $('#galleryImg');
    var ggCount = $('#ggCount');
    /* 只有真实图才参与轮播/放大（占位缩略图 data-src 为空，跳过） */
    var realSrcs = [];
    thumbs.forEach(function (th) { if (th.dataset.src) realSrcs.push(th.dataset.src); });
    var curIdx = 0;

    function showImg(idx) {
        if (!realSrcs.length || !mainImg) return;
        curIdx = (idx + realSrcs.length) % realSrcs.length;
        mainImg.src = realSrcs[curIdx];
        thumbs.forEach(function (th, i) {
            th.classList.toggle('is-active', th.dataset.src === realSrcs[curIdx]);
        });
        if (ggCount) ggCount.textContent = (curIdx + 1) + ' / ' + realSrcs.length;
    }
    thumbs.forEach(function (th) {
        th.addEventListener('click', function () {
            if (!th.dataset.src) return;            /* 占位缩略图不参与切换 */
            showImg(realSrcs.indexOf(th.dataset.src));
        });
    });
    var ggPrev = $('#ggPrev'), ggNext = $('#ggNext');
    if (ggPrev) ggPrev.addEventListener('click', function (e) { e.stopPropagation(); showImg(curIdx - 1); });
    if (ggNext) ggNext.addEventListener('click', function (e) { e.stopPropagation(); showImg(curIdx + 1); });

    /* ---- 自动轮播：仅在真实图 > 1 张时每 4 秒切一张 ---- */
    if (realSrcs.length > 1) {
        var ggTimer = setInterval(function () { showImg(curIdx + 1); }, 4000);
        var galleryBox = $('#galleryMain');
        if (galleryBox) {
            galleryBox.addEventListener('mouseenter', function () { clearInterval(ggTimer); });
            galleryBox.addEventListener('mouseleave', function () { ggTimer = setInterval(function () { showImg(curIdx + 1); }, 4000); });
        }
    }

    /* ---- 点击大图弹出灯箱，放大查看，左右切换 + ESC 关闭 ---- */
    var lightbox = $('#goodsLightbox');
    var lbImg = $('#lbImg'), lbClose = $('#lbClose'), lbPrev = $('#lbPrev'), lbNext = $('#lbNext');
    function openLb(src) {
        if (!lightbox) return;
        if (src) { lbImg.src = src; }
        lightbox.hidden = false;
        document.body.style.overflow = 'hidden';
    }
    function closeLb() {
        if (!lightbox) return;
        lightbox.hidden = true;
        document.body.style.overflow = '';
    }
    if (mainImg && realSrcs.length) {
        mainImg.style.cursor = 'zoom-in';
        mainImg.addEventListener('click', function () { openLb(mainImg.src); });
    }
    if (lbClose) lbClose.addEventListener('click', closeLb);
    if (lightbox) lightbox.addEventListener('click', function (e) { if (e.target === lightbox) closeLb(); });
    if (lbPrev) lbPrev.addEventListener('click', function (e) { e.stopPropagation(); showImg(curIdx - 1); if (lbImg) lbImg.src = realSrcs[curIdx]; });
    if (lbNext) lbNext.addEventListener('click', function (e) { e.stopPropagation(); showImg(curIdx + 1); if (lbImg) lbImg.src = realSrcs[curIdx]; });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && lightbox && !lightbox.hidden) { closeLb(); }
        if (lightbox && !lightbox.hidden && e.key === 'ArrowLeft') { showImg(curIdx - 1); if (lbImg) lbImg.src = realSrcs[curIdx]; }
        if (lightbox && !lightbox.hidden && e.key === 'ArrowRight') { showImg(curIdx + 1); if (lbImg) lbImg.src = realSrcs[curIdx]; }
    });

    /* ---------- 模块 2：数量加减（仅实物） ---------- */
    var qtyInput = $('#qtyInput');
    if (qtyInput) {
        $('#qtyMinus').addEventListener('click', function () {
            qtyInput.value = Math.max(1, parseInt(qtyInput.value, 10) - 1);
        });
        $('#qtyPlus').addEventListener('click', function () {
            qtyInput.value = Math.min(99, parseInt(qtyInput.value, 10) + 1);
        });
    }

    /* ---------- 模块 3：tabs 滚动高亮 ---------- */
    var tabLinks = document.querySelectorAll('.goods-tabs a');
    tabLinks.forEach(function (a) {
        a.addEventListener('click', function () {
            tabLinks.forEach(function (x) { x.classList.remove('is-active'); });
            a.classList.add('is-active');
        });
    });

    /* ---------- 模块 5：收藏（走后端 user/ajax_favorite.php） ---------- */
    var favBtn = $('#favBtn');
    if (favBtn) {
        favBtn.addEventListener('click', function (e) {
            e.preventDefault();
            if (!LOGGED) { needLogin(); return; }

            var fd = new FormData();
            fd.append('goods_id', favBtn.dataset.goodsId || '');
            withCsrf(fd);

            fetch('user/ajax_favorite.php', { method: 'POST', body: fd })
                .then(function (r) { return r.json(); })
                .then(function (d) {
                    if (d.need_login) { needLogin(); return; }
                    if (!d.ok) { toast(d.msg || '操作失败', true); return; }
                    var on = !!d.fav;
                    favBtn.classList.toggle('is-fav', on);
                    favBtn.dataset.active = on ? '1' : '0';
                    favBtn.querySelector('span').textContent = on ? '❤️' : '🤍';
                    toast(d.msg);
                })
                .catch(function () { toast('网络异常，请重试', true); });
        });
    }

    /* ---------- 模块 4：购买流程 ---------- */
    var buyBtn = $('#buyBtn');
    var payCoinBtn = $('#payCoinBtn');

    function needLogin() {
        /* ★ 不自动跳转：弹「请先登录」窗，用户自选 去登录 / 去注册 / 关闭 */
        openModal('#loginModal');
    }

    if (buyBtn) buyBtn.addEventListener('click', function () {
        if (SOLDOUT) { toast('该商品已售罄', true); return; }
        if (PAYOFF && (PAY === 'cash' || PAY === 'reward')) {
            toast('本站暂未开通在线支付，请联系管理员', true); return;
        }
        if (!LOGGED) { needLogin(); return; }

        /* 虚拟商品：一次购买即永久下载，已购直接弹下载详情；
           实物商品：不受「已购」限制，只要还有库存就可反复购买（售罄由 SOLDOUT 拦截） */
        if (PAID && GTYPE === 'virtual') {
            openModal('#dlModal');
            return;
        }

        if (PAY === 'cash' || PAY === 'reward') {
            /* 现金 / 打赏：都走现金收银台（打赏是现金的一种） */
            location.href = 'pay.php?code=' + encodeURIComponent(CODE);
            return;
        }

        /* 金币：弹「购买详情」 */
        var qty = qtyInput ? parseInt(qtyInput.value, 10) : 1;
        var total = PRICE * qty;
        $('#modalTotal').textContent = total.toFixed(2) + (GTYPE === 'virtual' ? ' 金币' : ' 元');
        openModal('#buyModal');
    });

    /* 弹窗内选券 → 实时刷新应付金额 */
    var couponSel = $('#modalCoupon');
    if (couponSel) {
        couponSel.addEventListener('change', function () {
            var amt = parseFloat(couponSel.options[couponSel.selectedIndex].dataset.amt) || 0;
            var final = Math.max(0, PRICE - amt);
            $('#modalTotal').textContent = final.toFixed(2) + (GTYPE === 'virtual' ? ' 金币' : ' 元');
        });
    }

    if (payCoinBtn) {
        payCoinBtn.addEventListener('click', function () {
            payCoinBtn.disabled = true;
            payCoinBtn.textContent = '支付中…';

            var fd = new FormData();
            fd.append('code', CODE);
            var cs = $('#modalCoupon');
            if (cs && cs.value !== '0') { fd.append('coupon_item_id', cs.value); }
            /* 收货地址：把购买弹窗里选用的地址 id 一并提交（0=用默认地址） */
            var addrSel = $('#modalAddress');
            if (addrSel && addrSel.value) { fd.append('address_id', addrSel.value); }
            withCsrf(fd);

            fetch('inc/ajax_buy.php', { method: 'POST', body: fd })
                .then(function (r) { return r.json(); })
                .then(function (d) {
                    payCoinBtn.disabled = false;
                    payCoinBtn.textContent = '余额支付';

                    if (d.need_login) { needLogin(); return; }
                        if (!d.ok) {
                            /* 余额不足 → 引导去充值（用户后台） */
                            if (d.need_recharge) {
                                toast(d.msg, true);
                                setTimeout(function () {
                                    location.href = 'user/recharge.php';
                                }, 1200);
                            } else if (d.need_login) {
                                needLogin();
                            } else {
                                toast(d.msg || '支付失败', true);
                            }
                            return;
                        }

                    closeModal('#buyModal');
                    if (GTYPE === 'virtual') {
                        PAID = true;
                        openModal('#dlModal');           /* 下载详情弹窗 */
                    } else {
                        toast('支付成功，商户将尽快发货');
                    }
                })
                .catch(function () {
                    payCoinBtn.disabled = false;
                    payCoinBtn.textContent = '余额支付';
                    toast('网络异常，请重试', true);
                });
        });
    }

    /* 现金支付回来：goods.php?...&paid=1 → 提示成功；虚拟商品直接弹下载窗 */
    if (new URLSearchParams(location.search).get('paid') === '1') {
        if (GTYPE === 'virtual') {
            openModal('#dlModal');
        } else {
            toast('支付成功，商户将尽快发货');
        }
    }
    /* 从收银台因售罄被拦回来：goods.php?...&soldout=1 → 提示 */
    if (new URLSearchParams(location.search).get('soldout') === '1') {
        toast('该商品已售罄，请看看其它好物', true);
    }
    if (new URLSearchParams(location.search).get('pay_off') === '1') {
        toast('本站暂未开通在线支付，请联系管理员', true);
    }

    /* ---------- 模块 7：相关推荐（滚动到视口自动分批加载） ---------- */
    var relatedGrid = $('#relatedGrid');
    if (relatedGrid) {
        var relatedPage = 0, relatedLoading = false, relatedDone = false;
        var tip = $('#relatedTip'), spinner = $('.goods-related-spinner');

        function loadRelated() {
            if (relatedLoading || relatedDone) return;
            relatedLoading = true;
            relatedPage++;
            tip.hidden = true;
            spinner.hidden = false;

            fetch('inc/ajax_related.php?code=' + encodeURIComponent(CODE) + '&page=' + relatedPage)
                .then(function (r) { return r.json(); })
                .then(function (d) {
                    relatedLoading = false;
                    spinner.hidden = true;
                    if (!d.ok || !d.html) {
                        relatedDone = true;
                        if (relatedPage === 1) {
                            tip.textContent = '暂无相关推荐';
                            tip.hidden = false;
                        } else {
                            tip.textContent = '已经到底啦';
                            tip.hidden = false;
                        }
                        return;
                    }
                    var tmp = document.createElement('div');
                    tmp.innerHTML = d.html;
                    while (tmp.firstChild) {
                        relatedGrid.appendChild(tmp.firstChild);
                    }
                    if (!d.hasMore) {
                        relatedDone = true;
                        tip.textContent = '已经到底啦';
                        tip.hidden = false;
                    } else {
                        tip.hidden = false;
                    }
                })
                .catch(function () {
                    relatedLoading = false;
                    spinner.hidden = true;
                    tip.textContent = '加载失败，请刷新重试';
                    tip.hidden = false;
                });
        }

        /* IntersectionObserver：区块进入视口即加载第一页，滚到底继续加载 */
        var moreBar = $('#relatedMore');
        if ('IntersectionObserver' in window) {
            var io = new IntersectionObserver(function (entries) {
                entries.forEach(function (en) {
                    if (en.isIntersecting) { loadRelated(); }
                });
            }, { rootMargin: '200px' });
            io.observe(moreBar);
        } else {
            window.addEventListener('scroll', function () {
                var rect = moreBar.getBoundingClientRect();
                if (rect.top < window.innerHeight + 200) { loadRelated(); }
            });
        }
    }
    /* ---------- 模块 8：评价「查看更多」（点击分批加载，inc/ajax_reviews.php） ---------- */
    var rvMore = $('#rvMore');
    if (rvMore) {
        rvMore.addEventListener('click', function () {
            if (rvMore.dataset.busy === '1') return;
            rvMore.dataset.busy = '1';
            var page = parseInt(rvMore.dataset.page, 10) + 1;
            var oldText = rvMore.textContent;
            rvMore.textContent = '加载中…';

            fetch('inc/ajax_reviews.php?code=' + encodeURIComponent(CODE) + '&page=' + page)
                .then(function (r) { return r.json(); })
                .then(function (d) {
                    rvMore.dataset.busy = '0';
                    if (!d.ok) {
                        rvMore.textContent = '加载失败，请重试';
                        return;
                    }
                    if (d.html) {
                        var tmp = document.createElement('div');
                        tmp.innerHTML = d.html;
                        while (tmp.firstChild) {
                            document.getElementById('rvList').appendChild(tmp.firstChild);
                        }
                    }
                    rvMore.dataset.page = page;
                    if (d.hasMore) {
                        rvMore.textContent = oldText;
                    } else {
                        rvMore.textContent = '已经到底啦';
                        rvMore.classList.add('is-end');
                    }
                })
                .catch(function () {
                    rvMore.dataset.busy = '0';
                    rvMore.textContent = '加载失败，请重试';
                });
        });
    }
})();
