-- schema.sql — database booking multi-bisnis (SQLite)
-- Jalankan: sqlite3 database/bookings.sqlite < schema.sql
--
-- Catatan: aplikasi juga menjalankan migrasi otomatis (src/Saas.php) saat
-- pertama kali diakses. File ini berguna untuk instalasi baru dari nol.

PRAGMA foreign_keys = ON;
PRAGMA journal_mode = WAL;

-- =====================================================================
-- SaaS: metadata, bisnis (tenant), dan pengguna
-- =====================================================================

CREATE TABLE IF NOT EXISTS app_meta (
    key   TEXT PRIMARY KEY,
    value TEXT NOT NULL DEFAULT ''
);

CREATE TABLE IF NOT EXISTS businesses (
    id                  INTEGER PRIMARY KEY AUTOINCREMENT,
    name                TEXT NOT NULL,
    slug                TEXT NOT NULL UNIQUE,
    owner_name          TEXT NOT NULL DEFAULT '',
    owner_email         TEXT NOT NULL DEFAULT '',
    phone               TEXT NOT NULL DEFAULT '',
    plan                TEXT NOT NULL DEFAULT 'trial',
    status              TEXT NOT NULL DEFAULT 'active',
    trial_ends_at       TEXT NOT NULL DEFAULT '',
    timezone            TEXT NOT NULL DEFAULT 'Asia/Jakarta',
    currency            TEXT NOT NULL DEFAULT 'IDR',
    slot_interval       INTEGER NOT NULL DEFAULT 30,
    opening_time        TEXT NOT NULL DEFAULT '09:00',
    closing_time        TEXT NOT NULL DEFAULT '17:00',
    working_days        TEXT NOT NULL DEFAULT '1,2,3,4,5,6',
    min_notice_minutes  INTEGER NOT NULL DEFAULT 60,
    max_days_ahead      INTEGER NOT NULL DEFAULT 60,
    google_calendar_id  TEXT NOT NULL DEFAULT 'primary',
    created_at          TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS users (
    id            INTEGER PRIMARY KEY AUTOINCREMENT,
    business_id   INTEGER NOT NULL,
    name          TEXT NOT NULL,
    email         TEXT NOT NULL UNIQUE,
    password_hash TEXT NOT NULL,
    role          TEXT NOT NULL DEFAULT 'owner',
    is_active     INTEGER NOT NULL DEFAULT 1,
    last_login_at TEXT NOT NULL DEFAULT '',
    created_at    TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_users_business ON users(business_id);

-- Admin platform (master): tidak terikat pada satu bisnis.
CREATE TABLE IF NOT EXISTS platform_admins (
    id            INTEGER PRIMARY KEY AUTOINCREMENT,
    name          TEXT NOT NULL,
    email         TEXT NOT NULL UNIQUE,
    password_hash TEXT NOT NULL,
    role          TEXT NOT NULL DEFAULT 'superadmin',
    is_active     INTEGER NOT NULL DEFAULT 1,
    last_login_at TEXT NOT NULL DEFAULT '',
    created_at    TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- =====================================================================
-- Booking: layanan dan janji temu (per bisnis)
-- =====================================================================

CREATE TABLE IF NOT EXISTS services (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    business_id INTEGER NOT NULL,
    name        TEXT NOT NULL,
    duration    INTEGER NOT NULL,            -- menit
    price       INTEGER NOT NULL DEFAULT 0,  -- dalam mata uang bisnis
    is_active   INTEGER NOT NULL DEFAULT 1,
    sort_order  INTEGER NOT NULL DEFAULT 0,
    created_at  TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (business_id, name),
    FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS bookings (
    id                   INTEGER PRIMARY KEY AUTOINCREMENT,
    business_id          INTEGER NOT NULL,
    service_id           INTEGER NOT NULL,
    service_name         TEXT NOT NULL,
    customer_name        TEXT NOT NULL,
    customer_email       TEXT NOT NULL,
    customer_phone       TEXT NOT NULL,
    notes                TEXT DEFAULT '',
    start_at             TEXT NOT NULL,   -- ISO8601 dengan zona waktu
    end_at               TEXT NOT NULL,
    date                 TEXT NOT NULL,   -- YYYY-MM-DD (zona setempat)
    time                 TEXT NOT NULL,   -- HH:II
    status               TEXT NOT NULL DEFAULT 'confirmed', -- confirmed, cancelled, completed
    google_event_id      TEXT,
    google_admin_link    TEXT,
    google_customer_link TEXT,
    created_at           TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_bookings_business_date ON bookings(business_id, date);
CREATE INDEX IF NOT EXISTS idx_bookings_business_status ON bookings(business_id, status);
CREATE INDEX IF NOT EXISTS idx_bookings_business_created ON bookings(business_id, created_at);
CREATE INDEX IF NOT EXISTS idx_services_business ON services(business_id);

-- =====================================================================
-- CMS: pengaturan situs, halaman, blok konten, media, dan blog (per bisnis)
-- =====================================================================

CREATE TABLE IF NOT EXISTS settings (
    business_id INTEGER NOT NULL,
    key         TEXT NOT NULL,
    value       TEXT NOT NULL DEFAULT '',
    PRIMARY KEY (business_id, key),
    FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS pages (
    id               INTEGER PRIMARY KEY AUTOINCREMENT,
    business_id      INTEGER NOT NULL,
    title            TEXT NOT NULL,
    slug             TEXT NOT NULL,
    excerpt          TEXT NOT NULL DEFAULT '',
    content          TEXT NOT NULL DEFAULT '',
    template         TEXT NOT NULL DEFAULT 'default',
    status           TEXT NOT NULL DEFAULT 'draft',
    is_home          INTEGER NOT NULL DEFAULT 0,
    meta_title       TEXT NOT NULL DEFAULT '',
    meta_description TEXT NOT NULL DEFAULT '',
    og_image         TEXT NOT NULL DEFAULT '',
    sort_order       INTEGER NOT NULL DEFAULT 0,
    created_at       TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (business_id, slug),
    FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS blocks (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    business_id INTEGER NOT NULL,
    page_id     INTEGER NOT NULL,
    type        TEXT NOT NULL,
    content     TEXT NOT NULL DEFAULT '{}',
    sort_order  INTEGER NOT NULL DEFAULT 0,
    is_active   INTEGER NOT NULL DEFAULT 1,
    created_at  TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
    FOREIGN KEY (page_id) REFERENCES pages(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS media (
    id            INTEGER PRIMARY KEY AUTOINCREMENT,
    business_id   INTEGER NOT NULL,
    filename      TEXT NOT NULL,
    original_name TEXT NOT NULL,
    mime          TEXT NOT NULL,
    size          INTEGER NOT NULL DEFAULT 0,
    alt           TEXT NOT NULL DEFAULT '',
    created_at    TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS posts (
    id               INTEGER PRIMARY KEY AUTOINCREMENT,
    business_id      INTEGER NOT NULL,
    title            TEXT NOT NULL,
    slug             TEXT NOT NULL,
    excerpt          TEXT NOT NULL DEFAULT '',
    content          TEXT NOT NULL DEFAULT '',
    cover            TEXT NOT NULL DEFAULT '',
    category         TEXT NOT NULL DEFAULT '',
    tags             TEXT NOT NULL DEFAULT '',
    status           TEXT NOT NULL DEFAULT 'draft',
    published_at     TEXT NOT NULL DEFAULT '',
    meta_title       TEXT NOT NULL DEFAULT '',
    meta_description TEXT NOT NULL DEFAULT '',
    og_image         TEXT NOT NULL DEFAULT '',
    created_at       TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (business_id, slug),
    FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_pages_business ON pages(business_id);
CREATE INDEX IF NOT EXISTS idx_blocks_business_page ON blocks(business_id, page_id);
CREATE INDEX IF NOT EXISTS idx_media_business ON media(business_id);
CREATE INDEX IF NOT EXISTS idx_posts_business_status ON posts(business_id, status, published_at);

CREATE UNIQUE INDEX IF NOT EXISTS uniq_services_business_name ON services(business_id, name);
CREATE UNIQUE INDEX IF NOT EXISTS uniq_pages_business_slug ON pages(business_id, slug);
CREATE UNIQUE INDEX IF NOT EXISTS uniq_posts_business_slug ON posts(business_id, slug);

INSERT INTO app_meta (key, value) VALUES ('schema_version', '5')
    ON CONFLICT(key) DO UPDATE SET value = excluded.value;
