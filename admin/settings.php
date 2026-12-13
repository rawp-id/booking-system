<?php
/**
 * admin/settings.php — pengaturan situs.
 */
declare(strict_types=1);

require_once __DIR__ . '/_init.php';
requireAdmin();

use App\{Cms, Saas, Templates, Tenant};

$notice = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!adminCsrfValid()) {
        $error = 'Sesi tidak valid. Muat ulang halaman lalu coba lagi.';
    } else {
        try {
            $requestedTemplate = trim((string)($_POST['active_template'] ?? ''));
            if ($requestedTemplate !== '' && !Templates::exists($requestedTemplate)) {
                throw new RuntimeException('Template yang dipilih tidak ditemukan.');
            }
            Cms::saveSettings($_POST);
            Saas::updateBusiness(Tenant::id(), [
                'name' => (string)($_POST['site_name'] ?? ''),
                'owner_email' => (string)($_POST['contact_email'] ?? ''),
                'phone' => (string)($_POST['contact_phone'] ?? ''),
                'timezone' => (string)($_POST['timezone'] ?? Tenant::timezone()),
                'currency' => (string)($_POST['currency'] ?? Tenant::currency()),
                'opening_time' => (string)($_POST['opening_time'] ?? '09:00'),
                'closing_time' => (string)($_POST['closing_time'] ?? '17:00'),
                'working_days' => (string)($_POST['working_days'] ?? '1,2,3,4,5,6'),
                'slot_interval' => (string)($_POST['slot_interval'] ?? '30'),
                'min_notice_minutes' => (string)($_POST['min_notice_minutes'] ?? '60'),
                'max_days_ahead' => (string)($_POST['max_days_ahead'] ?? '60'),
                'google_calendar_id' => (string)($_POST['google_calendar_id'] ?? 'primary'),
            ]);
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
$templates = Templates::all();
$activeTemplate = Templates::active();

require __DIR__ . '/_header.php';
?>
<div class="page-title-row">
  <div>
    <h2>Pengaturan situs</h2>
    <p class="sub">Identitas, kontak, sosial, dan SEO yang dipakai di seluruh halaman publik.</p>
  </div>
  <div class="actions-row">
    <a class="btn" href="<?= h(Tenant::url('')) ?>" target="_blank" rel="noopener">Lihat situs</a>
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
      <div class="field" style="margin-bottom:12px">
        <label for="bookingIntro">Teks pengantar booking</label>
        <textarea id="bookingIntro" name="booking_intro" style="min-height:70px"><?= h($s['booking_intro']) ?></textarea>
      </div>
      <div class="field" style="margin-bottom:12px">
        <label for="meetingMode">Mode pertemuan</label>
        <select id="meetingMode" name="meeting_mode">
          <option value="online" <?= $s['meeting_mode'] === 'online' ? 'selected' : '' ?>>Online (Google Meet)</option>
          <option value="offline" <?= $s['meeting_mode'] === 'offline' ? 'selected' : '' ?>>Tatap muka</option>
        </select>
        <div class="help">Mode online membuat link Google Meet otomatis saat Google Calendar terhubung.</div>
      </div>
      <div class="field" style="margin-bottom:12px">
        <label for="meetingLocation">Lokasi tatap muka</label>
        <input id="meetingLocation" name="meeting_location" value="<?= h($s['meeting_location']) ?>" placeholder="Kosongkan untuk memakai alamat kontak">
      </div>
      <div class="field" style="margin-bottom:12px">
        <label style="display:flex;align-items:center;gap:8px;font-weight:600">
          <input type="hidden" name="auto_meet" value="0">
          <input type="checkbox" name="auto_meet" value="1" style="width:auto" <?= $s['auto_meet'] === '1' ? 'checked' : '' ?>>
          Buat link Google Meet otomatis
        </label>
        <div class="help">Link dikirim ke email pelanggan lewat undangan Google Calendar. Jika email konfirmasi mandiri aktif, link juga disertakan di sana.</div>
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
      <h3 style="margin:0 0 14px">Template situs</h3>
      <div class="field" style="margin-bottom:12px">
        <label for="activeTemplate">Template aktif</label>
        <select id="activeTemplate" name="active_template">
          <?php foreach ($templates as $templateId => $template): ?>
            <option value="<?= h($templateId) ?>" <?= $activeTemplate === $templateId ? 'selected' : '' ?>>
              <?= h((string)($template['name'] ?? $templateId)) ?> · v<?= h((string)($template['version'] ?? '1.0.0')) ?>
            </option>
          <?php endforeach; ?>
        </select>
        <div class="help">Template disediakan developer. Anda hanya mengubah teks dan gambar lewat menu <strong>Konten situs</strong>; layout, CSS, dan kode tidak bisa diubah dari panel.</div>
      </div>
      <div class="field" style="margin-bottom:12px">
        <label>Halaman template</label>
        <div class="actions-row" style="flex-wrap:wrap">
          <?php foreach (Templates::pages($activeTemplate) as $page): ?>
            <a class="btn small" href="content.php?page=<?= h($page['id']) ?>"><?= h($page['label']) ?></a>
          <?php endforeach; ?>
        </div>
        <div class="help">Setiap halaman punya field sendiri yang dibuat otomatis dari manifest template.</div>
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
    <h3 style="margin:0 0 14px">Operasional booking &amp; bisnis</h3>
    <p class="muted" style="margin:0 0 14px">Pengaturan ini berlaku untuk situs dan halaman booking bisnis Anda.</p>
    <div class="settings-grid">
      <div class="field">
        <label>Alamat situs publik</label>
        <input value="<?= h(Tenant::url('')) ?>" readonly onclick="this.select()">
        <div class="help">Bagikan tautan ini ke pelanggan.</div>
      </div>
      <div class="field">
        <label>Slug bisnis</label>
        <input value="<?= h(Tenant::slug()) ?>" readonly>
        <div class="help">Dipakai pada URL <code>/b/<?= h(Tenant::slug()) ?></code>.</div>
      </div>
      <div class="field">
        <label for="timezone">Zona waktu</label>
        <input id="timezone" name="timezone" value="<?= h(Tenant::timezone()) ?>" placeholder="Asia/Jakarta">
      </div>
      <div class="field">
        <label for="currency">Mata uang</label>
        <input id="currency" name="currency" value="<?= h(Tenant::currency()) ?>" placeholder="IDR">
      </div>
      <div class="field">
        <label for="openingTime">Jam buka</label>
        <input id="openingTime" type="time" name="opening_time" value="<?= h(Tenant::setting('opening_time', '09:00')) ?>">
      </div>
      <div class="field">
        <label for="closingTime">Jam tutup</label>
        <input id="closingTime" type="time" name="closing_time" value="<?= h(Tenant::setting('closing_time', '17:00')) ?>">
      </div>
      <div class="field">
        <label for="workingDays">Hari operasional</label>
        <input id="workingDays" name="working_days" value="<?= h(Tenant::setting('working_days', '1,2,3,4,5,6')) ?>" placeholder="1,2,3,4,5,6">
        <div class="help">1=Senin … 7=Minggu, pisahkan dengan koma.</div>
      </div>
      <div class="field">
        <label for="slotInterval">Interval slot (menit)</label>
        <input id="slotInterval" type="number" min="5" name="slot_interval" value="<?= h(Tenant::setting('slot_interval', '30')) ?>">
      </div>
      <div class="field">
        <label for="minNotice">Minimal pemberitahuan (menit)</label>
        <input id="minNotice" type="number" min="0" name="min_notice_minutes" value="<?= h(Tenant::setting('min_notice_minutes', '60')) ?>">
      </div>
      <div class="field">
        <label for="maxDays">Booking maksimal (hari ke depan)</label>
        <input id="maxDays" type="number" min="1" name="max_days_ahead" value="<?= h(Tenant::setting('max_days_ahead', '60')) ?>">
      </div>
      <div class="field">
        <label for="calendarId">ID Google Calendar</label>
        <input id="calendarId" name="google_calendar_id" value="<?= h(Tenant::setting('google_calendar_id', 'primary')) ?>" placeholder="primary">
        <div class="help">Gunakan <code>primary</code> atau ID kalender bisnis.</div>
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
