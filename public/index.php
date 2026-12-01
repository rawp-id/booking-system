<?php
/**
 * public/index.php — front controller situs publik (CMS).
 * Rute: "/" beranda, "/{slug}" halaman, "/booking" halaman booking.
 */
declare(strict_types=1);

require_once __DIR__ . '/../config/env.php';
require_once __DIR__ . '/../src/helpers.php';
require_once __DIR__ . '/../src/Db.php';
require_once __DIR__ . '/../src/Cms.php';
require_once __DIR__ . '/../src/Blocks.php';

use App\Blocks;
use App\Cms;

Cms::install();

// Kompatibilitas callback OAuth Google client lama yang masih mengarah ke /index.php.
if (isset($_GET['code'], $_GET['state']) && !isset($_GET['__route'])) {
    header('Location: /booking.php?' . ($_SERVER['QUERY_STRING'] ?? ''));
    exit;
}

$route = trim((string)($_GET['__route'] ?? $_GET['p'] ?? ''), '/');

// Fallback: tentukan rute dari URL bila server tidak mengirim __route
// (mis. `php -S` tanpa router.php, FallbackResource Apache, atau PATH_INFO).
if ($route === '' && !isset($_GET['__route']) && !isset($_GET['p'])) {
    $uri = (string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?? '/');
    $script = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
    $baseDir = rtrim(str_replace('\\', '/', dirname($script)), '/');
    if ($baseDir === '.' || $baseDir === '/') {
        $baseDir = '';
    }
    $path = $uri;
    if ($baseDir !== '' && ($path === $baseDir || str_starts_with($path, $baseDir . '/'))) {
        $path = substr($path, strlen($baseDir));
    }
    $path = preg_replace('~^/index\.php~', '', $path) ?? $path;
    $route = trim(rawurldecode($path), '/');
}

if ($route === 'booking' || $route === 'booking.php') {
    require __DIR__ . '/booking.php';
    return;
}

$page = $route === '' ? Cms::homePage() : Cms::pageBySlug($route);
$is404 = false;

if (!$page) {
    $is404 = true;
    http_response_code(404);
    $page = [
        'id' => 0,
        'title' => 'Halaman tidak ditemukan',
        'slug' => $route,
        'excerpt' => '',
        'content' => '',
        'template' => 'default',
        'status' => 'published',
        'is_home' => 0,
        'meta_title' => 'Halaman tidak ditemukan',
        'meta_description' => '',
        'og_image' => '',
    ];
}

$blocks = $is404 ? [] : Cms::blocks((int)$page['id']);

$siteName = Cms::setting('site_name', (string)env('APP_NAME', 'Booking Appointment'));
$siteDescription = Cms::setting('site_description');
$pageTitle = trim((string)($page['meta_title'] ?? ''));
if ($pageTitle === '') {
    $pageTitle = (string)$page['title'];
}
$isHome = !$is404 && (int)($page['is_home'] ?? 0) === 1;
$metaTitle = $is404
    ? 'Halaman tidak ditemukan — ' . $siteName
    : ($isHome ? $siteName . ' — ' . Cms::setting('site_tagline') : $pageTitle . ' — ' . $siteName);
$metaDescription = trim((string)($page['meta_description'] ?? ''));
if ($metaDescription === '') {
    $metaDescription = $page['excerpt'] !== '' ? (string)$page['excerpt'] : $siteDescription;
}
$ogImage = Cms::mediaUrl((string)($page['og_image'] ?? ''));
if ($ogImage === '') {
    $ogImage = Cms::mediaUrl(Cms::setting('og_image'));
}

require __DIR__ . '/_header.php';
?>

<?php if ($is404): ?>
  <section class="section" style="padding-top:80px">
    <div class="container container--narrow" style="text-align:center">
      <span class="eyebrow">404</span>
      <h1 class="hero__title" style="font-size:clamp(2rem,5vw,3.2rem)">Halaman tidak ditemukan</h1>
      <p class="hero__lead" style="margin-inline:auto">Alamat yang Anda buka tidak tersedia atau sudah dipindahkan.</p>
      <div class="button-row" style="justify-content:center">
        <a class="button button--primary" href="/">Kembali ke beranda</a>
        <a class="button button--ghost" href="<?= h(Cms::bookingUrl()) ?>">Booking jadwal</a>
      </div>
    </div>
  </section>
<?php else: ?>
  <?php if ($blocks): ?>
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
          <a class="button button--primary" href="<?= h(Cms::bookingUrl()) ?>"><?= h(Cms::setting('booking_cta_label', 'Booking Sekarang')) ?></a>
        </div>
      </div>
    </section>
  <?php endif; ?>
<?php endif; ?>

<?php require __DIR__ . '/_footer.php'; ?>
