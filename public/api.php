<?php
/**
 * public/api.php — JSON API publik (read-only).
 * Dipakai landing page yang dibangun dengan framework apa pun.
 *
 * Endpoint:
 *   GET /api                     daftar endpoint
 *   GET /api/v1/site             dokumen konten template lengkap
 *   GET /api/v1/pages            daftar halaman template + rute publik
 *   GET /api/v1/pages/{id}       konten satu halaman template
 *   GET /api/v1/settings         pengaturan situs publik
 *   GET /api/v1/posts            daftar postingan (?page=&per_page=&category=)
 *   GET /api/v1/posts/{slug}     detail postingan
 *   GET /api/v1/categories       kategori postingan
 *
 * Semua endpoint di atas juga menerima akhiran .json (mis. /api/posts.json)
 * agar landing bisa memakai snapshot statis dan endpoint dinamis sekaligus.
 */
declare(strict_types=1);

use App\Api;

require_once __DIR__ . '/../src/Api.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
header('Cache-Control: public, max-age=60');

function apiRespond(mixed $data, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    apiRespond(['error' => 'Metode tidak didukung. Gunakan GET.'], 405);
}

$path = trim((string)($route ?? ($_GET['__route'] ?? '')), '/');
$parts = $path === '' ? [] : explode('/', $path);
if (($parts[0] ?? '') === 'api') {
    array_shift($parts);
}
if (($parts[0] ?? '') === 'v1') {
    array_shift($parts);
}
// Izinkan /api/posts.json dan /api/pages/beranda.json.
$lastIndex = count($parts) - 1;
if ($lastIndex >= 0 && str_ends_with($parts[$lastIndex], '.json')) {
    $parts[$lastIndex] = substr($parts[$lastIndex], 0, -5);
}
$resource = (string)($parts[0] ?? '');
$param = (string)($parts[1] ?? '');

switch ($resource) {
    case '':
        apiRespond(Api::index());

    case 'site':
    case 'content':
        apiRespond(Api::site());

    case 'settings':
        apiRespond(Api::settings());

    case 'pages':
        if ($param !== '') {
            $payload = Api::page($param);
            if ($payload === null) {
                apiRespond(['error' => 'Halaman tidak ditemukan.'], 404);
            }
            apiRespond($payload);
        }
        apiRespond(Api::pages());

    case 'posts':
        if ($param !== '') {
            $payload = Api::post($param);
            if ($payload === null) {
                apiRespond(['error' => 'Postingan tidak ditemukan.'], 404);
            }
            apiRespond($payload);
        }
        $page = max(1, (int)($_GET['page'] ?? 1));
        $perPage = max(1, min(50, (int)($_GET['per_page'] ?? 10)));
        $category = trim((string)($_GET['category'] ?? ''));
        apiRespond(Api::posts($page, $perPage, $category));

    case 'categories':
        apiRespond(Api::categories());

    default:
        apiRespond(['error' => 'Endpoint tidak ditemukan.'], 404);
}
