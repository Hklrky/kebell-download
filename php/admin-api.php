<?php
/**
 * Kebell Download — Endpoint admin (JSON, butuh login)
 *   POST php/admin-api.php?action=login    (username, password)
 *   POST php/admin-api.php?action=logout
 *   GET  php/admin-api.php?action=stats
 *   GET  php/admin-api.php?action=logs
 *   POST php/admin-api.php?action=save_app (JSON body, lihat bawah)
 *   POST php/admin-api.php?action=delete_app (id)
 *   POST php/admin-api.php?action=change_password (old, new)
 *   POST php/admin-api.php?action=save_settings (JSON body)
 *   GET  php/admin-api.php?action=export_data (JSON, butuh token export)
 *
 * Mutasi (save_app, delete_app, change_password, save_settings) dan
 * export_data butuh token kapabilitas lisensi (scope admin/export),
 * bukan cuma lisensi valid — lihat php/license.php.
 *   GET  php/admin-api.php?action=daily_stats (7 hari terakhir)
 *   GET  php/admin-api.php?action=license_status (boleh tanpa lisensi valid)
 *   POST php/admin-api.php?action=activate_license (JSON body: license_key)
 *
 * Lisensi (php/license.php): semua aksi di bawah ini DIBLOKIR bila
 * lisensi tidak valid (403), kecuali license_status dan
 * activate_license — supaya admin bisa memperbaiki lisensinya.
 * Situs publik tidak ikut diblokir (hanya banner, lihat license.php).
 *
 * Login memakai session PHP. Akun yang dibuat installer memakai
 * password_hash() PHP; akun lama dari seed (hash SHA-256) tetap bisa
 * login dan otomatis dimigrasikan ke password_hash() saat login
 * pertama yang berhasil. Lockout: 5x gagal = kunci 5 menit.
 * Semua query memakai prepared statement.
 */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/license.php';

$cfg = kebell_config();
session_name($cfg['session_name']);
session_start([
    'cookie_httponly' => true,
    'cookie_samesite' => 'Lax',
    'use_strict_mode' => true,
]);

$action = kebell_clean_text($_GET['action'] ?? ($_POST['action'] ?? ''), 30);
$pdo = kebell_pdo();
if ($pdo === null) {
    kebell_json(['ok' => false, 'error' => 'Database belum dikonfigurasi'], 503);
}

function kebell_admin_log(PDO $pdo, ?int $adminId, string $action, string $detail): void
{
    $stmt = $pdo->prepare('INSERT INTO activity_logs (admin_id, action, detail) VALUES (:a, :act, :d)');
    $stmt->execute([':a' => $adminId, ':act' => $action, ':d' => mb_substr($detail, 0, 500, 'UTF-8')]);
}

/**
 * Pesan error PDO yang ramah, dengan penjelasan khusus HY093
 * (placeholder bernama dipakai dua kali dalam satu statement saat
 * PDO native; perbaikannya pakai VALUES(), bukan placeholder kedua).
 * Lihat juga kb_pdo_error_message() di install/index.php.
 */
function kebell_admin_pdo_message(PDOException $e): string
{
    $msg = $e->getMessage();
    if ($e->getCode() === 'HY093' || stripos($msg, 'HY093') !== false || stripos($msg, 'Invalid parameter number') !== false) {
        return 'SQLSTATE[HY093] Invalid parameter number — sebuah placeholder bernama dipakai dua kali dalam satu statement SQL, dan PDO native menolaknya. Perbaiki dengan pola ON DUPLICATE KEY UPDATE `value` = VALUES(`value`) agar placeholder hanya muncul sekali. Detail: ' . $msg;
    }
    return $msg;
}

function kebell_require_admin(): int
{
    if (empty($_SESSION['admin_id']) || empty($_SESSION['admin_token'])) {
        kebell_json(['ok' => false, 'error' => 'Belum login'], 401);
    }
    return (int)$_SESSION['admin_id'];
}

if ($action === 'login') {
    $username = kebell_clean_text($_POST['username'] ?? '', 100);
    $password = (string)($_POST['password'] ?? '');
    $stmt = $pdo->prepare('SELECT * FROM admins WHERE username = :u AND is_active = 1 LIMIT 1');
    $stmt->execute([':u' => $username]);
    $admin = $stmt->fetch();
    if (!$admin) {
        kebell_json(['ok' => false, 'error' => 'Username atau password salah'], 401);
    }
    if (!empty($admin['locked_until']) && strtotime($admin['locked_until']) > time()) {
        kebell_json(['ok' => false, 'error' => 'Akun terkunci sementara, coba lagi nanti'], 429);
    }
    // Verifikasi ganda: password_hash() (akun dari installer) atau
    // hash SHA-256 lama (akun dari seed). Akun lama yang berhasil login
    // langsung dimigrasikan ke password_hash().
    $stored = (string)$admin['password_hash'];
    $isModern = str_starts_with($stored, '$2y$') || str_starts_with($stored, '$argon2');
    $valid = $isModern
        ? password_verify($password, $stored)
        : hash_equals($stored, hash('sha256', $password));
    if (!$valid) {
        $failed = (int)$admin['failed_attempts'] + 1;
        $lock = $failed >= 5 ? date('Y-m-d H:i:s', time() + 300) : null;
        $upd = $pdo->prepare('UPDATE admins SET failed_attempts = :f, locked_until = :l WHERE id = :id');
        $upd->execute([':f' => $failed, ':l' => $lock, ':id' => $admin['id']]);
        kebell_admin_log($pdo, (int)$admin['id'], 'login_gagal', 'Percobaan ke-' . $failed);
        kebell_json(['ok' => false, 'error' => 'Username atau password salah'], 401);
    }
    if (!$isModern) {
        $pdo->prepare('UPDATE admins SET password_hash = :h WHERE id = :id')
            ->execute([':h' => password_hash($password, PASSWORD_DEFAULT), ':id' => $admin['id']]);
    }
    $pdo->prepare('UPDATE admins SET failed_attempts = 0, locked_until = NULL, last_login_at = NOW() WHERE id = :id')
        ->execute([':id' => $admin['id']]);
    session_regenerate_id(true);
    $_SESSION['admin_id'] = (int)$admin['id'];
    $_SESSION['admin_token'] = bin2hex(random_bytes(32));
    $_SESSION['admin_login_at'] = time();
    kebell_admin_log($pdo, (int)$admin['id'], 'login', 'Login berhasil');
    kebell_json(['ok' => true, 'username' => $admin['username']]);
}

if ($action === 'logout') {
    $adminId = $_SESSION['admin_id'] ?? null;
    if ($adminId) {
        kebell_admin_log($pdo, (int)$adminId, 'logout', 'Logout');
    }
    $_SESSION = [];
    session_destroy();
    kebell_json(['ok' => true]);
}

$adminId = kebell_require_admin();
if (time() - (int)($_SESSION['admin_login_at'] ?? 0) > 1800) {
    $_SESSION = [];
    session_destroy();
    kebell_json(['ok' => false, 'error' => 'Sesi habis (30 menit), login lagi'], 401);
}

// Aksi lisensi: boleh jalan walau lisensi tidak valid, supaya admin
// bisa melihat status dan memperbaiki lisensinya.
if ($action === 'license_status') {
    $c = kebell_license_check($pdo);
    $tok = kebell_license_get_token($pdo);
    $integ = kebell_license_check_integrity($pdo);
    kebell_json(['ok' => true, 'license' => [
        'valid' => $c['valid'], 'status' => $c['status'],
        'key' => kebell_license_mask($c['key']), 'expires_at' => $c['expires_at'], 'reason' => $c['reason'],
        'token' => $tok ? ['valid' => true, 'source' => $tok['source'], 'expires_at' => $tok['expires_at']] : ['valid' => false, 'source' => '', 'expires_at' => null],
        'integrity' => ['status' => $integ['status'], 'checked' => $integ['checked'], 'reason' => $integ['reason']],
        'encoding' => kebell_license_encoding_status(),
    ]]);
}

if ($action === 'activate_license') {
    $input = json_decode(file_get_contents('php://input'), true) ?: [];
    $key = kebell_clean_text($input['license_key'] ?? '', 500);
    $result = kebell_license_activate_online($pdo, $key);
    kebell_admin_log($pdo, $adminId, 'aktivasi_lisensi', $result['ok'] ? 'Lisensi diaktifkan' : 'Aktivasi lisensi gagal');
    kebell_json($result, $result['ok'] ? 200 : 400);
}

// Semua aksi admin lain diblokir bila lisensi tidak valid (403).
kebell_license_require_admin($pdo);

// Mutasi dan export server butuh token kapabilitas (6 jam, dari
// server lisensi atau fallback offline) — bukan cuma lisensi valid.
// Tanpa token: 403, walau sesi admin masih hidup.
if (in_array($action, ['save_app', 'delete_app', 'change_password', 'save_settings', 'export_data'], true)) {
    kebell_license_require_token($pdo, $action === 'export_data' ? 'export' : 'admin');
}

if ($action === 'export_data') {
    $apps = $pdo->query('SELECT * FROM apps ORDER BY id ASC')->fetchAll();
    $categories = $pdo->query('SELECT * FROM categories ORDER BY sort_order ASC')->fetchAll();
    $links = $pdo->query('SELECT * FROM app_links ORDER BY app_id, sort_order ASC')->fetchAll();
    $settings = $pdo->query('SELECT `key`, `value` FROM settings')->fetchAll(PDO::FETCH_KEY_PAIR);
    // URL asli tidak ikut export JSON admin? Ikut — ini endpoint admin
    // (sesi + token), bukan publik. Jangan bagikan file ini ke publik.
    kebell_admin_log($pdo, $adminId, 'export_data', 'Export data server (JSON)');
    kebell_json(['ok' => true, 'exported_at' => date('Y-m-d H:i:s'), 'apps' => $apps, 'categories' => $categories, 'app_links' => $links, 'settings' => $settings]);
}

// Token CSRF untuk php/backup.php (token = token sesi admin).
// Dipakai js/admin.js (tombol Backup Server) — hanya untuk sesi
// admin yang sudah login dan lisensinya valid (gate di atas).
if ($action === 'csrf_token') {
    kebell_json(['ok' => true, 'csrf' => (string)$_SESSION['admin_token']]);
}

if ($action === 'daily_stats') {
    $days = [];
    for ($i = 6; $i >= 0; $i--) {
        $days[] = date('Y-m-d', strtotime("-$i days"));
    }
    $from = $days[0] . ' 00:00:00';
    $dl = $pdo->query("SELECT DATE(created_at) AS d, COUNT(*) AS c FROM downloads WHERE created_at >= '$from' GROUP BY DATE(created_at)")->fetchAll(PDO::FETCH_KEY_PAIR);
    $vw = $pdo->query("SELECT DATE(created_at) AS d, COUNT(*) AS c FROM views WHERE created_at >= '$from' GROUP BY DATE(created_at)")->fetchAll(PDO::FETCH_KEY_PAIR);
    $out = [];
    foreach ($days as $d) {
        $out[] = ['date' => $d, 'downloads' => (int)($dl[$d] ?? 0), 'views' => (int)($vw[$d] ?? 0)];
    }
    kebell_json(['ok' => true, 'days' => $out]);
}

if ($action === 'stats') {
    $totalApps = (int)$pdo->query('SELECT COUNT(*) FROM apps')->fetchColumn();
    $totalDownloads = (int)$pdo->query('SELECT COALESCE(SUM(downloads),0) FROM apps')->fetchColumn();
    $totalViews = (int)$pdo->query('SELECT COALESCE(SUM(views),0) FROM apps')->fetchColumn();
    $top = $pdo->query('SELECT name, slug, downloads, views FROM apps ORDER BY downloads DESC LIMIT 5')->fetchAll();
    $perCat = $pdo->query('SELECT c.name, COUNT(a.id) AS total FROM categories c LEFT JOIN apps a ON a.category_id = c.id GROUP BY c.id ORDER BY c.sort_order')->fetchAll();
    kebell_json(['ok' => true, 'totalApps' => $totalApps, 'totalDownloads' => $totalDownloads, 'totalViews' => $totalViews, 'top' => $top, 'perCategory' => $perCat]);
}

if ($action === 'logs') {
    $rows = $pdo->query('SELECT l.*, a.username FROM activity_logs l LEFT JOIN admins a ON a.id = l.admin_id ORDER BY l.created_at DESC LIMIT 100')->fetchAll();
    kebell_json(['ok' => true, 'logs' => $rows]);
}

if ($action === 'save_app') {
    $input = json_decode(file_get_contents('php://input'), true) ?: [];
    $name = kebell_clean_text($input['name'] ?? '', 150);
    $slug = kebell_clean_text($input['slug'] ?? '', 150);
    if ($name === '' || $slug === '' || !preg_match('/^[a-z0-9-]+$/', $slug)) {
        kebell_json(['ok' => false, 'error' => 'Nama dan slug wajib diisi (slug: huruf kecil, angka, tanda -)'], 400);
    }
    $downloadUrl = kebell_clean_text($input['downloadUrl'] ?? '', 500);
    if ($downloadUrl !== '' && !kebell_valid_url($downloadUrl)) {
        kebell_json(['ok' => false, 'error' => 'Link unduh tidak valid (harus http/https)'], 400);
    }
    $data = [
        ':name' => $name,
        ':slug' => $slug,
        ':developer' => kebell_clean_text($input['developer'] ?? 'Kebell', 150),
        ':category_id' => max(1, (int)($input['category_id'] ?? 1)),
        ':version' => kebell_clean_text($input['version'] ?? '1.0.0', 50),
        ':size_mb' => (float)($input['sizeMB'] ?? 0),
        ':size_text' => kebell_clean_text($input['sizeText'] ?? '', 20),
        ':rating' => min(5, max(0, (float)($input['rating'] ?? 0))),
        ':description' => kebell_clean_text($input['description'] ?? '', 2000),
        ':icon' => kebell_clean_text($input['icon'] ?? '📦', 20),
        ':is_featured' => !empty($input['featured']) ? 1 : 0,
        ':is_new' => !empty($input['isNew']) ? 1 : 0,
        ':is_hot' => !empty($input['isHot']) ? 1 : 0,
        ':is_active' => !empty($input['active']) || !isset($input['active']) ? 1 : 0,
        ':updated_at' => kebell_clean_text($input['updated'] ?? date('Y-m-d'), 10),
    ];
    $id = (int)($input['id'] ?? 0);
    if ($id > 0) {
        $data[':id'] = $id;
        $sql = 'UPDATE apps SET name=:name, slug=:slug, developer=:developer, category_id=:category_id, version=:version, size_mb=:size_mb, size_text=:size_text, rating=:rating, description=:description, icon=:icon, is_featured=:is_featured, is_new=:is_new, is_hot=:is_hot, is_active=:is_active, updated_at=:updated_at WHERE id=:id';
        $pdo->prepare($sql)->execute($data);
        kebell_admin_log($pdo, $adminId, 'edit_app', $name . ' (' . $slug . ')');
    } else {
        $sql = 'INSERT INTO apps (name, slug, developer, category_id, version, size_mb, size_text, rating, description, icon, is_featured, is_new, is_hot, is_active, updated_at) VALUES (:name, :slug, :developer, :category_id, :version, :size_mb, :size_text, :rating, :description, :icon, :is_featured, :is_new, :is_hot, :is_active, :updated_at)';
        $pdo->prepare($sql)->execute($data);
        $id = (int)$pdo->lastInsertId();
        kebell_admin_log($pdo, $adminId, 'tambah_app', $name . ' (' . $slug . ')');
    }
    if ($downloadUrl !== '') {
        try {
            // Pola VALUES(url): placeholder :url hanya muncul sekali.
            // PDO native menolak placeholder yang dipakai dua kali (HY093).
            $pdo->prepare('INSERT INTO app_links (app_id, kind, label, url) VALUES (:app, "download", "Server Utama", :url) ON DUPLICATE KEY UPDATE url = VALUES(url)')
                ->execute([':app' => $id, ':url' => $downloadUrl]);
        } catch (PDOException $e) {
            kebell_json(['ok' => false, 'error' => kebell_admin_pdo_message($e)], 500);
        }
    }
    kebell_json(['ok' => true, 'id' => $id]);
}

if ($action === 'delete_app') {
    $id = (int)($_POST['id'] ?? 0);
    if ($id <= 0) {
        kebell_json(['ok' => false, 'error' => 'ID tidak valid'], 400);
    }
    $pdo->prepare('DELETE FROM apps WHERE id = :id')->execute([':id' => $id]);
    kebell_admin_log($pdo, $adminId, 'hapus_app', 'ID ' . $id);
    kebell_json(['ok' => true]);
}

if ($action === 'change_password') {
    $old = (string)($_POST['old'] ?? '');
    $new = (string)($_POST['new'] ?? '');
    if (strlen($new) < 6 || strlen($new) > 100) {
        kebell_json(['ok' => false, 'error' => 'Password baru minimal 6 karakter'], 400);
    }
    $stmt = $pdo->prepare('SELECT password_hash FROM admins WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $adminId]);
    $row = $stmt->fetch();
    $stored = $row ? (string)$row['password_hash'] : '';
    $isModern = str_starts_with($stored, '$2y$') || str_starts_with($stored, '$argon2');
    $oldOk = $isModern
        ? password_verify($old, $stored)
        : hash_equals($stored, hash('sha256', $old));
    if (!$row || !$oldOk) {
        kebell_json(['ok' => false, 'error' => 'Password lama salah'], 401);
    }
    $pdo->prepare('UPDATE admins SET password_hash = :h WHERE id = :id')
        ->execute([':h' => password_hash($new, PASSWORD_DEFAULT), ':id' => $adminId]);
    kebell_admin_log($pdo, $adminId, 'ganti_password', 'Password admin diubah');
    kebell_json(['ok' => true]);
}

if ($action === 'save_settings') {
    $input = json_decode(file_get_contents('php://input'), true) ?: [];
    $allowed = ['site_name', 'site_tagline', 'theme_accent', 'theme_accent2'];
    try {
        // Pola VALUES(`value`): placeholder :v hanya muncul sekali (HY093).
        $stmt = $pdo->prepare('INSERT INTO settings (`key`, `value`) VALUES (:k, :v) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)');
        foreach ($allowed as $key) {
            if (isset($input[$key])) {
                $stmt->execute([':k' => $key, ':v' => kebell_clean_text((string)$input[$key], 200)]);
            }
        }
    } catch (PDOException $e) {
        kebell_json(['ok' => false, 'error' => kebell_admin_pdo_message($e)], 500);
    }
    if (isset($input['announcement'])) {
        $pdo->prepare('INSERT INTO announcements (message, is_active) VALUES (:m, 1)')
            ->execute([':m' => kebell_clean_text((string)$input['announcement'], 500)]);
    }
    kebell_admin_log($pdo, $adminId, 'pengaturan', 'Pengaturan situs diubah');
    kebell_json(['ok' => true]);
}

kebell_json(['ok' => false, 'error' => 'Aksi tidak dikenal'], 400);
