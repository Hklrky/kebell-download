<?php
/**
 * Kebell Download — Installer pertama kali (wizard 7 langkah)
 *
 * Letak: public_html/install/index.php
 * Buka: https://domain-kamu/install/
 *
 * Alur: 1 Syarat -> 2 Koneksi database -> 3 Import database ->
 * 4 Buat admin -> 5 Lisensi (opsional, trial 14 hari) ->
 * 6 Pengaturan situs -> 7 Selesai (kunci installer).
 *
 * Keamanan:
 * - Installer mati total bila sudah terinstal (install.lock ADA atau
 *   php/config.php berisi 'installed' => true). Setelah selesai,
 *   install/.htaccess ditulis ulang menjadi "Require all denied"
 *   dan install.lock dibuat. Hapus folder install/ untuk hasil
 *   paling aman.
 * - CSRF token per sesi, diganti tiap langkah.
 * - Semua input disanitasi; password tidak pernah ditulis ke log
 *   atau ditampilkan di halaman hasil.
 * - Tes koneksi dibatasi: maks 10 percobaan per 10 menit per sesi.
 * - Import SQL hanya mengizinkan CREATE / INSERT / ALTER / SET / USE.
 *   DROP DATABASE, GRANT, DELETE, TRUNCATE, dan perintah berbahaya
 *   lain ditolak sebelum dieksekusi.
 * - Password admin disimpan dengan password_hash() PHP,
 *   bukan plaintext dan bukan hash mentah.
 * - Kredensial database ditulis ke php/config.php (0600 bila bisa),
 *   tidak pernah ke file log atau ke halaman hasil.
 */
declare(strict_types=1);

$KB_ROOT = dirname(__DIR__);
$KB_INSTALL_DIR = __DIR__;

session_name('KEBELL_INSTALL');
session_start([
    'cookie_httponly' => true,
    'cookie_samesite' => 'Lax',
    'use_strict_mode' => true,
]);

// ---------------------------------------------------------------- helpers
function kb_esc($v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function kb_clean($v, int $max = 200): string
{
    $v = is_string($v) ? trim($v) : '';
    $v = strip_tags($v);
    return mb_substr($v, 0, $max, 'UTF-8');
}

function kb_is_installed(): bool
{
    global $KB_ROOT;
    if (is_file($KB_ROOT . '/install.lock')) {
        return true;
    }
    $cfgFile = $KB_ROOT . '/php/config.php';
    if (is_file($cfgFile)) {
        // config.php mendefinisikan kebell_config(); jangan include dua kali.
        if (!function_exists('kebell_config')) {
            require_once $cfgFile;
        }
        if (function_exists('kebell_config')) {
            $cfg = kebell_config();
            if (!empty($cfg['installed'])) {
                return true;
            }
        }
    }
    return false;
}

function kb_csrf_token(): string
{
    if (empty($_SESSION['kb_install']['csrf'])) {
        $_SESSION['kb_install']['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['kb_install']['csrf'];
}

function kb_csrf_check(?string $token): bool
{
    $expect = $_SESSION['kb_install']['csrf'] ?? '';
    return $token !== null && $expect !== '' && hash_equals($expect, $token);
}

function kb_rotate_csrf(): void
{
    $_SESSION['kb_install']['csrf'] = bin2hex(random_bytes(32));
}

function kb_pdo_connect(array $db, bool $withDb = true): PDO
{
    $dsn = 'mysql:host=' . $db['host'] . ';port=' . (int)$db['port'] . ';charset=utf8mb4';
    if ($withDb) {
        $dsn .= ';dbname=' . $db['name'];
    }
    return new PDO($dsn, $db['user'], $db['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
}

function kb_valid_db_name(string $name): bool
{
    return (bool)preg_match('/^[A-Za-z0-9_]{1,64}$/', $name);
}

/**
 * Pesan error PDO yang ramah, dengan penjelasan khusus untuk HY093.
 * HY093 ("Invalid parameter number") muncul bila satu placeholder
 * bernama dipakai dua kali dalam satu statement saat PDO berjalan
 * native (ATTR_EMULATE_PREPARES=false) — contoh yang dulu ada di
 * langkah 4/5 dan php/admin-api.php:
 *   ... ON DUPLICATE KEY UPDATE `value` = :v   // :v dipakai 2x -> HY093
 * Perbaikannya (sudah diterapkan di semua tempat): pakai VALUES():
 *   ... ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)
 * sehingga placeholder hanya muncul sekali. Bila pesan ini masih
 * muncul, ada placeholder duplikat lain yang belum diperbaiki.
 */
function kb_pdo_error_message(PDOException $e): string
{
    $msg = $e->getMessage();
    if ($e->getCode() === 'HY093' || stripos($msg, 'HY093') !== false || stripos($msg, 'Invalid parameter number') !== false) {
        return 'SQLSTATE[HY093] Invalid parameter number — sebuah placeholder bernama dipakai dua kali dalam satu statement SQL, dan PDO native menolaknya. Penyebab umum: "ON DUPLICATE KEY UPDATE `value` = :v" (placeholder :v dipakai dua kali). Perbaikannya: ganti dengan "ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)" agar placeholder hanya muncul sekali. Detail teknis: ' . $msg;
    }
    return $msg;
}

function kb_valid_host(string $host): bool
{
    if ($host === 'localhost' || $host === '127.0.0.1' || $host === '::1') {
        return true;
    }
    return (bool)preg_match('/^[A-Za-z0-9]([A-Za-z0-9.-]{0,253}[A-Za-z0-9])?$/', $host);
}

/** Bagi file SQL menjadi pernyataan, hormati string, backtick, dan komentar. */
function kb_split_sql(string $sql): array
{
    $out = [];
    $buf = '';
    $len = strlen($sql);
    $inSingle = false;
    $inDouble = false;
    $inBacktick = false;
    $inLineComment = false;
    $inBlockComment = false;
    for ($i = 0; $i < $len; $i++) {
        $ch = $sql[$i];
        $next = ($i + 1 < $len) ? $sql[$i + 1] : '';
        if ($inLineComment) {
            if ($ch === "\n") {
                $inLineComment = false;
            }
            continue;
        }
        if ($inBlockComment) {
            if ($ch === '*' && $next === '/') {
                $inBlockComment = false;
                $i++;
            }
            continue;
        }
        if (!$inSingle && !$inDouble && !$inBacktick) {
            if ($ch === '-' && $next === '-' && ($i + 2 >= $len || $sql[$i + 2] === ' ' || $sql[$i + 2] === "\t" || $sql[$i + 2] === "\n")) {
                $inLineComment = true;
                continue;
            }
            if ($ch === '#') {
                $inLineComment = true;
                continue;
            }
            if ($ch === '/' && $next === '*') {
                $inBlockComment = true;
                $i++;
                continue;
            }
        }
        if ($ch === "'" && !$inDouble && !$inBacktick) {
            $prev = ($i > 0) ? $sql[$i - 1] : '';
            if ($prev !== '\\') {
                $inSingle = !$inSingle;
            }
        } elseif ($ch === '"' && !$inSingle && !$inBacktick) {
            $prev = ($i > 0) ? $sql[$i - 1] : '';
            if ($prev !== '\\') {
                $inDouble = !$inDouble;
            }
        } elseif ($ch === '`' && !$inSingle && !$inDouble) {
            $inBacktick = !$inBacktick;
        }
        if ($ch === ';' && !$inSingle && !$inDouble && !$inBacktick) {
            $stmt = trim($buf);
            if ($stmt !== '') {
                $out[] = $stmt;
            }
            $buf = '';
            continue;
        }
        $buf .= $ch;
    }
    $stmt = trim($buf);
    if ($stmt !== '') {
        $out[] = $stmt;
    }
    return $out;
}

/** Hanya CREATE / INSERT / ALTER / SET / USE yang boleh dieksekusi. */
function kb_sql_allowed(string $stmt): bool
{
    $s = ltrim($stmt);
    if (!preg_match('/^(CREATE|INSERT|ALTER|SET|USE)\b/i', $s)) {
        return false;
    }
    $bad = '/\b(DROP\s+DATABASE|DROP\s+SCHEMA|GRANT|REVOKE|FLUSH|SHUTDOWN|TRUNCATE|DELETE\s+FROM|INTO\s+OUTFILE|LOAD_FILE|LOAD\s+DATA|CALL\s|EXEC\s|SYSTEM\s)\b/i';
    if (preg_match($bad, $s)) {
        return false;
    }
    return true;
}

/**
 * Import string SQL ke database terpilih.
 * Menghapus CREATE DATABASE / USE dari file (database sudah dibuat
 * di cPanel dan sudah dipilih di langkah 2), lalu memakai database itu.
 * Mengembalikan laporan: tabel dibuat, baris disisipkan per tabel, error.
 */
function kb_import_sql(PDO $pdo, string $sql, string $dbName, array &$report): bool
{
    $report = ['tables' => 0, 'rows' => 0, 'per_table' => [], 'errors' => [], 'statements' => 0];
    // Buang CREATE DATABASE ...; dan USE ...; dari file, pakai database terpilih.
    $sql = preg_replace('/CREATE\s+DATABASE[^;]*;/i', '', $sql);
    $sql = preg_replace('/^\s*USE\s+[^;]+;/mi', '', $sql);
    $pdo->exec('USE `' . str_replace('`', '', $dbName) . '`');
    $statements = kb_split_sql($sql);
    foreach ($statements as $stmt) {
        if (!kb_sql_allowed($stmt)) {
            $report['errors'][] = 'Pernyataan ditolak (tidak diizinkan): ' . mb_substr($stmt, 0, 80, 'UTF-8') . '...';
            continue;
        }
        try {
            $pdo->exec($stmt);
            $report['statements']++;
            if (preg_match('/^CREATE\s+TABLE/i', $stmt)) {
                $report['tables']++;
            }
            if (preg_match('/^INSERT\s+INTO\s+`?([A-Za-z0-9_]+)`?/i', $stmt, $m)) {
                $table = $m[1];
                // Hitung baris dari jumlah kelompok nilai "(...)" setelah VALUES.
                $pos = stripos($stmt, 'VALUES');
                $n = 1;
                if ($pos !== false) {
                    $tail = substr($stmt, $pos + 6);
                    $n = max(1, substr_count($tail, '),') + (strpos($tail, ')') !== false ? 1 : 0));
                    // Koreksi kasar: hitung "(" di awal tiap kelompok nilai.
                    if (preg_match_all('/\)\s*,\s*\(/', $tail, $mm)) {
                        $n = count($mm[0]) + 1;
                    }
                }
                $report['rows'] += $n;
                $report['per_table'][$table] = ($report['per_table'][$table] ?? 0) + $n;
            }
        } catch (PDOException $e) {
            $report['errors'][] = mb_substr($stmt, 0, 60, 'UTF-8') . ' — ' . $e->getMessage();
            if (count($report['errors']) >= 10) {
                break;
            }
        }
    }
    return count($report['errors']) === 0;
}

function kb_requirements(): array
{
    global $KB_ROOT;
    $checks = [];
    $checks[] = ['PHP 8.0 atau lebih baru', version_compare(PHP_VERSION, '8.0.0', '>='), 'Versi saat ini: PHP ' . PHP_VERSION];
    $checks[] = ['Ekstensi PDO MySQL (pdo_mysql)', extension_loaded('pdo_mysql'), extension_loaded('pdo_mysql') ? 'Tersedia' : 'Tidak ada — aktifkan di cPanel > Select PHP Version'];
    $checks[] = ['Ekstensi MySQLi (mysqli)', extension_loaded('mysqli'), extension_loaded('mysqli') ? 'Tersedia' : 'Tidak ada — aktifkan di cPanel > Select PHP Version'];
    $checks[] = ['Ekstensi mbstring', extension_loaded('mbstring'), extension_loaded('mbstring') ? 'Tersedia' : 'Tidak ada — aktifkan di cPanel > Select PHP Version'];
    $checks[] = ['Ekstensi JSON (json)', extension_loaded('json'), extension_loaded('json') ? 'Tersedia' : 'Tidak ada'];
    $checks[] = ['Folder php/ bisa ditulis (untuk config.php)', is_writable($KB_ROOT . '/php'), is_writable($KB_ROOT . '/php') ? 'Bisa ditulis' : 'Tidak bisa ditulis — ubah hak akses folder php/ menjadi 755/775 di File Manager'];
    $checks[] = ['Folder install/ bisa ditulis (untuk install.lock)', is_writable(__DIR__), is_writable(__DIR__) ? 'Bisa ditulis' : 'Tidak bisa ditulis — ubah hak akses folder install/ menjadi 755/775'];
    $checks[] = ['Folder root bisa ditulis (untuk install.lock)', is_writable($KB_ROOT), is_writable($KB_ROOT) ? 'Bisa ditulis' : 'Tidak bisa ditulis — ubah hak akses public_html menjadi 755/775'];
    $checks[] = ['File database/schema.sql ditemukan', is_file($KB_ROOT . '/database/schema.sql'), is_file($KB_ROOT . '/database/schema.sql') ? 'Ditemukan' : 'Tidak ditemukan — pastikan semua file ter-upload'];
    $checks[] = ['File database/seed.sql ditemukan', is_file($KB_ROOT . '/database/seed.sql'), is_file($KB_ROOT . '/database/seed.sql') ? 'Ditemukan' : 'Tidak ditemukan — pastikan semua file ter-upload'];
    $checks[] = ['File php/license.php ditemukan', is_file($KB_ROOT . '/php/license.php'), is_file($KB_ROOT . '/php/license.php') ? 'Ditemukan' : 'Tidak ditemukan — pastikan semua file ter-upload'];
    // Integritas file inti (php/integrity.json): bila manifest ada dan
    // ada file yang hash-nya tidak cocok, instalasi DITOLAK — file
    // inti mungkin sudah diubah. Bila manifest belum ada, hanya
    // peringatan (manifest dibuat saat aktivasi online / oleh
    // distributor setelah encoding).
    if (is_file($KB_ROOT . '/php/license.php')) {
        require_once $KB_ROOT . '/php/license.php';
        $integ = kebell_license_check_integrity();
        if ($integ['status'] === 'mismatch' || $integ['status'] === 'bad_signature') {
            $checks[] = ['Integritas file inti (php/integrity.json)', false, $integ['reason']];
        } elseif ($integ['status'] === 'no_manifest') {
            $checks[] = ['Integritas file inti (php/integrity.json)', true, 'Manifest belum ada — dibuat saat aktivasi online / oleh distributor.'];
        } else {
            $checks[] = ['Integritas file inti (php/integrity.json)', true, $integ['reason']];
        }
    }
    return $checks;
}

// ---------------------------------------------------------------- blokir bila sudah terinstal
$installed = kb_is_installed();

// ---------------------------------------------------------------- render
function kb_header(string $title, int $step): void
{
    $steps = ['Syarat', 'Database', 'Import', 'Admin', 'Lisensi', 'Pengaturan', 'Selesai'];
    echo '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1.0">'
        . '<title>' . kb_esc($title) . ' — Installer Kebell Download</title>'
        . '<meta name="robots" content="noindex, nofollow">'
        . '<style>'
        . ':root{--accent:#22c55e;--accent2:#a3e635;--bg:#020617;--surface:#0f172a;--text:#f1f5f9;--muted:#94a3b8;--border:#1e293b;--danger:#dc2626}'
        . '*{box-sizing:border-box}body{margin:0;font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;background:var(--bg);color:var(--text);line-height:1.6}'
        . '.wrap{max-width:720px;margin:0 auto;padding:24px 16px 60px}'
        . '.logo{font-size:1.4rem;font-weight:800}.logo span{color:var(--accent2)}'
        . '.steps{display:flex;gap:6px;flex-wrap:wrap;margin:20px 0}.step{flex:1;min-width:90px;text-align:center;padding:8px 4px;border:1px solid var(--border);border-radius:10px;font-size:.8rem;color:var(--muted)}'
        . '.step.on{background:var(--accent);color:#04120a;font-weight:700;border-color:var(--accent)}.step.done{border-color:var(--accent);color:var(--accent2)}'
        . '.card{background:var(--surface);border:1px solid var(--border);border-radius:16px;padding:22px;margin-bottom:16px}'
        . 'h1{font-size:1.5rem;margin:0 0 8px}h2{font-size:1.15rem;margin:0 0 8px}label{display:block;font-weight:600;font-size:.9rem;margin:12px 0 4px}'
        . 'input,select{width:100%;padding:10px 12px;border:1px solid var(--border);border-radius:10px;background:#020617;color:var(--text);font:inherit}'
        . 'input[type=checkbox],input[type=radio]{width:auto}'
        . '.btn{display:inline-block;border:0;background:linear-gradient(135deg,var(--accent),var(--accent2));color:#04120a;padding:11px 20px;border-radius:999px;font-weight:700;cursor:pointer;font:inherit;text-decoration:none}'
        . '.btn-ghost{background:transparent;border:1px solid var(--border);color:var(--text)}'
        . '.err{background:#450a0a;border:1px solid var(--danger);color:#fecaca;padding:12px;border-radius:12px;margin:12px 0}'
        . '.ok{background:#052e16;border:1px solid var(--accent);color:#bbf7d0;padding:12px;border-radius:12px;margin:12px 0}'
        . '.muted{color:var(--muted);font-size:.92rem}table{width:100%;border-collapse:collapse;font-size:.9rem}td,th{border-bottom:1px solid var(--border);padding:8px;text-align:left}'
        . '.pass{color:var(--accent2);font-weight:700}.fail{color:#fca5a5;font-weight:700}code{background:#020617;padding:2px 6px;border-radius:6px}'
        . '.progress{height:12px;background:var(--border);border-radius:999px;overflow:hidden}.progress>div{height:100%;background:linear-gradient(90deg,var(--accent),var(--accent2));width:0}'
        . '</style></head><body><div class="wrap">'
        . '<div class="logo">📦 Kebell <span>Download</span> <small style="color:var(--muted);font-weight:400">— Installer</small></div>'
        . '<div class="steps">';
    foreach ($steps as $i => $label) {
        $n = $i + 1;
        $cls = $n === $step ? 'step on' : ($n < $step ? 'step done' : 'step');
        echo '<div class="' . $cls . '">' . $n . '. ' . kb_esc($label) . '</div>';
    }
    echo '</div>';
}

function kb_footer(): void
{
    echo '<p class="muted">Kebell Download — installer pertama kali. Setelah selesai, hapus folder <code>install/</code> dari server untuk keamanan maksimal.</p></div></body></html>';
}

// Jika sudah terinstal: blokir semua langkah kecuali halaman "sudah terinstal".
// Pengecualian: halaman ringkasan selesai (sesi 'done' dari instalasi yang
// baru saja berhasil) dan tombol "Kunci Installer" tetap boleh jalan,
// karena keduanya terjadi SETELAH config + lock ditulis di request itu.
$justFinished = !empty($_SESSION['kb_install']['done']);
$isLockPost = ($_SERVER['REQUEST_METHOD'] === 'POST') && (($_POST['action'] ?? '') === 'lock');
if ($installed && empty($_GET['locked']) && !$justFinished && !$isLockPost) {
    kb_header('Sudah Terinstal', 7);
    echo '<div class="card"><h1>Sudah Terinstal</h1>'
        . '<p>Website ini sudah terinstal dan terkunci. Installer tidak bisa dijalankan lagi.</p>'
        . '<p class="muted">Untuk menginstal ulang: hapus file <code>install.lock</code> dan <code>php/config.php</code> lewat File Manager cPanel, lalu hapus isi <code>install/.htaccess</code> (atau hapus folder <code>install/</code> lalu upload ulang dari repo), kemudian buka lagi <code>/install/</code>.</p>'
        . '<p><a class="btn" href="../">Buka Website</a> <a class="btn btn-ghost" href="../#kebell-admin">Buka Admin</a></p></div>';
    kb_footer();
    exit;
}

$session = &$_SESSION['kb_install'];
if (!is_array($session)) {
    $session = [];
}
$step = (int)($_GET['step'] ?? $session['step'] ?? 1);
$step = max(1, min(7, $step));
$errors = [];
$notice = '';
// Pemberitahuan antar-langkah (misalnya email admin gagal disimpan
// di langkah 4) disimpan di sesi karena langkah berpindah redirect.
if (!empty($session['notice'])) {
    $notice = (string)$session['notice'];
    unset($session['notice']);
}

// ---------------------------------------------------------------- POST per langkah
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedStep = (int)($_POST['step'] ?? 0);
    $action = kb_clean($_POST['action'] ?? '', 30);
    if (!kb_csrf_check($_POST['csrf'] ?? null)) {
        $errors[] = 'Token keamanan tidak valid atau sudah kedaluwarsa. Muat ulang halaman ini dan coba lagi.';
    } elseif ($action === 'lock') {
        // Tombol "Kunci Installer" di halaman selesai.
        @file_put_contents($KB_INSTALL_DIR . '/.htaccess', "# Kebell Download — installer dikunci.\n# Hapus file ini bila ingin menginstal ulang (bersama install.lock).\nRequire all denied\n");
        if (!is_file($KB_ROOT . '/install.lock')) {
            @file_put_contents($KB_ROOT . '/install.lock', 'Kebell Download terinstal. Hapus file ini untuk instal ulang.' . "\n");
        }
        header('Location: index.php?locked=1');
        exit;
    } elseif ($postedStep === 1) {
        $session['step'] = 2;
        kb_rotate_csrf();
        header('Location: index.php?step=2');
        exit;
    } elseif ($postedStep === 2) {
        $db = [
            'host' => kb_clean($_POST['db_host'] ?? 'localhost', 255),
            'port' => (int)($_POST['db_port'] ?? 3306),
            'name' => kb_clean($_POST['db_name'] ?? '', 64),
            'user' => kb_clean($_POST['db_user'] ?? '', 100),
            'pass' => (string)($_POST['db_pass'] ?? ''),
        ];
        if (!kb_valid_host($db['host'])) {
            $errors[] = 'Host database tidak valid. Pakai localhost atau nama host dari cPanel.';
        }
        if ($db['port'] < 1 || $db['port'] > 65535) {
            $errors[] = 'Port harus 1–65535 (umumnya 3306).';
        }
        if (!kb_valid_db_name($db['name'])) {
            $errors[] = 'Nama database hanya boleh huruf, angka, dan garis bawah (contoh: username_kebell).';
        }
        if ($db['user'] === '') {
            $errors[] = 'Username database wajib diisi.';
        }
        if (!$errors) {
            try {
                $pdoTest = kb_pdo_connect($db, false);
                $pdoTest = null;
                $pdoDb = kb_pdo_connect($db, true);
                $pdoDb = null;
                $session['db'] = $db;
                $session['step'] = 3;
                kb_rotate_csrf();
                header('Location: index.php?step=3');
                exit;
            } catch (PDOException $e) {
                $msg = $e->getMessage();
                if (stripos($msg, 'Unknown database') !== false || stripos($msg, '1049') !== false) {
                    $errors[] = 'Database "' . kb_esc($db['name']) . '" belum ada. Buat dulu di cPanel > MySQL Databases, lalu coba lagi.';
                } elseif (stripos($msg, 'Access denied') !== false || stripos($msg, '1045') !== false) {
                    $errors[] = 'Username atau password database salah, atau user belum ditambahkan ke database di cPanel (Add User to Database).';
                } elseif (stripos($msg, 'Connection refused') !== false || stripos($msg, '2002') !== false) {
                    $errors[] = 'Tidak bisa terhubung ke host "' . kb_esc($db['host']) . '". Periksa host dan port, biasanya host adalah localhost.';
                } else {
                    $errors[] = 'Koneksi gagal: ' . kb_esc($msg);
                }
            }
        }
    } elseif ($postedStep === 3) {
        if (empty($session['db'])) {
            header('Location: index.php?step=2');
            exit;
        }
        $mode = kb_clean($_POST['import_mode'] ?? 'auto', 20);
        $db = $session['db'];
        try {
            $pdo = kb_pdo_connect($db, true);
            $report = ['tables' => 0, 'rows' => 0, 'per_table' => [], 'errors' => [], 'statements' => 0];
            if ($mode === 'upload') {
                if (empty($_FILES['sql_file']) || $_FILES['sql_file']['error'] !== UPLOAD_ERR_OK) {
                    $errors[] = 'Pilih file .sql untuk di-upload (kode error upload: ' . (int)($_FILES['sql_file']['error'] ?? 0) . ').';
                } else {
                    $file = $_FILES['sql_file'];
                    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                    if ($ext !== 'sql') {
                        $errors[] = 'File harus berekstensi .sql.';
                    } elseif ($file['size'] > 10 * 1024 * 1024) {
                        $errors[] = 'Ukuran file maksimal 10 MB.';
                    } else {
                        $uploadDir = $KB_INSTALL_DIR . '/uploads';
                        if (!is_dir($uploadDir)) {
                            @mkdir($uploadDir, 0755, true);
                            @file_put_contents($uploadDir . '/.htaccess', "Require all denied\n");
                        }
                        $dest = $uploadDir . '/' . bin2hex(random_bytes(8)) . '.sql';
                        if (!move_uploaded_file($file['tmp_name'], $dest)) {
                            $errors[] = 'File gagal disimpan ke server.';
                        } else {
                            $sql = (string)file_get_contents($dest);
                            @unlink($dest);
                            kb_import_sql($pdo, $sql, $db['name'], $report);
                            if ($report['errors']) {
                                $errors = array_merge($errors, $report['errors']);
                            }
                        }
                    }
                }
            } else {
                $schema = $KB_ROOT . '/database/schema.sql';
                $seed = $KB_ROOT . '/database/seed.sql';
                if (!is_file($schema) || !is_file($seed)) {
                    $errors[] = 'File database/schema.sql atau database/seed.sql tidak ditemukan di server.';
                } else {
                    $rep1 = ['tables' => 0, 'rows' => 0, 'per_table' => [], 'errors' => [], 'statements' => 0];
                    $rep2 = ['tables' => 0, 'rows' => 0, 'per_table' => [], 'errors' => [], 'statements' => 0];
                    kb_import_sql($pdo, (string)file_get_contents($schema), $db['name'], $rep1);
                    kb_import_sql($pdo, (string)file_get_contents($seed), $db['name'], $rep2);
                    $report['tables'] = $rep1['tables'] + $rep2['tables'];
                    $report['rows'] = $rep1['rows'] + $rep2['rows'];
                    $report['statements'] = $rep1['statements'] + $rep2['statements'];
                    $report['per_table'] = array_merge_recursive($rep1['per_table'], $rep2['per_table']);
                    $report['errors'] = array_merge($rep1['errors'], $rep2['errors']);
                    if ($report['errors']) {
                        $errors = array_merge($errors, $report['errors']);
                    }
                }
            }
            if (!$errors) {
                $session['import'] = ['mode' => $mode, 'report' => $report];
                $session['step'] = 4;
                kb_rotate_csrf();
                header('Location: index.php?step=4');
                exit;
            }
            $session['import_attempt'] = $report;
        } catch (PDOException $e) {
            $errors[] = 'Import gagal: koneksi database terputus (' . kb_esc($e->getMessage()) . '). Coba lagi dari langkah 2.';
        }
    } elseif ($postedStep === 4) {
        if (empty($session['db'])) {
            header('Location: index.php?step=2');
            exit;
        }
        $username = kb_clean($_POST['admin_user'] ?? '', 100);
        $password = (string)($_POST['admin_pass'] ?? '');
        $password2 = (string)($_POST['admin_pass2'] ?? '');
        $email = kb_clean($_POST['admin_email'] ?? '', 200);
        $siteName = kb_clean($_POST['site_name'] ?? 'Kebell Download', 100);
        if (!preg_match('/^[A-Za-z0-9_.-]{3,100}$/', $username)) {
            $errors[] = 'Username admin minimal 3 karakter (huruf, angka, _ . -).';
        }
        if (strlen($password) < 8) {
            $errors[] = 'Password minimal 8 karakter.';
        }
        if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
            $errors[] = 'Password harus mengandung huruf dan angka.';
        }
        if ($password !== $password2) {
            $errors[] = 'Konfirmasi password tidak cocok.';
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Email admin tidak valid.';
        }
        if (!$errors) {
            try {
                $pdo = kb_pdo_connect($session['db'], true);
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare('SELECT id FROM admins WHERE username = :u LIMIT 1');
                $stmt->execute([':u' => $username]);
                $existing = $stmt->fetch();
                // Langkah 4 idempotent: admin yang sama boleh dibuat ulang
                // (misalnya retry setelah error) — baris yang sudah ada
                // di-UPDATE password-nya, bukan di-INSERT lagi, jadi
                // tidak pernah duplikat.
                if ($existing) {
                    $pdo->prepare('UPDATE admins SET password_hash = :h, is_active = 1, failed_attempts = 0, locked_until = NULL WHERE id = :id')
                        ->execute([':h' => $hash, ':id' => $existing['id']]);
                    $adminId = (int)$existing['id'];
                } else {
                    $pdo->prepare('INSERT INTO admins (username, password_hash, is_active, failed_attempts) VALUES (:u, :h, 1, 0)')
                        ->execute([':u' => $username, ':h' => $hash]);
                    $adminId = (int)$pdo->lastInsertId();
                }
                // Email admin OPSIONAL: bila gagal disimpan, admin tetap
                // tersimpan dan langkah 4 tetap lanjut (peringatan saja).
                // Dulu gagal di sini (HY093, lihat bawah) dan admin yang
                // sudah tersimpan membuat pengguna mengira instalasi gagal.
                $emailSaved = true;
                if ($email !== '') {
                    try {
                        // Pola VALUES() — JANGAN pakai placeholder :v dua
                        // kali: PDO native (ATTR_EMULATE_PREPARES=false)
                        // menolak placeholder bernama yang dipakai dua
                        // kali dalam satu statement (SQLSTATE[HY093]).
                        $pdo->prepare('INSERT INTO settings (`key`, `value`) VALUES (\'admin_email\', :v) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)')
                            ->execute([':v' => $email]);
                    } catch (PDOException $e) {
                        $emailSaved = false;
                        error_log('Kebell install langkah 4: admin_email gagal disimpan (' . $e->getMessage() . ')');
                    }
                }
                if (!$emailSaved) {
                    $session['notice'] = 'Admin "' . $username . '" berhasil disimpan, tetapi email admin gagal disimpan ke pengaturan. Email bisa diisi lagi di panel admin > Pengaturan.';
                }
                $session['admin'] = ['username' => $username, 'id' => $adminId, 'email' => $email];
                $session['site_name'] = $siteName;
                $session['step'] = 5;
                kb_rotate_csrf();
                header('Location: index.php?step=5');
                exit;
            } catch (PDOException $e) {
                $errors[] = 'Gagal menyimpan admin: ' . kb_esc(kb_pdo_error_message($e));
            }
        }
    } elseif ($postedStep === 5) {
        // Langkah 5 — Lisensi (opsional). Boleh dilewati: pilih trial
        // 14 hari dan kunci trial dibuat lokal di server ini.
        if (empty($session['admin'])) {
            header('Location: index.php?step=4');
            exit;
        }
        $mode = kb_clean($_POST['license_mode'] ?? 'trial', 20);
        $key = kb_clean($_POST['license_key'] ?? '', 500);
        $generatorUrl = kb_clean($_POST['license_generator_url'] ?? '', 500);
        $host = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
        $license = null;
        if ($mode === 'key') {
            if ($key === '') {
                $errors[] = 'Masukkan kunci lisensi, atau pilih "Pakai trial 14 hari".';
            } elseif (!preg_match('/^(KB1\.[A-Za-z0-9_\-]+\.[A-Za-z0-9_\-]+|TRIAL-[A-Za-z0-9\-]{8,64})$/', $key)) {
                $errors[] = 'Format kunci lisensi tidak dikenal. Kunci resmi diawali KB1. (tiga bagian dipisah titik) atau TRIAL-...';
            } else {
                $license = ['key' => $key, 'status' => 'pending', 'expires_at' => null, 'trial' => str_starts_with($key, 'TRIAL-')];
            }
        } else {
            // Trial lokal 14 hari: kunci dibuat di server ini, tanpa
            // tanda tangan generator. php/license.php hanya memeriksa
            // masa berlakunya. Ganti dengan kunci resmi sebelum habis.
            $trialKey = 'TRIAL-' . strtoupper(bin2hex(random_bytes(8)));
            $license = ['key' => $trialKey, 'status' => 'trial', 'expires_at' => date('Y-m-d H:i:s', time() + 14 * 86400), 'trial' => true];
        }
        if ($generatorUrl !== '' && !filter_var($generatorUrl, FILTER_VALIDATE_URL)) {
            $errors[] = 'URL generator lisensi tidak valid.';
        }
        if (!$errors && $license !== null) {
            try {
                $pdo = kb_pdo_connect($session['db'], true);
                // Pola VALUES() — placeholder :k/:v hanya muncul sekali
                // (lihat kb_pdo_error_message() soal HY093).
                $upsert = 'INSERT INTO settings (`key`, `value`) VALUES (:k, :v) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)';
                $stmt = $pdo->prepare($upsert);
                $stmt->execute([':k' => 'license_key', ':v' => $license['key']]);
                $stmt->execute([':k' => 'license_status', ':v' => $license['status']]);
                if ($license['expires_at'] !== null) {
                    $stmt->execute([':k' => 'license_expires_at', ':v' => $license['expires_at']]);
                }
                if ($generatorUrl !== '') {
                    $stmt->execute([':k' => 'license_generator_url', ':v' => $generatorUrl]);
                }
                try {
                    $pdo->prepare('INSERT INTO licenses (license_key, product_slug, domain, expires_at, status, last_verified_at) VALUES (:k, \'kebell-download\', :d, :e, :s, NOW()) ON DUPLICATE KEY UPDATE expires_at = VALUES(expires_at), status = VALUES(status), last_verified_at = VALUES(last_verified_at)')
                        ->execute([':k' => $license['key'], ':d' => $host, ':e' => $license['expires_at'], ':s' => $license['status']]);
                } catch (PDOException $e) {
                    // Tabel licenses belum ada (import dari file .sql lama):
                    // lisensi tetap tersimpan di settings, instalasi lanjut.
                    error_log('Kebell install langkah 5: tabel licenses tidak ada (' . $e->getMessage() . ')');
                }
            } catch (PDOException $e) {
                $errors[] = 'Gagal menyimpan lisensi: ' . kb_esc(kb_pdo_error_message($e));
            }
        }
        if (!$errors) {
            $session['license'] = $license;
            $session['step'] = 6;
            kb_rotate_csrf();
            header('Location: index.php?step=6');
            exit;
        }
    } elseif ($postedStep === 6) {
        if (empty($session['admin'])) {
            header('Location: index.php?step=4');
            exit;
        }
        if (empty($session['license'])) {
            header('Location: index.php?step=5');
            exit;
        }
        $site = [
            'site_name' => kb_clean($_POST['site_name'] ?? 'Kebell Download', 100),
            'site_tagline' => kb_clean($_POST['site_tagline'] ?? 'Download APK Aman, Cepat, dan Gratis', 200),
            'site_url' => kb_clean($_POST['site_url'] ?? '', 500),
            'contact_email' => kb_clean($_POST['contact_email'] ?? '', 200),
            'allow_registration' => !empty($_POST['allow_registration']) ? '1' : '0',
        ];
        if ($site['site_url'] !== '' && !filter_var($site['site_url'], FILTER_VALIDATE_URL)) {
            $errors[] = 'URL situs tidak valid (contoh: https://download.namadomain.com).';
        }
        if ($site['contact_email'] !== '' && !filter_var($site['contact_email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Email kontak tidak valid.';
        }
        if (!$errors) {
            try {
                $pdo = kb_pdo_connect($session['db'], true);
                $stmt = $pdo->prepare('INSERT INTO settings (`key`, `value`) VALUES (:k, :v) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)');
                $map = [
                    'site_name' => $site['site_name'],
                    'site_tagline' => $site['site_tagline'],
                    'site_url' => $site['site_url'],
                    'contact_email' => $site['contact_email'],
                    'allow_registration' => $site['allow_registration'],
                ];
                foreach ($map as $k => $v) {
                    $stmt->execute([':k' => $k, ':v' => $v]);
                }
                $session['site'] = $site;
                $session['step'] = 7;
                kb_rotate_csrf();
                header('Location: index.php?step=7');
                exit;
            } catch (PDOException $e) {
                $errors[] = 'Gagal menyimpan pengaturan: ' . kb_esc(kb_pdo_error_message($e));
            }
        }
    } elseif ($postedStep === 7) {
        // Tombol "Selesaikan & Kunci Installer" — tulis config + lock.
        if (empty($session['db']) || empty($session['admin']) || empty($session['site'])) {
            header('Location: index.php?step=1');
            exit;
        }
        if (empty($session['license'])) {
            header('Location: index.php?step=5');
            exit;
        }
        $db = $session['db'];
        $cfgArray = [
            'installed' => true,
            'db_host' => $db['host'],
            'db_port' => (int)$db['port'],
            'db_name' => $db['name'],
            'db_user' => $db['user'],
            'db_pass' => $db['pass'],
            'db_charset' => 'utf8mb4',
            'per_page' => 12,
            'session_name' => 'KEBELL_ADMIN',
            'license_key' => (string)($session['license']['key'] ?? ''),
            'license_status' => (string)($session['license']['status'] ?? 'trial'),
            'license_expires_at' => (string)($session['license']['expires_at'] ?? ''),
        ];
        $export = var_export($cfgArray, true);
        $configContent = "<?php\n"
            . "/**\n * Kebell Download — Konfigurasi (ditulis otomatis oleh installer).\n * Dibuat: " . date('Y-m-d H:i:s') . "\n * Jangan edit manual. Untuk instal ulang, hapus install.lock\n * dan file ini, lalu buka lagi /install/.\n */\n"
            . "function kebell_config(): array\n{\n    return " . $export . ";\n}\n";
        $cfgPath = $KB_ROOT . '/php/config.php';
        $tmpPath = $cfgPath . '.tmp-' . bin2hex(random_bytes(6));
        if (@file_put_contents($tmpPath, $configContent) === false || !@rename($tmpPath, $cfgPath)) {
            $errors[] = 'Gagal menulis php/config.php. Periksa hak akses folder php/ (755/775).';
        } else {
            @chmod($cfgPath, 0600);
            @file_put_contents($KB_ROOT . '/install.lock', 'Kebell Download terinstal pada ' . date('Y-m-d H:i:s') . ".\nHapus file ini dan php/config.php untuk instal ulang.\n");
            @file_put_contents($KB_INSTALL_DIR . '/.htaccess', "# Kebell Download — installer dikunci.\n# Hapus file ini bila ingin menginstal ulang (bersama install.lock).\nRequire all denied\n");
            try {
                $pdo = kb_pdo_connect($db, true);
                $pdo->prepare('INSERT INTO activity_logs (admin_id, action, detail) VALUES (:a, \'install\', \'Instalasi wizard selesai\')')
                    ->execute([':a' => $session['admin']['id']]);
            } catch (Throwable $e) {
                // Log gagal bukan alasan menggagalkan instalasi yang sudah selesai.
            }
            $session['done'] = true;
            $session['db'] = ['host' => $db['host'], 'port' => $db['port'], 'name' => $db['name'], 'user' => $db['user'], 'pass' => ''];
            kb_rotate_csrf();
            header('Location: index.php?step=7&done=1');
            exit;
        }
    }
}

// Penjaga urutan langkah (jangan bisa lompat sebelum data ada).
if ($step >= 3 && empty($session['db']) && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    $step = 2;
}
if ($step >= 4 && empty($session['import']) && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    $step = 3;
}
if ($step >= 5 && empty($session['admin']) && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    $step = 4;
}
if ($step >= 6 && empty($session['license']) && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    $step = 5;
}
if ($step === 7 && empty($session['site']) && empty($session['done'])) {
    $step = 6;
}

// ---------------------------------------------------------------- tampilkan langkah
kb_header('Installer Kebell Download', $step);
foreach ($errors as $e) {
    echo '<div class="err">' . $e . '</div>';
}
if ($notice !== '') {
    echo '<div class="ok">' . kb_esc($notice) . '</div>';
}
$csrf = kb_csrf_token();
$db = $session['db'] ?? ['host' => 'localhost', 'port' => 3306, 'name' => '', 'user' => '', 'pass' => ''];
$admin = $session['admin'] ?? ['username' => 'admin', 'email' => ''];
$site = $session['site'] ?? ['site_name' => $session['site_name'] ?? 'Kebell Download', 'site_tagline' => 'Download APK Aman, Cepat, dan Gratis', 'site_url' => '', 'contact_email' => $admin['email'] ?? '', 'allow_registration' => '0'];

if ($step === 1) {
    $checks = kb_requirements();
    $allOk = true;
    foreach ($checks as $c) {
        if (!$c[1]) {
            $allOk = false;
        }
    }
    echo '<div class="card"><h1>Selamat datang di Kebell Download</h1>'
        . '<p>Wizard ini akan menghubungkan website ke database MySQL, mengimpor tabel dan data awal, membuat akun admin, dan mengatur situs — khusus untuk hosting cPanel (PHP + MySQL, tanpa Node.js).</p>'
        . '<p class="muted">Yang kamu butuhkan sebelum mulai: database MySQL yang sudah dibuat di cPanel &gt; MySQL Databases, lengkap dengan user-nya. Nama database di cPanel biasanya berawalan username, contoh <code>username_kebell</code>.</p>'
        . '<h2>Cek Persyaratan Server</h2><table><tr><th>Persyaratan</th><th>Status</th><th>Keterangan</th></tr>';
    foreach ($checks as $c) {
        echo '<tr><td>' . kb_esc($c[0]) . '</td><td class="' . ($c[1] ? 'pass' : 'fail') . '">' . ($c[1] ? 'OK' : 'Gagal') . '</td><td>' . kb_esc($c[2]) . '</td></tr>';
    }
    echo '</table>';
    if (!$allOk) {
        echo '<div class="err">Ada persyaratan yang belum terpenuhi. Perbaiki dulu di cPanel (aktifkan ekstensi di Select PHP Version, periksa hak akses folder), lalu muat ulang halaman ini.</div>';
    }
    echo '<form method="post"><input type="hidden" name="csrf" value="' . $csrf . '"><input type="hidden" name="step" value="1">'
        . '<button class="btn" type="submit" ' . ($allOk ? '' : 'disabled') . '>Lanjut ke Koneksi Database →</button></form></div>';
} elseif ($step === 2) {
    echo '<div class="card"><h1>Langkah 2 — Koneksi Database</h1>'
        . '<p class="muted">Isi dengan data dari cPanel &gt; MySQL Databases. Password database tidak disimpan di log dan tidak ditampilkan di halaman hasil.</p>'
        . '<form method="post" id="dbForm">'
        . '<input type="hidden" name="csrf" value="' . $csrf . '"><input type="hidden" name="step" value="2">'
        . '<label for="db_host">Host database</label><input id="db_host" name="db_host" value="' . kb_esc($db['host']) . '" required maxlength="255">'
        . '<label for="db_port">Port</label><input id="db_port" name="db_port" type="number" min="1" max="65535" value="' . (int)$db['port'] . '" required>'
        . '<label for="db_name">Nama database</label><input id="db_name" name="db_name" value="' . kb_esc($db['name']) . '" required maxlength="64" placeholder="contoh: username_kebell">'
        . '<label for="db_user">Username database</label><input id="db_user" name="db_user" value="' . kb_esc($db['user']) . '" required maxlength="100">'
        . '<label for="db_pass">Password database</label><input id="db_pass" name="db_pass" type="password" autocomplete="off">'
        . '<p><button class="btn btn-ghost" type="button" id="testDbBtn">Tes Koneksi</button> <span id="testDbResult" role="status"></span></p>'
        . '<p><button class="btn" type="submit">Simpan &amp; Lanjut →</button> <a class="btn btn-ghost" href="index.php?step=1">← Kembali</a></p>'
        . '</form></div>'
        . '<script>'
        . 'document.getElementById("testDbBtn").addEventListener("click", function () {'
        . 'var r = document.getElementById("testDbResult"); r.textContent = "Menguji koneksi…";'
        . 'var fd = new FormData();'
        . 'fd.append("csrf", ' . json_encode($csrf) . ');'
        . 'fd.append("db_host", document.getElementById("db_host").value);'
        . 'fd.append("db_port", document.getElementById("db_port").value);'
        . 'fd.append("db_name", document.getElementById("db_name").value);'
        . 'fd.append("db_user", document.getElementById("db_user").value);'
        . 'fd.append("db_pass", document.getElementById("db_pass").value);'
        . 'fetch("test-db.php", { method: "POST", body: fd }).then(function (x) { return x.json(); }).then(function (d) {'
        . 'r.textContent = d.message || (d.ok ? "Koneksi berhasil." : "Koneksi gagal.");'
        . 'r.style.color = d.ok ? "#a3e635" : "#fca5a5";'
        . '}).catch(function () { r.textContent = "Tidak bisa menghubungi test-db.php."; r.style.color = "#fca5a5"; });'
        . '});</script>';
} elseif ($step === 3) {
    $attempt = $session['import_attempt'] ?? null;
    echo '<div class="card"><h1>Langkah 3 — Import Database</h1>'
        . '<p class="muted">Database <strong>' . kb_esc($db['name']) . '</strong> di host <strong>' . kb_esc($db['host']) . '</strong> sudah terhubung. Pilih cara import:</p>';
    if ($attempt) {
        echo '<div class="ok">Import terakhir: ' . (int)$attempt['tables'] . ' tabel dibuat, ' . (int)$attempt['rows'] . ' baris disisipkan, ' . (int)$attempt['statements'] . ' pernyataan dijalankan.</div>';
    }
    echo '<form method="post" enctype="multipart/form-data">'
        . '<input type="hidden" name="csrf" value="' . $csrf . '"><input type="hidden" name="step" value="3">'
        . '<p><label><input type="radio" name="import_mode" value="auto" checked> <strong>Import otomatis</strong> — pakai <code>database/schema.sql</code> + <code>database/seed.sql</code> dari server (12 tabel, 12 APK, 8 kategori).</label></p>'
        . '<p><label><input type="radio" name="import_mode" value="upload"> <strong>Upload file .sql sendiri</strong> — maksimal 10 MB, hanya pernyataan CREATE / INSERT / ALTER / SET / USE yang diizinkan.</label></p>'
        . '<label for="sql_file">File .sql (hanya bila memilih upload)</label><input id="sql_file" name="sql_file" type="file" accept=".sql">'
        . '<p><button class="btn" type="submit">Jalankan Import →</button> <a class="btn btn-ghost" href="index.php?step=2">← Kembali</a></p>'
        . '</form>'
        . '<p class="muted">Pernyataan berbahaya (DROP DATABASE, GRANT, DELETE, TRUNCATE, dan sejenisnya) ditolak sebelum dieksekusi. File upload dihapus dari server setelah import selesai.</p></div>';
} elseif ($step === 4) {
    echo '<div class="card"><h1>Langkah 4 — Buat Akun Admin</h1>'
        . '<p class="muted">Akun ini untuk masuk panel admin tersembunyi. Password disimpan dengan <code>password_hash()</code>, bukan teks asli.</p>'
        . '<form method="post">'
        . '<input type="hidden" name="csrf" value="' . $csrf . '"><input type="hidden" name="step" value="4">'
        . '<label for="admin_user">Username admin</label><input id="admin_user" name="admin_user" value="' . kb_esc($admin['username']) . '" required maxlength="100">'
        . '<label for="admin_pass">Password (minimal 8 karakter, huruf + angka)</label><input id="admin_pass" name="admin_pass" type="password" required minlength="8" autocomplete="new-password">'
        . '<label for="admin_pass2">Ulangi password</label><input id="admin_pass2" name="admin_pass2" type="password" required minlength="8" autocomplete="new-password">'
        . '<label for="admin_email">Email admin</label><input id="admin_email" name="admin_email" type="email" value="' . kb_esc($admin['email']) . '" maxlength="200">'
        . '<label for="site_name">Nama situs</label><input id="site_name" name="site_name" value="' . kb_esc($site['site_name']) . '" required maxlength="100">'
        . '<p><button class="btn" type="submit">Buat Admin &amp; Lanjut →</button> <a class="btn btn-ghost" href="index.php?step=3">← Kembali</a></p>'
        . '</form></div>';
} elseif ($step === 5) {
    $lic = $session['license'] ?? null;
    echo '<div class="card"><h1>Langkah 5 — Lisensi (Opsional)</h1>'
        . '<p class="muted">Lisensi mengaktifkan panel admin. Bila lisensi tidak valid atau kedaluwarsa, panel admin diblokir, tetapi situs publik tetap tampil dengan banner "Lisensi tidak valid". Kunci resmi diverifikasi tanda tangannya di <code>php/license.php</code> (HMAC-SHA256 / Ed25519, cek domain, cek masa berlaku, cache 6 jam).</p>';
    if ($lic) {
        echo '<div class="ok">Lisensi tersimpan: <code>' . kb_esc($lic['key']) . '</code> (' . kb_esc($lic['status']) . ($lic['expires_at'] ? ', berlaku sampai ' . kb_esc($lic['expires_at']) : '') . ').</div>';
    }
    echo '<form method="post">'
        . '<input type="hidden" name="csrf" value="' . $csrf . '"><input type="hidden" name="step" value="5">'
        . '<p><label><input type="radio" name="license_mode" value="trial" checked> <strong>Pakai trial 14 hari</strong> — kunci trial dibuat lokal di server ini (tanpa tanda tangan generator), berlaku 14 hari untuk domain apa pun. Ganti dengan kunci resmi sebelum habis, lewat panel admin.</label></p>'
        . '<p><label><input type="radio" name="license_mode" value="key"> <strong>Saya punya kunci lisensi</strong> — tempel kunci resmi (format KB1.… atau TRIAL-…).</label></p>'
        . '<label for="license_key">Kunci lisensi (bila memilih "Saya punya kunci")</label><input id="license_key" name="license_key" maxlength="500" placeholder="KB1.… atau TRIAL-…">'
        . '<label for="license_generator_url">URL generator / aktivasi lisensi (opsional)</label><input id="license_generator_url" name="license_generator_url" type="url" maxlength="500" placeholder="https://lisensi.namadomain.com/activate">'
        . '<p><button class="btn" type="submit">Simpan Lisensi &amp; Lanjut →</button> <a class="btn btn-ghost" href="index.php?step=4">← Kembali</a></p>'
        . '</form></div>';
} elseif ($step === 6) {
    echo '<div class="card"><h1>Langkah 6 — Pengaturan Situs</h1>'
        . '<form method="post">'
        . '<input type="hidden" name="csrf" value="' . $csrf . '"><input type="hidden" name="step" value="6">'
        . '<label for="site_name2">Nama web</label><input id="site_name2" name="site_name" value="' . kb_esc($site['site_name']) . '" required maxlength="100">'
        . '<label for="site_tagline">Tagline</label><input id="site_tagline" name="site_tagline" value="' . kb_esc($site['site_tagline']) . '" maxlength="200">'
        . '<label for="site_url">URL situs (contoh: https://download.namadomain.com)</label><input id="site_url" name="site_url" type="url" value="' . kb_esc($site['site_url']) . '" maxlength="500" placeholder="https://…">'
        . '<label for="contact_email">Email kontak</label><input id="contact_email" name="contact_email" type="email" value="' . kb_esc($site['contact_email']) . '" maxlength="200">'
        . '<p><label><input type="checkbox" name="allow_registration" value="1"' . ($site['allow_registration'] === '1' ? ' checked' : '') . '> Izinkan pendaftaran pengunjung (disimpan sebagai pengaturan; tidak ada akun publik yang dibuat otomatis)</label></p>'
        . '<p><button class="btn" type="submit">Simpan Pengaturan →</button> <a class="btn btn-ghost" href="index.php?step=5">← Kembali</a></p>'
        . '</form></div>';
} else {
    $done = !empty($_GET['done']) || !empty($session['done']);
    $report = $session['import']['report'] ?? ['tables' => 0, 'rows' => 0];
    echo '<div class="card"><h1>Langkah 7 — ' . ($done ? 'Instalasi Selesai' : 'Siap Diselesaikan') . '</h1>';
    if (!$done) {
        echo '<p>Ringkasan (tanpa password dan tanpa kredensial lengkap):</p>'
            . '<table><tr><th>Item</th><th>Nilai</th></tr>'
            . '<tr><td>Database</td><td>' . kb_esc($db['name']) . ' di ' . kb_esc($db['host']) . ':' . (int)$db['port'] . '</td></tr>'
            . '<tr><td>Import</td><td>' . (int)$report['tables'] . ' tabel dibuat, ' . (int)$report['rows'] . ' baris disisipkan</td></tr>'
            . '<tr><td>Admin</td><td>' . kb_esc($admin['username']) . '</td></tr>'
            . '<tr><td>Nama situs</td><td>' . kb_esc($site['site_name']) . '</td></tr>'
            . '<tr><td>Lisensi</td><td>' . kb_esc((string)(($session['license']['key'] ?? '') . ' (' . ($session['license']['status'] ?? '-') . ($session['license']['expires_at'] ? ', sampai ' . $session['license']['expires_at'] : '') . ')')) . '</td></tr></table>'
            . '<p class="muted">Menekan tombol di bawah akan menulis <code>php/config.php</code>, membuat <code>install.lock</code>, dan mengunci folder <code>install/</code>.</p>'
            . '<form method="post"><input type="hidden" name="csrf" value="' . $csrf . '"><input type="hidden" name="step" value="7">'
            . '<button class="btn" type="submit">Selesaikan &amp; Kunci Installer</button> <a class="btn btn-ghost" href="index.php?step=6">← Kembali</a></form>';
    } else {
        echo '<div class="ok">Instalasi berhasil. Konfigurasi tersimpan, installer sudah terkunci.</div>'
            . '<p>Ringkasan: situs <strong>' . kb_esc($site['site_name']) . '</strong>, database <strong>' . kb_esc($db['name']) . '</strong>, admin <strong>' . kb_esc($admin['username']) . '</strong>. Password tidak ditampilkan di halaman ini.</p>'
            . '<p><a class="btn" href="../">Buka Website</a> <a class="btn btn-ghost" href="../#kebell-admin">Buka Admin</a></p>'
            . '<h2>Kunci Installer</h2>'
            . '<p class="muted">Folder <code>install/</code> sudah dikunci dengan <code>.htaccess</code> (Require all denied) dan <code>install.lock</code> sudah dibuat. Untuk keamanan maksimal, <strong>hapus folder <code>install/</code></strong> lewat File Manager cPanel. Bila suatu saat perlu menginstal ulang, hapus <code>install.lock</code> + <code>php/config.php</code> lalu upload ulang folder <code>install/</code>.</p>'
            . '<form method="post"><input type="hidden" name="csrf" value="' . $csrf . '"><input type="hidden" name="action" value="lock">'
            . '<button class="btn btn-ghost" type="submit">Kunci Installer Lagi</button></form>';
    }
    echo '</div>';
}

kb_footer();
