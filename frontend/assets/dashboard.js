/**
 * LearnDash PRO Dashboard - frontend JavaScript.
 * Handles sidebar navigation, AJAX section loading, modals, forms and CSV export.
 * Settings (ajax url + nonce) come from window.LDDASH (set in frontend/shortcode.php).
 */
(function(){
    "use strict";
    
    // Boots the dashboard: reads settings, builds the modal, binds all events and loads the first section.
    function initDashboard() {
        var D = window.LDDASH;
        function T(k, d) { return (D.i18n && D.i18n[k]) || d; }   // translated UI text (falls back to English)
        if (!D || !D.ajax || !D.nonce) { return; }
        
        var root = document.querySelector('.lddash[data-role]');
        if (!root) { return; }
        if (root.dataset.lddashInitialized === '1') return;
        root.dataset.lddashInitialized = '1';
        
        var view = root.querySelector('#ld-view');
        var ttl = root.querySelector('#ld-title');
        var main = root.querySelector('.ld-main');
        var S = { sec: 'dashboard', mp: null, dirty: false };
        
        // Builds a FormData object for the AJAX call (adds the action name + security nonce).
        function fd(o) {
            var f = new FormData();
            f.append('action', 'lddash');
            f.append('nonce', D.nonce);
            for (var k in o) { if (o[k] !== undefined && o[k] !== null) f.append(k, o[k]); }
            return f;
        }
        
        // Sends the AJAX request to admin-ajax.php and always returns a parsed JSON result (even on errors).
        function post(o) {
            return fetch(D.ajax, { method: 'POST', body: (o instanceof FormData ? o : fd(o)), credentials: 'same-origin' })
            .then(function(r) { if (!r.ok) throw new Error('HTTP ' + r.status); return r.text(); })
            .then(function(txt) { try { return JSON.parse(txt); } catch(e) { return { success: false, data: T('server_error', 'Server error.') }; } })
            .catch(function(err) { return { success: false, data: 'Network error: ' + err.message }; });
        }
        
        // Shows a small notification message at the bottom-right (e = true for an error message).
        function toast(m, e) {
            var t = document.createElement('div');
            t.className = 'ld-toast' + (e ? ' err' : '');
            t.textContent = m;
            document.body.appendChild(t);
            setTimeout(function() { t.remove(); }, 3200);
        }
        
        var modal = document.createElement('div');
        modal.className = 'ld-modal';
        modal.innerHTML = '<div class="ld-mbox"><div class="ld-mh"><h3></h3><button type="button" class="ld-x" data-do="close">&times;</button></div><div class="ld-mb"></div></div>';
        document.body.appendChild(modal);
        var mh = modal.querySelector('h3'), mb = modal.querySelector('.ld-mb');
        
        // Switches the active tab inside an open modal popup.
        function setTab(n) {
            mb.querySelectorAll('[data-mtab]').forEach(function(b) { b.classList.toggle('on', b.dataset.mtab === n); });
            mb.querySelectorAll('[data-mp]').forEach(function(p) { p.classList.toggle('on', p.dataset.mp === n); });
        }
        
        // Opens the popup modal and loads its content (user / course / group / leader etc.) via AJAX.
        function openModal(p, keep) {
            S.mp = p; var cur = keep ? mb.querySelector('.ld-mtabs .on') : null; var tab = cur ? cur.dataset.mtab : '';
            var q = { 'do': 'modal' }; for (var k in p) q[k] = p[k];
            if (!keep) mb.innerHTML = '<div class="ld-load">' + T('loading', 'Loading...') + '</div>';
            modal.classList.add('on'); document.body.classList.add('ld-noscroll');
            post(q).then(function(r) {
                if (!r.success) { mb.innerHTML = '<div class="ld-empty">' + (r.data || T('error', 'Error')) + '</div>'; return; }
                mh.textContent = r.data.title; mb.innerHTML = r.data.html; if (tab) setTab(tab);
                if (S.note) { showNote(S.note); S.note = null; }
            });
        }
        
        // Shows a result box at the top of the open popup tab (stays until closed with its x).
        function showNote(n) {
            var host = mb.querySelector('.ld-mpane.on') || mb, box = document.createElement('div');
            box.className = 'ld-note ' + (n.type || 'ok'); box.setAttribute('role', 'status');
            box.innerHTML = '<button type="button" class="ld-note-x" aria-label="' + T('close', 'Close') + '">×</button><div>' + n.html + '</div>';
            box.querySelector('.ld-note-x').addEventListener('click', function() { box.remove(); });
            host.insertBefore(box, host.firstChild); if (box.scrollIntoView) { box.scrollIntoView({ block: 'nearest' }); }
        }

        // Closes the popup modal and refreshes the current section if something was changed.
        function closeModal(force) {
            modal.classList.remove('on'); document.body.classList.remove('ld-noscroll');
            if (S.dirty || force) { S.dirty = false; nav(S.sec, 1); }
        }
        
        // Loads a dashboard section (sidebar menu page) via AJAX and shows it in the main area.
        function nav(sec, keepScroll) {
            S.sec = sec;
            root.querySelectorAll('.ld-nav [data-nav]').forEach(function(b) {
                var on = b.dataset.nav === sec;
                b.classList.toggle('on', on);
                if (on) { ttl.textContent = b.querySelector('span').textContent; var g = b.closest('.ld-ng'); if (g) g.classList.remove('closed'); }
            });
            root.classList.remove('menu'); view.classList.add('busy');
            post({ 'do': 'section', sec: sec }).then(function(r) {
                view.classList.remove('busy');
                view.innerHTML = (r && r.success && r.data && r.data.html) ? r.data.html : '<div class="ld-empty">' + T('error', 'Error') + ': ' + (r.data || T('unknown', 'Unknown')) + '</div>';
                if (!keepScroll) main.scrollTop = 0;
            }).catch(function(err) {
                view.classList.remove('busy'); view.innerHTML = '<div class="ld-empty">' + T('network_error', 'Network Error') + ': ' + err.message + '</div>';
            });
            if (history.replaceState) history.replaceState(null, '', '#' + sec);
        }
        
        // Handles the result of any AJAX action: toast message, CSV download, reload, open/close modal or refresh the view.
        function done(r, inM) {
            if (!r.success) { toast(r.data || T('error', 'Error'), 1); return; }
            var d = r.data || {};
            if (d.keep && d.note) { if (inM) { showNote(d.note); } else { toast(d.note.text, d.note.type === 'bad'); } return; }   // e.g. no seats left: keep the form as typed
            if (d.msg) toast(d.msg);
            if (d.note) { if (inM) { S.note = d.note; } else { toast(d.note.text, d.note.type === 'bad'); } }   // result box shown inside the popup
            if (d.csv) {
                var a = document.createElement('a'); a.href = URL.createObjectURL(new Blob([d.csv], { type: 'text/csv' })); a.download = d.name;
                document.body.appendChild(a); a.click(); a.remove(); return;
            }
            if (d.xlsx) {   // Excel export: base64 -> binary -> download
                var bin = atob(d.xlsx), bytes = new Uint8Array(bin.length);
                for (var bi = 0; bi < bin.length; bi++) { bytes[bi] = bin.charCodeAt(bi); }
                var xa = document.createElement('a'); xa.href = URL.createObjectURL(new Blob([bytes], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' })); xa.download = d.name;
                document.body.appendChild(xa); xa.click(); xa.remove(); return;
            }
            if (d.reload) { setTimeout(function() { location.reload(); }, 900); return; }
            if (d.open) { S.dirty = true; openModal(d.open); return; }
            if (d.close) { S.dirty = true; closeModal(true); return; }
            if (inM) { S.dirty = true; openModal(S.mp, true); } else { nav(S.sec, 1); }
        }
        
        // Reloads the learners table (search + pagination) via AJAX.
        function loadStudents(p) {
            var q = document.getElementById('ld-sq');
            post({ 'do': 'students_list', q: q ? q.value : '', page: p || 1 }).then(function(r) {
                if (r.success && document.getElementById('ld-sl')) { document.getElementById('ld-sl').innerHTML = r.data.html; }
            });
        }
        
        // ---- Notification bell (top bar) ----
        var bellW = root.querySelector('.ld-bellw');
        function badge(n) { var b = root.querySelector('.ld-badge'); if (!b) return; n = parseInt(n, 10) || 0; b.textContent = n > 99 ? '99+' : n; b.style.display = n > 0 ? '' : 'none'; }
        function closeBell() { if (bellW) bellW.classList.remove('open'); }
        function loadBell() {
            var box = bellW.querySelector('.ld-bellb');
            post({ 'do': 'notif_recent' }).then(function(r) { if (r.success) { box.innerHTML = r.data.html; badge(r.data.count); } });
        }
        function toggleBell() { if (!bellW) return; var on = !bellW.classList.contains('open'); bellW.classList.toggle('open', on); if (on) loadBell(); }
        if (bellW && D.poll) {
            setInterval(function() { if (document.hidden) return; post({ 'do': 'notif_count' }).then(function(r) { if (r.success) badge(r.data.count); }); }, D.poll * 1000);
        }

        // ---- Content lists (lessons, topics ... search + pages) ----
        function loadCt(key, p) {
            var q = document.getElementById('ld-ctq');
            post({ 'do': 'ct_list', key: key, q: q ? q.value : '', page: p || 1 }).then(function(r) {
                var box = document.getElementById('ld-ctl'); if (r.success && box) { box.innerHTML = r.data.html; }
            });
        }

        // ---- Reports (filter bar, tabs, pages, sorting) ----
        function fbar() { return view.querySelector('.ld-fbar'); }
        function repParams() {
            var f = fbar(), p = {}; if (!f) return p;
            ['rcourse', 'rgroup', 'rq', 'rfrom', 'rto', 'rtype'].forEach(function(n) { var el = f.elements[n]; if (el && el.value) p[n] = el.value; });
            return p;
        }
        function loadReport(page) {
            var f = fbar(), body = document.getElementById('ld-rbody'); if (!f || !body) return;
            var p = repParams(); p['do'] = 'report_load'; p.tab = f.dataset.tab || 'courses'; p.rpage = page || 1;
            body.classList.add('busy');
            post(p).then(function(r) { body.classList.remove('busy'); body.innerHTML = r.success ? r.data.html : '<div class="ld-empty">' + (r.data || T('error', 'Error')) + '</div>'; });
        }
        function repTab(tab) {
            var f = fbar(); if (!f) return; f.dataset.tab = tab;
            view.querySelectorAll('[data-rtab]').forEach(function(b) { b.classList.toggle('on', b.dataset.rtab === tab); });
            loadReport(1);
        }
        function sortTable(th) {
            var table = th.closest('table'), idx = Array.prototype.indexOf.call(th.parentNode.children, th), num = th.dataset.sort === 'n';
            var dir = th.dataset.dir === 'asc' ? 'desc' : 'asc';
            table.querySelectorAll('th').forEach(function(h) { delete h.dataset.dir; }); th.dataset.dir = dir;
            var tb = table.tBodies[0], rows = Array.prototype.slice.call(tb.rows);
            rows.sort(function(a, b) {
                var x = a.cells[idx].dataset.v, y = b.cells[idx].dataset.v;
                if (x === undefined) x = a.cells[idx].textContent; if (y === undefined) y = b.cells[idx].textContent;
                if (num) { x = parseFloat(x) || 0; y = parseFloat(y) || 0; return dir === 'asc' ? x - y : y - x; }
                return dir === 'asc' ? String(x).localeCompare(String(y)) : String(y).localeCompare(String(x));
            });
            rows.forEach(function(r) { tb.appendChild(r); });
        }

        // Global click handler: sidebar navigation, modal tabs, course filters and every [data-do] action button.
        document.addEventListener('click', function(e) {
            if (bellW && !e.target.closest('.ld-bellw')) closeBell();
            var t = e.target.closest('[data-nav],[data-do],[data-mtab],[data-filter],[data-bell],[data-rtab],[data-rpage],[data-repc],th[data-sort]');
            if (!t) return;
            if (t.dataset.bell !== undefined) { toggleBell(); return; }
            if (t.dataset.nav) { e.preventDefault(); e.stopPropagation(); closeBell(); nav(t.dataset.nav); return; }
            if (t.dataset.rtab) { repTab(t.dataset.rtab); return; }
            if (t.dataset.rpage) { loadReport(t.dataset.rpage); return; }
            if (t.dataset.repc !== undefined) { e.preventDefault(); var ff = fbar(); if (ff && ff.elements.rcourse) ff.elements.rcourse.value = t.dataset.repc; repTab('users'); return; }
            if (t.matches('th[data-sort]')) { sortTable(t); return; }
            if (t.dataset.mtab) { setTab(t.dataset.mtab); return; }
            if (t.dataset.filter !== undefined && !t.dataset['do']) {
                t.parentNode.querySelectorAll('[data-filter]').forEach(function(b) { b.classList.toggle('on', b === t); });
                view.querySelectorAll('[data-status]').forEach(function(c) { c.style.display = (!t.dataset.filter || c.dataset.status === t.dataset.filter) ? '' : 'none'; });
                return;
            }
            var d = t.dataset['do'];
            if (!d) return;
            if (d === 'menu') { root.classList.toggle('menu'); return; }
            if (d === 'navgroup') { t.parentNode.classList.toggle('closed'); return; }
            if (d === 'close') { closeModal(); return; }
            if (d === 'students_list') { loadStudents(t.dataset.page); return; }
            if (d === 'ct_list') { loadCt(t.dataset.key, t.dataset.page); return; }
            var p = {};
            for (var k in t.dataset) { if (k !== 'do' && k !== 'confirm') p[k] = t.dataset[k]; }
            if (d === 'modal') { openModal(p); return; }
            if (d === 'quiz_view' || d === 'woo_view') { p['do'] = d; openModal(p); return; }   // quiz attempt / WooCommerce order & subscription popups
            if (t.dataset.confirm && !confirm(t.dataset.confirm)) return;
            p['do'] = d; var box = t.closest('.ld-inline');
            if (box) { box.querySelectorAll('[name]').forEach(function(el) { p[el.name] = el.type === 'checkbox' ? (el.checked ? 1 : '') : el.value; }); }
            if (d === 'csv_rep') { var rp = repParams(); for (var rk in rp) p[rk] = rp[rk]; }   // exports follow the report filters
            // Notifications: update the badge and refresh the list in place (no full page reload).
            if (d.indexOf('notif_') === 0 && d !== 'notif_send') {
                t.disabled = true;
                post(p).then(function(r) {
                    t.disabled = false;
                    if (!r.success) { toast(r.data || T('error', 'Error'), 1); return; }
                    if (r.data && r.data.count !== undefined) badge(r.data.count);
                    if (r.data && r.data.msg) toast(r.data.msg);
                    if (t.closest('.ld-bellw')) loadBell(); else if (S.sec === 'notifications') nav('notifications', 1);
                });
                return;
            }
            var inM = !!t.closest('.ld-modal'); t.disabled = true;
            post(p).then(function(r) { t.disabled = false; done(r, inM); });
        }, true);
        
        // Global form submit handler: sends any form[data-do] through AJAX instead of a normal page submit.
        document.addEventListener('submit', function(e) {
            if (e.target.closest && e.target.closest('.ld-fbar')) { e.preventDefault(); loadReport(1); return; }
            var f = e.target.closest('form[data-do]');
            if (!f) return; e.preventDefault();
            var o = new FormData(f); o.append('action', 'lddash'); o.append('nonce', D.nonce); o.append('do', f.dataset['do']);
            var b = f.querySelector('button[type=submit]'); if (b) b.disabled = true;
            post(o).then(function(r) { if (b) b.disabled = false; done(r, !!f.closest('.ld-modal')); });
        });
        
        var tm, tp;
        // Global input handler: live learner search, user-picker search and table/grid filters.
        document.addEventListener('input', function(e) {
            var el = e.target;
            if (el.id === 'ld-sq') { clearTimeout(tm); tm = setTimeout(function() { loadStudents(1); }, 350); return; }
            if (el.id === 'ld-ctq') { clearTimeout(tm); tm = setTimeout(function() { loadCt(el.dataset.key, 1); }, 350); return; }
            if (el.classList.contains('ld-pickin')) {
                var w = el.closest('.ld-pick'); var res = w.querySelector('.ld-pres'); clearTimeout(tp);
                tp = setTimeout(function() {
                    post({ 'do': 'user_search', term: el.value, pdo: w.dataset.pdo, course: w.dataset.course || 0, group: w.dataset.group || 0 }).then(function(r) {
                        res.innerHTML = r.success ? r.data.html : '';
                    });
                }, 300); return;
            }
            if (el.classList.contains('ld-filter')) {
                var q = el.value.toLowerCase(); var sel = el.dataset.t;
                document.querySelectorAll(sel + ' [data-s], ' + sel + '[data-s]').forEach(function(r) { r.style.display = r.dataset.s.indexOf(q) > -1 ? '' : 'none'; });
                if (sel === '.ld-ggrid') { document.querySelectorAll('.ld-gcard').forEach(function(r) { r.style.display = r.dataset.s.indexOf(q) > -1 ? '' : 'none'; }); }
            }
        });
        
        // Overview card: switch between "most completed / least completed / most enrolled".
        document.addEventListener('change', function(e) {
            var el = e.target;
            if (el.classList && el.classList.contains('ld-swapsel')) {
                var c = el.closest('.ld-card'); if (!c) return;
                c.querySelectorAll('.ld-swap').forEach(function(x) { x.style.display = x.dataset.k === el.value ? '' : 'none'; });
            }
        });
        document.addEventListener('reset', function(e) { if (e.target.closest && e.target.closest('.ld-fbar')) { setTimeout(function() { loadReport(1); }, 0); } });

        modal.addEventListener('mousedown', function(e) { if (e.target === modal) closeModal(); });
        document.addEventListener('keydown', function(e) { if (e.key === 'Escape' && modal.classList.contains('on')) closeModal(); });
        
        // Load the first screen (Dashboard) as soon as the app starts.
        var start = (location.hash || '').replace('#', ''), first = 'dashboard';
        // If the Dashboard tab is switched off in settings, open the first visible tab instead.
        var firstBtn = root.querySelector('.ld-nav [data-nav="dashboard"]') || root.querySelector('.ld-nav [data-nav]');
        if (!firstBtn) { view.innerHTML = '<div class="ld-empty">' + T('no_tabs', 'No tabs are available for your account.') + '</div>'; return; }
        first = firstBtn.dataset.nav;
        if (start) { root.querySelectorAll('.ld-nav [data-nav]').forEach(function(b) { if (b.dataset.nav === start) first = start; }); }
        nav(first);
    }
    
    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', initDashboard); } else { initDashboard(); }
})();
