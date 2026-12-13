# CMS + Booking SaaS

Aplikasi **booking SaaS multi-bisnis** dalam PHP murni (tanpa Composer/framework) dengan database **SQLite**. Satu instalasi melayani banyak bisnis; setiap bisnis punya situs publik, halaman booking, layanan, jadwal, pengguna, dan koneksi Google Calendar sendiri. Situs publik memakai **template siap pakai**: developer menyediakan layout, CSS/JS, dan manifest field; pemilik bisnis hanya mengubah teks dan gambar lewat dashboard.

> **Model CMS:** konten disimpan sebagai JSON per bisnis dan template. Template dirender server-side dari markup beranotasi `data-cms-*`. Kontrak template, tipe field, dan batas edit dijelaskan di [`templates/README.md`](templates/README.md); contoh lengkap ada di `templates/hotel/`.

## Fitur utama

### SaaS multi-bisnis
- **Pendaftaran oleh admin**: bisnis baru dibuat dari panel master (`/master/business-new.php`) dan langsung mendapat sub-situs `/b/{slug}`, akun pemilik, layanan awal, dan konten template default. Pendaftaran mandiri tidak dibuka.
- **Isolasi data per bisnis** pada layanan, booking, konten template, media, postingan, pengaturan, dan token Google Calendar.
- **Paket kuota** `trial`, `starter`, `pro`, `business` dengan batas booking bulanan dan jumlah pengguna. Tidak ada modul harga, invoice, atau pembayaran; paket diatur dari panel master dan hanya berfungsi sebagai kuota.
- **Login pemilik** berbasis tabel `users` (email atau username). Satu email hanya boleh terdaftar sekali.
- **Panel admin platform (master)** di `/master/`: dashboard lintas bisnis, booking global, laporan & ekspor CSV, log aktivitas, pengaturan platform (nama/tagline/email dukungan, masa trial), pengelolaan bisnis/pengguna/admin, serta impersonasi pemilik.

### CMS berbasis template
- **Template dari developer**: folder di `templates/<id>/` berisi `template.json`, `content.default.json`, HTML halaman, CSS/JS, dan aset. Pengguna tidak bisa mengubah layout atau kode dari panel.
- **Konten per bisnis**: satu dokumen JSON per kombinasi bisnis + template, di-merge dengan nilai default sehingga field baru langsung terisi.
- **Editor otomatis**: form admin dibuat dari manifest — teks, teks panjang, rich text, gambar, tautan, pilihan, angka, boolean, dan daftar item (repeater).
- **Render server-side** dari penanda `data-cms-text`, `data-cms-html`, `data-cms-src`, `data-cms-list`, `data-cms-options`, `data-cms-page`, dan `data-cms-jsonld`.
- **Blog tetap tersedia** dengan editor teks/HTML, gambar sampul, kategori, tag, status draf/terbit, dan SEO per postingan.
- **Media library**: unggah gambar (JPG/PNG/WEBP/GIF, maks. 5 MB), teks alternatif, salin URL, dan hapus.
- **Pengaturan situs**: identitas bisnis, kontak, sosial, CTA booking, blog, pemilihan template, dan SEO default.

### Untuk developer
- **JSON API read-only** (`/b/{slug}/api/v1/...`) berisi dokumen konten template, daftar halaman, postingan, dan pengaturan.
- **Export statis** (`bin/export.php`) ke folder `dist/`: HTML semua halaman template + blog, aset template, dan snapshot JSON API.
- **Validator kontrak**: `php bin/template-check.php` memeriksa manifest, field, halaman, dan referensi `data-cms-*` sebelum template dipakai.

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
│   ├── Platform.php      # operasi lintas bisnis: bisnis, pengguna, booking, log, pengaturan
│   ├── Activity.php      # pencatatan log aktivitas platform & bisnis
│   ├── Booking.php       # logika bisnis booking & jadwal (per bisnis)
│   ├── Mailer.php        # email konfirmasi booking opsional (mail)
│   ├── Calendar.php      # klien Google Calendar OAuth (token per bisnis)
│   ├── Cms.php           # pengaturan, blog, media, dan helper URL
│   ├── Templates.php     # registry template, manifest, validasi field, aset
│   ├── TemplateContent.php # muat/simpan konten JSON per bisnis + template
│   ├── TemplateRenderer.php # render server-side markup data-cms-*
│   ├── Blocks.php        # skema & sanitasi HTML (dipakai blog)
│   └── Api.php           # payload JSON publik (dipakai API & export statis)
├── public/
│   ├── index.php         # front controller situs publik (CMS + blog + API)
│   ├── landing.php       # landing page SaaS di root domain
│   ├── signup.php        # halaman info: pendaftaran hanya lewat admin
│   ├── login.php         # login pemilik dari domain utama
│   ├── _view.php         # render blog (dipakai web & exporter)
│   ├── api.php           # endpoint JSON API publik (/api/v1)
│   ├── _header.php       # layout header halaman blog
│   ├── _footer.php       # layout footer halaman blog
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
│   ├── content.php       # editor konten template otomatis dari manifest
│   ├── posts.php         # daftar postingan blog
│   ├── post-edit.php     # editor postingan blog
│   ├── media.php         # media library
│   └── settings.php      # pengaturan situs & operasional bisnis
├── master/
│   ├── _init.php         # bootstrap panel master + require login
│   ├── _header.php       # layout panel master
│   ├── _footer.php
│   ├── login.php         # login admin platform
│   ├── logout.php
│   ├── index.php         # dashboard platform (bisnis, pengguna, booking)
│   ├── businesses.php    # daftar seluruh bisnis
│   ├── business-new.php  # tambah bisnis + akun pemilik
│   ├── business-edit.php # kelola bisnis, status, paket, impersonasi, reset password
│   ├── bookings.php      # booking lintas bisnis + filter + ekspor CSV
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
│   ├── api-snapshot.php  # snapshot JSON untuk build eksternal (tanpa server)
│   ├── template-check.php # validator kontrak template
│   └── template-render.php # renderer referensi untuk pengujian template
├── templates/
│   ├── README.md         # kontrak template: manifest, field, penanda HTML
│   └── hotel/            # template contoh: 76 field, 3 halaman, aset lengkap
│       ├── template.json
│       ├── content.default.json
│       ├── index.html
│       ├── kebijakan-privasi.html
│       ├── syarat-ketentuan.html
│       ├── styles.css
│       ├── script.js
│       └── assets/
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

- **Dashboard** — ringkasan bisnis, pengguna, booking, dan trial yang segera berakhir.
- **Booking** — semua booking lintas bisnis, filter bisnis/status/tanggal, pembatalan, dan ekspor CSV.
- **Laporan** — tren booking & pendaftaran 14 hari, distribusi paket, status bisnis, bisnis paling aktif, dan ekspor data.
- **Log aktivitas** — jejak aksi master, pemilik bisnis, dan sistem (login, perubahan data, pembatalan booking).
- **Pengaturan** — nama/tagline SaaS, email dukungan, dan masa trial. Nilai ini langsung dipakai landing page dan `/login`; nilai `.env` hanya default awal. Pendaftaran mandiri dinonaktifkan, bisnis baru dibuat dari menu **Bisnis**.

## Rute publik

| URL | Keterangan |
| --- | --- |
| `/` | Landing page SaaS |
| `/signup` | Info: pendaftaran hanya melalui admin |
| `/login` | Login pemilik bisnis |
| `/logout` | Keluar dari sesi |
| `/b/{slug}/` | Beranda template bisnis |
| `/b/{slug}/{halaman}` | Halaman template (contoh `/b/studio/kebijakan-privasi`) |
| `/b/{slug}/blog` | Daftar postingan blog bisnis |
| `/b/{slug}/blog/{post}` | Detail postingan |
| `/b/{slug}/api/v1/...` | JSON API read-only per bisnis |
| `/b/{slug}/booking` | Halaman booking pelanggan bisnis |
| `/b/{slug}/booking?embed=1&service_id={id}` | Mode iframe per tipe booking: tanpa chrome situs, hanya pilih layanan, tinggi otomatis |
| `/b/{slug}/booking?form=1` | Mode form only: tanpa kalender, permintaan booking berstatus Menunggu |
| `/admin/` | Dashboard pemilik bisnis (perlu login) |
| `/master/` | Panel admin platform / master (perlu login) |
| `/booking` | Kompatibilitas: diarahkan ke booking bisnis dari sesi/default |

Slug bisnis diatur admin saat membuat bisnis dan dapat dilihat di halaman **Pengaturan**. Rute halaman berasal dari `template.json`; menambah atau mengubah halaman adalah pekerjaan developer template, bukan pengguna. Menu blog muncul otomatis setelah ada minimal satu postingan terbit.

## Mengelola konten

### Template & konten situs
1. Developer menaruh template di `templates/<id>/` dan memilihnya di **Admin → Pengaturan → Template situs**, atau mengubah pengaturan `active_template` di database.
2. Buka **Admin → Konten situs**. Form dibuat otomatis dari `template.json`: tab **Identitas situs** untuk data global, lalu satu tab per halaman template.
3. Ubah teks, gambar, tautan, atau item daftar. Tombol **Simpan konten** menulis satu dokumen JSON untuk bisnis dan template tersebut.
4. Perubahan langsung tampil di situs publik setelah disimpan. Tombol **Lihat halaman** membuka hasil render.

Yang tidak bisa diubah dari panel: struktur HTML, class, CSS, JavaScript, manifest, dan daftar halaman. Jika butuh layout atau bagian baru, tambahkan field di `template.json` dan penanda `data-cms-*` di HTML template — lihat [`templates/README.md`](templates/README.md).

### Media
- **Admin → Media** untuk mengunggah gambar.
- Field bertipe `image` menyediakan tombol **Pilih** yang membuka media picker.
- Nilai gambar disimpan sebagai path relatif template (mis. `assets/img/hero.webp`) atau path media (`uploads/...`). URL media bisa disalin dari Media Library.

### Pengaturan situs
- **Admin → Pengaturan** untuk identitas, kontak, sosial, CTA booking, footer, blog, template aktif, dan SEO.
- Pengaturan ini dipakai halaman booking dan blog. Konten halaman template diatur terpisah di **Konten situs**.
- `booking_url` menentukan tujuan tombol booking. Gunakan `booking` untuk halaman bawaan.

### Blog
1. Buka **Admin → Blog → + Postingan baru**.
2. Isi judul, slug (otomatis dari judul), ringkasan, gambar sampul, dan isi artikel dalam HTML.
3. Atur status **Terbit/Draf**, tanggal terbit, kategori, tag, dan SEO.
4. Postingan terbit otomatis muncul di `/b/{slug}/blog` dan navigasi blog.

Isi artikel mendukung HTML (`<p>`, `<h2>`, `<ul>`, `<blockquote>`, `<img>`, dsb.). Tag `<script>` dan `<style>` dibersihkan otomatis.

### JSON API

API read-only per bisnis untuk template eksternal, aplikasi mobile, atau landing yang dibangun dengan framework apa pun. Semua endpoint berada di bawah `/b/{slug}/api/v1`:

| Endpoint | Keterangan |
| --- | --- |
| `GET /b/{slug}/api/v1` | Daftar endpoint dan template aktif |
| `GET /b/{slug}/api/v1/site` | Dokumen konten lengkap (site + pages) + meta template |
| `GET /b/{slug}/api/v1/pages` | Daftar halaman template beserta URL publik |
| `GET /b/{slug}/api/v1/pages/{id}` | Konten satu halaman template |
| `GET /b/{slug}/api/v1/settings` | Pengaturan situs publik |
| `GET /b/{slug}/api/v1/posts?page=1&per_page=10&category=` | Daftar postingan (pagination) |
| `GET /b/{slug}/api/v1/posts/{slug}` | Detail postingan + `content_html` |
| `GET /b/{slug}/api/v1/categories` | Kategori postingan |

Semua respons berformat JSON dan mengirim header `Access-Control-Allow-Origin: *`, sehingga bisa dipanggil dari domain lain. Setiap endpoint juga menerima akhiran `.json` (mis. `/b/{slug}/api/v1/posts.json`) agar kode yang sama bisa memakai snapshot hasil export statis.

Contoh:
```js
const res = await fetch('https://domain-anda/b/nama-bisnis/api/v1/site');
const { data, meta } = await res.json();
document.title = data.pages.home.seo.title;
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
- `index.html` dan `/{rute}/index.html` untuk semua halaman template.
- `blog/index.html`, `blog/page/{n}/index.html`, dan `blog/{slug}/index.html`.
- `api/v1/site.json`, `pages.json`, `settings.json`, `posts.json`, `categories.json`, serta detail per halaman dan postingan.
- Aset template (`styles.css`, `script.js`, `assets/`), `uploads/`, `404.html`, dan `.nojekyll`.

> Di situs statis, snapshot memakai akhiran `.json` (mis. `/b/{slug}/api/v1/site.json`). Endpoint dinamis menerima akhiran yang sama.

Booking tidak bisa berjalan statis. Exporter membuat `booking/index.html` yang mengalihkan ke URL booking live. Atur lewat **Pengaturan → URL booking untuk situs statis** atau opsi `--booking-url`.

Contoh deploy:
```bash
php bin/export.php --out=dist --clean --booking-url=https://app.contoh.com/b/nama-bisnis/booking
# unggah isi dist/ ke Netlify, Vercel, Cloudflare Pages, GitHub Pages, dsb.
```

> Setelah konten berubah, jalankan ulang export. Untuk deploy otomatis, panggil exporter dari CI setelah database diperbarui.

### Template kustom

Template adalah paket HTML/CSS/JS + manifest, bukan halaman yang disusun di panel:

1. Salin `templates/hotel/` menjadi `templates/<id>/`.
2. Ubah `template.json`: field, tipe, label, batas panjang, opsi, repeater, dan halaman.
3. Isi `content.default.json` dengan nilai awal untuk bisnis baru.
4. Tandai elemen HTML dengan `data-cms-*` sesuai path konten.
5. Jalankan `php bin/template-check.php` sampai lulus, lalu pilih template di **Admin → Pengaturan**.

Detail kontrak, tipe field, penanda HTML, JSON-LD, dan batas yang boleh diubah pengguna ada di [`templates/README.md`](templates/README.md). Renderer referensi untuk uji cepat: `php bin/template-render.php hotel home --out=/tmp/render.html`.

### Performa

- Halaman template dirender server-side dari satu dokumen JSON yang sudah di-merge; tidak ada query per field.
- Aset template disajikan dengan `Cache-Control: public, max-age=300` dan hanya file di dalam folder template yang diizinkan (manifest, JSON, dan sumber PHP tidak pernah disajikan).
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
