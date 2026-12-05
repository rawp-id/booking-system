<?php
/**
 * public/booking.php — Halaman booking pelanggan ala Cal.com
 * - Multi-step / Split layout (Profile & Info | Calendar | Slots | Booking Form Modal/Step)
 * - Cal.com look & feel (Clean minimalist, modern typography, crisp borders, slick time picker)
 * - Sign in with Google (Client OAuth via redirect ke Google)
 * - Fallback / Mode Tamu (Pengisian manual, Google Calendar otomatis kirim RSVP email undangan 'sendUpdates=all')
 * - Full backward-compatible backend integration (POST create, AJAX ?ajax=slots)
 */
declare(strict_types=1);

require __DIR__ . '/../config/env.php';
require_once __DIR__ . '/../src/helpers.php';
require_once __DIR__ . '/../src/Db.php';
require_once __DIR__ . '/../src/Tenant.php';
require_once __DIR__ . '/../src/Saas.php';
require_once __DIR__ . '/../src/Auth.php';
require_once __DIR__ . '/../src/Booking.php';
require_once __DIR__ . '/../src/Calendar.php';
require_once __DIR__ . '/../src/Cms.php';
require_once __DIR__ . '/../src/Mailer.php';
require_once __DIR__ . '/../src/GoogleClient.php';

use App\{Db, Booking, Calendar, Cms, GoogleClient, Mailer, Saas, Tenant};

/**
 * CSRF token untuk formulir booking dibuat stateless (HMAC) supaya tetap
 * valid saat halaman dipasang sebagai iframe di domain lain, di mana cookie
 * sesi pihak ketiga sering diblokir browser.
 */
function bookingCsrfSecret(): string
{
    $secret = (string)env('APP_KEY', '');
    if ($secret === '') {
        $secret = hash('sha256', APP_ROOT . '|' . (string)env('DB_PATH', 'database/bookings.sqlite'));
    }
    return $secret;
}

function bookingCsrfToken(): string
{
    $payload = time() . '.' . bin2hex(random_bytes(8));
    return $payload . '.' . hash_hmac('sha256', $payload, bookingCsrfSecret());
}

function bookingCsrfValid(string $token): bool
{
    $parts = explode('.', $token);
    if (count($parts) !== 3) {
        return false;
    }
    [$ts, $nonce, $sig] = $parts;
    if (!ctype_digit($ts) || strlen($nonce) < 8) {
        return false;
    }
    // Berlaku 7 hari agar formulir yang dibiarkan terbuka tetap bisa dikirim.
    if (time() - (int)$ts > 604800) {
        return false;
    }
    return hash_equals(hash_hmac('sha256', $ts . '.' . $nonce, bookingCsrfSecret()), $sig);
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
Saas::install();

$bookingCsrf = bookingCsrfToken();

// Jika diakses langsung (mis. Apache memetakan /booking ke file ini),
// tentukan tenant dari URL /b/{slug}/booking atau sesi terakhir.
if (Tenant::id() <= 0) {
    $path = (string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?? '/');
    if (preg_match('~^/b/([a-z0-9][a-z0-9-]*)/booking(?:\.php)?/?$~', $path, $m)) {
        Tenant::setBySlug($m[1]);
    }
    if (Tenant::id() <= 0) {
        $slug = (string)($_SESSION['booking_business_slug'] ?? '');
        $business = $slug !== '' ? Tenant::findBySlug($slug) : null;
        if (!$business) {
            $business = Tenant::defaultBusiness();
        }
        Tenant::set($business);
    }
}
if (Tenant::id() <= 0) {
    http_response_code(404);
    echo 'Bisnis tidak ditemukan.';
    exit;
}
Cms::install();

$bookingBase = Tenant::url('booking');
$embed = isset($_GET['embed']) && (string)$_GET['embed'] !== '0';
$formOnly = isset($_GET['form']) && (string)$_GET['form'] !== '0';
$siteName = Cms::setting('site_name', Tenant::name());
$bookingIntro = Cms::setting('booking_intro', 'Pilih waktu yang paling sesuai. Konfirmasi dan link pertemuan dikirim otomatis ke email Anda.');
$autoMeet = Cms::setting('auto_meet', '1') === '1';
$contactEmail = Cms::setting('contact_email', '');
$contactPhone = Cms::setting('contact_phone', '');
$contactWhatsapp = Cms::setting('contact_whatsapp', '');
$contactAddress = Cms::setting('contact_address', '');

$tzName = Tenant::timezone();
$tz = new DateTimeZone($tzName);
$tzLabel = ['Asia/Jakarta' => 'WIB', 'Asia/Makassar' => 'WITA', 'Asia/Jayapura' => 'WIT'][$tzName] ?? $tzName;
$todayObj = new DateTimeImmutable('today', $tz);
$today = $todayObj->format('Y-m-d');
$maxDays = (int)Tenant::setting('max_days_ahead', 60);
$maxDateObj = $todayObj->modify('+' . $maxDays . ' days');
$maxDate = $maxDateObj->format('Y-m-d');

$services = Booking::services();
$selectedBookId = (int)($_GET['service_id'] ?? $_GET['book'] ?? 0);
$currentBook = null;

if ($selectedBookId > 0) {
    foreach ($services as $s) {
        if ((int)$s['id'] === $selectedBookId) {
            $currentBook = $s;
            break;
        }
    }
}

if (!$currentBook && !empty($_GET['service'])) {
    $currentBook = Booking::serviceByName((string)$_GET['service']);
}

if (!$currentBook && !empty($services)) {
    $currentBook = $services[0];
}

$bookServices = $currentBook ? Booking::bookingServices((int)$currentBook['id']) : [];
$selectedBookingServiceId = (int)($_GET['booking_service'] ?? 0);
$currentBookingService = null;
if ($selectedBookingServiceId > 0) {
    foreach ($bookServices as $bs) {
        if ((int)$bs['id'] === $selectedBookingServiceId) {
            $currentBookingService = $bs;
            break;
        }
    }
}
if (!$currentBookingService && !empty($bookServices)) {
    $currentBookingService = $bookServices[0];
}
if (!$currentBookingService && $currentBook) {
    // Fallback untuk data lama yang belum punya layanan.
    $currentBookingService = [
        'id' => 0,
        'name' => (string)$currentBook['name'],
        'description' => (string)($currentBook['description'] ?? ''),
        'duration' => (int)($currentBook['duration'] ?? 30),
        'price' => (int)($currentBook['price'] ?? 0),
    ];
}

$selectedBookName = (string)($currentBook['name'] ?? '');
$selectedServiceName = (string)($currentBookingService['name'] ?? '');
$selectedServiceDuration = (int)($currentBookingService['duration'] ?? 30);
$selectedBookingServiceId = (int)($currentBookingService['id'] ?? 0);
$availability = Booking::availability($currentBook);

// Pengaturan pertemuan mengikuti tipe booking (book), lalu pengaturan bisnis.
$meetingSettings = Booking::meetingSettings($currentBook);
$meetingMode = $meetingSettings['mode'];
$meetingLocation = $meetingSettings['location'];

// Semua pertanyaan aktif dirender; JavaScript hanya menampilkan yang sesuai
// dengan tipe booking yang dipilih.
$allCustomFields = Booking::fields();

$selectedDate = (string)($_GET['date'] ?? $_POST['date'] ?? $today);

$error = '';
$notice = '';
$available = [];
$confirmation = $_SESSION['booking_confirmation'] ?? null;
unset($_SESSION['booking_confirmation']);

// Ambil data client login dari session jika ada
$clientUser = $_SESSION['client_user'] ?? null;

// Redirect URI universal untuk login pelanggan (dipakai semua bisnis).
$clientRedirectUri = GoogleClient::redirectUri();

try {
    // 1. AJAX slots endpoint
    if (isset($_GET['ajax']) && $_GET['ajax'] === 'slots') {
        $date = (string)($_GET['date'] ?? '');
        $bookingServiceId = (int)($_GET['booking_service'] ?? 0);
        header('Content-Type: application/json; charset=utf-8');
        if ($bookingServiceId > 0) {
            echo json_encode(['slots' => Booking::slotsForBookingService($date, $bookingServiceId)]);
        } else {
            $serviceName = (string)($_GET['service'] ?? '');
            echo json_encode(['slots' => Booking::slotsByName($date, $serviceName)]);
        }
        exit;
    }

    // 2. Action Logout Google Client
    if (isset($_GET['action']) && $_GET['action'] === 'logout_google') {
        unset($_SESSION['client_user']);
        header('Location: ' . $bookingBase . ($selectedDate ? '?date=' . urlencode($selectedDate) : '') . ($embed ? ($selectedDate ? '&' : '?') . 'embed=1' : ''));
        exit;
    }

    // 3. Action Login Google (Redirect ke Google OAuth)
    if (isset($_GET['action']) && $_GET['action'] === 'login_google') {
        $clientId = env('GOOGLE_CLIENT_ID', '');
        if (!$clientId) {
            throw new RuntimeException('GOOGLE_CLIENT_ID belum dikonfigurasi di .env.');
        }
        $_SESSION['booking_business_slug'] = Tenant::slug();
        // Konteks dibawa di state bertanda tangan supaya callback universal
        // (/oauth/google) tahu bisnis dan pilihan booking yang harus dipulihkan.
        $state = GoogleClient::encodeState([
            'slug' => Tenant::slug(),
            'book' => (int)($currentBook['id'] ?? 0),
            'booking_service' => (int)($currentBookingService['id'] ?? 0),
            'service' => (string)($_GET['service'] ?? $selectedServiceName),
            'date' => (string)($_GET['date'] ?? $selectedDate),
            'time' => (string)($_GET['time'] ?? ''),
            'embed' => $embed,
            'form' => $formOnly,
            'popup' => !empty($_GET['popup']),
        ]);

        $params = [
            'client_id' => $clientId,
            'redirect_uri' => $clientRedirectUri,
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'state' => $state,
            'prompt' => 'select_account',
        ];
        header('Location: https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query($params));
        exit;
    }

    // 4. Booking Form Submission (POST)
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!bookingCsrfValid((string)($_POST['csrf'] ?? ''))) {
            throw new RuntimeException('Sesi tidak valid. Silakan muat ulang halaman.');
        }
        $name = trim((string)($_POST['name'] ?? ''));
        $email = trim((string)($_POST['email'] ?? ''));
        $phone = trim((string)($_POST['phone'] ?? ''));
        $notes = trim((string)($_POST['notes'] ?? ''));
        $time = (string)($_POST['time'] ?? '');
        $service = (string)($_POST['service'] ?? '');
        $bookId = (int)($_POST['service_id'] ?? 0);
        $bookingServiceId = (int)($_POST['booking_service_id'] ?? 0);
        $postDate = (string)($_POST['date'] ?? $selectedDate);
        $isRequest = $formOnly || !empty($_POST['form_only']);

        if (strlen($name) < 2 || strlen($name) > 100) {
            throw new RuntimeException('Nama harus 2–100 karakter.');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Email tidak valid.');
        }
        if (strlen($phone) < 8 || strlen($phone) > 25 || !preg_match('/^[0-9+().\s-]+$/', $phone)) {
            throw new RuntimeException('Nomor WhatsApp tidak valid.');
        }
        if (strlen($notes) > 1000) {
            throw new RuntimeException('Catatan maksimal 1000 karakter.');
        }
        if (!$isRequest && !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $time)) {
            throw new RuntimeException('Jam booking tidak valid.');
        }
        $book = $bookId > 0 ? Booking::service($bookId) : Booking::serviceByName($service);
        if (!$book) {
            throw new RuntimeException('Tipe booking tidak valid.');
        }
        $bookingService = $bookingServiceId > 0 ? Booking::bookingService($bookingServiceId) : null;
        if ($bookingService && (int)$bookingService['service_id'] !== (int)$book['id']) {
            throw new RuntimeException('Layanan tidak sesuai dengan tipe booking.');
        }
        $duration = $bookingService ? (int)$bookingService['duration'] : (int)$book['duration'];
        $serviceMeeting = Booking::meetingSettings($book);

        // Kumpulkan jawaban pertanyaan tambahan dan validasi field wajib.
        $formData = [];
        foreach (Booking::fieldsForService((int)$book['id']) as $field) {
            $key = (string)$field['field_key'];
            $type = (string)$field['type'];
            if ($type === 'checkbox') {
                $value = !empty($_POST['custom'][$key]) ? 'Ya' : 'Tidak';
                if (!empty($field['required']) && $value !== 'Ya') {
                    throw new RuntimeException('" ' . $field['label'] . '" harus dicentang.');
                }
            } else {
                $value = trim((string)($_POST['custom'][$key] ?? ''));
            }
            if (!empty($field['required']) && $type !== 'checkbox' && $value === '') {
                throw new RuntimeException('Pertanyaan "' . $field['label'] . '" wajib diisi.');
            }
            if ($type === 'select' && $value !== '') {
                $options = Booking::fieldOptions($field);
                if ($options && !in_array($value, $options, true)) {
                    throw new RuntimeException('Pilihan untuk "' . $field['label'] . '" tidak valid.');
                }
            }
            if (mb_strlen($value) > 2000) {
                throw new RuntimeException('Jawaban "' . $field['label'] . '" terlalu panjang.');
            }
            if ($value !== '') {
                $formData[$key] = ['label' => (string)$field['label'], 'value' => $value];
            }
        }

        if ($isRequest) {
            $booking = Booking::createRequest([
                'service_id' => (int)$book['id'],
                'service' => (string)$book['name'],
                'booking_service_id' => $bookingServiceId,
                'booking_service_name' => $bookingService['name'] ?? (string)$book['name'],
                'name' => $name,
                'email' => $email,
                'phone' => $phone,
                'notes' => $notes,
                'duration' => $duration,
                'business_name' => $siteName,
                'form_data' => $formData,
            ]);

            $confirmation = [
                'id' => $booking['id'],
                'name' => $booking['customer_name'],
                'email' => $booking['customer_email'],
                'phone' => $booking['customer_phone'],
                'book' => $booking['service_name'],
                'service' => $booking['booking_service_name'] ?: $booking['service_name'],
                'date' => '',
                'time' => '',
                'duration' => $duration,
                'meet_link' => '',
                'meeting_mode' => $booking['meeting_mode'] ?? $serviceMeeting['mode'],
                'meeting_location' => $serviceMeeting['location'],
                'form_data' => $formData,
                'is_google_user' => !empty($clientUser),
                'is_request' => true,
            ];

            if (!$embed) {
                $_SESSION['booking_confirmation'] = $confirmation;
                header('Location: ' . $bookingBase . '?booked=1&form=1&service_id=' . (int)$book['id']);
                exit;
            }
        } else {
            $booking = Booking::create([
                'service_id' => (int)$book['id'],
                'service' => (string)$book['name'],
                'booking_service_id' => $bookingServiceId,
                'booking_service_name' => $bookingService['name'] ?? (string)$book['name'],
                'name' => $name,
                'email' => $email,
                'phone' => $phone,
                'notes' => $notes,
                'date' => $postDate,
                'time' => $time,
                'duration' => $duration,
                'business_name' => $siteName,
                'form_data' => $formData,
            ]);

            $confirmation = [
                'id' => $booking['id'],
                'name' => $booking['customer_name'],
                'email' => $booking['customer_email'],
                'phone' => $booking['customer_phone'],
                'book' => $booking['service_name'],
                'service' => $booking['booking_service_name'] ?: $booking['service_name'],
                'date' => $booking['date'],
                'time' => $booking['time'],
                'duration' => $duration,
                'google_admin_link' => $booking['google_admin_link'] ?? '',
                'meet_link' => $booking['meet_link'] ?? '',
                'meeting_mode' => $booking['meeting_mode'] ?? $serviceMeeting['mode'],
                'meeting_location' => $serviceMeeting['location'],
                'form_data' => $formData,
                'is_google_user' => !empty($clientUser),
            ];

            // Email konfirmasi mandiri bersifat opsional (MAIL_ENABLED=1).
            try {
                Mailer::sendBookingConfirmation($booking + ['duration' => $duration], [
                    'business_name' => $siteName,
                    'meeting_location' => $serviceMeeting['location'],
                ]);
            } catch (Throwable $e) {
                // Jangan gagalkan booking hanya karena email gagal terkirim.
            }

            if (!$embed) {
                $_SESSION['booking_confirmation'] = $confirmation;
                header('Location: ' . $bookingBase . '?booked=1');
                exit;
            }
        }
    }

    if (!$confirmation && $currentBook) {
        if ($selectedBookingServiceId > 0) {
            $available = Booking::slotsForBookingService($selectedDate, $selectedBookingServiceId);
        } else {
            $available = Booking::slots($selectedDate, (int)$currentBook['id']);
        }
    }
    if (isset($_GET['booked'])) {
        $notice = $formOnly
            ? 'Permintaan booking diterima. Admin akan menghubungi Anda untuk menentukan jadwal.'
            : 'Booking berhasil! Konfirmasi dan link pertemuan dikirim ke email Anda.';
    }
} catch (Throwable $e) {
    if (isset($_GET['ajax'])) {
        http_response_code(400);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => $e->getMessage()]);
        exit;
    }
    $error = $e->getMessage();
}

if (!function_exists('h')) {
    function h(mixed $v): string
    {
        return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

// Generate web direct Add to Google Calendar link untuk konfirmasi
function makeGoogleCalendarWebLink(array $c): string
{
    global $siteName;
    try {
        $tz = new DateTimeZone(Tenant::timezone());
        $start = new DateTimeImmutable($c['date'] . ' ' . $c['time'], $tz);
        $end = $start->modify('+' . (int)$c['duration'] . ' minutes');
        $startUtc = $start->setTimezone(new DateTimeZone('UTC'))->format('Ymd\THis\Z');
        $endUtc = $end->setTimezone(new DateTimeZone('UTC'))->format('Ymd\THis\Z');
        
        $params = [
            'action' => 'TEMPLATE',
            'text' => $siteName . ' — ' . $c['service'],
            'dates' => $startUtc . '/' . $endUtc,
            'details' => 'Janji temu untuk ' . $c['name'] . ' (' . $c['service'] . '). Dibuat melalui sistem booking.',
        ];
        return 'https://calendar.google.com/calendar/render?' . http_build_query($params);
    } catch (\Throwable $e) {
        return '#';
    }
}
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= $currentBook ? h($currentBook['name']) . ' · ' : '' ?><?= h($siteName) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>
:root {
  --font-sans: 'Inter', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
  --bg: #0b0f17;
  --page-bg: #f8fafc;
  --card-bg: #ffffff;
  --card-border: #e2e8f0;
  --divider: #f1f5f9;
  --text-main: #0f172a;
  --text-muted: #64748b;
  --text-subtle: #94a3b8;
  --brand-black: #111827;
  --brand-black-hover: #1f2937;
  --accent: #2563eb;
  --accent-light: #eff6ff;
  --accent-border: #bfdbfe;
  --surface-hover: #f1f5f9;
  --surface-active: #e2e8f0;
  --focus-ring: rgba(37, 99, 235, 0.2);
  --radius-lg: 18px;
  --radius-md: 10px;
  --radius-sm: 6px;
  --shadow-cal: 0 10px 25px -5px rgba(0, 0, 0, 0.05), 0 8px 10px -6px rgba(0, 0, 0, 0.03);
}

* { box-sizing: border-box; margin: 0; padding: 0; }
html { -webkit-tap-highlight-color: transparent; }
body {
  font-family: var(--font-sans);
  background-color: var(--page-bg);
  color: var(--text-main);
  min-height: 100vh;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  padding: 32px 16px;
  line-height: 1.5;
  -webkit-font-smoothing: antialiased;
}

/* Wrapper Card */
.cal-container {
  width: 100%;
  max-width: 1040px;
  background: var(--card-bg);
  border: 1px solid var(--card-border);
  border-radius: var(--radius-lg);
  box-shadow: var(--shadow-cal);
  overflow: hidden;
  display: flex;
  flex-direction: column;
  transition: all 0.2s ease;
}

/* Top alerts */
.alert {
  padding: 12px 18px;
  font-size: 14px;
  display: flex;
  align-items: center;
  gap: 10px;
  border-bottom: 1px solid transparent;
}
.alert.err { background: #fef2f2; color: #b91c1c; border-color: #fee2e2; }
.alert.ok { background: #f0fdf4; color: #15803d; border-color: #dcfce7; }

/* Cal Split Layout */
.cal-grid {
  display: grid;
  grid-template-columns: 310px 1fr 300px;
  min-height: 520px;
}
.cal-grid.no-slots {
  grid-template-columns: 320px 1fr;
}
.cal-grid.view-form {
  grid-template-columns: 340px 1fr;
}
.cal-grid.form-only {
  grid-template-columns: 1fr;
  min-height: auto;
}
.cal-grid.form-only .cal-form-pane {
  max-width: 620px;
  width: 100%;
  margin: 0 auto;
  padding: 34px 38px 40px;
}
.form-only-head {
  margin-bottom: 22px;
  padding-bottom: 18px;
  border-bottom: 1px solid var(--divider);
}
.form-only-org {
  display: block;
  font-size: 12px;
  font-weight: 700;
  letter-spacing: .6px;
  text-transform: uppercase;
  color: var(--text-subtle);
  margin-bottom: 6px;
}
.form-only-title {
  font-size: 24px;
  font-weight: 700;
  letter-spacing: -.5px;
  line-height: 1.2;
  color: var(--text-main);
  margin: 0 0 8px;
}
.form-only-service {
  margin: 0 0 12px;
  font-size: 14px;
  line-height: 1.5;
  color: var(--text-muted);
}
.form-only-service strong {
  color: var(--text-main);
  font-weight: 700;
}
.form-only-meta {
  display: flex;
  flex-wrap: wrap;
  gap: 7px;
}
.form-only-chip {
  display: inline-flex;
  align-items: center;
  font-size: 12.5px;
  font-weight: 600;
  color: var(--text-muted);
  background: #f8fafc;
  border: 1px solid var(--card-border);
  border-radius: 999px;
  padding: 4px 10px;
}
.cal-grid.form-only .booking-summary {
  display: none;
}

/* Sidebar / Left Column */
.cal-sidebar {
  padding: 32px 28px;
  border-right: 1px solid var(--card-border);
  display: flex;
  flex-direction: column;
  background: #ffffff;
}
.brand-badge {
  display: flex;
  align-items: center;
  gap: 12px;
  margin-bottom: 24px;
}
.brand-avatar {
  width: 44px;
  height: 44px;
  border-radius: 50%;
  background: #0f172a;
  color: #ffffff;
  display: flex;
  align-items: center;
  justify-content: center;
  font-weight: 700;
  font-size: 18px;
  letter-spacing: -0.5px;
}
.brand-info {
  display: flex;
  flex-direction: column;
}
.brand-org {
  font-size: 13px;
  font-weight: 500;
  color: var(--text-muted);
}
.brand-name {
  font-size: 15px;
  font-weight: 700;
  color: var(--text-main);
  letter-spacing: -0.2px;
}

.event-details {
  margin-bottom: 24px;
}
.event-title {
  font-size: 20px;
  font-weight: 700;
  color: var(--text-main);
  letter-spacing: -0.4px;
  line-height: 1.3;
  margin-bottom: 14px;
}
.event-meta {
  display: flex;
  flex-direction: column;
  gap: 10px;
  color: var(--text-muted);
  font-size: 14px;
  font-weight: 500;
}
.meta-item {
  display: flex;
  align-items: center;
  gap: 10px;
}
.meta-icon {
  width: 18px;
  height: 18px;
  color: var(--text-muted);
  flex-shrink: 0;
}

/* Service picker dropdown in sidebar */
.service-selector {
  margin-top: 10px;
  margin-bottom: 20px;
}
.service-label {
  display: block;
  font-size: 12px;
  font-weight: 600;
  text-transform: uppercase;
  letter-spacing: 0.5px;
  color: var(--text-subtle);
  margin-bottom: 6px;
}
.select-styled {
  width: 100%;
  padding: 9px 12px;
  font-size: 14px;
  font-weight: 500;
  color: var(--text-main);
  border: 1px solid var(--card-border);
  border-radius: var(--radius-md);
  background: #fff;
  cursor: pointer;
  appearance: none;
  background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 24 24' stroke='%2364748b'%3E%3Cpath stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M19 9l-7 7-7-7'%3E%3C/path%3E%3C/svg%3E");
  background-repeat: no-repeat;
  background-position: right 10px center;
  background-size: 16px;
  outline: none;
  transition: border-color .15s;
}
.select-styled:focus {
  border-color: var(--brand-black);
}

.event-desc {
  font-size: 13.5px;
  color: var(--text-muted);
  line-height: 1.5;
  margin-top: auto;
  padding-top: 20px;
  border-top: 1px solid var(--divider);
}

/* Center Column / Interactive Calendar */
.cal-main {
  padding: 32px 28px;
  display: flex;
  flex-direction: column;
}
.cal-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 24px;
}
.cal-month-title {
  font-size: 17px;
  font-weight: 600;
  color: var(--text-main);
  letter-spacing: -0.3px;
}
.cal-nav-buttons {
  display: flex;
  gap: 4px;
}
.cal-nav-btn {
  background: transparent;
  border: 1px solid var(--card-border);
  border-radius: var(--radius-md);
  width: 34px;
  height: 34px;
  display: flex;
  align-items: center;
  justify-content: center;
  cursor: pointer;
  color: var(--text-muted);
  transition: all 0.15s;
}
.cal-nav-btn:hover:not(:disabled) {
  background: var(--surface-hover);
  color: var(--text-main);
}
.cal-nav-btn:disabled {
  opacity: 0.3;
  cursor: not-allowed;
}

.cal-days-grid {
  display: grid;
  grid-template-columns: repeat(7, 1fr);
  gap: 6px;
  text-align: center;
}
.cal-day-label {
  font-size: 12px;
  font-weight: 600;
  text-transform: uppercase;
  color: var(--text-subtle);
  padding-bottom: 8px;
}
.cal-day-cell {
  aspect-ratio: 1;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 14px;
  font-weight: 500;
  border-radius: 50%;
  border: none;
  background: transparent;
  color: var(--text-main);
  cursor: pointer;
  position: relative;
  transition: all 0.15s cubic-bezier(0.4, 0, 0.2, 1);
  user-select: none;
}
.cal-day-cell:hover:not(:disabled):not(.is-selected) {
  background: var(--surface-hover);
}
.cal-day-cell:disabled {
  color: #cbd5e1;
  cursor: not-allowed;
}
.cal-day-cell.is-selected {
  background: #111827 !important;
  color: #ffffff !important;
  font-weight: 600;
}
.cal-day-cell.is-today:not(.is-selected)::after {
  content: '';
  position: absolute;
  bottom: 4px;
  width: 4px;
  height: 4px;
  border-radius: 50%;
  background: var(--text-main);
}

.cal-timezone-footer {
  margin-top: auto;
  padding-top: 24px;
  display: flex;
  align-items: center;
  gap: 8px;
  font-size: 13px;
  color: var(--text-muted);
}
.cal-timezone-footer svg {
  width: 15px;
  height: 15px;
  color: var(--text-subtle);
}

/* Right Column / Slot Time Picker */
.cal-slots {
  padding: 32px 24px;
  border-left: 1px solid var(--card-border);
  background: #ffffff;
  display: flex;
  flex-direction: column;
  max-height: 580px;
  overflow-y: auto;
}
.slots-header {
  font-size: 15px;
  font-weight: 600;
  color: var(--text-main);
  margin-bottom: 16px;
  letter-spacing: -0.2px;
}
.slots-list {
  display: flex;
  flex-direction: column;
  gap: 8px;
  overflow-y: auto;
  padding-right: 4px;
}
.slots-list::-webkit-scrollbar {
  width: 4px;
}
.slots-list::-webkit-scrollbar-thumb {
  background: #cbd5e1;
  border-radius: 4px;
}

.slot-item {
  width: 100%;
  padding: 12px 14px;
  border: 1px solid var(--card-border);
  background: #ffffff;
  border-radius: var(--radius-md);
  font-size: 14.5px;
  font-weight: 600;
  color: var(--text-main);
  cursor: pointer;
  text-align: center;
  transition: all 0.15s ease;
  display: flex;
  align-items: center;
  justify-content: center;
}
.slot-item:hover {
  border-color: var(--brand-black);
  background: var(--surface-hover);
}
.slot-item.is-selected {
  background: var(--brand-black);
  color: #ffffff;
  border-color: var(--brand-black);
}

.slots-empty {
  text-align: center;
  padding: 40px 16px;
  color: var(--text-muted);
  font-size: 13.5px;
  background: #f8fafc;
  border-radius: var(--radius-md);
  border: 1px dashed var(--card-border);
}

/* Form View (Step 2 Booking Details) */
.cal-form-pane {
  padding: 36px 36px;
  display: flex;
  flex-direction: column;
  background: #ffffff;
}
.form-back-btn {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-size: 13.5px;
  font-weight: 500;
  color: var(--text-muted);
  background: transparent;
  border: none;
  cursor: pointer;
  margin-bottom: 20px;
  padding: 4px 0;
  transition: color 0.15s;
}
.form-back-btn:hover {
  color: var(--text-main);
}
.form-heading {
  font-size: 18px;
  font-weight: 700;
  letter-spacing: -0.3px;
  color: var(--text-main);
  margin-bottom: 16px;
}

/* Google Sign-In Bar (Cal.com style) */
.google-auth-box {
  margin-bottom: 20px;
}
.btn-google-auth {
  width: 100%;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 12px;
  padding: 11px 16px;
  border: 1px solid var(--card-border);
  border-radius: var(--radius-md);
  background: #ffffff;
  color: var(--text-main);
  font-size: 14px;
  font-weight: 600;
  text-decoration: none;
  transition: all 0.15s ease;
  box-shadow: 0 1px 2px rgba(0,0,0,0.04);
}
.btn-google-auth:hover {
  background: #f8fafc;
  border-color: #cbd5e1;
}
.btn-google-auth svg {
  width: 18px;
  height: 18px;
}
.logged-in-badge {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 10px 14px;
  background: #f0fdf4;
  border: 1px solid #bbf7d0;
  border-radius: var(--radius-md);
  margin-bottom: 20px;
}
.user-identity {
  display: flex;
  align-items: center;
  gap: 10px;
}
.user-avatar-img {
  width: 32px;
  height: 32px;
  border-radius: 50%;
}
.user-avatar-initial {
  width: 32px;
  height: 32px;
  border-radius: 50%;
  background: #15803d;
  color: #fff;
  display: flex;
  align-items: center;
  justify-content: center;
  font-weight: 600;
  font-size: 14px;
}
.user-meta-txt {
  font-size: 13px;
  color: #166534;
  line-height: 1.3;
}
.user-meta-txt strong {
  display: block;
  font-size: 13.5px;
  color: #14532d;
}
.btn-logout-client {
  font-size: 12px;
  color: #dc2626;
  text-decoration: none;
  font-weight: 600;
}
.btn-logout-client:hover {
  text-decoration: underline;
}

.or-divider {
  display: flex;
  align-items: center;
  text-align: center;
  margin: 18px 0;
  color: var(--text-subtle);
  font-size: 12px;
  text-transform: uppercase;
  letter-spacing: 0.5px;
}
.or-divider::before,
.or-divider::after {
  content: '';
  flex: 1;
  border-bottom: 1px solid var(--divider);
}
.or-divider:not(:empty)::before {
  margin-right: .75em;
}
.or-divider:not(:empty)::after {
  margin-left: .75em;
}

.notice-guest-rsvp {
  font-size: 12.5px;
  color: var(--text-muted);
  background: #f8fafc;
  border: 1px solid var(--card-border);
  padding: 10px 12px;
  border-radius: var(--radius-sm);
  margin-bottom: 16px;
  display: flex;
  align-items: flex-start;
  gap: 8px;
}
.notice-guest-rsvp svg {
  width: 16px;
  height: 16px;
  color: #2563eb;
  flex-shrink: 0;
  margin-top: 1px;
}

.cal-field {
  margin-bottom: 18px;
}
.cal-label {
  display: block;
  font-size: 13px;
  font-weight: 600;
  color: var(--text-main);
  margin-bottom: 6px;
}
.cal-label .req {
  color: #ef4444;
}
.cal-input, .cal-textarea {
  width: 100%;
  padding: 10px 14px;
  border: 1px solid var(--card-border);
  border-radius: var(--radius-md);
  font-family: inherit;
  font-size: 14.5px;
  color: var(--text-main);
  outline: none;
  transition: border-color .15s, box-shadow .15s;
  background: #fff;
}
.cal-input:focus, .cal-textarea:focus {
  border-color: var(--brand-black);
  box-shadow: 0 0 0 3px rgba(17, 24, 39, 0.08);
}
.cal-textarea {
  resize: vertical;
  min-height: 80px;
}
.cal-btn-submit {
  width: 100%;
  padding: 12px 18px;
  border-radius: var(--radius-md);
  background: var(--brand-black);
  color: #ffffff;
  border: none;
  font-family: inherit;
  font-size: 14.5px;
  font-weight: 600;
  cursor: pointer;
  transition: background 0.15s, transform 0.05s;
  margin-top: 8px;
}
.cal-btn-submit:hover {
  background: var(--brand-black-hover);
}
.cal-btn-submit:active {
  transform: scale(0.99);
}

/* Confirmation Card */
.cal-confirm-card {
  padding: 56px 32px;
  text-align: center;
  display: flex;
  flex-direction: column;
  align-items: center;
  max-width: 540px;
  margin: 0 auto;
}
.confirm-icon-wrap {
  width: 60px;
  height: 60px;
  border-radius: 50%;
  background: #dcfce7;
  color: #15803d;
  display: flex;
  align-items: center;
  justify-content: center;
  margin-bottom: 20px;
}
.confirm-title {
  font-size: 24px;
  font-weight: 700;
  letter-spacing: -0.5px;
  color: var(--text-main);
  margin-bottom: 8px;
}
.confirm-sub {
  font-size: 15px;
  color: var(--text-muted);
  margin-bottom: 24px;
}
.confirm-rsvp-box {
  background: #eff6ff;
  border: 1px solid #bfdbfe;
  color: #1e40af;
  padding: 12px 16px;
  border-radius: var(--radius-md);
  font-size: 13.5px;
  margin-bottom: 20px;
  width: 100%;
  text-align: left;
  display: flex;
  align-items: flex-start;
  gap: 10px;
}
.confirm-rsvp-box svg {
  width: 18px;
  height: 18px;
  color: #2563eb;
  flex-shrink: 0;
  margin-top: 2px;
}
.confirm-box {
  width: 100%;
  border: 1px solid var(--card-border);
  border-radius: var(--radius-md);
  padding: 20px;
  text-align: left;
  background: #f8fafc;
  margin-bottom: 24px;
  display: flex;
  flex-direction: column;
  gap: 10px;
  font-size: 14px;
}
.confirm-row {
  display: flex;
  align-items: center;
  gap: 12px;
  color: var(--text-main);
}
.confirm-row svg {
  color: var(--text-muted);
  flex-shrink: 0;
}
.confirm-actions {
  display: flex;
  gap: 10px;
  width: 100%;
  flex-wrap: wrap;
}
.btn-add-gcal {
  flex: 1;
  min-width: 200px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  background: #ffffff;
  border: 1px solid var(--card-border);
  color: var(--text-main);
  padding: 11px 16px;
  border-radius: var(--radius-md);
  font-weight: 600;
  font-size: 14px;
  text-decoration: none;
  transition: all 0.15s;
}
.btn-add-gcal:hover {
  background: var(--surface-hover);
  border-color: #cbd5e1;
}
.btn-reset {
  flex: 1;
  min-width: 160px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  padding: 11px 16px;
  border-radius: var(--radius-md);
  border: 1px solid transparent;
  background: var(--brand-black);
  color: #ffffff;
  font-size: 14px;
  font-weight: 600;
  text-decoration: none;
  transition: all 0.15s;
}
.btn-reset:hover {
  background: var(--brand-black-hover);
}

/* Footer note */
.cal-page-footer {
  margin-top: 24px;
  font-size: 13px;
  color: var(--text-muted);
  display: flex;
  align-items: center;
  gap: 8px;
}
.cal-page-footer a {
  color: var(--text-main);
  text-decoration: none;
  font-weight: 600;
}

/* Mode iframe: tanpa chrome halaman, latar transparan */
body.is-embed {
  background: transparent;
  padding: 0;
  min-height: 0;
  display: block;
}
body.is-embed .cal-container {
  max-width: 100%;
  border: 0;
  border-radius: 0;
  box-shadow: none;
}
body.is-embed .cal-page-footer {
  display: none;
}

/* Confirmation: Google Meet */
.confirm-meet-box {
  width: 100%;
  background: #eef2ff;
  border: 1px solid #c7d2fe;
  border-radius: var(--radius-md);
  padding: 16px;
  margin-bottom: 20px;
  text-align: left;
  display: flex;
  flex-direction: column;
  gap: 12px;
}
.confirm-meet-box strong {
  display: block;
  color: #3730a3;
  font-size: 14.5px;
  margin-bottom: 3px;
}
.confirm-meet-box p {
  margin: 0;
  font-size: 13px;
  color: #4338ca;
  line-height: 1.5;
}
.btn-join-meet {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 9px;
  background: #4f46e5;
  color: #ffffff;
  padding: 11px 18px;
  border-radius: var(--radius-md);
  font-weight: 600;
  font-size: 14px;
  text-decoration: none;
  border: none;
  transition: background .15s;
}
.btn-join-meet:hover { background: #4338ca; }

/* Step indicator */
.step-indicator {
  display: flex;
  align-items: center;
  gap: 8px;
  margin-bottom: 18px;
  flex-wrap: wrap;
}
.step-pill {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-size: 12px;
  font-weight: 600;
  color: var(--text-subtle);
  background: #f8fafc;
  border: 1px solid var(--card-border);
  border-radius: 999px;
  padding: 5px 10px;
}
.step-pill.is-active {
  color: #0f172a;
  background: #ffffff;
  border-color: #cbd5e1;
  box-shadow: 0 1px 2px rgba(15,23,42,.06);
}
.step-pill.is-done {
  color: #15803d;
  background: #f0fdf4;
  border-color: #bbf7d0;
}
.step-pill .num {
  width: 17px;
  height: 17px;
  border-radius: 50%;
  background: currentColor;
  color: #fff;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  font-size: 10px;
}
.step-pill.is-active .num { background: #0f172a; }
.step-pill.is-done .num { background: #15803d; }

/* Service description + meeting info in sidebar */
.service-description {
  font-size: 13px;
  color: var(--text-muted);
  line-height: 1.55;
  margin-top: 10px;
}
.meeting-badge {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-size: 12px;
  font-weight: 600;
  padding: 5px 10px;
  border-radius: 999px;
  margin-top: 12px;
  width: fit-content;
}
.meeting-badge.online { background: #eef2ff; color: #4338ca; }
.meeting-badge.offline { background: #ecfdf5; color: #047857; }
.sidebar-contact {
  margin-top: 16px;
  padding-top: 14px;
  border-top: 1px solid var(--divider);
  display: flex;
  flex-direction: column;
  gap: 7px;
  font-size: 12.5px;
  color: var(--text-muted);
}
.sidebar-contact a { color: var(--text-main); text-decoration: none; font-weight: 600; }

/* Booking summary in form step */
.booking-summary {
  background: #f8fafc;
  border: 1px solid var(--card-border);
  border-radius: var(--radius-md);
  padding: 14px 16px;
  margin-bottom: 20px;
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 10px 18px;
  font-size: 13px;
}
.booking-summary .label {
  display: block;
  font-size: 11px;
  text-transform: uppercase;
  letter-spacing: .4px;
  color: var(--text-subtle);
  font-weight: 600;
  margin-bottom: 2px;
}
.booking-summary strong { font-size: 13.5px; color: var(--text-main); }

.custom-check {
  display: flex;
  align-items: flex-start;
  gap: 9px;
  font-size: 14px;
  color: var(--text-main);
}
.custom-check input { width: auto; margin-top: 2px; }

/* Responsive */
@media (max-width: 900px) {
  body { padding: 16px 8px; }
  .cal-container { border-radius: 14px; }
  .cal-grid,
  .cal-grid.view-form {
    grid-template-columns: 1fr;
    min-height: auto;
  }
  .cal-sidebar {
    border-right: none;
    border-bottom: 1px solid var(--card-border);
    padding: 24px 20px;
  }
  .cal-main {
    padding: 24px 20px;
    border-bottom: 1px solid var(--card-border);
  }
  .cal-slots {
    border-left: none;
    padding: 24px 20px;
    max-height: 380px;
  }
  .cal-form-pane {
    padding: 24px 20px;
  }
  .cal-grid.form-only .cal-form-pane {
    max-width: none;
    padding: 24px 20px 28px;
  }
}
</style>
</head>
<body class="<?= $embed ? 'is-embed' : '' ?>">

<?php if (!empty($clientUser) && !empty($_GET['popup'])): ?>
<script>
(function () {
  var user = <?= json_encode([
      'name' => (string)($clientUser['name'] ?? ''),
      'email' => (string)($clientUser['email'] ?? ''),
      'picture' => (string)($clientUser['picture'] ?? ''),
  ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
  try {
    if (window.opener) {
      window.opener.postMessage({ type: 'booking:google-login', user: user }, '*');
    }
  } catch (e) {}
  window.close();
})();
</script>
<?php endif; ?>

<div class="cal-container">
  <?php if ($notice): ?>
    <div class="alert ok">
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 11.01"></polyline></svg>
      <span><?= h($notice) ?></span>
    </div>
  <?php endif; ?>
  <?php if ($error): ?>
    <div class="alert err">
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line></svg>
      <span><?= h($error) ?></span>
    </div>
  <?php endif; ?>

  <?php if ($confirmation): ?>
    <?php if (!empty($confirmation['is_request'])): ?>
      <!-- PERMINTAAN BOOKING (FORM ONLY) -->
      <?php
        $__resetUrl = $bookingBase . '?form=1' . ($embed ? '&embed=1' : '')
            . (!empty($currentBook) ? '&service_id=' . (int)$currentBook['id'] : '');
        $__reqBook = (string)($confirmation['book'] ?? '');
      ?>
      <div class="cal-confirm-card">
        <div class="confirm-icon-wrap">
          <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path></svg>
        </div>
        <h2 class="confirm-title">Permintaan Booking Diterima</h2>
        <p class="confirm-sub">Terima kasih, <strong><?= h($confirmation['name']) ?></strong>. Permintaan Anda sudah kami terima. Admin akan menghubungi <strong><?= h($confirmation['email']) ?></strong> untuk menentukan jadwal.</p>

        <div class="confirm-box">
          <div class="confirm-row">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle></svg>
            <span><strong><?= h($confirmation['name']) ?></strong> (<?= h($confirmation['phone']) ?>)</span>
          </div>
          <div class="confirm-row">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
            <span><?= ($__reqBook !== '' && $__reqBook !== $confirmation['service']) ? h($__reqBook) . ' — ' : '' ?><?= h($confirmation['service']) ?> (<?= (int)$confirmation['duration'] ?> menit)</span>
          </div>
          <?php if (empty($confirmation['is_request'])): ?>
          <div class="confirm-row">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path><circle cx="12" cy="10" r="3"></circle></svg>
            <span>
              <?php if (($confirmation['meeting_mode'] ?? '') === 'offline'): ?>
                Tatap muka<?= !empty($confirmation['meeting_location']) ? ' · ' . h($confirmation['meeting_location']) : '' ?>
              <?php else: ?>
                Online — link Meet dikirim setelah jadwal dikonfirmasi
              <?php endif; ?>
            </span>
          </div>
          <?php endif; ?>
          <div class="confirm-row">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
            <span>Jadwal: <strong>menunggu konfirmasi admin</strong></span>
          </div>
          <?php if (!empty($confirmation['form_data'])): ?>
            <?php foreach ($confirmation['form_data'] as $answer): ?>
              <div class="confirm-row">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 11l3 3L22 4"></path><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"></path></svg>
                <span><span class="muted"><?= h($answer['label']) ?>:</span> <?= h($answer['value']) ?></span>
              </div>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>

        <div class="confirm-actions">
          <a href="<?= h($__resetUrl) ?>" class="btn-reset">Kirim Permintaan Lain</a>
        </div>
      </div>
    <?php else: ?>
    <!-- SUCCESS CONFIRMATION (CAL.COM STYLE) -->
    <div class="cal-confirm-card">
      <div class="confirm-icon-wrap">
        <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
      </div>
      <h2 class="confirm-title">Jadwal Anda Telah Dikonfirmasi!</h2>
      <p class="confirm-sub">Konfirmasi booking telah dikirim ke <strong><?= h($confirmation['email']) ?></strong>.</p>

      <?php if (!empty($confirmation['meet_link'])): ?>
        <div class="confirm-meet-box">
          <div>
            <strong>Google Meet siap dipakai</strong>
            <p>Link pertemuan juga dikirim ke email Anda. Simpan link ini untuk bergabung pada jadwal yang dipilih.</p>
          </div>
          <a class="btn-join-meet" href="<?= h($confirmation['meet_link']) ?>" target="_blank" rel="noopener">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="23 7 16 12 23 17 23 7"></polygon><rect x="1" y="5" width="15" height="14" rx="2" ry="2"></rect></svg>
            Gabung Google Meet
          </a>
        </div>
      <?php else: ?>
        <div class="confirm-rsvp-box">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="16" x2="12" y2="12"></line><line x1="12" y1="8" x2="12.01" y2="8"></line></svg>
          <div>
            <strong>Notifikasi email:</strong> Konfirmasi jadwal dikirim ke email Anda. Jika Google Calendar terhubung, undangan kalender muncul otomatis—klik <strong>Accept / Terima</strong> untuk mengonfirmasi kehadiran.
          </div>
        </div>
      <?php endif; ?>

      <div class="confirm-box">
        <div class="confirm-row">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle></svg>
          <span><strong><?= h($confirmation['name']) ?></strong> (<?= h($confirmation['phone']) ?>)</span>
        </div>
        <div class="confirm-row">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
          <?php $__bookName = (string)($confirmation['book'] ?? ''); ?>
          <span><?= ($__bookName !== '' && $__bookName !== $confirmation['service']) ? h($__bookName) . ' — ' : '' ?><?= h($confirmation['service']) ?> (<?= (int)$confirmation['duration'] ?> menit)</span>
        </div>
        <div class="confirm-row">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
          <span><?= h($confirmation['date']) ?> · <strong><?= h($confirmation['time']) ?> <?= h($tzLabel) ?></strong></span>
        </div>
        <div class="confirm-row">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path><circle cx="12" cy="10" r="3"></circle></svg>
          <span>
            <?php if (($confirmation['meeting_mode'] ?? '') === 'offline'): ?>
              Tatap muka
            <?php elseif (!empty($confirmation['meet_link'])): ?>
              Online via Google Meet
            <?php else: ?>
              Online
            <?php endif; ?>
            <?php if (($confirmation['meeting_mode'] ?? '') === 'offline' && !empty($confirmation['meeting_location'])): ?>
              · <?= h($confirmation['meeting_location']) ?>
            <?php endif; ?>
          </span>
        </div>
        <?php if (!empty($confirmation['form_data'])): ?>
          <?php foreach ($confirmation['form_data'] as $answer): ?>
            <div class="confirm-row">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 11l3 3L22 4"></path><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"></path></svg>
              <span><span class="muted"><?= h($answer['label']) ?>:</span> <?= h($answer['value']) ?></span>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>

      <div class="confirm-actions">
        <?php if (!empty($confirmation['meet_link'])): ?>
          <a href="<?= h($confirmation['meet_link']) ?>" target="_blank" rel="noopener" class="btn-join-meet">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="23 7 16 12 23 17 23 7"></polygon><rect x="1" y="5" width="15" height="14" rx="2" ry="2"></rect></svg>
            Gabung Google Meet
          </a>
        <?php endif; ?>
        <a href="<?= h(makeGoogleCalendarWebLink($confirmation)) ?>" target="_blank" rel="noopener" class="btn-add-gcal">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
          Buka di Google Calendar
        </a>
        <a href="<?= h($bookingBase . ($embed ? '?embed=1' . ($formOnly ? '&form=1' : '') . '&service_id=' . (int)($currentBook['id'] ?? 0) : '')) ?>" class="btn-reset"><?= $formOnly ? 'Kirim Permintaan Lain' : 'Jadwalkan Sesi Lain' ?></a>
      </div>
    </div>
    <?php endif; ?>

  <?php else: ?>

    <!-- MAIN BOOKING WIDGET -->
    <div class="cal-grid<?= $formOnly ? ' view-form form-only' : '' ?>" id="calGrid">
      
      <?php if (!$formOnly): ?>
      <!-- LEFT SIDEBAR -->
      <aside class="cal-sidebar">
        <div class="brand-badge">
          <div class="brand-avatar">
            <?= h(strtoupper(substr($siteName !== '' ? $siteName : 'Booking', 0, 1))) ?>
          </div>
          <div class="brand-info">
            <span class="brand-org"><?= h($siteName) ?></span>
            <span class="brand-name" id="sidebarOrgName"><?= h($selectedBookName !== '' ? $selectedBookName : 'Booking') ?></span>
          </div>
        </div>

        <?php if (!$formOnly): ?>
        <div class="step-indicator" id="bookingSteps">
          <span class="step-pill is-active" data-step="date"><span class="num">1</span> Tanggal</span>
          <span class="step-pill" data-step="time"><span class="num">2</span> Jam</span>
          <span class="step-pill" data-step="form"><span class="num">3</span> Detail</span>
        </div>
        <?php else: ?>
        <div class="step-indicator">
          <span class="step-pill is-active" data-step="form"><span class="num">1</span> Detail Permintaan</span>
        </div>
        <?php endif; ?>

        <div class="event-details">
          <h1 class="event-title" id="displayServiceName"><?= h($selectedServiceName) ?></h1>
          <p class="service-description" id="displayServiceDescription"><?= h((string)($currentBookingService['description'] ?? $currentBook['description'] ?? '')) ?></p>
          
          <?php if (count($services) > 1 && !$embed): ?>
            <div class="service-selector">
              <label class="service-label" for="bookSelect">Tipe Booking</label>
              <select id="bookSelect" class="select-styled">
                <?php foreach ($services as $s): ?>
                  <option value="<?= (int)$s['id'] ?>" <?= ((int)$s['id'] === (int)($currentBook['id'] ?? 0)) ? 'selected' : '' ?>>
                    <?= h($s['name']) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
          <?php endif; ?>

          <div class="service-selector" <?= count($bookServices) <= 1 ? 'style="display:none"' : '' ?>>
            <label class="service-label" for="serviceSelect">Pilih Layanan</label>
            <select id="serviceSelect" class="select-styled" data-book-description="<?= h((string)($currentBook['description'] ?? '')) ?>" <?= count($bookServices) <= 1 ? 'disabled' : '' ?>>
              <?php if (!$bookServices): ?>
                <option value="0" data-name="<?= h((string)($currentBook['name'] ?? '')) ?>" data-duration="<?= (int)($currentBook['duration'] ?? 30) ?>" data-description="<?= h((string)($currentBook['description'] ?? '')) ?>">
                  <?= h((string)($currentBook['name'] ?? '')) ?> (<?= (int)($currentBook['duration'] ?? 30) ?>m)
                </option>
              <?php else: ?>
                <?php foreach ($bookServices as $bs): ?>
                  <option value="<?= (int)$bs['id'] ?>" data-name="<?= h($bs['name']) ?>" data-duration="<?= (int)$bs['duration'] ?>" data-description="<?= h((string)($bs['description'] ?? '')) ?>" <?= ((int)$bs['id'] === $selectedBookingServiceId) ? 'selected' : '' ?>>
                    <?= h($bs['name']) ?> (<?= (int)$bs['duration'] ?>m)
                  </option>
                <?php endforeach; ?>
              <?php endif; ?>
            </select>
          </div>

          <span class="meeting-badge <?= $meetingMode === 'offline' ? 'offline' : 'online' ?>" id="meetingBadge">
            <?php if ($meetingMode === 'offline'): ?>
              <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path><circle cx="12" cy="10" r="3"></circle></svg>
              Tatap muka
            <?php else: ?>
              <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="23 7 16 12 23 17 23 7"></polygon><rect x="1" y="5" width="15" height="14" rx="2" ry="2"></rect></svg>
              Online via Google Meet
            <?php endif; ?>
          </span>

          <div class="event-meta" style="margin-top:16px">
            <div class="meta-item">
              <svg class="meta-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
              <span id="displayDuration"><?= $selectedServiceDuration ?> Menit</span>
            </div>
            <div class="meta-item">
              <svg class="meta-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><line x1="2" y1="12" x2="22" y2="12"></line><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"></path></svg>
              <span><?= h($tzName) ?> · <?= h($tzLabel) ?></span>
            </div>
            <?php if ($meetingMode === 'offline' && $meetingLocation !== ''): ?>
              <div class="meta-item" id="meetingLocationItem">
                <svg class="meta-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path><circle cx="12" cy="10" r="3"></circle></svg>
                <span id="meetingLocationText"><?= h($meetingLocation) ?></span>
              </div>
            <?php else: ?>
              <div class="meta-item" id="meetingLocationItem" style="display:none">
                <svg class="meta-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path><circle cx="12" cy="10" r="3"></circle></svg>
                <span id="meetingLocationText"></span>
              </div>
            <?php endif; ?>
          </div>
        </div>

        <div class="sidebar-contact">
          <?php if ($contactWhatsapp !== ''): ?>
            <span>WhatsApp: <a href="https://wa.me/<?= h(preg_replace('/\D+/', '', $contactWhatsapp)) ?>" target="_blank" rel="noopener"><?= h($contactPhone !== '' ? $contactPhone : $contactWhatsapp) ?></a></span>
          <?php elseif ($contactPhone !== ''): ?>
            <span>Telepon: <a href="tel:<?= h($contactPhone) ?>"><?= h($contactPhone) ?></a></span>
          <?php endif; ?>
          <?php if ($contactEmail !== ''): ?>
            <span>Email: <a href="mailto:<?= h($contactEmail) ?>"><?= h($contactEmail) ?></a></span>
          <?php endif; ?>
        </div>

        <div class="event-desc">
          <?= h($formOnly ? 'Isi formulir di samping. Admin akan menghubungi Anda untuk menentukan jadwal.' : $bookingIntro) ?>
        </div>
      </aside>
      <?php endif; ?>

      <?php if (!$formOnly): ?>
      <!-- CENTER STEP: DATE PICKER -->
      <section class="cal-main" id="calDatePane">
        <div class="cal-header">
          <div class="cal-month-title" id="calMonthTitle">Bulan Tahun</div>
          <div class="cal-nav-buttons">
            <button type="button" class="cal-nav-btn" id="prevMonthBtn" aria-label="Bulan sebelumnya">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="15 18 9 12 15 6"></polyline></svg>
            </button>
            <button type="button" class="cal-nav-btn" id="nextMonthBtn" aria-label="Bulan berikutnya">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="9 18 15 12 9 6"></polyline></svg>
            </button>
          </div>
        </div>

        <div class="cal-days-grid" id="calDaysGrid">
          <!-- Calendar cells populated by JavaScript -->
        </div>

        <div class="cal-timezone-footer">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><line x1="2" y1="12" x2="22" y2="12"></line><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"></path></svg>
          <span>Zona Waktu: <strong><?= h($tzName) ?></strong></span>
        </div>
      </section>

      <!-- RIGHT STEP: SLOTS TIME PICKER -->
      <section class="cal-slots" id="calSlotsPane">
        <div class="slots-header" id="slotsHeaderDate">Pilih Jam</div>
        <div class="slots-list" id="slotsContainer">
          <!-- Slot buttons rendered via JS -->
          <div class="slots-empty">Memuat slot...</div>
        </div>
      </section>
      <?php endif; ?>

      <!-- STEP 3: DETAILS FORM (Shown when slot is clicked) -->
      <section class="cal-form-pane" id="calFormPane" style="<?= $formOnly ? 'display:flex' : 'display:none' ?>;">
        <?php if (!$formOnly): ?>
        <button type="button" class="form-back-btn" id="formBackBtn">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>
          Kembali pilih jadwal
        </button>
        <?php endif; ?>

        <?php if ($formOnly): ?>
        <div class="form-only-head">
          <span class="form-only-org"><?= h($siteName) ?></span>
          <h1 class="form-only-title">Kirim Permintaan Booking</h1>
          <p class="form-only-service">
            <strong id="formOnlyServiceName"><?= h($selectedServiceName) ?></strong><span id="formOnlyServiceDesc"><?php $__foDesc = (string)($currentBookingService['description'] ?? $currentBook['description'] ?? ''); ?><?= $__foDesc !== '' ? ' — ' . h($__foDesc) : '' ?></span>
          </p>
          <div class="form-only-meta">
            <span class="form-only-chip" id="formOnlyDuration"><?= (int)$selectedServiceDuration ?> menit</span>
            <span class="form-only-chip">Jadwal menyusul</span>
            <span class="form-only-chip">Admin akan menghubungi Anda</span>
          </div>

          <?php if (count($services) > 1 && !$embed): ?>
            <div class="service-selector">
              <label class="service-label" for="bookSelect">Tipe Booking</label>
              <select id="bookSelect" class="select-styled">
                <?php foreach ($services as $s): ?>
                  <option value="<?= (int)$s['id'] ?>" <?= ((int)$s['id'] === (int)($currentBook['id'] ?? 0)) ? 'selected' : '' ?>>
                    <?= h($s['name']) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
          <?php endif; ?>

          <div class="service-selector" <?= count($bookServices) <= 1 ? 'style="display:none"' : '' ?>>
            <label class="service-label" for="serviceSelect">Pilih Layanan</label>
            <select id="serviceSelect" class="select-styled" data-book-description="<?= h((string)($currentBook['description'] ?? '')) ?>" <?= count($bookServices) <= 1 ? 'disabled' : '' ?>>
              <?php if (!$bookServices): ?>
                <option value="0" data-name="<?= h((string)($currentBook['name'] ?? '')) ?>" data-duration="<?= (int)($currentBook['duration'] ?? 30) ?>" data-description="<?= h((string)($currentBook['description'] ?? '')) ?>">
                  <?= h((string)($currentBook['name'] ?? '')) ?> (<?= (int)($currentBook['duration'] ?? 30) ?>m)
                </option>
              <?php else: ?>
                <?php foreach ($bookServices as $bs): ?>
                  <option value="<?= (int)$bs['id'] ?>" data-name="<?= h($bs['name']) ?>" data-duration="<?= (int)$bs['duration'] ?>" data-description="<?= h((string)($bs['description'] ?? '')) ?>" <?= ((int)$bs['id'] === $selectedBookingServiceId) ? 'selected' : '' ?>>
                    <?= h($bs['name']) ?> (<?= (int)$bs['duration'] ?>m)
                  </option>
                <?php endforeach; ?>
              <?php endif; ?>
            </select>
          </div>
        </div>
        <?php endif; ?>

        <h2 class="form-heading"<?= $formOnly ? ' style="display:none"' : '' ?>><?= $formOnly ? 'Kirim Permintaan Booking' : 'Masukkan Detail Anda' ?></h2>

        <div class="booking-summary" id="bookingSummary">
          <?php if (!$embed): ?>
            <div><span class="label">Tipe Booking</span><strong id="sumBook"><?= h($selectedBookName) ?></strong></div>
          <?php endif; ?>
          <div><span class="label">Layanan</span><strong id="sumService"><?= h($selectedServiceName) ?></strong></div>
          <div><span class="label">Durasi</span><strong id="sumDuration"><?= $selectedServiceDuration ?> menit</strong></div>
          <?php if (!$formOnly): ?>
            <div><span class="label">Tanggal</span><strong id="sumDate">—</strong></div>
            <div><span class="label">Jam</span><strong id="sumTime">—</strong></div>
          <?php else: ?>
            <div><span class="label">Jadwal</span><strong>Menunggu konfirmasi admin</strong></div>
          <?php endif; ?>
          <div><span class="label">Mode</span><strong id="sumMode"><?= $meetingMode === 'offline' ? 'Tatap muka' : 'Online via Google Meet' ?></strong></div>
          <div><span class="label">Zona waktu</span><strong><?= h($tzName) ?> (<?= h($tzLabel) ?>)</strong></div>
        </div>

        <?php if (!$formOnly): ?>
        <!-- Google Auth Section -->
        <div class="google-auth-box">
          <?php if (!empty($clientUser)): ?>
            <div class="logged-in-badge">
              <div class="user-identity">
                <?php if (!empty($clientUser['picture'])): ?>
                  <img class="user-avatar-img" src="<?= h($clientUser['picture']) ?>" alt="Avatar">
                <?php else: ?>
                  <div class="user-avatar-initial"><?= strtoupper(substr($clientUser['name'] ?: 'G', 0, 1)) ?></div>
                <?php endif; ?>
                <div class="user-meta-txt">
                  <strong><?= h($clientUser['name'] ?: 'Akun Google') ?></strong>
                  <span><?= h($clientUser['email']) ?></span>
                </div>
              </div>
              <a href="<?= h($bookingBase) ?>?action=logout_google" class="btn-logout-client">Ganti Akun</a>
            </div>
          <?php else: ?>
            <a href="#" id="googleLoginBtn" class="btn-google-auth">
              <svg viewBox="0 0 24 24">
                <path fill="#4285F4" d="M23.745 12.27c0-.7-.06-1.4-.19-2.07H12v4.51h6.6c-.29 1.52-1.14 2.82-2.4 3.68v3.05h3.88c2.27-2.09 3.66-5.17 3.66-9.17z"/>
                <path fill="#34A853" d="M12 24c3.24 0 5.95-1.08 7.93-2.91l-3.88-3.05c-1.08.72-2.45 1.16-4.05 1.16-3.12 0-5.77-2.1-6.72-4.93H1.25v3.15C3.26 21.36 7.34 24 12 24z"/>
                <path fill="#FBBC05" d="M5.28 14.27c-.25-.72-.38-1.49-.38-2.27s.13-1.55.38-2.27V6.58H1.25C.45 8.16 0 9.94 0 12s.45 3.84 1.25 5.42l4.03-3.15z"/>
                <path fill="#EA4335" d="M12 4.75c1.77 0 3.35.61 4.6 1.8l3.42-3.42C17.95 1.19 15.24 0 12 0 7.34 0 3.26 2.64 1.25 6.58l4.03 3.15c.95-2.83 3.6-4.98 6.72-4.98z"/>
              </svg>
              <span>Lanjutkan dengan Google</span>
            </a>
            <div class="or-divider">atau isi formulir manual</div>
            <div class="notice-guest-rsvp">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="16" x2="12" y2="12"></line><line x1="12" y1="8" x2="12.01" y2="8"></line></svg>
              <span>Jika tidak masuk dengan Google, Anda akan otomatis menerima email undangan kalender untuk melakukan <strong>Accept</strong> jadwal ini.</span>
            </div>
          <?php endif; ?>
        </div>
        <?php endif; ?>

        <form method="post" id="calBookingForm" novalidate>
          <input type="hidden" name="csrf" value="<?= h($bookingCsrf) ?>">
          <?php if ($formOnly): ?><input type="hidden" name="form_only" value="1"><?php endif; ?>
          <input type="hidden" name="service_id" id="formInputBookId" value="<?= (int)($currentBook['id'] ?? 0) ?>">
          <input type="hidden" name="booking_service_id" id="formInputBookingServiceId" value="<?= $selectedBookingServiceId ?>">
          <input type="hidden" name="service" id="formInputService" value="<?= h($selectedServiceName) ?>">
          <input type="hidden" name="date" id="formInputDate" value="<?= h($selectedDate) ?>">
          <input type="hidden" name="time" id="formInputTime" value="<?= h($_GET['time'] ?? '') ?>">

          <div class="cal-field">
            <label class="cal-label" for="userName">Nama Lengkap <span class="req">*</span></label>
            <input class="cal-input" id="userName" name="name" value="<?= h($clientUser['name'] ?? '') ?>" placeholder="Nama lengkap Anda" maxlength="100" autocomplete="name" required>
          </div>

          <div class="cal-field">
            <label class="cal-label" for="userEmail">Alamat Email <span class="req">*</span></label>
            <input class="cal-input" id="userEmail" name="email" type="email" value="<?= h($clientUser['email'] ?? '') ?>" placeholder="nama@email.com" maxlength="190" autocomplete="email" required>
          </div>

          <div class="cal-field">
            <label class="cal-label" for="userPhone">Nomor WhatsApp <span class="req">*</span></label>
            <input class="cal-input" id="userPhone" name="phone" type="tel" placeholder="08xxxxxxxxxx" maxlength="25" autocomplete="tel" required>
          </div>

          <div class="cal-field">
            <label class="cal-label" for="userNotes">Catatan Tambahan <span style="font-weight:400;color:var(--text-muted);">(opsional)</span></label>
            <textarea class="cal-textarea" id="userNotes" name="notes" placeholder="Beritahukan hal yang perlu dipersiapkan sebelum sesi..." maxlength="1000"></textarea>
          </div>

          <?php foreach ($allCustomFields as $field): ?>
            <?php
              $key = (string)$field['field_key'];
              $type = (string)$field['type'];
              $label = (string)$field['label'];
              $placeholder = (string)($field['placeholder'] ?? '');
              $inputId = 'custom_' . preg_replace('/[^a-z0-9_]+/i', '_', $key);
              $fieldServiceId = (int)($field['service_id'] ?? 0);
              $isCurrentField = $fieldServiceId === 0
                  || ($currentBook && $fieldServiceId === (int)$currentBook['id']);
            ?>
            <div class="cal-field custom-field-group" data-service-id="<?= $fieldServiceId ?>" <?= $isCurrentField ? '' : 'hidden' ?>>
              <?php if ($type === 'checkbox'): ?>
                <label class="custom-check" for="<?= h($inputId) ?>">
                  <input type="checkbox" id="<?= h($inputId) ?>" name="custom[<?= h($key) ?>]" value="1" <?= $isCurrentField ? '' : 'disabled' ?>>
                  <span><?= h($label) ?><?= !empty($field['required']) ? ' <span class="req" style="color:#ef4444">*</span>' : '' ?></span>
                </label>
              <?php else: ?>
                <label class="cal-label" for="<?= h($inputId) ?>">
                  <?= h($label) ?>
                  <?php if (!empty($field['required'])): ?><span class="req">*</span><?php else: ?><span style="font-weight:400;color:var(--text-muted)">(opsional)</span><?php endif; ?>
                </label>
                <?php if ($type === 'textarea'): ?>
                  <textarea class="cal-textarea" id="<?= h($inputId) ?>" name="custom[<?= h($key) ?>]" placeholder="<?= h($placeholder) ?>" maxlength="2000" <?= !empty($field['required']) ? 'required' : '' ?> <?= $isCurrentField ? '' : 'disabled' ?>></textarea>
                <?php elseif ($type === 'select'): ?>
                  <select class="cal-input" id="<?= h($inputId) ?>" name="custom[<?= h($key) ?>]" <?= !empty($field['required']) ? 'required' : '' ?> <?= $isCurrentField ? '' : 'disabled' ?>>
                    <option value="">— Pilih —</option>
                    <?php foreach (Booking::fieldOptions($field) as $option): ?>
                      <option value="<?= h($option) ?>"><?= h($option) ?></option>
                    <?php endforeach; ?>
                  </select>
                <?php else: ?>
                  <?php
                    $inputType = in_array($type, ['email', 'tel', 'number'], true) ? $type : 'text';
                    $autocomplete = match ($type) {
                        'email' => 'email',
                        'tel' => 'tel',
                        default => 'off',
                    };
                  ?>
                  <input class="cal-input" id="<?= h($inputId) ?>" type="<?= h($inputType) ?>" name="custom[<?= h($key) ?>]" placeholder="<?= h($placeholder) ?>" autocomplete="<?= h($autocomplete) ?>" maxlength="2000" <?= !empty($field['required']) ? 'required' : '' ?> <?= $isCurrentField ? '' : 'disabled' ?>>
                <?php endif; ?>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>

          <button type="submit" class="cal-btn-submit" id="submitBookingBtn"><?= $formOnly ? 'Kirim Permintaan Booking' : 'Konfirmasi Jadwal' ?></button>
        </form>
      </section>

    </div>
  <?php endif; ?>
</div>

<div class="cal-page-footer">
  <a href="<?= h(Tenant::url('')) ?>">← Kembali ke situs</a>
  <span><?= h($siteName) ?></span>
</div>

<script>
(function() {
  const todayStr = "<?= $today ?>";
  const maxDateStr = "<?= $maxDate ?>";
  const tzName = "<?= h($tzName) ?>";
  
  const todayDate = new Date(todayStr + "T00:00:00");
  const maxDateObj = new Date(maxDateStr + "T00:00:00");
  const availabilityDays = <?= json_encode($availability['days']) ?>;
  
  let selectedDate = "<?= h($selectedDate) ?>";
  let selectedTime = "<?= h($_GET['time'] ?? '') ?>";
  let viewDate = new Date(selectedDate + "T00:00:00");
  if (isNaN(viewDate.getTime())) {
    viewDate = new Date(todayDate);
  }

  // DOM elements
  const gridEl = document.getElementById('calGrid');
  const formOnly = <?= $formOnly ? 'true' : 'false' ?>;
  const currentBookId = <?= (int)($currentBook['id'] ?? 0) ?>;
  const bookSelect = document.getElementById('bookSelect');
  const serviceSelect = document.getElementById('serviceSelect');
  const displayServiceName = document.getElementById('displayServiceName');
  const displayServiceDescription = document.getElementById('displayServiceDescription');
  const displayDuration = document.getElementById('displayDuration');
  const monthTitleEl = document.getElementById('calMonthTitle');
  const daysGridEl = document.getElementById('calDaysGrid');
  const prevMonthBtn = document.getElementById('prevMonthBtn');
  const nextMonthBtn = document.getElementById('nextMonthBtn');
  const slotsPane = document.getElementById('calSlotsPane');
  const slotsHeaderDate = document.getElementById('slotsHeaderDate');
  const slotsContainer = document.getElementById('slotsContainer');
  const datePane = document.getElementById('calDatePane');
  const formPane = document.getElementById('calFormPane');
  const formBackBtn = document.getElementById('formBackBtn');
  const bookingForm = document.getElementById('calBookingForm');
  const inputService = document.getElementById('formInputService');
  const inputBookId = document.getElementById('formInputBookId');
  const inputBookingServiceId = document.getElementById('formInputBookingServiceId');
  const inputDate = document.getElementById('formInputDate');
  const inputTime = document.getElementById('formInputTime');
  const googleLoginBtn = document.getElementById('googleLoginBtn');
  const stepPills = document.querySelectorAll('.step-pill');
  const sumBook = document.getElementById('sumBook');
  const sumService = document.getElementById('sumService');
  const sumDuration = document.getElementById('sumDuration');
  const sumDate = document.getElementById('sumDate');
  const sumTime = document.getElementById('sumTime');
  const customFieldGroups = document.querySelectorAll('.custom-field-group');

  if (!gridEl) return;

  function selectedServiceOption() {
    if (!serviceSelect) return null;
    return serviceSelect.options[serviceSelect.selectedIndex];
  }

  function applyServiceFields(bookId) {
    customFieldGroups.forEach((group) => {
      const sid = parseInt(group.dataset.serviceId || '0', 10);
      const show = sid === 0 || sid === bookId;
      group.hidden = !show;
      group.querySelectorAll('input, select, textarea').forEach((input) => {
        input.disabled = !show;
      });
    });
  }

  function setStep(active) {
    const order = ['date', 'time', 'form'];
    const activeIndex = order.indexOf(active);
    stepPills.forEach((pill) => {
      const idx = order.indexOf(pill.dataset.step);
      pill.classList.toggle('is-active', idx === activeIndex);
      pill.classList.toggle('is-done', idx < activeIndex);
    });
  }

  const dayNames = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];
  const monthNames = [
    'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
    'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
  ];

  function formatYMD(d) {
    const y = d.getFullYear();
    const m = String(d.getMonth() + 1).padStart(2, '0');
    const day = String(d.getDate()).padStart(2, '0');
    return `${y}-${m}-${day}`;
  }

  function formatDisplayDate(dateStr) {
    const [y, m, d] = dateStr.split('-');
    const dt = new Date(parseInt(y), parseInt(m) - 1, parseInt(d));
    return `${dayNames[dt.getDay()]}, ${dt.getDate()} ${monthNames[dt.getMonth()]}`;
  }

  function renderCalendar() {
    const year = viewDate.getFullYear();
    const month = viewDate.getMonth();
    monthTitleEl.textContent = `${monthNames[month]} ${year}`;

    // Prev button disable if current month <= today's month
    const isCurrentOrPastMonth = (year < todayDate.getFullYear()) || 
      (year === todayDate.getFullYear() && month <= todayDate.getMonth());
    prevMonthBtn.disabled = isCurrentOrPastMonth;

    // Next button disable if current month >= maxDate month
    const isMaxMonth = (year > maxDateObj.getFullYear()) ||
      (year === maxDateObj.getFullYear() && month >= maxDateObj.getMonth());
    nextMonthBtn.disabled = isMaxMonth;

    daysGridEl.innerHTML = '';

    // Day labels
    dayNames.forEach(name => {
      const el = document.createElement('div');
      el.className = 'cal-day-label';
      el.textContent = name;
      daysGridEl.appendChild(el);
    });

    const firstDayIndex = new Date(year, month, 1).getDay();
    const totalDays = new Date(year, month + 1, 0).getDate();

    // Blank cells before first day
    for (let i = 0; i < firstDayIndex; i++) {
      const blank = document.createElement('div');
      daysGridEl.appendChild(blank);
    }

    for (let d = 1; d <= totalDays; d++) {
      const cellDate = new Date(year, month, d);
      const cellYMD = formatYMD(cellDate);
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'cal-day-cell';
      btn.textContent = d;

      if (cellYMD === todayStr) {
        btn.classList.add('is-today');
      }

      if (cellYMD === selectedDate) {
        btn.classList.add('is-selected');
      }

      // Check disable (past, beyond max, atau bukan hari tersedia)
      const jsDay = cellDate.getDay();
      const availabilityDay = jsDay === 0 ? 7 : jsDay;
      if (cellDate < todayDate || cellDate > maxDateObj || !availabilityDays.includes(availabilityDay)) {
        btn.disabled = true;
      } else {
        btn.addEventListener('click', () => {
          selectedDate = cellYMD;
          document.querySelectorAll('.cal-day-cell').forEach(c => c.classList.remove('is-selected'));
          btn.classList.add('is-selected');
          setStep('time');
          loadSlots();
        });
      }

      daysGridEl.appendChild(btn);
    }
  }

  async function loadSlots() {
    slotsHeaderDate.textContent = formatDisplayDate(selectedDate);
    slotsContainer.innerHTML = '<div class="slots-empty">Memeriksa ketersediaan...</div>';

    try {
      const selectedOpt = selectedServiceOption();
      const bookingServiceId = selectedOpt ? selectedOpt.value : '0';
      const url = new URL(location.href);
      url.search = '';
      url.searchParams.set('ajax', 'slots');
      url.searchParams.set('date', selectedDate);
      url.searchParams.set('booking_service', bookingServiceId);
      if (bookingServiceId === '0' && selectedOpt) {
        url.searchParams.set('service', selectedOpt.dataset.name || '');
      }

      const res = await fetch(url.toString());
      const data = await res.json();

      if (!res.ok) throw new Error(data.error || 'Gagal memuat slot.');

      slotsContainer.innerHTML = '';
      if (!data.slots || data.slots.length === 0) {
        slotsContainer.innerHTML = '<div class="slots-empty">Tidak ada slot tersedia pada tanggal ini. Silakan pilih hari lain.</div>';
        return;
      }

      data.slots.forEach(slotTime => {
        const item = document.createElement('button');
        item.type = 'button';
        item.className = 'slot-item';
        if (slotTime === selectedTime) {
          item.classList.add('is-selected');
        }
        item.textContent = slotTime;
        item.addEventListener('click', () => {
          selectedTime = slotTime;
          showFormView();
        });
        slotsContainer.appendChild(item);
      });

    } catch (err) {
      slotsContainer.innerHTML = `<div class="slots-empty">${err.message || 'Gagal memuat jadwal.'}</div>`;
    }
  }

  function showFormView() {
    const selectedOpt = selectedServiceOption();
    const serviceName = selectedOpt.dataset.name || selectedOpt.textContent.trim();
    inputService.value = serviceName;
    if (inputBookId) inputBookId.value = currentBookId;
    if (inputBookingServiceId) inputBookingServiceId.value = selectedOpt.value;
    inputDate.value = selectedDate;
    inputTime.value = selectedTime;

    if (sumBook) sumBook.textContent = "<?= h($selectedBookName) ?>";
    if (sumService) sumService.textContent = serviceName;
    if (sumDuration) sumDuration.textContent = selectedOpt.dataset.duration + ' menit';
    if (sumDate) sumDate.textContent = formatDisplayDate(selectedDate);
    if (sumTime) sumTime.textContent = selectedTime || '—';

    datePane.style.display = 'none';
    slotsPane.style.display = 'none';
    formPane.style.display = 'flex';
    gridEl.classList.add('view-form');
    setStep('form');
  }

  function hideFormView() {
    formPane.style.display = 'none';
    datePane.style.display = 'flex';
    slotsPane.style.display = 'flex';
    gridEl.classList.remove('view-form');
    setStep('time');
  }

  // Google Login Button handler: sertakan book, layanan, date, time.
  // Di embed, buka popup (bukan navigasi iframe) karena Google menolak
  // ditampilkan dalam iframe dan cookie sesi pihak ketiga sering diblokir.
  if (googleLoginBtn) {
    googleLoginBtn.addEventListener('click', (e) => {
      e.preventDefault();
      const selectedOpt = selectedServiceOption();
      if (!selectedOpt) return;
      const s = encodeURIComponent(selectedOpt.dataset.name || selectedOpt.textContent.trim());
      const d = encodeURIComponent(selectedDate);
      const t = encodeURIComponent(selectedTime || '');
      const qs = `?action=login_google&service_id=${currentBookId}&booking_service=${encodeURIComponent(selectedOpt.value)}&service=${s}&date=${d}&time=${t}`;
      const isEmbed = <?= $embed ? 'true' : 'false' ?>;
      const appBase = <?= json_encode(rtrim((string)env('APP_URL', ''), '/')) ?>;
      const origin = appBase || location.origin;
      if (isEmbed) {
        const w = 520, h = 640;
        const left = Math.max(0, Math.round((screen.width - w) / 2));
        const top = Math.max(0, Math.round((screen.height - h) / 2));
        window.open(origin + `<?= h($bookingBase) ?>` + qs + '&popup=1', 'booking-google-login', `width=${w},height=${h},left=${left},top=${top}`);
      } else {
        // Pastikan login dimulai dari origin kanonik (APP_URL) agar cookie
        // session dan redirect URI Google tetap cocok.
        location.href = (appBase && location.origin !== appBase ? appBase : '') + `<?= h($bookingBase) ?>` + qs;
      }
    });
  }

  // Terima data login Google dari popup (mode embed).
  const allowedLoginOrigin = <?= json_encode(rtrim((string)env('APP_URL', ''), '/')) ?>;
  window.addEventListener('message', (event) => {
    if (allowedLoginOrigin && event.origin !== allowedLoginOrigin) return;
    if (!event.data || event.data.type !== 'booking:google-login' || !event.data.user) return;
    const u = event.data.user;
    const nameEl = document.getElementById('userName');
    const emailEl = document.getElementById('userEmail');
    if (nameEl && !nameEl.value) nameEl.value = u.name || '';
    if (emailEl && !emailEl.value) emailEl.value = u.email || '';
    const box = document.querySelector('.google-auth-box');
    if (box) {
      const esc = (v) => String(v || '').replace(/[&<>"']/g, (c) => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
      const initial = (u.name || 'G').charAt(0).toUpperCase();
      box.innerHTML = '<div class="logged-in-badge"><div class="user-identity">' +
        '<div class="user-avatar-initial">' + esc(initial) + '</div>' +
        '<div class="user-meta-txt"><strong>' + esc(u.name || 'Akun Google') + '</strong>' +
        '<span>' + esc(u.email || '') + '</span></div></div></div>';
    }
  });

  // Events
  if (prevMonthBtn) prevMonthBtn.addEventListener('click', () => {
    viewDate.setMonth(viewDate.getMonth() - 1);
    renderCalendar();
  });

  if (nextMonthBtn) nextMonthBtn.addEventListener('click', () => {
    viewDate.setMonth(viewDate.getMonth() + 1);
    renderCalendar();
  });

  if (serviceSelect) {
    serviceSelect.addEventListener('change', () => {
      const selectedOpt = selectedServiceOption();
      if (!selectedOpt) return;
      const serviceName = selectedOpt.dataset.name || selectedOpt.textContent.trim();
      if (displayServiceName) displayServiceName.textContent = serviceName;
      if (displayDuration) displayDuration.textContent = selectedOpt.dataset.duration + ' Menit';
      if (displayServiceDescription) {
        displayServiceDescription.textContent = selectedOpt.dataset.description || serviceSelect.dataset.bookDescription || '';
      }
      if (sumService) sumService.textContent = serviceName;
      if (sumDuration) sumDuration.textContent = selectedOpt.dataset.duration + ' menit';
      if (inputService) inputService.value = serviceName;
      if (inputBookingServiceId) inputBookingServiceId.value = selectedOpt.value;

      const foName = document.getElementById('formOnlyServiceName');
      const foDesc = document.getElementById('formOnlyServiceDesc');
      const foDuration = document.getElementById('formOnlyDuration');
      const foDescription = selectedOpt.dataset.description || (serviceSelect ? serviceSelect.dataset.bookDescription : '') || '';
      if (foName) foName.textContent = serviceName;
      if (foDesc) foDesc.textContent = foDescription !== '' ? ' — ' + foDescription : '';
      if (foDuration) foDuration.textContent = selectedOpt.dataset.duration + ' menit';

      if (!formOnly) loadSlots();
    });
  }

  if (bookSelect) {
    bookSelect.addEventListener('change', () => {
      const params = new URLSearchParams();
      params.set('service_id', bookSelect.value);
      if (selectedDate) params.set('date', selectedDate);
      if (<?= $embed ? 'true' : 'false' ?>) params.set('embed', '1');
      if (formOnly) params.set('form', '1');
      window.location.href = location.pathname + '?' + params.toString();
    });
  }

  if (formBackBtn) formBackBtn.addEventListener('click', hideFormView);

  bookingForm.addEventListener('submit', (e) => {
    const name = document.getElementById('userName').value.trim();
    const email = document.getElementById('userEmail').value.trim();
    const phone = document.getElementById('userPhone').value.trim();

    if (!name || !email || !phone) {
      e.preventDefault();
      alert('Mohon isi semua kolom yang diperlukan.');
      return;
    }
    if (!formOnly && !inputTime.value) {
      e.preventDefault();
      alert('Jam belum dipilih. Silakan kembali.');
      hideFormView();
      return;
    }
  });

  // Initial load
  if (!formOnly) {
    renderCalendar();
    loadSlots();
  }
  applyServiceFields(currentBookId);

  // Jika URL mengindikasikan baru selesai login google dan sudah ada time, langsung buka form
  const urlParams = new URLSearchParams(window.location.search);
  if (!formOnly && urlParams.get('logged_in') === '1' && selectedTime) {
    showFormView();
  }

})();
</script>
<?php if ($embed): ?>
<script>
(function() {
  const slug = <?= json_encode(Tenant::slug(), JSON_UNESCAPED_SLASHES) ?>;
  let lastHeight = 0;
  function sendHeight() {
    if (window.parent === window) return;
    const height = Math.max(
      document.documentElement.scrollHeight,
      document.documentElement.offsetHeight,
      document.body ? document.body.scrollHeight : 0
    );
    if (!height || Math.abs(height - lastHeight) < 2) return;
    lastHeight = height;
    window.parent.postMessage({ type: 'booking:resize', height: height, slug: slug }, '*');
  }
  window.addEventListener('load', sendHeight);
  window.addEventListener('resize', sendHeight);
  document.addEventListener('DOMContentLoaded', sendHeight);
  if ('ResizeObserver' in window) {
    new ResizeObserver(sendHeight).observe(document.body);
  } else {
    setInterval(sendHeight, 400);
  }
  window.addEventListener('message', function(event) {
    if (event.data && event.data.type === 'booking:refresh') sendHeight();
  });
})();
</script>
<?php endif; ?>
</body>
</html>
