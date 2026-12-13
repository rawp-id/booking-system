<?php
/**
 * master/reports.php — laporan & ekspor data platform.
 */
declare(strict_types=1);

require_once __DIR__ . '/_init.php';

use App\{Platform, Saas};

$master = requireMaster();

if (isset($_GET['export'])) {
    $type = (string)$_GET['export'];
    $filename = $type . '-' . date('Ymd-His') . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $out = fopen('php://output', 'w');
    if ($type === 'businesses') {
        fputcsv($out, ['ID', 'Nama', 'Slug', 'Pemilik', 'Email', 'Paket', 'Status', 'Trial berakhir', 'Dibuat']);
        $offset = 0;
        do {
            $rows = Platform::businesses(['limit' => 100, 'offset' => $offset]);
            foreach ($rows as $row) {
                fputcsv($out, [
                    $row['id'], $row['name'], $row['slug'], $row['owner_name'], $row['owner_email'],
                    $row['plan'], $row['status'], $row['trial_ends_at'], $row['created_at'],
                ]);
            }
            $offset += 100;
        } while (count($rows) === 100);
    } elseif ($type === 'bookings') {
        fputcsv($out, ['ID', 'Bisnis', 'Tanggal', 'Jam', 'Layanan', 'Pelanggan', 'Email', 'Telepon', 'Status', 'Dibuat']);
        $offset = 0;
        do {
            $rows = Platform::bookings(['limit' => 100, 'offset' => $offset]);
            foreach ($rows as $row) {
                fputcsv($out, [
                    $row['id'], $row['business_name'], $row['date'], $row['time'], $row['service_name'],
                    $row['customer_name'], $row['customer_email'], $row['customer_phone'], $row['status'], $row['created_at'],
                ]);
            }
            $offset += 100;
        } while (count($rows) === 100);
    } else {
        fputcsv($out, ['Tipe ekspor tidak dikenal']);
    }
    fclose($out);
    exit;
}

$stats = Platform::stats();
$bookingsDaily = Platform::bookingsPerDay(14);
$signupsDaily = Platform::signupsPerDay(14);
$top = Platform::topBusinesses(6);
$plans = Saas::PLANS;

$maxBookings = max(1, ...array_map(static fn(array $d): int => (int)$d['total'], $bookingsDaily));
$maxSignups = max(1, ...array_map(static fn(array $d): int => (int)$d['total'], $signupsDaily));
$activeTotal = max(1, (int)$stats['active_businesses']);

require __DIR__ . '/_header.php';
?>
<div class="page-title-row">
  <div>
    <h1>Laporan</h1>
    <p class="sub">Tren booking, pertumbuhan bisnis, dan ekspor data.</p>
  </div>
  <div class="actions-row">
    <a class="btn" href="reports.php?export=businesses">Ekspor bisnis</a>
    <a class="btn" href="reports.php?export=bookings">Ekspor booking</a>
  </div>
</div>

<div class="grid" style="margin-bottom:18px">
  <div class="stat"><div class="v"><?= (int)$stats['bookings_month'] ?></div><div class="l">Booking bulan ini</div></div>
  <div class="stat"><div class="v"><?= (int)$stats['new_businesses_month'] ?></div><div class="l">Bisnis baru bulan ini</div></div>
  <div class="stat"><div class="v"><?= (int)$stats['users'] ?></div><div class="l">Total pengguna</div></div>
  <div class="stat"><div class="v"><?= (int)$stats['active_businesses'] ?></div><div class="l">Bisnis aktif</div></div>
</div>

<div class="two-col">
  <div class="card">
    <h3 style="margin:0 0 14px">Booking 14 hari terakhir</h3>
    <div style="display:flex;align-items:flex-end;gap:6px;height:140px;padding-top:10px">
      <?php foreach ($bookingsDaily as $day): ?>
        <div style="flex:1;display:flex;flex-direction:column;align-items:center;gap:6px;height:100%;justify-content:flex-end" title="<?= h($day['date']) ?>: <?= (int)$day['total'] ?>">
          <span class="muted" style="font-size:10px"><?= (int)$day['total'] ?: '' ?></span>
          <div style="width:100%;background:var(--accent);border-radius:5px 5px 0 0;height:<?= max(3, (int)round((int)$day['total'] / $maxBookings * 100)) ?>%"></div>
          <span class="muted" style="font-size:9.5px"><?= h(date('d/m', strtotime($day['date']))) ?></span>
        </div>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="card">
    <h3 style="margin:0 0 14px">Pendaftaran 14 hari terakhir</h3>
    <div style="display:flex;align-items:flex-end;gap:6px;height:140px;padding-top:10px">
      <?php foreach ($signupsDaily as $day): ?>
        <div style="flex:1;display:flex;flex-direction:column;align-items:center;gap:6px;height:100%;justify-content:flex-end" title="<?= h($day['date']) ?>: <?= (int)$day['total'] ?>">
          <span class="muted" style="font-size:10px"><?= (int)$day['total'] ?: '' ?></span>
          <div style="width:100%;background:#0f766e;border-radius:5px 5px 0 0;height:<?= max(3, (int)round((int)$day['total'] / $maxSignups * 100)) ?>%"></div>
          <span class="muted" style="font-size:9.5px"><?= h(date('d/m', strtotime($day['date']))) ?></span>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<div class="two-col">
  <div class="card">
    <h3 style="margin:0 0 14px">Status bisnis</h3>
    <dl class="kv" style="margin:0">
      <dt>Bisnis aktif</dt><dd><?= (int)$stats['active_businesses'] ?></dd>
      <dt>Bisnis suspended</dt><dd><?= (int)$stats['suspended_businesses'] ?></dd>
      <dt>Paket trial</dt><dd><?= (int)$stats['trial_businesses'] ?></dd>
      <dt>Trial berakhir ≤3 hari</dt><dd><?= (int)$stats['trials_ending'] ?></dd>
      <dt>Pengguna nonaktif</dt><dd><?= (int)$stats['users'] - (int)$stats['users_active'] ?></dd>
    </dl>
  </div>

  <div class="card">
    <h3 style="margin:0 0 14px">Distribusi paket aktif</h3>
    <?php foreach ($plans as $key => $plan): ?>
      <?php $count = (int)($stats['plan_counts'][$key] ?? 0); $percent = (int)round($count / $activeTotal * 100); ?>
      <div style="margin-bottom:12px">
        <div style="display:flex;justify-content:space-between;font-size:13px;margin-bottom:4px">
          <strong><?= h($plan['label']) ?></strong>
          <span class="muted"><?= $count ?> bisnis · <?= $percent ?>%</span>
        </div>
        <div class="progress"><span style="width:<?= $percent ?>%"></span></div>
      </div>
    <?php endforeach; ?>
  </div>
</div>

<div class="card" style="margin-bottom:0">
  <h3 style="margin:0 0 12px">Bisnis paling aktif bulan ini</h3>
  <?php if (!$top): ?>
    <div class="empty">Belum ada data bisnis.</div>
  <?php else: ?>
    <div class="table-wrap">
      <table>
        <thead><tr><th>Bisnis</th><th>Paket</th><th>Booking bulan ini</th><th>Total booking</th><th></th></tr></thead>
        <tbody>
          <?php foreach ($top as $b): ?>
            <tr>
              <td><strong><?= h($b['name']) ?></strong><div class="muted" style="font-size:12px">/b/<?= h($b['slug']) ?></div></td>
              <td><?= masterBadge((string)$b['plan']) ?></td>
              <td><?= (int)$b['booking_month'] ?></td>
              <td><?= (int)$b['booking_total'] ?></td>
              <td style="text-align:right"><a class="btn small" href="business-edit.php?id=<?= (int)$b['id'] ?>">Kelola</a></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/_footer.php'; ?>
