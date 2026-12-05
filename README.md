# Kebell Download v4.4

Download APK aman, cepat, dan gratis. Mode malam/terang + aksen indigo-violet modern,
pencarian live, filter kategori, sortir, favorit, riwayat, perbandingan APK,
dan panel admin tersembunyi yang lengkap.

**Semua konten dan logika ditulis manual** (HTML, CSS, JavaScript, PHP, SQL).

## Struktur

```
kebell-download/
  index.html            Halaman utama + panel admin tersembunyi
  install/index.php     Wizard instalasi 7 langkah (cPanel, pertama kali)
  install/test-db.php   Tes koneksi database (AJAX, dipakai wizard)
  install/.htaccess     Proteksi folder install (deny all setelah selesai)
  css/style.css         Tema gelap/terang, responsif, mode hemat data, cetak
  js/security.js        escapeHTML, validasi URL, SHA-256, rate limit
  js/app.js             Logika publik (cari, filter, unduh, favorit, riwayat)
  js/admin.js           Logika admin (login, CRUD, export SQL, log)
  js/theme.js           Mode malam/terang (sistem + localStorage, tanpa kedip)
  data/apps.json        Data awal: 12 APK contoh + 8 kategori
  database/schema.sql        MySQL / MariaDB (12 tabel, termasuk licenses + license_verifications)
  database/schema.sqlite.sql SQLite (setara)
  database/seed.sql          Data awal SQL (12 APK, 8 kategori, admin)
  database/README-database.md
  php/config.php  php/config.example.php  php/db.php  php/api.php  php/admin-api.php
  php/license.php       Klien lisensi (verifikasi tanda tangan, token 6 jam, integritas, aktivasi)
  php/download.php      Gateway unduh bertoken (HMAC per-link 15 menit, redirect ke URL asli)
  php/integrity.json    Manifest hash SHA-256 file inti (dibuat distributor / saat aktivasi)
  php/backup.php        Backup database ke ZIP (sesi admin + CSRF, retensi 7 hari / 5 file)
  install.lock      (dibuat wizard saat instalasi selesai)
  .htaccess  .cpanel.yml  CPANEL.md  FEATURES.md  FIXES.md  SECURITY.md
  sitemap.xml  README.md
```

## Cara pakai (statis — tanpa server)

1. Buka `index.html` langsung di browser, atau
2. Jalankan server lokal: `python3 -m http.server 8000` lalu buka
   `http://localhost:8000/`, atau
3. Upload ke GitHub Pages / hosting statis apa pun.

Data disimpan di localStorage (`kebell_download_v1`), seed dari
`data/apps.json` saat pertama dibuka.

## Ganti / tambah APK

Cara termudah: lewat **panel admin** (lihat bawah). Atau edit
`data/apps.json` lalu hapus localStorage di browser (DevTools →
Application → Local Storage → hapus `kebell_download_v1`) agar seed
baru dimuat. Format tiap APK: `id`, `name`, `developer`, `category`,
`version`, `sizeMB`, `sizeText`, `rating`, `ratingCount`, `downloads`,
`views`, `description`, `icon`, `gradient`, `tags`, `minAndroid`,
`featured`, `isNew`, `isHot`, `active`, `updated`, `downloadUrl`,
`mirrorUrl`. Link contoh memakai `https://example.com/download/...` —
ganti di admin panel ke link aslimu.

## Panel admin (tersembunyi)

Tidak ada link admin di halaman publik. Cara buka:

- Tekan **Ctrl+Shift+A**, atau
- Buka `#kebell-admin`, atau
- Klik logo **Kebell Download** 5 kali.

Login default (bila instalasi manual / seed): username `admin`,
password `admin123`. **Segera ganti password** di menu Pengaturan.
Bila instalasi memakai wizard, pakai akun admin yang dibuat di
wizard langkah 4 — passwordnya disimpan dengan `password_hash()`
PHP. Akun lama dari seed (hash SHA-256) tetap bisa login dan
otomatis dimigrasikan ke `password_hash()` saat login pertama.
Gagal 5x = kunci 5 menit. Sesi 30 menit.

Di panel admin kamu bisa: tambah/edit/hapus/duplikat APK, atur link
unduh + mirror per APK, kelola kategori, aktif/nonaktifkan APK, ubah
nama/tagline/warna/banner, import/export JSON, **Export SQL**, backup/
restore, reset data, ganti password, dan lihat log aktivitas + statistik.

## Instalasi pertama kali di cPanel (pakai wizard)

1. Buat database MySQL di cPanel (MySQL Databases) + user-nya.
2. Upload semua file ke `public_html`.
3. Buka `https://domain-kamu/install/` dan ikuti wizard 7 langkah:
   cek syarat → koneksi database (ada tombol Tes Koneksi) → import
   database (otomatis atau upload .sql sendiri) → buat admin →
   lisensi (opsional, trial 14 hari) → pengaturan situs → selesai.
4. Hapus folder `install/` setelah selesai.

Wizard menulis `php/config.php`, membuat `install.lock` +
`php/installed.lock`, memverifikasi penanda itu, dan mengunci
folder `install/`. Setelah selesai, **Buka Website** langsung
menampilkan situs (status instalasi tidak di-cache). Bila membuka situs sebelum instalasi,
kamu otomatis diarahkan ke `/install/`. Lihat **`CPANEL.md`**
(langkah demi langkah).

## Deploy ke cPanel (PHP + MySQL)

Lihat **`CPANEL.md`** dan **`database/README-database.md`**.
Cara manual (tanpa wizard) tetap tersedia di `CPANEL.md`:
import `database/schema.sql` lalu `database/seed.sql` via
phpMyAdmin, salin `php/config.example.php` menjadi
`php/config.php`, lalu buat file kosong `install.lock` dan
`php/installed.lock`.

Kalau MySQL belum dikonfigurasi, situs otomatis fallback ke
`data/apps.json` + localStorage — tidak ada yang rusak.

## Lisensi

- Wizard langkah 5 (opsional): trial 14 hari (kunci dibuat lokal) atau
  kunci resmi ber-ID **KD** (`KD-XXXX-XXXX-XXXX-XXXX` dari
generator, `KD.…` bertanda tangan, atau trial `KD-TRIAL-…`).
Kunci lama `KB1.…`/`TRIAL-…` tetap diterima. Kunci terdaftar
KD diverifikasi online ke server lisensi; kunci KD bertanda
tangan diverifikasi di `php/license.php`:
  tanda tangan HMAC-SHA256 / Ed25519 dengan public key dari config,
  cek domain dan masa berlaku, cache hasil 6 jam.
- Bila lisensi tidak valid: panel admin diblokir (403), situs publik
  tetap tampil dengan banner "Lisensi tidak valid". Aktivasi lewat
  `php/license.php` (butuh login admin) atau panel admin → Dashboard.
- Pemeriksaan lisensi di sisi server tidak bisa 100% anti-crack.
  Private key generator jangan pernah disimpan di server ini.

### Arsitektur anti-crack: kenapa satu cek lisensi tidak cukup

Satu `if (!valid) die()` di satu file mudah dihapus siapa pun yang
pegang source. Karena itu Kebell memindahkan **ketergantungan ke
server lisensi** dan menyebar cek ke banyak tempat:

```
┌────────────────┐   1. aktivasi / minta token    ┌──────────────────┐
│  Kebell        │ ─────────────────────────────▶ │  Server lisensi  │
│  (server user) │   {license_key, domain,        │  (generator,     │
│                │    product, version}           │   pegang PRIVATE │
│  php/license   │ ◀───────────────────────────── │   KEY — tidak    │
│  .php          │   2. token KD2.* (6 jam,       │   ada di repo)   │
│                │   terikat domain+product+      └──────────────────┘
│  Token dipakai │   scope, ditandatangani server)
│  untuk:        │
│   • link unduh asli ──▶ hanya lewat gateway php/download.php
│     (URL asli TIDAK PERNAH ke browser; gateway memberi token
│      per-link HMAC 15 menit, terikat token lisensi, lalu 302)
│   • mutasi admin (tambah/edit/hapus APK, ganti password,
│     simpan pengaturan) ──▶ butuh token scope "admin"
│   • export server ──▶ butuh token scope "export"
│   • unduh/lihat/favorit (api.php) ──▶ butuh lisensi valid /
│     token scope "download"
└────────────────┘
```

Lapisan yang bekerja bersama:

1. **Token kapabilitas 6 jam (KD2.*)** — kunci lisensi KD
   (token/kunci lama KB2/KB1 tetap diterima)
   hanya dipakai untuk mendapatkan token; semua fitur penting
   memakai token, bukan kunci. Token kedaluwarsa → fitur mati
   sampai server lisensi memberi token baru.
2. **Link unduh ditokenisasi** — `php/api.php` tidak pernah mengirim
   URL asli; `php/download.php` memeriksa token per-link + lisensi
   + integritas, baru redirect. Link yang disalin tidak bisa dipakai
   setelah 15 menit / setelah token lisensi habis.
3. **Cek tersebar** — lisensi diperiksa di `api.php`, `admin-api.php`,
   `download.php`, `install/index.php` (langkah 1), dan dashboard
   admin. Menghapus satu cek tidak membuka semua jalur.
4. **Integritas file inti** — `php/integrity.json` (hash SHA-256,
   idealnya ditandatangani server lisensi saat aktivasi). Bila ada
   file inti yang diubah, admin dan gateway unduh diblokir.
5. **Encoding** — file inti bisa di-encode ionCube / SourceGuardian
   sebelum distribusi (panduan di `SECURITY.md`); opsi
   `license_require_encoded` memaksa file wajib ter-encode.
6. **Pencatatan + anomali** — setiap verifikasi dicatat (hash kunci,
   domain, IP, waktu) di `license_verifications`; 1 kunci di > 3
   domain dalam 24 jam → lisensi ditangguhkan otomatis.
7. **Binding kunci** — domain + product + versi produk + expiry.
8. **Fail closed (opsional)** — `license_require_server: true`
   berarti tanpa jawaban server lisensi, fitur bertoken ditolak
   (default `false`: fallback token offline diizinkan supaya situs
   tetap jalan saat server lisensi mati — lebih lemah, lihat
   `SECURITY.md`).

**Yang tetap tidak bisa dijanjikan:** bila penyerang pegang full
source + akses tulis ke server, ia selalu bisa mengubah kode
pemeriksaannya sendiri. Target arsitektur ini: membuat crack butuh
waktu/skill tinggi, butuh mengubah BANYAK tempat sekaligus, dan
mudah ketahuan (manifest tidak cocok, token server tidak keluar,
anomali multi-domain tercatat). Detail jujur + titik lemah tersisa
ada di `SECURITY.md`.

## Backup server

Panel admin → Database → **Backup Server (ZIP)**: mengunduh ZIP berisi
SQL semua tabel (diekspor lewat PDO) + `data/apps.json`. Butuh sesi
admin PHP + token CSRF. File lama dihapus otomatis (> 7 hari / maks
5 file) di `storage/backups/`. `php/config.php` tidak ikut backup.

## Fitur

Lihat **`FEATURES.md`** — total 201 fitur bernomor, semuanya sudah
diimplementasikan di kode (bukan janji). Keamanan: **`SECURITY.md`**.

> Server lisensi default: https://bridge.bayarkuy.web.id (kunci `license_server_url`, bisa diubah lewat env `KEBELL_LICENSE_SERVER_URL`).
