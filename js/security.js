/* Kebell Download — js/security.js
   Sanitasi, validasi, dan util keamanan. Dipakai app.js dan admin.js.
   Aturan: tidak ada eval, tidak ada innerHTML dengan data mentah —
   semua render memakai escapeHTML + textContent / createElement. */
(function () {
  'use strict';

  var ALLOWED_HOSTS = ['example.com', 'www.example.com', 'play.google.com', 'drive.google.com', 'github.com', 'raw.githubusercontent.com', 'api.qrserver.com'];
  var BLOCKED_SCHEMES = ['javascript:', 'data:', 'vbscript:', 'file:'];

  function escapeHTML(value) {
    return String(value == null ? '' : value)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;')
      .replace(/\//g, '&#x2F;');
  }

  function stripTags(value) {
    return String(value == null ? '' : value).replace(/<[^>]*>/g, '');
  }

  function cleanText(value, max) {
    var text = stripTags(value).trim().replace(/\s+/g, ' ');
    return text.slice(0, max || 200);
  }

  function isSafeUrl(url) {
    if (!url || typeof url !== 'string' || url.length > 500) return false;
    var lower = url.trim().toLowerCase();
    for (var i = 0; i < BLOCKED_SCHEMES.length; i++) {
      if (lower.indexOf(BLOCKED_SCHEMES[i]) === 0) return false;
    }
    var parsed;
    try { parsed = new URL(url.trim()); } catch (e) { return false; }
    if (parsed.protocol !== 'http:' && parsed.protocol !== 'https:') return false;
    var host = parsed.hostname.toLowerCase();
    // Host contoh diizinkan; host lain diizinkan bila https dan bukan IP privat.
    if (ALLOWED_HOSTS.indexOf(host) !== -1) return true;
    if (host === 'localhost' || host === '127.0.0.1') return true;
    if (/^10\.|^192\.168\.|^172\.(1[6-9]|2[0-9]|3[01])\./.test(host)) return false;
    return parsed.protocol === 'https:';
  }

  function sanitizeFileName(name) {
    return String(name || 'file')
      .replace(/[^a-zA-Z0-9._-]/g, '_')
      .replace(/\.+/g, '.')
      .slice(0, 80) || 'file';
  }

  function makeSlug(name) {
    return String(name || '')
      .toLowerCase()
      .normalize('NFD').replace(/[\u0300-\u036f]/g, '')
      .replace(/[^a-z0-9]+/g, '-')
      .replace(/^-+|-+$/g, '')
      .slice(0, 80) || 'apk';
  }

  function randomToken(bytes) {
    bytes = bytes || 32;
    var arr = new Uint8Array(bytes);
    if (window.crypto && window.crypto.getRandomValues) {
      window.crypto.getRandomValues(arr);
    } else {
      for (var i = 0; i < bytes; i++) arr[i] = Math.floor(Math.random() * 256);
    }
    var out = '';
    for (var j = 0; j < arr.length; j++) out += ('0' + arr[j].toString(16)).slice(-2);
    return out;
  }

  // SHA-256 async via WebCrypto; fallback ke implementasi murni bila tidak ada.
  function sha256Hex(text) {
    if (window.crypto && window.crypto.subtle && window.crypto.subtle.digest) {
      var data = new TextEncoder().encode(text);
      return window.crypto.subtle.digest('SHA-256', data).then(function (buf) {
        var bytes = new Uint8Array(buf);
        var hex = '';
        for (var i = 0; i < bytes.length; i++) hex += ('0' + bytes[i].toString(16)).slice(-2);
        return hex;
      });
    }
    return Promise.resolve(sha256Fallback(text));
  }

  // Implementasi SHA-256 murni (untuk konteks tanpa WebCrypto).
  function sha256Fallback(ascii) {
    function rr(v, a) { return (v >>> a) | (v << (32 - a)); }
    var maxWord = Math.pow(2, 32);
    var result = '';
    var words = [];
    var asciiBitLength = ascii.length * 8;
    var hash = sha256Fallback.h = sha256Fallback.h || [];
    var k = sha256Fallback.k = sha256Fallback.k || [];
    var primeCounter = k.length;
    var isComposite = {};
    for (var candidate = 2; primeCounter < 64; candidate++) {
      if (!isComposite[candidate]) {
        for (var i = 0; i < 313; i += candidate) isComposite[i] = candidate;
        hash[primeCounter] = (Math.pow(candidate, 0.5) * maxWord) | 0;
        k[primeCounter++] = (Math.pow(candidate, 1 / 3) * maxWord) | 0;
      }
    }
    ascii += '\x80';
    while (ascii.length % 64 - 56) ascii += '\x00';
    for (var i2 = 0; i2 < ascii.length; i2++) {
      var j = ascii.charCodeAt(i2);
      if (j >> 8) return '';
      words[i2 >> 2] |= j << ((3 - i2) % 4) * 8;
    }
    words[words.length] = (asciiBitLength / maxWord) | 0;
    words[words.length] = asciiBitLength;
    for (var j2 = 0; j2 < words.length;) {
      var w = words.slice(j2, j2 += 16);
      var oldHash = hash;
      hash = hash.slice(0, 8);
      for (var i3 = 0; i3 < 64; i3++) {
        var w15 = w[i3 - 15], w2 = w[i3 - 2];
        var a = hash[0], e = hash[4];
        var temp1 = hash[7]
          + (rr(e, 6) ^ rr(e, 11) ^ rr(e, 25))
          + ((e & hash[5]) ^ ((~e) & hash[6]))
          + k[i3]
          + (w[i3] = (i3 < 16) ? w[i3] : (w[i3 - 16] + (rr(w15, 7) ^ rr(w15, 18) ^ (w15 >>> 3)) + w[i3 - 7] + (rr(w2, 17) ^ rr(w2, 19) ^ (w2 >>> 10))) | 0);
        var temp2 = (rr(a, 2) ^ rr(a, 13) ^ rr(a, 22)) + ((a & hash[1]) ^ (a & hash[2]) ^ (hash[1] & hash[2]));
        hash = [(temp1 + temp2) | 0].concat(hash);
        hash[4] = (hash[4] + temp1) | 0;
      }
      for (var i4 = 0; i4 < 8; i4++) hash[i4] = (hash[i4] + oldHash[i4]) | 0;
    }
    for (var i5 = 0; i5 < 8; i5++) {
      for (var j3 = 3; j3 + 1; j3--) {
        var b = (hash[i5] >> (j3 * 8)) & 255;
        result += ((b < 16) ? '0' : '') + b.toString(16);
      }
    }
    return result;
  }

  // Rate limit sederhana: maksimal N aksi per jendela waktu.
  function makeRateLimiter(max, windowMs) {
    var hits = [];
    return {
      allow: function () {
        var now = Date.now();
        hits = hits.filter(function (t) { return now - t < windowMs; });
        if (hits.length >= max) return false;
        hits.push(now);
        return true;
      },
      remaining: function () {
        var now = Date.now();
        hits = hits.filter(function (t) { return now - t < windowMs; });
        return Math.max(0, max - hits.length);
      }
    };
  }

  function validateApp(input) {
    var errors = [];
    if (!input || typeof input !== 'object') return ['Data tidak valid'];
    if (!cleanText(input.name, 150)) errors.push('Nama APK wajib diisi');
    if (input.version && !/^[A-Za-z0-9._+-]{1,50}$/.test(String(input.version))) errors.push('Versi tidak valid');
    if (input.sizeMB != null && (isNaN(Number(input.sizeMB)) || Number(input.sizeMB) < 0 || Number(input.sizeMB) > 10000)) errors.push('Ukuran tidak valid (0-10000 MB)');
    if (input.rating != null && (isNaN(Number(input.rating)) || Number(input.rating) < 0 || Number(input.rating) > 5)) errors.push('Rating harus 0-5');
    if (input.downloadUrl && !isSafeUrl(input.downloadUrl)) errors.push('Link unduh tidak valid (harus http/https)');
    if (input.mirrorUrl && !isSafeUrl(input.mirrorUrl)) errors.push('Link mirror tidak valid (harus http/https)');
    if (input.description && String(input.description).length > 2000) errors.push('Deskripsi maksimal 2000 karakter');
    return errors;
  }

  window.KebellSecurity = {
    escapeHTML: escapeHTML,
    stripTags: stripTags,
    cleanText: cleanText,
    isSafeUrl: isSafeUrl,
    sanitizeFileName: sanitizeFileName,
    makeSlug: makeSlug,
    randomToken: randomToken,
    sha256Hex: sha256Hex,
    makeRateLimiter: makeRateLimiter,
    validateApp: validateApp,
    allowedHosts: ALLOWED_HOSTS
  };
})();
