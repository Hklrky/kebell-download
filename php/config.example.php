<?php
/**
 * Kebell Download — Contoh konfigurasi (TEMPLATE, bukan config aktif)
 *
 * File aktif adalah php/config.php — file itu DITULIS OTOMATIS oleh
 * installer di install/index.php saat pertama kali instalasi.
 * Jangan salin file ini menjadi config.php secara manual bila wizard
 * tersedia; pakai wizard di /install/ agar kredensial, admin, dan
 * pengaturan tersimpan dengan benar.
 *
 * Bila instalasi manual tetap diperlukan:
 *   1. Salin file ini menjadi php/config.php
 *   2. Isi 'installed' => true dan kredensial database di bawah
 *   3. Buat install.lock di root + php/installed.lock agar installer terkunci
 *
 * Urutan baca kredensial (bila memakai template ini):
 *   1. Environment (cPanel: SetEnv di .htaccess, atau panel hosting)
 *   2. File /home/username/kebell-config.php di LUAR public_html
 *      (isi file itu: <?php return ['db_host'=>'localhost', ...]; )
 *   3. Nilai default di bawah (hanya untuk pengembangan lokal).
 *
 * Di cPanel: buat database + user di "MySQL Databases", lalu isi
 * DB_NAME, DB_USER, DB_PASS lewat environment atau file di luar
 * public_html, lalu import database/schema.sql via phpMyAdmin
 * atau lewat wizard installer.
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
        // Tandai true hanya bila instalasi sudah selesai.
        'installed' => false,
        'db_host' => $fromFile['db_host'] ?? $env('KEBELL_DB_HOST', 'localhost'),
        'db_port' => (int)($fromFile['db_port'] ?? $env('KEBELL_DB_PORT', 3306)),
        'db_name' => $fromFile['db_name'] ?? $env('KEBELL_DB_NAME', 'kebell'),
        'db_user' => $fromFile['db_user'] ?? $env('KEBELL_DB_USER', ''),
        'db_pass' => $fromFile['db_pass'] ?? $env('KEBELL_DB_PASS', ''),
        'db_charset' => 'utf8mb4',
        // Batas halaman publik
        'per_page' => 12,
        // Nama cookie sesi admin
        'session_name' => 'KEBELL_ADMIN',
        // Lisensi (lihat php/license.php). Public key Ed25519/RSA
        // untuk verifikasi tanda tangan kunci resmi — BUKAN private
        // key; private key hanya ada di generator, jangan taruh di sini.
        // Kosong = tidak ada verifikasi tanda tangan public-key.
        'license_public_key' => $fromFile['license_public_key'] ?? $env('KEBELL_LICENSE_PUBLIC_KEY', ''),
        // Secret HMAC-SHA256 (alternatif bila tidak memakai public key).
        // Kosong = tidak ada verifikasi HMAC.
        'license_hmac_secret' => $fromFile['license_hmac_secret'] ?? $env('KEBELL_LICENSE_HMAC_SECRET', ''),
        // URL server lisensi (default: https://bridge.bayarkuy.web.id).
        // Semua panggilan verify/activate/issue-token memakai URL ini
        // (php/license.php menambah /verify.php, /activate.php,
        // /issue-token.php). Ubah lewat env KEBELL_LICENSE_SERVER_URL
        // atau settings license_server_url bila server pindah.
        'license_server_url' => $fromFile['license_server_url'] ?? $env('KEBELL_LICENSE_SERVER_URL', 'https://bridge.bayarkuy.web.id'),
        // URL endpoint generator lama (opsional, dipakai tombol
        // aktivasi online di php/license.php bila diisi penuh).
        'license_generator_url' => $fromFile['license_generator_url'] ?? $env('KEBELL_LICENSE_GENERATOR_URL', ''),
        // Versi produk — diikat ke kunci lisensi (payload "ver").
        'product_version' => $fromFile['product_version'] ?? $env('KEBELL_PRODUCT_VERSION', '1.1.0'),
        // Bila true: token kapabilitas HANYA dari server lisensi
        // (fail closed). Bila server tidak terjangkau, fitur yang
        // butuh token (unduh, mutasi admin, export) ditolak.
        // Default false = fallback token offline diizinkan (lebih
        // lemah, situs tetap jalan saat server lisensi mati).
        'license_require_server' => (bool)($fromFile['license_require_server'] ?? $env('KEBELL_LICENSE_REQUIRE_SERVER', false)),
        // Bila true: file lisensi wajib ter-encode (ionCube /
        // SourceGuardian). Default false (instalasi pengembangan).
        'license_require_encoded' => (bool)($fromFile['license_require_encoded'] ?? $env('KEBELL_LICENSE_REQUIRE_ENCODED', false)),
    ];
}
