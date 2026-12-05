<?php
/**
 * admin/booking-view.php — detail satu booking.
 */
declare(strict_types=1);

require_once __DIR__ . '/_init.php';
requireAdmin();

use App\{Activity, Booking, Tenant};

$id = (int)($_GET['id'] ?? 0);
$booking = $id > 0 ? Booking::find($id) : null;

$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $booking) {
    if (!adminCsrfValid()) {
        $message = 'Sesi tidak valid.';
    } elseif (!empty($_POST['cancel'])) {
        try {
            Booking::cancel($id);
            Activity::log('booking.cancel', 'Membatalkan booking ' . $booking['customer_name'] . ' (' . $booking['date'] . ' ' . $booking['time'] . ')', [
                'business_id' => Tenant::id(),
                'target_type' => 'booking',
                'target_id' => $id,
            ]);
            header('Location: bookings.php?status=all');
            exit;
        } catch (Throwable $e) {
            $message = $e->getMessage();
        }
    }
}

if (!$booking) {
    require __DIR__ . '/_header.php';
    echo '<h2>Booking tidak ditemukan</h2><p class="sub">Data booking mungkin sudah dihapus.</p><a class="btn" href="bookings.php">Kembali</a>';
    require __DIR__ . '/_footer.php';
    exit;
}

$formData = json_decode((string)($booking['form_data'] ?? ''), true);
if (!is_array($formData)) {
    $formData = [];
}

$isOnline = ($booking['meeting_mode'] ?? '') !== 'offline';
$status = (string)$booking['status'];

require __DIR__ . '/_header.php';
?>
<div class="page-title-row">
  <div>
    <h2>Booking #<?= (int)$booking['id'] ?></h2>
    <p class="sub">Detail janji temu pelanggan.</p>
  </div>
  <div class="actions-row">
    <a class="btn" href="bookings.php">Kembali</a>
    <?php if ($status === 'confirmed'): ?>
      <form method="post" onsubmit="return confirm('Batalkan booking ini?')" style="display:inline">
        <?= adminCsrfInput() ?>
        <input type="hidden" name="cancel" value="1">
        <button class="btn danger" type="submit">Batalkan booking</button>
      </form>
    <?php endif; ?>
  </div>
</div>

<?php if ($message): ?><div class="alert err"><?= h($message) ?></div><?php endif; ?>

<div class="two-col">
  <div class="card">
    <h3 style="margin:0 0 14px">Jadwal</h3>
    <dl class="detail-list">
      <dt>Status</dt><dd><span class="badge <?= h($status) ?>"><?= h($status) ?></span></dd>
      <dt>Tipe Booking</dt><dd><?= h($booking['service_name'] ?: $booking['service_db_name']) ?></dd>
      <?php
        $__bookName = (string)($booking['service_name'] ?: $booking['service_db_name']);
        $__svcName = trim((string)($booking['booking_service_name'] ?? ''));
      ?>
      <?php if ($__svcName !== '' && $__svcName !== $__bookName): ?>
        <dt>Layanan</dt><dd><?= h($__svcName) ?></dd>
      <?php endif; ?>
      <dt>Tanggal</dt><dd><?= h($booking['date']) ?></dd>
      <dt>Jam</dt><dd><?= h($booking['time']) ?> · <?= h(Tenant::timezone()) ?></dd>
      <dt>Mulai</dt><dd><?= h($booking['start_at']) ?></dd>
      <dt>Selesai</dt><dd><?= h($booking['end_at']) ?></dd>
      <dt>Mode</dt><dd><?= $isOnline ? 'Online via Google Meet' : 'Tatap muka' ?></dd>
      <?php if (!empty($booking['meet_link'])): ?>
        <dt>Google Meet</dt>
        <dd><a href="<?= h($booking['meet_link']) ?>" target="_blank" rel="noopener"><?= h($booking['meet_link']) ?></a></dd>
      <?php endif; ?>
      <?php if (!empty($booking['google_admin_link'])): ?>
        <dt>Event Google</dt>
        <dd><a href="<?= h($booking['google_admin_link']) ?>" target="_blank" rel="noopener">Buka di Google Calendar</a></dd>
      <?php endif; ?>
      <dt>Dibuat</dt><dd><?= h($booking['created_at']) ?></dd>
    </dl>
  </div>

  <div class="card">
    <h3 style="margin:0 0 14px">Pelanggan</h3>
    <dl class="detail-list">
      <dt>Nama</dt><dd><strong><?= h($booking['customer_name']) ?></strong></dd>
      <dt>Email</dt><dd><a href="mailto:<?= h($booking['customer_email']) ?>"><?= h($booking['customer_email']) ?></a></dd>
      <dt>Telepon</dt><dd><a href="tel:<?= h($booking['customer_phone']) ?>"><?= h($booking['customer_phone']) ?></a></dd>
      <?php if (trim((string)$booking['notes']) !== ''): ?>
        <dt>Catatan</dt><dd style="white-space:pre-wrap"><?= h($booking['notes']) ?></dd>
      <?php endif; ?>
    </dl>
  </div>
</div>

<div class="card">
  <h3 style="margin:0 0 14px">Jawaban formulir</h3>
  <?php if (!$formData): ?>
    <div class="empty">Tidak ada pertanyaan tambahan yang diisi.</div>
  <?php else: ?>
    <dl class="detail-list">
      <?php foreach ($formData as $key => $answer): ?>
        <dt><?= h((string)($answer['label'] ?? $key)) ?></dt>
        <dd style="white-space:pre-wrap"><?= h((string)($answer['value'] ?? '')) ?></dd>
      <?php endforeach; ?>
    </dl>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/_footer.php'; ?>
