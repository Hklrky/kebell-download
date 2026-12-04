# Deploy Kebell Download v4.3 di cPanel (PHP + MySQL)

Website ini **murni cPanel**: PHP 8.0+ dan MySQL/MariaDB yang sudah
tersedia di hampir semua hosting cPanel. **Tidak butuh Node.js.**

Saat pertama kali dibuka, website menampilkan **wizard installer**
berbahasa Indonesia di `https://domain-kamu/install/` — wizard inilah
yang menghubungkan database, mengimpor tabel, membuat akun admin,
dan mengatur situs. Tidak perlu mengedit file konfigurasi manual.

## Ringkas (cara baru — pakai installer)

1. Buat database MySQL di cPanel
2. Upload semua file ke `public_html`
3. Buka `https://domain-kamu/install/` dan ikuti wizard 7 langkah
4. Hapus folder `install/` setelah selesai
5. Aktifkan SSL, cek situs, masuk panel admin tersembunyi

## Langkah 1 — Buat database MySQL

1. Login cPanel → **MySQL Databases**.
2. Buat database baru, misal `username_kebell` (cPanel menambahkan
   prefix username di depan nama database).
3. Buat user MySQL baru + password kuat, lalu **Add User to Database**
   dan beri hak **ALL PRIVILEGES**.
4. Catat: nama database, username, password, host (biasanya `localhost`).

Jangan import `schema.sql` / `seed.sql` manual dulu — wizard akan
melakukannya di langkah 3. Cara manual via phpMyAdmin tetap tersedia
di bawah sebagai alternatif.

## Langkah 2 — Upload file ke public_html

1. cPanel → **File Manager** → buka `public_html`.
2. Upload file ZIP proyek, lalu **Extract** di `public_html`.
   (Atau upload lewat FTP/FileZilla ke folder yang sama.)
3. Pastikan struktur akhirnya seperti ini:

```
public_html/
  index.html
  install/index.php
  install/test-db.php
  install/.htaccess
  .htaccess
  css/style.css
  js/app.js
  js/admin.js
  js/security.js
  data/apps.json
  php/config.php          (awal: belum terinstal, akan ditulis wizard)
  php/config.example.php  (template, jangan edit)
  php/db.php
  php/api.php
  php/admin-api.php
  php/license.php
  php/backup.php
  database/schema.sql
  database/seed.sql
```

4. Hak akses: file `644`, folder `755`. Folder `php/` dan `install/`
   harus bisa ditulis saat instalasi (wizard mengeceknya di langkah 1).
   File `php/config.php` dan `install.lock` tidak boleh bisa dibaca
   publik (sudah diblokir di `.htaccess`).

## Langkah 3 — Jalankan wizard installer

1. Buka `https://domain-kamu/install/` di browser.
2. Ikuti 7 langkah wizard:
   - **1. Syarat** — wizard memeriksa PHP >= 8.0, ekstensi PDO MySQL,
     mysqli, mbstring, JSON, folder bisa ditulis, dan file SQL ada.
   - **2. Koneksi database** — isi host (biasanya `localhost`),
     port (3306), nama database, username, dan password dari langkah 1.
     Tekan **Tes Koneksi** dulu; bila gagal, wizard memberi tahu
     penyebabnya (database belum dibuat, user/password salah, atau
     host tidak terjangkau).
   - **3. Import database** — pilih **Import otomatis**
     (`database/schema.sql` + `database/seed.sql`: 12 tabel, 12 APK,
     8 kategori) atau **upload file .sql sendiri** (maks 10 MB,
     hanya pernyataan CREATE / INSERT / ALTER / SET / USE yang
     diizinkan). Hasil import dilaporkan per tabel.
   - **4. Buat admin** — username, password (minimal 8 karakter,
     huruf + angka) + konfirmasi, email admin, dan nama situs.
     Password disimpan dengan `password_hash()` PHP. Langkah ini
     idempotent: bila diulang (misalnya setelah error), admin yang
     sama diperbarui, bukan diduplikasi. Email admin opsional —
     bila gagal disimpan, admin tetap tersimpan dan wizard lanjut
     dengan peringatan.
   - **5. Lisensi (opsional)** — pilih **trial 14 hari** (kunci
     trial dibuat lokal di server) atau tempel **kunci lisensi
     resmi ber-ID KD** (`KD-XXXX-XXXX-XXXX-XXXX` dari generator
     atau `KD.…`). Boleh dilewati dengan trial `KD-TRIAL-…`.
   - **6. Pengaturan situs** — nama web, tagline, URL situs,
     email kontak, dan pilihan izinkan pendaftaran.
   - **7. Selesai** — wizard menulis `php/config.php`, membuat
     `install.lock` + `php/installed.lock`, memverifikasi
     penanda instalasi, dan mengunci folder `install/`. Tekan
     **Buka Website** — situs langsung tampil, bukan wizard lagi.
3. Setelah selesai, **hapus folder `install/`** lewat File Manager.
   Ini langkah keamanan terpenting setelah instalasi.
4. Saat update versi berikutnya, **jangan timpa** `php/config.php`
   hasil installer, `install.lock`, dan `php/installed.lock`.
   File template di repo berisi `'installed' => false`; menimpanya
   membuat database tidak terhubung walau penanda instalasi ada.

Catatan: bila kamu membuka `https://domain-kamu/` sebelum instalasi,
situs otomatis mengarahkanmu ke `/install/` (dicek lewat
`php/api.php?action=status`). Bila hostingmu statis tanpa PHP, situs
tetap jalan dengan data contoh dari `data/apps.json`.

## Langkah 4 — Domain / subdomain + SSL

1. **Domains** (atau **Subdomains**): arahkan domain ke `public_html`.
   Contoh subdomain: `download.namadomain.com`.
2. **SSL/TLS Status** → **Run AutoSSL** (atau instal sertifikat).
3. Setelah SSL aktif, buka `.htaccess` dan hapus tanda `#` pada
   bagian **Force HTTPS** (bagian 3).
4. Buka `https://domain-kamu/` — halaman utama harus tampil dengan
   12 APK contoh.

## Langkah 5 — Masuk panel admin (tersembunyi)

Panel admin **tidak ada link-nya** di halaman publik. Cara buka:

- Tekan **Ctrl+Shift+A**, atau
- Buka URL `https://domain-kamu/#kebell-admin`, atau
- Klik logo **Kebell Download** 5 kali berturut-turut.

Login dengan **username dan password yang kamu buat di wizard
langkah 4** (bukan lagi `admin` / `admin123`, kecuali kamu memang
memakai nama dan password itu di wizard). Password disimpan dengan
`password_hash()` PHP. Login gagal 5 kali berturut-turut mengunci
akun selama 5 menit. Sesi berakhir otomatis setelah 30 menit.

## Lisensi (trial 14 hari / kunci resmi)

- **Wizard langkah 5**: pilih trial 14 hari (kunci dibuat lokal) atau
  tempel kunci resmi ber-ID KD (`KD-XXXX-XXXX-XXXX-XXXX`
  dari generator atau `KD.…`). Trial baru berformat
  `KD-TRIAL-…`; kunci lama KB1/TRIAL tetap diterima.
- **Kunci terdaftar KD-XXXX-…** diverifikasi online ke
  `https://bridge.bayarkuy.web.id/verify.php`. **Kunci KD.…**
  diverifikasi di `php/license.php`: tanda tangan
  HMAC-SHA256 / Ed25519 dengan public key (isi `license_public_key`
  di config — lihat `php/config.example.php`), cek domain
  (`$_SERVER['HTTP_HOST']`) dan masa berlaku, cache hasil 6 jam.
- **Bila lisensi tidak valid / kedaluwarsa**: panel admin diblokir
  (403), situs publik tetap tampil dengan banner "Lisensi tidak
  valid". Perbaiki lewat halaman aktivasi `php/license.php`
  (butuh login admin) atau panel admin → Dashboard → Lisensi.
- **Token kapabilitas (6 jam)**: mutasi admin, export server, dan
  unduhan butuh token dari server lisensi — bukan cuma kunci.
  Isi `license_generator_url` di config (lihat
  `php/config.example.php`) agar token diminta online; tanpa URL
  generator, dipakai token offline (lebih lemah). Bila server
  lisensi wajib selalu menjawab, set `license_require_server: true`
  di config.
- **Link unduh bertoken**: URL asli tidak pernah dikirim ke browser.
  `php/api.php` hanya memberi link gateway `php/download.php?...`
  (token per-link 15 menit). Jangan menulis URL asli ke HTML/JSON.
- **Integritas file inti**: `php/integrity.json` dicek di installer
  langkah 1, panel admin, dan gateway unduh. Bila ada file inti
  berubah, admin + unduhan diblokir — upload ulang file asli dari
  distributor, atau ambil manifest bertanda tangan lewat aktivasi
  online.
- **Encoding (distributor)**: file inti bisa di-encode ionCube /
  SourceGuardian sebelum distribusi (panduan di `SECURITY.md`);
  aktifkan loader-nya di cPanel → Select PHP Version. Opsi
  `license_require_encoded: true` memaksa file wajib ter-encode.
- **Anomali**: 1 kunci di > 3 domain dalam 24 jam → lisensi
  ditangguhkan otomatis (tercatat di `license_verifications`).
  Yang ditangguhkan harus minta kunci baru ke penjual lisensi.
- **Instalasi lama** (sebelum ada lisensi): aktifkan sekali lewat
  `php/license.php` — pilih trial atau masukkan kunci resmi.
- **Backup**: panel admin → Database → "Backup Server (ZIP)"
  mengunduh ZIP berisi SQL semua tabel + `data/apps.json`
  (lihat `php/backup.php`). File lama dihapus otomatis (> 7 hari /
  maks 5 file). `php/config.php` tidak ikut backup.
- Jujur saja: pemeriksaan lisensi di sisi server tidak bisa 100%
  anti-crack — siapa pun yang punya akses file server bisa mengubah
  pemeriksaannya. Lisensi di sini untuk aktivasi yang tertib, bukan
  jaminan anti-bajak.

## Cara manual (alternatif, tanpa wizard)

Bila wizard tidak bisa dipakai (misal folder `install/` terhapus):

1. cPanel → **phpMyAdmin** → pilih database → tab **Import** →
   pilih `database/schema.sql` → **Go**, ulangi untuk `database/seed.sql`.
   Cek: tabel `apps` harus berisi **12 baris**, `categories` **8 baris**.
   Alternatif lewat terminal (SSH, bila diaktifkan):

   ```bash
   mysql -u username_kebell -p username_kebell < database/schema.sql
   mysql -u username_kebell -p username_kebell < database/seed.sql
   ```

2. Salin `php/config.example.php` menjadi `php/config.php`, isi
   `'installed' => true` dan kredensial database, lalu buat file
   kosong `install.lock` di root. Login admin default cara ini:
   username `admin`, password `admin123` — **segera ganti** di menu
   Pengaturan (akun lama ini otomatis dimigrasikan ke
   `password_hash()` saat login pertama).

## Mode statis (tanpa MySQL)

Kalau database belum diisi, situs tetap jalan:

- `js/app.js` mencoba `php/api.php` dulu (timeout singkat).
- Kalau gagal, situs memakai `data/apps.json` + localStorage.
- Perubahan di panel admin tersimpan di localStorage dan langsung
  terlihat di halaman publik.

## Troubleshooting

| Gejala | Periksa |
| --- | --- |
| Selalu diarahkan ke /install/ | Instalasi belum selesai, atau penanda terhapus/config tertimpa template — selesaikan wizard, atau periksa `install.lock`, `php/installed.lock`, dan `php/config.php` berisi `'installed' => true`. Status API v4.3 tidak di-cache; muat ulang dengan Ctrl+Shift+R bila browser lama masih menyimpan status |
| "Sudah Terinstal" tapi ingin instal ulang | Hapus `install.lock` + `php/installed.lock` + `php/config.php`, hapus isi `install/.htaccess`, upload ulang folder `install/` dari repo |
| Tes koneksi gagal: database belum ada | Buat database dulu di cPanel > MySQL Databases |
| Tes koneksi gagal: Access denied | Username/password salah, atau user belum ditambahkan ke database (Add User to Database) |
| Halaman putih / 500 | Error log cPanel → **Errors**; cek `php/config.php` |
| APK tidak tampil | `php/api.php?action=list` di browser; cek import seed |
| Login admin gagal | Pakai akun yang dibuat di wizard langkah 4; cek tabel `admins` |
| Panel admin 403 "Lisensi tidak valid" | Aktifkan lisensi di `php/license.php` (trial 14 hari atau kunci resmi); situs publik tetap tampil dengan banner |
| Langkah 4 gagal "SQLSTATE[HY093]" | Sudah diperbaiki di versi ini (pola `VALUES()` di `ON DUPLICATE KEY UPDATE`); bila masih muncul, pastikan file `install/index.php` dan `php/admin-api.php` versi terbaru sudah ter-upload |
| Backup server gagal / 401 | Backup ZIP butuh sesi PHP admin aktif — login ulang lewat panel admin, lalu tekan "Backup Server (ZIP)" lagi |
| Unduhan 403 / link kedaluwarsa | Link gateway hanya berlaku 15 menit dan butuh token lisensi — buka lagi halaman APK lalu tekan Unduh; bila lisensi habis, aktifkan di `php/license.php` |
| Mutasi admin 403 "token lisensi" | Token kapabilitas habis / server lisensi tidak menjawab — buka Dashboard → Lisensi, lalu aktivasi ulang; cek `license_generator_url` di config |
| Installer langkah 1 gagal "Integritas file inti" | Ada file inti yang hash-nya tidak cocok dengan `php/integrity.json` — upload ulang file asli dari distributor (jangan edit file inti manual) |
| Download tidak jalan | Link di admin harus `https://...`, cek `.htaccess` |
| CSS tidak termuat | Pastikan folder `css/` ter-upload, cek cache browser |
| HTTPS redirect loop | Matikan dulu Force HTTPS, pastikan SSL sudah aktif |

> Server lisensi default: https://bridge.bayarkuy.web.id (kunci `license_server_url`, bisa diubah lewat env `KEBELL_LICENSE_SERVER_URL`).
