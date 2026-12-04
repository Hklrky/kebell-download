<?php
/**
 * Kebell Download — Koneksi database (PDO, MySQL)
 * Selalu pakai prepared statement. Jangan pernah menempel nilai
 * dari pengguna langsung ke dalam string SQL.
 */
require_once __DIR__ . '/config.php';

/**
 * True bila instalasi sudah selesai: ada install.lock di root,
 * php/installed.lock, ATAU php/config.php berisi
 * 'installed' => true (ditulis installer). Dua penanda file
 * membuat status tidak kembali "belum terinstal" hanya karena
 * config template tertimpa saat update/deploy.
 * Selama belum terinstal, semua endpoint memakai fallback JSON
 * dan js/app.js mengarahkan pengunjung ke install/.
 */
function kebell_is_installed(): bool
{
    if (is_file(dirname(__DIR__) . '/install.lock') || is_file(__DIR__ . '/installed.lock')) {
        return true;
    }
    $cfg = kebell_config();
    return !empty($cfg['installed']);
}

function kebell_pdo(): ?PDO
{
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }
    $cfg = kebell_config();
    if (empty($cfg['installed']) || $cfg['db_user'] === '' || $cfg['db_name'] === '') {
        return null; // Belum terinstal / kredensial belum diisi -> pemanggil pakai fallback JSON.
    }
    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=%s',
        $cfg['db_host'],
        (int)($cfg['db_port'] ?? 3306),
        $cfg['db_name'],
        $cfg['db_charset']
    );
    try {
        $pdo = new PDO($dsn, $cfg['db_user'], $cfg['db_pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    } catch (PDOException $e) {
        error_log('Kebell DB: ' . $e->getMessage());
        return null;
    }
    return $pdo;
}

function kebell_json($data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    // Respons API dinamis (terutama status instalasi/lisensi) tidak
    // boleh di-cache browser/proxy: cache lama "installed:false"
    // membuat situs yang sudah terinstal kembali ke installer.
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function kebell_clean_text($value, int $max = 200): string
{
    $value = is_string($value) ? trim($value) : '';
    $value = strip_tags($value);
    return mb_substr($value, 0, $max, 'UTF-8');
}

function kebell_valid_url(string $url): bool
{
    if ($url === '' || strlen($url) > 500) {
        return false;
    }
    $parts = parse_url($url);
    if (!$parts || !isset($parts['scheme'], $parts['host'])) {
        return false;
    }
    if (!in_array(strtolower($parts['scheme']), ['http', 'https'], true)) {
        return false;
    }
    return true;
}
