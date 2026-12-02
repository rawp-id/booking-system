# Landing Astro

Contoh tema landing yang dibangun dengan Astro. Sumber proyek ada di `astro/`,
hasil build diterbitkan sebagai satu file `index.html` (CSS/JS inline).

## Build

```bash
cd theme/landing-astro/astro
npm install
npm run build
```

Build tidak membutuhkan server CMS yang hidup. `prebuild` menjalankan
`npm run snapshot` (`php bin/api-snapshot.php`) untuk menulis snapshot JSON dari
database ke `.cms-cache/`, lalu Astro merendernya saat build.

Ingin mengambil data langsung lewat HTTP? Jalankan server CMS dan set basis URL:

```bash
CMS_BASE_URL=http://127.0.0.1:8080 npm run build
```

Hasil build disalin oleh `scripts/publish.mjs` ke `theme/landing-astro/index.html`.
`page.php` menyajikan file itu untuk beranda lewat jalur cepat statis (ETag,
`Cache-Control`, dan balasan `304`); halaman lain memakai layout CMS.

## Setelah mengubah konten

Edit konten lewat admin CMS, lalu jalankan ulang `npm run build`. Beranda Astro
adalah HTML statis, jadi perubahan tidak otomatis muncul sampai build ulang.
Bandingkan dengan tema `landing/` yang menghidrasi API di browser.

## Struktur

- `astro/src/pages/index.astro` — komposisi halaman dan seksi
- `astro/src/components/` — header, kartu jadwal, kartu postingan, footer
- `astro/src/lib/cms.js` — snapshot/HTTP fetch dan helper URL/tanggal
- `astro/src/styles/global.css` — gaya landing
- `astro/scripts/publish.mjs` — menyalin hasil build ke folder tema

Folder `astro/` diblokir dari akses web lewat `router.php` dan `.htaccess`.
`.cms-cache/`, `dist/`, `.astro/`, dan `node_modules/` tidak ikut di-commit.
