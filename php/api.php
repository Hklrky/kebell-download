<?php
/**
 * Kebell Download — Endpoint publik (JSON)
 *   GET php/api.php?action=list&category=game&sort=downloads&q=chat&page=1
 *   GET php/api.php?action=detail&slug=chatkita
 *   GET php/api.php?action=categories
 *   GET php/api.php?action=settings
 *   POST php/api.php?action=download  (body: slug, kind=download|mirror)
 *   POST php/api.php?action=view      (body: slug)
 *   POST php/api.php?action=favorite  (body: slug, token)
 *
 * Kalau MySQL tidak tersedia, endpoint list/detail/categories
 * otomatis fallback ke data/apps.json (versi statis tetap jalan).
 */
require_once __DIR__ . '/db.php';

$action = kebell_clean_text($_GET['action'] ?? 'list', 30);
$pdo = kebell_pdo();

// Status instalasi — dipakai js/app.js untuk mengarahkan ke install/
// bila database belum terhubung. Tidak pernah membocorkan kredensial.
if ($action === 'status') {
    kebell_json([
        'ok' => true,
        'installed' => kebell_is_installed(),
        'db' => $pdo !== null ? 'mysql' : 'json',
        'source' => $pdo !== null ? 'mysql' : 'json',
    ]);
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
        $where .= ' AND (a.name LIKE :q OR a.description LIKE :q OR a.developer LIKE :q)';
        $params[':q'] = '%' . $q . '%';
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
    kebell_json(['ok' => true, 'source' => 'mysql', 'total' => (int)$count->fetchColumn(), 'page' => $page, 'apps' => $stmt->fetchAll()]);
}

if ($action === 'detail') {
    $slug = kebell_clean_text($_GET['slug'] ?? '', 150);
    $stmt = $pdo->prepare('SELECT a.*, c.name AS category_name FROM apps a JOIN categories c ON c.id = a.category_id WHERE a.slug = :slug AND a.is_active = 1 LIMIT 1');
    $stmt->execute([':slug' => $slug]);
    $app = $stmt->fetch();
    if (!$app) {
        kebell_json(['ok' => false, 'error' => 'APK tidak ditemukan'], 404);
    }
    $links = $pdo->prepare('SELECT kind, label, url FROM app_links WHERE app_id = :id AND is_active = 1 ORDER BY sort_order ASC');
    $links->execute([':id' => $app['id']]);
    $app['links'] = $links->fetchAll();
    kebell_json(['ok' => true, 'source' => 'mysql', 'app' => $app]);
}

if ($action === 'categories') {
    $rows = $pdo->query('SELECT * FROM categories WHERE is_active = 1 ORDER BY sort_order ASC')->fetchAll();
    kebell_json(['ok' => true, 'source' => 'mysql', 'categories' => $rows]);
}

if ($action === 'settings') {
    $rows = $pdo->query('SELECT `key`, `value` FROM settings')->fetchAll(PDO::FETCH_KEY_PAIR);
    $ann = $pdo->query("SELECT message FROM announcements WHERE is_active = 1 ORDER BY created_at DESC LIMIT 1")->fetch();
    kebell_json(['ok' => true, 'source' => 'mysql', 'settings' => $rows, 'announcement' => $ann['message'] ?? '']);
}

if ($action === 'download' || $action === 'view') {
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
