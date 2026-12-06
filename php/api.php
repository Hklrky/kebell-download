<?php
/**
 * Kebell Download — Endpoint publik (JSON)
 *   GET php/api.php?action=list&category=game&sort=downloads&q=chat&page=1
 *   GET php/api.php?action=detail&slug=chatkita
 *   GET php/api.php?action=categories
 *   GET php/api.php?action=settings
 *   POST php/api.php?action=stats     (body: token — total live + pengunjung online)
 *   POST php/api.php?action=download  (body: slug, kind=download|mirror)
 *   POST php/api.php?action=view      (body: slug)
 *   POST php/api.php?action=favorite  (body: slug, token)
 *
 * Kalau MySQL tidak tersedia, endpoint list/detail/categories
 * otomatis fallback ke data/apps.json (versi statis tetap jalan).
 */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/license.php';

/**
 * Link unduh bertoken untuk daftar APK: URL asli TIDAK PERNAH
 * dikirim ke browser — yang dikirim hanya gateway php/download.php
 * dengan token per-link (HMAC + 15 menit, terikat token lisensi).
 * Tanpa token lisensi yang valid: kembalikan array kosong (APK tetap
 * tampil, tombol unduhnya tidak punya link yang bisa dipakai).
 */
function kebell_api_tokenized_links(PDO $pdo, array $apps): array
{
    $ids = array_values(array_unique(array_map(static function ($a) {
        return (int)$a['id'];
    }, $apps)));
    $out = [];
    if (!$ids) {
        return $out;
    }
    $tok = kebell_license_get_token($pdo);
    if ($tok === null) {
        return $out;
    }
    $in = implode(',', $ids);
    $rows = $pdo->query("SELECT id, app_id, kind, label FROM app_links WHERE app_id IN ($in) AND is_active = 1 ORDER BY app_id, sort_order ASC")->fetchAll();
    $slugs = [];
    foreach ($apps as $a) {
        $slugs[(int)$a['id']] = (string)$a['slug'];
    }
    foreach ($rows as $r) {
        $lt = kebell_license_make_link_token($pdo, $slugs[(int)$r['app_id']], (int)$r['id']);
        if ($lt === null) {
            continue;
        }
        $url = 'php/download.php?app=' . rawurlencode($slugs[(int)$r['app_id']])
            . '&link=' . (int)$r['id'] . '&exp=' . $lt['exp'] . '&sig=' . $lt['sig'];
        $out[(int)$r['app_id']][] = ['kind' => $r['kind'], 'label' => $r['label'], 'url' => $url, 'tokenized' => true];
    }
    return $out;
}

$action = kebell_clean_text($_GET['action'] ?? 'list', 30);
$pdo = kebell_pdo();

// Status instalasi — dipakai js/app.js untuk mengarahkan ke install/
// bila database belum terhubung. Tidak pernah membocorkan kredensial.
// Info lisensi ikut disertakan (ringkas) supaya halaman publik bisa
// menampilkan banner "Lisensi tidak valid" bila perlu.
if ($action === 'status') {
    $status = [
        'ok' => true,
        'installed' => kebell_is_installed(),
        'db' => $pdo !== null ? 'mysql' : 'json',
        'source' => $pdo !== null ? 'mysql' : 'json',
    ];
    if ($pdo !== null && is_file(__DIR__ . '/license.php')) {
        try {
            require_once __DIR__ . '/license.php';
            $c = kebell_license_check($pdo);
            $status['license_valid'] = $c['valid'];
            $status['license_status'] = $c['status'];
            $status['license_reason'] = $c['reason'];
            $tok = kebell_license_get_token($pdo);
            $status['license_token_valid'] = $tok !== null;
            $status['license_token_source'] = $tok['source'] ?? '';
            $integ = kebell_license_check_integrity($pdo);
            $status['integrity'] = $integ['status'];
        } catch (Throwable $e) {
            $status['license_valid'] = false;
            $status['license_status'] = 'error';
        }
    }
    kebell_json($status);
}

function kebell_fallback_apps(): array
{
    $path = dirname(__DIR__) . '/data/apps.json';
    $raw = @file_get_contents($path);
    $data = $raw ? json_decode($raw, true) : null;
    if (!$data || empty($data['apps'])) {
        return ['apps' => [], 'categories' => [], 'site' => []];
    }
    return $data;
}

function kebell_fallback_list(): void
{
    $data = kebell_fallback_apps();
    $apps = array_values(array_filter($data['apps'], static function ($a) {
        return !empty($a['active']);
    }));
    $q = kebell_clean_text($_GET['q'] ?? '', 100);
    $cat = kebell_clean_text($_GET['category'] ?? '', 50);
    if ($q !== '') {
        $apps = array_values(array_filter($apps, static function ($a) use ($q) {
            $hay = mb_strtolower($a['name'] . ' ' . $a['description'] . ' ' . ($a['developer'] ?? ''), 'UTF-8');
            return mb_strpos($hay, mb_strtolower($q, 'UTF-8')) !== false;
        }));
    }
    if ($cat !== '' && $cat !== 'semua') {
        $apps = array_values(array_filter($apps, static function ($a) use ($cat) {
            return $a['category'] === $cat;
        }));
    }
    $sort = kebell_clean_text($_GET['sort'] ?? 'downloads', 20);
    usort($apps, static function ($a, $b) use ($sort) {
        return match ($sort) {
            'newest' => strcmp($b['updated'] ?? '', $a['updated'] ?? ''),
            'rating' => ($b['rating'] ?? 0) <=> ($a['rating'] ?? 0),
            'name' => strcmp($a['name'], $b['name']),
            'size' => ($a['sizeMB'] ?? 0) <=> ($b['sizeMB'] ?? 0),
            'views' => ($b['views'] ?? 0) <=> ($a['views'] ?? 0),
            default => ($b['downloads'] ?? 0) <=> ($a['downloads'] ?? 0),
        };
    });
    kebell_json(['ok' => true, 'source' => 'json', 'total' => count($apps), 'apps' => $apps]);
}

if ($pdo === null) {
    if ($action === 'list') {
        kebell_fallback_list();
    }
    if ($action === 'categories' || $action === 'settings') {
        $data = kebell_fallback_apps();
        kebell_json(['ok' => true, 'source' => 'json', 'categories' => $data['categories'] ?? [], 'site' => $data['site'] ?? []]);
    }
    if ($action === 'detail') {
        $slug = kebell_clean_text($_GET['slug'] ?? '', 150);
        $data = kebell_fallback_apps();
        foreach ($data['apps'] as $app) {
            if ($app['id'] === $slug || ($app['slug'] ?? '') === $slug) {
                kebell_json(['ok' => true, 'source' => 'json', 'app' => $app]);
            }
        }
        kebell_json(['ok' => false, 'error' => 'APK tidak ditemukan'], 404);
    }
    kebell_json(['ok' => false, 'error' => 'Database belum dikonfigurasi, pakai mode statis'], 503);
}

if ($action === 'list') {
    $q = kebell_clean_text($_GET['q'] ?? '', 100);
    $cat = kebell_clean_text($_GET['category'] ?? '', 50);
    $sort = kebell_clean_text($_GET['sort'] ?? 'downloads', 20);
    $page = max(1, (int)($_GET['page'] ?? 1));
    $perPage = 12;
    $offset = ($page - 1) * $perPage;
    $order = match ($sort) {
        'newest' => 'a.updated_at DESC',
        'rating' => 'a.rating DESC',
        'name' => 'a.name ASC',
        'size' => 'a.size_mb ASC',
        'views' => 'a.views DESC',
        default => 'a.downloads DESC',
    };
    $where = 'WHERE a.is_active = 1';
    $params = [];
    if ($cat !== '' && $cat !== 'semua') {
        $where .= ' AND c.slug = :cat';
        $params[':cat'] = $cat;
    }
    if ($q !== '') {
        $where .= ' AND (a.name LIKE :q1 OR a.description LIKE :q2 OR a.developer LIKE :q3)';
        $params[':q1'] = $params[':q2'] = $params[':q3'] = '%' . $q . '%';
    }
    $sql = "SELECT a.*, c.name AS category_name, c.slug AS category_slug
            FROM apps a JOIN categories c ON c.id = a.category_id
            $where ORDER BY $order LIMIT :lim OFFSET :off";
    $stmt = $pdo->prepare($sql);
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v, PDO::PARAM_STR);
    }
    $stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $count = $pdo->prepare("SELECT COUNT(*) FROM apps a JOIN categories c ON c.id = a.category_id $where");
    foreach ($params as $k => $v) {
        $count->bindValue($k, $v, PDO::PARAM_STR);
    }
    $count->execute();
    $apps = $stmt->fetchAll();
    // Lampirkan link bertoken (bukan URL asli) supaya tombol Unduh
    // di halaman publik langsung memakai gateway bertoken.
    $linksByApp = kebell_api_tokenized_links($pdo, $apps);
    foreach ($apps as &$app) {
        $app['links'] = $linksByApp[(int)$app['id']] ?? [];
    }
    unset($app);
    kebell_json(['ok' => true, 'source' => 'mysql', 'total' => (int)$count->fetchColumn(), 'page' => $page, 'apps' => $apps]);
}

if ($action === 'detail') {
    $slug = kebell_clean_text($_GET['slug'] ?? '', 150);
    $stmt = $pdo->prepare('SELECT a.*, c.name AS category_name FROM apps a JOIN categories c ON c.id = a.category_id WHERE a.slug = :slug AND a.is_active = 1 LIMIT 1');
    $stmt->execute([':slug' => $slug]);
    $app = $stmt->fetch();
    if (!$app) {
        kebell_json(['ok' => false, 'error' => 'APK tidak ditemukan'], 404);
    }
    $links = $pdo->prepare('SELECT id, kind, label FROM app_links WHERE app_id = :id AND is_active = 1 ORDER BY sort_order ASC');
    $links->execute([':id' => $app['id']]);
    $linkRows = $links->fetchAll();
    // URL asli tidak dikirim mentah — hanya gateway bertoken.
    $tokenized = [];
    foreach ($linkRows as $lr) {
        $lt = kebell_license_make_link_token($pdo, (string)$app['slug'], (int)$lr['id']);
        if ($lt === null) {
            continue;
        }
        $tokenized[] = [
            'kind' => $lr['kind'], 'label' => $lr['label'],
            'url' => 'php/download.php?app=' . rawurlencode((string)$app['slug']) . '&link=' . (int)$lr['id'] . '&exp=' . $lt['exp'] . '&sig=' . $lt['sig'],
            'tokenized' => true,
        ];
    }
    $app['links'] = $tokenized;
    $app['license_valid'] = kebell_license_is_valid($pdo);
    kebell_json(['ok' => true, 'source' => 'mysql', 'app' => $app]);
}

if ($action === 'categories') {
    $rows = $pdo->query('SELECT * FROM categories WHERE is_active = 1 ORDER BY sort_order ASC')->fetchAll();
    kebell_json(['ok' => true, 'source' => 'mysql', 'categories' => $rows]);
}

if ($action === 'settings') {
    $rows = $pdo->query('SELECT `key`, `value` FROM settings')->fetchAll(PDO::FETCH_KEY_PAIR);
    kebell_json(['ok' => true, 'source' => 'mysql', 'settings' => $rows]);
}

if ($action === 'stats') {
    // Statistik live untuk polling halaman publik (tiap ~15 detik):
    // total APK/unduhan/dilihat + angka per APK + pengunjung online.
    // Online dihitung dari heartbeat token pengunjung (tabel
    // visitors_online dibuat otomatis bila belum ada; token yang
    // tidak terlihat 5 menit dihapus). Tanpa token yang valid,
    // statistik tetap dikembalikan dengan online = jumlah saat ini.
    $token = kebell_clean_text($_POST['token'] ?? '', 64);
    if (preg_match('/^[a-f0-9]{32,64}$/', $token)) {
        try {
            $pdo->exec('CREATE TABLE IF NOT EXISTS visitors_online (token VARCHAR(64) NOT NULL PRIMARY KEY, last_seen TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
            $pdo->prepare('INSERT INTO visitors_online (token, last_seen) VALUES (:t, NOW()) ON DUPLICATE KEY UPDATE last_seen = NOW()')->execute([':t' => $token]);
            $pdo->exec('DELETE FROM visitors_online WHERE last_seen < (NOW() - INTERVAL 5 MINUTE)');
        } catch (Throwable $e) {
            // Statistik tetap jalan tanpa angka online.
        }
    }
    $online = 0;
    try {
        $online = (int)$pdo->query('SELECT COUNT(*) FROM visitors_online WHERE last_seen >= (NOW() - INTERVAL 5 MINUTE)')->fetchColumn();
    } catch (Throwable $e) {
        $online = 0;
    }
    $tot = $pdo->query('SELECT COUNT(*) AS apps, COALESCE(SUM(downloads), 0) AS downloads, COALESCE(SUM(views), 0) AS views FROM apps WHERE is_active = 1')->fetch();
    $cats = (int)$pdo->query('SELECT COUNT(*) FROM categories WHERE is_active = 1')->fetchColumn();
    $rows = $pdo->query('SELECT slug AS id, downloads, views FROM apps WHERE is_active = 1 ORDER BY downloads DESC LIMIT 200')->fetchAll();
    kebell_json([
        'ok' => true, 'source' => 'mysql',
        'total_apps' => (int)$tot['apps'],
        'total_downloads' => (int)$tot['downloads'],
        'total_views' => (int)$tot['views'],
        'categories' => $cats,
        'online' => $online,
        'apps' => $rows,
        'now' => date('Y-m-d H:i:s'),
    ]);
}

if ($action === 'download' || $action === 'view') {
    // Jalur penting: verifikasi lisensi di setiap aksi unduh/lihat.
    // Unduh butuh token kapabilitas (scope download); lihat butuh
    // lisensi yang valid. Tanpa itu: 403, link gateway pun menolak.
    if ($action === 'download') {
        kebell_license_require_token($pdo, 'download');
    } elseif (!kebell_license_is_valid($pdo)) {
        kebell_json(['ok' => false, 'error' => 'Lisensi tidak valid — aktifkan lisensi di php/license.php.'], 403);
    }
    $slug = kebell_clean_text($_POST['slug'] ?? '', 150);
    $kind = kebell_clean_text($_POST['kind'] ?? 'download', 20);
    if (!in_array($kind, ['download', 'mirror'], true)) {
        $kind = 'download';
    }
    $stmt = $pdo->prepare('SELECT id FROM apps WHERE slug = :slug LIMIT 1');
    $stmt->execute([':slug' => $slug]);
    $app = $stmt->fetch();
    if (!$app) {
        kebell_json(['ok' => false, 'error' => 'APK tidak ditemukan'], 404);
    }
    if ($action === 'download') {
        $pdo->prepare('INSERT INTO downloads (app_id, link_kind, user_agent) VALUES (:id, :kind, :ua)')
            ->execute([':id' => $app['id'], ':kind' => $kind, ':ua' => substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255)]);
        $pdo->prepare('UPDATE apps SET downloads = downloads + 1 WHERE id = :id')->execute([':id' => $app['id']]);
    } else {
        $pdo->prepare('INSERT INTO views (app_id, user_agent) VALUES (:id, :ua)')
            ->execute([':id' => $app['id'], ':ua' => substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255)]);
        $pdo->prepare('UPDATE apps SET views = views + 1 WHERE id = :id')->execute([':id' => $app['id']]);
    }
    kebell_json(['ok' => true, 'action' => $action]);
}

if ($action === 'favorite') {
    if (!kebell_license_is_valid($pdo)) {
        kebell_json(['ok' => false, 'error' => 'Lisensi tidak valid — aktifkan lisensi di php/license.php.'], 403);
    }
    $slug = kebell_clean_text($_POST['slug'] ?? '', 150);
    $token = kebell_clean_text($_POST['token'] ?? '', 64);
    if (!preg_match('/^[a-f0-9]{32,64}$/', $token)) {
        kebell_json(['ok' => false, 'error' => 'Token tidak valid'], 400);
    }
    $stmt = $pdo->prepare('SELECT id FROM apps WHERE slug = :slug LIMIT 1');
    $stmt->execute([':slug' => $slug]);
    $app = $stmt->fetch();
    if (!$app) {
        kebell_json(['ok' => false, 'error' => 'APK tidak ditemukan'], 404);
    }
    $pdo->prepare('INSERT IGNORE INTO favorites (app_id, visitor_token) VALUES (:id, :token)')
        ->execute([':id' => $app['id'], ':token' => $token]);
    kebell_json(['ok' => true]);
}

kebell_json(['ok' => false, 'error' => 'Aksi tidak dikenal'], 400);
