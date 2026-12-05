<?php
/**
 * admin/embed.php — kode iframe booking per tipe booking untuk web client.
 *
 * Embed bersifat per tipe booking: pengunjung hanya memilih layanan,
 * tanpa memilih tipe booking lagi.
 */
declare(strict_types=1);

require_once __DIR__ . '/_init.php';
requireAdmin();

use App\Booking;
use App\Tenant;

$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
$baseUrl = $scheme . '://' . $host . Tenant::bookingUrl();
$slugPart = preg_replace('~[^a-z0-9-]+~i', '-', Tenant::slug());

$books = Booking::services();
$embeds = [];
foreach ($books as $book) {
    $bookId = (int)$book['id'];
    $url = $baseUrl . '?embed=1&service_id=' . $bookId;
    $snippetId = 'booking-embed-' . $slugPart . '-' . $bookId;
    $snippet = '<iframe id="' . $snippetId . '" src="' . h($url) . '" title="' . h('Booking ' . Tenant::name() . ' — ' . $book['name']) . '" loading="lazy" style="width:100%;min-height:720px;border:0;display:block"></iframe>' . "\n"
        . '<script>' . "\n"
        . '(function(){' . "\n"
        . '  var frame = document.getElementById(' . json_encode($snippetId) . ');' . "\n"
        . '  window.addEventListener("message", function(e){' . "\n"
        . '    if (!frame || e.source !== frame.contentWindow || !e.data || e.data.type !== "booking:resize") return;' . "\n"
        . '    frame.style.height = e.data.height + "px";' . "\n"
        . '  });' . "\n"
        . '})();' . "\n"
        . '</script>';
    $embeds[] = [
        'book' => $book,
        'url' => $url,
        'snippet' => $snippet,
        'uid' => 'embed-' . $bookId,
        'services' => Booking::bookingServices($bookId),
    ];
}

require __DIR__ . '/_header.php';
?>
<div class="page-head">
  <div class="page-head__main">
    <h2>Embed booking</h2>
    <p class="sub">Pasang halaman booking di website lain memakai iframe. Kode dibuat per tipe booking, jadi pengunjung hanya memilih layanan.</p>
  </div>
</div>

<div class="alert ok" role="status">
  <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><circle cx="12" cy="12" r="9"></circle><path d="M12 8v5"></path><path d="M12 16h.01"></path></svg>
  <span>Setiap tipe booking punya kode embed sendiri. Di dalam embed, pengunjung langsung memilih layanan tanpa memilih tipe booking lagi.</span>
</div>

<?php if (!$embeds): ?>
  <section class="panel">
    <div class="empty-state">
      <div class="empty-state__icon">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="2" y="4" width="20" height="16" rx="2"></rect><path d="M10 9l5 3-5 3V9z"></path></svg>
      </div>
      <h3>Belum ada tipe booking</h3>
      <p>Buat tipe booking terlebih dahulu sebelum memasang embed di website.</p>
      <a class="btn primary" href="services.php?new=1">Tambah tipe booking</a>
    </div>
  </section>
<?php else: ?>
  <?php foreach ($embeds as $embed): ?>
    <section class="panel" id="embed-<?= (int)$embed['book']['id'] ?>">
      <div class="panel__head">
        <h3><?= h($embed['book']['name']) ?></h3>
        <span class="badge home"><?= count($embed['services']) ?> layanan</span>
        <span class="spacer"></span>
        <a class="btn small" href="<?= h($embed['url']) ?>" target="_blank" rel="noopener">Pratinjau embed</a>
      </div>
      <div class="panel__body">
        <div class="field">
          <label class="field__label" for="url-<?= h($embed['uid']) ?>">URL embed</label>
          <input id="url-<?= h($embed['uid']) ?>" readonly value="<?= h($embed['url']) ?>" style="font:12.5px ui-monospace,SFMono-Regular,Menlo,monospace">
        </div>

        <div class="field" style="margin-top:16px">
          <label class="field__label" for="code-<?= h($embed['uid']) ?>">Kode embed</label>
          <textarea id="code-<?= h($embed['uid']) ?>" readonly rows="9" style="font:12.5px/1.6 ui-monospace,SFMono-Regular,Menlo,monospace;background:#f8fafc"><?= h($embed['snippet']) ?></textarea>
          <div class="field__hint">Salin kode ini ke halaman website Anda. Jangan ubah atribut <code>src</code>.</div>
        </div>

        <div class="form-actions" style="margin-top:12px">
          <button type="button" class="btn primary" data-copy-target="code-<?= h($embed['uid']) ?>">Salin kode</button>
          <span class="muted" data-copy-status="code-<?= h($embed['uid']) ?>" style="font-size:13px" role="status"></span>
        </div>
      </div>
    </section>
  <?php endforeach; ?>
<?php endif; ?>

<section class="panel">
  <div class="panel__head">
    <h3>Catatan</h3>
  </div>
  <div class="panel__body">
    <p class="muted" style="margin:0">Mode embed tidak menampilkan footer situs. Setelah booking berhasil, konfirmasi tetap tampil di dalam iframe. Tinggi iframe menyesuaikan otomatis lewat <code>postMessage</code>.</p>
  </div>
</section>

<script>
(function () {
  document.addEventListener('click', function (e) {
    var button = e.target.closest('[data-copy-target]');
    if (!button) return;
    var target = document.getElementById(button.getAttribute('data-copy-target'));
    if (!target) return;
    var status = document.querySelector('[data-copy-status="' + button.getAttribute('data-copy-target') + '"]');
    var done = function () {
      if (!status) return;
      status.textContent = 'Kode disalin.';
      setTimeout(function () { status.textContent = ''; }, 2000);
    };
    target.select();
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(target.value).then(done, function () {
        document.execCommand('copy');
        done();
      });
    } else {
      document.execCommand('copy');
      done();
    }
  });
})();
</script>

<?php require __DIR__ . '/_footer.php'; ?>
