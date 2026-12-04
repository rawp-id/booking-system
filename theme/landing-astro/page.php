<?php
/**
 * Tema landing Astro — page.php
 *
 * Beranda memakai index.html hasil build Astro (`npm run build` di folder
 * astro/). Konten diambil dari JSON API saat build, lalu dirender statis.
 * Halaman lain tetap memakai layout CMS.
 */
declare(strict_types=1);

use App\Blocks;

if ($isHome && !$is404 && siteStaticHomeForTenant()) {
    if (siteServeStaticHome(__DIR__ . '/index.html', \App\Tenant::basePath())) {
        return;
    }
}

require __DIR__ . '/../../public/_header.php';

if ($is404): ?>
  <section class="section" style="padding-top:80px">
    <div class="container container--narrow" style="text-align:center">
      <span class="eyebrow">404</span>
      <h1 class="hero__title" style="font-size:clamp(2rem,5vw,3.2rem)">Halaman tidak ditemukan</h1>
      <p class="hero__lead" style="margin-inline:auto">Alamat yang Anda buka tidak tersedia atau sudah dipindahkan.</p>
      <div class="button-row" style="justify-content:center">
        <a class="button button--primary" href="<?= h(\App\Cms::homeUrl()) ?>">Kembali ke beranda</a>
        <a class="button button--ghost" href="<?= h(\App\Cms::bookingUrl()) ?>">Booking jadwal</a>
      </div>
    </div>
  </section>
<?php elseif ($blocks): ?>
  <?php foreach ($blocks as $block): ?>
    <?= Blocks::render((string)$block['type'], is_array($block['data'] ?? null) ? $block['data'] : []) ?>
  <?php endforeach; ?>
<?php else: ?>
  <section class="section">
    <div class="container container--narrow">
      <span class="eyebrow"><?= h($siteName) ?></span>
      <h1 class="hero__title" style="font-size:clamp(2rem,5vw,3.2rem)"><?= h($page['title']) ?></h1>
      <?php if (!empty($page['excerpt'])): ?>
        <p class="hero__lead"><?= h($page['excerpt']) ?></p>
      <?php endif; ?>
      <div class="prose"><?= Blocks::sanitizeHtml((string)$page['content']) ?></div>
      <div class="button-row">
        <a class="button button--primary" href="<?= h(\App\Cms::bookingUrl()) ?>"><?= h(\App\Cms::setting('booking_cta_label', 'Booking Sekarang')) ?></a>
      </div>
    </div>
  </section>
<?php endif;

require __DIR__ . '/../../public/_footer.php';
