<?php
/**
 * master/login.php — login admin platform (master).
 */
declare(strict_types=1);

require_once __DIR__ . '/_init.php';

use App\PlatformAuth;

if (PlatformAuth::isLoggedIn()) {
    header('Location: index.php');
    exit;
}

$error = '';
$identifier = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $identifier = trim((string)($_POST['identifier'] ?? ''));
    if (!masterCsrfValid()) {
        $error = 'Sesi tidak valid. Muat ulang halaman.';
    } elseif (PlatformAuth::login($identifier, (string)($_POST['password'] ?? ''))) {
        $_SESSION['platform_csrf'] = bin2hex(random_bytes(32));
        header('Location: index.php');
        exit;
    } else {
        $error = 'Email/username atau password master salah.';
    }
}

$appName = (string)env('SAAS_NAME', 'BookingSaaS');
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Master login — <?= htmlspecialchars($appName) ?></title>
<style>
:root{--ink:#12141a;--muted:#6b7280;--line:#e5e7eb;--bg:#f4f5f8;--accent:#4338ca;--accent-dark:#312e81;--soft:#eef0ff}
*{box-sizing:border-box}
body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:20px;background:radial-gradient(circle at 20% 10%,#232a55 0,#0f1222 45%,#0b0d18 100%);color:var(--ink);font:15px/1.55 system-ui,-apple-system,Segoe UI,Roboto,sans-serif}
.card{width:100%;max-width:390px;background:#fff;border:1px solid var(--line);border-radius:16px;padding:32px;box-shadow:0 24px 80px #0007}
.brand{display:flex;align-items:center;gap:10px;text-decoration:none;color:var(--ink);font-weight:800;font-size:17px;margin-bottom:22px}
.brand .dot{width:34px;height:34px;border-radius:10px;background:var(--accent);color:#fff;display:grid;place-items:center;font-size:13px;font-weight:800}
h2{font-size:22px;letter-spacing:-.02em;margin:0 0 6px}
.sub{color:var(--muted);font-size:14px;margin:0 0 22px}
.alert{padding:12px 14px;border-radius:10px;margin-bottom:16px;background:#fff0ef;color:#b00020;font-size:13.5px}
.field{margin-bottom:15px}
label{display:block;font-weight:650;font-size:12.5px;margin-bottom:5px}
input{width:100%;padding:10px 12px;border:1px solid #cfd4db;border-radius:9px;font:inherit}
input:focus{outline:2px solid #c7c9ff;border-color:var(--accent)}
.btn{width:100%;padding:12px;border:0;border-radius:10px;background:var(--accent);color:#fff;font:inherit;font-weight:750;cursor:pointer}
.btn:hover{background:var(--accent-dark)}
.footer{margin-top:18px;text-align:center;font-size:13px;color:var(--muted)}
.footer a{color:var(--accent);font-weight:650;text-decoration:none}
</style>
</head>
<body>
<div class="card">
  <a class="brand" href="../"><span class="dot">M</span><span><?= htmlspecialchars($appName) ?></span></a>
  <h2>Master panel</h2>
  <p class="sub">Kelola seluruh bisnis, pengguna, dan langganan platform.</p>
  <?php if ($error): ?><div class="alert"><?= htmlspecialchars($error) ?></div><?php endif; ?>
  <form method="post">
    <?= masterCsrfInput() ?>
    <div class="field">
      <label for="identifier">Email atau username master</label>
      <input id="identifier" name="identifier" value="<?= htmlspecialchars($identifier) ?>" autocomplete="username" required autofocus>
    </div>
    <div class="field">
      <label for="password">Password</label>
      <input id="password" name="password" type="password" autocomplete="current-password" required>
    </div>
    <button class="btn" type="submit">Masuk sebagai master</button>
  </form>
  <div class="footer">Kembali ke <a href="../">situs SaaS</a></div>
</div>
</body>
</html>
