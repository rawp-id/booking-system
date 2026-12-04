<?php
/**
 * master/business-edit.php — kelola satu bisnis dari panel master.
 */
declare(strict_types=1);

require_once __DIR__ . '/_init.php';

use App\Activity;
use App\Auth;
use App\Db;
use App\Platform;
use App\Saas;

$master = requireMaster();
$id = (int)($_GET['id'] ?? 0);
$business = $id > 0 ? Platform::business($id) : null;
if (!$business) {
    http_response_code(404);
    require __DIR__ . '/_header.php';
    echo '<div class="empty">Bisnis tidak ditemukan. <a href="businesses.php">Kembali ke daftar.</a></div>';
    require __DIR__ . '/_footer.php';
    exit;
}

$error = '';
$notice = '';
if (isset($_GET['saved'])) {
    $notice = 'Perubahan bisnis disimpan.';
} elseif (isset($_GET['created'])) {
    $notice = 'Bisnis baru berhasil dibuat.';
} elseif (isset($_GET['password'])) {
    $notice = 'Password pemilik berhasil direset.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!masterCsrfValid()) {
        $error = 'Sesi tidak valid. Muat ulang halaman.';
    } else {
        $action = (string)($_POST['action'] ?? 'save');
        try {
            if ($action === 'delete') {
                $confirm = trim((string)($_POST['confirm_slug'] ?? ''));
                if ($confirm !== (string)$business['slug']) {
                    throw new RuntimeException('Ketik slug bisnis dengan benar untuk konfirmasi hapus.');
                }
                Activity::log('business.delete', 'Menghapus bisnis ' . $business['name'], [
                    'business_id' => $id,
                    'target_type' => 'business',
                    'target_id' => $id,
                ]);
                Platform::deleteBusiness($id);
                $_SESSION['platform_csrf'] = bin2hex(random_bytes(32));
                header('Location: businesses.php?deleted=1');
                exit;
            }
            if ($action === 'impersonate') {
                $owner = Platform::ownerOf($id);
                if (!$owner) {
                    throw new RuntimeException('Bisnis ini tidak punya pemilik aktif.');
                }
                Activity::log('master.impersonate', 'Masuk sebagai pemilik ' . $business['name'], [
                    'business_id' => $id,
                    'target_type' => 'business',
                    'target_id' => $id,
                ]);
                $_SESSION['platform_impersonator'] = (int)$master['id'];
                $_SESSION['platform_impersonator_business'] = $id;
                Auth::loginUser($owner);
                header('Location: ../admin/');
                exit;
            }
            if ($action === 'reset_password') {
                $owner = Platform::ownerOf($id);
                if (!$owner) {
                    throw new RuntimeException('Bisnis ini tidak punya pemilik aktif.');
                }
                $password = (string)($_POST['owner_password'] ?? '');
                if (strlen($password) < 8) {
                    throw new RuntimeException('Password baru minimal 8 karakter.');
                }
                Db::affect('UPDATE users SET password_hash = :hash WHERE id = :id', [
                    ':hash' => password_hash($password, PASSWORD_DEFAULT),
                    ':id' => (int)$owner['id'],
                ]);
                Activity::log('business.password', 'Mereset password pemilik ' . $business['name'], [
                    'business_id' => $id,
                    'target_type' => 'user',
                    'target_id' => (int)$owner['id'],
                ]);
                $_SESSION['platform_csrf'] = bin2hex(random_bytes(32));
                header('Location: business-edit.php?id=' . $id . '&password=1');
                exit;
            }

            Platform::updateBusiness($id, $_POST);
            Activity::log('business.update', 'Memperbarui bisnis ' . $business['name'], [
                'business_id' => $id,
                'target_type' => 'business',
                'target_id' => $id,
            ]);
            $_SESSION['platform_csrf'] = bin2hex(random_bytes(32));
            header('Location: business-edit.php?id=' . $id . '&saved=1');
            exit;
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }
    }
    // Muat ulang data setelah error agar form menampilkan nilai terbaru.
    $business = Platform::business($id) ?? $business;
}

$owner = Platform::ownerOf($id);
$stats = Saas::stats($id);
$summary = Platform::businessSummary($id);
$recentBookings = Platform::bookings(['business_id' => $id, 'limit' => 5]);
$recentPayments = Platform::payments(['business_id' => $id, 'limit' => 5]);
$publicBase = '../b/' . $business['slug'];
$plan = Saas::plan((string)$business['plan']);
$trialDate = substr((string)$business['trial_ends_at'], 0, 10);

require __DIR__ . '/_header.php';
?>
<div class="page-title-row">
  <div>
    <h1><?= h($business['name']) ?></h1>
    <p class="sub">Kelola identitas, langganan, dan operasional bisnis ini.</p>
  </div>
  <div class="actions-row">
    <a class="btn" href="businesses.php">← Daftar bisnis</a>
    <a class="btn" href="<?= h($publicBase) ?>" target="_blank" rel="noopener">Lihat situs</a>
  </div>
</div>

<?php if ($notice): ?><div class="alert ok"><?= h($notice) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert err"><?= h($error) ?></div><?php endif; ?>

<?php if (!empty($_SESSION['platform_impersonator'])): ?>
  <div class="alert warn">Sesi impersonasi masih aktif. Buka <a href="stop-impersonate.php">kembali ke master</a> saat selesai.</div>
<?php endif; ?>

<div class="split">
  <div>
    <form method="post">
      <?= masterCsrfInput() ?>
      <input type="hidden" name="action" value="save">

      <div class="card">
        <h3 style="margin:0 0 14px">Identitas bisnis</h3>
        <div class="form-grid">
          <div class="field">
            <label for="name">Nama bisnis (internal)</label>
            <input id="name" name="name" value="<?= h($business['name']) ?>" required maxlength="80">
          </div>
          <div class="field">
            <label for="slug">Slug URL</label>
            <input id="slug" name="slug" value="<?= h($business['slug']) ?>" required maxlength="60">
            <div class="help">Situs: <code>/b/<?= h($business['slug']) ?></code></div>
          </div>
          <div class="field">
            <label for="phone">Telepon</label>
            <input id="phone" name="phone" value="<?= h($business['phone']) ?>" maxlength="30">
          </div>
        </div>
      </div>

      <div class="card">
        <h3 style="margin:0 0 14px">Pemilik</h3>
        <div class="form-grid">
          <div class="field">
            <label for="ownerName">Nama pemilik</label>
            <input id="ownerName" name="owner_name" value="<?= h($business['owner_name']) ?>" maxlength="80">
          </div>
          <div class="field">
            <label for="ownerEmail">Email pemilik</label>
            <input id="ownerEmail" name="owner_email" type="email" value="<?= h($business['owner_email']) ?>">
            <div class="help">Email ini juga dipakai akun login pemilik.</div>
          </div>
        </div>
        <?php if ($owner): ?>
          <p class="muted" style="margin:0">Akun login: <strong><?= h($owner['name']) ?></strong> · <?= h($owner['email']) ?> · terakhir masuk <?= $owner['last_login_at'] !== '' ? h(date('d M Y H:i', strtotime((string)$owner['last_login_at']))) : 'belum pernah' ?></p>
        <?php else: ?>
          <p class="muted" style="margin:0">Belum ada akun pemilik aktif. Tambahkan lewat menu Pengguna.</p>
        <?php endif; ?>
      </div>

      <div class="card">
        <h3 style="margin:0 0 14px">Langganan &amp; status</h3>
        <div class="form-grid">
          <div class="field">
            <label for="plan">Paket</label>
            <select id="plan" name="plan">
              <?php foreach (Saas::PLANS as $key => $item): ?>
                <option value="<?= h($key) ?>" <?= $business['plan'] === $key ? 'selected' : '' ?>><?= h($item['label']) ?> — <?= h(masterPlanPrice((int)$item['price'])) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field">
            <label for="status">Status</label>
            <select id="status" name="status">
              <option value="active" <?= $business['status'] === 'active' ? 'selected' : '' ?>>Aktif</option>
              <option value="suspended" <?= $business['status'] !== 'active' ? 'selected' : '' ?>>Suspended</option>
            </select>
          </div>
          <div class="field">
            <label for="trial">Berakhir trial</label>
            <input id="trial" name="trial_ends_at" type="date" value="<?= h($trialDate) ?>">
            <div class="help">Kuota paket: <?= (int)$plan['booking_limit'] > 0 ? number_format((int)$plan['booking_limit'], 0, ',', '.') . ' booking/bulan' : 'tanpa batas' ?>.</div>
          </div>
        </div>
      </div>

      <div class="card">
        <h3 style="margin:0 0 14px">Operasional booking</h3>
        <div class="form-grid">
          <div class="field">
            <label for="timezone">Zona waktu</label>
            <input id="timezone" name="timezone" value="<?= h($business['timezone']) ?>" placeholder="Asia/Jakarta">
          </div>
          <div class="field">
            <label for="currency">Mata uang</label>
            <input id="currency" name="currency" value="<?= h($business['currency']) ?>" maxlength="8">
          </div>
          <div class="field">
            <label for="opening">Jam buka</label>
            <input id="opening" name="opening_time" type="time" value="<?= h($business['opening_time']) ?>">
          </div>
          <div class="field">
            <label for="closing">Jam tutup</label>
            <input id="closing" name="closing_time" type="time" value="<?= h($business['closing_time']) ?>">
          </div>
          <div class="field">
            <label for="days">Hari kerja</label>
            <input id="days" name="working_days" value="<?= h($business['working_days']) ?>" placeholder="1,2,3,4,5,6">
            <div class="help">1 = Senin … 7 = Minggu.</div>
          </div>
          <div class="field">
            <label for="interval">Interval slot (menit)</label>
            <input id="interval" name="slot_interval" type="number" min="5" max="240" value="<?= (int)$business['slot_interval'] ?>">
          </div>
          <div class="field">
            <label for="notice">Minimal pemberitahuan (menit)</label>
            <input id="notice" name="min_notice_minutes" type="number" min="0" max="10080" value="<?= (int)$business['min_notice_minutes'] ?>">
          </div>
          <div class="field">
            <label for="maxDays">Maksimal hari ke depan</label>
            <input id="maxDays" name="max_days_ahead" type="number" min="1" max="365" value="<?= (int)$business['max_days_ahead'] ?>">
          </div>
          <div class="field">
            <label for="calendar">Google Calendar ID</label>
            <input id="calendar" name="google_calendar_id" value="<?= h($business['google_calendar_id']) ?>" placeholder="primary">
          </div>
        </div>
      </div>

      <div class="actions-row">
        <button class="btn primary" type="submit">Simpan perubahan</button>
        <a class="btn" href="businesses.php">Batal</a>
      </div>
    </form>
  </div>

  <div>
    <div class="card">
      <h3 style="margin:0 0 12px">Ringkasan</h3>
      <dl class="kv" style="margin:0">
        <dt>Paket</dt><dd><?= masterBadge((string)$business['plan']) ?></dd>
        <dt>Status</dt><dd><?= masterBadge((string)$business['status']) ?></dd>
        <dt>Pengguna</dt><dd><?= (int)$stats['users'] ?></dd>
        <dt>Layanan</dt><dd><?= (int)$stats['services'] ?></dd>
        <dt>Halaman</dt><dd><?= (int)$stats['pages'] ?></dd>
        <dt>Booking</dt><dd><?= (int)$stats['bookings'] ?> (<?= (int)$summary['bookings_month'] ?> bulan ini)</dd>
        <dt>Pendapatan</dt><dd><?= h(masterMoney((int)$summary['revenue_total'])) ?></dd>
        <dt>Pendapatan bulan ini</dt><dd><?= h(masterMoney((int)$summary['revenue_month'])) ?></dd>
      </dl>
      <div class="actions-row" style="margin-top:14px">
        <a class="btn small" href="../b/<?= h($business['slug']) ?>/booking" target="_blank" rel="noopener">Halaman booking</a>
        <a class="btn small" href="../admin/" target="_blank" rel="noopener">Admin bisnis</a>
        <a class="btn small" href="bookings.php?business_id=<?= $id ?>">Booking</a>
        <a class="btn small" href="payments.php?business_id=<?= $id ?>">Pembayaran</a>
      </div>
    </div>

    <div class="card">
      <div class="toolbar" style="margin-bottom:8px">
        <h3 style="margin:0">Booking terbaru</h3>
        <div class="spacer"></div>
        <a class="btn small" href="bookings.php?business_id=<?= $id ?>">Semua</a>
      </div>
      <?php if (!$recentBookings): ?>
        <p class="muted" style="margin:0">Belum ada booking.</p>
      <?php else: ?>
        <div class="kv" style="gap:8px 12px">
          <?php foreach ($recentBookings as $row): ?>
            <div style="display:flex;justify-content:space-between;gap:10px;border-bottom:1px solid var(--line);padding-bottom:6px">
              <span>
                <strong><?= h(date('d M', strtotime((string)$row['date']))) ?> <?= h(substr((string)$row['time'], 0, 5)) ?></strong>
                <span class="muted">· <?= h($row['customer_name']) ?></span>
              </span>
              <span><?= masterBadge((string)$row['status']) ?></span>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>

    <div class="card">
      <div class="toolbar" style="margin-bottom:8px">
        <h3 style="margin:0">Pembayaran terbaru</h3>
        <div class="spacer"></div>
        <a class="btn small" href="payment-edit.php?business_id=<?= $id ?>">+ Catat</a>
      </div>
      <?php if (!$recentPayments): ?>
        <p class="muted" style="margin:0">Belum ada pembayaran tercatat.</p>
      <?php else: ?>
        <div class="kv" style="gap:8px 12px">
          <?php foreach ($recentPayments as $row): ?>
            <div style="display:flex;justify-content:space-between;gap:10px;border-bottom:1px solid var(--line);padding-bottom:6px">
              <span>
                <strong><?= h($row['invoice_no']) ?></strong>
                <span class="muted">· <?= h(masterMoney((int)$row['amount'], (string)$row['currency'])) ?></span>
              </span>
              <span><?= masterBadge((string)$row['status']) ?></span>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>

    <div class="card">
      <h3 style="margin:0 0 8px">Reset password pemilik</h3>
      <p class="muted" style="margin:0 0 12px">Atur ulang password login pemilik tanpa mengubah data lain.</p>
      <form method="post">
        <?= masterCsrfInput() ?>
        <input type="hidden" name="action" value="reset_password">
        <div class="field">
          <label for="ownerPassword">Password baru</label>
          <input id="ownerPassword" name="owner_password" type="password" minlength="8" autocomplete="new-password" required>
        </div>
        <button class="btn small" type="submit" <?= $owner ? '' : 'disabled' ?>>Reset password</button>
      </form>
    </div>

    <div class="card">
      <h3 style="margin:0 0 8px">Masuk sebagai pemilik</h3>
      <p class="muted" style="margin:0 0 12px">Buka dashboard bisnis ini tanpa mengetik password pemilik. Gunakan untuk bantuan/support.</p>
      <form method="post">
        <?= masterCsrfInput() ?>
        <input type="hidden" name="action" value="impersonate">
        <button class="btn primary small" type="submit" <?= $owner ? '' : 'disabled' ?>>Masuk sebagai pemilik</button>
      </form>
      <?php if (empty($_SESSION['platform_impersonator'])): ?>
        <p class="help" style="margin-top:10px">Untuk kembali, gunakan tombol di banner admin bisnis atau buka <a href="stop-impersonate.php">kembali ke master</a>.</p>
      <?php endif; ?>
    </div>

    <div class="card" style="margin-bottom:0;border-color:#f1b7b2">
      <h3 style="margin:0 0 8px;color:var(--danger-ink)">Hapus bisnis</h3>
      <p class="muted" style="margin:0 0 12px">Menghapus bisnis akan menghapus seluruh layanan, booking, halaman, postingan, media, dan penggunanya. Tindakan ini tidak bisa dibatalkan.</p>
      <form method="post" onsubmit="return confirm('Hapus bisnis ini secara permanen?');">
        <?= masterCsrfInput() ?>
        <input type="hidden" name="action" value="delete">
        <div class="field">
          <label for="confirmSlug">Ketik <code><?= h($business['slug']) ?></code> untuk konfirmasi</label>
          <input id="confirmSlug" name="confirm_slug" autocomplete="off">
        </div>
        <button class="btn danger small" type="submit">Hapus bisnis permanen</button>
      </form>
    </div>
  </div>
</div>

<?php require __DIR__ . '/_footer.php'; ?>
