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
:root{--ink:#171a1f;--accent:#0f766e;--accent-dark:#0b5c56;--line:#e5e7eb;--bg:#f5f6f8;--muted:#6b7280}
*{box-sizing:border-box}
body{margin:0;background:var(--bg);color:var(--ink);font:15px/1.55 system-ui,-apple-system,Segoe UI,sans-serif;display:flex;align-items:center;justify-content:center;min-height:100vh;padding:20px}
.card{background:#fff;border:1px solid var(--line);border-radius:16px;padding:32px;width:100%;max-width:380px;box-shadow:0 8px 30px #00000008}
.brand{display:flex;align-items:center;gap:10px;font-weight:800;font-size:17px;margin-bottom:22px;text-decoration:none;color:var(--ink)}
.brand .dot{width:32px;height:32px;border-radius:9px;background:var(--accent);color:#fff;display:grid;place-items:center;font-size:14px}
h2{font-size:22px;margin:0 0 6px}
.sub{color:var(--muted);font-size:14px;margin-bottom:22px}
.alert{padding:12px 14px;border-radius:10px;margin-bottom:16px;background:#fff0ef;color:#b00020;font-size:14px}
.field{margin-bottom:15px}
label{display:block;font-weight:600;font-size:13px;margin-bottom:6px}
input{width:100%;padding:10px 12px;border:1px solid #cfd4db;border-radius:8px;font:inherit}
input:focus{outline:2px solid #b8ddd7;border-color:var(--accent)}
.btn{width:100%;padding:12px;border:0;border-radius:10px;background:var(--accent);color:#fff;font:inherit;font-weight:700;cursor:pointer}
.btn:hover{background:var(--accent-dark)}
.footer{margin-top:20px;text-align:center;font-size:13px;color:var(--muted)}
.footer a{color:var(--accent);font-weight:650;text-decoration:none}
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
