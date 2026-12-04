<?php
/**
 * master/index.php — ringkasan seluruh platform.
 */
declare(strict_types=1);

require_once __DIR__ . '/_init.php';

use App\Platform;

$master = requireMaster();
$stats = Platform::stats();
$recent = Platform::recentBusinesses(6);
$recentBookings = Platform::recentBookings(6);
$recentActivity = Platform::activities(['limit' => 6]);
$bookingsDaily = Platform::bookingsPerDay(14);
$plans = \App\Saas::PLANS;
$maxBookings = max(1, ...array_map(static fn(array $d): int => (int)$d['total'], $bookingsDaily));

require __DIR__ . '/_header.php';
?>
<div class="page-title-row">
  <div>
    <h1>Dashboard platform</h1>
    <p class="sub">Ringkasan bisnis, pengguna, booking, dan pendapatan di seluruh SaaS.</p>
  </div>
  <div class="actions-row">
    <a class="btn" href="reports.php">Lihat laporan</a>
    <a class="btn primary" href="business-new.php">+ Bisnis baru</a>
  </div>
</div>

<div class="grid">
  <div class="stat"><div class="v"><?= (int)$stats['businesses'] ?></div><div class="l">Total bisnis</div></div>
  <div class="stat"><div class="v"><?= (int)$stats['active_businesses'] ?></div><div class="l">Bisnis aktif</div></div>
  <div class="stat"><div class="v"><?= (int)$stats['users'] ?></div><div class="l">Pengguna terdaftar</div></div>
  <div class="stat"><div class="v"><?= number_format((int)$stats['bookings_month'], 0, ',', '.') ?></div><div class="l">Booking bulan ini</div></div>
  <div class="stat"><div class="v"><?= h(masterMoney((int)$stats['revenue_month'])) ?></div><div class="l">Pendapatan bulan ini</div></div>
  <div class="stat"><div class="v"><?= h(masterMoney((int)$stats['mrr'])) ?></div><div class="l">Estimasi MRR</div></div>
</div>

<div class="split" style="margin-top:18px">
  <div>
    <div class="card">
      <div class="toolbar" style="margin-bottom:10px">
        <h3 style="margin:0">Booking 14 hari terakhir</h3>
        <div class="spacer"></div>
        <a class="btn small" href="bookings.php">Semua booking</a>
      </div>
      <div style="display:flex;align-items:flex-end;gap:6px;height:130px;padding-top:10px">
        <?php foreach ($bookingsDaily as $day): ?>
          <div style="flex:1;display:flex;flex-direction:column;align-items:center;gap:5px;height:100%;justify-content:flex-end" title="<?= h($day['date']) ?>: <?= (int)$day['total'] ?>">
            <span class="muted" style="font-size:10px"><?= (int)$day['total'] ?: '' ?></span>
            <div style="width:100%;background:var(--accent);border-radius:5px 5px 0 0;height:<?= max(3, (int)round((int)$day['total'] / $maxBookings * 100)) ?>%"></div>
            <span class="muted" style="font-size:9px"><?= h(date('d/m', strtotime($day['date']))) ?></span>
          </div>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="table-wrap" style="margin-bottom:18px">
      <div style="padding:16px 16px 0">
        <div class="toolbar" style="margin-bottom:10px">
          <h3 style="margin:0">Booking terbaru</h3>
          <div class="spacer"></div>
          <a class="btn small" href="bookings.php">Lihat semua</a>
        </div>
      </div>
      <?php if (!$recentBookings): ?>
        <div class="empty" style="margin:16px">Belum ada booking.</div>
      <?php else: ?>
        <table>
          <thead><tr><th>Jadwal</th><th>Pelanggan</th><th>Bisnis</th><th>Status</th></tr></thead>
          <tbody>
            <?php foreach ($recentBookings as $row): ?>
              <tr>
                <td><strong><?= h(date('d M', strtotime((string)$row['date']))) ?></strong> <span class="muted"><?= h(substr((string)$row['time'], 0, 5)) ?></span></td>
                <td><?= h($row['customer_name']) ?><div class="muted" style="font-size:12px"><?= h($row['service_name']) ?></div></td>
                <td><a href="business-edit.php?id=<?= (int)$row['business_id'] ?>" style="text-decoration:none"><?= h($row['business_name']) ?></a></td>
                <td><?= masterBadge((string)$row['status']) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      <?php endif; ?>
    </div>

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
  </div>

  <div>
    <div class="card">
      <h3 style="margin:0 0 12px">Perlu perhatian</h3>
      <dl class="kv" style="margin:0">
        <dt>Trial berakhir ≤3 hari</dt><dd><?= (int)$stats['trials_ending'] ?> bisnis</dd>
        <dt>Invoice tertunda</dt><dd><?= (int)$stats['payments_pending'] ?> · <?= h(masterMoney((int)$stats['payments_pending_amount'])) ?></dd>
        <dt>Bisnis suspended</dt><dd><?= (int)$stats['suspended_businesses'] ?> bisnis</dd>
        <dt>Pengguna nonaktif</dt><dd><?= (int)$stats['users'] - (int)$stats['users_active'] ?> akun</dd>
        <dt>Booking hari ini</dt><dd><?= (int)$stats['bookings_today'] ?> booking</dd>
        <dt>Total pendapatan</dt><dd><?= h(masterMoney((int)$stats['revenue_total'])) ?></dd>
      </dl>
      <div class="actions-row" style="margin-top:14px">
        <a class="btn small" href="payments.php?status=pending">Tinjau invoice</a>
        <a class="btn small" href="businesses.php?status=suspended">Tinjau suspended</a>
      </div>
    </div>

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

    <div class="card">
      <div class="toolbar" style="margin-bottom:10px">
        <h3 style="margin:0">Aktivitas terbaru</h3>
        <div class="spacer"></div>
        <a class="btn small" href="activity.php">Semua</a>
      </div>
      <?php if (!$recentActivity): ?>
        <p class="muted" style="margin:0">Belum ada aktivitas tercatat.</p>
      <?php else: ?>
        <div style="display:flex;flex-direction:column;gap:9px">
          <?php foreach ($recentActivity as $item): ?>
            <div style="border-bottom:1px solid var(--line);padding-bottom:8px">
              <div style="display:flex;justify-content:space-between;gap:10px;font-size:13px">
                <strong><?= h(masterActivityLabel((string)$item['action'])) ?></strong>
                <span class="muted" style="font-size:11.5px;white-space:nowrap"><?= h(date('d M H:i', strtotime((string)$item['created_at']))) ?></span>
              </div>
              <div class="muted" style="font-size:12px;margin-top:2px">
                <?= h($item['description'] !== '' ? $item['description'] : ($item['actor_name'] ?: 'Sistem')) ?>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>

    <div class="card" style="margin-bottom:0">
      <h3 style="margin:0 0 10px">Akses cepat</h3>
      <div class="actions-row">
        <a class="btn small" href="payments.php">Pembayaran</a>
        <a class="btn small" href="activity.php">Log aktivitas</a>
        <a class="btn small" href="settings.php">Pengaturan</a>
        <a class="btn small" href="users.php">Pengguna</a>
      </div>
    </div>
  </div>
</div>

<?php require __DIR__ . '/_footer.php'; ?>
