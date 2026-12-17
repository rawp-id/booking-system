<?php
/**
 * master/businesses.php - daftar seluruh bisnis.
 */
declare(strict_types=1);

require_once __DIR__ . '/_init.php';

use App\Platform;
use App\Saas;

$master = requireMaster();

$q = trim((string)($_GET['q'] ?? ''));
$status = trim((string)($_GET['status'] ?? ''));
$plan = trim((string)($_GET['plan'] ?? ''));
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 20;

$filters = ['q' => $q, 'status' => $status, 'plan' => $plan];
$total = Platform::countBusinesses($filters);
$pages = max(1, (int)ceil($total / $perPage));
$page = min($page, $pages);
$filters['limit'] = $perPage;
$filters['offset'] = ($page - 1) * $perPage;
$rows = Platform::businesses($filters);

$query = static function (array $overrides = []) use ($q, $status, $plan): string {
    $params = array_filter([
        'q' => $q,
        'status' => $status,
        'plan' => $plan,
    ], static fn($v) => $v !== '');
    $params = array_merge($params, $overrides);
    return $params ? '?' . http_build_query($params) : '';
};

require __DIR__ . '/_header.php';
?>
<div class="page-title-row">
  <div>
    <h1>Bisnis</h1>
    <p class="sub"><?= number_format($total, 0, ',', '.') ?> bisnis terdaftar di platform.</p>
  </div>
  <div class="actions-row">
    <a class="btn primary" href="business-new.php">+ Bisnis baru</a>
  </div>
</div>

<form method="get" class="toolbar">
  <input class="search" type="search" name="q" value="<?= h($q) ?>" placeholder="Cari nama, slug, atau email pemilik">
  <select name="status" style="width:auto">
    <option value="">Semua status</option>
    <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>Aktif</option>
    <option value="suspended" <?= $status === 'suspended' ? 'selected' : '' ?>>Suspended</option>
  </select>
  <select name="plan" style="width:auto">
    <option value="">Semua paket</option>
    <?php foreach (Saas::PLANS as $key => $item): ?>
      <option value="<?= h($key) ?>" <?= $plan === $key ? 'selected' : '' ?>><?= h($item['label']) ?></option>
    <?php endforeach; ?>
  </select>
  <button class="btn" type="submit">Terapkan</button>
  <?php if ($q !== '' || $status !== '' || $plan !== ''): ?>
    <a class="btn ghost" href="businesses.php">Reset</a>
  <?php endif; ?>
</form>

<?php if (!$rows): ?>
  <div class="empty">Tidak ada bisnis yang cocok dengan filter.</div>
<?php else: ?>
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Bisnis</th>
          <th>Pemilik</th>
          <th>Paket</th>
          <th>Status</th>
          <th>Pengguna</th>
          <th>Booking</th>
          <th>Dibuat</th>
          <th></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($rows as $b): ?>
          <?php
          $isTrial = (string)$b['plan'] === 'trial';
          $trialLeft = $isTrial ? Saas::trialDaysLeft($b) : 0;
          ?>
          <tr>
            <td>
              <strong><?= h($b['name']) ?></strong>
              <div class="muted" style="font-size:12px">/b/<?= h($b['slug']) ?></div>
            </td>
            <td>
              <?= h($b['owner_name'] !== '' ? $b['owner_name'] : ' - ') ?>
              <div class="muted" style="font-size:12px"><?= h($b['owner_email'] !== '' ? $b['owner_email'] : ' - ') ?></div>
            </td>
            <td><?= masterBadge((string)$b['plan']) ?></td>
            <td>
              <?= masterBadge((string)$b['status']) ?>
              <?php if ($isTrial): ?>
                <div class="muted" style="font-size:11px;margin-top:3px"><?= $trialLeft > 0 ? $trialLeft . ' hari tersisa' : 'trial berakhir' ?></div>
              <?php endif; ?>
            </td>
            <td><?= (int)$b['user_count'] ?></td>
            <td><?= (int)$b['booking_count'] ?></td>
            <td class="muted" style="font-size:12.5px"><?= h(date('d M Y', strtotime((string)$b['created_at']))) ?></td>
            <td style="text-align:right;white-space:nowrap">
              <a class="btn small" href="business-edit.php?id=<?= (int)$b['id'] ?>">Kelola</a>
              <a class="btn small ghost" href="../b/<?= h($b['slug']) ?>" target="_blank" rel="noopener">Situs</a>
            </td>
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
