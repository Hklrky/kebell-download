# Keamanan — Kebell Download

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
