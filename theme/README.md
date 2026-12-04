# Tema kustom

Folder ini membuat landing page bisa ditulis sendiri, tanpa menyentuh inti CMS.

## Cara membuat tema

1. Buat folder `theme/nama-tema/`.
2. Tambahkan `page.php` — file ini wajib ada agar tema terdeteksi. File ini bisa
   berisi seluruh markup, atau menyajikan `index.html` untuk beranda.
3. (Opsional) tambahkan `blog-index.php` dan `blog-post.php` untuk tampilan blog.
4. (Opsional) taruh aset di `theme/nama-tema/assets/` dan panggil lewat
   `/theme/nama-tema/assets/...`.
5. Pilih tema di **Admin → Pengaturan → Tema & situs statis**.

Tema boleh memuat CSS/JS hasil build framework apa pun (React, Vue, Astro,
Svelte, Tailwind, dsb.) selama hasil akhirnya berupa file statis di folder tema.

## Pola index.html (landing mandiri)

Tema `landing/` adalah contoh lengkap: seluruh CSS dan JS ditulis inline di
`theme/landing/index.html`, lalu `page.php` menyajikannya hanya untuk beranda.

```php
if ($isHome && !$is404 && siteStaticHomeForTenant()) {
    if (siteServeStaticHome(__DIR__ . '/index.html', \App\Tenant::basePath())) {
        return;
    }
}
// Halaman lain memakai layout CMS.
require __DIR__ . '/../../public/_header.php';
// ... render $blocks ...
require __DIR__ . '/../../public/_footer.php';
```

`siteServeStaticHome()` mengirim `ETag` dan membalas `304` bila browser sudah
punya versi terbaru, jadi beranda tidak perlu melewati render blok CMS. Tautan
root-relative di `index.html` ditulis ulang ke prefix bisnis (`/b/{slug}`).

Beranda statis hanya dipakai bisnis default. Bisnis lain merender blok CMS agar
setiap tenant tetap menampilkan kontennya sendiri. Saat export statis
(`bin/export.php`), prefix dikosongkan sehingga tautan kembali root-relative.

`index.html` mengambil konten dari JSON API per bisnis:

- `/b/{slug}/api/settings` dan `/b/{slug}/api/nav` untuk identitas serta navigasi;
- `/b/{slug}/api/pages` dan `/b/{slug}/api/pages/{slug}` untuk blok halaman;
- `/b/{slug}/api/posts?per_page=4` untuk kartu blog.

Fetch mencoba snapshot `.json` lebih dulu (mis. `/b/{slug}/api/settings.json`), lalu
endpoint dinamis. Pola ini membuat file yang sama bekerja di server PHP maupun
di hasil `bin/export.php`; endpoint dinamis juga menerima akhiran `.json`.

Halaman selain beranda sengaja memakai layout CMS agar blog, kontak, dan
halaman statis tetap konsisten. Export hanya menyalin folder `assets/`; HTML
beranda dihasilkan dari `page.php`, jadi `index.html` tidak perlu ikut disalin.

## Pola Astro

`theme/landing-astro/` menunjukkan cara memakai framework build. Sumber Astro
ada di `astro/`, hasil build-nya satu file `index.html`:

```bash
cd theme/landing-astro/astro
npm install
npm run build
```

`npm run snapshot` (otomatis lewat `prebuild`) menulis snapshot JSON dari
database ke `.cms-cache/`, jadi build tidak butuh server HTTP. Set
`CMS_BASE_URL` hanya jika ingin mengambil data langsung dari server CMS.

Astro mengambil blok halaman dari snapshot/JSON API saat build, merender
komponen menjadi HTML statis, lalu `scripts/publish.mjs` menyalin hasilnya ke
folder tema. `page.php` menyajikannya untuk beranda lewat jalur cepat statis
(ETag + `304`).

Karena konten dibaca saat build, perubahan di admin baru muncul setelah build
ulang. Tema `landing/` memakai pendekatan lain: HTML yang sama menghidrasi API
di browser, jadi selalu mengikuti data terbaru tanpa build.

## Variabel yang tersedia

`page.php` menerima:

| Variabel | Isi |
| --- | --- |
| `$page` | data halaman: `title`, `slug`, `excerpt`, `content`, `meta_*`, dll. |
| `$blocks` | daftar blok aktif: `id`, `type`, `data` |
| `$siteName` | nama situs |
| `$metaTitle` | judul untuk `<title>` |
| `$metaDescription` | meta description |
| `$ogImage` | URL gambar OG |
| `$isHome` | apakah halaman beranda |
| `$is404` | apakah halaman 404 |
| `$navPages` | halaman navigasi |
| `$socials` | array label => URL sosial |

`blog-index.php` menerima `$posts`, `$pagination`, `$currentPage`,
`$totalPages`, `$blogTitle`, `$blogSubtitle`, `$metaTitle`, `$metaDescription`,
`$siteName`.

`blog-post.php` menerima `$post`, `$cover`, `$date`, `$category`, `$tags`,
`$metaTitle`, `$metaDescription`, `$siteName`.

## Helper

- `h($text)` — escape HTML.
- `App\Cms::setting('site_name')` — pengaturan situs.
- `App\Cms::pageUrl($page)`, `App\Cms::postUrl($post)`, `App\Cms::blogUrl()`.
- `App\Cms::bookingUrl()` — URL booking.
- `App\Blocks::render($type, $data)` — render satu blok CMS.
- `App\Blocks::postCard($post, true)` — kartu postingan siap pakai.

## Export statis

`php bin/export.php --out=dist` menghasilkan HTML beranda dari `page.php` dan
menyalin aset tema aktif ke `dist/theme/<nama>/assets/`. Landing kustom tetap
tampil sama di hosting statis, termasuk saat memakai `index.html` mandiri.
