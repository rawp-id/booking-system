<?php
/**
 * master/_init.php — bootstrap panel admin platform (master).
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
require_once __DIR__ . '/../src/Activity.php';
require_once __DIR__ . '/../src/PlatformAuth.php';
require_once __DIR__ . '/../src/Platform.php';

use App\{Activity, Auth, Db, Platform, PlatformAuth, Saas, Tenant};

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

Saas::install();

if (empty($_SESSION['platform_csrf'])) {
    $_SESSION['platform_csrf'] = bin2hex(random_bytes(32));
}

if (!function_exists('masterCsrfInput')) {
    function masterCsrfInput(): string
    {
        return '<input type="hidden" name="csrf" value="' . h($_SESSION['platform_csrf'] ?? '') . '">';
    }
}

if (!function_exists('masterCsrfValid')) {
    function masterCsrfValid(): bool
    {
        return hash_equals((string)($_SESSION['platform_csrf'] ?? ''), (string)($_POST['csrf'] ?? ''));
    }
}

if (!function_exists('requireMaster')) {
    function requireMaster(): array
    {
        $admin = PlatformAuth::current();
        if (!$admin) {
            header('Location: login.php');
            exit;
        }
        return $admin;
    }
}

if (!function_exists('masterBadge')) {
    function masterBadge(string $value): string
    {
        $map = [
            'active' => ['Aktif', 'ok'],
            'suspended' => ['Suspended', 'danger'],
            'trial' => ['Trial', 'warn'],
            'starter' => ['Starter', 'info'],
            'pro' => ['Pro', 'info'],
            'business' => ['Business', 'ok'],
            'owner' => ['Owner', 'info'],
            'staff' => ['Staff', 'muted'],
            'paid' => ['Lunas', 'ok'],
            'pending' => ['Tertunda', 'warn'],
            'void' => ['Void', 'muted'],
            'confirmed' => ['Terkonfirmasi', 'ok'],
            'cancelled' => ['Dibatalkan', 'danger'],
            'master' => ['Master', 'info'],
            'business' => ['Bisnis', 'muted'],
            'system' => ['Sistem', 'muted'],
        ];
        [$label, $tone] = $map[$value] ?? [$value, 'muted'];
        return '<span class="badge badge--' . h($tone) . '">' . h($label) . '</span>';
    }
}

if (!function_exists('masterPlanPrice')) {
    function masterPlanPrice(int $price): string
    {
        return $price > 0 ? 'Rp ' . number_format($price, 0, ',', '.') : 'Gratis';
    }
}

if (!function_exists('masterMoney')) {
    function masterMoney(int $amount, string $currency = 'IDR'): string
    {
        $prefix = strtoupper($currency) === 'IDR' ? 'Rp ' : strtoupper($currency) . ' ';
        return $prefix . number_format($amount, 0, ',', '.');
    }
}

if (!function_exists('masterBusinessOptions')) {
    function masterBusinessOptions(): array
    {
        return Db::query('SELECT id, name, slug FROM businesses ORDER BY name ASC');
    }
}

if (!function_exists('masterActivityLabel')) {
    function masterActivityLabel(string $action): string
    {
        return Activity::label($action);
    }
}

/** Cari lokasi admin bisnis relatif terhadap root aplikasi. */
if (!function_exists('masterPublicUrl')) {
    function masterPublicUrl(string $path = ''): string
    {
        $base = rtrim((string)env('APP_URL', ''), '/');
        return $base . '/' . ltrim($path, '/');
    }
}
