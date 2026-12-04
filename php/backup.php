<?php
/**
 * Kebell Download — Backup database + file (php/backup.php)
 *
 *   GET php/backup.php?action=download&csrf=<token sesi admin>
 *       Membuat backup baru (SQL + data/apps.json dalam satu ZIP),
 *       lalu mengunduhnya. Token = $_SESSION['admin_token'] yang
 *       dibuat saat login admin (dipakai juga sebagai token CSRF
 *       untuk aksi ini; dibandingkan dengan hash_equals).
 *   GET php/backup.php?action=list&csrf=...
 *       JSON daftar backup yang tersimpan di storage/backups/.
 *   POST php/backup.php?action=delete&csrf=...&file=kebell-....zip
 *       Hapus satu file backup (nama file dibersihkan ke basename).
 *
 * Syarat: sesi admin aktif (admin_id + admin_token). Tanpa itu: 401.
 * Isi ZIP: kebell-backup.sql (CREATE TABLE + INSERT per tabel,
 * diekspor lewat PDO — bukan mysqldump biner, supaya jalan di
 * hosting bersama cPanel tanpa akses shell) + data/apps.json +
 * README.txt. File php/config.php TIDAK ikut (berisi password
 * database). Folder storage/backups/ diproteksi .htaccess deny.
 * Retensi: file lebih tua dari 7 hari dihapus, dan hanya 5 file
 * terbaru yang disimpan — pembersihan jalan tiap kali backup dibuat.
 */
require_once __DIR__ . '/db.php';

$cfg = kebell_config();
session_name($cfg['session_name']);
session_start([
    'cookie_httponly' => true,
    'cookie_samesite' => 'Lax',
    'use_strict_mode' => true,
]);

$action = kebell_clean_text($_GET['action'] ?? 'download', 30);
$csrf = (string)($_GET['csrf'] ?? $_POST['csrf'] ?? '');

if (empty($_SESSION['admin_id']) || empty($_SESSION['admin_token'])) {
    kebell_json(['ok' => false, 'error' => 'Belum login admin'], 401);
}
if ($csrf === '' || !hash_equals((string)$_SESSION['admin_token'], $csrf)) {
    kebell_json(['ok' => false, 'error' => 'Token keamanan tidak valid'], 403);
}
if (time() - (int)($_SESSION['admin_login_at'] ?? 0) > 1800) {
    $_SESSION = [];
    session_destroy();
    kebell_json(['ok' => false, 'error' => 'Sesi habis (30 menit), login lagi'], 401);
}

$pdo = kebell_pdo();
if ($pdo === null) {
    kebell_json(['ok' => false, 'error' => 'Database belum dikonfigurasi'], 503);
}

$root = dirname(__DIR__);
$backupDir = $root . '/storage/backups';
if (!is_dir($backupDir)) {
    @mkdir($backupDir, 0755, true);
    @file_put_contents($backupDir . '/.htaccess', "Require all denied\n");
    @file_put_contents($backupDir . '/index.html', '');
}

function kebell_backup_tables(PDO $pdo): array
{
    $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_NUM);
    $out = [];
    foreach ($tables as $row) {
        $out[] = (string)$row[0];
    }
    sort($out);
    return $out;
}

/** Ekspor satu tabel ke SQL: CREATE TABLE + INSERT per baris (PDO). */
function kebell_backup_table_sql(PDO $pdo, string $table): string
{
    $safe = '`' . str_replace('`', '', $table) . '`';
    $out = "-- Tabel: $table\n";
    $create = $pdo->query("SHOW CREATE TABLE $safe")->fetch(PDO::FETCH_NUM);
    if ($create) {
        $out .= "DROP TABLE IF EXISTS $safe;\n" . $create[1] . ";\n\n";
    }
    $rows = $pdo->query("SELECT * FROM $safe")->fetchAll(PDO::FETCH_NUM);
    if (!$rows) {
        return $out;
    }
    $cols = $pdo->query("SHOW COLUMNS FROM $safe")->fetchAll(PDO::FETCH_COLUMN);
    $colList = implode(', ', array_map(static function ($c) {
        return '`' . str_replace('`', '', (string)$c) . '`';
    }, $cols));
    $chunks = array_chunk($rows, 100);
    foreach ($chunks as $chunk) {
        $values = [];
        foreach ($chunk as $row) {
            $cells = [];
            foreach ($row as $v) {
                $cells[] = $v === null ? 'NULL' : $pdo->quote((string)$v);
            }
            $values[] = '(' . implode(', ', $cells) . ')';
        }
        $out .= "INSERT INTO $safe ($colList) VALUES\n" . implode(",\n", $values) . ";\n";
    }
    return $out . "\n";
}

/** Hapus backup lebih tua dari 7 hari, simpan maks 5 file terbaru. */
function kebell_backup_prune(string $dir): array
{
    $files = glob($dir . '/kebell-backup-*.zip') ?: [];
    $files = array_merge($files, glob($dir . '/kebell-backup-*.sql') ?: []);
    usort($files, static function ($a, $b) {
        return filemtime($b) <=> filemtime($a);
    });
    $deleted = [];
    foreach ($files as $i => $file) {
        $old = (time() - filemtime($file)) > 7 * 86400;
        if ($old || $i >= 5) {
            if (@unlink($file)) {
                $deleted[] = basename($file);
            }
        }
    }
    return $deleted;
}

function kebell_backup_list(string $dir): array
{
    $files = array_merge(glob($dir . '/kebell-backup-*.zip') ?: [], glob($dir . '/kebell-backup-*.sql') ?: []);
    usort($files, static function ($a, $b) {
        return filemtime($b) <=> filemtime($a);
    });
    return array_map(static function ($f) {
        return ['file' => basename($f), 'size' => filesize($f), 'created_at' => date('Y-m-d H:i:s', filemtime($f))];
    }, $files);
}

if ($action === 'list') {
    kebell_json(['ok' => true, 'backups' => kebell_backup_list($backupDir)]);
}

if ($action === 'delete') {
    $file = basename((string)($_POST['file'] ?? $_GET['file'] ?? ''));
    if ($file === '' || !preg_match('/^kebell-backup-[0-9\-_]+\.(zip|sql)$/', $file) || !is_file($backupDir . '/' . $file)) {
        kebell_json(['ok' => false, 'error' => 'File backup tidak ditemukan'], 404);
    }
    @unlink($backupDir . '/' . $file);
    try {
        $pdo->prepare('INSERT INTO activity_logs (admin_id, action, detail) VALUES (:a, \'hapus_backup\', :d)')
            ->execute([':a' => (int)$_SESSION['admin_id'], ':d' => $file]);
    } catch (Throwable $e) {
    }
    kebell_json(['ok' => true, 'deleted' => $file]);
}

if ($action !== 'download') {
    kebell_json(['ok' => false, 'error' => 'Aksi tidak dikenal'], 400);
}

// --- Buat backup ---
$stamp = date('Y-m-d_H-i-s');
$sql = "-- Kebell Download — Backup database\n"
    . "-- Dibuat: " . date('Y-m-d H:i:s') . " (WIB server)\n"
    . "-- Cara restore: mysql -u USER -p NAMA_DB < kebell-backup.sql\n"
    . "-- SET FOREIGN_KEY_CHECKS=0;\n\nSET FOREIGN_KEY_CHECKS=0;\n\n";
foreach (kebell_backup_tables($pdo) as $table) {
    $sql .= kebell_backup_table_sql($pdo, $table);
}
$sql .= "SET FOREIGN_KEY_CHECKS=1;\n";

$zipName = 'kebell-backup-' . $stamp . '.zip';
$zipPath = $backupDir . '/' . $zipName;
$madeZip = false;
if (class_exists('ZipArchive')) {
    $zip = new ZipArchive();
    if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true) {
        $zip->addFromString('kebell-backup.sql', $sql);
        $appsJson = @file_get_contents($root . '/data/apps.json');
        if ($appsJson !== false) {
            $zip->addFromString('data/apps.json', $appsJson);
        }
        $zip->addFromString('README.txt', "Kebell Download — Backup " . date('Y-m-d H:i:s') . "\n"
            . "Isi: kebell-backup.sql (semua tabel) + data/apps.json.\n"
            . "Restore SQL: mysql -u USER -p NAMA_DB < kebell-backup.sql\n"
            . "File php/config.php TIDAK ikut backup (berisi password database).\n"
            . "Simpan file ini di tempat aman, jangan di folder publik.\n");
        $madeZip = $zip->close();
    }
}
if (!$madeZip) {
    // Fallback tanpa ZipArchive: unduh SQL polos (tidak disimpan).
    $sqlName = 'kebell-backup-' . $stamp . '.sql';
    try {
        $pdo->prepare('INSERT INTO activity_logs (admin_id, action, detail) VALUES (:a, \'backup\', :d)')
            ->execute([':a' => (int)$_SESSION['admin_id'], ':d' => 'Backup SQL polos (ZipArchive tidak ada): ' . $sqlName]);
    } catch (Throwable $e) {
    }
    header('Content-Type: application/sql; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $sqlName . '"');
    header('Content-Length: ' . strlen($sql));
    echo $sql;
    exit;
}

$pruned = kebell_backup_prune($backupDir);
try {
    $pdo->prepare('INSERT INTO activity_logs (admin_id, action, detail) VALUES (:a, \'backup\', :d)')
        ->execute([':a' => (int)$_SESSION['admin_id'], ':d' => 'Backup database dibuat: ' . $zipName . (count($pruned) ? ' (hapus lama: ' . implode(', ', $pruned) . ')' : '')]);
} catch (Throwable $e) {
}

header('Content-Type: application/zip');
header('Content-Disposition: attachment; filename="' . $zipName . '"');
header('Content-Length: ' . filesize($zipPath));
header('X-Content-Type-Options: nosniff');
readfile($zipPath);
exit;
