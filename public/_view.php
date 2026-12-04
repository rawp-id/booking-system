<?php
/**
 * public/_view.php — render situs publik.
 * Dipakai front controller (public/index.php) dan exporter statis (bin/export.php)
 * supaya HTML yang dihasilkan selalu sama.
 */
declare(strict_types=1);

use App\Blocks;
use App\Cms;

/** Data halaman 404 standar. */
function siteNotFoundPage(string $slug = ''): array
{
    return [
        'id' => 0,
        'title' => 'Halaman tidak ditemukan',
        'slug' => $slug,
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

/** Meta dasar untuk sebuah halaman. */
function sitePageMeta(array $page, bool $is404 = false): array
{
    $siteName = Cms::setting('site_name', (string)env('APP_NAME', 'Booking Appointment'));
    $pageTitle = trim((string)($page['meta_title'] ?? ''));
    if ($pageTitle === '') {
        $pageTitle = (string)($page['title'] ?? '');
    }
    $isHome = !$is404 && (int)($page['is_home'] ?? 0) === 1;
    $tagline = trim(Cms::setting('site_tagline'));
    $homeTitle = $tagline !== '' ? $siteName . ' — ' . $tagline : $siteName;
    $metaTitle = $is404
        ? 'Halaman tidak ditemukan — ' . $siteName
        : ($isHome ? $homeTitle : $pageTitle . ' — ' . $siteName);

    $metaDescription = trim((string)($page['meta_description'] ?? ''));
    if ($metaDescription === '') {
        $excerpt = trim((string)($page['excerpt'] ?? ''));
        $metaDescription = $excerpt !== '' ? $excerpt : Cms::setting('site_description');
    }

    $ogImage = Cms::mediaUrl((string)($page['og_image'] ?? ''));
    if ($ogImage === '') {
        $ogImage = Cms::mediaUrl(Cms::setting('og_image'));
    }

    return [
        'siteName' => $siteName,
        'metaTitle' => $metaTitle,
        'metaDescription' => $metaDescription,
        'ogImage' => $ogImage,
        'isHome' => $isHome,
    ];
}

/**
 * Sajikan beranda HTML statis dengan ETag. True bila output sudah dikirim.
 * Dipakai front controller (jalur cepat) dan exporter/tema.
 */
function siteServeStaticHome(string $file, string $base = ''): bool
{
    if (!is_file($file)) {
        return false;
    }

    $base = rtrim($base, '/');
    $mtime = (int)filemtime($file);
    $size = (int)filesize($file);
    $etag = '"' . dechex($mtime) . '-' . dechex($size) . ($base !== '' ? '-' . dechex(crc32($base)) : '') . '"';
    $lastModified = gmdate('D, d M Y H:i:s', $mtime) . ' GMT';

    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: public, max-age=60, must-revalidate');
    header('ETag: ' . $etag);
    header('Last-Modified: ' . $lastModified);

    $ifNoneMatch = trim((string)($_SERVER['HTTP_IF_NONE_MATCH'] ?? ''));
    $ifModifiedSince = trim((string)($_SERVER['HTTP_IF_MODIFIED_SINCE'] ?? ''));
    $notModified = $ifNoneMatch === $etag
        || ($ifNoneMatch === '' && $ifModifiedSince !== '' && (int)strtotime($ifModifiedSince) >= $mtime);

    if ($notModified) {
        http_response_code(304);
        return true;
    }

    if ($base === '') {
        header('Content-Length: ' . $size);
        readfile($file);
        return true;
    }

    // Tema statis dibangun untuk root domain. Saat dipakai oleh tenant
    // (/b/{slug}) atau export, tulis ulang tautan root-relative ke prefix
    // bisnis agar navigasi tetap berada di situs yang benar.
    $html = (string)file_get_contents($file);
    $html = preg_replace('~(\b(?:href|src|action)=")/(?!/)~i', '$1' . $base . '/', $html) ?? $html;
    header('Content-Length: ' . strlen($html));
    echo $html;
    return true;
}

/** Beranda statis tema hanya untuk bisnis default agar tidak menimpa CMS tenant. */
function siteStaticHomeForTenant(): bool
{
    $default = \App\Tenant::defaultBusiness();
    return $default !== null && \App\Tenant::id() === (int)$default['id'];
}

/** Halaman CMS (beranda, halaman biasa, atau 404). */
function siteRenderPage(array $page, array $blocks = [], bool $is404 = false): string
{
    $meta = sitePageMeta($page, $is404);
    $siteName = $meta['siteName'];
    $metaTitle = $meta['metaTitle'];
    $metaDescription = $meta['metaDescription'];
    $ogImage = $meta['ogImage'];
    $isHome = $meta['isHome'];
    $isBlog = false;
    $navPages = Cms::navPages();
    $socials = [
        'Instagram' => Cms::setting('social_instagram'),
        'Facebook'  => Cms::setting('social_facebook'),
        'TikTok'    => Cms::setting('social_tiktok'),
        'YouTube'   => Cms::setting('social_youtube'),
        'X'         => Cms::setting('social_x'),
    ];

    $theme = Cms::themeFile('page.php');

    ob_start();
    if ($theme !== null) {
        require $theme;
    } else {
        require __DIR__ . '/_header.php';

        if ($is404): ?>
          <section class="section" style="padding-top:80px">
            <div class="container container--narrow" style="text-align:center">
              <span class="eyebrow">404</span>
              <h1 class="hero__title" style="font-size:clamp(2rem,5vw,3.2rem)">Halaman tidak ditemukan</h1>
              <p class="hero__lead" style="margin-inline:auto">Alamat yang Anda buka tidak tersedia atau sudah dipindahkan.</p>
              <div class="button-row" style="justify-content:center">
                <a class="button button--primary" href="<?= h(Cms::homeUrl()) ?>">Kembali ke beranda</a>
                <a class="button button--ghost" href="<?= h(Cms::bookingUrl()) ?>">Booking jadwal</a>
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
                <a class="button button--primary" href="<?= h(Cms::bookingUrl()) ?>"><?= h(Cms::setting('booking_cta_label', 'Booking Sekarang')) ?></a>
              </div>
            </div>
          </section>
        <?php endif;

        require __DIR__ . '/_footer.php';
    }
    return (string)ob_get_clean();
}

/** Daftar postingan blog. */
function siteRenderBlogIndex(array $posts, array $pagination = []): string
{
    $siteName = Cms::setting('site_name', (string)env('APP_NAME', 'Booking Appointment'));
    $blogTitle = Cms::setting('blog_title', 'Blog');
    $blogSubtitle = Cms::setting('blog_subtitle');
    $metaTitle = $blogTitle . ' — ' . $siteName;
    $metaDescription = $blogSubtitle !== '' ? $blogSubtitle : Cms::setting('site_description');
    $ogImage = Cms::mediaUrl(Cms::setting('og_image'));
    $isHome = false;
    $isBlog = true;
    $is404 = false;
    $page = [
        'id' => 0,
        'title' => $blogTitle,
        'slug' => 'blog',
        'excerpt' => $blogSubtitle,
        'content' => '',
        'template' => 'default',
        'status' => 'published',
        'is_home' => 0,
        'meta_title' => $blogTitle,
        'meta_description' => $metaDescription,
        'og_image' => '',
    ];
    $navPages = Cms::navPages();
    $socials = [
        'Instagram' => Cms::setting('social_instagram'),
        'Facebook'  => Cms::setting('social_facebook'),
        'TikTok'    => Cms::setting('social_tiktok'),
        'YouTube'   => Cms::setting('social_youtube'),
        'X'         => Cms::setting('social_x'),
    ];

    $currentPage = max(1, (int)($pagination['page'] ?? 1));
    $totalPages = max(1, (int)($pagination['pages'] ?? 1));

    $theme = Cms::themeFile('blog-index.php');

    ob_start();
    if ($theme !== null) {
        require $theme;
    } else {
        require __DIR__ . '/_header.php';
        ?>
        <section class="section">
          <div class="container">
            <div class="section__head">
              <span class="eyebrow"><?= h($siteName) ?></span>
              <h1 class="section__title"><?= h($blogTitle) ?></h1>
              <?php if ($blogSubtitle !== ''): ?><p class="section__subtitle"><?= h($blogSubtitle) ?></p><?php endif; ?>
            </div>

            <?php if (!$posts): ?>
              <div class="empty-state">Belum ada postingan yang diterbitkan.</div>
            <?php else: ?>
              <div class="post-grid">
                <?php foreach ($posts as $post): ?>
                  <?= Blocks::postCard($post, true) ?>
                <?php endforeach; ?>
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
        <?php
        require __DIR__ . '/_footer.php';
    }
    return (string)ob_get_clean();
}

/** Satu postingan blog. */
function siteRenderPost(array $post): string
{
    $siteName = Cms::setting('site_name', (string)env('APP_NAME', 'Booking Appointment'));
    $title = (string)($post['title'] ?? '');
    $metaTitle = trim((string)($post['meta_title'] ?? ''));
    if ($metaTitle === '') {
        $metaTitle = $title;
    }
    $metaTitle .= ' — ' . $siteName;

    $metaDescription = trim((string)($post['meta_description'] ?? ''));
    if ($metaDescription === '') {
        $metaDescription = trim((string)($post['excerpt'] ?? ''));
    }
    if ($metaDescription === '') {
        $metaDescription = Cms::excerpt((string)($post['content'] ?? ''), 160);
    }

    $ogImage = Cms::mediaUrl((string)($post['og_image'] ?? ''));
    if ($ogImage === '') {
        $ogImage = Cms::mediaUrl((string)($post['cover'] ?? ''));
    }
    if ($ogImage === '') {
        $ogImage = Cms::mediaUrl(Cms::setting('og_image'));
    }

    $isHome = false;
    $isBlog = true;
    $is404 = false;
    $page = [
        'id' => 0,
        'title' => $title,
        'slug' => 'blog/' . (string)($post['slug'] ?? ''),
        'excerpt' => (string)($post['excerpt'] ?? ''),
        'content' => '',
        'template' => 'default',
        'status' => 'published',
        'is_home' => 0,
        'meta_title' => $title,
        'meta_description' => $metaDescription,
        'og_image' => (string)($post['og_image'] ?? ''),
    ];
    $navPages = Cms::navPages();
    $socials = [
        'Instagram' => Cms::setting('social_instagram'),
        'Facebook'  => Cms::setting('social_facebook'),
        'TikTok'    => Cms::setting('social_tiktok'),
        'YouTube'   => Cms::setting('social_youtube'),
        'X'         => Cms::setting('social_x'),
    ];

    $cover = Cms::mediaUrl((string)($post['cover'] ?? ''));
    $date = Cms::formatDate((string)($post['published_at'] ?: ($post['created_at'] ?? '')));
    $category = trim((string)($post['category'] ?? ''));
    $tags = is_array($post['tags'] ?? null) ? $post['tags'] : Cms::splitTags((string)($post['tags'] ?? ''));

    $theme = Cms::themeFile('blog-post.php');

    ob_start();
    if ($theme !== null) {
        require $theme;
    } else {
        require __DIR__ . '/_header.php';
        ?>
        <article class="section post">
          <div class="container container--narrow">
            <div class="post__head">
              <a class="post__back" href="<?= h(Cms::blogUrl()) ?>">← <?= h(Cms::setting('blog_title', 'Blog')) ?></a>
              <h1 class="post__title"><?= h($title) ?></h1>
              <?php if ($category !== '' || $date !== ''): ?>
                <div class="post__meta">
                  <?php if ($category !== ''): ?><span class="post-card__category"><?= h($category) ?></span><?php endif; ?>
                  <?php if ($date !== ''): ?><time datetime="<?= h((string)($post['published_at'] ?? '')) ?>"><?= h($date) ?></time><?php endif; ?>
                </div>
              <?php endif; ?>
            </div>

            <?php if ($cover !== ''): ?>
              <figure class="post__cover"><img src="<?= h($cover) ?>" alt="<?= h($title) ?>" loading="eager"></figure>
            <?php endif; ?>

            <div class="prose post__content"><?= Blocks::sanitizeHtml((string)($post['content'] ?? '')) ?></div>

            <?php if ($tags): ?>
              <div class="post__tags">
                <?php foreach ($tags as $tag): ?><span class="post__tag">#<?= h($tag) ?></span><?php endforeach; ?>
              </div>
            <?php endif; ?>

            <div class="post__footer">
              <a class="button button--ghost" href="<?= h(Cms::blogUrl()) ?>">← Semua postingan</a>
              <a class="button button--primary" href="<?= h(Cms::bookingUrl()) ?>"><?= h(Cms::setting('booking_cta_label', 'Booking Sekarang')) ?></a>
            </div>
          </div>
        </article>
        <?php
        require __DIR__ . '/_footer.php';
    }
    return (string)ob_get_clean();
}
