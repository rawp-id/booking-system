<?php
/**
 * router.php — router untuk PHP built-in server.
 * Jalankan: php -S 127.0.0.1:8080 router.php
 */
declare(strict_types=1);

$uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$uri = '/' . ltrim(rawurldecode($uri), '/');

// Blokir file/folder sensitif saat memakai built-in server.
if (preg_match('~^/(config|src|database|storage|bin)(/|$)~', $uri)
    || preg_match('~^/(\.env|\.git|\.htaccess|schema\.sql|composer\.(json|lock))~', $uri)
    || preg_match('~^/theme/[^/]+/(astro|node_modules)(/|$)~i', $uri)
    || preg_match('~^/theme/.*\.php$~i', $uri)
    || preg_match('~\.(sqlite|sqlite-journal|sqlite-wal|sqlite-shm|log|ini|bak)$~i', $uri)) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Forbidden';
    return true;
}

// File statis yang benar-benar ada: biarkan server yang menyajikan.
$target = __DIR__ . $uri;
if ($uri !== '/' && is_file($target)) {
    return false;
}

// Halaman booking (dukung URL bersih dan nama file lama).
if ($uri === '/booking' || $uri === '/booking/' || $uri === '/booking.php') {
    require __DIR__ . '/public/booking.php';
    return true;
}

// Folder publik tanpa index: biarkan server menanganinya.
if ($uri !== '/' && is_dir($target) && is_file(rtrim($target, '/') . '/index.php')) {
    return false;
}

// Semua rute lain ditangani front controller CMS.
$_GET['__route'] = trim($uri, '/');
require __DIR__ . '/public/index.php';
return true;
