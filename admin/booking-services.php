<?php
/**
 * admin/booking-services.php — layanan di dalam satu tipe booking (book).
 * Satu book bisa punya satu atau beberapa layanan dengan durasi berbeda.
 */
declare(strict_types=1);

require_once __DIR__ . '/_init.php';
requireAdmin();

use App\Booking;

$message = '';
$error = '';

$books = Booking::allServices();
$bookId = (int)($_GET['book'] ?? $_POST['service_id'] ?? 0);
if ($bookId <= 0 && !empty($books)) {
    $bookId = (int)$books[0]['id'];
}
$book = $bookId > 0 ? Booking::findService($bookId) : null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $book) {
    if (!adminCsrfValid()) {
        $error = 'Sesi tidak valid. Muat ulang halaman lalu coba lagi.';
    } else {
        try {
            if (isset($_POST['delete_id'])) {
                Booking::deleteBookingService((int)$_POST['delete_id']);
                $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));
                header('Location: booking-services.php?book=' . (int)$book['id'] . '&deleted=1');
                exit;
            }
            $id = isset($_POST['update_id']) ? (int)$_POST['update_id'] : null;
            Booking::upsertBookingService($_POST, $id);
            $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));
            header('Location: booking-services.php?book=' . (int)$book['id'] . '&saved=1');
            exit;
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }
    }
}

if (isset($_GET['saved'])) {
    $message = 'Layanan disimpan.';
}
if (isset($_GET['deleted'])) {
    $message = 'Layanan dihapus.';
}

$services = $book ? Booking::allBookingServices((int)$book['id']) : [];
$edit = null;
if (isset($_GET['edit'])) {
    $edit = Booking::bookingService((int)$_GET['edit']);
    if ($edit && (int)$edit['service_id'] !== (int)($book['id'] ?? 0)) {
        $edit = null;
    }
}

require __DIR__ . '/_header.php';
?>
<div class="page-title-row">
  <div>
    <h2>Layanan Booking</h2>
    <p class="sub">Atur layanan yang tersedia di dalam tipe booking. Pelanggan memilih salah satu layanan ini.</p>
  </div>
  <div class="actions-row">
    <a class="btn" href="services.php">Kembali ke Tipe Booking</a>
  </div>
</div>

<?php if ($message): ?><div class="alert ok"><?= h($message) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert err"><?= h($error) ?></div><?php endif; ?>

<?php if (!$book): ?>
  <div class="card"><div class="empty">Belum ada tipe booking. <a href="services.php">Buat tipe booking dulu</a>.</div></div>
<?php else: ?>
  <div class="card">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:14px">
      <div>
        <h3 style="margin:0"><?= h($book['name']) ?></h3>
        <div class="muted" style="font-size:12.5px;margin-top:3px"><?= h((string)($book['description'] ?? '')) ?></div>
      </div>
      <form method="get" style="display:flex;align-items:center;gap:8px;margin:0">
        <label style="margin:0;font-size:12.5px;color:var(--muted)">Tipe booking</label>
        <select name="book" onchange="this.form.submit()" style="min-width:200px">
          <?php foreach ($books as $b): ?>
            <option value="<?= (int)$b['id'] ?>" <?= (int)$b['id'] === (int)$book['id'] ? 'selected' : '' ?>><?= h($b['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </form>
    </div>

    <form method="post" class="form-grid" style="gap:12px 20px">
      <?= adminCsrfInput() ?>
      <input type="hidden" name="service_id" value="<?= (int)$book['id'] ?>">
      <?php if ($edit): ?>
        <input type="hidden" name="update_id" value="<?= (int)$edit['id'] ?>">
      <?php endif; ?>
      <div>
        <label>Nama layanan</label>
        <input name="name" value="<?= h($edit['name'] ?? '') ?>" placeholder="Contoh: Sesi 60 menit" required>
      </div>
      <div>
        <label>Durasi (menit)</label>
        <input name="duration" type="number" min="5" value="<?= h($edit['duration'] ?? 60) ?>" required>
      </div>
      <div class="span-2">
        <label>Deskripsi</label>
        <textarea name="description" style="min-height:64px" placeholder="Tampil di halaman booking pelanggan."><?= h($edit['description'] ?? '') ?></textarea>
      </div>
      <div>
        <label>Harga (<?= h(App\Tenant::currency()) ?>)</label>
        <input name="price" type="number" min="0" value="<?= h($edit['price'] ?? 0) ?>">
      </div>
      <div>
        <label>Urutan</label>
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
        <a href="booking-services.php?book=<?= (int)$book['id'] ?>" class="btn">Batal</a>
        <button class="btn primary" type="submit"><?= $edit ? 'Simpan Perubahan' : 'Tambah Layanan' ?></button>
      </div>
    </form>
  </div>

  <div class="card">
    <h3 style="margin:0 0 12px">Daftar Layanan</h3>
    <?php if (!$services): ?>
      <div class="empty">Belum ada layanan di tipe booking ini.</div>
    <?php else: ?>
      <table>
        <thead><tr><th style="width:60px">#</th><th>Layanan</th><th style="width:120px">Durasi</th><th style="width:130px">Harga</th><th style="width:90px">Urutan</th><th style="width:110px">Status</th><th style="width:150px">Aksi</th></tr></thead>
        <tbody>
          <?php foreach ($services as $s): ?>
            <tr>
              <td><?= (int)$s['id'] ?></td>
              <td>
                <strong><?= h($s['name']) ?></strong>
                <?php if (trim((string)($s['description'] ?? '')) !== ''): ?>
                  <div class="muted" style="font-size:12.5px;margin-top:2px"><?= h($s['description']) ?></div>
                <?php endif; ?>
              </td>
              <td><?= (int)$s['duration'] ?> menit</td>
              <td><?= h(App\Tenant::currency()) ?> <?= (int)$s['price'] ?></td>
              <td><?= (int)$s['sort_order'] ?></td>
              <td><span class="badge <?= $s['is_active'] ? 'confirmed' : 'cancelled' ?>"><?= $s['is_active'] ? 'Aktif' : 'Nonaktif' ?></span></td>
              <td>
                <a href="booking-services.php?book=<?= (int)$book['id'] ?>&edit=<?= (int)$s['id'] ?>" class="btn small" style="margin-right:6px">Edit</a>
                <form method="post" style="display:inline" onsubmit="return confirm('Hapus layanan ini?')">
                  <?= adminCsrfInput() ?>
                  <input type="hidden" name="service_id" value="<?= (int)$book['id'] ?>">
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
<?php endif; ?>

<?php require __DIR__ . '/_footer.php'; ?>
