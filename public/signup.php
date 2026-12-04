<?php
/**
 * public/signup.php — pendaftaran mandiri ditutup.
 *
 * Akun bisnis baru dibuat oleh admin platform lewat /master/business-new.php.
 * Halaman ini hanya memberi informasi agar pengunjung tidak menemui 404.
 */
declare(strict_types=1);

require_once __DIR__ . '/../config/env.php';
require_once __DIR__ . '/../src/helpers.php';
require_once __DIR__ . '/../src/Db.php';
require_once __DIR__ . '/../src/Tenant.php';
require_once __DIR__ . '/../src/Saas.php';
require_once __DIR__ . '/../src/Platform.php';

use App\Platform;

$appName = (string)Platform::setting('saas_name', env('SAAS_NAME', 'BookingSaaS'));
$supportEmail = (string)Platform::setting('support_email', env('SAAS_SUPPORT_EMAIL', 'halo@example.com'));

http_response_code(403);
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Pendaftaran oleh admin — <?= htmlspecialchars($appName) ?></title>
<style>
*{box-sizing:border-box}
body{margin:0;min-height:100vh;display:grid;place-items:center;background:#f8fafc;color:#0f172a;font:15px/1.6 system-ui,-apple-system,Segoe UI,sans-serif;padding:24px}
.card{max-width:480px;width:100%;background:#fff;border:1px solid #e2e8f0;border-radius:16px;padding:32px;text-align:center;box-shadow:0 20px 60px -30px #0f172a40}
.brand{width:40px;height:40px;border-radius:11px;background:#0f766e;color:#fff;display:grid;place-items:center;font-weight:800;margin:0 auto 16px}
h1{font-size:23px;margin:0 0 10px;letter-spacing:-.02em}
p{color:#64748b;margin:0 0 22px}
.actions{display:flex;gap:10px;justify-content:center;flex-wrap:wrap}
.btn{display:inline-block;padding:10px 18px;border-radius:10px;background:#0f766e;color:#fff;text-decoration:none;font-weight:700}
.btn.ghost{background:#fff;color:#0f172a;border:1px solid #e2e8f0}
</style>
</head>
<body>
  <div class="card">
    <div class="brand">B</div>
    <h1>Pendaftaran hanya melalui admin</h1>
    <p>Pendaftaran mandiri saat ini tidak dibuka. Akun bisnis baru dibuat oleh admin platform. Hubungi admin jika ingin menggunakan layanan ini.</p>
    <div class="actions">
      <a class="btn" href="/login">Masuk</a>
      <a class="btn ghost" href="mailto:<?= htmlspecialchars($supportEmail) ?>">Hubungi admin</a>
    </div>
  </div>
</body>
</html>
