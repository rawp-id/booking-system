<?php
declare(strict_types=1);
require_once __DIR__ . '/_init.php';
$master = requireMaster();

$__nav = basename($_SERVER['SCRIPT_NAME'] ?? '');
$__is = static fn(array $names): string => in_array($__nav, $names, true) ? 'active' : '';
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Master — <?= h((string)env('SAAS_NAME', 'BookingSaaS')) ?></title>
<style>
:root{
  --ink:#12141a;--muted:#6b7280;--line:#e5e7eb;--line-strong:#d3d7de;
  --bg:#f4f5f8;--card:#fff;--accent:#4338ca;--accent-dark:#312e81;--accent-soft:#eef0ff;
  --ok:#edf7ee;--ok-ink:#235b2b;--danger:#fff0ef;--danger-ink:#b42318;--warn:#fff7e6;--warn-ink:#8a5a00;
  --info:#eef2ff;--info-ink:#3730a3;--radius:12px;--sidebar:#0f1222;
}
*{box-sizing:border-box}
html,body{margin:0}
body{background:var(--bg);color:var(--ink);font:14px/1.55 system-ui,-apple-system,Segoe UI,Roboto,sans-serif}
a{color:inherit}
.shell{display:flex;min-height:100vh}
.sidebar{width:240px;flex:0 0 240px;background:var(--sidebar);color:#c7c9d9;display:flex;flex-direction:column;position:sticky;top:0;height:100vh;z-index:40}
.sidebar__brand{display:flex;align-items:center;gap:10px;padding:20px 18px 16px;text-decoration:none;color:#fff;font-weight:700;font-size:16px}
.sidebar__brand .dot{width:30px;height:30px;border-radius:9px;background:var(--accent);display:grid;place-items:center;color:#fff;font-size:13px;font-weight:800}
.sidebar__brand small{display:block;font-size:9.5px;font-weight:700;color:#8d90a8;letter-spacing:.14em;text-transform:uppercase;margin-top:1px}
.sidebar__nav{padding:6px 10px;overflow:auto;flex:1}
.sidebar__label{margin:16px 10px 6px;font-size:10px;font-weight:700;letter-spacing:.14em;text-transform:uppercase;color:#737794}
.sidebar__link{display:flex;align-items:center;gap:10px;padding:9px 10px;border-radius:9px;text-decoration:none;color:#c7c9d9;font-weight:600;font-size:13.5px;margin-bottom:2px}
.sidebar__link:hover{background:#1b1f35;color:#fff}
.sidebar__link.active{background:var(--accent);color:#fff}
.sidebar__link .ico{width:17px;height:17px;flex:0 0 17px;opacity:.9}
.sidebar__foot{border-top:1px solid #232741;padding:12px 10px 16px;display:grid;gap:2px}
.sidebar__foot a{display:flex;align-items:center;gap:9px;padding:8px 10px;border-radius:8px;text-decoration:none;color:#9ea2b8;font-size:13px;font-weight:600}
.sidebar__foot a:hover{background:#1b1f35;color:#fff}
.sidebar__foot a.danger{color:#f2a09a}
.main{flex:1;min-width:0;display:flex;flex-direction:column}
.topbar{background:#fff;border-bottom:1px solid var(--line);position:sticky;top:0;z-index:30}
.topbar__inner{max-width:1240px;margin:0 auto;padding:11px 24px;display:flex;align-items:center;gap:14px}
.topbar__toggle{display:none;background:#fff;border:1px solid var(--line);border-radius:8px;padding:7px 9px;cursor:pointer;font-size:16px;line-height:1}
.topbar__crumb{font-size:13px;color:var(--muted);font-weight:600}
.topbar__who{margin-left:auto;display:flex;align-items:center;gap:10px;font-size:13px}
.avatar{width:30px;height:30px;border-radius:50%;background:var(--accent-soft);color:var(--accent-dark);display:grid;place-items:center;font-weight:800;font-size:12px}
.container{width:100%;max-width:1240px;margin:24px auto;padding:0 24px}
h1,h2{font-size:23px;letter-spacing:-.02em;margin:0 0 6px}
h3{letter-spacing:-.01em}
.sub{color:var(--muted);margin:0 0 20px}
.page-title-row{display:flex;flex-wrap:wrap;gap:12px;align-items:flex-start;justify-content:space-between}
.page-title-row .sub{margin-bottom:0}
.actions-row{display:flex;gap:8px;flex-wrap:wrap}
.card{background:var(--card);border:1px solid var(--line);border-radius:var(--radius);padding:20px;margin-bottom:18px;box-shadow:0 1px 2px #00000008}
.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:14px}
.stat{background:#fff;border:1px solid var(--line);border-radius:var(--radius);padding:18px}
.stat .v{font-size:26px;font-weight:750;color:var(--accent);letter-spacing:-.02em}
.stat .l{color:var(--muted);font-size:12.5px;margin-top:2px}
table{width:100%;border-collapse:collapse}
th,td{text-align:left;padding:10px 12px;border-bottom:1px solid var(--line);vertical-align:middle}
th{font-size:11px;text-transform:uppercase;letter-spacing:.06em;color:var(--muted);background:#f8f9fb;font-weight:700}
tr:hover td{background:#fcfcfd}
.table-wrap{overflow:auto;border:1px solid var(--line);border-radius:var(--radius);background:#fff}
.table-wrap table{border:none}
.table-wrap th:first-child,.table-wrap td:first-child{padding-left:16px}
.table-wrap th:last-child,.table-wrap td:last-child{padding-right:16px}
.btn{display:inline-flex;align-items:center;gap:6px;padding:8px 13px;border:1px solid var(--line-strong);border-radius:8px;background:#fff;color:var(--ink);text-decoration:none;font-size:13px;font-weight:650;cursor:pointer;line-height:1.2}
.btn:hover{background:#f7f8f9}
.btn.primary{background:var(--accent);color:#fff;border-color:var(--accent)}
.btn.primary:hover{background:var(--accent-dark)}
.btn.danger{color:var(--danger-ink);border-color:#f1b7b2;background:#fff}
.btn.danger:hover{background:var(--danger)}
.btn.small{padding:6px 9px;font-size:12px}
.btn.ghost{border-color:transparent;background:transparent}
.btn:disabled{opacity:.5;cursor:not-allowed}
.form-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:14px}
.field{margin-bottom:14px}
label{display:block;font-size:12.5px;font-weight:650;margin-bottom:5px;color:var(--ink)}
input,select,textarea{width:100%;padding:9px 11px;border:1px solid #cfd4db;border-radius:8px;font:inherit;background:#fff;color:var(--ink)}
input:focus,select:focus,textarea:focus{outline:2px solid #c7c9ff;border-color:var(--accent)}
textarea{min-height:90px;resize:vertical}
.muted{color:var(--muted);font-size:13px}
.help{color:var(--muted);font-size:11.5px;margin-top:4px}
.alert{padding:12px 14px;border-radius:10px;margin-bottom:16px;font-size:13.5px}
.alert.ok{background:var(--ok);color:var(--ok-ink)}
.alert.err{background:var(--danger);color:var(--danger-ink)}
.alert.warn{background:var(--warn);color:var(--warn-ink)}
.empty{padding:22px;color:var(--muted);text-align:center;border:1px dashed var(--line-strong);border-radius:10px;background:#fbfbfc}
.badge{display:inline-block;font-size:10.5px;padding:3px 8px;border-radius:999px;font-weight:750;text-transform:uppercase;letter-spacing:.04em}
.badge--ok{background:#e3f2e3;color:#235b2b}
.badge--danger{background:#fdecea;color:#b00020}
.badge--warn{background:#fff4dd;color:#8a5a00}
.badge--info{background:#e8ecff;color:#3730a3}
.badge--muted{background:#eef0f3;color:#5b6472}
.toolbar{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-bottom:16px}
.toolbar .spacer{flex:1}
.search{max-width:320px}
.pill{display:inline-flex;align-items:center;padding:6px 11px;border-radius:999px;border:1px solid var(--line-strong);text-decoration:none;font-size:12.5px;font-weight:650;background:#fff}
.pill.active{background:var(--accent);color:#fff;border-color:var(--accent)}
.two-col{display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:18px;align-items:start}
.split{display:grid;grid-template-columns:minmax(0,1.6fr) minmax(280px,1fr);gap:18px;align-items:start}
.kv{display:grid;grid-template-columns:auto 1fr;gap:6px 14px;font-size:13px}
.kv dt{color:var(--muted)}
.kv dd{margin:0;font-weight:600;word-break:break-word}
.progress{height:10px;background:#eef0f2;border-radius:999px;overflow:hidden}
.progress span{display:block;height:100%;background:var(--accent);border-radius:999px}
.tabs{display:flex;gap:6px;flex-wrap:wrap;margin-bottom:16px}
.tabs a{padding:8px 12px;border-radius:8px;text-decoration:none;font-size:13px;font-weight:650;background:#fff;border:1px solid var(--line)}
.tabs a.active{background:var(--accent);color:#fff;border-color:var(--accent)}
@media(max-width:900px){
  .split{grid-template-columns:1fr}
}
@media(max-width:820px){
  .sidebar{position:fixed;left:0;top:0;transform:translateX(-100%);transition:transform .2s ease;box-shadow:0 20px 60px #0005}
  .sidebar.is-open{transform:none}
  .topbar__toggle{display:inline-flex}
  .container{padding:0 16px;margin:18px auto}
  .sidebar-backdrop{position:fixed;inset:0;background:#00000055;z-index:35;display:none}
  .sidebar-backdrop.is-open{display:block}
}
</style>
</head>
<body>
<div class="shell">
  <aside class="sidebar" id="sidebar">
    <a class="sidebar__brand" href="index.php">
      <span class="dot">M</span>
      <span>Master Panel<small>Admin platform</small></span>
    </a>
    <nav class="sidebar__nav">
      <div class="sidebar__label">Platform</div>
      <a class="sidebar__link <?= $__is(['index.php']) ?>" href="index.php">
        <svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7" rx="1"></rect><rect x="14" y="3" width="7" height="7" rx="1"></rect><rect x="3" y="14" width="7" height="7" rx="1"></rect><rect x="14" y="14" width="7" height="7" rx="1"></rect></svg>
        Dashboard
      </a>
      <a class="sidebar__link <?= $__is(['businesses.php', 'business-edit.php', 'business-new.php']) ?>" href="businesses.php">
        <svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 21h18"></path><path d="M5 21V7l7-4 7 4v14"></path><path d="M9 21v-6h6v6"></path><path d="M9 9h.01M15 9h.01"></path></svg>
        Bisnis
      </a>
      <a class="sidebar__link <?= $__is(['bookings.php']) ?>" href="bookings.php">
        <svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line><path d="M8 14h.01M12 14h.01M16 14h.01M8 18h.01M12 18h.01"></path></svg>
        Booking
      </a>
      <a class="sidebar__link <?= $__is(['payments.php', 'payment-edit.php']) ?>" href="payments.php">
        <svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="5" width="20" height="14" rx="2"></rect><line x1="2" y1="10" x2="22" y2="10"></line><path d="M6 15h4"></path></svg>
        Pembayaran
      </a>
      <a class="sidebar__link <?= $__is(['users.php', 'user-edit.php']) ?>" href="users.php">
        <svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M23 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path></svg>
        Pengguna
      </a>
      <a class="sidebar__link <?= $__is(['admins.php', 'admin-edit.php']) ?>" href="admins.php">
        <svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path><path d="M9 12l2 2 4-4"></path></svg>
        Admin Platform
      </a>
      <a class="sidebar__link <?= $__is(['reports.php']) ?>" href="reports.php">
        <svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="20" x2="18" y2="10"></line><line x1="12" y1="20" x2="12" y2="4"></line><line x1="6" y1="20" x2="6" y2="14"></line></svg>
        Laporan
      </a>
      <a class="sidebar__link <?= $__is(['activity.php']) ?>" href="activity.php">
        <svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"></polyline></svg>
        Log Aktivitas
      </a>
      <div class="sidebar__label">Sistem</div>
      <a class="sidebar__link <?= $__is(['settings.php']) ?>" href="settings.php">
        <svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="3"></circle><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"></path></svg>
        Pengaturan
      </a>
      <div class="sidebar__label">Lainnya</div>
      <a class="sidebar__link" href="../" target="_blank" rel="noopener">
        <svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><line x1="2" y1="12" x2="22" y2="12"></line><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"></path></svg>
        Lihat situs SaaS
      </a>
    </nav>
    <div class="sidebar__foot">
      <a class="danger" href="logout.php">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path><polyline points="16 17 21 12 16 7"></polyline><line x1="21" y1="12" x2="9" y2="12"></line></svg>
        Keluar
      </a>
    </div>
  </aside>
  <div class="sidebar-backdrop" id="sidebarBackdrop"></div>
  <div class="main">
    <header class="topbar">
      <div class="topbar__inner">
        <button type="button" class="topbar__toggle" id="sidebarToggle" aria-label="Buka menu">☰</button>
        <span class="topbar__crumb">Admin platform</span>
        <div class="topbar__who">
          <span class="avatar"><?= h(mb_strtoupper(mb_substr((string)$master['name'], 0, 1))) ?></span>
          <span><strong><?= h($master['name']) ?></strong><br><span class="muted" style="font-size:11px"><?= h((string)$master['role']) ?></span></span>
        </div>
      </div>
    </header>
    <div class="container">
