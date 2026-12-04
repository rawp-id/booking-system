<?php
/**
 * Tema contoh — page.php
 *
 * Variabel yang tersedia:
 *   $page            array data halaman (title, slug, excerpt, content, ...)
 *   $blocks          array blok aktif (id, type, data)
 *   $siteName        nama situs
 *   $metaTitle       judul <title>
 *   $metaDescription meta description
 *   $ogImage         URL gambar OG
 *   $isHome          bool
 *   $is404           bool
 *   $navPages        array halaman navigasi
 *   $socials         array label => URL
 *
 * Anda bebas mengganti markup, CSS, atau memuat framework frontend apa pun.
 * Aset tema ini tersedia di /theme/example/assets/.
 */
declare(strict_types=1);

use App\Blocks;
use App\Cms;

$cssSite = Cms::url('assets/site.css');
$cssTheme = '/theme/example/assets/theme.css';
$bookingLabel = Cms::setting('booking_cta_label', 'Booking Sekarang');
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($metaTitle) ?></title>
<meta name="description" content="<?= h($metaDescription) ?>">
<meta property="og:type" content="website">
<meta property="og:title" content="<?= h($metaTitle) ?>">
<meta property="og:description" content="<?= h($metaDescription) ?>">
<?php if ($ogImage !== ''): ?><meta property="og:image" content="<?= h($ogImage) ?>"><?php endif; ?>
<link rel="stylesheet" href="<?= h($cssSite) ?>">
<link rel="stylesheet" href="<?= h($cssTheme) ?>">
</head>
<body class="theme-example">
<header class="tx-header">
  <div class="tx-wrap tx-header__inner">
    <a class="tx-brand" href="<?= h(\App\Cms::homeUrl()) ?>">
      <span class="tx-brand__mark"><?= h(mb_strtoupper(mb_substr($siteName, 0, 1))) ?></span>
      <span><?= h($siteName) ?></span>
    </a>
    <nav class="tx-nav" aria-label="Navigasi utama">
      <a href="<?= h(\App\Cms::homeUrl()) ?>">Beranda</a>
      <?php foreach ($navPages as $navPage): ?>
        <a href="<?= h(Cms::pageUrl($navPage)) ?>"><?= h($navPage['title']) ?></a>
      <?php endforeach; ?>
      <?php if (Cms::postsCount(true) > 0): ?>
        <a href="<?= h(Cms::blogUrl()) ?>"><?= h(Cms::setting('blog_title', 'Blog')) ?></a>
      <?php endif; ?>
    </nav>
    <a class="button button--primary" href="<?= h(Cms::bookingUrl()) ?>"><?= h($bookingLabel) ?></a>
  </div>
</header>

<main>
<?php if ($is404): ?>
  <section class="tx-section">
    <div class="tx-wrap">
      <span class="eyebrow">404</span>
      <h1 class="tx-title">Halaman tidak ditemukan</h1>
      <p class="tx-lead">Alamat yang Anda buka tidak tersedia atau sudah dipindahkan.</p>
      <a class="button button--primary" href="<?= h(\App\Cms::homeUrl()) ?>">Kembali ke beranda</a>
    </div>
  </section>
<?php elseif ($blocks): ?>
  <?php foreach ($blocks as $block): ?>
    <?= Blocks::render((string)$block['type'], is_array($block['data'] ?? null) ? $block['data'] : []) ?>
  <?php endforeach; ?>
<?php else: ?>
  <section class="tx-section">
    <div class="tx-wrap">
      <span class="eyebrow"><?= h($siteName) ?></span>
      <h1 class="tx-title"><?= h($page['title']) ?></h1>
      <?php if (!empty($page['excerpt'])): ?><p class="tx-lead"><?= h($page['excerpt']) ?></p><?php endif; ?>
      <div class="prose"><?= Blocks::sanitizeHtml((string)$page['content']) ?></div>
    </div>
  </section>
<?php endif; ?>
</main>

<footer class="tx-footer">
  <div class="tx-wrap tx-footer__inner">
    <span>© <?= date('Y') ?> <?= h($siteName) ?></span>
    <nav class="tx-footer__links">
      <?php foreach ($socials as $label => $url): ?>
        <?php if ($url !== ''): ?><a href="<?= h($url) ?>" target="_blank" rel="noopener"><?= h($label) ?></a><?php endif; ?>
      <?php endforeach; ?>
    </nav>
  </div>
</footer>
</body>
</html>
