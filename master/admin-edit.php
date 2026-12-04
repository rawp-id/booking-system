<?php
/**
 * master/admin-edit.php — kelola satu admin platform.
 */
declare(strict_types=1);

require_once __DIR__ . '/_init.php';

use App\Activity;
use App\PlatformAuth;

$master = requireMaster();
$id = (int)($_GET['id'] ?? 0);
$admin = $id > 0 ? PlatformAuth::find($id) : null;
if (!$admin) {
    http_response_code(404);
    require __DIR__ . '/_header.php';
    echo '<div class="empty">Admin platform tidak ditemukan. <a href="admins.php">Kembali ke daftar.</a></div>';
    require __DIR__ . '/_footer.php';
    exit;
}

$error = '';
$notice = isset($_GET['saved']) ? 'Admin platform disimpan.' : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!masterCsrfValid()) {
        $error = 'Sesi tidak valid. Muat ulang halaman.';
    } else {
        $action = (string)($_POST['action'] ?? 'save');
        try {
            if ($action === 'delete') {
                PlatformAuth::delete($id);
                Activity::log('admin.delete', 'Menghapus admin platform ' . $admin['email'], [
                    'target_type' => 'platform_admin',
                    'target_id' => $id,
                ]);
                $_SESSION['platform_csrf'] = bin2hex(random_bytes(32));
                header('Location: admins.php?deleted=1');
                exit;
            }
            PlatformAuth::update($id, $_POST);
            Activity::log('admin.update', 'Memperbarui admin platform ' . $admin['email'], [
                'target_type' => 'platform_admin',
                'target_id' => $id,
            ]);
            $_SESSION['platform_csrf'] = bin2hex(random_bytes(32));
            header('Location: admin-edit.php?id=' . $id . '&saved=1');
            exit;
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }
    }
    $admin = PlatformAuth::find($id) ?? $admin;
}

require __DIR__ . '/_header.php';
?>
<div class="page-title-row">
  <div>
    <h1><?= h($admin['name']) ?></h1>
    <p class="sub">Kelola akses admin platform.</p>
  </div>
  <div class="actions-row">
    <a class="btn" href="admins.php">← Daftar admin</a>
  </div>
</div>

<?php if ($notice): ?><div class="alert ok"><?= h($notice) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert err"><?= h($error) ?></div><?php endif; ?>

<div class="split">
  <div class="card">
    <form method="post">
      <?= masterCsrfInput() ?>
      <input type="hidden" name="action" value="save">
      <div class="form-grid">
        <div class="field">
          <label for="name">Nama</label>
          <input id="name" name="name" value="<?= h($admin['name']) ?>" required maxlength="80">
        </div>
        <div class="field">
          <label for="email">Email</label>
          <input id="email" name="email" type="email" value="<?= h($admin['email']) ?>" required>
        </div>
        <div class="field">
          <label for="role">Peran</label>
          <select id="role" name="role">
            <option value="superadmin" <?= $admin['role'] === 'superadmin' ? 'selected' : '' ?>>Superadmin</option>
            <option value="support" <?= $admin['role'] === 'support' ? 'selected' : '' ?>>Support</option>
          </select>
        </div>
        <div class="field">
          <label for="password">Password baru</label>
          <input id="password" name="password" type="password" minlength="8" autocomplete="new-password" placeholder="Kosongkan jika tidak diubah">
        </div>
      </div>
      <div class="field">
        <label style="display:flex;align-items:center;gap:8px;font-weight:600">
          <input type="checkbox" name="is_active" value="1" style="width:auto" <?= (int)$admin['is_active'] === 1 ? 'checked' : '' ?>>
          Admin aktif (bisa login)
        </label>
      </div>
      <div class="actions-row">
        <button class="btn primary" type="submit">Simpan</button>
        <a class="btn" href="admins.php">Batal</a>
      </div>
    </form>
  </div>

  <div>
    <div class="card">
      <h3 style="margin:0 0 12px">Ringkasan</h3>
      <dl class="kv" style="margin:0">
        <dt>Peran</dt><dd><?= masterBadge((string)$admin['role']) ?></dd>
        <dt>Status</dt><dd><?= (int)$admin['is_active'] === 1 ? masterBadge('active') : masterBadge('suspended') ?></dd>
        <dt>Dibuat</dt><dd><?= h(date('d M Y', strtotime((string)$admin['created_at']))) ?></dd>
        <dt>Terakhir masuk</dt><dd><?= $admin['last_login_at'] !== '' ? h(date('d M Y H:i', strtotime((string)$admin['last_login_at']))) : 'belum pernah' ?></dd>
      </dl>
    </div>

    <?php if ((int)$admin['id'] !== (int)$master['id']): ?>
      <div class="card" style="margin-bottom:0;border-color:#f1b7b2">
        <h3 style="margin:0 0 8px;color:var(--danger-ink)">Hapus admin</h3>
        <p class="muted" style="margin:0 0 12px">Admin ini akan kehilangan akses ke panel master.</p>
        <form method="post" onsubmit="return confirm('Hapus admin platform ini?');">
          <?= masterCsrfInput() ?>
          <input type="hidden" name="action" value="delete">
          <button class="btn danger small" type="submit">Hapus admin</button>
        </form>
      </div>
    <?php endif; ?>
  </div>
</div>

<?php require __DIR__ . '/_footer.php'; ?>
