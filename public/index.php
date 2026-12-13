<?php
/**
 * public/index.php — front controller SaaS + situs publik multi-bisnis.
 *
 * Rute:
 *   /                       landing SaaS
 *   /signup                 info: pendaftaran hanya lewat admin
 *   /login                  login pemilik bisnis
 *   /b/{slug}               beranda situs bisnis
 *   /b/{slug}/{page}        halaman CMS bisnis
 *   /b/{slug}/blog...       blog bisnis
 *   /b/{slug}/booking       halaman booking bisnis
 *   /b/{slug}/api...        JSON API bisnis
 */
declare(strict_types=1);

require_once __DIR__ . '/../config/env.php';
require_once __DIR__ . '/../src/helpers.php';
require_once __DIR__ . '/../src/Db.php';
require_once __DIR__ . '/../src/Tenant.php';
require_once __DIR__ . '/../src/Saas.php';
require_once __DIR__ . '/../src/Auth.php';
require_once __DIR__ . '/../src/Cms.php';
require_once __DIR__ . '/../src/Blocks.php';
require_once __DIR__ . '/../src/Templates.php';
require_once __DIR__ . '/../src/TemplateContent.php';
require_once __DIR__ . '/../src/TemplateRenderer.php';
require_once __DIR__ . '/_view.php';

use App\{Auth, Cms, Saas, Templates, TemplateContent, TemplateRenderer, Tenant};

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

Saas::install();

$route = trim((string)($_GET['__route'] ?? $_GET['p'] ?? ''), '/');

// Fallback: tentukan rute dari URL bila server tidak mengirim __route.
if ($route === '' && !isset($_GET['__route']) && !isset($_GET['p'])) {
    $uri = (string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?? '/');
    $script = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
    $baseDir = rtrim(str_replace('\\', '/', dirname($script)), '/');
    if ($baseDir === '.' || $baseDir === '/') {
        $baseDir = '';
    }
    $path = $uri;
    if ($baseDir !== '' && ($path === $baseDir || str_starts_with($path, $baseDir . '/'))) {
        $path = substr($path, strlen($baseDir));
    }
    $path = preg_replace('~^/index\.php~', '', $path) ?? $path;
    $route = trim(rawurldecode($path), '/');
}

/* ---------- Rute SaaS (tanpa tenant) ---------- */
if ($route === 'signup' || $route === 'register') {
    require __DIR__ . '/signup.php';
    return;
}
if ($route === 'login') {
    require __DIR__ . '/login.php';
    return;
}
if ($route === 'logout') {
    Auth::logout();
    header('Location: /');
    exit;
}

/* ---------- Callback OAuth universal login pelanggan ---------- */
if ($route === 'oauth/google' || $route === 'oauth/google/') {
    require __DIR__ . '/google-callback.php';
    return;
}

/* ---------- Resolusi tenant dari /b/{slug} ---------- */
$tenantResolved = false;
if (preg_match('~^b/([a-z0-9][a-z0-9-]*)(?:/(.*))?$~', $route, $m)) {
    $business = Tenant::findBySlug($m[1]);
    if (!$business || ($business['status'] ?? '') !== 'active') {
        http_response_code(404);
        echo '<!doctype html><html lang="id"><head><meta charset="utf-8"><title>Bisnis tidak ditemukan</title></head><body style="font-family:system-ui;padding:48px;text-align:center"><h1>Bisnis tidak ditemukan</h1><p>Alamat ini tidak tersedia atau bisnis sedang tidak aktif.</p><p><a href="/">Kembali ke beranda</a></p></body></html>';
        return;
    }
    Tenant::set($business);
    $tenantResolved = true;
    $route = trim((string)($m[2] ?? ''), '/');
    $_SESSION['booking_business_slug'] = (string)$business['slug'];

    // URL aset template relatif; beranda wajib berakhiran "/" agar
    // "styles.css" tidak resolves ke /b/styles.css.
    $requestPath = (string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?? '/');
    if (($m[2] ?? '') === '' && preg_match('~^/b/[a-z0-9][a-z0-9-]*$~', $requestPath)) {
        $query = (string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_QUERY) ?? '');
        header('Location: ' . Tenant::url('') . ($query !== '' ? '?' . $query : ''), true, 301);
        return;
    }
}

/* ---------- Kompatibilitas callback OAuth Google lama (/booking.php) ---------- */
if (!$tenantResolved && ($route === 'booking' || $route === 'booking.php')) {
    $slug = (string)($_SESSION['booking_business_slug'] ?? '');
    $business = $slug !== '' ? Tenant::findBySlug($slug) : Tenant::defaultBusiness();
    if (!$business) {
        $business = Tenant::defaultBusiness();
    }
    if ($business) {
        Tenant::set($business);
        $tenantResolved = true;
    }
}

/* ---------- Landing SaaS di root ---------- */
if (!$tenantResolved) {
    if ($route === '') {
        require __DIR__ . '/landing.php';
        return;
    }
    if ($route === 'api' || str_starts_with($route, 'api/')) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(404);
        echo json_encode(['error' => 'API tersedia di /b/{slug}/api.']);
        return;
    }
    http_response_code(404);
    echo '<!doctype html><html lang="id"><head><meta charset="utf-8"><title>Tidak ditemukan</title></head><body style="font-family:system-ui;padding:48px;text-align:center"><h1>Halaman tidak ditemukan</h1><p><a href="/">Kembali ke beranda</a></p></body></html>';
    return;
}

Cms::install();

/* ---------- JSON API ---------- */
if ($route === 'api' || str_starts_with($route, 'api/')) {
    require __DIR__ . '/api.php';
    return;
}

/* ---------- Booking ---------- */
if ($route === 'booking' || $route === 'booking.php') {
    require __DIR__ . '/booking.php';
    return;
}

/* ---------- Template situs ---------- */
$activeTemplate = Templates::active();
$templatePageId = null;
if ($activeTemplate !== '') {
    // Aset template: /b/{slug}/styles.css, /b/{slug}/assets/...
    if ($route !== '' && !str_ends_with(strtolower($route), '.html')) {
        $asset = Templates::assetFile($activeTemplate, $route);
        if ($asset !== null) {
            header('Content-Type: ' . Templates::mime($asset));
            header('Cache-Control: public, max-age=300');
            header('Content-Length: ' . (string)filesize($asset));
            readfile($asset);
            return;
        }
    }
    $templatePageId = Templates::pageIdByRoute($activeTemplate, $route);
}

if ($activeTemplate !== '' && $templatePageId !== null) {
    // Halaman selain beranda memakai URL tanpa "/" agar aset relatif tetap
    // di-resolve dari /b/{slug}/.
    $requestPath = (string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?? '/');
    $pageRoute = trim((string)(Templates::page($activeTemplate, $templatePageId)['route'] ?? ''), '/');
    if ($pageRoute !== '' && str_ends_with($requestPath, '/')) {
        $query = (string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_QUERY) ?? '');
        header('Location: ' . Templates::pageUrl($activeTemplate, $templatePageId, Tenant::basePath()) . ($query !== '' ? '?' . $query : ''), true, 301);
        return;
    }

    $content = TemplateContent::load(Tenant::id(), $activeTemplate);
    try {
        $renderer = new TemplateRenderer();
        $html = $renderer->render($activeTemplate, $templatePageId, $content, Tenant::basePath());
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-cache');
        echo $html;
        return;
    } catch (Throwable $e) {
        http_response_code(500);
        echo '<!doctype html><html lang="id"><head><meta charset="utf-8"><title>Template bermasalah</title></head><body style="font-family:system-ui;padding:48px;text-align:center"><h1>Template belum bisa dirender</h1><p>' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . '</p></body></html>';
        return;
    }
}

/* ---------- Blog ---------- */
if ($route === 'blog' || preg_match('~^blog/page/(\d+)$~', $route, $__blogMatch)) {
    $blogPage = isset($__blogMatch[1]) ? max(1, (int)$__blogMatch[1]) : 1;
    $perPage = max(1, (int)Cms::setting('blog_per_page', '9'));
    $total = Cms::postsCount(true);
    $totalPages = max(1, (int)ceil($total / $perPage));
    $blogPage = min($blogPage, $totalPages);
    $posts = Cms::posts(true, null, $perPage, ($blogPage - 1) * $perPage);
    echo siteRenderBlogIndex($posts, ['page' => $blogPage, 'pages' => $totalPages, 'total' => $total]);
    return;
}

if (str_starts_with($route, 'blog/')) {
    $post = Cms::postBySlug(substr($route, 5));
    if (!$post) {
        http_response_code(404);
        echo siteRenderPage(siteNotFoundPage($route), [], true);
        return;
    }
    echo siteRenderPost($post);
    return;
}

/* ---------- Rute tidak dikenal ---------- */
if ($activeTemplate !== '') {
    http_response_code(404);
    echo '<!doctype html><html lang="id"><head><meta charset="utf-8"><title>Halaman tidak ditemukan</title></head><body style="font-family:system-ui;padding:48px;text-align:center"><h1>Halaman tidak ditemukan</h1><p>Alamat ini tidak tersedia di template situs.</p><p><a href="' . htmlspecialchars(Tenant::url(''), ENT_QUOTES, 'UTF-8') . '">Kembali ke beranda</a></p></body></html>';
    return;
}

/* ---------- Tanpa template aktif ---------- */
http_response_code(503);
echo '<!doctype html><html lang="id"><head><meta charset="utf-8"><title>Situs belum siap</title></head><body style="font-family:system-ui;padding:48px;text-align:center"><h1>Situs belum siap</h1><p>Template situs belum dipilih. Hubungi pemilik bisnis untuk mengaktifkannya di dashboard.</p></body></html>';
