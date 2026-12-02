#!/usr/bin/env php
<?php
/**
 * bin/api-snapshot.php — tulis snapshot JSON API ke folder lokal.
 *
 * Dipakai build Astro agar tidak membutuhkan server HTTP yang hidup:
 *   php bin/api-snapshot.php --out=theme/landing-astro/astro/.cms-cache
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
require_once $root . '/src/Cms.php';
require_once $root . '/src/Blocks.php';
require_once $root . '/src/Api.php';

use App\Api;
use App\Cms;

$out = $root . '/storage/api-snapshot';

foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--out=')) {
        $out = substr($arg, 6);
    } elseif ($arg === '--help' || $arg === '-h') {
        fwrite(STDOUT, "Pemakaian: php bin/api-snapshot.php [--out=DIR]\n");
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

    $write('settings.json', Api::settings());
    $write('nav.json', Api::nav());
    $write('pages.json', Api::pages());
    $write('posts.json', Api::allPosts());

    foreach (Cms::pages(true) as $page) {
        $payload = Api::page((string)$page['slug']);
        if ($payload !== null) {
            $write('pages/' . $page['slug'] . '.json', $payload);
        }
    }

    foreach (Cms::posts(true) as $post) {
        $payload = Api::post((string)$post['slug']);
        if ($payload !== null) {
            $write('posts/' . $post['slug'] . '.json', $payload);
        }
    }

    fwrite(STDOUT, "Snapshot API: {$count} file -> {$out}\n");
} catch (Throwable $e) {
    fwrite(STDERR, "Gagal membuat snapshot: {$e->getMessage()}\n");
    exit(1);
}
