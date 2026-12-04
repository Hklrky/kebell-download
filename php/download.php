<?php
/**
 * Kebell Download — Gateway unduhan bertoken (php/download.php)
 *
 * Link unduh ASLI tidak pernah dikirim ke browser. Yang dikirim
 * api.php hanya link gateway bertoken:
 *   php/download.php?app=<slug>&link=<id>&exp=<unix>&sig=<hmac>
 * Token per-link: HMAC-SHA256("<slug>:<id>:<exp>", token_lisensi),
 * berlaku 15 menit, terikat token kapabilitas lisensi (6 jam, lihat
 * php/license.php). Gateway memeriksa, baru 302 ke URL asli.
 *
 * Tanpa token lisensi yang valid: gateway menolak (403) — link yang
 * disalin dari browser lain / sesudah token habis tidak bisa dipakai.
 * Unduhan yang lolos dicatat ke tabel downloads + penghitung apps.
 *
 * Keamanan tambahan: URL asli tetap tersimpan di tabel app_links
 * (server saja); jangan pernah menulis URL asli ke HTML / JSON
 * publik selain lewat gateway ini.
 */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/license.php';

$slug = kebell_clean_text($_GET['app'] ?? '', 150);
$linkId = (int)($_GET['link'] ?? 0);
$exp = (int)($_GET['exp'] ?? 0);
$sig = kebell_clean_text($_GET['sig'] ?? '', 128);

function kebell_dl_deny(string $msg): void
{
    http_response_code(403);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><title>Link tidak valid</title></head><body>'
        . '<h1>Link unduh tidak valid</h1><p>' . htmlspecialchars($msg, ENT_QUOTES, 'UTF-8') . '</p>'
        . '<p>Link unduh hanya berlaku singkat dan butuh lisensi yang valid. Buka lagi halaman APK-nya dan tekan Unduh.</p>'
        . '<p><a href="../">Kembali ke situs</a></p></body></html>';
    exit;
}

if ($slug === '' || $linkId <= 0 || $exp <= 0 || $sig === '') {
    kebell_dl_deny('Parameter link tidak lengkap.');
}

$pdo = kebell_pdo();
if ($pdo === null) {
    kebell_dl_deny('Database belum dikonfigurasi.');
}

// 1) Lisensi + token kapabilitas harus valid.
$check = kebell_license_check($pdo);
if (!$check['valid']) {
    kebell_dl_deny('Lisensi tidak valid: ' . $check['reason']);
}
// 2) Integritas file inti: bila manifest ada dan ada file yang berubah,
//    gateway menolak (file inti mungkin sudah diutak-atik).
$integrity = kebell_license_check_integrity($pdo);
if ($integrity['status'] === 'mismatch' || $integrity['status'] === 'bad_signature') {
    kebell_dl_deny('Integritas file inti gagal: ' . $integrity['reason']);
}
// 3) Token per-link (HMAC + masa berlaku 15 menit).
if (!kebell_license_verify_link_token($pdo, $slug, $linkId, $exp, $sig)) {
    kebell_dl_deny('Token link kedaluwarsa / tidak cocok. Minta link baru dari halaman APK.');
}

// 4) Ambil URL asli dari database (tidak pernah dikirim mentah ke publik).
$stmt = $pdo->prepare('SELECT l.url, l.kind, a.id AS app_id FROM app_links l JOIN apps a ON a.id = l.app_id WHERE l.id = :id AND a.slug = :slug AND a.is_active = 1 AND l.is_active = 1 LIMIT 1');
$stmt->execute([':id' => $linkId, ':slug' => $slug]);
$row = $stmt->fetch();
if (!$row || !kebell_valid_url((string)$row['url'])) {
    kebell_dl_deny('Link unduh tidak ditemukan / tidak valid.');
}

// 5) Catat unduhan, lalu redirect ke URL asli.
try {
    $pdo->prepare('INSERT INTO downloads (app_id, link_kind, user_agent) VALUES (:id, :kind, :ua)')
        ->execute([':id' => $row['app_id'], ':kind' => $row['kind'], ':ua' => substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255)]);
    $pdo->prepare('UPDATE apps SET downloads = downloads + 1 WHERE id = :id')->execute([':id' => $row['app_id']]);
} catch (Throwable $e) {
    // Pencatatan gagal bukan alasan menggagalkan unduhan yang sah.
    error_log('Kebell download gateway: gagal mencatat (' . $e->getMessage() . ')');
}

header('Location: ' . $row['url'], true, 302);
exit;
