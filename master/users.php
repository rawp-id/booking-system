<?php
/**
 * master/users.php - daftar seluruh pengguna bisnis.
 */
declare(strict_types=1);

require_once __DIR__ . '/_init.php';

use App\Platform;

$master = requireMaster();

$q = trim((string)($_GET['q'] ?? ''));
$businessId = (int)($_GET['business_id'] ?? 0);
$role = trim((string)($_GET['role'] ?? ''));
$status = trim((string)($_GET['status'] ?? ''));
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 20;

$filters = ['q' => $q, 'business_id' => $businessId, 'role' => $role, 'status' => $status];
$total = Platform::countUsers($filters);
$pages = max(1, (int)ceil($total / $perPage));
$page = min($page, $pages);
$filters['limit'] = $perPage;
$filters['offset'] = ($page - 1) * $perPage;
$rows = Platform::users($filters);
$businesses = Platform::businesses(['limit' => 100]);

$query = static function (array $overrides = []) use ($q, $businessId, $role, $status): string {
    $params = array_filter([
        'q' => $q,
        'business_id' => $businessId > 0 ? $businessId : '',
        'role' => $role,
        'status' => $status,
    ], static fn($v) => $v !== '' && $v !== 0);
    $params = array_merge($params, $overrides);
    return $params ? '?' . http_build_query($params) : '';
};

require __DIR__ . '/_header.php';
?>
<div class="page-title-row">
  <div>
    <h1>Pengguna</h1>
    <p class="sub"><?= number_format($total, 0, ',', '.') ?> akun pengguna di seluruh bisnis.</p>
  </div>
</div>

<form method="get" class="toolbar">
  <input class="search" type="search" name="q" value="<?= h($q) ?>" placeholder="Cari nama, email, atau bisnis">
  <select name="business_id" style="width:auto">
    <option value="0">Semua bisnis</option>
    <?php foreach ($businesses as $b): ?>
      <option value="<?= (int)$b['id'] ?>" <?= $businessId === (int)$b['id'] ? 'selected' : '' ?>><?= h($b['name']) ?></option>
    <?php endforeach; ?>
  </select>
  <select name="role" style="width:auto">
    <option value="">Semua peran</option>
    <option value="owner" <?= $role === 'owner' ? 'selected' : '' ?>>Owner</option>
    <option value="staff" <?= $role === 'staff' ? 'selected' : '' ?>>Staff</option>
  </select>
  <select name="status" style="width:auto">
    <option value="">Semua status</option>
    <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>Aktif</option>
    <option value="inactive" <?= $status === 'inactive' ? 'selected' : '' ?>>Nonaktif</option>
  </select>
  <button class="btn" type="submit">Terapkan</button>
  <?php if ($q !== '' || $businessId > 0 || $role !== '' || $status !== ''): ?>
    <a class="btn ghost" href="users.php">Reset</a>
  <?php endif; ?>
</form>

<?php if (!$rows): ?>
  <div class="empty">Tidak ada pengguna yang cocok dengan filter.</div>
<?php else: ?>
  <div class="table-wrap">
    <table>
      <thead><tr><th>Pengguna</th><th>Bisnis</th><th>Peran</th><th>Status</th><th>Terakhir masuk</th><th></th></tr></thead>
      <tbody>
        <?php foreach ($rows as $u): ?>
          <tr>
            <td>
              <strong><?= h($u['name']) ?></strong>
              <div class="muted" style="font-size:12px"><?= h($u['email']) ?></div>
            </td>
            <td>
              <?php if ($u['business_name'] !== null): ?>
                <a href="business-edit.php?id=<?= (int)$u['business_id'] ?>" style="text-decoration:none"><?= h($u['business_name']) ?></a>
                <div class="muted" style="font-size:12px">/b/<?= h($u['business_slug']) ?></div>
              <?php else: ?>
                <span class="muted"> - </span>
              <?php endif; ?>
            </td>
            <td><?= masterBadge((string)$u['role']) ?></td>
            <td><?= (int)$u['is_active'] === 1 ? masterBadge('active') : masterBadge('suspended') ?></td>
            <td class="muted" style="font-size:12.5px"><?= $u['last_login_at'] !== '' ? h(date('d M Y H:i', strtotime((string)$u['last_login_at']))) : 'belum pernah' ?></td>
            <td style="text-align:right"><a class="btn small" href="user-edit.php?id=<?= (int)$u['id'] ?>">Kelola</a></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <?php if ($pages > 1): ?>
    <div class="toolbar" style="justify-content:center;margin-top:16px">
      <?php if ($page > 1): ?>
        <a class="btn small" href="<?= h($query(['page' => $page - 1])) ?>">← Sebelumnya</a>
      <?php endif; ?>
      <span class="muted">Halaman <?= $page ?> dari <?= $pages ?></span>
      <?php if ($page < $pages): ?>
        <a class="btn small" href="<?= h($query(['page' => $page + 1])) ?>">Berikutnya →</a>
      <?php endif; ?>
    </div>
  <?php endif; ?>
<?php endif; ?>

<?php require __DIR__ . '/_footer.php'; ?>
