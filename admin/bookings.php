<?php
declare(strict_types=1);
require_once __DIR__ . '/_init.php';
requireAdmin();

use App\{Activity, Booking, Db, Tenant};

// Basis URL publik untuk generator link booking.
$linkBase = rtrim((string)env('APP_URL', ''), '/');
if ($linkBase === '') {
    $linkScheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $linkBase = $linkScheme . '://' . (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
}
$linkBase .= Tenant::bookingUrl();
$linkBooks = Booking::services();

$statusFilter = (string)($_GET['status'] ?? 'confirmed');
if (!in_array($statusFilter, ['all', 'confirmed', 'pending', 'cancelled'], true)) {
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

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['meet_id'])) {
    if (!adminCsrfValid()) {
        $error = 'Sesi tidak valid. Muat ulang halaman lalu coba lagi.';
    } else {
        try {
            $meetId = (int)$_POST['meet_id'];
            $updated = Booking::generateMeetLink($meetId);
            Activity::log('booking.meet', 'Membuat link Google Meet untuk booking ' . $updated['customer_name'] . ' (' . $updated['date'] . ' ' . $updated['time'] . ')', [
                'business_id' => Tenant::id(),
                'target_type' => 'booking',
                'target_id' => $meetId,
            ]);
            $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));
            header('Location: bookings.php?status=' . urlencode($statusFilter) . '&meet=1');
            exit;
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }
    }
}

if (isset($_GET['cancelled'])) {
    $message = 'Booking dibatalkan.';
}

if (isset($_GET['meet'])) {
    $message = 'Link Google Meet berhasil dibuat.';
}

$counts = [
    'all' => Db::count('SELECT COUNT(*) FROM bookings WHERE business_id = :bid', [':bid' => Tenant::id()]),
    'confirmed' => Booking::countByStatus('confirmed'),
    'pending' => Booking::countByStatus('pending'),
    'cancelled' => Booking::countByStatus('cancelled'),
];

$view = (string)($_GET['view'] ?? 'list');
if (!in_array($view, ['list', 'calendar'], true)) {
    $view = 'list';
}

$perPage = 25;
$total = (int)($counts[$statusFilter] ?? 0);
$pages = max(1, (int)ceil($total / $perPage));
$page = max(1, min($pages, (int)($_GET['page'] ?? 1)));
$offset = ($page - 1) * $perPage;
$bookings = $view === 'list'
    ? Booking::all($statusFilter === 'all' ? null : $statusFilter, $perPage, $offset)
    : [];

$statusLabels = ['confirmed' => 'Terkonfirmasi', 'cancelled' => 'Dibatalkan', 'pending' => 'Menunggu'];
$tzLabel = adminTimezoneLabel();

// Kalender bulanan untuk tampilan kalender.
$tz = new \DateTimeZone(Tenant::timezone());
$monthParam = (string)($_GET['month'] ?? '');
$monthStart = \DateTimeImmutable::createFromFormat('!Y-m-d', $monthParam . '-01', $tz);
if (!$monthStart || $monthStart->format('Y-m') !== $monthParam) {
    $monthStart = new \DateTimeImmutable('first day of this month', $tz);
}
$monthEnd = $monthStart->modify('last day of this month');
$todayYmd = (new \DateTimeImmutable('today', $tz))->format('Y-m-d');

$monthBookings = $view === 'calendar'
    ? Booking::range($monthStart->format('Y-m-d'), $monthEnd->format('Y-m-d'), $statusFilter === 'all' ? null : $statusFilter)
    : [];
$byDate = [];
foreach ($monthBookings as $mb) {
    $byDate[(string)$mb['date']][] = $mb;
}

$monthNames = [1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'];
$monthLabel = $monthNames[(int)$monthStart->format('n')] . ' ' . $monthStart->format('Y');
$prevMonth = $monthStart->modify('-1 month')->format('Y-m');
$nextMonth = $monthStart->modify('+1 month')->format('Y-m');

// Hari pertama minggu (0 = Minggu) dan jumlah hari.
$firstDow = (int)$monthStart->format('w');
$daysInMonth = (int)$monthStart->format('t');

$baseQuery = static function (array $overrides = []) use ($statusFilter, $view, $monthStart): string {
    $params = array_merge([
        'status' => $statusFilter,
        'view' => $view,
        'month' => $monthStart->format('Y-m'),
    ], $overrides);
    $params = array_filter($params, static fn($v): bool => $v !== null && $v !== '');
    return 'bookings.php?' . http_build_query($params);
};

$tabs = [
    'all' => 'Semua',
    'pending' => 'Menunggu',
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
    <button type="button" class="btn" data-link-open>Generate link</button>
    <nav class="segmented" aria-label="Tampilan booking">
      <a class="<?= $view === 'list' ? 'active' : '' ?>" href="<?= h($baseQuery(['view' => 'list', 'page' => null])) ?>" <?= $view === 'list' ? 'aria-current="page"' : '' ?>>List</a>
      <a class="<?= $view === 'calendar' ? 'active' : '' ?>" href="<?= h($baseQuery(['view' => 'calendar', 'page' => null])) ?>" <?= $view === 'calendar' ? 'aria-current="page"' : '' ?>>Kalender</a>
    </nav>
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
    <h3><?= $view === 'calendar' ? 'Kalender booking' : 'Daftar booking' ?></h3>
    <span class="spacer"></span>
    <nav class="segmented" aria-label="Filter status booking">
      <?php foreach ($tabs as $key => $label): ?>
        <a class="<?= $statusFilter === $key ? 'active' : '' ?>" href="<?= h($baseQuery(['status' => $key, 'page' => null])) ?>" <?= $statusFilter === $key ? 'aria-current="page"' : '' ?>>
          <?= h($label) ?><span class="count"><?= (int)($counts[$key] ?? 0) ?></span>
        </a>
      <?php endforeach; ?>
    </nav>
  </div>

  <?php if ($view === 'calendar'): ?>
    <div class="calendar-toolbar">
      <div class="calendar-toolbar__nav">
        <a class="btn small" href="<?= h($baseQuery(['month' => $prevMonth, 'page' => null])) ?>" aria-label="Bulan sebelumnya">‹</a>
        <strong><?= h($monthLabel) ?></strong>
        <a class="btn small" href="<?= h($baseQuery(['month' => $nextMonth, 'page' => null])) ?>" aria-label="Bulan berikutnya">›</a>
      </div>
      <span class="spacer"></span>
      <span class="muted" style="font-size:12.5px"><?= count($monthBookings) ?> booking pada bulan ini</span>
      <a class="btn small" href="<?= h($baseQuery(['month' => (new \DateTimeImmutable('today', $tz))->format('Y-m'), 'page' => null])) ?>">Bulan ini</a>
    </div>
    <div class="calendar-scroll">
      <div class="booking-calendar" aria-label="Kalender booking <?= h($monthLabel) ?>">
        <div class="calendar-weekdays">
          <?php foreach (['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'] as $day): ?>
            <div><?= $day ?></div>
          <?php endforeach; ?>
        </div>
        <div class="calendar-days">
          <?php for ($i = 0; $i < $firstDow; $i++): ?>
            <div class="cal-cell is-blank" aria-hidden="true"></div>
          <?php endfor; ?>
          <?php for ($d = 1; $d <= $daysInMonth; $d++):
              $ymd = $monthStart->format('Y-m-') . str_pad((string)$d, 2, '0', STR_PAD_LEFT);
              $dayBookings = $byDate[$ymd] ?? [];
          ?>
            <div class="cal-cell<?= $ymd === $todayYmd ? ' is-today' : '' ?><?= $dayBookings ? ' has-items' : '' ?>">
              <div class="cal-cell__num"><?= $d ?></div>
              <div class="cal-cell__items">
                <?php foreach ($dayBookings as $cb): ?>
                  <a class="cal-chip <?= h((string)$cb['status']) ?>" href="booking-view.php?id=<?= (int)$cb['id'] ?>" title="<?= h($cb['time'] . ' · ' . $cb['customer_name']) ?>">
                    <span class="cal-chip__time"><?= h(substr((string)$cb['time'], 0, 5)) ?></span>
                    <span class="cal-chip__name"><?= h($cb['customer_name']) ?></span>
                  </a>
                <?php endforeach; ?>
              </div>
            </div>
          <?php endfor; ?>
        </div>
      </div>
    </div>
    <?php if (!$monthBookings): ?>
      <div class="panel__foot" style="justify-content:flex-start">
        <span class="muted" style="font-size:12.5px">Belum ada booking pada <?= h($monthLabel) ?>.</span>
      </div>
    <?php endif; ?>
  <?php elseif (!$bookings): ?>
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
              <?php if (trim((string)$b['date']) === ''): ?>
                <div class="cell-title">Belum dijadwalkan</div>
                <div class="cell-sub">Menunggu konfirmasi admin</div>
              <?php else: ?>
                <div class="cell-title"><?= h(adminDate((string)$b['date'])) ?></div>
                <div class="cell-sub"><?= h($b['time']) ?> <?= h($tzLabel) ?></div>
              <?php endif; ?>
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
                <?php elseif ($__status !== 'cancelled' && trim((string)$b['date']) !== ''): ?>
                  <form method="post">
                    <?= adminCsrfInput() ?>
                    <input type="hidden" name="meet_id" value="<?= (int)$b['id'] ?>">
                    <button class="btn small" type="submit">Buat Meet</button>
                  </form>
                <?php endif; ?>
                <?php if (!empty($b['google_admin_link'])): ?>
                  <a class="btn small" href="<?= h($b['google_admin_link']) ?>" target="_blank" rel="noopener">Google</a>
                <?php endif; ?>
                <?php if ($__status === 'confirmed' || $__status === 'pending'): ?>
                  <?php
                    $__cancelMsg = trim((string)$b['date']) === ''
                        ? 'Batalkan permintaan booking ' . $b['customer_name'] . '?'
                        : 'Batalkan booking ' . $b['customer_name'] . ' pada ' . adminDate((string)$b['date']) . ' pukul ' . $b['time'] . '?';
                  ?>
                  <form method="post" data-confirm="<?= h($__cancelMsg) ?>" data-confirm-label="Ya, batalkan">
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

<div class="modal" id="linkModal" hidden>
  <div class="modal__panel" role="dialog" aria-modal="true" aria-label="Generate link booking">
    <div class="modal__head">
      <strong>Generate link booking</strong>
      <button type="button" class="icon-btn" data-link-close aria-label="Tutup">×</button>
    </div>
    <div class="modal__body">
      <p class="muted" style="margin:0 0 14px">Bagikan tautan ini ke pelanggan. Link kalender langsung membuka pemilihan tanggal &amp; jam, sedangkan link form hanya mengirim permintaan booking.</p>
      <?php if (!$linkBooks): ?>
        <div class="empty">Belum ada tipe booking aktif. <a href="services.php?new=1">Tambah tipe booking</a>.</div>
      <?php else: ?>
        <?php foreach ($linkBooks as $lb):
            $lid = (int)$lb['id'];
            $calendarLink = $linkBase . '?service_id=' . $lid;
            $formLink = $linkBase . '?form=1&service_id=' . $lid;
        ?>
          <div class="form-section" style="margin-top:0">
            <h4 class="form-section__title"><?= h($lb['name']) ?></h4>
            <div class="field">
              <label class="field__label" for="link-cal-<?= $lid ?>">Link kalender booking</label>
              <div class="actions-row">
                <input id="link-cal-<?= $lid ?>" readonly value="<?= h($calendarLink) ?>" style="flex:1;min-width:0;font:12.5px ui-monospace,SFMono-Regular,Menlo,monospace">
                <button type="button" class="btn small" data-copy>Salin</button>
              </div>
            </div>
            <div class="field">
              <label class="field__label" for="link-form-<?= $lid ?>">Link form tanpa kalender</label>
              <div class="actions-row">
                <input id="link-form-<?= $lid ?>" readonly value="<?= h($formLink) ?>" style="flex:1;min-width:0;font:12.5px ui-monospace,SFMono-Regular,Menlo,monospace">
                <button type="button" class="btn small" data-copy>Salin</button>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </div>
</div>
<script>
(function () {
  var modal = document.getElementById('linkModal');
  if (!modal) return;
  if (location.search.indexOf('links=1') !== -1) modal.hidden = false;
  document.addEventListener('click', function (e) {
    if (e.target.closest('[data-link-open]')) { modal.hidden = false; return; }
    if (e.target.closest('[data-link-close]') || e.target === modal) { modal.hidden = true; }
  });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && !modal.hidden) modal.hidden = true;
  });
})();
</script>

<?php require __DIR__ . '/_footer.php'; ?>
