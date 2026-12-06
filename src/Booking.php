<?php
/**
 * src/Booking.php — logika bisnis booking (jadwal, slot, pembuatan janji).
 * Semua data dibatasi ke bisnis (tenant) yang sedang aktif.
 */
declare(strict_types=1);

namespace App;

require_once __DIR__ . '/Mailer.php';

use DateTimeImmutable;
use DateTimeZone;
use DateTimeInterface;
use RuntimeException;
use Throwable;

class Booking
{
    private static function bid(): int
    {
        return Tenant::id();
    }

    private static function tz(): DateTimeZone
    {
        return new DateTimeZone(Tenant::timezone());
    }

    public static function services(): array
    {
        return Db::query('SELECT * FROM services WHERE business_id = :bid AND is_active = 1 ORDER BY sort_order ASC, name ASC', [':bid' => self::bid()]);
    }

    public static function service(int $id): ?array
    {
        return Db::find('SELECT * FROM services WHERE id = :id AND business_id = :bid AND is_active = 1', [':id' => $id, ':bid' => self::bid()]);
    }

    public static function findService(int $id): ?array
    {
        return Db::find('SELECT * FROM services WHERE id = :id AND business_id = :bid', [':id' => $id, ':bid' => self::bid()]);
    }

    public static function serviceByName(string $name): ?array
    {
        return Db::find('SELECT * FROM services WHERE name = :name AND business_id = :bid AND is_active = 1', [':name' => $name, ':bid' => self::bid()]);
    }

    public static function allServices(): array
    {
        return Db::query('SELECT * FROM services WHERE business_id = :bid ORDER BY sort_order ASC, name ASC', [':bid' => self::bid()]);
    }

    public static function upsertService(array $input, ?int $id = null): void
    {
        $businessId = self::bid();
        $meetingMode = (string)($input['meeting_mode'] ?? '');
        if (!in_array($meetingMode, ['', 'online', 'offline'], true)) {
            $meetingMode = '';
        }
        $params = [
            ':bid' => $businessId,
            ':name' => trim((string)($input['name'] ?? '')),
            ':description' => trim((string)($input['description'] ?? '')),
            ':duration' => (int)($input['duration'] ?? 30),
            ':price' => (int)($input['price'] ?? 0),
            ':meeting_mode' => $meetingMode,
            ':meeting_location' => trim((string)($input['meeting_location'] ?? '')),
            ':availability_days' => self::normalizeDays($input['availability_days'] ?? ''),
            ':opening_time' => self::normalizeTime($input['opening_time'] ?? ''),
            ':closing_time' => self::normalizeTime($input['closing_time'] ?? ''),
            ':slot_interval' => max(0, (int)($input['slot_interval'] ?? 0)),
            ':is_active' => !empty($input['is_active']) ? 1 : 0,
            ':sort_order' => (int)($input['sort_order'] ?? 0),
        ];
        if ($id) {
            $params[':id'] = $id;
            Db::affect('UPDATE services SET name = :name, description = :description, duration = :duration, price = :price,
                meeting_mode = :meeting_mode, meeting_location = :meeting_location,
                availability_days = :availability_days, opening_time = :opening_time, closing_time = :closing_time,
                slot_interval = :slot_interval, is_active = :is_active, sort_order = :sort_order
                WHERE id = :id AND business_id = :bid', $params);
            $bookId = $id;
        } else {
            $bookId = Db::execute('INSERT INTO services (business_id, name, description, duration, price, meeting_mode, meeting_location,
                availability_days, opening_time, closing_time, slot_interval, is_active, sort_order)
                VALUES (:bid, :name, :description, :duration, :price, :meeting_mode, :meeting_location,
                :availability_days, :opening_time, :closing_time, :slot_interval, :is_active, :sort_order)', $params);
        }

        // Pastikan setiap book punya minimal satu layanan. Bila book hanya
        // punya satu layanan, data layanan mengikuti book agar tidak perlu
        // mengedit durasi/nama di dua tempat.
        $existing = Db::count('SELECT COUNT(*) FROM booking_services WHERE business_id = :bid AND service_id = :sid', [
            ':bid' => $businessId, ':sid' => $bookId,
        ]);
        if ($existing === 0) {
            Db::execute('INSERT INTO booking_services (business_id, service_id, name, description, duration, price, is_active, sort_order)
                VALUES (:bid, :sid, :name, :description, :duration, :price, :is_active, :sort_order)', [
                ':bid' => $businessId,
                ':sid' => $bookId,
                ':name' => $params[':name'],
                ':description' => $params[':description'],
                ':duration' => $params[':duration'],
                ':price' => $params[':price'],
                ':is_active' => $params[':is_active'],
                ':sort_order' => $params[':sort_order'],
            ]);
        } elseif ($existing === 1) {
            Db::affect('UPDATE booking_services
                SET name = :name, description = :description, duration = :duration,
                    price = :price, sort_order = :sort_order
                WHERE business_id = :bid AND service_id = :sid', [
                ':bid' => $businessId,
                ':sid' => $bookId,
                ':name' => $params[':name'],
                ':description' => $params[':description'],
                ':duration' => $params[':duration'],
                ':price' => $params[':price'],
                ':sort_order' => $params[':sort_order'],
            ]);
        }
    }

    /* ===================== layanan di dalam satu book ===================== */

    public static function bookingServices(int $bookId, bool $onlyActive = true): array
    {
        $sql = 'SELECT * FROM booking_services WHERE business_id = :bid AND service_id = :sid';
        if ($onlyActive) {
            $sql .= ' AND is_active = 1';
        }
        $sql .= ' ORDER BY sort_order ASC, id ASC';
        return Db::query($sql, [':bid' => self::bid(), ':sid' => $bookId]);
    }

    public static function allBookingServices(?int $bookId = null): array
    {
        $sql = 'SELECT bs.*, s.name AS book_name FROM booking_services bs
            LEFT JOIN services s ON s.id = bs.service_id
            WHERE bs.business_id = :bid';
        $params = [':bid' => self::bid()];
        if ($bookId !== null && $bookId > 0) {
            $sql .= ' AND bs.service_id = :sid';
            $params[':sid'] = $bookId;
        }
        $sql .= ' ORDER BY bs.service_id ASC, bs.sort_order ASC, bs.id ASC';
        return Db::query($sql, $params);
    }

    public static function bookingService(int $id): ?array
    {
        return Db::find('SELECT * FROM booking_services WHERE id = :id AND business_id = :bid', [
            ':id' => $id, ':bid' => self::bid(),
        ]);
    }

    public static function upsertBookingService(array $input, ?int $id = null): void
    {
        $businessId = self::bid();
        $bookId = (int)($input['service_id'] ?? 0);
        if ($bookId <= 0 || !self::findService($bookId)) {
            throw new RuntimeException('Tipe booking tidak valid.');
        }
        $name = trim((string)($input['name'] ?? ''));
        $duration = (int)($input['duration'] ?? 0);
        if ($name === '' || $duration <= 0) {
            throw new RuntimeException('Nama dan durasi layanan wajib diisi.');
        }
        $params = [
            ':bid' => $businessId,
            ':sid' => $bookId,
            ':name' => $name,
            ':description' => trim((string)($input['description'] ?? '')),
            ':duration' => $duration,
            ':price' => (int)($input['price'] ?? 0),
            ':is_active' => !empty($input['is_active']) ? 1 : 0,
            ':sort_order' => (int)($input['sort_order'] ?? 0),
        ];
        if ($id) {
            $params[':id'] = $id;
            Db::affect('UPDATE booking_services SET service_id = :sid, name = :name, description = :description,
                duration = :duration, price = :price, is_active = :is_active, sort_order = :sort_order
                WHERE id = :id AND business_id = :bid', $params);
            return;
        }
        Db::execute('INSERT INTO booking_services (business_id, service_id, name, description, duration, price, is_active, sort_order)
            VALUES (:bid, :sid, :name, :description, :duration, :price, :is_active, :sort_order)', $params);
    }

    public static function deleteBookingService(int $id): void
    {
        Db::affect('DELETE FROM booking_services WHERE id = :id AND business_id = :bid', [
            ':id' => $id, ':bid' => self::bid(),
        ]);
    }

    /**
     * Mode pertemuan efektif untuk sebuah layanan/tipe booking.
     * Nilai layanan menimpa pengaturan bisnis bila diisi.
     *
     * @return array{mode:string, location:string}
     */
    public static function meetingSettings(?array $service = null): array
    {
        $serviceMode = trim((string)($service['meeting_mode'] ?? ''));
        $mode = $serviceMode !== '' ? $serviceMode : Cms::setting('meeting_mode', 'online');
        $mode = $mode === 'offline' ? 'offline' : 'online';

        $location = trim((string)($service['meeting_location'] ?? ''));
        if ($location === '') {
            $location = trim(Cms::setting('meeting_location', ''));
        }
        if ($location === '') {
            $location = trim(Cms::setting('contact_address', ''));
        }
        return ['mode' => $mode, 'location' => $location];
    }

    /**
     * Ketersediaan efektif sebuah tipe booking. Nilai kosong/0 berarti
     * mengikuti pengaturan operasional bisnis.
     *
     * @return array{days: array<int>, open: string, close: string, interval: int}
     */
    public static function availability(?array $service = null): array
    {
        $daysRaw = self::normalizeDays($service['availability_days'] ?? '');
        $days = $daysRaw === ''
            ? Tenant::workingDays()
            : array_values(array_filter(array_map('intval', explode(',', $daysRaw)), static fn(int $d): bool => $d >= 1 && $d <= 7));
        if (!$days) {
            $days = Tenant::workingDays();
        }

        $open = self::normalizeTime($service['opening_time'] ?? '');
        if ($open === '') {
            $open = Tenant::setting('opening_time', '09:00');
        }
        $close = self::normalizeTime($service['closing_time'] ?? '');
        if ($close === '') {
            $close = Tenant::setting('closing_time', '17:00');
        }
        // Jaga urutan jam agar tidak menghasilkan rentang terbalik.
        if ($close <= $open) {
            $close = '23:59';
        }

        $interval = (int)($service['slot_interval'] ?? 0);
        if ($interval <= 0) {
            $interval = (int)Tenant::setting('slot_interval', 30);
        }
        return ['days' => $days, 'open' => $open, 'close' => $close, 'interval' => max(5, $interval)];
    }

    /** Normalisasi daftar hari (1=Senin … 7=Minggu) menjadi "1,2,3". */
    public static function normalizeDays(mixed $value): string
    {
        if (is_array($value)) {
            $parts = $value;
        } else {
            $parts = explode(',', (string)$value);
        }
        $days = [];
        foreach ($parts as $part) {
            $d = (int)trim((string)$part);
            if ($d >= 1 && $d <= 7 && !in_array($d, $days, true)) {
                $days[] = $d;
            }
        }
        sort($days);
        return implode(',', $days);
    }

    /** Validasi format jam HH:MM; kembalikan string kosong bila tidak valid. */
    public static function normalizeTime(mixed $value): string
    {
        $value = trim((string)$value);
        return preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $value) ? $value : '';
    }

    /** Label ringkas ketersediaan untuk tampilan admin. */
    public static function availabilityLabel(?array $service = null): string
    {
        $avail = self::availability($service);
        $dayNames = [1 => 'Sen', 2 => 'Sel', 3 => 'Rab', 4 => 'Kam', 5 => 'Jum', 6 => 'Sab', 7 => 'Min'];
        $days = $avail['days'];
        if ($days === [1, 2, 3, 4, 5, 6, 7]) {
            $dayLabel = 'Setiap hari';
        } elseif ($days === [1, 2, 3, 4, 5]) {
            $dayLabel = 'Sen–Jum';
        } elseif ($days === [1, 2, 3, 4, 5, 6]) {
            $dayLabel = 'Sen–Sab';
        } else {
            $dayLabel = implode(', ', array_map(static fn(int $d): string => $dayNames[$d] ?? (string)$d, $days));
        }
        return $dayLabel . ' · ' . $avail['open'] . '–' . $avail['close'];
    }

    /* ===================== pertanyaan formulir booking ===================== */

    /**
     * Daftar pertanyaan formulir. $serviceId > 0 membatasi ke pertanyaan
     * milik tipe booking tersebut plus pertanyaan global (service_id = 0).
     */
    public static function fields(bool $onlyActive = true, ?int $serviceId = null): array
    {
        $sql = 'SELECT * FROM booking_fields WHERE business_id = :bid';
        $params = [':bid' => self::bid()];
        if ($onlyActive) {
            $sql .= ' AND is_active = 1';
        }
        if ($serviceId !== null && $serviceId > 0) {
            $sql .= ' AND (service_id = 0 OR service_id = :sid)';
            $params[':sid'] = $serviceId;
        }
        $sql .= ' ORDER BY service_id ASC, sort_order ASC, id ASC';
        return Db::query($sql, $params);
    }

    /** Pertanyaan yang tampil pada satu tipe booking. */
    public static function fieldsForService(int $serviceId): array
    {
        return self::fields(true, $serviceId);
    }

    public static function field(int $id): ?array
    {
        return Db::find('SELECT * FROM booking_fields WHERE id = :id AND business_id = :bid', [':id' => $id, ':bid' => self::bid()]);
    }

    public static function saveField(array $input, ?int $id = null): void
    {
        $businessId = self::bid();
        $label = trim((string)($input['label'] ?? ''));
        if ($label === '') {
            throw new RuntimeException('Label pertanyaan wajib diisi.');
        }
        $key = self::slugifyFieldKey((string)($input['field_key'] ?? ''), $label);
        $type = (string)($input['type'] ?? 'text');
        $allowed = ['text', 'textarea', 'email', 'tel', 'number', 'select', 'checkbox'];
        if (!in_array($type, $allowed, true)) {
            $type = 'text';
        }
        $options = trim((string)($input['options'] ?? ''));
        if ($type !== 'select') {
            $options = '';
        }
        $serviceId = (int)($input['service_id'] ?? 0);
        if ($serviceId > 0 && !self::findService($serviceId)) {
            throw new RuntimeException('Tipe booking tidak valid.');
        }
        $duplicate = Db::find(
            'SELECT id FROM booking_fields WHERE business_id = :bid AND field_key = :key AND id != :id
             AND (service_id = :sid OR service_id = 0 OR :sid = 0)',
            [':bid' => $businessId, ':key' => $key, ':id' => $id ?? 0, ':sid' => $serviceId]
        );
        if ($duplicate) {
            throw new RuntimeException('Kunci pertanyaan "' . $key . '" sudah dipakai pada tipe booking ini.');
        }
        $params = [
            ':bid' => $businessId,
            ':service_id' => $serviceId,
            ':label' => $label,
            ':field_key' => $key,
            ':type' => $type,
            ':placeholder' => trim((string)($input['placeholder'] ?? '')),
            ':options' => $options,
            ':required' => !empty($input['required']) ? 1 : 0,
            ':is_active' => !empty($input['is_active']) ? 1 : 0,
            ':sort_order' => (int)($input['sort_order'] ?? 0),
        ];
        if ($id) {
            $params[':id'] = $id;
            Db::affect('UPDATE booking_fields SET service_id = :service_id, label = :label, field_key = :field_key, type = :type, placeholder = :placeholder,
                options = :options, required = :required, is_active = :is_active, sort_order = :sort_order
                WHERE id = :id AND business_id = :bid', $params);
            return;
        }
        Db::execute('INSERT INTO booking_fields (business_id, service_id, label, field_key, type, placeholder, options, required, is_active, sort_order)
            VALUES (:bid, :service_id, :label, :field_key, :type, :placeholder, :options, :required, :is_active, :sort_order)', $params);
    }

    public static function deleteField(int $id): void
    {
        Db::affect('DELETE FROM booking_fields WHERE id = :id AND business_id = :bid', [':id' => $id, ':bid' => self::bid()]);
    }

    /** Opsi pilihan untuk field bertipe select. */
    public static function fieldOptions(array $field): array
    {
        $lines = preg_split('/\r\n|\r|\n/', (string)($field['options'] ?? '')) ?: [];
        return array_values(array_filter(array_map('trim', $lines), static fn(string $v): bool => $v !== ''));
    }

    private static function slugifyFieldKey(string $key, string $fallback): string
    {
        $key = strtolower(trim($key));
        $key = preg_replace('/[^a-z0-9]+/', '_', $key) ?? '';
        $key = trim($key, '_');
        if ($key === '') {
            $key = strtolower(trim($fallback));
            $key = preg_replace('/[^a-z0-9]+/', '_', $key) ?? '';
            $key = trim($key, '_');
        }
        return $key !== '' ? $key : 'pertanyaan';
    }

    public static function deleteService(int $id): void
    {
        $businessId = self::bid();
        Db::affect('DELETE FROM booking_fields WHERE business_id = :bid AND service_id = :id', [
            ':id' => $id, ':bid' => $businessId,
        ]);
        Db::affect('DELETE FROM booking_services WHERE business_id = :bid AND service_id = :id', [
            ':id' => $id, ':bid' => $businessId,
        ]);
        Db::affect('DELETE FROM services WHERE id = :id AND business_id = :bid', [
            ':id' => $id, ':bid' => $businessId,
        ]);
    }

    public static function seedDefaultServices(int $businessId): void
    {
        $exists = Db::count('SELECT COUNT(*) FROM services WHERE business_id = :bid', [':bid' => $businessId]);
        if ($exists > 0) {
            return;
        }
        $defaults = [
            ['Konsultasi', 60],
            ['Sesi Singkat', 30],
            ['Sesi Mendalam', 90],
        ];
        foreach ($defaults as $i => $service) {
            Db::execute(
                'INSERT INTO services (business_id, name, duration, price, sort_order) VALUES (:bid, :name, :duration, 0, :sort)',
                [':bid' => $businessId, ':name' => $service[0], ':duration' => $service[1], ':sort' => $i + 1]
            );
        }
    }

    /**
     * Dapatkan slot kosong untuk tanggal + layanan.
     */
    public static function slots(string $date, int $serviceId): array
    {
        $service = self::service($serviceId);
        if (!$service) {
            throw new RuntimeException('Layanan tidak valid.');
        }
        $duration = (int)$service['duration'];
        return self::availableSlots($date, $duration, $service);
    }

    public static function slotsByName(string $date, string $name): array
    {
        $service = self::serviceByName($name);
        if (!$service) {
            throw new RuntimeException('Layanan tidak valid.');
        }
        return self::availableSlots($date, (int)$service['duration'], $service);
    }

    public static function slotsForBookingService(string $date, int $bookingServiceId): array
    {
        $service = self::bookingService($bookingServiceId);
        if (!$service) {
            throw new RuntimeException('Layanan booking tidak valid.');
        }
        // Ketersediaan mengikuti tipe booking induk, bukan layanan.
        $book = self::findService((int)$service['service_id']);
        return self::availableSlots($date, (int)$service['duration'], $book);
    }

    /**
     * Buat booking baru. Kembalikan data booking yang disisipkan.
     * Jika Google Calendar terhubung, event juga dibuat di kalender bisnis.
     */
    public static function create(array $input): array
    {
        $business = Tenant::require();
        $businessId = (int)$business['id'];

        if (($business['status'] ?? '') !== 'active') {
            throw new RuntimeException('Bisnis ini sedang tidak menerima booking.');
        }
        if (Saas::isTrialExpired($business)) {
            throw new RuntimeException('Masa trial bisnis sudah berakhir. Hubungi pemilik untuk memperpanjang langganan.');
        }

        $plan = Saas::plan((string)($business['plan'] ?? 'trial'));
        if ((int)$plan['booking_limit'] > 0) {
            $monthStart = date('Y-m-01 00:00:00');
            $used = Db::count('SELECT COUNT(*) FROM bookings WHERE business_id = :bid AND created_at >= :start', [':bid' => $businessId, ':start' => $monthStart]);
            if ($used >= (int)$plan['booking_limit']) {
                throw new RuntimeException('Kuota booking bulan ini sudah habis. Silakan tingkatkan paket langganan.');
            }
        }

        $tz = self::tz();
        $duration = (int)$input['duration'];
        $date = (string)$input['date'];
        $time = (string)$input['time'];

        $book = self::serviceByName((string)($input['service'] ?? '')) ?? self::service((int)($input['service_id'] ?? 0));
        if (!$book) {
            throw new RuntimeException('Tipe booking tidak valid.');
        }
        $bookingServiceId = (int)($input['booking_service_id'] ?? 0);
        $bookingServiceName = '';
        if ($bookingServiceId > 0) {
            $bookingService = Db::find(
                'SELECT * FROM booking_services WHERE id = :id AND business_id = :bid AND service_id = :sid',
                [':id' => $bookingServiceId, ':bid' => $businessId, ':sid' => (int)$book['id']]
            );
            if (!$bookingService) {
                throw new RuntimeException('Layanan booking tidak valid.');
            }
            $bookingServiceName = (string)$bookingService['name'];
            $duration = (int)$bookingService['duration'];
        } elseif ((int)($input['duration'] ?? 0) <= 0) {
            $duration = (int)$book['duration'];
        }

        self::validateDate($date, $book);
        if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $time)) {
            throw new RuntimeException('Jam booking tidak valid.');
        }

        $availability = self::availability($book);
        $start = new DateTimeImmutable($date . ' ' . $time, $tz);
        $end = (clone $start)->modify('+' . $duration . ' minutes');
        $open = new DateTimeImmutable($date . ' ' . $availability['open'], $tz);
        $close = new DateTimeImmutable($date . ' ' . $availability['close'], $tz);
        $limit = (new DateTimeImmutable('now', $tz))->modify('+' . (int)Tenant::setting('min_notice_minutes', 60) . ' minutes');

        if ($start < $open || $end > $close || $start <= $limit) {
            throw new RuntimeException('Jam booking di luar ketentuan operasional.');
        }

        // Cek tabrakan di database lokal terlebih dahulu.
        $clash = Db::find(
            'SELECT id FROM bookings WHERE business_id = :bid AND date = :date AND status != "cancelled" AND start_at < :end AND end_at > :start',
            [':bid' => $businessId, ':date' => $date, ':start' => $start->format(DateTimeInterface::RFC3339), ':end' => $end->format(DateTimeInterface::RFC3339)]
        );
        if ($clash) {
            throw new RuntimeException('Slot baru saja dipesan. Silakan pilih jam lain.');
        }

        // Re-check kalender Google jika bisnis telah terhubung.
        $googleEventId = null;
        $googleAdminLink = '';
        $meetLink = '';
        $service = $book;
        $meeting = self::meetingSettings($service);
        $meetingMode = $meeting['mode'];
        $meetingLocation = $meeting['location'];
        $serviceLabel = (string)$book['name'];
        if ($bookingServiceName !== '' && $bookingServiceName !== (string)$book['name']) {
            $serviceLabel .= ' — ' . $bookingServiceName;
        }
        $autoMeet = Cms::setting('auto_meet', '1') === '1';
        $calendar = new Calendar();
        if ($calendar->isConnected()) {
            $busy = $calendar->freeBusy($start, $end);
            $isFree = true;
            foreach ($busy as $p) {
                $a = new DateTimeImmutable($p['start']);
                $b = new DateTimeImmutable($p['end']);
                if ($start < $b && $end > $a) {
                    $isFree = false;
                    break;
                }
            }
            if (!$isFree) {
                throw new RuntimeException('Maaf, slot baru saja dipesan. Silakan pilih jam lain.');
            }

            $details = "Booking " . Tenant::name() . "\n"
                . "Nama: {$input['name']}\nEmail: {$input['email']}\nWhatsApp: {$input['phone']}\n"
                . "Layanan: {$serviceLabel}\nDurasi: {$duration} menit\n"
                . "Mode: " . ($meetingMode === 'online' ? 'Online (Google Meet)' : 'Tatap muka') . "\n"
                . ($meetingLocation !== '' ? "Lokasi: {$meetingLocation}\n" : '')
                . "Catatan: " . (($input['notes'] ?? '') !== '' ? $input['notes'] : '-') . "\n"
                . "Zona waktu: " . Tenant::timezone();

            $eventBody = [
                'summary' => Tenant::name() . ' — ' . $serviceLabel . ' — ' . $input['name'],
                'description' => $details,
                'location' => $meetingMode === 'online' ? 'Google Meet' : $meetingLocation,
                'start' => ['dateTime' => $start->format(DateTimeInterface::RFC3339), 'timeZone' => Tenant::timezone()],
                'end' => ['dateTime' => $end->format(DateTimeInterface::RFC3339), 'timeZone' => Tenant::timezone()],
                'attendees' => [['email' => $input['email'], 'displayName' => $input['name'], 'responseStatus' => 'needsAction']],
                'guestsCanInviteOthers' => false,
                'guestsCanModify' => false,
                'guestsCanSeeOtherGuests' => false,
            ];
            $query = ['sendUpdates' => 'all'];
            if ($meetingMode === 'online' && $autoMeet) {
                $eventBody['conferenceData'] = [
                    'createRequest' => [
                        'requestId' => 'booking-' . $businessId . '-' . bin2hex(random_bytes(8)),
                        'conferenceSolutionKey' => ['type' => 'hangoutsMeet'],
                    ],
                ];
                $query['conferenceDataVersion'] = 1;
            }
            try {
                $ev = $calendar->createEvent($eventBody, $query);
                $googleEventId = $ev['id'] ?? null;
                $googleAdminLink = $ev['htmlLink'] ?? '';
                foreach (($ev['conferenceData']['entryPoints'] ?? []) as $entry) {
                    if (($entry['entryPointType'] ?? '') === 'video' && !empty($entry['uri'])) {
                        $meetLink = (string)$entry['uri'];
                        break;
                    }
                }
                if ($meetLink === '' && !empty($ev['hangoutLink'])) {
                    $meetLink = (string)$ev['hangoutLink'];
                }
            } catch (Throwable $e) {
                throw new RuntimeException('Gagal membuat event di Google Calendar: ' . $e->getMessage());
            }
        }

        $formData = $input['form_data'] ?? '';
        if (is_array($formData)) {
            $formData = json_encode($formData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        $id = Db::execute(
            'INSERT INTO bookings (business_id, service_id, service_name, booking_service_id, booking_service_name, customer_name, customer_email, customer_phone, notes, start_at, end_at, date, time, status, google_event_id, google_admin_link, meet_link, meeting_mode, form_data)
             VALUES (:business_id, :service_id, :service_name, :booking_service_id, :booking_service_name, :customer_name, :customer_email, :customer_phone, :notes, :start_at, :end_at, :date, :time, :status, :google_event_id, :google_admin_link, :meet_link, :meeting_mode, :form_data)',
            [
                ':business_id' => $businessId,
                ':service_id' => (int)$book['id'],
                ':service_name' => (string)$book['name'],
                ':booking_service_id' => $bookingServiceId,
                ':booking_service_name' => $bookingServiceName,
                ':customer_name' => trim($input['name']),
                ':customer_email' => trim($input['email']),
                ':customer_phone' => trim($input['phone']),
                ':notes' => trim($input['notes'] ?? ''),
                ':start_at' => $start->format(DateTimeInterface::RFC3339),
                ':end_at' => $end->format(DateTimeInterface::RFC3339),
                ':date' => $date,
                ':time' => $time,
                ':status' => 'confirmed',
                ':google_event_id' => $googleEventId,
                ':google_admin_link' => $googleAdminLink,
                ':meet_link' => $meetLink,
                ':meeting_mode' => $meetingMode,
                ':form_data' => (string)$formData,
            ]
        );

        return self::find($id);
    }

    /**
     * Simpan permintaan booking tanpa jadwal (status pending).
     * Dipakai mode form-only: admin menghubungi pelanggan untuk menentukan waktu.
     */
    public static function createRequest(array $input): array
    {
        $business = Tenant::require();
        $businessId = (int)$business['id'];

        if (($business['status'] ?? '') !== 'active') {
            throw new RuntimeException('Bisnis ini sedang tidak menerima booking.');
        }
        if (Saas::isTrialExpired($business)) {
            throw new RuntimeException('Masa trial bisnis sudah berakhir. Hubungi pemilik untuk memperpanjang langganan.');
        }

        $book = self::serviceByName((string)($input['service'] ?? '')) ?? self::service((int)($input['service_id'] ?? 0));
        if (!$book) {
            throw new RuntimeException('Tipe booking tidak valid.');
        }
        $bookingServiceId = (int)($input['booking_service_id'] ?? 0);
        $bookingServiceName = '';
        $duration = (int)($book['duration'] ?? 0);
        if ($bookingServiceId > 0) {
            $bookingService = Db::find(
                'SELECT * FROM booking_services WHERE id = :id AND business_id = :bid AND service_id = :sid',
                [':id' => $bookingServiceId, ':bid' => $businessId, ':sid' => (int)$book['id']]
            );
            if (!$bookingService) {
                throw new RuntimeException('Layanan booking tidak valid.');
            }
            $bookingServiceName = (string)$bookingService['name'];
            $duration = (int)$bookingService['duration'];
        }

        $meeting = self::meetingSettings($book);

        $formData = $input['form_data'] ?? '';
        if (is_array($formData)) {
            $formData = json_encode($formData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        $id = Db::execute(
            'INSERT INTO bookings (business_id, service_id, service_name, booking_service_id, booking_service_name, customer_name, customer_email, customer_phone, notes, start_at, end_at, date, time, status, google_event_id, google_admin_link, meet_link, meeting_mode, form_data)
             VALUES (:business_id, :service_id, :service_name, :booking_service_id, :booking_service_name, :customer_name, :customer_email, :customer_phone, :notes, :start_at, :end_at, :date, :time, :status, :google_event_id, :google_admin_link, :meet_link, :meeting_mode, :form_data)',
            [
                ':business_id' => $businessId,
                ':service_id' => (int)$book['id'],
                ':service_name' => (string)$book['name'],
                ':booking_service_id' => $bookingServiceId,
                ':booking_service_name' => $bookingServiceName,
                ':customer_name' => trim((string)$input['name']),
                ':customer_email' => trim((string)$input['email']),
                ':customer_phone' => trim((string)$input['phone']),
                ':notes' => trim((string)($input['notes'] ?? '')),
                ':start_at' => '',
                ':end_at' => '',
                ':date' => '',
                ':time' => '',
                ':status' => 'pending',
                ':google_event_id' => null,
                ':google_admin_link' => '',
                ':meet_link' => '',
                ':meeting_mode' => $meeting['mode'],
                ':form_data' => (string)$formData,
            ]
        );

        return self::find($id);
    }

    public static function find(int $id): ?array
    {
        return Db::find('SELECT b.*, s.name AS service_db_name FROM bookings b LEFT JOIN services s ON s.id = b.service_id
            WHERE b.id = :id AND b.business_id = :bid', [':id' => $id, ':bid' => self::bid()]);
    }

    public static function all(?string $status = null, int $limit = 100, int $offset = 0): array
    {
        $businessId = self::bid();
        if ($status) {
            return Db::query(
                'SELECT b.*, s.name AS service_db_name FROM bookings b LEFT JOIN services s ON s.id = b.service_id
                 WHERE b.business_id = :bid AND b.status = :status ORDER BY b.created_at DESC LIMIT :limit OFFSET :offset',
                [':bid' => $businessId, ':status' => $status, ':limit' => $limit, ':offset' => $offset]
            );
        }
        return Db::query(
            'SELECT b.*, s.name AS service_db_name FROM bookings b LEFT JOIN services s ON s.id = b.service_id
             WHERE b.business_id = :bid ORDER BY b.created_at DESC LIMIT :limit OFFSET :offset',
            [':bid' => $businessId, ':limit' => $limit, ':offset' => $offset]
        );
    }

    /** Booking dalam rentang tanggal (inklusif), urut kronologis. */
    public static function range(string $from, string $to, ?string $status = null): array
    {
        $sql = 'SELECT b.*, s.name AS service_db_name FROM bookings b LEFT JOIN services s ON s.id = b.service_id
                WHERE b.business_id = :bid AND b.date >= :from AND b.date <= :to';
        $params = [':bid' => self::bid(), ':from' => $from, ':to' => $to];
        if ($status) {
            $sql .= ' AND b.status = :status';
            $params[':status'] = $status;
        }
        $sql .= ' ORDER BY b.date ASC, b.time ASC';
        return Db::query($sql, $params);
    }

    public static function countByStatus(string $status): int
    {
        return Db::count('SELECT COUNT(*) FROM bookings WHERE business_id = :bid AND status = :status', [':bid' => self::bid(), ':status' => $status]);
    }

    public static function countToday(): int
    {
        $today = (new DateTimeImmutable('today', self::tz()))->format('Y-m-d');
        return Db::count('SELECT COUNT(*) FROM bookings WHERE business_id = :bid AND date = :date AND status != "cancelled"', [':bid' => self::bid(), ':date' => $today]);
    }

    public static function upcoming(int $limit = 8): array
    {
        $today = (new DateTimeImmutable('today', self::tz()))->format('Y-m-d');
        return Db::query(
            'SELECT b.*, s.name AS service_db_name FROM bookings b LEFT JOIN services s ON s.id = b.service_id
             WHERE b.business_id = :bid AND b.status != "cancelled" AND b.date >= :today
             ORDER BY b.date ASC, b.time ASC LIMIT :limit',
            [':bid' => self::bid(), ':today' => $today, ':limit' => $limit]
        );
    }

    public static function cancel(int $id): void
    {
        $row = self::find($id);
        if (!$row) {
            throw new RuntimeException('Booking tidak ditemukan.');
        }
        if ($row['google_event_id'] && (new Calendar())->isConnected()) {
            try {
                (new Calendar())->deleteEvent($row['google_event_id']);
            } catch (Throwable $e) {
                // gagal menghapus event Google tetap lanjutkan status lokal
            }
        }
        Db::affect(
            'UPDATE bookings SET status = "cancelled", meet_link = "", google_event_id = NULL, google_admin_link = ""
             WHERE id = :id AND business_id = :bid',
            [':id' => $id, ':bid' => self::bid()]
        );
    }

    /**
     * Buat atau lengkapi link Google Meet untuk booking yang sudah dijadwalkan.
     * Memakai event Google Calendar yang sudah ada bila tersedia.
     *
     * @return array booking terbaru
     */
    public static function generateMeetLink(int $id, ?Calendar $calendar = null): array
    {
        $row = self::find($id);
        if (!$row) {
            throw new RuntimeException('Booking tidak ditemukan.');
        }
        if ((string)$row['status'] === 'cancelled') {
            throw new RuntimeException('Booking yang dibatalkan tidak bisa dibuatkan link Meet.');
        }
        if (trim((string)$row['date']) === '' || trim((string)$row['time']) === '') {
            throw new RuntimeException('Booking belum dijadwalkan. Tentukan tanggal dan jam terlebih dahulu.');
        }
        if (!empty($row['meet_link'])) {
            return $row;
        }

        $calendar = $calendar ?? new Calendar();
        if (!$calendar->isConnected()) {
            throw new RuntimeException('Google Calendar belum terhubung. Hubungkan lewat menu Kalender Google.');
        }

        $tz = self::tz();
        $start = null;
        if (trim((string)($row['start_at'] ?? '')) !== '') {
            try {
                $start = new DateTimeImmutable((string)$row['start_at']);
            } catch (Throwable $e) {
                $start = null;
            }
        }
        if (!$start) {
            $start = DateTimeImmutable::createFromFormat(
                '!Y-m-d H:i',
                trim((string)$row['date']) . ' ' . substr(trim((string)$row['time']), 0, 5),
                $tz
            ) ?: null;
        }
        if (!$start) {
            throw new RuntimeException('Jadwal booking tidak valid.');
        }
        $start = $start->setTimezone($tz);

        $end = null;
        if (trim((string)($row['end_at'] ?? '')) !== '') {
            try {
                $end = (new DateTimeImmutable((string)$row['end_at']))->setTimezone($tz);
            } catch (Throwable $e) {
                $end = null;
            }
        }
        if (!$end || $end <= $start) {
            $duration = 30;
            $serviceRow = (int)($row['service_id'] ?? 0) > 0 ? self::findService((int)$row['service_id']) : null;
            if ($serviceRow && (int)$serviceRow['duration'] > 0) {
                $duration = (int)$serviceRow['duration'];
            }
            $end = $start->modify('+' . $duration . ' minutes');
        }

        $serviceLabel = trim((string)($row['booking_service_name'] ?? ''));
        if ($serviceLabel === '') {
            $serviceLabel = trim((string)($row['service_name'] ?? $row['service_db_name'] ?? 'Booking'));
        }
        if ($serviceLabel === '') {
            $serviceLabel = 'Booking';
        }

        $details = 'Booking ' . Tenant::name() . "\n"
            . 'Nama: ' . $row['customer_name'] . "\n"
            . 'Email: ' . $row['customer_email'] . "\n"
            . 'WhatsApp: ' . $row['customer_phone'] . "\n"
            . 'Layanan: ' . $serviceLabel . "\n"
            . 'Durasi: ' . max(1, (int)round(($end->getTimestamp() - $start->getTimestamp()) / 60)) . " menit\n"
            . "Mode: Online (Google Meet)\n"
            . 'Catatan: ' . (trim((string)$row['notes']) !== '' ? $row['notes'] : '-') . "\n"
            . 'Zona waktu: ' . Tenant::timezone();

        $eventBody = [
            'summary' => Tenant::name() . ' — ' . $serviceLabel . ' — ' . $row['customer_name'],
            'description' => $details,
            'location' => 'Google Meet',
            'start' => ['dateTime' => $start->format(DateTimeInterface::RFC3339), 'timeZone' => Tenant::timezone()],
            'end' => ['dateTime' => $end->format(DateTimeInterface::RFC3339), 'timeZone' => Tenant::timezone()],
            'attendees' => trim((string)$row['customer_email']) !== ''
                ? [[
                    'email' => (string)$row['customer_email'],
                    'displayName' => (string)$row['customer_name'],
                ]]
                : [],
            'guestsCanInviteOthers' => false,
            'guestsCanModify' => false,
            'guestsCanSeeOtherGuests' => false,
            'conferenceData' => [
                'createRequest' => [
                    'requestId' => 'meet-' . (int)$row['business_id'] . '-' . $id . '-' . bin2hex(random_bytes(6)),
                    'conferenceSolutionKey' => ['type' => 'hangoutsMeet'],
                ],
            ],
        ];
        $query = ['conferenceDataVersion' => 1, 'sendUpdates' => 'all'];

        $eventId = trim((string)($row['google_event_id'] ?? ''));
        $meetLink = '';
        $adminLink = (string)($row['google_admin_link'] ?? '');

        // Event lama mungkin sudah punya link Meet meski kolomnya kosong.
        if ($eventId !== '') {
            try {
                $existing = $calendar->getEvent($eventId);
                $meetLink = self::meetLinkFromEvent($existing);
                $adminLink = (string)($existing['htmlLink'] ?? $adminLink);
            } catch (Throwable $e) {
                if (strpos($e->getMessage(), '404') !== false) {
                    $eventId = ''; // event sudah dihapus di Google Calendar
                }
            }
        }

        if ($meetLink === '') {
            try {
                if ($eventId !== '') {
                    try {
                        $ev = $calendar->patchEvent($eventId, $eventBody, $query);
                    } catch (Throwable $e) {
                        // Event lama hilang di tengah jalan → buat event baru.
                        if (strpos($e->getMessage(), '404') === false) {
                            throw $e;
                        }
                        $ev = $calendar->createEvent($eventBody, $query);
                    }
                } else {
                    $ev = $calendar->createEvent($eventBody, $query);
                }
            } catch (Throwable $e) {
                throw new RuntimeException('Gagal membuat link Google Meet: ' . $e->getMessage());
            }
            $meetLink = self::meetLinkFromEvent($ev);
            $eventId = (string)($ev['id'] ?? $eventId);
            $adminLink = (string)($ev['htmlLink'] ?? $adminLink);
        }

        if ($meetLink === '') {
            throw new RuntimeException('Google tidak mengembalikan link Meet. Coba lagi beberapa saat.');
        }

        Db::affect(
            'UPDATE bookings SET meet_link = :meet, google_event_id = :event_id,
                google_admin_link = :admin_link, meeting_mode = "online"
             WHERE id = :id AND business_id = :bid',
            [
                ':meet' => $meetLink,
                ':event_id' => $eventId,
                ':admin_link' => $adminLink,
                ':id' => $id,
                ':bid' => self::bid(),
            ]
        );

        $fresh = self::find($id) ?? $row;
        try {
            // Email aplikasi opsional; Google juga mengirim undangan ke pelanggan
            // selama alamatnya berbeda dari akun Google yang terhubung.
            Mailer::sendBookingConfirmation($fresh + [
                'duration' => max(1, (int)round(($end->getTimestamp() - $start->getTimestamp()) / 60)),
            ], [
                'business_name' => Tenant::name(),
            ]);
        } catch (Throwable $e) {
            // Jangan gagalkan pembuatan link Meet hanya karena email.
        }

        return $fresh;
    }

    /**
     * Ubah status booking tanpa mengubah jadwal.
     * Status "confirmed" mensyaratkan booking sudah punya tanggal dan jam.
     */
    public static function updateStatus(int $id, string $status): array
    {
        if (!in_array($status, ['pending', 'confirmed', 'cancelled'], true)) {
            throw new RuntimeException('Status booking tidak valid.');
        }
        $row = self::find($id);
        if (!$row) {
            throw new RuntimeException('Booking tidak ditemukan.');
        }
        if ($status === 'cancelled') {
            self::cancel($id);
            return self::find($id) ?? $row;
        }
        if ($status === 'confirmed' && (trim((string)$row['date']) === '' || trim((string)$row['time']) === '')) {
            throw new RuntimeException('Atur tanggal dan jam terlebih dahulu sebelum mengonfirmasi booking.');
        }

        $sql = 'UPDATE bookings SET status = :status';
        if ((string)$row['status'] === 'cancelled') {
            // Pastikan referensi event lama (termasuk data sebelum fitur ini) bersih.
            $sql .= ', google_event_id = NULL, google_admin_link = "", meet_link = ""';
        }
        $sql .= ' WHERE id = :id AND business_id = :bid';

        Db::affect($sql, [
            ':status' => $status,
            ':id' => $id,
            ':bid' => self::bid(),
        ]);

        return self::find($id) ?? $row;
    }

    /**
     * Atur ulang jadwal booking. Jadwal yang disimpan otomatis mengonfirmasi
     * booking dan menyinkronkan event Google Calendar bila terhubung.
     */
    public static function setSchedule(int $id, string $date, string $time, ?int $duration = null, bool $wantMeet = false, ?Calendar $calendar = null): array
    {
        $row = self::find($id);
        if (!$row) {
            throw new RuntimeException('Booking tidak ditemukan.');
        }
        $date = trim($date);
        $time = substr(trim($time), 0, 5);
        $tz = self::tz();

        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $date, $tz);
        if (!$d || $d->format('Y-m-d') !== $date) {
            throw new RuntimeException('Tanggal tidak valid.');
        }
        if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $time)) {
            throw new RuntimeException('Jam booking tidak valid.');
        }

        // Event lama sudah dihapus saat pembatalan; jangan pakai referensinya.
        if ((string)$row['status'] === 'cancelled') {
            $row['meet_link'] = '';
            $row['google_event_id'] = '';
            $row['google_admin_link'] = '';
        }

        $book = self::findService((int)$row['service_id']);
        if (!$book) {
            throw new RuntimeException('Tipe booking tidak ditemukan.');
        }
        // Admin boleh menjadwalkan melebihi batas maksimum milik pelanggan.
        self::validateDate($date, $book, false);

        $duration = $duration !== null ? (int)$duration : 0;
        if ($duration <= 0) {
            $duration = self::bookingDuration($row, $book);
        }

        $availability = self::availability($book);
        $start = new DateTimeImmutable($date . ' ' . $time, $tz);
        $end = $start->modify('+' . $duration . ' minutes');
        $open = new DateTimeImmutable($date . ' ' . $availability['open'], $tz);
        $close = new DateTimeImmutable($date . ' ' . $availability['close'], $tz);
        if ($start < $open || $end > $close) {
            throw new RuntimeException('Jam di luar waktu ketersediaan (' . $availability['open'] . '–' . $availability['close'] . ').');
        }
        if ($start < new DateTimeImmutable('now', $tz)) {
            throw new RuntimeException('Waktu yang dipilih sudah lewat.');
        }

        $clash = Db::find(
            'SELECT id FROM bookings WHERE business_id = :bid AND id != :id AND date = :date
                AND status != "cancelled" AND start_at < :end AND end_at > :start',
            [
                ':bid' => self::bid(),
                ':id' => $id,
                ':date' => $date,
                ':start' => $start->format(DateTimeInterface::RFC3339),
                ':end' => $end->format(DateTimeInterface::RFC3339),
            ]
        );
        if ($clash) {
            throw new RuntimeException('Slot bertabrakan dengan booking lain. Pilih jam lain.');
        }

        $meeting = self::meetingSettings($book);
        // Meminta link Meet berarti pertemuan diubah menjadi online.
        $meetingMode = $wantMeet ? 'online' : $meeting['mode'];
        $meetingLocation = $meeting['location'];
        $serviceLabel = (string)$book['name'];
        $bookingServiceName = trim((string)($row['booking_service_name'] ?? ''));
        if ($bookingServiceName !== '' && $bookingServiceName !== (string)$book['name']) {
            $serviceLabel .= ' — ' . $bookingServiceName;
        }

        $withMeet = $wantMeet && trim((string)($row['meet_link'] ?? '')) === '';

        $sync = self::syncCalendarEvent($row, $start, $end, $serviceLabel, $meetingMode, $meetingLocation, $withMeet, $calendar);

        Db::affect(
            'UPDATE bookings SET date = :date, time = :time, start_at = :start, end_at = :end,
                status = "confirmed", meeting_mode = :mode, google_event_id = :event_id,
                google_admin_link = :admin_link, meet_link = :meet_link
             WHERE id = :id AND business_id = :bid',
            [
                ':date' => $date,
                ':time' => $time,
                ':start' => $start->format(DateTimeInterface::RFC3339),
                ':end' => $end->format(DateTimeInterface::RFC3339),
                ':mode' => $meetingMode,
                ':event_id' => $sync['event_id'],
                ':admin_link' => $sync['admin_link'],
                ':meet_link' => $sync['meet_link'],
                ':id' => $id,
                ':bid' => self::bid(),
            ]
        );

        $fresh = self::find($id) ?? $row;
        try {
            Mailer::sendBookingConfirmation($fresh + ['duration' => $duration], [
                'business_name' => Tenant::name(),
                'meeting_location' => $meetingLocation,
            ]);
        } catch (Throwable $e) {
            // Email opsional; jangan gagalkan penyimpanan jadwal.
        }

        return $fresh;
    }

    private static function syncCalendarEvent(array $row, DateTimeImmutable $start, DateTimeImmutable $end, string $serviceLabel, string $meetingMode, string $meetingLocation, bool $withMeet, ?Calendar $calendar = null): array
    {
        $eventId = trim((string)($row['google_event_id'] ?? ''));
        $adminLink = (string)($row['google_admin_link'] ?? '');
        $meetLink = (string)($row['meet_link'] ?? '');

        $calendar = $calendar ?? new Calendar();
        if (!$calendar->isConnected()) {
            return ['event_id' => $eventId, 'admin_link' => $adminLink, 'meet_link' => $meetLink];
        }

        $details = 'Booking ' . Tenant::name() . "\n"
            . 'Nama: ' . $row['customer_name'] . "\n"
            . 'Email: ' . $row['customer_email'] . "\n"
            . 'WhatsApp: ' . $row['customer_phone'] . "\n"
            . 'Layanan: ' . $serviceLabel . "\n"
            . 'Durasi: ' . max(1, (int)round(($end->getTimestamp() - $start->getTimestamp()) / 60)) . " menit\n"
            . 'Mode: ' . ($meetingMode === 'online' ? 'Online (Google Meet)' : 'Tatap muka') . "\n"
            . ($meetingLocation !== '' ? 'Lokasi: ' . $meetingLocation . "\n" : '')
            . 'Catatan: ' . (trim((string)$row['notes']) !== '' ? $row['notes'] : '-') . "\n"
            . 'Zona waktu: ' . Tenant::timezone();

        $payload = [
            'summary' => Tenant::name() . ' — ' . $serviceLabel . ' — ' . $row['customer_name'],
            'description' => $details,
            'location' => $meetingMode === 'online' ? 'Google Meet' : $meetingLocation,
            'start' => ['dateTime' => $start->format(DateTimeInterface::RFC3339), 'timeZone' => Tenant::timezone()],
            'end' => ['dateTime' => $end->format(DateTimeInterface::RFC3339), 'timeZone' => Tenant::timezone()],
            'attendees' => trim((string)$row['customer_email']) !== ''
                ? [[
                    'email' => (string)$row['customer_email'],
                    'displayName' => (string)$row['customer_name'],
                ]]
                : [],
            'guestsCanInviteOthers' => false,
            'guestsCanModify' => false,
            'guestsCanSeeOtherGuests' => false,
        ];
        $query = ['sendUpdates' => 'all'];
        if ($withMeet) {
            $payload['conferenceData'] = [
                'createRequest' => [
                    'requestId' => 'booking-' . (int)$row['business_id'] . '-' . (int)$row['id'] . '-' . bin2hex(random_bytes(6)),
                    'conferenceSolutionKey' => ['type' => 'hangoutsMeet'],
                ],
            ];
            $query['conferenceDataVersion'] = 1;
        }

        try {
            if ($eventId !== '') {
                try {
                    $ev = $calendar->patchEvent($eventId, $payload, $query);
                } catch (Throwable $e) {
                    if (strpos($e->getMessage(), '404') === false) {
                        throw $e;
                    }
                    $ev = $calendar->createEvent($payload, $query);
                }
            } else {
                $ev = $calendar->createEvent($payload, $query);
            }
        } catch (Throwable $e) {
            throw new RuntimeException('Gagal menyinkronkan Google Calendar: ' . $e->getMessage());
        }

        $found = self::meetLinkFromEvent($ev);
        if ($found !== '') {
            $meetLink = $found;
        }
        return [
            'event_id' => (string)($ev['id'] ?? $eventId),
            'admin_link' => (string)($ev['htmlLink'] ?? $adminLink),
            'meet_link' => $meetLink,
        ];
    }

    private static function bookingDuration(array $row, ?array $book = null): int
    {
        if (!empty($row['start_at']) && !empty($row['end_at'])) {
            $minutes = (int)round((strtotime((string)$row['end_at']) - strtotime((string)$row['start_at'])) / 60);
            if ($minutes > 0) {
                return $minutes;
            }
        }
        if (!empty($row['booking_service_id'])) {
            $service = Db::find(
                'SELECT duration FROM booking_services WHERE id = :id AND business_id = :bid',
                [':id' => (int)$row['booking_service_id'], ':bid' => self::bid()]
            );
            if ($service && (int)$service['duration'] > 0) {
                return (int)$service['duration'];
            }
        }
        if ($book && (int)($book['duration'] ?? 0) > 0) {
            return (int)$book['duration'];
        }
        return 30;
    }

    private static function meetLinkFromEvent(array $event): string
    {
        foreach (($event['conferenceData']['entryPoints'] ?? []) as $entry) {
            if (($entry['entryPointType'] ?? '') === 'video' && !empty($entry['uri'])) {
                return (string)$entry['uri'];
            }
        }
        return (string)($event['hangoutLink'] ?? '');
    }

    /* ===================== internal ===================== */

    private static function availableSlots(string $date, int $duration, ?array $service = null): array
    {
        $businessId = self::bid();
        $tz = self::tz();
        self::validateDate($date, $service);
        $availability = self::availability($service);
        $open = new DateTimeImmutable($date . ' ' . $availability['open'], $tz);
        $close = new DateTimeImmutable($date . ' ' . $availability['close'], $tz);
        $interval = $availability['interval'];
        $nowLimit = (new DateTimeImmutable('now', $tz))->modify('+' . (int)Tenant::setting('min_notice_minutes', 60) . ' minutes');

        // Busy dari database lokal
        $busyDb = Db::query(
            'SELECT start_at AS start, end_at AS end FROM bookings WHERE business_id = :bid AND date = :date AND status != "cancelled"',
            [':bid' => $businessId, ':date' => $date]
        );

        // Busy dari Google Calendar jika terhubung
        $busyGoogle = [];
        try {
            if ((new Calendar())->isConnected()) {
                $busyGoogle = (new Calendar())->freeBusy($open, $close);
            }
        } catch (Throwable $e) {
            // abaikan error Google, gunakan data lokal
        }

        $busy = array_merge($busyDb, $busyGoogle);
        $slots = [];
        for ($slot = $open; $slot->modify('+' . $duration . ' minutes') <= $close; $slot = $slot->modify('+' . $interval . ' minutes')) {
            $end = $slot->modify('+' . $duration . ' minutes');
            if ($slot < $nowLimit) {
                continue;
            }
            $free = true;
            foreach ($busy as $p) {
                if (empty($p['start']) || empty($p['end'])) {
                    continue;
                }
                $a = new DateTimeImmutable($p['start']);
                $b = new DateTimeImmutable($p['end']);
                if ($slot < $b && $end > $a) {
                    $free = false;
                    break;
                }
            }
            if ($free) {
                $slots[] = $slot->format('H:i');
            }
        }
        return $slots;
    }

    private static function validateDate(string $date, ?array $service = null, bool $enforceMax = true): void
    {
        $tz = self::tz();
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $date, $tz);
        if (!$d || $d->format('Y-m-d') !== $date) {
            throw new RuntimeException('Tanggal tidak valid.');
        }
        $today = new DateTimeImmutable('today', $tz);
        if ($d < $today) {
            throw new RuntimeException('Tanggal di luar rentang booking.');
        }
        if ($enforceMax && $d > $today->modify('+' . (int)Tenant::setting('max_days_ahead', 60) . ' days')) {
            throw new RuntimeException('Tanggal di luar rentang booking.');
        }
        $availability = self::availability($service);
        if (!in_array((int)$d->format('N'), $availability['days'], true)) {
            throw new RuntimeException('Tanggal tersebut bukan hari operasional.');
        }
    }
}
