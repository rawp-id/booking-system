# Tema kustom

Folder ini membuat landing page bisa ditulis sendiri, tanpa menyentuh inti CMS.

## Cara membuat tema

1. Buat folder `theme/nama-tema/`.
2. Tambahkan `page.php` — file ini wajib ada agar tema terdeteksi.
3. (Opsional) tambahkan `blog-index.php` dan `blog-post.php` untuk tampilan blog.
4. (Opsional) taruh aset di `theme/nama-tema/assets/` dan panggil lewat
   `/theme/nama-tema/assets/...`.
5. Pilih tema di **Admin → Pengaturan → Tema & situs statis**.

Tema boleh memuat CSS/JS hasil build framework apa pun (React, Vue, Astro,
Svelte, Tailwind, dsb.) selama hasil akhirnya berupa file statis di folder tema.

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

`php bin/export.php --out=dist` ikut menyalin tema aktif ke `dist/theme/...`,
sehingga landing kustom tetap tampil sama di hosting statis.
