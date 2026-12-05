/* Kebell Download — mode malam/terang.
   Dimuat di <head> sebelum CSS supaya tema benar sejak render
   pertama (tanpa kedip). Pilihan pengguna disimpan di
   localStorage; bila belum pernah memilih, ikuti sistem. */
(function () {
  'use strict';
  var KEY = 'kebell_theme_v1';
  var root = document.documentElement;

  function storedTheme() {
    try {
      var value = localStorage.getItem(KEY);
      return value === 'dark' || value === 'light' ? value : null;
    } catch (e) { return null; }
  }
  function systemTheme() {
    return window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
  }
  function currentTheme() {
    return root.getAttribute('data-theme') === 'dark' ? 'dark' : 'light';
  }
  function icon(theme) {
    if (theme === 'dark') {
      return '<svg aria-hidden="true" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="4"></circle><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"></path></svg>';
    }
    return '<svg aria-hidden="true" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"></path></svg>';
  }
  function syncButtons() {
    var theme = currentTheme();
    var nextLabel = theme === 'dark' ? 'Mode Terang' : 'Mode Malam';
    document.querySelectorAll('#themeToggle, #adminThemeToggle, .theme-toggle').forEach(function (btn) {
      btn.innerHTML = icon(theme) + '<span>' + nextLabel + '</span>';
      btn.setAttribute('aria-pressed', theme === 'dark' ? 'true' : 'false');
      btn.setAttribute('aria-label', 'Aktifkan ' + nextLabel.toLowerCase());
      btn.title = nextLabel;
    });
    var meta = document.querySelector('meta[name="theme-color"]');
    if (meta) meta.setAttribute('content', theme === 'dark' ? '#0b1120' : '#6366f1');
  }
  function applyTheme(theme, save) {
    var next = theme === 'dark' ? 'dark' : 'light';
    root.setAttribute('data-theme', next);
    root.style.colorScheme = next;
    if (document.body) document.body.classList.toggle('dark', next === 'dark');
    if (save) {
      try { localStorage.setItem(KEY, next); } catch (e) {}
    }
    syncButtons();
    try { window.dispatchEvent(new CustomEvent('kebell-theme-change', { detail: { theme: next } })); } catch (e) {}
    return next;
  }
  function toggleTheme() {
    return applyTheme(currentTheme() === 'dark' ? 'light' : 'dark', true);
  }

  applyTheme(storedTheme() || systemTheme(), false);

  document.addEventListener('DOMContentLoaded', function () {
    applyTheme(currentTheme(), false);
    document.querySelectorAll('#themeToggle, #adminThemeToggle, .theme-toggle').forEach(function (btn) {
      btn.addEventListener('click', toggleTheme);
    });
  });

  if (window.matchMedia) {
    var media = window.matchMedia('(prefers-color-scheme: dark)');
    var onSystemChange = function (event) {
      if (!storedTheme()) applyTheme(event.matches ? 'dark' : 'light', false);
    };
    if (media.addEventListener) media.addEventListener('change', onSystemChange);
    else if (media.addListener) media.addListener(onSystemChange);
  }

  window.KebellTheme = {
    current: currentTheme,
    set: function (theme) { return applyTheme(theme, true); },
    toggle: toggleTheme,
    sync: syncButtons
  };
})();
