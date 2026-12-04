<?php
/**
 * public/signup.php — pendaftaran bisnis baru (SaaS onboarding).
 */
declare(strict_types=1);

require_once __DIR__ . '/../src/Activity.php';
require_once __DIR__ . '/../src/Platform.php';

use App\{Activity, Auth, Platform, Saas};

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$registrationOpen = Platform::registrationEnabled();
if (!$registrationOpen) {
    $appName = (string)Platform::setting('saas_name', env('SAAS_NAME', 'BookingSaaS'));
    http_response_code(403);
    ?>
<!doctype html>
<html lang="id">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Pendaftaran ditutup — <?= htmlspecialchars($appName) ?></title>
<style>body{margin:0;min-height:100vh;display:grid;place-items:center;background:#f8fafc;color:#0f172a;font:15px/1.6 system-ui,sans-serif;padding:24px}.card{max-width:460px;background:#fff;border:1px solid #e2e8f0;border-radius:16px;padding:32px;text-align:center;box-shadow:0 20px 60px -30px #0f172a40}h1{font-size:24px;margin:0 0 10px}p{color:#64748b;margin:0 0 20px}.btn{display:inline-block;padding:10px 18px;border-radius:10px;background:#0f766e;color:#fff;text-decoration:none;font-weight:700}</style>
</head>
<body><div class="card"><h1>Pendaftaran sedang ditutup</h1><p>Pendaftaran bisnis baru belum dibuka. Silakan kembali lagi nanti atau masuk jika sudah punya akun.</p><a class="btn" href="/login">Masuk</a></div></body>
</html>
    <?php
    exit;
}

if (empty($_SESSION['signup_csrf'])) {
    $_SESSION['signup_csrf'] = bin2hex(random_bytes(32));
}

$error = '';
$old = [
    'business_name' => '',
    'owner_name' => '',
    'email' => '',
    'phone' => '',
    'slug' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($old as $key => $_) {
        $old[$key] = trim((string)($_POST[$key] ?? ''));
    }
    if (!hash_equals((string)($_SESSION['signup_csrf'] ?? ''), (string)($_POST['csrf'] ?? ''))) {
        $error = 'Sesi tidak valid. Muat ulang halaman lalu coba lagi.';
    } else {
        try {
            $result = Saas::register($_POST);
            if (!empty($result['user'])) {
                Auth::loginUser($result['user']);
            }
            if (!empty($result['business'])) {
                Activity::log('business.signup', 'Pendaftaran bisnis baru ' . $result['business']['name'], [
                    'business_id' => (int)$result['business']['id'],
                    'target_type' => 'business',
                    'target_id' => (int)$result['business']['id'],
                ]);
            }
            $_SESSION['signup_csrf'] = bin2hex(random_bytes(32));
            header('Location: /admin/?welcome=1');
            exit;
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }
    }
}

$appName = (string)env('SAAS_NAME', 'BookingSaaS');
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Daftar bisnis — <?= htmlspecialchars($appName) ?></title>
<style>
:root{--ink:#0f172a;--muted:#64748b;--line:#e2e8f0;--bg:#f8fafc;--accent:#0f766e;--accent-dark:#0b5c56;--soft:#e6f4f1}
*{box-sizing:border-box}
body{margin:0;background:var(--bg);color:var(--ink);font:15px/1.55 system-ui,-apple-system,Segoe UI,Roboto,sans-serif}
.shell{display:grid;grid-template-columns:1fr 1fr;min-height:100vh}
.side{background:linear-gradient(160deg,#0b1210,#123b35);color:#fff;padding:48px;display:flex;flex-direction:column;justify-content:space-between}
.brand{display:flex;align-items:center;gap:10px;text-decoration:none;color:#fff;font-weight:800;font-size:18px}
.brand .dot{width:34px;height:34px;border-radius:9px;background:var(--accent);display:grid;place-items:center;font-size:14px}
.side h1{font-size:clamp(1.8rem,3vw,2.6rem);line-height:1.08;letter-spacing:-.035em;margin:32px 0 14px}
.side p{color:#a9b8b3;max-width:46ch;margin:0}
.side ul{list-style:none;padding:0;margin:26px 0 0;display:grid;gap:12px}
.side li{display:flex;gap:10px;align-items:flex-start;color:#d6e0dd;font-size:14px}
.side li b{color:#fff;font-weight:650}
.tick{width:20px;height:20px;border-radius:50%;background:#ffffff1a;display:grid;place-items:center;font-size:11px;flex:0 0 20px;margin-top:1px}
.main{display:flex;align-items:center;justify-content:center;padding:40px 24px}
.card{width:100%;max-width:440px}
h2{font-size:26px;letter-spacing:-.03em;margin:0 0 6px}
.sub{color:var(--muted);margin:0 0 24px}
.alert{padding:12px 14px;border-radius:10px;margin-bottom:16px;background:#fff0ef;color:#b00020;font-size:13.5px}
.row{display:grid;grid-template-columns:1fr 1fr;gap:12px}
.field{margin-bottom:14px}
label{display:block;font-size:12.5px;font-weight:650;margin-bottom:5px}
input{width:100%;padding:10px 12px;border:1px solid #cfd4db;border-radius:9px;font:inherit;background:#fff}
input:focus{outline:2px solid #b8ddd7;border-color:var(--accent)}
.help{color:var(--muted);font-size:11.5px;margin-top:4px}
.btn{width:100%;padding:12px;border:0;border-radius:10px;background:var(--accent);color:#fff;font:inherit;font-weight:750;cursor:pointer;margin-top:6px}
.btn:hover{background:var(--accent-dark)}
.footer{margin-top:18px;text-align:center;font-size:13px;color:var(--muted)}
.footer a{color:var(--accent);font-weight:650;text-decoration:none}
@media(max-width:860px){.shell{grid-template-columns:1fr}.side{display:none}.main{padding:28px 18px}.row{grid-template-columns:1fr}}
</style>
</head>
<body>
<div class="shell">
  <aside class="side">
    <div>
      <a class="brand" href="/"><span class="dot">B</span><span><?= htmlspecialchars($appName) ?></span></a>
      <h1>Bisnis Anda<br>online dalam 2 menit.</h1>
      <p>Daftarkan bisnis, pilih layanan, dan bagikan halaman booking Anda hari ini.</p>
      <ul>
        <li><span class="tick">✓</span><span><b>Halaman booking sendiri.</b> Alamat unik untuk bisnis Anda.</span></li>
        <li><span class="tick">✓</span><span><b>Google Calendar.</b> Slot bentrok terdeteksi otomatis.</span></li>
        <li><span class="tick">✓</span><span><b>CMS lengkap.</b> Halaman, blog, media, dan SEO.</span></li>
        <li><span class="tick">✓</span><span><b>Gratis 14 hari.</b> Tanpa kartu kredit.</span></li>
      </ul>
    </div>
    <p style="font-size:12px;color:#7f918b">© <?= date('Y') ?> <?= htmlspecialchars($appName) ?></p>
  </aside>

  <main class="main">
    <div class="card">
      <h2>Daftarkan bisnis Anda</h2>
      <p class="sub">Sudah punya akun? <a href="/login" style="color:var(--accent);font-weight:650;text-decoration:none">Masuk di sini</a>.</p>
      <?php if ($error): ?><div class="alert"><?= htmlspecialchars($error) ?></div><?php endif; ?>
      <form method="post" novalidate>
        <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['signup_csrf']) ?>">
        <div class="field">
          <label for="businessName">Nama bisnis</label>
          <input id="businessName" name="business_name" value="<?= htmlspecialchars($old['business_name']) ?>" placeholder="Contoh: Nadia Studio" required>
        </div>
        <div class="field">
          <label for="slug">Alamat situs (opsional)</label>
          <input id="slug" name="slug" value="<?= htmlspecialchars($old['slug']) ?>" placeholder="nadia-studio">
          <div class="help">Akan menjadi <code>/b/nadia-studio</code>. Kosongkan untuk otomatis.</div>
        </div>
        <div class="row">
          <div class="field">
            <label for="ownerName">Nama Anda</label>
            <input id="ownerName" name="owner_name" value="<?= htmlspecialchars($old['owner_name']) ?>" required>
          </div>
          <div class="field">
            <label for="phone">WhatsApp</label>
            <input id="phone" name="phone" value="<?= htmlspecialchars($old['phone']) ?>" placeholder="08xxxxxxxxxx">
          </div>
        </div>
        <div class="field">
          <label for="email">Email</label>
          <input id="email" name="email" type="email" value="<?= htmlspecialchars($old['email']) ?>" placeholder="nama@bisnis.com" required>
        </div>
        <div class="field">
          <label for="password">Password</label>
          <input id="password" name="password" type="password" minlength="8" required>
          <div class="help">Minimal 8 karakter.</div>
        </div>
        <button class="btn" type="submit">Buat akun bisnis</button>
      </form>
      <div class="footer">Dengan mendaftar, Anda menyetujui ketentuan layanan.</div>
    </div>
  </main>
</div>
</body>
</html>
