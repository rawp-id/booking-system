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

-- Log aktivitas master, bisnis, dan sistem.
CREATE TABLE IF NOT EXISTS activity_logs (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    business_id INTEGER,
    actor_type  TEXT NOT NULL DEFAULT 'system',
    actor_id    INTEGER NOT NULL DEFAULT 0,
    actor_name  TEXT NOT NULL DEFAULT '',
    action      TEXT NOT NULL,
    target_type TEXT NOT NULL DEFAULT '',
    target_id   INTEGER NOT NULL DEFAULT 0,
    description TEXT NOT NULL DEFAULT '',
    ip          TEXT NOT NULL DEFAULT '',
    created_at  TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_activity_created ON activity_logs(created_at);
CREATE INDEX IF NOT EXISTS idx_activity_business ON activity_logs(business_id);
CREATE INDEX IF NOT EXISTS idx_activity_action ON activity_logs(action);

-- =====================================================================
-- Booking: layanan dan janji temu (per bisnis)
-- =====================================================================

CREATE TABLE IF NOT EXISTS services (
    id               INTEGER PRIMARY KEY AUTOINCREMENT,
    business_id      INTEGER NOT NULL,
    name             TEXT NOT NULL,
    description      TEXT NOT NULL DEFAULT '',
    duration         INTEGER NOT NULL,            -- menit
    price            INTEGER NOT NULL DEFAULT 0,  -- dalam mata uang bisnis
    meeting_mode     TEXT NOT NULL DEFAULT '',    -- '', online, offline
    meeting_location TEXT NOT NULL DEFAULT '',
    availability_days TEXT NOT NULL DEFAULT '',   -- 1..7 dipisah koma; kosong = ikut bisnis
    opening_time     TEXT NOT NULL DEFAULT '',    -- kosong = ikut bisnis
    closing_time     TEXT NOT NULL DEFAULT '',    -- kosong = ikut bisnis
    slot_interval    INTEGER NOT NULL DEFAULT 0,  -- 0 = ikut bisnis
    is_active        INTEGER NOT NULL DEFAULT 1,
    sort_order       INTEGER NOT NULL DEFAULT 0,
    created_at       TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (business_id, name),
    FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE
);

-- Layanan di dalam satu tipe booking (book). Satu book bisa punya
-- satu atau beberapa layanan dengan durasi masing-masing.
CREATE TABLE IF NOT EXISTS booking_services (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    business_id INTEGER NOT NULL,
    service_id  INTEGER NOT NULL,            -- tipe booking (book)
    name        TEXT NOT NULL,
    description TEXT NOT NULL DEFAULT '',
    duration    INTEGER NOT NULL,            -- menit
    price       INTEGER NOT NULL DEFAULT 0,
    is_active   INTEGER NOT NULL DEFAULT 1,
    sort_order  INTEGER NOT NULL DEFAULT 0,
    created_at  TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE
);

-- Pertanyaan tambahan pada formulir booking (per bisnis / tipe booking).
CREATE TABLE IF NOT EXISTS booking_fields (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    business_id INTEGER NOT NULL,
    service_id  INTEGER NOT NULL DEFAULT 0,   -- 0 = semua tipe booking
    label       TEXT NOT NULL,
    field_key   TEXT NOT NULL,
    type        TEXT NOT NULL DEFAULT 'text', -- text, textarea, email, tel, number, select, checkbox
    placeholder TEXT NOT NULL DEFAULT '',
    options     TEXT NOT NULL DEFAULT '',     -- satu opsi per baris untuk select
    required    INTEGER NOT NULL DEFAULT 0,
    is_active   INTEGER NOT NULL DEFAULT 1,
    sort_order  INTEGER NOT NULL DEFAULT 0,
    created_at  TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS bookings (
    id                   INTEGER PRIMARY KEY AUTOINCREMENT,
    business_id          INTEGER NOT NULL,
    service_id           INTEGER NOT NULL,
    service_name         TEXT NOT NULL,
    booking_service_id   INTEGER NOT NULL DEFAULT 0,
    booking_service_name TEXT NOT NULL DEFAULT '',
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
    meet_link            TEXT NOT NULL DEFAULT '',
    meeting_mode         TEXT NOT NULL DEFAULT '',
    form_data            TEXT NOT NULL DEFAULT '',
    created_at           TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_bookings_business_date ON bookings(business_id, date);
CREATE INDEX IF NOT EXISTS idx_bookings_business_status ON bookings(business_id, status);
CREATE INDEX IF NOT EXISTS idx_bookings_business_created ON bookings(business_id, created_at);
CREATE INDEX IF NOT EXISTS idx_services_business ON services(business_id);
CREATE INDEX IF NOT EXISTS idx_booking_fields_business ON booking_fields(business_id);
CREATE INDEX IF NOT EXISTS idx_booking_fields_service ON booking_fields(business_id, service_id);
CREATE INDEX IF NOT EXISTS idx_booking_services_book ON booking_services(business_id, service_id);

-- =====================================================================
-- CMS: pengaturan situs, halaman, blok konten, dan media (per bisnis)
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

CREATE TABLE IF NOT EXISTS template_content (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    business_id INTEGER NOT NULL,
    template_id TEXT NOT NULL,
    content     TEXT NOT NULL DEFAULT '{}',
    updated_at  TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (business_id, template_id),
    FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE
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

CREATE TABLE IF NOT EXISTS forms (
    id              INTEGER PRIMARY KEY AUTOINCREMENT,
    business_id     INTEGER NOT NULL,
    form_key        TEXT NOT NULL,
    name            TEXT NOT NULL,
    headline        TEXT NOT NULL DEFAULT '',
    description     TEXT NOT NULL DEFAULT '',
    submit_label    TEXT NOT NULL DEFAULT 'Kirim',
    success_message TEXT NOT NULL DEFAULT 'Terima kasih, pesan Anda sudah kami terima.',
    notify_email    TEXT NOT NULL DEFAULT '',
    is_active       INTEGER NOT NULL DEFAULT 1,
    created_at      TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (business_id, form_key),
    FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS form_fields (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    business_id INTEGER NOT NULL,
    form_id     INTEGER NOT NULL,
    field_key   TEXT NOT NULL,
    type        TEXT NOT NULL DEFAULT 'text',
    label       TEXT NOT NULL,
    placeholder TEXT NOT NULL DEFAULT '',
    help_text   TEXT NOT NULL DEFAULT '',
    options     TEXT NOT NULL DEFAULT '',
    required    INTEGER NOT NULL DEFAULT 0,
    width       TEXT NOT NULL DEFAULT 'full',
    sort_order  INTEGER NOT NULL DEFAULT 0,
    is_active   INTEGER NOT NULL DEFAULT 1,
    created_at  TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (form_id, field_key),
    FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
    FOREIGN KEY (form_id) REFERENCES forms(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS form_submissions (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    business_id INTEGER NOT NULL,
    form_id     INTEGER NOT NULL,
    data        TEXT NOT NULL DEFAULT '{}',
    page_url    TEXT NOT NULL DEFAULT '',
    ip          TEXT NOT NULL DEFAULT '',
    user_agent  TEXT NOT NULL DEFAULT '',
    status      TEXT NOT NULL DEFAULT 'new',
    created_at  TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
    FOREIGN KEY (form_id) REFERENCES forms(id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_pages_business ON pages(business_id);
CREATE INDEX IF NOT EXISTS idx_blocks_business_page ON blocks(business_id, page_id);
CREATE INDEX IF NOT EXISTS idx_media_business ON media(business_id);
CREATE INDEX IF NOT EXISTS idx_template_content_business ON template_content(business_id);
CREATE INDEX IF NOT EXISTS idx_forms_business ON forms(business_id);
CREATE INDEX IF NOT EXISTS idx_form_fields_form ON form_fields(form_id, sort_order);
CREATE INDEX IF NOT EXISTS idx_form_submissions_form ON form_submissions(form_id, status, created_at);
CREATE INDEX IF NOT EXISTS idx_form_submissions_business ON form_submissions(business_id);

CREATE UNIQUE INDEX IF NOT EXISTS uniq_services_business_name ON services(business_id, name);
CREATE UNIQUE INDEX IF NOT EXISTS uniq_pages_business_slug ON pages(business_id, slug);
CREATE UNIQUE INDEX IF NOT EXISTS uniq_forms_business_key ON forms(business_id, form_key);
CREATE UNIQUE INDEX IF NOT EXISTS uniq_form_fields_key ON form_fields(form_id, field_key);

INSERT INTO app_meta (key, value) VALUES ('schema_version', '13')
    ON CONFLICT(key) DO UPDATE SET value = excluded.value;
