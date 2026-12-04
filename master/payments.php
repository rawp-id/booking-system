<?php
/**
 * master/payments.php — pembayaran langganan manual lintas bisnis.
 */
declare(strict_types=1);

require_once __DIR__ . '/_init.php';

use App\{Activity, Platform};

$master = requireMaster();
$error = '';
$notice = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_id'])) {
    if (!masterCsrfValid()) {
        $error = 'Sesi tidak valid. Muat ulang halaman.';
    } else {
        try {
            $id = (int)$_POST['delete_id'];
            $payment = Platform::payment($id);
            Platform::deletePayment($id);
            if ($payment) {
                Activity::log('payment.delete', 'Menghapus pembayaran ' . $payment['invoice_no'], [
                    'business_id' => (int)$payment['business_id'],
                    'target_type' => 'payment',
                    'target_id' => $id,
                ]);
            }
            $_SESSION['platform_csrf'] = bin2hex(random_bytes(32));
            header('Location: payments.php?deleted=1');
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

if (isset($_GET['saved'])) {
    $notice = 'Pembayaran disimpan.';
} elseif (isset($_GET['deleted'])) {
    $notice = 'Pembayaran dihapus.';
}

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="payments-' . date('Ymd-His') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Invoice', 'Bisnis', 'Paket', 'Nominal', 'Mata uang', 'Periode mulai', 'Periode akhir', 'Status', 'Metode', 'Dibayar', 'Catatan']);
    $offset = 0;
    do {
        $rows = Platform::payments($filters + ['limit' => 100, 'offset' => $offset]);
        foreach ($rows as $row) {
            fputcsv($out, [
                $row['invoice_no'], $row['business_name'], $row['plan'], $row['amount'], $row['currency'],
                $row['period_start'], $row['period_end'], $row['status'], $row['method'], $row['paid_at'], $row['notes'],
            ]);
        }
        $offset += 100;
    } while (count($rows) === 100);
    fclose($out);
    exit;
}

$total = Platform::countPayments($filters);
$pages = max(1, (int)ceil($total / $perPage));
$page = min($page, $pages);
$filters['limit'] = $perPage;
$filters['offset'] = ($page - 1) * $perPage;
$rows = Platform::payments($filters);
$businesses = masterBusinessOptions();
$stats = Platform::stats();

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
    <h1>Pembayaran</h1>
    <p class="sub">Catat dan pantau pembayaran langganan secara manual.</p>
  </div>
  <div class="actions-row">
    <a class="btn" href="payments.php<?= h($query(['export' => 'csv'])) ?>">Ekspor CSV</a>
    <a class="btn primary" href="payment-edit.php">+ Catat pembayaran</a>
  </div>
</div>

<?php if ($notice): ?><div class="alert ok"><?= h($notice) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert err"><?= h($error) ?></div><?php endif; ?>

<div class="grid" style="margin-bottom:18px">
  <div class="stat"><div class="v"><?= h(masterMoney((int)$stats['revenue_month'])) ?></div><div class="l">Pendapatan bulan ini</div></div>
  <div class="stat"><div class="v"><?= h(masterMoney((int)$stats['revenue_total'])) ?></div><div class="l">Total pendapatan lunas</div></div>
  <div class="stat"><div class="v"><?= (int)$stats['payments_pending'] ?></div><div class="l">Invoice tertunda</div></div>
  <div class="stat"><div class="v"><?= h(masterMoney((int)$stats['payments_pending_amount'])) ?></div><div class="l">Nilai tertunda</div></div>
</div>

<form method="get" class="toolbar">
  <input class="search" type="search" name="q" value="<?= h($q) ?>" placeholder="Cari invoice, bisnis, atau catatan">
  <select name="business_id" style="width:auto">
    <option value="0">Semua bisnis</option>
    <?php foreach ($businesses as $b): ?>
      <option value="<?= (int)$b['id'] ?>" <?= $businessId === (int)$b['id'] ? 'selected' : '' ?>><?= h($b['name']) ?></option>
    <?php endforeach; ?>
  </select>
  <select name="status" style="width:auto">
    <option value="">Semua status</option>
    <option value="paid" <?= $status === 'paid' ? 'selected' : '' ?>>Lunas</option>
    <option value="pending" <?= $status === 'pending' ? 'selected' : '' ?>>Tertunda</option>
    <option value="void" <?= $status === 'void' ? 'selected' : '' ?>>Void</option>
  </select>
  <input type="date" name="from" value="<?= h($from) ?>" style="width:auto" title="Dari tanggal">
  <input type="date" name="to" value="<?= h($to) ?>" style="width:auto" title="Sampai tanggal">
  <button class="btn" type="submit">Terapkan</button>
  <?php if ($q !== '' || $businessId > 0 || $status !== '' || $from !== '' || $to !== ''): ?>
    <a class="btn ghost" href="payments.php">Reset</a>
  <?php endif; ?>
</form>

<?php if (!$rows): ?>
  <div class="empty">Belum ada pembayaran yang cocok dengan filter.</div>
<?php else: ?>
  <div class="table-wrap">
    <table>
      <thead><tr><th>Invoice</th><th>Bisnis</th><th>Paket</th><th>Nominal</th><th>Periode</th><th>Status</th><th>Dibayar</th><th></th></tr></thead>
      <tbody>
        <?php foreach ($rows as $row): ?>
          <tr>
            <td>
              <strong><?= h($row['invoice_no']) ?></strong>
              <?php if ($row['method'] !== ''): ?><div class="muted" style="font-size:12px"><?= h($row['method']) ?></div><?php endif; ?>
            </td>
            <td>
              <a href="business-edit.php?id=<?= (int)$row['business_id'] ?>" style="text-decoration:none"><?= h($row['business_name'] ?? '—') ?></a>
              <?php if (!empty($row['business_slug'])): ?><div class="muted" style="font-size:12px">/b/<?= h($row['business_slug']) ?></div><?php endif; ?>
            </td>
            <td><?= $row['plan'] !== '' ? masterBadge((string)$row['plan']) : '<span class="muted">—</span>' ?></td>
            <td><strong><?= h(masterMoney((int)$row['amount'], (string)$row['currency'])) ?></strong></td>
            <td class="muted" style="font-size:12.5px">
              <?= $row['period_start'] !== '' ? h(date('d M Y', strtotime((string)$row['period_start']))) : '—' ?>
              <?= $row['period_end'] !== '' ? ' → ' . h(date('d M Y', strtotime((string)$row['period_end']))) : '' ?>
            </td>
            <td><?= masterBadge((string)$row['status']) ?></td>
            <td class="muted" style="font-size:12.5px"><?= $row['paid_at'] !== '' ? h(date('d M Y', strtotime((string)$row['paid_at']))) : '—' ?></td>
            <td style="text-align:right;white-space:nowrap">
              <a class="btn small" href="payment-edit.php?id=<?= (int)$row['id'] ?>">Edit</a>
              <form method="post" style="display:inline" onsubmit="return confirm('Hapus pembayaran ini?');">
                <?= masterCsrfInput() ?>
                <input type="hidden" name="delete_id" value="<?= (int)$row['id'] ?>">
                <button class="btn small danger" type="submit">Hapus</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <?php if ($pages > 1): ?>
    <div class="toolbar" style="justify-content:center;margin-top:16px">
      <?php if ($page > 1): ?><a class="btn small" href="payments.php<?= h($query(['page' => $page - 1])) ?>">← Sebelumnya</a><?php endif; ?>
      <span class="muted">Halaman <?= $page ?> dari <?= $pages ?></span>
      <?php if ($page < $pages): ?><a class="btn small" href="payments.php<?= h($query(['page' => $page + 1])) ?>">Berikutnya →</a><?php endif; ?>
    </div>
  <?php endif; ?>
<?php endif; ?>

<?php require __DIR__ . '/_footer.php'; ?>
