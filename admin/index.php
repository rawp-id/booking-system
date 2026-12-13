<?php
declare(strict_types=1);
require __DIR__ . '/_header.php';

use App\{Cms, Db, Booking, Templates};

$today = (new DateTimeImmutable('today', new DateTimeZone(App\Tenant::timezone())))->format('Y-m-d');
$bid = App\Tenant::id();
$totalToday = Db::count('SELECT COUNT(*) FROM bookings WHERE business_id = :bid AND date = :date AND status != "cancelled"', [':bid' => $bid, ':date' => $today]);
$totalConfirmed = Booking::countByStatus('confirmed');
$totalCancelled = Booking::countByStatus('cancelled');
$upcoming = Db::query(
    'SELECT b.*, s.name AS service_db_name FROM bookings b LEFT JOIN services s ON s.id = b.service_id
     WHERE b.business_id = :bid AND b.status != "cancelled" AND b.date >= :today ORDER BY b.date ASC, b.time ASC LIMIT 8',
    [':bid' => $bid, ':today' => $today]
);
$templateId = Templates::active();
$template = $templateId !== '' ? Templates::get($templateId) : null;
$templateFields = $templateId !== '' ? Templates::fieldMap($templateId) : [];
$templatePages = $templateId !== '' ? Templates::pages($templateId, App\Tenant::basePath()) : [];
$mediaCount = Db::count('SELECT COUNT(*) FROM media WHERE business_id = :bid', [':bid' => $bid]);
$publishedPosts = Cms::postsCount(true);
$draftPosts = Cms::postsCount(false) - $publishedPosts;
$calendar = new App\Calendar();
$googleConnected = $calendar->isConnected();
?>
<h2>Dashboard</h2>
<p class="sub">Ringkasan konten situs dan jadwal booking.</p>

<div class="grid">
  <div class="stat"><div class="v"><?= (int)$totalConfirmed ?></div><div class="l">Booking aktif</div></div>
  <div class="stat"><div class="v"><?= (int)$totalToday ?></div><div class="l">Booking hari ini</div></div>
  <div class="stat"><div class="v"><?= count($templateFields) ?></div><div class="l">Field konten · <?= h((string)($template['name'] ?? 'tanpa template')) ?></div></div>
  <div class="stat"><div class="v"><?= (int)$publishedPosts ?></div><div class="l">Postingan terbit<?= $draftPosts > 0 ? ' · ' . (int)$draftPosts . ' draf' : '' ?></div></div>
  <div class="stat"><div class="v"><?= (int)$mediaCount ?></div><div class="l">Media tersimpan</div></div>
</div>

<div class="two-col">
  <div class="card" style="margin-bottom:0">
    <div class="toolbar" style="margin-bottom:10px">
      <h3 style="margin:0">Jadwal akan datang</h3>
      <div class="spacer"></div>
      <a href="bookings.php" class="btn small">Lihat semua</a>
    </div>
    <?php if (!$upcoming): ?>
      <div class="empty">Belum ada booking yang akan datang.</div>
    <?php else: ?>
      <table>
        <thead><tr><th style="width:110px">Tanggal</th><th style="width:70px">Waktu</th><th>Pelanggan</th><th style="width:150px">Layanan</th></tr></thead>
        <tbody>
          <?php foreach ($upcoming as $b): ?>
            <tr>
              <td><?= h($b['date']) ?></td>
              <td><?= h($b['time']) ?></td>
              <td><?= h($b['customer_name']) ?><div class="muted"><?= h($b['customer_phone']) ?></div></td>
              <td><?= h($b['service_name'] ?? $b['service_db_name']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>

  <div style="display:grid;gap:18px;align-content:start">
    <div class="card" style="margin-bottom:0">
      <div class="toolbar" style="margin-bottom:10px">
        <h3 style="margin:0">Halaman template</h3>
        <div class="spacer"></div>
        <a href="content.php" class="btn small">Kelola konten</a>
      </div>
      <?php if (!$templatePages): ?>
        <div class="empty">Belum ada template aktif.</div>
      <?php else: ?>
        <div style="display:grid;gap:8px">
          <?php foreach ($templatePages as $p): ?>
            <a href="content.php?page=<?= h($p['id']) ?>" style="display:flex;align-items:center;gap:10px;text-decoration:none;padding:8px 10px;border:1px solid var(--line);border-radius:9px">
              <span style="flex:1;min-width:0">
                <strong style="display:block;font-size:13px"><?= h($p['label']) ?></strong>
                <span class="muted" style="font-size:12px"><?= h($p['url']) ?></span>
              </span>
              <span class="badge published"><?= h($p['id']) ?></span>
            </a>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>

    <div class="card" style="margin-bottom:0">
      <h3 style="margin:0 0 10px">Aksi cepat</h3>
      <div class="actions-row">
        <a class="btn small primary" href="content.php">+ Edit konten</a>
        <a class="btn small primary" href="post-edit.php">+ Postingan</a>
        <a class="btn small" href="media.php">Media</a>
        <a class="btn small" href="settings.php">Pengaturan</a>
        <a class="btn small" href="<?= h(Cms::bookingUrl()) ?>" target="_blank" rel="noopener">Halaman booking</a>
      </div>
    </div>
  </div>
</div>

<?php if (!$googleConnected): ?>
  <div class="card" style="margin-top:18px">
    <h3 style="margin:0 0 10px">Google Calendar belum terhubung</h3>
    <p class="muted" style="margin:0 0 12px">Hubungkan Google Calendar bisnis agar ketersediaan slot otomatis terdeteksi dan event booking langsung muncul di kalender admin.</p>
    <a href="calendar.php" class="btn primary">Hubungkan Google Calendar</a>
  </div>
<?php endif; ?>

<?php require __DIR__ . '/_footer.php'; ?>
