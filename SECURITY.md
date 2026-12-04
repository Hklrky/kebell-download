# Keamanan — Kebell Download v4.3

## Yang diterapkan di kode

- **Escape semua output**: `js/security.js` menyediakan `escapeHTML()`
  dan semua render di `js/app.js` / `js/admin.js` memakai itu — tidak
  ada `innerHTML` dengan data mentah dari pengguna / admin.
- **Validasi URL**: hanya `http:` / `https:` yang diizinkan; skema
  `javascript:`, `data:`, `vbscript:`, `file:` diblokir. Host IP privat
  diblokir. Link unduh yang tidak valid ditolak di admin dan di publik.
- **Validasi input**: nama, versi, ukuran (0–10000 MB), rating (0–5),
  deskripsi (maks 2000 karakter), slug (`[a-z0-9-]`), dan panjang
  maksimum di semua form — diperiksa di `validateApp()` dan di PHP.
- **Tanpa `eval()`** di mana pun. Tidak ada eksekusi kode dari string.
- **CSP**: meta `Content-Security-Policy` di `index.html` + header CSP
  di `.htaccess` (`default-src 'self'`, gambar hanya dari diri sendiri,
  `data:`, dan `api.qrserver.com` untuk kode QR).
- **Anti-clickjacking**: `X-Frame-Options: SAMEORIGIN` + CSP
  `frame-ancestors 'self'` di `.htaccess`.
- **Anti-sniffing**: `X-Content-Type-Options: nosniff`,
  `Referrer-Policy`, dan `Permissions-Policy` di `.htaccess`.
- **Password admin (server)**: akun yang dibuat installer disimpan
  dengan **`password_hash()` PHP** (bcrypt/argon2), bukan plaintext
  dan bukan hash mentah. Akun lama dari seed memakai hash SHA-256
  (64 karakter hex) dan otomatis dimigrasikan ke `password_hash()`
  saat login pertama yang berhasil lewat `php/admin-api.php`.
  Password default seed `admin123`, hash lamanya
  `240be518fabd2724ddb6f04eeb1da5967448d7e831c08c8fa822809f74c720a9`.
  Versi statis (localStorage) tetap memakai hash SHA-256 di browser.
- **Lockout**: 5x login gagal berturut-turut mengunci akun 5 menit
  (statis di localStorage, server di kolom `locked_until`).
- **Sesi admin**: token acak 32 byte (`crypto.getRandomValues`),
  berlaku 30 menit, lalu wajib login ulang. Logout menghapus token.
  Di PHP: cookie `HttpOnly`, `SameSite=Lax`, `use_strict_mode`.
- **Rate limit unduh**: maksimal 10 klik unduh per menit per browser
  (`makeRateLimiter` di `js/security.js`).
- **Sanitasi nama file**: `sanitizeFileName()` menghapus karakter
  berbahaya sebelum dipakai sebagai nama file unduhan ekspor.
- **SQL injection**: semua query PHP memakai **PDO prepared statement**
  dengan `bindValue` / parameter bernama. Tidak ada nilai pengguna yang
  ditempel ke string SQL. `PDO::ATTR_EMULATE_PREPARES => false`.
- **Perbaikan HY093 (2026-12-04)**: PDO native menolak placeholder
  bernama yang dipakai dua kali dalam satu statement
  (`SQLSTATE[HY093]: Invalid parameter number`) — dulu terjadi di
  `ON DUPLICATE KEY UPDATE \`value\` = :v` (langkah 4/5 installer
  dan `php/admin-api.php`). Semua tempat diperbaiki ke pola
  `ON DUPLICATE KEY UPDATE \`value\` = VALUES(\`value\`)` /
  `url = VALUES(url)` sehingga placeholder hanya muncul sekali.
  Pesan error HY093 kini dijelaskan khusus (`kb_pdo_error_message()`
  di installer, `kebell_admin_pdo_message()` di admin-api). Langkah 4
  installer juga idempotent (retry memperbarui admin yang sama, bukan
  duplikat) dan email admin opsional.
- **Lisensi (`php/license.php`)**: kunci terdaftar
  `KD-XXXX-XXXX-XXXX-XXXX` diverifikasi online; kunci resmi
  `KD.<data>.<tanda>` (KB1 lama tetap diterima)
  diverifikasi tanda tangannya (HMAC-SHA256 / Ed25519 dengan public
  key), domain, dan masa berlaku; hasil di-cache 6 jam. Panel admin
  diblokir (403) bila lisensi tidak valid; situs publik tetap tampil
  dengan banner. Private key generator JANGAN PERNAH disimpan di
  server ini — hanya public key. Pemeriksaan lisensi di sisi server
  tidak bisa 100% anti-crack (yang pegang file server bisa mengubah
  pemeriksaannya); jangan klaim sebaliknya.
- **Backup (`php/backup.php`)**: hanya untuk sesi admin aktif +
  token CSRF (token sesi admin); file backup di `storage/backups/`
  diproteksi `.htaccess` deny; `php/config.php` (berisi password
  database) TIDAK ikut ke dalam ZIP backup; retensi 7 hari / maks
  5 file.

## Pengerasan lisensi — anti-crack berlapis

Satu cek lisensi di satu file mudah dihapus. Karena itu Kebell
memakai 8 lapisan sekaligus (arsitektur lengkap di `README.md`
bagian "Arsitektur anti-crack"):

1. **Token kapabilitas 6 jam (KD2.*)** dari server lisensi —
   kunci KD hanya untuk mendapatkan token (KB2/KB1 lama tetap
   diterima); mutasi admin,
   export server, dan unduhan butuh token yang masih berlaku.
2. **Link unduh ditokenisasi** — URL asli tidak pernah ke browser;
   gateway `php/download.php` memeriksa token per-link (HMAC,
   15 menit) + lisensi + integritas, baru redirect 302.
3. **Cek tersebar** — `php/api.php`, `php/admin-api.php`,
   `php/download.php`, `install/index.php` langkah 1, dashboard
   admin. Menghapus satu cek tidak membuka semua jalur.
4. **Integritas file inti** — hash SHA-256 di `php/integrity.json`;
   bila file inti berubah, admin dan gateway diblokir. Manifest
   idealnya ditandatangani server lisensi (diambil saat aktivasi
   online; `php/license.php` menyimpan `integrity_manifest` dari
   generator bila dikirim).
5. **Encoding file inti** — lihat panduan di bawah.
6. **Pencatatan + anomali** — tabel `license_verifications`
   (hash kunci, domain, IP, waktu); > 3 domain / 24 jam untuk satu
   kunci → lisensi `suspended` otomatis.
7. **Binding kunci** — domain + product_slug + versi produk + expiry;
   klien mengirim domain + versi saat verifikasi online.
8. **Fail closed (opsional)** — config `license_require_server: true`
   menolak fitur bertoken bila server lisensi tidak menjawab
   (default `false` = fallback token offline, lebih lemah).

### Meng-encode file inti (ionCube / SourceGuardian)

Encode dilakukan DISTRIBUTOR (yang memegang kunci), BUKAN di server
user, dan SELALU sebelum membuat manifest integritas:

**ionCube Encoder:**
1. Instal ionCube Encoder di mesin build (bukan di server user).
2. Encode file inti saja: `php/license.php`, `php/admin-api.php`,
   `php/api.php`, `php/download.php`, `php/db.php`, `php/backup.php`,
   `install/index.php`. Jangan encode `php/config.php` (ditulis
   installer) dan jangan encode file HTML/JS/CSS.
3. Aktifkan **ionCube Loader** di server user (cPanel → Select PHP
   Version → centang `ioncube_loader`, atau minta hosting
   mengaktifkannya). Tanpa loader, file ter-encode tidak jalan sama
   sekali — itu sengaja.
4. Uji di server staging dengan loader aktif SEBELUM distribusi.

**SourceGuardian:**
1. Encode file yang sama dengan SourceGuardian (pilih target PHP
   yang sama dengan server user, misal PHP 8.0+).
2. Instal **SourceGuardian Loader** (`ixed`) di server user dengan
   cara yang sama seperti ionCube Loader di atas.
3. Uji di staging dengan loader aktif.

**Setelah encoding (wajib, urutannya penting):**
1. Hitung hash SHA-256 file HASIL ENCODE, lalu buat / perbarui
   `php/integrity.json` dari hash tersebut (bukan dari source polos).
   Manifest dari source polos akan SELALU mismatch terhadap file
   ter-encode.
2. Minta server lisensi menandatangani manifest (field `signature`)
   — aktivasi online mengambil manifest bertanda tangan dari
   generator bila generator mengirimkannya.
3. Bila memakai `license_require_encoded: true` di config, server
   menolak jalan bila file lisensi masih source polos.
4. Simpan source polos HANYA di mesin build / repo privat —
   jangan pernah ikutkan dalam paket distribusi.

**Yang encoding TIDAK lakukan (jangan salah paham):**
encoding saja TIDAK CUKUP — obfuscation/encoding hanya menaikkan
biaya membaca dan mengubah kode, bukan membuatnya mustahil.
Kekuatan sebenarnya adalah KOMBINASI: encoding + verifikasi
server (token 6 jam) + manifest integritas bertanda tangan +
pencatatan anomali. Tanpa server lisensi, file ter-encode pun
tetap bisa diutak-atik oleh yang ahli dan punya waktu.

## Batas yang jujur (baca sebelum mengklaim aman)

- **Tidak ada yang 100% mustahil di-crack** bila penyerang pegang
  full source code + akses tulis ke server. Ia selalu bisa mengubah
  kode pemeriksaannya sendiri — termasuk menghapus cek lisensi,
  memalsukan manifest, atau mematikan loader check. Target kami:
  crack butuh waktu/skill tinggi, butuh mengubah BANYAK tempat
  sekaligus, dan mudah ketahuan.
- **Titik lemah yang tersisa:**
  - *Fallback token offline* (default aktif): bila server lisensi
    tidak terjangkau, token dibuat lokal dari kunci yang
    terverifikasi. Ini menjaga situs tetap jalan, tapi penyerang
    yang sudah di server bisa memakai jalur ini. Mitigasi: set
    `license_require_server: true` bila uptime server lisensi
    terjamin.
  - *Manifest integritas tanpa tanda tangan*: hash cocok saja tidak
    cukup — penyerang yang bisa mengubah file juga bisa mengubah
    manifestnya. Mitigasi: manifest bertanda tangan dari server
    lisensi (diambil saat aktivasi online) + encoding.
  - *Deteksi encoding dari dalam file itu sendiri*: file yang sudah
    diubah penyerang bisa memalsukan status "ter-encode". Mitigasi:
    manifest + token server, bukan deteksi ini saja.
  - *Mode statis (tanpa PHP/MySQL)*: situs fallback `data/apps.json`
    + localStorage tidak punya lisensi sama sekali — link contoh di
    JSON statis memang tidak dilindungi gateway. Perlindungan penuh
    hanya berlaku di mode server (PHP + MySQL).
  - *Kunci trial*: trial dibuat lokal tanpa tanda tangan generator —
    sengaja, karena trial memang untuk coba-coba 14 hari. Jangan
    pakai trial untuk distribusi berbayar.
  - *Secret HMAC / public key di server user*: public key memang
    harus ada di server untuk verifikasi; HMAC secret sisi
    verifikasi sebaiknya diganti Ed25519 (public key saja) bila
    memungkinkan, karena secret yang bocor memungkinkan pembuatan
    kunci palsu.
- **Yang membuat crack mudah ketahuan:** manifest mismatch memblokir
  admin + gateway; token server tidak keluar tanpa kunci valid;
  anomali multi-domain tercatat dan men-suspend kunci otomatis;
  setiap verifikasi tercatat (hash kunci, domain, IP, waktu).
- **Blokir file sensitif**: `.htaccess` menolak akses ke `database/`,
  `php/config.php`, dan file tersembunyi (`.htaccess`, `.cpanel.yml`).
- **Konfirmasi hapus**: hapus APK / kategori / hapus massal / reset
  selalu minta konfirmasi `window.confirm` dulu.
- **Token pengunjung**: token acak untuk favorit, bukan data pribadi.

## Yang TIDAK dilakukan (dan kenapa)

- Tidak ada akun pengguna publik — favorit dan riwayat hanya di
  browser masing-masing (localStorage), jadi tidak ada data pribadi
  yang dikirim ke server.
- Tidak ada pelacak pihak ketiga, tidak ada iklan, tidak ada skrip
  eksternal kecuali gambar kode QR (`api.qrserver.com`).

## Keamanan installer (`install/`)

- Installer mati total bila sudah terinstal: dicek lewat
  `install.lock` dan `'installed' => true` di `php/config.php`.
  Setelah selesai, `install/.htaccess` ditulis ulang menjadi
  `Require all denied` dan `install.lock` dibuat.
- **CSRF token** per langkah (diganti tiap langkah) di semua form
  wizard dan di `install/test-db.php`.
- **Sanitasi semua input** installer (host, nama database, username,
  URL situs, email) dan validasi server-side di setiap langkah.
- **Rate limit** tes koneksi: maks 10 percobaan per 10 menit per sesi.
- **Password tidak pernah ditulis ke log** dan tidak pernah
  ditampilkan di halaman hasil (ringkasan hanya menampilkan nama
  database, host, username admin, dan nama situs).
- **Import SQL dibatasi**: hanya CREATE / INSERT / ALTER / SET / USE.
  DROP DATABASE, GRANT, DELETE, dan TRUNCATE ditolak sebelum
  dieksekusi. File .sql upload dibatasi 10 MB, ekstensi .sql saja,
  disimpan dengan nama acak di `install/uploads/` (terproteksi
  `.htaccess`), lalu dihapus setelah import.
- **Kredensial database** hanya ditulis ke `php/config.php`
  (0600 bila bisa) dan tidak pernah ke log atau halaman hasil.
- **Hapus folder `install/`** setelah instalasi selesai — itu
  langkah keamanan terpenting setelah deploy.

## Setelah deploy, segera lakukan

1. Hapus folder `install/` setelah wizard selesai.
2. Ganti password admin default (`admin123`) bila memakai seed.
3. Isi kredensial MySQL lewat installer (atau environment / file di
   luar `public_html`), jangan di dalam file yang bisa diakses publik.
4. Aktifkan SSL dan hapus komentar Force HTTPS di `.htaccess`.
5. Periksa hak akses file: file `644`, folder `755`.
6. Hapus / ganti link contoh `https://example.com/download/...`
   dengan link unduh aslimu di panel admin.
