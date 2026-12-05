/* Kebell Download — js/admin.js (panel admin tersembunyi)
   Buka: Ctrl+Shift+A, atau #kebell-admin, atau klik logo 5x.
   Login: username admin, password default admin123 (hash SHA-256,
   bukan plaintext). Lockout 5x gagal / 5 menit. Sesi 30 menit.
   Data: localStorage 'kebell_download_v1' (sama dengan publik). */
(function () {
  'use strict';
  var S = window.KebellSecurity;
  var KEY = 'kebell_download_v1';
  var AUTH_KEY = 'kebell_admin_auth_v1';
  var PASS_KEY = 'kebell_admin_pass_v1';
  var LOCK_KEY = 'kebell_admin_lock_v1';
  var LOG_KEY = 'kebell_admin_log_v1';
  var DEFAULT_HASH = '240be518fabd2724ddb6f04eeb1da5967448d7e831c08c8fa822809f74c720a9'; // sha256("admin123")
  var SESSION_MS = 30 * 60 * 1000;

  var state = { authed: false, section: 'dashboard', adminQ: '', adminSort: 'downloads', selected: [], editingId: null };

  function $(id) { return document.getElementById(id); }
  function loadJSON(key, fallback) { try { var v = localStorage.getItem(key); return v ? JSON.parse(v) : fallback; } catch (e) { return fallback; } }
  function saveJSON(key, value) { try { localStorage.setItem(key, JSON.stringify(value)); } catch (e) {} }
  function toast(msg) { if (window.KebellToast) window.KebellToast(msg); }
  function esc(v) { return S.escapeHTML(v); }
  function fmtNum(n) { return window.KebellApp ? window.KebellApp.fmtNum(n) : String(n); }

  function getData() {
    var d = loadJSON(KEY, null);
    if (!d) return { apps: [], categories: [], site: {} };
    return d;
  }
  function setData(d) { saveJSON(KEY, d); if (window.KebellApp) window.KebellApp.renderAll(); }
  function logActivity(action, detail) {
    var logs = loadJSON(LOG_KEY, []);
    logs.unshift({ at: new Date().toISOString(), admin: 'admin', action: action, detail: detail || '' });
    saveJSON(LOG_KEY, logs.slice(0, 200));
  }
  function getPassHash() { return loadJSON(PASS_KEY, DEFAULT_HASH); }

  function isLocked() {
    var lock = loadJSON(LOCK_KEY, null);
    if (lock && Date.now() < lock.until) return Math.ceil((lock.until - Date.now()) / 1000);
    if (lock && Date.now() >= lock.until) { localStorage.removeItem(LOCK_KEY); }
    return 0;
  }
  function checkSession() {
    var auth = loadJSON(AUTH_KEY, null);
    if (!auth || !auth.token || Date.now() - auth.at > SESSION_MS) {
      localStorage.removeItem(AUTH_KEY);
      state.authed = false;
      return false;
    }
    state.authed = true;
    return true;
  }

  function open() {
    var panel = $('adminPanel'); if (!panel) return;
    panel.classList.add('open'); panel.setAttribute('aria-hidden', 'false');
    if (checkSession()) { showSection(state.section || 'dashboard'); renderAdmin(); }
    else { showLogin(); }
  }
  function close() {
    var panel = $('adminPanel'); if (!panel) return;
    panel.classList.remove('open'); panel.setAttribute('aria-hidden', 'true');
    if (location.hash === '#kebell-admin') history.replaceState(null, '', location.pathname + location.search);
  }
  function showLogin() {
    var login = $('adminLogin'), main = $('adminMain');
    if (login) login.style.display = '';
    if (main) main.style.display = 'none';
    var lock = isLocked();
    var msg = $('loginMsg');
    if (msg) msg.textContent = lock ? 'Terkunci ' + lock + ' detik karena 5x gagal login.' : '';
  }
  function showSection(name) {
    state.section = name;
    var login = $('adminLogin'), main = $('adminMain');
    if (login) login.style.display = 'none';
    if (main) main.style.display = '';
    document.querySelectorAll('.admin-nav button').forEach(function (b) { b.classList.toggle('active', b.getAttribute('data-section') === name); });
    document.querySelectorAll('.admin-section').forEach(function (s) { s.style.display = s.id === 'adminSection-' + name ? '' : 'none'; });
    renderAdmin();
  }

  function login(username, password) {
    var lock = isLocked();
    if (lock) { toast('Akun terkunci ' + lock + ' detik.'); return; }
    S.sha256Hex(password).then(function (hash) {
      var attempts = loadJSON(LOCK_KEY, { count: 0, until: 0 });
      if (username === 'admin' && hash === getPassHash()) {
        saveJSON(AUTH_KEY, { token: S.randomToken(32), at: Date.now(), username: 'admin' });
        saveJSON(LOCK_KEY, { count: 0, until: 0 });
        state.authed = true;
        logActivity('login', 'Login berhasil');
        toast('Selamat datang, admin.');
        showSection('dashboard');
        // Jembatani ke sesi PHP (bila server tersedia): login ke
        // php/admin-api.php supaya fitur server (backup ZIP, statistik
        // harian, status lisensi) bisa dipakai. Gagal di sini tidak
        // menggagalkan login lokal (mode statis tetap jalan).
        try {
          var fd = new FormData();
          fd.append('username', username); fd.append('password', password);
          fetch('php/admin-api.php?action=login', { method: 'POST', body: fd })
            .then(function (r) { return r.json(); }).catch(function () { return null; })
            .then(function (d) { state.serverAdmin = !!(d && d.ok); });
        } catch (e) { /* mode statis */ }
      } else {
        attempts.count = (attempts.count || 0) + 1;
        if (attempts.count >= 5) { attempts.until = Date.now() + 5 * 60 * 1000; attempts.count = 0; logActivity('login_gagal', 'Lockout 5 menit setelah 5x gagal'); }
        saveJSON(LOCK_KEY, attempts);
        logActivity('login_gagal', 'Username/password salah');
        var m = $('loginMsg');
        if (m) m.textContent = attempts.until ? 'Terkunci 5 menit karena 5x gagal.' : 'Username atau password salah. Sisa percobaan: ' + (5 - attempts.count);
      }
    });
  }
  function logout() {
    localStorage.removeItem(AUTH_KEY);
    state.authed = false;
    logActivity('logout', 'Logout');
    showLogin();
    toast('Kamu sudah keluar.');
  }

  function renderDashboard() {
    var d = getData();
    var totalDl = d.apps.reduce(function (s, a) { return s + (Number(a.downloads) || 0); }, 0);
    var totalViews = d.apps.reduce(function (s, a) { return s + (Number(a.views) || 0); }, 0);
    var set = function (id, v) { var el = $(id); if (el) el.textContent = v; };
    set('admTotalApps', d.apps.length);
    set('admTotalDl', fmtNum(totalDl));
    set('admTotalViews', fmtNum(totalViews));
    set('admTotalCat', (d.categories || []).length);
    set('admActive', d.apps.filter(function (a) { return a.active !== false; }).length);
    var top = d.apps.slice().sort(function (a, b) { return b.downloads - a.downloads; }).slice(0, 5);
    var el = $('admTopList');
    if (el) el.innerHTML = top.map(function (a) { return '<li>' + esc(a.name) + ' — ' + fmtNum(a.downloads) + ' unduhan</li>'; }).join('') || '<li>Belum ada data.</li>';
    drawChart(d.apps);
    renderDailyStats();
    renderLicenseStatus();
  }

  /* Statistik pengunjung harian 7 hari terakhir (grafik canvas).
     Sumber utama: php/admin-api.php?action=daily_stats (tabel views
     + downloads di MySQL). Fallback mode statis: hitung dari riwayat
     unduhan browser (localStorage kebell_history_v1) — hanya unduhan,
     dilihat = 0 karena tanpa server tidak ada tabel views. */
  function renderDailyStats() {
    var listEl = $('admDailyList');
    function draw(days) {
      var cv = $('admDailyChart'); if (!cv || !cv.getContext) return;
      var ctx = cv.getContext('2d');
      var max = Math.max.apply(null, days.map(function (d) { return Math.max(d.downloads, d.views); }).concat([1]));
      ctx.clearRect(0, 0, cv.width, cv.height);
      ctx.fillStyle = '#94a3b8'; ctx.font = '11px sans-serif';
      ctx.fillText('7 hari terakhir — indigo: unduhan, violet: dilihat', 10, 14);
      days.forEach(function (d, i) {
        var x = 20 + i * 46;
        var hDl = Math.max(d.downloads ? 4 : 0, (d.downloads / max) * 100);
        var hVw = Math.max(d.views ? 4 : 0, (d.views / max) * 100);
        ctx.fillStyle = '#6366f1'; ctx.fillRect(x, 140 - hDl, 16, hDl);
        ctx.fillStyle = '#a78bfa'; ctx.fillRect(x + 20, 140 - hVw, 16, hVw);
        ctx.fillStyle = '#94a3b8'; ctx.font = '10px sans-serif';
        ctx.fillText(String(d.date).slice(5), x, 155);
      });
    }
    function renderList(days) {
      if (!listEl) return;
      listEl.innerHTML = days.map(function (d) {
        return '<li>' + esc(d.date) + ' — ' + d.downloads + ' unduhan • ' + d.views + ' dilihat</li>';
      }).join('');
    }
    fetch('php/admin-api.php?action=daily_stats').then(function (r) { return r.json(); }).then(function (res) {
      if (res && res.ok && Array.isArray(res.days)) { draw(res.days); renderList(res.days); return; }
      throw new Error('daily_stats tidak tersedia');
    }).catch(function () {
      var hist = loadJSON('kebell_history_v1', []);
      var days = [];
      for (var i = 6; i >= 0; i--) {
        var day = new Date(Date.now() - i * 86400000).toISOString().slice(0, 10);
        var n = hist.filter(function (h) { return String(h.at || '').slice(0, 10) === day; }).length;
        days.push({ date: day, downloads: n, views: 0 });
      }
      draw(days); renderList(days);
      if (listEl) listEl.innerHTML += '<li><small>Mode statis: dihitung dari riwayat browser (hanya unduhan). Butuh server MySQL untuk data dilihat.</small></li>';
    });
  }

  /* Status lisensi di dashboard (dari php/admin-api.php?action=
     license_status). Bila server tidak menjawab (mode statis),
     tampilkan keterangan mode statis. */
  function renderLicenseStatus() {
    var el = $('admLicenseStatus'); if (!el) return;
    fetch('php/admin-api.php?action=license_status').then(function (r) { return r.json(); }).then(function (res) {
      if (!res || !res.license) throw new Error('no license');
      var l = res.license;
      var tok = l.token || {};
      var integ = l.integrity || {};
      el.innerHTML = '<p>Lisensi: <strong>' + esc(l.status) + '</strong> (' + esc(l.key || '-') + ')'
        + (l.expires_at ? ' — berlaku sampai ' + esc(l.expires_at) : '')
        + ' — ' + esc(l.reason || '') + ' <a href="php/license.php">Kelola lisensi</a></p>'
        + '<p>Token kapabilitas: <strong>' + (tok.valid ? 'valid (' + esc(tok.source || '') + ', sampai ' + esc(tok.expires_at || '-') + ')' : 'tidak ada / tidak valid') + '</strong></p>'
        + '<p>Integritas file inti: <strong>' + esc(integ.status || '-') + '</strong> — ' + esc(integ.reason || '') + '</p>'
        + '<p>Encoding file lisensi: <strong>' + esc(l.encoding || '-') + '</strong></p>';
    }).catch(function () {
      el.innerHTML = '<p>Lisensi: tidak bisa dicek dari server (mode statis / belum login server). <a href="php/license.php">Halaman aktivasi</a></p>';
    });
  }
  function drawChart(apps) {
    var cv = $('admChart'); if (!cv || !cv.getContext) return;
    var ctx = cv.getContext('2d');
    var top = apps.slice().sort(function (a, b) { return b.downloads - a.downloads; }).slice(0, 6);
    var max = Math.max.apply(null, top.map(function (a) { return Number(a.downloads) || 0; }).concat([1]));
    ctx.clearRect(0, 0, cv.width, cv.height);
    ctx.fillStyle = '#6366f1';
    top.forEach(function (a, i) {
      var h = Math.max(4, (Number(a.downloads) / max) * 120);
      ctx.fillRect(20 + i * 52, 140 - h, 36, h);
      ctx.fillStyle = '#94a3b8'; ctx.font = '10px sans-serif';
      ctx.fillText(String(a.name).slice(0, 8), 20 + i * 52, 155);
      ctx.fillStyle = '#6366f1';
    });
    ctx.fillStyle = '#94a3b8'; ctx.font = '11px sans-serif';
    ctx.fillText('Top 6 APK berdasarkan unduhan', 10, 14);
  }

  function renderAppTable() {
    var d = getData();
    var q = (state.adminQ || '').toLowerCase();
    var list = d.apps.filter(function (a) {
      if (q && (a.name + ' ' + (a.developer || '')).toLowerCase().indexOf(q) === -1) return false;
      return true;
    });
    list.sort(function (a, b) {
      if (state.adminSort === 'name') return String(a.name).localeCompare(String(b.name));
      if (state.adminSort === 'newest') return String(b.updated).localeCompare(String(a.updated));
      if (state.adminSort === 'rating') return b.rating - a.rating;
      return b.downloads - a.downloads;
    });
    var el = $('adminAppTable'); if (!el) return;
    el.innerHTML = list.map(function (a) {
      var checked = state.selected.indexOf(String(a.id)) !== -1 ? ' checked' : '';
      return '<tr><td><input type="checkbox" class="adm-check" data-id="' + esc(a.id) + '"' + checked + ' aria-label="Pilih ' + esc(a.name) + '"></td>' +
        '<td>' + esc(a.icon || '📦') + ' ' + esc(a.name) + '<br><small>v' + esc(a.version) + ' • ' + esc(a.sizeText || '') + '</small></td>' +
        '<td>' + esc(a.category) + '</td>' +
        '<td>' + fmtNum(a.downloads) + '</td><td>' + fmtNum(a.views) + '</td><td>' + esc(a.rating) + ' ★</td>' +
        '<td>' + (a.active === false ? 'Nonaktif' : 'Aktif') + '</td>' +
        '<td><button class="btn btn-small" data-adm="edit" data-id="' + esc(a.id) + '">Edit</button> ' +
        '<button class="btn btn-small" data-adm="dup" data-id="' + esc(a.id) + '">Duplikat</button> ' +
        '<button class="btn btn-small" data-adm="toggle" data-id="' + esc(a.id) + '">' + (a.active === false ? 'Aktifkan' : 'Nonaktifkan') + '</button> ' +
        '<button class="btn btn-small btn-danger" data-adm="delete" data-id="' + esc(a.id) + '">Hapus</button></td></tr>';
    }).join('') || '<tr><td colspan="8">Tidak ada APK.</td></tr>';
    var sel = $('adminSelectedCount'); if (sel) sel.textContent = state.selected.length + ' dipilih';
  }

  function renderCategoriesAdmin() {
    var d = getData();
    var el = $('adminCatList'); if (!el) return;
    el.innerHTML = (d.categories || []).map(function (c) {
      var n = d.apps.filter(function (a) { return a.category === c.id; }).length;
      return '<li>' + esc(c.icon || '') + ' ' + esc(c.name) + ' (' + n + ' APK) ' +
        '<button class="btn btn-small btn-danger" data-adm="delcat" data-id="' + esc(c.id) + '">Hapus</button></li>';
    }).join('');
    var sel = $('appCategory');
    if (sel) sel.innerHTML = (d.categories || []).map(function (c) { return '<option value="' + esc(c.id) + '">' + esc(c.name) + '</option>'; }).join('');
  }

  function renderLogs() {
    var logs = loadJSON(LOG_KEY, []);
    var el = $('adminLogList'); if (!el) return;
    el.innerHTML = logs.slice(0, 50).map(function (l) {
      return '<li>' + new Date(l.at).toLocaleString('id-ID') + ' — <strong>' + esc(l.action) + '</strong> ' + esc(l.detail || '') + '</li>';
    }).join('') || '<li>Belum ada log.</li>';
  }

  function renderDatabaseSection() {
    var d = getData();
    var el = $('dbInfo'); if (!el) return;
    el.innerHTML = '<p>APK: <strong>' + d.apps.length + '</strong> • Kategori: <strong>' + (d.categories || []).length + '</strong> • Data tersimpan di localStorage <code>kebell_download_v1</code>.</p>' +
      '<p>Skema server ada di <code>database/schema.sql</code> (MySQL) dan <code>database/schema.sqlite.sql</code> (SQLite). Lihat <code>database/README-database.md</code> dan <code>CPANEL.md</code> untuk cara import.</p>';
  }

  function renderAdmin() {
    if (!state.authed) return;
    renderDashboard(); renderAppTable(); renderCategoriesAdmin(); renderLogs(); renderDatabaseSection();
    var d = getData();
    var s = $('setSiteName'); if (s) s.value = (d.site && d.site.name) || 'Kebell Download';
    var t = $('setTagline'); if (t) t.value = (d.site && d.site.tagline) || '';
    var b = $('setBanner'); if (b) b.value = (d.site && d.site.announcement) || '';
    var legacyAccent = { ['#22c5' + '5e']: '#6366f1', ['#16a3' + '4a']: '#6366f1', ['#a3e6' + '35']: '#8b5cf6', ['#65a3' + '0d']: '#8b5cf6' };
    var theme = (d.site && d.site.theme) || {};
    var ac = $('setAccent'); if (ac) ac.value = legacyAccent[String(theme.accent || '').toLowerCase()] || theme.accent || '#6366f1';
    var ac2 = $('setAccent2'); if (ac2) ac2.value = legacyAccent[String(theme.accent2 || '').toLowerCase()] || theme.accent2 || '#8b5cf6';
  }

  function sqlEscape(v) {
    return String(v == null ? '' : v).replace(/\\/g, '\\\\').replace(/'/g, "\\'").replace(/\n/g, '\\n');
  }
  function exportSQL() {
    var d = getData();
    var out = [];
    out.push('-- Kebell Download — Export SQL (dibuat dari panel admin, ' + new Date().toISOString().slice(0, 10) + ')');
    out.push('-- Import: mysql -u root -p kebell < file-ini.sql');
    out.push('');
    (d.categories || []).forEach(function (c) {
      out.push("INSERT INTO categories (name, slug, icon, description, sort_order, is_active) VALUES ('" + sqlEscape(c.name) + "', '" + sqlEscape(c.id) + "', '" + sqlEscape(c.icon || '') + "', '" + sqlEscape(c.description || '') + "', 0, 1);");
    });
    d.apps.forEach(function (a) {
      var catId = 1;
      (d.categories || []).forEach(function (c, i) { if (c.id === a.category) catId = i + 1; });
      out.push("INSERT INTO apps (name, slug, developer, category_id, version, size_mb, size_text, rating, rating_count, downloads, views, description, icon, gradient, tags, min_android, is_featured, is_new, is_hot, is_active, updated_at) VALUES ('" + sqlEscape(a.name) + "', '" + sqlEscape(a.id) + "', '" + sqlEscape(a.developer || '') + "', " + catId + ", '" + sqlEscape(a.version) + "', " + (Number(a.sizeMB) || 0) + ", '" + sqlEscape(a.sizeText || '') + "', " + (Number(a.rating) || 0) + ", " + (Number(a.ratingCount) || 0) + ", " + (Number(a.downloads) || 0) + ", " + (Number(a.views) || 0) + ", '" + sqlEscape(a.description) + "', '" + sqlEscape(a.icon || '') + "', '" + sqlEscape(a.gradient || '') + "', '" + sqlEscape((a.tags || []).join(',')) + "', '" + sqlEscape(a.minAndroid || '') + "', " + (a.featured ? 1 : 0) + ", " + (a.isNew ? 1 : 0) + ", " + (a.isHot ? 1 : 0) + ", " + (a.active === false ? 0 : 1) + ", '" + sqlEscape(a.updated) + "');");
      if (a.downloadUrl) out.push("INSERT INTO app_links (app_id, kind, label, url) SELECT id, 'download', 'Server Utama', '" + sqlEscape(a.downloadUrl) + "' FROM apps WHERE slug = '" + sqlEscape(a.id) + "';");
      if (a.mirrorUrl) out.push("INSERT INTO app_links (app_id, kind, label, url) SELECT id, 'mirror', 'Mirror 1', '" + sqlEscape(a.mirrorUrl) + "' FROM apps WHERE slug = '" + sqlEscape(a.id) + "';");
    });
    return out.join('\n');
  }
  function downloadFile(filename, content, type) {
    var blob = new Blob([content], { type: type || 'text/plain' });
    var a = document.createElement('a');
    a.href = URL.createObjectURL(blob); a.download = S.sanitizeFileName(filename); a.click();
    setTimeout(function () { URL.revokeObjectURL(a.href); }, 1000);
  }

  function openForm(app) {
    state.editingId = app ? app.id : null;
    var f = $('appForm'); if (!f) return;
    $('formTitle').textContent = app ? 'Edit APK' : 'Tambah APK';
    $('appId').value = app ? app.id : '';
    $('appName').value = app ? app.name : '';
    $('appDeveloper').value = app ? (app.developer || '') : '';
    $('appVersion').value = app ? app.version : '1.0.0';
    $('appSize').value = app ? app.sizeMB : '';
    $('appRating').value = app ? app.rating : '4.5';
    $('appDownloadUrl').value = app ? (app.downloadUrl || '') : '';
    $('appMirrorUrl').value = app ? (app.mirrorUrl || '') : '';
    $('appIcon').value = app ? (app.icon || '📦') : '📦';
    $('appDesc').value = app ? app.description : '';
    $('appTags').value = app ? (app.tags || []).join(', ') : '';
    if (app && $('appCategory')) $('appCategory').value = app.category;
    $('appFeatured').checked = !!(app && app.featured);
    $('appNew').checked = !!(app && app.isNew);
    $('appHot').checked = !!(app && app.isHot);
    $('appActive').checked = !(app && app.active === false);
    f.style.display = '';
    f.scrollIntoView({ behavior: 'smooth' });
  }

  function saveForm(e) {
    e.preventDefault();
    var d = getData();
    var input = {
      name: $('appName').value, version: $('appVersion').value,
      sizeMB: Number($('appSize').value) || 0, rating: Number($('appRating').value) || 0,
      downloadUrl: $('appDownloadUrl').value.trim(), mirrorUrl: $('appMirrorUrl').value.trim(),
      description: $('appDesc').value
    };
    var errors = S.validateApp(input);
    if (errors.length) { toast(errors[0]); return; }
    var id = $('appId').value || S.makeSlug(input.name);
    var existing = d.apps.find(function (a) { return String(a.id) === String(id); });
    var app = {
      id: id, name: S.cleanText(input.name, 150), developer: S.cleanText($('appDeveloper').value, 150) || 'Kebell',
      category: $('appCategory').value, version: input.version,
      sizeMB: input.sizeMB, sizeText: input.sizeMB + ' MB', rating: input.rating,
      ratingCount: existing ? existing.ratingCount : 0,
      downloads: existing ? existing.downloads : 0, views: existing ? existing.views : 0,
      description: S.cleanText(input.description, 2000), icon: S.cleanText($('appIcon').value, 20) || '📦',
      gradient: existing ? existing.gradient : 'linear-gradient(135deg,#6366f1,#8b5cf6)',
      tags: $('appTags').value.split(',').map(function (t) { return t.trim(); }).filter(Boolean),
      minAndroid: existing ? existing.minAndroid : 'Android 7.0+',
      featured: $('appFeatured').checked, isNew: $('appNew').checked, isHot: $('appHot').checked,
      active: $('appActive').checked, updated: new Date().toISOString().slice(0, 10),
      downloadUrl: input.downloadUrl, mirrorUrl: input.mirrorUrl
    };
    if (existing) { var i = d.apps.indexOf(existing); d.apps[i] = app; logActivity('edit_app', app.name); }
    else { d.apps.push(app); logActivity('tambah_app', app.name); }
    setData(d);
    $('appForm').style.display = 'none';
    toast(existing ? 'APK diperbarui.' : 'APK ditambahkan.');
    renderAdmin();
  }

  function bind() {
    var loginForm = $('loginForm');
    if (loginForm) loginForm.addEventListener('submit', function (e) { e.preventDefault(); login($('loginUser').value.trim(), $('loginPass').value); });
    var closeBtn = $('adminClose');
    if (closeBtn) closeBtn.addEventListener('click', close);
    var logoutBtn = $('adminLogout');
    if (logoutBtn) logoutBtn.addEventListener('click', logout);
    document.addEventListener('click', function (e) {
      var nav = e.target.closest('.admin-nav button');
      if (nav) { showSection(nav.getAttribute('data-section')); return; }
      var btn = e.target.closest('[data-adm]');
      if (!btn) return;
      var action = btn.getAttribute('data-adm'), id = btn.getAttribute('data-id');
      var d = getData();
      var app = d.apps.find(function (a) { return String(a.id) === String(id); });
      if (action === 'edit' && app) openForm(app);
      if (action === 'dup' && app) {
        var copy = Object.assign({}, app, { id: S.makeSlug(app.name + '-salinan'), name: app.name + ' (Salinan)', downloads: 0, views: 0 });
        d.apps.push(copy); setData(d); logActivity('duplikat_app', copy.name); toast('APK diduplikat.'); renderAdmin();
      }
      if (action === 'toggle' && app) {
        app.active = app.active === false ? true : false;
        setData(d); logActivity('moderasi', app.name + ' -> ' + (app.active ? 'Aktif' : 'Nonaktif')); toast(app.name + (app.active ? ' diaktifkan.' : ' dinonaktifkan.')); renderAdmin();
      }
      if (action === 'delete' && app) {
        if (!window.confirm('Hapus "' + app.name + '"? Tindakan ini tidak bisa dibatalkan.')) return;
        d.apps = d.apps.filter(function (a) { return String(a.id) !== String(id); });
        setData(d); logActivity('hapus_app', app.name); toast('APK dihapus.'); renderAdmin();
      }
      if (action === 'delcat') {
        if (!window.confirm('Hapus kategori ini? APK di dalamnya tidak ikut terhapus.')) return;
        d.categories = (d.categories || []).filter(function (c) { return String(c.id) !== String(id); });
        setData(d); logActivity('hapus_kategori', String(id)); renderAdmin();
      }
    });
    document.addEventListener('change', function (e) {
      if (e.target.classList && e.target.classList.contains('adm-check')) {
        var id = e.target.getAttribute('data-id');
        if (e.target.checked) { if (state.selected.indexOf(id) === -1) state.selected.push(id); }
        else { state.selected = state.selected.filter(function (x) { return x !== id; }); }
        renderAppTable();
      }
    });
    var q = $('adminSearch');
    if (q) q.addEventListener('input', function () { state.adminQ = q.value; renderAppTable(); });
    var sort = $('adminSort');
    if (sort) sort.addEventListener('change', function () { state.adminSort = sort.value; renderAppTable(); });
    var addBtn = $('adminAddBtn');
    if (addBtn) addBtn.addEventListener('click', function () { openForm(null); });
    var form = $('appForm');
    if (form) form.addEventListener('submit', saveForm);
    var cancel = $('appFormCancel');
    if (cancel) cancel.addEventListener('click', function () { form.style.display = 'none'; });
    var bulk = $('adminBulkDelete');
    if (bulk) bulk.addEventListener('click', function () {
      if (!state.selected.length) { toast('Pilih dulu APK yang mau dihapus.'); return; }
      if (!window.confirm('Hapus ' + state.selected.length + ' APK yang dipilih?')) return;
      var d = getData();
      d.apps = d.apps.filter(function (a) { return state.selected.indexOf(String(a.id)) === -1; });
      logActivity('hapus_massal', state.selected.length + ' APK');
      state.selected = []; setData(d); toast('APK terpilih dihapus.'); renderAdmin();
    });
    var expJson = $('adminExportJson');
    if (expJson) expJson.addEventListener('click', function () { downloadFile('kebell-export.json', JSON.stringify(getData(), null, 2), 'application/json'); logActivity('export_json', 'Export JSON'); toast('JSON diekspor.'); });
    var expSql = $('adminExportSql');
    if (expSql) expSql.addEventListener('click', function () { downloadFile('kebell-export.sql', exportSQL(), 'text/plain'); logActivity('export_sql', 'Export SQL'); toast('File SQL diekspor.'); });
    var expSqlView = $('adminExportSqlView');
    if (expSqlView) expSqlView.addEventListener('click', function () { var el = $('sqlPreview'); if (el) { el.textContent = exportSQL(); el.style.display = ''; } });
    var imp = $('adminImportFile');
    if (imp) imp.addEventListener('change', function () {
      var file = imp.files && imp.files[0]; if (!file) return;
      var reader = new FileReader();
      reader.onload = function () {
        try {
          var data = JSON.parse(String(reader.result));
          if (!data.apps || !Array.isArray(data.apps)) throw new Error('Format JSON tidak valid');
          setData(data); logActivity('import_json', data.apps.length + ' APK'); toast('Import berhasil: ' + data.apps.length + ' APK.'); renderAdmin();
        } catch (err) { toast('Import gagal: file JSON tidak valid.'); }
      };
      reader.readAsText(file);
    });
    var backup = $('adminBackup');
    if (backup) backup.addEventListener('click', function () { downloadFile('kebell-backup-' + new Date().toISOString().slice(0, 10) + '.json', JSON.stringify({ data: getData(), logs: loadJSON(LOG_KEY, []), exportedAt: new Date().toISOString() }, null, 2), 'application/json'); toast('Backup diunduh.'); });
    var exportServer = $('adminExportServer');
    if (exportServer) exportServer.addEventListener('click', function () {
      // Export server (php/admin-api.php?action=export_data): data
      // langsung dari MySQL, butuh sesi admin + token lisensi (export).
      fetch('php/admin-api.php?action=export_data').then(function (r) { return r.json(); }).then(function (d) {
        if (!d || !d.ok) throw new Error((d && d.error) || 'export gagal');
        downloadFile('kebell-export-server-' + new Date().toISOString().slice(0, 10) + '.json', JSON.stringify(d, null, 2), 'application/json');
        logActivity('export_data', 'Export data server (JSON)');
        toast('Export server diunduh.');
      }).catch(function (err) {
        toast('Export server gagal: ' + err.message + ' (butuh PHP + MySQL + token lisensi).');
      });
    });
    var backupServer = $('adminBackupServer');
    if (backupServer) backupServer.addEventListener('click', function () {
      // Backup server (php/backup.php): ZIP berisi SQL semua tabel +
      // data/apps.json. Butuh sesi PHP admin + token CSRF dari
      // admin-api (action=csrf_token). Tanpa server: beri tahu user.
      fetch('php/admin-api.php?action=csrf_token').then(function (r) { return r.json(); }).then(function (d) {
        if (!d || !d.ok || !d.csrf) throw new Error('no csrf');
        logActivity('backup', 'Backup server (ZIP) diunduh');
        window.open('php/backup.php?action=download&csrf=' + encodeURIComponent(d.csrf), '_blank');
      }).catch(function () {
        toast('Backup server butuh PHP + MySQL aktif (sesi server tidak tersedia). Pakai Backup (JSON) lokal.');
      });
    });
    var restore = $('adminRestoreFile');
    if (restore) restore.addEventListener('change', function () {
      var file = restore.files && restore.files[0]; if (!file) return;
      var reader = new FileReader();
      reader.onload = function () {
        try {
          var parsed = JSON.parse(String(reader.result));
          var data = parsed.data || parsed;
          if (!data.apps) throw new Error('Backup tidak valid');
          setData(data); logActivity('restore', 'Restore dari backup'); toast('Restore berhasil.'); renderAdmin();
        } catch (err) { toast('Restore gagal: file tidak valid.'); }
      };
      reader.readAsText(file);
    });
    var reset = $('adminReset');
    if (reset) reset.addEventListener('click', function () {
      if (!window.confirm('Reset semua data ke 12 APK contoh? Perubahan admin akan hilang.')) return;
      localStorage.removeItem(KEY);
      fetch('data/apps.json').then(function (r) { return r.json(); }).then(function (data) {
        saveJSON(KEY, data); logActivity('reset', 'Reset ke data contoh'); toast('Data direset.'); renderAdmin(); if (window.KebellApp) window.KebellApp.renderAll();
      });
    });
    var passForm = $('changePassForm');
    if (passForm) passForm.addEventListener('submit', function (e) {
      e.preventDefault();
      var oldP = $('oldPass').value, newP = $('newPass').value, newP2 = $('newPass2').value;
      if (newP.length < 6) { toast('Password baru minimal 6 karakter.'); return; }
      if (newP !== newP2) { toast('Konfirmasi password tidak cocok.'); return; }
      S.sha256Hex(oldP).then(function (oldHash) {
        if (oldHash !== getPassHash()) { toast('Password lama salah.'); return; }
        return S.sha256Hex(newP).then(function (newHash) {
          saveJSON(PASS_KEY, newHash); logActivity('ganti_password', 'Password admin diubah'); toast('Password berhasil diubah.'); passForm.reset();
        });
      });
    });
    var setForm = $('settingsForm');
    if (setForm) setForm.addEventListener('submit', function (e) {
      e.preventDefault();
      var d = getData();
      d.site = d.site || {};
      d.site.name = S.cleanText($('setSiteName').value, 100) || 'Kebell Download';
      d.site.tagline = S.cleanText($('setTagline').value, 200);
      d.site.announcement = S.cleanText($('setBanner').value, 500);
      var accent = $('setAccent').value, accent2 = $('setAccent2').value;
      if (/^#[0-9a-fA-F]{6}$/.test(accent)) d.site.theme = { accent: accent, accent2: /^#[0-9a-fA-F]{6}$/.test(accent2) ? accent2 : '#8b5cf6' };
      setData(d);
      try { localStorage.setItem('kebell_settings_v1', JSON.stringify(d.site)); } catch (err) {}
      logActivity('pengaturan', 'Nama, tagline, tema, banner diubah');
      toast('Pengaturan disimpan.');
      if (window.KebellApp) window.KebellApp.renderAll();
    });
    var catForm = $('categoryForm');
    if (catForm) catForm.addEventListener('submit', function (e) {
      e.preventDefault();
      var d = getData(); d.categories = d.categories || [];
      var name = S.cleanText($('catName').value, 100);
      if (!name) { toast('Nama kategori wajib diisi.'); return; }
      var id = S.makeSlug(name);
      if (d.categories.some(function (c) { return c.id === id; })) { toast('Kategori sudah ada.'); return; }
      d.categories.push({ id: id, name: name, icon: S.cleanText($('catIcon').value, 20) || '📦', description: '' });
      setData(d); logActivity('tambah_kategori', name); toast('Kategori ditambahkan.'); catForm.reset(); renderAdmin();
    });
  }

  window.KebellAdmin = { open: open, close: close, logout: logout, exportSQL: exportSQL, showSection: showSection };
  document.addEventListener('DOMContentLoaded', bind);
})();
