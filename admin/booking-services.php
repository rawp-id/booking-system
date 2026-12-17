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
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $error !== '' && isset($_POST['update_id'])) {
    $edit = Booking::bookingService((int)$_POST['update_id']);
    if ($edit && (int)$edit['service_id'] !== (int)($book['id'] ?? 0)) {
        $edit = null;
    }
}

$formError = $error !== '' && !isset($_POST['delete_id']);

$form = $edit ?: [
    'name' => '',
    'description' => '',
    'duration' => (int)($book['duration'] ?? 60),
    'price' => 0,
    'sort_order' => 0,
    'is_active' => 1,
];

// Pertahankan isian pengguna bila validasi gagal.
if ($formError) {
    $form = [
        'name' => (string)($_POST['name'] ?? ''),
        'description' => (string)($_POST['description'] ?? ''),
        'duration' => (int)($_POST['duration'] ?? 0),
        'price' => (int)($_POST['price'] ?? 0),
        'sort_order' => (int)($_POST['sort_order'] ?? 0),
        'is_active' => (int)($_POST['is_active'] ?? 0),
    ];
}

$showForm = isset($_GET['new']) || $edit !== null || $formError;
$bookUrl = 'booking-services.php?book=' . (int)($book['id'] ?? 0);

require __DIR__ . '/_header.php';
?>
<div class="page-head">
  <div class="page-head__main">
    <h2>Layanan Booking</h2>
    <p class="sub">Atur layanan yang tersedia di dalam tipe booking. Pelanggan memilih salah satu layanan ini.</p>
  </div>
  <div class="page-head__actions">
    <a class="btn" href="services.php">Kembali ke Tipe Booking</a>
    <?php if ($book): ?>
      <a class="btn primary" href="<?= h($bookUrl) ?>&amp;new=1#form-layanan">+ Tambah layanan</a>
    <?php endif; ?>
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

<?php if (!$book): ?>
  <section class="panel">
    <div class="empty-state">
      <div class="empty-state__icon">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M20 7h-9"></path><path d="M14 17H5"></path><circle cx="17" cy="17" r="3"></circle><circle cx="7" cy="7" r="3"></circle></svg>
      </div>
      <h3>Belum ada tipe booking</h3>
      <p>Buat tipe booking terlebih dahulu sebelum menambahkan layanan.</p>
      <a class="btn primary" href="services.php?new=1#form-tipe">+ Tambah tipe booking</a>
    </div>
  </section>
<?php else: ?>

  <?php if ($showForm): ?>
  <section class="panel" id="form-layanan">
    <div class="panel__head">
      <h3><?= $edit ? 'Edit layanan' : 'Tambah layanan' ?></h3>
      <span class="spacer"></span>
      <a class="btn ghost small" href="<?= h($bookUrl) ?>">Tutup</a>
    </div>
    <form method="post">
      <div class="panel__body">
        <?= adminCsrfInput() ?>
        <input type="hidden" name="service_id" value="<?= (int)$book['id'] ?>">
        <?php if ($edit): ?>
          <input type="hidden" name="update_id" value="<?= (int)$edit['id'] ?>">
        <?php endif; ?>

        <div class="form-section">
          <h4 class="form-section__title">Informasi layanan</h4>
          <div class="form-grid">
            <div class="field field--full">
              <label class="field__label" for="bs-name">Nama layanan <span class="req" aria-hidden="true">*</span></label>
              <input id="bs-name" name="name" value="<?= h($form['name'] ?? '') ?>" required autocomplete="off" placeholder="Contoh: Sesi 60 menit">
            </div>
            <div class="field field--full">
              <label class="field__label" for="bs-desc">Deskripsi</label>
              <textarea id="bs-desc" name="description" style="min-height:72px" placeholder="Tampil di halaman booking pelanggan."><?= h($form['description'] ?? '') ?></textarea>
            </div>
          </div>
        </div>

        <div class="form-section">
          <h4 class="form-section__title">Pengaturan</h4>
          <div class="form-grid">
            <div class="field">
              <label class="field__label" for="bs-duration">Durasi (menit) <span class="req" aria-hidden="true">*</span></label>
              <input id="bs-duration" name="duration" type="number" min="5" step="5" value="<?= h($form['duration'] ?? 60) ?>" required>
            </div>
            <input type="hidden" name="price" value="<?= h($form['price'] ?? 0) ?>">
            <div class="field">
              <label class="field__label" for="bs-sort">Urutan</label>
              <input id="bs-sort" name="sort_order" type="number" min="0" value="<?= h($form['sort_order'] ?? 0) ?>">
            </div>
            <div class="field">
              <label class="field__label" for="bs-status">Status</label>
              <select id="bs-status" name="is_active">
                <option value="1" <?= (int)($form['is_active'] ?? 1) === 1 ? 'selected' : '' ?>>Aktif</option>
                <option value="0" <?= (int)($form['is_active'] ?? 1) === 0 ? 'selected' : '' ?>>Tidak aktif</option>
              </select>
            </div>
          </div>
        </div>
      </div>
      <div class="panel__foot">
        <a class="btn" href="<?= h($bookUrl) ?>">Batal</a>
        <button class="btn primary" type="submit"><?= $edit ? 'Simpan perubahan' : 'Tambah layanan' ?></button>
      </div>
    </form>
  </section>
  <?php endif; ?>

  <section class="panel">
    <div class="panel__head">
      <div>
        <h3><?= h($book['name']) ?></h3>
        <?php if (trim((string)($book['description'] ?? '')) !== ''): ?>
          <div class="muted" style="font-size:12.5px;margin-top:2px"><?= h($book['description']) ?></div>
        <?php endif; ?>
      </div>
      <span class="spacer"></span>
      <form method="get" class="inline-filter">
        <label for="book-select" class="muted" style="font-size:12.5px">Tipe booking</label>
        <select id="book-select" name="book" onchange="this.form.submit()">
          <?php foreach ($books as $b): ?>
            <option value="<?= (int)$b['id'] ?>" <?= (int)$b['id'] === (int)$book['id'] ? 'selected' : '' ?>><?= h($b['name']) ?></option>
          <?php endforeach; ?>
        </select>
        <noscript><button class="btn small" type="submit">Pilih</button></noscript>
      </form>
    </div>

    <?php if (!$services): ?>
      <div class="empty-state">
        <div class="empty-state__icon">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polygon points="12 2 2 7 12 12 22 7 12 2"></polygon><polyline points="2 17 12 22 22 17"></polyline><polyline points="2 12 12 17 22 12"></polyline></svg>
        </div>
        <h3>Belum ada layanan</h3>
        <p>Tambahkan layanan pertama untuk tipe booking ini. Pelanggan akan memilih salah satunya.</p>
        <a class="btn primary" href="<?= h($bookUrl) ?>&amp;new=1#form-layanan">+ Tambah layanan</a>
      </div>
    <?php else: ?>
      <?php if (count($services) === 1): ?>
        <div style="padding:12px 18px;border-bottom:1px solid var(--line);color:var(--muted);font-size:12.5px">
          Tipe booking ini baru punya satu layanan. Saat tipe booking diperbarui, nama dan durasinya ikut menyesuaikan.
        </div>
      <?php endif; ?>
      <div class="table-wrap">
        <table class="data-table">
          <thead>
            <tr>
              <th scope="col">Layanan</th>
              <th scope="col">Durasi</th>
              <th scope="col">Urutan</th>
              <th scope="col">Status</th>
              <th scope="col" style="text-align:right">Aksi</th>
            </tr>
          </thead>
          <tbody>
          <?php foreach ($services as $s): ?>
            <tr>
              <td>
                <div class="cell-title"><?= h($s['name']) ?></div>
                <?php if (trim((string)($s['description'] ?? '')) !== ''): ?>
                  <div class="cell-sub"><?= h($s['description']) ?></div>
                <?php endif; ?>
              </td>
              <td data-label="Durasi"><?= (int)$s['duration'] ?> menit</td>
              <td data-label="Urutan" class="num"><?= (int)$s['sort_order'] ?></td>
              <td data-label="Status"><span class="badge <?= $s['is_active'] ? 'confirmed' : 'cancelled' ?>"><?= $s['is_active'] ? 'Aktif' : 'Nonaktif' ?></span></td>
              <td data-label="Aksi">
                <div class="row-actions">
                  <a class="btn small icon" href="<?= h($bookUrl) ?>&amp;edit=<?= (int)$s['id'] ?>#form-layanan" title="Edit layanan" aria-label="Edit layanan"><?= adminActionIcon('edit') ?></a>
                  <form method="post" data-confirm="Hapus layanan &quot;<?= h($s['name']) ?>&quot;?" data-confirm-label="Ya, hapus">
                    <?= adminCsrfInput() ?>
                    <input type="hidden" name="service_id" value="<?= (int)$book['id'] ?>">
                    <input type="hidden" name="delete_id" value="<?= (int)$s['id'] ?>">
                    <button class="btn danger small icon" type="submit" title="Hapus layanan" aria-label="Hapus layanan"><?= adminActionIcon('trash') ?></button>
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
<?php endif; ?>

<?php require __DIR__ . '/_footer.php'; ?>
