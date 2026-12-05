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
require_once __DIR__ . '/_view.php';

use App\{Auth, Cms, Saas, Tenant};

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

/* ---------- Halaman CMS ---------- */
$page = $route === '' ? Cms::homePage() : Cms::pageBySlug($route);
$is404 = false;

if (!$page) {
    $is404 = true;
    http_response_code(404);
    $page = siteNotFoundPage($route);
}

$blocks = $is404 ? [] : Cms::blocks((int)$page['id']);

echo siteRenderPage($page, $blocks, $is404);
