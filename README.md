# CMS + Booking Appointment

Aplikasi **CMS + booking** dalam PHP murni (tanpa Composer/framework) dengan database **SQLite**. Situs publik dikelola penuh dari admin: halaman, blok konten (page builder), blog, media, dan pengaturan situs. Booking janji temu tetap menjadi modul inti dengan integrasi **Google Calendar**.

## Fitur utama

### CMS
- **Halaman dinamis** dengan slug, status draf/terbit, template, dan satu halaman beranda.
- **Page builder berbasis blok**: hero, teks bebas, fitur, gambar + teks, statistik, testimoni, FAQ, galeri, CTA, ajakan booking, kontak, logo klien, postingan terbaru, dan HTML bebas.
- **Blog**: postingan dengan editor teks/HTML, gambar sampul, ringkasan, kategori, tag, status draf/terbit, tanggal terbit, dan SEO per postingan.
- **Media library**: unggah gambar (JPG/PNG/WEBP/GIF, maks. 5 MB), teks alternatif, salin URL, dan hapus.
- **Pengaturan situs**: nama, tagline, logo, favicon, warna utama, kontak, sosial media, label CTA booking, footer, blog, tema aktif, dan SEO default.
- **Situs publik** yang dirender dari database, lengkap dengan navigasi otomatis, meta/OG tags, dan layout responsif.

### Untuk developer
- **JSON API read-only** (`/api/...`) untuk landing page yang dibangun dengan framework apa pun.
- **Export statis** (`bin/export.php`) ke folder `dist/`: HTML semua halaman + blog, aset, tema aktif, dan snapshot JSON.
- **Tema kustom** di `theme/<nama>/page.php`, termasuk pola `index.html` mandiri dengan CSS/JS inline, bebas memakai framework frontend apa pun.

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
│   ├── Cms.php           # data CMS: halaman, blok, blog, pengaturan, media, tema
│   ├── Blocks.php        # skema & render blok page builder
│   └── Api.php           # payload JSON publik (dipakai API & export statis)
├── public/
│   ├── index.php         # front controller situs publik (CMS + blog + API)
│   ├── _view.php         # render halaman/blog (dipakai web & exporter)
│   ├── api.php           # endpoint JSON API publik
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
│   ├── posts.php         # daftar postingan blog
│   ├── post-edit.php     # editor postingan blog
│   ├── media.php         # media library
│   └── settings.php      # pengaturan situs
├── bin/
│   ├── export.php        # exporter situs statis ke dist/
│   └── api-snapshot.php  # snapshot JSON untuk build tema (tanpa server)
├── theme/
│   ├── README.md         # panduan membuat tema
│   ├── example/          # tema contoh (page.php + blog + aset)
│   ├── landing/          # contoh landing index.html mandiri
│   └── landing-astro/    # contoh landing yang dibangun dengan Astro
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
   > Tabel CMS (`settings`, `pages`, `blocks`, `media`, `posts`) juga dibuat otomatis saat situs pertama kali diakses jika belum ada. Data contoh (beranda, tentang, layanan, kontak, dan satu postingan blog) di-seed otomatis pada instalasi baru. Migrasi berbasis `schema_version` berjalan otomatis saat kode diperbarui.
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
| `/blog` | Daftar postingan blog (pagination) |
| `/blog/page/{n}` | Halaman blog ke-n |
| `/blog/{slug}` | Detail postingan |
| `/api/...` | JSON API read-only (lihat bagian JSON API) |
| `/booking` | Halaman booking pelanggan |
| `/admin/login.php` | Login admin |

Slug halaman diatur di editor halaman. Halaman non-beranda otomatis muncul di navigasi sesuai **urutan navigasi**. Menu blog muncul otomatis di navigasi setelah ada minimal satu postingan terbit.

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

### Blog
1. Buka **Admin → Blog → + Postingan baru**.
2. Isi judul, slug (otomatis dari judul), ringkasan, gambar sampul, dan isi artikel dalam HTML.
3. Atur status **Terbit/Draf**, tanggal terbit, kategori, tag, dan SEO.
4. Postingan terbit otomatis muncul di `/blog`, navigasi situs, dan bisa ditampilkan di landing lewat blok **Postingan terbaru**.

Isi artikel mendukung HTML (`<p>`, `<h2>`, `<ul>`, `<blockquote>`, `<img>`, dsb.). Tag `<script>` dan `<style>` dibersihkan otomatis. Blog tidak memakai page builder; tujuannya agar penulisan artikel tetap sederhana.

### JSON API

API read-only untuk landing page yang dibangun dengan framework apa pun:

| Endpoint | Keterangan |
| --- | --- |
| `GET /api` | Daftar endpoint |
| `GET /api/settings` | Pengaturan situs publik |
| `GET /api/nav` | Item navigasi |
| `GET /api/pages` | Daftar halaman terbit |
| `GET /api/pages/{slug}` | Detail halaman + blok + `content_html` |
| `GET /api/posts?page=1&per_page=10&category=` | Daftar postingan (pagination) |
| `GET /api/posts/{slug}` | Detail postingan + `content_html` |
| `GET /api/categories` | Kategori postingan |
| `GET /api/blocks/types` | Skema tipe blok |

Semua respons berformat JSON dan mengirim header `Access-Control-Allow-Origin: *`, sehingga bisa dipanggil dari domain lain. Setiap endpoint juga menerima akhiran `.json` (mis. `/api/posts.json`) agar kode yang sama bisa memakai snapshot hasil export statis.

Contoh:
```js
const res = await fetch('https://domain-anda/api/posts?per_page=6');
const { data, meta } = await res.json();
```

### Export statis

Hasilkan situs statis (HTML + aset + JSON) ke folder `dist/`:

```bash
php bin/export.php --out=dist --clean
```

Opsi:
- `--out=DIR` — folder output (default `dist`).
- `--clean` — hapus isi folder output lebih dulu.
- `--booking-url=URL` — tujuan halaman booking di situs statis.

Yang dihasilkan:
- `index.html` dan `/{slug}/index.html` untuk semua halaman terbit.
- `blog/index.html`, `blog/page/{n}/index.html`, dan `blog/{slug}/index.html`.
- `api/*.json` — snapshot JSON (settings, nav, pages, posts, kategori, detail per slug).

> Di situs statis, snapshot memakai akhiran `.json` (mis. `/api/posts.json`, `/api/posts/{slug}.json`). Endpoint dinamis menerima akhiran yang sama, jadi landing bisa mencoba snapshot lebih dulu tanpa error di server PHP.

- `assets/`, `uploads/`, dan aset tema aktif.
- `404.html` dan `.nojekyll`.

Booking tidak bisa berjalan statis. Exporter membuat `booking/index.html` yang mengalihkan ke URL booking live. Atur lewat **Pengaturan → URL booking untuk situs statis** atau opsi `--booking-url`.

Contoh deploy:
```bash
php bin/export.php --out=dist --clean --booking-url=https://app.contoh.com/booking
# unggah isi dist/ ke Netlify, Vercel, Cloudflare Pages, GitHub Pages, dsb.
```

> Setelah konten berubah, jalankan ulang export. Untuk deploy otomatis, panggil exporter dari CI setelah database diperbarui.

### Tema kustom

Landing page bisa ditulis sendiri tanpa menyentuh inti CMS:

1. Buat folder `theme/nama-tema/`.
2. Tambahkan `page.php` (wajib) — boleh memuat CSS/JS hasil build React, Vue, Astro, Svelte, Tailwind, dsb.
3. Opsional: `blog-index.php` dan `blog-post.php` untuk tampilan blog.
4. Opsional: aset di `theme/nama-tema/assets/`, dipanggil lewat `/theme/nama-tema/assets/...`.
5. Pilih tema di **Admin → Pengaturan → Tema & situs statis**.

Jika `page.php` tidak ada atau tema tidak valid, situs kembali ke tampilan bawaan CMS. Tema contoh tersedia di `theme/example/`; contoh landing mandiri ada di `theme/landing/` (`index.html` dengan CSS/JS inline + `page.php`). Panduan variabel dan helper ada di `theme/README.md`.

### Landing dengan Astro

`theme/landing-astro/` adalah contoh landing yang dibangun dengan Astro. Sumber dan perintah build ada di dalamnya:

```bash
cd theme/landing-astro/astro
npm install
npm run build
```

Build tidak memerlukan server CMS yang hidup: `npm run snapshot` menulis snapshot JSON dari database lewat CLI (`bin/api-snapshot.php`), lalu Astro merendernya. Jika ingin memakai CMS lewat HTTP, set `CMS_BASE_URL=http://127.0.0.1:8080`.

Build menghasilkan satu `theme/landing-astro/index.html` (CSS/JS inline). Karena konten diambil saat build, jalankan ulang build setelah mengubah konten lewat admin. Panduan lengkap ada di `theme/landing-astro/README.md`.

### Performa

- Beranda yang punya `theme/<aktif>/index.html` disajikan langsung sebagai file statis, dengan `ETag` dan `Cache-Control`, sehingga tidak melewati render blok CMS.
- Permintaan dengan `If-None-Match` yang cocok dibalas `304` tanpa body.
- SQLite memakai `journal_mode=WAL`, `synchronous=NORMAL`, `busy_timeout`, dan `temp_store=MEMORY`.
- Apache mengaktifkan kompresi teks dan cache aset statis lewat `.htaccess`; aset tetap boleh direvalidasi karena nama file tidak ber-hash.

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
