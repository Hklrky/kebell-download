<?php
/**
 * Kebell Download — Klien lisensi (php/license.php)
 *
 * Tugas file ini:
 *   1. Membaca kunci lisensi dari settings / tabel licenses.
 *   2. Memverifikasi kunci resmi: tanda tangan HMAC-SHA256 atau
 *      Ed25519/RSA (openssl_verify) dengan public key dari config
 *      ('license_public_key') atau settings, lalu cek domain
 *      ($_SERVER['HTTP_HOST']) dan masa berlaku.
 *   3. Memverifikasi kunci trial: kunci trial dibuat lokal
 *      (installer langkah 5 / seed) tanpa tanda tangan generator —
 *      yang diperiksa hanya masa berlakunya (14 hari).
 *   4. Cache hasil verifikasi 6 jam di settings
 *      (license_cache_until / license_cache_status) + kolom
 *      licenses.last_verified_at, supaya tidak verifikasi tiap request.
 *   5. Halaman aktivasi: form masukkan kunci + tombol aktivasi
 *      online ke server lisensi (license_server_url, default
 *      https://bridge.bayarkuy.web.id, endpoint issue-token.php),
 *      fallback verifikasi offline dengan public key.
 *   6. Aturan pakai: panel admin DIBLOKIR bila lisensi tidak valid,
 *      situs publik TETAP TAMPIL dengan banner "Lisensi tidak valid"
 *      (lihat kebell_license_banner_html()).
 *
 * Format kunci resmi baru: KD.<payload>.<tanda> dan kunci
 * terdaftar dari generator: KD-XXXX-XXXX-XXXX-XXXX.
 *   payload = JSON base64url: {"product":"kebell-download",
 *     "domain":"contoh.com" atau "*", "exp":1735689600, "trial":false}
 *   tanda   = base64url dari HMAC-SHA256(payload, secret) ATAU
 *     tanda tangan Ed25519/RSA atas payload (openssl_verify).
 * Format kunci trial baru: KD-TRIAL-<16+ karakter hex/angka>.
 * Kunci lama KB1.<payload>.<tanda> dan TRIAL-... tetap diterima
 * supaya lisensi yang sudah terpasang tidak mati.
 *
 * CATATAN JUJUR: lisensi ini menghambat pemakaian tanpa kunci dan
 * memberi jalan aktivasi yang jelas, tetapi pemeriksaan lisensi di
 * sisi server yang kodenya ada di server yang sama TIDAK PERNAH
 * bisa 100% anti-crack — siapa pun yang punya akses file server
 * bisa membaca dan mengubah pemeriksaannya. Jangan klaim sebaliknya.
 * Kunci generator (secret / private key) JANGAN PERNAH disimpan di
 * server ini; yang disimpan di sini hanya public key / HMAC secret
 * sisi verifikasi, dan itu pun sebaiknya lewat config di luar
 * public_html (lihat php/config.example.php).
 *
 * PENGERASAN (lapisan anti-crack, lihat SECURITY.md):
 *   - Token kapabilitas berumur pendek (6 jam, format baru KD2.*; token lama KB2.* tetap diterima): fitur
 *     penting (link unduh asli, mutasi admin, export server) butuh
 *     token dari server lisensi, bukan cuma cek kunci sekali.
 *   - Link unduh ditokenisasi lewat php/download.php (HMAC per-link
 *     + masa berlaku 15 menit, terikat token lisensi) — tanpa token
 *     valid, link asli tidak pernah keluar dari server.
 *   - Cek lisensi tersebar: api.php, admin-api.php, installer, dan
 *     halaman admin semuanya memanggil verifikasi (cache pendek).
 *   - Integritas file inti: hash SHA-256 di php/integrity.json,
 *     dicek di beberapa tempat; manifest idealnya ditandatangani
 *     server lisensi saat aktivasi.
 *   - Deteksi encoding (ionCube / SourceGuardian) + opsi wajib
 *     ter-encode (config license_require_encoded).
 *   - Setiap verifikasi dicatat (hash kunci, domain, IP, waktu) di
 *     tabel license_verifications; 1 kunci di >max_domains domain
 *     dalam 24 jam -> lisensi ditangguhkan otomatis.
 */
require_once __DIR__ . '/db.php';

define('KEBELL_LICENSE_CACHE_SECONDS', 6 * 3600);
define('KEBELL_LICENSE_TRIAL_DAYS', 14);
define('KEBELL_PRODUCT_VERSION', '1.1.0');
define('KEBELL_LICENSE_TOKEN_SECONDS', 6 * 3600);
define('KEBELL_LICENSE_LINK_SECONDS', 15 * 60);
define('KEBELL_LICENSE_MAX_DOMAINS', 3);

/** Versi produk yang diikat ke kunci lisensi (dari config bila ada). */
function kebell_license_product_version(): string
{
    $cfg = kebell_config();
    $v = (string)($cfg['product_version'] ?? '');
    return $v !== '' ? $v : KEBELL_PRODUCT_VERSION;
}

function kebell_license_b64url_decode(string $s): string|false
{
    $s = strtr($s, '-_', '+/');
    $pad = strlen($s) % 4;
    if ($pad) {
        $s .= str_repeat('=', 4 - $pad);
    }
    return base64_decode($s, true);
}

function kebell_license_b64url_encode(string $s): string
{
    return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
}

/** Kunci trial baru KD-TRIAL-...; format lama TRIAL-... tetap sah. */
function kebell_license_is_trial_key(string $key): bool
{
    return (bool)preg_match('/^(KD-TRIAL|TRIAL)-[A-Za-z0-9\-]{8,64}$/', trim($key));
}

/** Kunci terdaftar dari generator the-lisensi untuk Kebell: KD-XXXX-... */
function kebell_license_is_registered_key(string $key): bool
{
    return (bool)preg_match('/^KD-[A-Z0-9]{4}-[A-Z0-9]{4}-[A-Z0-9]{4}-[A-Z0-9]{4}$/', strtoupper(trim($key)));
}

/** Normalisasi kunci yang tidak peka huruf besar/kecil (KD terdaftar/trial). */
function kebell_license_normalize_key(string $key): string
{
    $key = trim($key);
    if (kebell_license_is_registered_key($key) || kebell_license_is_trial_key($key)) {
        return strtoupper($key);
    }
    return $key;
}

/** Semua format kunci yang diterima: KD baru + KB1/TRIAL lama. */
function kebell_license_key_format_valid(string $key): bool
{
    $key = kebell_license_normalize_key($key);
    return kebell_license_is_registered_key($key)
        || kebell_license_is_trial_key($key)
        || (bool)preg_match('/^(KD|KB1)\.[A-Za-z0-9_\-]+\.[A-Za-z0-9_\-]+$/', $key);
}

/** Host situs tanpa port, untuk binding domain lisensi/token. */
function kebell_license_host(): string
{
    $host = strtolower(trim((string)($_SERVER['HTTP_HOST'] ?? '')));
    if (str_starts_with($host, '[')) {
        $end = strpos($host, ']');
        return $end === false ? trim($host, '[]') : substr($host, 1, $end - 1);
    }
    return explode(':', $host)[0];
}

/** POST JSON ke server lisensi; null bila tidak terjangkau/bukan JSON. */
function kebell_license_post_json(string $url, array $payload): ?array
{
    if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL)) {
        return null;
    }
    $ctx = stream_context_create(['http' => [
        'method' => 'POST',
        'header' => "Content-Type: application/json\r\nAccept: application/json\r\n",
        'content' => (string)json_encode($payload, JSON_UNESCAPED_SLASHES),
        'timeout' => 10,
        'ignore_errors' => true,
    ]]);
    $raw = @file_get_contents($url, false, $ctx);
    if ($raw === false) {
        return null;
    }
    $data = json_decode($raw, true);
    return is_array($data) ? $data : null;
}

/** Ambil semua pengaturan license_* dari tabel settings. */
function kebell_license_settings(PDO $pdo): array
{
    try {
        $rows = $pdo->query("SELECT `key`, `value` FROM settings WHERE `key` LIKE 'license_%'")->fetchAll(PDO::FETCH_KEY_PAIR);
        return is_array($rows) ? $rows : [];
    } catch (Throwable $e) {
        return [];
    }
}

/**
 * URL dasar server lisensi. Urutan: settings license_server_url ->
 * config license_server_url -> env KEBELL_LICENSE_SERVER_URL ->
 * default https://bridge.bayarkuy.web.id. Bila semuanya kosong /
 * tidak valid, kembali ke default (bukan string kosong), supaya
 * panggilan verify/activate/issue-token selalu punya tujuan.
 * license_generator_url lama (bila berisi URL dasar tanpa .php)
 * dipakai sebagai fallback sebelum default.
 */
function kebell_license_server_url(?PDO $pdo = null): string
{
    $url = '';
    if ($pdo !== null) {
        $settings = kebell_license_settings($pdo);
        $url = trim((string)($settings['license_server_url'] ?? ''));
    }
    if ($url === '') {
        $cfg = kebell_config();
        $url = trim((string)($cfg['license_server_url'] ?? ''));
    }
    if ($url === '' && $pdo !== null) {
        $settings = kebell_license_settings($pdo);
        $legacy = trim((string)($settings['license_generator_url'] ?? ''));
        if ($legacy !== '' && !str_ends_with(strtolower($legacy), '.php') && filter_var($legacy, FILTER_VALIDATE_URL)) {
            $url = $legacy;
        }
    }
    if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL)) {
        $url = 'https://bridge.bayarkuy.web.id';
    }
    return rtrim($url, '/');
}

/** Endpoint server lisensi: verify.php / activate.php / issue-token.php. */
function kebell_license_endpoint(string $file, ?PDO $pdo = null): string
{
    return kebell_license_server_url($pdo) . '/' . ltrim($file, '/');
}

function kebell_license_public_key(PDO $pdo): string
{
    $cfg = kebell_config();
    $fromCfg = (string)($cfg['license_public_key'] ?? '');
    if ($fromCfg !== '') {
        return $fromCfg;
    }
    $settings = kebell_license_settings($pdo);
    return (string)($settings['license_public_key'] ?? '');
}

function kebell_license_hmac_secret(PDO $pdo): string
{
    $cfg = kebell_config();
    $fromCfg = (string)($cfg['license_hmac_secret'] ?? '');
    if ($fromCfg !== '') {
        return $fromCfg;
    }
    $settings = kebell_license_settings($pdo);
    return (string)($settings['license_hmac_secret'] ?? '');
}

/** Tulis satu pengaturan lisensi (pola VALUES(), lihat HY093). */
function kebell_license_save_setting(PDO $pdo, string $key, string $value): void
{
    $stmt = $pdo->prepare('INSERT INTO settings (`key`, `value`) VALUES (:k, :v) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)');
    $stmt->execute([':k' => $key, ':v' => $value]);
}

/** Cari baris licenses terbaru untuk sebuah kunci (null bila tabel tidak ada). */
function kebell_license_row(PDO $pdo, string $key): ?array
{
    try {
        $stmt = $pdo->prepare('SELECT * FROM licenses WHERE license_key = :k ORDER BY id DESC LIMIT 1');
        $stmt->execute([':k' => $key]);
        $row = $stmt->fetch();
        return $row ?: null;
    } catch (Throwable $e) {
        return null;
    }
}

/**
 * Verifikasi satu tanda tangan atas $data. Mendukung public key PEM
 * (Ed25519/RSA/EC via openssl_verify), public key Ed25519 mentah
 * base64 32 byte (sodium), dan HMAC-SHA256 bila secret tersedia.
 * Dipakai untuk kunci KD.*/KB1.* dan token KD2.*/KB2.*/server.
 */
function kebell_license_verify_signature_data(string $data, string $sigRaw, PDO $pdo): bool
{
    $pubKey = trim(kebell_license_public_key($pdo));
    if ($pubKey !== '') {
        $pem = $pubKey;
        if (!str_contains($pem, 'PUBLIC KEY')) {
            $decoded = base64_decode($pubKey, true);
            if ($decoded !== false && str_contains($decoded, 'PUBLIC KEY')) {
                $pem = $decoded;
            } elseif ($decoded !== false && strlen($decoded) === 32 && function_exists('sodium_crypto_sign_verify_detached')) {
                try {
                    if (sodium_crypto_sign_verify_detached($sigRaw, $data, $decoded)) {
                        return true;
                    }
                } catch (Throwable $e) {
                }
            }
        }
        if (str_contains($pem, 'PUBLIC KEY') && function_exists('openssl_verify')) {
            if (@openssl_verify($data, $sigRaw, $pem, OPENSSL_ALGO_SHA256) === 1) {
                return true;
            }
            // Ed25519 PEM di OpenSSL memakai algoritme 0 (PureEdDSA).
            if (@openssl_verify($data, $sigRaw, $pem, 0) === 1) {
                return true;
            }
        }
    }
    $secret = kebell_license_hmac_secret($pdo);
    if ($secret !== '') {
        $expect = hash_hmac('sha256', $data, $secret, true);
        if (hash_equals($expect, $sigRaw)) {
            return true;
        }
    }
    return false;
}

function kebell_license_verify_signature(string $dataB64, string $sigRaw, PDO $pdo): bool
{
    return kebell_license_verify_signature_data($dataB64, $sigRaw, $pdo);
}

/**
 * Verifikasi tanda tangan kunci resmi KD.<payload>.<tanda> (KB1 lama tetap diterima).
 * Mengembalikan ['valid'=>bool, 'reason'=>string, 'expires_at'=>?string, 'domain'=>string].
 */
function kebell_license_verify_signed(string $key, string $host, PDO $pdo): array
{
    $parts = explode('.', $key);
    if (count($parts) !== 3 || !in_array($parts[0], ['KD', 'KB1'], true)) {
        return ['valid' => false, 'reason' => 'Format kunci tidak dikenal (harus KD.<data>.<tanda> atau KD-XXXX-XXXX-XXXX-XXXX).', 'expires_at' => null, 'domain' => ''];
    }
    $payloadRaw = kebell_license_b64url_decode($parts[1]);
    $sigRaw = kebell_license_b64url_decode($parts[2]);
    if ($payloadRaw === false || $sigRaw === false) {
        return ['valid' => false, 'reason' => 'Kunci rusak (bagian base64 tidak bisa dibaca).', 'expires_at' => null, 'domain' => ''];
    }
    $payload = json_decode($payloadRaw, true);
    if (!is_array($payload) || ($payload['product'] ?? '') !== 'kebell-download') {
        return ['valid' => false, 'reason' => 'Kunci bukan untuk produk kebell-download.', 'expires_at' => null, 'domain' => ''];
    }
    // Binding versi: bila kunci membawa "ver", harus sama dengan versi
    // produk yang berjalan. Kunci lama tanpa "ver" tetap diterima.
    if (isset($payload['ver']) && (string)$payload['ver'] !== kebell_license_product_version()) {
        return ['valid' => false, 'reason' => 'Kunci ini untuk versi produk "' . (string)$payload['ver'] . '", situs ini versi "' . kebell_license_product_version() . '". Minta kunci untuk versi ini.', 'expires_at' => null, 'domain' => (string)($payload['domain'] ?? '')];
    }
    // 1) Verifikasi tanda tangan: public key (Ed25519/RSA) dulu,
    //    lalu HMAC-SHA256 bila secret tersedia.
    $sigOk = kebell_license_verify_signature($parts[1], $sigRaw, $pdo);
    if (!$sigOk) {
        return ['valid' => false, 'reason' => 'Tanda tangan kunci tidak cocok (public key / secret verifikasi tidak sesuai dengan generator).', 'expires_at' => null, 'domain' => (string)($payload['domain'] ?? '')];
    }
    // 2) Cek domain: harus sama dengan host, atau "*" (semua domain).
    $domain = (string)($payload['domain'] ?? '');
    $host = strtolower(trim($host));
    if ($domain !== '' && $domain !== '*' && strtolower($domain) !== $host) {
        return ['valid' => false, 'reason' => 'Kunci ini untuk domain "' . $domain . '", situs ini berjalan di "' . $host . '".', 'expires_at' => null, 'domain' => $domain];
    }
    // 3) Cek masa berlaku.
    $exp = (int)($payload['exp'] ?? 0);
    if ($exp <= 0) {
        return ['valid' => false, 'reason' => 'Kunci tidak punya masa berlaku (exp).', 'expires_at' => null, 'domain' => $domain];
    }
    if ($exp < time()) {
        return ['valid' => false, 'reason' => 'Kunci kedaluwarsa pada ' . date('Y-m-d H:i:s', $exp) . '.', 'expires_at' => date('Y-m-d H:i:s', $exp), 'domain' => $domain];
    }
    return ['valid' => true, 'reason' => 'Kunci resmi valid.', 'expires_at' => date('Y-m-d H:i:s', $exp), 'domain' => $domain];
}

/**
 * Verifikasi kunci trial KD-TRIAL-... (TRIAL-... lama tetap sah):
 * tanpa tanda tangan, yang
 * dicek hanya masa berlaku 14 hari (dari expires_at, atau dari
 * created_at baris licenses bila expires_at kosong — seed memakai
 * cara kedua karena seed.sql dipakai MySQL dan SQLite sekaligus).
 */
function kebell_license_verify_trial(string $key, PDO $pdo): array
{
    if (!kebell_license_is_trial_key($key)) {
        return ['valid' => false, 'reason' => 'Format kunci trial tidak dikenal.', 'expires_at' => null, 'domain' => ''];
    }
    $settings = kebell_license_settings($pdo);
    $expiresAt = $settings['license_expires_at'] ?? '';
    $row = kebell_license_row($pdo, $key);
    if ($expiresAt === '' && $row && !empty($row['expires_at'])) {
        $expiresAt = (string)$row['expires_at'];
    }
    if ($expiresAt === '' && $row && !empty($row['created_at'])) {
        $expiresAt = date('Y-m-d H:i:s', strtotime((string)$row['created_at']) + KEBELL_LICENSE_TRIAL_DAYS * 86400);
    }
    if ($expiresAt === '') {
        // Trial tanpa tanggal apa pun: anggap 14 hari sejak sekarang
        // dan simpan tanggalnya agar konsisten di pemeriksaan berikut.
        $expiresAt = date('Y-m-d H:i:s', time() + KEBELL_LICENSE_TRIAL_DAYS * 86400);
        try {
            kebell_license_save_setting($pdo, 'license_expires_at', $expiresAt);
        } catch (Throwable $e) {
        }
    }
    if (strtotime($expiresAt) < time()) {
        return ['valid' => false, 'reason' => 'Masa trial habis pada ' . $expiresAt . '. Masukkan kunci resmi untuk lanjut.', 'expires_at' => $expiresAt, 'domain' => ''];
    }
    return ['valid' => true, 'reason' => 'Trial valid sampai ' . $expiresAt . '.', 'expires_at' => $expiresAt, 'domain' => ''];
}

/**
 * Verifikasi kunci terdaftar KD-XXXX-... ke server lisensi
 * (/verify.php). Kunci jenis ini tidak membawa payload bertanda
 * tangan, jadi kebenarannya memang harus ditanyakan ke generator
 * yang menerbitkannya. Hasilnya di-cache 6 jam oleh pemanggil.
 */
function kebell_license_verify_registered(string $key, string $host, PDO $pdo): array
{
    $key = kebell_license_normalize_key($key);
    $data = kebell_license_post_json(kebell_license_endpoint('verify.php', $pdo), [
        'license_key' => $key,
        'product_slug' => 'kebell-download',
        'domain' => strtolower(trim($host)),
        'version' => kebell_license_product_version(),
    ]);
    if ($data === null) {
        return ['valid' => false, 'reason' => 'Server lisensi tidak bisa dihubungi untuk memeriksa kunci KD terdaftar. Coba lagi sebentar lagi.', 'expires_at' => null, 'domain' => strtolower(trim($host))];
    }
    $valid = !empty($data['valid']) || !empty($data['ok']);
    $expiresAt = isset($data['expires_at']) && $data['expires_at'] !== '' ? (string)$data['expires_at'] : null;
    if (!$valid) {
        return ['valid' => false, 'reason' => (string)($data['message'] ?? 'Kunci KD terdaftar tidak valid di server lisensi.'), 'expires_at' => $expiresAt, 'domain' => strtolower(trim($host))];
    }
    return ['valid' => true, 'reason' => 'Kunci KD terdaftar valid.', 'expires_at' => $expiresAt, 'domain' => strtolower(trim($host))];
}

/**
 * Status lisensi lengkap (dengan cache 6 jam).
 * Kembalikan: valid, status, key (disamarkan), expires_at, reason.
 * $force=true melewati cache (dipakai setelah aktivasi).
 */
function kebell_license_check(?PDO $pdo = null, bool $force = false): array
{
    $pdo = $pdo ?? kebell_pdo();
    if ($pdo === null) {
        return ['valid' => false, 'status' => 'no_db', 'key' => '', 'expires_at' => null, 'domain' => '', 'reason' => 'Database belum dikonfigurasi.'];
    }
    $settings = kebell_license_settings($pdo);
    $key = kebell_license_normalize_key((string)($settings['license_key'] ?? ''));
    $host = kebell_license_host();
    if ($key === '') {
        return ['valid' => false, 'status' => 'missing', 'key' => '', 'expires_at' => null, 'domain' => '', 'reason' => 'Belum ada lisensi — aktifkan trial 14 hari atau masukkan kunci resmi di halaman aktivasi.'];
    }
    // Cache 6 jam: bila kunci sama dan cache belum habis, pakai hasil lama.
    if (!$force) {
        $until = (string)($settings['license_cache_until'] ?? '');
        $cached = (string)($settings['license_cache_status'] ?? '');
        $cachedKey = (string)($settings['license_cache_key'] ?? '');
        if ($until !== '' && $cached !== '' && $cachedKey === $key && strtotime($until) > time()) {
            return [
                'valid' => $cached === 'valid',
                'status' => $cached === 'valid' ? (string)($settings['license_status'] ?? 'active') : 'invalid',
                'key' => $key,
                'expires_at' => ($settings['license_expires_at'] ?? null) ?: null,
                'domain' => (string)($settings['license_domain'] ?? ''),
                'reason' => (string)($settings['license_cache_reason'] ?? ''),
            ];
        }
    }
    if (kebell_license_is_trial_key($key)) {
        $result = kebell_license_verify_trial($key, $pdo);
    } elseif (kebell_license_is_registered_key($key)) {
        $result = kebell_license_verify_registered($key, $host, $pdo);
    } else {
        $result = kebell_license_verify_signed($key, $host, $pdo);
    }
    // Catat verifikasi ini (domain, IP, waktu) + deteksi anomali:
    // bila kunci dipakai di terlalu banyak domain -> suspend otomatis.
    if (kebell_license_log_verification($pdo, $key, (bool)$result['valid'])) {
        $result = ['valid' => false, 'reason' => 'Lisensi ditangguhkan otomatis: dipakai di lebih dari ' . KEBELL_LICENSE_MAX_DOMAINS . ' domain berbeda dalam 24 jam. Hubungi penjual lisensi.', 'expires_at' => $result['expires_at'], 'domain' => $result['domain']];
    }
    $status = $result['valid']
        ? (kebell_license_is_trial_key($key) ? 'trial' : 'active')
        : 'invalid';
    // Simpan cache + status, dan perbarui baris licenses.
    try {
        kebell_license_save_setting($pdo, 'license_status', $status);
        kebell_license_save_setting($pdo, 'license_cache_status', $result['valid'] ? 'valid' : 'invalid');
        kebell_license_save_setting($pdo, 'license_cache_key', $key);
        $cacheUntil = (!$result['valid'] && kebell_license_is_registered_key($key) && str_starts_with($result['reason'], 'Server lisensi tidak bisa dihubungi'))
            ? '2000-01-01 00:00:00'
            : date('Y-m-d H:i:s', time() + KEBELL_LICENSE_CACHE_SECONDS);
        kebell_license_save_setting($pdo, 'license_cache_until', $cacheUntil);
        kebell_license_save_setting($pdo, 'license_cache_reason', $result['reason']);
        if (!empty($result['expires_at'])) {
            kebell_license_save_setting($pdo, 'license_expires_at', $result['expires_at']);
        }
        if (!empty($result['domain'])) {
            kebell_license_save_setting($pdo, 'license_domain', (string)$result['domain']);
        }
        $pdo->prepare('INSERT INTO licenses (license_key, product_slug, domain, expires_at, status, last_verified_at) VALUES (:k, \'kebell-download\', :d, :e, :s, NOW()) ON DUPLICATE KEY UPDATE expires_at = VALUES(expires_at), status = VALUES(status), last_verified_at = VALUES(last_verified_at)')
            ->execute([':k' => $key, ':d' => $result['domain'], ':e' => $result['expires_at'], ':s' => $status]);
    } catch (Throwable $e) {
        // Cache gagal ditulis bukan alasan menggagalkan pemeriksaan.
        error_log('Kebell license cache: ' . $e->getMessage());
    }
    return ['valid' => $result['valid'], 'status' => $status, 'key' => $key, 'expires_at' => $result['expires_at'], 'domain' => (string)($result['domain'] ?? ''), 'reason' => $result['reason']];
}

function kebell_license_is_valid(?PDO $pdo = null): bool
{
    return kebell_license_check($pdo)['valid'];
}

/**
 * Catat setiap verifikasi LISENSI (bukan cache hit) ke tabel
 * license_verifications: hash SHA-256 kunci (bukan kunci mentah),
 * domain, IP, waktu. Lalu deteksi anomali: 1 kunci dipakai di lebih
 * dari KEBELL_LICENSE_MAX_DOMAINS domain berbeda dalam 24 jam ->
 * lisensi ditangguhkan otomatis (settings + baris licenses).
 * Mengembalikan true bila lisensi baru saja ditangguhkan.
 */
function kebell_license_log_verification(PDO $pdo, string $key, bool $valid): bool
{
    $keyHash = hash('sha256', $key);
    $domain = kebell_license_host();
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    try {
        $pdo->prepare('INSERT INTO license_verifications (license_key_hash, domain, ip_address) VALUES (:h, :d, :ip)')
            ->execute([':h' => $keyHash, ':d' => $domain, ':ip' => mb_substr($ip, 0, 45, 'UTF-8')]);
    } catch (Throwable $e) {
        return false; // Tabel belum ada (instalasi lama): lewati pencatatan.
    }
    if (!$valid) {
        return false;
    }
    try {
        $stmt = $pdo->prepare('SELECT COUNT(DISTINCT domain) FROM license_verifications WHERE license_key_hash = :h AND created_at >= DATE_SUB(NOW(), INTERVAL 1 DAY)');
        $stmt->execute([':h' => $keyHash]);
        $domains = (int)$stmt->fetchColumn();
        if ($domains > KEBELL_LICENSE_MAX_DOMAINS) {
            kebell_license_save_setting($pdo, 'license_status', 'suspended');
            kebell_license_save_setting($pdo, 'license_cache_status', 'invalid');
            kebell_license_save_setting($pdo, 'license_cache_until', '2000-01-01 00:00:00');
            kebell_license_save_setting($pdo, 'license_cache_reason', 'Lisensi ditangguhkan otomatis: dipakai di ' . $domains . ' domain berbeda dalam 24 jam (batas ' . KEBELL_LICENSE_MAX_DOMAINS . '). Hubungi penjual lisensi.');
            $pdo->prepare('UPDATE licenses SET status = \'suspended\' WHERE license_key = :k')
                ->execute([':k' => $key]);
            error_log('Kebell license: kunci ' . $keyHash . ' ditangguhkan (anomali ' . $domains . ' domain/24 jam).');
            return true;
        }
    } catch (Throwable $e) {
    }
    return false;
}

// ----------------------------------------------------------------
// Token kapabilitas berumur pendek (KD2.<payload>.<tanda>; KB2 lama tetap diterima)
// ----------------------------------------------------------------

/** Bangun token KD2 lokal dari payload (setelah lisensi/server terverifikasi). */
function kebell_license_build_token(array $payload, PDO $pdo, string $mode): ?string
{
    $dataB64 = kebell_license_b64url_encode((string)json_encode($payload, JSON_UNESCAPED_SLASHES));
    if ($mode === 'offline' || $mode === 'server') {
        // Token lokal KD2: ditandatangani HMAC dengan turunan kunci
        // lisensi itu sendiri (sha256 kunci, hanya ada di server).
        // Lebih lemah dari token server — lihat SECURITY.md.
        $settings = kebell_license_settings($pdo);
        $key = kebell_license_normalize_key((string)($settings['license_key'] ?? ''));
        if ($key === '') {
            return null;
        }
        $sig = hash_hmac('sha256', $dataB64, hash('sha256', $key, true), true);
        return 'KD2.' . $dataB64 . '.' . kebell_license_b64url_encode($sig);
    }
    // Mode lain tidak membuat token lokal.
    return null;
}

/**
 * Verifikasi token kapabilitas.
 * - KD2.<payload>.<tanda>: token lokal baru (offline/server-issued).
 * - KB2.<payload>.<tanda>: token lama, tetap diterima.
 * - <payload>.<tanda>: token mentah the-lisensi (product_slug,
 *   domain, resource, exp). Token mentah hanya diterima bila tanda
 *   tangannya bisa diverifikasi, atau bila baru saja diterima
 *   langsung dari server lewat HTTPS ($freshFromServer=true) —
 *   sesudah itu get_token menyimpannya ulang sebagai KD2 lokal.
 */
function kebell_license_verify_token(string $token, PDO $pdo, bool $freshFromServer = false): array
{
    $parts = explode('.', $token);
    $host = kebell_license_host();
    if (count($parts) === 2) {
        $payloadRaw = kebell_license_b64url_decode($parts[0]);
        $sigRaw = kebell_license_b64url_decode($parts[1]);
        if ($payloadRaw === false || $sigRaw === false) {
            return ['valid' => false, 'reason' => 'Token server rusak.', 'source' => 'server', 'scope' => []];
        }
        $payload = json_decode($payloadRaw, true);
        if (!is_array($payload) || ($payload['product_slug'] ?? '') !== 'kebell-download') {
            return ['valid' => false, 'reason' => 'Token server bukan untuk produk kebell-download.', 'source' => 'server', 'scope' => []];
        }
        $domain = strtolower((string)($payload['domain'] ?? ''));
        if ($domain !== '' && $domain !== '*' && $domain !== $host) {
            return ['valid' => false, 'reason' => 'Token server untuk domain lain.', 'source' => 'server', 'scope' => []];
        }
        if ((int)($payload['exp'] ?? 0) < time()) {
            return ['valid' => false, 'reason' => 'Token server kedaluwarsa.', 'source' => 'server', 'scope' => []];
        }
        $resource = (string)($payload['resource'] ?? '');
        if ($resource !== '' && !empty($payload['resource_hash']) && hash('sha256', $resource) !== (string)$payload['resource_hash']) {
            return ['valid' => false, 'reason' => 'Resource token server tidak cocok.', 'source' => 'server', 'scope' => []];
        }
        $sigOk = kebell_license_verify_signature_data($payloadRaw, $sigRaw, $pdo);
        if (!$sigOk && !$freshFromServer) {
            return ['valid' => false, 'reason' => 'Tanda tangan token server tidak bisa diverifikasi di sini.', 'source' => 'server', 'scope' => []];
        }
        return ['valid' => true, 'reason' => 'Token server valid.', 'source' => 'server', 'scope' => ['download', 'admin', 'export'], 'expires_at' => date('Y-m-d H:i:s', (int)$payload['exp'])];
    }
    if (count($parts) !== 3 || !in_array($parts[0], ['KD2', 'KB2'], true)) {
        return ['valid' => false, 'reason' => 'Format token tidak dikenal (harus KD2.…).', 'source' => '', 'scope' => []];
    }
    $payloadRaw = kebell_license_b64url_decode($parts[1]);
    $sigRaw = kebell_license_b64url_decode($parts[2]);
    if ($payloadRaw === false || $sigRaw === false) {
        return ['valid' => false, 'reason' => 'Token rusak.', 'source' => '', 'scope' => []];
    }
    $payload = json_decode($payloadRaw, true);
    if (!is_array($payload) || ($payload['product'] ?? '') !== 'kebell-download') {
        return ['valid' => false, 'reason' => 'Token bukan untuk produk kebell-download.', 'source' => '', 'scope' => []];
    }
    $domain = (string)($payload['domain'] ?? '');
    if ($domain !== '' && $domain !== '*' && strtolower($domain) !== $host) {
        return ['valid' => false, 'reason' => 'Token untuk domain lain.', 'source' => '', 'scope' => []];
    }
    if ((int)($payload['exp'] ?? 0) < time()) {
        return ['valid' => false, 'reason' => 'Token kedaluwarsa.', 'source' => '', 'scope' => []];
    }
    $source = (string)($payload['source'] ?? 'server');
    // KD2 selalu token lokal bertanda turunan kunci lisensi (baik
    // sumber offline maupun hasil token server yang baru diterima).
    // KB2 lama bisa offline (turunan kunci) atau server (public key).
    $localSigned = $parts[0] === 'KD2' || $source === 'offline';
    if ($localSigned) {
        $settings = kebell_license_settings($pdo);
        $key = kebell_license_normalize_key((string)($settings['license_key'] ?? ''));
        if ($key === '') {
            return ['valid' => false, 'reason' => 'Token lokal tanpa kunci lisensi.', 'source' => $source, 'scope' => []];
        }
        $expect = hash_hmac('sha256', $parts[1], hash('sha256', $key, true), true);
        if (!hash_equals($expect, $sigRaw)) {
            return ['valid' => false, 'reason' => 'Tanda tangan token lokal tidak cocok.', 'source' => $source, 'scope' => []];
        }
    } elseif (!kebell_license_verify_signature($parts[1], $sigRaw, $pdo)) {
        return ['valid' => false, 'reason' => 'Tanda tangan token tidak cocok.', 'source' => $source, 'scope' => []];
    }
    return ['valid' => true, 'reason' => 'Token valid (' . $source . ').', 'source' => $source, 'scope' => (array)($payload['scope'] ?? []), 'expires_at' => date('Y-m-d H:i:s', (int)$payload['exp'])];
}

/**
 * Ambil token kapabilitas yang masih berlaku (cache di settings).
 * Urutan: cache -> minta ke server lisensi (bila generator URL diisi)
 * -> turun ke token offline KD2 (hanya bila lisensi terverifikasi).
 * Mengembalikan ['token'=>string, 'expires_at'=>string, 'source'=>...]
 * atau null bila lisensi tidak valid.
 */
function kebell_license_get_token(?PDO $pdo = null, bool $force = false): ?array
{
    $pdo = $pdo ?? kebell_pdo();
    if ($pdo === null) {
        return null;
    }
    $check = kebell_license_check($pdo);
    if (!$check['valid']) {
        return null;
    }
    $settings = kebell_license_settings($pdo);
    $cached = (string)($settings['license_token'] ?? '');
    $cachedExp = (string)($settings['license_token_expires_at'] ?? '');
    if (!$force && $cached !== '' && $cachedExp !== '' && strtotime($cachedExp) > time() + 60) {
        $v = kebell_license_verify_token($cached, $pdo);
        if ($v['valid']) {
            return ['token' => $cached, 'expires_at' => $cachedExp, 'source' => $v['source']];
        }
    }
    $domain = kebell_license_host();
    // 1) Minta token ke server lisensi (online): POST ke
    //    <license_server_url>/issue-token.php (default:
    //    https://bridge.bayarkuy.web.id/issue-token.php).
    $url = kebell_license_endpoint('issue-token.php', $pdo);
    if ($url !== '' && filter_var($url, FILTER_VALIDATE_URL)) {
        $data = kebell_license_post_json($url, [
            'license_key' => kebell_license_normalize_key((string)($settings['license_key'] ?? '')),
            'product_slug' => 'kebell-download',
            'domain' => $domain,
            'resource' => 'download:kebell-download',
            'ttl_seconds' => KEBELL_LICENSE_TOKEN_SECONDS,
            'version' => kebell_license_product_version(),
        ]);
        if (is_array($data) && !empty($data['token'])) {
            $rawToken = (string)$data['token'];
            $v = kebell_license_verify_token($rawToken, $pdo, true);
            if ($v['valid']) {
                $expTs = !empty($v['expires_at']) ? strtotime((string)$v['expires_at']) : time() + KEBELL_LICENSE_TOKEN_SECONDS;
                $expTs = min($expTs ?: time() + KEBELL_LICENSE_TOKEN_SECONDS, time() + KEBELL_LICENSE_TOKEN_SECONDS);
                $localPayload = [
                    'product' => 'kebell-download',
                    'domain' => $domain,
                    'exp' => $expTs,
                    'scope' => ['download', 'admin', 'export'],
                    'source' => 'server',
                    'ver' => kebell_license_product_version(),
                ];
                $localToken = kebell_license_build_token($localPayload, $pdo, 'server');
                if ($localToken !== null) {
                    $exp = date('Y-m-d H:i:s', $expTs);
                    kebell_license_save_setting($pdo, 'license_token', $localToken);
                    kebell_license_save_setting($pdo, 'license_token_expires_at', $exp);
                    return ['token' => $localToken, 'expires_at' => $exp, 'source' => 'server'];
                }
            }
        }
        // Server tidak memberi token yang valid: JANGAN diam-diam turun
        // ke offline bila admin memaksa server-only (fail closed).
        $cfg = kebell_config();
        if (!empty($cfg['license_require_server'])) {
            return null;
        }
    }
    // 2) Fallback offline: token lokal KD2 dari lisensi yang terverifikasi.
    // Lebih lemah (lihat SECURITY.md) — tapi menjaga situs tetap jalan
    // saat server lisensi tidak terjangkau.
    $payload = [
        'product' => 'kebell-download',
        'domain' => $domain,
        'exp' => time() + KEBELL_LICENSE_TOKEN_SECONDS,
        'scope' => ['download', 'admin', 'export'],
        'source' => 'offline',
        'ver' => kebell_license_product_version(),
    ];
    $token = kebell_license_build_token($payload, $pdo, 'offline');
    if ($token === null) {
        return null;
    }
    $exp = date('Y-m-d H:i:s', time() + KEBELL_LICENSE_TOKEN_SECONDS);
    kebell_license_save_setting($pdo, 'license_token', $token);
    kebell_license_save_setting($pdo, 'license_token_expires_at', $exp);
    return ['token' => $token, 'expires_at' => $exp, 'source' => 'offline'];
}

/** Wajibkan token kapabilitas untuk satu scope (download/admin/export). */
function kebell_license_require_token(?PDO $pdo = null, string $scope = 'admin'): array
{
    $tok = kebell_license_get_token($pdo);
    if ($tok === null) {
        kebell_json(['ok' => false, 'error' => 'Butuh token lisensi yang valid (server lisensi tidak memberi token / lisensi tidak valid). Aktifkan lisensi di php/license.php.'], 403);
    }
    $v = kebell_license_verify_token($tok['token'], $pdo ?? kebell_pdo());
    if (!$v['valid'] || ($scope !== '' && !in_array($scope, $v['scope'], true))) {
        kebell_json(['ok' => false, 'error' => 'Token lisensi tidak valid / tidak punya scope "' . $scope . '": ' . $v['reason']], 403);
    }
    return $tok;
}

// ----------------------------------------------------------------
// Token per-link unduh (gateway php/download.php)
// ----------------------------------------------------------------

/** Buat token per-link: ['exp'=>int, 'sig'=>hex] untuk satu link. */
function kebell_license_make_link_token(PDO $pdo, string $slug, int $linkId): ?array
{
    $tok = kebell_license_get_token($pdo);
    if ($tok === null) {
        return null;
    }
    $exp = time() + KEBELL_LICENSE_LINK_SECONDS;
    $sig = hash_hmac('sha256', $slug . ':' . $linkId . ':' . $exp, $tok['token']);
    return ['exp' => $exp, 'sig' => $sig];
}

/** Verifikasi token per-link dari gateway unduhan. */
function kebell_license_verify_link_token(PDO $pdo, string $slug, int $linkId, int $exp, string $sig): bool
{
    if ($exp < time() || $sig === '') {
        return false;
    }
    $tok = kebell_license_get_token($pdo);
    if ($tok === null) {
        return false;
    }
    $expect = hash_hmac('sha256', $slug . ':' . $linkId . ':' . $exp, $tok['token']);
    return hash_equals($expect, $sig);
}

// ----------------------------------------------------------------
// Integritas file inti + deteksi encoding
// ----------------------------------------------------------------

/**
 * Cek integritas file inti terhadap php/integrity.json:
 * {generated_at, files:{relpath: sha256}, signature, algorithm}.
 * - ok: semua hash cocok (signature cocok bila ada).
 * - unsigned: hash cocok, tapi manifest tidak ditandatangani server.
 * - mismatch: ada file yang hash-nya tidak cocok.
 * - bad_signature: tanda tangan manifest tidak cocok.
 * - no_manifest: tidak ada manifest (belum diaktivasi / belum dibuat).
 * Manifest yang tidak ditandatangani hanya membuktikan file tidak
 * berubah SEJAK manifest dibuat — penyerang yang bisa mengubah file
 * juga bisa mengubah manifestnya. Kekuatan penuh butuh manifest
 * yang ditandatangani server lisensi (diambil saat aktivasi online).
 */
function kebell_license_check_integrity(?PDO $pdo = null): array
{
    $manifestPath = dirname(__DIR__) . '/php/integrity.json';
    if (!is_file($manifestPath)) {
        return ['status' => 'no_manifest', 'checked' => 0, 'bad' => [], 'reason' => 'Manifest integritas (php/integrity.json) belum ada — dibuat saat aktivasi online / oleh distributor setelah encoding.'];
    }
    $manifest = json_decode((string)file_get_contents($manifestPath), true);
    if (!is_array($manifest) || empty($manifest['files']) || !is_array($manifest['files'])) {
        return ['status' => 'no_manifest', 'checked' => 0, 'bad' => [], 'reason' => 'Manifest integritas rusak / kosong.'];
    }
    $bad = [];
    $checked = 0;
    foreach ($manifest['files'] as $rel => $hash) {
        $path = dirname(__DIR__) . '/' . $rel;
        $checked++;
        if (!is_file($path) || hash_file('sha256', $path) !== $hash) {
            $bad[] = $rel;
        }
    }
    if ($bad) {
        return ['status' => 'mismatch', 'checked' => $checked, 'bad' => $bad, 'reason' => 'File inti berubah / tidak cocok dengan manifest: ' . implode(', ', $bad) . '.'];
    }
    $sig = (string)($manifest['signature'] ?? '');
    if ($sig === '') {
        return ['status' => 'unsigned', 'checked' => $checked, 'bad' => [], 'reason' => 'Hash semua file cocok, tapi manifest belum ditandatangani server lisensi.'];
    }
    if ($pdo === null) {
        $pdo = kebell_pdo();
    }
    if ($pdo === null) {
        return ['status' => 'unsigned', 'checked' => $checked, 'bad' => [], 'reason' => 'Hash cocok; tanda tangan manifest tidak bisa diperiksa tanpa database.'];
    }
    $canonical = (string)json_encode($manifest['files'], JSON_UNESCAPED_SLASHES | JSON_SORT_KEYS);
    $sigRaw = kebell_license_b64url_decode($sig);
    if ($sigRaw === false) {
        return ['status' => 'bad_signature', 'checked' => $checked, 'bad' => [], 'reason' => 'Tanda tangan manifest tidak bisa dibaca.'];
    }
    if (!kebell_license_verify_signature(kebell_license_b64url_encode($canonical), $sigRaw, $pdo)) {
        return ['status' => 'bad_signature', 'checked' => $checked, 'bad' => [], 'reason' => 'Tanda tangan manifest tidak cocok dengan public key.'];
    }
    return ['status' => 'ok', 'checked' => $checked, 'bad' => [], 'reason' => 'Semua file inti cocok dengan manifest yang ditandatangani.'];
}

/**
 * Deteksi apakah file ini ter-encode (ionCube / SourceGuardian).
 * File ter-encode berisi stub loader, bukan source polos — jadi cek
 * ini tidak bisa diandalkan dari dalam file yang sama bila penyerang
 * mengubahnya; ini hanya sinyal, kekuatan utamanya tetap manifest
 * + verifikasi server. Kembalikan: encoded-ioncube |
 * encoded-sourceguardian | plain.
 */
function kebell_license_encoding_status(): string
{
    $src = (string)@file_get_contents(__FILE__);
    if (stripos($src, 'ioncube') !== false || stripos($src, 'ionCube Loader') !== false) {
        return 'encoded-ioncube';
    }
    if (stripos($src, 'sourceguardian') !== false || stripos($src, 'sg_load') !== false) {
        return 'encoded-sourceguardian';
    }
    return 'plain';
}

/** Samarkan kunci untuk ditampilkan; ID lama ditampilkan sebagai KD. */
function kebell_license_mask(string $key): string
{
    $key = kebell_license_normalize_key($key);
    if ($key === '') {
        return '-';
    }
    if (str_starts_with($key, 'KB1.')) {
        $key = 'KD.' . substr($key, 4);
    } elseif (str_starts_with($key, 'KB2.')) {
        $key = 'KD2.' . substr($key, 4);
    } elseif (str_starts_with(strtoupper($key), 'TRIAL-')) {
        $key = 'KD-' . strtoupper($key);
    } elseif (kebell_license_is_registered_key($key) || kebell_license_is_trial_key($key)) {
        $key = strtoupper($key);
    }
    if (strlen($key) <= 12) {
        return substr($key, 0, 4) . '…';
    }
    return substr($key, 0, 6) . '…' . substr($key, -4);
}

/**
 * Blokir pemakaian panel admin bila lisensi tidak valid.
 * Dipakai php/admin-api.php (JSON 403) — pengecualian: aksi
 * license_status dan activate_license tetap boleh jalan supaya
 * admin bisa memperbaiki lisensinya.
 * Selain lisensi, dicek juga integritas file inti (manifest):
 * bila ada file inti yang hash-nya tidak cocok, admin diblokir.
 * Bila config license_require_encoded aktif, file yang masih source
 * polos (belum di-encode ionCube/SourceGuardian) juga diblokir.
 */
function kebell_license_require_admin(?PDO $pdo = null): array
{
    $check = kebell_license_check($pdo);
    if (!$check['valid']) {
        kebell_json([
            'ok' => false,
            'error' => 'Lisensi tidak valid: ' . $check['reason'],
            'license' => ['valid' => false, 'status' => $check['status'], 'reason' => $check['reason'], 'expires_at' => $check['expires_at']],
        ], 403);
    }
    $integrity = kebell_license_check_integrity($pdo);
    if ($integrity['status'] === 'mismatch' || $integrity['status'] === 'bad_signature') {
        kebell_json([
            'ok' => false,
            'error' => 'Integritas file inti gagal: ' . $integrity['reason'],
            'license' => ['valid' => false, 'status' => 'integrity_failed', 'reason' => $integrity['reason'], 'expires_at' => $check['expires_at']],
        ], 403);
    }
    $cfg = kebell_config();
    if (!empty($cfg['license_require_encoded']) && kebell_license_encoding_status() === 'plain') {
        kebell_json([
            'ok' => false,
            'error' => 'File lisensi masih source polos — instalasi ini mewajibkan file ter-encode (ionCube / SourceGuardian). Lihat SECURITY.md.',
            'license' => ['valid' => false, 'status' => 'not_encoded', 'reason' => 'Encoding wajib tapi file masih polos.', 'expires_at' => $check['expires_at']],
        ], 403);
    }
    return $check;
}

/** Banner situs publik bila lisensi tidak valid (situs tetap tampil). */
function kebell_license_banner_html(?PDO $pdo = null): string
{
    $check = kebell_license_check($pdo);
    if ($check['valid']) {
        return '';
    }
    $msg = 'Lisensi tidak valid: ' . $check['reason'];
    return '<div class="license-banner" role="alert" style="background:#450a0a;color:#fecaca;text-align:center;padding:10px 16px;font-size:.92rem">'
        . 'Lisensi tidak valid — ' . htmlspecialchars($msg, ENT_QUOTES, 'UTF-8')
        . ' <a href="php/license.php" style="color:#fca5a5;text-decoration:underline">Aktifkan lisensi</a></div>';
}

/**
 * Simpan kunci baru (format diperiksa dulu), bersihkan cache,
 * lalu verifikasi dan kembalikan hasilnya.
 */
function kebell_license_save(PDO $pdo, string $key, string $generatorUrl = ''): array
{
    $key = trim($key);
    if ($key === '') {
        return ['ok' => false, 'error' => 'Kunci lisensi kosong.'];
    }
    if (!kebell_license_key_format_valid($key)) {
        return ['ok' => false, 'error' => 'Format kunci tidak dikenal (harus KD-XXXX-XXXX-XXXX-XXXX, KD.… atau KD-TRIAL-…).'];
    }
    kebell_license_save_setting($pdo, 'license_key', $key);
    kebell_license_save_setting($pdo, 'license_cache_until', '2000-01-01 00:00:00');
    if ($generatorUrl !== '') {
        kebell_license_save_setting($pdo, 'license_generator_url', $generatorUrl);
    }
    $check = kebell_license_check($pdo, true);
    return ['ok' => $check['valid'], 'license' => $check, 'error' => $check['valid'] ? null : $check['reason']];
}

/**
 * Aktivasi online: kirim kunci + domain ke URL generator
 * (settings license_server_url, endpoint /activate.php). Generator yang sehat membalas
 * JSON {"ok":true,"license_key":"KD-XXXX-…"} — kunci balasan itu yang
 * disimpan. Bila generator tidak bisa dihubungi / menolak, fallback
 * ke verifikasi offline dengan public key (kebell_license_save).
 */
function kebell_license_activate_online(PDO $pdo, string $key): array
{
    // Aktivasi online: POST ke <license_server_url>/activate.php
    // (default: https://bridge.bayarkuy.web.id/activate.php).
    $url = kebell_license_endpoint('activate.php', $pdo);
    if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL)) {
        return kebell_license_save($pdo, $key);
    }
    $payload = json_encode([
        'license_key' => $key,
        'product_slug' => 'kebell-download',
        'domain' => kebell_license_host(),
        'version' => kebell_license_product_version(),
    ], JSON_UNESCAPED_SLASHES);
    $ctx = stream_context_create(['http' => [
        'method' => 'POST',
        'header' => "Content-Type: application/json\r\n",
        'content' => $payload,
        'timeout' => 10,
        'ignore_errors' => true,
    ]]);
    $raw = @file_get_contents($url, false, $ctx);
    if ($raw === false) {
        $saved = kebell_license_save($pdo, $key);
        $saved['online'] = false;
        $saved['note'] = 'Generator tidak bisa dihubungi — dipakai verifikasi offline dengan public key.';
        return $saved;
    }
    $data = json_decode($raw, true);
    // activate.php membalas {ok:true, code:'activated'|'already_covered'|
    // 'already_active', ...} TANPA license_key — ok:true sudah cukup.
    if (!is_array($data) || empty($data['ok'])) {
        $saved = kebell_license_save($pdo, $key);
        $saved['online'] = false;
        $saved['note'] = 'Server lisensi menolak aktivasi (' . (string)($data['message'] ?? 'tanpa pesan') . ') — dipakai verifikasi offline dengan public key.';
        return $saved;
    }
    // Bila generator mengirim manifest integritas yang ditandatangani,
    // simpan sebagai php/integrity.json (dipakai cek hash file inti).
    if (!empty($data['integrity_manifest']) && is_array($data['integrity_manifest'])) {
        @file_put_contents(dirname(__DIR__) . '/php/integrity.json', (string)json_encode($data['integrity_manifest'], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
    }
    $saved = kebell_license_save($pdo, $key);
    $saved['online'] = true;
    $saved['code'] = (string)($data['code'] ?? 'activated');
    return $saved;
}

// ----------------------------------------------------------------
// Akses langsung: php/license.php?action=status | activate | (halaman)
// Bila file ini di-include dari endpoint lain (admin-api.php,
// api.php), bagian bawah ini tidak jalan karena SCRIPT_FILENAME
// adalah file pemanggil, bukan file ini.
// ----------------------------------------------------------------
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    $licAction = kebell_clean_text($_GET['action'] ?? '', 30);
    $licPdo = kebell_pdo();
    if ($licAction === 'status') {
        if ($licPdo === null) {
            kebell_json(['ok' => false, 'error' => 'Database belum dikonfigurasi'], 503);
        }
        $c = kebell_license_check($licPdo);
        $tok = kebell_license_get_token($licPdo);
        $integ = kebell_license_check_integrity($licPdo);
        kebell_json(['ok' => true, 'license' => [
            'valid' => $c['valid'], 'status' => $c['status'],
            'key' => kebell_license_mask($c['key']), 'expires_at' => $c['expires_at'], 'reason' => $c['reason'],
            'domain' => (string)($c['domain'] ?? ''), 'product' => 'kebell-download',
            'token' => $tok ? ['valid' => true, 'source' => $tok['source'], 'expires_at' => $tok['expires_at']] : ['valid' => false, 'source' => '', 'expires_at' => null],
            'integrity' => ['status' => $integ['status'], 'checked' => $integ['checked'], 'reason' => $integ['reason']],
            'encoding' => kebell_license_encoding_status(),
        ]]);
    }
    // Halaman aktivasi + POST aktivasi: butuh sesi admin.
    $cfg = kebell_config();
    session_name($cfg['session_name']);
    session_start(['cookie_httponly' => true, 'cookie_samesite' => 'Lax', 'use_strict_mode' => true]);
    $isAdmin = !empty($_SESSION['admin_id']) && !empty($_SESSION['admin_token']);
    $licMsg = '';
    $licOk = null;
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $licAction === 'activate') {
        if (!$isAdmin) {
            kebell_json(['ok' => false, 'error' => 'Login admin dulu'], 401);
        }
        if ($licPdo === null) {
            kebell_json(['ok' => false, 'error' => 'Database belum dikonfigurasi'], 503);
        }
        $postedKey = kebell_clean_text($_POST['license_key'] ?? '', 500);
        $result = kebell_license_activate_online($licPdo, $postedKey);
        if (!empty($_SESSION['admin_id'])) {
            try {
                $licPdo->prepare('INSERT INTO activity_logs (admin_id, action, detail) VALUES (:a, \'aktivasi_lisensi\', :d)')
                    ->execute([':a' => (int)$_SESSION['admin_id'], ':d' => mb_substr('Aktivasi lisensi: ' . ($result['ok'] ? 'berhasil' : ($result['error'] ?? 'gagal')), 0, 500, 'UTF-8')]);
            } catch (Throwable $e) {
            }
        }
        if (($_POST['format'] ?? '') === 'json' || str_contains((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')) {
            kebell_json($result, $result['ok'] ? 200 : 400);
        }
        $licOk = !empty($result['ok']);
        $licMsg = $licOk ? ('Lisensi aktif. ' . ($result['license']['reason'] ?? '')) : ('Aktivasi gagal: ' . ($result['error'] ?? 'kunci tidak valid'));
    }
    $c = $licPdo !== null ? kebell_license_check($licPdo) : ['valid' => false, 'status' => 'no_db', 'key' => '', 'expires_at' => null, 'reason' => 'Database belum dikonfigurasi.'];
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">'
        . '<title>Aktivasi Lisensi — Kebell Download</title><meta name="robots" content="noindex, nofollow">'
        . '<style>body{margin:0;font-family:system-ui,sans-serif;background:#020617;color:#f1f5f9;line-height:1.6}*{box-sizing:border-box}body{overflow-x:hidden}.wrap{width:100%;max-width:640px;margin:0 auto;padding:24px 16px}.card{background:#0f172a;border:1px solid #1e293b;border-radius:16px;padding:22px}input{width:100%;max-width:100%;min-width:0;padding:10px 12px;border:1px solid #1e293b;border-radius:10px;background:#020617;color:#f1f5f9;font:inherit}code{overflow-wrap:anywhere}.btn{display:inline-block;max-width:100%;white-space:normal;text-align:center;border:0;background:linear-gradient(135deg,#22c55e,#a3e635);color:#04120a;padding:11px 20px;border-radius:999px;font-weight:700;cursor:pointer;font:inherit}.err{background:#450a0a;border:1px solid #dc2626;color:#fecaca;padding:12px;border-radius:12px}.ok{background:#052e16;border:1px solid #22c55e;color:#bbf7d0;padding:12px;border-radius:12px}.muted{color:#94a3b8;font-size:.92rem}a{color:#a3e635}</style></head><body><div class="wrap"><div class="card">'
        . '<h1>Aktivasi Lisensi</h1>'
        . '<p>Status saat ini: <strong>' . htmlspecialchars($c['status'], ENT_QUOTES, 'UTF-8') . '</strong> — ' . htmlspecialchars($c['reason'], ENT_QUOTES, 'UTF-8') . '</p>'
        . ($c['key'] !== '' ? '<p>Kunci tersimpan: <code>' . htmlspecialchars(kebell_license_mask($c['key']), ENT_QUOTES, 'UTF-8') . '</code>' . ($c['expires_at'] ? ' (berlaku sampai ' . htmlspecialchars($c['expires_at'], ENT_QUOTES, 'UTF-8') . ')' : '') . '</p>' : '');
    if ($licMsg !== '') {
        echo '<div class="' . ($licOk ? 'ok' : 'err') . '">' . htmlspecialchars($licMsg, ENT_QUOTES, 'UTF-8') . '</div>';
    }
    if (!$isAdmin) {
        echo '<div class="err">Login sebagai admin dulu untuk mengaktifkan lisensi. Buka situs lalu tekan Ctrl+Shift+A, atau buka <a href="../#kebell-admin">#kebell-admin</a>.</div>';
    } else {
        echo '<form method="post" action="license.php?action=activate">'
            . '<label for="license_key">Kunci lisensi (KD-XXXX-… / KD.… / KD-TRIAL-…)</label>'
            . '<input id="license_key" name="license_key" required maxlength="500" placeholder="KD-XXXX-XXXX-XXXX-XXXX">'
            . '<p><button class="btn" type="submit">Aktifkan Lisensi</button></p></form>'
            . '<p class="muted">Aktivasi online ke server lisensi. Bila tidak bisa dihubungi, dipakai verifikasi offline.</p>'
            . '<p class="muted">Tanpa lisensi yang valid, panel admin diblokir — situs publik tetap tampil dengan banner "Lisensi tidak valid". Pemeriksaan lisensi di sisi server tidak bisa 100% anti-crack; kunci generator (private key) jangan pernah disimpan di server ini.</p>';
    }
    echo '<p><a href="../">← Kembali ke situs</a></p></div></div></body></html>';
    exit;
}
