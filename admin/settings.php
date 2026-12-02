<?php
/**
 * admin/settings.php — pengaturan situs.
 */
declare(strict_types=1);

require_once __DIR__ . '/_init.php';
requireAdmin();

use App\Cms;

$notice = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!adminCsrfValid()) {
        $error = 'Sesi tidak valid. Muat ulang halaman lalu coba lagi.';
    } else {
        try {
            Cms::saveSettings($_POST);
            $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));
            header('Location: settings.php?saved=1');
            exit;
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }
    }
}

if (isset($_GET['saved'])) {
    $notice = 'Pengaturan disimpan.';
}

$s = Cms::settings();
$color = preg_match('/^#[0-9a-f]{6}$/i', (string)$s['primary_color']) ? (string)$s['primary_color'] : '#0f766e';
$themes = Cms::themes();

require __DIR__ . '/_header.php';
?>
<div class="page-title-row">
  <div>
    <h2>Pengaturan situs</h2>
    <p class="sub">Identitas, kontak, sosial, dan SEO yang dipakai di seluruh halaman publik.</p>
  </div>
  <div class="actions-row">
    <a class="btn" href="/" target="_blank" rel="noopener">Lihat situs</a>
  </div>
</div>

<?php if ($notice): ?><div class="alert ok"><?= h($notice) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert err"><?= h($error) ?></div><?php endif; ?>

<form method="post">
  <?= adminCsrfInput() ?>

  <div class="two-col">
    <div class="card">
      <h3 style="margin:0 0 14px">Identitas</h3>
      <div class="field" style="margin-bottom:12px">
        <label for="siteName">Nama situs</label>
        <input id="siteName" name="site_name" value="<?= h($s['site_name']) ?>" required>
      </div>
      <div class="field" style="margin-bottom:12px">
        <label for="siteTagline">Tagline</label>
        <input id="siteTagline" name="site_tagline" value="<?= h($s['site_tagline']) ?>">
      </div>
      <div class="field" style="margin-bottom:12px">
        <label for="siteDesc">Deskripsi singkat</label>
        <textarea id="siteDesc" name="site_description" style="min-height:70px"><?= h($s['site_description']) ?></textarea>
      </div>
      <div class="field" style="margin-bottom:12px">
        <label for="logo">Logo</label>
        <div class="media-field">
          <input id="logo" name="logo" value="<?= h($s['logo']) ?>" placeholder="uploads/logo.png">
          <button type="button" class="btn small" data-media-open="logo">Pilih</button>
        </div>
        <div class="help">Kosongkan untuk memakai nama situs sebagai logo teks.</div>
      </div>
      <div class="field" style="margin-bottom:12px">
        <label for="favicon">Favicon</label>
        <div class="media-field">
          <input id="favicon" name="favicon" value="<?= h($s['favicon']) ?>" placeholder="uploads/favicon.png">
          <button type="button" class="btn small" data-media-open="favicon">Pilih</button>
        </div>
      </div>
      <div class="field">
        <label for="primaryColor">Warna utama</label>
        <input id="primaryColor" type="color" name="primary_color" value="<?= h($color) ?>" style="max-width:72px;padding:4px">
        <div class="help">Dipakai untuk tombol dan aksen situs publik.</div>
      </div>
    </div>

    <div class="card">
      <h3 style="margin:0 0 14px">Kontak</h3>
      <div class="field" style="margin-bottom:12px">
        <label for="contactEmail">Email</label>
        <input id="contactEmail" type="email" name="contact_email" value="<?= h($s['contact_email']) ?>">
      </div>
      <div class="field" style="margin-bottom:12px">
        <label for="contactPhone">Telepon</label>
        <input id="contactPhone" name="contact_phone" value="<?= h($s['contact_phone']) ?>">
      </div>
      <div class="field" style="margin-bottom:12px">
        <label for="contactWa">Nomor WhatsApp</label>
        <input id="contactWa" name="contact_whatsapp" value="<?= h($s['contact_whatsapp']) ?>" placeholder="62812...">
        <div class="help">Format internasional tanpa tanda +, spasi, atau strip.</div>
      </div>
      <div class="field" style="margin-bottom:12px">
        <label for="contactAddress">Alamat</label>
        <textarea id="contactAddress" name="contact_address" style="min-height:64px"><?= h($s['contact_address']) ?></textarea>
      </div>
      <div class="field" style="margin-bottom:12px">
        <label for="contactHours">Jam operasional</label>
        <input id="contactHours" name="contact_hours" value="<?= h($s['contact_hours']) ?>">
      </div>
      <div class="field">
        <label for="mapsEmbed">Embed peta (HTML iframe)</label>
        <textarea id="mapsEmbed" class="code" name="maps_embed" style="min-height:90px"><?= h($s['maps_embed']) ?></textarea>
      </div>
    </div>
  </div>

  <div class="two-col">
    <div class="card">
      <h3 style="margin:0 0 14px">Sosial media</h3>
      <div class="field" style="margin-bottom:12px">
        <label for="ig">Instagram</label>
        <input id="ig" name="social_instagram" value="<?= h($s['social_instagram']) ?>" placeholder="https://instagram.com/...">
      </div>
      <div class="field" style="margin-bottom:12px">
        <label for="fb">Facebook</label>
        <input id="fb" name="social_facebook" value="<?= h($s['social_facebook']) ?>" placeholder="https://facebook.com/...">
      </div>
      <div class="field" style="margin-bottom:12px">
        <label for="tiktok">TikTok</label>
        <input id="tiktok" name="social_tiktok" value="<?= h($s['social_tiktok']) ?>" placeholder="https://tiktok.com/@...">
      </div>
      <div class="field" style="margin-bottom:12px">
        <label for="yt">YouTube</label>
        <input id="yt" name="social_youtube" value="<?= h($s['social_youtube']) ?>" placeholder="https://youtube.com/...">
      </div>
      <div class="field">
        <label for="x">X / Twitter</label>
        <input id="x" name="social_x" value="<?= h($s['social_x']) ?>" placeholder="https://x.com/...">
      </div>
    </div>

    <div class="card">
      <h3 style="margin:0 0 14px">Booking</h3>
      <div class="field" style="margin-bottom:12px">
        <label for="ctaLabel">Label tombol booking</label>
        <input id="ctaLabel" name="booking_cta_label" value="<?= h($s['booking_cta_label']) ?>">
      </div>
      <div class="field" style="margin-bottom:12px">
        <label for="bookingUrl">URL halaman booking</label>
        <input id="bookingUrl" name="booking_url" value="<?= h($s['booking_url']) ?>" placeholder="booking">
        <div class="help">Gunakan <code>booking</code> untuk halaman bawaan, atau URL lengkap.</div>
      </div>
      <div class="field">
        <label for="footerText">Teks footer</label>
        <textarea id="footerText" name="footer_text" style="min-height:70px"><?= h($s['footer_text']) ?></textarea>
        <div class="help">Kosongkan untuk teks otomatis.</div>
      </div>
    </div>
  </div>

  <div class="two-col">
    <div class="card">
      <h3 style="margin:0 0 14px">Blog</h3>
      <div class="field" style="margin-bottom:12px">
        <label for="blogTitle">Judul halaman blog</label>
        <input id="blogTitle" name="blog_title" value="<?= h($s['blog_title']) ?>">
      </div>
      <div class="field" style="margin-bottom:12px">
        <label for="blogSubtitle">Deskripsi blog</label>
        <textarea id="blogSubtitle" name="blog_subtitle" style="min-height:64px"><?= h($s['blog_subtitle']) ?></textarea>
      </div>
      <div class="field">
        <label for="blogPerPage">Postingan per halaman</label>
        <input id="blogPerPage" type="number" min="1" max="48" name="blog_per_page" value="<?= h($s['blog_per_page']) ?>">
        <div class="help">Dipakai untuk daftar <code>/blog</code> dan pagination.</div>
      </div>
    </div>

    <div class="card">
      <h3 style="margin:0 0 14px">Tema &amp; situs statis</h3>
      <div class="field" style="margin-bottom:12px">
        <label for="activeTheme">Tema landing</label>
        <select id="activeTheme" name="active_theme">
          <option value="" <?= $s['active_theme'] === '' ? 'selected' : '' ?>>Bawaan CMS</option>
          <?php foreach ($themes as $themeName): ?>
            <option value="<?= h($themeName) ?>" <?= $s['active_theme'] === $themeName ? 'selected' : '' ?>><?= h($themeName) ?></option>
          <?php endforeach; ?>
        </select>
        <div class="help">Taruh tema kustom di <code>theme/&lt;nama&gt;/page.php</code>. Untuk landing mandiri, simpan CSS/JS di <code>index.html</code> dan sajikan lewat <code>page.php</code> saat <code>$isHome</code>. Contoh: <code>theme/landing/</code> atau build Astro di <code>theme/landing-astro/</code>.</div>
      </div>
      <div class="field" style="margin-bottom:12px">
        <label for="staticBookingUrl">URL booking untuk situs statis</label>
        <input id="staticBookingUrl" name="static_booking_url" value="<?= h($s['static_booking_url']) ?>" placeholder="https://app.contoh.com/booking">
        <div class="help">Dipakai saat export statis. Booking tetap butuh server PHP; arahkan ke instance dinamis.</div>
      </div>
      <div class="field">
        <label>Export statis</label>
        <input value="php bin/export.php --out=dist" readonly onclick="this.select()">
        <div class="help">Menghasilkan HTML, aset, dan JSON API di folder <code>dist/</code>.</div>
      </div>
    </div>
  </div>

  <div class="card">
    <h3 style="margin:0 0 14px">SEO</h3>
    <div class="settings-grid">
      <div class="field">
        <label for="seoTitle">Judul default</label>
        <input id="seoTitle" name="seo_default_title" value="<?= h($s['seo_default_title']) ?>" placeholder="Nama situs">
      </div>
      <div class="field span-2">
        <label for="seoDesc">Deskripsi default</label>
        <textarea id="seoDesc" name="seo_default_description" style="min-height:64px"><?= h($s['seo_default_description']) ?></textarea>
      </div>
      <div class="field span-2">
        <label for="ogImage">Gambar OG default</label>
        <div class="media-field">
          <input id="ogImage" name="og_image" value="<?= h($s['og_image']) ?>" placeholder="uploads/og.jpg">
          <button type="button" class="btn small" data-media-open="ogImage">Pilih</button>
        </div>
      </div>
    </div>
  </div>

  <div class="actions-row">
    <button class="btn primary" type="submit">Simpan pengaturan</button>
  </div>
</form>

<?php require __DIR__ . '/_footer.php'; ?>
