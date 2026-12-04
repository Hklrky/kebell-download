<?php
/**
 * Kebell Download — Konfigurasi
 *
 * JANGAN hardcode password di file ini pada server produksi.
 * Urutan baca kredensial:
 *   1. Environment (cPanel: SetEnv di .htaccess, atau panel hosting)
 *   2. File /home/username/kebell-config.php di LUAR public_html
 *      (isi file itu: <?php return ['db_host'=>'localhost', ...]; )
 *   3. Nilai default di bawah (hanya untuk pengembangan lokal).
 *
 * Di cPanel: buat database + user di "MySQL Databases", lalu isi
 * DB_NAME, DB_USER, DB_PASS lewat environment atau file di luar
 * public_html, lalu import database/schema.sql via phpMyAdmin.
 */

function kebell_config(): array
{
    $fromFile = [];
    // File konfigurasi di luar public_html (opsional, paling aman).
    $candidates = [
        dirname(__DIR__, 2) . '/kebell-config.php',
        dirname(__DIR__) . '/kebell-config.php',
        __DIR__ . '/config.local.php',
    ];
    foreach ($candidates as $path) {
        if (is_file($path)) {
            $loaded = require $path;
            if (is_array($loaded)) {
                $fromFile = $loaded;
                break;
            }
        }
    }

    $env = static function (string $name, $default = null) {
        $value = getenv($name);
        return ($value === false || $value === '') ? $default : $value;
    };

    return [
        'db_host' => $fromFile['db_host'] ?? $env('KEBELL_DB_HOST', 'localhost'),
        'db_name' => $fromFile['db_name'] ?? $env('KEBELL_DB_NAME', 'kebell'),
        'db_user' => $fromFile['db_user'] ?? $env('KEBELL_DB_USER', ''),
        'db_pass' => $fromFile['db_pass'] ?? $env('KEBELL_DB_PASS', ''),
        'db_charset' => 'utf8mb4',
        // Batas halaman publik
        'per_page' => 12,
        // Nama cookie sesi admin
        'session_name' => 'KEBELL_ADMIN',
    ];
}
