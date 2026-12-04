<?php
/**
 * master/index.php — ringkasan seluruh platform.
 */
declare(strict_types=1);

require_once __DIR__ . '/_init.php';

use App\Platform;

$master = requireMaster();
$stats = Platform::stats();
$recent = Platform::recentBusinesses(8);
$plans = \App\Saas::PLANS;

require __DIR__ . '/_header.php';
?>
<div class="page-title-row">
  <div>
    <h1>Dashboard platform</h1>
    <p class="sub">Ringkasan bisnis, pengguna, dan pemakaian booking di seluruh SaaS.</p>
  </div>
  <div class="actions-row">
    <a class="btn" href="users.php">Lihat pengguna</a>
    <a class="btn primary" href="business-new.php">+ Bisnis baru</a>
  </div>
</div>

<div class="grid">
  <div class="stat"><div class="v"><?= (int)$stats['businesses'] ?></div><div class="l">Total bisnis</div></div>
  <div class="stat"><div class="v"><?= (int)$stats['active_businesses'] ?></div><div class="l">Bisnis aktif</div></div>
  <div class="stat"><div class="v"><?= (int)$stats['users'] ?></div><div class="l">Pengguna terdaftar</div></div>
  <div class="stat"><div class="v"><?= number_format((int)$stats['bookings_month'], 0, ',', '.') ?></div><div class="l">Booking bulan ini</div></div>
  <div class="stat"><div class="v">Rp <?= number_format((int)$stats['mrr'], 0, ',', '.') ?></div><div class="l">Estimasi MRR aktif</div></div>
</div>

<div class="split" style="margin-top:18px">
  <div class="table-wrap">
    <div style="padding:16px 16px 0">
      <div class="toolbar" style="margin-bottom:10px">
        <h3 style="margin:0">Bisnis terbaru</h3>
        <div class="spacer"></div>
        <a class="btn small" href="businesses.php">Lihat semua</a>
      </div>
    </div>
    <?php if (!$recent): ?>
      <div class="empty" style="margin:16px">Belum ada bisnis. Mulai dengan menambahkan bisnis baru.</div>
    <?php else: ?>
      <table>
        <thead><tr><th>Bisnis</th><th>Paket</th><th>Status</th><th>Pengguna</th><th>Booking</th><th></th></tr></thead>
        <tbody>
          <?php foreach ($recent as $b): ?>
            <tr>
              <td>
                <strong><?= h($b['name']) ?></strong>
                <div class="muted" style="font-size:12px">/b/<?= h($b['slug']) ?></div>
              </td>
              <td><?= masterBadge((string)$b['plan']) ?></td>
              <td><?= masterBadge((string)$b['status']) ?></td>
              <td><?= (int)$b['user_count'] ?></td>
              <td><?= (int)$b['booking_count'] ?></td>
              <td style="text-align:right"><a class="btn small" href="business-edit.php?id=<?= (int)$b['id'] ?>">Kelola</a></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>

  <div>
    <div class="card">
      <h3 style="margin:0 0 12px">Distribusi paket</h3>
      <?php
      $activeTotal = max(1, (int)$stats['active_businesses']);
      foreach ($plans as $key => $plan):
          $count = (int)($stats['plan_counts'][$key] ?? 0);
          $percent = (int)round($count / $activeTotal * 100);
      ?>
        <div style="margin-bottom:12px">
          <div style="display:flex;justify-content:space-between;font-size:13px;margin-bottom:4px">
            <strong><?= h($plan['label']) ?></strong>
            <span class="muted"><?= $count ?> bisnis · <?= $percent ?>%</span>
          </div>
          <div class="progress"><span style="width:<?= $percent ?>%"></span></div>
        </div>
      <?php endforeach; ?>
    </div>

    <div class="card" style="margin-bottom:0">
      <h3 style="margin:0 0 10px">Perlu perhatian</h3>
      <dl class="kv" style="margin:0">
        <dt>Trial aktif</dt><dd><?= (int)$stats['trial_businesses'] ?> bisnis</dd>
        <dt>Bisnis suspended</dt><dd><?= (int)$stats['suspended_businesses'] ?> bisnis</dd>
        <dt>Pengguna nonaktif</dt><dd><?= (int)$stats['users'] - (int)$stats['users_active'] ?> akun</dd>
        <dt>Total booking</dt><dd><?= number_format((int)$stats['bookings'], 0, ',', '.') ?></dd>
      </dl>
      <div class="actions-row" style="margin-top:14px">
        <a class="btn small" href="businesses.php?status=suspended">Tinjau suspended</a>
        <a class="btn small" href="users.php?status=inactive">Tinjau nonaktif</a>
      </div>
    </div>
  </div>
</div>

<?php require __DIR__ . '/_footer.php'; ?>
