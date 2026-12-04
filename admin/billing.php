<?php
/**
 * admin/billing.php — paket langganan & penggunaan kuota.
 */
declare(strict_types=1);

require_once __DIR__ . '/_init.php';
requireAdmin();

use App\{Booking, Db, Saas, Tenant};

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['plan'])) {
    if (!adminCsrfValid()) {
        $error = 'Sesi tidak valid.';
    } else {
        try {
            requireOwner();
            $plan = (string)$_POST['plan'];
            if (!isset(Saas::PLANS[$plan])) {
                throw new RuntimeException('Paket tidak dikenal.');
            }
            Saas::updateBusiness(Tenant::id(), ['plan' => $plan]);
            $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));
            header('Location: billing.php?saved=1');
            exit;
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }
    }
}

if (isset($_GET['saved'])) {
    $message = 'Paket langganan diperbarui.';
}

$business = Tenant::require();
$planKey = (string)($business['plan'] ?? 'trial');
$plan = Saas::plan($planKey);
$stats = Saas::stats((int)$business['id']);
$monthStart = date('Y-m-01 00:00:00');
$monthBookings = Db::count('SELECT COUNT(*) FROM bookings WHERE business_id = :bid AND created_at >= :start', [':bid' => (int)$business['id'], ':start' => $monthStart]);
$limit = (int)$plan['booking_limit'];
$usage = $limit > 0 ? min(100, (int)round($monthBookings / $limit * 100)) : 0;

require __DIR__ . '/_header.php';
?>
<div class="page-title-row">
  <div>
    <h2>Langganan &amp; kuota</h2>
    <p class="sub">Kelola paket, pantau pemakaian, dan lihat status trial bisnis Anda.</p>
  </div>
</div>

<?php if ($message): ?><div class="alert ok"><?= h($message) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert err"><?= h($error) ?></div><?php endif; ?>

<div class="grid">
  <div class="stat"><div class="v"><?= h($plan['label']) ?></div><div class="l">Paket aktif</div></div>
  <div class="stat"><div class="v"><?= (int)$monthBookings ?></div><div class="l">Booking bulan ini<?= $limit > 0 ? ' / ' . (int)$limit : '' ?></div></div>
  <div class="stat"><div class="v"><?= (int)$stats['services'] ?></div><div class="l">Layanan aktif</div></div>
  <div class="stat"><div class="v"><?= $planKey === 'trial' ? max(0, Saas::trialDaysLeft($business)) : '∞' ?></div><div class="l"><?= $planKey === 'trial' ? 'Hari trial tersisa' : 'Akses paket' ?></div></div>
</div>

<?php if ($limit > 0): ?>
  <div class="card">
    <div class="toolbar" style="margin-bottom:8px">
      <h3 style="margin:0">Pemakaian booking bulan ini</h3>
      <div class="spacer"></div>
      <span class="muted"><?= (int)$monthBookings ?> dari <?= (int)$limit ?></span>
    </div>
    <div style="height:12px;background:#eef0f2;border-radius:999px;overflow:hidden">
      <div style="height:100%;width:<?= (int)$usage ?>%;background:var(--accent);border-radius:999px"></div>
    </div>
    <p class="help" style="margin-top:8px">Kuota dihitung dari booking yang dibuat sejak awal bulan berjalan.</p>
  </div>
<?php endif; ?>

<div class="card">
  <h3 style="margin:0 0 6px">Paket tersedia</h3>
  <p class="muted" style="margin:0 0 16px">Pilih paket yang sesuai. Pembayaran otomatis bisa dihubungkan ke gateway pilihan Anda.</p>
  <div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(220px,1fr))">
    <?php foreach (Saas::PLANS as $key => $item): ?>
      <div class="stat" style="display:flex;flex-direction:column;gap:8px;<?= $key === $planKey ? 'outline:2px solid var(--accent)' : '' ?>">
        <div style="display:flex;align-items:center;gap:8px">
          <strong style="font-size:15px"><?= h($item['label']) ?></strong>
          <?php if ($key === $planKey): ?><span class="badge published">Aktif</span><?php endif; ?>
        </div>
        <div style="font-size:22px;font-weight:750;letter-spacing:-.02em">
          <?= (int)$item['price'] === 0 ? 'Gratis' : 'Rp ' . number_format((int)$item['price'], 0, ',', '.') ?>
          <?php if ((int)$item['price'] > 0): ?><span class="muted" style="font-size:12px;font-weight:500">/bulan</span><?php endif; ?>
        </div>
        <div class="muted" style="font-size:12.5px"><?= h($item['tagline']) ?></div>
        <ul style="margin:4px 0 10px;padding-left:18px;color:var(--muted);font-size:12.5px;display:grid;gap:4px">
          <?php foreach ($item['features'] as $feature): ?><li><?= h($feature) ?></li><?php endforeach; ?>
        </ul>
        <form method="post" style="margin-top:auto">
          <?= adminCsrfInput() ?>
          <input type="hidden" name="plan" value="<?= h($key) ?>">
          <button class="btn <?= $key === $planKey ? '' : 'primary' ?> small" type="submit" <?= $key === $planKey ? 'disabled' : '' ?>>
            <?= $key === $planKey ? 'Paket aktif' : 'Pilih ' . h($item['label']) ?>
          </button>
        </form>
      </div>
    <?php endforeach; ?>
  </div>
</div>

<div class="card">
  <h3 style="margin:0 0 8px">Butuh bantuan?</h3>
  <p class="muted" style="margin:0">Untuk pembayaran manual, invoice, atau penambahan kuota, hubungi tim kami di <a href="mailto:<?= h(env('SAAS_SUPPORT_EMAIL', 'halo@example.com')) ?>"><?= h(env('SAAS_SUPPORT_EMAIL', 'halo@example.com')) ?></a>.</p>
</div>

<?php require __DIR__ . '/_footer.php'; ?>
