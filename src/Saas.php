<?php
/**
 * src/Saas.php — instalasi multi-tenant, pendaftaran bisnis, paket kuota.
 *
 * Semua tabel operasional memiliki kolom business_id. Saat pertama kali
 * dijalankan pada database lama (single-tenant), data yang sudah ada
 * dipindahkan otomatis ke bisnis default.
 */
declare(strict_types=1);

namespace App;

use PDO;
use RuntimeException;

class Saas
{
    public const SCHEMA_VERSION = '13';

    public const PLANS = [
        'trial' => [
            'label' => 'Trial',
            'tagline' => 'Coba semua fitur booking selama 14 hari.',
            'booking_limit' => 100,
            'staff_limit' => 1,
            'features' => ['Halaman booking', 'CMS dasar', 'Google Calendar', '1 pengguna'],
        ],
        'starter' => [
            'label' => 'Starter',
            'tagline' => 'Untuk bisnis kecil yang mulai menerima booking online.',
            'booking_limit' => 500,
            'staff_limit' => 2,
            'features' => ['Semua fitur Trial', '500 booking/bulan', '2 pengguna', 'Media library'],
        ],
        'pro' => [
            'label' => 'Pro',
            'tagline' => 'Untuk tim yang butuh jadwal, konten, dan laporan.',
            'booking_limit' => 5000,
            'staff_limit' => 10,
            'features' => ['Semua fitur Starter', '5.000 booking/bulan', '10 pengguna', 'Prioritas dukungan'],
        ],
        'business' => [
            'label' => 'Business',
            'tagline' => 'Untuk multi-cabang dan operasional skala besar.',
            'booking_limit' => -1,
            'staff_limit' => -1,
            'features' => ['Semua fitur Pro', 'Booking tanpa batas', 'Pengguna tanpa batas', 'Pendampingan onboarding'],
        ],
    ];

    private static bool $installed = false;

    public static function plan(string $plan): array
    {
        return self::PLANS[$plan] ?? self::PLANS['trial'];
    }

    public static function plans(): array
    {
        return self::PLANS;
    }

    /* ===================== instalasi & migrasi ===================== */

    public static function install(): void
    {
        if (self::$installed) {
            return;
        }

        $pdo = Db::pdo();
        $pdo->exec('CREATE TABLE IF NOT EXISTS app_meta (
            key   TEXT PRIMARY KEY,
            value TEXT NOT NULL DEFAULT \'\'
        )');

        $version = (string)(Db::find("SELECT value FROM app_meta WHERE key = 'schema_version'")['value'] ?? '');
        $hasBusinesses = Db::count("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = 'businesses'") > 0;
        $hasBookingServices = Db::count("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = 'booking_services'") > 0;

        if ($version !== self::SCHEMA_VERSION || !$hasBusinesses || !$hasBookingServices) {
            self::migrate($pdo);
        }

        self::ensureIndexes($pdo);
        self::ensureDefaultBusiness();
        self::ensureDefaultUser();
        self::ensurePlatformAdmins();
        self::ensurePlatformTables();
        self::migrateLegacyCalendarToken();

        self::$installed = true;
    }

    /** Tabel log aktivitas platform. */
    private static function ensurePlatformTables(): void
    {
        $pdo = Db::pdo();

        $pdo->exec('CREATE TABLE IF NOT EXISTS activity_logs (
            id          INTEGER PRIMARY KEY AUTOINCREMENT,
            business_id INTEGER,
            actor_type  TEXT NOT NULL DEFAULT \'system\',
            actor_id    INTEGER NOT NULL DEFAULT 0,
            actor_name  TEXT NOT NULL DEFAULT \'\',
            action      TEXT NOT NULL,
            target_type TEXT NOT NULL DEFAULT \'\',
            target_id   INTEGER NOT NULL DEFAULT 0,
            description TEXT NOT NULL DEFAULT \'\',
            ip          TEXT NOT NULL DEFAULT \'\',
            created_at  TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_activity_created ON activity_logs(created_at)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_activity_business ON activity_logs(business_id)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_activity_action ON activity_logs(action)');
    }

    /** Lama masa trial (hari), dapat diubah dari pengaturan platform. */
    public static function trialDays(): int
    {
        try {
            $value = (string)(Db::find("SELECT value FROM app_meta WHERE key = 'platform.trial_days'")['value'] ?? '');
            if ($value !== '' && (int)$value > 0) {
                return max(1, min(365, (int)$value));
            }
        } catch (\Throwable $e) {
        }
        return max(1, (int)env('SAAS_TRIAL_DAYS', 14));
    }

    /**
     * Tabel admin platform (master). Dibuat terpisah dari users bisnis
     * karena admin platform tidak terikat pada satu business_id.
     */
    private static function ensurePlatformAdmins(): void
    {
        $pdo = Db::pdo();
        $pdo->exec('CREATE TABLE IF NOT EXISTS platform_admins (
            id            INTEGER PRIMARY KEY AUTOINCREMENT,
            name          TEXT NOT NULL,
            email         TEXT NOT NULL UNIQUE,
            password_hash TEXT NOT NULL,
            role          TEXT NOT NULL DEFAULT \'superadmin\',
            is_active     INTEGER NOT NULL DEFAULT 1,
            last_login_at TEXT NOT NULL DEFAULT \'\',
            created_at    TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )');

        if (Db::count('SELECT COUNT(*) FROM platform_admins') > 0) {
            return;
        }

        $hash = (string)env('MASTER_PASS_HASH', '');
        if ($hash === '') {
            $hash = (string)env('ADMIN_PASS_HASH', '');
        }
        if ($hash === '') {
            $hash = password_hash((string)env('MASTER_PASSWORD', 'admin123'), PASSWORD_DEFAULT);
        }
        Db::execute(
            'INSERT INTO platform_admins (name, email, password_hash, role) VALUES (:name, :email, :hash, :role)',
            [
                ':name' => (string)env('MASTER_USER', 'master'),
                ':email' => strtolower((string)env('MASTER_EMAIL', 'master@example.com')),
                ':hash' => $hash,
                ':role' => 'superadmin',
            ]
        );
    }

    /** Salin token Google Calendar lama (single-tenant) ke bisnis default. */
    private static function migrateLegacyCalendarToken(): void
    {
        $legacy = app_path((string)env('GOOGLE_ADMIN_TOKEN_FILE', 'storage/booking-admin-token.json'));
        if (!is_file($legacy)) {
            return;
        }
        $business = Tenant::defaultBusiness();
        if (!$business) {
            return;
        }
        $dest = APP_ROOT . '/storage/google/business-' . (int)$business['id'] . '.json';
        if (is_file($dest)) {
            return;
        }
        $dir = dirname($dest);
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
            return;
        }
        @copy($legacy, $dest);
        if (is_file($dest)) {
            @chmod($dest, 0600);
        }
    }

    private static function migrate(PDO $pdo): void
    {
        $pdo->exec('PRAGMA foreign_keys = OFF');

        $pdo->exec('CREATE TABLE IF NOT EXISTS businesses (
            id                  INTEGER PRIMARY KEY AUTOINCREMENT,
            name                TEXT NOT NULL,
            slug                TEXT NOT NULL UNIQUE,
            owner_name          TEXT NOT NULL DEFAULT \'\',
            owner_email         TEXT NOT NULL DEFAULT \'\',
            phone               TEXT NOT NULL DEFAULT \'\',
            plan                TEXT NOT NULL DEFAULT \'trial\',
            status              TEXT NOT NULL DEFAULT \'active\',
            trial_ends_at       TEXT NOT NULL DEFAULT \'\',
            timezone            TEXT NOT NULL DEFAULT \'Asia/Jakarta\',
            currency            TEXT NOT NULL DEFAULT \'IDR\',
            slot_interval       INTEGER NOT NULL DEFAULT 30,
            opening_time        TEXT NOT NULL DEFAULT \'09:00\',
            closing_time        TEXT NOT NULL DEFAULT \'17:00\',
            working_days        TEXT NOT NULL DEFAULT \'1,2,3,4,5,6\',
            min_notice_minutes  INTEGER NOT NULL DEFAULT 60,
            max_days_ahead      INTEGER NOT NULL DEFAULT 60,
            google_calendar_id  TEXT NOT NULL DEFAULT \'primary\',
            created_at          TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at          TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )');

        $pdo->exec('CREATE TABLE IF NOT EXISTS users (
            id            INTEGER PRIMARY KEY AUTOINCREMENT,
            business_id   INTEGER NOT NULL,
            name          TEXT NOT NULL,
            email         TEXT NOT NULL UNIQUE,
            password_hash TEXT NOT NULL,
            role          TEXT NOT NULL DEFAULT \'owner\',
            is_active     INTEGER NOT NULL DEFAULT 1,
            last_login_at TEXT NOT NULL DEFAULT \'\',
            created_at    TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE
        )');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_users_business ON users(business_id)');

        $businessId = self::bootstrapDefaultBusiness($pdo);

        self::ensureTable($pdo, 'services', $businessId, 'CREATE TABLE services (
            id          INTEGER PRIMARY KEY AUTOINCREMENT,
            business_id INTEGER NOT NULL,
            name        TEXT NOT NULL,
            description TEXT NOT NULL DEFAULT \'\',
            duration    INTEGER NOT NULL,
            price       INTEGER NOT NULL DEFAULT 0,
            meeting_mode TEXT NOT NULL DEFAULT \'\',
            meeting_location TEXT NOT NULL DEFAULT \'\',
            availability_days TEXT NOT NULL DEFAULT \'\',
            opening_time TEXT NOT NULL DEFAULT \'\',
            closing_time TEXT NOT NULL DEFAULT \'\',
            slot_interval INTEGER NOT NULL DEFAULT 0,
            is_active   INTEGER NOT NULL DEFAULT 1,
            sort_order  INTEGER NOT NULL DEFAULT 0,
            created_at  TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE (business_id, name)
        )', [
            'id', 'name', 'duration', 'price', 'is_active', 'sort_order', 'created_at',
        ]);
        self::ensureColumn($pdo, 'services', 'description', "TEXT NOT NULL DEFAULT ''");
        self::ensureColumn($pdo, 'services', 'meeting_mode', "TEXT NOT NULL DEFAULT ''");
        self::ensureColumn($pdo, 'services', 'meeting_location', "TEXT NOT NULL DEFAULT ''");
        self::ensureColumn($pdo, 'services', 'availability_days', "TEXT NOT NULL DEFAULT ''");
        self::ensureColumn($pdo, 'services', 'opening_time', "TEXT NOT NULL DEFAULT ''");
        self::ensureColumn($pdo, 'services', 'closing_time', "TEXT NOT NULL DEFAULT ''");
        self::ensureColumn($pdo, 'services', 'slot_interval', 'INTEGER NOT NULL DEFAULT 0');

        self::ensureTable($pdo, 'bookings', $businessId, 'CREATE TABLE bookings (
            id                  INTEGER PRIMARY KEY AUTOINCREMENT,
            business_id         INTEGER NOT NULL,
            service_id          INTEGER NOT NULL,
            service_name        TEXT NOT NULL,
            customer_name       TEXT NOT NULL,
            customer_email      TEXT NOT NULL,
            customer_phone      TEXT NOT NULL,
            notes               TEXT DEFAULT \'\',
            start_at            TEXT NOT NULL,
            end_at              TEXT NOT NULL,
            date                TEXT NOT NULL,
            time                TEXT NOT NULL,
            status              TEXT NOT NULL DEFAULT \'confirmed\',
            google_event_id     TEXT,
            google_admin_link   TEXT,
            google_customer_link TEXT,
            meet_link           TEXT NOT NULL DEFAULT \'\',
            meeting_mode        TEXT NOT NULL DEFAULT \'\',
            form_data           TEXT NOT NULL DEFAULT \'\',
            created_at          TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )', [
            'id', 'service_id', 'service_name', 'customer_name', 'customer_email',
            'customer_phone', 'notes', 'start_at', 'end_at', 'date', 'time', 'status',
            'google_event_id', 'google_admin_link', 'google_customer_link', 'created_at',
        ]);
        self::ensureColumn($pdo, 'bookings', 'meet_link', "TEXT NOT NULL DEFAULT ''");
        self::ensureColumn($pdo, 'bookings', 'meeting_mode', "TEXT NOT NULL DEFAULT ''");
        self::ensureColumn($pdo, 'bookings', 'form_data', "TEXT NOT NULL DEFAULT ''");
        self::ensureColumn($pdo, 'bookings', 'booking_service_id', 'INTEGER NOT NULL DEFAULT 0');
        self::ensureColumn($pdo, 'bookings', 'booking_service_name', "TEXT NOT NULL DEFAULT ''");

        // Layanan di dalam satu tipe booking (book). Satu book bisa punya
        // satu atau beberapa layanan dengan durasi masing-masing.
        self::ensureTable($pdo, 'booking_services', $businessId, 'CREATE TABLE booking_services (
            id          INTEGER PRIMARY KEY AUTOINCREMENT,
            business_id INTEGER NOT NULL,
            service_id  INTEGER NOT NULL,
            name        TEXT NOT NULL,
            description TEXT NOT NULL DEFAULT \'\',
            duration    INTEGER NOT NULL,
            price       INTEGER NOT NULL DEFAULT 0,
            is_active   INTEGER NOT NULL DEFAULT 1,
            sort_order  INTEGER NOT NULL DEFAULT 0,
            created_at  TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )', [
            'id', 'service_id', 'name', 'duration', 'price', 'is_active', 'sort_order', 'created_at',
        ]);
        self::ensureColumn($pdo, 'booking_services', 'description', "TEXT NOT NULL DEFAULT ''");
        self::ensureColumn($pdo, 'booking_services', 'service_id', 'INTEGER NOT NULL DEFAULT 0');

        self::backfillBookingServices($pdo);

        self::ensureTable($pdo, 'booking_fields', $businessId, 'CREATE TABLE booking_fields (
            id          INTEGER PRIMARY KEY AUTOINCREMENT,
            business_id INTEGER NOT NULL,
            service_id  INTEGER NOT NULL DEFAULT 0,
            label       TEXT NOT NULL,
            field_key   TEXT NOT NULL,
            type        TEXT NOT NULL DEFAULT \'text\',
            placeholder TEXT NOT NULL DEFAULT \'\',
            options     TEXT NOT NULL DEFAULT \'\',
            required    INTEGER NOT NULL DEFAULT 0,
            is_active   INTEGER NOT NULL DEFAULT 1,
            sort_order  INTEGER NOT NULL DEFAULT 0,
            created_at  TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )', [
            'id', 'label', 'field_key', 'type', 'placeholder', 'options', 'required',
            'is_active', 'sort_order', 'created_at',
        ]);
        self::ensureColumn($pdo, 'booking_fields', 'service_id', 'INTEGER NOT NULL DEFAULT 0');

        self::ensureSettingsTable($pdo, $businessId);

        self::ensureTable($pdo, 'pages', $businessId, 'CREATE TABLE pages (
            id               INTEGER PRIMARY KEY AUTOINCREMENT,
            business_id      INTEGER NOT NULL,
            title            TEXT NOT NULL,
            slug             TEXT NOT NULL,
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
            updated_at       TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE (business_id, slug)
        )', [
            'id', 'title', 'slug', 'excerpt', 'content', 'template', 'status', 'is_home',
            'meta_title', 'meta_description', 'og_image', 'sort_order', 'created_at', 'updated_at',
        ]);

        self::ensureTable($pdo, 'blocks', $businessId, 'CREATE TABLE blocks (
            id          INTEGER PRIMARY KEY AUTOINCREMENT,
            business_id INTEGER NOT NULL,
            page_id     INTEGER NOT NULL,
            type        TEXT NOT NULL,
            content     TEXT NOT NULL DEFAULT \'{}\',
            sort_order  INTEGER NOT NULL DEFAULT 0,
            is_active   INTEGER NOT NULL DEFAULT 1,
            created_at  TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )', [
            'id', 'page_id', 'type', 'content', 'sort_order', 'is_active', 'created_at',
        ]);

        self::ensureTable($pdo, 'media', $businessId, 'CREATE TABLE media (
            id            INTEGER PRIMARY KEY AUTOINCREMENT,
            business_id   INTEGER NOT NULL,
            filename      TEXT NOT NULL,
            original_name TEXT NOT NULL,
            mime          TEXT NOT NULL,
            size          INTEGER NOT NULL DEFAULT 0,
            alt           TEXT NOT NULL DEFAULT \'\',
            created_at    TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )', [
            'id', 'filename', 'original_name', 'mime', 'size', 'alt', 'created_at',
        ]);

        $pdo->exec('CREATE TABLE IF NOT EXISTS template_content (
            id          INTEGER PRIMARY KEY AUTOINCREMENT,
            business_id INTEGER NOT NULL,
            template_id TEXT NOT NULL,
            content     TEXT NOT NULL DEFAULT \'{}\',
            updated_at  TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE (business_id, template_id),
            FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE
        )');

        $pdo->exec('CREATE TABLE IF NOT EXISTS forms (
            id              INTEGER PRIMARY KEY AUTOINCREMENT,
            business_id     INTEGER NOT NULL,
            form_key        TEXT NOT NULL,
            name            TEXT NOT NULL,
            headline        TEXT NOT NULL DEFAULT \'\',
            description     TEXT NOT NULL DEFAULT \'\',
            submit_label    TEXT NOT NULL DEFAULT \'Kirim\',
            success_message TEXT NOT NULL DEFAULT \'Terima kasih, pesan Anda sudah kami terima.\',
            notify_email    TEXT NOT NULL DEFAULT \'\',
            is_active       INTEGER NOT NULL DEFAULT 1,
            created_at      TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at      TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE (business_id, form_key),
            FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE
        )');
        $pdo->exec('CREATE TABLE IF NOT EXISTS form_fields (
            id          INTEGER PRIMARY KEY AUTOINCREMENT,
            business_id INTEGER NOT NULL,
            form_id     INTEGER NOT NULL,
            field_key   TEXT NOT NULL,
            type        TEXT NOT NULL DEFAULT \'text\',
            label       TEXT NOT NULL,
            placeholder TEXT NOT NULL DEFAULT \'\',
            help_text   TEXT NOT NULL DEFAULT \'\',
            options     TEXT NOT NULL DEFAULT \'\',
            required    INTEGER NOT NULL DEFAULT 0,
            width       TEXT NOT NULL DEFAULT \'full\',
            sort_order  INTEGER NOT NULL DEFAULT 0,
            is_active   INTEGER NOT NULL DEFAULT 1,
            created_at  TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at  TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE (form_id, field_key),
            FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
            FOREIGN KEY (form_id) REFERENCES forms(id) ON DELETE CASCADE
        )');
        $pdo->exec('CREATE TABLE IF NOT EXISTS form_submissions (
            id          INTEGER PRIMARY KEY AUTOINCREMENT,
            business_id INTEGER NOT NULL,
            form_id     INTEGER NOT NULL,
            data        TEXT NOT NULL DEFAULT \'{}\',
            page_url    TEXT NOT NULL DEFAULT \'\',
            ip          TEXT NOT NULL DEFAULT \'\',
            user_agent  TEXT NOT NULL DEFAULT \'\',
            status      TEXT NOT NULL DEFAULT \'new\',
            created_at  TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
            FOREIGN KEY (form_id) REFERENCES forms(id) ON DELETE CASCADE
        )');

        // Backfill baris yang belum punya business_id (mis. tabel dibuat manual).
        foreach (['services', 'bookings', 'pages', 'blocks', 'media', 'booking_fields'] as $table) {
            try {
                $pdo->exec("UPDATE {$table} SET business_id = {$businessId} WHERE business_id IS NULL OR business_id = 0");
            } catch (\Throwable $e) {
                // Kolom business_id mungkin belum ada; ensureTable sudah menanganinya.
            }
        }
        try {
            $pdo->exec("UPDATE settings SET business_id = {$businessId} WHERE business_id IS NULL OR business_id = 0");
        } catch (\Throwable $e) {
        }

        // Indexes setelah tabel final.
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_bookings_business_date ON bookings(business_id, date)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_bookings_business_status ON bookings(business_id, status)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_bookings_business_created ON bookings(business_id, created_at)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_services_business ON services(business_id)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_pages_business ON pages(business_id)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_blocks_business_page ON blocks(business_id, page_id)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_media_business ON media(business_id)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_template_content_business ON template_content(business_id)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_forms_business ON forms(business_id)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_form_fields_form ON form_fields(form_id, sort_order)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_form_submissions_form ON form_submissions(form_id, status, created_at)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_form_submissions_business ON form_submissions(business_id)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_booking_fields_business ON booking_fields(business_id)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_booking_fields_service ON booking_fields(business_id, service_id)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_booking_services_book ON booking_services(business_id, service_id)');

        $pdo->exec("INSERT INTO app_meta (key, value) VALUES ('schema_version', '" . self::SCHEMA_VERSION . "')
            ON CONFLICT(key) DO UPDATE SET value = excluded.value");

        // Page builder sudah diganti template; buang pengaturan tema lama.
        try {
            $pdo->exec("DELETE FROM settings WHERE key = 'active_theme'");
        } catch (\Throwable $e) {
        }

        // Blog sudah dihapus dari aplikasi; buang tabel dan pengaturannya.
        $pdo->exec('DROP TABLE IF EXISTS posts');
        try {
            $pdo->exec("DELETE FROM settings WHERE key IN ('blog_title', 'blog_subtitle', 'blog_per_page')");
        } catch (\Throwable $e) {
        }

        $pdo->exec('PRAGMA foreign_keys = ON');
    }

    /**
     * Setiap tipe booking (book) wajib punya minimal satu layanan. Booking
     * lama diarahkan ke layanan default agar data tetap konsisten.
     */
    private static function backfillBookingServices(PDO $pdo): void
    {
        try {
            $services = $pdo->query('SELECT id, business_id, name, description, duration, price, is_active, sort_order FROM services')->fetchAll();
        } catch (\Throwable $e) {
            return;
        }
        $countStmt = $pdo->prepare('SELECT COUNT(*) FROM booking_services WHERE service_id = :sid');
        $insert = $pdo->prepare('INSERT INTO booking_services (business_id, service_id, name, description, duration, price, is_active, sort_order)
            VALUES (:bid, :sid, :name, :description, :duration, :price, :is_active, :sort_order)');
        foreach ($services as $svc) {
            $countStmt->execute([':sid' => (int)$svc['id']]);
            if ((int)$countStmt->fetchColumn() > 0) {
                continue;
            }
            $insert->execute([
                ':bid' => (int)$svc['business_id'],
                ':sid' => (int)$svc['id'],
                ':name' => (string)$svc['name'],
                ':description' => (string)($svc['description'] ?? ''),
                ':duration' => (int)$svc['duration'],
                ':price' => (int)$svc['price'],
                ':is_active' => (int)$svc['is_active'],
                ':sort_order' => (int)$svc['sort_order'],
            ]);
        }
        $pdo->exec("UPDATE bookings
            SET booking_service_id = COALESCE((
                    SELECT bs.id FROM booking_services bs
                    WHERE bs.service_id = bookings.service_id
                    ORDER BY bs.sort_order ASC, bs.id ASC LIMIT 1
                ), 0),
                booking_service_name = COALESCE((
                    SELECT bs.name FROM booking_services bs
                    WHERE bs.service_id = bookings.service_id
                    ORDER BY bs.sort_order ASC, bs.id ASC LIMIT 1
                ), '')
            WHERE booking_service_id = 0");
    }

    /**
     * Index unik per bisnis. Dibuat terpisah agar database yang sudah
     * termigrasi sebelum constraint tersedia tetap diperbaiki otomatis.
     */
    private static function ensureIndexes(PDO $pdo): void
    {
        $pdo->exec('CREATE UNIQUE INDEX IF NOT EXISTS uniq_services_business_name ON services(business_id, name)');
        $pdo->exec('CREATE UNIQUE INDEX IF NOT EXISTS uniq_pages_business_slug ON pages(business_id, slug)');
        $pdo->exec('CREATE UNIQUE INDEX IF NOT EXISTS uniq_forms_business_key ON forms(business_id, form_key)');
        $pdo->exec('CREATE UNIQUE INDEX IF NOT EXISTS uniq_form_fields_key ON form_fields(form_id, field_key)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_forms_business ON forms(business_id)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_form_fields_form ON form_fields(form_id, sort_order)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_form_submissions_form ON form_submissions(form_id, status, created_at)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_form_submissions_business ON form_submissions(business_id)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_booking_fields_business ON booking_fields(business_id)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_booking_fields_service ON booking_fields(business_id, service_id)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_booking_services_book ON booking_services(business_id, service_id)');
    }

    private static function bootstrapDefaultBusiness(PDO $pdo): int
    {
        $existing = (int)($pdo->query('SELECT id FROM businesses ORDER BY id ASC LIMIT 1')->fetchColumn() ?: 0);
        if ($existing > 0) {
            return $existing;
        }

        $name = '';
        try {
            $row = $pdo->query("SELECT value FROM settings WHERE key = 'site_name' LIMIT 1")->fetch();
            $name = (string)($row['value'] ?? '');
        } catch (\Throwable $e) {
            $name = '';
        }
        if (trim($name) === '') {
            $name = (string)env('APP_NAME', 'Booking Appointment');
        }

        $slug = self::uniqueSlug($name);
        $email = (string)env('ADMIN_EMAIL', 'admin@example.com');
        $stmt = $pdo->prepare('INSERT INTO businesses (name, slug, owner_name, owner_email, phone, plan, status, trial_ends_at)
            VALUES (:name, :slug, :owner, :email, :phone, :plan, :status, :trial)');
        $stmt->execute([
            ':name' => $name,
            ':slug' => $slug,
            ':owner' => (string)env('ADMIN_USER', 'admin'),
            ':email' => $email,
            ':phone' => (string)env('CONTACT_PHONE', ''),
            ':plan' => 'pro',
            ':status' => 'active',
            ':trial' => date('Y-m-d H:i:s', strtotime('+14 days')),
        ]);
        return (int)$pdo->lastInsertId();
    }

    /**
     * Pastikan tabel punya kolom business_id. Jika belum, tabel dibangun ulang
     * agar UNIQUE constraint lama (single-tenant) diganti menjadi per-bisnis.
     */
    private static function ensureTable(PDO $pdo, string $table, int $businessId, string $createSql, array $columns): void
    {
        $exists = (int)($pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = " . $pdo->quote($table))->fetchColumn() ?: 0);
        if ($exists === 0) {
            $pdo->exec($createSql);
            return;
        }

        $hasBusiness = false;
        foreach ($pdo->query("PRAGMA table_info(" . $table . ")")->fetchAll() as $col) {
            if ($col['name'] === 'business_id') {
                $hasBusiness = true;
                break;
            }
        }
        if ($hasBusiness) {
            return;
        }

        $old = $table . '__old';
        $pdo->exec("DROP TABLE IF EXISTS {$old}");
        $pdo->exec("ALTER TABLE {$table} RENAME TO {$old}");

        // Bangun ulang dengan skema baru (unique per bisnis) lalu salin data.
        $pdo->exec($createSql);

        $select = implode(', ', $columns);
        $insertColumns = 'business_id, ' . $select;
        $pdo->exec("INSERT INTO {$table} ({$insertColumns}) SELECT {$businessId}, {$select} FROM {$old}");
        $pdo->exec("DROP TABLE {$old}");
    }

    /** Tambahkan kolom baru ke tabel yang sudah ada tanpa membangun ulang. */
    private static function ensureColumn(PDO $pdo, string $table, string $column, string $definition): void
    {
        $exists = (int)($pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = " . $pdo->quote($table))->fetchColumn() ?: 0);
        if ($exists === 0) {
            return;
        }
        foreach ($pdo->query("PRAGMA table_info(" . $table . ")")->fetchAll() as $col) {
            if ((string)$col['name'] === $column) {
                return;
            }
        }
        $pdo->exec("ALTER TABLE {$table} ADD COLUMN {$column} {$definition}");
    }

    private static function ensureSettingsTable(PDO $pdo, int $businessId): void
    {
        $exists = (int)($pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = 'settings'")->fetchColumn() ?: 0);
        if ($exists === 0) {
            $pdo->exec('CREATE TABLE settings (
                business_id INTEGER NOT NULL,
                key         TEXT NOT NULL,
                value       TEXT NOT NULL DEFAULT \'\',
                PRIMARY KEY (business_id, key)
            )');
            return;
        }

        $hasBusiness = false;
        foreach ($pdo->query('PRAGMA table_info(settings)')->fetchAll() as $col) {
            if ($col['name'] === 'business_id') {
                $hasBusiness = true;
                break;
            }
        }
        if ($hasBusiness) {
            return;
        }

        $pdo->exec('DROP TABLE IF EXISTS settings__old');
        $pdo->exec('ALTER TABLE settings RENAME TO settings__old');
        $pdo->exec('CREATE TABLE settings (
            business_id INTEGER NOT NULL,
            key         TEXT NOT NULL,
            value       TEXT NOT NULL DEFAULT \'\',
            PRIMARY KEY (business_id, key)
        )');
        $pdo->exec("INSERT OR IGNORE INTO settings (business_id, key, value)
            SELECT {$businessId}, key, value FROM settings__old");
        $pdo->exec('DROP TABLE settings__old');
    }

    private static function ensureDefaultBusiness(): void
    {
        if (Db::count('SELECT COUNT(*) FROM businesses') > 0) {
            return;
        }
        self::bootstrapDefaultBusiness(Db::pdo());
    }

    private static function ensureDefaultUser(): void
    {
        if (Db::count('SELECT COUNT(*) FROM users') > 0) {
            return;
        }
        $business = Tenant::defaultBusiness();
        if (!$business) {
            return;
        }
        $hash = (string)env('ADMIN_PASS_HASH', '');
        if ($hash === '') {
            $hash = password_hash('admin123', PASSWORD_DEFAULT);
        }
        Db::execute(
            'INSERT INTO users (business_id, name, email, password_hash, role)
             VALUES (:business_id, :name, :email, :hash, :role)',
            [
                ':business_id' => (int)$business['id'],
                ':name' => (string)env('ADMIN_USER', 'admin'),
                ':email' => (string)env('ADMIN_EMAIL', 'admin@example.com'),
                ':hash' => $hash,
                ':role' => 'owner',
            ]
        );
    }

    /* ===================== pendaftaran ===================== */

    public static function register(array $input): array
    {
        self::install();

        $businessName = trim((string)($input['business_name'] ?? ''));
        $ownerName = trim((string)($input['owner_name'] ?? ''));
        $email = strtolower(trim((string)($input['email'] ?? '')));
        $password = (string)($input['password'] ?? '');
        $phone = trim((string)($input['phone'] ?? ''));
        $slugInput = trim((string)($input['slug'] ?? ''));

        if (mb_strlen($businessName) < 2 || mb_strlen($businessName) > 80) {
            throw new RuntimeException('Nama bisnis harus 2–80 karakter.');
        }
        if (mb_strlen($ownerName) < 2 || mb_strlen($ownerName) > 80) {
            throw new RuntimeException('Nama pemilik harus 2–80 karakter.');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Email tidak valid.');
        }
        if (strlen($password) < 8) {
            throw new RuntimeException('Password minimal 8 karakter.');
        }
        if (Db::find('SELECT id FROM users WHERE email = :email', [':email' => $email])) {
            throw new RuntimeException('Email sudah terdaftar. Silakan masuk.');
        }

        $slug = self::slugify($slugInput !== '' ? $slugInput : $businessName);
        if ($slug === '') {
            $slug = 'bisnis';
        }
        $slug = self::uniqueSlug($slug);

        $pdo = Db::pdo();
        $pdo->beginTransaction();
        try {
            $businessId = Db::execute(
                'INSERT INTO businesses (name, slug, owner_name, owner_email, phone, plan, status, trial_ends_at)
                 VALUES (:name, :slug, :owner_name, :owner_email, :phone, :plan, :status, :trial)',
                [
                    ':name' => $businessName,
                    ':slug' => $slug,
                    ':owner_name' => $ownerName,
                    ':owner_email' => $email,
                    ':phone' => $phone,
                    ':plan' => 'trial',
                    ':status' => 'active',
                    ':trial' => date('Y-m-d H:i:s', strtotime('+' . self::trialDays() . ' days')),
                ]
            );

            $userId = Db::execute(
                'INSERT INTO users (business_id, name, email, password_hash, role)
                 VALUES (:business_id, :name, :email, :hash, :role)',
                [
                    ':business_id' => $businessId,
                    ':name' => $ownerName,
                    ':email' => $email,
                    ':hash' => password_hash($password, PASSWORD_DEFAULT),
                    ':role' => 'owner',
                ]
            );

            // Layanan awal agar bisnis baru langsung bisa menerima booking.
            $stmt = $pdo->prepare('INSERT INTO services (business_id, name, duration, price, sort_order) VALUES (:bid, :name, :duration, 0, :sort)');
            $svcStmt = $pdo->prepare('INSERT INTO booking_services (business_id, service_id, name, duration, price, is_active, sort_order)
                VALUES (:bid, :sid, :name, :duration, 0, 1, :sort)');
            $defaults = [
                ['Konsultasi', 60],
                ['Sesi Singkat', 30],
                ['Sesi Mendalam', 90],
            ];
            foreach ($defaults as $i => $service) {
                $stmt->execute([
                    ':bid' => $businessId,
                    ':name' => $service[0],
                    ':duration' => $service[1],
                    ':sort' => $i + 1,
                ]);
                $svcStmt->execute([
                    ':bid' => $businessId,
                    ':sid' => (int)$pdo->lastInsertId(),
                    ':name' => $service[0],
                    ':duration' => $service[1],
                    ':sort' => $i + 1,
                ]);
            }

            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }

        $business = Tenant::setById($businessId);
        if ($business && class_exists(Cms::class)) {
            Cms::install();
        }

        return ['business' => $business, 'user' => Db::find('SELECT * FROM users WHERE id = :id', [':id' => $userId])];
    }

    public static function updateBusiness(int $businessId, array $input): void
    {
        if ($businessId <= 0) {
            throw new RuntimeException('Bisnis tidak valid.');
        }
        $allowed = [
            'name', 'owner_name', 'owner_email', 'phone', 'plan', 'status', 'trial_ends_at',
            'timezone', 'currency', 'slot_interval', 'opening_time', 'closing_time',
            'working_days', 'min_notice_minutes', 'max_days_ahead', 'google_calendar_id',
        ];
        $sets = [];
        $params = [':id' => $businessId];
        foreach ($allowed as $key) {
            if (!array_key_exists($key, $input)) {
                continue;
            }
            $value = trim((string)$input[$key]);
            if ($key === 'timezone') {
                try {
                    new \DateTimeZone($value);
                } catch (\Throwable $e) {
                    throw new RuntimeException('Zona waktu tidak valid.');
                }
            }
            $sets[] = $key . ' = :' . $key;
            $params[':' . $key] = $value;
        }
        if (!$sets) {
            return;
        }
        $sets[] = 'updated_at = :updated_at';
        $params[':updated_at'] = date('Y-m-d H:i:s');
        Db::affect('UPDATE businesses SET ' . implode(', ', $sets) . ' WHERE id = :id', $params);
        if (Tenant::id() === $businessId) {
            Tenant::setById($businessId);
        }
    }

    public static function slugify(string $text): string
    {
        $text = strtolower(trim($text));
        $text = preg_replace('/[^a-z0-9]+/', '-', $text) ?? '';
        return trim($text, '-');
    }

    public static function uniqueSlug(string $slug): string
    {
        $base = self::slugify($slug);
        if ($base === '') {
            $base = 'bisnis';
        }
        $candidate = $base;
        $i = 2;
        while (Db::find('SELECT id FROM businesses WHERE slug = :slug', [':slug' => $candidate])) {
            $candidate = $base . '-' . $i++;
        }
        return $candidate;
    }

    public static function stats(int $businessId): array
    {
        return [
            'bookings' => Db::count('SELECT COUNT(*) FROM bookings WHERE business_id = :id', [':id' => $businessId]),
            'services' => Db::count('SELECT COUNT(*) FROM services WHERE business_id = :id', [':id' => $businessId]),
            'pages' => Db::count('SELECT COUNT(*) FROM template_content WHERE business_id = :id', [':id' => $businessId]),
            'users' => Db::count('SELECT COUNT(*) FROM users WHERE business_id = :id', [':id' => $businessId]),
        ];
    }

    public static function trialDaysLeft(array $business): int
    {
        $end = strtotime((string)($business['trial_ends_at'] ?? ''));
        if ($end === false) {
            return 0;
        }
        return max(0, (int)ceil(($end - time()) / 86400));
    }

    public static function isTrialExpired(array $business): bool
    {
        return ($business['plan'] ?? '') === 'trial' && self::trialDaysLeft($business) <= 0;
    }
}
