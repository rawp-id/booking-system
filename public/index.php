<?php
/**
 * public/index.php — front controller situs publik (CMS + blog).
 * Rute: "/" beranda, "/{slug}" halaman, "/blog" daftar blog,
 * "/blog/{slug}" postingan, "/api/..." JSON API, "/booking" halaman booking.
 */
declare(strict_types=1);

require_once __DIR__ . '/../config/env.php';
require_once __DIR__ . '/../src/helpers.php';
require_once __DIR__ . '/../src/Db.php';
require_once __DIR__ . '/../src/Cms.php';
require_once __DIR__ . '/../src/Blocks.php';
require_once __DIR__ . '/_view.php';

use App\Cms;

Cms::install();

// Kompatibilitas callback OAuth Google client lama yang masih mengarah ke /index.php.
if (isset($_GET['code'], $_GET['state']) && !isset($_GET['__route'])) {
    header('Location: /booking.php?' . ($_SERVER['QUERY_STRING'] ?? ''));
    exit;
}

$route = trim((string)($_GET['__route'] ?? $_GET['p'] ?? ''), '/');

// Fallback: tentukan rute dari URL bila server tidak mengirim __route
// (mis. `php -S` tanpa router.php, FallbackResource Apache, atau PATH_INFO).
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

/* ---------- Beranda statis dari tema (mis. index.html hasil build Astro) ---------- */
if ($route === '') {
    $staticHome = Cms::themeFile('index.html');
    if ($staticHome !== null && siteServeStaticHome($staticHome)) {
        return;
    }
}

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
