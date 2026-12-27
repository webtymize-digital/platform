/* Webtymize HRM: özel tarih seçici.
   <input type="date"> alanlarını gg.aa.yyyy görünümlü bir alan + açılır takvimle değiştirir.
   Formla gönderilen gerçek değer (ISO, yyyy-aa-gg) özgün alanda kalır; özgün alan gizlenir. */
(function () {
    'use strict';
    var MONTHS = ['Ocak', 'Şubat', 'Mart', 'Nisan', 'Mayıs', 'Haziran', 'Temmuz', 'Ağustos', 'Eylül', 'Ekim', 'Kasım', 'Aralık'];
    var DAYS = ['Pt', 'Sa', 'Ça', 'Pe', 'Cu', 'Ct', 'Pz'];
    var pad = function (n) { return (n < 10 ? '0' : '') + n; };
    var iso = function (d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); };
    var parseIso = function (v) {
        var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(v || ''); if (!m) return null;
        var d = new Date(+m[1], +m[2] - 1, +m[3]);
        return d.getFullYear() === +m[1] && d.getMonth() === +m[2] - 1 && d.getDate() === +m[3] ? d : null;
    };
    var show = function (v) { var d = parseIso(v); return d ? pad(d.getDate()) + '.' + pad(d.getMonth() + 1) + '.' + d.getFullYear() : ''; };
    var parseTr = function (t) {
        var m = /^\s*(\d{1,2})[.\/-](\d{1,2})[.\/-](\d{4})\s*$/.exec(t || ''); if (!m) return '';
        var d = parseIso(m[3] + '-' + pad(+m[2]) + '-' + pad(+m[1])); return d ? iso(d) : '';
    };

    var pop = null, active = null;

    function closePop() { if (pop) { pop.remove(); pop = null; active = null; } }

    function openPop(ctx) {
        closePop();
        active = ctx;
        var base = parseIso(ctx.orig.value) || new Date();
        var view = new Date(base.getFullYear(), base.getMonth(), 1);
        pop = document.createElement('div');
        pop.className = 'dp-pop';
        pop.setAttribute('role', 'dialog');
        document.body.appendChild(pop);
        draw();
        place();

        function draw() {
            var min = ctx.orig.getAttribute('min'), max = ctx.orig.getAttribute('max');
            var sel = ctx.orig.value, today = iso(new Date());
            var first = (new Date(view.getFullYear(), view.getMonth(), 1).getDay() + 6) % 7;
            var days = new Date(view.getFullYear(), view.getMonth() + 1, 0).getDate();
            var html = '<div class="dp-head"><button type="button" class="dp-nav" data-d="-1" aria-label="Önceki ay">‹</button>' +
                '<span class="dp-title">' + MONTHS[view.getMonth()] + ' ' + view.getFullYear() + '</span>' +
                '<button type="button" class="dp-nav" data-d="1" aria-label="Sonraki ay">›</button></div><div class="dp-grid">';
            DAYS.forEach(function (d) { html += '<span class="dp-dow">' + d + '</span>'; });
            for (var i = 0; i < first; i++) html += '<span></span>';
            for (var n = 1; n <= days; n++) {
                var v = view.getFullYear() + '-' + pad(view.getMonth() + 1) + '-' + pad(n);
                var off = (min && v < min) || (max && v > max);
                html += '<button type="button" class="dp-day' + (v === sel ? ' sel' : '') + (v === today ? ' today' : '') + '"' + (off ? ' disabled' : '') + ' data-v="' + v + '">' + n + '</button>';
            }
            html += '</div><div class="dp-foot"><button type="button" class="dp-link" data-act="today">Bugün</button>' +
                (ctx.vis.required ? '' : '<button type="button" class="dp-link" data-act="clear">Temizle</button>') + '</div>';
            pop.innerHTML = html;
        }

        pop.addEventListener('mousedown', function (e) { e.preventDefault(); });
        pop.addEventListener('click', function (e) {
            var t = e.target.closest('button'); if (!t) return;
            if (t.dataset.d) { view = new Date(view.getFullYear(), view.getMonth() + (+t.dataset.d), 1); draw(); return; }
            if (t.dataset.v) { ctx.set(t.dataset.v); closePop(); return; }
            if (t.dataset.act === 'today') {
                var now = iso(new Date()), min = ctx.orig.getAttribute('min'), max = ctx.orig.getAttribute('max');
                if ((min && now < min) || (max && now > max)) return;
                ctx.set(now); closePop();
            }
            if (t.dataset.act === 'clear') { ctx.set(''); closePop(); }
        });
    }

    function place() {
        if (!pop || !active) return;
        var r = active.vis.getBoundingClientRect();
        var top = r.bottom + window.scrollY + 6, left = r.left + window.scrollX;
        var w = pop.offsetWidth || 288;
        if (left + w > window.scrollX + document.documentElement.clientWidth - 8) left = window.scrollX + document.documentElement.clientWidth - w - 8;
        if (r.bottom + (pop.offsetHeight || 320) > window.innerHeight && r.top > (pop.offsetHeight || 320)) top = r.top + window.scrollY - pop.offsetHeight - 6;
        pop.style.top = top + 'px'; pop.style.left = Math.max(8, left) + 'px';
    }

    function enhance(orig) {
        if (orig.dataset.dp) return;
        orig.dataset.dp = '1';
        var vis = document.createElement('input');
        vis.type = 'text'; vis.className = orig.className; vis.placeholder = 'gg.aa.yyyy';
        vis.autocomplete = 'off'; vis.inputMode = 'numeric'; vis.maxLength = 10;
        vis.required = orig.required; vis.disabled = orig.disabled; vis.readOnly = orig.readOnly;
        if (orig.getAttribute('style')) vis.setAttribute('style', orig.getAttribute('style'));
        if (orig.id) { vis.id = orig.id; orig.removeAttribute('id'); orig.dataset.dpFor = vis.id; }
        vis.setAttribute('data-dp-vis', '1');

        var proto = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value');
        var ctx = {
            orig: orig, vis: vis,
            set: function (v) { proto.set.call(orig, v); vis.value = show(v); orig.dispatchEvent(new Event('input', { bubbles: true })); orig.dispatchEvent(new Event('change', { bubbles: true })); }
        };
        orig.type = 'hidden';
        orig.required = false;
        proto.set.call(orig, orig.getAttribute('value') || proto.get.call(orig) || '');
        vis.value = show(proto.get.call(orig));
        // Koddan atanan değerler görünür alana da yansısın
        Object.defineProperty(orig, 'value', {
            configurable: true,
            get: function () { return proto.get.call(orig); },
            set: function (v) { proto.set.call(orig, v); vis.value = show(v); }
        });
        orig.parentNode.insertBefore(vis, orig.nextSibling);

        var commit = function () {
            var v = vis.value.trim() === '' ? '' : parseTr(vis.value);
            if (vis.value.trim() !== '' && v === '') { vis.setCustomValidity('Tarihi gg.aa.yyyy biçiminde yazın.'); vis.reportValidity(); return; }
            vis.setCustomValidity('');
            if (v !== proto.get.call(orig)) ctx.set(v); else vis.value = show(v);
        };
        vis.addEventListener('focus', function () { if (!vis.readOnly && !vis.disabled) openPop(ctx); });
        vis.addEventListener('click', function () { if (!pop && !vis.readOnly && !vis.disabled) openPop(ctx); });
        vis.addEventListener('input', function () {
            var d = vis.value.replace(/[^\d]/g, '');
            if (d.length > 2) d = d.slice(0, 2) + '.' + d.slice(2);
            if (d.length > 5) d = d.slice(0, 5) + '.' + d.slice(5, 9);
            if (vis.value.length >= (vis._len || 0)) vis.value = d; // silerken biçimi bozma
            vis._len = vis.value.length;
            vis.setCustomValidity('');
        });
        vis.addEventListener('change', commit);
        vis.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') { closePop(); }
            else if (e.key === 'Enter') { commit(); closePop(); }
            else if (e.key === 'Tab') { closePop(); }
        });
    }

    function init() {
        document.querySelectorAll('.shell-body input[type="date"]').forEach(enhance);
        document.addEventListener('mousedown', function (e) {
            if (pop && !pop.contains(e.target) && !(active && active.vis === e.target)) closePop();
        });
        window.addEventListener('resize', place);
        window.addEventListener('scroll', place, true);
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();
