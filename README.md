# Kebell Download

Download APK aman, cepat, dan gratis. Tampilan gelap + aksen hijau/neon,
pencarian live, filter kategori, sortir, favorit, riwayat, perbandingan APK,
dan panel admin tersembunyi yang lengkap.

**Semua konten dan logika ditulis manual** (HTML, CSS, JavaScript, PHP, SQL).

## Struktur

```
kebell-download/
  index.html            Halaman utama + panel admin tersembunyi
  css/style.css         Tema gelap/terang, responsif, mode hemat data, cetak
  js/security.js        escapeHTML, validasi URL, SHA-256, rate limit
  js/app.js             Logika publik (cari, filter, unduh, favorit, riwayat)
  js/admin.js           Logika admin (login, CRUD, export SQL, log)
  data/apps.json        Data awal: 12 APK contoh + 8 kategori
  database/schema.sql        MySQL / MariaDB (10 tabel)
  database/schema.sqlite.sql SQLite (setara)
  database/seed.sql          Data awal SQL (12 APK, 8 kategori, admin)
  database/README-database.md
  php/config.php  php/db.php  php/api.php  php/admin-api.php
  .htaccess  .cpanel.yml  CPANEL.md  FEATURES.md  SECURITY.md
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

Login default: username `admin`, password `admin123`.
**Segera ganti password** di menu Pengaturan. Password disimpan sebagai
hash SHA-256, bukan teks asli. Gagal 5x = kunci 5 menit. Sesi 30 menit.

Di panel admin kamu bisa: tambah/edit/hapus/duplikat APK, atur link
unduh + mirror per APK, kelola kategori, aktif/nonaktifkan APK, ubah
nama/tagline/warna/banner, import/export JSON, **Export SQL**, backup/
restore, reset data, ganti password, dan lihat log aktivitas + statistik.

## Deploy ke cPanel (PHP + MySQL)

Lihat **`CPANEL.md`** (langkah demi langkah) dan
**`database/README-database.md`**. Ringkas: buat database di cPanel,
import `database/schema.sql` lalu `database/seed.sql` via phpMyAdmin,
upload semua file ke `public_html`, isi kredensial di `php/config.php`
(atau file di luar `public_html`), aktifkan SSL.

Kalau MySQL belum dikonfigurasi, situs otomatis fallback ke
`data/apps.json` + localStorage — tidak ada yang rusak.

## Fitur

Lihat **`FEATURES.md`** — total 162 fitur bernomor, semuanya sudah
diimplementasikan di kode (bukan janji). Keamanan: **`SECURITY.md`**.
