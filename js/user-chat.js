/*
 * ============================================================================
 *  版权所有 (c) amulet365
 *  联系邮箱：706306221@qq.com
 *  未经授权，不得复制、传播或用于商业用途。
 * ============================================================================
 */
/* ============================================================================
   js/user-chat.js —— 用户中心「联系客服」交互
   ----------------------------------------------------------------------------
   负责四件事（页面：user/service.php，接口：user/chat_api.php）：
     1. 发送留言：表单提交改为 AJAX，发完立即上屏，不刷新页面
     2. 轮询新回复：每 6 秒问一次有没有比最后一条更新的消息
     3. 新回复时更新左侧「联系客服」红色数字角标
     4. 客服结束会话 → 输入框禁用 + 提示，只能新建会话
   说明：原生 JS，无依赖；AJAX 失败时自动退回普通表单提交，功能不会丢。
   ========================================================================== */
(function () {
    'use strict';

    var api = window.XM_CHAT_API || 'chat_api.php';
    var body = document.getElementById('chatBody');
    var form = document.getElementById('chatSendForm');

    /* ---------- 0. 打开页面先滚到底部 ---------- */
    function scrollBottom() {
        if (body) {
            body.scrollTop = body.scrollHeight;
            var anchor = document.getElementById('chatBottom');
            if (anchor && anchor.scrollIntoView) {
                anchor.scrollIntoView({ block: 'end' });
            }
        }
    }
    scrollBottom();

    /* ---------- 1. 新建咨询表单展开 / 收起 ---------- */
    var newForm = document.getElementById('chatNewForm');

    function openNewForm() {
        if (!newForm) { return; }
        newForm.hidden = false;
        var ta = newForm.querySelector('textarea');
        if (ta) {
            ta.focus();
            ta.scrollIntoView({ block: 'center', behavior: 'smooth' });
        }
    }
    ['chatNewBtn', 'chatNewBtn2'].forEach(function (id) {
        var btn = document.getElementById(id);
        if (btn) { btn.addEventListener('click', openNewForm); }
    });
    var newCancel = document.getElementById('chatNewCancel');
    if (newCancel && newForm) {
        newCancel.addEventListener('click', function () { newForm.hidden = true; });
    }

    /* ---------- 2. 侧边栏角标 ---------- */
    function setNavBadge(n) {
        var link = document.querySelector('.uc-nav a[href="service.php"]');
        if (!link) { return; }
        var badge = link.querySelector('.uc-badge');
        n = parseInt(n, 10) || 0;

        if (n <= 0) {
            if (badge) { badge.parentNode.removeChild(badge); }
            return;
        }
        if (!badge) {
            badge = document.createElement('span');
            badge.className = 'uc-badge uc-badge--dot';
            link.appendChild(badge);
        }
        badge.textContent = n > 99 ? '99+' : n;
    }

    /* ---------- 3. 渲染一条消息 ---------- */
    function appendMessage(m) {
        var anchor = document.getElementById('chatBottom');
        if (!body || !anchor) { return; }

        var mine = m.mine === 1 || m.mine === true || m.sender === 'user';
        var peer = body.dataset.peerLabel || '对方';

        var row = document.createElement('div');
        row.className = 'uc-chat-row ' + (mine ? 'is-user' : 'is-admin');

        var bubble = document.createElement('div');
        bubble.className = 'uc-chat-bubble';
        bubble.textContent = m.content;          /* textContent 自动防 XSS */

        var meta = document.createElement('div');
        meta.className = 'uc-chat-meta';
        meta.textContent = (mine ? '我' : peer) + ' · ' + m.time;

        row.appendChild(bubble);
        row.appendChild(meta);
        body.insertBefore(row, anchor);
        scrollBottom();
    }

    /* ---------- 4. 发送留言（AJAX，失败退回原生提交） ---------- */
    var sending = false;

    function setSending(state, btn) {
        sending = state;
        if (btn) {
            btn.disabled = state;
            btn.textContent = state ? '发送中…' : '发送';
        }
    }

    if (form) {
        form.addEventListener('submit', function (e) {
            if (sending) { e.preventDefault(); return; }

            var ta = document.getElementById('chatInput');
            var btn = document.getElementById('chatSendBtn');
            var hint = document.getElementById('chatHint');
            var text = (ta && ta.value || '').trim();

            if (!text) {
                e.preventDefault();
                if (hint) { hint.textContent = '请先输入内容'; }
                return;
            }

            e.preventDefault();
            setSending(true, btn);

            var fd = new FormData(form);
            fd.set('content', text);

            fetch(api + '?action=send', {
                method: 'POST',
                body: fd,
                headers: { 'X-Requested-With': 'fetch' },
                credentials: 'same-origin'
            })
                .then(function (r) { return r.json(); })
                .then(function (d) {
                    setSending(false, btn);

                    if (!d || !d.ok) {
                        if (d && d.login) {
                            location.href = 'login.php?back=service.php';
                            return;
                        }
                        if (hint) { hint.textContent = (d && d.msg) || '发送失败，请重试'; }
                        return;
                    }

                    appendMessage(d.msg);
                    if (ta) { ta.value = ''; ta.focus(); }
                    if (hint) { hint.textContent = '最多 1000 字，请勿发送密码等敏感信息'; }

                    var last = body ? parseInt(body.dataset.lastId || '0', 10) : 0;
                    if (d.msg && d.msg.id > last && body) {
                        body.dataset.lastId = String(d.msg.id);
                    }
                })
                .catch(function () {
                    /* 网络异常：交给浏览器原生提交，保证消息不丢 */
                    setSending(false, btn);
                    form.submit();
                });
        });

        /* Ctrl + Enter 快捷发送 */
        var input = document.getElementById('chatInput');
        if (input) {
            input.addEventListener('keydown', function (e) {
                if ((e.ctrlKey || e.metaKey) && e.key === 'Enter') {
                    e.preventDefault();
                    if (form.requestSubmit) { form.requestSubmit(); } else { form.submit(); }
                }
            });
        }
    }

    /* ---------- 5. 轮询新回复 ---------- */
    if (!body) { return; }

    var chatId = body.dataset.chatId;
    var status = body.dataset.status;
    if (!chatId || status !== 'open') { return; }

    var timer = null;

    function poll() {
        var after = parseInt(body.dataset.lastId || '0', 10);
        var url = api + '?action=poll&id=' + encodeURIComponent(chatId) + '&after=' + after;

        fetch(url, { credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (!d || !d.ok) {
                    if (d && d.login) {
                        location.href = 'login.php?back=service.php';
                        return;
                    }
                    return;
                }

                if (d.msgs && d.msgs.length) {
                    d.msgs.forEach(function (m) {
                        appendMessage(m);
                        if (m.id > parseInt(body.dataset.lastId || '0', 10)) {
                            body.dataset.lastId = String(m.id);
                        }
                    });
                }

                setNavBadge(d.unread || 0);

                /* 客服在后台结束了会话：刷新页面，把输入框换成「发起新咨询」 */
                if (d.status && d.status !== 'open') {
                    clearInterval(timer);
                    location.reload();
                }
            })
            .catch(function () { /* 断网静默，下次再试 */ });
    }

    timer = setInterval(poll, 6000);
    /* 切回标签页立刻拉一次，避免等待 */
    document.addEventListener('visibilitychange', function () {
        if (!document.hidden) { poll(); }
    });
})();
