<?php
declare(strict_types=1);
require_once __DIR__ . '/_init.php';
requireAdmin();

$__nav = basename($_SERVER['SCRIPT_NAME'] ?? '');
$__is = static fn(array $names): string => in_array($__nav, $names, true) ? 'active' : '';
$__siteName = App\Cms::setting('site_name', env('APP_NAME', 'Booking Appointment'));
$__business = currentBusiness();
$__planKey = (string)($__business['plan'] ?? 'trial');
$__plan = App\Saas::plan($__planKey);
$__isTrial = $__planKey === 'trial';
$__trialLeft = $__business ? App\Saas::trialDaysLeft($__business) : 0;
$__publicUrl = App\Tenant::url('');
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Admin | <?= h($__siteName) ?></title>
<style>
:root{
  --ink:#16181d;--muted:#5f6b7a;--line:#e4e7ec;--line-strong:#cdd3db;
  --bg:#f6f7f9;--card:#fff;--accent:#0f766e;--accent-dark:#0b5c56;--accent-soft:#e6f4f1;
  --ok:#edf7ee;--ok-ink:#235b2b;--danger:#fff0ef;--danger-ink:#b42318;--warn:#fff7e6;
  --radius:12px;--sidebar:#0f1714;--input:#8b95a1;--shadow:0 1px 2px #1018280a;
}
*{box-sizing:border-box}
html,body{margin:0}
body{background:var(--bg);color:var(--ink);font:14px/1.55 system-ui,-apple-system,Segoe UI,Roboto,sans-serif;-webkit-font-smoothing:antialiased}
a{color:inherit;text-underline-offset:2px}
:where(a,button,input,select,textarea,summary):focus-visible{outline:2px solid var(--accent);outline-offset:2px}
.shell{display:flex;min-height:100vh}
.impersonate-bar{display:flex;align-items:center;justify-content:center;gap:14px;flex-wrap:wrap;background:#312e81;color:#e7e9ff;font-size:13px;padding:9px 16px}
.impersonate-bar strong{color:#fff}
.impersonate-bar a{color:#fff;font-weight:700;text-decoration:none;border:1px solid #ffffff55;padding:4px 10px;border-radius:999px}
.impersonate-bar a:hover{background:#ffffff1a}
.sidebar{width:236px;flex:0 0 236px;background:var(--sidebar);color:#c8d3cf;display:flex;flex-direction:column;position:sticky;top:0;height:100vh;z-index:40}
.sidebar__brand{display:flex;align-items:center;gap:10px;padding:20px 18px 16px;text-decoration:none;color:#fff;font-weight:700;font-size:16px;letter-spacing:-.01em}
.sidebar__brand .dot{width:26px;height:26px;border-radius:8px;background:var(--accent);display:grid;place-items:center;color:#fff;font-size:13px;font-weight:800}
.sidebar__brand small{display:block;font-size:10px;font-weight:600;color:#7f918b;letter-spacing:.12em;text-transform:uppercase}
.sidebar__nav{padding:6px 10px;overflow:auto;flex:1}
.sidebar__label{margin:16px 10px 6px;font-size:10px;font-weight:700;letter-spacing:.14em;text-transform:uppercase;color:#7f918b}
.sidebar__link{display:flex;align-items:center;gap:10px;padding:9px 10px;border-radius:9px;text-decoration:none;color:#c8d3cf;font-weight:600;font-size:13.5px;margin-bottom:2px}
.sidebar__link:hover{background:#1a2521;color:#fff}
.sidebar__link.active{background:var(--accent);color:#fff}
.sidebar__link .ico{width:17px;height:17px;flex:0 0 17px;opacity:.9}
.sidebar__foot{border-top:1px solid #22302b;padding:12px 10px 16px;display:grid;gap:2px}
.sidebar__foot a{display:flex;align-items:center;gap:9px;padding:8px 10px;border-radius:8px;text-decoration:none;color:#9fb0aa;font-size:13px;font-weight:600}
.sidebar__foot a:hover{background:#1a2521;color:#fff}
.sidebar__foot a.danger{color:#f2a09a}
.main{flex:1;min-width:0;display:flex;flex-direction:column}
.topbar{background:#fff;border-bottom:1px solid var(--line);position:sticky;top:0;z-index:30}
.topbar__inner{max-width:1180px;margin:0 auto;padding:10px 24px;display:flex;align-items:center;gap:14px}
.topbar__toggle{display:none;background:#fff;border:1px solid var(--line);border-radius:8px;padding:7px 9px;cursor:pointer;font-size:16px;line-height:1}
.topbar__crumb{font-size:13px;color:var(--muted);font-weight:600}
.topbar__actions{margin-left:auto;display:flex;gap:8px;align-items:center}
.container{width:100%;max-width:1180px;margin:24px auto;padding:0 24px}
h2{font-size:23px;letter-spacing:-.02em;margin:0 0 6px}
h3{letter-spacing:-.01em}
.sub{color:var(--muted);margin:0 0 20px}
.card{background:var(--card);border:1px solid var(--line);border-radius:var(--radius);padding:20px;margin-bottom:18px;box-shadow:0 1px 2px #00000008}
.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:14px}
.stat{background:#fff;border:1px solid var(--line);border-radius:var(--radius);padding:18px}
.stat .v{font-size:28px;font-weight:750;color:var(--accent);letter-spacing:-.02em}
.stat .l{color:var(--muted);font-size:12.5px;margin-top:2px}
table{width:100%;border-collapse:collapse}
th,td{text-align:left;padding:10px 12px;border-bottom:1px solid var(--line);vertical-align:middle}
th{font-size:11px;text-transform:uppercase;letter-spacing:.06em;color:var(--muted);background:#f8f9fa;font-weight:700}
tr:hover td{background:#fcfcfd}
.btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;min-height:38px;padding:8px 14px;border:1px solid var(--line-strong);border-radius:8px;background:#fff;color:var(--ink);text-decoration:none;font-size:13px;font-weight:650;cursor:pointer;line-height:1.2;transition:background .12s ease,border-color .12s ease,color .12s ease}
.btn:hover{background:#f2f4f6}
.btn:active{transform:translateY(.5px)}
.btn.primary{background:var(--accent);color:#fff;border-color:var(--accent)}
.btn.primary:hover{background:var(--accent-dark);border-color:var(--accent-dark)}
.btn.danger{color:var(--danger-ink);border-color:#f1b7b2;background:#fff}
.btn.danger:hover{background:var(--danger);border-color:#e39b95}
.btn.small{min-height:30px;padding:5px 10px;font-size:12px;border-radius:7px}
.btn.ghost{border-color:transparent;background:transparent}
.btn.ghost:hover{background:#eef0f3}
.btn:disabled{opacity:.5;cursor:not-allowed}
.form-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:14px}
label{display:block;font-size:12.5px;font-weight:650;margin-bottom:5px;color:var(--ink)}
input,select,textarea{width:100%;padding:9px 11px;border:1px solid var(--input);border-radius:8px;font:inherit;background:#fff;color:var(--ink);transition:border-color .12s ease,box-shadow .12s ease}
input:focus,select:focus,textarea:focus{outline:none;border-color:var(--accent);box-shadow:0 0 0 3px #0f766e1f}
input::placeholder,textarea::placeholder{color:#8a94a3}
textarea{min-height:90px;resize:vertical}
textarea.code{font:12.5px/1.6 ui-monospace,SFMono-Regular,Menlo,monospace;min-height:180px}
.muted{color:var(--muted);font-size:13px}
.help{color:var(--muted);font-size:11.5px;margin-top:4px}
.alert{display:flex;align-items:flex-start;gap:9px;padding:12px 14px;border:1px solid transparent;border-radius:10px;margin-bottom:16px;font-size:13.5px}
.alert svg{flex:0 0 auto;margin-top:1px}
.alert.ok{background:var(--ok);color:var(--ok-ink);border-color:#cfe8d2}
.alert.err{background:var(--danger);color:var(--danger-ink);border-color:#f3c6c2}
.empty{padding:22px;color:var(--muted);text-align:center;border:1px dashed var(--line-strong);border-radius:10px;background:#fbfbfc}
.badge{display:inline-block;font-size:10.5px;padding:3px 8px;border-radius:999px;font-weight:750;text-transform:uppercase;letter-spacing:.04em}
.badge.confirmed,.badge.published{background:#e3f2e3;color:#235b2b}
.badge.cancelled,.badge.draft{background:#fdecea;color:#b00020}
.badge.home{background:#e6f4f1;color:#0b5c56}
.badge.online{background:#e6f4f1;color:#0b5c56}
.badge.offline{background:#eef0f3;color:#3d4753}
.toolbar{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-bottom:16px}
.toolbar .spacer{flex:1}
.search{max-width:280px}
.pill{display:inline-flex;align-items:center;padding:6px 11px;border-radius:999px;border:1px solid var(--line-strong);text-decoration:none;font-size:12.5px;font-weight:650;background:#fff}
.pill.active{background:var(--accent);color:#fff;border-color:var(--accent)}
.page-title-row{display:flex;flex-wrap:wrap;gap:12px;align-items:flex-start;justify-content:space-between}
.page-title-row .sub{margin-bottom:0}
.actions-row{display:flex;gap:8px;flex-wrap:wrap}

/* --- CRUD kit --- */
.page-head{display:flex;flex-wrap:wrap;align-items:flex-end;justify-content:space-between;gap:16px;margin-bottom:22px}
.page-head__main{min-width:0}
.page-head h2{font-size:24px;margin:0}
.page-head .sub{margin:6px 0 0;max-width:70ch}
.page-head__actions{display:flex;flex-wrap:wrap;gap:8px;align-items:center}
.panel{background:var(--card);border:1px solid var(--line);border-radius:var(--radius);box-shadow:var(--shadow);margin-bottom:18px;overflow:hidden}
.panel__head{display:flex;flex-wrap:wrap;align-items:center;gap:12px;padding:14px 18px;border-bottom:1px solid var(--line);background:#fbfcfd}
.panel__head h3{margin:0;font-size:15px;letter-spacing:-.01em}
.panel__head .spacer{flex:1}
.panel__body{padding:18px}
.panel__body--flush{padding:0}
.panel__foot{display:flex;flex-wrap:wrap;gap:8px;justify-content:flex-end;padding:13px 18px;border-top:1px solid var(--line);background:#fbfcfd}
.form-section{display:grid;gap:14px}
.form-section+.form-section{margin-top:22px;padding-top:20px;border-top:1px solid var(--line)}
.form-section__title{margin:0;font-size:11.5px;font-weight:750;letter-spacing:.08em;text-transform:uppercase;color:var(--muted)}
.field{min-width:0}
.field__label{display:block;font-size:12.5px;font-weight:650;margin-bottom:6px;color:var(--ink)}
.field__label .req{color:var(--danger-ink);margin-left:2px}
.field__hint{color:var(--muted);font-size:11.5px;line-height:1.45;margin-top:5px}
.field--full{grid-column:1/-1}
.form-actions{display:flex;flex-wrap:wrap;align-items:center;gap:8px;margin-top:4px}
.form-actions .spacer{flex:1}
.check{display:flex;align-items:flex-start;gap:9px;padding:10px 12px;border:1px solid var(--line);border-radius:9px;background:#fbfcfd}
.check input{width:16px;height:16px;flex:0 0 auto;margin-top:2px;accent-color:var(--accent)}
.check span{font-size:12.5px;font-weight:600;line-height:1.4}
.check small{display:block;font-weight:400;color:var(--muted);margin-top:2px}
.table-wrap{overflow-x:auto;-webkit-overflow-scrolling:touch}
.data-table{width:100%;border-collapse:collapse;font-size:13px}
.data-table th{padding:10px 14px;text-align:left;font-size:10.5px;text-transform:uppercase;letter-spacing:.07em;color:var(--muted);background:#f8f9fb;border-bottom:1px solid var(--line);font-weight:750;white-space:nowrap}
.data-table td{padding:12px 14px;border-bottom:1px solid var(--line);vertical-align:middle}
.data-table tbody tr:last-child td{border-bottom:0}
.data-table tbody tr:hover td{background:#f9fafb}
.data-table .cell-title{font-weight:650;color:var(--ink)}
.data-table .cell-sub{color:var(--muted);font-size:12px;margin-top:2px;max-width:52ch}
.data-table .cell-mono{font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:11px;color:var(--muted);margin-top:4px;word-break:break-all}
.data-table .num{color:var(--muted);font-variant-numeric:tabular-nums;font-size:12px}
.row-actions{display:flex;flex-wrap:wrap;gap:6px;justify-content:flex-end}
.row-actions form{display:inline;margin:0}
.empty-state{display:grid;justify-items:center;gap:4px;padding:44px 20px;text-align:center}
.empty-state__icon{width:42px;height:42px;border-radius:12px;display:grid;place-items:center;background:var(--accent-soft);color:var(--accent-dark);margin-bottom:8px}
.empty-state h3{margin:0;font-size:15px}
.empty-state p{margin:0;color:var(--muted);font-size:13px;max-width:48ch}
.empty-state .btn{margin-top:12px}
.segmented{display:inline-flex;flex-wrap:wrap;gap:2px;padding:3px;background:#eceef1;border-radius:9px}
.segmented a{display:inline-flex;align-items:center;gap:6px;padding:6px 12px;border-radius:7px;text-decoration:none;font-size:12.5px;font-weight:650;color:var(--muted)}
.segmented a:hover{color:var(--ink)}
.segmented a.active{background:#fff;color:var(--ink);box-shadow:0 1px 2px #10182814}
.segmented .count{font-size:11px;font-weight:750;color:var(--muted);background:#e1e4e8;padding:1px 6px;border-radius:999px}
.segmented a.active .count{background:var(--accent-soft);color:var(--accent-dark)}
.inline-filter{display:flex;flex-wrap:wrap;align-items:center;gap:8px}
.inline-filter select{min-width:200px;width:auto}

/* Booking calendar */
.calendar-toolbar{display:flex;flex-wrap:wrap;align-items:center;gap:10px;padding:12px 18px;border-bottom:1px solid var(--line);background:#fbfcfd}
.calendar-toolbar__nav{display:flex;align-items:center;gap:8px}
.calendar-toolbar__nav strong{font-size:13.5px;letter-spacing:-.01em;min-width:130px;text-align:center}
.calendar-scroll{overflow-x:auto;-webkit-overflow-scrolling:touch}
.booking-calendar{min-width:760px;padding:14px 18px 18px}
.calendar-weekdays{display:grid;grid-template-columns:repeat(7,minmax(0,1fr));gap:6px;margin-bottom:6px}
.calendar-weekdays div{padding:4px 6px;font-size:10.5px;font-weight:750;letter-spacing:.07em;text-transform:uppercase;color:var(--muted);text-align:center}
.calendar-days{display:grid;grid-template-columns:repeat(7,minmax(0,1fr));gap:6px}
.cal-cell{min-height:96px;border:1px solid var(--line);border-radius:9px;background:#fff;padding:7px;display:flex;flex-direction:column;gap:5px}
.cal-cell.is-blank{border:0;background:transparent;min-height:0}
.cal-cell.is-today{border-color:var(--accent);box-shadow:0 0 0 2px var(--accent-soft)}
.cal-cell.has-items{background:#fbfdfc}
.cal-cell__num{font-size:11.5px;font-weight:750;color:var(--muted);font-variant-numeric:tabular-nums}
.cal-cell.is-today .cal-cell__num{color:var(--accent-dark)}
.cal-cell__items{display:flex;flex-direction:column;gap:4px;min-width:0}
.cal-chip{display:flex;flex-direction:column;gap:1px;padding:5px 7px;border-radius:6px;text-decoration:none;background:var(--accent-soft);color:var(--accent-dark);border:1px solid #cde9e3;font-size:11px;line-height:1.3;min-width:0}
.cal-chip:hover{background:#d7eee8}
.cal-chip.cancelled{background:#fdecea;color:#b00020;border-color:#f3c6c2}
.cal-chip__time{font-weight:750;font-variant-numeric:tabular-nums}
.cal-chip__name{white-space:nowrap;overflow:hidden;text-overflow:ellipsis;font-weight:600}
@media(max-width:640px){.calendar-toolbar{padding:12px 14px}.booking-calendar{padding:12px 14px 14px}}

/* Page builder */
.builder{display:grid;grid-template-columns:minmax(0,1fr) 320px;gap:20px;align-items:start}
.builder__main{min-width:0}
.builder__side{position:sticky;top:74px;display:grid;gap:16px}
.block-card{background:#fff;border:1px solid var(--line);border-radius:var(--radius);margin-bottom:14px;overflow:hidden}
.block-card.is-off{opacity:.62}
.block-card__head{display:flex;align-items:center;gap:10px;padding:11px 14px;background:#f8f9fa;border-bottom:1px solid var(--line)}
.block-card__type{font-weight:750;font-size:13px}
.block-card__handle{color:var(--muted);font-size:15px;letter-spacing:1px}
.block-card__tools{margin-left:auto;display:flex;gap:5px;align-items:center}
.icon-btn{display:inline-flex;align-items:center;justify-content:center;width:30px;height:30px;border:1px solid var(--line-strong);background:#fff;border-radius:7px;cursor:pointer;color:var(--ink);font-size:13px;text-decoration:none}
.icon-btn:hover{background:#eef0f2}
.icon-btn.danger{color:var(--danger-ink)}
.block-card__body{padding:16px}
.field-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:13px}
.field-grid .span-2{grid-column:1/-1}
.field label{display:flex;gap:6px;align-items:center}
.field .type-tag{font-size:9.5px;font-weight:700;color:#8a93a0;background:#f1f3f5;padding:1px 5px;border-radius:4px;text-transform:uppercase;letter-spacing:.05em}
.media-field{display:flex;gap:8px}
.media-field input{flex:1}
.media-field .btn{white-space:nowrap}
.repeater{margin-top:16px;border-top:1px dashed var(--line-strong);padding-top:14px}
.repeater__head{display:flex;align-items:center;gap:10px;margin-bottom:10px}
.repeater__title{font-size:12px;font-weight:750;text-transform:uppercase;letter-spacing:.06em;color:var(--muted)}
.repeater__list{display:grid;gap:10px}
.item-row{border:1px solid var(--line);border-radius:10px;padding:12px;background:#fbfbfc;position:relative}
.item-row__head{display:flex;align-items:center;justify-content:space-between;margin-bottom:8px}
.item-row__num{font-size:11px;font-weight:750;color:var(--muted);text-transform:uppercase;letter-spacing:.06em}
.item-row .field-grid{gap:9px}
.item-row .field label{font-size:11.5px}
.item-row textarea{min-height:64px}
.item-row__remove{border:0;background:transparent;color:var(--danger-ink);cursor:pointer;font-size:12px;font-weight:650;padding:2px 4px}
.add-block select{flex:1}
.side-card{background:#fff;border:1px solid var(--line);border-radius:var(--radius);padding:16px}
.side-card h3{margin:0 0 12px;font-size:14px}
.side-card .field{margin-bottom:12px}
.side-card .field:last-child{margin-bottom:0}
.checkbox-row{display:flex;align-items:center;gap:8px}
.checkbox-row input{width:auto}
.checkbox-row label{margin:0}
.builder-empty{padding:28px;text-align:center;border:1px dashed var(--line-strong);border-radius:12px;color:var(--muted);background:#fff}

/* Media */
.media-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:14px}
.media-card{border:1px solid var(--line);border-radius:10px;overflow:hidden;background:#fff}
.media-card__thumb{aspect-ratio:4/3;background:#f0f2f4;display:grid;place-items:center;overflow:hidden}
.media-card__thumb img{width:100%;height:100%;object-fit:cover}
.media-card__body{padding:10px}
.media-card__name{font-size:12px;font-weight:650;word-break:break-all}
.media-card__meta{font-size:11px;color:var(--muted);margin:2px 0 8px}
.media-card__actions{display:flex;gap:6px;flex-wrap:wrap}
.copy-input{font-size:11px;padding:6px 8px}
.upload-box{border:2px dashed var(--line-strong);border-radius:12px;padding:22px;text-align:center;background:#fbfbfc}
.upload-box input[type=file]{max-width:100%}

/* Confirm dialog */
.confirm-dialog{border:0;border-radius:14px;padding:0;width:min(440px,calc(100% - 32px));background:#fff;color:var(--ink);box-shadow:0 24px 80px #0004}
.confirm-dialog::backdrop{background:#0b1210b8}
.confirm-dialog__body{padding:22px 22px 18px}
.confirm-dialog h2{margin:0 0 6px;font-size:17px;letter-spacing:-.01em}
.confirm-dialog p{margin:0;color:var(--muted);font-size:13.5px;line-height:1.55}
.confirm-dialog__actions{display:flex;justify-content:flex-end;gap:8px;padding:14px 22px;border-top:1px solid var(--line);background:#fbfcfd}

/* Modal media picker */
.modal[hidden]{display:none}
.modal{position:fixed;inset:0;background:#0b1210b8;z-index:100;display:flex;align-items:center;justify-content:center;padding:20px}
.modal__panel{background:#fff;border-radius:14px;width:min(860px,100%);max-height:86vh;display:flex;flex-direction:column;overflow:hidden;box-shadow:0 24px 80px #0004}
.modal__head{display:flex;align-items:center;padding:14px 18px;border-bottom:1px solid var(--line)}
.modal__head strong{font-size:15px}
.modal__head .icon-btn{margin-left:auto}
.modal__body{padding:18px;overflow:auto}
.modal__foot{padding:12px 18px;border-top:1px solid var(--line);display:flex;justify-content:space-between;align-items:center;gap:10px}
.pick-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(130px,1fr));gap:10px}
.pick-item{border:1px solid var(--line);border-radius:9px;overflow:hidden;background:#f7f8f9;cursor:pointer;padding:0;aspect-ratio:4/3}
.pick-item:hover{border-color:var(--accent);outline:2px solid #b8ddd7}
.pick-item img{width:100%;height:100%;object-fit:cover;display:block}

/* Settings */
.settings-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:14px}
.settings-grid .span-2{grid-column:1/-1}
.two-col{display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:18px;align-items:start}
.detail-list{display:grid;grid-template-columns:120px 1fr;gap:10px 16px;margin:0;font-size:13.5px}
.detail-list dt{color:var(--muted);font-weight:600}
.detail-list dd{margin:0;color:var(--ink);min-width:0;overflow-wrap:anywhere}
.detail-list dd a{color:var(--accent);text-decoration:none}
.detail-list dd a:hover{text-decoration:underline}

@media(max-width:1000px){
  .builder{grid-template-columns:1fr}
  .builder__side{position:static}
}
@media(max-width:860px){
  .sidebar{position:fixed;left:0;top:0;transform:translateX(-100%);transition:transform .2s ease;box-shadow:0 20px 60px #0005}
  .sidebar.is-open{transform:none}
  .topbar__toggle{display:inline-flex}
  .container{padding:0 16px;margin:18px auto}
  .field-grid{grid-template-columns:1fr}
  .page-head{align-items:flex-start}
  .page-head h2{font-size:22px}
  .row-actions{justify-content:flex-start}
  .data-table{min-width:680px}
  .sidebar-backdrop{position:fixed;inset:0;background:#00000055;z-index:35;display:none}
  .sidebar-backdrop.is-open{display:block}
}
@media(max-width:640px){
  .topbar__crumb{display:none}
  .topbar__actions .btn:not(.primary){display:none}
  .page-head{gap:12px}
  .panel__head{padding:13px 14px}
  .panel__body{padding:14px}
  .panel__foot{padding:12px 14px}
  .data-table{min-width:0}
  .data-table thead{display:none}
  .data-table,.data-table tbody,.data-table tr,.data-table td{display:block;width:100%}
  .data-table tbody{padding:10px}
  .data-table tr{border:1px solid var(--line);border-radius:10px;margin-bottom:10px;background:#fff}
  .data-table tr:last-child{margin-bottom:0}
  .data-table td{border:0;padding:8px 14px}
  .data-table td::before{content:attr(data-label);display:block;font-size:10px;font-weight:750;letter-spacing:.06em;text-transform:uppercase;color:var(--muted);margin-bottom:3px}
  .data-table td:first-child{padding-top:12px}
  .data-table td:first-child::before,.data-table td:last-child::before{display:none}
  .data-table td:last-child{padding-bottom:12px}
  .data-table tbody tr:hover td{background:transparent}
  .data-table .row-actions{justify-content:flex-start}
  .table-wrap{overflow:visible}
}
</style>
</head>
<body>
<?php if (!empty($_SESSION['platform_impersonator'])): ?>
  <div class="impersonate-bar">
    <span>Anda masuk sebagai <strong><?= h($__siteName) ?></strong> melalui panel master.</span>
    <a href="/master/stop-impersonate.php">← Kembali ke master</a>
  </div>
<?php endif; ?>
<div class="shell">
  <aside class="sidebar" id="sidebar">
    <a class="sidebar__brand" href="index.php">
      <span class="dot"><?= h(mb_strtoupper(mb_substr($__siteName, 0, 1))) ?></span>
      <span><?= h($__siteName) ?><small><?= h($__plan['label']) ?> · <?= $__isTrial ? max(0, $__trialLeft) . ' hari trial' : 'Panel Admin' ?></small></span>
    </a>
    <nav class="sidebar__nav">
      <div class="sidebar__label">Operasional</div>
      <a class="sidebar__link <?= $__is(['index.php']) ?>" href="index.php">
        <svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7" rx="1"></rect><rect x="14" y="3" width="7" height="7" rx="1"></rect><rect x="3" y="14" width="7" height="7" rx="1"></rect><rect x="14" y="14" width="7" height="7" rx="1"></rect></svg>
        Dashboard
      </a>
      <a class="sidebar__link <?= $__is(['bookings.php']) ?>" href="bookings.php">
        <svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
        Booking
      </a>
      <a class="sidebar__link <?= $__is(['embed.php']) ?>" href="embed.php">
        <svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="4" width="20" height="16" rx="2"></rect><path d="M10 9l5 3-5 3V9z"></path></svg>
        Embed Booking
      </a>
      <a class="sidebar__link <?= $__is(['services.php']) ?>" href="services.php">
        <svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 7h-9"></path><path d="M14 17H5"></path><circle cx="17" cy="17" r="3"></circle><circle cx="7" cy="7" r="3"></circle></svg>
        Tipe Booking
      </a>
      <a class="sidebar__link <?= $__is(['booking-services.php']) ?>" href="booking-services.php">
        <svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="12 2 2 7 12 12 22 7 12 2"></polygon><polyline points="2 17 12 22 22 17"></polyline><polyline points="2 12 12 17 22 12"></polyline></svg>
        Layanan
      </a>
      <a class="sidebar__link <?= $__is(['form-fields.php']) ?>" href="form-fields.php">
        <svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 11l3 3L22 4"></path><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"></path></svg>
        Form Booking
      </a>
      <a class="sidebar__link <?= $__is(['calendar.php']) ?>" href="calendar.php">
        <svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2"></rect><line x1="3" y1="10" x2="21" y2="10"></line><path d="M8 14h.01M12 14h.01M16 14h.01M8 18h.01M12 18h.01"></path></svg>
        Integrasi Google
      </a>

      <div class="sidebar__label">Konten</div>
      <a class="sidebar__link <?= $__is(['pages.php', 'page-edit.php']) ?>" href="pages.php">
        <svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="8" y1="13" x2="16" y2="13"></line><line x1="8" y1="17" x2="13" y2="17"></line></svg>
        Halaman
      </a>
      <a class="sidebar__link <?= $__is(['posts.php', 'post-edit.php']) ?>" href="posts.php">
        <svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 22h16a2 2 0 0 0 2-2V4a2 2 0 0 0-2-2H8a2 2 0 0 0-2 2v16a2 2 0 0 1-4 0V9"></path><path d="M18 14h-8"></path><path d="M15 18h-5"></path><path d="M10 6h8v4h-8V6z"></path></svg>
        Blog
      </a>
      <a class="sidebar__link <?= $__is(['media.php']) ?>" href="media.php">
        <svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2"></rect><circle cx="8.5" cy="8.5" r="1.5"></circle><polyline points="21 15 16 10 5 21"></polyline></svg>
        Media
      </a>
      <a class="sidebar__link <?= $__is(['settings.php']) ?>" href="settings.php">
        <svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="3"></circle><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.6 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.6h.09A1.65 1.65 0 0 0 10 3.09V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9v.09a1.65 1.65 0 0 0 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"></path></svg>
        Pengaturan
      </a>
      <a class="sidebar__link <?= $__is(['billing.php']) ?>" href="billing.php">
        <svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="5" width="20" height="14" rx="2"></rect><line x1="2" y1="10" x2="22" y2="10"></line></svg>
        Langganan
      </a>
    </nav>
    <div class="sidebar__foot">
      <a href="<?= h($__publicUrl) ?>" target="_blank" rel="noopener">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"></path><polyline points="15 3 21 3 21 9"></polyline><line x1="10" y1="14" x2="21" y2="3"></line></svg>
        Lihat situs
      </a>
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
        <span class="topbar__crumb"><?= h($__siteName) ?> · <?= h($__plan['label']) ?></span>
        <div class="topbar__actions">
          <a class="btn small" href="<?= h($__publicUrl) ?>" target="_blank" rel="noopener">Lihat situs</a>
          <a class="btn small primary" href="<?= h(App\Cms::bookingUrl()) ?>" target="_blank" rel="noopener">Halaman booking</a>
        </div>
      </div>
    </header>
    <div class="container">

<div class="modal" id="mediaModal" hidden>
  <div class="modal__panel" role="dialog" aria-modal="true" aria-label="Pilih media">
    <div class="modal__head">
      <strong>Pilih media</strong>
      <button type="button" class="icon-btn" data-media-close aria-label="Tutup">×</button>
    </div>
    <div class="modal__body">
      <?php $__media = App\Cms::media(); ?>
      <?php if (!$__media): ?>
        <div class="empty">Belum ada media. Unggah gambar terlebih dahulu di Media Library.</div>
      <?php else: ?>
        <div class="pick-grid">
          <?php foreach ($__media as $__m): ?>
            <button type="button" class="pick-item" data-media-pick="<?= h(App\Cms::mediaUrl('uploads/' . $__m['filename'])) ?>" title="<?= h($__m['original_name']) ?>">
              <img src="<?= h(App\Cms::mediaUrl('uploads/' . $__m['filename'])) ?>" alt="<?= h($__m['alt'] ?: $__m['original_name']) ?>" loading="lazy">
            </button>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
    <div class="modal__foot">
      <span class="muted">Klik gambar untuk memilih.</span>
      <a class="btn small" href="media.php">Buka Media Library</a>
    </div>
  </div>
</div>
