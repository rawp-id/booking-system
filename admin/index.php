<?php
declare(strict_types=1);
require __DIR__ . '/_init.php';
requireAdmin();

use App\{Booking, Calendar, Cms, Db, Tenant, Templates};

$bid = Tenant::id();
$user = currentUser();
$business = currentBusiness();

$siteName = trim(Cms::setting('site_name', env('APP_NAME', 'Booking Appointment')));
if ($siteName === '') {
    $siteName = trim((string)($business['name'] ?? '')) ?: 'Dashboard';
}
$ownerName = trim((string)($business['owner_name'] ?? ''));
if ($ownerName === '') {
    $ownerName = trim((string)($user['name'] ?? '')) ?: 'Admin';
}

$tz = new DateTimeZone(Tenant::timezone());
$today = new DateTimeImmutable('today', $tz);
$todayStr = $today->format('Y-m-d');

$totalConfirmed = Booking::countByStatus('confirmed');
$totalPending = Booking::countByStatus('pending');
$totalCancelled = Booking::countByStatus('cancelled');
$totalAll = $totalConfirmed + $totalPending + $totalCancelled;
$totalToday = Db::count(
    'SELECT COUNT(*) FROM bookings WHERE business_id = :bid AND date = :date AND status != "cancelled"',
    [':bid' => $bid, ':date' => $todayStr]
);
$newSubmissions = Db::count('SELECT COUNT(*) FROM form_submissions WHERE business_id = :bid AND status = "new"', [':bid' => $bid]);
$totalSubmissions = Db::count('SELECT COUNT(*) FROM form_submissions WHERE business_id = :bid', [':bid' => $bid]);

$share = static fn(int $n): int => $totalAll > 0 ? (int)round($n / $totalAll * 100) : 0;
$pctConfirmed = $share($totalConfirmed);
$pctPending = $share($totalPending);
$pctCancelled = $share($totalCancelled);
$pctToday = $totalConfirmed > 0 ? (int)round($totalToday / $totalConfirmed * 100) : 0;
$pctSubs = $totalSubmissions > 0 ? (int)round($newSubmissions / $totalSubmissions * 100) : 0;

$monthNamesFull = [1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'];
$monthNamesShort = [1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des'];
$shortDate = static function (string $ymd) use ($monthNamesShort): string {
    $ts = strtotime($ymd);
    if ($ts === false) {
        return $ymd;
    }
    return date('j', $ts) . ' ' . $monthNamesShort[(int)date('n', $ts)];
};

$peak = Db::find(
    'SELECT substr(date, 1, 7) AS ym, COUNT(*) AS c FROM bookings WHERE business_id = :bid GROUP BY ym ORDER BY c DESC, ym DESC LIMIT 1',
    [':bid' => $bid]
);
$peakNote = 'Belum ada booking tercatat. Bagikan tautan booking untuk mulai menerima jadwal.';
if ($peak && !empty($peak['ym'])) {
    [$peakYear, $peakMonth] = array_pad(explode('-', (string)$peak['ym']), 2, '1');
    $peakLabel = ($monthNamesFull[(int)$peakMonth] ?? $peakMonth) . ' ' . $peakYear;
    $peakNote = 'Frekuensi booking memuncak pada ' . $peakLabel . ', pantau ketersediaan slot.';
}

$upcoming = Db::query(
    'SELECT b.*, s.name AS service_db_name FROM bookings b LEFT JOIN services s ON s.id = b.service_id
     WHERE b.business_id = :bid AND b.status != "cancelled" AND b.date >= :today
     ORDER BY b.date ASC, b.time ASC LIMIT 2',
    [':bid' => $bid, ':today' => $todayStr]
);
$recent = Db::query(
    'SELECT b.*, s.name AS service_db_name FROM bookings b LEFT JOIN services s ON s.id = b.service_id
     WHERE b.business_id = :bid ORDER BY b.date DESC, b.time DESC, b.id DESC LIMIT 2',
    [':bid' => $bid]
);
$hasUpcoming = count($upcoming) > 0;
$bookingCards = $hasUpcoming ? $upcoming : $recent;
$recentTitle = $hasUpcoming ? 'Booking mendatang' : 'Booking terbaru';

$googleConnected = false;
try {
    $googleConnected = (new Calendar())->isConnected();
} catch (Throwable $e) {
    $googleConnected = false;
}

$range = (string)($_GET['range'] ?? '365');
if (!in_array($range, ['7', '30', '365'], true)) {
    $range = '30';
}

$buckets = [];
if ($range === '365') {
    $startMonth = $today->modify('first day of this month')->modify('-11 months');
    for ($i = 0; $i < 12; $i++) {
        $d = $startMonth->modify("+{$i} months");
        $key = $d->format('Y-m');
        $buckets[$key] = [
            'short' => $monthNamesShort[(int)$d->format('n')],
            'full' => $monthNamesShort[(int)$d->format('n')] . ' ' . $d->format('Y'),
            'confirmed' => 0,
            'cancelled' => 0,
        ];
    }
    $chartRows = Db::query(
        'SELECT date, status FROM bookings WHERE business_id = :bid AND date >= :from AND date <= :to',
        [':bid' => $bid, ':from' => $startMonth->format('Y-m-d'), ':to' => $todayStr]
    );
    foreach ($chartRows as $row) {
        $key = substr((string)$row['date'], 0, 7);
        if (!isset($buckets[$key])) {
            continue;
        }
        if ($row['status'] === 'confirmed') {
            $buckets[$key]['confirmed']++;
        } elseif ($row['status'] === 'cancelled') {
            $buckets[$key]['cancelled']++;
        }
    }
} else {
    $days = $range === '7' ? 7 : 30;
    $start = $today->modify('-' . ($days - 1) . ' days');
    for ($i = 0; $i < $days; $i++) {
        $d = $start->modify("+{$i} days");
        $key = $d->format('Y-m-d');
        $buckets[$key] = [
            'short' => $shortDate($key),
            'full' => $shortDate($key),
            'confirmed' => 0,
            'cancelled' => 0,
        ];
    }
    $chartRows = Db::query(
        'SELECT date, status FROM bookings WHERE business_id = :bid AND date BETWEEN :from AND :to',
        [':bid' => $bid, ':from' => $start->format('Y-m-d'), ':to' => $todayStr]
    );
    foreach ($chartRows as $row) {
        $key = (string)$row['date'];
        if (!isset($buckets[$key])) {
            continue;
        }
        if ($row['status'] === 'confirmed') {
            $buckets[$key]['confirmed']++;
        } elseif ($row['status'] === 'cancelled') {
            $buckets[$key]['cancelled']++;
        }
    }
}

$bucketList = array_values($buckets);
$bucketCount = count($bucketList);
$seriesConfirmed = array_map(static fn(array $b): int => (int)$b['confirmed'], $bucketList);
$seriesCancelled = array_map(static fn(array $b): int => (int)$b['cancelled'], $bucketList);

$chartW = 640;
$chartH = 168;
$padL = 42;
$padR = 14;
$padT = 32;
$padB = 32;
$plotW = $chartW - $padL - $padR;
$plotH = $chartH - $padT - $padB;
$maxRaw = max(array_merge($seriesConfirmed, $seriesCancelled, [0]));
$maxVal = max(4, (int)ceil($maxRaw / 4) * 4);
$hasChartData = $maxRaw > 0;

$pointFor = static function (int $i, int $value) use ($bucketCount, $padL, $padT, $plotW, $plotH, $maxVal): array {
    $x = $bucketCount <= 1 ? $padL + $plotW / 2 : $padL + ($plotW * $i / ($bucketCount - 1));
    $y = $padT + $plotH - ($value / $maxVal) * $plotH;
    return [$x, $y];
};
$pathFor = static function (array $values) use ($bucketCount, $pointFor): string {
    if ($bucketCount === 0) {
        return '';
    }
    $pts = [];
    foreach ($values as $i => $value) {
        $pts[] = $pointFor((int)$i, (int)$value);
    }
    $d = sprintf('M %.2f %.2f', $pts[0][0], $pts[0][1]);
    for ($i = 1; $i < $bucketCount; $i++) {
        $prev = $pts[$i - 1];
        $cur = $pts[$i];
        $midX = ($prev[0] + $cur[0]) / 2;
        $d .= sprintf(' C %.2f %.2f, %.2f %.2f, %.2f %.2f', $midX, $prev[1], $midX, $cur[1], $cur[0], $cur[1]);
    }
    return $d;
};
$confirmedPath = $pathFor($seriesConfirmed);
$cancelledPath = $pathFor($seriesCancelled);

$peakIndex = 0;
$peakValue = $seriesConfirmed[0] ?? 0;
foreach ($seriesConfirmed as $i => $value) {
    if ($value > $peakValue) {
        $peakValue = $value;
        $peakIndex = $i;
    }
}

$xTickIndexes = [];
if ($bucketCount > 0) {
    $tickCount = min(6, $bucketCount);
    if ($tickCount === 1) {
        $xTickIndexes = [0];
    } else {
        for ($i = 0; $i < $tickCount; $i++) {
            $xTickIndexes[] = (int)round(($bucketCount - 1) * $i / ($tickCount - 1));
        }
        $xTickIndexes = array_values(array_unique($xTickIndexes));
    }
}

$absBase = rtrim((string)env('APP_URL', ''), '/');
if ($absBase === '') {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $absBase = $scheme . '://' . (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
}
$bookingPath = Cms::bookingUrl();
$bookingAbsUrl = preg_match('#^https?://#i', $bookingPath) ? $bookingPath : $absBase . '/' . ltrim($bookingPath, '/');
$publicUrl = Tenant::url('');

$statusLabels = [
    'confirmed' => 'Terkonfirmasi',
    'pending' => 'Menunggu',
    'cancelled' => 'Dibatalkan',
];
$bookingCode = static fn(array $b): string => 'BK-' . str_pad((string)($b['id'] ?? 0), 4, '0', STR_PAD_LEFT);
$templateName = '';
if (Templates::active() !== '') {
    $tpl = Templates::get(Templates::active());
    $templateName = trim((string)($tpl['name'] ?? ''));
}
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Dashboard | <?= h($siteName) ?></title>
<style>
@font-face{
  font-family:"DM Sans";font-style:normal;font-weight:100 900;font-display:swap;
  src:url("assets/fonts/dm-sans-latin.woff2") format("woff2");
}
:root{
  --page:#a4a9b5;--canvas:#151519;--card:#232229;--card-dark:#211f27;--inner:#3a3844;
  --line:#2f2e38;--line-soft:#3b3946;--text:#f4f3f8;--muted:#a6a4b2;
  --pink:#e83b81;--blue:#1a76fb;--indigo:#424df8;--green:#22c55e;--orange:#ff8a3d;
}
*{box-sizing:border-box}
html,body{margin:0}
body{
  min-height:100vh;margin:0;padding:0;color:var(--text);
  background:
    radial-gradient(1100px 620px at 6% -12%,rgba(26,118,251,.18),transparent 62%),
    radial-gradient(920px 540px at 94% -8%,rgba(90,108,255,.13),transparent 60%),
    radial-gradient(900px 640px at 50% 114%,rgba(66,77,248,.14),transparent 65%),
    var(--canvas);
  background-attachment:fixed;
  font:400 14px/1.45 "DM Sans",system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;
  -webkit-font-smoothing:antialiased;text-rendering:optimizeLegibility;
}
a{color:inherit;text-decoration:none}
button,input{font:inherit}
:where(a,button,summary,input):focus-visible{outline:2px solid #7aa7ff;outline-offset:2px}
.impersonate-bar{display:flex;align-items:center;justify-content:center;gap:14px;flex-wrap:wrap;background:#312e81;color:#e7e9ff;font-size:12.5px;padding:8px 16px}
.impersonate-bar strong{color:#fff}
.impersonate-bar a{color:#fff;font-weight:700;text-decoration:none;border:1px solid #ffffff55;padding:4px 10px;border-radius:999px}
.impersonate-bar a:hover{background:#ffffff1a}
.app{
  width:100%;min-height:100vh;
  margin:0;padding:22px 26px 18px;background:transparent;
  display:flex;flex-direction:column;gap:18px;position:relative;
}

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
.nav-more__panel{position:absolute;left:0;top:calc(100% + 12px);width:196px;background:rgba(32,31,39,.72);backdrop-filter:blur(26px) saturate(160%);-webkit-backdrop-filter:blur(26px) saturate(160%);border:1px solid rgba(255,255,255,.13);border-radius:14px;padding:8px;box-shadow:0 24px 60px rgba(0,0,0,.55),inset 0 1px 0 rgba(255,255,255,.10);z-index:30;display:grid;gap:1px}
.nav-more__item{display:flex;align-items:center;justify-content:space-between;gap:8px;padding:8px 10px;border-radius:8px;font-size:12.5px;font-weight:500;color:#dad8e3}
.nav-more__item:hover{background:rgba(255,255,255,.09);color:#fff}
.nav-more__item.is-active{background:rgba(255,255,255,.14);color:#fff}
.topnav__actions{margin-left:0;justify-self:end;display:flex;align-items:center;gap:8px;flex:0 0 auto}
.icon-circle{width:38px;height:38px;border-radius:50%;display:grid;place-items:center;border:1px solid rgba(255,255,255,.13);background:rgba(255,255,255,.055);color:#dedce7;backdrop-filter:blur(14px) saturate(140%);-webkit-backdrop-filter:blur(14px) saturate(140%);box-shadow:inset 0 1px 0 rgba(255,255,255,.12);transition:background .15s ease,border-color .15s ease,color .15s ease}
.icon-circle:hover{background:rgba(255,255,255,.13);border-color:rgba(255,255,255,.24);color:#fff}
.icon-circle svg{width:16px;height:16px}
.bell{position:relative}
.bell__dot{position:absolute;top:7px;right:8px;width:7px;height:7px;border-radius:50%;background:var(--pink);border:1.5px solid #151519}
.avatar-menu{position:relative}
.avatar-menu summary{list-style:none}
.avatar-menu summary::-webkit-details-marker{display:none}
.avatar{width:38px;height:38px;border-radius:50%;display:grid;place-items:center;background:linear-gradient(135deg,#ffd45e 0%,#ff9a3d 48%,#e83b81 100%);color:#1b1408;font-weight:700;font-size:14px;border:2px solid rgba(255,255,255,.22);box-shadow:0 0 0 3px rgba(255,255,255,.06),inset 0 1px 0 rgba(255,255,255,.40);cursor:pointer;flex:0 0 auto}
.avatar-menu__panel{position:absolute;right:0;top:calc(100% + 10px);width:224px;background:rgba(32,31,39,.72);backdrop-filter:blur(26px) saturate(160%);-webkit-backdrop-filter:blur(26px) saturate(160%);border:1px solid rgba(255,255,255,.13);border-radius:14px;padding:8px;box-shadow:0 24px 60px rgba(0,0,0,.55),inset 0 1px 0 rgba(255,255,255,.10);z-index:30}
.avatar-menu__head{padding:8px 10px 10px;border-bottom:1px solid rgba(255,255,255,.09);margin-bottom:6px}
.avatar-menu__head strong{display:block;font-size:12.5px;color:#fff}
.avatar-menu__head span{display:block;font-size:11px;color:var(--muted);overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.avatar-menu__item{display:flex;align-items:center;gap:8px;padding:8px 10px;border-radius:8px;font-size:12.5px;font-weight:500;color:#dad8e3}
.avatar-menu__item:hover{background:rgba(255,255,255,.09);color:#fff}
.avatar-menu__item svg{width:14px;height:14px;opacity:.85}
.avatar-menu__item.danger{color:#ff9e9e}
.avatar-menu__item.danger:hover{background:#3a2631;color:#ffc4c4}

/* Welcome + headline stats */
.hero{display:flex;flex-direction:column;gap:14px}
.hero__title{margin:0;font-size:30px;line-height:1.15;font-weight:500;letter-spacing:-.03em;color:#f5f4f8}
.hero__title span{color:#9997a6;font-weight:400}
.hero__row{display:flex;justify-content:space-between;align-items:flex-end;gap:24px;flex-wrap:wrap}
.chips{display:flex;align-items:flex-end;gap:10px;flex-wrap:wrap}
.chip-group{display:flex;flex-direction:column;gap:6px}
.chip-group__label{padding-left:2px;font-size:11px;font-weight:500;color:#aaa8b6;white-space:nowrap}
.chip{display:inline-flex;align-items:center;justify-content:center;min-width:68px;height:30px;padding:0 12px;border-radius:999px;font-size:11.5px;font-weight:700;letter-spacing:-.01em;transition:transform .15s ease,filter .15s ease}
.chip:hover{filter:brightness(1.08);transform:translateY(-1px)}
.chip--blue{background:linear-gradient(180deg,#3b8dff,#1a76fb);color:#fff}
.chip--white{background:#fff;color:#17161c}
.chip--dark{background:rgba(255,255,255,.10);border:1px solid rgba(255,255,255,.12);color:#e9e7f0;box-shadow:inset 0 1px 0 rgba(255,255,255,.12);backdrop-filter:blur(10px);-webkit-backdrop-filter:blur(10px)}
.chip--hatch{background:repeating-linear-gradient(135deg,rgba(255,255,255,.12) 0 6px,rgba(255,255,255,.2) 6px 8px);color:#e9e7f0;border:1px solid rgba(255,255,255,.16);box-shadow:inset 0 1px 0 rgba(255,255,255,.12)}
.chip--blue{box-shadow:inset 0 1px 0 rgba(255,255,255,.35),0 6px 18px rgba(26,118,251,.35)}
.chip--white{box-shadow:inset 0 1px 0 #fff,0 6px 18px rgba(255,255,255,.12)}
.hero-stats{display:flex;align-items:flex-end;gap:30px;flex-wrap:wrap}
.big-stat{display:flex;flex-direction:column;gap:3px;min-width:92px}
.big-stat__numrow{position:relative;display:flex;align-items:flex-start;padding-left:30px}
.big-stat__num{font-size:40px;line-height:1;font-weight:500;letter-spacing:-.04em;color:#fff;font-variant-numeric:tabular-nums}
.trend{position:absolute;left:-3px;top:-10px;z-index:1;width:36px;height:36px;border-radius:50%;background:rgba(255,255,255,.92);backdrop-filter:blur(8px);-webkit-backdrop-filter:blur(8px);color:#16151b;display:flex;flex-direction:column;align-items:center;justify-content:center;font-size:7.5px;font-weight:700;line-height:1;border:1px solid rgba(255,255,255,.7);box-shadow:0 4px 14px rgba(0,0,0,.45),inset 0 1px 0 #fff}
.trend svg{width:11px;height:11px}
.trend--green svg{color:#16a34a}
.trend--blue svg{color:#2563eb}
.trend--orange svg{color:#f97316}
.big-stat__label{font-size:11.5px;font-weight:500;color:#aeacba}

/* Cards + layout */
.card{position:relative;background:linear-gradient(145deg,rgba(255,255,255,.11) 0%,rgba(255,255,255,.04) 42%,rgba(255,255,255,.02) 100%);border:1px solid rgba(255,255,255,.13);border-radius:20px;padding:18px;backdrop-filter:blur(24px) saturate(160%);-webkit-backdrop-filter:blur(24px) saturate(160%);box-shadow:0 18px 48px rgba(0,0,0,.30),inset 0 1px 0 rgba(255,255,255,.16)}
.card-title{margin:0;font-size:15px;font-weight:500;letter-spacing:-.01em;color:#f2f1f6}
.mid-grid{display:grid;grid-template-columns:minmax(0,1fr) clamp(220px,19.5vw,300px);gap:18px;align-items:stretch}
.bottom-grid{display:grid;grid-template-columns:2.22fr 1fr;gap:18px;align-items:stretch}
.bottom-main{display:grid;grid-template-columns:1.5fr .72fr;padding:0;min-width:0;overflow:hidden;position:relative}

.overview-card{display:grid;grid-template-columns:minmax(160px,1fr) minmax(0,2.9fr);gap:0;padding:0;min-width:0;align-items:stretch;overflow:hidden}
.summary-pane{display:flex;flex-direction:column;gap:11px;min-width:0;padding:16px 14px 14px;background:linear-gradient(160deg,rgba(255,255,255,.085) 0%,rgba(255,255,255,.03) 100%);border:0;border-right:1px solid rgba(255,255,255,.12);border-radius:0 16px 16px 0;box-shadow:inset 0 1px 0 rgba(255,255,255,.10)}
.chart-pane{display:flex;flex-direction:column;gap:8px;min-width:0;padding:18px 18px 14px}
.summary-row{display:flex;align-items:center;gap:9px;padding:11px;background:rgba(255,255,255,.07);border:1px solid rgba(255,255,255,.11);border-radius:12px;color:#f2f1f6;backdrop-filter:blur(10px);-webkit-backdrop-filter:blur(10px);box-shadow:inset 0 1px 0 rgba(255,255,255,.09);transition:background .15s ease,border-color .15s ease}
.summary-row:hover{background:rgba(255,255,255,.13);border-color:rgba(255,255,255,.22)}
.summary-row__dot{width:7px;height:7px;border-radius:50%;flex:0 0 auto}
.dot--blue{background:#4a8bff;box-shadow:0 0 0 3px #4a8bff1f}
.dot--green{background:#31c36f;box-shadow:0 0 0 3px #31c36f1f}
.dot--muted{background:#8e8c9e;box-shadow:0 0 0 3px #8e8c9e1f}
.summary-row__label{flex:1;font-size:12px;font-weight:500;color:#e6e4ee}
.summary-row__count{min-width:30px;height:24px;padding:0 8px;border-radius:999px;background:rgba(255,255,255,.10);border:1px solid rgba(255,255,255,.10);display:inline-flex;align-items:center;justify-content:center;font-size:11.5px;font-weight:600;color:#f0eff6;font-variant-numeric:tabular-nums}
.summary-note{margin-top:auto;padding:2px 2px 0;display:flex;gap:8px;align-items:flex-start;color:#a7a5b3;font-size:10px;line-height:1.45}
.summary-note svg{flex:0 0 auto;width:15px;height:15px;color:#e6e4ee;opacity:.9;margin-top:1px}

.chart-head{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;flex-wrap:wrap}
.chart-legend{display:flex;gap:12px;margin-top:4px;font-size:10px;color:#a5a3b1}
.chart-legend span{display:inline-flex;align-items:center;gap:5px}
.legend-dot{width:6px;height:6px;border-radius:50%;flex:0 0 auto}
.legend-dot--blue{background:#5a6cff}
.legend-dot--muted{background:#8e8c9e}
.segmented{display:flex;align-items:center;gap:2px;padding:3px;background:rgba(255,255,255,.055);border:1px solid rgba(255,255,255,.11);border-radius:999px;backdrop-filter:blur(12px);-webkit-backdrop-filter:blur(12px);box-shadow:inset 0 1px 0 rgba(255,255,255,.08)}
.segmented a{padding:6px 13px;border-radius:999px;font-size:10.5px;font-weight:600;color:#b1afbc;white-space:nowrap;transition:background .15s ease,color .15s ease}
.segmented a:hover{color:#fff}
.segmented a.is-active{background:rgba(255,255,255,.15);color:#fff;box-shadow:inset 0 1px 0 rgba(255,255,255,.20)}
.chart-wrap{min-width:0}
.chart-svg{display:block;width:100%;height:auto;overflow:visible}

.integration-card{padding:18px 16px 16px;display:flex;flex-direction:column;gap:10px;background:radial-gradient(circle at 88% 10%,rgba(255,255,255,.26),transparent 38%),linear-gradient(160deg,rgba(48,140,255,.90) 0%,rgba(30,118,250,.88) 55%,rgba(22,106,238,.92) 100%);border:1px solid rgba(140,190,255,.45);backdrop-filter:blur(22px) saturate(150%);-webkit-backdrop-filter:blur(22px) saturate(150%);overflow:hidden;min-width:0;box-shadow:0 18px 48px rgba(18,100,234,.32),inset 0 1px 0 rgba(255,255,255,.38)}
.integration-head{display:flex;justify-content:space-between;align-items:flex-start;gap:8px}
.integration-card .card-title{color:#fff}
.integration-desc{margin:0;max-width:190px;font-size:10.5px;line-height:1.5;font-weight:400;color:#e7f1ff}
.arrow-btn{width:32px;height:32px;flex:0 0 auto;border-radius:50%;display:grid;place-items:center;border:1px solid rgba(255,255,255,.16);background:rgba(255,255,255,.08);color:#fff;backdrop-filter:blur(12px);-webkit-backdrop-filter:blur(12px);box-shadow:inset 0 1px 0 rgba(255,255,255,.18);transition:background .15s ease,transform .15s ease}
.arrow-btn:hover{background:rgba(255,255,255,.16);transform:translate(1px,-1px)}
.arrow-btn svg{width:14px;height:14px}
.arrow-btn--glass{background:rgba(255,255,255,.22);border-color:rgba(255,255,255,.34);box-shadow:inset 0 1px 0 rgba(255,255,255,.35)}
.arrow-btn--glass:hover{background:rgba(255,255,255,.34)}
.int-rows{position:relative;margin-top:auto;padding-top:12px;display:flex;flex-direction:column}
.int-row{display:flex;align-items:center;justify-content:space-between;gap:8px;min-height:52px;padding:10px 12px 10px 16px;background:linear-gradient(160deg,rgba(255,255,255,.94),rgba(255,255,255,.80));backdrop-filter:blur(18px) saturate(140%);-webkit-backdrop-filter:blur(18px) saturate(140%);color:#19181e;border:1px solid rgba(255,255,255,.55);border-radius:13px;font-size:12px;font-weight:600;box-shadow:0 10px 24px rgba(4,35,92,.32),inset 0 1px 0 #fff;transition:transform .15s ease}
.int-row:first-child{position:relative;z-index:2}
.int-row:first-child:hover{transform:translateY(-1px)}
.int-row + .int-row{position:relative;z-index:1;margin-top:-4px;background:linear-gradient(160deg,rgba(255,255,255,.84),rgba(255,255,255,.66));opacity:.96;transform:rotate(-3.5deg);transform-origin:center}
.int-row + .int-row:hover{transform:rotate(-3.5deg) translateY(-1px)}
.int-row__label{line-height:1.25}
.int-row__label small{display:block;margin-top:1px;font-size:9px;font-weight:500;color:#6b6977}
.int-row__status{width:28px;height:28px;flex:0 0 auto;border-radius:50%;display:grid;place-items:center;background:#151519;color:#fff}
.int-row__status svg{width:13px;height:13px}
.int-row__status.is-off{background:#e9e8ee;color:#6b6977}

/* Recent bookings */
.recent-card{padding:16px 16px 18px;overflow:hidden;min-width:0;display:flex;flex-direction:column;position:relative;background:transparent}
.recent-head{display:flex;align-items:center;justify-content:space-between;gap:10px;margin-bottom:14px;flex-wrap:wrap}
.recent-tools{display:flex;align-items:center;gap:8px}
.pill-select{display:inline-flex;align-items:center;gap:6px;height:30px;padding:0 12px;border-radius:999px;border:1px solid rgba(255,255,255,.12);background:rgba(255,255,255,.06);backdrop-filter:blur(12px);-webkit-backdrop-filter:blur(12px);color:#dddbe6;font-size:10.5px;font-weight:500;white-space:nowrap;box-shadow:inset 0 1px 0 rgba(255,255,255,.10);transition:background .15s ease,color .15s ease}
.pill-select:hover{background:rgba(255,255,255,.13);color:#fff}
.pill-select svg{width:11px;height:11px;opacity:.8}
.recent-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;align-items:stretch}
.recent-grid--single{grid-template-columns:minmax(0,1fr)}
.booking-mini{display:flex;flex-direction:column;gap:12px;min-width:0;padding:12px;background:rgba(255,255,255,.07);border:1px solid rgba(255,255,255,.11);border-radius:15px;backdrop-filter:blur(10px);-webkit-backdrop-filter:blur(10px);box-shadow:inset 0 1px 0 rgba(255,255,255,.09);transition:transform .15s ease,border-color .15s ease,background .15s ease}
.booking-mini:hover{background:rgba(255,255,255,.12);border-color:rgba(255,255,255,.22);transform:translateY(-2px)}
.booking-mini__top{display:flex;justify-content:space-between;align-items:flex-start;gap:8px}
.status-pill{display:inline-flex;align-items:center;justify-content:center;height:26px;padding:0 12px;border-radius:999px;font-size:10px;font-weight:700;letter-spacing:.01em;white-space:nowrap}
.status-pill--confirmed{background:rgba(255,255,255,.92);backdrop-filter:blur(8px);-webkit-backdrop-filter:blur(8px);color:#17161c;border:1px solid rgba(255,255,255,.7);box-shadow:inset 0 1px 0 #fff}
.status-pill--pending{background:#4450fb;color:#fff}
.status-pill--cancelled{background:#6f6d7f;color:#fff}
.booking-mini__meta{text-align:right;font-size:9.5px;line-height:1.4;color:#c4c2ce;font-variant-numeric:tabular-nums;flex:0 0 auto}
.booking-mini__meta strong{display:block;font-size:10px;font-weight:600;letter-spacing:.02em;color:#e9e7f0}
.booking-mini__desc{margin:0;min-height:49px;font-size:11px;line-height:1.5;font-weight:400;color:#eeecf3;display:-webkit-box;-webkit-line-clamp:3;-webkit-box-orient:vertical;overflow:hidden;overflow-wrap:anywhere}
.booking-mini__person{display:flex;align-items:center;gap:8px;margin-top:auto;min-width:0}
.avatar--sm{width:30px;height:30px;font-size:11px;border-width:1.5px}
.booking-mini__person > span:last-child{min-width:0}
.booking-mini__person strong{display:block;font-size:11.5px;font-weight:600;line-height:1.25;color:#fff;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.booking-mini__person small{display:block;font-size:9.5px;line-height:1.3;color:#b9b7c5;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.empty-mini{padding:28px 14px;border:1px dashed rgba(255,255,255,.18);border-radius:14px;text-align:center;font-size:11.5px;line-height:1.5;color:#a8a6b4;background:rgba(255,255,255,.03)}

/* Statistics bubbles */
.stats-card{padding:16px 14px 14px;display:flex;flex-direction:column;overflow:hidden;min-width:0;position:relative;background:linear-gradient(160deg,rgba(255,255,255,.085) 0%,rgba(255,255,255,.03) 100%);border:0;border-left:1px solid rgba(255,255,255,.12);border-radius:16px 0 0 16px;box-shadow:inset 0 1px 0 rgba(255,255,255,.10)}
.stats-head{display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:6px}
.bubbles{position:relative;flex:1;width:100%;max-width:250px;min-height:188px;margin:0 auto}
.bubble{position:absolute;border-radius:50%;display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center;line-height:1.1;color:#fff}
.bubble strong{font-size:26px;font-weight:500;letter-spacing:-.04em;font-variant-numeric:tabular-nums}
.bubble span{margin-top:3px;font-size:10px;font-weight:500;opacity:.93}
.bubble--confirmed{width:150px;height:150px;left:2px;top:34px;z-index:3;background:radial-gradient(circle at 32% 22%,rgba(255,255,255,.38),transparent 48%),linear-gradient(160deg,#3b8dff,#1a76fb);box-shadow:0 14px 34px rgba(26,118,251,.42),inset 0 1px 0 rgba(255,255,255,.45)}
.bubble--confirmed strong{font-size:32px}
.bubble--pending{width:118px;height:118px;right:0;bottom:0;z-index:2;background:radial-gradient(circle at 32% 22%,rgba(255,255,255,.36),transparent 48%),var(--indigo);box-shadow:0 14px 34px rgba(66,77,248,.38),inset 0 1px 0 rgba(255,255,255,.42)}
.bubble--cancelled{width:92px;height:92px;right:12px;top:0;z-index:1;background:repeating-linear-gradient(135deg,rgba(255,255,255,.18) 0 2px,rgba(255,255,255,.07) 2px 4px),rgba(255,255,255,.05);backdrop-filter:blur(12px);-webkit-backdrop-filter:blur(12px);border:1px solid rgba(255,255,255,.16);box-shadow:inset 0 1px 0 rgba(255,255,255,.18),0 10px 24px rgba(0,0,0,.3);color:#f1eff7}
.bubble--cancelled strong{font-size:20px}

/* Help / quick actions */
.help-card{padding:16px 16px 14px;display:flex;flex-direction:column;gap:10px;min-width:0;background:transparent}
.help-hi{margin:0;display:flex;align-items:center;gap:6px;font-size:11.5px;font-weight:500;color:#e9e7f0}
.help-hi span{font-size:14px;line-height:1}
.help-title{margin:-4px 0 2px;font-size:21px;line-height:1.15;font-weight:500;letter-spacing:-.03em;color:#fff}
.quick-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:9px}
.quick-btn{display:flex;align-items:center;gap:8px;min-width:0;min-height:42px;padding:7px 9px;background:rgba(255,255,255,.065);border:1px solid rgba(255,255,255,.11);border-radius:12px;font-size:11px;font-weight:500;color:#e9e7f0;backdrop-filter:blur(12px);-webkit-backdrop-filter:blur(12px);box-shadow:inset 0 1px 0 rgba(255,255,255,.10);transition:background .15s ease,border-color .15s ease,transform .15s ease}
.quick-btn:hover{background:rgba(255,255,255,.13);border-color:rgba(255,255,255,.22);transform:translateY(-1px)}
.quick-btn__ico{width:26px;height:26px;flex:0 0 auto;border-radius:8px;display:grid;place-items:center}
.quick-btn__ico svg{width:14px;height:14px}
.ico-yellow{background:#ffd75e;color:#2a1f00}
.ico-sky{background:#67c5ff;color:#062843}
.ico-blue{background:#7aa7ff;color:#0a2252}
.ico-purple{background:#b79bff;color:#22104f}
.quick-btn span:last-child{white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.copy-link{position:relative;margin-top:auto;display:flex;align-items:center;gap:6px;min-height:36px;padding:4px 5px 4px 13px;background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.11);border-radius:999px;backdrop-filter:blur(12px);-webkit-backdrop-filter:blur(12px);box-shadow:inset 0 1px 0 rgba(255,255,255,.10)}
.copy-link input{flex:1;min-width:0;border:0;background:transparent;color:#c9c7d3;font:inherit;font-size:10.5px;text-overflow:ellipsis;outline:none}
.copy-link input::selection{background:#5b5870}
.copy-btn{width:27px;height:27px;flex:0 0 auto;border:0;border-radius:50%;background:transparent;color:#c9b8ff;display:grid;place-items:center;cursor:pointer;transition:background .15s ease,color .15s ease}
.copy-btn:hover{background:#403d4d;color:#fff}
.copy-btn svg{width:14px;height:14px}
.copy-toast{position:absolute;right:38px;top:-28px;padding:3px 8px;border-radius:999px;background:#fff;color:#17161c;font-size:9.5px;font-weight:700;white-space:nowrap;opacity:0;transform:translateY(4px);pointer-events:none;transition:opacity .15s ease,transform .15s ease}
.copy-toast.is-show{opacity:1;transform:none}

/* Fill the viewport height on desktop */
@media(min-width:941px){
  .app{justify-content:space-between}
  .mid-grid,.bottom-grid{flex:1 1 auto;min-height:0}
  .chart-wrap{flex:1;display:flex;align-items:center;min-width:0}
  .stats-card{justify-content:flex-start}
  .bubbles{flex:0 0 auto;height:188px;margin:auto}
  .recent-card{display:flex;flex-direction:column}
  .recent-grid{flex:1;align-items:stretch}
}

/* Responsive */
@media(max-width:1080px){
  .topnav__link{padding:8px 13px;font-size:12px}
  .card-title{font-size:14px}
  .overview-card{grid-template-columns:minmax(150px,.9fr) minmax(0,2.5fr)}
  .summary-pane{padding:12px 11px;gap:8px}
  .chart-pane{padding:14px 14px 10px}
  .summary-row{padding:8px 9px}
  .summary-row__label{font-size:11.5px}
  .summary-row__count{min-width:26px;height:22px;font-size:10.5px}
  .summary-note{font-size:9.5px;line-height:1.35}
  .chart-pane{gap:5px}
  .integration-card{padding:14px 12px 12px;gap:8px}
  .integration-desc{font-size:10px;line-height:1.4;max-width:none}
  .int-row{min-height:46px;padding:8px 10px 8px 13px;font-size:11.5px}
  .int-row__status{width:24px;height:24px}
  .int-row__label small{font-size:8.5px}
  .bubble--confirmed{width:112px;height:112px;left:0;top:40px}
  .bubble--confirmed strong{font-size:26px}
  .bubble--pending{width:86px;height:86px;right:0}
  .bubble--pending strong{font-size:22px}
  .bubble--cancelled{width:72px;height:72px;right:2px;top:2px}
  .bubble--cancelled strong{font-size:17px}
  .booking-mini{padding:11px}
}
@media(max-width:940px){
  .mid-grid{grid-template-columns:1fr}
  .integration-card{grid-column:auto}
  .integration-desc{max-width:none}
  .int-rows{flex-direction:row;gap:10px;padding-top:8px;margin-top:2px}
  .int-row{flex:1}
  .int-row + .int-row{margin-top:0;transform:none}
  .int-row + .int-row:hover{transform:translateY(-1px)}
  .bottom-grid{grid-template-columns:1fr}
  .quick-grid{grid-template-columns:repeat(2,minmax(0,1fr))}
}
@media(max-width:900px){
  .app{width:100%;max-width:none;min-height:100vh;padding:18px 16px 22px}
  .topnav{display:flex;flex-wrap:wrap;gap:10px}
  .topnav::before{inset:0 -16px}
  .brand{font-size:18px}
  .topnav__menu{order:3;width:100%;margin:0;overflow:visible;justify-content:space-between}
  .topnav__actions{margin-left:auto}
  .hero__title{font-size:26px}
  .hero-stats{gap:22px}
}
@media(max-width:720px){
  .int-rows{flex-direction:column}
  .int-row + .int-row{margin-top:-4px;transform:rotate(-3.5deg)}
  .overview-card{grid-template-columns:1fr;gap:0}
  .summary-pane{border-right:0;border-bottom:1px solid rgba(255,255,255,.12);border-radius:0 0 16px 16px}
  .bottom-grid{grid-template-columns:1fr}
  .bottom-main{grid-template-columns:1fr}
  .stats-card{border-left:0;border-top:1px solid rgba(255,255,255,.12);border-radius:16px 16px 0 0;padding:14px}
  .recent-grid{grid-template-columns:1fr}
  .bubbles{min-height:192px}
  .hero__row{align-items:flex-start;flex-direction:column}
  .hero-stats{width:100%;justify-content:space-between;gap:12px}
  .big-stat{min-width:0}
  .chart-wrap{overflow-x:auto;-webkit-overflow-scrolling:touch;margin:0 -4px;padding:0 4px}
  .chart-svg{min-width:560px}
}
@media(max-width:640px){
  .topnav__link{padding:7px 9px;font-size:11.5px}
}
@media(max-width:430px){
  .app{padding:16px 14px 20px}
  .topnav::before{inset:0 -14px}
  .hero__title{font-size:23px}
  .big-stat__num{font-size:34px}
  .hero-stats{gap:10px}
  .topnav__menu{justify-content:space-between;gap:0}
  .chip{min-width:60px;padding:0 10px}
  .segmented a{padding:6px 9px}
  .recent-tools{width:100%}
  .pill-select{flex:1;justify-content:center}
}
</style>
</head>
<body>
<?php if (!empty($_SESSION['platform_impersonator'])): ?>
  <div class="impersonate-bar">
    <span>Anda masuk sebagai <strong><?= h($siteName) ?></strong> melalui panel master.</span>
    <a href="/master/stop-impersonate.php">← Kembali ke master</a>
  </div>
<?php endif; ?>
<div class="app">

  <header class="topnav">
    <a class="brand" href="index.php" title="<?= h($siteName) ?>"><?= h($siteName) ?></a>
    <nav class="topnav__menu" aria-label="Navigasi utama">
      <a class="topnav__link is-active" href="index.php" aria-current="page">Dashboard</a>
      <details class="nav-more nav-booking">
        <summary class="topnav__link">Booking
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
        </summary>
        <div class="nav-more__panel">
          <a class="nav-more__item" href="bookings.php">Data Booking</a>
          <a class="nav-more__item" href="services.php">Tipe Booking</a>
        </div>
      </details>
      <a class="topnav__link" href="content.php">Konten</a>
      <a class="topnav__link" href="forms.php">Formulir</a>
    </nav>
    <div class="topnav__actions">
      <a class="icon-circle" href="bookings.php" aria-label="Cari booking" title="Cari booking">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
      </a>
      <a class="icon-circle bell" href="form-submissions.php" aria-label="Submission formulir" title="Submission formulir">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.7 21a2 2 0 0 1-3.4 0"/></svg>
        <?php if ($newSubmissions > 0): ?><span class="bell__dot" aria-hidden="true"></span><?php endif; ?>
      </a>
      <details class="avatar-menu">
        <summary aria-label="Menu akun <?= h($ownerName) ?>"><span class="avatar"><?= h(mb_strtoupper(mb_substr($ownerName, 0, 1))) ?></span></summary>
        <div class="avatar-menu__panel">
          <div class="avatar-menu__head">
            <strong><?= h($ownerName) ?></strong>
            <span><?= h((string)($user['email'] ?? '')) ?></span>
          </div>
          <a class="avatar-menu__item" href="settings.php">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 7h10M18 7h2M4 17h2M10 17h10"/><circle cx="16" cy="7" r="2"/><circle cx="8" cy="17" r="2"/></svg>
            Pengaturan
          </a>
          <a class="avatar-menu__item" href="calendar.php">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>
            Integrasi Google
          </a>
          <a class="avatar-menu__item danger" href="logout.php">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5"/><path d="M21 12H9"/></svg>
            Keluar
          </a>
        </div>
      </details>
    </div>
  </header>

  <section class="hero" aria-labelledby="welcomeTitle">
    <h1 class="hero__title" id="welcomeTitle">Selamat datang, <span><?= h($ownerName) ?></span></h1>
    <div class="hero__row">
      <div class="chips" aria-label="Ringkasan status booking">
        <a class="chip-group" href="bookings.php?status=confirmed">
          <span class="chip-group__label">Terkonfirmasi</span>
          <span class="chip chip--blue"><?= $pctConfirmed ?>%</span>
        </a>
        <a class="chip-group" href="bookings.php?status=pending">
          <span class="chip-group__label">Menunggu</span>
          <span class="chip chip--white"><?= $pctPending ?>%</span>
        </a>
        <a class="chip-group" href="bookings.php?status=cancelled">
          <span class="chip-group__label">Dibatalkan</span>
          <span class="chip chip--dark"><?= $pctCancelled ?>%</span>
        </a>
        <a class="chip-group" href="bookings.php?status=all">
          <span class="chip-group__label">Total booking</span>
          <span class="chip chip--hatch"><?= (int)$totalAll ?></span>
        </a>
      </div>

      <div class="hero-stats">
        <div class="big-stat">
          <div class="big-stat__numrow">
            <span class="trend <?= $pctConfirmed > 0 ? 'trend--green' : 'trend--orange' ?>" aria-hidden="true">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"<?= $pctConfirmed > 0 ? '' : ' style="transform:rotate(180deg)"' ?>><path d="M12 19V5"/><path d="m5 12 7-7 7 7"/></svg>
              <?= $pctConfirmed ?>%
            </span>
            <span class="big-stat__num"><?= (int)$totalConfirmed ?></span>
          </div>
          <span class="big-stat__label">Booking aktif</span>
        </div>
        <div class="big-stat">
          <div class="big-stat__numrow">
            <span class="trend <?= $pctToday > 0 ? 'trend--blue' : 'trend--orange' ?>" aria-hidden="true">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"<?= $pctToday > 0 ? '' : ' style="transform:rotate(180deg)"' ?>><path d="M12 19V5"/><path d="m5 12 7-7 7 7"/></svg>
              <?= $pctToday ?>%
            </span>
            <span class="big-stat__num"><?= (int)$totalToday ?></span>
          </div>
          <span class="big-stat__label">Booking hari ini</span>
        </div>
        <div class="big-stat">
          <div class="big-stat__numrow">
            <span class="trend trend--orange" aria-hidden="true">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"<?= $pctSubs > 0 ? '' : ' style="transform:rotate(180deg)"' ?>><path d="M12 19V5"/><path d="m5 12 7-7 7 7"/></svg>
              <?= $pctSubs ?>%
            </span>
            <span class="big-stat__num"><?= (int)$newSubmissions ?></span>
          </div>
          <span class="big-stat__label">Submission baru</span>
        </div>
      </div>
    </div>
  </section>

  <main class="mid-grid">
    <section class="card overview-card" aria-label="Ringkasan dan frekuensi booking">
      <div class="summary-pane" aria-labelledby="summaryTitle">
      <h2 class="card-title" id="summaryTitle">Ringkasan</h2>
      <a class="summary-row" href="bookings.php?status=pending">
        <span class="summary-row__dot dot--blue" aria-hidden="true"></span>
        <span class="summary-row__label">Menunggu</span>
        <span class="summary-row__count"><?= (int)$totalPending ?></span>
      </a>
      <a class="summary-row" href="bookings.php?status=confirmed">
        <span class="summary-row__dot dot--green" aria-hidden="true"></span>
        <span class="summary-row__label">Terkonfirmasi</span>
        <span class="summary-row__count"><?= (int)$totalConfirmed ?></span>
      </a>
      <a class="summary-row" href="bookings.php?status=cancelled">
        <span class="summary-row__dot dot--muted" aria-hidden="true"></span>
        <span class="summary-row__label">Dibatalkan</span>
        <span class="summary-row__count"><?= (int)$totalCancelled ?></span>
      </a>
      <p class="summary-note">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a15 15 0 0 1 0 18M12 3a15 15 0 0 0 0 18"/></svg>
        <span><?= h($peakNote) ?></span>
      </p>
      </div>

      <div class="chart-pane" aria-labelledby="chartTitle">
      <div class="chart-head">
        <div>
          <h2 class="card-title" id="chartTitle">Frekuensi booking</h2>
          <div class="chart-legend" aria-hidden="true">
            <span><i class="legend-dot legend-dot--blue"></i>Terkonfirmasi</span>
            <span><i class="legend-dot legend-dot--muted"></i>Dibatalkan</span>
          </div>
        </div>
        <nav class="segmented" aria-label="Rentang grafik">
          <a href="?range=365" class="<?= $range === '365' ? 'is-active' : '' ?>">12 bulan</a>
          <a href="?range=30" class="<?= $range === '30' ? 'is-active' : '' ?>">30 hari</a>
          <a href="?range=7" class="<?= $range === '7' ? 'is-active' : '' ?>">1 minggu</a>
        </nav>
      </div>
      <div class="chart-wrap">
        <svg class="chart-svg" viewBox="0 0 <?= $chartW ?> <?= $chartH ?>" role="img" aria-label="Grafik frekuensi booking: <?= (int)array_sum($seriesConfirmed) ?> terkonfirmasi dan <?= (int)array_sum($seriesCancelled) ?> dibatalkan pada rentang ini.">
          <?php for ($g = 0; $g < 6; $g++): ?>
            <?php $gx = $padL + ($plotW * $g / 5); ?>
            <line x1="<?= number_format($gx, 2, '.', '') ?>" y1="<?= $padT ?>" x2="<?= number_format($gx, 2, '.', '') ?>" y2="<?= $padT + $plotH ?>" stroke="#3a3844" stroke-width="1" opacity=".55"/>
          <?php endfor; ?>
          <?php for ($t = 0; $t <= 4; $t++): ?>
            <?php
              $tickVal = (int)round($maxVal * (4 - $t) / 4);
              $ty = $padT + ($plotH * $t / 4) + 3;
            ?>
            <text x="<?= $padL - 8 ?>" y="<?= number_format($ty, 2, '.', '') ?>" text-anchor="end" fill="#9694a4" font-size="10" font-family="DM Sans, sans-serif"><?= $tickVal ?></text>
          <?php endfor; ?>
          <path d="<?= h($cancelledPath) ?>" fill="none" stroke="#8e8c9e" stroke-width="2" stroke-linecap="round"/>
          <path d="<?= h($confirmedPath) ?>" fill="none" stroke="#5a6cff" stroke-width="2" stroke-linecap="round"/>
          <?php if (!$hasChartData): ?>
            <text x="<?= $padL + $plotW / 2 ?>" y="<?= $padT + $plotH / 2 ?>" text-anchor="middle" fill="#8f8d9c" font-size="10" font-family="DM Sans, sans-serif">Belum ada booking pada rentang ini</text>
          <?php endif; ?>
          <?php if ($hasChartData && $peakValue > 0 && isset($bucketList[$peakIndex])): ?>
            <?php
              [$peakX, $peakY] = $pointFor($peakIndex, $peakValue);
              $tipW = 116;
              $tipH = 42;
              $tipX = max($padL, min($peakX - $tipW / 2, $chartW - $padR - $tipW));
              $tipY = $peakY - $tipH - 14;
              if ($tipY < 2) {
                  $tipY = $peakY + 16;
              }
            ?>
            <rect x="<?= number_format($tipX, 2, '.', '') ?>" y="<?= number_format($tipY, 2, '.', '') ?>" width="<?= $tipW ?>" height="<?= $tipH ?>" rx="9" fill="#3d3b47" stroke="#565366" stroke-width="1"/>
            <text x="<?= number_format($tipX + 10, 2, '.', '') ?>" y="<?= number_format($tipY + 16, 2, '.', '') ?>" fill="#f1eff7" font-size="8.5" font-weight="600" font-family="DM Sans, sans-serif"><?= h((string)$bucketList[$peakIndex]['full']) ?></text>
            <text x="<?= number_format($tipX + 10, 2, '.', '') ?>" y="<?= number_format($tipY + 31, 2, '.', '') ?>" fill="#d6d4e0" font-size="8.5" font-family="DM Sans, sans-serif"><?= (int)$peakValue ?> booking</text>
            <circle cx="<?= number_format($peakX, 2, '.', '') ?>" cy="<?= number_format($peakY, 2, '.', '') ?>" r="8" fill="#ffffff2e"/>
            <circle cx="<?= number_format($peakX, 2, '.', '') ?>" cy="<?= number_format($peakY, 2, '.', '') ?>" r="4.5" fill="#5a6cff" stroke="#fff" stroke-width="1.5"/>
          <?php endif; ?>
          <?php foreach ($xTickIndexes as $tickIndex): ?>
            <?php
              [$tickX] = $pointFor($tickIndex, 0);
              $tickLabel = (string)($bucketList[$tickIndex]['short'] ?? '');
            ?>
            <text x="<?= number_format($tickX, 2, '.', '') ?>" y="<?= $chartH - 10 ?>" text-anchor="middle" fill="#9694a4" font-size="9" font-family="DM Sans, sans-serif"><?= h($tickLabel) ?></text>
          <?php endforeach; ?>
        </svg>
      </div>
      </div>
    </section>

    <aside class="card integration-card" aria-labelledby="integrationTitle">
      <div class="integration-head">
        <h2 class="card-title" id="integrationTitle">Integrasi Google</h2>
        <a class="arrow-btn arrow-btn--glass" href="calendar.php" aria-label="Buka pengaturan Integrasi Google" title="Buka Integrasi Google">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M7 17 17 7"/><path d="M8 7h9v9"/></svg>
        </a>
      </div>
      <p class="integration-desc">
        <?php if ($googleConnected): ?>
          Kalender tersambung. Ketersediaan slot dan tautan Meet otomatis tersinkron dengan jadwal bisnis.
        <?php else: ?>
          Hubungkan Google Calendar agar ketersediaan slot terdeteksi dan event booking langsung masuk kalender.
        <?php endif; ?>
      </p>
      <div class="int-rows">
        <a class="int-row" href="calendar.php">
          <span class="int-row__label">Kalender<small><?= $googleConnected ? 'Tersambung' : 'Belum tersambung' ?></small></span>
          <span class="int-row__status<?= $googleConnected ? '' : ' is-off' ?>" aria-hidden="true">
            <?php if ($googleConnected): ?>
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="m5 13 4 4L19 7"/></svg>
            <?php else: ?>
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M6 12h12"/></svg>
            <?php endif; ?>
          </span>
        </a>
        <a class="int-row" href="calendar.php">
          <span class="int-row__label">Google Meet<small><?= $googleConnected ? 'Siap digunakan' : 'Aktif setelah tersambung' ?></small></span>
          <span class="int-row__status<?= $googleConnected ? '' : ' is-off' ?>" aria-hidden="true">
            <?php if ($googleConnected): ?>
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="m5 13 4 4L19 7"/></svg>
            <?php else: ?>
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M6 12h12"/></svg>
            <?php endif; ?>
          </span>
        </a>
      </div>
    </aside>
  </main>

  <section class="bottom-grid">
    <section class="card bottom-main" aria-label="Booking terbaru dan statistik">
    <section class="recent-card" aria-labelledby="recentTitle">
      <div class="recent-head">
        <h2 class="card-title" id="recentTitle"><?= h($recentTitle) ?></h2>
        <div class="recent-tools">
          <a class="pill-select" href="bookings.php">Terbaru
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg>
          </a>
          <a class="pill-select" href="bookings.php?status=all">Semua
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg>
          </a>
        </div>
      </div>
      <?php if (!$bookingCards): ?>
        <div class="empty-mini">Belum ada booking. Bagikan tautan booking agar pelanggan bisa memilih jadwal.</div>
      <?php else: ?>
        <div class="recent-grid<?= count($bookingCards) === 1 ? ' recent-grid--single' : '' ?>">
          <?php foreach ($bookingCards as $b): ?>
            <?php
              $status = (string)($b['status'] ?? 'pending');
              $statusLabel = $statusLabels[$status] ?? ucfirst($status);
              $customerName = trim((string)($b['customer_name'] ?? '')) ?: 'Pelanggan';
              $customerEmail = trim((string)($b['customer_email'] ?? ''));
              if ($customerEmail === '') {
                  $customerEmail = trim((string)($b['customer_phone'] ?? ''));
              }
              $notes = trim((string)($b['notes'] ?? ''));
              $serviceName = trim((string)($b['service_name'] ?? ''));
              if ($serviceName === '') {
                  $serviceName = trim((string)($b['service_db_name'] ?? ''));
              }
              $desc = $notes !== '' ? $notes : ($serviceName !== '' ? 'Layanan: ' . $serviceName : 'Tanpa catatan tambahan.');
              $hue = ((int)($b['id'] ?? 0) * 67) % 360;
              $bookingDate = (string)($b['date'] ?? '');
              $dateLabel = $shortDate($bookingDate);
              if (substr($bookingDate, 0, 4) !== $today->format('Y')) {
                  $dateLabel .= ' ' . substr($bookingDate, 0, 4);
              }
            ?>
            <a class="booking-mini" href="bookings.php">
              <div class="booking-mini__top">
                <span class="status-pill status-pill--<?= h($status) ?>"><?= h($statusLabel) ?></span>
                <span class="booking-mini__meta">
                  <strong><?= h($bookingCode($b)) ?></strong>
                  <?= h($dateLabel) ?><?= ($b['time'] ?? '') !== '' ? ' · ' . h((string)$b['time']) : '' ?>
                </span>
              </div>
              <p class="booking-mini__desc"><?= h($desc) ?></p>
              <div class="booking-mini__person">
                <span class="avatar avatar--sm" style="background:linear-gradient(135deg,hsl(<?= $hue ?> 78% 62%),hsl(<?= ($hue + 48) % 360 ?> 72% 48%))" aria-hidden="true"><?= h(mb_strtoupper(mb_substr($customerName, 0, 1))) ?></span>
                <span>
                  <strong><?= h($customerName) ?></strong>
                  <small><?= h($customerEmail) ?></small>
                </span>
              </div>
            </a>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>

    <section class="stats-card" aria-labelledby="statsTitle">
      <div class="stats-head">
        <h2 class="card-title" id="statsTitle">Statistik</h2>
        <a class="arrow-btn" href="bookings.php?status=all" aria-label="Lihat semua booking" title="Lihat semua booking">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M7 17 17 7"/><path d="M8 7h9v9"/></svg>
        </a>
      </div>
      <div class="bubbles" role="img" aria-label="Distribusi status booking: <?= $pctConfirmed ?>% terkonfirmasi, <?= $pctPending ?>% menunggu, <?= $pctCancelled ?>% dibatalkan.">
        <div class="bubble bubble--confirmed"><strong><?= $pctConfirmed ?>%</strong><span>Terkonfirmasi</span></div>
        <div class="bubble bubble--cancelled"><strong><?= $pctCancelled ?>%</strong><span>Dibatalkan</span></div>
        <div class="bubble bubble--pending"><strong><?= $pctPending ?>%</strong><span>Menunggu</span></div>
      </div>
    </section>
    </section>

    <section class="card help-card" aria-labelledby="helpTitle">
      <p class="help-hi">Hai, <?= h($ownerName) ?> <span aria-hidden="true">👋</span></p>
      <h2 class="help-title" id="helpTitle">Ada yang bisa dibantu?</h2>
      <div class="quick-grid">
        <a class="quick-btn" href="content.php">
          <span class="quick-btn__ico ico-yellow" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg>
          </span>
          <span>Edit konten</span>
        </a>
        <a class="quick-btn" href="forms.php">
          <span class="quick-btn__ico ico-sky" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="3" width="16" height="18" rx="2"/><path d="M8 8h8M8 12h8M8 16h5"/></svg>
          </span>
          <span>Formulir</span>
        </a>
        <a class="quick-btn" href="settings.php">
          <span class="quick-btn__ico ico-purple" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7h9M17 7h3M4 17h3M12 17h8"/><circle cx="15" cy="7" r="2"/><circle cx="9" cy="17" r="2"/></svg>
          </span>
          <span>Pengaturan</span>
        </a>
      </div>
      <div class="copy-link">
        <span class="copy-toast" id="copyToast" role="status" aria-live="polite">Tersalin</span>
        <input id="bookingUrl" type="text" value="<?= h($bookingAbsUrl) ?>" readonly aria-label="Tautan halaman booking">
        <button type="button" class="copy-btn" id="copyBooking" aria-label="Salin tautan booking" title="Salin tautan booking">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3.5 13.6 8l4.4 1.6-4.4 1.6L12 15.6l-1.6-4.4L6 9.6 10.4 8Z"/><path d="M18.5 15.5 19.2 17.3 21 18l-1.8.7-.7 1.8-.7-1.8L16 18l1.8-.7Z"/></svg>
        </button>
      </div>
    </section>
  </section>

</div>
<script>
(function () {
  // Sticky navbar: show glass bar once the page is scrolled
  var topNav = document.querySelector('.topnav');
  if (topNav) {
    var syncNav = function () {
      topNav.classList.toggle('is-stuck', topNav.getBoundingClientRect().top <= 0.5);
    };
    window.addEventListener('scroll', syncNav, { passive: true });
    window.addEventListener('resize', syncNav);
    syncNav();
  }
  var copyBtn = document.getElementById('copyBooking');
  var urlInput = document.getElementById('bookingUrl');
  var toast = document.getElementById('copyToast');
  if (copyBtn && urlInput && toast) {
    copyBtn.addEventListener('click', function () {
      var show = function () {
        toast.classList.add('is-show');
        window.clearTimeout(copyBtn._t);
        copyBtn._t = window.setTimeout(function () { toast.classList.remove('is-show'); }, 1400);
      };
      var fallback = function () {
        try { urlInput.focus(); urlInput.select(); document.execCommand('copy'); } catch (e) {}
        show();
      };
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(urlInput.value).then(show, fallback);
      } else {
        fallback();
      }
    });
  }
  document.addEventListener('click', function (e) {
    document.querySelectorAll('details.avatar-menu, details.nav-more').forEach(function (menu) {
      if (menu.open && !e.target.closest('details.avatar-menu, details.nav-more')) {
        menu.open = false;
      }
    });
    var item = e.target.closest('.nav-more__item');
    if (item) {
      var more = item.closest('details.nav-more');
      if (more) more.open = false;
    }
  });
})();
</script>
</body>
</html>
