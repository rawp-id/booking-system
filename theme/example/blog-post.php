<?php
/**
 * Tema contoh — blog-post.php
 * Variabel: $post, $cover, $date, $category, $tags, $metaTitle,
 *           $metaDescription, $siteName, $page.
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
      <a class="is-active" href="<?= h(Cms::blogUrl()) ?>"><?= h(Cms::setting('blog_title', 'Blog')) ?></a>
    </nav>
    <a class="button button--primary" href="<?= h(Cms::bookingUrl()) ?>"><?= h(Cms::setting('booking_cta_label', 'Booking Sekarang')) ?></a>
  </div>
</header>

<main>
  <article class="tx-section">
    <div class="tx-wrap tx-article">
      <a class="post__back" href="<?= h(Cms::blogUrl()) ?>">← <?= h(Cms::setting('blog_title', 'Blog')) ?></a>
      <h1 class="tx-title"><?= h($post['title']) ?></h1>
      <div class="post__meta">
        <?php if ($category !== ''): ?><span class="post-card__category"><?= h($category) ?></span><?php endif; ?>
        <?php if ($date !== ''): ?><time datetime="<?= h((string)($post['published_at'] ?? '')) ?>"><?= h($date) ?></time><?php endif; ?>
      </div>

      <?php if ($cover !== ''): ?>
        <figure class="post__cover"><img src="<?= h($cover) ?>" alt="<?= h($post['title']) ?>"></figure>
      <?php endif; ?>

      <div class="prose post__content"><?= Blocks::sanitizeHtml((string)$post['content']) ?></div>

      <?php if ($tags): ?>
        <div class="post__tags">
          <?php foreach ($tags as $tag): ?><span class="post__tag">#<?= h($tag) ?></span><?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </article>
</main>

<footer class="tx-footer">
  <div class="tx-wrap tx-footer__inner">
    <span>© <?= date('Y') ?> <?= h($siteName) ?></span>
    <a href="<?= h(Cms::blogUrl()) ?>">Semua postingan</a>
  </div>
</footer>
</body>
</html>
