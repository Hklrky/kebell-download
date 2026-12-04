<?php
/**
 * Kebell Download — Konfigurasi aktif.
 *
 * File ini DITULIS OTOMATIS oleh installer di install/index.php
 * saat pertama kali instalasi. Isi awal di bawah ini berarti
 * BELUM TERINSTAL: database kosong, 'installed' => false.
 * Buka /install/ di browser untuk menjalankan wizard.
 *
 * Jangan edit manual bila wizard tersedia. Untuk instal ulang,
 * hapus install.lock, php/installed.lock, dan file ini, lalu buka lagi /install/.
 */

function kebell_config(): array
{
    return [
        'installed' => false,
        'db_host' => 'localhost',
        'db_port' => 3306,
        'db_name' => '',
        'db_user' => '',
        'db_pass' => '',
        'db_charset' => 'utf8mb4',
        'per_page' => 12,
        'session_name' => 'KEBELL_ADMIN',
    ];
}
