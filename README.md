# CMS + Booking Appointment

Aplikasi **CMS + booking** dalam PHP murni (tanpa Composer/framework) dengan database **SQLite**. Situs publik dikelola penuh dari admin: halaman, blok konten (page builder), media, dan pengaturan situs. Booking janji temu tetap menjadi modul inti dengan integrasi **Google Calendar**.

## Fitur utama

### CMS
- **Halaman dinamis** dengan slug, status draf/terbit, template, dan satu halaman beranda.
- **Page builder berbasis blok**: hero, teks bebas, fitur, gambar + teks, statistik, testimoni, FAQ, galeri, CTA, ajakan booking, kontak, logo klien, dan HTML bebas.
- **Media library**: unggah gambar (JPG/PNG/WEBP/GIF, maks. 5 MB), teks alternatif, salin URL, dan hapus.
- **Pengaturan situs**: nama, tagline, logo, favicon, warna utama, kontak, sosial media, label CTA booking, footer, dan SEO default.
- **Situs publik** yang dirender dari database, lengkap dengan navigasi otomatis, meta/OG tags, dan layout responsif.

### Booking
- Halaman booking ala Cal.com dengan pemilihan layanan, tanggal, dan slot waktu.
- Cek bentrok lokal + **Google Calendar free/busy**.
- Event otomatis dibuat di Google Calendar dan undangan dikirim ke pelanggan.
- Login Google untuk pelanggan (opsional) atau isi formulir manual.
- Admin dapat melihat dan membatalkan booking.

## Struktur project

```
.
├── .env                  # konfigurasi lokal (jangan di-commit)
├── .env.example          # template konfigurasi
├── .htaccess             # rewrite + blokir folder sensitif (Apache)
├── router.php            # router untuk PHP built-in server
├── index.php             # entry point root -> front controller CMS
├── schema.sql            # skema database SQLite (booking + CMS)
├── config/
│   └── env.php           # loader .env + helper env()
├── src/
│   ├── helpers.php       # helper h() dll.
│   ├── Db.php            # PDO SQLite wrapper
│   ├── Auth.php          # login admin (sesi)
│   ├── Booking.php       # logika bisnis booking & jadwal
│   ├── Calendar.php      # klien Google Calendar OAuth
│   ├── Cms.php           # data CMS: halaman, blok, pengaturan, media
│   └── Blocks.php        # skema & render blok page builder
├── public/
│   ├── index.php         # front controller situs publik (CMS)
│   ├── _header.php       # layout header situs publik
│   ├── _footer.php       # layout footer situs publik
│   ├── booking.php       # halaman booking pelanggan
│   ├── assets/site.css   # style situs publik
│   ├── uploads/          # media upload (diblokir dari eksekusi PHP)
│   └── .htaccess
├── admin/
│   ├── _init.php         # bootstrap admin + require login
│   ├── _header.php       # layout admin (sidebar + media picker)
│   ├── _footer.php
│   ├── login.php
│   ├── logout.php
│   ├── index.php         # dashboard (booking + konten)
│   ├── bookings.php      # kelola booking
│   ├── services.php      # kelola layanan
│   ├── calendar.php      # koneksi Google Calendar
│   ├── pages.php         # daftar halaman CMS
│   ├── page-edit.php     # editor halaman + page builder
│   ├── media.php         # media library
│   └── settings.php      # pengaturan situs
├── database/
│   └── bookings.sqlite
└── storage/              # token Google Calendar admin
```

## Instalasi

1. Salin konfigurasi:
   ```bash
   cp .env.example .env
   ```
2. Sesuaikan `.env`:
   - `DB_DATABASE` — path absolut ke `database/bookings.sqlite`.
   - `ADMIN_USER` / `ADMIN_PASS_HASH`.
   - Google OAuth (opsional, lihat bagian di bawah).
   - Jam operasional, interval slot, dan hari kerja.
3. Buat database:
   ```bash
   sqlite3 database/bookings.sqlite < schema.sql
   ```
   > Tabel CMS (`settings`, `pages`, `blocks`, `media`) juga dibuat otomatis saat situs pertama kali diakses jika belum ada. Data contoh (beranda, tentang, layanan, kontak) di-seed otomatis pada instalasi baru.
4. Jalankan server development:
   ```bash
   php -S 127.0.0.1:8080 router.php
   ```
   Buka:
   - Situs publik: `http://127.0.0.1:8080/`
   - Booking: `http://127.0.0.1:8080/booking`
   - Admin: `http://127.0.0.1:8080/admin/login.php`

   > `router.php` bersifat opsional. `php -S 127.0.0.1:8080` tanpa router juga berjalan karena front controller membaca rute langsung dari URL. Gunakan `router.php` bila ingin file sensitif (`config/`, `src/`, `database/`, `storage/`, `.env`) otomatis diblokir saat memakai built-in server.

   > Untuk Apache, arahkan DocumentRoot ke root project (bukan `public/`) agar `/admin` dan rute CMS berjalan. File `.htaccess` sudah menangani rewrite. Alternatif lain: DocumentRoot ke `public/` dan gunakan `public/.htaccess`, tetapi folder `admin/` harus dipindahkan ke dalam `public/`.

## Login admin (default)

- Username: `admin`
- Password: `admin123`

**Ubah password segera di production.** Generate hash baru dan simpan di `ADMIN_PASS_HASH`:
```bash
php -r 'echo password_hash("password-baru", PASSWORD_DEFAULT), PHP_EOL;'
```

## Rute publik

| URL | Keterangan |
| --- | --- |
| `/` | Beranda (halaman yang ditandai `is_home`) |
| `/{slug}` | Halaman CMS (contoh `/tentang`, `/layanan`, `/kontak`) |
| `/booking` | Halaman booking pelanggan |
| `/admin/login.php` | Login admin |

Slug halaman diatur di editor halaman. Halaman non-beranda otomatis muncul di navigasi sesuai **urutan navigasi**.

## Mengelola konten

### Halaman & page builder
1. Buka **Admin → Halaman → + Halaman baru**.
2. Isi judul, slug, status, template, dan (opsional) ringkasan serta SEO.
3. Simpan halaman, lalu tambahkan blok dari panel **Blok konten**.
4. Setiap blok punya tombol simpan, naik/turun, dan hapus. Centang **Tampilkan blok ini** untuk mengaktifkan.
5. Blok **HTML bebas** tersedia jika butuh kontrol penuh; tag `<script>` dan `<style>` otomatis dibersihkan.

### Media
- **Admin → Media** untuk mengunggah gambar.
- Di editor halaman, tombol **Pilih** membuka media picker.
- URL media bisa disalin dari Media Library.

### Pengaturan situs
- **Admin → Pengaturan** untuk identitas, kontak, sosial, CTA booking, footer, dan SEO.
- Warna utama memengaruhi tombol dan aksen situs publik.
- `booking_url` menentukan tujuan tombol booking. Gunakan `booking` untuk halaman bawaan.

## Google Calendar

1. Buat project di [Google Cloud Console](https://console.cloud.google.com/), aktifkan **Google Calendar API**.
2. Buat OAuth Client ID (tipe Web Application).
3. Daftarkan redirect URI:
   - Admin: sesuai `GOOGLE_REDIRECT_URI` (contoh `http://127.0.0.1:8080/admin/calendar.php`).
   - Pelanggan: sesuai `GOOGLE_CLIENT_REDIRECT_URI` (contoh `http://127.0.0.1:8080/booking.php`).
4. Isi `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, dan redirect URI di `.env`.
5. Buka **Admin → Kalender → Hubungkan Google Calendar**, lalu berikan izin.
6. Token admin disimpan di `GOOGLE_ADMIN_TOKEN_FILE` (sebaiknya di luar web root).

Fitur yang terhubung:
- Cek ketersediaan slot otomatis dari event padat di kalender admin.
- Setiap booking sukses membuat event di kalender admin.
- Pelanggan ditambahkan sebagai attendee dan menerima undangan Google Calendar.

## Persyaratan server

- PHP 8.1+ (disarankan 8.2+)
- Ekstensi: `pdo_sqlite`, `openssl`, `curl`, `mbstring`, `sqlite3`, `fileinfo`

## Catatan keamanan

- Jangan commit `.env` (berisi secret) ke repositori publik.
- Token Google disimpan sebagai file; pastikan folder `storage/` tidak dapat diakses dari browser.
- Folder `public/uploads/` memblokir eksekusi PHP, tetapi tetap gunakan HTTPS di production.
- Untuk production, letakkan `config/`, `src/`, `database/`, dan `storage/` di luar document root atau pastikan `.htaccess` aktif.
- Konten HTML hanya bisa diedit admin. Sanitasi ringan menghapus `<script>`, `<style>`, dan atribut event handler, tetapi tetap hati-hati saat menempel HTML dari sumber eksternal.
