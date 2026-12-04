<?php
/**
 * master/admins.php — kelola admin platform.
 */
declare(strict_types=1);

require_once __DIR__ . '/_init.php';

use App\Activity;
use App\PlatformAuth;

$master = requireMaster();
$error = '';
$notice = '';
if (isset($_GET['saved'])) {
    $notice = 'Admin platform disimpan.';
} elseif (isset($_GET['deleted'])) {
    $notice = 'Admin platform dihapus.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!masterCsrfValid()) {
        $error = 'Sesi tidak valid. Muat ulang halaman.';
    } else {
        $action = (string)($_POST['action'] ?? '');
        try {
            if ($action === 'add') {
                $newId = PlatformAuth::add(
                    (string)($_POST['name'] ?? ''),
                    (string)($_POST['email'] ?? ''),
                    (string)($_POST['password'] ?? ''),
                    (string)($_POST['role'] ?? 'superadmin')
                );
                Activity::log('admin.create', 'Menambah admin platform ' . trim((string)($_POST['email'] ?? '')), [
                    'target_type' => 'platform_admin',
                    'target_id' => $newId,
                ]);
                $_SESSION['platform_csrf'] = bin2hex(random_bytes(32));
                header('Location: admins.php?saved=1');
                exit;
            }
            if ($action === 'delete') {
                $targetId = (int)($_POST['id'] ?? 0);
                $target = PlatformAuth::find($targetId);
                PlatformAuth::delete($targetId);
                Activity::log('admin.delete', 'Menghapus admin platform ' . ($target['email'] ?? ('#' . $targetId)), [
                    'target_type' => 'platform_admin',
                    'target_id' => $targetId,
                ]);
                $_SESSION['platform_csrf'] = bin2hex(random_bytes(32));
                header('Location: admins.php?deleted=1');
                exit;
            }
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }
    }
}

$admins = PlatformAuth::all();

require __DIR__ . '/_header.php';
?>
<div class="page-title-row">
  <div>
    <h1>Admin platform</h1>
    <p class="sub">Akun yang dapat mengelola seluruh bisnis, pengguna, dan langganan.</p>
  </div>
</div>

<?php if ($notice): ?><div class="alert ok"><?= h($notice) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert err"><?= h($error) ?></div><?php endif; ?>

<div class="split">
  <div class="table-wrap">
    <table>
      <thead><tr><th>Admin</th><th>Peran</th><th>Status</th><th>Terakhir masuk</th><th></th></tr></thead>
      <tbody>
        <?php foreach ($admins as $a): ?>
          <tr>
            <td>
              <strong><?= h($a['name']) ?></strong>
              <div class="muted" style="font-size:12px"><?= h($a['email']) ?></div>
            </td>
            <td><?= masterBadge((string)$a['role']) ?></td>
            <td><?= (int)$a['is_active'] === 1 ? masterBadge('active') : masterBadge('suspended') ?></td>
            <td class="muted" style="font-size:12.5px"><?= $a['last_login_at'] !== '' ? h(date('d M Y H:i', strtotime((string)$a['last_login_at']))) : 'belum pernah' ?></td>
            <td style="text-align:right;white-space:nowrap">
              <a class="btn small" href="admin-edit.php?id=<?= (int)$a['id'] ?>">Kelola</a>
              <?php if ((int)$a['id'] !== (int)$master['id']): ?>
                <form method="post" style="display:inline" onsubmit="return confirm('Hapus admin platform ini?');">
                  <?= masterCsrfInput() ?>
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
                  <button class="btn small danger" type="submit">Hapus</button>
                </form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <div class="card" style="margin-bottom:0">
    <h3 style="margin:0 0 12px">Tambah admin</h3>
    <form method="post">
      <?= masterCsrfInput() ?>
      <input type="hidden" name="action" value="add">
      <div class="field">
        <label for="name">Nama</label>
        <input id="name" name="name" required maxlength="80">
      </div>
      <div class="field">
        <label for="email">Email</label>
        <input id="email" name="email" type="email" required>
      </div>
      <div class="field">
        <label for="password">Password</label>
        <input id="password" name="password" type="password" minlength="8" required autocomplete="new-password">
      </div>
      <div class="field">
        <label for="role">Peran</label>
        <select id="role" name="role">
          <option value="superadmin">Superadmin</option>
          <option value="support">Support</option>
        </select>
      </div>
      <button class="btn primary" type="submit">Tambah admin</button>
    </form>
  </div>
</div>

<?php require __DIR__ . '/_footer.php'; ?>
