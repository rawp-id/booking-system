<?php
/**
 * master/bookings.php — seluruh booking lintas bisnis.
 */
declare(strict_types=1);

require_once __DIR__ . '/_init.php';

use App\{Activity, Platform};

$master = requireMaster();
$error = '';
$notice = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cancel_id'])) {
    if (!masterCsrfValid()) {
        $error = 'Sesi tidak valid. Muat ulang halaman.';
    } else {
        try {
            $id = (int)$_POST['cancel_id'];
            $booking = Platform::booking($id);
            Platform::cancelBooking($id);
            if ($booking) {
                Activity::log('booking.cancel', 'Membatalkan booking ' . $booking['customer_name'] . ' (' . $booking['date'] . ' ' . $booking['time'] . ')', [
                    'business_id' => (int)$booking['business_id'],
                    'target_type' => 'booking',
                    'target_id' => $id,
                ]);
            }
            $_SESSION['platform_csrf'] = bin2hex(random_bytes(32));
            header('Location: bookings.php?cancelled=1');
            exit;
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }
    }
}

$q = trim((string)($_GET['q'] ?? ''));
$businessId = (int)($_GET['business_id'] ?? 0);
$status = trim((string)($_GET['status'] ?? ''));
$from = trim((string)($_GET['from'] ?? ''));
$to = trim((string)($_GET['to'] ?? ''));
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 25;

$filters = ['q' => $q, 'business_id' => $businessId, 'status' => $status, 'from' => $from, 'to' => $to];

if (isset($_GET['cancelled'])) {
    $notice = 'Booking dibatalkan.';
}

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="bookings-' . date('Ymd-His') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['ID', 'Bisnis', 'Tanggal', 'Jam', 'Layanan', 'Pelanggan', 'Email', 'Telepon', 'Status', 'Dibuat']);
    $offset = 0;
    do {
        $rows = Platform::bookings($filters + ['limit' => 100, 'offset' => $offset]);
        foreach ($rows as $row) {
            fputcsv($out, [
                $row['id'], $row['business_name'], $row['date'], $row['time'], $row['service_name'],
                $row['customer_name'], $row['customer_email'], $row['customer_phone'], $row['status'], $row['created_at'],
            ]);
        }
        $offset += 100;
    } while (count($rows) === 100);
    fclose($out);
    exit;
}

$total = Platform::countBookings($filters);
$pages = max(1, (int)ceil($total / $perPage));
$page = min($page, $pages);
$filters['limit'] = $perPage;
$filters['offset'] = ($page - 1) * $perPage;
$rows = Platform::bookings($filters);
$businesses = masterBusinessOptions();

$query = static function (array $overrides = []) use ($q, $businessId, $status, $from, $to): string {
    $params = array_filter([
        'q' => $q,
        'business_id' => $businessId > 0 ? $businessId : '',
        'status' => $status,
        'from' => $from,
        'to' => $to,
    ], static fn($v) => $v !== '' && $v !== 0);
    $params = array_merge($params, $overrides);
    return $params ? '?' . http_build_query($params) : '';
};

require __DIR__ . '/_header.php';
?>
<div class="page-title-row">
  <div>
    <h1>Booking</h1>
    <p class="sub"><?= number_format($total, 0, ',', '.') ?> booking di seluruh bisnis.</p>
  </div>
  <div class="actions-row">
    <a class="btn" href="bookings.php<?= h($query(['export' => 'csv'])) ?>">Ekspor CSV</a>
  </div>
</div>

<?php if ($notice): ?><div class="alert ok"><?= h($notice) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert err"><?= h($error) ?></div><?php endif; ?>

<form method="get" class="toolbar">
  <input class="search" type="search" name="q" value="<?= h($q) ?>" placeholder="Cari pelanggan, layanan, atau bisnis">
  <select name="business_id" style="width:auto">
    <option value="0">Semua bisnis</option>
    <?php foreach ($businesses as $b): ?>
      <option value="<?= (int)$b['id'] ?>" <?= $businessId === (int)$b['id'] ? 'selected' : '' ?>><?= h($b['name']) ?></option>
    <?php endforeach; ?>
  </select>
  <select name="status" style="width:auto">
    <option value="">Semua status</option>
    <option value="confirmed" <?= $status === 'confirmed' ? 'selected' : '' ?>>Terkonfirmasi</option>
    <option value="cancelled" <?= $status === 'cancelled' ? 'selected' : '' ?>>Dibatalkan</option>
  </select>
  <input type="date" name="from" value="<?= h($from) ?>" style="width:auto" title="Dari tanggal">
  <input type="date" name="to" value="<?= h($to) ?>" style="width:auto" title="Sampai tanggal">
  <button class="btn" type="submit">Terapkan</button>
  <?php if ($q !== '' || $businessId > 0 || $status !== '' || $from !== '' || $to !== ''): ?>
    <a class="btn ghost" href="bookings.php">Reset</a>
  <?php endif; ?>
</form>

<?php if (!$rows): ?>
  <div class="empty">Tidak ada booking yang cocok dengan filter.</div>
<?php else: ?>
  <div class="table-wrap">
    <table>
      <thead><tr><th>Jadwal</th><th>Pelanggan</th><th>Bisnis</th><th>Layanan</th><th>Status</th><th>Dibuat</th><th></th></tr></thead>
      <tbody>
        <?php foreach ($rows as $row): ?>
          <tr>
            <td>
              <strong><?= h(date('d M Y', strtotime((string)$row['date']))) ?></strong>
              <div class="muted" style="font-size:12px"><?= h(substr((string)$row['time'], 0, 5)) ?> · <?= (int)$row['id'] ?></div>
            </td>
            <td>
              <?= h($row['customer_name']) ?>
              <div class="muted" style="font-size:12px"><?= h($row['customer_email']) ?></div>
            </td>
            <td>
              <a href="business-edit.php?id=<?= (int)$row['business_id'] ?>" style="text-decoration:none"><?= h($row['business_name']) ?></a>
              <div class="muted" style="font-size:12px">/b/<?= h($row['business_slug']) ?></div>
            </td>
            <td><?= h($row['service_name']) ?></td>
            <td><?= masterBadge((string)$row['status']) ?></td>
            <td class="muted" style="font-size:12.5px"><?= h(date('d M Y H:i', strtotime((string)$row['created_at']))) ?></td>
            <td style="text-align:right;white-space:nowrap">
              <?php if ($row['status'] !== 'cancelled'): ?>
                <form method="post" style="display:inline" onsubmit="return confirm('Batalkan booking ini?');">
                  <?= masterCsrfInput() ?>
                  <input type="hidden" name="cancel_id" value="<?= (int)$row['id'] ?>">
                  <button class="btn small danger" type="submit">Batalkan</button>
                </form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <?php if ($pages > 1): ?>
    <div class="toolbar" style="justify-content:center;margin-top:16px">
      <?php if ($page > 1): ?><a class="btn small" href="bookings.php<?= h($query(['page' => $page - 1])) ?>">← Sebelumnya</a><?php endif; ?>
      <span class="muted">Halaman <?= $page ?> dari <?= $pages ?></span>
      <?php if ($page < $pages): ?><a class="btn small" href="bookings.php<?= h($query(['page' => $page + 1])) ?>">Berikutnya →</a><?php endif; ?>
    </div>
  <?php endif; ?>
<?php endif; ?>

<?php require __DIR__ . '/_footer.php'; ?>
