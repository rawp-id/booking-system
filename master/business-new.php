<?php
/**
 * master/business-new.php — tambah bisnis dari panel master.
 */
declare(strict_types=1);

require_once __DIR__ . '/_init.php';

use App\Activity;
use App\Platform;
use App\Saas;

$master = requireMaster();
$error = '';
$old = [
    'business_name' => '',
    'owner_name' => '',
    'email' => '',
    'phone' => '',
    'slug' => '',
    'plan' => 'trial',
    'status' => 'active',
    'trial_ends_at' => date('Y-m-d', strtotime('+' . max(1, (int)env('SAAS_TRIAL_DAYS', 14)) . ' days')),
    'password' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (array_keys($old) as $key) {
        $old[$key] = trim((string)($_POST[$key] ?? ''));
    }
    // Password tidak di-trim agar karakter spasi yang disengaja tetap utuh.
    $old['password'] = (string)($_POST['password'] ?? '');
    if (!masterCsrfValid()) {
        $error = 'Sesi tidak valid. Muat ulang halaman.';
    } else {
        try {
            if (($old['business_name'] ?? '') === '') {
                throw new RuntimeException('Nama bisnis wajib diisi.');
            }
            $result = Platform::createBusiness($old);
            Activity::log('business.create', 'Membuat bisnis ' . $old['business_name'] . ' (' . $old['email'] . ')', [
                'business_id' => (int)$result['business']['id'],
                'target_type' => 'business',
                'target_id' => (int)$result['business']['id'],
            ]);
            $_SESSION['platform_csrf'] = bin2hex(random_bytes(32));
            header('Location: business-edit.php?id=' . (int)$result['business']['id'] . '&created=1');
            exit;
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }
    }
}

require __DIR__ . '/_header.php';
?>
<div class="page-title-row">
  <div>
    <h1>Tambah bisnis</h1>
    <p class="sub">Buat tenant baru lengkap dengan akun pemilik, layanan awal, dan halaman contoh.</p>
  </div>
  <div class="actions-row">
    <a class="btn" href="businesses.php">← Kembali</a>
  </div>
</div>

<?php if ($error): ?><div class="alert err"><?= h($error) ?></div><?php endif; ?>

<form method="post">
  <?= masterCsrfInput() ?>
  <div class="card">
    <h3 style="margin:0 0 14px">Identitas bisnis</h3>
    <div class="form-grid">
      <div class="field">
        <label for="businessName">Nama bisnis</label>
        <input id="businessName" name="business_name" value="<?= h($old['business_name']) ?>" required maxlength="80">
      </div>
      <div class="field">
        <label for="slug">Slug URL</label>
        <input id="slug" name="slug" value="<?= h($old['slug']) ?>" placeholder="otomatis dari nama" maxlength="60">
        <div class="help">Situs akan tersedia di <code>/b/&lt;slug&gt;</code>.</div>
      </div>
      <div class="field">
        <label for="phone">Telepon bisnis</label>
        <input id="phone" name="phone" value="<?= h($old['phone']) ?>" maxlength="30">
      </div>
    </div>
  </div>

  <div class="card">
    <h3 style="margin:0 0 14px">Akun pemilik</h3>
    <div class="form-grid">
      <div class="field">
        <label for="ownerName">Nama pemilik</label>
        <input id="ownerName" name="owner_name" value="<?= h($old['owner_name']) ?>" required maxlength="80">
      </div>
      <div class="field">
        <label for="email">Email login</label>
        <input id="email" name="email" type="email" value="<?= h($old['email']) ?>" required>
      </div>
      <div class="field">
        <label for="password">Password awal</label>
        <input id="password" name="password" type="password" minlength="8" required autocomplete="new-password">
        <div class="help">Minimal 8 karakter. Sampaikan ke pemilik untuk login pertama.</div>
      </div>
    </div>
  </div>

  <div class="card">
    <h3 style="margin:0 0 14px">Langganan</h3>
    <div class="form-grid">
      <div class="field">
        <label for="plan">Paket</label>
        <select id="plan" name="plan">
          <?php foreach (Saas::PLANS as $key => $item): ?>
            <option value="<?= h($key) ?>" <?= $old['plan'] === $key ? 'selected' : '' ?>><?= h($item['label']) ?> — <?= h(masterPlanPrice((int)$item['price'])) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label for="status">Status</label>
        <select id="status" name="status">
          <option value="active" <?= $old['status'] === 'active' ? 'selected' : '' ?>>Aktif</option>
          <option value="suspended" <?= $old['status'] === 'suspended' ? 'selected' : '' ?>>Suspended</option>
        </select>
      </div>
      <div class="field">
        <label for="trial">Berakhir trial</label>
        <input id="trial" name="trial_ends_at" type="date" value="<?= h($old['trial_ends_at']) ?>">
        <div class="help">Dipakai jika paket Trial.</div>
      </div>
    </div>
  </div>

  <div class="actions-row">
    <button class="btn primary" type="submit">Buat bisnis</button>
    <a class="btn" href="businesses.php">Batal</a>
  </div>
</form>

<?php require __DIR__ . '/_footer.php'; ?>
