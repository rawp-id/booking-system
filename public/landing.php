<?php
/**
 * public/landing.php — halaman pemasaran SaaS (root domain).
 */
declare(strict_types=1);

use App\{Db, Platform, Saas, Tenant};

require_once __DIR__ . '/../src/Platform.php';

$platform = Platform::settings();
$appName = (string)$platform['saas_name'];
$appTagline = (string)$platform['saas_tagline'];
$supportEmail = (string)$platform['support_email'];
$registrationOpen = $platform['registration_enabled'] === '1';
$default = Tenant::defaultBusiness();
$demoUrl = $default ? '/b/' . $default['slug'] : '';
$businessCount = Db::count('SELECT COUNT(*) FROM businesses');
$plans = Saas::plans();
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= htmlspecialchars($appName) ?> — Booking online untuk bisnis</title>
<meta name="description" content="<?= htmlspecialchars($appTagline) ?>">
<style>
:root{--ink:#0f172a;--muted:#64748b;--line:#e2e8f0;--bg:#f8fafc;--card:#fff;--accent:#0f766e;--accent-dark:#0b5c56;--soft:#e6f4f1;--dark:#0b1210}
*{box-sizing:border-box}
html{scroll-behavior:smooth}
body{margin:0;background:var(--bg);color:var(--ink);font:15px/1.6 system-ui,-apple-system,Segoe UI,Roboto,sans-serif;-webkit-font-smoothing:antialiased}
a{color:inherit}
.wrap{width:min(1120px,calc(100% - 40px));margin:0 auto}
header{position:sticky;top:0;z-index:20;background:#f8fafce8;backdrop-filter:blur(12px);border-bottom:1px solid var(--line)}
.nav{display:flex;align-items:center;gap:22px;padding:14px 0}
.brand{display:flex;align-items:center;gap:10px;text-decoration:none;font-weight:800;font-size:17px;letter-spacing:-.02em}
.brand .dot{width:32px;height:32px;border-radius:9px;background:var(--accent);color:#fff;display:grid;place-items:center;font-size:14px}
.nav__links{display:flex;gap:20px;margin-left:auto;align-items:center}
.nav__links a{text-decoration:none;font-size:14px;font-weight:600;color:var(--muted)}
.nav__links a:hover{color:var(--ink)}
.btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;padding:10px 18px;border-radius:10px;border:1px solid transparent;text-decoration:none;font-weight:700;font-size:14px;cursor:pointer;transition:.15s}
.btn.primary{background:var(--accent);color:#fff}
.btn.primary:hover{background:var(--accent-dark)}
.btn.ghost{background:#fff;border-color:var(--line);color:var(--ink)}
.btn.ghost:hover{background:#f1f5f9}
.btn.light{background:#fff;color:var(--accent-dark)}
.btn.light:hover{background:var(--soft)}
.hero{padding:78px 0 60px;display:grid;grid-template-columns:1.05fr .95fr;gap:48px;align-items:center}
.eyebrow{display:inline-flex;align-items:center;gap:8px;padding:6px 12px;border-radius:999px;background:var(--soft);color:var(--accent-dark);font-size:12px;font-weight:750;letter-spacing:.04em;text-transform:uppercase}
h1{font-size:clamp(2.3rem,5vw,3.8rem);line-height:1.04;letter-spacing:-.045em;margin:18px 0 18px}
h1 span{color:var(--accent)}
.lead{font-size:17px;color:var(--muted);max-width:56ch;margin:0 0 26px}
.hero__actions{display:flex;gap:10px;flex-wrap:wrap}
.hero__meta{display:flex;gap:18px;flex-wrap:wrap;margin-top:22px;color:var(--muted);font-size:12.5px}
.hero__meta span{display:flex;align-items:center;gap:6px}
.hero__meta i{width:7px;height:7px;border-radius:50%;background:var(--accent);display:inline-block}
.preview{background:#fff;border:1px solid var(--line);border-radius:20px;padding:18px;box-shadow:0 30px 80px -30px #0f172a40}
.preview__bar{display:flex;gap:6px;margin-bottom:14px}
.preview__bar i{width:9px;height:9px;border-radius:50%;background:#e2e8f0}
.preview__body{border:1px solid var(--line);border-radius:14px;overflow:hidden}
.preview__head{display:flex;align-items:center;gap:10px;padding:14px 16px;border-bottom:1px solid var(--line);background:#fbfcfd}
.avatar{width:34px;height:34px;border-radius:50%;background:var(--dark);color:#fff;display:grid;place-items:center;font-weight:800;font-size:13px}
.preview__head strong{display:block;font-size:13px}
.preview__head small{color:var(--muted);font-size:11px}
.preview__grid{display:grid;grid-template-columns:1fr 1fr;min-height:210px}
.preview__cal{padding:16px;border-right:1px solid var(--line)}
.preview__cal h4{margin:0 0 12px;font-size:13px}
.days{display:grid;grid-template-columns:repeat(7,1fr);gap:4px;font-size:11px;text-align:center;color:var(--muted)}
.days b{font-weight:600;font-size:9px;text-transform:uppercase}
.days span{padding:5px 0;border-radius:6px}
.days span.on{background:var(--soft);color:var(--accent-dark);font-weight:700}
.days span.sel{background:var(--dark);color:#fff;font-weight:700}
.preview__slots{padding:16px;display:flex;flex-direction:column;gap:7px}
.preview__slots h4{margin:0 0 4px;font-size:13px}
.slot{padding:8px;border:1px solid var(--line);border-radius:8px;text-align:center;font-size:11.5px;font-weight:650}
.slot.on{background:var(--dark);color:#fff;border-color:var(--dark)}
section{padding:64px 0}
.section-head{max-width:640px;margin-bottom:32px}
.section-head h2{font-size:clamp(1.6rem,3vw,2.2rem);letter-spacing:-.03em;margin:10px 0 8px}
.section-head p{color:var(--muted);margin:0}
.features{display:grid;grid-template-columns:repeat(3,1fr);gap:16px}
.feature{background:#fff;border:1px solid var(--line);border-radius:16px;padding:22px}
.feature .ico{width:38px;height:38px;border-radius:10px;background:var(--soft);color:var(--accent-dark);display:grid;place-items:center;font-size:17px;margin-bottom:14px}
.feature h3{margin:0 0 6px;font-size:15px}
.feature p{margin:0;color:var(--muted);font-size:13.5px}
.pricing{display:grid;grid-template-columns:repeat(4,1fr);gap:14px;align-items:stretch}
.price{background:#fff;border:1px solid var(--line);border-radius:16px;padding:22px;display:flex;flex-direction:column;gap:10px}
.price.featured{border-color:var(--accent);box-shadow:0 18px 50px -24px #0f766e55}
.price h3{margin:0;font-size:15px}
.price .amount{font-size:26px;font-weight:800;letter-spacing:-.03em}
.price .amount small{font-size:12px;font-weight:500;color:var(--muted)}
.price p{margin:0;color:var(--muted);font-size:12.5px;min-height:38px}
.price ul{margin:4px 0 16px;padding-left:17px;color:var(--muted);font-size:12.5px;display:grid;gap:5px}
.price form,.price a{margin-top:auto}
.price .btn{width:100%}
.band{background:var(--dark);color:#fff;border-radius:24px;padding:44px;display:flex;align-items:center;gap:30px;justify-content:space-between;flex-wrap:wrap}
.band h2{margin:0 0 8px;font-size:clamp(1.5rem,3vw,2rem);letter-spacing:-.03em}
.band p{margin:0;color:#a9b8b3;max-width:56ch}
footer{border-top:1px solid var(--line);padding:26px 0;color:var(--muted);font-size:13px}
.footer-inner{display:flex;justify-content:space-between;gap:16px;flex-wrap:wrap;align-items:center}
.footer-inner a{text-decoration:none;color:var(--muted);margin-left:16px}
.footer-inner a:hover{color:var(--ink)}
@media(max-width:900px){.hero{grid-template-columns:1fr;gap:30px;padding-top:52px}.features{grid-template-columns:1fr 1fr}.pricing{grid-template-columns:1fr 1fr}}
@media(max-width:620px){.features,.pricing{grid-template-columns:1fr}.nav__links .hide{display:none}.band{padding:28px}.hero__actions .btn{width:100%}}
</style>
</head>
<body>
<header>
  <div class="wrap nav">
    <a class="brand" href="/"><span class="dot">B</span><span><?= htmlspecialchars($appName) ?></span></a>
    <nav class="nav__links">
      <a class="hide" href="#fitur">Fitur</a>
      <a class="hide" href="#harga">Harga</a>
      <?php if ($demoUrl !== ''): ?><a class="hide" href="<?= htmlspecialchars($demoUrl) ?>">Situs contoh</a><?php endif; ?>
      <a href="/login">Masuk</a>
      <a class="btn primary" href="<?= $registrationOpen ? '/signup' : '/login' ?>"><?= $registrationOpen ? 'Coba gratis' : 'Masuk' ?></a>
    </nav>
  </div>
</header>

<main>
  <div class="wrap hero">
    <div>
      <span class="eyebrow">Booking online multi-bisnis</span>
      <h1>Jadwal rapi.<br><span>Bisnis tumbuh.</span></h1>
      <p class="lead"><?= htmlspecialchars($appTagline) ?> Buat halaman booking sendiri, kelola layanan, sinkronkan Google Calendar, dan terima reservasi 24 jam — tanpa coding.</p>
      <div class="hero__actions">
        <a class="btn primary" href="<?= $registrationOpen ? '/signup' : '/login' ?>"><?= $registrationOpen ? 'Buat akun bisnis gratis' : 'Masuk ke dashboard' ?></a>
        <a class="btn ghost" href="/login">Masuk ke dashboard</a>
      </div>
      <div class="hero__meta">
        <span><i></i> Trial 14 hari</span>
        <span><i></i> Tanpa kartu kredit</span>
        <span><i></i> <?= (int)$businessCount ?> bisnis terdaftar</span>
      </div>
    </div>

    <div class="preview" aria-hidden="true">
      <div class="preview__bar"><i></i><i></i><i></i></div>
      <div class="preview__body">
        <div class="preview__head">
          <div class="avatar">N</div>
          <div><strong>Nadia Studio</strong><small>Konsultasi · 60 menit</small></div>
        </div>
        <div class="preview__grid">
          <div class="preview__cal">
            <h4>Pilih tanggal</h4>
            <div class="days">
              <b>Sen</b><b>Sel</b><b>Rab</b><b>Kam</b><b>Jum</b><b>Sab</b><b>Min</b>
              <span></span><span></span><span>1</span><span>2</span><span>3</span><span>4</span><span>5</span>
              <span>6</span><span>7</span><span>8</span><span class="on">9</span><span>10</span><span>11</span><span>12</span>
              <span>13</span><span>14</span><span class="sel">15</span><span>16</span><span>17</span><span>18</span><span>19</span>
              <span>20</span><span>21</span><span>22</span><span>23</span><span>24</span><span>25</span><span>26</span>
            </div>
          </div>
          <div class="preview__slots">
            <h4>Slot tersedia</h4>
            <div class="slot">09.00</div>
            <div class="slot">10.00</div>
            <div class="slot on">13.00</div>
            <div class="slot">15.30</div>
          </div>
        </div>
      </div>
    </div>
  </div>

  <section id="fitur">
    <div class="wrap">
      <div class="section-head">
        <span class="eyebrow">Semua yang dibutuhkan</span>
        <h2>Satu dashboard untuk jadwal, konten, dan pelanggan.</h2>
        <p>Dirancang untuk konsultan, klinik, studio, salon, kelas, dan bisnis jasa lainnya.</p>
      </div>
      <div class="features">
        <div class="feature"><div class="ico">🗓️</div><h3>Halaman booking sendiri</h3><p>Setiap bisnis mendapat alamat unik, layanan, harga, dan slot waktu real-time.</p></div>
        <div class="feature"><div class="ico">📅</div><h3>Google Calendar</h3><p>Hubungkan kalender bisnis. Slot bentrok terdeteksi otomatis dan undangan terkirim.</p></div>
        <div class="feature"><div class="ico">🌐</div><h3>CMS &amp; blog</h3><p>Kelola halaman, page builder, blog, media, dan SEO tanpa menyentuh kode.</p></div>
        <div class="feature"><div class="ico">👥</div><h3>Multi-bisnis</h3><p>Satu instalasi melayani banyak bisnis. Data, media, dan kalender terisolasi.</p></div>
        <div class="feature"><div class="ico">📈</div><h3>Kuota &amp; paket</h3><p>Pantau pemakaian booking dan tingkatkan paket saat bisnis bertumbuh.</p></div>
        <div class="feature"><div class="ico">🔒</div><h3>Akun terpisah</h3><p>Setiap pemilik hanya melihat dan mengubah data bisnisnya sendiri.</p></div>
      </div>
    </div>
  </section>

  <section id="harga">
    <div class="wrap">
      <div class="section-head">
        <span class="eyebrow">Harga sederhana</span>
        <h2>Mulai gratis, upgrade saat siap.</h2>
        <p>Semua paket termasuk halaman booking, CMS, dan koneksi Google Calendar.</p>
      </div>
      <div class="pricing">
        <?php foreach ($plans as $key => $plan): ?>
          <div class="price <?= $key === 'pro' ? 'featured' : '' ?>">
            <h3><?= htmlspecialchars($plan['label']) ?></h3>
            <div class="amount">
              <?= (int)$plan['price'] === 0 ? 'Gratis' : 'Rp ' . number_format((int)$plan['price'], 0, ',', '.') ?>
              <?php if ((int)$plan['price'] > 0): ?><small>/bulan</small><?php endif; ?>
            </div>
            <p><?= htmlspecialchars($plan['tagline']) ?></p>
            <ul>
              <?php foreach ($plan['features'] as $feature): ?><li><?= htmlspecialchars($feature) ?></li><?php endforeach; ?>
            </ul>
            <a class="btn <?= $key === 'pro' ? 'primary' : 'ghost' ?>" href="<?= $registrationOpen ? '/signup' : '/login' ?>"><?= $registrationOpen ? 'Mulai ' . htmlspecialchars($plan['label']) : 'Masuk' ?></a>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </section>

  <section>
    <div class="wrap">
      <div class="band">
        <div>
          <h2>Siap menerima booking online?</h2>
          <p>Buat bisnis pertama Anda dalam kurang dari dua menit. Gratis 14 hari, tanpa kartu kredit.</p>
        </div>
        <a class="btn light" href="<?= $registrationOpen ? '/signup' : '/login' ?>"><?= $registrationOpen ? 'Daftar sekarang' : 'Masuk sekarang' ?></a>
      </div>
    </div>
  </section>
</main>

<footer>
  <div class="wrap footer-inner">
    <span>© <?= date('Y') ?> <?= htmlspecialchars($appName) ?>. Semua hak dilindungi.</span>
    <span>
      <?php if ($registrationOpen): ?><a href="/signup">Daftar</a><?php endif; ?>
      <a href="/login">Masuk</a>
      <a href="mailto:<?= htmlspecialchars($supportEmail) ?>">Kontak</a>
      <a href="/master/login.php">Admin platform</a>
    </span>
  </div>
</footer>
</body>
</html>
