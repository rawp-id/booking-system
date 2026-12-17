<?php
declare(strict_types=1);
require_once __DIR__ . '/_init.php';
requireAdmin();

$__nav = basename($_SERVER['SCRIPT_NAME'] ?? '');
$__is = static fn(array $names): string => in_array($__nav, $names, true) ? 'is-active' : '';
$__siteName = App\Cms::setting('site_name', env('APP_NAME', 'Booking Appointment'));
$__business = currentBusiness();
$__planKey = (string)($__business['plan'] ?? 'trial');
$__plan = App\Saas::plan($__planKey);
$__isTrial = $__planKey === 'trial';
$__trialLeft = $__business ? App\Saas::trialDaysLeft($__business) : 0;
$__publicUrl = App\Tenant::url('');
$__user = currentUser();
$__ownerName = trim((string)($__user['name'] ?? '')) ?: 'Admin';
$__isBooking = in_array($__nav, ['bookings.php', 'booking-view.php', 'services.php', 'booking-services.php', 'form-fields.php', 'embed.php'], true);
if (!function_exists('adminActionIcon')) {
    function adminActionIcon(string $name): string
    {
        $paths = [
            'edit' => '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/>',
            'view' => '<path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/>',
            'video' => '<rect x="2" y="6" width="14" height="12" rx="2"/><path d="m22 8-6 4 6 4V8Z"/>',
            'video-plus' => '<rect x="2" y="6" width="14" height="12" rx="2"/><path d="m22 8-6 4 6 4V8Z"/><path d="M9 10v4M7 12h4"/>',
            'calendar' => '<rect x="3" y="4" width="18" height="17" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
            'trash' => '<path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="M19 6l-1 14H6L5 6"/><path d="M10 11v5M14 11v5"/>',
            'copy' => '<rect x="9" y="9" width="12" height="12" rx="2"/><path d="M5 15V5a2 2 0 0 1 2-2h10"/>',
            'external' => '<path d="M15 3h6v6"/><path d="M10 14 21 3"/><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/>',
            'link' => '<path d="M10 13a5 5 0 0 0 7.1 0l2-2A5 5 0 0 0 12 4l-1.1 1.1"/><path d="M14 11a5 5 0 0 0-7.1 0l-2 2A5 5 0 0 0 12 20l1.1-1.1"/>',
            'sliders' => '<path d="M4 21v-7M4 10V3M12 21v-9M12 8V3M20 21v-5M20 12V3M1 14h6M9 8h6M17 16h6"/>',
            'inbox' => '<path d="M22 12h-6l-2 3h-4l-2-3H2"/><path d="M5.45 5.11 2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11Z"/>',
            'flag' => '<path d="M4 22V4"/><path d="M4 4h13l-2 4 2 4H4"/>',
            'code' => '<path d="m16 18 6-6-6-6"/><path d="m8 6-6 6 6 6"/>',
            'list' => '<path d="M8 6h13M8 12h13M8 18h13"/><path d="M3 6h.01M3 12h.01M3 18h.01"/>',
            'plus' => '<path d="M12 5v14M5 12h14"/>',
            'check' => '<path d="m5 13 4 4L19 7"/>',
            'up' => '<path d="m6 15 6-6 6 6"/>',
            'down' => '<path d="m6 9 6 6 6-6"/>',
            'close' => '<path d="M18 6 6 18M6 6l12 12"/>',
            'image' => '<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="m21 15-5-5L5 21"/>',
            'upload' => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m17 8-5-5-5 5"/><path d="M12 3v12"/>',
        ];
        $inner = $paths[$name] ?? $paths['check'];
        return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $inner . '</svg>';
    }
}
if (!function_exists('adminImageUrl')) {
    function adminImageUrl(?string $value): string
    {
        $value = trim((string)$value);
        if ($value === '') {
            return '';
        }
        if (preg_match('#^(https?:)?//#i', $value) || str_starts_with($value, '/') || preg_match('#^data:image/#i', $value)) {
            return $value;
        }
        if (str_starts_with($value, 'uploads/')) {
            return App\Cms::mediaUrl($value);
        }
        if (preg_match('~^b\d+/~', $value)) {
            return App\Cms::mediaUrl('uploads/' . $value);
        }
        return App\Tenant::url($value);
    }
}
if (!function_exists('adminImageField')) {
    function adminImageField(string $id, string $name, string $value, string $uploadName, ?string $preview = null): string
    {
        $preview = $preview ?? adminImageUrl($value);
        $hasPreview = $preview !== '';
        $html = '<div class="image-field" data-image-field data-upload-base="' . h(App\Cms::publicBase() . '/uploads/') . '" data-site-base="' . h(App\Tenant::url('')) . '">';
        $html .= '<div class="image-field__thumb" data-image-thumb>';
        $html .= '<span class="image-field__placeholder" data-image-placeholder' . ($hasPreview ? ' hidden' : '') . '>' . adminActionIcon('image') . '</span>';
        $html .= '<img' . ($hasPreview ? ' src="' . h($preview) . '"' : '') . ' alt="" data-image-preview' . ($hasPreview ? '' : ' hidden') . '>';
        $html .= '</div>';
        $html .= '<div class="image-field__control">';
        $html .= '<div class="image-field__line">';
        $html .= '<input id="' . h($id) . '" name="' . h($name) . '" value="' . h($value) . '" placeholder="Tempel link gambar atau upload" autocomplete="off" data-image-url>';
        $html .= '<label class="btn small image-field__upload" title="Upload gambar">' . adminActionIcon('upload') . '<span>Upload</span>';
        $html .= '<input type="file" name="' . h($uploadName) . '" accept="image/jpeg,image/png,image/webp,image/gif" data-image-file>';
        $html .= '</label>';
        $html .= '</div>';
        $html .= '<div class="image-field__hint">Tempel link gambar atau upload file (JPG, PNG, WEBP, GIF, maks. 5 MB).</div>';
        $html .= '<div class="image-field__picked" data-image-picked hidden></div>';
        $html .= '</div></div>';
        return $html;
    }
}
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Admin | <?= h($__siteName) ?></title>
<style>
@font-face{
  font-family:"DM Sans";font-style:normal;font-weight:100 900;font-display:swap;
  src:url("assets/fonts/dm-sans-latin.woff2") format("woff2");
}
:root{
  --page:#a4a9b5;--canvas:#151519;--card:#232229;--card-dark:#211f27;--inner:#3a3844;
  --line:#2e2d37;--line-strong:#3b3946;--text:#f4f3f8;--muted:#a6a4b2;
  --pink:#e83b81;--blue:#1a76fb;--indigo:#424df8;--green:#22c55e;--orange:#ff8a3d;
  --ink:#f4f3f8;--bg:#151519;--accent:#1a76fb;--accent-dark:#0f63e0;--accent-soft:#1a76fb26;
  --brand:#1a76fb;--radius:18px;--sidebar:#151519;--input:#3b3946;
  --shadow:0 1px 2px #00000033;
  color-scheme:dark;
}
*{box-sizing:border-box}
html,body{margin:0}
body{
  min-height:100vh;color:var(--text);
  background:
    radial-gradient(1200px 640px at 8% -12%,rgba(26,118,251,.18),transparent 62%),
    radial-gradient(960px 560px at 94% -8%,rgba(232,59,129,.13),transparent 60%),
    radial-gradient(980px 660px at 50% 116%,rgba(66,77,248,.14),transparent 65%),
    var(--canvas);
  background-attachment:fixed;
  font:400 14px/1.45 "DM Sans",system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;
  -webkit-font-smoothing:antialiased;text-rendering:optimizeLegibility;
}
a{color:inherit;text-decoration:none}
button,input,select,textarea{font:inherit}
:where(a,button,input,select,textarea,summary):focus-visible{outline:2px solid #7aa7ff;outline-offset:2px}
code{font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:11.5px;background:#2d2c36;border:1px solid #3b3946;color:#d8d6e2;padding:1px 5px;border-radius:5px}
.impersonate-bar{display:flex;align-items:center;justify-content:center;gap:14px;flex-wrap:wrap;background:#312e81;color:#e7e9ff;font-size:12.5px;padding:8px 16px}
.impersonate-bar strong{color:#fff}
.impersonate-bar a{color:#fff;font-weight:700;text-decoration:none;border:1px solid #ffffff55;padding:4px 10px;border-radius:999px}
.impersonate-bar a:hover{background:#ffffff1a}

.app{width:100%;min-height:100vh;display:flex;flex-direction:column;gap:18px;padding:22px 26px 18px;position:relative}

/* Top navigation */
.topnav{display:grid;grid-template-columns:minmax(0,1fr) auto minmax(0,1fr);align-items:center;gap:16px;position:sticky;top:0;z-index:40;padding:10px 0;margin:-10px 0}
.topnav::before{content:"";position:absolute;inset:0 -26px;z-index:-1;background:rgba(21,21,25,.82);backdrop-filter:blur(22px) saturate(150%);-webkit-backdrop-filter:blur(22px) saturate(150%);border-bottom:1px solid rgba(255,255,255,.09);opacity:0;transition:opacity .18s ease;pointer-events:none}
.topnav.is-stuck::before{opacity:1}
.brand{flex:0 0 auto;max-width:230px;font-size:20px;font-weight:700;letter-spacing:-.03em;color:#fff;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.brand:hover{opacity:.86}
.topnav__menu{margin:0;justify-self:center;display:flex;align-items:center;gap:2px;padding:4px;background:rgba(38,37,47,.5);border:1px solid rgba(255,255,255,.11);border-radius:999px;backdrop-filter:blur(20px) saturate(150%);-webkit-backdrop-filter:blur(20px) saturate(150%);box-shadow:inset 0 1px 0 rgba(255,255,255,.10),0 12px 34px rgba(0,0,0,.32)}
.topnav__link{padding:8px 18px;border-radius:999px;font-size:12.5px;font-weight:500;color:#c7c5d0;white-space:nowrap;transition:background .15s ease,color .15s ease}
.topnav__link:hover{color:#fff;background:rgba(255,255,255,.08)}
.topnav__link.is-active{background:rgba(255,255,255,.14);color:#fff;box-shadow:inset 0 1px 0 rgba(255,255,255,.20)}
.nav-more{position:relative}
.nav-more summary{list-style:none;display:inline-flex;align-items:center;gap:4px;cursor:pointer}
.nav-more summary::-webkit-details-marker{display:none}
.nav-more summary svg{width:10px;height:10px;opacity:.8;transition:transform .15s ease}
.nav-more[open] summary svg{transform:rotate(180deg)}
.nav-more__panel{position:absolute;right:0;top:calc(100% + 12px);width:224px;background:rgba(32,31,39,.72);backdrop-filter:blur(26px) saturate(160%);-webkit-backdrop-filter:blur(26px) saturate(160%);border:1px solid rgba(255,255,255,.13);border-radius:14px;padding:8px;box-shadow:0 24px 60px rgba(0,0,0,.55),inset 0 1px 0 rgba(255,255,255,.10);z-index:30;display:grid;gap:1px}
.nav-booking .nav-more__panel{left:0;right:auto;width:196px}
.nav-more__item{display:flex;align-items:center;justify-content:space-between;gap:8px;padding:8px 10px;border-radius:8px;font-size:12.5px;font-weight:500;color:#dad8e3}
.nav-more__item:hover{background:rgba(255,255,255,.09);color:#fff}
.nav-more__item.is-active{background:rgba(255,255,255,.14);color:#fff}
.nav-more__item small{font-size:9.5px;color:#9c9aa9;font-weight:500}
.booking-tabs{display:flex;flex-wrap:wrap;gap:4px;padding:4px;margin-bottom:16px;max-width:100%;width:fit-content;background:rgba(255,255,255,.055);border:1px solid rgba(255,255,255,.11);border-radius:999px;backdrop-filter:blur(14px);-webkit-backdrop-filter:blur(14px);box-shadow:inset 0 1px 0 rgba(255,255,255,.08)}
.booking-tabs a{display:inline-flex;align-items:center;gap:7px;padding:8px 15px;border-radius:999px;font-size:12px;font-weight:600;color:#b1afbc;white-space:nowrap;text-decoration:none;transition:background .15s ease,color .15s ease}
.booking-tabs a:hover{color:#fff;background:rgba(255,255,255,.07)}
.booking-tabs a.is-active{background:rgba(255,255,255,.16);color:#fff;box-shadow:inset 0 1px 0 rgba(255,255,255,.22)}
.booking-tabs svg{width:13px;height:13px;opacity:.85}
.topnav__actions{margin-left:0;justify-self:end;display:flex;align-items:center;gap:8px;flex:0 0 auto}
.icon-circle{width:38px;height:38px;border-radius:50%;display:grid;place-items:center;border:1px solid rgba(255,255,255,.13);background:rgba(255,255,255,.055);color:#dedce7;backdrop-filter:blur(14px) saturate(140%);-webkit-backdrop-filter:blur(14px) saturate(140%);box-shadow:inset 0 1px 0 rgba(255,255,255,.12);transition:background .15s ease,border-color .15s ease,color .15s ease}
.icon-circle:hover{background:rgba(255,255,255,.13);border-color:rgba(255,255,255,.24);color:#fff}
.icon-circle svg{width:16px;height:16px}
.avatar-menu{position:relative}
.avatar-menu summary{list-style:none}
.avatar-menu summary::-webkit-details-marker{display:none}
.avatar{width:38px;height:38px;border-radius:50%;display:grid;place-items:center;background:linear-gradient(135deg,#ffd45e 0%,#ff9a3d 48%,#e83b81 100%);color:#1b1408;font-weight:700;font-size:14px;border:2px solid rgba(255,255,255,.22);box-shadow:0 0 0 3px rgba(255,255,255,.06),inset 0 1px 0 rgba(255,255,255,.40);cursor:pointer;flex:0 0 auto}
.avatar-menu__panel{position:absolute;right:0;top:calc(100% + 10px);width:224px;background:rgba(32,31,39,.72);backdrop-filter:blur(26px) saturate(160%);-webkit-backdrop-filter:blur(26px) saturate(160%);border:1px solid rgba(255,255,255,.13);border-radius:14px;padding:8px;box-shadow:0 24px 60px rgba(0,0,0,.55),inset 0 1px 0 rgba(255,255,255,.10);z-index:30}
.avatar-menu__head{padding:8px 10px 10px;border-bottom:1px solid rgba(255,255,255,.09);margin-bottom:6px}
.avatar-menu__head strong{display:block;font-size:12.5px;color:#fff}
.avatar-menu__head span{display:block;font-size:11px;color:var(--muted);overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.avatar-menu__head em{display:block;font-style:normal;font-size:10px;color:#9c9aa9;margin-top:3px}
.avatar-menu__item{display:flex;align-items:center;gap:8px;padding:8px 10px;border-radius:8px;font-size:12.5px;font-weight:500;color:#dad8e3}
.avatar-menu__item:hover{background:rgba(255,255,255,.09);color:#fff}
.avatar-menu__item svg{width:14px;height:14px;opacity:.85}
.avatar-menu__item.danger{color:#ff9e9e}
.avatar-menu__item.danger:hover{background:#3a2631;color:#ffc4c4}

/* Page container */
.container{width:100%;max-width:1280px;margin:0 auto;flex:1 1 auto;min-width:0}
.appfoot{padding:4px 0 6px;color:#7d7b8a;font-size:11.5px;text-align:center}

/* Typography */
h2{margin:0 0 6px;font-size:clamp(22px,2vw,28px);line-height:1.15;font-weight:500;letter-spacing:-.03em;color:#f5f4f8}
h3{margin:0 0 12px;font-size:14px;font-weight:500;letter-spacing:-.01em;color:#f2f1f6}
.sub{margin:0 0 20px;color:var(--muted);font-size:12.5px}
.muted{color:var(--muted);font-size:13px}
.help{color:#8f8d9c;font-size:11.5px;line-height:1.45;margin-top:5px}

/* Cards, panels */
.card{background:linear-gradient(145deg,rgba(255,255,255,.11) 0%,rgba(255,255,255,.04) 42%,rgba(255,255,255,.02) 100%);border:1px solid rgba(255,255,255,.13);border-radius:var(--radius);padding:20px;margin-bottom:18px;backdrop-filter:blur(24px) saturate(160%);-webkit-backdrop-filter:blur(24px) saturate(160%);box-shadow:0 18px 48px rgba(0,0,0,.30),inset 0 1px 0 rgba(255,255,255,.16)}
.panel{background:linear-gradient(145deg,rgba(255,255,255,.11) 0%,rgba(255,255,255,.04) 42%,rgba(255,255,255,.02) 100%);border:1px solid rgba(255,255,255,.13);border-radius:var(--radius);backdrop-filter:blur(24px) saturate(160%);-webkit-backdrop-filter:blur(24px) saturate(160%);box-shadow:0 18px 48px rgba(0,0,0,.30),inset 0 1px 0 rgba(255,255,255,.16);margin-bottom:18px;overflow:hidden}
.panel__head{display:flex;flex-wrap:wrap;align-items:center;gap:12px;padding:15px 18px;border-bottom:1px solid rgba(255,255,255,.08);background:rgba(255,255,255,.035)}
.panel__head h3{margin:0;font-size:15px;letter-spacing:-.01em;color:#f2f1f6}
.panel__head .spacer{flex:1}
.panel__body{padding:18px}
.panel__body--flush{padding:0}
.panel__foot{display:flex;flex-wrap:wrap;gap:8px;justify-content:flex-end;padding:13px 18px;border-top:1px solid rgba(255,255,255,.08);background:rgba(255,255,255,.025)}
.page-head{display:flex;flex-wrap:wrap;align-items:flex-end;justify-content:space-between;gap:16px;margin-bottom:22px}
.page-head__main{min-width:0}
.page-head h2{font-size:clamp(22px,2vw,28px);margin:0}
.page-head .sub{margin:7px 0 0;max-width:70ch}
.page-head__actions{display:flex;flex-wrap:wrap;gap:8px;align-items:center}
.page-title-row{display:flex;flex-wrap:wrap;gap:12px;align-items:flex-start;justify-content:space-between;margin-bottom:4px}
.page-title-row .sub{margin-bottom:0}
.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:14px}
.stat{background:linear-gradient(145deg,rgba(255,255,255,.11) 0%,rgba(255,255,255,.04) 42%,rgba(255,255,255,.02) 100%);border:1px solid rgba(255,255,255,.13);border-radius:var(--radius);padding:18px;backdrop-filter:blur(24px) saturate(160%);-webkit-backdrop-filter:blur(24px) saturate(160%);box-shadow:inset 0 1px 0 rgba(255,255,255,.16)}
.stat .v{font-size:28px;font-weight:600;color:var(--blue);letter-spacing:-.02em}
.stat .l{color:var(--muted);font-size:12.5px;margin-top:2px}

/* Buttons */
.btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;min-height:38px;padding:8px 15px;border:1px solid rgba(255,255,255,.13);border-radius:999px;background:rgba(255,255,255,.07);color:#e9e7f0;text-decoration:none;font-size:12.5px;font-weight:600;cursor:pointer;line-height:1.2;white-space:nowrap;backdrop-filter:blur(12px);-webkit-backdrop-filter:blur(12px);box-shadow:inset 0 1px 0 rgba(255,255,255,.10);transition:background .15s ease,border-color .15s ease,color .15s ease,transform .15s ease}
.btn:hover{background:rgba(255,255,255,.14);border-color:rgba(255,255,255,.24);color:#fff}
.btn:active{transform:translateY(.5px)}
.btn.primary{background:linear-gradient(180deg,#2f84ff,#1a76fb);color:#fff;border-color:rgba(140,190,255,.55);box-shadow:inset 0 1px 0 rgba(255,255,255,.35),0 8px 22px rgba(26,118,251,.32)}
.btn.primary:hover{background:linear-gradient(180deg,#4692ff,#2580ff);border-color:rgba(160,205,255,.7)}
.btn.danger{color:#ffb1b1;border-color:rgba(232,59,129,.45);background:rgba(232,59,129,.16)}
.btn.danger:hover{background:rgba(232,59,129,.28);border-color:rgba(232,59,129,.65);color:#ffd0d0}
.btn.small{min-height:30px;padding:5px 11px;font-size:11.5px}
.btn.ghost{border-color:transparent;background:transparent;box-shadow:none;color:#c7c5d0}
.btn.ghost:hover{background:rgba(255,255,255,.09);color:#fff}
.btn:disabled{opacity:.5;cursor:not-allowed}
.actions-row{display:flex;gap:8px;flex-wrap:wrap;align-items:center}
.row-actions{display:flex;flex-wrap:wrap;gap:6px;justify-content:flex-end}
.row-actions form{display:inline;margin:0}
.btn.small.icon{width:30px;min-height:30px;padding:0;flex:0 0 auto}
.btn.icon{width:32px;min-height:32px;padding:0;flex:0 0 auto}
.btn.icon svg{width:14px;height:14px}

/* Forms */
.form-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:14px}
.field{min-width:0}
label,.field__label{display:block;font-size:12.5px;font-weight:600;margin-bottom:6px;color:#e6e4ee}
.field__label .req,.req{color:#ff9e9e;margin-left:2px}
.field__hint{color:#8f8d9c;font-size:11.5px;line-height:1.45;margin-top:5px}
.field--full{grid-column:1/-1}
input,select,textarea{width:100%;padding:9px 11px;border:1px solid rgba(255,255,255,.12);border-radius:10px;font:inherit;font-size:13px;background:rgba(255,255,255,.045);color:var(--text);box-shadow:inset 0 1px 0 rgba(255,255,255,.06);transition:border-color .15s ease,box-shadow .15s ease,background .15s ease}
input:hover,select:hover,textarea:hover{background:rgba(255,255,255,.065)}
select option{background:#1a191f;color:var(--text)}
input:focus,select:focus,textarea:focus{outline:none;border-color:#7aa7ff;background:rgba(255,255,255,.07);box-shadow:0 0 0 3px rgba(90,108,255,.28),inset 0 1px 0 rgba(255,255,255,.08)}
input::placeholder,textarea::placeholder{color:#777585}
textarea{min-height:90px;resize:vertical}
textarea.code{font:12.5px/1.6 ui-monospace,SFMono-Regular,Menlo,monospace;min-height:180px}
input[readonly]{color:#c9c7d3}
input[type=checkbox],input[type=radio]{width:auto;accent-color:var(--blue)}
input[type=file]{padding:8px;background:rgba(255,255,255,.045)}
input[type=file]::file-selector-button{margin-right:10px;padding:6px 12px;border:1px solid rgba(255,255,255,.13);border-radius:999px;background:rgba(255,255,255,.08);color:#e9e7f0;font:inherit;font-size:12px;font-weight:600;cursor:pointer;box-shadow:inset 0 1px 0 rgba(255,255,255,.10)}
input[type=file]::file-selector-button:hover{background:rgba(255,255,255,.15);color:#fff}
.form-section{display:grid;gap:14px}
.form-section+.form-section{margin-top:22px;padding-top:20px;border-top:1px solid var(--line)}
.form-section__title{margin:0;font-size:11.5px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:var(--muted)}
.form-actions{display:flex;flex-wrap:wrap;align-items:center;gap:8px;margin-top:4px}
.form-actions .spacer{flex:1}
.check{display:flex;align-items:flex-start;gap:9px;padding:10px 12px;border:1px solid rgba(255,255,255,.10);border-radius:11px;background:rgba(255,255,255,.045);backdrop-filter:blur(10px);-webkit-backdrop-filter:blur(10px);box-shadow:inset 0 1px 0 rgba(255,255,255,.07)}
.check input{width:16px;height:16px;flex:0 0 auto;margin-top:2px;accent-color:var(--blue)}
.check span{font-size:12.5px;font-weight:600;line-height:1.4}
.check small{display:block;font-weight:400;color:var(--muted);margin-top:2px}
.checkbox-row{display:flex;align-items:center;gap:8px}
.checkbox-row input{width:auto}
.checkbox-row label{margin:0}

/* Alerts, badges, empty states */
.alert{display:flex;align-items:flex-start;gap:9px;padding:12px 14px;border:1px solid transparent;border-radius:12px;margin-bottom:16px;font-size:12.5px}
.alert svg{flex:0 0 auto;margin-top:1px}
.alert.ok{background:rgba(34,197,94,.10);color:#8ee6b0;border-color:rgba(34,197,94,.30);backdrop-filter:blur(12px);-webkit-backdrop-filter:blur(12px);box-shadow:inset 0 1px 0 rgba(255,255,255,.06)}
.alert.err{background:rgba(232,59,129,.10);color:#ff9e9e;border-color:rgba(232,59,129,.32);backdrop-filter:blur(12px);-webkit-backdrop-filter:blur(12px);box-shadow:inset 0 1px 0 rgba(255,255,255,.06)}
.empty{padding:22px;color:var(--muted);text-align:center;border:1px dashed rgba(255,255,255,.16);border-radius:14px;background:rgba(255,255,255,.03);font-size:12.5px}
.badge{display:inline-block;font-size:10px;padding:3px 9px;border-radius:999px;font-weight:700;text-transform:uppercase;letter-spacing:.04em;box-shadow:inset 0 1px 0 rgba(255,255,255,.25)}
.badge.confirmed,.badge.published{background:rgba(255,255,255,.92);color:#173a1d}
.badge.cancelled,.badge.draft{background:var(--pink);color:#fff}
.badge.home,.badge.online{background:var(--blue);color:#fff}
.badge.offline{background:rgba(255,255,255,.12);color:#d8d6e2}
.badge.pending{background:var(--indigo);color:#fff}
.empty-state{display:grid;justify-items:center;gap:4px;padding:44px 20px;text-align:center}
.empty-state__icon{width:44px;height:44px;border-radius:12px;display:grid;place-items:center;background:rgba(26,118,251,.16);border:1px solid rgba(122,167,255,.25);color:#7aa7ff;box-shadow:inset 0 1px 0 rgba(255,255,255,.12);margin-bottom:8px}
.empty-state h3{margin:0;font-size:15px}
.empty-state p{margin:0;color:var(--muted);font-size:12.5px;max-width:48ch}
.empty-state .btn{margin-top:12px}

/* Toolbar, filters, segmented */
.toolbar{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-bottom:16px}
.toolbar .spacer{flex:1}
.search{max-width:280px}
.pill{display:inline-flex;align-items:center;padding:6px 12px;border-radius:999px;border:1px solid rgba(255,255,255,.12);text-decoration:none;font-size:12px;font-weight:600;background:rgba(255,255,255,.06);backdrop-filter:blur(12px);-webkit-backdrop-filter:blur(12px);box-shadow:inset 0 1px 0 rgba(255,255,255,.10);color:#dddbe6}
.pill:hover{background:rgba(255,255,255,.13);color:#fff}
.pill.active{background:var(--blue);color:#fff;border-color:rgba(140,190,255,.55);box-shadow:inset 0 1px 0 rgba(255,255,255,.3)}
.segmented{display:inline-flex;flex-wrap:wrap;gap:2px;padding:3px;background:rgba(255,255,255,.055);border:1px solid rgba(255,255,255,.11);border-radius:999px;backdrop-filter:blur(12px);-webkit-backdrop-filter:blur(12px);box-shadow:inset 0 1px 0 rgba(255,255,255,.08)}
.segmented a{display:inline-flex;align-items:center;gap:6px;padding:6px 13px;border-radius:999px;text-decoration:none;font-size:12px;font-weight:600;color:#b1afbc;transition:background .15s ease,color .15s ease}
.segmented a:hover{color:#fff}
.segmented a.active{background:rgba(255,255,255,.15);color:#fff;box-shadow:inset 0 1px 0 rgba(255,255,255,.20)}
.segmented .count{font-size:10.5px;font-weight:700;color:#c9c7d3;background:rgba(255,255,255,.10);padding:1px 6px;border-radius:999px}
.segmented a.active .count{background:rgba(26,118,251,.9);color:#fff}
.inline-filter{display:flex;flex-wrap:wrap;align-items:center;gap:8px}
.inline-filter select{min-width:200px;width:auto}

/* Tables */
table{width:100%;border-collapse:collapse}
th,td{text-align:left;padding:10px 12px;border-bottom:1px solid var(--line);vertical-align:middle}
th{font-size:11px;text-transform:uppercase;letter-spacing:.06em;color:var(--muted);background:rgba(255,255,255,.03);font-weight:700}
tr:hover td{background:rgba(255,255,255,.05)}
.table-wrap{overflow-x:auto;-webkit-overflow-scrolling:touch}
.data-table{width:100%;border-collapse:collapse;font-size:12.5px}
.data-table th{padding:11px 14px;text-align:left;font-size:10.5px;text-transform:uppercase;letter-spacing:.07em;color:#9c9aa9;background:rgba(255,255,255,.03);border-bottom:1px solid rgba(255,255,255,.08);font-weight:700;white-space:nowrap}
.data-table td{padding:12px 14px;border-bottom:1px solid rgba(255,255,255,.07);vertical-align:middle;color:#e9e7f0}
.data-table tbody tr:last-child td{border-bottom:0}
.data-table tbody tr:hover td{background:rgba(255,255,255,.05)}
.data-table .cell-title{font-weight:600;color:#fff}
.data-table .cell-sub{color:var(--muted);font-size:11.5px;margin-top:2px;max-width:52ch}
.data-table .cell-mono{font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:11px;color:#8f8d9c;margin-top:4px;word-break:break-all}
.data-table .num{color:var(--muted);font-variant-numeric:tabular-nums;font-size:11.5px}

/* Booking calendar */
.calendar-toolbar{display:flex;flex-wrap:wrap;align-items:center;gap:10px;padding:12px 18px;border-bottom:1px solid rgba(255,255,255,.08);background:rgba(255,255,255,.025)}
.calendar-toolbar__nav{display:flex;align-items:center;gap:8px}
.calendar-toolbar__nav strong{font-size:13.5px;letter-spacing:-.01em;min-width:130px;text-align:center;color:#fff}
.calendar-scroll{overflow-x:auto;-webkit-overflow-scrolling:touch}
.booking-calendar{min-width:760px;padding:14px 18px 18px}
.calendar-weekdays{display:grid;grid-template-columns:repeat(7,minmax(0,1fr));gap:6px;margin-bottom:6px}
.calendar-weekdays div{padding:4px 6px;font-size:10.5px;font-weight:700;letter-spacing:.07em;text-transform:uppercase;color:var(--muted);text-align:center}
.calendar-days{display:grid;grid-template-columns:repeat(7,minmax(0,1fr));gap:6px}
.cal-cell{min-height:96px;border:1px solid rgba(255,255,255,.09);border-radius:11px;background:rgba(255,255,255,.035);padding:7px;display:flex;flex-direction:column;gap:5px;box-shadow:inset 0 1px 0 rgba(255,255,255,.05)}
.cal-cell.is-blank{border:0;background:transparent;min-height:0;box-shadow:none}
.cal-cell.is-today{border-color:#7aa7ff;box-shadow:0 0 0 2px rgba(90,108,255,.3),inset 0 1px 0 rgba(255,255,255,.10)}
.cal-cell.has-items{background:rgba(255,255,255,.065)}
.cal-cell__num{font-size:11.5px;font-weight:700;color:#9c9aa9;font-variant-numeric:tabular-nums}
.cal-cell.is-today .cal-cell__num{color:#fff}
.cal-cell__items{display:flex;flex-direction:column;gap:4px;min-width:0}
.cal-chip{display:flex;flex-direction:column;gap:1px;padding:5px 7px;border-radius:7px;text-decoration:none;background:linear-gradient(160deg,rgba(255,255,255,.94),rgba(255,255,255,.80));backdrop-filter:blur(14px) saturate(140%);-webkit-backdrop-filter:blur(14px) saturate(140%);color:#173a1d;border:1px solid rgba(255,255,255,.55);box-shadow:0 6px 16px rgba(0,0,0,.22),inset 0 1px 0 #fff;font-size:11px;line-height:1.3;min-width:0}
.cal-chip:hover{background:#fff;color:#0f2c14}
.cal-chip.cancelled{background:rgba(232,59,129,.85);color:#fff;border-color:rgba(255,180,212,.45)}
.cal-chip.confirmed{background:linear-gradient(160deg,rgba(255,255,255,.95),rgba(236,255,242,.85));color:#14612f;border-color:rgba(255,255,255,.6)}
.cal-chip__time{font-weight:700;font-variant-numeric:tabular-nums}
.cal-chip__name{white-space:nowrap;overflow:hidden;text-overflow:ellipsis;font-weight:600}

/* Page builder / content */
.builder{display:grid;grid-template-columns:minmax(0,1fr) 320px;gap:20px;align-items:start}
.builder__main{min-width:0}
.builder__side{position:sticky;top:74px;display:grid;gap:16px}
.block-card{background:linear-gradient(160deg,rgba(255,255,255,.075),rgba(255,255,255,.025));border:1px solid rgba(255,255,255,.10);border-radius:var(--radius);backdrop-filter:blur(24px) saturate(155%);-webkit-backdrop-filter:blur(24px) saturate(155%);box-shadow:inset 0 1px 0 rgba(255,255,255,.10);margin-bottom:14px;overflow:hidden}
.block-card.is-off{opacity:.62}
.block-card__head{display:flex;align-items:center;gap:10px;padding:11px 14px;background:rgba(255,255,255,.035);border-bottom:1px solid rgba(255,255,255,.08)}
.block-card__type{font-weight:600;font-size:13px}
.block-card__handle{color:var(--muted);font-size:15px;letter-spacing:1px}
.block-card__tools{margin-left:auto;display:flex;gap:5px;align-items:center}
.icon-btn{display:inline-flex;align-items:center;justify-content:center;width:30px;height:30px;border:1px solid rgba(255,255,255,.13);background:rgba(255,255,255,.07);border-radius:8px;cursor:pointer;color:#e9e7f0;font-size:13px;text-decoration:none;box-shadow:inset 0 1px 0 rgba(255,255,255,.10)}
.icon-btn:hover{background:rgba(255,255,255,.15);color:#fff}
.icon-btn.danger{color:#ff9e9e}
.block-card__body{padding:16px}
.field-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:13px}
.field-grid .span-2{grid-column:1/-1}
.field label{display:flex;gap:6px;align-items:center}
.field .type-tag{font-size:9.5px;font-weight:700;color:#b1afbc;background:#2d2c36;padding:1px 5px;border-radius:4px;text-transform:uppercase;letter-spacing:.05em}
.image-field{display:flex;gap:12px;align-items:flex-start}
.image-field__thumb{flex:0 0 84px;width:84px;height:84px;border-radius:12px;border:1px solid rgba(255,255,255,.12);background:rgba(255,255,255,.04);display:grid;place-items:center;overflow:hidden;box-shadow:inset 0 1px 0 rgba(255,255,255,.06)}
.image-field__thumb [hidden]{display:none!important}
.image-field__thumb img{width:100%;height:100%;object-fit:cover;display:block}
.image-field__placeholder{color:var(--muted);display:grid;place-items:center;opacity:.7}
.image-field__placeholder svg{width:22px;height:22px}
.image-field__control{flex:1;min-width:0;display:grid;gap:6px}
.image-field__line{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:8px;align-items:center}
.image-field__line>input:not([type=file]){min-width:0;width:100%}
.image-field__upload{position:relative;overflow:hidden;cursor:pointer;margin:0;flex:0 0 auto}
.image-field__upload input[type=file]{position:absolute;inset:0;width:100%;height:100%;opacity:0;padding:0;border:0;background:transparent;box-shadow:none;cursor:pointer;font-size:0}
.image-field__upload svg{width:13px;height:13px}
.image-field__hint{font-size:11px;line-height:1.45;color:var(--muted)}
.image-field__picked{font-size:11px;line-height:1.45;color:#9fd3ff;overflow-wrap:anywhere}
.repeater{margin-top:16px;border-top:1px dashed var(--line-strong);padding-top:14px}
.repeater__head{display:flex;align-items:center;gap:10px;margin-bottom:10px}
.repeater__title{font-size:11.5px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:var(--muted)}
.repeater__list{display:grid;gap:10px}
.item-row{border:1px solid rgba(255,255,255,.09);border-radius:12px;padding:12px;background:rgba(255,255,255,.035);box-shadow:inset 0 1px 0 rgba(255,255,255,.05);position:relative}
.item-row__head{display:flex;align-items:center;justify-content:space-between;margin-bottom:8px}
.item-row__num{font-size:11px;font-weight:700;color:var(--muted);text-transform:uppercase;letter-spacing:.06em}
.item-row .field-grid{gap:9px}
.item-row .field label{font-size:11.5px}
.item-row textarea{min-height:64px}
.item-row__remove{display:inline-flex;align-items:center;justify-content:center;width:28px;height:28px;border:1px solid rgba(255,255,255,.10);border-radius:8px;background:rgba(232,59,129,.10);color:#ff9e9e;cursor:pointer;padding:0}
.item-row__remove:hover{background:rgba(232,59,129,.22);color:#fff}
.item-row__remove svg{width:14px;height:14px}
.add-block select{flex:1}
.side-card{background:linear-gradient(160deg,rgba(255,255,255,.075),rgba(255,255,255,.025));border:1px solid rgba(255,255,255,.10);border-radius:var(--radius);padding:16px;backdrop-filter:blur(24px) saturate(155%);-webkit-backdrop-filter:blur(24px) saturate(155%);box-shadow:inset 0 1px 0 rgba(255,255,255,.10)}
.side-card h3{margin:0 0 12px;font-size:14px}
.side-card .field{margin-bottom:12px}
.side-card .field:last-child{margin-bottom:0}
.builder-empty{padding:28px;text-align:center;border:1px dashed rgba(255,255,255,.16);border-radius:14px;color:var(--muted);background:rgba(255,255,255,.03)}
.builder-tip{margin:8px 0 0;color:var(--muted);font-size:11.5px;line-height:1.5}
.builder-snippet{margin:0;padding:11px 12px;background:rgba(255,255,255,.04);border:1px solid rgba(255,255,255,.09);border-radius:10px;box-shadow:inset 0 1px 0 rgba(255,255,255,.05);overflow:auto;white-space:pre-wrap;word-break:break-word;font-size:11.5px;color:#d8d6e2}

/* Dialogs & modals */
.confirm-dialog{border:1px solid rgba(255,255,255,.13);border-radius:18px;padding:0;width:min(440px,calc(100% - 32px));background:rgba(34,33,41,.78);backdrop-filter:blur(28px) saturate(160%);-webkit-backdrop-filter:blur(28px) saturate(160%);color:var(--text);box-shadow:0 28px 80px rgba(0,0,0,.6),inset 0 1px 0 rgba(255,255,255,.12)}
.confirm-dialog::backdrop{background:#050508cc}
.confirm-dialog__body{padding:22px 22px 18px}
.confirm-dialog h2{margin:0 0 6px;font-size:17px;letter-spacing:-.01em}
.confirm-dialog p{margin:0;color:var(--muted);font-size:13px;line-height:1.55}
.confirm-dialog__actions{display:flex;justify-content:flex-end;gap:8px;padding:14px 22px;border-top:1px solid rgba(255,255,255,.08);background:rgba(255,255,255,.025)}
.modal[hidden]{display:none}
.modal{position:fixed;inset:0;background:#050508cc;z-index:100;display:flex;align-items:center;justify-content:center;padding:20px}
.modal__panel{background:rgba(34,33,41,.78);backdrop-filter:blur(28px) saturate(160%);-webkit-backdrop-filter:blur(28px) saturate(160%);border:1px solid rgba(255,255,255,.13);border-radius:18px;width:min(860px,100%);max-height:86vh;display:flex;flex-direction:column;overflow:hidden;box-shadow:0 28px 80px rgba(0,0,0,.6),inset 0 1px 0 rgba(255,255,255,.12)}
.modal__head{display:flex;align-items:center;padding:14px 18px;border-bottom:1px solid var(--line)}
.modal__head strong{font-size:15px}
.modal__head .icon-btn{margin-left:auto}
.modal__body{padding:18px;overflow:auto}
.modal__foot{padding:12px 18px;border-top:1px solid var(--line);display:flex;justify-content:space-between;align-items:center;gap:10px}

/* Settings / details */
.settings-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:14px}
.settings-grid .span-2{grid-column:1/-1}
.two-col{display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:18px;align-items:start}
.detail-list{display:grid;grid-template-columns:120px 1fr;gap:10px 16px;margin:0;font-size:12.5px}
.detail-list dt{color:var(--muted);font-weight:600}
.detail-list dd{margin:0;color:var(--text);min-width:0;overflow-wrap:anywhere}
.detail-list dd a{color:#7aa7ff;text-decoration:none}
.detail-list dd a:hover{text-decoration:underline}

@media(max-width:1080px){
  .topnav__link{padding:8px 13px;font-size:12px}
  .builder{grid-template-columns:1fr}
  .builder__side{position:static}
}
@media(max-width:900px){
  .app{padding:18px 16px 22px}
  .topnav{display:flex;flex-wrap:wrap;gap:10px}
  .topnav::before{inset:0 -16px}
  .brand{font-size:18px}
  .topnav__menu{order:3;width:100%;margin:0;overflow:visible;justify-content:space-between}
  .topnav__actions{margin-left:auto}
  .container{padding:0}
  .field-grid{grid-template-columns:1fr}
  .page-head{align-items:flex-start}
  .row-actions{justify-content:flex-start}
  .data-table{min-width:680px}
  .nav-more__panel{right:auto;left:0}
}
@media(max-width:640px){
  .page-head{gap:12px}
  .topnav__link{padding:7px 9px;font-size:11.5px}
  .booking-tabs{display:grid;grid-template-columns:1fr 1fr;width:100%;border-radius:18px;gap:4px}
  .booking-tabs a{justify-content:flex-start;padding:9px 11px;font-size:11.5px}
  .image-field{gap:10px}
  .image-field__thumb{flex-basis:64px;width:64px;height:64px}
  .panel__head{padding:13px 14px}
  .panel__body{padding:14px}
  .panel__foot{padding:12px 14px}
  .calendar-toolbar{padding:12px 14px}
  .booking-calendar{padding:12px 14px 14px}
  .data-table{min-width:0}
  .data-table thead{display:none}
  .data-table,.data-table tbody,.data-table tr,.data-table td{display:block;width:100%}
  .data-table tbody{padding:10px}
  .data-table tr{border:1px solid var(--line);border-radius:12px;margin-bottom:10px;background:rgba(255,255,255,.04)}
  .data-table tr:last-child{margin-bottom:0}
  .data-table td{border:0;padding:8px 14px}
  .data-table td::before{content:attr(data-label);display:block;font-size:10px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:var(--muted);margin-bottom:3px}
  .data-table td:first-child{padding-top:12px}
  .data-table td:first-child::before,.data-table td:last-child::before{display:none}
  .data-table td:last-child{padding-bottom:12px}
  .data-table tbody tr:hover td{background:transparent}
  .data-table .row-actions{justify-content:flex-start}
  .table-wrap{overflow:visible}
}
@media(max-width:430px){
  .app{padding:16px 14px 20px}
  .topnav::before{inset:0 -14px}
  .topnav__menu{justify-content:space-between;gap:0}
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
<div class="app">
  <header class="topnav">
    <a class="brand" href="index.php" title="<?= h($__siteName) ?>"><?= h($__siteName) ?></a>
    <nav class="topnav__menu" aria-label="Navigasi utama">
      <a class="topnav__link <?= $__is(['index.php']) ?>" href="index.php"<?= $__nav === 'index.php' ? ' aria-current="page"' : '' ?>>Dashboard</a>
      <details class="nav-more nav-booking">
        <summary class="topnav__link<?= $__isBooking ? ' is-active' : '' ?>">Booking
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
        </summary>
        <div class="nav-more__panel">
          <a class="nav-more__item<?= $__is(['bookings.php', 'booking-view.php']) ? ' is-active' : '' ?>" href="bookings.php">Data Booking</a>
          <a class="nav-more__item<?= $__is(['services.php', 'booking-services.php', 'form-fields.php', 'embed.php']) ? ' is-active' : '' ?>" href="services.php">Tipe Booking</a>
        </div>
      </details>
      <a class="topnav__link <?= $__is(['content.php']) ?>" href="content.php">Konten</a>
      <a class="topnav__link <?= $__is(['forms.php', 'form-builder.php', 'form-submissions.php']) ?>" href="forms.php">Formulir</a>
    </nav>
    <div class="topnav__actions">
      <a class="icon-circle" href="bookings.php" aria-label="Cari booking" title="Cari booking">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
      </a>
      <a class="icon-circle" href="form-submissions.php" aria-label="Submission formulir" title="Submission formulir">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.7 21a2 2 0 0 1-3.4 0"/></svg>
      </a>
      <details class="avatar-menu">
        <summary aria-label="Menu akun <?= h($__ownerName) ?>"><span class="avatar"><?= h(mb_strtoupper(mb_substr($__ownerName, 0, 1))) ?></span></summary>
        <div class="avatar-menu__panel">
          <div class="avatar-menu__head">
            <strong><?= h($__ownerName) ?></strong>
            <span><?= h((string)($__user['email'] ?? '')) ?></span>
            <em><?= h($__plan['label']) ?> · <?= $__isTrial ? max(0, $__trialLeft) . ' hari trial' : 'Panel Admin' ?></em>
          </div>
          <a class="avatar-menu__item" href="settings.php">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 7h10M18 7h2M4 17h2M10 17h10"/><circle cx="16" cy="7" r="2"/><circle cx="8" cy="17" r="2"/></svg>
            Pengaturan
          </a>
          <a class="avatar-menu__item" href="calendar.php">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>
            Integrasi Google
          </a>
          <a class="avatar-menu__item" href="<?= h($__publicUrl) ?>" target="_blank" rel="noopener">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><path d="M15 3h6v6"/><path d="M10 14 21 3"/></svg>
            Lihat situs
          </a>
          <a class="avatar-menu__item" href="<?= h(App\Cms::bookingUrl()) ?>" target="_blank" rel="noopener">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>
            Halaman booking
          </a>
          <a class="avatar-menu__item danger" href="logout.php">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5"/><path d="M21 12H9"/></svg>
            Keluar
          </a>
        </div>
      </details>
    </div>
  </header>
  <main class="container">
