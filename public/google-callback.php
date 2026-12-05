<?php
/**
 * public/google-callback.php — callback OAuth universal untuk login pelanggan.
 *
 * URL ini dipakai untuk semua bisnis: /oauth/google. Konteks bisnis dan
 * pilihan booking dibaca dari parameter state yang ditandatangani.
 */
declare(strict_types=1);

require_once __DIR__ . '/../config/env.php';
require_once __DIR__ . '/../src/helpers.php';
require_once __DIR__ . '/../src/Db.php';
require_once __DIR__ . '/../src/Tenant.php';
require_once __DIR__ . '/../src/Saas.php';
require_once __DIR__ . '/../src/Calendar.php';
require_once __DIR__ . '/../src/GoogleClient.php';

use App\{GoogleClient, Saas, Tenant};

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
Saas::install();

$code = (string)($_GET['code'] ?? '');
$state = (string)($_GET['state'] ?? '');
$ctx = GoogleClient::decodeState($state);

if ($code === '' || $ctx === null) {
    http_response_code(400);
    echo '<!doctype html><html lang="id"><head><meta charset="utf-8"><title>Login Google gagal</title></head>'
        . '<body style="font-family:system-ui;padding:48px;text-align:center">'
        . '<h1>Login Google gagal</h1><p>Sesi otorisasi tidak valid atau sudah kedaluwarsa.</p>'
        . '<p><a href="/">Kembali ke beranda</a></p></body></html>';
    exit;
}

try {
    $token = GoogleClient::exchangeCode($code);
    $user = GoogleClient::userInfo((string)$token['access_token']);
} catch (Throwable $e) {
    http_response_code(400);
    echo '<!doctype html><html lang="id"><head><meta charset="utf-8"><title>Login Google gagal</title></head>'
        . '<body style="font-family:system-ui;padding:48px;text-align:center">'
        . '<h1>Login Google gagal</h1><p>' . h($e->getMessage()) . '</p>'
        . '<p><a href="/">Kembali ke beranda</a></p></body></html>';
    exit;
}

$_SESSION['client_user'] = [
    'name' => (string)($user['name'] ?? ''),
    'email' => (string)$user['email'],
    'picture' => (string)($user['picture'] ?? ''),
];

$slug = (string)($ctx['slug'] ?? '');
$business = $slug !== '' ? Tenant::findBySlug($slug) : null;
if (!$business) {
    $business = Tenant::defaultBusiness();
}
if ($business) {
    Tenant::set($business);
    $_SESSION['booking_business_slug'] = (string)$business['slug'];
    $slug = (string)$business['slug'];
}

$redirectUrl = '/b/' . rawurlencode($slug) . '/booking?logged_in=1';
if (!empty($ctx['book'])) {
    $redirectUrl .= '&service_id=' . (int)$ctx['book'];
}
if (!empty($ctx['booking_service'])) {
    $redirectUrl .= '&booking_service=' . (int)$ctx['booking_service'];
}
if (!empty($ctx['service'])) {
    $redirectUrl .= '&service=' . urlencode((string)$ctx['service']);
}
if (!empty($ctx['date'])) {
    $redirectUrl .= '&date=' . urlencode((string)$ctx['date']);
}
if (!empty($ctx['time'])) {
    $redirectUrl .= '&time=' . urlencode((string)$ctx['time']);
}
if (!empty($ctx['embed'])) {
    $redirectUrl .= '&embed=1';
}
if (!empty($ctx['form'])) {
    $redirectUrl .= '&form=1';
}
if (!empty($ctx['popup'])) {
    $redirectUrl .= '&popup=1';
}

header('Location: ' . $redirectUrl);
exit;
