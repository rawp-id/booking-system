<?php
/**
 * admin/_init.php — bootstrap untuk halaman admin multi-bisnis.
 */
declare(strict_types=1);

require_once __DIR__ . '/../config/env.php';
require_once __DIR__ . '/../src/helpers.php';
require_once __DIR__ . '/../src/Db.php';
require_once __DIR__ . '/../src/Tenant.php';
require_once __DIR__ . '/../src/Saas.php';
require_once __DIR__ . '/../src/Auth.php';
require_once __DIR__ . '/../src/Booking.php';
require_once __DIR__ . '/../src/Calendar.php';
require_once __DIR__ . '/../src/Cms.php';
require_once __DIR__ . '/../src/Blocks.php';
require_once __DIR__ . '/../src/Activity.php';

use App\{Activity, Auth, Db, Booking, Cms, Saas, Tenant};

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

Saas::install();

if (!isset($_SESSION['admin_csrf'])) {
    $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));
}

if (!function_exists('h')) {
    function h(mixed $v): string
    {
        return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('adminCsrfInput')) {
    function adminCsrfInput(): string
    {
        return '<input type="hidden" name="csrf" value="' . h($_SESSION['admin_csrf'] ?? '') . '">';
    }
}

if (!function_exists('adminCsrfValid')) {
    function adminCsrfValid(): bool
    {
        return hash_equals((string)($_SESSION['admin_csrf'] ?? ''), (string)($_POST['csrf'] ?? ''));
    }
}

if (!function_exists('currentUser')) {
    function currentUser(): ?array
    {
        return Auth::currentUser();
    }
}

if (!function_exists('currentBusiness')) {
    function currentBusiness(): ?array
    {
        return Tenant::current();
    }
}

if (!function_exists('requireAdmin')) {
    function requireAdmin(): void
    {
        Auth::requireLogin();
        $user = Auth::currentUser();
        if (!$user) {
            Auth::logout();
            Auth::requireLogin();
        }
        $business = Tenant::setById((int)$user['business_id']);
        if (!$business) {
            Auth::logout();
            header('Location: login.php?error=business');
            exit;
        }
        if (($business['status'] ?? '') !== 'active') {
            Auth::logout();
            header('Location: login.php?error=suspended');
            exit;
        }
        Cms::install();
    }
}

if (!function_exists('requireOwner')) {
    function requireOwner(): void
    {
        $user = Auth::currentUser();
        if (!$user || ($user['role'] ?? '') !== 'owner') {
            http_response_code(403);
            echo 'Hanya pemilik bisnis yang dapat membuka halaman ini.';
            exit;
        }
    }
}
