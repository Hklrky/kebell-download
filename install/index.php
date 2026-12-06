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
    if (is_file($KB_ROOT . '/install.lock') || is_file($KB_ROOT . '/php/installed.lock')) {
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
    $checks[] = ['Folder install/ bisa ditulis (untuk kunci installer)', is_writable(__DIR__), is_writable(__DIR__) ? 'Bisa ditulis' : 'Tidak bisa ditulis — ubah hak akses folder install/ menjadi 755/775'];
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
        . ':root{--bg:#0a0f0c;--surface:#111815;--text:#eef6f0;--muted:#93a89a;--faint:#5f7268;--border:#223129;--border-strong:#33473a;--indigo:#22c55e;--violet:#4ade80;--indigo-dark:#4ade80;--indigo-soft:#12291b;--ok:#4ade80;--ok-bg:#0f2a1a;--ok-border:#1a3a26;--danger:#f87171;--danger-bg:#2a1214;--danger-border:#5b1a1e;--warn:#fbbf24;--warn-bg:#2a1f08;--warn-border:#4a3410;--radius:26px;--shadow:0 1px 2px rgba(0,0,0,.35),0 4px 12px rgba(0,0,0,.4),0 24px 48px -16px rgba(34,197,94,.25)}'
        . '*{box-sizing:border-box;max-width:100%}html,body{max-width:100%;overflow-x:hidden}'
        . 'body{margin:0;font-family:system-ui,-apple-system,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;background:radial-gradient(720px 420px at 12% -6%,rgba(34,197,94,.16),transparent 62%),radial-gradient(680px 440px at 96% 2%,rgba(74,222,128,.14),transparent 60%),radial-gradient(560px 380px at 50% 108%,rgba(34,197,94,.08),transparent 62%),linear-gradient(180deg,#0e1a12 0%,var(--bg) 46%,#070d09 100%);background-attachment:fixed;color:var(--text);line-height:1.55;min-height:100vh;-webkit-text-size-adjust:100%}'
        . 'body::before{content:"";position:fixed;inset:0;pointer-events:none;background-image:radial-gradient(rgba(74,222,128,.14) 1.1px,transparent 1.1px);background-size:22px 22px;-webkit-mask-image:linear-gradient(180deg,#000 0%,transparent 340px);mask-image:linear-gradient(180deg,#000 0%,transparent 340px)}'
        . 'img,canvas,svg{max-width:100%}'
        . '.wrap{position:relative;width:100%;max-width:720px;margin:0 auto;padding:40px 18px 60px}'
        . '.brand{display:flex;align-items:center;gap:15px;min-width:0}'
        . '.mark{flex:0 0 auto;width:54px;height:54px;border-radius:17px;background:linear-gradient(140deg,var(--indigo),var(--violet));color:#052e16;display:flex;align-items:center;justify-content:center;box-shadow:0 12px 26px -8px rgba(34,197,94,.55),inset 0 1px 0 rgba(255,255,255,.35)}'
        . '.mark svg{width:27px;height:27px}'
        . '.brand-text{min-width:0}.brand-name{font-size:1.42rem;font-weight:800;letter-spacing:-.025em;line-height:1.15;overflow-wrap:anywhere}'
        . '.brand-sub{color:var(--muted);font-size:.9rem;display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin-top:3px}'
        . '.version-pill{display:inline-flex;align-items:center;padding:2px 9px;border-radius:999px;background:var(--indigo-soft);color:var(--indigo-dark);font-size:.76rem;font-weight:700;letter-spacing:.02em;border:1px solid #1a3a26}'
        . '.steps{display:flex;align-items:flex-start;margin:34px 0 8px;position:relative}'
        . '.steps::before{content:"";position:absolute;top:16px;left:26px;right:26px;height:3px;background:#223129;border-radius:99px}'
        . '.steps::after{content:"";position:absolute;top:16px;left:26px;width:calc((100% - 52px)*var(--fill,0));height:3px;background:linear-gradient(90deg,var(--indigo),var(--violet));border-radius:99px;transition:width .6s ease}'
        . '.step{flex:1 1 0;min-width:0;position:relative;text-align:center;padding:0 2px;z-index:1}'
        . '.step-dot{width:34px;height:34px;margin:0 auto;border-radius:50%;background:var(--surface);border:2px solid var(--border-strong);color:var(--faint);display:flex;align-items:center;justify-content:center;font-size:.86rem;font-weight:700;transition:transform .25s ease,box-shadow .25s ease}'
        . '.step-dot svg{width:16px;height:16px}'
        . '.step-label{display:block;margin-top:7px;font-size:.72rem;color:var(--faint);overflow-wrap:anywhere;line-height:1.25}'
        . '.step.on .step-dot{background:linear-gradient(140deg,var(--indigo),var(--violet));border-color:transparent;color:#052e16;transform:scale(1.12);box-shadow:0 8px 20px -6px rgba(34,197,94,.65),0 0 0 5px rgba(34,197,94,.14)}'
        . '.step.on .step-label{color:var(--indigo-dark);font-weight:700}'
        . '.step.done .step-dot{background:var(--indigo);border-color:var(--indigo);color:#052e16}'
        . '.step.done .step-label{color:var(--muted);font-weight:600}'
        . '.step-caption{text-align:center;color:var(--faint);font-size:.84rem;font-weight:600;letter-spacing:.02em;margin:6px 0 18px}'
        . '.progress{height:6px;background:#223129;border-radius:999px;overflow:hidden;margin:0 0 18px}'
        . '.progress>div{height:100%;background:linear-gradient(90deg,var(--indigo),var(--violet));border-radius:999px;transition:width .6s ease}'
        . '.card{position:relative;background:var(--surface);border:1px solid var(--border);border-radius:var(--radius);padding:34px;margin-bottom:16px;box-shadow:var(--shadow);overflow-wrap:anywhere;animation:card-in .45s ease both}'
        . '.card::before{content:"";position:absolute;top:0;left:34px;right:34px;height:3px;border-radius:0 0 6px 6px;background:linear-gradient(90deg,var(--indigo),var(--violet));opacity:.85}'
        . '@keyframes card-in{from{opacity:0;transform:translateY(10px)}to{opacity:1;transform:none}}'
        . 'h1{font-size:1.62rem;margin:0 0 6px;letter-spacing:-.03em;line-height:1.2}h2{font-size:1.08rem;margin:24px 0 8px;letter-spacing:-.015em}p{margin:10px 0}'
        . 'label{display:block;font-weight:650;font-size:.9rem;color:var(--text);margin:18px 0 7px}'
        . 'input,select,textarea{width:100%;min-width:0;min-height:50px;padding:12px 15px;border:1.5px solid var(--border-strong);border-radius:14px;background:#0f1712;color:var(--text);font:inherit;font-size:16px;transition:border-color .16s ease,box-shadow .16s ease,background .16s ease}'
        . 'input::placeholder{color:var(--faint)}'
        . 'input:hover,select:hover,textarea:hover{border-color:#3a4f41}'
        . 'input:focus,select:focus,textarea:focus{outline:none;background:#111815;border-color:var(--indigo);box-shadow:0 0 0 4px rgba(34,197,94,.18)}'
        . 'input[type=checkbox],input[type=radio]{width:20px;height:20px;min-height:0;flex:0 0 auto;accent-color:var(--indigo);margin:2px 0 0;cursor:pointer}'
        . 'input[type=file]{padding:12px 14px;background:#0f1712;cursor:pointer}'
        . '.choice{display:flex;gap:12px;align-items:flex-start;min-height:58px;font-weight:400;border:1.5px solid var(--border);border-radius:17px;padding:16px;margin:11px 0;cursor:pointer;background:#111815;overflow-wrap:anywhere;transition:border-color .16s ease,background .16s ease,box-shadow .16s ease,transform .16s ease}'
        . '.choice:hover{border-color:#2c3d33;background:#151d19}'
        . '.choice:active{transform:scale(.995)}'
        . '.choice:has(input:checked){border-color:var(--indigo);background:var(--indigo-soft);box-shadow:0 0 0 3px rgba(34,197,94,.14)}'
        . '.choice:has(input:focus-visible){box-shadow:0 0 0 4px rgba(34,197,94,.25)}'
        . '.choice strong{font-weight:750}'
        . '.actions{display:flex;flex-wrap:wrap;gap:11px;align-items:center;margin:24px 0 4px}'
        . '.btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;min-height:52px;max-width:100%;white-space:normal;text-align:center;overflow-wrap:anywhere;border:1px solid transparent;background:linear-gradient(135deg,var(--indigo),var(--violet));color:#052e16;padding:14px 30px;border-radius:999px;font-weight:750;font-size:1rem;cursor:pointer;font-family:inherit;text-decoration:none;box-shadow:0 12px 26px -10px rgba(34,197,94,.6),inset 0 1px 0 rgba(255,255,255,.3);transition:transform .16s ease,box-shadow .16s ease,filter .16s ease}'
        . '.btn:hover{transform:translateY(-1px);filter:brightness(1.05);box-shadow:0 16px 30px -10px rgba(34,197,94,.65),inset 0 1px 0 rgba(255,255,255,.3)}'
        . '.btn:active{transform:translateY(0) scale(.98)}'
        . '.btn:disabled{opacity:.42;box-shadow:none;cursor:not-allowed;transform:none;filter:none}'
        . '.btn:focus-visible,a:focus-visible,button:focus-visible{outline:3px solid rgba(34,197,94,.45);outline-offset:3px}'
        . '.btn-icon{width:18px;height:18px;flex:0 0 auto}'
        . '.btn-ghost{background:#111815;border-color:var(--border-strong);color:var(--text);box-shadow:none;font-weight:650}'
        . '.btn-ghost:hover{border-color:var(--indigo);color:var(--indigo-dark);filter:none;box-shadow:0 8px 20px -12px rgba(34,197,94,.45)}'
        . '.err,.ok,.warn-box{display:flex;gap:11px;align-items:flex-start;padding:15px 17px;border-radius:17px;margin:12px 0;overflow-wrap:anywhere;animation:card-in .35s ease both}'
        . '.err{background:var(--danger-bg);border:1px solid var(--danger-border);color:#fca5a5}'
        . '.ok{background:var(--ok-bg);border:1px solid var(--ok-border);color:#86efac}'
        . '.warn-box{background:var(--warn-bg);border:1px solid var(--warn-border);color:#fcd34d}'
        . '.alert-icon{width:21px;height:21px;flex:0 0 auto;margin-top:1px}'
        . '.muted{color:var(--muted);font-size:.94rem}'
        . '.table-wrap{overflow-x:auto;-webkit-overflow-scrolling:touch;border:1px solid var(--border);border-radius:17px;margin:14px 0}'
        . 'table{width:100%;border-collapse:collapse;font-size:.92rem}'
        . 'th{background:#0f1712;color:var(--muted);font-size:.76rem;text-transform:uppercase;letter-spacing:.05em}'
        . 'td,th{border-bottom:1px solid var(--border);padding:12px 14px;text-align:left;overflow-wrap:anywhere;vertical-align:top}'
        . 'tr:last-child td{border-bottom:0}'
        . '.badge{display:inline-flex;align-items:center;gap:5px;padding:3px 11px;border-radius:999px;font-size:.79rem;font-weight:750;white-space:nowrap}'
        . '.badge svg{width:12px;height:12px}'
        . '.badge.pass{background:var(--ok-bg);color:var(--ok);border:1px solid var(--ok-border)}'
        . '.badge.fail{background:var(--danger-bg);color:var(--danger);border:1px solid var(--danger-border)}'
        . '.badge.warn{background:var(--warn-bg);color:var(--warn);border:1px solid var(--warn-border)}'
        . '.pass{color:var(--ok);font-weight:700}.fail{color:var(--danger);font-weight:700}.warn{color:var(--warn);font-weight:700}'
        . 'code{background:var(--indigo-soft);color:var(--indigo-dark);padding:2px 7px;border-radius:7px;font-size:.88em;overflow-wrap:anywhere}'
        . '.status-icon{width:66px;height:66px;border-radius:22px;background:linear-gradient(140deg,#12291b,#0f2a1a);color:var(--indigo-dark);display:flex;align-items:center;justify-content:center;margin-bottom:18px;box-shadow:inset 0 0 0 1px #1a3a26}'
        . '.status-icon svg{width:31px;height:31px}'
        . '.status-icon.done{background:linear-gradient(140deg,#dcfce7,#f0fdf4);color:var(--ok);box-shadow:inset 0 0 0 1px var(--ok-border)}'
        . '#testDbResult{font-size:.93rem;font-weight:650;overflow-wrap:anywhere}'
        . '#testDbResult:not(:empty){display:inline-flex;align-items:center;min-height:42px;padding:8px 14px;border-radius:999px;background:#0f1712;border:1px solid var(--border)}'
        . '.foot{color:var(--faint);font-size:.88rem;text-align:center;margin-top:22px;overflow-wrap:anywhere}'
        . '@media(max-width:560px){.wrap{padding:24px 12px 46px}.card{padding:26px 18px;border-radius:22px}.card::before{left:22px;right:22px}.brand-name{font-size:1.24rem}.mark{width:47px;height:47px;border-radius:15px}.mark svg{width:24px;height:24px}.steps{margin-top:26px}.step-label{font-size:.6rem}.step-dot{width:29px;height:29px;font-size:.78rem}.step-dot svg{width:14px;height:14px}.steps::before,.steps::after{top:13.5px;left:20px;right:20px}.steps::after{right:auto;width:calc((100% - 40px)*var(--fill,0))}.actions{flex-direction:column;align-items:stretch}.actions .btn,form .btn{width:100%}form .btn{margin-bottom:8px}.actions .btn{margin-bottom:0}h1{font-size:1.38rem}td,th{padding:10px 11px}}'
        . '@media(prefers-reduced-motion:reduce){*,*::before,*::after{animation:none!important;transition:none!important;scroll-behavior:auto!important}.btn:hover,.step.on .step-dot{transform:none}}'
        . '</style></head><body><div class="wrap">'
        . '<div class="brand"><div class="mark"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12M7 10l5 5 5-5"/><path d="M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"/></svg></div><div class="brand-text"><div class="brand-name">Kebell Download</div><div class="brand-sub">Installer <span class="version-pill">v4.6</span></div></div></div>';
    $pct = (int)(($step - 1) / max(1, count($steps) - 1) * 100);
    echo '<div class="steps" style="--fill:' . ($pct / 100) . '">';
    foreach ($steps as $i => $label) {
        $n = $i + 1;
        $cls = $n === $step ? 'step on' : ($n < $step ? 'step done' : 'step');
        $dot = $n < $step ? '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>' : (string)$n;
        echo '<div class="' . $cls . '"><div class="step-dot">' . $dot . '</div><span class="step-label">' . kb_esc($label) . '</span></div>';
    }
    echo '</div>';
    echo '<p class="step-caption">Langkah ' . $step . ' dari ' . count($steps) . ' &middot; ' . kb_esc($steps[$step - 1]) . '</p>';
    echo '<div class="progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' . $pct . '" aria-label="Kemajuan instalasi"><div style="width:' . $pct . '%"></div></div>';
}

function kb_footer(): void
{
    echo '<p class="foot">Selesai? Hapus folder <code>install/</code> di File Manager.</p></div></body></html>';
}

// Jika sudah terinstal: blokir semua langkah kecuali halaman "sudah terinstal".
// Pengecualian: halaman ringkasan selesai (sesi 'done' dari instalasi yang
// baru saja berhasil) dan tombol "Kunci Installer" tetap boleh jalan,
// karena keduanya terjadi SETELAH config + lock ditulis di request itu.
$justFinished = !empty($_SESSION['kb_install']['done']);
$isLockPost = ($_SERVER['REQUEST_METHOD'] === 'POST') && (($_POST['action'] ?? '') === 'lock');
if ($installed && empty($_GET['locked']) && !$justFinished && !$isLockPost) {
    kb_header('Sudah Terinstal', 7);
    echo '<div class="card"><div class="status-icon done"><svg width="31" height="31" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg></div><h1>Sudah Terinstal</h1>'
        . '<p>Installer terkunci. Situs siap dipakai.</p>'
        . '<p class="muted">Instal ulang: hapus <code>install.lock</code> + <code>php/installed.lock</code> + <code>php/config.php</code> di File Manager, lalu buka lagi <code>/install/</code>.</p>'
        . '<p class="actions"><a class="btn" href="../?installed=1">Buka Website</a> <a class="btn btn-ghost" href="../#kebell-admin">Buka Admin</a></p></div>';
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
        if (!is_file($KB_ROOT . '/php/installed.lock')) {
            @file_put_contents($KB_ROOT . '/php/installed.lock', 'Kebell Download terinstal. Hapus file ini untuk instal ulang.' . "\n");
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
        // Server lisensi default: https://bridge.bayarkuy.web.id
        // (field license_server_url; field lama license_generator_url
        // tetap dibaca sebagai fallback bila diisi).
        $serverUrl = kb_clean($_POST['license_server_url'] ?? $_POST['license_generator_url'] ?? 'https://bridge.bayarkuy.web.id', 500);
        $generatorUrl = $serverUrl;
        $host = strtolower(explode(':', (string)($_SERVER['HTTP_HOST'] ?? ''))[0]);
        $license = null;
        if ($mode === 'key') {
            if ($key === '') {
                $errors[] = 'Masukkan kunci lisensi, atau pilih "Pakai trial 14 hari".';
            } elseif (!preg_match('/^(KD-[A-Za-z0-9]{4}-[A-Za-z0-9]{4}-[A-Za-z0-9]{4}-[A-Za-z0-9]{4}|(KD|KB1)\.[A-Za-z0-9_\-]+\.[A-Za-z0-9_\-]+|(KD-TRIAL|TRIAL)-[A-Za-z0-9\-]{8,64})$/', $key)) {
                $errors[] = 'Format kunci lisensi tidak dikenal. Kunci resmi ber-ID KD: KD-XXXX-XXXX-XXXX-XXXX, KD.… atau KD-TRIAL-...';
            } else {
                $isTrialKey = (bool)preg_match('/^(KD-TRIAL|TRIAL)-/i', $key);
                if ($isTrialKey || preg_match('/^KD-[A-Za-z0-9]{4}-/', $key)) {
                    $key = strtoupper($key);
                }
                $license = ['key' => $key, 'status' => $isTrialKey ? 'trial' : 'pending', 'expires_at' => null, 'trial' => $isTrialKey];
            }
        } else {
            // Trial lokal 14 hari: kunci dibuat di server ini, tanpa
            // tanda tangan generator. php/license.php hanya memeriksa
            // masa berlakunya. Ganti dengan kunci resmi sebelum habis.
            $trialKey = 'KD-TRIAL-' . strtoupper(bin2hex(random_bytes(8)));
            $license = ['key' => $trialKey, 'status' => 'trial', 'expires_at' => date('Y-m-d H:i:s', time() + 14 * 86400), 'trial' => true];
        }
        if ($generatorUrl !== '' && !filter_var($generatorUrl, FILTER_VALIDATE_URL)) {
            $errors[] = 'URL server lisensi tidak valid.';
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
                    $stmt->execute([':k' => 'license_server_url', ':v' => $generatorUrl]);
                    $stmt->execute([':k' => 'license_generator_url', ':v' => rtrim($generatorUrl, '/') . '/issue-token.php']);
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
            $errors[] = 'URL situs tidak valid.';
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
            if (function_exists('opcache_invalidate')) {
                @opcache_invalidate($cfgPath, true);
            }
            $lockText = 'Kebell Download terinstal pada ' . date('Y-m-d H:i:s') . ".\nHapus install.lock, php/installed.lock, dan php/config.php untuk instal ulang.\n";
            $rootLockOk = @file_put_contents($KB_ROOT . '/install.lock', $lockText) !== false && is_file($KB_ROOT . '/install.lock');
            $phpLockOk = @file_put_contents($KB_ROOT . '/php/installed.lock', $lockText) !== false && is_file($KB_ROOT . '/php/installed.lock');
            $htaccessOk = @file_put_contents($KB_INSTALL_DIR . '/.htaccess', "# Kebell Download — installer dikunci.\n# Hapus file ini bila ingin menginstal ulang (bersama install.lock).\nRequire all denied\n") !== false;
            $configOk = is_file($cfgPath) && str_contains((string)@file_get_contents($cfgPath), "'installed' => true");
            if (!$configOk || (!$rootLockOk && !$phpLockOk)) {
                $errors[] = 'Config/penanda instalasi gagal ditulis. Periksa hak akses folder root dan php/ (755/775), lalu klik Selesaikan lagi.';
            } elseif (!$htaccessOk) {
                $session['notice'] = 'Instalasi selesai, tetapi install/.htaccess gagal dikunci. Hapus folder install/ di File Manager.';
            }
            if ($errors) {
                // Jangan tampilkan halaman selesai bila penanda gagal:
                // status situs harus benar-benar terinstal dulu.
            } else {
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
    echo '<div class="err" role="alert"><svg width="18" height="18" class="alert-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 8v4M12 16h.01"/></svg><span>' . $e . '</span></div>';
}
if ($notice !== '') {
    echo '<div class="ok" role="status"><svg width="18" height="18" class="alert-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/></svg><span>' . kb_esc($notice) . '</span></div>';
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
    echo '<div class="card"><h1>Selamat Datang</h1>'
        . '<p class="muted">Buat database MySQL di cPanel, lalu lanjut.</p>'
        . '<h2>Cek Server</h2><div class="table-wrap"><table><tr><th>Persyaratan</th><th>Status</th><th>Keterangan</th></tr>';
    foreach ($checks as $c) {
        echo '<tr><td>' . kb_esc($c[0]) . '</td><td><span class="badge ' . ($c[1] ? 'pass' : 'fail') . '">' . ($c[1] ? '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>OK' : '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>Gagal') . '</span></td><td>' . kb_esc($c[2]) . '</td></tr>';
    }
    echo '</table></div>';
    if (!$allOk) {
        echo '<div class="err" role="alert"><svg width="18" height="18" class="alert-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 8v4M12 16h.01"/></svg><span>Ada syarat belum terpenuhi. Perbaiki di cPanel, lalu muat ulang halaman ini.</span></div>';
    }
    echo '<form method="post"><input type="hidden" name="csrf" value="' . $csrf . '"><input type="hidden" name="step" value="1">'
        . '<button class="btn" type="submit" ' . ($allOk ? '' : 'disabled') . '>Lanjut <svg width="18" height="18" class="btn-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg></button></form></div>';
} elseif ($step === 2) {
    echo '<div class="card"><h1>Koneksi Database</h1>'
        . '<p class="muted">Salin data dari cPanel, menu MySQL Databases.</p>'
        . '<form method="post" id="dbForm">'
        . '<input type="hidden" name="csrf" value="' . $csrf . '"><input type="hidden" name="step" value="2">'
        . '<label for="db_host">Host database</label><input id="db_host" name="db_host" value="' . kb_esc($db['host']) . '" required maxlength="255">'
        . '<label for="db_port">Port</label><input id="db_port" name="db_port" type="number" min="1" max="65535" value="' . (int)$db['port'] . '" required>'
        . '<label for="db_name">Nama database</label><input id="db_name" name="db_name" value="' . kb_esc($db['name']) . '" required maxlength="64" placeholder="contoh: username_kebell">'
        . '<label for="db_user">Username database</label><input id="db_user" name="db_user" value="' . kb_esc($db['user']) . '" required maxlength="100">'
        . '<label for="db_pass">Password database</label><input id="db_pass" name="db_pass" type="password" autocomplete="off">'
        . '<p><button class="btn btn-ghost" type="button" id="testDbBtn">Tes Koneksi</button> <span id="testDbResult" role="status"></span></p>'
        . '<p class="actions"><button class="btn" type="submit">Simpan &amp; Lanjut <svg width="18" height="18" class="btn-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg></button> <a class="btn btn-ghost" href="index.php?step=1"><svg width="18" height="18" class="btn-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 12H5M11 18l-6-6 6-6"/></svg> Kembali</a></p>'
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
        . 'r.style.color = d.ok ? "#16a34a" : "#dc2626";'
        . '}).catch(function () { r.textContent = "Tidak bisa menghubungi test-db.php."; r.style.color = "#dc2626"; });'
        . '});</script>';
} elseif ($step === 3) {
    $attempt = $session['import_attempt'] ?? null;
    echo '<div class="card"><h1>Import Database</h1>'
        . '<p class="muted">Database <strong>' . kb_esc($db['name']) . '</strong> terhubung. Pilih cara import:</p>';
    if ($attempt) {
        echo '<div class="ok" role="status"><svg width="18" height="18" class="alert-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/></svg><span>Import terakhir: ' . (int)$attempt['tables'] . ' tabel dibuat, ' . (int)$attempt['rows'] . ' baris disisipkan, ' . (int)$attempt['statements'] . ' pernyataan dijalankan.</span></div>';
    }
    echo '<form method="post" enctype="multipart/form-data">'
        . '<input type="hidden" name="csrf" value="' . $csrf . '"><input type="hidden" name="step" value="3">'
        . '<label class="choice"><input type="radio" name="import_mode" value="auto" checked><span><strong>Import otomatis</strong> — schema.sql + seed.sql (12 tabel, 12 APK).</span></label>'
        . '<label class="choice"><input type="radio" name="import_mode" value="upload"><span><strong>Upload .sql sendiri</strong> — maks 10 MB.</span></label>'
        . '<label for="sql_file">File .sql (hanya bila memilih upload)</label><input id="sql_file" name="sql_file" type="file" accept=".sql">'
        . '<p class="actions"><button class="btn" type="submit">Jalankan Import <svg width="18" height="18" class="btn-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg></button> <a class="btn btn-ghost" href="index.php?step=2"><svg width="18" height="18" class="btn-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 12H5M11 18l-6-6 6-6"/></svg> Kembali</a></p>'
        . '</form>'
        . '<p class="muted">Pernyataan berbahaya ditolak otomatis.</p></div>';
} elseif ($step === 4) {
    echo '<div class="card"><h1>Buat Admin</h1>'
        . '<p class="muted">Akun ini dipakai masuk panel admin.</p>'
        . '<form method="post">'
        . '<input type="hidden" name="csrf" value="' . $csrf . '"><input type="hidden" name="step" value="4">'
        . '<label for="admin_user">Username admin</label><input id="admin_user" name="admin_user" value="' . kb_esc($admin['username']) . '" required maxlength="100">'
        . '<label for="admin_pass">Password (minimal 8 karakter, huruf + angka)</label><input id="admin_pass" name="admin_pass" type="password" required minlength="8" autocomplete="new-password">'
        . '<label for="admin_pass2">Ulangi password</label><input id="admin_pass2" name="admin_pass2" type="password" required minlength="8" autocomplete="new-password">'
        . '<label for="admin_email">Email admin</label><input id="admin_email" name="admin_email" type="email" value="' . kb_esc($admin['email']) . '" maxlength="200">'
        . '<label for="site_name">Nama situs</label><input id="site_name" name="site_name" value="' . kb_esc($site['site_name']) . '" required maxlength="100">'
        . '<p class="actions"><button class="btn" type="submit">Buat Admin &amp; Lanjut <svg width="18" height="18" class="btn-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg></button> <a class="btn btn-ghost" href="index.php?step=3"><svg width="18" height="18" class="btn-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 12H5M11 18l-6-6 6-6"/></svg> Kembali</a></p>'
        . '</form></div>';
} elseif ($step === 5) {
    $lic = $session['license'] ?? null;
    echo '<div class="card"><h1>Lisensi</h1>'
        . '<p class="muted">Pilih trial atau tempel kunci resmi.</p>';
    if ($lic) {
        echo '<div class="ok" role="status"><svg width="18" height="18" class="alert-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/></svg><span>Lisensi tersimpan: <code>' . kb_esc($lic['key']) . '</code> (' . kb_esc($lic['status']) . ($lic['expires_at'] ? ', berlaku sampai ' . kb_esc($lic['expires_at']) : '') . ').</span></div>';
    }
    echo '<form method="post">'
        . '<input type="hidden" name="csrf" value="' . $csrf . '"><input type="hidden" name="step" value="5">'
        . '<label class="choice"><input type="radio" name="license_mode" value="trial" checked><span><strong>Trial 14 hari</strong> — kunci dibuat lokal, ganti sebelum habis.</span></label>'
        . '<label class="choice"><input type="radio" name="license_mode" value="key"><span><strong>Punya kunci</strong> — tempel kunci resmi ber-ID KD (KD-XXXX-… / KD.…).</span></label>'
        . '<label for="license_key">Kunci lisensi (bila memilih "Saya punya kunci")</label><input id="license_key" name="license_key" maxlength="500" placeholder="KD-XXXX-XXXX-XXXX-XXXX">'
        . '<label for="license_server_url">Server lisensi</label><input id="license_server_url" name="license_server_url" type="url" maxlength="500" value="https://bridge.bayarkuy.web.id">'
        . '<p class="actions"><button class="btn" type="submit">Simpan Lisensi &amp; Lanjut <svg width="18" height="18" class="btn-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg></button> <a class="btn btn-ghost" href="index.php?step=4"><svg width="18" height="18" class="btn-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 12H5M11 18l-6-6 6-6"/></svg> Kembali</a></p>'
        . '</form></div>';
} elseif ($step === 6) {
    echo '<div class="card"><h1>Pengaturan Situs</h1>'
        . '<form method="post">'
        . '<input type="hidden" name="csrf" value="' . $csrf . '"><input type="hidden" name="step" value="6">'
        . '<label for="site_name2">Nama web</label><input id="site_name2" name="site_name" value="' . kb_esc($site['site_name']) . '" required maxlength="100">'
        . '<label for="site_tagline">Tagline</label><input id="site_tagline" name="site_tagline" value="' . kb_esc($site['site_tagline']) . '" maxlength="200">'
        . '<label for="site_url">URL situs</label><input id="site_url" name="site_url" type="url" value="' . kb_esc($site['site_url']) . '" maxlength="500" placeholder="https://…">'
        . '<label for="contact_email">Email kontak</label><input id="contact_email" name="contact_email" type="email" value="' . kb_esc($site['contact_email']) . '" maxlength="200">'
        . '<label class="choice"><input type="checkbox" name="allow_registration" value="1"' . ($site['allow_registration'] === '1' ? ' checked' : '') . '><span>Izinkan pendaftaran pengunjung</span></label>'
        . '<p class="actions"><button class="btn" type="submit">Simpan Pengaturan <svg width="18" height="18" class="btn-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg></button> <a class="btn btn-ghost" href="index.php?step=5"><svg width="18" height="18" class="btn-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 12H5M11 18l-6-6 6-6"/></svg> Kembali</a></p>'
        . '</form></div>';
} else {
    $done = !empty($_GET['done']) || !empty($session['done']);
    $report = $session['import']['report'] ?? ['tables' => 0, 'rows' => 0];
    echo '<div class="card">' . ($done ? '<div class="status-icon done"><svg width="31" height="31" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg></div>' : '') . '<h1>' . ($done ? 'Selesai' : 'Siap Diselesaikan') . '</h1>';
    if (!$done) {
        echo '<p class="muted">Ringkasan:</p>'
            . '<div class="table-wrap"><table><tr><th>Item</th><th>Nilai</th></tr>'
            . '<tr><td>Database</td><td>' . kb_esc($db['name']) . ' di ' . kb_esc($db['host']) . ':' . (int)$db['port'] . '</td></tr>'
            . '<tr><td>Import</td><td>' . (int)$report['tables'] . ' tabel dibuat, ' . (int)$report['rows'] . ' baris disisipkan</td></tr>'
            . '<tr><td>Admin</td><td>' . kb_esc($admin['username']) . '</td></tr>'
            . '<tr><td>Nama situs</td><td>' . kb_esc($site['site_name']) . '</td></tr>'
            . '<tr><td>Lisensi</td><td>' . kb_esc((string)(($session['license']['key'] ?? '') . ' (' . ($session['license']['status'] ?? '-') . ($session['license']['expires_at'] ? ', sampai ' . $session['license']['expires_at'] : '') . ')')) . '</td></tr></table></div>'
            . '<p class="muted">Klik tombol di bawah untuk menulis config, membuat install.lock, dan mengunci installer.</p>'
            . '<form method="post"><input type="hidden" name="csrf" value="' . $csrf . '"><input type="hidden" name="step" value="7">'
            . '<button class="btn" type="submit">Selesaikan &amp; Kunci Installer</button> <a class="btn btn-ghost" href="index.php?step=6"><svg width="18" height="18" class="btn-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 12H5M11 18l-6-6 6-6"/></svg> Kembali</a></form>';
    } else {
        echo '<div class="ok" role="status"><svg width="18" height="18" class="alert-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/></svg><span>Instalasi berhasil. Installer terkunci.</span></div>'
            . '<p>Situs <strong>' . kb_esc($site['site_name']) . '</strong>, database <strong>' . kb_esc($db['name']) . '</strong>, admin <strong>' . kb_esc($admin['username']) . '</strong>.</p>'
            . '<p class="actions"><a class="btn" href="../?installed=1">Buka Website</a> <a class="btn btn-ghost" href="../#kebell-admin">Buka Admin</a></p>'
            . '<h2>Kunci Installer</h2>'
            . '<p class="muted">Hapus folder <code>install/</code> di File Manager untuk keamanan maksimal.</p>'
            . '<form method="post"><input type="hidden" name="csrf" value="' . $csrf . '"><input type="hidden" name="action" value="lock">'
            . '<button class="btn btn-ghost" type="submit">Kunci Installer Lagi</button></form>';
    }
    echo '</div>';
}

kb_footer();
