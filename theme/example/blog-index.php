<?php
/**
 * Tema contoh — blog-index.php
 * Variabel: $posts, $pagination, $currentPage, $totalPages, $blogTitle,
 *           $blogSubtitle, $metaTitle, $metaDescription, $siteName.
 */
declare(strict_types=1);

use App\Blocks;
use App\Cms;
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($metaTitle) ?></title>
<meta name="description" content="<?= h($metaDescription) ?>">
<link rel="stylesheet" href="<?= h(Cms::url('assets/site.css')) ?>">
<link rel="stylesheet" href="/theme/example/assets/theme.css">
</head>
<body class="theme-example">
<header class="tx-header">
  <div class="tx-wrap tx-header__inner">
    <a class="tx-brand" href="<?= h(\App\Cms::homeUrl()) ?>"><span class="tx-brand__mark"><?= h(mb_strtoupper(mb_substr($siteName, 0, 1))) ?></span><span><?= h($siteName) ?></span></a>
    <nav class="tx-nav" aria-label="Navigasi utama">
      <a href="<?= h(\App\Cms::homeUrl()) ?>">Beranda</a>
      <a class="is-active" href="<?= h(Cms::blogUrl()) ?>"><?= h($blogTitle) ?></a>
    </nav>
    <a class="button button--primary" href="<?= h(Cms::bookingUrl()) ?>"><?= h(Cms::setting('booking_cta_label', 'Booking Sekarang')) ?></a>
  </div>
</header>

<main>
  <section class="tx-section">
    <div class="tx-wrap">
      <span class="eyebrow"><?= h($siteName) ?></span>
      <h1 class="tx-title"><?= h($blogTitle) ?></h1>
      <?php if ($blogSubtitle !== ''): ?><p class="tx-lead"><?= h($blogSubtitle) ?></p><?php endif; ?>

      <?php if (!$posts): ?>
        <div class="empty-state">Belum ada postingan yang diterbitkan.</div>
      <?php else: ?>
        <div class="post-grid">
          <?php foreach ($posts as $post): ?><?= Blocks::postCard($post, true) ?><?php endforeach; ?>
        </div>

        <?php if ($totalPages > 1): ?>
          <nav class="pagination" aria-label="Halaman blog">
            <?php if ($currentPage > 1): ?>
              <a class="pagination__link" href="<?= h(Cms::blogPageUrl($currentPage - 1)) ?>">← Sebelumnya</a>
            <?php else: ?>
              <span class="pagination__link is-disabled">← Sebelumnya</span>
            <?php endif; ?>
            <span class="pagination__info">Halaman <?= $currentPage ?> dari <?= $totalPages ?></span>
            <?php if ($currentPage < $totalPages): ?>
              <a class="pagination__link" href="<?= h(Cms::blogPageUrl($currentPage + 1)) ?>">Berikutnya →</a>
            <?php else: ?>
              <span class="pagination__link is-disabled">Berikutnya →</span>
            <?php endif; ?>
          </nav>
        <?php endif; ?>
      <?php endif; ?>
    </div>
  </section>
</main>

<footer class="tx-footer">
  <div class="tx-wrap tx-footer__inner">
    <span>© <?= date('Y') ?> <?= h($siteName) ?></span>
    <a href="<?= h(\App\Cms::homeUrl()) ?>">Beranda</a>
  </div>
</footer>
</body>
</html>
