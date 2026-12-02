# Landing Astro

Contoh tema landing yang dibangun dengan Astro. Sumber proyek ada di `astro/`,
hasil build diterbitkan sebagai satu file `index.html` (CSS/JS inline).

## Build

```bash
cd theme/landing-astro/astro
npm install
CMS_BASE_URL=http://127.0.0.1:8080 npm run build
```

`CMS_BASE_URL` default-nya `http://127.0.0.1:8080`. Konten diambil dari JSON API
saat build, jadi server CMS harus hidup ketika build dijalankan.

Hasil build disalin oleh `scripts/publish.mjs` ke `theme/landing-astro/index.html`.
`page.php` menyajikan file itu untuk beranda; halaman lain memakai layout CMS.

## Setelah mengubah konten

Edit konten lewat admin CMS, lalu jalankan ulang `npm run build`. Beranda Astro
adalah HTML statis, jadi perubahan tidak otomatis muncul sampai build ulang.
Bandingkan dengan tema `landing/` yang menghidrasi API di browser.

## Struktur

- `astro/src/pages/index.astro` — komposisi halaman dan seksi
- `astro/src/components/` — header, kartu jadwal, kartu postingan, footer
- `astro/src/lib/cms.js` — fetch JSON API dan helper URL/tanggal
- `astro/src/styles/global.css` — gaya landing
- `astro/scripts/publish.mjs` — menyalin hasil build ke folder tema

Folder `astro/` diblokir dari akses web lewat `router.php` dan `.htaccess`.
