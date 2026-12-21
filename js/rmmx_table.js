/* RMM UI kit data tables (rmmxDataTable in includes/rmm_ui_kit.php): search, select filters with chips, sortable headers, pagination, a detail drawer, and counts on the tab strip. */
(function () {
    'use strict';
    var drawer = null;

    function closeDrawer() {
        if (!drawer) { return; }
        drawer.root.hidden = true;
        document.body.classList.remove('rmmx-drawer-open');
        if (drawer.back) { drawer.back.focus(); }
    }

    function openDrawer(tr, trigger) {
        var tpl = tr.querySelector('template');
        if (!tpl) { return; }
        if (!drawer) {
            var root = document.createElement('div');
            root.className = 'rmmx-drawer';
            root.hidden = true;
            root.innerHTML = '<div class="rmmx-drawer-back" data-close></div><aside class="rmmx-drawer-panel" role="dialog" aria-modal="true" aria-labelledby="rmmx-drawer-title"><header><h2 id="rmmx-drawer-title"></h2><button type="button" class="btn-close" data-close aria-label="Close"></button></header><div class="rmmx-drawer-body"></div></aside>';
            document.body.appendChild(root);
            root.addEventListener('click', function (e) { if (e.target.closest('[data-close]')) { closeDrawer(); } });
            document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !root.hidden) { closeDrawer(); } });
            drawer = { root: root, title: root.querySelector('h2'), body: root.querySelector('.rmmx-drawer-body'), back: null };
        }
        drawer.back = trigger || null;
        drawer.title.textContent = tr.getAttribute('data-title') || 'Details';
        drawer.body.innerHTML = '';
        drawer.body.appendChild(tpl.content.cloneNode(true));
        drawer.root.hidden = false;
        document.body.classList.add('rmmx-drawer-open');
        drawer.root.querySelector('.btn-close').focus();
    }

    function init(root) {
        var table = root.querySelector('table.rmmx-dt-table');
        if (!table) { return; }
        var tbody = table.tBodies[0];
        var rows = Array.prototype.slice.call(tbody.rows).map(function (tr) {
            var s = null;
            try { s = JSON.parse(tr.getAttribute('data-s') || 'null'); } catch (e) { s = null; }
            return { tr: tr, text: tr.textContent.toLowerCase(), s: s };
        });
        var per = parseInt(root.getAttribute('data-per-page'), 10) || 25;
        var q = root.querySelector('[data-dt-search]');
        var selects = Array.prototype.slice.call(root.querySelectorAll('[data-dt-filter]'));
        var chips = root.querySelector('[data-dt-chips]');
        var count = root.querySelector('[data-dt-count]');
        var pager = root.querySelector('[data-dt-pager]');
        var nomatch = root.querySelector('[data-dt-nomatch]');
        var card = root.querySelector('.card');
        var page = 1, sortCol = -1, sortDir = 1, label = root.getAttribute('data-label') || 'rows';

        function val(r, i, type) {
            var v = r.s && r.s[i] !== undefined ? r.s[i] : r.tr.cells[i].textContent.trim();
            if (type === 'num' || type === 'date') { var n = parseFloat(v); return isNaN(n) ? -Infinity : n; }
            return String(v).toLowerCase();
        }

        function filtered() {
            var term = q ? q.value.trim().toLowerCase() : '';
            var active = selects.filter(function (s) { return s.value !== ''; });
            return rows.filter(function (r) {
                if (term && r.text.indexOf(term) < 0) { return false; }
                return active.every(function (s) { return r.tr.getAttribute('data-f-' + s.getAttribute('data-dt-filter')) === s.value; });
            });
        }

        var filterBtn = root.querySelector('[data-dt-filters]');
        if (filterBtn) {
            filterBtn.addEventListener('click', function () {
                filterBtn.setAttribute('aria-expanded', String(root.classList.toggle('rmmx-filters-open')));
            });
        }

        function drawChips(n) {
            var parts = [];
            if (filterBtn) {
                var on = selects.filter(function (s) { return s.value !== ''; }).length;
                var badge = filterBtn.querySelector('[data-dt-filters-n]');
                badge.hidden = on === 0;
                badge.textContent = on;
            }
            selects.forEach(function (s) {
                if (s.value !== '') { parts.push({ label: s.getAttribute('data-dt-flabel') + ': ' + s.options[s.selectedIndex].text, clear: function () { s.value = ''; } }); }
            });
            if (q && q.value.trim() !== '') { parts.push({ label: 'Search: ' + q.value.trim(), clear: function () { q.value = ''; } }); }
            chips.hidden = parts.length === 0;
            chips.innerHTML = '';
            parts.forEach(function (p) {
                var c = document.createElement('span');
                c.className = 'rmmx-chip';
                c.appendChild(document.createTextNode(p.label));
                var b = document.createElement('a');
                b.href = '#'; b.title = 'Remove'; b.setAttribute('aria-label', 'Remove filter ' + p.label);
                b.innerHTML = '<i class="fas fa-times" aria-hidden="true"></i>';
                b.addEventListener('click', function (e) { e.preventDefault(); p.clear(); page = 1; render(); });
                c.appendChild(b);
                chips.appendChild(c);
            });
            if (parts.length > 1) {
                var all = document.createElement('a');
                all.href = '#'; all.className = 'small'; all.textContent = 'Clear all';
                all.addEventListener('click', function (e) { e.preventDefault(); clearAll(); });
                chips.appendChild(all);
            }
        }

        function clearAll() { if (q) { q.value = ''; } selects.forEach(function (s) { s.value = ''; }); page = 1; render(); }

        function render() {
            var list = filtered();
            if (sortCol >= 0) {
                var type = table.tHead.rows[0].cells[sortCol].getAttribute('data-sort');
                list.sort(function (a, b) { var x = val(a, sortCol, type), y = val(b, sortCol, type); return (x < y ? -1 : x > y ? 1 : 0) * sortDir; });
            }
            var pages = Math.max(1, Math.ceil(list.length / per));
            if (page > pages) { page = pages; }
            var from = (page - 1) * per;
            rows.forEach(function (r) { r.tr.hidden = true; });
            list.slice(from, from + per).forEach(function (r) { r.tr.hidden = false; tbody.appendChild(r.tr); });
            count.textContent = list.length === 0 ? 'No ' + label : 'Showing ' + (from + 1) + '-' + Math.min(from + per, list.length) + ' of ' + list.length + (list.length !== rows.length ? ' (filtered from ' + rows.length + ')' : '') + ' ' + label;
            card.hidden = list.length === 0;
            nomatch.hidden = list.length !== 0;
            pager.innerHTML = '';
            if (pages > 1) {
                var add = function (text, to, cur, off) {
                    var b = document.createElement('button');
                    b.type = 'button'; b.className = 'btn btn-sm ' + (cur ? 'btn-primary' : 'btn-outline-secondary'); b.textContent = text; b.disabled = !!off;
                    if (cur) { b.setAttribute('aria-current', 'page'); }
                    b.addEventListener('click', function () { page = to; render(); });
                    pager.appendChild(b);
                };
                add('Previous', page - 1, false, page === 1);
                for (var i = 1; i <= pages; i++) {
                    if (i === 1 || i === pages || Math.abs(i - page) <= 1) { add(String(i), i, i === page, false); }
                    else if (Math.abs(i - page) === 2) { var d = document.createElement('span'); d.textContent = '...'; d.className = 'text-muted px-1'; pager.appendChild(d); }
                }
                add('Next', page + 1, false, page === pages);
            }
            drawChips(list.length);
        }

        if (q) { q.addEventListener('input', function () { page = 1; render(); }); }
        selects.forEach(function (s) { s.addEventListener('change', function () { page = 1; render(); }); });
        var clear = root.querySelector('[data-dt-clear]');
        if (clear) { clear.addEventListener('click', clearAll); }
        Array.prototype.forEach.call(table.tHead.rows[0].cells, function (th, i) {
            var b = th.querySelector('.rmmx-sort');
            if (!b) { return; }
            b.addEventListener('click', function () {
                sortDir = sortCol === i ? -sortDir : 1; sortCol = i;
                Array.prototype.forEach.call(table.tHead.rows[0].cells, function (o) { o.setAttribute('aria-sort', 'none'); var ic = o.querySelector('i'); if (ic) { ic.className = 'fas fa-sort'; } });
                th.setAttribute('aria-sort', sortDir === 1 ? 'ascending' : 'descending');
                b.querySelector('i').className = 'fas fa-sort-' + (sortDir === 1 ? 'up' : 'down');
                page = 1; render();
            });
        });
        tbody.addEventListener('click', function (e) {
            var tr = e.target.closest('tr');
            if (!tr || !tr.hasAttribute('data-title')) { return; }
            if (e.target.closest('a, button, input, select, textarea, form, label') && !e.target.closest('.rmmx-dt-open')) { return; }
            openDrawer(tr, tr.querySelector('.rmmx-dt-open'));
        });
        render();
    }

    function tabCounts() {
        var el = document.getElementById('rmmx-tab-counts');
        if (!el) { return; }
        var c = {};
        try { c = JSON.parse(el.textContent); } catch (e) { return; }
        document.querySelectorAll('.rmm-group-tabs a.nav-link').forEach(function (a) {
            var f = (a.getAttribute('href') || '').split('?')[0].split('/').pop();
            if (Object.prototype.hasOwnProperty.call(c, f) && !a.querySelector('.rmmx-tab-count')) {
                var s = document.createElement('span');
                s.className = 'rmmx-tab-count'; s.textContent = c[f];
                a.appendChild(s);
            }
        });
    }

    // A tab strip that scrolls sideways (phones) opens with the current tab in view; only the strip moves, never the page.
    function showActiveTab() {
        document.querySelectorAll('.rmm-group-tabs').forEach(function (strip) {
            var a = strip.querySelector('.nav-link.active');
            if (!a || strip.scrollWidth <= strip.clientWidth) { return; }
            var s = strip.getBoundingClientRect(), t = a.getBoundingClientRect();
            strip.scrollLeft += (t.left - s.left) - (strip.clientWidth - t.width) / 2;
        });
    }

    function boot() { document.querySelectorAll('[data-rmmx-dt]').forEach(init); tabCounts(); showActiveTab(); }
    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', boot); } else { boot(); }
})();
