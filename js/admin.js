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
  function toast(msg, type) { if (window.KebellToast) window.KebellToast(msg, type); }
  function esc(v) { return S.escapeHTML(v); }
  function fmtNum(n) { return window.KebellApp ? window.KebellApp.fmtNum(n) : String(n); }

  /* Ikon SVG inline (stroke currentColor, tanpa emoji, tanpa CDN). */
  var ICON_PATHS = {
    chart: '<path d="M4 20V10M10 20V4M16 20v-8M22 20H2"/>',
    box: '<path d="M12 3 4 7v10l8 4 8-4V7l-8-4Z"/><path d="M4 7l8 4 8-4"/><path d="M12 11v10"/>',
    folder: '<path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7Z"/>',
    database: '<ellipse cx="12" cy="5.5" rx="8" ry="3"/><path d="M4 5.5v13c0 1.7 3.6 3 8 3s8-1.3 8-3v-13"/><path d="M4 12c0 1.7 3.6 3 8 3s8-1.3 8-3"/>',
    sliders: '<path d="M4 7h9M17 7h3M4 17h3M11 17h9"/><circle cx="15" cy="7" r="2.2"/><circle cx="9" cy="17" r="2.2"/>',
    list: '<path d="M8 6h13M8 12h13M8 18h13"/><path d="M3.5 6h.01M3.5 12h.01M3.5 18h.01"/>',
    download: '<path d="M12 3v11"/><path d="m7 10 5 5 5-5"/><path d="M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"/>',
    eye: '<path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/>',
    shield: '<path d="M12 3l7 3v6c0 4.5-3 7.5-7 9-4-1.5-7-4.5-7-9V6l7-3Z"/><path d="m9 12 2 2 4-4"/>',
    key: '<circle cx="8" cy="15" r="4.5"/><path d="m11.2 11.8 8.3-8.3M17 6l3 3M14 9l2.5 2.5"/>',
    check: '<path d="m4 12.5 5 5L20 6.5"/>',
    info: '<circle cx="12" cy="12" r="9"/><path d="M12 11v5"/><path d="M12 8h.01"/>',
    calendar: '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>',
    pencil: '<path d="M16.5 4.5a2.1 2.1 0 0 1 3 3L8 19l-4 1 1-4L16.5 4.5Z"/>',
    copy: '<rect x="9" y="9" width="12" height="12" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/>',
    power: '<path d="M12 3v8"/><path d="M6.3 6.5a8 8 0 1 0 11.4 0"/>',
    trash: '<path d="M4 7h16M9 7V4h6v3M6 7l1 13a1 1 0 0 0 1 1h8a1 1 0 0 0 1-1l1-13"/><path d="M10 11v6M14 11v6"/>',
    tag: '<path d="M3 12V4a1 1 0 0 1 1-1h8l9 9-9 9-9-9Z"/><circle cx="8" cy="8" r="1.6"/>'
  };
  function icon(name, cls) {
    return '<svg class="icon-svg' + (cls ? ' ' + cls : '') + '" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' + (ICON_PATHS[name] || ICON_PATHS.box) + '</svg>';
  }
  var STAR_PATH = 'M12 3.6l2.5 5.2 5.7.7-4.2 4 1.1 5.6L12 16.4l-5.1 2.7L8 13.5 3.8 9.5l5.7-.7L12 3.6Z';
  function starSvg() {
    return '<svg class="star-svg star-on" viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false"><path d="' + STAR_PATH + '"/></svg>';
  }
  /* Ikon APK: URL gambar jadi <img>, selain itu monogram huruf awal. */
  function appIconInner(a) {
    var v = String(a.icon || '').trim();
    var isImg = v && ((S.isSafeUrl && S.isSafeUrl(v)) || (/^[a-z0-9._\-/]+$/i.test(v) && /\.(png|jpe?g|webp|svg|gif)$/i.test(v)));
    if (isImg) return '<img class="card-icon-img" src="' + esc(v) + '" alt="Ikon ' + esc(a.name) + '" loading="lazy" decoding="async">';
    var letter = String(a.name || '?').replace(/[^a-z0-9]/gi, '').charAt(0).toUpperCase() || '?';
    return '<span class="card-initial" aria-hidden="true">' + esc(letter) + '</span>';
  }
  /* Sparkline SVG dari data nyata (per-APK atau harian), bukan karangan. */
  function sparkSvg(values) {
    var vals = (values || []).map(function (v) { return Number(v) || 0; });
    if (!vals.length) vals = [0, 0];
    if (vals.length === 1) vals = [vals[0], vals[0]];
    var w = 120, h = 36, pad = 3;
    var max = Math.max.apply(null, vals), min = Math.min.apply(null, vals);
    var span = (max - min) || 1;
    var pts = vals.map(function (v, i) {
      var x = pad + (i / (vals.length - 1)) * (w - pad * 2);
      var y = h - pad - ((v - min) / span) * (h - pad * 2);
      return [Math.round(x * 10) / 10, Math.round(y * 10) / 10];
    });
    var line = pts.map(function (pt) { return pt[0] + ',' + pt[1]; }).join(' ');
    var area = pad + ',' + (h - pad) + ' ' + line + ' ' + (w - pad) + ',' + (h - pad);
    var last = pts[pts.length - 1];
    return '<svg class="spark-svg" viewBox="0 0 ' + w + ' ' + h + '" preserveAspectRatio="none" aria-hidden="true" focusable="false">' +
      '<polygon class="spark-area" points="' + area + '"/><polyline class="spark-line" points="' + line + '"/>' +
      '<circle class="spark-dot" cx="' + last[0] + '" cy="' + last[1] + '" r="2.6"/></svg>';
  }
  function setSpark(id, values) { var el = $(id); if (el) el.innerHTML = sparkSvg(values); }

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
  var ADMIN_SECTION_LABELS = { dashboard: 'Dashboard', apps: 'APK', categories: 'Kategori', database: 'Database', license: 'Lisensi', settings: 'Pengaturan', logs: 'Log Aktivitas' };
  function showSection(name) {
    state.section = name;
    var login = $('adminLogin'), main = $('adminMain');
    if (login) login.style.display = 'none';
    if (main) main.style.display = '';
    document.querySelectorAll('.admin-menu button').forEach(function (b) { b.classList.toggle('active', b.getAttribute('data-section') === name); });
    var label = $('adminMenuLabel'); if (label) label.textContent = ADMIN_SECTION_LABELS[name] || name;
    closeAdminMenu();
    document.querySelectorAll('.admin-section').forEach(function (s) { s.style.display = s.id === 'adminSection-' + name ? '' : 'none'; });
    if (name === 'license') renderLicenseStatus();
    renderAdmin();
  }

  /* Menu dropdown admin: buka/tutup, tutup saat klik di luar atau Esc. */
  function closeAdminMenu() {
    var wrap = $('adminMenuWrap'); if (wrap) wrap.classList.remove('open');
    var btn = $('adminMenuBtn'); if (btn) btn.setAttribute('aria-expanded', 'false');
  }
  function toggleAdminMenu() {
    var wrap = $('adminMenuWrap'); if (!wrap) return;
    var open = !wrap.classList.contains('open');
    wrap.classList.toggle('open', open);
    var btn = $('adminMenuBtn'); if (btn) btn.setAttribute('aria-expanded', open ? 'true' : 'false');
  }

  function login(username, password) {
    var lock = isLocked();
    if (lock) { toast('Akun terkunci ' + lock + ' detik. Tunggu dulu, baru coba lagi.', 'error'); return; }
    S.sha256Hex(password).then(function (hash) {
      var attempts = loadJSON(LOCK_KEY, { count: 0, until: 0 });
      if (username === 'admin' && hash === getPassHash()) {
        saveJSON(AUTH_KEY, { token: S.randomToken(32), at: Date.now(), username: 'admin' });
        saveJSON(LOCK_KEY, { count: 0, until: 0 });
        state.authed = true;
        logActivity('login', 'Login berhasil');
        toast('Selamat datang kembali, admin.', 'success');
        showSection('dashboard');
        // Jembatani ke sesi PHP (bila server tersedia): login ke
        // php/admin-api.php supaya fitur server (backup ZIP, statistik
        // harian, status lisensi) bisa dipakai. Gagal di sini tidak
        // menggagalkan login lokal (mode statis tetap jalan).
        try {
          var fd = new FormData();
          fd.append('username', username); fd.append('password', password);
          fetch('php/admin-api.php?action=login', { method: 'POST', body: fd })
            .then(function (r) { return r.json().catch(function () { return null; }).then(function (d) { return { status: r.status, body: d }; }); })
            .catch(function () { return null; })
            .then(function (res) {
              var ok = !!(res && res.body && res.body.ok);
              state.serverAdmin = ok;
              state.serverLoginError = ok ? '' : ((res && res.body && res.body.error) || (res ? 'HTTP ' + res.status : 'server tidak menjawab'));
              if (!ok) {
                toast('Login server gagal (' + state.serverLoginError + '). Status lisensi & statistik server tidak bisa dibaca sampai login server berhasil — periksa password admin di database (bisa berbeda dari password lokal).', 'error');
              }
            });
        } catch (e) { state.serverAdmin = false; state.serverLoginError = 'server tidak menjawab'; }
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
    toast('Kamu sudah keluar. Sampai jumpa.', 'success');
  }

  /* Susun dashboard jadi baris KPI + panel grafik. Node lama
     (admTotalApps, admChart, admTopList, admDailyChart, admDailyList,
     admLicenseStatus, dst.) dipindah apa adanya, id tidak berubah;
     canvas lama disembunyikan karena grafiknya kini SVG. */
  function ensureDashboardShell() {
    var section = $('adminSection-dashboard'); if (!section) return;
    var card = section.querySelector('.admin-card'); if (!card || card.querySelector('.kpi-row')) return;
    var kpi = function (iconName, label, slotId, subHtml, sparkId) {
      return '<article class="kpi-card"><span class="kpi-icon" aria-hidden="true">' + icon(iconName) + '</span>' +
        '<span class="kpi-label">' + label + '</span><span class="kpi-value-slot" id="' + slotId + '"></span>' +
        '<span class="kpi-sub">' + subHtml + '</span>' +
        (sparkId ? '<span class="kpi-spark" id="' + sparkId + '" aria-hidden="true"></span>' : '') + '</article>';
    };
    var row = document.createElement('div');
    row.className = 'kpi-row';
    row.innerHTML =
      kpi('box', 'Total APK', 'admSlotApps', '<span id="admSlotActive"></span> aktif · <span id="admSlotCat"></span> kategori', 'admSparkApps') +
      kpi('download', 'Total unduhan', 'admSlotDl', 'dari semua APK di katalog', 'admSparkDl') +
      kpi('eye', 'Total dilihat', 'admSlotViews', 'halaman detail APK dibuka', 'admSparkViews') +
      '<article class="kpi-card"><span class="kpi-icon" aria-hidden="true">' + icon('shield') + '</span>' +
      '<span class="kpi-label">Lisensi</span><strong class="kpi-value kpi-value-text" id="admKpiLicense">Memeriksa…</strong>' +
      '<span class="kpi-sub" id="admKpiLicenseSub">Status dari server lisensi</span></article>';
    var h3 = card.querySelector('h3');
    if (h3 && h3.nextSibling) card.insertBefore(row, h3.nextSibling); else card.insertBefore(row, card.firstChild);
    var moveValue = function (id, slotId) {
      var el = $(id), slot = $(slotId);
      if (el && slot) { el.classList.add('kpi-value'); slot.parentNode.replaceChild(el, slot); }
    };
    var oldP = $('admTotalApps') ? $('admTotalApps').parentNode : null;
    moveValue('admTotalApps', 'admSlotApps');
    moveValue('admTotalDl', 'admSlotDl');
    moveValue('admTotalViews', 'admSlotViews');
    var moveSub = function (id, slotId) {
      var el = $(id), slot = $(slotId);
      if (el && slot) { el.classList.add('kpi-sub-num'); slot.parentNode.replaceChild(el, slot); }
    };
    moveSub('admActive', 'admSlotActive');
    moveSub('admTotalCat', 'admSlotCat');
    if (oldP && oldP.tagName === 'P' && !oldP.textContent.replace(/[^a-z0-9]/gi, '').replace(/totalapkunduhandilihatkategoriaktif/gi, '')) oldP.remove();

    var grid = document.createElement('div');
    grid.className = 'dash-grid';
    grid.innerHTML =
      '<div class="dash-panel"><h4 class="dash-title">' + icon('chart') + '<span>Unduhan APK teratas</span></h4>' +
      '<div class="chart-wrap" id="admChartWrap"></div><h4 class="dash-subtitle">Top 5 APK</h4><div id="admTopSlot"></div></div>' +
      '<div class="dash-panel"><h4 class="dash-title">' + icon('calendar') + '<span>Pengunjung 7 hari terakhir</span></h4>' +
      '<div class="chart-wrap" id="admDailyWrap"></div><div id="admDailySlot"></div></div>' +
      '<div class="dash-panel dash-panel-wide"><h4 class="dash-title">' + icon('shield') + '<span>Lisensi</span></h4><div id="admLicenseSlot"></div></div>';
    card.appendChild(grid);
    var moveInto = function (id, slotId, cls, hide) {
      var el = $(id), slot = $(slotId);
      if (el && slot) { if (cls) el.classList.add(cls); if (hide) el.style.display = 'none'; slot.appendChild(el); }
    };
    moveInto('admChart', 'admChartWrap', null, true);
    moveInto('admTopList', 'admTopSlot', 'top-list', false);
    moveInto('admDailyChart', 'admDailyWrap', null, true);
    moveInto('admDailyList', 'admDailySlot', 'daily-list', false);
    moveInto('admLicenseStatus', 'admLicenseSlot', null, false);
    card.querySelectorAll('h4:not(.dash-title):not(.dash-subtitle)').forEach(function (h) { h.remove(); });
  }

  function renderDashboard() {
    ensureDashboardShell();
    var d = getData();
    var totalDl = d.apps.reduce(function (s, a) { return s + (Number(a.downloads) || 0); }, 0);
    var totalViews = d.apps.reduce(function (s, a) { return s + (Number(a.views) || 0); }, 0);
    var set = function (id, v) { var el = $(id); if (el) el.textContent = v; };
    set('admTotalApps', d.apps.length);
    set('admTotalDl', fmtNum(totalDl));
    set('admTotalViews', fmtNum(totalViews));
    set('admTotalCat', (d.categories || []).length);
    set('admActive', d.apps.filter(function (a) { return a.active !== false; }).length);
    /* Sparkline KPI dari data nyata: sebaran APK per kategori untuk
       total APK; unduhan/dilihat per APK (diganti tren harian begitu
       renderDailyStats dapat data 7 hari). */
    var catCounts = (d.categories || []).map(function (c) {
      return d.apps.filter(function (a) { return a.category === c.id; }).length;
    });
    setSpark('admSparkApps', catCounts.length > 1 ? catCounts : d.apps.map(function (a) { return a.active === false ? 0 : 1; }));
    if (!state.dailyDays) {
      var byDl = d.apps.slice().sort(function (a, b) { return b.downloads - a.downloads; });
      setSpark('admSparkDl', byDl.map(function (a) { return a.downloads; }).reverse());
      var byVw = d.apps.slice().sort(function (a, b) { return b.views - a.views; });
      setSpark('admSparkViews', byVw.map(function (a) { return a.views; }).reverse());
    }
    var top = d.apps.slice().sort(function (a, b) { return b.downloads - a.downloads; }).slice(0, 5);
    var maxTop = Math.max.apply(null, top.map(function (a) { return Number(a.downloads) || 0; }).concat([1]));
    var el = $('admTopList');
    if (el) el.innerHTML = top.map(function (a, i) {
      var pct = Math.round(((Number(a.downloads) || 0) / maxTop) * 100);
      return '<li class="top-item"><span class="top-rank" aria-hidden="true">' + (i + 1) + '</span>' +
        '<span class="top-main"><span class="top-name">' + esc(a.name) + '</span>' +
        '<span class="top-bar" aria-hidden="true"><span class="top-bar-fill" style="width:' + pct + '%"></span></span></span>' +
        '<strong class="top-count">' + fmtNum(a.downloads) + '</strong></li>';
    }).join('') || '<li class="top-empty">Belum ada APK. Tambahkan APK pertama di tab APK.</li>';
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
      state.dailyDays = days;
      setSpark('admSparkDl', days.map(function (d) { return d.downloads; }));
      setSpark('admSparkViews', days.map(function (d) { return d.views; }));
      var wrap = $('admDailyWrap'); if (!wrap) return;
      var max = Math.max.apply(null, days.map(function (d) { return Math.max(d.downloads, d.views); }).concat([1]));
      var W = 560, H = 220, base = 186, topPad = 18, groupW = (W - 32) / Math.max(days.length, 1);
      var bars = '', labels = '', grid = '';
      [0.25, 0.5, 0.75, 1].forEach(function (f) {
        var y = Math.round(base - f * (base - topPad));
        grid += '<line class="chart-grid" x1="16" y1="' + y + '" x2="' + (W - 16) + '" y2="' + y + '"/>';
      });
      days.forEach(function (d, i) {
        var gx = 16 + i * groupW;
        var hDl = Math.max(d.downloads ? 4 : 0, (d.downloads / max) * (base - topPad));
        var hVw = Math.max(d.views ? 4 : 0, (d.views / max) * (base - topPad));
        bars += '<rect class="chart-bar chart-bar-dl" x="' + Math.round(gx + groupW / 2 - 17) + '" y="' + Math.round(base - hDl) + '" width="15" height="' + Math.round(hDl) + '" rx="4"><title>' + esc(d.date) + ': ' + d.downloads + ' unduhan</title></rect>';
        bars += '<rect class="chart-bar chart-bar-vw" x="' + Math.round(gx + groupW / 2 + 2) + '" y="' + Math.round(base - hVw) + '" width="15" height="' + Math.round(hVw) + '" rx="4"><title>' + esc(d.date) + ': ' + d.views + ' dilihat</title></rect>';
        labels += '<text class="chart-label" x="' + Math.round(gx + groupW / 2) + '" y="' + (base + 20) + '" text-anchor="middle">' + esc(String(d.date).slice(8, 10) + '/' + String(d.date).slice(5, 7)) + '</text>';
      });
      var cv = $('admDailyChart'); if (cv) cv.style.display = 'none';
      var old = wrap.querySelector('.chart-svg'); if (old) old.remove();
      var holder = document.createElement('div');
      holder.innerHTML = '<p class="chart-legend"><span class="legend-item"><span class="legend-swatch legend-dl" aria-hidden="true"></span>Unduhan</span>' +
        '<span class="legend-item"><span class="legend-swatch legend-vw" aria-hidden="true"></span>Dilihat</span></p>' +
        '<svg class="chart-svg" viewBox="0 0 ' + W + ' ' + H + '" role="img" aria-label="Grafik pengunjung harian 7 hari terakhir, unduhan dan dilihat per hari">' +
        '<title>Pengunjung harian 7 hari terakhir</title>' + grid + bars + labels + '</svg>';
      wrap.appendChild(holder);
    }
    function renderList(days) {
      if (!listEl) return;
      listEl.innerHTML = days.map(function (d) {
        var label = d.date;
        try { label = new Date(d.date + 'T00:00:00').toLocaleDateString('id-ID', { weekday: 'short', day: 'numeric', month: 'short' }); } catch (e) {}
        return '<li class="daily-item"><span class="daily-date">' + esc(label) + '</span>' +
          '<span class="daily-num">' + icon('download') + '<strong>' + d.downloads + '</strong> unduhan</span>' +
          '<span class="daily-num">' + icon('eye') + '<strong>' + d.views + '</strong> dilihat</span></li>';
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
      if (listEl) listEl.innerHTML += '<li class="daily-note">' + icon('info') + '<span>Mode statis: angka ini dari riwayat unduhan browser ini saja. Data dilihat butuh server MySQL.</span></li>';
    });
  }

  /* Status lisensi di dashboard + halaman Lisensi (dari
     php/admin-api.php?action=license_status).
     PENTING: error server JANGAN disamarkan jadi "Mode statis".
     - HTTP 401/503/500 + pesan JSON -> tampilkan pesan aslinya, supaya
       penyebabnya kelihatan (sesi PHP habis, password server beda dari
       password lokal, database belum dikonfigurasi, dsb.).
     - Hanya bila fetch gagal total (server PHP tidak terjangkau / file
       tidak ada) -> label "Mode statis" memang benar.
     force=true melewati cache 6 jam (tombol "Periksa ulang"). */
  function renderLicenseStatus(force) {
    var el = $('admLicenseStatus'); var full = $('admLicenseFull');
    if (!el && !full) return;
    var url = 'php/admin-api.php?action=license_status' + (force ? '&force=1' : '');
    fetch(url).then(function (r) {
      return r.json().catch(function () { return null; }).then(function (d) { return { status: r.status, ok: r.ok, body: d }; });
    }).then(function (res) {
      if (!res || !res.body || !res.body.license) {
        var msg = (res && res.body && res.body.error) || 'Server menjawab bukan JSON (kemungkinan error PHP di admin-api.php).';
        throw { http: true, status: res ? res.status : 0, message: msg };
      }
      var l = res.body.license;
      state.licenseLast = l;
      var tok = l.token || {};
      var integ = l.integrity || {};
      var ok = /valid|aktif|active|ok/i.test(String(l.status || '')) && !/tidak|invalid|expired|kedaluwarsa/i.test(String(l.status || ''));
      var kpi = $('admKpiLicense'); if (kpi) kpi.textContent = l.status || '-';
      var kpiSub = $('admKpiLicenseSub');
      if (kpiSub) kpiSub.textContent = l.expires_at ? 'Berlaku sampai ' + l.expires_at : (l.reason || 'Status dari server lisensi');
      var row = function (iconName, label, value) {
        return '<p class="lic-row"><span class="lic-icon" aria-hidden="true">' + icon(iconName) + '</span><span class="lic-label">' + label + '</span><strong class="lic-value">' + value + '</strong></p>';
      };
      if (el) {
        el.innerHTML = '<p class="lic-head"><span class="badge lic-pill ' + (ok ? 'lic-ok' : 'lic-warn') + '">' + icon(ok ? 'check' : 'info') + esc(l.status || '-') + '</span>' +
          '<span class="lic-key">' + esc(l.key || '-') + '</span>' +
          (l.expires_at ? '<span class="lic-exp">Berlaku sampai ' + esc(l.expires_at) + '</span>' : '') +
          '<a class="btn btn-small" href="php/license.php">Kelola lisensi</a></p>' +
          (l.reason ? '<p class="lic-reason">' + esc(l.reason) + '</p>' : '') +
          row('box', 'Produk', esc(l.product || 'kebell-download')) +
          row('info', 'Domain', esc(l.domain || '—')) +
          row('key', 'Token kapabilitas', tok.valid ? 'Valid (' + esc(tok.source || '') + ', sampai ' + esc(tok.expires_at || '-') + ')' : 'Tidak ada / tidak valid') +
          row('shield', 'Integritas file inti', esc(integ.status || '-') + (integ.reason ? ' — ' + esc(integ.reason) : '')) +
          row('info', 'Encoding file lisensi', esc(l.encoding || '-'));
      }
      if (full) {
        full.innerHTML = '<p class="lic-head"><span class="badge lic-pill ' + (ok ? 'lic-ok' : 'lic-warn') + '">' + icon(ok ? 'check' : 'info') + esc(l.status || '-') + '</span>' +
          '<span class="lic-key">' + esc(l.key || '-') + '</span></p>' +
          (l.reason ? '<p class="lic-reason">' + esc(l.reason) + '</p>' : '') +
          row('box', 'Produk', esc(l.product || 'kebell-download')) +
          row('info', 'Domain', esc(l.domain || '—')) +
          row('calendar', 'Berlaku sampai', esc(l.expires_at || 'Selamanya / tidak ada tanggal')) +
          row('key', 'Token kapabilitas', tok.valid ? 'Valid (' + esc(tok.source || '') + ', sampai ' + esc(tok.expires_at || '-') + ')' : 'Tidak ada / tidak valid') +
          row('shield', 'Integritas file inti', esc(integ.status || '-') + (integ.reason ? ' — ' + esc(integ.reason) : '')) +
          row('info', 'Encoding file lisensi', esc(l.encoding || '-'));
      }
    }).catch(function (err) {
      var http = !!(err && err.http);
      var detail = http ? String(err.message || ('HTTP ' + err.status)) : 'Server PHP tidak terjangkau dari sini (fetch gagal).';
      var hint = '';
      if (http && err.status === 401) hint = 'Sesi server habis, atau password admin di database berbeda dari password lokal — keluar lalu login ulang memakai password admin database.';
      else if (http && err.status === 503) hint = 'Database belum dikonfigurasi — jalankan installer atau periksa php/config.php.';
      else if (http) hint = 'Periksa log error PHP di cPanel (error_log) untuk detailnya.';
      else hint = 'Kemungkinan server PHP belum jalan, file admin-api.php belum ter-upload, atau kamu membuka admin dalam mode statis (tanpa server).';
      var kpi = $('admKpiLicense'); if (kpi) kpi.textContent = http ? 'Tidak terbaca' : 'Mode statis';
      var kpiSub = $('admKpiLicenseSub'); if (kpiSub) kpiSub.textContent = http ? detail : 'Server lisensi tidak menjawab';
      var html = '<p class="lic-head"><span class="badge lic-pill lic-warn">' + icon('info') + (http ? 'Tidak bisa dibaca' : 'Mode statis') + '</span>' +
        '<a class="btn btn-small" href="php/license.php">Halaman aktivasi</a></p>' +
        '<p class="lic-reason">' + esc(detail) + '</p>' +
        '<p class="lic-reason">' + esc(hint) + '</p>';
      if (el) el.innerHTML = html;
      if (full) full.innerHTML = html;
    });
  }

  /* Aktivasi kunci baru dari halaman Lisensi admin. */
  function activateLicense() {
    var input = $('licenseKeyInput'), msg = $('licenseActivateMsg');
    var key = input ? input.value.trim() : '';
    if (!key) { if (msg) msg.textContent = 'Isi dulu kunci lisensinya.'; return; }
    if (msg) msg.textContent = 'Mengaktifkan…';
    fetch('php/admin-api.php?action=activate_license', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ license_key: key }) })
      .then(function (r) { return r.json().catch(function () { return null; }).then(function (d) { return { status: r.status, ok: r.ok, body: d }; }); })
      .then(function (res) {
        if (res && res.body && res.body.ok) {
          if (msg) msg.textContent = 'Lisensi aktif' + (res.body.code ? ' (' + res.body.code + ')' : '') + (res.body.online === false ? ' — verifikasi offline, server lisensi tidak menjawab.' : '.');
          toast('Lisensi diaktifkan.', 'success');
          renderLicenseStatus(true);
        } else {
          var e = (res && res.body && (res.body.error || res.body.message)) || ('HTTP ' + (res ? res.status : '?'));
          if (msg) msg.textContent = 'Aktivasi gagal: ' + e;
        }
      }).catch(function () { if (msg) msg.textContent = 'Aktivasi gagal: server tidak menjawab (mode statis?).'; });
  }
  function drawChart(apps) {
    var wrap = $('admChartWrap'); if (!wrap) return;
    var cv = $('admChart'); if (cv) cv.style.display = 'none';
    var top = apps.slice().sort(function (a, b) { return b.downloads - a.downloads; }).slice(0, 6);
    var old = wrap.querySelector('.chart-svg, .chart-empty'); if (old) old.remove();
    if (!top.length) {
      var empty = document.createElement('p');
      empty.className = 'chart-empty';
      empty.textContent = 'Belum ada APK, jadi belum ada yang bisa digrafikkan.';
      wrap.appendChild(empty);
      return;
    }
    var max = Math.max.apply(null, top.map(function (a) { return Number(a.downloads) || 0; }).concat([1]));
    var W = 560, H = 230, base = 192, topPad = 26, groupW = (W - 32) / top.length;
    var grid = '', bars = '';
    [0.25, 0.5, 0.75, 1].forEach(function (f) {
      var y = Math.round(base - f * (base - topPad));
      grid += '<line class="chart-grid" x1="16" y1="' + y + '" x2="' + (W - 16) + '" y2="' + y + '"/>';
    });
    top.forEach(function (a, i) {
      var cx = 16 + i * groupW + groupW / 2;
      var h = Math.max(4, ((Number(a.downloads) || 0) / max) * (base - topPad));
      var bw = Math.min(52, groupW - 18);
      bars += '<rect class="chart-bar chart-bar-main" x="' + Math.round(cx - bw / 2) + '" y="' + Math.round(base - h) + '" width="' + Math.round(bw) + '" height="' + Math.round(h) + '" rx="7" fill="url(#admBarGrad)"><title>' + esc(a.name) + ': ' + fmtNum(a.downloads) + ' unduhan</title></rect>';
      bars += '<text class="chart-value" x="' + Math.round(cx) + '" y="' + Math.round(base - h - 7) + '" text-anchor="middle">' + fmtNum(a.downloads) + '</text>';
      bars += '<text class="chart-label" x="' + Math.round(cx) + '" y="' + (base + 20) + '" text-anchor="middle">' + esc(String(a.name).length > 13 ? String(a.name).slice(0, 12) + '…' : a.name) + '</text>';
    });
    var holder = document.createElement('div');
    holder.innerHTML = '<svg class="chart-svg" viewBox="0 0 ' + W + ' ' + H + '" role="img" aria-label="Grafik batang 6 APK teratas berdasarkan unduhan">' +
      '<title>Top 6 APK berdasarkan unduhan</title>' +
      '<defs><linearGradient id="admBarGrad" x1="0" y1="0" x2="0" y2="1">' +
      '<stop offset="0%" stop-color="#4ade80"/><stop offset="100%" stop-color="#16a34a"/></linearGradient></defs>' +
      grid + bars + '</svg>';
    wrap.appendChild(holder.firstChild);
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
      var off = a.active === false;
      return '<tr><td><input type="checkbox" class="adm-check" data-id="' + esc(a.id) + '"' + checked + ' aria-label="Pilih ' + esc(a.name) + '"></td>' +
        '<td><span class="adm-app"><span class="adm-app-icon" style="background:' + esc(a.gradient || '') + '">' + appIconInner(a) + '</span>' +
        '<span class="adm-app-main"><strong class="adm-app-name">' + esc(a.name) + '</strong>' +
        '<small class="adm-app-meta">v' + esc(a.version) + ' · ' + esc(a.sizeText || (a.sizeMB + ' MB')) + '</small></span></span></td>' +
        '<td><span class="chip chip-static">' + icon('tag') + '<span>' + esc(a.category) + '</span></span></td>' +
        '<td class="adm-num">' + fmtNum(a.downloads) + '</td><td class="adm-num">' + fmtNum(a.views) + '</td>' +
        '<td class="adm-num"><span class="adm-rating">' + starSvg() + '<strong>' + esc(a.rating) + '</strong></span></td>' +
        '<td><span class="badge ' + (off ? 'status-off' : 'status-on') + '">' + (off ? 'Nonaktif' : 'Aktif') + '</span></td>' +
        '<td><span class="adm-row-actions">' +
        '<button class="btn btn-small" data-adm="edit" data-id="' + esc(a.id) + '" aria-label="Edit ' + esc(a.name) + '">' + icon('pencil') + '<span>Edit</span></button>' +
        '<button class="btn btn-small" data-adm="dup" data-id="' + esc(a.id) + '" aria-label="Duplikat ' + esc(a.name) + '">' + icon('copy') + '<span>Duplikat</span></button>' +
        '<button class="btn btn-small" data-adm="toggle" data-id="' + esc(a.id) + '" aria-label="' + (off ? 'Aktifkan ' : 'Nonaktifkan ') + esc(a.name) + '">' + icon('power') + '<span>' + (off ? 'Aktifkan' : 'Nonaktifkan') + '</span></button>' +
        '<button class="btn btn-small btn-danger" data-adm="delete" data-id="' + esc(a.id) + '" aria-label="Hapus ' + esc(a.name) + '">' + icon('trash') + '<span>Hapus</span></button>' +
        '</span></td></tr>';
    }).join('') || '<tr><td colspan="8"><span class="adm-empty">' + icon('box') + '<span>Tidak ada APK yang cocok. Coba kata kunci lain, atau tambah APK baru.</span></span></td></tr>';
    var sel = $('adminSelectedCount'); if (sel) sel.textContent = state.selected.length + ' dipilih';
  }

  function renderCategoriesAdmin() {
    var d = getData();
    var el = $('adminCatList'); if (!el) return;
    el.innerHTML = (d.categories || []).map(function (c) {
      var n = d.apps.filter(function (a) { return a.category === c.id; }).length;
      return '<li class="cat-item"><span class="cat-icon" aria-hidden="true">' + icon('folder') + '</span>' +
        '<strong class="cat-name">' + esc(c.name) + '</strong><span class="chip chip-static"><span>' + n + ' APK</span></span>' +
        '<button class="btn btn-small btn-danger" data-adm="delcat" data-id="' + esc(c.id) + '" aria-label="Hapus kategori ' + esc(c.name) + '">' + icon('trash') + '<span>Hapus</span></button></li>';
    }).join('') || '<li class="cat-item"><span class="cat-name">Belum ada kategori. Buat satu lewat form di bawah.</span></li>';
    var sel = $('appCategory');
    if (sel) sel.innerHTML = (d.categories || []).map(function (c) { return '<option value="' + esc(c.id) + '">' + esc(c.name) + '</option>'; }).join('');
  }

  function renderLogs() {
    var logs = loadJSON(LOG_KEY, []);
    var el = $('adminLogList'); if (!el) return;
    el.innerHTML = logs.slice(0, 50).map(function (l) {
      return '<li class="log-item"><time class="log-time">' + esc(new Date(l.at).toLocaleString('id-ID')) + '</time>' +
        '<span class="badge log-action">' + esc(l.action) + '</span><span class="log-detail">' + esc(l.detail || '') + '</span></li>';
    }).join('') || '<li class="log-item"><span class="log-detail">Belum ada aktivitas tercatat.</span></li>';
  }

  function renderDatabaseSection() {
    var d = getData();
    var el = $('dbInfo'); if (!el) return;
    var aktif = d.apps.filter(function (a) { return a.active !== false; }).length;
    el.innerHTML = '<div class="stats db-stats">' +
      '<div class="stat"><strong>' + d.apps.length + '</strong><span>Total APK</span></div>' +
      '<div class="stat"><strong>' + aktif + '</strong><span>APK aktif</span></div>' +
      '<div class="stat"><strong>' + (d.categories || []).length + '</strong><span>Kategori</span></div></div>' +
      '<p class="db-note">' + icon('database') + '<span>Data lokal tersimpan di localStorage <code>kebell_download_v1</code> di browser ini.</span></p>' +
      '<p class="db-note">' + icon('info') + '<span>Skema server ada di <code>database/schema.sql</code> (MySQL) dan <code>database/schema.sqlite.sql</code> (SQLite). Cara importnya ada di <code>database/README-database.md</code>.</span></p>';
  }

  function renderAdmin() {
    if (!state.authed) return;
    renderDashboard(); renderAppTable(); renderCategoriesAdmin(); renderLogs(); renderDatabaseSection();
    var d = getData();
    var s = $('setSiteName'); if (s) s.value = (d.site && d.site.name) || 'Kebell Download';
    var t = $('setTagline'); if (t) t.value = (d.site && d.site.tagline) || '';
    var legacyAccent = { ['#6366' + 'f1']: '#16a34a', ['#4f46' + 'e5']: '#15803d', ['#8b5c' + 'f6']: '#22c55e', ['#a78b' + 'fa']: '#4ade80' };
    var theme = (d.site && d.site.theme) || {};
    var ac = $('setAccent'); if (ac) ac.value = legacyAccent[String(theme.accent || '').toLowerCase()] || theme.accent || '#16a34a';
    var ac2 = $('setAccent2'); if (ac2) ac2.value = legacyAccent[String(theme.accent2 || '').toLowerCase()] || theme.accent2 || '#22c55e';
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
    $('appIcon').value = app ? (app.icon || '') : '';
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
      description: S.cleanText(input.description, 2000), icon: S.cleanText($('appIcon').value, 20) || '',
      gradient: existing ? existing.gradient : 'linear-gradient(135deg,#16a34a,#22c55e)',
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
    toast(existing ? 'Perubahan ' + app.name + ' tersimpan.' : app.name + ' masuk katalog.', 'success');
    renderAdmin();
  }

  /* Tab admin dan judul section diberi ikon SVG. Teks lama dibersihkan
     dari emoji di depannya; data-section dan id tidak berubah. */
  function decorateAdminChrome() {
    var navIcons = { dashboard: 'chart', apps: 'box', categories: 'folder', database: 'database', license: 'shield', settings: 'sliders', logs: 'list' };
    document.querySelectorAll('.admin-menu button').forEach(function (b) {
      if (b.querySelector('.icon-svg')) return;
      var label = b.textContent.replace(/^[^A-Za-z]+/, '').trim();
      b.innerHTML = icon(navIcons[b.getAttribute('data-section')] || 'box') + '<span>' + esc(label) + '</span>';
    });
    document.querySelectorAll('.admin-section').forEach(function (sec) {
      var name = sec.id.replace('adminSection-', '');
      var h = sec.querySelector('h3');
      if (h && !h.querySelector('.icon-svg')) {
        h.classList.add('admin-title');
        h.innerHTML = icon(navIcons[name] || 'box') + '<span>' + esc(h.textContent.trim()) + '</span>';
      }
    });
  }

  function bind() {
    decorateAdminChrome();
    var menuBtn = $('adminMenuBtn');
    if (menuBtn) menuBtn.addEventListener('click', function (e) { e.stopPropagation(); toggleAdminMenu(); });
    document.addEventListener('click', function (e) {
      var wrap = $('adminMenuWrap');
      if (wrap && wrap.classList.contains('open') && !e.target.closest('#adminMenuWrap')) closeAdminMenu();
    });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeAdminMenu(); });
    var licRefresh = $('adminLicenseRefresh');
    if (licRefresh) licRefresh.addEventListener('click', function () { renderLicenseStatus(true); });
    var licForm = $('licenseActivateForm');
    if (licForm) licForm.addEventListener('submit', function (e) { e.preventDefault(); activateLicense(); });
    var loginForm = $('loginForm');
    if (loginForm) loginForm.addEventListener('submit', function (e) { e.preventDefault(); login($('loginUser').value.trim(), $('loginPass').value); });
    var closeBtn = $('adminClose');
    if (closeBtn) closeBtn.addEventListener('click', close);
    var logoutBtn = $('adminLogout');
    if (logoutBtn) logoutBtn.addEventListener('click', logout);
    document.addEventListener('click', function (e) {
      var nav = e.target.closest('.admin-menu button');
      if (nav) { showSection(nav.getAttribute('data-section')); return; }
      var btn = e.target.closest('[data-adm]');
      if (!btn) return;
      var action = btn.getAttribute('data-adm'), id = btn.getAttribute('data-id');
      var d = getData();
      var app = d.apps.find(function (a) { return String(a.id) === String(id); });
      if (action === 'edit' && app) openForm(app);
      if (action === 'dup' && app) {
        var copy = Object.assign({}, app, { id: S.makeSlug(app.name + '-salinan'), name: app.name + ' (Salinan)', downloads: 0, views: 0 });
        d.apps.push(copy); setData(d); logActivity('duplikat_app', copy.name); toast('Salinan dibuat: ' + copy.name + '. Tinggal edit seperlunya.', 'success'); renderAdmin();
      }
      if (action === 'toggle' && app) {
        app.active = app.active === false ? true : false;
        setData(d); logActivity('moderasi', app.name + ' -> ' + (app.active ? 'Aktif' : 'Nonaktif')); toast(app.active ? app.name + ' tampil lagi di katalog.' : app.name + ' disembunyikan dari katalog.', 'success'); renderAdmin();
      }
      if (action === 'delete' && app) {
        if (!window.confirm('Hapus "' + app.name + '"? Tindakan ini tidak bisa dibatalkan.')) return;
        d.apps = d.apps.filter(function (a) { return String(a.id) !== String(id); });
        setData(d); logActivity('hapus_app', app.name); toast('APK dihapus dari katalog.', 'success'); renderAdmin();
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
      if (!state.selected.length) { toast('Centang dulu APK yang mau dihapus.', 'error'); return; }
      if (!window.confirm('Hapus ' + state.selected.length + ' APK yang dipilih?')) return;
      var d = getData();
      d.apps = d.apps.filter(function (a) { return state.selected.indexOf(String(a.id)) === -1; });
      logActivity('hapus_massal', state.selected.length + ' APK');
      state.selected = []; setData(d); toast('APK terpilih sudah dihapus.', 'success'); renderAdmin();
    });
    var expJson = $('adminExportJson');
    if (expJson) expJson.addEventListener('click', function () { downloadFile('kebell-export.json', JSON.stringify(getData(), null, 2), 'application/json'); logActivity('export_json', 'Export JSON'); toast('File JSON tersimpan di perangkatmu.', 'success'); });
    var expSql = $('adminExportSql');
    if (expSql) expSql.addEventListener('click', function () { downloadFile('kebell-export.sql', exportSQL(), 'text/plain'); logActivity('export_sql', 'Export SQL'); toast('File SQL tersimpan. Siap diimpor ke MySQL.', 'success'); });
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
          setData(data); logActivity('import_json', data.apps.length + ' APK'); toast('Import beres, ' + data.apps.length + ' APK masuk katalog.', 'success'); renderAdmin();
        } catch (err) { toast('Import gagal. File itu bukan JSON katalog yang valid.', 'error'); }
      };
      reader.readAsText(file);
    });
    var backup = $('adminBackup');
    if (backup) backup.addEventListener('click', function () { downloadFile('kebell-backup-' + new Date().toISOString().slice(0, 10) + '.json', JSON.stringify({ data: getData(), logs: loadJSON(LOG_KEY, []), exportedAt: new Date().toISOString() }, null, 2), 'application/json'); toast('Backup tersimpan. Simpan di tempat aman ya.', 'success'); });
    var exportServer = $('adminExportServer');
    if (exportServer) exportServer.addEventListener('click', function () {
      // Export server (php/admin-api.php?action=export_data): data
      // langsung dari MySQL, butuh sesi admin + token lisensi (export).
      fetch('php/admin-api.php?action=export_data').then(function (r) { return r.json(); }).then(function (d) {
        if (!d || !d.ok) throw new Error((d && d.error) || 'export gagal');
        downloadFile('kebell-export-server-' + new Date().toISOString().slice(0, 10) + '.json', JSON.stringify(d, null, 2), 'application/json');
        logActivity('export_data', 'Export data server (JSON)');
        toast('Export dari server tersimpan.', 'success');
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
          setData(data); logActivity('restore', 'Restore dari backup'); toast('Data pulih dari backup.', 'success'); renderAdmin();
        } catch (err) { toast('Restore gagal. File backup itu tidak valid.', 'error'); }
      };
      reader.readAsText(file);
    });
    var reset = $('adminReset');
    if (reset) reset.addEventListener('click', function () {
      if (!window.confirm('Reset semua data ke 12 APK contoh? Perubahan admin akan hilang.')) return;
      localStorage.removeItem(KEY);
      fetch('data/apps.json').then(function (r) { return r.json(); }).then(function (data) {
        saveJSON(KEY, data); logActivity('reset', 'Reset ke data contoh'); toast('Katalog kembali ke 12 APK contoh.', 'success'); renderAdmin(); if (window.KebellApp) window.KebellApp.renderAll();
      });
    });
    var passForm = $('changePassForm');
    if (passForm) passForm.addEventListener('submit', function (e) {
      e.preventDefault();
      var oldP = $('oldPass').value, newP = $('newPass').value, newP2 = $('newPass2').value;
      if (newP.length < 6) { toast('Password baru minimal 6 karakter. Tambah sedikit lagi.', 'error'); return; }
      if (newP !== newP2) { toast('Ulangi passwordnya belum sama. Cek lagi ya.', 'error'); return; }
      S.sha256Hex(oldP).then(function (oldHash) {
        if (oldHash !== getPassHash()) { toast('Password lama tidak cocok.', 'error'); return; }
        return S.sha256Hex(newP).then(function (newHash) {
          saveJSON(PASS_KEY, newHash); logActivity('ganti_password', 'Password admin diubah'); toast('Password admin sudah diganti.', 'success'); passForm.reset();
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
      delete d.site.announcement;
      var accent = $('setAccent').value, accent2 = $('setAccent2').value;
      if (/^#[0-9a-fA-F]{6}$/.test(accent)) d.site.theme = { accent: accent, accent2: /^#[0-9a-fA-F]{6}$/.test(accent2) ? accent2 : '#22c55e' };
      setData(d);
      try { localStorage.setItem('kebell_settings_v1', JSON.stringify(d.site)); } catch (err) {}
      logActivity('pengaturan', 'Nama, tagline, dan tema diubah');
      toast('Pengaturan situs tersimpan dan langsung tampil.', 'success');
      if (window.KebellApp) window.KebellApp.renderAll();
    });
    var catForm = $('categoryForm');
    if (catForm) catForm.addEventListener('submit', function (e) {
      e.preventDefault();
      var d = getData(); d.categories = d.categories || [];
      var name = S.cleanText($('catName').value, 100);
      if (!name) { toast('Nama kategori masih kosong.', 'error'); return; }
      var id = S.makeSlug(name);
      if (d.categories.some(function (c) { return c.id === id; })) { toast('Kategori itu sudah ada di daftar.', 'error'); return; }
      d.categories.push({ id: id, name: name, icon: S.cleanText($('catIcon').value, 20) || '', description: '' });
      setData(d); logActivity('tambah_kategori', name); toast('Kategori ' + name + ' ditambahkan.', 'success'); catForm.reset(); renderAdmin();
    });
  }

  window.KebellAdmin = { open: open, close: close, logout: logout, exportSQL: exportSQL, showSection: showSection };
  document.addEventListener('DOMContentLoaded', bind);
})();
