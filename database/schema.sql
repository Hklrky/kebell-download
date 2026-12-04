-- ============================================================
-- Kebell Download — Skema MySQL / MariaDB
-- Database: kebell
-- Cara import:  mysql -u root -p kebell < schema.sql
--               mysql -u root -p kebell < seed.sql
-- Charset: utf8mb4 (mendukung emoji pada ikon / deskripsi)
-- Engine: InnoDB (mendukung foreign key + transaksi)
-- Versi: 1.0 — 2026-12-04
-- Catatan: versi statis di index.html tetap memakai localStorage
-- (kunci kebell_download_v1). Skema ini untuk deployment server
-- (XAMPP / hosting) bersama php/api.php atau node/server.js.
-- ============================================================

CREATE DATABASE IF NOT EXISTS kebell
  DEFAULT CHARACTER SET utf8mb4
  DEFAULT COLLATE utf8mb4_unicode_ci;

USE kebell;

SET NAMES utf8mb4;
SET time_zone = '+07:00';

-- ------------------------------------------------------------
-- categories: kategori APK (Game, Tools, Sosial, dll.)
-- Satu kategori punya banyak APK (relasi 1 ke banyak).
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS categories (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name        VARCHAR(100) NOT NULL,
  slug        VARCHAR(100) NOT NULL,
  icon        VARCHAR(20)  NOT NULL DEFAULT '📦',
  description VARCHAR(255) NOT NULL DEFAULT '',
  sort_order  INT NOT NULL DEFAULT 0,
  is_active   TINYINT(1) NOT NULL DEFAULT 1,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
              ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uk_categories_slug (slug),
  KEY idx_categories_active (is_active, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Kategori APK';

-- ------------------------------------------------------------
-- apps: daftar APK yang bisa diunduh.
-- slug unik dipakai di URL detail (?app=slug) dan sebagai kunci
-- stabil saat export / import. downloads dan views adalah
-- penghitung yang dinaikkan setiap unduhan / kunjungan detail.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS apps (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name         VARCHAR(150) NOT NULL,
  slug         VARCHAR(150) NOT NULL,
  developer    VARCHAR(150) NOT NULL DEFAULT 'Kebell',
  category_id  INT UNSIGNED NOT NULL,
  version      VARCHAR(50)  NOT NULL DEFAULT '1.0.0',
  size_mb      DECIMAL(10,2) NOT NULL DEFAULT 0,
  size_text    VARCHAR(20)  NOT NULL DEFAULT '',
  rating       DECIMAL(3,2) NOT NULL DEFAULT 0,
  rating_count INT UNSIGNED NOT NULL DEFAULT 0,
  downloads    INT UNSIGNED NOT NULL DEFAULT 0,
  views        INT UNSIGNED NOT NULL DEFAULT 0,
  description  TEXT NOT NULL,
  icon         VARCHAR(20)  NOT NULL DEFAULT '📦',
  gradient     VARCHAR(255) NOT NULL DEFAULT 'linear-gradient(135deg,#059669,#22c55e)',
  tags         VARCHAR(255) NOT NULL DEFAULT '',
  min_android  VARCHAR(50)  NOT NULL DEFAULT 'Android 7.0+',
  is_featured  TINYINT(1) NOT NULL DEFAULT 0,
  is_new       TINYINT(1) NOT NULL DEFAULT 0,
  is_hot       TINYINT(1) NOT NULL DEFAULT 0,
  is_active    TINYINT(1) NOT NULL DEFAULT 1,
  updated_at   DATE NOT NULL,
  created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uk_apps_slug (slug),
  KEY idx_apps_category (category_id),
  KEY idx_apps_downloads (downloads),
  KEY idx_apps_views (views),
  KEY idx_apps_rating (rating),
  KEY idx_apps_updated (updated_at),
  KEY idx_apps_active_featured (is_active, is_featured),
  CONSTRAINT fk_apps_category
    FOREIGN KEY (category_id) REFERENCES categories (id)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Daftar APK';

-- ------------------------------------------------------------
-- app_links: link unduh per APK (utama + mirror).
-- Dipisah dari apps agar satu APK bisa punya banyak link
-- dan link bisa diaktifkan / dinonaktifkan tanpa mengubah APK.
-- kind: 'download' (utama) atau 'mirror'.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS app_links (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  app_id     INT UNSIGNED NOT NULL,
  kind       ENUM('download','mirror') NOT NULL DEFAULT 'download',
  label      VARCHAR(100) NOT NULL DEFAULT 'Server Utama',
  url        VARCHAR(500) NOT NULL,
  is_active  TINYINT(1) NOT NULL DEFAULT 1,
  sort_order INT NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uk_app_links_app_kind (app_id, kind),
  KEY idx_app_links_app (app_id, kind, sort_order),
  CONSTRAINT fk_app_links_app
    FOREIGN KEY (app_id) REFERENCES apps (id)
    ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Link unduh utama dan mirror per APK';

-- ------------------------------------------------------------
-- downloads: satu baris per klik unduh (untuk statistik).
-- app_id boleh NULL (unduhan tercatat sebelum APK dihapus).
-- ip_address disimpan ter-hash bila perlu; di sini disimpan
-- apa adanya dan tidak ditampilkan ke publik.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS downloads (
  id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  app_id     INT UNSIGNED NULL,
  link_kind  ENUM('download','mirror') NOT NULL DEFAULT 'download',
  user_agent VARCHAR(255) NULL,
  ip_address VARCHAR(45) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_downloads_app (app_id, created_at),
  KEY idx_downloads_created (created_at),
  CONSTRAINT fk_downloads_app
    FOREIGN KEY (app_id) REFERENCES apps (id)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Riwayat klik unduh (satu baris per klik)';

-- ------------------------------------------------------------
-- views: satu baris per kunjungan halaman detail APK.
-- Dipisah dari downloads agar "Paling Banyak Dikunjungi"
-- dan "Paling Banyak Diunduh" dihitung dari sumber berbeda.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS views (
  id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  app_id     INT UNSIGNED NULL,
  user_agent VARCHAR(255) NULL,
  ip_address VARCHAR(45) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_views_app (app_id, created_at),
  KEY idx_views_created (created_at),
  CONSTRAINT fk_views_app
    FOREIGN KEY (app_id) REFERENCES apps (id)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Riwayat kunjungan detail APK (satu baris per kunjungan)';

-- ------------------------------------------------------------
-- favorites: favorit per pengunjung (diidentifikasi oleh
-- token browser, bukan akun). Unik per (visitor_token, app_id)
-- agar satu pengunjung tidak bisa memfavoritkan dua kali.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS favorites (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  app_id        INT UNSIGNED NOT NULL,
  visitor_token CHAR(64) NOT NULL,
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uk_favorites_visitor_app (visitor_token, app_id),
  KEY idx_favorites_app (app_id),
  CONSTRAINT fk_favorites_app
    FOREIGN KEY (app_id) REFERENCES apps (id)
    ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Favorit pengunjung (tanpa akun)';

-- ------------------------------------------------------------
-- admins: akun admin panel. password_hash berisi hash dari
-- password_hash() PHP (60-255 karakter, bcrypt/argon2), BUKAN
-- password asli. Akun lama dari seed memakai hash SHA-256 (64
-- karakter) dan otomatis dimigrasikan ke password_hash() saat
-- login pertama yang berhasil lewat php/admin-api.php.
-- Ganti password hanya lewat panel admin / installer.
-- failed_attempts + locked_until dipakai untuk lockout
-- 5x gagal selama 5 menit.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS admins (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  username        VARCHAR(100) NOT NULL,
  password_hash   VARCHAR(255) NOT NULL,
  is_active       TINYINT(1) NOT NULL DEFAULT 1,
  failed_attempts INT NOT NULL DEFAULT 0,
  locked_until    TIMESTAMP NULL DEFAULT NULL,
  last_login_at   TIMESTAMP NULL DEFAULT NULL,
  created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
                  ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uk_admins_username (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Akun admin (password_hash(), bukan plaintext)';

-- ------------------------------------------------------------
-- settings: pengaturan situs key-value (nama web, tagline,
-- warna tema, banner pengumuman, dll.). Satu baris per kunci.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS settings (
  `key`       VARCHAR(100) NOT NULL,
  `value`     TEXT NOT NULL,
  updated_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
              ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Pengaturan situs (nama, tagline, tema, banner)';

-- ------------------------------------------------------------
-- activity_logs: jejak aktivitas admin (login, tambah, edit,
-- hapus, import, export, ganti password). Dipakai di panel
-- admin bagian Log Aktivitas.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS activity_logs (
  id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  admin_id   INT UNSIGNED NULL,
  action     VARCHAR(100) NOT NULL,
  detail     VARCHAR(500) NOT NULL DEFAULT '',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_activity_admin (admin_id, created_at),
  KEY idx_activity_created (created_at),
  CONSTRAINT fk_activity_admin
    FOREIGN KEY (admin_id) REFERENCES admins (id)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Log aktivitas admin';

-- ------------------------------------------------------------
-- licenses: kunci lisensi produk (lihat php/license.php).
-- license_key unik: kunci terdaftar KD-XXXX-... atau KD.<payload>.<tanda>
-- (payload JSON base64url, tanda HMAC-SHA256 / Ed25519 dengan
-- public key di config), kunci trial berformat KD-TRIAL-<hex> dan
-- hanya dicek masa berlakunya (tanpa tanda tangan generator).
-- status: trial | pending | active | expired | revoked.
-- last_verified_at: verifikasi terakhir (cache hasil 6 jam ada
-- di settings license_cache_until / license_cache_status).
-- UNIQUE KEY pada license_key membuat INSERT ... ON DUPLICATE KEY
-- UPDATE di installer / php/license.php bekerja sebagai upsert.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS licenses (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  license_key      VARCHAR(500) NOT NULL,
  product_slug     VARCHAR(100) NOT NULL DEFAULT 'kebell-download',
  domain           VARCHAR(255) NOT NULL DEFAULT '',
  expires_at       TIMESTAMP NULL DEFAULT NULL,
  status           VARCHAR(20) NOT NULL DEFAULT 'pending',
  last_verified_at TIMESTAMP NULL DEFAULT NULL,
  created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
                   ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uk_licenses_key (license_key(191)),
  KEY idx_licenses_status (status, expires_at),
  KEY idx_licenses_domain (domain)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Kunci lisensi (trial / resmi, lihat php/license.php)';

-- ------------------------------------------------------------
-- license_verifications: jejak setiap verifikasi lisensi
-- (hash SHA-256 kunci — BUKAN kunci mentah — domain, IP, waktu).
-- Dipakai deteksi anomali di php/license.php: 1 kunci dipakai di
-- lebih dari 3 domain berbeda dalam 24 jam -> lisensi ditangguhkan
-- otomatis. Baris lama boleh dibersihkan berkala (retensi 30 hari).
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS license_verifications (
  id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  license_key_hash CHAR(64) NOT NULL,
  domain           VARCHAR(255) NOT NULL DEFAULT '',
  ip_address       VARCHAR(45) NULL,
  created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_licver_hash (license_key_hash, created_at),
  KEY idx_licver_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Jejak verifikasi lisensi (deteksi anomali multi-domain)';

-- ------------------------------------------------------------
-- announcements: banner pengumuman yang tampil di halaman
-- utama. Hanya satu yang aktif pada satu waktu (is_active=1
-- dengan tanggal terbaru yang dipakai aplikasi).
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS announcements (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  message    VARCHAR(500) NOT NULL,
  is_active  TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_announcements_active (is_active, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Banner pengumuman halaman utama';
