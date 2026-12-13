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
 * Hasil: HTML semua halaman template, aset, dan snapshot JSON API.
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
require_once $root . '/src/Templates.php';
require_once $root . '/src/TemplateContent.php';
require_once $root . '/src/TemplateRenderer.php';
require_once $root . '/src/Forms.php';
require_once $root . '/src/Api.php';

use App\Api;
use App\Cms;
use App\Saas;
use App\Forms;
use App\Templates;
use App\TemplateContent;
use App\TemplateRenderer;
use App\Tenant;

$options = [
    'out' => $root . '/dist',
    'booking-url' => '',
    'form-base' => '',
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
    } elseif (str_starts_with($arg, '--form-base=')) {
        $options['form-base'] = substr($arg, 12);
    } elseif ($arg === '--help' || $arg === '-h') {
        fwrite(STDOUT, "Pemakaian: php bin/export.php --out=dist [--clean] [--business=slug] [--booking-url=URL] [--form-base=URL]\n");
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

// Formulir butuh server dinamis. Tanpa basis URL, form dirender sebagai
// catatan nonaktif di HTML statis agar tidak ada tombol yang menuju 404.
$formBase = trim($options['form-base']);
if ($formBase === '') {
    $formBase = trim((string)Cms::setting('static_booking_url'));
    if ($formBase === '') {
        $formBase = trim($options['booking-url']);
    }
    $formBase = preg_replace('~/booking/?$~i', '', $formBase) ?? $formBase;
}
if ($formBase !== '' && !preg_match('~^https?://~i', $formBase)) {
    $formBase = '';
}
Forms::setActionBase($formBase !== '' ? $formBase : '');

$counts = ['pages' => 0, 'json' => 0, 'assets' => 0];

/* ---------- Halaman template ---------- */
$templateId = Templates::active();
$templateManifest = $templateId !== '' ? Templates::get($templateId) : null;
if ($templateId !== '' && $templateManifest) {
    $content = TemplateContent::load(Tenant::id(), $templateId);
    $renderer = new TemplateRenderer();
    foreach (Templates::pages($templateId, '') as $templatePage) {
        $html = $renderer->render($templateId, $templatePage['id'], $content, '');
        // Media lama mungkin tersimpan sebagai /public/uploads/...; di situs
        // statis folder uploads berada di root dist/.
        $html = str_replace('/public/uploads/', '/uploads/', $html);
        // Aset template memakai URL relatif; <base> menjaga halaman di
        // sub-folder tetap menemukan styles.css/assets.
        if (stripos($html, '<base ') === false) {
            $html = preg_replace('~<head([^>]*)>~i', '<head$1><base href="/">', $html, 1) ?? $html;
        }
        $route = (string)$templatePage['route'];
        $path = $route === '' ? $out . '/index.html' : $out . '/' . $route . '/index.html';
        exportWrite($path, $html);
        $counts['pages']++;
    }
}

/* ---------- 404 ---------- */
exportWrite($out . '/404.html', exportNotFoundPage());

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
exportJson($out . '/api/v1/site.json', Api::site());
exportJson($out . '/api/v1/pages.json', Api::pages());
exportJson($out . '/api/v1/settings.json', Api::settings());
exportJson($out . '/api/v1/forms.json', Api::forms());
$counts['json'] += 4;

foreach (Forms::all() as $form) {
    if (empty($form['is_active'])) {
        continue;
    }
    $payload = Api::form((string)$form['form_key']);
    if ($payload !== null) {
        exportJson($out . '/api/v1/forms/' . $form['form_key'] . '.json', $payload);
        $counts['json']++;
    }
}

if ($templateId !== '') {
    foreach (Templates::pages($templateId, '') as $templatePage) {
        $payload = Api::page($templatePage['id']);
        if ($payload !== null) {
            exportJson($out . '/api/v1/pages/' . $templatePage['id'] . '.json', $payload);
            $counts['json']++;
        }
    }
}

/* ---------- Aset ---------- */
$counts['assets'] += exportCopyDir($root . '/public/assets', $out . '/assets');
if (is_dir($root . '/public/uploads')) {
    $counts['assets'] += exportCopyDir($root . '/public/uploads', $out . '/uploads');
}
if ($templateId !== '' && $templateManifest) {
    $templateDir = (string)$templateManifest['_dir'];
    if (is_dir($templateDir . '/assets')) {
        $counts['assets'] += exportCopyDir($templateDir . '/assets', $out . '/assets');
    }
    foreach (['styles.css', 'script.js'] as $asset) {
        if (is_file($templateDir . '/' . $asset)) {
            exportWrite($out . '/' . $asset, (string)file_get_contents($templateDir . '/' . $asset));
            $counts['assets']++;
        }
    }
}

exportWrite($out . '/.nojekyll', '');

fwrite(STDOUT, "Export selesai: {$out}\n");
fwrite(STDOUT, "  Halaman : {$counts['pages']}\n");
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

function exportNotFoundPage(): string
{
    $siteName = htmlspecialchars(Cms::setting('site_name', 'Booking Appointment'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    return '<!doctype html><html lang="id"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<title>Halaman tidak ditemukan — ' . $siteName . '</title>'
        . '<link rel="stylesheet" href="/assets/site.css"></head><body>'
        . '<main class="section"><div class="container container--narrow" style="text-align:center;padding:80px 0">'
        . '<span class="eyebrow">404</span>'
        . '<h1 class="section__title">Halaman tidak ditemukan</h1>'
        . '<p class="section__subtitle">Alamat yang Anda buka tidak tersedia atau sudah dipindahkan.</p>'
        . '<p><a class="button button--primary" href="/">Kembali ke beranda</a></p>'
        . '</div></main></body></html>';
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
