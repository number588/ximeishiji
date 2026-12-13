/* ============================================================================
   admin/assets/js/admin.js —— 管理后台交互脚本
   ----------------------------------------------------------------------------
   模块：
     1. 侧边栏折叠（移动端）
     2. 重复行编辑器：添加 / 删除 / 上移 / 下移（Banner 按钮、统计、轮播、广告、
        快捷入口等「一行一条」的表单都用它）
     3. 图片地址实时预览
     4. 危险操作二次确认（删除类按钮统一加 data-confirm）
     5. 表单防重复提交
   说明：全部使用原生 JS，不依赖任何框架/CDN，断网环境也能用。
   ============================================================================ */
(function () {
    'use strict';

    /* ======================================================================
       1. 侧边栏折叠（≤860px 时显示 ☰ 按钮）
       ====================================================================== */
    var menuBtn = document.getElementById('admMenuBtn');
    var side = document.getElementById('admSide');
    if (menuBtn && side) {
        menuBtn.addEventListener('click', function () {
            side.classList.toggle('is-open');
        });
        /* 点击内容区自动收起 */
        document.addEventListener('click', function (e) {
            if (!side.classList.contains('is-open')) return;
            if (side.contains(e.target) || menuBtn.contains(e.target)) return;
            side.classList.remove('is-open');
        });
    }

    /* ======================================================================
       2. 重复行编辑器
       ----------------------------------------------------------------------
       页面结构约定（见 banner.php）：
         <div class="adm-repeat" data-next="2">
             <div class="adm-repeat-rows">
                 <div class="adm-repeat-row">…输入框 name="buttons[0][text]"…</div>
             </div>
             <template class="adm-repeat-tpl">
                 <div class="adm-repeat-row">…name="buttons[__i__][text]"…</div>
             </template>
             <button type="button" class="adm-repeat-add">+ 添加一行</button>
         </div>
       添加：克隆模板 → 把 __i__ 换成当前序号 → 插入 → 序号 +1
       ====================================================================== */
    document.addEventListener('click', function (e) {
        var addBtn = e.target.closest('.adm-repeat-add');
        if (addBtn) {
            var box = addBtn.closest('.adm-repeat');
            var tpl = box.querySelector('.adm-repeat-tpl');
            var rows = box.querySelector('.adm-repeat-rows');
            if (!tpl || !rows) return;

            var idx = parseInt(box.dataset.next || '0', 10);
            var html = tpl.innerHTML.replace(/__i__/g, String(idx));
            var tmp = document.createElement('div');
            tmp.innerHTML = html.trim();
            var row = tmp.firstElementChild;
            rows.appendChild(row);
            box.dataset.next = String(idx + 1);

            /* 新行第一个输入框自动聚焦，方便连续录入 */
            var firstInput = row.querySelector('input, select, textarea');
            if (firstInput) firstInput.focus();
            return;
        }

        /* 删除一行 */
        var delBtn = e.target.closest('.adm-repeat-del');
        if (delBtn) {
            var row2 = delBtn.closest('.adm-repeat-row');
            var box2 = delBtn.closest('.adm-repeat');
            if (!row2) return;
            /* 至少保留一行，避免整块表单消失 */
            var count = box2.querySelectorAll('.adm-repeat-row').length;
            if (count <= 1) {
                /* 保留一行时只清空内容 */
                row2.querySelectorAll('input, textarea').forEach(function (el) { el.value = ''; });
                return;
            }
            row2.parentNode.removeChild(row2);
            return;
        }

        /* 上移 / 下移（调整顺序 = 调整前台显示顺序） */
        var upBtn = e.target.closest('.adm-repeat-up');
        if (upBtn) {
            var r = upBtn.closest('.adm-repeat-row');
            if (r && r.previousElementSibling) {
                r.parentNode.insertBefore(r, r.previousElementSibling);
            }
            return;
        }
        var downBtn = e.target.closest('.adm-repeat-down');
        if (downBtn) {
            var r2 = downBtn.closest('.adm-repeat-row');
            if (r2 && r2.nextElementSibling) {
                r2.parentNode.insertBefore(r2.nextElementSibling, r2);
            }
        }
    });

    /* ======================================================================
       3. 图片地址实时预览
       ----------------------------------------------------------------------
       用法：<input data-preview="预览图 id" ...> + <img id="预览图">
       输入框变化时把值赋给预览图；为空则显示占位文字。
       ====================================================================== */
    document.addEventListener('input', function (e) {
        var input = e.target.closest('[data-preview]');
        if (!input) return;
        var img = document.getElementById(input.dataset.preview);
        if (!img) return;
        var url = input.value.trim();
        if (url === '') {
            img.removeAttribute('src');
            img.style.display = 'none';
            return;
        }
        img.style.display = 'block';
        img.src = url;
    });

    /* ======================================================================
       4. 危险操作二次确认
       ----------------------------------------------------------------------
       用法：<button data-confirm="确定删除这条内容？">删除</button>
       （不能写成 onclick="return confirm(...)"，那样容易被绕过且难维护）
       ====================================================================== */
    document.addEventListener('click', function (e) {
        var el = e.target.closest('[data-confirm]');
        if (!el) return;
        if (!window.confirm(el.dataset.confirm)) {
            e.preventDefault();
            e.stopPropagation();
        }
    });

    /* ======================================================================
       5. 表单防重复提交：提交后按钮置灰 + 文字变化
       ====================================================================== */
    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (!form || form.dataset.noLock === '1') return;
        var btn = form.querySelector('button[type="submit"]');
        if (!btn) return;
        btn.dataset.oldText = btn.textContent;
        btn.disabled = true;
        btn.textContent = '处理中…';
    });

    /* ======================================================================
       6. 商品轮播图编辑器（编辑页 / 新增页共用）
          - 点「＋」选图，本地即时预览，最多 10 张
          - 点每张右上角 × 删除（已保存的图从 keep_images 里移除）
          - 新选的图走 multiple 文件输入框 images[]，随表单提交
       ====================================================================== */
    (function () {
        var box = document.getElementById('galleryEditor');
        var add = document.getElementById('galleryAdd');
        var input = document.getElementById('galleryInput');
        var counter = document.getElementById('galleryCount');
        if (!box || !add || !input) return;
        var MAX = 10;

        function refresh() {
            var items = box.querySelectorAll('.xm-gallery-item');
            if (counter) counter.textContent = items.length;
            var full = items.length >= MAX;
            add.style.display = full ? 'none' : '';
        }
        refresh();

        add.addEventListener('click', function () { input.click(); });

        input.addEventListener('change', function () {
            var picked = Array.prototype.slice.call(input.files || []);
            var room = MAX - box.querySelectorAll('.xm-gallery-item').length;
            if (picked.length > room) {
                alert('最多只能再有 ' + room + ' 张图片，多余的已忽略。');
                picked = picked.slice(0, room);
            }
            picked.forEach(function (file) {
                if (!/^image\//.test(file.type)) return;
                var wrap = document.createElement('div');
                wrap.className = 'xm-gallery-item';
                var img = document.createElement('img');
                img.src = URL.createObjectURL(file);
                wrap.appendChild(img);
                var del = document.createElement('button');
                del.type = 'button';
                del.className = 'xm-gallery-del';
                del.textContent = '×';
                del.title = '移除这张';
                wrap.appendChild(del);
                /* 新图通过重建 FileList 不能在表单里直接保留单文件引用，
                   采用 dataTransfer 累加到 input.files，保证随表单提交 */
                box.insertBefore(wrap, add);
            });
            /* 用 DataTransfer 把「保留的旧图之外的新文件」重新装回 input */
            try {
                var dt = new DataTransfer();
                var existingNew = input._xmNewFiles || [];
                existingNew = existingNew.concat(picked);
                existingNew.forEach(function (f) { dt.items.add(f); });
                input._xmNewFiles = existingNew;
                input.files = dt.files;
            } catch (e) { /* 老浏览器不支持 DataTransfer 时，取前若干张也能提交 */ }
            refresh();
        });

        box.addEventListener('click', function (e) {
            var del = e.target.closest('.xm-gallery-del');
            if (!del) return;
            var item = del.closest('.xm-gallery-item');
            if (!item) return;
            /* 若是新预览图（没有 hidden keep 字段），同步从 input 新文件列表移除 */
            var keepField = item.querySelector('input[name="keep_images[]"]');
            if (!keepField && input._xmNewFiles && input._xmNewFiles.length) {
                var idx = Array.prototype.indexOf.call(box.querySelectorAll('.xm-gallery-item'), item);
                var newIdx = idx - box.querySelectorAll('input[name="keep_images[]"]').length;
                if (newIdx >= 0) input._xmNewFiles.splice(newIdx, 1);
                try {
                    var dt2 = new DataTransfer();
                    input._xmNewFiles.forEach(function (f) { dt2.items.add(f); });
                    input.files = dt2.files;
                } catch (e2) {}
            }
            item.remove();
            refresh();
        });
    })();

    /* ======================================================================
       7. 商品类型 / 上架状态 联动（goods.php / goods_add.php）
          - 选「信息文章」：价格留空时自动填 1.00，隐藏下载地址
          - 上架状态 select 选中后按值染成绿 / 红，看得清楚
       ====================================================================== */
    (function () {
        var gts = document.querySelectorAll('input[name="xm_goods_type"]');
        var price = document.getElementById('xm_price');
        var dlField = null;
        var dlInput = document.getElementById('xm_download_url');
        if (dlInput) dlField = dlInput.closest('.adm-field');

        function applyGoodsType() {
            var picked = '';
            gts.forEach(function (r) { if (r.checked) picked = r.value; });
            if (picked === 'article') {
                if (price && (price.value === '' || parseFloat(price.value) === 0)) price.value = '1.00';
                if (dlField) { dlField.style.display = 'none'; if (dlInput) dlInput.removeAttribute('name'); }
            } else {
                if (dlField) { dlField.style.display = ''; if (dlInput) dlInput.setAttribute('name', 'xm_download_url'); }
            }
        }
        if (gts.length) {
            gts.forEach(function (r) { r.addEventListener('change', applyGoodsType); });
            applyGoodsType();
        }

        /* 上架状态 select 染色 */
        function paintShelf() {
            var sel = document.getElementById('con_onoff');
            if (!sel) return;
            var on = sel.value === '1';
            sel.style.color = on ? '#0a8f3c' : '#d64541';
            sel.style.fontWeight = '700';
            sel.style.background = on ? '#eafaf0' : '#fdeeee';
        }
        var shelf = document.getElementById('con_onoff');
        if (shelf) { shelf.addEventListener('change', paintShelf); paintShelf(); }
    })();

    /* ======================================================================
       8. 管理员权限：选「超级管理员」时隐藏板块勾选框（admins.php）
       ====================================================================== */
    (function () {
        var roleEditor = document.getElementById('roleEditor');
        var permsBox = document.getElementById('permsBox');
        if (!roleEditor || !permsBox) return;
        var radios = document.querySelectorAll('input[name="role"]');
        function toggle() {
            var isEditor = !!roleEditor.checked;
            permsBox.style.display = isEditor ? '' : 'none';
            var boxes = permsBox.querySelectorAll('input[type="checkbox"]');
            boxes.forEach(function (b) { b.disabled = !isEditor; });
        }
        radios.forEach(function (r) { r.addEventListener('change', toggle); });
        toggle();
    })();
})();
