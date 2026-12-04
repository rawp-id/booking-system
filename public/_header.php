<?php
declare(strict_types=1);

use App\Cms;

$siteName = $siteName ?? Cms::setting('site_name', (string)env('APP_NAME', 'Booking Appointment'));
$metaTitle = $metaTitle ?? $siteName;
$metaDescription = $metaDescription ?? Cms::setting('site_description');
$ogImage = $ogImage ?? Cms::mediaUrl(Cms::setting('og_image'));
$page = $page ?? ['slug' => '', 'is_home' => 0, 'template' => 'default'];
$isHome = $isHome ?? false;
$is404 = $is404 ?? false;
$isBlog = $isBlog ?? false;
$primary = Cms::setting('primary_color', '#0f766e');
if (!preg_match('/^#[0-9a-f]{6}$/i', $primary)) {
    $primary = '#0f766e';
}
$logo = Cms::mediaUrl(Cms::setting('logo'));
$favicon = Cms::mediaUrl(Cms::setting('favicon'));
$navPages = Cms::navPages();
$currentSlug = (string)($page['slug'] ?? '');
$template = (string)($page['template'] ?? 'default');
$bookingLabel = Cms::setting('booking_cta_label', 'Booking Sekarang');
$socials = [
    'Instagram' => Cms::setting('social_instagram'),
    'Facebook'  => Cms::setting('social_facebook'),
    'TikTok'    => Cms::setting('social_tiktok'),
    'YouTube'   => Cms::setting('social_youtube'),
    'X'         => Cms::setting('social_x'),
];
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
<?php if ($favicon !== ''): ?><link rel="icon" href="<?= h($favicon) ?>"><?php endif; ?>
<link rel="stylesheet" href="<?= h(Cms::url('assets/site.css')) ?>">
<style>:root{--brand:<?= h($primary) ?>}</style>
</head>
<body class="template-<?= h($template) ?><?= $isHome ? ' is-home' : '' ?><?= $isBlog ? ' is-blog' : '' ?>">
<a class="skip-link" href="#main">Lewati ke konten</a>
<header class="site-header" id="siteHeader">
  <div class="container site-header__inner">
    <a class="brand" href="<?= h(Cms::homeUrl()) ?>" aria-label="<?= h($siteName) ?> — beranda">
      <?php if ($logo !== ''): ?>
        <img class="brand__logo" src="<?= h($logo) ?>" alt="<?= h($siteName) ?>">
      <?php else: ?>
        <span class="brand__mark"><?= h(mb_strtoupper(mb_substr($siteName, 0, 1))) ?></span>
        <span class="brand__name"><?= h($siteName) ?></span>
      <?php endif; ?>
    </a>

    <nav class="site-nav" id="siteNav" aria-label="Navigasi utama">
      <a class="site-nav__link <?= $isHome ? 'is-active' : '' ?>" href="<?= h(Cms::homeUrl()) ?>">Beranda</a>
      <?php foreach ($navPages as $navPage): ?>
        <a class="site-nav__link <?= $currentSlug === $navPage['slug'] ? 'is-active' : '' ?>" href="<?= h(Cms::pageUrl($navPage)) ?>"><?= h($navPage['title']) ?></a>
      <?php endforeach; ?>
      <?php if (Cms::postsCount(true) > 0): ?>
        <a class="site-nav__link <?= $isBlog ? 'is-active' : '' ?>" href="<?= h(Cms::blogUrl()) ?>"><?= h(Cms::setting('blog_title', 'Blog')) ?></a>
      <?php endif; ?>
      <a class="button button--primary site-nav__cta" href="<?= h(Cms::bookingUrl()) ?>"><?= h($bookingLabel) ?></a>
    </nav>

    <button type="button" class="nav-toggle" id="navToggle" aria-expanded="false" aria-controls="siteNav" aria-label="Buka menu">
      <span></span><span></span><span></span>
    </button>
  </div>
</header>
<main id="main">
