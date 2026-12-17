<?php
/**
 * master/activity.php - log aktivitas platform dan bisnis.
 */
declare(strict_types=1);

require_once __DIR__ . '/_init.php';

use App\Platform;

$master = requireMaster();

$q = trim((string)($_GET['q'] ?? ''));
$actorType = trim((string)($_GET['actor_type'] ?? ''));
$action = trim((string)($_GET['action'] ?? ''));
$businessId = (int)($_GET['business_id'] ?? 0);
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 30;

$filters = ['q' => $q, 'actor_type' => $actorType, 'action' => $action, 'business_id' => $businessId];
$total = Platform::countActivities($filters);
$pages = max(1, (int)ceil($total / $perPage));
$page = min($page, $pages);
$filters['limit'] = $perPage;
$filters['offset'] = ($page - 1) * $perPage;
$rows = Platform::activities($filters);
$actions = Platform::activityActions();
$businesses = masterBusinessOptions();

$query = static function (array $overrides = []) use ($q, $actorType, $action, $businessId): string {
    $params = array_filter([
        'q' => $q,
        'actor_type' => $actorType,
        'action' => $action,
        'business_id' => $businessId > 0 ? $businessId : '',
    ], static fn($v) => $v !== '' && $v !== 0);
    $params = array_merge($params, $overrides);
    return $params ? '?' . http_build_query($params) : '';
};

require __DIR__ . '/_header.php';
?>
<div class="page-title-row">
  <div>
    <h1>Log aktivitas</h1>
    <p class="sub"><?= number_format($total, 0, ',', '.') ?> peristiwa tercatat di platform.</p>
  </div>
</div>

<form method="get" class="toolbar">
  <input class="search" type="search" name="q" value="<?= h($q) ?>" placeholder="Cari deskripsi, pelaku, atau bisnis">
  <select name="actor_type" style="width:auto">
    <option value="">Semua pelaku</option>
    <option value="master" <?= $actorType === 'master' ? 'selected' : '' ?>>Master</option>
    <option value="business" <?= $actorType === 'business' ? 'selected' : '' ?>>Bisnis</option>
    <option value="system" <?= $actorType === 'system' ? 'selected' : '' ?>>Sistem</option>
  </select>
  <select name="action" style="width:auto">
    <option value="">Semua aksi</option>
    <?php foreach ($actions as $item): ?>
      <option value="<?= h($item) ?>" <?= $action === $item ? 'selected' : '' ?>><?= h(masterActivityLabel($item)) ?></option>
    <?php endforeach; ?>
  </select>
  <select name="business_id" style="width:auto">
    <option value="0">Semua bisnis</option>
    <?php foreach ($businesses as $b): ?>
      <option value="<?= (int)$b['id'] ?>" <?= $businessId === (int)$b['id'] ? 'selected' : '' ?>><?= h($b['name']) ?></option>
    <?php endforeach; ?>
  </select>
  <button class="btn" type="submit">Terapkan</button>
  <?php if ($q !== '' || $actorType !== '' || $action !== '' || $businessId > 0): ?>
    <a class="btn ghost" href="activity.php">Reset</a>
  <?php endif; ?>
</form>

<?php if (!$rows): ?>
  <div class="empty">Belum ada aktivitas yang cocok dengan filter.</div>
<?php else: ?>
  <div class="table-wrap">
    <table>
      <thead><tr><th>Waktu</th><th>Pelaku</th><th>Aksi</th><th>Deskripsi</th><th>Bisnis</th><th>IP</th></tr></thead>
      <tbody>
        <?php foreach ($rows as $row): ?>
          <tr>
            <td class="muted" style="font-size:12.5px;white-space:nowrap"><?= h(date('d M Y H:i:s', strtotime((string)$row['created_at']))) ?></td>
            <td>
              <strong><?= h($row['actor_name'] !== '' ? $row['actor_name'] : 'Sistem') ?></strong>
              <div style="margin-top:3px"><?= masterBadge((string)$row['actor_type']) ?></div>
            </td>
            <td><span class="badge badge--muted"><?= h(masterActivityLabel((string)$row['action'])) ?></span></td>
            <td><?= h($row['description']) ?></td>
            <td>
              <?php if (!empty($row['business_id'])): ?>
                <a href="business-edit.php?id=<?= (int)$row['business_id'] ?>" style="text-decoration:none"><?= h($row['business_name'] ?? ('Bisnis #' . (int)$row['business_id'])) ?></a>
              <?php else: ?>
                <span class="muted"> - </span>
              <?php endif; ?>
            </td>
            <td class="muted" style="font-size:12px"><?= h($row['ip']) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <?php if ($pages > 1): ?>
    <div class="toolbar" style="justify-content:center;margin-top:16px">
      <?php if ($page > 1): ?><a class="btn small" href="activity.php<?= h($query(['page' => $page - 1])) ?>">← Sebelumnya</a><?php endif; ?>
      <span class="muted">Halaman <?= $page ?> dari <?= $pages ?></span>
      <?php if ($page < $pages): ?><a class="btn small" href="activity.php<?= h($query(['page' => $page + 1])) ?>">Berikutnya →</a><?php endif; ?>
    </div>
  <?php endif; ?>
<?php endif; ?>

<?php require __DIR__ . '/_footer.php'; ?>
