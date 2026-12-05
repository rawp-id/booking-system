<?php
declare(strict_types=1);
require_once __DIR__ . '/_init.php';
requireAdmin();

use App\{Activity, Booking, Db, Tenant};

$statusFilter = (string)($_GET['status'] ?? 'confirmed');
if (!in_array($statusFilter, ['all', 'confirmed', 'cancelled'], true)) {
    $statusFilter = 'confirmed';
}

$message = '';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cancel_id'])) {
    if (!adminCsrfValid()) {
        $error = 'Sesi tidak valid. Muat ulang halaman lalu coba lagi.';
    } else {
        try {
            $cancelId = (int)$_POST['cancel_id'];
            $booking = Booking::find($cancelId);
            Booking::cancel($cancelId);
            if ($booking) {
                Activity::log('booking.cancel', 'Membatalkan booking ' . $booking['customer_name'] . ' (' . $booking['date'] . ' ' . $booking['time'] . ')', [
                    'business_id' => Tenant::id(),
                    'target_type' => 'booking',
                    'target_id' => $cancelId,
                ]);
            }
            $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));
            header('Location: bookings.php?status=' . urlencode($statusFilter) . '&cancelled=1');
            exit;
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }
    }
}

if (isset($_GET['cancelled'])) {
    $message = 'Booking dibatalkan.';
}

$counts = [
    'all' => Db::count('SELECT COUNT(*) FROM bookings WHERE business_id = :bid', [':bid' => Tenant::id()]),
    'confirmed' => Booking::countByStatus('confirmed'),
    'cancelled' => Booking::countByStatus('cancelled'),
];

$perPage = 25;
$total = (int)($counts[$statusFilter] ?? 0);
$pages = max(1, (int)ceil($total / $perPage));
$page = max(1, min($pages, (int)($_GET['page'] ?? 1)));
$offset = ($page - 1) * $perPage;
$bookings = Booking::all($statusFilter === 'all' ? null : $statusFilter, $perPage, $offset);

$statusLabels = ['confirmed' => 'Terkonfirmasi', 'cancelled' => 'Dibatalkan', 'pending' => 'Menunggu'];
$tzLabel = adminTimezoneLabel();

$tabs = [
    'all' => 'Semua',
    'confirmed' => 'Terkonfirmasi',
    'cancelled' => 'Dibatalkan',
];

require __DIR__ . '/_header.php';
?>
<div class="page-head">
  <div class="page-head__main">
    <h2>Data Booking</h2>
    <p class="sub">Kelola semua janji temu pelanggan, lengkap dengan layanan dan status pertemuannya.</p>
  </div>
  <div class="page-head__actions">
    <a class="btn" href="calendar.php">Buka kalender</a>
  </div>
</div>

<?php if ($message): ?>
  <div class="alert ok" role="status">
    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M20 6 9 17l-5-5"></path></svg>
    <span><?= h($message) ?></span>
  </div>
<?php endif; ?>
<?php if ($error): ?>
  <div class="alert err" role="alert">
    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><circle cx="12" cy="12" r="9"></circle><path d="M12 8v5"></path><path d="M12 16h.01"></path></svg>
    <span><?= h($error) ?></span>
  </div>
<?php endif; ?>

<section class="panel">
  <div class="panel__head">
    <h3>Daftar booking</h3>
    <span class="spacer"></span>
    <nav class="segmented" aria-label="Filter status booking">
      <?php foreach ($tabs as $key => $label): ?>
        <a class="<?= $statusFilter === $key ? 'active' : '' ?>" href="bookings.php?status=<?= h($key) ?>" <?= $statusFilter === $key ? 'aria-current="page"' : '' ?>>
          <?= h($label) ?><span class="count"><?= (int)($counts[$key] ?? 0) ?></span>
        </a>
      <?php endforeach; ?>
    </nav>
  </div>

  <?php if (!$bookings): ?>
    <div class="empty-state">
      <div class="empty-state__icon">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
      </div>
      <h3>Tidak ada booking</h3>
      <p><?= $statusFilter === 'all' ? 'Belum ada janji temu yang masuk.' : 'Belum ada booking dengan status ini.' ?></p>
      <a class="btn primary" href="<?= h(Tenant::url('booking')) ?>" target="_blank" rel="noopener">Buka halaman booking</a>
    </div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th scope="col">Pelanggan</th>
            <th scope="col">Jadwal</th>
            <th scope="col">Layanan</th>
            <th scope="col">Pertemuan</th>
            <th scope="col">Status</th>
            <th scope="col">Dibuat</th>
            <th scope="col" style="text-align:right">Aksi</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($bookings as $b):
            $__bookName = (string)($b['service_name'] ?? $b['service_db_name'] ?? '');
            $__svcName = trim((string)($b['booking_service_name'] ?? ''));
            $__status = (string)$b['status'];
            $__isOnline = (string)($b['meeting_mode'] ?? '') !== 'offline';
        ?>
          <tr>
            <td>
              <div class="cell-title"><?= h($b['customer_name']) ?></div>
              <div class="cell-sub"><?= h($b['customer_email']) ?></div>
              <?php if (trim((string)$b['customer_phone']) !== ''): ?>
                <div class="cell-sub"><?= h($b['customer_phone']) ?></div>
              <?php endif; ?>
            </td>
            <td data-label="Jadwal">
              <div class="cell-title"><?= h(adminDate((string)$b['date'])) ?></div>
              <div class="cell-sub"><?= h($b['time']) ?> <?= h($tzLabel) ?></div>
            </td>
            <td data-label="Layanan">
              <div class="cell-title"><?= h($__svcName !== '' ? $__svcName : $__bookName) ?></div>
              <?php if ($__svcName !== '' && $__svcName !== $__bookName): ?>
                <div class="cell-sub"><?= h($__bookName) ?></div>
              <?php endif; ?>
            </td>
            <td data-label="Pertemuan">
              <span class="badge <?= $__isOnline ? 'online' : 'offline' ?>"><?= $__isOnline ? 'Online' : 'Tatap muka' ?></span>
            </td>
            <td data-label="Status">
              <span class="badge <?= h($__status) ?>"><?= h($statusLabels[$__status] ?? ucfirst($__status)) ?></span>
            </td>
            <td data-label="Dibuat" class="muted" style="font-size:12px;white-space:nowrap"><?= h(adminDateTime((string)$b['created_at'])) ?></td>
            <td data-label="Aksi">
              <div class="row-actions">
                <a class="btn small" href="booking-view.php?id=<?= (int)$b['id'] ?>">Lihat</a>
                <?php if (!empty($b['meet_link'])): ?>
                  <a class="btn small" href="<?= h($b['meet_link']) ?>" target="_blank" rel="noopener">Meet</a>
                <?php endif; ?>
                <?php if (!empty($b['google_admin_link'])): ?>
                  <a class="btn small" href="<?= h($b['google_admin_link']) ?>" target="_blank" rel="noopener">Google</a>
                <?php endif; ?>
                <?php if ($__status === 'confirmed'): ?>
                  <form method="post" data-confirm="Batalkan booking <?= h($b['customer_name']) ?> pada <?= h(adminDate((string)$b['date'])) ?> pukul <?= h($b['time']) ?>?" data-confirm-label="Ya, batalkan">
                    <?= adminCsrfInput() ?>
                    <input type="hidden" name="cancel_id" value="<?= (int)$b['id'] ?>">
                    <button class="btn danger small" type="submit">Batalkan</button>
                  </form>
                <?php endif; ?>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php if ($pages > 1): ?>
      <div class="panel__foot" style="justify-content:space-between">
        <span class="muted" style="font-size:12.5px">Menampilkan <?= $offset + 1 ?>–<?= min($offset + $perPage, $total) ?> dari <?= $total ?> booking</span>
        <div class="actions-row">
          <?php if ($page > 1): ?>
            <a class="btn small" href="bookings.php?status=<?= h($statusFilter) ?>&amp;page=<?= $page - 1 ?>">Sebelumnya</a>
          <?php endif; ?>
          <span class="muted" style="font-size:12.5px;align-self:center">Halaman <?= $page ?> / <?= $pages ?></span>
          <?php if ($page < $pages): ?>
            <a class="btn small" href="bookings.php?status=<?= h($statusFilter) ?>&amp;page=<?= $page + 1 ?>">Berikutnya</a>
          <?php endif; ?>
        </div>
      </div>
    <?php endif; ?>
  <?php endif; ?>
</section>

<?php require __DIR__ . '/_footer.php'; ?>
