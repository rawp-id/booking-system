<?php
/**
 * public/login.php — login pemilik bisnis dari domain utama.
 */
declare(strict_types=1);

use App\{Activity, Auth, Platform};

require_once __DIR__ . '/../src/Platform.php';
require_once __DIR__ . '/../src/Activity.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
$supportEmail = Platform::setting('support_email', env('SAAS_SUPPORT_EMAIL', 'halo@example.com'));
if (empty($_SESSION['login_csrf'])) {
    $_SESSION['login_csrf'] = bin2hex(random_bytes(32));
}

$error = '';
$identifier = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $identifier = trim((string)($_POST['identifier'] ?? ''));
    if (!hash_equals((string)($_SESSION['login_csrf'] ?? ''), (string)($_POST['csrf'] ?? ''))) {
        $error = 'Sesi tidak valid. Muat ulang halaman.';
    } elseif (Auth::login($identifier, (string)($_POST['password'] ?? ''))) {
        $user = Auth::currentUser();
        if ($user) {
            Activity::log('business.login', 'Masuk dashboard bisnis', [
                'business_id' => (int)$user['business_id'],
                'target_type' => 'user',
                'target_id' => (int)$user['id'],
            ]);
        }
        $_SESSION['login_csrf'] = bin2hex(random_bytes(32));
        header('Location: /admin/');
        exit;
    } else {
        $error = 'Email/username atau password salah.';
    }
}

$appName = Platform::setting('saas_name', env('SAAS_NAME', 'BookingSaaS'));
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Masuk — <?= htmlspecialchars($appName) ?></title>
<style>
:root{--ink:#0f172a;--muted:#64748b;--line:#e2e8f0;--bg:#f8fafc;--accent:#0f766e;--accent-dark:#0b5c56}
*{box-sizing:border-box}
body{margin:0;background:var(--bg);color:var(--ink);font:15px/1.55 system-ui,-apple-system,Segoe UI,Roboto,sans-serif;display:flex;align-items:center;justify-content:center;min-height:100vh;padding:20px}
.card{width:100%;max-width:380px;background:#fff;border:1px solid var(--line);border-radius:16px;padding:32px;box-shadow:0 10px 40px #0f172a0a}
.brand{display:flex;align-items:center;gap:10px;text-decoration:none;color:var(--ink);font-weight:800;font-size:17px;margin-bottom:22px}
.brand .dot{width:32px;height:32px;border-radius:9px;background:var(--accent);color:#fff;display:grid;place-items:center;font-size:14px}
h2{font-size:22px;letter-spacing:-.02em;margin:0 0 6px}
.sub{color:var(--muted);font-size:14px;margin:0 0 22px}
.alert{padding:12px 14px;border-radius:10px;margin-bottom:16px;background:#fff0ef;color:#b00020;font-size:13.5px}
.field{margin-bottom:15px}
label{display:block;font-weight:650;font-size:12.5px;margin-bottom:5px}
input{width:100%;padding:10px 12px;border:1px solid #cfd4db;border-radius:9px;font:inherit}
input:focus{outline:2px solid #b8ddd7;border-color:var(--accent)}
.btn{width:100%;padding:12px;border:0;border-radius:10px;background:var(--accent);color:#fff;font:inherit;font-weight:750;cursor:pointer}
.btn:hover{background:var(--accent-dark)}
.footer{margin-top:18px;text-align:center;font-size:13px;color:var(--muted)}
.footer a{color:var(--accent);font-weight:650;text-decoration:none}
</style>
</head>
<body>
<div class="card">
  <a class="brand" href="/"><span class="dot">B</span><span><?= htmlspecialchars($appName) ?></span></a>
  <h2>Masuk</h2>
  <p class="sub">Akses dashboard bisnis Anda.</p>
  <?php if ($error): ?><div class="alert"><?= htmlspecialchars($error) ?></div><?php endif; ?>
  <form method="post">
    <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['login_csrf']) ?>">
    <div class="field">
      <label for="identifier">Email atau username</label>
      <input id="identifier" name="identifier" value="<?= htmlspecialchars($identifier) ?>" autocomplete="username" required autofocus>
    </div>
    <div class="field">
      <label for="password">Password</label>
      <input id="password" name="password" type="password" autocomplete="current-password" required>
    </div>
    <button class="btn" type="submit">Masuk</button>
  </form>
  <div class="footer">Akun bisnis dibuat oleh admin platform. Butuh akun? <a href="mailto:<?= htmlspecialchars($supportEmail) ?>">Hubungi admin</a>.</div>
</div>
</body>
</html>
