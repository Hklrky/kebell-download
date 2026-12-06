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
    apps: [], categories: [], site: { name: 'Kebell Download', tagline: 'Download APK Aman, Cepat, dan Gratis', theme: { accent: '#16a34a', accent2: '#22c55e' } },
    q: '', category: 'semua', sort: 'downloads', view: 'grid',
    minRating: 0, maxSize: 0, onlyFeatured: false, onlyNew: false, onlyFav: false,
    page: 1, perPage: 12, favorites: [], history: [], compare: [],
    dataSaver: false, source: 'local', online: 0, live: false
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
  /* Ikon SVG inline (stroke currentColor, tanpa emoji, tanpa CDN).
     Dipakai kartu, badge, empty state, toast, dan modal detail. */
  var ICON_PATHS = {
    download: '<path d="M12 3v11"/><path d="m7 10 5 5 5-5"/><path d="M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"/>',
    eye: '<path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/>',
    heart: '<path d="M12 20.5C7 16.5 3.5 13.2 3.5 9.3A4.6 4.6 0 0 1 12 6a4.6 4.6 0 0 1 8.5 3.3c0 3.9-3.5 7.2-8.5 11.2Z"/>',
    compare: '<rect x="3" y="4" width="7" height="16" rx="1.5"/><rect x="14" y="4" width="7" height="16" rx="1.5"/>',
    arrow: '<path d="M4 12h15"/><path d="m13 6 6 6-6 6"/>',
    tag: '<path d="M3 12V4a1 1 0 0 1 1-1h8l9 9-9 9-9-9Z"/><circle cx="8" cy="8" r="1.6"/>',
    box: '<path d="M12 3 4 7v10l8 4 8-4V7l-8-4Z"/><path d="M4 7l8 4 8-4"/><path d="M12 11v10"/>',
    user: '<circle cx="12" cy="8" r="4"/><path d="M4 21c1.5-3.5 4.5-5 8-5s6.5 1.5 8 5"/>',
    phone: '<rect x="7" y="2.5" width="10" height="19" rx="2"/><path d="M11 18.5h2"/>',
    calendar: '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>',
    check: '<path d="m4 12.5 5 5L20 6.5"/>',
    x: '<path d="M6 6l12 12M18 6L6 18"/>',
    info: '<circle cx="12" cy="12" r="9"/><path d="M12 11v5"/><path d="M12 8h.01"/>',
    search: '<circle cx="11" cy="11" r="7"/><path d="m16.5 16.5 4.5 4.5"/>',
    inbox: '<path d="M3 13h5l2 3h4l2-3h5"/><path d="M5 5h14l2 8v5a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-5l2-8Z"/>',
    clock: '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
    reset: '<path d="M3 12a9 9 0 1 0 3-6.7"/><path d="M3 4v5h5"/>',
    signal: '<path d="M5 20v-6M10 20V10M15 20V6M20 20V3"/>',
    shield: '<path d="M12 3l7 3v6c0 4.5-3 7.5-7 9-4-1.5-7-4.5-7-9V6l7-3Z"/><path d="m9 12 2 2 4-4"/>',
    link: '<path d="M10 14a5 5 0 0 0 7 0l3-3a5 5 0 0 0-7-7l-1.7 1.7"/><path d="M14 10a5 5 0 0 0-7 0l-3 3a5 5 0 0 0 7 7l1.7-1.7"/>',
    copy: '<rect x="9" y="9" width="12" height="12" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/>',
    share: '<circle cx="6" cy="12" r="3"/><circle cx="18" cy="6" r="3"/><circle cx="18" cy="18" r="3"/><path d="m8.7 10.7 6.6-3.4M8.7 13.3l6.6 3.4"/>',
    flame: '<path d="M12 3c1 3-1.5 4.5-3 6.5C7.6 11.3 7 13 7 14.5A5 5 0 0 0 17 14.5c0-1.8-.8-3.2-1.8-4.7-.4 1-1 1.7-2 2.2.3-3-.3-6.2-1.2-9Z"/>',
    sparkles: '<path d="M12 3l1.7 5.3L19 10l-5.3 1.7L12 17l-1.7-5.3L5 10l5.3-1.7L12 3Z"/><path d="M19 15l.8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8L19 15Z"/>',
    award: '<circle cx="12" cy="9" r="6"/><path d="m8.5 14-2 7 5.5-3 5.5 3-2-7"/>',
    grid: '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>'
  };
  function icon(name, cls) {
    return '<svg class="icon-svg' + (cls ? ' ' + cls : '') + '" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' + (ICON_PATHS[name] || ICON_PATHS.box) + '</svg>';
  }
  var STAR_PATH = 'M12 3.6l2.5 5.2 5.7.7-4.2 4 1.1 5.6L12 16.4l-5.1 2.7L8 13.5 3.8 9.5l5.7-.7L12 3.6Z';
  function stars(rating) {
    var full = Math.round(Number(rating) || 0), out = '';
    for (var i = 1; i <= 5; i++) {
      out += '<svg class="star-svg ' + (i <= full ? 'star-on' : 'star-off') + '" viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false"><path d="' + STAR_PATH + '"/></svg>';
    }
    return out;
  }
  /* Ikon APK: URL gambar dirender <img>, selain itu (termasuk emoji
     dari data lama) jadi monogram huruf awal di tile gradien. */
  function isIconImage(v) {
    v = String(v || '').trim();
    if (!v) return false;
    if (S.isSafeUrl && S.isSafeUrl(v)) return true;
    return /^[a-z0-9._\-/]+$/i.test(v) && /\.(png|jpe?g|webp|svg|gif)$/i.test(v);
  }
  function appIconInner(a) {
    if (isIconImage(a.icon)) return '<img class="card-icon-img" src="' + esc(String(a.icon).trim()) + '" alt="Ikon ' + esc(a.name) + '" loading="lazy" decoding="async">';
    var letter = String(a.name || '?').replace(/[^a-z0-9]/gi, '').charAt(0).toUpperCase() || '?';
    return '<span class="card-initial" aria-hidden="true">' + esc(letter) + '</span>';
  }
  function metaItem(iconName, text) {
    return '<span class="meta-item">' + icon(iconName) + '<span>' + esc(text) + '</span></span>';
  }
  function esc(v) { return S.escapeHTML(v); }
  function getVisitorToken() {
    var t = loadJSON(VISITOR_KEY, null);
    if (!t) { t = S.randomToken(16); saveJSON(VISITOR_KEY, t); }
    return t;
  }
  function toastType(msg, type) {
    if (type === 'success' || type === 'error' || type === 'info') return type;
    var m = String(msg || '').toLowerCase();
    if (/gagal|salah|terkunci|terlalu|belum diatur|minimal|maksimal|wajib|tidak valid|tidak cocok|pilih dulu|pilih minimal/.test(m)) return 'error';
    if (/berhasil|ditambahkan|dihapus|disimpan|diperbarui|dimulai|disalin|diaktifkan|dinonaktifkan|diekspor|diunduh|direset|selamat datang|diubah|diduplikat|sudah keluar/.test(m)) return 'success';
    return 'info';
  }
  function toast(msg, type) {
    var box = $('toastBox'); if (!box) return;
    var kind = toastType(msg, type);
    var el = document.createElement('div');
    el.className = 'toast toast-' + kind;
    el.setAttribute('role', 'status');
    el.innerHTML = '<span class="toast-icon" aria-hidden="true">' + icon(kind === 'success' ? 'check' : kind === 'error' ? 'x' : 'info') + '</span><span class="toast-text"></span>';
    el.querySelector('.toast-text').textContent = msg;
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
    if (a.isNew) out += '<span class="badge badge-new">' + icon('sparkles') + 'Baru</span>';
    if (a.isHot) out += '<span class="badge badge-hot">' + icon('flame') + 'Hot</span>';
    if (a.featured) out += '<span class="badge badge-feat">' + icon('award') + 'Unggulan</span>';
    return out;
  }

  function cardHtml(a) {
    var fav = state.favorites.indexOf(a.id) !== -1;
    var cmp = state.compare.indexOf(a.id) !== -1;
    var badges = badgeHtml(a);
    return '<article class="card" data-id="' + esc(a.id) + '">' +
      '<div class="card-icon" style="background:' + esc(a.gradient || '') + '">' + appIconInner(a) + '</div>' +
      '<div class="card-body">' +
      (badges ? '<div class="card-badges">' + badges + '</div>' : '') +
      '<h3>' + esc(a.name) + '</h3>' +
      '<p class="card-meta">' + metaItem('user', a.developer || 'Kebell') + metaItem('tag', 'v' + a.version) + metaItem('box', a.sizeText || (a.sizeMB + ' MB')) + '</p>' +
      '<p class="card-rating" aria-label="Rating ' + esc(a.rating) + ' dari 5, ' + fmtNum(a.ratingCount) + ' ulasan"><span class="stars" aria-hidden="true">' + stars(a.rating) + '</span><strong class="rating-num">' + esc(a.rating) + '</strong><span class="rating-count">(' + fmtNum(a.ratingCount) + ' ulasan)</span></p>' +
      '<p class="card-stats"><span class="stat-item">' + icon('download') + '<strong>' + fmtNum(a.downloads) + '</strong> unduhan</span><span class="stat-item">' + icon('eye') + '<strong>' + fmtNum(a.views) + '</strong> dilihat</span></p>' +
      '<p class="card-desc">' + esc(a.description) + '</p></div>' +
      '<div class="card-actions">' +
      '<button class="btn btn-download" data-action="download" data-id="' + esc(a.id) + '" aria-label="Unduh ' + esc(a.name) + '">' + icon('download') + '<span>Unduh</span></button>' +
      '<button class="btn btn-primary" data-action="detail" data-id="' + esc(a.id) + '" aria-label="Lihat detail ' + esc(a.name) + '"><span>Detail</span>' + icon('arrow') + '</button>' +
      '<button class="btn btn-icon' + (fav ? ' is-active' : '') + '" data-action="fav" data-id="' + esc(a.id) + '" aria-pressed="' + (fav ? 'true' : 'false') + '" aria-label="' + (fav ? 'Hapus ' : 'Tambah ') + esc(a.name) + (fav ? ' dari favorit' : ' ke favorit') + '" title="Favorit">' + icon('heart') + '</button>' +
      '<button class="btn btn-icon' + (cmp ? ' is-active' : '') + '" data-action="compare" data-id="' + esc(a.id) + '" aria-pressed="' + (cmp ? 'true' : 'false') + '" aria-label="' + (cmp ? 'Batalkan perbandingan ' : 'Bandingkan ') + esc(a.name) + '" title="Bandingkan">' + icon('compare') + '</button>' +
      '</div></article>';
  }

  function skeletonHtml(n) {
    var card = '<article class="card skeleton-card" aria-hidden="true"><div class="sk sk-icon"></div>' +
      '<div class="card-body"><div class="sk sk-line short"></div><div class="sk sk-line mid" style="margin-top:10px"></div>' +
      '<div class="sk sk-line short" style="margin-top:10px"></div><div class="sk sk-line" style="margin-top:10px"></div>' +
      '<div class="sk sk-line" style="margin-top:8px"></div></div>' +
      '<div class="card-actions"><div class="sk sk-btn"></div><div class="sk sk-btn"></div><div class="sk sk-btn sk-btn-icon"></div><div class="sk sk-btn sk-btn-icon"></div></div></article>';
    var out = '';
    for (var i = 0; i < (n || 4); i++) out += card;
    return out;
  }
  function renderSkeletons() {
    ['trendingGrid', 'popularGrid', 'newGrid', 'visitedGrid'].forEach(function (id) {
      var el = $(id); if (el && !el.innerHTML) { el.innerHTML = skeletonHtml(4); el.setAttribute('aria-busy', 'true'); }
    });
    var grid = $('appGrid'); if (grid && !grid.innerHTML) { grid.innerHTML = skeletonHtml(6); grid.setAttribute('aria-busy', 'true'); }
    var count = $('resultCount'); if (count && !count.textContent) count.textContent = 'Memuat daftar APK…';
  }
  function emptyHtml(iconName, title, text, withReset) {
    return '<div class="empty"><span class="empty-icon" aria-hidden="true">' + icon(iconName || 'inbox', 'empty-svg') + '</span>' +
      '<strong class="empty-title">' + esc(title) + '</strong><p class="empty-text">' + esc(text) + '</p>' +
      (withReset ? '<button class="btn btn-primary" data-action="reset-filter">' + icon('reset') + '<span>Reset pencarian &amp; filter</span></button>' : '') + '</div>';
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
    set('statOnline', state.live ? fmtNum(state.online) : '–');
  }

  /* ---------- Data realtime (v4.7) ----------
     Polling php/api.php?action=stats tiap 15 detik (jeda saat tab
     tersembunyi). Server mengembalikan total + angka unduhan/dilihat
     per APK + pengunjung online (heartbeat token). Bila server tidak
     menjawab (mode statis), label berubah jadi "Lokal" dan angka
     tetap dihitung dari data lokal. */
  var LIVE_INTERVAL_MS = 15000, liveTimer = null;
  function setLiveState(ok) {
    state.live = !!ok;
    var dot = $('liveDot'), label = $('liveLabel'), upd = $('liveUpdated');
    if (dot) dot.classList.toggle('is-live', !!ok);
    if (label) label.textContent = ok ? 'Live' : 'Lokal';
    if (upd) upd.textContent = ok ? 'Diperbarui ' + new Date().toLocaleTimeString('id-ID') : 'Data lokal — bukan live';
    var ind = $('liveIndicator'); if (ind) ind.classList.toggle('is-live', !!ok);
    renderStats();
  }
  function updateNumbersIn(root, app) {
    if (!root) return;
    var items = root.querySelectorAll('.stat-item strong');
    if (items.length >= 2) {
      var dl = fmtNum(app.downloads), vw = fmtNum(app.views);
      if (items[0].textContent !== dl) items[0].textContent = dl;
      if (items[1].textContent !== vw) items[1].textContent = vw;
    }
  }
  function updateCardNumbers() {
    var byId = {};
    state.apps.forEach(function (a) { byId[String(a.id)] = a; });
    document.querySelectorAll('.card[data-id]').forEach(function (card) {
      var app = byId[card.getAttribute('data-id')];
      if (app) updateNumbersIn(card, app);
    });
    var detail = $('detailStats'), dlBtn = $('detailDownloadBtn');
    var openId = dlBtn ? dlBtn.getAttribute('data-id') : null;
    var openApp = openId ? state.apps.filter(function (a) { return String(a.id) === String(openId); })[0] : null;
    if (detail && openApp) updateNumbersIn(detail, openApp);
  }
  function applyLiveStats(d) {
    state.online = Number(d.online) || 0;
    var byId = {};
    (d.apps || []).forEach(function (row) { byId[String(row.id)] = row; });
    state.apps.forEach(function (a) {
      var row = byId[String(a.id)];
      if (row) { a.downloads = Number(row.downloads) || 0; a.views = Number(row.views) || 0; }
    });
    var set = function (id, v) { var el = $(id); if (el) el.textContent = v; };
    set('statApps', d.total_apps);
    set('statDownloads', fmtNum(d.total_downloads));
    set('statViews', fmtNum(d.total_views));
    set('statCategories', d.categories);
    updateCardNumbers();
    var adm = $('adminMain');
    if (adm && adm.style.display !== 'none') {
      set('admTotalApps', d.total_apps);
      set('admTotalDl', fmtNum(d.total_downloads));
      set('admTotalViews', fmtNum(d.total_views));
    }
    setLiveState(true);
  }
  function refreshLiveStats() {
    if (document.hidden) return;
    var token = '';
    try { token = getVisitorToken(); } catch (e) { token = ''; }
    fetch('php/api.php?action=stats', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: 'token=' + encodeURIComponent(token), cache: 'no-store', credentials: 'same-origin', signal: AbortSignal.timeout(4000) })
      .then(function (r) { return r.json(); })
      .then(function (d) { if (d && d.ok) applyLiveStats(d); else throw new Error('stats gagal'); })
      .catch(function () { setLiveState(false); });
  }
  function startLivePolling() {
    stopLivePolling();
    refreshLiveStats();
    liveTimer = setInterval(function () { if (!document.hidden) refreshLiveStats(); }, LIVE_INTERVAL_MS);
  }
  function stopLivePolling() {
    if (liveTimer) { clearInterval(liveTimer); liveTimer = null; }
  }

  function renderSections() {
    var byDl = state.apps.slice().sort(function (a, b) { return b.downloads - a.downloads; });
    var byViews = state.apps.slice().sort(function (a, b) { return b.views - a.views; });
    var byNew = state.apps.slice().sort(function (a, b) { return String(b.updated).localeCompare(String(a.updated)); });
    var trending = state.apps.filter(function (a) { return a.isHot || a.featured; });
    var mount = function (id, list, n) {
      var el = $(id); if (!el) return;
      el.setAttribute('aria-busy', 'false');
      el.innerHTML = list.slice(0, n || 4).map(cardHtml).join('') || emptyHtml('inbox', 'Belum ada APK di bagian ini', 'Nanti bagian ini terisi sendiri begitu ada APK yang cocok.');
    };
    mount('trendingGrid', trending, 4);
    mount('popularGrid', byDl, 4);
    mount('newGrid', byNew, 4);
    mount('visitedGrid', byViews, 4);
  }

  /* Ikon tiap kategori (SVG inline, bukan emoji data). */
  var CAT_ICONS = { game: 'flame', tools: 'box', sosial: 'share', musik: 'signal', foto: 'eye', edukasi: 'info', video: 'grid', produktivitas: 'check' };
  function renderCategoryTiles() {
    var tiles = $('categoryTiles'); if (!tiles) return;
    tiles.innerHTML = state.categories.map(function (c) {
      var n = state.apps.filter(function (x) { return x.category === c.id; }).length;
      return '<button class="cat-tile" data-category="' + esc(c.id) + '" aria-pressed="' + (state.category === c.id ? 'true' : 'false') + '">' +
        '<span class="cat-tile-icon" aria-hidden="true">' + icon(CAT_ICONS[c.id] || 'box') + '</span>' +
        '<span class="cat-tile-name">' + esc(c.name) + '</span>' +
        '<span class="cat-tile-count">' + n + ' APK</span></button>';
    }).join('');
  }

  function renderCategories() {
    renderCategoryTiles();
    var wrap = $('categoryChips'); if (!wrap) return;
    var chips = [{ id: 'semua', name: 'Semua' }].concat(state.categories);
    wrap.innerHTML = chips.map(function (c) {
      var n = c.id === 'semua' ? state.apps.length : state.apps.filter(function (a) { return a.category === c.id; }).length;
      var active = state.category === c.id;
      return '<button class="chip' + (active ? ' active' : '') + '" data-category="' + esc(c.id) + '" aria-pressed="' + (active ? 'true' : 'false') + '">' +
        (c.id === 'semua' ? icon('grid') : '<span class="chip-dot" aria-hidden="true"></span>') +
        '<span>' + esc(c.name) + '</span><span class="chip-count">' + n + '</span></button>';
    }).join('');
  }

  function renderList() {
    var list = filteredApps();
    var grid = $('appGrid'); if (!grid) return;
    var totalPages = Math.max(1, Math.ceil(list.length / state.perPage));
    if (state.page > totalPages) state.page = totalPages;
    var pageItems = list.slice(0, state.page * state.perPage);
    grid.className = state.view === 'list' ? 'grid list-view' : 'grid';
    grid.setAttribute('aria-busy', 'false');
    grid.innerHTML = pageItems.map(cardHtml).join('') || emptyHtml('search', 'Tidak ada APK yang cocok', 'Coba kata kunci lain, atau longgarkan filter kategori, rating, dan ukuran.', true);
    var count = $('resultCount'); if (count) count.textContent = list.length + ' APK ditemukan • Halaman ' + state.page + ' dari ' + totalPages;
    var more = $('loadMoreBtn'); if (more) more.style.display = state.page < totalPages ? '' : 'none';
    var cmpBar = $('compareBar'); if (cmpBar) cmpBar.style.display = state.compare.length ? '' : 'none';
    var cmpCount = $('compareCount'); if (cmpCount) cmpCount.textContent = state.compare.length + ' dipilih (maks 3)';
  }

  function applyTheme() {
    var r = document.documentElement.style;
    if (state.site.theme) {
      // Aksen indigo-violet lama dari pengaturan tersimpan dimigrasikan ke
      // hijau v4.6; warna pilihan admin selain itu dihormati.
      var legacy = { ['#6366' + 'f1']: '#16a34a', ['#4f46' + 'e5']: '#15803d', ['#4338' + 'ca']: '#166534', ['#8b5c' + 'f6']: '#22c55e', ['#a78b' + 'fa']: '#4ade80', ['#818c' + 'f8']: '#4ade80' };
      var accent = legacy[String(state.site.theme.accent || '').toLowerCase()] || state.site.theme.accent;
      var accent2 = legacy[String(state.site.theme.accent2 || '').toLowerCase()] || state.site.theme.accent2 || '#22c55e';
      if (accent) r.setProperty('--accent', accent);
      r.setProperty('--accent2', accent2);
    }
    var name = $('siteName'); if (name) name.textContent = state.site.name || 'Kebell Download';
    var tag = $('heroText'); if (tag && state.site.tagline) tag.textContent = state.site.tagline;
    document.title = (state.site.name || 'Kebell Download') + ' — ' + (state.site.tagline || 'Download APK Aman, Cepat, dan Gratis');
  }
  function applyMode() {
    if (window.KebellTheme) window.KebellTheme.sync();
  }

  function renderAll() { applyTheme(); renderStats(); renderSections(); renderCategories(); renderList(); checkVersionUpdates(); }

  /* Banner lisensi di situs publik (situs tetap tampil, hanya banner).
     Status lisensi berasal dari php/api.php?action=status. */
  function showLicenseBanner(reason) {
    if (document.getElementById('licenseBanner')) return;
    var bar = document.createElement('div');
    bar.id = 'licenseBanner';
    bar.setAttribute('role', 'alert');
    bar.className = 'license-banner';
    bar.innerHTML = '<span class="license-banner-icon" aria-hidden="true">' + icon('shield') + '</span><span class="license-banner-text"></span> ';
    bar.querySelector('.license-banner-text').textContent = 'Lisensi tidak valid. ' + reason;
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
      var names = updates.slice(0, 3).map(function (u) { return u.name + ' v' + u.from + ' ke v' + u.to; }).join(', ');
      toast('Ada ' + updates.length + ' pembaruan versi: ' + names + (updates.length > 3 ? ', dan lainnya.' : '.'), 'info');
    }
  }
  function renderUpdateBadge() {
    var btn = $('historyBtn'); if (!btn) return;
    var badge = $('updateBadge');
    var n = (state.versionUpdates || []).length;
    if (!n) { if (badge) badge.remove(); return; }
    if (!badge) {
      badge = document.createElement('span');
      badge.id = 'updateBadge';
      badge.title = 'Pembaruan versi APK tersedia — klik Riwayat untuk melihat, versi terbaru ada di daftar APK';
      badge.className = 'update-badge';
      btn.appendChild(badge);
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
    toast('Riwayat unduhan tersimpan sebagai CSV, ' + state.history.length + ' baris.', 'success');
  }

  function findApp(id) { return state.apps.find(function (a) { return String(a.id) === String(id); }); }

  var downloadLimiter = S.makeRateLimiter(10, 60000); // maks 10 klik unduh / menit
  function doDownload(id, kind) {
    var app = findApp(id); if (!app) return;
    if (!downloadLimiter.allow()) { toast('Sebentar ya, kamu baru saja mengunduh beberapa kali. Coba lagi semenit lagi.', 'error'); return; }
    var url = kind === 'mirror' ? (app.mirrorUrl || '') : (app.downloadUrl || '');
    if (!url || !S.isSafeUrl(url)) { toast('Link unduh ' + app.name + ' belum diatur admin. Coba APK lain dulu.', 'error'); return; }
    app.downloads = (Number(app.downloads) || 0) + 1;
    state.history.unshift({ id: app.id, name: app.name, at: new Date().toISOString(), kind: kind || 'download' });
    saveState(); saveHistory();
    renderStats(); renderList(); renderSections();
    // Catat ke server bila tersedia (abaikan bila gagal), lalu tarik
    // angka live terbaru supaya unduhan langsung tercermin.
    fetch('php/api.php?action=download', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: 'slug=' + encodeURIComponent(app.id) + '&kind=' + encodeURIComponent(kind || 'download') })
      .then(function () { setTimeout(refreshLiveStats, 800); })
      .catch(function () {});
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
      if (p >= 100) { p = 100; clearInterval(timer); setTimeout(function () { modal.classList.remove('open'); window.open(url, '_blank', 'noopener'); toast('Unduhan ' + app.name + ' dimulai. Cek tab baru yang terbuka.', 'success'); }, 400); }
      if (bar) bar.style.width = p + '%';
      if (pct) pct.textContent = p + '%';
    }, 180);
  }

  function openDetail(id) {
    var app = findApp(id); if (!app) return;
    app.views = (Number(app.views) || 0) + 1;
    saveState();
    fetch('php/api.php?action=view', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: 'slug=' + encodeURIComponent(app.id) })
      .then(function () { setTimeout(refreshLiveStats, 800); })
      .catch(function () {});
    var fav = state.favorites.indexOf(app.id) !== -1;
    $('detailTitle').textContent = app.name;
    $('detailIcon').innerHTML = appIconInner(app);
    $('detailIcon').style.background = app.gradient || '';
    $('detailMeta').innerHTML = metaItem('user', app.developer || 'Kebell') + metaItem('tag', 'Versi ' + app.version) +
      metaItem('box', app.sizeText || app.sizeMB + ' MB') + metaItem('phone', app.minAndroid || 'Android') +
      metaItem('calendar', 'Update ' + fmtDate(app.updated));
    $('detailRating').setAttribute('aria-label', 'Rating ' + app.rating + ' dari 5, ' + fmtNum(app.ratingCount) + ' ulasan');
    $('detailRating').innerHTML = '<span class="stars" aria-hidden="true">' + stars(app.rating) + '</span><strong class="rating-num">' + esc(app.rating) + '</strong><span class="rating-count">dari ' + fmtNum(app.ratingCount) + ' ulasan</span>';
    $('detailDesc').textContent = app.description;
    $('detailStats').innerHTML = '<span class="stat-item">' + icon('download') + '<strong>' + fmtNum(app.downloads) + '</strong> unduhan</span>' +
      '<span class="stat-item">' + icon('eye') + '<strong>' + fmtNum(app.views) + '</strong> dilihat</span>';
    $('detailTags').innerHTML = (app.tags || []).filter(Boolean).map(function (t) {
      return '<span class="chip chip-static">' + icon('tag') + '<span>' + esc(t) + '</span></span>';
    }).join('');
    $('detailBadges').innerHTML = badgeHtml(app);
    $('detailDownloadBtn').setAttribute('data-id', app.id);
    $('detailMirrorBtn').setAttribute('data-id', app.id);
    $('detailMirrorBtn').style.display = app.mirrorUrl ? '' : 'none';
    $('detailFavBtn').setAttribute('data-id', app.id);
    $('detailFavBtn').innerHTML = icon('heart') + '<span>' + (fav ? 'Di Favorit' : 'Favorit') + '</span>';
    $('detailFavBtn').classList.toggle('is-active', fav);
    $('detailFavBtn').setAttribute('aria-pressed', fav ? 'true' : 'false');
    $('detailDownloadBtn').innerHTML = icon('download') + '<span>Unduh Sekarang</span>';
    $('detailMirrorBtn').innerHTML = icon('link') + '<span>Mirror</span>';
    $('detailCopyBtn').innerHTML = icon('copy') + '<span>Salin Link</span>';
    $('detailShareBtn').innerHTML = icon('share') + '<span>Bagikan</span>';
    $('detailCopyBtn').setAttribute('data-id', app.id);
    $('detailShareBtn').setAttribute('data-id', app.id);
    var qr = $('detailQr');
    if (qr) qr.src = 'https://api.qrserver.com/v1/create-qr-code/?size=160x160&data=' + encodeURIComponent(app.downloadUrl || location.href);
    var modal = $('detailModal');
    modal.classList.add('open'); modal.setAttribute('aria-hidden', 'false');
    var crumb = $('breadcrumb'); if (crumb) crumb.innerHTML = '<a href="#" data-action="home">Beranda</a> &rsaquo; ' + esc(app.name);
    var crumb2 = $('detailCrumb');
    if (crumb2) {
      var catName = '';
      state.categories.forEach(function (c) { if (c.id === app.category) catName = c.name; });
      crumb2.innerHTML = '<a href="#" data-action="home">Beranda</a><span aria-hidden="true"> &rsaquo; </span>' +
        (catName ? '<span>' + esc(catName) + '</span><span aria-hidden="true"> &rsaquo; </span>' : '') +
        '<span aria-current="page">' + esc(app.name) + '</span>';
    }
    renderStats(); renderList();
  }
  function closeModals() {
    document.querySelectorAll('.modal.open').forEach(function (m) { m.classList.remove('open'); m.setAttribute('aria-hidden', 'true'); });
  }

  function openCompare() {
    var apps = state.compare.map(findApp).filter(Boolean);
    if (apps.length < 2) { toast('Pilih minimal 2 APK dulu, baru bisa dibandingkan.', 'error'); return; }
    var rows = [['Nama', 'name'], ['Versi', 'version'], ['Ukuran', 'sizeText'], ['Rating', 'rating'], ['Unduhan', 'downloads'], ['Dilihat', 'views'], ['Update', 'updated']];
    var html = '<table class="compare-table"><caption class="sr-only">Perbandingan ' + apps.map(function (a) { return esc(a.name); }).join(', ') + '</caption>' +
      '<thead><tr><th scope="col"><span class="sr-only">Aspek</span></th>' + apps.map(function (a) {
        return '<th scope="col"><span class="compare-head"><span class="compare-icon" style="background:' + esc(a.gradient || '') + '">' + appIconInner(a) + '</span>' + esc(a.name) + '</span></th>';
      }).join('') + '</tr></thead><tbody>';
    rows.forEach(function (row) {
      html += '<tr><th scope="row">' + row[0] + '</th>' + apps.map(function (a) {
        var v = a[row[1]];
        if (row[1] === 'downloads' || row[1] === 'views') v = fmtNum(v);
        if (row[1] === 'sizeText' && !v) v = a.sizeMB + ' MB';
        if (row[1] === 'updated' && v) v = fmtDate(v);
        if (row[1] === 'rating') return '<td><span class="stars" aria-hidden="true">' + stars(v) + '</span> <strong>' + esc(v == null ? '-' : v) + '</strong></td>';
        return '<td>' + esc(v == null || v === '' ? '-' : v) + '</td>';
      }).join('') + '</tr>';
    });
    html += '</tbody></table>';
    $('compareBody').innerHTML = html;
    $('compareModal').classList.add('open');
  }

  function renderHistory() {
    var el = $('historyList'); if (!el) return;
    if (!state.history.length) { el.innerHTML = '<li>' + emptyHtml('clock', 'Belum ada riwayat unduhan', 'APK yang kamu unduh akan tercatat di sini, lengkap dengan waktunya.') + '</li>'; return; }
    el.innerHTML = state.history.map(function (h) {
      var kind = h.kind === 'mirror' ? 'Mirror' : 'Unduh utama';
      return '<li class="hist-item"><span class="hist-icon" aria-hidden="true">' + icon('download') + '</span>' +
        '<span class="hist-main"><strong>' + esc(h.name) + '</strong><small>' + kind + '</small></span>' +
        '<time class="hist-time">' + esc(new Date(h.at).toLocaleString('id-ID')) + '</time></li>';
    }).join('');
  }
  function renderFavorites() {
    var el = $('favList'); if (!el) return;
    var favs = state.apps.filter(function (a) { return state.favorites.indexOf(a.id) !== -1; });
    el.innerHTML = favs.length ? favs.map(cardHtml).join('') : emptyHtml('heart', 'Belum ada favorit', 'Ketuk ikon hati di kartu APK, nanti APK-nya berkumpul di sini.');
  }

  function copyLink(id) {
    var app = findApp(id); if (!app) return;
    var link = app.downloadUrl || location.href;
    var done = function () { toast('Link ' + app.name + ' tersalin. Tinggal tempel di mana saja.', 'success'); };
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
          if (i === -1) { state.favorites.push(id); toast('Masuk favorit. Kamu bisa menemukannya lagi di daftar favorit.', 'success'); } else { state.favorites.splice(i, 1); toast('Dikeluarkan dari favorit.', 'info'); }
          saveFavs(); renderList(); renderFavorites(); renderStats();
        }
        else if (action === 'compare') {
          var j = state.compare.indexOf(id);
          if (j === -1) { if (state.compare.length >= 3) { toast('Perbandingan penuh, maksimal 3 APK. Keluarkan satu dulu.', 'error'); return; } state.compare.push(id); } else { state.compare.splice(j, 1); }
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
      if (chip) {
        state.category = chip.getAttribute('data-category'); state.page = 1; renderCategories(); renderList();
        if (chip.classList.contains('cat-tile')) { var g = $('appGrid'); if (g) g.scrollIntoView({ behavior: 'smooth', block: 'start' }); }
        return;
      }
      if (e.target.classList && e.target.classList.contains('modal')) closeModals();
    });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') { closeModals(); closeMenu(); }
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
      saver.innerHTML = icon('signal') + '<span>' + (state.dataSaver ? 'Hemat Data: Aktif' : 'Hemat Data') + '</span>';
      saver.setAttribute('aria-pressed', state.dataSaver ? 'true' : 'false');
      toast(state.dataSaver ? 'Hemat data aktif. Gambar dan gradien dimatikan biar ringan.' : 'Hemat data mati. Tampilan kembali penuh.', 'info');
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
    if (clearHist) clearHist.addEventListener('click', function () { state.history = []; saveHistory(); renderHistory(); toast('Riwayat unduhan dikosongkan.', 'success'); });
    var exportHist = $('exportHistoryBtn');
    if (exportHist) exportHist.addEventListener('click', function () {
      var blob = new Blob([JSON.stringify(state.history, null, 2)], { type: 'application/json' });
      var a = document.createElement('a'); a.href = URL.createObjectURL(blob); a.download = 'riwayat-unduhan-kebell.json'; a.click();
      setTimeout(function () { URL.revokeObjectURL(a.href); }, 1000);
    });
    var exportCsvBtn = $('exportHistoryCsvBtn');
    if (exportCsvBtn) exportCsvBtn.addEventListener('click', exportHistoryCsv);
    /* Menu dropdown header: hanya nama web + tombol menu. */
    var menuToggle = $('menuToggle'), navMenu = $('navMenu');
    function closeMenu() {
      if (navMenu) navMenu.classList.remove('open');
      if (menuToggle) menuToggle.setAttribute('aria-expanded', 'false');
    }
    if (menuToggle && navMenu) {
      menuToggle.addEventListener('click', function (e) {
        e.stopPropagation();
        var open = navMenu.classList.toggle('open');
        menuToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
      });
      document.addEventListener('click', function (e) {
        if (navMenu.classList.contains('open') && !navMenu.contains(e.target) && !menuToggle.contains(e.target)) closeMenu();
      });
      navMenu.addEventListener('click', function (e) {
        if (e.target.closest('.nav-item')) closeMenu();
      });
    }
    var menuHome = $('menuHome');
    if (menuHome) menuHome.addEventListener('click', function () { closeModals(); window.scrollTo({ top: 0, behavior: 'smooth' }); });
    var menuCat = $('menuCategories');
    if (menuCat) menuCat.addEventListener('click', function () { var el = $('catTitle'); if (el) el.scrollIntoView({ behavior: 'smooth', block: 'start' }); });
    var menuAdmin = $('menuAdmin');
    if (menuAdmin) menuAdmin.addEventListener('click', function () { if (window.KebellAdmin) window.KebellAdmin.open(); });
    document.addEventListener('visibilitychange', function () {
      if (document.hidden) stopLivePolling(); else startLivePolling();
    });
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
    startLivePolling();
  });
})();
