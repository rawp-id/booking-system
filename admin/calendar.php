<?php
declare(strict_types=1);
require_once __DIR__ . '/_init.php';
require_once __DIR__ . '/../src/GoogleClient.php';
requireAdmin();

use App\Calendar;

$calendar = new Calendar();
$connected = $calendar->isConnected();
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!hash_equals($_SESSION['admin_csrf'], (string)($_POST['csrf'] ?? ''))) {
        $error = 'Sesi tidak valid.';
    } else {
        try {
            if ($_POST['action'] === 'connect') {
                $state = bin2hex(random_bytes(32));
                $_SESSION['oauth_state'] = $state;
                header('Location: ' . $calendar->connectUrl($state));
                exit;
            } elseif ($_POST['action'] === 'disconnect') {
                $calendar->disconnect();
                $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));
                header('Location: calendar.php');
                exit;
            }
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }
    }
}

// OAuth callback dari Google
if (isset($_GET['code'])) {
    $state = (string)($_GET['state'] ?? '');
    if (!hash_equals($_SESSION['oauth_state'] ?? '', $state)) {
        $error = 'OAuth state tidak valid. Silakan coba hubungkan ulang.';
    } else {
        try {
            unset($_SESSION['oauth_state']);
            $code = (string)($_GET['code'] ?? '');
            if ($code === '') {
                throw new RuntimeException('Kode otorisasi tidak diterima dari Google.');
            }
            $token = $calendar->exchangeCode($code);
            $calendar->saveToken($token);
            header('Location: calendar.php?connected=1');
            exit;
        } catch (Throwable $e) {
            $error = 'Gagal menyimpan token: ' . $e->getMessage();
        }
    }
}
if (isset($_GET['error'])) {
    $error = 'Google OAuth dibatalkan: ' . h((string)$_GET['error']);
}
if (isset($_GET['connected'])) {
    $message = 'Google Calendar berhasil terhubung.';
}

require __DIR__ . '/_header.php';
?>
<div class="page-head">
  <div class="page-head__main">
    <h2>Integrasi Google</h2>
    <p class="sub">Hubungkan Google Calendar untuk sinkronisasi ketersediaan, undangan email, dan link Google Meet otomatis.</p>
  </div>
</div>

<?php if ($error): ?>
  <div class="alert err" role="alert">
    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><circle cx="12" cy="12" r="9"></circle><path d="M12 8v5"></path><path d="M12 16h.01"></path></svg>
    <span><?= h($error) ?></span>
  </div>
<?php endif; ?>
<?php if ($message): ?>
  <div class="alert ok" role="status">
    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M20 6 9 17l-5-5"></path></svg>
    <span><?= h($message) ?></span>
  </div>
<?php endif; ?>

<section class="panel">
  <div class="panel__head">
    <h3>Google Calendar</h3>
    <span class="spacer"></span>
    <span class="badge <?= $connected ? 'confirmed' : 'cancelled' ?>"><?= $connected ? 'Terhubung' : 'Belum terhubung' ?></span>
  </div>
  <div class="panel__body">
    <?php if ($connected): ?>
      <p class="muted" style="margin:0 0 14px">Akun Google Calendar sudah terhubung. Booking baru akan otomatis dibuatkan event dan undangan.</p>
      <form method="post" data-confirm="Putuskan koneksi Google Calendar? Booking baru tidak akan disinkronkan sampai Anda menghubungkan ulang." data-confirm-label="Ya, putuskan">
        <?= adminCsrfInput() ?>
        <input type="hidden" name="action" value="disconnect">
        <button class="btn danger" type="submit">Putuskan koneksi</button>
      </form>
    <?php else: ?>
      <p class="muted" style="margin:0 0 14px">Hubungkan akun Google Calendar bisnis ini agar ketersediaan dan booking tersinkron otomatis.</p>
      <form method="post">
        <?= adminCsrfInput() ?>
        <input type="hidden" name="action" value="connect">
        <button class="btn primary" type="submit">Hubungkan Google Calendar</button>
      </form>
      <p class="field__hint">Setelah klik, Anda akan diarahkan ke Google untuk memberikan izin akses kalender.</p>
    <?php endif; ?>
  </div>
</section>

<section class="panel">
  <div class="panel__head">
    <h3>Redirect URI OAuth</h3>
  </div>
  <div class="panel__body">
    <p class="muted" style="margin:0 0 12px">Daftarkan URL berikut di Google Cloud Console pada OAuth Client yang sama.</p>
    <dl class="detail-list">
      <dt>Login pelanggan (universal)</dt>
      <dd><code><?= h(App\GoogleClient::redirectUri()) ?></code></dd>
      <dt>Hubungkan kalender admin</dt>
      <dd><code><?= h((string)env('GOOGLE_REDIRECT_URI', '')) ?></code></dd>
    </dl>
  </div>
</section>

<section class="panel">
  <div class="panel__head">
    <h3>Pengaturan kalender</h3>
  </div>
  <div class="panel__body">
    <dl class="detail-list">
      <dt>ID kalender</dt>
      <dd><code><?= h(App\Tenant::setting('google_calendar_id', env('GOOGLE_CALENDAR_ID', 'primary'))) ?></code></dd>
      <dt>Token</dt>
      <dd><code><?= h($calendar->tokenPath()) ?></code></dd>
    </dl>
    <p class="muted" style="margin:14px 0 0">Setiap bisnis menghubungkan akun Google Calendar-nya sendiri. Token tidak dibagikan antar bisnis.</p>
  </div>
</section>

<?php require __DIR__ . '/_footer.php'; ?>
