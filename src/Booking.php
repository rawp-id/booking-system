<?php
/**
 * src/Booking.php — logika bisnis booking (jadwal, slot, pembuatan janji).
 * Semua data dibatasi ke bisnis (tenant) yang sedang aktif.
 */
declare(strict_types=1);

namespace App;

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

    public static function upsertService(string $name, int $duration, int $price, int $isActive, int $sortOrder, ?int $id = null): void
    {
        $businessId = self::bid();
        if ($id) {
            Db::affect('UPDATE services SET name = :name, duration = :duration, price = :price, is_active = :is_active, sort_order = :sort_order WHERE id = :id AND business_id = :bid', [
                ':name' => $name, ':duration' => $duration, ':price' => $price,
                ':is_active' => $isActive, ':sort_order' => $sortOrder, ':id' => $id, ':bid' => $businessId,
            ]);
            return;
        }
        Db::execute('INSERT INTO services (business_id, name, duration, price, is_active, sort_order) VALUES (:bid, :name, :duration, :price, :is_active, :sort_order)', [
            ':bid' => $businessId, ':name' => $name, ':duration' => $duration, ':price' => $price,
            ':is_active' => $isActive, ':sort_order' => $sortOrder,
        ]);
    }

    public static function deleteService(int $id): void
    {
        Db::affect('DELETE FROM services WHERE id = :id AND business_id = :bid', [':id' => $id, ':bid' => self::bid()]);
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
        return self::availableSlots($date, $duration);
    }

    public static function slotsByName(string $date, string $name): array
    {
        $service = self::serviceByName($name);
        if (!$service) {
            throw new RuntimeException('Layanan tidak valid.');
        }
        return self::availableSlots($date, (int)$service['duration']);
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

        self::validateDate($date);
        if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $time)) {
            throw new RuntimeException('Jam booking tidak valid.');
        }

        $start = new DateTimeImmutable($date . ' ' . $time, $tz);
        $end = (clone $start)->modify('+' . $duration . ' minutes');
        $open = new DateTimeImmutable($date . ' ' . Tenant::setting('opening_time', '09:00'), $tz);
        $close = new DateTimeImmutable($date . ' ' . Tenant::setting('closing_time', '17:00'), $tz);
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

            $service = self::serviceByName((string)$input['service']) ?? self::service((int)$input['service_id']);
            $details = "Booking " . Tenant::name() . "\n"
                . "Nama: {$input['name']}\nEmail: {$input['email']}\nWhatsApp: {$input['phone']}\n"
                . "Layanan: {$service['name']}\nDurasi: {$duration} menit\n"
                . "Catatan: " . (($input['notes'] ?? '') !== '' ? $input['notes'] : '-') . "\n"
                . "Zona waktu: " . Tenant::timezone();

            $eventBody = [
                'summary' => Tenant::name() . ' — ' . $service['name'] . ' — ' . $input['name'],
                'description' => $details,
                'start' => ['dateTime' => $start->format(DateTimeInterface::RFC3339), 'timeZone' => Tenant::timezone()],
                'end' => ['dateTime' => $end->format(DateTimeInterface::RFC3339), 'timeZone' => Tenant::timezone()],
                'attendees' => [['email' => $input['email'], 'displayName' => $input['name'], 'responseStatus' => 'needsAction']],
                'guestsCanInviteOthers' => false,
                'guestsCanModify' => false,
                'guestsCanSeeOtherGuests' => false,
            ];
            try {
                $ev = $calendar->createEvent($eventBody);
                $googleEventId = $ev['id'] ?? null;
                $googleAdminLink = $ev['htmlLink'] ?? '';
            } catch (Throwable $e) {
                throw new RuntimeException('Gagal membuat event di Google Calendar: ' . $e->getMessage());
            }
        }

        $id = Db::execute(
            'INSERT INTO bookings (business_id, service_id, service_name, customer_name, customer_email, customer_phone, notes, start_at, end_at, date, time, google_event_id, google_admin_link)
             VALUES (:business_id, :service_id, :service_name, :customer_name, :customer_email, :customer_phone, :notes, :start_at, :end_at, :date, :time, :google_event_id, :google_admin_link)',
            [
                ':business_id' => $businessId,
                ':service_id' => (int)($input['service_id'] ?? 0),
                ':service_name' => (string)($input['service'] ?? ''),
                ':customer_name' => trim($input['name']),
                ':customer_email' => trim($input['email']),
                ':customer_phone' => trim($input['phone']),
                ':notes' => trim($input['notes'] ?? ''),
                ':start_at' => $start->format(DateTimeInterface::RFC3339),
                ':end_at' => $end->format(DateTimeInterface::RFC3339),
                ':date' => $date,
                ':time' => $time,
                ':google_event_id' => $googleEventId,
                ':google_admin_link' => $googleAdminLink,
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
        Db::affect('UPDATE bookings SET status = "cancelled" WHERE id = :id AND business_id = :bid', [':id' => $id, ':bid' => self::bid()]);
    }

    /* ===================== internal ===================== */

    private static function availableSlots(string $date, int $duration): array
    {
        $businessId = self::bid();
        $tz = self::tz();
        self::validateDate($date);
        $open = new DateTimeImmutable($date . ' ' . Tenant::setting('opening_time', '09:00'), $tz);
        $close = new DateTimeImmutable($date . ' ' . Tenant::setting('closing_time', '17:00'), $tz);
        $interval = max(5, (int)Tenant::setting('slot_interval', 30));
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

    private static function validateDate(string $date): void
    {
        $tz = self::tz();
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $date, $tz);
        if (!$d || $d->format('Y-m-d') !== $date) {
            throw new RuntimeException('Tanggal tidak valid.');
        }
        $today = new DateTimeImmutable('today', $tz);
        if ($d < $today || $d > $today->modify('+' . (int)Tenant::setting('max_days_ahead', 60) . ' days')) {
            throw new RuntimeException('Tanggal di luar rentang booking.');
        }
        if (!in_array((int)$d->format('N'), Tenant::workingDays(), true)) {
            throw new RuntimeException('Tanggal tersebut bukan hari operasional.');
        }
    }
}
