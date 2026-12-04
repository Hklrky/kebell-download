# Database Kebell Download

Skema SQL untuk deployment server (XAMPP / hosting / cPanel). Versi statis
di `index.html` **tetap berjalan tanpa database** — data disimpan di
localStorage (`kebell_download_v1`, seed dari `data/apps.json`). SQL di sini
dipakai kalau kamu mau data tersimpan di server, dihitung di server, dan
bisa diakses banyak admin.

**Cara termudah di cPanel: pakai wizard installer** di
`https://domain-kamu/install/` — wizard mengimpor `schema.sql` +
`seed.sql` secara otomatis di langkah 3, jadi kamu tidak perlu import
manual di bawah ini. Import manual hanya bila wizard tidak dipakai.

## File

| File | Isi |
| --- | --- |
| `schema.sql` | MySQL / MariaDB, 12 tabel (termasuk `licenses` + `license_verifications`), InnoDB, utf8mb4 |
| `schema.sqlite.sql` | SQLite, setara dengan `schema.sql` |
| `seed.sql` | Data awal: 8 kategori, 12 APK, 24 link, 1 admin, 4 setting, 1 pengumuman, 1 lisensi trial |
| `README-database.md` | File ini |

## Tabel

- `categories` — kategori APK
- `apps` — daftar APK (slug unik, index di `category_id`, `downloads`, `created_at`)
- `app_links` — link unduh utama + mirror per APK
- `downloads` — satu baris per klik unduh
- `views` — satu baris per kunjungan detail APK
- `favorites` — favorit per pengunjung (token, tanpa akun)
- `admins` — akun admin, `password_hash()` PHP (akun lama dari seed memakai hash SHA-256 dan otomatis dimigrasikan saat login pertama), lockout 5x gagal
- `settings` — nama web, tagline, warna tema
- `activity_logs` — jejak aktivitas admin
- `announcements` — banner pengumuman

## Import ke MySQL (cPanel / phpMyAdmin / terminal)

```bash
# 1. Buat database (di cPanel: MySQL Databases, nama misal kebell)
mysql -u root -p -e "CREATE DATABASE kebell CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

# 2. Import skema lalu seed (jalankan dari folder proyek)
mysql -u root -p kebell < database/schema.sql
mysql -u root -p kebell < database/seed.sql

# 3. Cek
mysql -u root -p kebell -e "SELECT COUNT(*) FROM apps; SELECT name, downloads FROM apps ORDER BY downloads DESC LIMIT 3;"
```

Di phpMyAdmin: pilih database `kebell` → tab **Import** → pilih
`database/schema.sql` → **Go**, ulangi untuk `database/seed.sql`.

Admin default: username `admin`, password `admin123`. Yang tersimpan hanya
hash SHA-256 `240be518fabd2724ddb6f04eeb1da5967448d7e831c08c8fa822809f74c720a9`.
**Segera ganti password lewat panel admin setelah login pertama.**

## Pakai SQLite (lokal / tes)

```bash
sqlite3 kebell.db < database/schema.sqlite.sql
sqlite3 kebell.db < database/seed.sql
sqlite3 kebell.db "SELECT COUNT(*) FROM apps;"
sqlite3 kebell.db "PRAGMA foreign_key_check;"
```

Sudah dites 2026-12-04: 8 kategori, 12 APK, 24 link, 1 admin, foreign key bersih.

## Cara hubungkan: PHP + MySQL (cPanel)

File di `php/` sudah siap. Alurnya:

1. Salin `php/config.php.example`? Tidak ada — edit langsung `php/config.php`
   (atau isi lewat environment, lihat file itu).
2. `php/db.php` membuka koneksi PDO ke MySQL.
3. `php/api.php` melayani JSON untuk halaman publik.
4. `php/admin-api.php` melayani JSON untuk panel admin (butuh login).

Contoh `php/api.php` (ringkas, isi lengkap ada di file):

```php
<?php
require __DIR__ . '/db.php';
// List APK, aman dari SQL injection karena prepared statement
$stmt = $pdo->prepare(
  "SELECT a.*, c.name AS category_name FROM apps a
   JOIN categories c ON c.id = a.category_id
   WHERE a.is_active = 1 AND (:cat = '' OR c.slug = :cat)
   ORDER BY a.downloads DESC LIMIT :lim OFFSET :off"
);
$stmt->bindValue(':cat', $_GET['category'] ?? '', PDO::PARAM_STR);
$stmt->bindValue(':lim', 12, PDO::PARAM_INT);
$stmt->bindValue(':off', 0, PDO::PARAM_INT);
$stmt->execute();
echo json_encode(['ok' => true, 'apps' => $stmt->fetchAll()]);
```

Contoh `node/server.js` (opsional, **tidak wajib** di cPanel):

```js
// Butuh: npm i better-sqlite3
// node server.js  ->  GET http://localhost:3000/api/apps
const Database = require('better-sqlite3');
const db = new Database('kebell.db', { readonly: true });
const rows = db.prepare(
  'SELECT * FROM apps WHERE is_active = 1 ORDER BY downloads DESC'
).all();
console.log(rows.length, 'APK');
```

## Fallback statis

Kalau MySQL tidak tersedia (misal buka file langsung atau GitHub Pages),
`js/app.js` otomatis:

1. Coba `php/api.php?action=list` (timeout singkat).
2. Kalau gagal, baca `data/apps.json`.
3. Simpan salinannya di localStorage `kebell_download_v1`.
4. Semua perubahan admin tetap tersimpan di localStorage dan langsung
   terlihat di halaman publik.

Jadi tidak ada file yang butuh Node.js untuk jalan di cPanel.
