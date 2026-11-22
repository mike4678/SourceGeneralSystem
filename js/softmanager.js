/* softmanager 模板脚本（安装时自动释放到站点根 /js/softmanager.js）
 * 详情弹窗 / 截图预览。所有来自 data-soft 的字段一律转义后插入，避免存储型 XSS。 */
(function () {
    function esc(s) {
        return String(s == null ? '' : s)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function dialog(opts, fallbackText) {
        if (typeof art === 'undefined' || !art.dialog) {
            alert(fallbackText);
            return false;
        }
        art.dialog(opts);
        return true;
    }

    /* 手机/小屏时不要把桌面尺寸的弹窗硬塞进屏幕 */
    function dialogSize(width, height) {
        var vw = window.innerWidth || document.documentElement.clientWidth || width;
        var vh = window.innerHeight || document.documentElement.clientHeight || height;
        return {
            width: Math.max(280, Math.min(width, vw - 24)),
            height: Math.max(240, Math.min(height, vh - 40))
        };
    }

    document.addEventListener('click', function (ev) {
        var el = ev.target;
        if (!el || !el.classList || !el.classList.contains('soft-detail-btn')) { return; }
        ev.preventDefault();

        var d;
        try { d = JSON.parse(el.getAttribute('data-soft') || '{}'); } catch (e) { return; }

        var logo = d.logo
            ? '<img src="' + esc(d.logo) + '" style="width:64px;height:64px;object-fit:contain;border:1px solid #e6e9ef;border-radius:6px;background:#f2f4f7;vertical-align:middle;margin-right:12px;">'
            : '';

        var html = '<div class="sm-detail">'
            + '<div class="sm-detail-row">' + logo
            + '<span style="font-size:16px;font-weight:600;">' + esc(d.name) + '</span></div>'
            + '<div class="sm-detail-row"><span class="sm-detail-label">版本</span>' + esc(d.ver)
            + '&nbsp;&nbsp;<span class="sm-detail-label">容量</span>' + esc(d.size) + ' KB'
            + '&nbsp;&nbsp;<span class="sm-detail-label">更新时间</span>' + esc(d.time) + '</div>'
            + '<div class="sm-detail-row"><span class="sm-detail-label">简介</span>' + esc(d.syn) + '</div>'
            + '<div class="sm-detail-row"><span class="sm-detail-label">详细介绍</span>'
            + '<div class="sm-detail-intro">' + esc(d.intro || '暂无') + '</div></div>';

        if (d.shots && d.shots.length) {
            html += '<div class="sm-detail-row" style="margin-top:6px;">运行截图（' + d.shots.length + ' 张，点击看大图）'
                + '<div class="sm-shots">';
            for (var i = 0; i < d.shots.length; i++) {
                html += '<img src="' + esc(d.shots[i]) + '" data-shot="' + esc(d.shots[i]) + '">';
            }
            html += '</div></div>';
        }

        html += '<div class="sm-detail-row" style="margin-top:12px;text-align:right;">'
            + '<a href="' + esc(d.down) + '" class="btn btn-primary btn-sm">下载</a></div></div>';

        var sz = dialogSize(760, 480);
        dialog({ title: d.name, content: html, width: sz.width, height: sz.height, lock: true, fixed: true },
            d.name + '\n版本：' + d.ver + '\n容量：' + d.size + ' KB\n简介：' + d.syn);
    });

    /* 截图点击看大图 */
    document.addEventListener('click', function (ev) {
        var img = ev.target;
        if (!img || img.tagName !== 'IMG' || !img.getAttribute('data-shot')) { return; }
        var src = img.getAttribute('data-shot');
        var sz = dialogSize(900, 640);
        dialog({
            title: '查看截图',
            content: '<div style="text-align:center;background:#f2f4f7;padding:6px;">'
                + '<img src="' + esc(src) + '" style="max-width:100%;max-height:60vh;height:auto;"></div>',
            width: sz.width,
            height: sz.height,
            lock: true,
            fixed: true
        }, src);
    });
})();
