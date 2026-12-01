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
    private static bool $installed = false;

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
        'footer_text'           => '',
        'seo_default_title'     => '',
        'seo_default_description' => '',
        'og_image'              => '',
        'maps_embed'            => '',
    ];

    /** Kolom yang boleh disimpan lewat halaman pengaturan. */
    public const SETTING_KEYS = [
        'site_name', 'site_tagline', 'site_description', 'logo', 'favicon', 'primary_color',
        'contact_email', 'contact_phone', 'contact_whatsapp', 'contact_address', 'contact_hours',
        'social_instagram', 'social_facebook', 'social_tiktok', 'social_youtube', 'social_x',
        'booking_cta_label', 'booking_url', 'footer_text',
        'seo_default_title', 'seo_default_description', 'og_image', 'maps_embed',
    ];

    /* ===================== instalasi & migrasi ===================== */

    /**
     * Buat tabel CMS bila belum ada, lalu isi data contoh pada instalasi baru.
     * Idempotent dan aman dipanggil di setiap request CMS.
     */
    public static function install(): void
    {
        if (self::$installed) {
            return;
        }

        $tables = Db::count("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name IN ('settings', 'pages', 'blocks', 'media')");

        $pdo = Db::pdo();
        if ($tables < 4) {
            $pdo->exec('CREATE TABLE IF NOT EXISTS settings (
                key   TEXT PRIMARY KEY,
                value TEXT NOT NULL DEFAULT \'\'
            )');
            $pdo->exec('CREATE TABLE IF NOT EXISTS pages (
                id               INTEGER PRIMARY KEY AUTOINCREMENT,
                title            TEXT NOT NULL,
                slug             TEXT NOT NULL UNIQUE,
                excerpt          TEXT NOT NULL DEFAULT \'\',
                content          TEXT NOT NULL DEFAULT \'\',
                template         TEXT NOT NULL DEFAULT \'default\',
                status           TEXT NOT NULL DEFAULT \'draft\',
                is_home          INTEGER NOT NULL DEFAULT 0,
                meta_title       TEXT NOT NULL DEFAULT \'\',
                meta_description TEXT NOT NULL DEFAULT \'\',
                og_image         TEXT NOT NULL DEFAULT \'\',
                sort_order       INTEGER NOT NULL DEFAULT 0,
                created_at       TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at       TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )');
            $pdo->exec('CREATE TABLE IF NOT EXISTS blocks (
                id         INTEGER PRIMARY KEY AUTOINCREMENT,
                page_id    INTEGER NOT NULL,
                type       TEXT NOT NULL,
                content    TEXT NOT NULL DEFAULT \'{}\',
                sort_order INTEGER NOT NULL DEFAULT 0,
                is_active  INTEGER NOT NULL DEFAULT 1,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (page_id) REFERENCES pages(id) ON DELETE CASCADE
            )');
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_blocks_page ON blocks(page_id)');
            $pdo->exec('CREATE TABLE IF NOT EXISTS media (
                id            INTEGER PRIMARY KEY AUTOINCREMENT,
                filename      TEXT NOT NULL,
                original_name TEXT NOT NULL,
                mime          TEXT NOT NULL,
                size          INTEGER NOT NULL DEFAULT 0,
                alt           TEXT NOT NULL DEFAULT \'\',
                created_at    TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )');
        }

        // Seed pengaturan hanya jika tabel masih kosong.
        if (Db::count('SELECT COUNT(*) FROM settings') === 0) {
            $stmt = $pdo->prepare('INSERT OR IGNORE INTO settings (key, value) VALUES (:key, :value)');
            $defaults = self::DEFAULT_SETTINGS;
            $defaults['site_name'] = (string)env('APP_NAME', 'Booking Appointment');
            foreach ($defaults as $key => $value) {
                $stmt->execute([':key' => $key, ':value' => (string)$value]);
            }
        }

        // Seed halaman contoh hanya jika belum ada halaman sama sekali.
        if (Db::count('SELECT COUNT(*) FROM pages') === 0) {
            self::seedPages();
        }

        self::$installed = true;
    }

    private static function seedPages(): void
    {
        $homeId = self::insertSeedPage([
            'title' => 'Beranda', 'slug' => 'beranda', 'is_home' => 1, 'status' => 'published',
            'sort_order' => 0, 'excerpt' => 'Jadwalkan konsultasi tanpa ribet.',
            'meta_title' => 'Beranda', 'meta_description' => 'Pesan jadwal konsultasi dengan mudah.',
        ]);
        $aboutId = self::insertSeedPage([
            'title' => 'Tentang', 'slug' => 'tentang', 'status' => 'published', 'sort_order' => 1,
            'excerpt' => 'Kenali kami lebih dekat.',
            'meta_title' => 'Tentang Kami',
        ]);
        $servicesId = self::insertSeedPage([
            'title' => 'Layanan', 'slug' => 'layanan', 'status' => 'published', 'sort_order' => 2,
            'excerpt' => 'Pilih layanan yang paling sesuai.',
            'meta_title' => 'Layanan',
        ]);
        $contactId = self::insertSeedPage([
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
            self::insertSeedBlock($homeId, $type, $content);
        }

        self::insertSeedBlock($aboutId, 'rich_text', [
            'title' => 'Tentang kami',
            'html' => '<p>Kami adalah tim yang percaya bahwa waktu adalah bagian penting dari sebuah layanan. Karena itu kami membuat proses reservasi yang sederhana, jelas, dan bisa diandalkan.</p><p>Setiap sesi dirancang agar Anda mendapatkan perhatian penuh, tanpa distraksi administrasi.</p>',
            'width' => 'narrow',
        ]);
        self::insertSeedBlock($aboutId, 'stats', [
            'items' => [
                ['value' => '10+', 'label' => 'Tahun pengalaman'],
                ['value' => '1.200+', 'label' => 'Sesi terlaksana'],
                ['value' => '98%', 'label' => 'Pelanggan kembali'],
            ],
        ]);
        self::insertSeedBlock($aboutId, 'cta', [
            'title' => 'Ingin mengenal kami lebih jauh?',
            'text' => 'Mulai dari percakapan singkat, tanpa komitmen.',
            'button_label' => 'Hubungi kami',
            'button_url' => 'kontak',
            'theme' => 'dark',
        ]);

        self::insertSeedBlock($servicesId, 'rich_text', [
            'title' => 'Layanan',
            'html' => '<p>Pilih durasi yang sesuai dengan kebutuhan Anda. Semua layanan bisa dipesan langsung melalui halaman booking.</p>',
            'width' => 'narrow',
        ]);
        self::insertSeedBlock($servicesId, 'booking', [
            'eyebrow' => 'Daftar layanan',
            'title' => 'Temukan waktu yang cocok',
            'text' => 'Slot tersedia diperbarui secara otomatis mengikuti jadwal tim kami.',
            'button_label' => 'Lihat jadwal tersedia',
        ]);

        self::insertSeedBlock($contactId, 'rich_text', [
            'title' => 'Hubungi kami',
            'html' => '<p>Ada pertanyaan sebelum memesan? Kirim pesan melalui email atau WhatsApp. Kami biasanya membalas pada jam operasional.</p>',
            'width' => 'narrow',
        ]);
        self::insertSeedBlock($contactId, 'contact', [
            'title' => 'Kontak',
            'text' => 'Kami siap membantu Anda memilih jadwal yang tepat.',
        ]);
    }

    private static function insertSeedPage(array $data): int
    {
        return Db::execute(
            'INSERT INTO pages (title, slug, excerpt, content, template, status, is_home, meta_title, meta_description, sort_order)
             VALUES (:title, :slug, :excerpt, :content, :template, :status, :is_home, :meta_title, :meta_description, :sort_order)',
            [
                ':title' => $data['title'], ':slug' => $data['slug'],
                ':excerpt' => $data['excerpt'] ?? '', ':content' => $data['content'] ?? '',
                ':template' => $data['template'] ?? 'default', ':status' => $data['status'] ?? 'published',
                ':is_home' => (int)($data['is_home'] ?? 0),
                ':meta_title' => $data['meta_title'] ?? '', ':meta_description' => $data['meta_description'] ?? '',
                ':sort_order' => (int)($data['sort_order'] ?? 0),
            ]
        );
    }

    private static function insertSeedBlock(int $pageId, string $type, array $content): void
    {
        Db::execute(
            'INSERT INTO blocks (page_id, type, content, sort_order, is_active) VALUES (:page_id, :type, :content, :sort_order, 1)',
            [
                ':page_id' => $pageId,
                ':type' => $type,
                ':content' => json_encode($content, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ':sort_order' => Db::count('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM blocks WHERE page_id = :p', [':p' => $pageId]),
            ]
        );
    }

    /* ===================== pengaturan ===================== */

    public static function settings(): array
    {
        if (self::$settings !== null) {
            return self::$settings;
        }
        self::install();
        $rows = Db::query('SELECT key, value FROM settings');
        $values = self::DEFAULT_SETTINGS;
        foreach ($rows as $row) {
            $values[$row['key']] = $row['value'];
        }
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
        $stmt = Db::pdo()->prepare('INSERT INTO settings (key, value) VALUES (:key, :value)
            ON CONFLICT(key) DO UPDATE SET value = excluded.value');
        foreach (self::SETTING_KEYS as $key) {
            if (!array_key_exists($key, $input)) {
                continue;
            }
            $stmt->execute([':key' => $key, ':value' => trim((string)$input[$key])]);
        }
        self::$settings = null;
    }

    /* ===================== halaman ===================== */

    public static function pages(bool $onlyPublished = true): array
    {
        self::install();
        $sql = 'SELECT * FROM pages';
        if ($onlyPublished) {
            $sql .= " WHERE status = 'published'";
        }
        $sql .= ' ORDER BY sort_order ASC, title ASC';
        return Db::query($sql);
    }

    public static function page(int $id): ?array
    {
        self::install();
        return Db::find('SELECT * FROM pages WHERE id = :id', [':id' => $id]);
    }

    public static function pageBySlug(string $slug, bool $onlyPublished = true): ?array
    {
        self::install();
        $sql = 'SELECT * FROM pages WHERE slug = :slug';
        if ($onlyPublished) {
            $sql .= " AND status = 'published'";
        }
        return Db::find($sql, [':slug' => $slug]);
    }

    public static function homePage(): ?array
    {
        self::install();
        $page = Db::find("SELECT * FROM pages WHERE is_home = 1 AND status = 'published' LIMIT 1");
        if ($page) {
            return $page;
        }
        return Db::find("SELECT * FROM pages WHERE status = 'published' ORDER BY sort_order ASC, id ASC LIMIT 1");
    }

    public static function navPages(): array
    {
        self::install();
        return Db::query("SELECT * FROM pages WHERE status = 'published' AND is_home = 0 ORDER BY sort_order ASC, title ASC");
    }

    public static function savePage(array $data, ?int $id = null): int
    {
        self::install();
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
                $pdo->exec('UPDATE pages SET is_home = 0');
            }
            if ($id !== null) {
                $params[':id'] = $id;
                $params[':updated_at'] = date('Y-m-d H:i:s');
                Db::affect('UPDATE pages SET title = :title, slug = :slug, excerpt = :excerpt, content = :content,
                    template = :template, status = :status, is_home = :is_home, meta_title = :meta_title,
                    meta_description = :meta_description, og_image = :og_image, sort_order = :sort_order,
                    updated_at = :updated_at WHERE id = :id', $params);
                $pdo->commit();
                return $id;
            }
            $newId = Db::execute('INSERT INTO pages (title, slug, excerpt, content, template, status, is_home,
                meta_title, meta_description, og_image, sort_order) VALUES (:title, :slug, :excerpt, :content,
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
        $page = self::page($id);
        if (!$page) {
            return;
        }
        if ((int)$page['is_home'] === 1) {
            throw new RuntimeException('Halaman beranda tidak bisa dihapus. Jadikan halaman lain sebagai beranda terlebih dahulu.');
        }
        Db::affect('DELETE FROM blocks WHERE page_id = :id', [':id' => $id]);
        Db::affect('DELETE FROM pages WHERE id = :id', [':id' => $id]);
    }

    /* ===================== blok ===================== */

    public static function blocks(int $pageId, bool $onlyActive = true): array
    {
        self::install();
        $sql = 'SELECT * FROM blocks WHERE page_id = :page_id';
        if ($onlyActive) {
            $sql .= ' AND is_active = 1';
        }
        $sql .= ' ORDER BY sort_order ASC, id ASC';
        $rows = Db::query($sql, [':page_id' => $pageId]);
        foreach ($rows as &$row) {
            $row['data'] = json_decode((string)$row['content'], true) ?: [];
        }
        return $rows;
    }

    public static function block(int $id): ?array
    {
        self::install();
        $row = Db::find('SELECT * FROM blocks WHERE id = :id', [':id' => $id]);
        if ($row) {
            $row['data'] = json_decode((string)$row['content'], true) ?: [];
        }
        return $row;
    }

    public static function addBlock(int $pageId, string $type): int
    {
        self::install();
        if (!isset(Blocks::types()[$type])) {
            throw new RuntimeException('Jenis blok tidak dikenal.');
        }
        $sort = Db::count('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM blocks WHERE page_id = :p', [':p' => $pageId]);
        return Db::execute(
            'INSERT INTO blocks (page_id, type, content, sort_order, is_active) VALUES (:page_id, :type, :content, :sort, 1)',
            [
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
        Db::affect('UPDATE blocks SET content = :content, is_active = :active WHERE id = :id', [
            ':content' => json_encode($content, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ':active' => $active ? 1 : 0,
            ':id' => $id,
        ]);
    }

    public static function deleteBlock(int $id): void
    {
        self::install();
        Db::affect('DELETE FROM blocks WHERE id = :id', [':id' => $id]);
    }

    public static function moveBlock(int $id, int $direction): void
    {
        self::install();
        $block = self::block($id);
        if (!$block) {
            return;
        }
        $op = $direction < 0 ? '<' : '>';
        $order = $direction < 0 ? 'DESC' : 'ASC';
        $neighbor = Db::find(
            "SELECT * FROM blocks WHERE page_id = :page_id AND sort_order $op :sort ORDER BY sort_order $order LIMIT 1",
            [':page_id' => (int)$block['page_id'], ':sort' => (int)$block['sort_order']]
        );
        if (!$neighbor) {
            return;
        }
        Db::affect('UPDATE blocks SET sort_order = :sort WHERE id = :id', [
            ':sort' => (int)$neighbor['sort_order'], ':id' => (int)$block['id'],
        ]);
        Db::affect('UPDATE blocks SET sort_order = :sort WHERE id = :id', [
            ':sort' => (int)$block['sort_order'], ':id' => (int)$neighbor['id'],
        ]);
    }

    /* ===================== media ===================== */

    public static function media(): array
    {
        self::install();
        return Db::query('SELECT * FROM media ORDER BY created_at DESC, id DESC');
    }

    public static function mediaItem(int $id): ?array
    {
        self::install();
        return Db::find('SELECT * FROM media WHERE id = :id', [':id' => $id]);
    }

    public static function addMedia(array $file, string $alt = ''): int
    {
        self::install();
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
        $dir = APP_ROOT . '/public/uploads';
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new RuntimeException('Folder upload tidak bisa dibuat.');
        }
        $filename = date('Ymd') . '-' . bin2hex(random_bytes(6)) . '.' . $allowed[$mime];
        if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $filename)) {
            throw new RuntimeException('Gagal menyimpan file upload.');
        }
        return Db::execute(
            'INSERT INTO media (filename, original_name, mime, size, alt) VALUES (:filename, :original_name, :mime, :size, :alt)',
            [
                ':filename' => $filename,
                ':original_name' => (string)($file['name'] ?? $filename),
                ':mime' => $mime,
                ':size' => $size,
                ':alt' => trim($alt),
            ]
        );
    }

    public static function updateMediaAlt(int $id, string $alt): void
    {
        Db::affect('UPDATE media SET alt = :alt WHERE id = :id', [':alt' => trim($alt), ':id' => $id]);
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
        Db::affect('DELETE FROM media WHERE id = :id', [':id' => $id]);
    }

    /* ===================== helper URL & teks ===================== */

    /**
     * Prefix URL untuk aset publik. Mendukung document root = project root
     * maupun document root = public/.
     */
    public static function publicBase(): string
    {
        static $base = null;
        if ($base !== null) {
            return $base;
        }
        $docroot = realpath((string)($_SERVER['DOCUMENT_ROOT'] ?? '')) ?: '';
        $public = realpath(APP_ROOT . '/public') ?: '';
        $base = ($docroot !== '' && $public !== '' && $docroot === $public) ? '' : '/public';
        return $base;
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
            return '/';
        }
        return '/' . ltrim((string)$page['slug'], '/');
    }

    public static function bookingUrl(): string
    {
        $custom = trim(self::setting('booking_url'));
        if ($custom !== '' && preg_match('#^https?://#i', $custom)) {
            return $custom;
        }
        if ($custom !== '' && $custom !== 'booking') {
            return '/' . ltrim($custom, '/');
        }
        return '/booking';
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
                ? Db::find('SELECT id FROM pages WHERE slug = :slug AND id != :id', [':slug' => $candidate, ':id' => $ignoreId])
                : Db::find('SELECT id FROM pages WHERE slug = :slug', [':slug' => $candidate]);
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
