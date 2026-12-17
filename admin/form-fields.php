<?php
/**
 * admin/form-fields.php — pertanyaan tambahan pada formulir booking.
 * Setiap pertanyaan bisa berlaku untuk semua tipe booking atau khusus satu tipe booking.
 */
declare(strict_types=1);

require_once __DIR__ . '/_init.php';
requireAdmin();

use App\Booking;

$message = '';
$error = '';
$types = [
    'text' => 'Teks singkat',
    'textarea' => 'Teks panjang',
    'email' => 'Email',
    'tel' => 'Telepon / WhatsApp',
    'number' => 'Angka',
    'select' => 'Pilihan (dropdown)',
    'checkbox' => 'Centang (ya/tidak)',
];

$services = Booking::allServices();
$serviceNames = [];
foreach ($services as $svc) {
    $serviceNames[(int)$svc['id']] = (string)$svc['name'];
}

$filterServiceId = (int)($_GET['service_id'] ?? 0);
if ($filterServiceId > 0 && !isset($serviceNames[$filterServiceId])) {
    $filterServiceId = 0;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!adminCsrfValid()) {
        $error = 'Sesi tidak valid. Muat ulang halaman lalu coba lagi.';
    } else {
        try {
            if (isset($_POST['delete_id'])) {
                Booking::deleteField((int)$_POST['delete_id']);
                $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));
                $returnTo = (int)($_POST['return_service_id'] ?? 0);
                header('Location: form-fields.php?deleted=1' . ($returnTo > 0 ? '&service_id=' . $returnTo : ''));
                exit;
            }
            $id = isset($_POST['update_id']) ? (int)$_POST['update_id'] : null;
            Booking::saveField($_POST, $id);
            $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));
            $target = (int)($_POST['service_id'] ?? 0);
            header('Location: form-fields.php?saved=1' . ($target > 0 ? '&service_id=' . $target : ''));
            exit;
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }
    }
}

if (isset($_GET['saved'])) {
    $message = 'Pertanyaan formulir disimpan.';
}
if (isset($_GET['deleted'])) {
    $message = 'Pertanyaan formulir dihapus.';
}

$fields = Booking::fields(false, $filterServiceId > 0 ? $filterServiceId : null);
$edit = null;
if (isset($_GET['edit'])) {
    $edit = Booking::field((int)$_GET['edit']);
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $error !== '' && isset($_POST['update_id'])) {
    $edit = Booking::field((int)$_POST['update_id']) ?: $edit;
}

$formError = $error !== '' && !isset($_POST['delete_id']);

$form = $edit ?: [
    'service_id' => $filterServiceId,
    'label' => '',
    'field_key' => '',
    'type' => 'text',
    'placeholder' => '',
    'options' => '',
    'sort_order' => 0,
    'required' => 0,
    'is_active' => 1,
];

// Pertahankan isian pengguna bila validasi gagal.
if ($formError) {
    $form = [
        'service_id' => (int)($_POST['service_id'] ?? 0),
        'label' => (string)($_POST['label'] ?? ''),
        'field_key' => (string)($_POST['field_key'] ?? ''),
        'type' => (string)($_POST['type'] ?? 'text'),
        'placeholder' => (string)($_POST['placeholder'] ?? ''),
        'options' => (string)($_POST['options'] ?? ''),
        'sort_order' => (int)($_POST['sort_order'] ?? 0),
        'required' => isset($_POST['required']) ? 1 : 0,
        'is_active' => isset($_POST['is_active']) ? 1 : 0,
    ];
}

$selectedServiceId = (int)($form['service_id'] ?? 0);
$showForm = isset($_GET['new']) || $edit !== null || $formError;
$qPrefix = $filterServiceId > 0 ? 'service_id=' . $filterServiceId . '&' : '';
$newUrl = 'form-fields.php?' . $qPrefix . 'new=1#form-pertanyaan';
$closeUrl = 'form-fields.php' . ($filterServiceId > 0 ? '?service_id=' . $filterServiceId : '');
$filterLabel = $filterServiceId > 0 ? ($serviceNames[$filterServiceId] ?? 'Tipe booking') : 'Semua tipe booking';

require __DIR__ . '/_header.php';
?>
<div class="page-head">
  <div class="page-head__main">
    <h2>Form Booking</h2>
    <p class="sub">Tambahkan pertanyaan untuk semua tipe booking atau khusus satu tipe booking.</p>
  </div>
  <div class="page-head__actions">
    <a class="btn" href="services.php">Tipe Booking</a>
    <a class="btn primary" href="<?= h($newUrl) ?>">+ Tambah pertanyaan</a>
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
<section class="panel" id="form-pertanyaan">
  <div class="panel__head">
    <h3><?= $edit ? 'Edit pertanyaan' : 'Tambah pertanyaan' ?></h3>
    <span class="spacer"></span>
    <a class="btn ghost small" href="<?= h($closeUrl) ?>">Tutup</a>
  </div>
  <form method="post">
    <div class="panel__body">
      <?= adminCsrfInput() ?>
      <?php if ($edit): ?>
        <input type="hidden" name="update_id" value="<?= (int)$edit['id'] ?>">
      <?php endif; ?>

      <div class="form-section">
        <h4 class="form-section__title">Pertanyaan</h4>
        <div class="form-grid">
          <div class="field">
            <label class="field__label" for="ff-service">Berlaku untuk</label>
            <select id="ff-service" name="service_id">
              <option value="0" <?= $selectedServiceId === 0 ? 'selected' : '' ?>>Semua tipe booking</option>
              <?php foreach ($services as $svc): ?>
                <option value="<?= (int)$svc['id'] ?>" <?= $selectedServiceId === (int)$svc['id'] ? 'selected' : '' ?>>
                  <?= h($svc['name']) ?>
                </option>
              <?php endforeach; ?>
            </select>
            <div class="field__hint">Pilih tipe booking agar pertanyaan hanya muncul pada tipe tersebut.</div>
          </div>
          <div class="field">
            <label class="field__label" for="ff-type">Jenis pertanyaan</label>
            <select id="ff-type" name="type">
              <?php foreach ($types as $value => $label): ?>
                <option value="<?= h($value) ?>" <?= ($form['type'] ?? 'text') === $value ? 'selected' : '' ?>><?= h($label) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field field--full">
            <label class="field__label" for="ff-label">Label pertanyaan <span class="req" aria-hidden="true">*</span></label>
            <input id="ff-label" name="label" value="<?= h($form['label'] ?? '') ?>" required autocomplete="off" placeholder="Contoh: Nama perusahaan">
          </div>
          <div class="field field--full">
            <label class="field__label" for="ff-key">Kunci data (opsional)</label>
            <input id="ff-key" name="field_key" value="<?= h($form['field_key'] ?? '') ?>" placeholder="otomatis dari label">
            <div class="field__hint">Dipakai sebagai nama kolom di data booking. Harus unik dalam satu tipe booking.</div>
          </div>
        </div>
      </div>

      <div class="form-section">
        <h4 class="form-section__title">Tampilan &amp; aturan</h4>
        <div class="form-grid">
          <div class="field">
            <label class="field__label" for="ff-placeholder">Placeholder</label>
            <input id="ff-placeholder" name="placeholder" value="<?= h($form['placeholder'] ?? '') ?>" placeholder="Contoh: PT Maju Jaya">
          </div>
          <div class="field">
            <label class="field__label" for="ff-sort">Urutan</label>
            <input id="ff-sort" name="sort_order" type="number" min="0" value="<?= h($form['sort_order'] ?? 0) ?>">
          </div>
          <div class="field field--full" id="ff-options-wrap">
            <label class="field__label" for="ff-options">Opsi pilihan</label>
            <textarea id="ff-options" name="options" style="min-height:76px" placeholder="Satu opsi per baris. Hanya dipakai untuk jenis Pilihan."><?= h($form['options'] ?? '') ?></textarea>
          </div>
          <div class="field">
            <span class="field__label">Kewajiban</span>
            <label class="check">
              <input type="checkbox" name="required" value="1" <?= !empty($form['required']) ? 'checked' : '' ?>>
              <span>Wajib diisi<small>Pelanggan harus mengisi pertanyaan ini.</small></span>
            </label>
          </div>
          <div class="field">
            <span class="field__label">Status</span>
            <label class="check">
              <input type="checkbox" name="is_active" value="1" <?= !empty($form['is_active']) ? 'checked' : '' ?>>
              <span>Tampilkan di formulir<small>Pertanyaan nonaktif tidak muncul ke pelanggan.</small></span>
            </label>
          </div>
        </div>
      </div>
    </div>
    <div class="panel__foot">
      <a class="btn" href="<?= h($closeUrl) ?>">Batal</a>
      <button class="btn primary" type="submit"><?= $edit ? 'Simpan perubahan' : 'Tambah pertanyaan' ?></button>
    </div>
  </form>
</section>
<?php endif; ?>

<section class="panel">
  <div class="panel__head">
    <div>
      <h3>Daftar pertanyaan</h3>
      <div class="muted" style="font-size:12.5px;margin-top:2px">Menampilkan: <?= h($filterLabel) ?></div>
    </div>
    <span class="spacer"></span>
    <form method="get" class="inline-filter">
      <label for="filter-service" class="muted" style="font-size:12.5px">Filter</label>
      <select id="filter-service" name="service_id" onchange="this.form.submit()">
        <option value="0" <?= $filterServiceId === 0 ? 'selected' : '' ?>>Semua tipe booking</option>
        <?php foreach ($services as $svc): ?>
          <option value="<?= (int)$svc['id'] ?>" <?= $filterServiceId === (int)$svc['id'] ? 'selected' : '' ?>>
            <?= h($svc['name']) ?>
          </option>
        <?php endforeach; ?>
      </select>
      <noscript><button class="btn small" type="submit">Terapkan</button></noscript>
      <?php if ($filterServiceId > 0): ?>
        <a class="btn small" href="form-fields.php">Reset</a>
      <?php endif; ?>
    </form>
  </div>

  <?php if (!$fields): ?>
    <div class="empty-state">
      <div class="empty-state__icon">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M9 11l3 3L22 4"></path><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"></path></svg>
      </div>
      <h3>Belum ada pertanyaan tambahan</h3>
      <p>Formulir booking tetap memakai kolom bawaan: nama, email, WhatsApp, dan catatan.</p>
      <a class="btn primary" href="<?= h($newUrl) ?>">+ Tambah pertanyaan</a>
    </div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th scope="col">Pertanyaan</th>
            <th scope="col">Berlaku untuk</th>
            <th scope="col">Jenis</th>
            <th scope="col">Wajib</th>
            <th scope="col">Urutan</th>
            <th scope="col">Status</th>
            <th scope="col" style="text-align:right">Aksi</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($fields as $f):
            $fServiceId = (int)($f['service_id'] ?? 0);
        ?>
          <tr>
            <td>
              <div class="cell-title"><?= h($f['label']) ?></div>
              <div class="cell-mono"><?= h($f['field_key']) ?></div>
            </td>
            <td data-label="Berlaku untuk">
              <?php if ($fServiceId === 0): ?>
                <span class="badge home">Semua</span>
              <?php else: ?>
                <?= h($serviceNames[$fServiceId] ?? 'Tipe #' . $fServiceId) ?>
              <?php endif; ?>
            </td>
            <td data-label="Jenis"><?= h($types[$f['type']] ?? $f['type']) ?></td>
            <td data-label="Wajib"><?= !empty($f['required']) ? 'Ya' : '<span class="muted">Tidak</span>' ?></td>
            <td data-label="Urutan" class="num"><?= (int)$f['sort_order'] ?></td>
            <td data-label="Status"><span class="badge <?= !empty($f['is_active']) ? 'confirmed' : 'cancelled' ?>"><?= !empty($f['is_active']) ? 'Aktif' : 'Nonaktif' ?></span></td>
            <td data-label="Aksi">
              <div class="row-actions">
                <a class="btn small icon" href="form-fields.php?<?= h($qPrefix) ?>edit=<?= (int)$f['id'] ?>#form-pertanyaan" title="Edit pertanyaan" aria-label="Edit pertanyaan"><?= adminActionIcon('edit') ?></a>
                <form method="post" data-confirm="Hapus pertanyaan &quot;<?= h($f['label']) ?>&quot;?" data-confirm-label="Ya, hapus">
                  <?= adminCsrfInput() ?>
                  <input type="hidden" name="delete_id" value="<?= (int)$f['id'] ?>">
                  <input type="hidden" name="return_service_id" value="<?= $filterServiceId ?>">
                  <button class="btn danger small icon" type="submit" title="Hapus pertanyaan" aria-label="Hapus pertanyaan"><?= adminActionIcon('trash') ?></button>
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

<script>
(function () {
  var type = document.getElementById('ff-type');
  var wrap = document.getElementById('ff-options-wrap');
  if (!type || !wrap) return;
  function sync() { wrap.hidden = type.value !== 'select'; }
  type.addEventListener('change', sync);
  sync();
})();
</script>

<?php require __DIR__ . '/_footer.php'; ?>
