#!/usr/bin/env php
<?php
/**
 * bin/export.php — export situs CMS menjadi situs statis.
 *
 * Pemakaian:
 *   php bin/export.php --out=dist
 *   php bin/export.php --out=dist --clean
 *   php bin/export.php --out=dist --business=nama-bisnis
 *   php bin/export.php --out=dist --booking-url=https://app.contoh.com/b/nama-bisnis/booking
 *
 * Hasil: HTML semua halaman + blog, aset, tema aktif, dan snapshot JSON API.
 * Booking tidak bisa statis; exporter membuat halaman pengalihan ke instance
 * dinamis (pakai --booking-url atau pengaturan "URL booking untuk situs statis").
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo 'Forbidden';
    exit;
}

$root = dirname(__DIR__);
require $root . '/config/env.php';
require_once $root . '/src/helpers.php';
require_once $root . '/src/Db.php';
require_once $root . '/src/Tenant.php';
require_once $root . '/src/Saas.php';
require_once $root . '/src/Cms.php';
require_once $root . '/src/Blocks.php';
require_once $root . '/src/Api.php';
require_once $root . '/public/_view.php';

use App\Api;
use App\Cms;
use App\Saas;
use App\Tenant;

$options = [
    'out' => $root . '/dist',
    'booking-url' => '',
    'business' => '',
    'clean' => false,
];

foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--clean') {
        $options['clean'] = true;
    } elseif (str_starts_with($arg, '--out=')) {
        $options['out'] = substr($arg, 6);
    } elseif (str_starts_with($arg, '--business=')) {
        $options['business'] = substr($arg, 11);
    } elseif (str_starts_with($arg, '--booking-url=')) {
        $options['booking-url'] = substr($arg, 14);
    } elseif ($arg === '--help' || $arg === '-h') {
        fwrite(STDOUT, "Pemakaian: php bin/export.php --out=dist [--clean] [--business=slug] [--booking-url=URL]\n");
        exit(0);
    } else {
        fwrite(STDERR, "Opsi tidak dikenal: {$arg}\n");
        exit(1);
    }
}

$out = $options['out'];
if (!str_starts_with($out, '/')) {
    $out = getcwd() . '/' . $out;
}
$out = rtrim(str_replace('\\', '/', $out), '/');
if ($out === '' || $out === '/' || $out === rtrim(str_replace('\\', '/', $root), '/')) {
    fwrite(STDERR, "Folder output tidak valid: {$out}\n");
    exit(1);
}

if ($options['clean'] && is_dir($out)) {
    exportRrmdir($out);
}

Saas::install();

$business = null;
if ($options['business'] !== '') {
    $business = Tenant::setBySlug($options['business']);
    if (!$business) {
        fwrite(STDERR, "Bisnis tidak ditemukan: {$options['business']}\n");
        exit(1);
    }
} else {
    $business = Tenant::defaultBusiness();
    if (!$business) {
        fwrite(STDERR, "Belum ada bisnis di database. Daftarkan bisnis terlebih dahulu.\n");
        exit(1);
    }
    Tenant::set($business);
}

// Export statis memakai URL root-relative milik situs itu sendiri.
Tenant::setBasePathOverride('');
Cms::setPublicBase('');
Cms::install();

$counts = ['pages' => 0, 'posts' => 0, 'json' => 0, 'assets' => 0];

/* ---------- Halaman ---------- */
$home = Cms::homePage();
$homeId = $home ? (int)$home['id'] : 0;

if ($home) {
    exportWrite($out . '/index.html', siteRenderPage($home, Cms::blocks((int)$home['id'])));
    $counts['pages']++;
}

foreach (Cms::pages(true) as $page) {
    if ((int)$page['id'] === $homeId || (int)$page['is_home'] === 1) {
        continue;
    }
    exportWrite(
        $out . '/' . $page['slug'] . '/index.html',
        siteRenderPage($page, Cms::blocks((int)$page['id']))
    );
    $counts['pages']++;
}

/* ---------- Blog ---------- */
$perPage = max(1, (int)Cms::setting('blog_per_page', '9'));
$totalPosts = Cms::postsCount(true);

if ($totalPosts > 0) {
    $totalPages = max(1, (int)ceil($totalPosts / $perPage));
    for ($i = 1; $i <= $totalPages; $i++) {
        $posts = Cms::posts(true, null, $perPage, ($i - 1) * $perPage);
        $html = siteRenderBlogIndex($posts, ['page' => $i, 'pages' => $totalPages, 'total' => $totalPosts]);
        $path = $i === 1 ? $out . '/blog/index.html' : $out . '/blog/page/' . $i . '/index.html';
        exportWrite($path, $html);
        $counts['pages']++;
    }

    foreach (Cms::posts(true) as $post) {
        exportWrite($out . '/blog/' . $post['slug'] . '/index.html', siteRenderPost($post));
        $counts['pages']++;
        $counts['posts']++;
    }
}

/* ---------- 404 ---------- */
exportWrite($out . '/404.html', siteRenderPage(siteNotFoundPage('404'), [], true));

/* ---------- Booking ---------- */
$bookingUrl = trim($options['booking-url']);
if ($bookingUrl === '') {
    $bookingUrl = trim(Cms::setting('static_booking_url'));
}
if ($bookingUrl !== '' && !preg_match('~^https?://~i', $bookingUrl)) {
    $bookingUrl = '';
}
exportWrite($out . '/booking/index.html', exportBookingPage($bookingUrl));

/* ---------- JSON API ---------- */
exportJson($out . '/api/settings.json', Api::settings());
exportJson($out . '/api/nav.json', Api::nav());
exportJson($out . '/api/pages.json', Api::pages());
exportJson($out . '/api/posts.json', Api::allPosts());
exportJson($out . '/api/categories.json', Api::categories());
exportJson($out . '/api/blocks-types.json', Api::blockTypes());
$counts['json'] += 6;

foreach (Cms::pages(true) as $page) {
    $payload = Api::page((string)$page['slug']);
    if ($payload !== null) {
        exportJson($out . '/api/pages/' . $page['slug'] . '.json', $payload);
        $counts['json']++;
    }
}
foreach (Cms::posts(true) as $post) {
    $payload = Api::post((string)$post['slug']);
    if ($payload !== null) {
        exportJson($out . '/api/posts/' . $post['slug'] . '.json', $payload);
        $counts['json']++;
    }
}

/* ---------- Aset ---------- */
$counts['assets'] += exportCopyDir($root . '/public/assets', $out . '/assets');
if (is_dir($root . '/public/uploads')) {
    $counts['assets'] += exportCopyDir($root . '/public/uploads', $out . '/uploads');
}
$theme = Cms::activeTheme();
if ($theme !== '') {
    $counts['assets'] += exportCopyDir($root . '/theme/' . $theme . '/assets', $out . '/theme/' . $theme . '/assets');
}

exportWrite($out . '/.nojekyll', '');

fwrite(STDOUT, "Export selesai: {$out}\n");
fwrite(STDOUT, "  Halaman : {$counts['pages']}\n");
fwrite(STDOUT, "  Postingan: {$counts['posts']}\n");
fwrite(STDOUT, "  JSON API : {$counts['json']} file\n");
fwrite(STDOUT, "  Aset     : {$counts['assets']} file\n");
if ($bookingUrl === '') {
    fwrite(STDOUT, "  Catatan  : URL booking statis belum diatur; halaman /booking hanya menampilkan petunjuk.\n");
}
exit(0);

/* ===================== helper export ===================== */

function exportWrite(string $path, string $content): void
{
    $dir = dirname($path);
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
        throw new RuntimeException('Tidak bisa membuat folder: ' . $dir);
    }
    if (file_put_contents($path, $content) === false) {
        throw new RuntimeException('Tidak bisa menulis file: ' . $path);
    }
}

function exportJson(string $path, mixed $data): void
{
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    if ($json === false) {
        throw new RuntimeException('Gagal encode JSON: ' . $path);
    }
    exportWrite($path, $json . "\n");
}

function exportCopyDir(string $src, string $dst): int
{
    if (!is_dir($src)) {
        return 0;
    }
    if (!is_dir($dst) && !mkdir($dst, 0755, true) && !is_dir($dst)) {
        throw new RuntimeException('Tidak bisa membuat folder: ' . $dst);
    }
    $count = 0;
    foreach (scandir($src) ?: [] as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $from = $src . '/' . $item;
        $to = $dst . '/' . $item;
        if (is_dir($from)) {
            $count += exportCopyDir($from, $to);
        } elseif (is_file($from)) {
            if (!copy($from, $to)) {
                throw new RuntimeException('Gagal menyalin: ' . $from);
            }
            $count++;
        }
    }
    return $count;
}

function exportRrmdir(string $dir): void
{
    foreach (scandir($dir) ?: [] as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $path = $dir . '/' . $item;
        if (is_dir($path)) {
            exportRrmdir($path);
        } else {
            @unlink($path);
        }
    }
    @rmdir($dir);
}

function exportBookingPage(string $bookingUrl): string
{
    $siteName = Cms::setting('site_name', 'Booking Appointment');
    $css = Cms::url('assets/site.css');
    $title = 'Booking — ' . $siteName;
    $name = htmlspecialchars($siteName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $stylesheet = htmlspecialchars($css, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

    if ($bookingUrl !== '') {
        $target = htmlspecialchars($bookingUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $script = json_encode($bookingUrl, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        return '<!doctype html><html lang="id"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<meta http-equiv="refresh" content="0;url=' . $target . '">'
            . '<title>' . htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</title>'
            . '<link rel="stylesheet" href="' . $stylesheet . '"></head><body>'
            . '<main class="section"><div class="container container--narrow" style="text-align:center;padding:80px 0">'
            . '<h1 class="section__title">Mengalihkan ke halaman booking…</h1>'
            . '<p class="section__subtitle">Booking memerlukan server. Jika tidak dialihkan otomatis, buka tautan berikut.</p>'
            . '<p><a class="button button--primary" href="' . $target . '">Buka halaman booking</a></p>'
            . '</div></main><script>location.replace(' . $script . ');</script></body></html>';
    }

    return '<!doctype html><html lang="id"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<title>' . htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</title>'
        . '<link rel="stylesheet" href="' . $stylesheet . '"></head><body>'
        . '<main class="section"><div class="container container--narrow" style="text-align:center;padding:80px 0">'
        . '<span class="eyebrow">' . $name . '</span>'
        . '<h1 class="section__title">Booking tetap berjalan di server</h1>'
        . '<p class="section__subtitle">Situs ini diekspor sebagai statis, sedangkan booking membutuhkan PHP dan database. '
        . 'Atur <strong>URL booking untuk situs statis</strong> di Pengaturan, atau jalankan ulang export dengan '
        . '<code>--booking-url=https://domain-anda/booking</code>.</p>'
        . '<p><a class="button button--primary" href="/">Kembali ke beranda</a></p>'
        . '</div></main></body></html>';
}
