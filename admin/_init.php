<?php
/**
 * admin/_init.php — bootstrap untuk halaman admin.
 */
declare(strict_types=1);

require_once __DIR__ . '/../config/env.php';
require_once __DIR__ . '/../src/helpers.php';
require_once __DIR__ . '/../src/Db.php';
require_once __DIR__ . '/../src/Auth.php';
require_once __DIR__ . '/../src/Booking.php';
require_once __DIR__ . '/../src/Calendar.php';
require_once __DIR__ . '/../src/Cms.php';
require_once __DIR__ . '/../src/Blocks.php';

use App\{Auth, Db, Booking};

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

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

if (!function_exists('requireAdmin')) {
    function requireAdmin(): void
    {
        Auth::requireLogin();
    }
}
