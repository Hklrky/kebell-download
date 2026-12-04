<?php
/**
 * Kebell Download — Tes koneksi database (AJAX, dipakai installer)
 * POST: csrf, db_host, db_port, db_name, db_user, db_pass
 * Balasan JSON: { ok, server_ok, db_ok, message }
 * Password tidak pernah ditulis ke log dan tidak pernah dikembalikan.
 */
declare(strict_types=1);

$KB_ROOT = dirname(__DIR__);
session_name('KEBELL_INSTALL');
session_start([
    'cookie_httponly' => true,
    'cookie_samesite' => 'Lax',
    'use_strict_mode' => true,
]);

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

function kb_test_json($data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

// Installer mati bila sudah terinstal.
if (is_file($KB_ROOT . '/install.lock')) {
    kb_test_json(['ok' => false, 'message' => 'Website sudah terinstal. Installer terkunci.'], 403);
}
$cfgFile = $KB_ROOT . '/php/config.php';
if (is_file($cfgFile) && !function_exists('kebell_config')) {
    require_once $cfgFile;
}
if (function_exists('kebell_config')) {
    $cfg = kebell_config();
    if (!empty($cfg['installed'])) {
        kb_test_json(['ok' => false, 'message' => 'Website sudah terinstal. Installer terkunci.'], 403);
    }
}

// CSRF.
$token = $_POST['csrf'] ?? null;
$expect = $_SESSION['kb_install']['csrf'] ?? '';
if (!is_string($token) || $expect === '' || !hash_equals($expect, $token)) {
    kb_test_json(['ok' => false, 'message' => 'Token keamanan tidak valid. Muat ulang halaman installer.'], 403);
}

// Rate limit: maks 10 percobaan per 10 menit per sesi.
$now = time();
$attempts = $_SESSION['kb_install']['test_attempts'] ?? [];
$attempts = array_values(array_filter($attempts, static function ($t) use ($now) {
    return ($now - (int)$t) < 600;
}));
if (count($attempts) >= 10) {
    kb_test_json(['ok' => false, 'message' => 'Terlalu banyak percobaan. Tunggu 10 menit lalu coba lagi.'], 429);
}
$attempts[] = $now;
$_SESSION['kb_install']['test_attempts'] = $attempts;

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    kb_test_json(['ok' => false, 'message' => 'Metode tidak diizinkan.'], 405);
}

$host = trim(strip_tags((string)($_POST['db_host'] ?? '')));
$port = (int)($_POST['db_port'] ?? 3306);
$name = trim(strip_tags((string)($_POST['db_name'] ?? '')));
$user = trim(strip_tags((string)($_POST['db_user'] ?? '')));
$pass = (string)($_POST['db_pass'] ?? '');

if ($host === '' || !preg_match('/^[A-Za-z0-9]([A-Za-z0-9.-]{0,253}[A-Za-z0-9])?$/', $host) && $host !== 'localhost') {
    kb_test_json(['ok' => false, 'message' => 'Host database tidak valid.'], 400);
}
if ($port < 1 || $port > 65535) {
    kb_test_json(['ok' => false, 'message' => 'Port harus 1–65535.'], 400);
}
if (!preg_match('/^[A-Za-z0-9_]{1,64}$/', $name)) {
    kb_test_json(['ok' => false, 'message' => 'Nama database hanya boleh huruf, angka, dan garis bawah.'], 400);
}
if ($user === '') {
    kb_test_json(['ok' => false, 'message' => 'Username database wajib diisi.'], 400);
}

try {
    $server = new PDO(
        'mysql:host=' . $host . ';port=' . $port . ';charset=utf8mb4',
        $user,
        $pass,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]
    );
    $server = null;
} catch (PDOException $e) {
    $msg = $e->getMessage();
    if (stripos($msg, 'Access denied') !== false || stripos($msg, '1045') !== false) {
        kb_test_json(['ok' => false, 'server_ok' => false, 'message' => 'Username atau password database salah.'], 200);
    }
    kb_test_json(['ok' => false, 'server_ok' => false, 'message' => 'Tidak bisa terhubung ke server database. Periksa host dan port (umumnya localhost:3306).'], 200);
}

try {
    $db = new PDO(
        'mysql:host=' . $host . ';port=' . $port . ';dbname=' . $name . ';charset=utf8mb4',
        $user,
        $pass,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]
    );
    $db = null;
} catch (PDOException $e) {
    $msg = $e->getMessage();
    if (stripos($msg, 'Unknown database') !== false || stripos($msg, '1049') !== false) {
        kb_test_json(['ok' => false, 'server_ok' => true, 'db_ok' => false, 'message' => 'Server terhubung, tapi database "' . $name . '" belum ada. Buat dulu di cPanel > MySQL Databases.'], 200);
    }
    kb_test_json(['ok' => false, 'server_ok' => true, 'db_ok' => false, 'message' => 'Server terhubung, tapi database tidak bisa dibuka. Periksa hak akses user ke database di cPanel.'], 200);
}

kb_test_json(['ok' => true, 'server_ok' => true, 'db_ok' => true, 'message' => 'Koneksi berhasil. Server dan database "' . $name . '" bisa diakses.']);
