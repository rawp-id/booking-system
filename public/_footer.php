<?php
declare(strict_types=1);

use App\Cms;

$siteName = $siteName ?? Cms::setting('site_name');
$navPages = $navPages ?? Cms::navPages();
$socials = $socials ?? [
    'Instagram' => Cms::setting('social_instagram'),
    'Facebook'  => Cms::setting('social_facebook'),
    'TikTok'    => Cms::setting('social_tiktok'),
    'YouTube'   => Cms::setting('social_youtube'),
    'X'         => Cms::setting('social_x'),
];
$footerText = Cms::setting('footer_text');
if ($footerText === '') {
    $footerText = Cms::setting('site_description');
}
$contactEmail = Cms::setting('contact_email');
$contactPhone = Cms::setting('contact_phone');
$contactAddress = Cms::setting('contact_address');
$contactHours = Cms::setting('contact_hours');
$bookingLabel = Cms::setting('booking_cta_label', 'Booking Sekarang');
?>
</main>
<footer class="site-footer">
  <div class="container site-footer__grid">
    <div class="site-footer__brand">
      <a class="brand" href="<?= h(Cms::homeUrl()) ?>">
        <span class="brand__mark"><?= h(mb_strtoupper(mb_substr($siteName, 0, 1))) ?></span>
        <span class="brand__name"><?= h($siteName) ?></span>
      </a>
      <?php if ($footerText !== ''): ?><p><?= h($footerText) ?></p><?php endif; ?>
      <a class="button button--primary" href="<?= h(Cms::bookingUrl()) ?>"><?= h($bookingLabel) ?></a>
    </div>

    <div class="site-footer__col">
      <h4>Halaman</h4>
      <ul>
        <li><a href="<?= h(Cms::homeUrl()) ?>">Beranda</a></li>
        <?php foreach ($navPages as $navPage): ?>
          <li><a href="<?= h(Cms::pageUrl($navPage)) ?>"><?= h($navPage['title']) ?></a></li>
        <?php endforeach; ?>
        <?php if (Cms::postsCount(true) > 0): ?>
          <li><a href="<?= h(Cms::blogUrl()) ?>"><?= h(Cms::setting('blog_title', 'Blog')) ?></a></li>
        <?php endif; ?>
      </ul>
    </div>

    <div class="site-footer__col">
      <h4>Kontak</h4>
      <ul>
        <?php if ($contactEmail !== ''): ?><li><a href="mailto:<?= h($contactEmail) ?>"><?= h($contactEmail) ?></a></li><?php endif; ?>
        <?php if ($contactPhone !== ''): ?><li><a href="tel:<?= h(preg_replace('/[^\d+]/', '', $contactPhone)) ?>"><?= h($contactPhone) ?></a></li><?php endif; ?>
        <?php if ($contactAddress !== ''): ?><li><?= h($contactAddress) ?></li><?php endif; ?>
        <?php if ($contactHours !== ''): ?><li><?= h($contactHours) ?></li><?php endif; ?>
      </ul>
    </div>

    <?php $activeSocials = array_filter($socials); ?>
    <?php if ($activeSocials): ?>
      <div class="site-footer__col">
        <h4>Ikuti</h4>
        <ul>
          <?php foreach ($activeSocials as $label => $url): ?>
            <li><a href="<?= h($url) ?>" target="_blank" rel="noopener"><?= h($label) ?></a></li>
          <?php endforeach; ?>
        </ul>
      </div>
    <?php endif; ?>
  </div>

  <div class="container site-footer__bottom">
    <span>© <?= date('Y') ?> <?= h($siteName) ?>. Semua hak dilindungi.</span>
    <span class="site-footer__meta">CMS + Booking · <a href="<?= h(Cms::bookingUrl()) ?>">Jadwalkan sesi</a></span>
  </div>
</footer>

<script>
(function () {
  var toggle = document.getElementById('navToggle');
  var nav = document.getElementById('siteNav');
  if (!toggle || !nav) return;
  toggle.addEventListener('click', function () {
    var open = nav.classList.toggle('is-open');
    toggle.classList.toggle('is-open', open);
    toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
  });
  nav.addEventListener('click', function (e) {
    if (e.target.closest('a') && window.innerWidth <= 820) {
      nav.classList.remove('is-open');
      toggle.classList.remove('is-open');
      toggle.setAttribute('aria-expanded', 'false');
    }
  });
})();
</script>
</body>
</html>
