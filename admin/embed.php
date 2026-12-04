<?php
/**
 * admin/embed.php — kode iframe booking untuk dipasang di web client.
 */
declare(strict_types=1);

require_once __DIR__ . '/_init.php';
requireAdmin();

use App\Tenant;

$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
$embedUrl = $scheme . '://' . $host . Tenant::bookingUrl() . '?embed=1';
$snippetId = 'booking-embed-' . preg_replace('~[^a-z0-9-]+~i', '-', Tenant::slug());
$snippet = '<iframe id="' . $snippetId . '" src="' . $embedUrl . '" title="Booking ' . Tenant::name() . '" loading="lazy" style="width:100%;min-height:720px;border:0;display:block"></iframe>' . "\n"
    . '<script>' . "\n"
    . '(function(){' . "\n"
    . '  var frame = document.getElementById(' . json_encode($snippetId) . ');' . "\n"
    . '  window.addEventListener("message", function(e){' . "\n"
    . '    if (!frame || e.source !== frame.contentWindow || !e.data || e.data.type !== "booking:resize") return;' . "\n"
    . '    frame.style.height = e.data.height + "px";' . "\n"
    . '  });' . "\n"
    . '})();' . "\n"
    . '</script>';

require __DIR__ . '/_header.php';
?>
<div class="page-title-row">
  <div>
    <h2>Embed booking</h2>
    <p class="sub">Pasang halaman booking di website lain memakai iframe. Tinggi iframe menyesuaikan otomatis.</p>
  </div>
  <div class="actions-row">
    <a class="btn" href="<?= h($embedUrl) ?>" target="_blank" rel="noopener">Pratinjau embed</a>
  </div>
</div>

<div class="card">
  <h3 style="margin:0 0 10px">Kode embed</h3>
  <p class="muted" style="margin:0 0 12px">Salin kode berikut ke halaman website Anda. Jangan ubah atribut <code>src</code>.</p>
  <textarea id="embedCode" readonly rows="10" style="width:100%;font:12.5px/1.6 ui-monospace,SFMono-Regular,Menlo,monospace;padding:14px;border:1px solid var(--line);border-radius:10px;background:#f8fafc;resize:vertical"><?= h($snippet) ?></textarea>
  <div class="actions-row" style="margin-top:12px">
    <button type="button" class="btn primary" id="copyEmbed">Salin kode</button>
    <span class="muted" id="copyStatus" style="font-size:13px"></span>
  </div>
</div>

<div class="card">
  <h3 style="margin:0 0 10px">URL langsung</h3>
  <p class="muted" style="margin:0 0 10px">Buka halaman booking tanpa elemen situs, cocok untuk iframe atau webview.</p>
  <input readonly value="<?= h($embedUrl) ?>" style="width:100%;padding:11px 12px;border:1px solid var(--line);border-radius:8px;font:13px ui-monospace,SFMono-Regular,Menlo,monospace;background:#f8fafc">
</div>

<div class="card" style="margin-bottom:0">
  <h3 style="margin:0 0 8px">Catatan</h3>
  <p class="muted" style="margin:0">Mode embed tidak menampilkan footer situs. Setelah booking berhasil, konfirmasi tetap tampil di dalam iframe. Untuk integrasi tanpa iframe, nanti tersedia lewat API booking.</p>
</div>

<script>
(function(){
  var button = document.getElementById('copyEmbed');
  var area = document.getElementById('embedCode');
  var status = document.getElementById('copyStatus');
  if (!button || !area) return;
  button.addEventListener('click', function(){
    area.select();
    var done = function(){
      if (status) { status.textContent = 'Kode disalin.'; setTimeout(function(){ status.textContent = ''; }, 2000); }
    };
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(area.value).then(done, function(){ document.execCommand('copy'); done(); });
    } else {
      document.execCommand('copy');
      done();
    }
  });
})();
</script>

<?php require __DIR__ . '/_footer.php'; ?>
