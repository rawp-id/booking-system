<?php
/**
 * master/settings.php — pengaturan platform SaaS.
 */
declare(strict_types=1);

require_once __DIR__ . '/_init.php';

use App\{Activity, Db, Platform};

$master = requireMaster();
$error = '';
$notice = isset($_GET['saved']) ? 'Pengaturan platform disimpan.' : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!masterCsrfValid()) {
        $error = 'Sesi tidak valid. Muat ulang halaman.';
    } else {
        try {
            Platform::saveSettings($_POST);
            Activity::log('settings.update', 'Memperbarui pengaturan platform');
            $_SESSION['platform_csrf'] = bin2hex(random_bytes(32));
            header('Location: settings.php?saved=1');
            exit;
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }
    }
}

$settings = Platform::settings();
$stats = Platform::stats();
$dbPath = (string)env('DB_DATABASE', APP_ROOT . '/database/bookings.sqlite');
$schemaVersion = (string)(Db::find("SELECT value FROM app_meta WHERE key = 'schema_version'")['value'] ?? '—');

require __DIR__ . '/_header.php';
?>
<div class="page-title-row">
  <div>
    <h1>Pengaturan platform</h1>
    <p class="sub">Identitas SaaS, pendaftaran, dan masa trial. Perubahan langsung dipakai landing page dan pendaftaran.</p>
  </div>
</div>

<?php if ($notice): ?><div class="alert ok"><?= h($notice) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert err"><?= h($error) ?></div><?php endif; ?>

<div class="split">
  <form method="post">
    <?= masterCsrfInput() ?>
    <div class="card">
      <h3 style="margin:0 0 14px">Identitas SaaS</h3>
      <div class="form-grid">
        <div class="field">
          <label for="saasName">Nama SaaS</label>
          <input id="saasName" name="saas_name" value="<?= h($settings['saas_name']) ?>" required maxlength="80">
        </div>
        <div class="field">
          <label for="supportEmail">Email dukungan</label>
          <input id="supportEmail" name="support_email" type="email" value="<?= h($settings['support_email']) ?>">
        </div>
        <div class="field">
          <label for="trialDays">Masa trial (hari)</label>
          <input id="trialDays" name="trial_days" type="number" min="1" max="365" value="<?= (int)$settings['trial_days'] ?>">
          <div class="help">Dipakai saat bisnis baru mendaftar.</div>
        </div>
      </div>
      <div class="field" style="margin-bottom:0">
        <label for="saasTagline">Tagline</label>
        <textarea id="saasTagline" name="saas_tagline" maxlength="200"><?= h($settings['saas_tagline']) ?></textarea>
      </div>
    </div>

    <div class="card">
      <h3 style="margin:0 0 10px">Pendaftaran</h3>
      <label style="display:flex;align-items:center;gap:8px;font-weight:600">
        <input type="checkbox" name="registration_enabled" value="1" style="width:auto" <?= $settings['registration_enabled'] === '1' ? 'checked' : '' ?>>
        Buka pendaftaran bisnis baru di /signup
      </label>
      <p class="help" style="margin-top:8px">Jika dimatikan, halaman pendaftaran menampilkan pesan bahwa pendaftaran sedang ditutup. Login pemilik tetap berjalan.</p>
    </div>

    <div class="actions-row">
      <button class="btn primary" type="submit">Simpan pengaturan</button>
    </div>
  </form>

  <div>
    <div class="card">
      <h3 style="margin:0 0 12px">Ringkasan instalasi</h3>
      <dl class="kv" style="margin:0">
        <dt>Versi skema</dt><dd><?= h($schemaVersion) ?></dd>
        <dt>PHP</dt><dd><?= h(PHP_VERSION) ?></dd>
        <dt>Basis data</dt><dd style="font-size:12px"><?= h($dbPath) ?></dd>
        <dt>Bisnis</dt><dd><?= (int)$stats['businesses'] ?></dd>
        <dt>Pengguna</dt><dd><?= (int)$stats['users'] ?></dd>
        <dt>Admin platform</dt><dd><?= \App\PlatformAuth::count() ?></dd>
        <dt>Booking</dt><dd><?= (int)$stats['bookings'] ?></dd>
      </dl>
    </div>

    <div class="card" style="margin-bottom:0">
      <h3 style="margin:0 0 10px">Catatan</h3>
      <p class="muted" style="margin:0 0 8px">Nama, tagline, dan email dukungan dipakai landing page publik. Nilai dari <code>.env</code> hanya menjadi default awal.</p>
      <p class="muted" style="margin:0">Untuk mengganti password master, buka menu <a href="admins.php">Admin Platform</a>.</p>
    </div>
  </div>
</div>

<?php require __DIR__ . '/_footer.php'; ?>
