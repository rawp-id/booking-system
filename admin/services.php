<?php
declare(strict_types=1);
require_once __DIR__ . '/_init.php';
requireAdmin();

use App\Booking;
use App\Tenant;

$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['admin_csrf'], (string)($_POST['csrf'] ?? ''))) {
        $message = 'Sesi tidak valid.';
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
                header('Location: services.php');
                exit;
            } elseif (isset($_POST['delete_id'])) {
                $id = (int)$_POST['delete_id'];
                Booking::deleteService($id);
                $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));
                header('Location: services.php');
                exit;
            }
        } catch (Throwable $e) {
            $message = $e->getMessage();
        }
    }
}

$services = Booking::allServices();
$edit = null;
if (isset($_GET['edit'])) {
    $edit = Booking::findService((int)$_GET['edit']);
}

require __DIR__ . '/_header.php';
?>
<h2>Tipe Booking</h2>
<p class="sub">Tipe booking punya mode pertemuan dan formulir sendiri. Di dalamnya bisa ada satu atau beberapa layanan dengan durasi berbeda — atur lewat tombol <strong>Layanan</strong>.</p>

<?php if ($message): ?><div class="alert err"><?= h($message) ?></div><?php endif; ?>

<div class="card">
<h3 style="margin:0 0 12px"><?= $edit ? 'Edit Tipe Booking' : 'Tambah Tipe Booking' ?></h3>
<form method="post" class="form-grid" style="gap:12px 20px">
<?= adminCsrfInput() ?>
<?php if ($edit): ?>
<input type="hidden" name="update_id" value="<?= (int)$edit['id'] ?>">
<?php else: ?>
<input type="hidden" name="add" value="1">
<?php endif; ?>
<div>
<label>Nama tipe booking</label>
<input name="name" value="<?= h($edit['name'] ?? '') ?>" required>
</div>
<div class="span-2">
<label>Deskripsi</label>
<textarea name="description" style="min-height:64px" placeholder="Tampil di halaman booking pelanggan."><?= h($edit['description'] ?? '') ?></textarea>
</div>
<div>
<label>Mode pertemuan</label>
<select name="meeting_mode">
<option value="" <?= ($edit['meeting_mode'] ?? '') === '' ? 'selected' : '' ?>>Ikuti pengaturan bisnis</option>
<option value="online" <?= ($edit['meeting_mode'] ?? '') === 'online' ? 'selected' : '' ?>>Online (Google Meet)</option>
<option value="offline" <?= ($edit['meeting_mode'] ?? '') === 'offline' ? 'selected' : '' ?>>Tatap muka</option>
</select>
</div>
<div>
<label>Lokasi khusus tipe booking</label>
<input name="meeting_location" value="<?= h($edit['meeting_location'] ?? '') ?>" placeholder="Kosongkan untuk ikut pengaturan bisnis">
</div>
<div>
<label>Durasi default (menit)</label>
<input name="duration" type="number" min="5" value="<?= h($edit['duration'] ?? '') ?>" required>
<div class="help">Dipakai untuk layanan baru. Jika tipe booking hanya punya satu layanan, durasinya ikut berubah.</div>
</div>
<div>
<label>Harga (<?= h(App\Tenant::currency()) ?>)</label>
<input name="price" type="number" min="0" value="<?= h($edit['price'] ?? '') ?>">
</div>
<div>
<label>Urutan tampilan</label>
<input name="sort_order" type="number" min="0" value="<?= h($edit['sort_order'] ?? 0) ?>">
</div>
<div>
<label>Status</label>
<select name="is_active">
<option value="1" <?= (!isset($edit['is_active']) || $edit['is_active']) ? 'selected' : '' ?>>Aktif</option>
<option value="0" <?= isset($edit['is_active']) && !$edit['is_active'] ? 'selected' : '' ?>>Tidak aktif</option>
</select>
</div>
<div style="align-self:end">
<?php if ($edit): ?>
<a href="services.php" class="btn">Batal</a>
<?php else: ?>
<a href="services.php" class="btn">Batal</a>
<?php endif; ?>
<button class="btn primary" type="submit"><?= $edit ? 'Simpan Perubahan' : 'Tambah Tipe Booking' ?></button>
</div>
</form>
</div>

<div class="card">
<h3 style="margin:0 0 12px">Daftar Tipe Booking</h3>
<?php if (!$services): ?>
<div class="empty">Belum ada tipe booking.</div>
<?php else: ?>
<table>
<thead><tr><th style="width:60px">#</th><th>Nama &amp; deskripsi</th><th style="width:120px">Durasi</th><th style="width:150px">Mode</th><th style="width:130px">Harga</th><th style="width:100px">Urutan</th><th style="width:110px">Status</th><th style="width:280px">Aksi</th></tr></thead>
<tbody>
<?php foreach ($services as $s): ?>
<tr>
<td><?= (int)$s['id'] ?></td>
<td>
  <strong><?= h($s['name']) ?></strong>
  <?php if (trim((string)($s['description'] ?? '')) !== ''): ?>
    <div class="muted" style="font-size:12.5px;margin-top:2px"><?= h($s['description']) ?></div>
  <?php endif; ?>
  <div class="muted" style="font-size:11.5px;margin-top:4px"><?= h(Tenant::url('booking')) ?>?service_id=<?= (int)$s['id'] ?></div>
</td>
<td><?= (int)$s['duration'] ?> menit</td>
<td><?= ($s['meeting_mode'] ?? '') === 'online' ? 'Online' : (($s['meeting_mode'] ?? '') === 'offline' ? 'Tatap muka' : 'Ikut bisnis') ?></td>
<td><?= h(Tenant::currency()) ?> <?= (int)$s['price'] ?></td>
<td><?= (int)$s['sort_order'] ?></td>
<td><span class="badge <?= $s['is_active'] ? 'confirmed' : 'cancelled' ?>"><?= $s['is_active'] ? 'Aktif' : 'Nonaktif' ?></span></td>
<td>
<a href="services.php?edit=<?= (int)$s['id'] ?>" class="btn small" style="margin-right:6px">Edit</a>
<a href="booking-services.php?book=<?= (int)$s['id'] ?>" class="btn small" style="margin-right:6px">Layanan</a>
<a href="form-fields.php?service_id=<?= (int)$s['id'] ?>" class="btn small" style="margin-right:6px">Form</a>
<a href="<?= h(Tenant::url('booking')) ?>?service_id=<?= (int)$s['id'] ?>" target="_blank" rel="noopener" class="btn small" style="margin-right:6px">Buka</a>
<form method="post" style="display:inline" onsubmit="return confirm('Hapus tipe booking ini?')">
<?= adminCsrfInput() ?>
<input type="hidden" name="delete_id" value="<?= (int)$s['id'] ?>">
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
