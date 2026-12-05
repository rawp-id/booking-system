<?php
declare(strict_types=1);
require_once __DIR__ . '/_init.php';
requireAdmin();

use App\Booking;
use App\Tenant;

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!adminCsrfValid()) {
        $error = 'Sesi tidak valid. Muat ulang halaman lalu coba lagi.';
    } else {
        try {
            if (isset($_POST['add']) || isset($_POST['update_id'])) {
                $name = trim((string)($_POST['name'] ?? ''));
                if ($name === '' || (int)($_POST['duration'] ?? 0) <= 0) {
                    throw new RuntimeException('Nama dan durasi wajib diisi.');
                }
                $payload = [
                    'name' => $name,
                    'description' => (string)($_POST['description'] ?? ''),
                    'duration' => (int)($_POST['duration'] ?? 30),
                    'price' => (int)($_POST['price'] ?? 0),
                    'meeting_mode' => (string)($_POST['meeting_mode'] ?? ''),
                    'meeting_location' => (string)($_POST['meeting_location'] ?? ''),
                    'is_active' => (int)($_POST['is_active'] ?? 1),
                    'sort_order' => (int)($_POST['sort_order'] ?? 0),
                ];
                $id = isset($_POST['update_id']) ? (int)$_POST['update_id'] : null;
                Booking::upsertService($payload, $id);
                $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));
                header('Location: services.php?saved=1');
                exit;
            } elseif (isset($_POST['delete_id'])) {
                Booking::deleteService((int)$_POST['delete_id']);
                $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));
                header('Location: services.php?deleted=1');
                exit;
            }
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }
    }
}

if (isset($_GET['saved'])) {
    $message = 'Tipe booking disimpan.';
}
if (isset($_GET['deleted'])) {
    $message = 'Tipe booking dihapus.';
}

$services = Booking::allServices();
$edit = isset($_GET['edit']) ? Booking::findService((int)$_GET['edit']) : null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $error !== '' && isset($_POST['update_id'])) {
    $edit = Booking::findService((int)$_POST['update_id']) ?: $edit;
}

$formError = $error !== '' && !isset($_POST['delete_id']);

$form = $edit ?: [
    'name' => '',
    'description' => '',
    'duration' => 60,
    'price' => 0,
    'meeting_mode' => '',
    'meeting_location' => '',
    'is_active' => 1,
    'sort_order' => 0,
];

// Pertahankan isian pengguna bila validasi gagal.
if ($formError) {
    $form = [
        'name' => (string)($_POST['name'] ?? ''),
        'description' => (string)($_POST['description'] ?? ''),
        'duration' => (int)($_POST['duration'] ?? 0),
        'price' => (int)($_POST['price'] ?? 0),
        'meeting_mode' => (string)($_POST['meeting_mode'] ?? ''),
        'meeting_location' => (string)($_POST['meeting_location'] ?? ''),
        'is_active' => (int)($_POST['is_active'] ?? 0),
        'sort_order' => (int)($_POST['sort_order'] ?? 0),
    ];
}

$showForm = isset($_GET['new']) || $edit !== null || $formError;

$serviceCounts = [];
foreach (Booking::allBookingServices() as $bs) {
    $sid = (int)($bs['service_id'] ?? 0);
    $serviceCounts[$sid] = ($serviceCounts[$sid] ?? 0) + 1;
}

require __DIR__ . '/_header.php';
?>
<div class="page-head">
  <div class="page-head__main">
    <h2>Tipe Booking</h2>
    <p class="sub">Kelompokkan layanan ke dalam tipe booking. Setiap tipe punya mode pertemuan dan formulir sendiri.</p>
  </div>
  <div class="page-head__actions">
    <a class="btn primary" href="services.php?new=1#form-tipe">+ Tambah tipe booking</a>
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

<?php if ($showForm): ?>
<section class="panel" id="form-tipe">
  <div class="panel__head">
    <h3><?= $edit ? 'Edit tipe booking' : 'Tambah tipe booking' ?></h3>
    <span class="spacer"></span>
    <a class="btn ghost small" href="services.php">Tutup</a>
  </div>
  <form method="post">
    <div class="panel__body">
      <?= adminCsrfInput() ?>
      <?php if ($edit): ?>
        <input type="hidden" name="update_id" value="<?= (int)$edit['id'] ?>">
      <?php else: ?>
        <input type="hidden" name="add" value="1">
      <?php endif; ?>

      <div class="form-section">
        <h4 class="form-section__title">Informasi</h4>
        <div class="form-grid">
          <div class="field field--full">
            <label class="field__label" for="svc-name">Nama tipe booking <span class="req" aria-hidden="true">*</span></label>
            <input id="svc-name" name="name" value="<?= h($form['name'] ?? '') ?>" required autocomplete="off" placeholder="Contoh: Konsultasi Online">
          </div>
          <div class="field field--full">
            <label class="field__label" for="svc-desc">Deskripsi</label>
            <textarea id="svc-desc" name="description" style="min-height:72px" placeholder="Tampil di halaman booking pelanggan."><?= h($form['description'] ?? '') ?></textarea>
            <div class="field__hint">Jelaskan singkat tipe booking ini agar pelanggan mudah memilih.</div>
          </div>
        </div>
      </div>

      <div class="form-section">
        <h4 class="form-section__title">Pertemuan</h4>
        <div class="form-grid">
          <div class="field">
            <label class="field__label" for="svc-mode">Mode pertemuan</label>
            <select id="svc-mode" name="meeting_mode">
              <option value="" <?= ($form['meeting_mode'] ?? '') === '' ? 'selected' : '' ?>>Ikuti pengaturan bisnis</option>
              <option value="online" <?= ($form['meeting_mode'] ?? '') === 'online' ? 'selected' : '' ?>>Online (Google Meet)</option>
              <option value="offline" <?= ($form['meeting_mode'] ?? '') === 'offline' ? 'selected' : '' ?>>Tatap muka</option>
            </select>
          </div>
          <div class="field">
            <label class="field__label" for="svc-location">Lokasi khusus</label>
            <input id="svc-location" name="meeting_location" value="<?= h($form['meeting_location'] ?? '') ?>" placeholder="Kosongkan untuk ikut pengaturan bisnis">
          </div>
        </div>
      </div>

      <div class="form-section">
        <h4 class="form-section__title">Pengaturan</h4>
        <div class="form-grid">
          <div class="field">
            <label class="field__label" for="svc-duration">Durasi default (menit) <span class="req" aria-hidden="true">*</span></label>
            <input id="svc-duration" name="duration" type="number" min="5" step="5" value="<?= h($form['duration'] ?? 60) ?>" required>
            <div class="field__hint">Dipakai untuk layanan baru.</div>
          </div>
          <input type="hidden" name="price" value="<?= h($form['price'] ?? 0) ?>">
          <div class="field">
            <label class="field__label" for="svc-sort">Urutan tampilan</label>
            <input id="svc-sort" name="sort_order" type="number" min="0" value="<?= h($form['sort_order'] ?? 0) ?>">
          </div>
          <div class="field">
            <label class="field__label" for="svc-status">Status</label>
            <select id="svc-status" name="is_active">
              <option value="1" <?= (int)($form['is_active'] ?? 1) === 1 ? 'selected' : '' ?>>Aktif</option>
              <option value="0" <?= (int)($form['is_active'] ?? 1) === 0 ? 'selected' : '' ?>>Tidak aktif</option>
            </select>
          </div>
        </div>
      </div>
    </div>
    <div class="panel__foot">
      <a class="btn" href="services.php">Batal</a>
      <button class="btn primary" type="submit"><?= $edit ? 'Simpan perubahan' : 'Tambah tipe booking' ?></button>
    </div>
  </form>
</section>
<?php endif; ?>

<section class="panel">
  <div class="panel__head">
    <h3>Daftar tipe booking</h3>
    <span class="spacer"></span>
    <span class="muted" style="font-size:12.5px"><?= count($services) ?> tipe</span>
  </div>
  <?php if (!$services): ?>
    <div class="empty-state">
      <div class="empty-state__icon">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M20 7h-9"></path><path d="M14 17H5"></path><circle cx="17" cy="17" r="3"></circle><circle cx="7" cy="7" r="3"></circle></svg>
      </div>
      <h3>Belum ada tipe booking</h3>
      <p>Buat tipe booking pertama, lalu tambahkan layanan di dalamnya.</p>
      <a class="btn primary" href="services.php?new=1#form-tipe">+ Tambah tipe booking</a>
    </div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th scope="col">Tipe booking</th>
            <th scope="col">Durasi</th>
            <th scope="col">Pertemuan</th>
            <th scope="col">Layanan</th>
            <th scope="col">Status</th>
            <th scope="col" style="text-align:right">Aksi</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($services as $s):
            $sid = (int)$s['id'];
            $mode = (string)($s['meeting_mode'] ?? '');
            $count = $serviceCounts[$sid] ?? 0;
        ?>
          <tr>
            <td>
              <div class="cell-title"><?= h($s['name']) ?></div>
              <?php if (trim((string)($s['description'] ?? '')) !== ''): ?>
                <div class="cell-sub"><?= h($s['description']) ?></div>
              <?php endif; ?>
            </td>
            <td data-label="Durasi"><?= (int)$s['duration'] ?> menit</td>
            <td data-label="Pertemuan">
              <span class="badge <?= $mode === 'online' ? 'online' : ($mode === 'offline' ? 'offline' : 'home') ?>"><?= $mode === 'online' ? 'Online' : ($mode === 'offline' ? 'Tatap muka' : 'Ikut bisnis') ?></span>
              <?php if ($mode === 'offline' && trim((string)($s['meeting_location'] ?? '')) !== ''): ?>
                <div class="cell-sub"><?= h($s['meeting_location']) ?></div>
              <?php endif; ?>
            </td>
            <td data-label="Layanan"><a class="btn small" href="booking-services.php?book=<?= $sid ?>"><?= $count ?> layanan</a></td>
            <td data-label="Status"><span class="badge <?= $s['is_active'] ? 'confirmed' : 'cancelled' ?>"><?= $s['is_active'] ? 'Aktif' : 'Nonaktif' ?></span></td>
            <td data-label="Aksi">
              <div class="row-actions">
                <a class="btn small" href="services.php?edit=<?= $sid ?>#form-tipe">Edit</a>
                <a class="btn small" href="form-fields.php?service_id=<?= $sid ?>">Form</a>
                <a class="btn small" href="embed.php#embed-<?= $sid ?>">Embed</a>
                <a class="btn small" href="<?= h(Tenant::url('booking')) ?>?service_id=<?= $sid ?>" target="_blank" rel="noopener">Pratinjau</a>
                <form method="post" data-confirm="Hapus tipe booking &quot;<?= h($s['name']) ?>&quot;? Layanan dan pertanyaan form di dalamnya juga akan dihapus." data-confirm-label="Ya, hapus">
                  <?= adminCsrfInput() ?>
                  <input type="hidden" name="delete_id" value="<?= $sid ?>">
                  <button class="btn danger small" type="submit">Hapus</button>
                </form>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<?php require __DIR__ . '/_footer.php'; ?>
