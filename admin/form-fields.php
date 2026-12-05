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

$selectedServiceId = $edit ? (int)$edit['service_id'] : $filterServiceId;

require __DIR__ . '/_header.php';
?>
<div class="page-title-row">
  <div>
    <h2>Form booking</h2>
    <p class="sub">Tambahkan pertanyaan untuk semua tipe booking atau khusus satu tipe booking.</p>
  </div>
</div>

<?php if ($message): ?><div class="alert ok"><?= h($message) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert err"><?= h($error) ?></div><?php endif; ?>

<div class="card">
  <h3 style="margin:0 0 12px"><?= $edit ? 'Edit pertanyaan' : 'Tambah pertanyaan' ?></h3>
  <form method="post" class="form-grid" style="gap:12px 20px">
    <?= adminCsrfInput() ?>
    <?php if ($edit): ?>
      <input type="hidden" name="update_id" value="<?= (int)$edit['id'] ?>">
    <?php endif; ?>
    <div>
      <label>Tipe booking</label>
      <select name="service_id">
        <option value="0" <?= $selectedServiceId === 0 ? 'selected' : '' ?>>Semua tipe booking (global)</option>
        <?php foreach ($services as $svc): ?>
          <option value="<?= (int)$svc['id'] ?>" <?= $selectedServiceId === (int)$svc['id'] ? 'selected' : '' ?>>
            <?= h($svc['name']) ?>
          </option>
        <?php endforeach; ?>
      </select>
      <div class="help">Pilih tipe booking agar pertanyaan hanya muncul pada tipe tersebut.</div>
    </div>
    <div>
      <label>Label pertanyaan</label>
      <input name="label" value="<?= h($edit['label'] ?? '') ?>" placeholder="Contoh: Nama perusahaan" required>
    </div>
    <div>
      <label>Kunci (opsional)</label>
      <input name="field_key" value="<?= h($edit['field_key'] ?? '') ?>" placeholder="otomatis dari label">
      <div class="help">Dipakai sebagai nama kolom di data booking.</div>
    </div>
    <div>
      <label>Jenis</label>
      <select name="type">
        <?php foreach ($types as $value => $label): ?>
          <option value="<?= h($value) ?>" <?= ($edit['type'] ?? 'text') === $value ? 'selected' : '' ?>><?= h($label) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label>Placeholder</label>
      <input name="placeholder" value="<?= h($edit['placeholder'] ?? '') ?>">
    </div>
    <div class="span-2">
      <label>Opsi pilihan</label>
      <textarea name="options" style="min-height:70px" placeholder="Satu opsi per baris. Hanya dipakai untuk jenis Pilihan."><?= h($edit['options'] ?? '') ?></textarea>
    </div>
    <div>
      <label>Urutan</label>
      <input name="sort_order" type="number" min="0" value="<?= h($edit['sort_order'] ?? 0) ?>">
    </div>
    <div>
      <label>Wajib diisi</label>
      <label style="display:flex;align-items:center;gap:8px;font-weight:500">
        <input type="checkbox" name="required" value="1" style="width:auto" <?= !empty($edit['required']) ? 'checked' : '' ?>>
        Pelanggan wajib mengisi
      </label>
    </div>
    <div>
      <label>Status</label>
      <label style="display:flex;align-items:center;gap:8px;font-weight:500">
        <input type="checkbox" name="is_active" value="1" style="width:auto" <?= (!isset($edit['is_active']) || !empty($edit['is_active'])) ? 'checked' : '' ?>>
        Tampilkan di formulir
      </label>
    </div>
    <div style="align-self:end">
      <a href="form-fields.php<?= $filterServiceId > 0 ? '?service_id=' . $filterServiceId : '' ?>" class="btn">Batal</a>
      <button class="btn primary" type="submit"><?= $edit ? 'Simpan perubahan' : 'Tambah pertanyaan' ?></button>
    </div>
  </form>
</div>

<div class="card">
  <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:12px">
    <h3 style="margin:0">Daftar pertanyaan</h3>
    <form method="get" style="display:flex;align-items:center;gap:8px;margin:0">
      <select name="service_id" style="min-width:200px">
        <option value="0">Semua tipe booking</option>
        <?php foreach ($services as $svc): ?>
          <option value="<?= (int)$svc['id'] ?>" <?= $filterServiceId === (int)$svc['id'] ? 'selected' : '' ?>>
            <?= h($svc['name']) ?>
          </option>
        <?php endforeach; ?>
      </select>
      <button class="btn small" type="submit">Filter</button>
      <?php if ($filterServiceId > 0): ?>
        <a href="form-fields.php" class="btn small">Reset</a>
      <?php endif; ?>
    </form>
  </div>
  <?php if (!$fields): ?>
    <div class="empty">Belum ada pertanyaan tambahan. Formulir booking memakai kolom bawaan (nama, email, WhatsApp, catatan).</div>
  <?php else: ?>
    <table>
      <thead><tr><th style="width:60px">#</th><th>Pertanyaan</th><th style="width:150px">Tipe booking</th><th style="width:130px">Jenis</th><th style="width:80px">Wajib</th><th style="width:80px">Urutan</th><th style="width:100px">Status</th><th style="width:150px">Aksi</th></tr></thead>
      <tbody>
        <?php foreach ($fields as $f): ?>
          <?php $fServiceId = (int)($f['service_id'] ?? 0); ?>
          <tr>
            <td><?= (int)$f['id'] ?></td>
            <td>
              <strong><?= h($f['label']) ?></strong>
              <div class="muted" style="font-size:12px"><code><?= h($f['field_key']) ?></code></div>
            </td>
            <td>
              <?php if ($fServiceId === 0): ?>
                <span class="badge home">Semua</span>
              <?php else: ?>
                <?= h($serviceNames[$fServiceId] ?? 'Tipe #' . $fServiceId) ?>
              <?php endif; ?>
            </td>
            <td><?= h($types[$f['type']] ?? $f['type']) ?></td>
            <td><?= !empty($f['required']) ? 'Ya' : 'Tidak' ?></td>
            <td><?= (int)$f['sort_order'] ?></td>
            <td><span class="badge <?= !empty($f['is_active']) ? 'confirmed' : 'cancelled' ?>"><?= !empty($f['is_active']) ? 'Aktif' : 'Nonaktif' ?></span></td>
            <td>
              <a href="form-fields.php?edit=<?= (int)$f['id'] ?><?= $filterServiceId > 0 ? '&service_id=' . $filterServiceId : '' ?>" class="btn small" style="margin-right:6px">Edit</a>
              <form method="post" style="display:inline" onsubmit="return confirm('Hapus pertanyaan ini?')">
                <?= adminCsrfInput() ?>
                <input type="hidden" name="delete_id" value="<?= (int)$f['id'] ?>">
                <input type="hidden" name="return_service_id" value="<?= $filterServiceId ?>">
                <button class="btn danger small" type="submit">Hapus</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/_footer.php'; ?>
