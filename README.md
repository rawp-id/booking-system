# CMS + Booking SaaS

Aplikasi **booking SaaS multi-bisnis** dalam PHP murni (tanpa Composer/framework) dengan database **SQLite**. Satu instalasi melayani banyak bisnis; setiap bisnis punya situs publik, halaman booking, layanan, jadwal, pengguna, dan koneksi Google Calendar sendiri. Situs publik dikelola penuh dari admin: halaman, blok konten (page builder), blog, media, dan pengaturan situs.

## Fitur utama

### SaaS multi-bisnis
- **Pendaftaran oleh admin**: bisnis baru dibuat dari panel master (`/master/business-new.php`) dan langsung mendapat sub-situs `/b/{slug}`, akun pemilik, layanan awal, dan halaman contoh. Pendaftaran mandiri tidak dibuka.
- **Isolasi data per bisnis** pada layanan, booking, halaman, blok, media, postingan, pengaturan, dan token Google Calendar.
- **Paket langganan** `trial`, `starter`, `pro`, `business` dengan kuota booking dan jumlah pengguna; halaman `/admin/billing.php` untuk melihat pemakaian dan mengganti paket.
- **Login pemilik** berbasis tabel `users` (email atau username). Satu email hanya boleh terdaftar sekali.
- **Panel admin platform (master)** di `/master/`: dashboard lintas bisnis, booking global, pembayaran langganan manual, laporan & ekspor CSV, log aktivitas, pengaturan platform (nama/tagline/email dukungan, masa trial), pengelolaan bisnis/pengguna/admin, serta impersonasi pemilik.

### CMS
- **Halaman dinamis** dengan slug, status draf/terbit, template, dan satu halaman beranda.
- **Page builder berbasis blok**: hero, teks bebas, fitur, gambar + teks, statistik, testimoni, FAQ, galeri, CTA, ajakan booking, kontak, logo klien, postingan terbaru, dan HTML bebas.
- **Blog**: postingan dengan editor teks/HTML, gambar sampul, ringkasan, kategori, tag, status draf/terbit, tanggal terbit, dan SEO per postingan.
- **Media library**: unggah gambar (JPG/PNG/WEBP/GIF, maks. 5 MB), teks alternatif, salin URL, dan hapus.
- **Pengaturan situs**: nama, tagline, logo, favicon, warna utama, kontak, sosial media, label CTA booking, footer, blog, tema aktif, dan SEO default.
- **Situs publik** yang dirender dari database, lengkap dengan navigasi otomatis, meta/OG tags, dan layout responsif.

### Untuk developer
- **JSON API read-only** (`/b/{slug}/api/...`) untuk landing page yang dibangun dengan framework apa pun.
- **Export statis** (`bin/export.php`) ke folder `dist/`: HTML semua halaman + blog, aset, tema aktif, dan snapshot JSON.
- **Tema kustom** di `theme/<nama>/page.php`, termasuk pola `index.html` mandiri dengan CSS/JS inline, bebas memakai framework frontend apa pun.

### Booking
- **Multi tipe booking per bisnis** (book): setiap tipe punya deskripsi, mode pertemuan (online/offline), dan formulir sendiri. Di dalam satu tipe bisa ada **satu atau beberapa layanan** dengan durasi masing-masing. Alur pelanggan: pilih tipe booking → pilih layanan (otomatis jika hanya satu) → isi formulir → jadwal dikonfirmasi dengan Meet atau lokasi tatap muka. Tautan langsung: `/b/{slug}/booking?service_id={id}`.
- Halaman booking ala Cal.com dengan pemilihan tipe booking, layanan, deskripsi, mode pertemuan, tanggal, dan slot waktu.
- **Form booking fleksibel per tipe**: admin dapat menambah pertanyaan sendiri (teks, email, telepon, angka, dropdown, centang) untuk semua tipe atau khusus satu tipe lewat **Admin → Form Booking** (`/admin/form-fields.php`). Jawaban tersimpan per booking.
- Cek bentrok lokal + **Google Calendar free/busy**.
- Event otomatis dibuat di Google Calendar dan undangan dikirim ke pelanggan.
- **Google Meet otomatis**: saat tipe booking memakai mode online dan Google Calendar terhubung, link Meet dibuat dan disertakan pada undangan email pelanggan.
- Email konfirmasi mandiri opsional (`MAIL_ENABLED=1`), berisi ringkasan jadwal dan link Meet.
- Login Google untuk pelanggan (opsional) atau isi formulir manual.
- Admin dapat melihat detail, membuka link Meet, dan membatalkan booking.
- **Tampilan booking**: daftar booking admin bisa dilihat sebagai **list** atau **kalender bulanan** (`/admin/bookings.php?view=calendar`).
- **Embed booking per tipe**: halaman booking bisa dipasang di website lain lewat iframe `?embed=1&service_id={id}`, dengan tinggi otomatis. Di dalam embed, pengunjung hanya memilih layanan tanpa memilih tipe booking. Kode embed per tipe tersedia di **Admin → Embed Booking** (`/admin/embed.php`).
- **Form only tanpa kalender**: mode `?form=1` menampilkan formulir saja (tanpa pemilih tanggal/jam). Permintaan tersimpan sebagai booking berstatus **Menunggu** tanpa jadwal; admin menghubungi pelanggan lalu menentukan waktu. Kode embed form-only juga tersedia per tipe di **Admin → Embed Booking**.
- **Integrasi Google**: koneksi Google Calendar dan Meet dikelola lewat **Admin → Integrasi Google** (`/admin/calendar.php`).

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
│   ├── Tenant.php        # konteks bisnis aktif + helper URL tenant
│   ├── Saas.php          # migrasi multi-tenant, pendaftaran, paket
│   ├── Auth.php          # login pengguna bisnis (sesi)
│   ├── PlatformAuth.php  # login admin platform (master)
│   ├── Platform.php      # operasi lintas bisnis: bisnis, pengguna, booking, pembayaran, log, pengaturan
│   ├── Activity.php      # pencatatan log aktivitas platform & bisnis
│   ├── Booking.php       # logika bisnis booking & jadwal (per bisnis)
│   ├── Mailer.php        # email konfirmasi booking opsional (mail)
│   ├── Calendar.php      # klien Google Calendar OAuth (token per bisnis)
│   ├── Cms.php           # data CMS: halaman, blok, blog, pengaturan, media, tema
│   ├── Blocks.php        # skema & render blok page builder
│   └── Api.php           # payload JSON publik (dipakai API & export statis)
├── public/
│   ├── index.php         # front controller situs publik (CMS + blog + API)
│   ├── landing.php       # landing page SaaS di root domain
│   ├── signup.php        # halaman info: pendaftaran hanya lewat admin
│   ├── login.php         # login pemilik dari domain utama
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
│   ├── booking-view.php  # detail booking + jawaban form + link Meet
│   ├── embed.php         # kode iframe booking untuk web client
│   ├── services.php      # kelola tipe booking (deskripsi, mode pertemuan, form)
│   ├── booking-services.php # layanan di dalam tipe booking (satu/banyak)
│   ├── form-fields.php   # pertanyaan tambahan formulir booking
│   ├── calendar.php      # koneksi Google Calendar
│   ├── pages.php         # daftar halaman CMS
│   ├── page-edit.php     # editor halaman + page builder
│   ├── posts.php         # daftar postingan blog
│   ├── post-edit.php     # editor postingan blog
│   ├── media.php         # media library
│   ├── billing.php       # paket langganan & pemakaian kuota
│   └── settings.php      # pengaturan situs & operasional bisnis
├── master/
│   ├── _init.php         # bootstrap panel master + require login
│   ├── _header.php       # layout panel master
│   ├── _footer.php
│   ├── login.php         # login admin platform
│   ├── logout.php
│   ├── index.php         # dashboard platform (bisnis, pengguna, MRR)
│   ├── businesses.php    # daftar seluruh bisnis
│   ├── business-new.php  # tambah bisnis + akun pemilik
│   ├── business-edit.php # kelola bisnis, status, paket, impersonasi, reset password
│   ├── bookings.php      # booking lintas bisnis + filter + ekspor CSV
│   ├── payments.php      # daftar pembayaran langganan
│   ├── payment-edit.php  # catat/ubah/hapus pembayaran manual
│   ├── reports.php       # laporan tren + ekspor data
│   ├── activity.php      # log aktivitas master/bisnis/sistem
│   ├── settings.php      # pengaturan platform SaaS
│   ├── users.php         # daftar pengguna lintas bisnis
│   ├── user-edit.php     # kelola akun pengguna
│   ├── admins.php        # daftar admin platform
│   ├── admin-edit.php    # kelola admin platform
│   └── stop-impersonate.php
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
   - `DB_DATABASE` — path SQLite relatif ke root proyek, mis. `/database/bookings.sqlite`.
   - `ADMIN_USER`, `ADMIN_EMAIL`, `ADMIN_PASS_HASH` — akun pemilik bisnis default saat migrasi.
   - `MASTER_USER`, `MASTER_EMAIL`, `MASTER_PASS_HASH` — akun admin platform (master). Jika `MASTER_PASS_HASH` kosong, aplikasi memakai `ADMIN_PASS_HASH`; jika keduanya kosong, memakai `MASTER_PASSWORD` (default `admin123`).
   - `SAAS_NAME`, `SAAS_TAGLINE`, `SAAS_SUPPORT_EMAIL` — merek SaaS.
   - Google OAuth (opsional, lihat bagian di bawah).
   - Jam operasional, interval slot, dan hari kerja (default global; tiap bisnis dapat menimpanya di admin).
3. Buat database:
   ```bash
   sqlite3 database/bookings.sqlite < schema.sql
   ```
   > Skema baru sudah multi-tenant. Jika Anda memperbarui dari versi single-tenant, cukup jalankan aplikasi: `src/Saas.php` otomatis memigrasikan tabel lama, memindahkan data ke bisnis default, dan membuat akun pemilik dari `ADMIN_USER`/`ADMIN_EMAIL`/`ADMIN_PASS_HASH`. **Backup database terlebih dahulu.**
4. Jalankan server development:
   ```bash
   php -S 127.0.0.1:8080 router.php
   ```
   Buka:
   - Landing SaaS: `http://127.0.0.1:8080/`
   - Buat bisnis baru: `http://127.0.0.1:8080/master/business-new.php`
   - Login pemilik: `http://127.0.0.1:8080/login`
   - Panel master: `http://127.0.0.1:8080/master/login.php`
   - Admin bisnis: `http://127.0.0.1:8080/admin/`
   - Situs bisnis: `http://127.0.0.1:8080/b/{slug}`
   - Booking bisnis: `http://127.0.0.1:8080/b/{slug}/booking`

   > `router.php` bersifat opsional. `php -S 127.0.0.1:8080` tanpa router juga berjalan karena front controller membaca rute langsung dari URL. Gunakan `router.php` bila ingin file sensitif (`config/`, `src/`, `database/`, `storage/`, `.env`) otomatis diblokir saat memakai built-in server.

   > Untuk Apache, arahkan DocumentRoot ke root project (bukan `public/`) agar `/admin` dan rute CMS berjalan. File `.htaccess` sudah menangani rewrite. Alternatif lain: DocumentRoot ke `public/` dan gunakan `public/.htaccess`, tetapi folder `admin/` harus dipindahkan ke dalam `public/`.

## Login (default)

Bisnis yang dimigrasikan dari instalasi lama memakai akun default:

- Email: `ADMIN_EMAIL` (default `admin@example.com`)
- Username: `ADMIN_USER` (default `admin`)
- Password: `admin123`

**Ubah password segera di production.** Generate hash baru dan simpan di `ADMIN_PASS_HASH`, lalu perbarui baris `users`:
```bash
php -r 'echo password_hash("password-baru", PASSWORD_DEFAULT), PHP_EOL;'
```

Bisnis baru dibuat oleh admin platform melalui panel master; pemilik menerima email dan password yang diatur admin. Pendaftaran mandiri tidak dibuka.

### Admin platform (master)

Panel master memakai tabel terpisah `platform_admins`, sehingga tidak terikat pada satu bisnis.

- URL: `/master/login.php`
- Email default: `MASTER_EMAIL` (default `master@example.com`)
- Username default: `MASTER_USER` (default `master`)
- Password default: mengikuti `ADMIN_PASS_HASH` (default `admin123`) atau `MASTER_PASSWORD`

Admin platform dapat menambah bisnis baru beserta akun pemiliknya, mengganti paket/status, mengelola pengguna lintas bisnis, mengelola admin platform lain, dan memakai tombol **Masuk sebagai pemilik** untuk impersonasi. Saat impersonasi aktif, banner di admin bisnis menyediakan tautan kembali ke panel master.

Modul master:

- **Dashboard** — ringkasan bisnis, pengguna, booking, pendapatan, MRR, trial yang segera berakhir, dan invoice tertunda.
- **Booking** — semua booking lintas bisnis, filter bisnis/status/tanggal, pembatalan, dan ekspor CSV.
- **Pembayaran** — pencatatan pembayaran langganan manual (tanpa payment gateway), nomor invoice otomatis, status lunas/tertunda/void, dan ekspor CSV.
- **Laporan** — tren booking & pendaftaran 14 hari, pendapatan 6 bulan, distribusi paket, bisnis paling aktif, dan ekspor data.
- **Log aktivitas** — jejak aksi master, pemilik bisnis, dan sistem (login, perubahan data, pembatalan booking, pembayaran).
- **Pengaturan** — nama/tagline SaaS, email dukungan, dan masa trial. Nilai ini langsung dipakai landing page dan `/login`; nilai `.env` hanya default awal. Pendaftaran mandiri dinonaktifkan, bisnis baru dibuat dari menu **Bisnis**.

## Rute publik

| URL | Keterangan |
| --- | --- |
| `/` | Landing page SaaS |
| `/signup` | Info: pendaftaran hanya melalui admin |
| `/login` | Login pemilik bisnis |
| `/logout` | Keluar dari sesi |
| `/b/{slug}` | Beranda situs bisnis (halaman `is_home`) |
| `/b/{slug}/{page}` | Halaman CMS bisnis (contoh `/b/studio/tentang`) |
| `/b/{slug}/blog` | Daftar postingan blog bisnis |
| `/b/{slug}/blog/{post}` | Detail postingan |
| `/b/{slug}/api/...` | JSON API read-only per bisnis |
| `/b/{slug}/booking` | Halaman booking pelanggan bisnis |
| `/b/{slug}/booking?embed=1&service_id={id}` | Mode iframe per tipe booking: tanpa chrome situs, hanya pilih layanan, tinggi otomatis |
| `/b/{slug}/booking?form=1` | Mode form only: tanpa kalender, permintaan booking berstatus Menunggu |
| `/admin/` | Dashboard pemilik bisnis (perlu login) |
| `/master/` | Panel admin platform / master (perlu login) |
| `/booking` | Kompatibilitas: diarahkan ke booking bisnis dari sesi/default |

Slug bisnis diatur admin saat membuat bisnis dan dapat dilihat di halaman **Pengaturan**. Slug halaman diatur di editor halaman. Halaman non-beranda otomatis muncul di navigasi sesuai **urutan navigasi**. Menu blog muncul otomatis setelah ada minimal satu postingan terbit.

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
4. Postingan terbit otomatis muncul di `/b/{slug}/blog`, navigasi situs, dan bisa ditampilkan di landing lewat blok **Postingan terbaru**.

Isi artikel mendukung HTML (`<p>`, `<h2>`, `<ul>`, `<blockquote>`, `<img>`, dsb.). Tag `<script>` dan `<style>` dibersihkan otomatis. Blog tidak memakai page builder; tujuannya agar penulisan artikel tetap sederhana.

### JSON API

API read-only per bisnis, berguna untuk landing page yang dibangun dengan framework apa pun. Semua endpoint berada di bawah `/b/{slug}`:

| Endpoint | Keterangan |
| --- | --- |
| `GET /b/{slug}/api` | Daftar endpoint |
| `GET /b/{slug}/api/settings` | Pengaturan situs publik |
| `GET /b/{slug}/api/nav` | Item navigasi |
| `GET /b/{slug}/api/pages` | Daftar halaman terbit |
| `GET /b/{slug}/api/pages/{slug}` | Detail halaman + blok + `content_html` |
| `GET /b/{slug}/api/posts?page=1&per_page=10&category=` | Daftar postingan (pagination) |
| `GET /b/{slug}/api/posts/{slug}` | Detail postingan + `content_html` |
| `GET /b/{slug}/api/categories` | Kategori postingan |
| `GET /b/{slug}/api/blocks/types` | Skema tipe blok |

Semua respons berformat JSON dan mengirim header `Access-Control-Allow-Origin: *`, sehingga bisa dipanggil dari domain lain. Setiap endpoint juga menerima akhiran `.json` (mis. `/b/{slug}/api/posts.json`) agar kode yang sama bisa memakai snapshot hasil export statis.

Contoh:
```js
const res = await fetch('https://domain-anda/b/nama-bisnis/api/posts?per_page=6');
const { data, meta } = await res.json();
```

### Export statis

Hasilkan situs statis (HTML + aset + JSON) ke folder `dist/`:

```bash
php bin/export.php --out=dist --clean --business=nama-bisnis
```

Opsi:
- `--out=DIR` — folder output (default `dist`).
- `--clean` — hapus isi folder output lebih dulu.
- `--business=slug` — pilih bisnis yang diekspor (default: bisnis pertama).
- `--booking-url=URL` — tujuan halaman booking di situs statis.

Yang dihasilkan:
- `index.html` dan `/{slug}/index.html` untuk semua halaman terbit.
- `blog/index.html`, `blog/page/{n}/index.html`, dan `blog/{slug}/index.html`.
- `api/*.json` — snapshot JSON (settings, nav, pages, posts, kategori, detail per slug).

> Di situs statis, snapshot memakai akhiran `.json` (mis. `/b/{slug}/api/posts.json`). Endpoint dinamis menerima akhiran yang sama, jadi landing bisa mencoba snapshot lebih dulu tanpa error di server PHP.

- `assets/`, `uploads/`, dan aset tema aktif.
- `404.html` dan `.nojekyll`.

Booking tidak bisa berjalan statis. Exporter membuat `booking/index.html` yang mengalihkan ke URL booking live. Atur lewat **Pengaturan → URL booking untuk situs statis** atau opsi `--booking-url`.

Contoh deploy:
```bash
php bin/export.php --out=dist --clean --booking-url=https://app.contoh.com/b/nama-bisnis/booking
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

- Beranda bisnis default yang punya `theme/<aktif>/index.html` disajikan langsung sebagai file statis, dengan `ETag` dan `Cache-Control`; tautan root-relative otomatis ditulis ulang ke prefix `/b/{slug}`. Bisnis lain merender blok CMS agar kontennya sendiri.
- Permintaan dengan `If-None-Match` yang cocok dibalas `304` tanpa body.
- SQLite memakai `journal_mode=WAL`, `synchronous=NORMAL`, `busy_timeout`, dan `temp_store=MEMORY`.
- Apache mengaktifkan kompresi teks dan cache aset statis lewat `.htaccess`; aset tetap boleh direvalidasi karena nama file tidak ber-hash.

## Google Calendar

1. Buat project di [Google Cloud Console](https://console.cloud.google.com/), aktifkan **Google Calendar API**.
2. Buat OAuth Client ID (tipe Web Application).
3. Daftarkan redirect URI:
   - Admin: sesuai `GOOGLE_REDIRECT_URI` (contoh `http://127.0.0.1:8080/admin/calendar.php`).
   - Pelanggan: satu URL universal untuk semua bisnis, sesuai `GOOGLE_CLIENT_REDIRECT_URI` (contoh `http://127.0.0.1:8080/oauth/google`).
4. Isi `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, dan redirect URI di `.env`.
5. Buka **Admin → Integrasi Google → Hubungkan Google Calendar**, lalu berikan izin.
6. Setiap bisnis menyimpan tokennya sendiri di `storage/google/business-{id}.json` (sebaiknya di luar web root).

Fitur yang terhubung:
- Cek ketersediaan slot otomatis dari event padat di kalender bisnis.
- Setiap booking sukses membuat event di kalender bisnis. Token dan kalender terpisah antar bisnis.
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
