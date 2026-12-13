#!/usr/bin/env php
<?php
/**
 * bin/api-snapshot.php — tulis snapshot JSON API ke folder lokal.
 *
 * Dipakai build eksternal (Astro/Next/Vite) agar tidak membutuhkan server HTTP:
 *   php bin/api-snapshot.php --out=.cms-cache
 *   php bin/api-snapshot.php --business=nama-bisnis --out=.cms-cache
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
use App\Forms;
use App\Saas;
use App\Templates;
use App\Tenant;

$out = $root . '/storage/api-snapshot';
$businessSlug = '';

foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--out=')) {
        $out = substr($arg, 6);
    } elseif (str_starts_with($arg, '--business=')) {
        $businessSlug = substr($arg, 11);
    } elseif ($arg === '--help' || $arg === '-h') {
        fwrite(STDOUT, "Pemakaian: php bin/api-snapshot.php [--out=DIR] [--business=slug]\n");
        exit(0);
    } else {
        fwrite(STDERR, "Opsi tidak dikenal: {$arg}\n");
        exit(1);
    }
}

if (!str_starts_with($out, '/')) {
    $out = getcwd() . '/' . $out;
}
$out = rtrim(str_replace('\\', '/', $out), '/');
$root = rtrim(str_replace('\\', '/', $root), '/');

if ($out === '' || $out === '/' || $out === $root) {
    fwrite(STDERR, "Folder output tidak valid: {$out}\n");
    exit(1);
}

try {
    Saas::install();

    if ($businessSlug !== '') {
        $business = Tenant::setBySlug($businessSlug);
        if (!$business) {
            throw new RuntimeException("Bisnis tidak ditemukan: {$businessSlug}");
        }
    } else {
        $business = Tenant::defaultBusiness();
        if (!$business) {
            throw new RuntimeException('Belum ada bisnis di database.');
        }
        Tenant::set($business);
    }

    Tenant::setBasePathOverride('');
    Cms::setPublicBase('');
    Cms::install();
    $count = 0;

    $write = static function (string $path, mixed $data) use (&$count, $out): void {
        $file = $out . '/' . $path;
        $dir = dirname($file);
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new RuntimeException('Tidak bisa membuat folder: ' . $dir);
        }
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        if ($json === false || file_put_contents($file, $json . "\n") === false) {
            throw new RuntimeException('Tidak bisa menulis: ' . $file);
        }
        $count++;
    };

    $write('site.json', Api::site());
    $write('pages.json', Api::pages());
    $write('settings.json', Api::settings());
    $write('forms.json', Api::forms());

    foreach (Forms::all() as $form) {
        if (empty($form['is_active'])) {
            continue;
        }
        $payload = Api::form((string)$form['form_key']);
        if ($payload !== null) {
            $write('forms/' . $form['form_key'] . '.json', $payload);
        }
    }

    $templateId = Templates::active();
    if ($templateId !== '') {
        foreach (Templates::pages($templateId, '') as $page) {
            $payload = Api::page($page['id']);
            if ($payload !== null) {
                $write('pages/' . $page['id'] . '.json', $payload);
            }
        }
    }

    fwrite(STDOUT, "Snapshot API: {$count} file -> {$out}\n");
} catch (Throwable $e) {
    fwrite(STDERR, "Gagal membuat snapshot: {$e->getMessage()}\n");
    exit(1);
}
