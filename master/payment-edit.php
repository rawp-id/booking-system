<?php
/**
 * master/payment-edit.php — catat / ubah pembayaran langganan.
 */
declare(strict_types=1);

require_once __DIR__ . '/_init.php';

use App\{Activity, Platform, Saas};

$master = requireMaster();
$id = (int)($_GET['id'] ?? 0);
$payment = $id > 0 ? Platform::payment($id) : null;
if ($id > 0 && !$payment) {
    http_response_code(404);
    require __DIR__ . '/_header.php';
    echo '<div class="empty">Pembayaran tidak ditemukan. <a href="payments.php">Kembali ke daftar.</a></div>';
    require __DIR__ . '/_footer.php';
    exit;
}

$error = '';
$businesses = masterBusinessOptions();
$defaultBusinessId = (int)($_GET['business_id'] ?? ($payment['business_id'] ?? ($businesses[0]['id'] ?? 0)));
$defaultBusiness = $defaultBusinessId > 0 ? Platform::business($defaultBusinessId) : null;

$old = $payment ?: [
    'business_id' => $defaultBusinessId,
    'invoice_no' => '',
    'plan' => $defaultBusiness['plan'] ?? 'starter',
    'amount' => (int)($defaultBusiness ? (Saas::plan((string)$defaultBusiness['plan'])['price'] ?? 0) : 0),
    'currency' => $defaultBusiness['currency'] ?? 'IDR',
    'period_start' => date('Y-m-01'),
    'period_end' => date('Y-m-t'),
    'status' => 'paid',
    'method' => '',
    'notes' => '',
    'paid_at' => date('Y-m-d\TH:i'),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!masterCsrfValid()) {
        $error = 'Sesi tidak valid. Muat ulang halaman.';
    } else {
        $action = (string)($_POST['action'] ?? 'save');
        try {
            if ($action === 'delete') {
                if ($payment) {
                    Platform::deletePayment($id);
                    Activity::log('payment.delete', 'Menghapus pembayaran ' . $payment['invoice_no'], [
                        'business_id' => (int)$payment['business_id'],
                        'target_type' => 'payment',
                        'target_id' => $id,
                    ]);
                }
                $_SESSION['platform_csrf'] = bin2hex(random_bytes(32));
                header('Location: payments.php?deleted=1');
                exit;
            }
            foreach (array_keys($old) as $key) {
                if (array_key_exists($key, $_POST)) {
                    $old[$key] = trim((string)$_POST[$key]);
                }
            }
            $old['paid_at'] = str_replace('T', ' ', (string)$old['paid_at']);
            $savedId = Platform::savePayment($old, $id > 0 ? $id : null);
            Activity::log($id > 0 ? 'payment.update' : 'payment.create', ($id > 0 ? 'Memperbarui' : 'Mencatat') . ' pembayaran ' . $old['invoice_no'], [
                'business_id' => (int)$old['business_id'],
                'target_type' => 'payment',
                'target_id' => $savedId,
            ]);
            $_SESSION['platform_csrf'] = bin2hex(random_bytes(32));
            header('Location: payments.php?saved=1');
            exit;
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }
    }
    if ($id > 0) {
        $payment = Platform::payment($id) ?? $payment;
    }
}

require __DIR__ . '/_header.php';
?>
<div class="page-title-row">
  <div>
    <h1><?= $id > 0 ? 'Edit pembayaran' : 'Catat pembayaran' ?></h1>
    <p class="sub">Pembayaran manual untuk langganan bisnis. Nomor invoice dibuat otomatis bila dikosongkan.</p>
  </div>
  <div class="actions-row">
    <a class="btn" href="payments.php">← Daftar pembayaran</a>
  </div>
</div>

<?php if ($error): ?><div class="alert err"><?= h($error) ?></div><?php endif; ?>

<form method="post">
  <?= masterCsrfInput() ?>
  <input type="hidden" name="action" value="save">

  <div class="card">
    <h3 style="margin:0 0 14px">Detail pembayaran</h3>
    <div class="form-grid">
      <div class="field">
        <label for="businessId">Bisnis</label>
        <select id="businessId" name="business_id" required>
          <?php foreach ($businesses as $b): ?>
            <option value="<?= (int)$b['id'] ?>" <?= (int)$old['business_id'] === (int)$b['id'] ? 'selected' : '' ?>><?= h($b['name']) ?> (/b/<?= h($b['slug']) ?>)</option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label for="invoiceNo">Nomor invoice</label>
        <input id="invoiceNo" name="invoice_no" value="<?= h($old['invoice_no']) ?>" placeholder="<?= h(Platform::nextInvoiceNo()) ?>">
        <div class="help">Kosongkan untuk memakai nomor otomatis.</div>
      </div>
      <div class="field">
        <label for="plan">Paket</label>
        <select id="plan" name="plan">
          <option value="">— Tanpa paket —</option>
          <?php foreach (Saas::PLANS as $key => $item): ?>
            <option value="<?= h($key) ?>" <?= $old['plan'] === $key ? 'selected' : '' ?>><?= h($item['label']) ?> — <?= h(masterPlanPrice((int)$item['price'])) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label for="amount">Nominal</label>
        <input id="amount" name="amount" type="number" min="0" step="1000" value="<?= (int)$old['amount'] ?>" required>
      </div>
      <div class="field">
        <label for="currency">Mata uang</label>
        <input id="currency" name="currency" value="<?= h($old['currency']) ?>" maxlength="8">
      </div>
      <div class="field">
        <label for="status">Status</label>
        <select id="status" name="status">
          <option value="paid" <?= $old['status'] === 'paid' ? 'selected' : '' ?>>Lunas</option>
          <option value="pending" <?= $old['status'] === 'pending' ? 'selected' : '' ?>>Tertunda</option>
          <option value="void" <?= $old['status'] === 'void' ? 'selected' : '' ?>>Void</option>
        </select>
      </div>
      <div class="field">
        <label for="periodStart">Periode mulai</label>
        <input id="periodStart" name="period_start" type="date" value="<?= h(substr((string)$old['period_start'], 0, 10)) ?>">
      </div>
      <div class="field">
        <label for="periodEnd">Periode akhir</label>
        <input id="periodEnd" name="period_end" type="date" value="<?= h(substr((string)$old['period_end'], 0, 10)) ?>">
      </div>
      <div class="field">
        <label for="paidAt">Tanggal bayar</label>
        <input id="paidAt" name="paid_at" type="datetime-local" value="<?= h(str_replace(' ', 'T', substr((string)$old['paid_at'], 0, 16))) ?>">
      </div>
      <div class="field">
        <label for="method">Metode</label>
        <input id="method" name="method" value="<?= h($old['method']) ?>" placeholder="Transfer bank, QRIS, tunai…">
      </div>
    </div>
    <div class="field" style="margin-bottom:0">
      <label for="notes">Catatan</label>
      <textarea id="notes" name="notes" placeholder="Opsional"><?= h($old['notes']) ?></textarea>
    </div>
  </div>

  <div class="actions-row">
    <button class="btn primary" type="submit">Simpan pembayaran</button>
    <a class="btn" href="payments.php">Batal</a>
  </div>
</form>

<?php if ($payment): ?>
  <div class="card" style="margin-top:18px;border-color:#f1b7b2">
    <h3 style="margin:0 0 8px;color:var(--danger-ink)">Hapus pembayaran</h3>
    <p class="muted" style="margin:0 0 12px">Catatan pembayaran ini akan dihapus permanen.</p>
    <form method="post" onsubmit="return confirm('Hapus pembayaran ini?');">
      <?= masterCsrfInput() ?>
      <input type="hidden" name="action" value="delete">
      <button class="btn danger small" type="submit">Hapus pembayaran</button>
    </form>
  </div>
<?php endif; ?>

<?php require __DIR__ . '/_footer.php'; ?>
