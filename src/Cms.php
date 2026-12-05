<?php
/**
 * src/Cms.php — data & helper CMS (halaman, blok, pengaturan, media).
 */
declare(strict_types=1);

namespace App;

use PDO;
use RuntimeException;

class Cms
{
    private static ?array $settings = null;
    private static ?int $settingsBusinessId = null;
    private static ?int $installedFor = null;
    private static ?string $publicBaseOverride = null;
    private static ?string $publicBaseDetected = null;

    /** Versi skema CMS. Naikkan saat ada tabel/kolom/pengaturan baru. */
    public const SCHEMA_VERSION = '4';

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
        'blog_title'            => 'Blog',
        'blog_subtitle'         => 'Catatan, panduan, dan kabar terbaru.',
        'blog_per_page'         => '9',
        'active_theme'          => '',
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
        'blog_title', 'blog_subtitle', 'blog_per_page', 'active_theme', 'static_booking_url',
    ];

    /* ===================== instalasi & migrasi ===================== */

    /**
     * Siapkan data CMS untuk tenant aktif. Migrasi multi-tenant ditangani
     * oleh Saas::install(); di sini hanya melengkapi pengaturan dan seed
     * halaman contoh agar setiap bisnis baru punya situs siap pakai.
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

        $hasPages = Db::count('SELECT COUNT(*) FROM pages WHERE business_id = :bid', [':bid' => $businessId]) > 0;
        if (!$hasPages) {
            self::seedPages($businessId);
        }
        $hasPosts = Db::count('SELECT COUNT(*) FROM posts WHERE business_id = :bid', [':bid' => $businessId]) > 0;
        if (!$hasPosts) {
            self::seedPosts($businessId);
        }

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

    private static function seedPages(int $businessId): void
    {
        $homeId = self::insertSeedPage($businessId, [
            'title' => 'Beranda', 'slug' => 'beranda', 'is_home' => 1, 'status' => 'published',
            'sort_order' => 0, 'excerpt' => 'Jadwalkan konsultasi tanpa ribet.',
            'meta_title' => 'Beranda', 'meta_description' => 'Pesan jadwal konsultasi dengan mudah.',
        ]);
        $aboutId = self::insertSeedPage($businessId, [
            'title' => 'Tentang', 'slug' => 'tentang', 'status' => 'published', 'sort_order' => 1,
            'excerpt' => 'Kenali kami lebih dekat.',
            'meta_title' => 'Tentang Kami',
        ]);
        $servicesId = self::insertSeedPage($businessId, [
            'title' => 'Layanan', 'slug' => 'layanan', 'status' => 'published', 'sort_order' => 2,
            'excerpt' => 'Pilih layanan yang paling sesuai.',
            'meta_title' => 'Layanan',
        ]);
        $contactId = self::insertSeedPage($businessId, [
            'title' => 'Kontak', 'slug' => 'kontak', 'status' => 'published', 'sort_order' => 3,
            'excerpt' => 'Hubungi kami.',
            'meta_title' => 'Kontak',
        ]);

        $home = [
            'hero' => [
                'eyebrow' => 'Jadwal konsultasi tanpa ribet',
                'title' => 'Waktu terbaik untuk mulai adalah sekarang',
                'subtitle' => 'Pilih layanan, tentukan waktu, dan konfirmasi dalam hitungan menit. Undangan kalender dikirim otomatis setelah reservasi.',
                'primary_label' => 'Booking Sekarang',
                'primary_url' => 'booking',
                'secondary_label' => 'Lihat Layanan',
                'secondary_url' => 'layanan',
                'align' => 'left',
                'theme' => 'light',
                'image' => '',
            ],
            'features' => [
                'title' => 'Kenapa memesan lewat sini',
                'subtitle' => 'Proses sederhana, jadwal jelas, tanpa saling menunggu.',
                'items' => [
                    ['icon' => '⏱', 'title' => 'Slot real-time', 'text' => 'Ketersediaan diperiksa langsung agar tidak ada jadwal yang bertabrakan.'],
                    ['icon' => '📅', 'title' => 'Sinkron kalender', 'text' => 'Undangan otomatis masuk ke Google Calendar Anda dan tim.'],
                    ['icon' => '🔔', 'title' => 'Konfirmasi cepat', 'text' => 'Detail jadwal dikirim ke email dan WhatsApp tanpa perlu menunggu balasan manual.'],
                ],
            ],
            'image_text' => [
                'eyebrow' => 'Pengalaman yang tenang',
                'title' => 'Fokus pada percakapan, bukan pada administrasi',
                'html' => '<p>Kami merapikan seluruh proses reservasi supaya Anda bisa datang tepat waktu dan langsung membahas hal yang penting. Setiap sesi punya durasi yang jelas, ruang yang nyaman, dan catatan yang tersimpan.</p><p>Tim kami akan menyiapkan bahan dan konteks sebelum sesi dimulai.</p>',
                'image' => '',
                'image_position' => 'right',
                'button_label' => 'Mulai booking',
                'button_url' => 'booking',
            ],
            'stats' => [
                'items' => [
                    ['value' => '4.9/5', 'label' => 'Rating pelanggan'],
                    ['value' => '1.200+', 'label' => 'Sesi terlaksana'],
                    ['value' => '< 2 menit', 'label' => 'Rata-rata waktu booking'],
                ],
            ],
            'testimonials' => [
                'title' => 'Kata mereka',
                'subtitle' => 'Cerita singkat dari pelanggan yang sudah mencoba.',
                'items' => [
                    ['quote' => 'Prosesnya cepat dan jadwalnya jelas. Saya tidak perlu bolak-balik chat untuk memastikan waktu.', 'name' => 'Rina', 'role' => 'Pelanggan', 'avatar' => '', 'rating' => '5'],
                    ['quote' => 'Undangan kalender langsung masuk, jadi tim saya juga tahu jadwalnya. Sangat membantu.', 'name' => 'Dimas', 'role' => 'Founder', 'avatar' => '', 'rating' => '5'],
                    ['quote' => 'Pilih layanan, pilih jam, selesai. Sesederhana itu.', 'name' => 'Sari', 'role' => 'Konsultan', 'avatar' => '', 'rating' => '5'],
                ],
            ],
            'faq' => [
                'title' => 'Pertanyaan umum',
                'subtitle' => 'Hal yang sering ditanyakan sebelum memesan.',
                'items' => [
                    ['q' => 'Bagaimana cara memesan jadwal?', 'a' => 'Pilih layanan, tentukan tanggal dan jam yang tersedia, lalu isi data diri. Konfirmasi akan dikirim ke email Anda.'],
                    ['q' => 'Apakah bisa membatalkan atau mengubah jadwal?', 'a' => 'Bisa. Hubungi kami melalui WhatsApp atau email minimal 24 jam sebelum jadwal agar bisa diatur ulang.'],
                    ['q' => 'Apakah saya menerima undangan kalender?', 'a' => 'Ya. Setelah booking berhasil, undangan Google Calendar dikirim ke email yang Anda daftarkan.'],
                ],
            ],
            'booking' => [
                'eyebrow' => 'Siap mulai?',
                'title' => 'Pilih waktu yang paling nyaman untuk Anda',
                'text' => 'Lihat slot yang tersedia dan amankan jadwal Anda sekarang.',
                'button_label' => 'Buka halaman booking',
            ],
        ];
        foreach ($home as $type => $content) {
            self::insertSeedBlock($businessId, $homeId, $type, $content);
        }

        self::insertSeedBlock($businessId, $aboutId, 'rich_text', [
            'title' => 'Tentang kami',
            'html' => '<p>Kami adalah tim yang percaya bahwa waktu adalah bagian penting dari sebuah layanan. Karena itu kami membuat proses reservasi yang sederhana, jelas, dan bisa diandalkan.</p><p>Setiap sesi dirancang agar Anda mendapatkan perhatian penuh, tanpa distraksi administrasi.</p>',
            'width' => 'narrow',
        ]);
        self::insertSeedBlock($businessId, $aboutId, 'stats', [
            'items' => [
                ['value' => '10+', 'label' => 'Tahun pengalaman'],
                ['value' => '1.200+', 'label' => 'Sesi terlaksana'],
                ['value' => '98%', 'label' => 'Pelanggan kembali'],
            ],
        ]);
        self::insertSeedBlock($businessId, $aboutId, 'cta', [
            'title' => 'Ingin mengenal kami lebih jauh?',
            'text' => 'Mulai dari percakapan singkat, tanpa komitmen.',
            'button_label' => 'Hubungi kami',
            'button_url' => 'kontak',
            'theme' => 'dark',
        ]);

        self::insertSeedBlock($businessId, $servicesId, 'rich_text', [
            'title' => 'Layanan',
            'html' => '<p>Pilih durasi yang sesuai dengan kebutuhan Anda. Semua layanan bisa dipesan langsung melalui halaman booking.</p>',
            'width' => 'narrow',
        ]);
        self::insertSeedBlock($businessId, $servicesId, 'booking', [
            'eyebrow' => 'Daftar layanan',
            'title' => 'Temukan waktu yang cocok',
            'text' => 'Slot tersedia diperbarui secara otomatis mengikuti jadwal tim kami.',
            'button_label' => 'Lihat jadwal tersedia',
        ]);

        self::insertSeedBlock($businessId, $contactId, 'rich_text', [
            'title' => 'Hubungi kami',
            'html' => '<p>Ada pertanyaan sebelum memesan? Kirim pesan melalui email atau WhatsApp. Kami biasanya membalas pada jam operasional.</p>',
            'width' => 'narrow',
        ]);
        self::insertSeedBlock($businessId, $contactId, 'contact', [
            'title' => 'Kontak',
            'text' => 'Kami siap membantu Anda memilih jadwal yang tepat.',
        ]);
    }

    private static function seedPosts(int $businessId): void
    {
        Db::execute(
            'INSERT INTO posts (business_id, title, slug, excerpt, content, cover, category, tags, status, published_at,
                meta_title, meta_description) VALUES (:business_id, :title, :slug, :excerpt, :content, :cover, :category, :tags,
                :status, :published_at, :meta_title, :meta_description)',
            [
                ':business_id' => $businessId,
                ':title' => 'Cara menyiapkan jadwal yang tidak bentrok',
                ':slug' => 'cara-menyiapkan-jadwal-yang-tidak-bentrok',
                ':excerpt' => 'Tiga kebiasaan sederhana agar setiap sesi berjalan tepat waktu dan tidak saling menimpa.',
                ':content' => '<p>Jadwal yang rapi bukan soal aplikasi yang rumit, tetapi soal kebiasaan kecil yang konsisten.</p>'
                    . '<h2>1. Tentukan durasi sejak awal</h2><p>Setiap layanan sebaiknya punya durasi tetap. Dengan begitu, slot berikutnya bisa dihitung otomatis dan tidak ada sesi yang bertabrakan.</p>'
                    . '<h2>2. Beri jeda antar sesi</h2><p>Jeda 10–15 menit memberi ruang untuk bersiap, mencatat, atau beristirahat sebelum sesi berikutnya.</p>'
                    . '<h2>3. Sinkronkan dengan kalender</h2><p>Hubungkan jadwal ke Google Calendar agar bentrok terdeteksi sebelum pelanggan memesan.</p>'
                    . '<blockquote>Jadwal yang jelas membuat pelanggan percaya dan tim bekerja lebih tenang.</blockquote>',
                ':cover' => '',
                ':category' => 'Panduan',
                ':tags' => 'jadwal, tips',
                ':status' => 'published',
                ':published_at' => date('Y-m-d H:i:s'),
                ':meta_title' => 'Cara menyiapkan jadwal yang tidak bentrok',
                ':meta_description' => 'Tiga kebiasaan sederhana agar setiap sesi berjalan tepat waktu dan tidak saling menimpa.',
            ]
        );
    }

    private static function insertSeedPage(int $businessId, array $data): int
    {
        return Db::execute(
            'INSERT INTO pages (business_id, title, slug, excerpt, content, template, status, is_home, meta_title, meta_description, sort_order)
             VALUES (:business_id, :title, :slug, :excerpt, :content, :template, :status, :is_home, :meta_title, :meta_description, :sort_order)',
            [
                ':business_id' => $businessId,
                ':title' => $data['title'], ':slug' => $data['slug'],
                ':excerpt' => $data['excerpt'] ?? '', ':content' => $data['content'] ?? '',
                ':template' => $data['template'] ?? 'default', ':status' => $data['status'] ?? 'published',
                ':is_home' => (int)($data['is_home'] ?? 0),
                ':meta_title' => $data['meta_title'] ?? '', ':meta_description' => $data['meta_description'] ?? '',
                ':sort_order' => (int)($data['sort_order'] ?? 0),
            ]
        );
    }

    private static function insertSeedBlock(int $businessId, int $pageId, string $type, array $content): void
    {
        Db::execute(
            'INSERT INTO blocks (business_id, page_id, type, content, sort_order, is_active) VALUES (:business_id, :page_id, :type, :content, :sort_order, 1)',
            [
                ':business_id' => $businessId,
                ':page_id' => $pageId,
                ':type' => $type,
                ':content' => json_encode($content, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ':sort_order' => Db::count('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM blocks WHERE page_id = :p AND business_id = :bid', [':p' => $pageId, ':bid' => $businessId]),
            ]
        );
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

    /** Item navigasi publik (halaman + blog bila ada postingan). */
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
        if (self::postsCount(true) > 0) {
            $items[] = [
                'title' => self::setting('blog_title', 'Blog'),
                'slug' => 'blog',
                'url' => self::blogUrl(),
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

    /* ===================== blog ===================== */

    public static function posts(bool $onlyPublished = true, ?string $category = null, ?int $limit = null, int $offset = 0): array
    {
        self::install();
        $sql = 'SELECT * FROM posts WHERE business_id = :bid';
        $params = [':bid' => Tenant::id()];
        if ($onlyPublished) {
            $sql .= " AND status = 'published'";
        }
        if ($category !== null && $category !== '') {
            $sql .= ' AND category = :category';
            $params[':category'] = $category;
        }
        $sql .= " ORDER BY COALESCE(NULLIF(published_at, ''), created_at) DESC, id DESC";
        if ($limit !== null && $limit > 0) {
            $sql .= ' LIMIT ' . (int)$limit . ' OFFSET ' . max(0, $offset);
        }
        $rows = Db::query($sql, $params);
        foreach ($rows as &$row) {
            $row['tags'] = self::splitTags((string)$row['tags']);
        }
        return $rows;
    }

    public static function postsCount(bool $onlyPublished = true, ?string $category = null): int
    {
        self::install();
        $sql = 'SELECT COUNT(*) FROM posts WHERE business_id = :bid';
        $params = [':bid' => Tenant::id()];
        if ($onlyPublished) {
            $sql .= " AND status = 'published'";
        }
        if ($category !== null && $category !== '') {
            $sql .= ' AND category = :category';
            $params[':category'] = $category;
        }
        return Db::count($sql, $params);
    }

    public static function post(int $id): ?array
    {
        self::install();
        $row = Db::find('SELECT * FROM posts WHERE id = :id AND business_id = :bid', [':id' => $id, ':bid' => Tenant::id()]);
        return $row ? self::hydratePost($row) : null;
    }

    public static function postBySlug(string $slug, bool $onlyPublished = true): ?array
    {
        self::install();
        $sql = 'SELECT * FROM posts WHERE slug = :slug AND business_id = :bid';
        if ($onlyPublished) {
            $sql .= " AND status = 'published'";
        }
        $row = Db::find($sql, [':slug' => $slug, ':bid' => Tenant::id()]);
        return $row ? self::hydratePost($row) : null;
    }

    public static function savePost(array $data, ?int $id = null): int
    {
        self::install();
        $businessId = Tenant::id();
        if ($businessId <= 0) {
            throw new RuntimeException('Konteks bisnis tidak valid.');
        }
        $title = trim((string)($data['title'] ?? ''));
        if ($title === '') {
            throw new RuntimeException('Judul postingan wajib diisi.');
        }
        $slug = self::slugify((string)($data['slug'] ?? ''));
        if ($slug === '') {
            $slug = self::slugify($title);
        }
        $slug = self::uniquePostSlug($slug, $id);

        $status = ($data['status'] ?? 'draft') === 'published' ? 'published' : 'draft';
        $publishedAt = self::normalizeDateTime((string)($data['published_at'] ?? ''));
        if ($status === 'published' && $publishedAt === '') {
            $publishedAt = date('Y-m-d H:i:s');
        }

        $params = [
            ':business_id' => $businessId,
            ':title' => $title,
            ':slug' => $slug,
            ':excerpt' => trim((string)($data['excerpt'] ?? '')),
            ':content' => (string)($data['content'] ?? ''),
            ':cover' => trim((string)($data['cover'] ?? '')),
            ':category' => trim((string)($data['category'] ?? '')),
            ':tags' => implode(', ', self::splitTags((string)($data['tags'] ?? ''))),
            ':status' => $status,
            ':published_at' => $publishedAt,
            ':meta_title' => trim((string)($data['meta_title'] ?? '')),
            ':meta_description' => trim((string)($data['meta_description'] ?? '')),
            ':og_image' => trim((string)($data['og_image'] ?? '')),
        ];

        if ($id !== null) {
            $params[':id'] = $id;
            $params[':updated_at'] = date('Y-m-d H:i:s');
            Db::affect('UPDATE posts SET title = :title, slug = :slug, excerpt = :excerpt, content = :content,
                cover = :cover, category = :category, tags = :tags, status = :status, published_at = :published_at,
                meta_title = :meta_title, meta_description = :meta_description, og_image = :og_image,
                updated_at = :updated_at WHERE id = :id AND business_id = :business_id', $params);
            return $id;
        }

        return Db::execute('INSERT INTO posts (business_id, title, slug, excerpt, content, cover, category, tags, status,
            published_at, meta_title, meta_description, og_image) VALUES (:business_id, :title, :slug, :excerpt, :content,
            :cover, :category, :tags, :status, :published_at, :meta_title, :meta_description, :og_image)', $params);
    }

    public static function deletePost(int $id): void
    {
        self::install();
        Db::affect('DELETE FROM posts WHERE id = :id AND business_id = :bid', [':id' => $id, ':bid' => Tenant::id()]);
    }

    public static function uniquePostSlug(string $slug, ?int $ignoreId = null): string
    {
        $base = $slug !== '' ? $slug : 'postingan';
        $candidate = $base;
        $i = 2;
        while (true) {
            $row = $ignoreId !== null
                ? Db::find('SELECT id FROM posts WHERE slug = :slug AND business_id = :bid AND id != :id', [':slug' => $candidate, ':bid' => Tenant::id(), ':id' => $ignoreId])
                : Db::find('SELECT id FROM posts WHERE slug = :slug AND business_id = :bid', [':slug' => $candidate, ':bid' => Tenant::id()]);
            if (!$row) {
                return $candidate;
            }
            $candidate = $base . '-' . $i++;
        }
    }

    public static function postCategories(): array
    {
        self::install();
        $rows = Db::query("SELECT DISTINCT category FROM posts WHERE business_id = :bid AND category != '' ORDER BY category ASC", [':bid' => Tenant::id()]);
        return array_map(static fn(array $r): string => (string)$r['category'], $rows);
    }

    public static function postUrl(array $post): string
    {
        return Tenant::url('blog/' . ltrim((string)$post['slug'], '/'));
    }

    public static function blogUrl(): string
    {
        return Tenant::url('blog');
    }

    public static function blogPageUrl(int $page): string
    {
        return $page <= 1 ? Tenant::url('blog') : Tenant::url('blog/page/' . $page);
    }

    private static function hydratePost(array $row): array
    {
        $row['tags'] = self::splitTags((string)($row['tags'] ?? ''));
        return $row;
    }

    /** Ubah "a, b, a" menjadi ["a", "b"]. */
    public static function splitTags(string $tags): array
    {
        $parts = preg_split('/[,;]+/', $tags) ?: [];
        $out = [];
        foreach ($parts as $part) {
            $part = trim($part);
            if ($part !== '' && !in_array($part, $out, true)) {
                $out[] = $part;
            }
        }
        return $out;
    }

    private static function normalizeDateTime(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }
        $value = str_replace('T', ' ', $value);
        if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $value)) {
            $value .= ':00';
        }
        $ts = strtotime($value);
        return $ts === false ? '' : date('Y-m-d H:i:s', $ts);
    }

    /** Format tanggal dengan nama bulan Indonesia. */
    public static function formatDate(?string $value, string $format = 'j F Y'): string
    {
        $value = trim((string)$value);
        if ($value === '') {
            return '';
        }
        $ts = strtotime($value);
        if ($ts === false) {
            return '';
        }
        if ($format === 'j F Y') {
            $months = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
                'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
            return date('j', $ts) . ' ' . $months[(int)date('n', $ts)] . ' ' . date('Y', $ts);
        }
        return date($format, $ts);
    }

    /* ===================== tema ===================== */

    /** Daftar tema kustom yang punya page.php. */
    public static function themes(): array
    {
        $dir = APP_ROOT . '/theme';
        if (!is_dir($dir)) {
            return [];
        }
        $out = [];
        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..' || !is_dir($dir . '/' . $entry)) {
                continue;
            }
            if (is_file($dir . '/' . $entry . '/page.php')) {
                $out[$entry] = $entry;
            }
        }
        ksort($out);
        return $out;
    }

    public static function activeTheme(): string
    {
        $theme = (string)preg_replace('/[^A-Za-z0-9_-]/', '', trim(self::setting('active_theme')));
        if ($theme === '' || !is_file(APP_ROOT . '/theme/' . $theme . '/page.php')) {
            return '';
        }
        return $theme;
    }

    public static function themeFile(string $name): ?string
    {
        $theme = self::activeTheme();
        if ($theme === '') {
            return null;
        }
        $file = APP_ROOT . '/theme/' . $theme . '/' . $name;
        return is_file($file) ? $file : null;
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

    public static function excerpt(string $text, int $limit = 160): string
    {
        $text = trim(preg_replace('/\s+/', ' ', strip_tags($text)) ?? '');
        if (mb_strlen($text) <= $limit) {
            return $text;
        }
        return rtrim(mb_substr($text, 0, $limit - 1)) . '…';
    }
}
