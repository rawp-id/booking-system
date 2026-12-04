<?php
/**
 * master/user-edit.php — kelola satu pengguna bisnis.
 */
declare(strict_types=1);

require_once __DIR__ . '/_init.php';

use App\Activity;
use App\Platform;

$master = requireMaster();
$id = (int)($_GET['id'] ?? 0);
$user = $id > 0 ? Platform::user($id) : null;
if (!$user) {
    http_response_code(404);
    require __DIR__ . '/_header.php';
    echo '<div class="empty">Pengguna tidak ditemukan. <a href="users.php">Kembali ke daftar.</a></div>';
    require __DIR__ . '/_footer.php';
    exit;
}

$error = '';
$notice = isset($_GET['saved']) ? 'Perubahan pengguna disimpan.' : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!masterCsrfValid()) {
        $error = 'Sesi tidak valid. Muat ulang halaman.';
    } else {
        $action = (string)($_POST['action'] ?? 'save');
        try {
            if ($action === 'delete') {
                if (empty($_POST['confirm_delete'])) {
                    throw new RuntimeException('Centang konfirmasi hapus terlebih dahulu.');
                }
                Platform::deleteUser($id);
                Activity::log('user.delete', 'Menghapus pengguna ' . $user['email'], [
                    'business_id' => (int)$user['business_id'],
                    'target_type' => 'user',
                    'target_id' => $id,
                ]);
                $_SESSION['platform_csrf'] = bin2hex(random_bytes(32));
                header('Location: users.php?deleted=1');
                exit;
            }
            Platform::updateUser($id, $_POST);
            Activity::log('user.update', 'Memperbarui pengguna ' . $user['email'], [
                'business_id' => (int)$user['business_id'],
                'target_type' => 'user',
                'target_id' => $id,
            ]);
            $_SESSION['platform_csrf'] = bin2hex(random_bytes(32));
            header('Location: user-edit.php?id=' . $id . '&saved=1');
            exit;
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }
    }
    $user = Platform::user($id) ?? $user;
}

require __DIR__ . '/_header.php';
?>
<div class="page-title-row">
  <div>
    <h1><?= h($user['name']) ?></h1>
    <p class="sub">Kelola akun login dan perannya di bisnis.</p>
  </div>
  <div class="actions-row">
    <a class="btn" href="users.php">← Daftar pengguna</a>
    <?php if ($user['business_name'] !== null): ?>
      <a class="btn" href="business-edit.php?id=<?= (int)$user['business_id'] ?>">Kelola bisnis</a>
    <?php endif; ?>
  </div>
</div>

<?php if ($notice): ?><div class="alert ok"><?= h($notice) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert err"><?= h($error) ?></div><?php endif; ?>

<div class="split">
  <div>
    <form method="post">
      <?= masterCsrfInput() ?>
      <input type="hidden" name="action" value="save">

      <div class="card">
        <h3 style="margin:0 0 14px">Akun</h3>
        <div class="form-grid">
          <div class="field">
            <label for="name">Nama</label>
            <input id="name" name="name" value="<?= h($user['name']) ?>" required maxlength="80">
          </div>
          <div class="field">
            <label for="email">Email login</label>
            <input id="email" name="email" type="email" value="<?= h($user['email']) ?>" required>
          </div>
          <div class="field">
            <label for="role">Peran</label>
            <select id="role" name="role">
              <option value="owner" <?= $user['role'] === 'owner' ? 'selected' : '' ?>>Owner</option>
              <option value="staff" <?= $user['role'] === 'staff' ? 'selected' : '' ?>>Staff</option>
            </select>
          </div>
          <div class="field">
            <label for="password">Password baru</label>
            <input id="password" name="password" type="password" minlength="8" autocomplete="new-password" placeholder="Kosongkan jika tidak diubah">
            <div class="help">Minimal 8 karakter.</div>
          </div>
        </div>
        <div class="field" style="margin-bottom:0">
          <label style="display:flex;align-items:center;gap:8px;font-weight:600">
            <input type="checkbox" name="is_active" value="1" style="width:auto" <?= (int)$user['is_active'] === 1 ? 'checked' : '' ?>>
            Akun aktif (bisa login)
          </label>
        </div>
      </div>

      <div class="card">
        <h3 style="margin:0 0 10px">Bisnis</h3>
        <?php if ($user['business_name'] !== null): ?>
          <p style="margin:0"><strong><?= h($user['business_name']) ?></strong> <span class="muted">/b/<?= h($user['business_slug']) ?></span></p>
        <?php else: ?>
          <p class="muted" style="margin:0">Pengguna ini tidak terhubung ke bisnis.</p>
        <?php endif; ?>
      </div>

      <div class="actions-row">
        <button class="btn primary" type="submit">Simpan perubahan</button>
        <a class="btn" href="users.php">Batal</a>
      </div>
    </form>
  </div>

  <div>
    <div class="card">
      <h3 style="margin:0 0 12px">Ringkasan</h3>
      <dl class="kv" style="margin:0">
        <dt>Peran</dt><dd><?= masterBadge((string)$user['role']) ?></dd>
        <dt>Status</dt><dd><?= (int)$user['is_active'] === 1 ? masterBadge('active') : masterBadge('suspended') ?></dd>
        <dt>Dibuat</dt><dd><?= h(date('d M Y', strtotime((string)$user['created_at']))) ?></dd>
        <dt>Terakhir masuk</dt><dd><?= $user['last_login_at'] !== '' ? h(date('d M Y H:i', strtotime((string)$user['last_login_at']))) : 'belum pernah' ?></dd>
      </dl>
    </div>

    <div class="card" style="margin-bottom:0;border-color:#f1b7b2">
      <h3 style="margin:0 0 8px;color:var(--danger-ink)">Hapus pengguna</h3>
      <p class="muted" style="margin:0 0 12px">Akun akan dihapus permanen. Pemilik terakhir suatu bisnis tidak bisa dihapus.</p>
      <form method="post" onsubmit="return confirm('Hapus pengguna ini secara permanen?');">
        <?= masterCsrfInput() ?>
        <input type="hidden" name="action" value="delete">
        <label style="display:flex;align-items:center;gap:8px;font-weight:600;margin-bottom:10px">
          <input type="checkbox" name="confirm_delete" value="1" style="width:auto">
          Saya yakin ingin menghapus akun ini
        </label>
        <button class="btn danger small" type="submit">Hapus pengguna</button>
      </form>
    </div>
  </div>
</div>

<?php require __DIR__ . '/_footer.php'; ?>
