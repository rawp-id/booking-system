<?php
/**
 * admin/login.php — login pemilik/admin bisnis.
 */
declare(strict_types=1);

require __DIR__ . '/../config/env.php';
require_once __DIR__ . '/../src/helpers.php';
require_once __DIR__ . '/../src/Db.php';
require_once __DIR__ . '/../src/Tenant.php';
require_once __DIR__ . '/../src/Saas.php';
require_once __DIR__ . '/../src/Auth.php';
require_once __DIR__ . '/../src/Activity.php';
require_once __DIR__ . '/../src/Platform.php';

use App\{Activity, Auth, Platform, Saas};

session_start();
Saas::install();

$error = '';
if (isset($_GET['error'])) {
    $error = $_GET['error'] === 'suspended'
        ? 'Akun bisnis sedang dinonaktifkan. Hubungi dukungan.'
        : 'Bisnis untuk akun ini tidak ditemukan.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (Auth::login((string)($_POST['identifier'] ?? $_POST['username'] ?? ''), (string)($_POST['password'] ?? ''))) {
        $user = Auth::currentUser();
        if ($user) {
            Activity::log('business.login', 'Masuk dashboard bisnis', [
                'business_id' => (int)$user['business_id'],
                'target_type' => 'user',
                'target_id' => (int)$user['id'],
            ]);
        }
        header('Location: index.php');
        exit;
    }
    $error = 'Email/username atau password salah.';
}

$appName = (string)Platform::setting('saas_name', env('SAAS_NAME', 'BookingSaaS'));
$supportEmail = (string)Platform::setting('support_email', env('SAAS_SUPPORT_EMAIL', 'halo@example.com'));
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Masuk — <?= htmlspecialchars($appName) ?></title>
<style>
@font-face{font-family:"DM Sans";font-style:normal;font-weight:100 900;font-display:swap;src:url("assets/fonts/dm-sans-latin.woff2") format("woff2")}
:root{--ink:#f4f3f8;--accent:#1a76fb;--accent-dark:#2f84ff;--line:#2e2d37;--bg:#151519;--muted:#a6a4b2;--card:#232229}
*{box-sizing:border-box}
body{margin:0;background:var(--bg);color:var(--ink);font:400 14px/1.45 "DM Sans",system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;display:flex;align-items:center;justify-content:center;min-height:100vh;padding:20px}
.card{background:var(--card);border:1px solid #2e2d37;border-radius:18px;padding:32px;width:100%;max-width:390px;box-shadow:0 24px 70px #00000055}
.brand{display:flex;align-items:center;gap:10px;font-weight:700;font-size:17px;margin-bottom:22px;text-decoration:none;color:#fff;letter-spacing:-.02em}
.brand .dot{width:32px;height:32px;border-radius:10px;background:linear-gradient(135deg,#ffd45e,#ff8a3d 45%,#e83b81);color:#1b1408;display:grid;place-items:center;font-size:14px;font-weight:700}
h2{font-size:22px;font-weight:500;letter-spacing:-.02em;margin:0 0 6px}
.sub{color:var(--muted);font-size:12.5px;margin-bottom:22px}
.alert{padding:12px 14px;border-radius:12px;margin-bottom:16px;background:#e83b8114;border:1px solid #e83b8140;color:#ff9e9e;font-size:12.5px}
.field{margin-bottom:15px}
label{display:block;font-weight:600;font-size:12.5px;margin-bottom:6px;color:#e6e4ee}
input{width:100%;padding:10px 12px;border:1px solid #3b3946;border-radius:10px;font:inherit;background:#1a191f;color:var(--ink)}
input:focus{outline:none;border-color:#5a6cff;box-shadow:0 0 0 3px #5a6cff2e}
.btn{width:100%;padding:12px;border:0;border-radius:999px;background:var(--accent);color:#fff;font:inherit;font-weight:600;cursor:pointer;transition:background .15s ease}
.btn:hover{background:var(--accent-dark)}
.footer{margin-top:20px;text-align:center;font-size:12px;color:var(--muted)}
.footer a{color:#7aa7ff;font-weight:600;text-decoration:none}
</style>
</head>
<body>
<div class="card">
  <a class="brand" href="/"><span class="dot">B</span><span><?= htmlspecialchars($appName) ?></span></a>
  <h2>Masuk ke dashboard</h2>
  <p class="sub">Kelola booking, layanan, konten, dan kalender bisnis Anda.</p>
  <?php if ($error): ?><div class="alert"><?= htmlspecialchars($error) ?></div><?php endif; ?>
  <form method="post">
    <div class="field">
      <label for="identifier">Email atau username</label>
      <input id="identifier" name="identifier" autocomplete="username" required autofocus>
    </div>
    <div class="field">
      <label for="password">Password</label>
      <input id="password" name="password" type="password" autocomplete="current-password" required>
    </div>
    <button class="btn" type="submit">Masuk</button>
  </form>
  <div class="footer">
    Akun bisnis dibuat oleh admin platform. Butuh akun? <a href="mailto:<?= htmlspecialchars($supportEmail) ?>">Hubungi admin</a>.
  </div>
</div>
</body>
</html>
