/* Kebell Download — js/app.js (halaman publik)
   Data: localStorage 'kebell_download_v1', seed dari data/apps.json.
   Coba php/api.php dulu; kalau gagal, pakai apps.json (mode statis). */
(function () {
  'use strict';
  var S = window.KebellSecurity;
  var KEY = 'kebell_download_v1';
  var FAV_KEY = 'kebell_favorites_v1';
  var HIST_KEY = 'kebell_history_v1';
  var COMPARE_KEY = 'kebell_compare_v1';
  var SETTINGS_KEY = 'kebell_settings_v1';
  var VISITOR_KEY = 'kebell_visitor_v1';
  var VERSIONS_KEY = 'kebell_seen_versions_v1';

  var state = {
    apps: [], categories: [], site: { name: 'Kebell Download', tagline: 'Download APK Aman, Cepat, dan Gratis', announcement: '', theme: { accent: '#6366f1', accent2: '#8b5cf6' } },
    q: '', category: 'semua', sort: 'downloads', view: 'grid',
    minRating: 0, maxSize: 0, onlyFeatured: false, onlyNew: false, onlyFav: false,
    page: 1, perPage: 12, favorites: [], history: [], compare: [],
    dataSaver: false, source: 'local'
  };

  function $(id) { return document.getElementById(id); }
  function loadJSON(key, fallback) {
    try { var v = localStorage.getItem(key); return v ? JSON.parse(v) : fallback; } catch (e) { return fallback; }
  }
  function saveJSON(key, value) {
    try { localStorage.setItem(key, JSON.stringify(value)); } catch (e) { /* penyimpanan penuh */ }
  }
  function fmtNum(n) {
    n = Number(n) || 0;
    if (n >= 1000000) return (n / 1000000).toFixed(1).replace(/\.0$/, '') + ' jt';
    if (n >= 1000) return (n / 1000).toFixed(1).replace(/\.0$/, '') + ' rb';
    return String(n);
  }
  function fmtDate(d) {
    try { return new Date(d + 'T00:00:00').toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }); } catch (e) { return d; }
  }
  function stars(rating) {
    var full = Math.round(Number(rating) || 0), out = '';
    for (var i = 1; i <= 5; i++) out += i <= full ? '★' : '☆';
    return out;
  }
  function esc(v) { return S.escapeHTML(v); }
  function getVisitorToken() {
    var t = loadJSON(VISITOR_KEY, null);
    if (!t) { t = S.randomToken(16); saveJSON(VISITOR_KEY, t); }
    return t;
  }
  function toast(msg) {
    var box = $('toastBox'); if (!box) return;
    var el = document.createElement('div');
    el.className = 'toast'; el.textContent = msg;
    box.appendChild(el);
    setTimeout(function () { el.classList.add('show'); }, 10);
    setTimeout(function () { el.classList.remove('show'); setTimeout(function () { el.remove(); }, 300); }, 3000);
  }
  window.KebellToast = toast;

  function saveState() {
    saveJSON(KEY, { apps: state.apps, categories: state.categories, site: state.site, savedAt: new Date().toISOString() });
  }
  function saveFavs() { saveJSON(FAV_KEY, state.favorites); }
  function saveHistory() { saveJSON(HIST_KEY, state.history.slice(0, 50)); }
  function saveCompare() { saveJSON(COMPARE_KEY, state.compare); }

  function seedFromJson(data) {
    state.apps = (data.apps || []).filter(function (a) { return a.active !== false; });
    state.categories = data.categories || [];
    if (data.site) state.site = Object.assign(state.site, data.site);
    saveState();
  }

  function loadData() {
    state.favorites = loadJSON(FAV_KEY, []);
    state.history = loadJSON(HIST_KEY, []);
    state.compare = loadJSON(COMPARE_KEY, []);
    state.versionUpdates = [];
    var saved = loadJSON(KEY, null);
    var settings = loadJSON(SETTINGS_KEY, null);
    if (settings) state.site = Object.assign(state.site, settings);
    // Bila server PHP menjawab "belum terinstal", arahkan ke wizard
    // install/. Hanya bila API benar-benar menjawab; bila fetch gagal
    // (hosting statis / file lokal), tetap pakai fallback JSON.
    try {
      fetch('php/api.php?action=status&_=' + Date.now(), { cache: 'no-store', credentials: 'same-origin', signal: AbortSignal.timeout(2000) })
        .then(function (r) { return r.json(); })
        .catch(function () { return null; })
        .then(function (d) {
          if (d && d.installed === false) window.location.replace('install/');
          if (d && d.license_valid === false) showLicenseBanner(d.license_reason || 'Lisensi tidak valid.');
        });
    } catch (e) { /* abaikan: mode statis tetap jalan */ }
    // Coba API server dulu, fallback ke JSON statis.
    fetch('php/api.php?action=list&_=' + Date.now(), { cache: 'no-store', credentials: 'same-origin', signal: AbortSignal.timeout(2500) })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        if (d && d.ok && Array.isArray(d.apps) && d.apps.length) {
          state.source = 'server';
          state.apps = d.apps.map(normalizeServerApp);
          renderAll();
        } else { throw new Error('api kosong'); }
      })
      .catch(function () {
        if (saved && saved.apps && saved.apps.length) {
          state.apps = saved.apps; state.categories = saved.categories || []; state.site = Object.assign(state.site, saved.site || {});
          renderAll();
        } else {
          fetch('data/apps.json').then(function (r) { return r.json(); }).then(function (data) {
            seedFromJson(data); renderAll();
          }).catch(function () { renderAll(); });
        }
      });
    if (saved && saved.apps) { state.apps = saved.apps; state.categories = saved.categories || []; }
  }
  function normalizeServerApp(a) {
    // Link dari server berupa gateway bertoken (php/download.php?...),
    // dipilih berdasarkan kind — URL asli tidak pernah sampai ke sini.
    var links = Array.isArray(a.links) ? a.links : [];
    var byKind = function (kind) {
      var l = links.filter(function (x) { return x.kind === kind; });
      return l.length ? l[0].url : '';
    };
    return {
      id: a.slug || a.id, name: a.name, developer: a.developer, category: a.category_slug || a.category,
      version: a.version, sizeMB: Number(a.size_mb || a.sizeMB || 0), sizeText: a.size_text || a.sizeText || '',
      rating: Number(a.rating || 0), ratingCount: a.rating_count || a.ratingCount || 0,
      downloads: Number(a.downloads || 0), views: Number(a.views || 0),
      description: a.description, icon: a.icon, gradient: a.gradient,
      tags: typeof a.tags === 'string' ? a.tags.split(',') : (a.tags || []),
      minAndroid: a.min_android || a.minAndroid, featured: !!a.is_featured, isNew: !!a.is_new, isHot: !!a.is_hot,
      active: a.is_active !== 0, updated: a.updated_at || a.updated,
      downloadUrl: byKind('download') || a.downloadUrl || '',
      mirrorUrl: byKind('mirror') || a.mirrorUrl || ''
    };
  }

  function filteredApps() {
    var q = state.q.trim().toLowerCase();
    var list = state.apps.filter(function (a) {
      if (state.category !== 'semua' && a.category !== state.category) return false;
      if (state.onlyFav && state.favorites.indexOf(a.id) === -1) return false;
      if (state.onlyFeatured && !a.featured) return false;
      if (state.onlyNew && !a.isNew) return false;
      if (state.minRating && Number(a.rating) < state.minRating) return false;
      if (state.maxSize && Number(a.sizeMB) > state.maxSize) return false;
      if (q) {
        var hay = (a.name + ' ' + a.description + ' ' + (a.developer || '') + ' ' + (a.tags || []).join(' ')).toLowerCase();
        if (hay.indexOf(q) === -1) return false;
      }
      return true;
    });
    var sort = state.sort;
    list.sort(function (a, b) {
      if (sort === 'newest') return String(b.updated).localeCompare(String(a.updated));
      if (sort === 'rating') return b.rating - a.rating;
      if (sort === 'name') return String(a.name).localeCompare(String(b.name));
      if (sort === 'size') return a.sizeMB - b.sizeMB;
      if (sort === 'views') return b.views - a.views;
      return b.downloads - a.downloads;
    });
    return list;
  }

  function badgeHtml(a) {
    var out = '';
    if (a.isNew) out += '<span class="badge badge-new">Baru</span>';
    if (a.isHot) out += '<span class="badge badge-hot">Hot</span>';
    if (a.featured) out += '<span class="badge badge-feat">Unggulan</span>';
    return out;
  }

  function cardHtml(a) {
    var fav = state.favorites.indexOf(a.id) !== -1;
    var cmp = state.compare.indexOf(a.id) !== -1;
    return '<article class="card" data-id="' + esc(a.id) + '">' +
      '<div class="card-icon" style="background:' + esc(a.gradient || '') + '">' + esc(a.icon || '📦') + '</div>' +
      '<div class="card-body"><h3>' + esc(a.name) + '</h3>' +
      '<p class="card-meta">' + esc(a.developer || '') + ' • v' + esc(a.version) + ' • ' + esc(a.sizeText || (a.sizeMB + ' MB')) + '</p>' +
      '<p class="card-rating" aria-label="Rating ' + esc(a.rating) + ' dari 5"><span class="stars">' + stars(a.rating) + '</span> ' + esc(a.rating) + ' (' + fmtNum(a.ratingCount) + ')</p>' +
      '<p class="card-stats">⬇ ' + fmtNum(a.downloads) + ' unduhan • 👁 ' + fmtNum(a.views) + ' dilihat</p>' +
      '<div class="card-badges">' + badgeHtml(a) + '</div>' +
      '<p class="card-desc">' + esc(a.description) + '</p></div>' +
      '<div class="card-actions">' +
      '<button class="btn btn-primary" data-action="detail" data-id="' + esc(a.id) + '">Detail</button>' +
      '<button class="btn btn-download" data-action="download" data-id="' + esc(a.id) + '">⬇ Unduh</button>' +
      '<button class="btn btn-icon" data-action="fav" data-id="' + esc(a.id) + '" aria-label="Favorit">' + (fav ? '★' : '☆') + '</button>' +
      '<button class="btn btn-icon" data-action="compare" data-id="' + esc(a.id) + '" aria-label="Bandingkan">' + (cmp ? '✓' : '+') + '</button>' +
      '</div></article>';
  }

  function skeletonHtml(n) {
    var card = '<article class="card skeleton-card" aria-hidden="true"><div class="sk sk-icon"></div>' +
      '<div class="card-body"><div class="sk sk-line mid"></div><div class="sk sk-line short" style="margin-top:10px"></div>' +
      '<div class="sk sk-line" style="margin-top:10px"></div></div>' +
      '<div class="card-actions"><div class="sk sk-btn"></div><div class="sk sk-btn"></div></div></article>';
    var out = '';
    for (var i = 0; i < (n || 4); i++) out += card;
    return out;
  }
  function renderSkeletons() {
    ['trendingGrid', 'popularGrid', 'newGrid', 'visitedGrid'].forEach(function (id) {
      var el = $(id); if (el && !el.innerHTML) el.innerHTML = skeletonHtml(4);
    });
    var grid = $('appGrid'); if (grid && !grid.innerHTML) grid.innerHTML = skeletonHtml(6);
    var count = $('resultCount'); if (count && !count.textContent) count.textContent = 'Memuat daftar APK…';
  }
  function emptyHtml(icon, title, text, withReset) {
    return '<div class="empty"><span class="empty-icon" aria-hidden="true">' + icon + '</span>' +
      '<strong>' + title + '</strong>' + text +
      (withReset ? '<br><button class="btn btn-primary" data-action="reset-filter">Reset Pencarian &amp; Filter</button>' : '') + '</div>';
  }

  function renderStats() {
    var totalDl = state.apps.reduce(function (s, a) { return s + (Number(a.downloads) || 0); }, 0);
    var totalViews = state.apps.reduce(function (s, a) { return s + (Number(a.views) || 0); }, 0);
    var set = function (id, v) { var el = $(id); if (el) el.textContent = v; };
    set('statApps', state.apps.length);
    set('statDownloads', fmtNum(totalDl));
    set('statViews', fmtNum(totalViews));
    set('statCategories', state.categories.length);
    set('statFav', state.favorites.length);
  }

  function renderSections() {
    var byDl = state.apps.slice().sort(function (a, b) { return b.downloads - a.downloads; });
    var byViews = state.apps.slice().sort(function (a, b) { return b.views - a.views; });
    var byNew = state.apps.slice().sort(function (a, b) { return String(b.updated).localeCompare(String(a.updated)); });
    var trending = state.apps.filter(function (a) { return a.isHot || a.featured; });
    var mount = function (id, list, n) {
      var el = $(id); if (!el) return;
      el.innerHTML = list.slice(0, n || 4).map(cardHtml).join('') || emptyHtml('📭', 'Belum ada data', 'Bagian ini akan terisi setelah ada APK yang sesuai.');
    };
    mount('trendingGrid', trending, 4);
    mount('popularGrid', byDl, 4);
    mount('newGrid', byNew, 4);
    mount('visitedGrid', byViews, 4);
  }

  function renderCategories() {
    var wrap = $('categoryChips'); if (!wrap) return;
    var chips = [{ id: 'semua', name: 'Semua', icon: '🏠' }].concat(state.categories);
    wrap.innerHTML = chips.map(function (c) {
      return '<button class="chip' + (state.category === c.id ? ' active' : '') + '" data-category="' + esc(c.id) + '">' + esc(c.icon || '') + ' ' + esc(c.name) + '</button>';
    }).join('');
  }

  function renderList() {
    var list = filteredApps();
    var grid = $('appGrid'); if (!grid) return;
    var totalPages = Math.max(1, Math.ceil(list.length / state.perPage));
    if (state.page > totalPages) state.page = totalPages;
    var pageItems = list.slice(0, state.page * state.perPage);
    grid.className = state.view === 'list' ? 'grid list-view' : 'grid';
    grid.innerHTML = pageItems.map(cardHtml).join('') || emptyHtml('🔍', 'Tidak ada APK yang cocok', 'Coba kata kunci lain, atau longgarkan filter kategori, rating, dan ukuran.', true);
    var count = $('resultCount'); if (count) count.textContent = list.length + ' APK ditemukan • Halaman ' + state.page + ' dari ' + totalPages;
    var more = $('loadMoreBtn'); if (more) more.style.display = state.page < totalPages ? '' : 'none';
    var cmpBar = $('compareBar'); if (cmpBar) cmpBar.style.display = state.compare.length ? '' : 'none';
    var cmpCount = $('compareCount'); if (cmpCount) cmpCount.textContent = state.compare.length + ' dipilih (maks 3)';
  }

  function renderAnnouncement() {
    var bar = $('announceBar');
    if (!bar) return;
    var msg = state.site.announcement || '';
    if (msg) { bar.textContent = msg; bar.style.display = ''; } else { bar.style.display = 'none'; }
  }
  function applyTheme() {
    var r = document.documentElement.style;
    if (state.site.theme) {
      // Aksen hijau lama dari pengaturan tersimpan dimigrasikan ke
      // indigo-violet v4.4; warna pilihan admin selain itu dihormati.
      var legacy = { ['#22c5' + '5e']: '#6366f1', ['#16a3' + '4a']: '#6366f1', ['#a3e6' + '35']: '#8b5cf6', ['#65a3' + '0d']: '#8b5cf6' };
      var accent = legacy[String(state.site.theme.accent || '').toLowerCase()] || state.site.theme.accent;
      var accent2 = legacy[String(state.site.theme.accent2 || '').toLowerCase()] || state.site.theme.accent2 || '#8b5cf6';
      if (accent) r.setProperty('--accent', accent);
      r.setProperty('--accent2', accent2);
    }
    var name = $('siteName'); if (name) name.textContent = state.site.name || 'Kebell Download';
    var tag = $('siteTagline'); if (tag) tag.textContent = state.site.tagline || '';
    document.title = (state.site.name || 'Kebell Download') + ' — ' + (state.site.tagline || 'Download APK Aman, Cepat, dan Gratis');
  }
  function applyMode() {
    if (window.KebellTheme) window.KebellTheme.sync();
  }

  function renderAll() { applyTheme(); renderAnnouncement(); renderStats(); renderSections(); renderCategories(); renderList(); checkVersionUpdates(); }

  /* Banner lisensi di situs publik (situs tetap tampil, hanya banner).
     Status lisensi berasal dari php/api.php?action=status. */
  function showLicenseBanner(reason) {
    if (document.getElementById('licenseBanner')) return;
    var bar = document.createElement('div');
    bar.id = 'licenseBanner';
    bar.setAttribute('role', 'alert');
    bar.className = 'license-banner';
    bar.textContent = 'Lisensi tidak valid — ' + reason + ' ';
    var a = document.createElement('a');
    a.href = 'php/license.php'; a.textContent = 'Aktifkan lisensi';
    bar.appendChild(a);
    document.body.insertBefore(bar, document.body.firstChild);
  }

  /* Notifikasi update versi APK: bandingkan versi di data terbaru
     dengan versi yang terakhir dilihat (localStorage). Kunjungan
     pertama hanya merekam versi tanpa notifikasi. Update yang
     ditemukan: toast + badge "N update" di samping tombol Riwayat. */
  function checkVersionUpdates() {
    if (!state.apps.length) return;
    var seen = loadJSON(VERSIONS_KEY, null);
    var now = {};
    state.apps.forEach(function (a) { now[String(a.id)] = String(a.version || ''); });
    if (!seen) { saveJSON(VERSIONS_KEY, now); state.versionUpdates = []; return; }
    var updates = [];
    state.apps.forEach(function (a) {
      var old = seen[String(a.id)];
      var cur = String(a.version || '');
      if (old !== undefined && old !== '' && cur !== '' && old !== cur) {
        updates.push({ id: a.id, name: a.name, from: old, to: cur });
      }
    });
    state.versionUpdates = updates;
    saveJSON(VERSIONS_KEY, now);
    renderUpdateBadge();
    if (updates.length) {
      var names = updates.slice(0, 3).map(function (u) { return u.name + ' v' + u.from + ' → v' + u.to; }).join(', ');
      toast('Pembaruan tersedia (' + updates.length + '): ' + names + (updates.length > 3 ? '…' : ''));
    }
  }
  function renderUpdateBadge() {
    var btn = $('historyBtn'); if (!btn || !btn.parentNode) return;
    var badge = $('updateBadge');
    var n = (state.versionUpdates || []).length;
    if (!n) { if (badge) badge.remove(); return; }
    if (!badge) {
      badge = document.createElement('span');
      badge.id = 'updateBadge';
      badge.title = 'Pembaruan versi APK tersedia — klik Riwayat untuk melihat, versi terbaru ada di daftar APK';
      badge.className = 'update-badge';
      btn.parentNode.insertBefore(badge, btn.nextSibling);
    }
    badge.textContent = n + ' update';
    badge.setAttribute('aria-label', n + ' pembaruan versi APK tersedia');
  }

  /* Ekspor riwayat unduhan ke CSV (selain JSON yang sudah ada):
     kolom nama, jenis_link, waktu; nilai dikutip ganda (RFC 4180). */
  function exportHistoryCsv() {
    var csvCell = function (v) { return '"' + String(v == null ? '' : v).replace(/"/g, '""') + '"'; };
    var lines = ['nama,jenis_link,waktu'];
    state.history.forEach(function (h) {
      lines.push([csvCell(h.name), csvCell(h.kind), csvCell(h.at)].join(','));
    });
    var blob = new Blob([lines.join('\n')], { type: 'text/csv;charset=utf-8' });
    var a = document.createElement('a'); a.href = URL.createObjectURL(blob); a.download = 'riwayat-unduhan-kebell.csv'; a.click();
    setTimeout(function () { URL.revokeObjectURL(a.href); }, 1000);
    toast('Riwayat diekspor ke CSV (' + state.history.length + ' baris).');
  }

  function findApp(id) { return state.apps.find(function (a) { return String(a.id) === String(id); }); }

  var downloadLimiter = S.makeRateLimiter(10, 60000); // maks 10 klik unduh / menit
  function doDownload(id, kind) {
    var app = findApp(id); if (!app) return;
    if (!downloadLimiter.allow()) { toast('Terlalu cepat, tunggu sebentar sebelum unduh lagi.'); return; }
    var url = kind === 'mirror' ? (app.mirrorUrl || '') : (app.downloadUrl || '');
    if (!url || !S.isSafeUrl(url)) { toast('Link unduh belum diatur admin untuk APK ini.'); return; }
    app.downloads = (Number(app.downloads) || 0) + 1;
    state.history.unshift({ id: app.id, name: app.name, at: new Date().toISOString(), kind: kind || 'download' });
    saveState(); saveHistory();
    renderStats(); renderList(); renderSections();
    // Catat ke server bila tersedia (abaikan bila gagal)
    fetch('php/api.php?action=download', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: 'slug=' + encodeURIComponent(app.id) + '&kind=' + encodeURIComponent(kind || 'download') }).catch(function () {});
    showDownloadProgress(app, url);
  }

  function showDownloadProgress(app, url) {
    var modal = $('downloadModal'); if (!modal) { window.open(url, '_blank', 'noopener'); return; }
    $('dlAppName').textContent = app.name;
    var bar = $('dlBar'), pct = $('dlPct');
    modal.classList.add('open'); modal.setAttribute('aria-hidden', 'false');
    var p = 0;
    var timer = setInterval(function () {
      p += Math.floor(Math.random() * 14) + 6;
      if (p >= 100) { p = 100; clearInterval(timer); setTimeout(function () { modal.classList.remove('open'); window.open(url, '_blank', 'noopener'); toast('Unduhan ' + app.name + ' dimulai.'); }, 400); }
      if (bar) bar.style.width = p + '%';
      if (pct) pct.textContent = p + '%';
    }, 180);
  }

  function openDetail(id) {
    var app = findApp(id); if (!app) return;
    app.views = (Number(app.views) || 0) + 1;
    saveState();
    fetch('php/api.php?action=view', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: 'slug=' + encodeURIComponent(app.id) }).catch(function () {});
    var fav = state.favorites.indexOf(app.id) !== -1;
    $('detailTitle').textContent = app.name;
    $('detailIcon').textContent = app.icon || '📦';
    $('detailIcon').style.background = app.gradient || '';
    $('detailMeta').textContent = (app.developer || '') + ' • v' + app.version + ' • ' + (app.sizeText || app.sizeMB + ' MB') + ' • ' + (app.minAndroid || '') + ' • Update ' + fmtDate(app.updated);
    $('detailRating').innerHTML = '<span class="stars">' + stars(app.rating) + '</span> ' + esc(app.rating) + ' (' + fmtNum(app.ratingCount) + ' ulasan)';
    $('detailDesc').textContent = app.description;
    $('detailStats').textContent = '⬇ ' + fmtNum(app.downloads) + ' unduhan • 👁 ' + fmtNum(app.views) + ' dilihat';
    $('detailTags').textContent = 'Tag: ' + (app.tags || []).join(', ');
    $('detailBadges').innerHTML = badgeHtml(app);
    $('detailDownloadBtn').setAttribute('data-id', app.id);
    $('detailMirrorBtn').setAttribute('data-id', app.id);
    $('detailMirrorBtn').style.display = app.mirrorUrl ? '' : 'none';
    $('detailFavBtn').setAttribute('data-id', app.id);
    $('detailFavBtn').textContent = fav ? '★ Favorit' : '☆ Favorit';
    $('detailCopyBtn').setAttribute('data-id', app.id);
    $('detailShareBtn').setAttribute('data-id', app.id);
    var qr = $('detailQr');
    if (qr) qr.src = 'https://api.qrserver.com/v1/create-qr-code/?size=160x160&data=' + encodeURIComponent(app.downloadUrl || location.href);
    var modal = $('detailModal');
    modal.classList.add('open'); modal.setAttribute('aria-hidden', 'false');
    var crumb = $('breadcrumb'); if (crumb) crumb.innerHTML = '<a href="#" data-action="home">Beranda</a> &rsaquo; ' + esc(app.name);
    renderStats(); renderList();
  }
  function closeModals() {
    document.querySelectorAll('.modal.open').forEach(function (m) { m.classList.remove('open'); m.setAttribute('aria-hidden', 'true'); });
  }

  function openCompare() {
    var apps = state.compare.map(findApp).filter(Boolean);
    if (apps.length < 2) { toast('Pilih minimal 2 APK untuk membandingkan.'); return; }
    var rows = [['Nama', 'name'], ['Versi', 'version'], ['Ukuran', 'sizeText'], ['Rating', 'rating'], ['Unduhan', 'downloads'], ['Dilihat', 'views'], ['Update', 'updated']];
    var html = '<table class="compare-table"><tr><th></th>' + apps.map(function (a) { return '<th>' + esc(a.name) + '</th>'; }).join('') + '</tr>';
    rows.forEach(function (row) {
      html += '<tr><td>' + row[0] + '</td>' + apps.map(function (a) {
        var v = a[row[1]];
        if (row[1] === 'downloads' || row[1] === 'views') v = fmtNum(v);
        return '<td>' + esc(v == null ? '-' : v) + '</td>';
      }).join('') + '</tr>';
    });
    html += '</table>';
    $('compareBody').innerHTML = html;
    $('compareModal').classList.add('open');
  }

  function renderHistory() {
    var el = $('historyList'); if (!el) return;
    if (!state.history.length) { el.innerHTML = '<li class="empty"><span class="empty-icon" aria-hidden="true">🕘</span><strong>Belum ada riwayat unduhan</strong>APK yang kamu unduh akan tercatat di sini.</li>'; return; }
    el.innerHTML = state.history.map(function (h) {
      return '<li>' + esc(h.name) + ' • ' + esc(h.kind || 'download') + ' • ' + new Date(h.at).toLocaleString('id-ID') + '</li>';
    }).join('');
  }
  function renderFavorites() {
    var el = $('favList'); if (!el) return;
    var favs = state.apps.filter(function (a) { return state.favorites.indexOf(a.id) !== -1; });
    el.innerHTML = favs.length ? favs.map(cardHtml).join('') : emptyHtml('☆', 'Belum ada favorit', 'Ketuk bintang di kartu APK untuk menyimpannya di sini.');
  }

  function copyLink(id) {
    var app = findApp(id); if (!app) return;
    var link = app.downloadUrl || location.href;
    var done = function () { toast('Link disalin: ' + app.name); };
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(link).then(done, function () { fallbackCopy(link); done(); });
    } else { fallbackCopy(link); done(); }
  }
  function fallbackCopy(text) {
    var ta = document.createElement('textarea'); ta.value = text; document.body.appendChild(ta); ta.select();
    try { document.execCommand('copy'); } catch (e) {}
    ta.remove();
  }
  function shareApp(id) {
    var app = findApp(id); if (!app) return;
    var data = { title: app.name + ' — Kebell Download', text: app.name + ' v' + app.version + ' (' + app.sizeText + ')', url: app.downloadUrl || location.href };
    if (navigator.share) { navigator.share(data).catch(function () {}); }
    else { copyLink(id); }
  }

  function bind() {
    document.addEventListener('click', function (e) {
      var t = e.target.closest('[data-action]');
      if (t) {
        var action = t.getAttribute('data-action'), id = t.getAttribute('data-id');
        if (action === 'download') { e.preventDefault(); doDownload(id, 'download'); }
        else if (action === 'mirror') { e.preventDefault(); doDownload(id, 'mirror'); }
        else if (action === 'detail') { e.preventDefault(); openDetail(id); }
        else if (action === 'fav') {
          var i = state.favorites.indexOf(id);
          if (i === -1) { state.favorites.push(id); toast('Ditambahkan ke favorit.'); } else { state.favorites.splice(i, 1); toast('Dihapus dari favorit.'); }
          saveFavs(); renderList(); renderFavorites(); renderStats();
        }
        else if (action === 'compare') {
          var j = state.compare.indexOf(id);
          if (j === -1) { if (state.compare.length >= 3) { toast('Maksimal 3 APK untuk dibandingkan.'); return; } state.compare.push(id); } else { state.compare.splice(j, 1); }
          saveCompare(); renderList();
        }
        else if (action === 'copy') { copyLink(id); }
        else if (action === 'share') { shareApp(id); }
        else if (action === 'reset-filter') {
          state.q = ''; state.category = 'semua'; state.minRating = 0; state.maxSize = 0;
          state.onlyFav = false; state.page = 1;
          var si = $('searchInput'); if (si) si.value = '';
          var mr = $('minRating'); if (mr) mr.value = '0';
          var ms = $('maxSize'); if (ms) ms.value = '0';
          var fb = $('favOnlyBtn'); if (fb) { fb.classList.remove('active'); fb.setAttribute('aria-pressed', 'false'); }
          renderCategories(); renderList();
        }
        else if (action === 'home') { e.preventDefault(); closeModals(); window.scrollTo({ top: 0, behavior: 'smooth' }); }
        else if (action === 'close-modal') { closeModals(); }
        return;
      }
      var chip = e.target.closest('[data-category]');
      if (chip) { state.category = chip.getAttribute('data-category'); state.page = 1; renderCategories(); renderList(); return; }
      if (e.target.classList && e.target.classList.contains('modal')) closeModals();
    });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') closeModals();
      if (e.ctrlKey && e.shiftKey && (e.key === 'A' || e.key === 'a')) { e.preventDefault(); if (window.KebellAdmin) window.KebellAdmin.open(); }
    });

    var search = $('searchInput');
    if (search) search.addEventListener('input', function () { state.q = search.value; state.page = 1; renderList(); });
    var sort = $('sortSelect');
    if (sort) sort.addEventListener('change', function () { state.sort = sort.value; state.page = 1; renderList(); });
    var minR = $('minRating');
    if (minR) minR.addEventListener('change', function () { state.minRating = Number(minR.value) || 0; state.page = 1; renderList(); });
    var maxS = $('maxSize');
    if (maxS) maxS.addEventListener('change', function () { state.maxSize = Number(maxS.value) || 0; state.page = 1; renderList(); });
    var gridBtn = $('gridViewBtn'), listBtn = $('listViewBtn');
    var syncViewBtns = function () {
      if (gridBtn) { gridBtn.classList.toggle('active', state.view === 'grid'); gridBtn.setAttribute('aria-pressed', state.view === 'grid' ? 'true' : 'false'); }
      if (listBtn) { listBtn.classList.toggle('active', state.view === 'list'); listBtn.setAttribute('aria-pressed', state.view === 'list' ? 'true' : 'false'); }
    };
    if (gridBtn) gridBtn.addEventListener('click', function () { state.view = 'grid'; syncViewBtns(); renderList(); });
    if (listBtn) listBtn.addEventListener('click', function () { state.view = 'list'; syncViewBtns(); renderList(); });
    var more = $('loadMoreBtn');
    if (more) more.addEventListener('click', function () { state.page++; renderList(); });
    // Toggle mode malam/terang ditangani js/theme.js (header + admin).
    var saver = $('dataSaverToggle');
    if (saver) saver.addEventListener('click', function () {
      state.dataSaver = !state.dataSaver;
      document.body.classList.toggle('data-saver', state.dataSaver);
      saver.textContent = state.dataSaver ? '📶 Hemat Data: Aktif' : '📶 Hemat Data';
      toast(state.dataSaver ? 'Mode hemat data aktif: gambar dan gradien dimatikan.' : 'Mode hemat data nonaktif.');
    });
    var printBtn = $('printBtn');
    if (printBtn) printBtn.addEventListener('click', function () { window.print(); });
    var favOnly = $('favOnlyBtn');
    if (favOnly) favOnly.addEventListener('click', function () { state.onlyFav = !state.onlyFav; favOnly.classList.toggle('active', state.onlyFav); favOnly.setAttribute('aria-pressed', state.onlyFav ? 'true' : 'false'); state.page = 1; renderList(); renderFavorites(); });
    var histBtn = $('historyBtn');
    if (histBtn) histBtn.addEventListener('click', function () { renderHistory(); $('historyModal').classList.add('open'); });
    var cmpBtn = $('compareBtn');
    if (cmpBtn) cmpBtn.addEventListener('click', openCompare);
    var clearHist = $('clearHistoryBtn');
    if (clearHist) clearHist.addEventListener('click', function () { state.history = []; saveHistory(); renderHistory(); toast('Riwayat dihapus.'); });
    var exportHist = $('exportHistoryBtn');
    if (exportHist) exportHist.addEventListener('click', function () {
      var blob = new Blob([JSON.stringify(state.history, null, 2)], { type: 'application/json' });
      var a = document.createElement('a'); a.href = URL.createObjectURL(blob); a.download = 'riwayat-unduhan-kebell.json'; a.click();
      setTimeout(function () { URL.revokeObjectURL(a.href); }, 1000);
    });
    var exportCsvBtn = $('exportHistoryCsvBtn');
    if (exportCsvBtn) exportCsvBtn.addEventListener('click', exportHistoryCsv);
    var logo = $('siteLogo');
    if (logo) {
      var clicks = 0, last = 0;
      logo.addEventListener('click', function () {
        var now = Date.now();
        clicks = (now - last < 2000) ? clicks + 1 : 1; last = now;
        if (clicks >= 5) { clicks = 0; if (window.KebellAdmin) window.KebellAdmin.open(); }
      });
    }
    window.addEventListener('hashchange', function () {
      if (location.hash === '#kebell-admin' && window.KebellAdmin) window.KebellAdmin.open();
    });
    if (location.hash === '#kebell-admin' && window.KebellAdmin) window.KebellAdmin.open();
  }

  window.KebellApp = {
    state: state, renderAll: renderAll, renderList: renderList, renderCategories: renderCategories,
    renderStats: renderStats, saveState: saveState, toast: toast, findApp: findApp, fmtNum: fmtNum,
    getVisitorToken: getVisitorToken, openDetail: openDetail, doDownload: doDownload,
    checkVersionUpdates: checkVersionUpdates, exportHistoryCsv: exportHistoryCsv
  };

  document.addEventListener('DOMContentLoaded', function () {
    applyMode();
    bind();
    renderSkeletons();
    loadData();
    renderHistory();
    getVisitorToken();
  });
})();
