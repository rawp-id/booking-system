<?php
/**
 * admin/booking-view.php — detail satu booking.
 */
declare(strict_types=1);

require_once __DIR__ . '/_init.php';
requireAdmin();

use App\{Activity, Booking, Cms, Tenant};

$id = (int)($_GET['id'] ?? 0);
$booking = $id > 0 ? Booking::find($id) : null;

$message = '';
$notice = '';
if (isset($_GET['meet'])) {
    $notice = 'Link Google Meet berhasil dibuat.';
}
if (isset($_GET['scheduled'])) {
    $notice = 'Jadwal booking disimpan dan status menjadi Terkonfirmasi.';
}
if (isset($_GET['status_saved'])) {
    $notice = 'Status booking diperbarui.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $booking) {
    if (!adminCsrfValid()) {
        $message = 'Sesi tidak valid. Muat ulang halaman lalu coba lagi.';
    } elseif (!empty($_POST['cancel'])) {
        try {
            Booking::cancel($id);
            Activity::log('booking.cancel', 'Membatalkan booking ' . $booking['customer_name'] . ' (' . $booking['date'] . ' ' . $booking['time'] . ')', [
                'business_id' => Tenant::id(),
                'target_type' => 'booking',
                'target_id' => $id,
            ]);
            header('Location: bookings.php?status=all&cancelled=1');
            exit;
        } catch (Throwable $e) {
            $message = $e->getMessage();
        }
    } elseif (isset($_POST['save_status'])) {
        try {
            $newStatus = (string)($_POST['status'] ?? '');
            $updated = Booking::updateStatus($id, $newStatus);
            Activity::log('booking.status', 'Mengubah status booking ' . $updated['customer_name'] . ' menjadi ' . $newStatus, [
                'business_id' => Tenant::id(),
                'target_type' => 'booking',
                'target_id' => $id,
            ]);
            $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));
            header('Location: booking-view.php?id=' . $id . '&status_saved=1');
            exit;
        } catch (Throwable $e) {
            $message = $e->getMessage();
        }
    } elseif (isset($_POST['save_schedule'])) {
        try {
            $updated = Booking::setSchedule($id, (string)($_POST['date'] ?? ''), (string)($_POST['time'] ?? ''), (int)($_POST['duration'] ?? 0), !empty($_POST['meet']));
            Activity::log('booking.schedule', 'Mengatur jadwal booking ' . $updated['customer_name'] . ' menjadi ' . $updated['date'] . ' ' . $updated['time'], [
                'business_id' => Tenant::id(),
                'target_type' => 'booking',
                'target_id' => $id,
            ]);
            $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));
            header('Location: booking-view.php?id=' . $id . '&scheduled=1');
            exit;
        } catch (Throwable $e) {
            $message = $e->getMessage();
        }
    } elseif (!empty($_POST['generate_meet'])) {
        try {
            $updated = Booking::generateMeetLink($id);
            Activity::log('booking.meet', 'Membuat link Google Meet untuk booking ' . $updated['customer_name'] . ' (' . $updated['date'] . ' ' . $updated['time'] . ')', [
                'business_id' => Tenant::id(),
                'target_type' => 'booking',
                'target_id' => $id,
            ]);
            $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));
            header('Location: booking-view.php?id=' . $id . '&meet=1');
            exit;
        } catch (Throwable $e) {
            $message = $e->getMessage();
        }
    }
}

if (!$booking) {
    require __DIR__ . '/_header.php';
    ?>
    <div class="page-head">
      <div class="page-head__main">
        <h2>Booking tidak ditemukan</h2>
        <p class="sub">Data booking mungkin sudah dihapus.</p>
      </div>
      <div class="page-head__actions">
        <a class="btn" href="bookings.php?status=all">Kembali ke daftar</a>
      </div>
    </div>
    <section class="panel">
      <div class="empty-state">
        <div class="empty-state__icon">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2"></rect><line x1="3" y1="10" x2="21" y2="10"></line></svg>
        </div>
        <h3>Booking tidak tersedia</h3>
        <p>Booking ini tidak ada di bisnis yang sedang aktif.</p>
        <a class="btn primary" href="bookings.php?status=all">Lihat semua booking</a>
      </div>
    </section>
    <?php
    require __DIR__ . '/_footer.php';
    exit;
}

$formData = json_decode((string)($booking['form_data'] ?? ''), true);
if (!is_array($formData)) {
    $formData = [];
}

$status = (string)$booking['status'];
$statusLabels = ['confirmed' => 'Terkonfirmasi', 'cancelled' => 'Dibatalkan', 'pending' => 'Menunggu'];
$isOnline = (string)($booking['meeting_mode'] ?? '') !== 'offline';
$autoMeetSetting = Cms::setting('auto_meet', '1') === '1';

$serviceRow = (int)($booking['service_id'] ?? 0) > 0 ? Booking::findService((int)$booking['service_id']) : null;
$meeting = Booking::meetingSettings($serviceRow);
$meetingLocation = trim((string)$meeting['location']);

$durationMin = 0;
if (!empty($booking['start_at']) && !empty($booking['end_at'])) {
    $durationMin = (int)round((strtotime((string)$booking['end_at']) - strtotime((string)$booking['start_at'])) / 60);
}

$__bookName = (string)($booking['service_name'] ?: $booking['service_db_name']);
$__svcName = trim((string)($booking['booking_service_name'] ?? ''));

require __DIR__ . '/_header.php';
?>
<div class="page-head">
  <div class="page-head__main">
    <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
      <h2 style="margin:0">Booking #<?= (int)$booking['id'] ?></h2>
      <span class="badge <?= h($status) ?>"><?= h($statusLabels[$status] ?? ucfirst($status)) ?></span>
    </div>
    <p class="sub">Dibuat <?= h(adminDateTime((string)$booking['created_at'])) ?></p>
  </div>
  <div class="page-head__actions">
    <a class="btn" href="bookings.php?status=all">Kembali</a>
    <?php if (empty($booking['meet_link']) && $status !== 'cancelled' && trim((string)$booking['date']) !== ''): ?>
      <form method="post">
        <?= adminCsrfInput() ?>
        <input type="hidden" name="generate_meet" value="1">
        <button class="btn primary" type="submit">Buat Google Meet</button>
      </form>
    <?php endif; ?>
    <?php if ($status === 'confirmed' || $status === 'pending'): ?>
      <?php
        $__cancelMsg = trim((string)$booking['date']) === ''
            ? 'Batalkan permintaan booking ' . $booking['customer_name'] . '?'
            : 'Batalkan booking ' . $booking['customer_name'] . ' pada ' . adminDate((string)$booking['date']) . ' pukul ' . $booking['time'] . '?';
      ?>
      <form method="post" data-confirm="<?= h($__cancelMsg) ?>" data-confirm-label="Ya, batalkan">
        <?= adminCsrfInput() ?>
        <input type="hidden" name="cancel" value="1">
        <button class="btn danger" type="submit">Batalkan booking</button>
      </form>
    <?php endif; ?>
  </div>
</div>

<?php if ($notice): ?>
  <div class="alert ok" role="status">
    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M20 6 9 17l-5-5"></path></svg>
    <span><?= h($notice) ?></span>
  </div>
<?php endif; ?>
<?php if ($message): ?>
  <div class="alert err" role="alert">
    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><circle cx="12" cy="12" r="9"></circle><path d="M12 8v5"></path><path d="M12 16h.01"></path></svg>
    <span><?= h($message) ?></span>
  </div>
<?php endif; ?>

<div class="two-col">
  <section class="panel">
    <div class="panel__head"><h3>Jadwal</h3></div>
    <div class="panel__body">
      <dl class="detail-list">
        <dt>Tipe Booking</dt><dd><?= h($__bookName) ?></dd>
        <?php if ($__svcName !== '' && $__svcName !== $__bookName): ?>
          <dt>Layanan</dt><dd><?= h($__svcName) ?></dd>
        <?php endif; ?>
        <?php if (trim((string)$booking['date']) === ''): ?>
          <dt>Jadwal</dt><dd>Belum dijadwalkan — <span class="muted">menunggu konfirmasi admin</span></dd>
        <?php else: ?>
          <dt>Tanggal</dt><dd><?= h(adminDate((string)$booking['date'])) ?></dd>
          <dt>Jam</dt><dd><?= h($booking['time']) ?> <?= h(adminTimezoneLabel()) ?></dd>
        <?php endif; ?>
        <?php if ($durationMin > 0): ?>
          <dt>Durasi</dt><dd><?= $durationMin ?> menit</dd>
        <?php endif; ?>
        <dt>Mode</dt>
        <dd>
          <span class="badge <?= $isOnline ? 'online' : 'offline' ?>"><?= $isOnline ? 'Online' : 'Tatap muka' ?></span>
          <?php if (!$isOnline && $meetingLocation !== ''): ?>
            <span class="muted" style="margin-left:6px"><?= h($meetingLocation) ?></span>
          <?php endif; ?>
        </dd>
        <?php if (!empty($booking['meet_link'])): ?>
          <dt>Google Meet</dt>
          <dd><a href="<?= h($booking['meet_link']) ?>" target="_blank" rel="noopener">Buka link pertemuan</a></dd>
        <?php endif; ?>
        <?php if (!empty($booking['google_admin_link'])): ?>
          <dt>Event Google</dt>
          <dd><a href="<?= h($booking['google_admin_link']) ?>" target="_blank" rel="noopener">Buka di Google Calendar</a></dd>
        <?php endif; ?>
      </dl>
    </div>
  </section>

  <section class="panel">
    <div class="panel__head"><h3>Pelanggan</h3></div>
    <div class="panel__body">
      <dl class="detail-list">
        <dt>Nama</dt><dd><strong><?= h($booking['customer_name']) ?></strong></dd>
        <dt>Email</dt><dd><a href="mailto:<?= h($booking['customer_email']) ?>"><?= h($booking['customer_email']) ?></a></dd>
        <dt>Telepon</dt><dd><a href="tel:<?= h($booking['customer_phone']) ?>"><?= h($booking['customer_phone']) ?></a></dd>
        <?php if (trim((string)$booking['notes']) !== ''): ?>
          <dt>Catatan</dt><dd style="white-space:pre-wrap"><?= h($booking['notes']) ?></dd>
        <?php endif; ?>
      </dl>
    </div>
  </section>
</div>

<section class="panel" id="kelola-booking">
  <div class="panel__head"><h3>Kelola booking</h3></div>
  <div class="panel__body">
    <div class="two-col">
      <form method="post" class="form-section" style="margin:0">
        <h4 class="form-section__title">Ubah status</h4>
        <?= adminCsrfInput() ?>
        <input type="hidden" name="save_status" value="1">
        <div class="field">
          <label class="field__label" for="bookingStatus">Status booking</label>
          <select id="bookingStatus" name="status">
            <option value="pending" <?= $status === 'pending' ? 'selected' : '' ?>>Menunggu</option>
            <option value="confirmed" <?= $status === 'confirmed' ? 'selected' : '' ?>>Terkonfirmasi</option>
            <option value="cancelled" <?= $status === 'cancelled' ? 'selected' : '' ?>>Dibatalkan</option>
          </select>
          <div class="field__hint">Status Terkonfirmasi membutuhkan jadwal. Atur jadwal terlebih dahulu bila booking belum punya tanggal.</div>
        </div>
        <div><button class="btn primary" type="submit">Simpan status</button></div>
      </form>

      <form method="post" class="form-section" style="margin:0">
        <h4 class="form-section__title">Atur jadwal</h4>
        <?= adminCsrfInput() ?>
        <input type="hidden" name="save_schedule" value="1">
        <div class="form-grid">
          <div class="field">
            <label class="field__label" for="bookingDate">Tanggal</label>
            <input id="bookingDate" name="date" type="date" value="<?= h((string)$booking['date']) ?>" required>
          </div>
          <div class="field">
            <label class="field__label" for="bookingTime">Jam</label>
            <input id="bookingTime" name="time" type="time" value="<?= h(substr((string)$booking['time'], 0, 5)) ?>" required>
          </div>
          <div class="field">
            <label class="field__label" for="bookingDuration">Durasi (menit)</label>
            <input id="bookingDuration" name="duration" type="number" min="5" step="5" value="<?= $durationMin > 0 ? (int)$durationMin : '' ?>" placeholder="Ikuti durasi layanan">
          </div>
          <div class="field">
            <span class="field__label">Pertemuan</span>
            <label class="check">
              <input type="checkbox" name="meet" value="1" <?= $autoMeetSetting && $isOnline && empty($booking['meet_link']) ? 'checked' : '' ?>>
              <span>Buat link Google Meet<small>Jika Google Calendar terhubung.</small></span>
            </label>
          </div>
        </div>
        <div><button class="btn primary" type="submit">Simpan jadwal &amp; konfirmasi</button></div>
      </form>
    </div>
  </div>
</section>

<section class="panel">
  <div class="panel__head"><h3>Jawaban formulir</h3></div>
  <?php if (!$formData): ?>
    <div class="empty-state" style="padding:30px 20px">
      <h3>Tidak ada jawaban tambahan</h3>
      <p>Booking ini tidak memakai pertanyaan formulir tambahan.</p>
    </div>
  <?php else: ?>
    <div class="panel__body">
      <dl class="detail-list">
        <?php foreach ($formData as $key => $answer): ?>
          <dt><?= h((string)($answer['label'] ?? $key)) ?></dt>
          <dd style="white-space:pre-wrap"><?= h((string)($answer['value'] ?? '')) ?></dd>
        <?php endforeach; ?>
      </dl>
    </div>
  <?php endif; ?>
</section>

<?php require __DIR__ . '/_footer.php'; ?>
