<?php
/**
 * src/Cms.php — data & helper CMS (halaman, blok, pengaturan, media).
 */
declare(strict_types=1);

namespace App;

use RuntimeException;

class Cms
{
    private static ?array $settings = null;
    private static ?int $settingsBusinessId = null;
    private static ?int $installedFor = null;
    private static ?string $publicBaseOverride = null;
    private static ?string $publicBaseDetected = null;

    /** Versi skema CMS. Naikkan saat ada tabel/kolom/pengaturan baru. */
    public const SCHEMA_VERSION = '5';

    /** Pengaturan default. Nilai ini dipakai jika baris di tabel settings belum ada. */
    public const DEFAULT_SETTINGS = [
        'site_name'             => 'Booking Appointment',
        'site_tagline'          => 'Jadwal yang jelas, layanan yang tenang.',
        'site_description'      => 'Pesan jadwal konsultasi dengan mudah, tanpa antre dan tanpa ribet.',
        'logo'                  => '',
        'favicon'               => '',
        'primary_color'         => '#0f766e',
        'contact_email'         => 'halo@example.com',
        'contact_phone'         => '+62 812 0000 0000',
        'contact_whatsapp'      => '6281200000000',
        'contact_address'       => 'Jl. Contoh No. 1, Jakarta',
        'contact_hours'         => 'Senin–Sabtu, 09.00–17.00',
        'social_instagram'      => '',
        'social_facebook'       => '',
        'social_tiktok'         => '',
        'social_youtube'        => '',
        'social_x'              => '',
        'booking_cta_label'     => 'Booking Sekarang',
        'booking_url'           => 'booking',
        'booking_intro'         => 'Pilih waktu yang paling sesuai. Konfirmasi dan link pertemuan dikirim otomatis ke email Anda.',
        'meeting_mode'          => 'online',
        'meeting_location'      => '',
        'auto_meet'             => '1',
        'footer_text'           => '',
        'seo_default_title'     => '',
        'seo_default_description' => '',
        'og_image'              => '',
        'maps_embed'            => '',
        'active_template'       => 'hotel',
        'static_booking_url'    => '',
    ];

    /** Kolom yang boleh disimpan lewat halaman pengaturan. */
    public const SETTING_KEYS = [
        'site_name', 'site_tagline', 'site_description', 'logo', 'favicon', 'primary_color',
        'contact_email', 'contact_phone', 'contact_whatsapp', 'contact_address', 'contact_hours',
        'social_instagram', 'social_facebook', 'social_tiktok', 'social_youtube', 'social_x',
        'booking_cta_label', 'booking_url', 'booking_intro', 'meeting_mode', 'meeting_location', 'auto_meet',
        'footer_text',
        'seo_default_title', 'seo_default_description', 'og_image', 'maps_embed',
        'active_template', 'static_booking_url',
    ];

    /* ===================== instalasi & migrasi ===================== */

    /**
     * Siapkan pengaturan untuk tenant aktif. Migrasi multi-tenant ditangani
     * oleh Saas::install(); di sini hanya melengkapi baris pengaturan default.
     */
    public static function install(): void
    {
        Saas::install();

        $businessId = Tenant::id();
        if ($businessId <= 0) {
            return;
        }
        if (self::$installedFor === $businessId) {
            return;
        }

        self::ensureSettings($businessId);

        self::$installedFor = $businessId;
    }

    public static function forgetTenantCache(): void
    {
        self::$settings = null;
        self::$settingsBusinessId = null;
        self::$installedFor = null;
    }

    private static function ensureSettings(int $businessId): void
    {
        $business = Tenant::current() ?? [];
        $defaults = self::DEFAULT_SETTINGS;
        $defaults['site_name'] = (string)($business['name'] ?? env('APP_NAME', 'Booking Appointment'));
        $defaults['contact_email'] = (string)($business['owner_email'] ?? $defaults['contact_email']);
        $defaults['contact_phone'] = (string)($business['phone'] ?? $defaults['contact_phone']);
        $defaults['contact_whatsapp'] = preg_replace('/\D+/', '', (string)($business['phone'] ?? '')) ?: $defaults['contact_whatsapp'];

        $stmt = Db::pdo()->prepare('INSERT OR IGNORE INTO settings (business_id, key, value) VALUES (:bid, :key, :value)');
        foreach ($defaults as $key => $value) {
            $stmt->execute([':bid' => $businessId, ':key' => $key, ':value' => (string)$value]);
        }
    }

    /* ===================== pengaturan ===================== */

    public static function settings(): array
    {
        $businessId = Tenant::id();
        if ($businessId <= 0) {
            return self::DEFAULT_SETTINGS;
        }
        if (self::$settings !== null && self::$settingsBusinessId === $businessId) {
            return self::$settings;
        }
        self::install();
        $rows = Db::query('SELECT key, value FROM settings WHERE business_id = :bid', [':bid' => $businessId]);
        $values = self::DEFAULT_SETTINGS;
        foreach ($rows as $row) {
            $values[$row['key']] = $row['value'];
        }
        self::$settingsBusinessId = $businessId;
        return self::$settings = $values;
    }

    public static function setting(string $key, string $default = ''): string
    {
        $settings = self::settings();
        return (string)($settings[$key] ?? $default);
    }

    public static function saveSettings(array $input): void
    {
        self::install();
        $businessId = Tenant::id();
        if ($businessId <= 0) {
            throw new RuntimeException('Konteks bisnis tidak valid.');
        }
        $stmt = Db::pdo()->prepare('INSERT INTO settings (business_id, key, value) VALUES (:bid, :key, :value)
            ON CONFLICT(business_id, key) DO UPDATE SET value = excluded.value');
        foreach (self::SETTING_KEYS as $key) {
            if (!array_key_exists($key, $input)) {
                continue;
            }
            $stmt->execute([':bid' => $businessId, ':key' => $key, ':value' => trim((string)$input[$key])]);
        }
        self::$settings = null;
        self::$settingsBusinessId = null;
    }

    /** Pengaturan yang aman dibagikan ke API publik. */
    public static function publicSettings(): array
    {
        $out = [];
        foreach (self::DEFAULT_SETTINGS as $key => $_) {
            $out[$key] = self::setting($key);
        }
        return $out;
    }

    /** Item navigasi publik dari halaman CMS lama. */
    public static function navItems(): array
    {
        $items = [];
        foreach (self::navPages() as $page) {
            $items[] = [
                'title' => (string)$page['title'],
                'slug' => (string)$page['slug'],
                'url' => self::pageUrl($page),
            ];
        }
        return $items;
    }

    /* ===================== halaman ===================== */

    public static function pages(bool $onlyPublished = true): array
    {
        self::install();
        $businessId = Tenant::id();
        $sql = 'SELECT * FROM pages WHERE business_id = :bid';
        if ($onlyPublished) {
            $sql .= " AND status = 'published'";
        }
        $sql .= ' ORDER BY sort_order ASC, title ASC';
        return Db::query($sql, [':bid' => $businessId]);
    }

    public static function page(int $id): ?array
    {
        self::install();
        return Db::find('SELECT * FROM pages WHERE id = :id AND business_id = :bid', [':id' => $id, ':bid' => Tenant::id()]);
    }

    public static function pageBySlug(string $slug, bool $onlyPublished = true): ?array
    {
        self::install();
        $sql = 'SELECT * FROM pages WHERE slug = :slug AND business_id = :bid';
        if ($onlyPublished) {
            $sql .= " AND status = 'published'";
        }
        return Db::find($sql, [':slug' => $slug, ':bid' => Tenant::id()]);
    }

    public static function homePage(): ?array
    {
        self::install();
        $businessId = Tenant::id();
        $page = Db::find("SELECT * FROM pages WHERE business_id = :bid AND is_home = 1 AND status = 'published' LIMIT 1", [':bid' => $businessId]);
        if ($page) {
            return $page;
        }
        return Db::find("SELECT * FROM pages WHERE business_id = :bid AND status = 'published' ORDER BY sort_order ASC, id ASC LIMIT 1", [':bid' => $businessId]);
    }

    public static function navPages(): array
    {
        self::install();
        return Db::query("SELECT * FROM pages WHERE business_id = :bid AND status = 'published' AND is_home = 0 ORDER BY sort_order ASC, title ASC", [':bid' => Tenant::id()]);
    }

    public static function savePage(array $data, ?int $id = null): int
    {
        self::install();
        $businessId = Tenant::id();
        if ($businessId <= 0) {
            throw new RuntimeException('Konteks bisnis tidak valid.');
        }
        $title = trim((string)($data['title'] ?? ''));
        if ($title === '') {
            throw new RuntimeException('Judul halaman wajib diisi.');
        }
        $slug = self::slugify((string)($data['slug'] ?? ''));
        if ($slug === '') {
            $slug = self::slugify($title);
        }
        $slug = self::uniqueSlug($slug, $id);

        $status = ($data['status'] ?? 'draft') === 'published' ? 'published' : 'draft';
        $template = in_array($data['template'] ?? 'default', ['default', 'full-width', 'landing'], true)
            ? (string)$data['template'] : 'default';
        $isHome = !empty($data['is_home']) ? 1 : 0;

        $params = [
            ':business_id' => $businessId,
            ':title' => $title,
            ':slug' => $slug,
            ':excerpt' => trim((string)($data['excerpt'] ?? '')),
            ':content' => (string)($data['content'] ?? ''),
            ':template' => $template,
            ':status' => $status,
            ':is_home' => $isHome,
            ':meta_title' => trim((string)($data['meta_title'] ?? '')),
            ':meta_description' => trim((string)($data['meta_description'] ?? '')),
            ':og_image' => trim((string)($data['og_image'] ?? '')),
            ':sort_order' => (int)($data['sort_order'] ?? 0),
        ];

        $pdo = Db::pdo();
        $pdo->beginTransaction();
        try {
            if ($isHome === 1) {
                Db::affect('UPDATE pages SET is_home = 0 WHERE business_id = :bid', [':bid' => $businessId]);
            }
            if ($id !== null) {
                $params[':id'] = $id;
                $params[':updated_at'] = date('Y-m-d H:i:s');
                Db::affect('UPDATE pages SET title = :title, slug = :slug, excerpt = :excerpt, content = :content,
                    template = :template, status = :status, is_home = :is_home, meta_title = :meta_title,
                    meta_description = :meta_description, og_image = :og_image, sort_order = :sort_order,
                    updated_at = :updated_at WHERE id = :id AND business_id = :business_id', $params);
                $pdo->commit();
                return $id;
            }
            $newId = Db::execute('INSERT INTO pages (business_id, title, slug, excerpt, content, template, status, is_home,
                meta_title, meta_description, og_image, sort_order) VALUES (:business_id, :title, :slug, :excerpt, :content,
                :template, :status, :is_home, :meta_title, :meta_description, :og_image, :sort_order)', $params);
            $pdo->commit();
            return $newId;
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    public static function deletePage(int $id): void
    {
        self::install();
        $businessId = Tenant::id();
        $page = self::page($id);
        if (!$page) {
            return;
        }
        if ((int)$page['is_home'] === 1) {
            throw new RuntimeException('Halaman beranda tidak bisa dihapus. Jadikan halaman lain sebagai beranda terlebih dahulu.');
        }
        Db::affect('DELETE FROM blocks WHERE page_id = :id AND business_id = :bid', [':id' => $id, ':bid' => $businessId]);
        Db::affect('DELETE FROM pages WHERE id = :id AND business_id = :bid', [':id' => $id, ':bid' => $businessId]);
    }

    /* ===================== blok ===================== */

    public static function blocks(int $pageId, bool $onlyActive = true): array
    {
        self::install();
        $sql = 'SELECT * FROM blocks WHERE page_id = :page_id AND business_id = :bid';
        if ($onlyActive) {
            $sql .= ' AND is_active = 1';
        }
        $sql .= ' ORDER BY sort_order ASC, id ASC';
        $rows = Db::query($sql, [':page_id' => $pageId, ':bid' => Tenant::id()]);
        foreach ($rows as &$row) {
            $row['data'] = json_decode((string)$row['content'], true) ?: [];
        }
        return $rows;
    }

    public static function block(int $id): ?array
    {
        self::install();
        $row = Db::find('SELECT * FROM blocks WHERE id = :id AND business_id = :bid', [':id' => $id, ':bid' => Tenant::id()]);
        if ($row) {
            $row['data'] = json_decode((string)$row['content'], true) ?: [];
        }
        return $row;
    }

    public static function addBlock(int $pageId, string $type): int
    {
        self::install();
        $businessId = Tenant::id();
        if (!isset(Blocks::types()[$type])) {
            throw new RuntimeException('Jenis blok tidak dikenal.');
        }
        if (!self::page($pageId)) {
            throw new RuntimeException('Halaman tidak ditemukan.');
        }
        $sort = Db::count('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM blocks WHERE page_id = :p AND business_id = :bid', [':p' => $pageId, ':bid' => $businessId]);
        return Db::execute(
            'INSERT INTO blocks (business_id, page_id, type, content, sort_order, is_active) VALUES (:bid, :page_id, :type, :content, :sort, 1)',
            [
                ':bid' => $businessId,
                ':page_id' => $pageId,
                ':type' => $type,
                ':content' => json_encode(Blocks::defaultContent($type), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ':sort' => $sort,
            ]
        );
    }

    public static function saveBlock(int $id, array $content, bool $active): void
    {
        self::install();
        Db::affect('UPDATE blocks SET content = :content, is_active = :active WHERE id = :id AND business_id = :bid', [
            ':content' => json_encode($content, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ':active' => $active ? 1 : 0,
            ':id' => $id,
            ':bid' => Tenant::id(),
        ]);
    }

    public static function deleteBlock(int $id): void
    {
        self::install();
        Db::affect('DELETE FROM blocks WHERE id = :id AND business_id = :bid', [':id' => $id, ':bid' => Tenant::id()]);
    }

    public static function moveBlock(int $id, int $direction): void
    {
        self::install();
        $businessId = Tenant::id();
        $block = self::block($id);
        if (!$block) {
            return;
        }
        $op = $direction < 0 ? '<' : '>';
        $order = $direction < 0 ? 'DESC' : 'ASC';
        $neighbor = Db::find(
            "SELECT * FROM blocks WHERE page_id = :page_id AND business_id = :bid AND sort_order $op :sort ORDER BY sort_order $order LIMIT 1",
            [':page_id' => (int)$block['page_id'], ':bid' => $businessId, ':sort' => (int)$block['sort_order']]
        );
        if (!$neighbor) {
            return;
        }
        Db::affect('UPDATE blocks SET sort_order = :sort WHERE id = :id AND business_id = :bid', [
            ':sort' => (int)$neighbor['sort_order'], ':id' => (int)$block['id'], ':bid' => $businessId,
        ]);
        Db::affect('UPDATE blocks SET sort_order = :sort WHERE id = :id AND business_id = :bid', [
            ':sort' => (int)$block['sort_order'], ':id' => (int)$neighbor['id'], ':bid' => $businessId,
        ]);
    }

    /* ===================== media ===================== */

    public static function media(): array
    {
        self::install();
        return Db::query('SELECT * FROM media WHERE business_id = :bid ORDER BY created_at DESC, id DESC', [':bid' => Tenant::id()]);
    }

    public static function mediaItem(int $id): ?array
    {
        self::install();
        return Db::find('SELECT * FROM media WHERE id = :id AND business_id = :bid', [':id' => $id, ':bid' => Tenant::id()]);
    }

    public static function addMedia(array $file, string $alt = ''): int
    {
        self::install();
        $businessId = Tenant::id();
        if ($businessId <= 0) {
            throw new RuntimeException('Konteks bisnis tidak valid.');
        }
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new RuntimeException('Upload gagal. Kode error: ' . (int)($file['error'] ?? -1));
        }
        $size = (int)($file['size'] ?? 0);
        if ($size <= 0 || $size > 5 * 1024 * 1024) {
            throw new RuntimeException('Ukuran gambar maksimal 5 MB.');
        }
        $mime = (string)(new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        $allowed = [
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/webp' => 'webp',
            'image/gif'  => 'gif',
        ];
        if (!isset($allowed[$mime])) {
            throw new RuntimeException('Format gambar harus JPG, PNG, WEBP, atau GIF.');
        }
        $folder = 'b' . $businessId;
        $dir = APP_ROOT . '/public/uploads/' . $folder;
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new RuntimeException('Folder upload tidak bisa dibuat.');
        }
        $filename = date('Ymd') . '-' . bin2hex(random_bytes(6)) . '.' . $allowed[$mime];
        if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $filename)) {
            throw new RuntimeException('Gagal menyimpan file upload.');
        }
        return Db::execute(
            'INSERT INTO media (business_id, filename, original_name, mime, size, alt) VALUES (:bid, :filename, :original_name, :mime, :size, :alt)',
            [
                ':bid' => $businessId,
                ':filename' => $folder . '/' . $filename,
                ':original_name' => (string)($file['name'] ?? $filename),
                ':mime' => $mime,
                ':size' => $size,
                ':alt' => trim($alt),
            ]
        );
    }

    public static function updateMediaAlt(int $id, string $alt): void
    {
        Db::affect('UPDATE media SET alt = :alt WHERE id = :id AND business_id = :bid', [':alt' => trim($alt), ':id' => $id, ':bid' => Tenant::id()]);
    }

    public static function deleteMedia(int $id): void
    {
        self::install();
        $item = self::mediaItem($id);
        if (!$item) {
            return;
        }
        $path = APP_ROOT . '/public/uploads/' . $item['filename'];
        if (is_file($path)) {
            @unlink($path);
        }
        Db::affect('DELETE FROM media WHERE id = :id AND business_id = :bid', [':id' => $id, ':bid' => Tenant::id()]);
    }

    /* ===================== helper URL & teks ===================== */

    /**
     * Prefix URL untuk aset publik. Mendukung document root = project root
     * maupun document root = public/. Bisa dipaksa lewat setPublicBase().
     */
    public static function publicBase(): string
    {
        if (self::$publicBaseOverride !== null) {
            return self::$publicBaseOverride;
        }
        if (self::$publicBaseDetected !== null) {
            return self::$publicBaseDetected;
        }
        $docroot = realpath((string)($_SERVER['DOCUMENT_ROOT'] ?? '')) ?: '';
        $public = realpath(APP_ROOT . '/public') ?: '';
        self::$publicBaseDetected = ($docroot !== '' && $public !== '' && $docroot === $public) ? '' : '/public';
        return self::$publicBaseDetected;
    }

    /** Paksa base URL aset, mis. '' untuk export statis. Null = deteksi otomatis. */
    public static function setPublicBase(?string $base): void
    {
        self::$publicBaseOverride = $base;
    }

    public static function url(string $path = ''): string
    {
        $path = trim($path);
        if ($path === '') {
            return self::publicBase() . '/';
        }
        if (preg_match('#^(https?:)?//#i', $path)) {
            return $path;
        }
        return self::publicBase() . '/' . ltrim($path, '/');
    }

    public static function mediaUrl(?string $path): string
    {
        $path = trim((string)$path);
        if ($path === '') {
            return '';
        }
        return self::url($path);
    }

    /**
     * URL halaman publik. Rute bersih ditangani router.php / .htaccess.
     */
    public static function pageUrl(array $page): string
    {
        if ((int)($page['is_home'] ?? 0) === 1) {
            return Tenant::url('');
        }
        return Tenant::url((string)$page['slug']);
    }

    public static function homeUrl(): string
    {
        return Tenant::url('');
    }

    public static function bookingUrl(): string
    {
        $custom = trim(self::setting('booking_url'));
        if ($custom !== '' && preg_match('#^https?://#i', $custom)) {
            return $custom;
        }
        if ($custom !== '' && $custom !== 'booking') {
            return Tenant::url(ltrim($custom, '/'));
        }
        return Tenant::bookingUrl();
    }

    public static function slugify(string $text): string
    {
        $text = strtolower(trim($text));
        $text = preg_replace('/[^a-z0-9]+/', '-', $text) ?? '';
        return trim($text, '-');
    }

    public static function uniqueSlug(string $slug, ?int $ignoreId = null): string
    {
        $base = $slug !== '' ? $slug : 'halaman';
        $candidate = $base;
        $i = 2;
        while (true) {
            $row = $ignoreId !== null
                ? Db::find('SELECT id FROM pages WHERE slug = :slug AND business_id = :bid AND id != :id', [':slug' => $candidate, ':bid' => Tenant::id(), ':id' => $ignoreId])
                : Db::find('SELECT id FROM pages WHERE slug = :slug AND business_id = :bid', [':slug' => $candidate, ':bid' => Tenant::id()]);
            if (!$row) {
                return $candidate;
            }
            $candidate = $base . '-' . $i++;
        }
    }
}
