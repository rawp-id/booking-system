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
require_once __DIR__ . '/../src/Templates.php';
require_once __DIR__ . '/../src/TemplateContent.php';
require_once __DIR__ . '/../src/TemplateRenderer.php';
require_once __DIR__ . '/../src/Forms.php';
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

if (!function_exists('adminDate')) {
    /** Tanggal ringkas berbahasa Indonesia, mis. "5 Des 2026". */
    function adminDate(?string $value): string
    {
        $value = (string)$value;
        $ts = strtotime($value);
        if ($ts === false) {
            return $value;
        }
        $months = [1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des'];
        return date('j', $ts) . ' ' . $months[(int)date('n', $ts)] . ' ' . date('Y', $ts);
    }
}

if (!function_exists('adminDateTime')) {
    /** Tanggal dan jam ringkas berbahasa Indonesia. */
    function adminDateTime(?string $value): string
    {
        $value = (string)$value;
        $ts = strtotime($value);
        if ($ts === false) {
            return $value;
        }
        return adminDate($value) . ' · ' . date('H:i', $ts);
    }
}

if (!function_exists('adminTimezoneLabel')) {
    /** Label zona waktu singkat (WIB/WITA/WIT) untuk zona bisnis aktif. */
    function adminTimezoneLabel(): string
    {
        $tz = Tenant::timezone();
        return ['Asia/Jakarta' => 'WIB', 'Asia/Makassar' => 'WITA', 'Asia/Jayapura' => 'WIT'][$tz] ?? $tz;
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

if (!function_exists('adminUploadedImage')) {
    /** Simpan gambar yang diunggah langsung dari form dan kembalikan path publiknya. */
    function adminUploadedImage(array $file): string
    {
        $id = App\Cms::addMedia($file);
        $item = App\Cms::mediaItem($id);
        if (!$item) {
            throw new RuntimeException('Gagal menyimpan gambar upload.');
        }
        return 'uploads/' . $item['filename'];
    }
}

if (!function_exists('adminCollectUploads')) {
    /** Ratakan $_FILES bersarang menjadi daftar ['path' => [...], 'file' => [...]] . */
    function adminCollectUploads(array $node, array $path = []): array
    {
        if (!isset($node['name'])) {
            return [];
        }
        if (!is_array($node['name'])) {
            $error = (int)($node['error'] ?? UPLOAD_ERR_NO_FILE);
            if ($error === UPLOAD_ERR_NO_FILE) {
                return [];
            }
            if ($error !== UPLOAD_ERR_OK) {
                throw new RuntimeException('Upload gambar gagal (kode ' . $error . ').');
            }
            return [[
                'path' => $path,
                'file' => [
                    'name' => (string)$node['name'],
                    'type' => (string)($node['type'] ?? ''),
                    'tmp_name' => (string)($node['tmp_name'] ?? ''),
                    'error' => $error,
                    'size' => (int)($node['size'] ?? 0),
                ],
            ]];
        }
        $out = [];
        foreach (array_keys($node['name']) as $key) {
            $child = [];
            foreach (['name', 'type', 'tmp_name', 'error', 'size'] as $prop) {
                $child[$prop] = $node[$prop][$key] ?? null;
            }
            $out = array_merge($out, adminCollectUploads($child, array_merge($path, [(string)$key])));
        }
        return $out;
    }
}

if (!function_exists('adminSetNested')) {
    function adminSetNested(array &$target, array $path, mixed $value): void
    {
        $ref = &$target;
        foreach ($path as $key) {
            if (!isset($ref[$key]) || !is_array($ref[$key])) {
                $ref[$key] = [];
            }
            $ref = &$ref[$key];
        }
        $ref = $value;
        unset($ref);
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
