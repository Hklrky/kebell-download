-- ============================================================
-- Kebell Download — Skema SQLite (setara schema.sql MySQL)
-- Cara pakai:  sqlite3 kebell.db < schema.sqlite.sql
--              sqlite3 kebell.db < seed.sql
--              sqlite3 kebell.db "SELECT COUNT(*) FROM apps;"
-- Tanpa ENGINE, tanpa utf8mb4 (SQLite selalu UTF-8).
-- Foreign key aktif: jalankan PRAGMA foreign_keys = ON;
-- Versi: 1.0 — 2026-12-04
-- ============================================================

PRAGMA foreign_keys = ON;
PRAGMA journal_mode = WAL;

-- categories: kategori APK (Game, Tools, Sosial, dll.)
CREATE TABLE IF NOT EXISTS categories (
  id          INTEGER PRIMARY KEY AUTOINCREMENT,
  name        TEXT NOT NULL,
  slug        TEXT NOT NULL UNIQUE,
  icon        TEXT NOT NULL DEFAULT '📦',
  description TEXT NOT NULL DEFAULT '',
  sort_order  INTEGER NOT NULL DEFAULT 0,
  is_active   INTEGER NOT NULL DEFAULT 1,
  created_at  TEXT NOT NULL DEFAULT (datetime('now')),
  updated_at  TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX IF NOT EXISTS idx_categories_active ON categories (is_active, sort_order);

-- apps: daftar APK yang bisa diunduh.
CREATE TABLE IF NOT EXISTS apps (
  id           INTEGER PRIMARY KEY AUTOINCREMENT,
  name         TEXT NOT NULL,
  slug         TEXT NOT NULL UNIQUE,
  developer    TEXT NOT NULL DEFAULT 'Kebell',
  category_id  INTEGER NOT NULL,
  version      TEXT NOT NULL DEFAULT '1.0.0',
  size_mb      REAL NOT NULL DEFAULT 0,
  size_text    TEXT NOT NULL DEFAULT '',
  rating       REAL NOT NULL DEFAULT 0,
  rating_count INTEGER NOT NULL DEFAULT 0,
  downloads    INTEGER NOT NULL DEFAULT 0,
  views        INTEGER NOT NULL DEFAULT 0,
  description  TEXT NOT NULL,
  icon         TEXT NOT NULL DEFAULT '📦',
  gradient     TEXT NOT NULL DEFAULT 'linear-gradient(135deg,#059669,#22c55e)',
  tags         TEXT NOT NULL DEFAULT '',
  min_android  TEXT NOT NULL DEFAULT 'Android 7.0+',
  is_featured  INTEGER NOT NULL DEFAULT 0,
  is_new       INTEGER NOT NULL DEFAULT 0,
  is_hot       INTEGER NOT NULL DEFAULT 0,
  is_active    INTEGER NOT NULL DEFAULT 1,
  updated_at   TEXT NOT NULL,
  created_at   TEXT NOT NULL DEFAULT (datetime('now')),
  FOREIGN KEY (category_id) REFERENCES categories (id)
    ON UPDATE CASCADE ON DELETE RESTRICT
);
CREATE INDEX IF NOT EXISTS idx_apps_category ON apps (category_id);
CREATE INDEX IF NOT EXISTS idx_apps_downloads ON apps (downloads);
CREATE INDEX IF NOT EXISTS idx_apps_views ON apps (views);
CREATE INDEX IF NOT EXISTS idx_apps_rating ON apps (rating);
CREATE INDEX IF NOT EXISTS idx_apps_updated ON apps (updated_at);
CREATE INDEX IF NOT EXISTS idx_apps_active_featured ON apps (is_active, is_featured);

-- app_links: link unduh utama + mirror per APK.
CREATE TABLE IF NOT EXISTS app_links (
  id         INTEGER PRIMARY KEY AUTOINCREMENT,
  app_id     INTEGER NOT NULL,
  kind       TEXT NOT NULL DEFAULT 'download' CHECK (kind IN ('download','mirror')),
  label      TEXT NOT NULL DEFAULT 'Server Utama',
  url        TEXT NOT NULL,
  is_active  INTEGER NOT NULL DEFAULT 1,
  sort_order INTEGER NOT NULL DEFAULT 0,
  created_at TEXT NOT NULL DEFAULT (datetime('now')),
  FOREIGN KEY (app_id) REFERENCES apps (id)
    ON UPDATE CASCADE ON DELETE CASCADE
);
CREATE UNIQUE INDEX IF NOT EXISTS uk_app_links_app_kind ON app_links (app_id, kind);
CREATE INDEX IF NOT EXISTS idx_app_links_app ON app_links (app_id, kind, sort_order);

-- downloads: satu baris per klik unduh.
CREATE TABLE IF NOT EXISTS downloads (
  id         INTEGER PRIMARY KEY AUTOINCREMENT,
  app_id     INTEGER,
  link_kind  TEXT NOT NULL DEFAULT 'download' CHECK (link_kind IN ('download','mirror')),
  user_agent TEXT,
  ip_address TEXT,
  created_at TEXT NOT NULL DEFAULT (datetime('now')),
  FOREIGN KEY (app_id) REFERENCES apps (id)
    ON UPDATE CASCADE ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS idx_downloads_app ON downloads (app_id, created_at);
CREATE INDEX IF NOT EXISTS idx_downloads_created ON downloads (created_at);

-- views: satu baris per kunjungan detail APK.
CREATE TABLE IF NOT EXISTS views (
  id         INTEGER PRIMARY KEY AUTOINCREMENT,
  app_id     INTEGER,
  user_agent TEXT,
  ip_address TEXT,
  created_at TEXT NOT NULL DEFAULT (datetime('now')),
  FOREIGN KEY (app_id) REFERENCES apps (id)
    ON UPDATE CASCADE ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS idx_views_app ON views (app_id, created_at);
CREATE INDEX IF NOT EXISTS idx_views_created ON views (created_at);

-- favorites: favorit per pengunjung (token browser, tanpa akun).
CREATE TABLE IF NOT EXISTS favorites (
  id            INTEGER PRIMARY KEY AUTOINCREMENT,
  app_id        INTEGER NOT NULL,
  visitor_token TEXT NOT NULL,
  created_at    TEXT NOT NULL DEFAULT (datetime('now')),
  UNIQUE (visitor_token, app_id),
  FOREIGN KEY (app_id) REFERENCES apps (id)
    ON UPDATE CASCADE ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_favorites_app ON favorites (app_id);

-- admins: akun admin, password_hash = password_hash() PHP (atau hash
-- SHA-256 lama dari seed, otomatis dimigrasikan saat login pertama).
CREATE TABLE IF NOT EXISTS admins (
  id              INTEGER PRIMARY KEY AUTOINCREMENT,
  username        TEXT NOT NULL UNIQUE,
  password_hash   TEXT NOT NULL,
  is_active       INTEGER NOT NULL DEFAULT 1,
  failed_attempts INTEGER NOT NULL DEFAULT 0,
  locked_until    TEXT,
  last_login_at   TEXT,
  created_at      TEXT NOT NULL DEFAULT (datetime('now')),
  updated_at      TEXT NOT NULL DEFAULT (datetime('now'))
);

-- settings: pengaturan situs key-value.
CREATE TABLE IF NOT EXISTS settings (
  key        TEXT PRIMARY KEY,
  value      TEXT NOT NULL,
  updated_at TEXT NOT NULL DEFAULT (datetime('now'))
);

-- activity_logs: jejak aktivitas admin.
CREATE TABLE IF NOT EXISTS activity_logs (
  id         INTEGER PRIMARY KEY AUTOINCREMENT,
  admin_id   INTEGER,
  action     TEXT NOT NULL,
  detail     TEXT NOT NULL DEFAULT '',
  created_at TEXT NOT NULL DEFAULT (datetime('now')),
  FOREIGN KEY (admin_id) REFERENCES admins (id)
    ON UPDATE CASCADE ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS idx_activity_admin ON activity_logs (admin_id, created_at);
CREATE INDEX IF NOT EXISTS idx_activity_created ON activity_logs (created_at);

-- license_verifications: jejak verifikasi lisensi (hash kunci,
-- domain, IP, waktu) untuk deteksi anomali multi-domain.
CREATE TABLE IF NOT EXISTS license_verifications (
  id               INTEGER PRIMARY KEY AUTOINCREMENT,
  license_key_hash TEXT NOT NULL,
  domain           TEXT NOT NULL DEFAULT '',
  ip_address       TEXT,
  created_at       TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX IF NOT EXISTS idx_licver_hash ON license_verifications (license_key_hash, created_at);
CREATE INDEX IF NOT EXISTS idx_licver_created ON license_verifications (created_at);

-- announcements: banner pengumuman halaman utama.
CREATE TABLE IF NOT EXISTS announcements (
  id         INTEGER PRIMARY KEY AUTOINCREMENT,
  message    TEXT NOT NULL,
  is_active  INTEGER NOT NULL DEFAULT 0,
  created_at TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX IF NOT EXISTS idx_announcements_active ON announcements (is_active, created_at);

-- licenses: kunci lisensi produk (lihat php/license.php).
-- Kunci resmi: KB1.<payload>.<tanda> (tanda HMAC-SHA256 / Ed25519).
-- Kunci trial: TRIAL-<hex>, hanya dicek masa berlakunya.
CREATE TABLE IF NOT EXISTS licenses (
  id               INTEGER PRIMARY KEY AUTOINCREMENT,
  license_key      TEXT NOT NULL UNIQUE,
  product_slug     TEXT NOT NULL DEFAULT 'kebell-download',
  domain           TEXT NOT NULL DEFAULT '',
  expires_at       TEXT,
  status           TEXT NOT NULL DEFAULT 'pending',
  last_verified_at TEXT,
  created_at       TEXT NOT NULL DEFAULT (datetime('now')),
  updated_at       TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX IF NOT EXISTS idx_licenses_status ON licenses (status, expires_at);
CREATE INDEX IF NOT EXISTS idx_licenses_domain ON licenses (domain);
