<?php
/**
 * src/Tenant.php — konteks bisnis (tenant) yang sedang aktif.
 *
 * Satu instalasi melayani banyak bisnis. Setiap request admin/publik
 * menetapkan tenant aktif lewat Tenant::set(), lalu seluruh query CMS,
 * booking, dan kalender otomatis dibatasi ke business_id tersebut.
 */
declare(strict_types=1);

namespace App;

use RuntimeException;

class Tenant
{
    private static ?array $current = null;
    private static ?string $basePathOverride = null;

    /** Bisnis yang sedang aktif, atau null. */
    public static function current(): ?array
    {
        return self::$current;
    }

    public static function set(?array $business): void
    {
        self::$current = $business;
        if (class_exists(Cms::class)) {
            Cms::forgetTenantCache();
        }
    }

    public static function setById(int $id): ?array
    {
        $business = self::find($id);
        self::set($business);
        return $business;
    }

    public static function setBySlug(string $slug): ?array
    {
        $business = self::findBySlug($slug);
        self::set($business);
        return $business;
    }

    public static function id(): int
    {
        return (int)(self::$current['id'] ?? 0);
    }

    public static function slug(): string
    {
        return (string)(self::$current['slug'] ?? '');
    }

    public static function name(): string
    {
        return (string)(self::$current['name'] ?? env('APP_NAME', 'Booking Appointment'));
    }

    public static function require(): array
    {
        if (self::$current === null) {
            throw new RuntimeException('Konteks bisnis belum ditetapkan.');
        }
        return self::$current;
    }

    public static function isActive(): bool
    {
        return self::$current !== null && (self::$current['status'] ?? '') === 'active';
    }

    public static function find(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        return Db::find('SELECT * FROM businesses WHERE id = :id', [':id' => $id]);
    }

    public static function findBySlug(string $slug): ?array
    {
        $slug = trim($slug);
        if ($slug === '') {
            return null;
        }
        return Db::find('SELECT * FROM businesses WHERE slug = :slug', [':slug' => $slug]);
    }

    public static function findByEmail(string $email): ?array
    {
        return Db::find('SELECT * FROM businesses WHERE owner_email = :email', [':email' => $email]);
    }

    public static function defaultBusiness(): ?array
    {
        return Db::find("SELECT * FROM businesses WHERE status = 'active' ORDER BY id ASC LIMIT 1");
    }

    public static function all(): array
    {
        return Db::query('SELECT * FROM businesses ORDER BY id ASC');
    }

    /** Pengaturan operasional bisnis (dengan fallback env). */
    public static function setting(string $key, mixed $default = ''): string
    {
        $business = self::$current ?? [];
        $aliases = [
            'timezone' => 'timezone',
            'currency' => 'currency',
            'opening_time' => 'opening_time',
            'closing_time' => 'closing_time',
            'working_days' => 'working_days',
            'slot_interval' => 'slot_interval',
            'min_notice_minutes' => 'min_notice_minutes',
            'max_days_ahead' => 'max_days_ahead',
            'google_calendar_id' => 'google_calendar_id',
        ];
        $column = $aliases[$key] ?? $key;
        if (array_key_exists($column, $business) && $business[$column] !== null && $business[$column] !== '') {
            return (string)$business[$column];
        }
        $envDefaults = [
            'timezone' => env('APP_TIMEZONE', 'Asia/Jakarta'),
            'currency' => env('APP_CURRENCY', 'IDR'),
            'opening_time' => env('OPENING_TIME', '09:00'),
            'closing_time' => env('CLOSING_TIME', '17:00'),
            'working_days' => env('WORKING_DAYS', '1,2,3,4,5,6'),
            'slot_interval' => env('SLOT_INTERVAL_MINUTES', 30),
            'min_notice_minutes' => env('MIN_NOTICE_MINUTES', 60),
            'max_days_ahead' => env('MAX_DAYS_AHEAD', 60),
            'google_calendar_id' => env('GOOGLE_CALENDAR_ID', 'primary'),
        ];
        return (string)($envDefaults[$key] ?? $default);
    }

    public static function timezone(): string
    {
        return self::setting('timezone', 'Asia/Jakarta');
    }

    public static function currency(): string
    {
        return self::setting('currency', 'IDR');
    }

    public static function workingDays(): array
    {
        $days = array_map('intval', explode(',', self::setting('working_days', '1,2,3,4,5,6')));
        return array_values(array_filter($days, static fn(int $d): bool => $d >= 1 && $d <= 7));
    }

    /** Prefix URL situs publik bisnis, mis. /b/nama-bisnis */
    public static function basePath(): string
    {
        if (self::$basePathOverride !== null) {
            return rtrim(self::$basePathOverride, '/');
        }
        $slug = self::slug();
        return $slug === '' ? '' : '/b/' . $slug;
    }

    public static function setBasePathOverride(?string $path): void
    {
        self::$basePathOverride = $path === null ? null : rtrim($path, '/');
    }

    /** URL relatif di dalam situs bisnis. */
    public static function url(string $path = ''): string
    {
        $base = self::basePath();
        $path = trim($path);
        if ($path === '') {
            return $base === '' ? '/' : $base . '/';
        }
        if (preg_match('#^(https?:)?//#i', $path)) {
            return $path;
        }
        return ($base === '' ? '' : $base) . '/' . ltrim($path, '/');
    }

    public static function bookingUrl(): string
    {
        return self::url('booking');
    }

    public static function homeUrl(): string
    {
        return self::url('');
    }

    public static function isPlanAtLeast(string $plan): bool
    {
        $rank = ['trial' => 0, 'starter' => 1, 'pro' => 2, 'business' => 3];
        return ($rank[(string)(self::$current['plan'] ?? 'trial')] ?? 0) >= ($rank[$plan] ?? 0);
    }
}
