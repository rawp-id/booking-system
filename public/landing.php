<?php
/**
 * public/landing.php — landing page SaaS di root domain.
 *
 * Markup dan CSS mengikuti desain landing BookingSaaS. Nilai yang tampil
 * (nama, tagline, email dukungan, masa trial, paket, dan slug demo) dibaca
 * dari pengaturan platform + data paket di src/Saas.php.
 */
declare(strict_types=1);

use App\{Db, Platform, Saas};

require_once __DIR__ . '/../config/env.php';
require_once __DIR__ . '/../src/helpers.php';
require_once __DIR__ . '/../src/Db.php';
require_once __DIR__ . '/../src/Saas.php';
require_once __DIR__ . '/../src/Platform.php';

Saas::install();

$platform = Platform::settings();
$appName = trim((string)($platform['saas_name'] ?? '')) ?: 'BookingSaaS';
$appTagline = trim((string)($platform['saas_tagline'] ?? '')) ?: 'Satu platform untuk semua jadwal bisnis Anda.';
$supportEmail = trim((string)($platform['support_email'] ?? '')) ?: 'halo@example.com';
$trialDays = max(1, (int)($platform['trial_days'] ?? 14));
$trialLabel = $trialDays . ' hari';
$plans = Saas::plans();
$mailto = 'mailto:' . $supportEmail;
$metaDescription = $appTagline . ' Booking online, konten situs, formulir, dan jadwal dalam satu dashboard. Terhubung dengan Google Calendar dan Google Meet.';

$brandInitial = function_exists('mb_substr') ? mb_substr($appName, 0, 1) : substr($appName, 0, 1);
$brandInitial = strtoupper($brandInitial) ?: 'B';
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($appName) ?> | Booking online multi-bisnis</title>
<meta name="description" content="<?= h($metaDescription) ?>">
<link rel="icon" href="data:,">
<link rel="stylesheet" href="/landing.css">
</head>
<body id="top">

<a class="skip" href="#konten">Lewati ke konten</a>

<svg class="sprite" aria-hidden="true" focusable="false" xmlns="http://www.w3.org/2000/svg">
  <symbol id="i-arrow" viewBox="0 0 24 24"><path d="M5 12h14M13 6l6 6-6 6"/></symbol>
  <symbol id="i-chev-d" viewBox="0 0 24 24"><path d="m6 9 6 6 6-6"/></symbol>
  <symbol id="i-chev-l" viewBox="0 0 24 24"><path d="m15 6-6 6 6 6"/></symbol>
  <symbol id="i-chev-r" viewBox="0 0 24 24"><path d="m9 6 6 6-6 6"/></symbol>
  <symbol id="i-check" viewBox="0 0 24 24"><path d="M20 6 9 17l-5-5"/></symbol>
  <symbol id="i-copy" viewBox="0 0 24 24"><rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V6a2 2 0 0 1 2-2h9"/></symbol>
  <symbol id="i-globe" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c2.5 2.6 3.8 5.6 3.8 9s-1.3 6.4-3.8 9c-2.5-2.6-3.8-5.6-3.8-9S9.5 5.6 12 3z"/></symbol>
  <symbol id="i-clock" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></symbol>
  <symbol id="i-video" viewBox="0 0 24 24"><rect x="3" y="6" width="12" height="12" rx="2.5"/><path d="m15 10 6-3.4v10.8L15 14Z"/></symbol>
  <symbol id="i-calendar" viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="16" rx="3"/><path d="M16 3v4M8 3v4M3 10h18"/></symbol>
  <symbol id="i-form" viewBox="0 0 24 24"><rect x="5" y="3" width="14" height="18" rx="2.5"/><path d="M9 8h6M9 12h6M9 16h3"/></symbol>
  <symbol id="i-layout" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="16" rx="2.5"/><path d="M3 9.5h18M9.5 9.5V20"/></symbol>
  <symbol id="i-code" viewBox="0 0 24 24"><path d="m8 8-4 4 4 4M16 8l4 4-4 4M13.5 5l-3 14"/></symbol>
  <symbol id="i-users" viewBox="0 0 24 24"><circle cx="9" cy="8" r="3.2"/><path d="M3 20c0-3.3 2.7-6 6-6s6 2.7 6 6M16 5.4a3.2 3.2 0 0 1 0 5.9M17 14.4c2.4.8 4 3 4 5.6"/></symbol>
  <symbol id="i-link" viewBox="0 0 24 24"><path d="M10 13.2a5 5 0 0 0 7.4.4l2-2a5 5 0 0 0-7-7L11.2 6"/><path d="M14 10.8a5 5 0 0 0-7.4-.4l-2 2a5 5 0 0 0 7 7l1.2-1.2"/></symbol>
  <symbol id="i-layers" viewBox="0 0 24 24"><path d="m12 3 9 5-9 5-9-5 9-5Z"/><path d="m3 12.5 9 5 9-5M3 17l9 5 9-5"/></symbol>
  <symbol id="i-spark" viewBox="0 0 24 24"><path d="m12 3 1.8 5.2L19 10l-5.2 1.8L12 17l-1.8-5.2L5 10l5.2-1.8L12 3Z"/></symbol>
  <symbol id="i-shield" viewBox="0 0 24 24"><path d="M12 3 4.5 6v5.6c0 4.4 3.1 8 7.5 9.4 4.4-1.4 7.5-5 7.5-9.4V6L12 3Z"/><path d="m8.8 12 2.2 2.2 4.2-4.4"/></symbol>
  <symbol id="i-mail" viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="14" rx="2.5"/><path d="m3.5 7 8.5 6 8.5-6"/></symbol>
  <symbol id="i-search" viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></symbol>
  <symbol id="i-download" viewBox="0 0 24 24"><path d="M12 4v11m0 0 4-4m-4 4-4-4M5 20h14"/></symbol>
  <symbol id="i-terminal" viewBox="0 0 24 24"><path d="m5 7 5 5-5 5M12 17h7"/></symbol>
  <symbol id="i-settings" viewBox="0 0 24 24"><circle cx="12" cy="12" r="3"/><path d="M12 2.8v2.4M12 18.8v2.4M4 12H1.6M22.4 12H20M5.5 5.5l1.7 1.7M16.8 16.8l1.7 1.7M5.5 18.5l1.7-1.7M16.8 7.2l1.7-1.7"/></symbol>
  <symbol id="i-image" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="16" rx="2.5"/><circle cx="8.5" cy="9.5" r="1.6"/><path d="m4 17 5-5 4 4 3-3 4 4"/></symbol>
  <symbol id="i-list" viewBox="0 0 24 24"><path d="M8 6h13M8 12h13M8 18h13M3.5 6h.01M3.5 12h.01M3.5 18h.01"/></symbol>
  <symbol id="i-database" viewBox="0 0 24 24"><ellipse cx="12" cy="5.5" rx="8" ry="3"/><path d="M4 5.5v6c0 1.7 3.6 3 8 3s8-1.3 8-3v-6M4 11.5v6c0 1.7 3.6 3 8 3s8-1.3 8-3v-6"/></symbol>
  <symbol id="i-grid" viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="7" rx="1.8"/><rect x="14" y="3" width="7" height="7" rx="1.8"/><rect x="3" y="14" width="7" height="7" rx="1.8"/><rect x="14" y="14" width="7" height="7" rx="1.8"/></symbol>
  <symbol id="i-send" viewBox="0 0 24 24"><path d="M21 3 10 14M21 3l-7 18-4-7-7-4 18-7Z"/></symbol>
  <symbol id="i-book" viewBox="0 0 24 24"><path d="M4 5.5A2.5 2.5 0 0 1 6.5 3H20v15H6.5A2.5 2.5 0 0 0 4 20.5v-15ZM4 20.5A2.5 2.5 0 0 0 6.5 23H20v-5"/></symbol>
</svg>

<!-- ============ NAV ============ -->
<header class="nav-wrap">
  <nav class="nav" aria-label="Navigasi utama">
    <a class="logo" href="#top" aria-label="<?= h($appName) ?> — beranda">
      <span class="brand-mark" aria-hidden="true"><?= h($brandInitial) ?></span><span class="brand-name"><?= h($appName) ?></span>
    </a>
    <ul class="nav-links">
      <li><a class="nav-link" href="#fitur">Fitur</a></li>
      <li><a class="nav-link" href="#alur">Alur booking</a></li>
      <li><a class="nav-link" href="#paket">Paket</a></li>
      <li><a class="nav-link" href="#bantuan">Bantuan</a></li>
      <li><a class="nav-link" href="#faq">FAQ</a></li>
    </ul>
    <div class="nav-right">
      <a class="nav-sales" href="#paket"><span class="nav-avatars" aria-hidden="true"><i>N</i><i>K</i><i>S</i></span>Trial <?= $trialDays ?> hari</a>
      <a class="nav-link" href="/login">Masuk</a>
      <a class="btn btn-dark btn-sm" href="mailto:<?= h($supportEmail) ?>">Hubungi admin</a>
    </div>
  </nav>
</header>

<main id="konten">

<!-- ============ HERO ============ -->
<section class="section hero">
  <span class="badge-new"><span>BARU</span>Booking online multi-bisnis</span>
  <h1 class="hero-title">
    Jadwal <span class="pill-photo" role="img" aria-label="Kalender booking online"><span class="pp-top"></span><span class="pp-grid" aria-hidden="true"><i></i><i></i><i class="on"></i><i></i><i></i><i></i><i></i><i class="on"></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i></span></span> rapi.<span class="mini-book" aria-hidden="true"><span class="mb-head"><b>Booking baru</b><em>30m</em></span><span class="mb-bar"><i></i></span></span><br>
    Bisnis <span class="pill-clock" aria-hidden="true"><span class="clock"><svg class="ic"><use href="#i-clock"/></svg></span>24/7</span> tumbuh.
  </h1>
  <p class="hero-sub"><?= h($appTagline) ?> Booking, konten situs, dan formulir dalam satu dashboard.</p>
  <div class="hero-cta">
    <a class="btn btn-dark btn-xl" href="/login"><svg class="ic"><use href="#i-arrow"/></svg>Masuk ke dashboard</a>
    <a class="btn btn-light btn-xl" href="#fitur"><svg class="ic"><use href="#i-layers"/></svg>Jelajahi fitur</a>
  </div>
  <p class="hero-fine"><a href="#paket">Trial <?= $trialDays ?> hari.</a> Tanpa kartu kredit. Pendaftaran bisnis dibantu admin platform.</p>
  <ul class="providers" aria-label="Integrasi utama">
    <li><span class="prov"><svg class="ic"><use href="#i-calendar"/></svg>Google Calendar</span></li>
    <li><span class="prov"><svg class="ic"><use href="#i-video"/></svg>Google Meet</span></li>
    <li><span class="prov"><svg class="ic"><use href="#i-mail"/></svg>Email</span></li>
    <li><span class="prov"><svg class="ic"><use href="#i-link"/></svg>Pasang di situs Anda</span></li>
  </ul>
</section>

<!-- ============ HERO MOCKUP ============ -->
<section class="section mockup-section" aria-label="Pratinjau halaman booking">
  <div class="window" aria-hidden="true">
    <div class="menubar">
      <div class="mb-left">
        <svg class="ic apple"><use href="#i-globe"/></svg><b>Browser</b>
        <span>File</span><span>Edit</span><span>View</span><span>Window</span><span>Help</span>
      </div>
      <div class="mb-right">
        <span class="mb-note">Booking masuk 3 menit lalu</span>
        <svg class="ic"><use href="#i-calendar"/></svg>
        <svg class="ic"><use href="#i-video"/></svg>
        <span>Kam 15 Okt 13.02</span>
      </div>
    </div>
    <div class="safari-toolbar">
      <span class="tl-dots"><i class="r"></i><i class="y"></i><i class="g"></i></span>
      <svg class="ic"><use href="#i-chev-l"/></svg>
      <svg class="ic"><use href="#i-chev-r"/></svg>
      <span class="urlbar"><span class="site-ic"></span>bookingsaas.id/b/nadia-studio/booking <svg class="ic"><use href="#i-layers"/></svg></span>
      <svg class="ic"><use href="#i-copy"/></svg>
      <svg class="ic"><use href="#i-grid"/></svg>
    </div>

    <div class="booking-app">
      <div class="book-left">
        <span class="avatar biz-avatar" aria-hidden="true"></span>
        <p class="book-name">Nadia Studio</p>
        <h2 class="book-title">Konsultasi Online</h2>
        <p class="book-desc">Pilih layanan dan waktu yang tersedia. Jadwal kosong dicek otomatis dari Google Calendar Anda.</p>
        <div class="seg-durations"><b>60m</b><span>30m</span></div>
        <p class="book-meta"><svg class="ic"><use href="#i-video"/></svg>Google Meet</p>
        <p class="book-meta"><svg class="ic"><use href="#i-globe"/></svg>WIB (GMT+7)</p>
      </div>
      <div class="book-cal">
        <div class="cal-head"><b>Oktober <span>2026</span></b><span class="cal-nav"><svg class="ic"><use href="#i-chev-l"/></svg><svg class="ic"><use href="#i-chev-r"/></svg></span></div>
        <div class="cal-week"><span>SUN</span><span>MON</span><span>TUE</span><span>WED</span><span>THU</span><span>FRI</span><span>SAT</span></div>
        <div class="cal-grid">
          <i></i><i></i><i></i><i></i><i class="off">1</i><i class="off">2</i><i class="off">3</i>
          <i class="off">4</i><i class="off">5</i><i class="off">6</i><i class="off">7</i><i class="off">8</i><i class="off">9</i><i class="off">10</i>
          <i class="off">11</i><i class="off">12</i><i class="off">13</i><i class="off">14</i><i class="sel dot">15</i><i class="avail">16</i><i class="avail">17</i>
          <i class="off">18</i><i class="avail">19</i><i class="avail">20</i><i class="avail">21</i><i class="avail">22</i><i class="avail">23</i><i class="off">24</i>
          <i class="off">25</i><i class="avail">26</i><i class="avail">27</i><i class="avail">28</i><i class="avail">29</i><i class="avail">30</i><i class="off">31</i>
        </div>
      </div>
      <div class="book-times">
        <div class="times-head"><b>Kamis, 15 Okt</b><span class="tz-toggle"><b>WIB</b><i>24h</i></span></div>
        <span class="slot active"><i></i>09.00</span>
        <span class="slot"><i></i>10.00</span>
        <span class="slot"><i></i>13.00</span>
        <span class="slot"><i></i>15.30</span>
        <span class="slot"><i></i>16.30</span>
      </div>
    </div>
  </div>
</section>

<!-- ============ AUDIENCE ============ -->
<section class="logos" aria-label="Untuk siapa">
  <p>Dirancang untuk konsultan, klinik, studio, salon, kelas, dan bisnis jasa lainnya.</p>
  <ul class="logo-grid aud-grid">
    <li class="aud-item"><span class="aud-ic blue"><svg class="ic"><use href="#i-users"/></svg></span>Konsultan</li>
    <li class="aud-item"><span class="aud-ic green"><svg class="ic"><use href="#i-shield"/></svg></span>Klinik</li>
    <li class="aud-item"><span class="aud-ic indigo"><svg class="ic"><use href="#i-spark"/></svg></span>Studio</li>
    <li class="aud-item"><span class="aud-ic pink"><svg class="ic"><use href="#i-spark"/></svg></span>Salon</li>
    <li class="aud-item"><span class="aud-ic orange"><svg class="ic"><use href="#i-book"/></svg></span>Kelas</li>
    <li class="aud-item"><span class="aud-ic violet"><svg class="ic"><use href="#i-grid"/></svg></span>Bisnis jasa</li>
  </ul>
</section>

<!-- ============ ALUR BOOKING ============ -->
<section class="section week" id="alur">
  <div class="grid-2">
    <div class="week-left">
      <span class="badge">Alur pelanggan</span>
      <h2 class="h2">Dari tautan booking<br>ke jadwal<br>terkonfirmasi.</h2>
      <ol class="steps">
        <li class="step active">
          <b>Pilih tipe booking</b>
          <span>Setiap jenis layanan punya deskripsi, pilihan pertemuan online atau tatap muka, dan pertanyaan sendiri.</span>
        </li>
        <li class="step"><b>Pilih layanan &amp; durasi</b></li>
        <li class="step"><b>Isi formulir</b></li>
        <li class="step"><b>Jadwal terkonfirmasi</b></li>
      </ol>
      <p class="week-quote">Pelanggan cukup membuka satu tautan, lalu memilih layanan, waktu, dan mengisi formulir.</p>
    </div>
    <div class="week-visual">
      <div class="photo-week">
        <div class="week-scene" aria-hidden="true">
          <div class="ws-card">
            <span class="ws-av"></span>
            <div><b>Nadia Studio</b><small>Konsultasi Online · 60 menit</small></div>
            <em>Google Meet</em>
          </div>
          <div class="ws-pick">
            <small>Waktu tersedia · Kam, 15 Okt</small>
            <div class="ws-times"><span>09.00</span><span class="on">13.00</span><span>15.30</span></div>
            <em><svg class="ic"><use href="#i-check"/></svg>Konfirmasi via email</em>
          </div>
        </div>
      </div>
      <div class="inbox-card">
        <div class="inbox-head"><b>Booking masuk</b><span>2 menunggu · 2 terkonfirmasi</span></div>
        <ul class="inbox-list">
          <li><span class="avatar sm av-blue">NP</span><span class="inbox-txt"><b>Nadia Putri <em>13.00</em></b><span>Konsultasi Online · Kamis, 15 Okt · Terkonfirmasi</span></span><i class="unread"></i></li>
          <li><span class="avatar sm av-green">BS</span><span class="inbox-txt"><b>Budi Santoso <em>15.30</em></b><span>Sesi Studio · Kamis, 15 Okt · Terkonfirmasi</span></span><i class="unread"></i></li>
          <li><span class="avatar sm av-pink">SA</span><span class="inbox-txt"><b>Sari Ayu <em>09.12</em></b><span>Konsultasi Awal · belum dijadwalkan · Menunggu</span></span></li>
          <li><span class="avatar sm av-orange">DR</span><span class="inbox-txt"><b>Dimas R. <em>08.40</em></b><span>Formulir permintaan · tanpa jadwal · Menunggu</span></span></li>
          <li><span class="avatar sm av-indigo">LK</span><span class="inbox-txt"><b>Lena K. <em>Kemarin</em></b><span>Konsultasi Online · tautan Meet terkirim</span></span></li>
        </ul>
      </div>
    </div>
  </div>
</section>

<!-- ============ DASHBOARD ============ -->
<section class="section ai-section" id="fitur">
  <div class="grid-2">
    <div class="ai-left">
      <span class="badge">Dashboard</span>
      <h2 class="h2">Satu dashboard untuk<br>jadwal, konten,<br>dan pelanggan.</h2>
    </div>
    <div class="ai-right">
      <p class="lead-lg">Kelola layanan, jadwal booking, formulir, konten situs, dan pengaturan dari satu dashboard — tanpa perlu keahlian teknis.</p>
      <div class="btn-row">
        <a class="btn btn-dark" href="#paket">Lihat paket <svg class="ic"><use href="#i-arrow"/></svg></a>
        <a class="btn btn-light" href="#integrasi">Lihat integrasi</a>
      </div>
    </div>
  </div>

  <div class="ai-tabs-row">
    <div class="tabs"><b>Data Booking</b><span>Formulir</span><span>Konten Situs</span><span>Media</span></div>
    <p class="caption">Contoh tampilan dashboard: booking, formulir, dan konten dalam satu tempat.</p>
  </div>

  <div class="ai-panel" aria-hidden="true">
    <div class="app-win">
      <div class="aw-chrome">
        <span class="tl-dots"><i class="r"></i><i class="y"></i><i class="g"></i></span>
        <svg class="ic"><use href="#i-chev-l"/></svg>
        <svg class="ic"><use href="#i-chev-r"/></svg>
        <span class="urlbar"><span class="site-ic dark"></span>bookingsaas.id/admin/booking</span>
        <svg class="ic"><use href="#i-copy"/></svg>
        <svg class="ic"><use href="#i-grid"/></svg>
      </div>
      <div class="aw-body">
        <aside class="aw-side">
          <div class="aw-user"><span class="avatar xs biz-avatar">N</span><b>Nadia Studio</b></div>
          <ul class="aw-nav">
            <li><svg class="ic"><use href="#i-grid"/></svg>Dashboard</li>
            <li><svg class="ic"><use href="#i-calendar"/></svg>Tipe Booking</li>
            <li><svg class="ic"><use href="#i-layers"/></svg>Layanan</li>
            <li class="on"><svg class="ic"><use href="#i-list"/></svg>Data Booking</li>
            <li><svg class="ic"><use href="#i-form"/></svg>Formulir Booking</li>
            <li><svg class="ic"><use href="#i-mail"/></svg>Pesan Masuk</li>
            <li><svg class="ic"><use href="#i-layout"/></svg>Konten Situs</li>
            <li><svg class="ic"><use href="#i-image"/></svg>Media</li>
            <li><svg class="ic"><use href="#i-settings"/></svg>Pengaturan</li>
          </ul>
          <ul class="aw-subnav">
            <li class="on">Semua booking</li><li>Terkonfirmasi</li><li>Menunggu</li><li>Dibatalkan</li>
          </ul>
          <div class="aw-help"><svg class="ic"><use href="#i-book"/></svg>Bantuan</div>
        </aside>
        <div class="aw-main">
          <h4>Data Booking</h4>
          <p class="aw-sub">Kelola reservasi semua tipe booking bisnis Anda</p>
          <div class="aw-filters">
            <span class="chip dark"><i class="dot"></i>Oktober 2026</span>
            <span class="chip">Semua layanan</span>
            <span class="chip push"><svg class="ic"><use href="#i-download"/></svg>Unduh data</span>
            <span class="chip"><svg class="ic"><use href="#i-calendar"/></svg>Kalender bulanan</span>
          </div>
          <div class="aw-card">
            <div class="aw-card-h">Ringkasan bulan ini</div>
            <div class="stat-row">
              <div class="stat"><span>Total booking</span><b>128</b><em>+18%</em><small>dari bulan lalu</small></div>
              <div class="stat"><span>Terkonfirmasi</span><b>96</b><em>75%</em><small>dari total</small></div>
              <div class="stat"><span>Menunggu</span><b>18</b><em>14%</em><small>perlu tindak lanjut</small></div>
              <div class="stat"><span>Dibatalkan</span><b>14</b><em>11%</em><small>dari total</small></div>
            </div>
          </div>
          <div class="aw-card">
            <div class="aw-card-h">Booking terbaru</div>
            <div class="bk-row"><span class="bk-av blue">NP</span><div><b>Nadia Putri</b><small>Konsultasi Online · Kamis, 15 Okt 13.00 · Google Meet</small></div><em class="bk-status ok">Terkonfirmasi</em></div>
            <div class="bk-row"><span class="bk-av green">BS</span><div><b>Budi Santoso</b><small>Sesi Studio · Kamis, 15 Okt 15.30</small></div><em class="bk-status ok">Terkonfirmasi</em></div>
            <div class="bk-row"><span class="bk-av pink">SA</span><div><b>Sari Ayu</b><small>Konsultasi Awal · belum dijadwalkan</small></div><em class="bk-status wait">Menunggu</em></div>
            <div class="bk-row"><span class="bk-av orange">DR</span><div><b>Dimas R.</b><small>Formulir saja · tanpa kalender</small></div><em class="bk-status wait">Menunggu</em></div>
          </div>
        </div>
        <div class="aw-right">
          <div class="aw-right-h"><b>Jadwal terdekat</b><span><svg class="ic"><use href="#i-calendar"/></svg><svg class="ic"><use href="#i-clock"/></svg></span></div>
          <div class="aw-card next-card">
            <div class="nb-row"><span class="nb-time">09.00</span><div><b>Konsultasi Online</b><small>Nadia Putri · Google Meet</small></div></div>
            <div class="nb-row"><span class="nb-time">13.00</span><div><b>Konsultasi Awal</b><small>Rina W. · tatap muka</small></div></div>
            <div class="nb-row"><span class="nb-time">15.30</span><div><b>Sesi Studio</b><small>Budi Santoso · studio</small></div></div>
          </div>
          <div class="aw-card">
            <div class="aw-card-h">Sinkronisasi</div>
            <div class="sync-row"><span class="sync-dot green"></span><b>Google Calendar</b><em>Terhubung</em></div>
            <div class="sync-row"><span class="sync-dot blue"></span><b>Google Meet</b><em>Tautan otomatis</em></div>
            <div class="sync-row"><span class="sync-dot pink"></span><b>Email konfirmasi</b><em>Aktif</em></div>
            <div class="ask-row"><span>Jadwal bentrok dicek otomatis</span><svg class="ic"><use href="#i-check"/></svg></div>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- ============ BENTO FITUR ============ -->
<section class="section bento-section" id="produk">
  <span class="badge">Fitur utama</span>
  <h2 class="h2">Semua yang dibutuhkan<br>dalam satu platform.</h2>
  <div class="bento">
    <article class="bcard span2">
      <div class="bmedia">
        <div class="mini-link-card">
          <div class="mlc-top">
            <b>Konsultasi Online</b><span>Aktif</span>
            <span class="toggle"></span>
            <i class="sq"><svg class="ic"><use href="#i-calendar"/></svg></i>
            <i class="sq"><svg class="ic"><use href="#i-link"/></svg></i>
            <i class="sq">…</i>
          </div>
          <div class="mlc-dur"><span><svg class="ic"><use href="#i-clock"/></svg>60m</span></div>
          <div class="mlc-tags"><span class="mlc-tag">Google Meet</span><span class="mlc-tag">Formulir booking</span></div>
        </div>
        <div class="mlc-slots"><span class="avatar xs av-blue">N</span><b>Kam 15</b><i>09.00</i><i>10.00</i><i class="on">13.00</i><i>15.30</i></div>
      </div>
      <div class="btext"><h3>Halaman booking sendiri</h3><p>Setiap bisnis mendapat halaman booking sendiri dengan pilihan layanan, durasi, dan waktu yang tersedia secara langsung.</p></div>
    </article>

    <article class="bcard">
      <div class="bmedia">
        <div class="route-card">
          <b>Nama lengkap *</b>
          <span class="select">Jawaban singkat <svg class="ic"><use href="#i-chev-d"/></svg></span>
          <span class="select">Email <svg class="ic"><use href="#i-chev-d"/></svg></span>
        </div>
        <div class="route-out">Tersimpan di jawaban booking</div>
      </div>
      <div class="btext"><h3>Formulir sesuai kebutuhan</h3><p>Tambahkan pertanyaan seperti nama, email, nomor telepon, atau pilihan jawaban untuk semua tipe booking atau tipe tertentu.</p></div>
    </article>

    <article class="bcard">
      <div class="bmedia">
        <div class="rr-people">
          <div class="rr"><span class="rr-av av-blue" aria-hidden="true"></span><b>Nadia Studio</b><small>Pro · 5.000/bln</small></div>
          <div class="rr"><span class="rr-av av-green" aria-hidden="true"></span><b>Klinik Sehat</b><small>Starter · 500/bln</small></div>
          <div class="rr"><span class="rr-av av-pink" aria-hidden="true"></span><b>Salon Ayu</b><small>Trial · 100/bln</small></div>
        </div>
      </div>
      <div class="btext"><h3>Multi-bisnis</h3><p>Satu platform bisa dipakai banyak bisnis. Data layanan, booking, konten, media, dan pengaturan setiap bisnis terpisah dengan aman.</p></div>
    </article>

    <article class="bcard span2">
      <div class="bmedia wf-bmedia">
        <div class="wf-stack">
          <div class="wf-card">
            <div class="wf-head"><span class="wf-ic"><svg class="ic"><use href="#i-calendar"/></svg></span><b>Cek ketersediaan</b></div>
            <div class="wf-body">Jadwal yang sudah terisi di Google Calendar dicek otomatis.</div>
          </div>
          <span class="wf-line"></span>
          <div class="wf-card">
            <div class="wf-head"><span class="wf-ic"><svg class="ic"><use href="#i-video"/></svg></span><b>Jadwal, undangan &amp; Meet</b><em><svg class="ic"><use href="#i-check"/></svg>Terkirim</em></div>
            <div class="wf-body">Jadwal otomatis masuk ke kalender bisnis, undangan dikirim lewat email, dan tautan Google Meet dibuat untuk pertemuan online.</div>
          </div>
        </div>
      </div>
      <div class="btext"><h3>Google Calendar &amp; Meet</h3><p>Jadwal bentrok dicek otomatis. Untuk booking online, tautan Google Meet ikut dibuat dan disertakan di email undangan pelanggan.</p></div>
    </article>

    <article class="bcard span2">
      <div class="bmedia">
        <div class="embed-wrap">
          <div class="embed-preview">
            <b>Halaman booking di situs Anda</b>
            <span><svg class="ic" aria-hidden="true"><use href="#i-check"/></svg>Pilih layanan &amp; waktu</span>
            <span><svg class="ic" aria-hidden="true"><use href="#i-check"/></svg>Isi formulir</span>
            <span><svg class="ic" aria-hidden="true"><use href="#i-check"/></svg>Konfirmasi otomatis</span>
          </div>
          <div class="embed-side"><span></span><span></span><span></span><b>Booking</b></div>
        </div>
      </div>
      <div class="btext"><h3>Pasang di situs Anda</h3><p>Tampilkan halaman booking di situs yang sudah Anda miliki. Tersedia juga pilihan formulir permintaan tanpa pilih jadwal untuk penawaran atau pendaftaran.</p></div>
    </article>

    <article class="bcard">
      <div class="bmedia">
        <div class="video-card cms-card">
          <span class="cms-cover" aria-hidden="true"><span class="cms-ic"><svg class="ic"><use href="#i-layout"/></svg></span></span>
          <b>Judul hero</b>
          <small>“Jadwal rapi. Bisnis tumbuh.”</small>
          <span class="join">Konten situs</span>
        </div>
      </div>
      <div class="btext"><h3>Konten situs mudah diubah</h3><p>Ubah teks, gambar, tautan, dan daftar langsung dari dashboard. Tampilan situs tetap rapi tanpa perlu mengatur desain.</p></div>
    </article>
  </div>
</section>

<!-- ============ INTEGRASI ============ -->
<section class="section hub-section" id="integrasi">
  <div class="hub-head">
    <span class="badge">Integrasi</span>
    <h2 class="h2">Terhubung dengan<br>alat yang sudah Anda pakai.</h2>
    <p class="lead-lg">Google Calendar, Google Meet, email undangan, dan pemasangan di situs Anda — semuanya sudah tersedia tanpa aplikasi tambahan.</p>
    <div class="btn-row">
      <a class="btn btn-dark" href="#paket">Mulai dari Trial <svg class="ic"><use href="#i-arrow"/></svg></a>
      <a class="btn btn-light" href="#faq">Lihat FAQ</a>
    </div>
  </div>

  <div class="hub-panel">
    <div class="hub-graph" aria-hidden="true">
      <svg class="hub-lines" viewBox="0 0 1000 420" fill="none">
        <path d="M500 210 C 360 210 270 38 132 38" /><path d="M500 210 C 360 210 270 115 132 115" />
        <path d="M500 210 C 360 210 270 192 132 192" /><path d="M500 210 C 360 210 270 269 132 269" />
        <path d="M500 210 C 640 210 730 38 868 38" /><path d="M500 210 C 640 210 730 115 868 115" />
        <path d="M500 210 C 640 210 730 192 868 192" /><path d="M500 210 C 640 210 730 269 868 269" />
      </svg>
      <span class="hub-cal"><svg class="ic"><use href="#i-calendar"/></svg></span>
      <ul class="hub-col hub-left">
        <li><span class="app-ic blue"><svg class="ic"><use href="#i-calendar"/></svg></span></li>
        <li><span class="app-ic green"><svg class="ic"><use href="#i-video"/></svg></span></li>
        <li><span class="app-ic pink"><svg class="ic"><use href="#i-mail"/></svg></span></li>
        <li><span class="app-ic indigo"><svg class="ic"><use href="#i-link"/></svg></span></li>
      </ul>
      <ul class="hub-col hub-right">
        <li><span class="app-ic orange"><svg class="ic"><use href="#i-form"/></svg></span></li>
        <li><span class="app-ic violet"><svg class="ic"><use href="#i-layout"/></svg></span></li>
        <li><span class="app-ic cyan"><svg class="ic"><use href="#i-mail"/></svg></span></li>
        <li><span class="app-ic green"><svg class="ic"><use href="#i-download"/></svg></span></li>
      </ul>
    </div>
    <ul class="hub-list">
      <li class="hub-item"><span class="app-ic blue"><svg class="ic"><use href="#i-calendar"/></svg></span><div><b>Google Calendar</b><p>Ketersediaan dicek otomatis dan jadwal booking langsung masuk ke kalender bisnis.</p></div></li>
      <li class="hub-item"><span class="app-ic green"><svg class="ic"><use href="#i-video"/></svg></span><div><b>Google Meet</b><p>Tautan Google Meet dibuat otomatis untuk booking online dan disertakan di undangan.</p></div></li>
      <li class="hub-item"><span class="app-ic pink"><svg class="ic"><use href="#i-mail"/></svg></span><div><b>Email konfirmasi</b><p>Ringkasan jadwal dan tautan Meet dikirim ke pelanggan lewat email.</p></div></li>
      <li class="hub-item"><span class="app-ic indigo"><svg class="ic"><use href="#i-link"/></svg></span><div><b>Pasang di situs Anda</b><p>Tampilkan halaman booking di situs yang sudah Anda miliki. Tingginya menyesuaikan otomatis.</p></div></li>
      <li class="hub-item"><span class="app-ic orange"><svg class="ic"><use href="#i-form"/></svg></span><div><b>Formulir permintaan</b><p>Pelanggan bisa mengisi formulir saja tanpa memilih jadwal, cocok untuk permintaan penawaran.</p></div></li>
      <li class="hub-item"><span class="app-ic cyan"><svg class="ic"><use href="#i-download"/></svg></span><div><b>Unduh data</b><p>Data booking dan jawaban formulir bisa diunduh untuk laporan atau arsip.</p></div></li>
    </ul>
  </div>
</section>

<!-- ============ BANTUAN / PENDAMPINGAN ============ -->
<section class="section agents-section" id="bantuan">
  <div class="grid-2">
    <div class="agents-left">
      <span class="badge">Pendampingan</span>
      <h2 class="h2">Dibantu dari awal,<br>tanpa ribet.</h2>
      <p class="lead-lg">Admin platform membantu menyiapkan akun bisnis, halaman booking, dan konten awal. Anda tinggal mengatur layanan, lalu mulai menerima booking.</p>
      <p class="connect-line"><b>Sudah termasuk</b> pendampingan awal dan bantuan penggunaan lewat email.</p>
      <div class="prompt-card">
        <div class="prompt-tabs"><b>Langkah awal</b><span>Akun</span><span>Halaman</span><svg class="ic push"><use href="#i-check"/></svg></div>
        <p>1. Admin platform menyiapkan akun bisnis Anda.<br>2. Layanan, jadwal, dan halaman booking diatur sesuai kebutuhan.<br>3. Anda siap menerima booking dan mengelolanya dari dashboard.</p>
      </div>
      <div class="btn-row">
        <a class="btn btn-dark" href="#faq">Baca FAQ <svg class="ic"><use href="#i-arrow"/></svg></a>
        <a class="btn btn-light" href="mailto:<?= h($supportEmail) ?>">Hubungi admin</a>
      </div>
    </div>
    <div class="agents-right">
      <div class="chat-panel">
        <div class="chat-providers" aria-hidden="true">
          <span class="cp"><svg class="ic"><use href="#i-calendar"/></svg></span>
          <span class="cp"><svg class="ic"><use href="#i-form"/></svg></span>
          <span class="cp"><svg class="ic"><use href="#i-layout"/></svg></span>
          <span class="cp active"><span class="cal-mark sm"><?= h($brandInitial) ?></span></span>
          <span class="cp"><svg class="ic"><use href="#i-mail"/></svg></span>
          <span class="cp"><svg class="ic"><use href="#i-users"/></svg></span>
          <span class="cp"><svg class="ic"><use href="#i-shield"/></svg></span>
        </div>
        <div class="chat-card" aria-hidden="true">
          <div class="chat-head"><b><svg class="ic"><use href="#i-spark"/></svg>Persiapan akun</b><span>dibantu admin platform</span></div>
          <div class="bubble">Halo, saya ingin mulai menerima booking online.</div>
          <div class="chat-reply"><span class="cal-mark sm dark">✓</span><span>Akun bisnis dan halaman booking siap dipakai</span></div>
          <div class="invite-card"><svg class="ic"><use href="#i-layers"/></svg><div><b>Layanan · jadwal · konten awal</b><small>Diatur sesuai kebutuhan bisnis Anda</small></div></div>
          <div class="chat-input"><span>Tanyakan apa saja lewat email</span><span class="send-ic"><svg class="ic"><use href="#i-arrow"/></svg></span></div>
        </div>
        <div class="upcoming-card">
          <p class="uc-label">Persiapan akun</p>
          <div class="uc-row"><span class="uc-date">Tahap 1</span><div><b>Akun &amp; halaman disiapkan</b><small>Admin platform membantu dari nol</small></div><em>Siap</em></div>
        </div>
        <div class="phone-card">
          <p class="uc-label">Bantuan</p>
          <div class="pc-row"><span class="pc-ic"><svg class="ic"><use href="#i-shield"/></svg></span><div><b><?= h($supportEmail) ?></b><small>Bantuan penggunaan lewat email</small></div><em>Aktif</em></div>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- ============ PAKET ============ -->
<section class="section plans-section" id="paket">
  <div class="plans-head">
    <span class="badge">Paket</span>
    <h2 class="h2">Pilih skala sesuai<br>bisnis Anda.</h2>
    <p class="lead-lg">Paket mengatur batas booking bulanan dan jumlah pengguna. Pendaftaran dan paket diatur oleh admin platform.</p>
  </div>

  <div class="plans-grid">
    <?php
    $planStyles = [
        'trial'    => ['dot' => 'gray',  'card' => '',   'pill' => $trialLabel, 'pillClass' => ''],
        'starter'  => ['dot' => 'green', 'card' => '',   'pill' => '',          'pillClass' => ''],
        'pro'      => ['dot' => 'blue',  'card' => 'hi', 'pill' => 'Untuk tim', 'pillClass' => 'hot'],
        'business' => ['dot' => 'pink',  'card' => '',   'pill' => '',          'pillClass' => ''],
    ];
    foreach ($plans as $planKey => $plan):
        $style = $planStyles[$planKey] ?? ['dot' => 'gray', 'card' => '', 'pill' => '', 'pillClass' => ''];
        $limit = (int)($plan['booking_limit'] ?? 0);
        $features = (array)($plan['features'] ?? []);
        $featureLabels = [
            'CMS dasar' => 'Konten situs dasar',
            'Media library' => 'Pustaka media',
            'Prioritas dukungan' => 'Dukungan prioritas',
            'Pendampingan onboarding' => 'Pendampingan awal',
        ];
        $tagline = $planKey === 'trial'
            ? 'Coba semua fitur booking selama ' . $trialDays . ' hari.'
            : (string)($plan['tagline'] ?? '');
        $cardClass = 'plan-card' . ($style['card'] !== '' ? ' ' . $style['card'] : '');
        $pillClass = 'plan-tag-pill' . ($style['pillClass'] !== '' ? ' ' . $style['pillClass'] : '');
    ?>
    <article class="<?= h($cardClass) ?>">
      <div class="plan-top">
        <span class="plan-dot <?= h($style['dot']) ?>" aria-hidden="true"></span>
        <h3 class="plan-name"><?= h($plan['label'] ?? $planKey) ?></h3>
        <?php if ($style['pill'] !== ''): ?><span class="<?= h($pillClass) ?>"><?= h($style['pill']) ?></span><?php endif; ?>
      </div>
      <p class="plan-tag"><?= h($tagline) ?></p>
      <div class="plan-quota<?= $limit < 0 ? ' sm' : '' ?>">
        <?php if ($limit < 0): ?>Tanpa batas<span>booking &amp; pengguna</span><?php else: ?><?= number_format($limit, 0, ',', '.') ?><span>booking / bulan</span><?php endif; ?>
      </div>
      <ul class="plan-features">
        <?php foreach ($features as $feature): ?>
        <li><svg class="ic" aria-hidden="true"><use href="#i-check"/></svg><?= h($featureLabels[$feature] ?? $feature) ?></li>
        <?php endforeach; ?>
      </ul>
      <a class="btn <?= $planKey === 'pro' ? 'btn-dark' : 'btn-light' ?> plan-cta" href="<?= h($mailto) ?>">Hubungi admin<?= $planKey === 'pro' ? ' <svg class="ic" aria-hidden="true"><use href="#i-arrow"/></svg>' : '' ?></a>
    </article>
    <?php endforeach; ?>
  </div>

  <p class="plans-note">Pembayaran tidak dilakukan di aplikasi. Kuota dan masa aktif paket diatur oleh admin platform.</p>
</section>

<!-- ============ FORMULIR PERMINTAAN ============ -->
<section class="section events-section" id="formulir">
  <span class="badge">Formulir permintaan</span>
  <h2 class="h2">Butuh formulir saja?<br>Tanpa pilih jadwal, tetap rapi.</h2>
  <p class="lead-lg narrow">Saat pelanggan hanya perlu mengirim permintaan tanpa memilih waktu, tampilkan formulir saja. Permintaan masuk dengan status Menunggu untuk ditindaklanjuti tim Anda.</p>
  <div class="btn-row">
    <a class="btn btn-dark" href="#integrasi">Lihat integrasi <svg class="ic"><use href="#i-arrow"/></svg></a>
    <a class="btn btn-light" href="#faq">Baca FAQ</a>
  </div>

  <div class="event-card form-event">
    <div class="event-left">
      <div class="event-brand"><b><?= h($appName) ?></b><span>Formulir permintaan</span></div>
      <p class="event-sentence">Saya ingin <span class="typed">permintaan penawaran</span> untuk <u>Konsultasi Awal</u> pada <u>besok pagi</u>.</p>
      <p class="event-url">Tanpa pilih jadwal · langsung kirim permintaan</p>
    </div>
    <div class="event-media form-preview" aria-hidden="true">
      <div class="fp-head">
        <span class="fp-av">N</span>
        <div><b>Nadia Studio</b><small>Konsultasi Awal · Formulir permintaan</small></div>
      </div>
      <div class="fp-field"><small>Nama lengkap *</small><span>Nadia Putri</span></div>
      <div class="fp-field"><small>Email *</small><span>nadia@contoh.id</span></div>
      <div class="fp-field"><small>Pesan</small><span>Ingin konsultasi untuk tim 5 orang…</span></div>
      <div class="fp-submit">Kirim permintaan</div>
      <div class="fp-status"><i></i>Status: Menunggu · belum dijadwalkan</div>
    </div>
  </div>
</section>

<!-- ============ MODUL ADMIN ============ -->
<section class="section discover-section" id="operasional">
  <span class="badge">Dashboard bisnis</span>
  <h2 class="h2">Konten, formulir, dan tim<br>di panel yang sama.</h2>
  <p class="lead-lg narrow">Selain booking, kelola konten situs, formulir, media, pengguna, dan pengaturan — tanpa perlu keahlian teknis.</p>

  <div class="discover-panel">
    <div class="services-card">
      <h3>Fitur di dashboard <?= h($appName) ?></h3>
      <div class="disc-tabs"><span>Booking</span><b>Konten &amp; Formulir</b><span>Tim &amp; Pengaturan</span></div>
      <div class="svc-grid">
        <article class="svc">
          <div class="svc-img module-tile blue"><svg class="ic" aria-hidden="true"><use href="#i-layout"/></svg></div>
          <h4>Konten situs</h4>
          <p class="svc-meta"><b>Template siap pakai</b> · mudah diubah</p>
          <p class="svc-desc">Ubah teks, gambar, tautan, dan daftar langsung dari dashboard. Tampilan situs tetap rapi tanpa perlu mengatur desain.</p>
          <div class="svc-times"><b>Termasuk</b><i>Pustaka media</i><i>SEO</i></div>
        </article>
        <article class="svc">
          <div class="svc-img module-tile green"><svg class="ic" aria-hidden="true"><use href="#i-form"/></svg></div>
          <h4>Formulir &amp; pesan masuk</h4>
          <p class="svc-meta"><b>Formulir umum</b> · kontak &amp; pendaftaran</p>
          <p class="svc-desc">Buat formulir kontak atau pendaftaran, kumpulkan jawabannya di satu tempat, lalu unduh datanya. Pertanyaan booking diatur terpisah per jenis layanan.</p>
          <div class="svc-times"><b>Termasuk</b><i>Pesan masuk</i><i>Unduh data</i></div>
        </article>
        <article class="svc">
          <div class="svc-img module-tile pink"><svg class="ic" aria-hidden="true"><use href="#i-settings"/></svg></div>
          <h4>Pengaturan &amp; pengguna</h4>
          <p class="svc-meta"><b>Dashboard bisnis</b> · sesuai paket</p>
          <p class="svc-desc">Atur identitas bisnis, kontak, media sosial, tombol booking, dan pengaturan situs, serta kelola pengguna sesuai paket Anda.</p>
          <div class="svc-times"><b>Termasuk</b><i>Pengguna</i><i>Pengaturan situs</i></div>
        </article>
      </div>
    </div>
  </div>
</section>

<!-- ============ MULTI-BISNIS ============ -->
<section class="section enterprise-section" id="multi-bisnis">
  <div class="ent-left">
    <span class="badge">Multi-bisnis</span>
    <h2 class="h2">Satu platform untuk<br>banyak bisnis.</h2>
    <p class="lead-lg">Satu platform bisa dipakai banyak bisnis. Setiap bisnis punya halaman, jadwal, pengguna, dan data sendiri yang terpisah.</p>
    <div class="btn-row">
      <a class="btn btn-dark" href="#paket">Lihat paket <svg class="ic"><use href="#i-arrow"/></svg></a>
      <a class="btn btn-light" href="#faq">Baca FAQ</a>
    </div>
    <ul class="ent-checks">
      <li><span><svg class="ic"><use href="#i-check"/></svg></span>Data layanan, booking, konten, dan media terpisah di tiap bisnis</li>
      <li><span><svg class="ic"><use href="#i-check"/></svg></span>Alamat halaman booking unik untuk setiap bisnis</li>
      <li><span><svg class="ic"><use href="#i-check"/></svg></span>Pengaturan dan koneksi Google masing-masing bisnis</li>
      <li><span><svg class="ic"><use href="#i-check"/></svg></span>Kuota booking &amp; pengguna sesuai paket</li>
      <li><span><svg class="ic"><use href="#i-check"/></svg></span>Admin platform bisa membantu dan memantau semua bisnis</li>
      <li><span><svg class="ic"><use href="#i-check"/></svg></span>Pendaftaran bisnis dibantu admin platform</li>
    </ul>
    <p class="ent-small">Pembayaran tidak dilakukan di aplikasi. Paket dan masa aktif diatur oleh admin platform.</p>
  </div>
  <div class="ent-right" aria-hidden="true">
    <div class="ent-card ent-a">
      <div class="ent-media"><svg class="ic"><use href="#i-calendar"/></svg></div>
      <div class="ent-meta"><span class="ent-logo blue">N</span>Nadia Studio</div>
      <b>Pro · 5.000 booking/bln</b>
    </div>
    <div class="ent-card ent-b">
      <div class="ent-media"><svg class="ic"><use href="#i-shield"/></svg></div>
      <div class="ent-meta"><span class="ent-logo green">K</span>Klinik Sehat</div>
      <b>Starter · 500 booking/bln</b>
    </div>
    <div class="ent-card ent-c">
      <div class="ent-media"><svg class="ic"><use href="#i-spark"/></svg></div>
      <div class="ent-meta"><span class="ent-logo pink">S</span>Salon Ayu</div>
      <b>Trial · 100 booking/bln</b>
    </div>
  </div>
</section>

<!-- ============ FAQ ============ -->
<section class="section faq-section" id="faq">
  <div class="faq-left">
    <span class="badge">FAQ</span>
    <h2 class="h2">Pertanyaan yang<br>sering muncul.</h2>
    <p class="lead-lg">Belum menemukan jawaban? Hubungi admin platform untuk membantu setup akun bisnis Anda.</p>
    <div class="btn-row">
      <a class="btn btn-dark" href="mailto:<?= h($supportEmail) ?>">Hubungi admin <svg class="ic"><use href="#i-arrow"/></svg></a>
      <a class="btn btn-light" href="/login">Masuk</a>
    </div>
  </div>
  <div class="faq-list">
    <details class="faq-item">
      <summary>Apakah saya bisa mendaftar sendiri?<span class="circle-btn"><svg class="ic"><use href="#i-chev-d"/></svg></span></summary>
      <p>Pendaftaran bisnis dikelola oleh admin platform. Hubungi admin untuk membuat akun bisnis Anda; akun pemilik, layanan awal, dan halaman contoh akan disiapkan.</p>
    </details>
    <details class="faq-item">
      <summary>Apakah perlu kartu kredit untuk trial?<span class="circle-btn"><svg class="ic"><use href="#i-chev-d"/></svg></span></summary>
      <p>Tidak. Trial berjalan <?= $trialDays ?> hari dengan akses fitur booking, tanpa kartu kredit. Paket dan masa aktif diatur oleh admin platform.</p>
    </details>
    <details class="faq-item">
      <summary>Bagaimana Google Calendar mencegah jadwal bentrok?<span class="circle-btn"><svg class="ic"><use href="#i-chev-d"/></svg></span></summary>
      <p>Sistem memeriksa jadwal yang sudah terisi di Google Calendar dan jadwal booking lain, lalu otomatis mencatat booking baru di kalender bisnis. Undangan dikirim ke pelanggan lewat email, dan untuk booking online tautan Google Meet ikut dibuat.</p>
    </details>
    <details class="faq-item">
      <summary>Bisakah halaman booking dipasang di situs yang sudah ada?<span class="circle-btn"><svg class="ic"><use href="#i-chev-d"/></svg></span></summary>
      <p>Bisa. Halaman booking bisa ditampilkan di situs yang sudah Anda miliki dan tingginya menyesuaikan otomatis. Tersedia juga pilihan formulir permintaan tanpa pilih jadwal untuk penawaran atau pendaftaran.</p>
    </details>
    <details class="faq-item">
      <summary>Apakah saya bisa mengubah teks dan gambar tanpa keahlian teknis?<span class="circle-btn"><svg class="ic"><use href="#i-chev-d"/></svg></span></summary>
      <p>Bisa. Teks dan gambar situs diubah dari dashboard dengan editor yang mudah dipakai. Desain halaman tetap rapi, dan gambar bisa diunggah dari pustaka media.</p>
    </details>
    <details class="faq-item">
      <summary>Apa bedanya formulir umum dan formulir booking?<span class="circle-btn"><svg class="ic"><use href="#i-chev-d"/></svg></span></summary>
      <p>Formulir umum dipakai untuk kontak, pendaftaran, atau survei, dan jawabannya masuk ke daftar pesan. Pertanyaan khusus booking diatur di tiap jenis layanan dan tersimpan bersama data booking pelanggan.</p>
    </details>
    <details class="faq-item">
      <summary>Bagaimana paket dan kuota diatur?<span class="circle-btn"><svg class="ic"><use href="#i-chev-d"/></svg></span></summary>
      <p>Paket Trial, Starter, Pro, dan Business mengatur batas booking bulanan serta jumlah pengguna. Pembayaran tidak dilakukan di aplikasi; admin platform yang mengatur paket dan masa aktif bisnis Anda.</p>
    </details>
  </div>
</section>

<!-- ============ FINAL CTA ============ -->
<section class="cta" id="kontak">
  <div class="cta-inner">
    <h2 class="cta-title">Butuh akun<br>bisnis?</h2>
    <p class="cta-sub">Pendaftaran dikelola oleh admin platform. Hubungi kami untuk membuat akun bisnis Anda, lengkap dengan halaman booking dan template situs.</p>
    <a class="btn btn-dark btn-cta" href="mailto:<?= h($supportEmail) ?>">Hubungi admin <svg class="ic"><use href="#i-mail"/></svg></a>
    <a class="talk" href="/login">atau masuk ke dashboard</a>
  </div>
</section>

</main>

<!-- ============ FOOTER ============ -->
<footer class="footer">
  <div class="footer-top">
    <div class="f-brand">
      <a class="logo f-logo" href="#top" aria-label="<?= h($appName) ?> — beranda">
        <span class="brand-mark" aria-hidden="true"><?= h($brandInitial) ?></span><span class="brand-name"><?= h($appName) ?></span>
      </a>
      <p class="f-mission"><?= h($appTagline) ?> Booking, konten situs, dan formulir dalam satu dashboard.</p>
      <p class="f-help"><b>Butuh bantuan?</b><br><a href="mailto:<?= h($supportEmail) ?>"><?= h($supportEmail) ?></a></p>
      <a class="status" href="#paket"><i></i>Trial <?= $trialDays ?> hari · tanpa kartu kredit</a>
    </div>
    <div class="f-col">
      <h5>Produk</h5>
      <ul>
        <li><a href="#fitur">Fitur</a></li>
        <li><a href="#alur">Alur booking</a></li>
        <li><a href="#paket">Paket &amp; kuota</a></li>
        <li><a href="#bantuan">Bantuan</a></li>
        <li><a href="#faq">FAQ</a></li>
      </ul>
    </div>
    <div class="f-col">
      <h5>Akses</h5>
      <ul>
        <li><a href="/login">Masuk pemilik</a></li>
        <li><a href="/master/login.php">Admin platform</a></li>
        <li><a href="#paket">Trial <?= $trialDays ?> hari</a></li>
        <li><a href="#kontak">Hubungi admin</a></li>
      </ul>
    </div>
    <div class="f-col">
      <h5>Integrasi</h5>
      <ul>
        <li><a href="#integrasi">Google Calendar</a></li>
        <li><a href="#integrasi">Google Meet</a></li>
        <li><a href="#integrasi">Pasang di situs</a></li>
        <li><a href="#integrasi">Formulir permintaan</a></li>
        <li><a href="#integrasi">Unduh data</a></li>
      </ul>
    </div>
    <div class="f-col">
      <h5>Fitur</h5>
      <ul>
        <li><a href="#fitur">Halaman booking</a></li>
        <li><a href="#fitur">Formulir booking</a></li>
        <li><a href="#fitur">Konten situs</a></li>
        <li><a href="#operasional">Pustaka media</a></li>
        <li><a href="#formulir">Formulir permintaan</a></li>
      </ul>
    </div>
  </div>
  <div class="footer-bottom">
    <p>© <?= date('Y') ?> <?= h($appName) ?>. Semua hak dilindungi.</p>
    <p>Booking online · Konten situs · Formulir</p>
  </div>
  <div class="footer-giant" aria-hidden="true"><?= h($appName) ?></div>
</footer>

</body>
</html>
