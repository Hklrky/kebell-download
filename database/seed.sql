-- ============================================================
-- Kebell Download — Data awal (seed)
-- Cocok untuk MySQL (setelah schema.sql) MAUPUN SQLite
-- (setelah schema.sqlite.sql). Jalankan SEKALI pada database
-- kosong. Berisi data yang sama dengan data/apps.json.
--
-- MySQL:   mysql -u root -p kebell < schema.sql
--          mysql -u root -p kebell < seed.sql
-- SQLite:  sqlite3 kebell.db < schema.sqlite.sql
--          sqlite3 kebell.db < seed.sql
--
-- Admin default: username `admin`, password `admin123`.
-- Yang disimpan HANYA hash SHA-256 dari "admin123":
-- 240be518fabd2724ddb6f04eeb1da5967448d7e831c08c8fa822809f74c720a9
-- Segera ganti password lewat panel admin setelah login pertama.
-- ============================================================

-- Kategori (id 1-8, urutan sama dengan data/apps.json)
INSERT INTO categories (id, name, slug, icon, description, sort_order, is_active) VALUES
(1, 'Game', 'game', '🎮', 'Game seru untuk semua umur', 1, 1),
(2, 'Tools', 'tools', '🛠️', 'Alat bantu harian yang praktis', 2, 1),
(3, 'Sosial', 'sosial', '💬', 'Chat dan media sosial', 3, 1),
(4, 'Musik', 'musik', '🎵', 'Pemutar dan pengunduh musik', 4, 1),
(5, 'Foto', 'foto', '📷', 'Kamera dan editor foto', 5, 1),
(6, 'Edukasi', 'edukasi', '📚', 'Belajar di mana saja', 6, 1),
(7, 'Video', 'video', '🎬', 'Pemutar dan editor video', 7, 1),
(8, 'Produktivitas', 'produktivitas', '✅', 'Catatan, tugas, dan kerja', 8, 1);

-- APK (12 contoh, sama dengan data/apps.json)
INSERT INTO apps (id, name, slug, developer, category_id, version, size_mb, size_text, rating, rating_count, downloads, views, description, icon, gradient, tags, min_android, is_featured, is_new, is_hot, is_active, updated_at) VALUES
(1, 'Shadow Battle Arena', 'shadow-battle-arena', 'Kebell Studio', 1, '2.4.1', 486, '486 MB', 4.8, 12840, 1845200, 3420100, 'Game pertarungan arena 3 lawan 3 dengan grafis memukau, puluhan hero, dan mode ranked. Main bareng teman, naik peringkat, dan buka skin langka setiap musim.', '⚔️', 'linear-gradient(135deg,#7c3aed,#db2777)', 'aksi,online,3v3', 'Android 8.0+', 1, 0, 1, 1, '2026-11-28'),
(2, 'Racing Turbo 3D', 'racing-turbo-3d', 'Kebell Studio', 1, '1.9.0', 312, '312 MB', 4.6, 8920, 1230400, 1987000, 'Balapan arcade 3D dengan 40 mobil, trek kota, pantai, dan gunung. Mode karier, balapan harian, dan turnamen mingguan dengan hadiah koin.', '🏎️', 'linear-gradient(135deg,#dc2626,#f97316)', 'balapan,offline,arcade', 'Android 8.0+', 1, 0, 1, 1, '2026-11-20'),
(3, 'Kebell Launcher Pro', 'kebell-launcher-pro', 'Kebell Labs', 2, '3.2.0', 28, '28 MB', 4.7, 5410, 876300, 1450200, 'Launcher ringan dan cepat: tema, ikon pack, laci aplikasi, gestur, dan widget cuaca. Hemat baterai dan RAM, cocok untuk HP lama.', '🚀', 'linear-gradient(135deg,#059669,#22c55e)', 'launcher,tema,ringan', 'Android 7.0+', 1, 1, 0, 1, '2026-12-01'),
(4, 'File Manager Kebell', 'file-manager-kebell', 'Kebell Labs', 2, '1.5.2', 19, '19 MB', 4.5, 3210, 642800, 980400, 'Kelola file, foto, dan video dengan mudah. Ada pembersih sampah, kompres file, enkripsi folder, dan akses penyimpanan cloud.', '📁', 'linear-gradient(135deg,#0284c7,#38bdf8)', 'file,pembersih,cloud', 'Android 7.0+', 0, 0, 0, 1, '2026-10-15'),
(5, 'Kalkulator Pintar', 'kalkulator-pintar', 'Kebell Labs', 2, '4.0.3', 12, '12 MB', 4.4, 1980, 412500, 620300, 'Kalkulator lengkap: standar, ilmiah, konversi mata uang, satuan, dan riwayat hitung. Tampilan besar dan mudah dibaca.', '🧮', 'linear-gradient(135deg,#4f46e5,#8b5cf6)', 'hitung,konversi,offline', 'Android 6.0+', 0, 0, 0, 1, '2026-09-30'),
(6, 'ChatKita', 'chatkita', 'Kebell Social', 3, '5.1.0', 96, '96 MB', 4.6, 15400, 2100300, 4210500, 'Chat cepat, grup, panggilan suara dan video, stiker lokal, dan status harian. Pesan terenkripsi dan hemat kuota.', '💬', 'linear-gradient(135deg,#0891b2,#22d3ee)', 'chat,video call,grup', 'Android 8.0+', 1, 0, 1, 1, '2026-11-25'),
(7, 'MusikKu Player', 'musikku-player', 'Kebell Media', 4, '2.8.4', 54, '54 MB', 4.7, 9870, 1540200, 2760400, 'Pemutar musik offline dengan equalizer, lirik, playlist pintar, dan mode tidur. Mendukung MP3, FLAC, dan WAV.', '🎵', 'linear-gradient(135deg,#be185d,#f472b6)', 'musik,offline,equalizer', 'Android 7.0+', 0, 0, 0, 1, '2026-11-18'),
(8, 'FotoKu Editor Pro', 'fotoku-editor-pro', 'Kebell Media', 5, '3.6.2', 142, '142 MB', 4.8, 11230, 1320800, 2310600, 'Editor foto lengkap: filter, hapus latar, retouch, teks, stiker, dan kolase. Hasil HD siap dibagikan ke media sosial.', '📷', 'linear-gradient(135deg,#ea580c,#facc15)', 'editor,filter,kolase', 'Android 8.0+', 1, 1, 1, 1, '2026-12-02'),
(9, 'Kamera HD Pro', 'kamera-hd-pro', 'Kebell Media', 5, '1.4.0', 68, '68 MB', 4.3, 2450, 389400, 540200, 'Kamera manual dengan kontrol ISO, fokus, dan mode malam. Foto jernih walau cahaya minim, plus mode potret dan panorama.', '📸', 'linear-gradient(135deg,#0f766e,#2dd4bf)', 'kamera,manual,malam', 'Android 8.0+', 0, 0, 0, 1, '2026-08-22'),
(10, 'BelajarKu', 'belajarku', 'Kebell Edu', 6, '2.2.5', 87, '87 MB', 4.9, 7630, 987600, 1670800, 'Belajar matematika, bahasa Inggris, dan sains lewat video, kuis, dan latihan soal. Ada mode offline dan laporan untuk orang tua.', '📚', 'linear-gradient(135deg,#1d4ed8,#60a5fa)', 'belajar,kuis,anak', 'Android 7.0+', 1, 0, 0, 1, '2026-11-10'),
(11, 'VideoMax Player', 'videomax-player', 'Kebell Media', 7, '4.3.1', 73, '73 MB', 4.5, 6890, 1105400, 1890300, 'Pemutar video semua format dengan subtitle, kontrol gestur, dan mode PiP. Putar video 4K dengan lancar tanpa lag.', '🎬', 'linear-gradient(135deg,#7e22ce,#c084fc)', 'video,4k,subtitle', 'Android 8.0+', 0, 0, 0, 1, '2026-10-28'),
(12, 'CatatanKu Pro', 'catatanku-pro', 'Kebell Labs', 8, '2.0.0', 24, '24 MB', 4.6, 4120, 723900, 1040500, 'Catatan, daftar tugas, pengingat, dan checklist dalam satu aplikasi. Sinkron antar perangkat dan ekspor ke PDF.', '📝', 'linear-gradient(135deg,#365314,#84cc16)', 'catatan,tugas,pengingat', 'Android 7.0+', 0, 1, 0, 1, '2026-11-05');

-- Link unduh utama + mirror per APK (downloadUrl + mirrorUrl di apps.json)
INSERT INTO app_links (app_id, kind, label, url, is_active, sort_order) VALUES
(1, 'download', 'Server Utama', 'https://example.com/download/shadow-battle-arena', 1, 1),
(1, 'mirror', 'Mirror 1', 'https://example.com/mirror/shadow-battle-arena', 1, 2),
(2, 'download', 'Server Utama', 'https://example.com/download/racing-turbo-3d', 1, 1),
(2, 'mirror', 'Mirror 1', 'https://example.com/mirror/racing-turbo-3d', 1, 2),
(3, 'download', 'Server Utama', 'https://example.com/download/kebell-launcher-pro', 1, 1),
(3, 'mirror', 'Mirror 1', 'https://example.com/mirror/kebell-launcher-pro', 1, 2),
(4, 'download', 'Server Utama', 'https://example.com/download/file-manager-kebell', 1, 1),
(4, 'mirror', 'Mirror 1', 'https://example.com/mirror/file-manager-kebell', 1, 2),
(5, 'download', 'Server Utama', 'https://example.com/download/kalkulator-pintar', 1, 1),
(5, 'mirror', 'Mirror 1', 'https://example.com/mirror/kalkulator-pintar', 1, 2),
(6, 'download', 'Server Utama', 'https://example.com/download/chatkita', 1, 1),
(6, 'mirror', 'Mirror 1', 'https://example.com/mirror/chatkita', 1, 2),
(7, 'download', 'Server Utama', 'https://example.com/download/musikku-player', 1, 1),
(7, 'mirror', 'Mirror 1', 'https://example.com/mirror/musikku-player', 1, 2),
(8, 'download', 'Server Utama', 'https://example.com/download/fotoku-editor-pro', 1, 1),
(8, 'mirror', 'Mirror 1', 'https://example.com/mirror/fotoku-editor-pro', 1, 2),
(9, 'download', 'Server Utama', 'https://example.com/download/kamera-hd-pro', 1, 1),
(9, 'mirror', 'Mirror 1', 'https://example.com/mirror/kamera-hd-pro', 1, 2),
(10, 'download', 'Server Utama', 'https://example.com/download/belajarku', 1, 1),
(10, 'mirror', 'Mirror 1', 'https://example.com/mirror/belajarku', 1, 2),
(11, 'download', 'Server Utama', 'https://example.com/download/videomax-player', 1, 1),
(11, 'mirror', 'Mirror 1', 'https://example.com/mirror/videomax-player', 1, 2),
(12, 'download', 'Server Utama', 'https://example.com/download/catatanku-pro', 1, 1),
(12, 'mirror', 'Mirror 1', 'https://example.com/mirror/catatanku-pro', 1, 2);

-- Admin default (username admin / password admin123).
-- Yang disimpan HANYA hash SHA-256 lama dari "admin123" (kompatibel
-- dengan seed lama). Akun ini otomatis dimigrasikan ke
-- password_hash() PHP saat login pertama lewat php/admin-api.php.
-- Bila instalasi memakai wizard, admin dibuat di langkah 4 dengan
-- password_hash() dan baris ini diperbarui, bukan diduplikasi.
INSERT INTO admins (id, username, password_hash, is_active, failed_attempts) VALUES
(1, 'admin', '240be518fabd2724ddb6f04eeb1da5967448d7e831c08c8fa822809f74c720a9', 1, 0);

-- Pengaturan awal (sama dengan data/apps.json -> site)
INSERT INTO settings (`key`, `value`) VALUES
('site_name', 'Kebell Download'),
('site_tagline', 'Download APK Aman, Cepat, dan Gratis'),
('theme_accent', '#22c55e'),
('theme_accent2', '#a3e635');

-- Pengumuman awal
INSERT INTO announcements (message, is_active) VALUES
('Selamat datang di Kebell Download — semua APK sudah dicek manual sebelum tampil di sini.', 1);

-- Log awal
INSERT INTO activity_logs (admin_id, action, detail) VALUES
(1, 'seed', 'Data awal 12 APK dan 8 kategori dimuat dari seed.sql');

-- Lisensi trial awal (14 hari sejak seed dimuat).
-- Kunci trial dibuat lokal, tanpa tanda tangan generator: hanya masa
-- berlaku yang diperiksa php/license.php. expires_at NULL di sini
-- karena seed.sql dipakai MySQL MAUPUN SQLite (fungsi tanggalnya
-- beda): php/license.php menghitung trial tanpa expires_at sebagai
-- created_at + 14 hari. Ganti dengan kunci resmi ber-ID KD.
-- lewat installer langkah 5 atau panel admin sebelum habis.
-- Domain kosong = berlaku untuk domain apa pun selama trial.
INSERT INTO licenses (license_key, product_slug, domain, expires_at, status, last_verified_at) VALUES
('KD-TRIAL-SEED000000000000', 'kebell-download', '', NULL, 'trial', NULL);
INSERT INTO settings (`key`, `value`) VALUES
('license_key', 'KD-TRIAL-SEED000000000000'),
('license_status', 'trial'),
('license_generator_url', '');
