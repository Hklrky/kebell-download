# Deploy Kebell Download di cPanel (PHP + MySQL)

Website ini **murni cPanel**: PHP 8.0+ dan MySQL/MariaDB yang sudah
tersedia di hampir semua hosting cPanel. **Tidak butuh Node.js.**

Saat pertama kali dibuka, website menampilkan **wizard installer**
berbahasa Indonesia di `https://domain-kamu/install/` — wizard inilah
yang menghubungkan database, mengimpor tabel, membuat akun admin,
dan mengatur situs. Tidak perlu mengedit file konfigurasi manual.

## Ringkas (cara baru — pakai installer)

1. Buat database MySQL di cPanel
2. Upload semua file ke `public_html`
3. Buka `https://domain-kamu/install/` dan ikuti wizard 6 langkah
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
  database/schema.sql
  database/seed.sql
```

4. Hak akses: file `644`, folder `755`. Folder `php/` dan `install/`
   harus bisa ditulis saat instalasi (wizard mengeceknya di langkah 1).
   File `php/config.php` dan `install.lock` tidak boleh bisa dibaca
   publik (sudah diblokir di `.htaccess`).

## Langkah 3 — Jalankan wizard installer

1. Buka `https://domain-kamu/install/` di browser.
2. Ikuti 6 langkah wizard:
   - **1. Syarat** — wizard memeriksa PHP >= 8.0, ekstensi PDO MySQL,
     mysqli, mbstring, JSON, folder bisa ditulis, dan file SQL ada.
   - **2. Koneksi database** — isi host (biasanya `localhost`),
     port (3306), nama database, username, dan password dari langkah 1.
     Tekan **Tes Koneksi** dulu; bila gagal, wizard memberi tahu
     penyebabnya (database belum dibuat, user/password salah, atau
     host tidak terjangkau).
   - **3. Import database** — pilih **Import otomatis**
     (`database/schema.sql` + `database/seed.sql`: 10 tabel, 12 APK,
     8 kategori) atau **upload file .sql sendiri** (maks 10 MB,
     hanya pernyataan CREATE / INSERT / ALTER / SET / USE yang
     diizinkan). Hasil import dilaporkan per tabel.
   - **4. Buat admin** — username, password (minimal 8 karakter,
     huruf + angka) + konfirmasi, email admin, dan nama situs.
     Password disimpan dengan `password_hash()` PHP.
   - **5. Pengaturan situs** — nama web, tagline, URL situs,
     email kontak, dan pilihan izinkan pendaftaran.
   - **6. Selesai** — wizard menulis `php/config.php`, membuat
     `install.lock`, dan mengunci folder `install/`. Tekan
     **Buka Website** atau **Buka Admin**.
3. Setelah selesai, **hapus folder `install/`** lewat File Manager.
   Ini langkah keamanan terpenting setelah instalasi.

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
| Selalu diarahkan ke /install/ | Instalasi belum selesai, atau `install.lock` terhapus — selesaikan wizard, atau periksa `php/config.php` berisi `'installed' => true` |
| "Sudah Terinstal" tapi ingin instal ulang | Hapus `install.lock` + `php/config.php`, hapus isi `install/.htaccess`, upload ulang folder `install/` dari repo |
| Tes koneksi gagal: database belum ada | Buat database dulu di cPanel > MySQL Databases |
| Tes koneksi gagal: Access denied | Username/password salah, atau user belum ditambahkan ke database (Add User to Database) |
| Halaman putih / 500 | Error log cPanel → **Errors**; cek `php/config.php` |
| APK tidak tampil | `php/api.php?action=list` di browser; cek import seed |
| Login admin gagal | Pakai akun yang dibuat di wizard langkah 4; cek tabel `admins` |
| Download tidak jalan | Link di admin harus `https://...`, cek `.htaccess` |
| CSS tidak termuat | Pastikan folder `css/` ter-upload, cek cache browser |
| HTTPS redirect loop | Matikan dulu Force HTTPS, pastikan SSL sudah aktif |
