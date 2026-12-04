<?php
/**
 * src/Platform.php — operasi lintas bisnis untuk admin platform (master).
 *
 * Berbeda dari Cms/Booking yang selalu dibatasi Tenant::id(), kelas ini
 * sengaja membaca seluruh tabel businesses, users, dan booking.
 */
declare(strict_types=1);

namespace App;

use RuntimeException;
use Throwable;

class Platform
{
    /* ===================== ringkasan ===================== */

    public static function stats(): array
    {
        $monthStart = date('Y-m-01 00:00:00');
        $today = date('Y-m-d');
        $trialSoon = date('Y-m-d H:i:s', strtotime('+3 days'));
        $mrr = 0;
        $planCounts = [];
        foreach (Db::query("SELECT plan, COUNT(*) AS total FROM businesses WHERE status = 'active' GROUP BY plan") as $row) {
            $plan = (string)$row['plan'];
            $count = (int)$row['total'];
            $planCounts[$plan] = $count;
            $price = (int)(Saas::plan($plan)['price'] ?? 0);
            $mrr += $price * $count;
        }
        $planTotals = [];
        foreach (Db::query('SELECT plan, COUNT(*) AS total FROM businesses GROUP BY plan') as $row) {
            $planTotals[(string)$row['plan']] = (int)$row['total'];
        }

        return [
            'businesses'          => Db::count('SELECT COUNT(*) FROM businesses'),
            'active_businesses'   => Db::count("SELECT COUNT(*) FROM businesses WHERE status = 'active'"),
            'suspended_businesses' => Db::count("SELECT COUNT(*) FROM businesses WHERE status != 'active'"),
            'trial_businesses'    => Db::count("SELECT COUNT(*) FROM businesses WHERE plan = 'trial'"),
            'trials_ending'       => Db::count("SELECT COUNT(*) FROM businesses WHERE plan = 'trial' AND status = 'active' AND trial_ends_at != '' AND trial_ends_at BETWEEN :now AND :soon", [':now' => date('Y-m-d H:i:s'), ':soon' => $trialSoon]),
            'new_businesses_month' => Db::count('SELECT COUNT(*) FROM businesses WHERE created_at >= :start', [':start' => $monthStart]),
            'users'               => Db::count('SELECT COUNT(*) FROM users'),
            'users_active'        => Db::count('SELECT COUNT(*) FROM users WHERE is_active = 1'),
            'bookings'            => Db::count('SELECT COUNT(*) FROM bookings'),
            'bookings_month'      => Db::count('SELECT COUNT(*) FROM bookings WHERE created_at >= :start', [':start' => $monthStart]),
            'bookings_today'      => Db::count('SELECT COUNT(*) FROM bookings WHERE date = :today AND status != \'cancelled\'', [':today' => $today]),
            'revenue_month'       => (int)(Db::find("SELECT COALESCE(SUM(amount), 0) AS total FROM payments WHERE status = 'paid' AND COALESCE(NULLIF(paid_at, ''), created_at) >= :start", [':start' => $monthStart])['total'] ?? 0),
            'revenue_total'       => (int)(Db::find("SELECT COALESCE(SUM(amount), 0) AS total FROM payments WHERE status = 'paid'")['total'] ?? 0),
            'payments_pending'    => Db::count("SELECT COUNT(*) FROM payments WHERE status = 'pending'"),
            'payments_pending_amount' => (int)(Db::find("SELECT COALESCE(SUM(amount), 0) AS total FROM payments WHERE status = 'pending'")['total'] ?? 0),
            'mrr'                 => $mrr,
            'plan_counts'         => $planCounts,
            'plan_totals'         => $planTotals,
        ];
    }

    public static function recentBusinesses(int $limit = 6): array
    {
        $limit = max(1, min(50, $limit));
        return Db::query(
            "SELECT b.*,
                (SELECT COUNT(*) FROM users u WHERE u.business_id = b.id) AS user_count,
                (SELECT COUNT(*) FROM bookings bk WHERE bk.business_id = b.id) AS booking_count
             FROM businesses b
             ORDER BY b.created_at DESC, b.id DESC
             LIMIT {$limit}"
        );
    }

    /** Booking per hari untuk grafik dashboard. */
    public static function bookingsPerDay(int $days = 14): array
    {
        $days = max(1, min(90, $days));
        $start = date('Y-m-d', strtotime('-' . ($days - 1) . ' days'));
        $rows = Db::query(
            'SELECT date, COUNT(*) AS total FROM bookings WHERE date >= :start GROUP BY date',
            [':start' => $start]
        );
        $map = [];
        foreach ($rows as $row) {
            $map[(string)$row['date']] = (int)$row['total'];
        }
        $out = [];
        for ($i = 0; $i < $days; $i++) {
            $date = date('Y-m-d', strtotime($start . ' +' . $i . ' days'));
            $out[] = ['date' => $date, 'total' => $map[$date] ?? 0];
        }
        return $out;
    }

    /** Pendaftaran bisnis per hari. */
    public static function signupsPerDay(int $days = 14): array
    {
        $days = max(1, min(90, $days));
        $start = date('Y-m-d', strtotime('-' . ($days - 1) . ' days'));
        $rows = Db::query(
            "SELECT substr(created_at, 1, 10) AS date, COUNT(*) AS total FROM businesses WHERE created_at >= :start GROUP BY date",
            [':start' => $start . ' 00:00:00']
        );
        $map = [];
        foreach ($rows as $row) {
            $map[(string)$row['date']] = (int)$row['total'];
        }
        $out = [];
        for ($i = 0; $i < $days; $i++) {
            $date = date('Y-m-d', strtotime($start . ' +' . $i . ' days'));
            $out[] = ['date' => $date, 'total' => $map[$date] ?? 0];
        }
        return $out;
    }

    /** Pendapatan (pembayaran lunas) per bulan, urut lama -> baru. */
    public static function revenueByMonth(int $months = 6): array
    {
        $months = max(1, min(24, $months));
        $start = date('Y-m-01', strtotime('-' . ($months - 1) . ' months'));
        $rows = Db::query(
            "SELECT substr(COALESCE(NULLIF(paid_at, ''), created_at), 1, 7) AS month, COALESCE(SUM(amount), 0) AS total
             FROM payments WHERE status = 'paid' AND COALESCE(NULLIF(paid_at, ''), created_at) >= :start
             GROUP BY month",
            [':start' => $start]
        );
        $map = [];
        foreach ($rows as $row) {
            $map[(string)$row['month']] = (int)$row['total'];
        }
        $out = [];
        for ($i = 0; $i < $months; $i++) {
            $month = date('Y-m', strtotime($start . ' +' . $i . ' months'));
            $out[] = ['month' => $month, 'total' => $map[$month] ?? 0];
        }
        return $out;
    }

    public static function topBusinesses(int $limit = 5): array
    {
        $limit = max(1, min(20, $limit));
        $monthStart = date('Y-m-01 00:00:00');
        return Db::query(
            "SELECT b.id, b.name, b.slug, b.plan,
                    (SELECT COUNT(*) FROM bookings bk WHERE bk.business_id = b.id AND bk.created_at >= :start) AS booking_month,
                    (SELECT COUNT(*) FROM bookings bk WHERE bk.business_id = b.id) AS booking_total
             FROM businesses b
             ORDER BY booking_month DESC, booking_total DESC, b.name ASC
             LIMIT {$limit}",
            [':start' => $monthStart]
        );
    }

    public static function recentBookings(int $limit = 8): array
    {
        $limit = max(1, min(50, $limit));
        return Db::query(
            "SELECT bk.*, b.name AS business_name, b.slug AS business_slug
             FROM bookings bk JOIN businesses b ON b.id = bk.business_id
             ORDER BY bk.created_at DESC, bk.id DESC
             LIMIT {$limit}"
        );
    }

    public static function businessSummary(int $id): array
    {
        $monthStart = date('Y-m-01 00:00:00');
        return [
            'users'           => Db::count('SELECT COUNT(*) FROM users WHERE business_id = :id', [':id' => $id]),
            'services'        => Db::count('SELECT COUNT(*) FROM services WHERE business_id = :id', [':id' => $id]),
            'pages'           => Db::count('SELECT COUNT(*) FROM pages WHERE business_id = :id', [':id' => $id]),
            'posts'           => Db::count('SELECT COUNT(*) FROM posts WHERE business_id = :id', [':id' => $id]),
            'bookings'        => Db::count('SELECT COUNT(*) FROM bookings WHERE business_id = :id', [':id' => $id]),
            'bookings_month'  => Db::count('SELECT COUNT(*) FROM bookings WHERE business_id = :id AND created_at >= :start', [':id' => $id, ':start' => $monthStart]),
            'revenue_total'   => (int)(Db::find("SELECT COALESCE(SUM(amount), 0) AS total FROM payments WHERE business_id = :id AND status = 'paid'", [':id' => $id])['total'] ?? 0),
            'revenue_month'   => (int)(Db::find("SELECT COALESCE(SUM(amount), 0) AS total FROM payments WHERE business_id = :id AND status = 'paid' AND COALESCE(NULLIF(paid_at, ''), created_at) >= :start", [':id' => $id, ':start' => $monthStart])['total'] ?? 0),
        ];
    }

    /* ===================== bisnis ===================== */

    public static function businesses(array $filters = []): array
    {
        [$where, $params] = self::businessFilter($filters);
        $limit = max(1, min(100, (int)($filters['limit'] ?? 20)));
        $offset = max(0, (int)($filters['offset'] ?? 0));
        $sql = "SELECT b.*,
                    (SELECT COUNT(*) FROM users u WHERE u.business_id = b.id) AS user_count,
                    (SELECT COUNT(*) FROM bookings bk WHERE bk.business_id = b.id) AS booking_count,
                    (SELECT COUNT(*) FROM services s WHERE s.business_id = b.id AND s.is_active = 1) AS service_count
                FROM businesses b
                {$where}
                ORDER BY b.created_at DESC, b.id DESC
                LIMIT {$limit} OFFSET {$offset}";
        return Db::query($sql, $params);
    }

    public static function countBusinesses(array $filters = []): int
    {
        [$where, $params] = self::businessFilter($filters);
        return Db::count("SELECT COUNT(*) FROM businesses b {$where}", $params);
    }

    private static function businessFilter(array $filters): array
    {
        $where = [];
        $params = [];
        $q = trim((string)($filters['q'] ?? ''));
        if ($q !== '') {
            $where[] = '(b.name LIKE :q OR b.slug LIKE :q OR b.owner_name LIKE :q OR b.owner_email LIKE :q)';
            $params[':q'] = '%' . $q . '%';
        }
        $status = trim((string)($filters['status'] ?? ''));
        if ($status !== '' && in_array($status, ['active', 'suspended'], true)) {
            $where[] = 'b.status = :status';
            $params[':status'] = $status;
        }
        $plan = trim((string)($filters['plan'] ?? ''));
        if ($plan !== '' && isset(Saas::PLANS[$plan])) {
            $where[] = 'b.plan = :plan';
            $params[':plan'] = $plan;
        }
        return [$where ? 'WHERE ' . implode(' AND ', $where) : '', $params];
    }

    public static function business(int $id): ?array
    {
        return Db::find('SELECT * FROM businesses WHERE id = :id', [':id' => $id]);
    }

    public static function businessBySlug(string $slug): ?array
    {
        return Db::find('SELECT * FROM businesses WHERE slug = :slug', [':slug' => $slug]);
    }

    public static function updateBusiness(int $id, array $input): void
    {
        $business = self::business($id);
        if (!$business) {
            throw new RuntimeException('Bisnis tidak ditemukan.');
        }

        $plan = array_key_exists('plan', $input) ? (string)$input['plan'] : (string)$business['plan'];
        if (!isset(Saas::PLANS[$plan])) {
            throw new RuntimeException('Paket tidak dikenal.');
        }
        $status = array_key_exists('status', $input) ? (string)$input['status'] : (string)$business['status'];
        if (!in_array($status, ['active', 'suspended'], true)) {
            throw new RuntimeException('Status bisnis tidak valid.');
        }

        $slug = (string)$business['slug'];
        if (array_key_exists('slug', $input) && trim((string)$input['slug']) !== '') {
            $slug = Saas::slugify((string)$input['slug']);
            if ($slug === '') {
                throw new RuntimeException('Slug bisnis tidak valid.');
            }
            $dupe = Db::find('SELECT id FROM businesses WHERE slug = :slug AND id != :id', [':slug' => $slug, ':id' => $id]);
            if ($dupe) {
                throw new RuntimeException('Slug sudah dipakai bisnis lain.');
            }
        }

        $ownerEmail = array_key_exists('owner_email', $input)
            ? strtolower(trim((string)$input['owner_email']))
            : strtolower((string)$business['owner_email']);
        if ($ownerEmail !== '' && !filter_var($ownerEmail, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Email pemilik tidak valid.');
        }

        $owner = Db::find(
            "SELECT * FROM users WHERE business_id = :bid AND role = 'owner' ORDER BY id ASC LIMIT 1",
            [':bid' => $id]
        );
        if ($owner && $ownerEmail !== '' && $ownerEmail !== strtolower((string)$owner['email'])) {
            $dupe = Db::find('SELECT id FROM users WHERE email = :email AND id != :id', [':email' => $ownerEmail, ':id' => (int)$owner['id']]);
            if ($dupe) {
                throw new RuntimeException('Email pemilik sudah dipakai pengguna lain.');
            }
        }

        $trial = array_key_exists('trial_ends_at', $input)
            ? self::normalizeDate((string)$input['trial_ends_at'], true)
            : (string)$business['trial_ends_at'];

        $pdo = Db::pdo();
        $pdo->beginTransaction();
        try {
            Db::affect('UPDATE businesses SET slug = :slug WHERE id = :id', [':slug' => $slug, ':id' => $id]);
            Saas::updateBusiness($id, [
                'name'             => (string)($input['name'] ?? $business['name']),
                'owner_name'       => (string)($input['owner_name'] ?? $business['owner_name']),
                'owner_email'      => $ownerEmail,
                'phone'            => (string)($input['phone'] ?? $business['phone']),
                'plan'             => $plan,
                'status'           => $status,
                'trial_ends_at'    => $trial,
                'timezone'         => (string)($input['timezone'] ?? $business['timezone']),
                'currency'         => (string)($input['currency'] ?? $business['currency']),
                'slot_interval'    => (string)($input['slot_interval'] ?? $business['slot_interval']),
                'opening_time'     => (string)($input['opening_time'] ?? $business['opening_time']),
                'closing_time'     => (string)($input['closing_time'] ?? $business['closing_time']),
                'working_days'     => (string)($input['working_days'] ?? $business['working_days']),
                'min_notice_minutes' => (string)($input['min_notice_minutes'] ?? $business['min_notice_minutes']),
                'max_days_ahead'   => (string)($input['max_days_ahead'] ?? $business['max_days_ahead']),
                'google_calendar_id' => (string)($input['google_calendar_id'] ?? $business['google_calendar_id']),
            ]);
            if ($owner && $ownerEmail !== '' && $ownerEmail !== strtolower((string)$owner['email'])) {
                Db::affect('UPDATE users SET email = :email WHERE id = :id', [':email' => $ownerEmail, ':id' => (int)$owner['id']]);
            }
            if (array_key_exists('owner_name', $input) && trim((string)$input['owner_name']) !== '') {
                Db::affect(
                    "UPDATE users SET name = :name WHERE business_id = :bid AND role = 'owner'",
                    [':name' => trim((string)$input['owner_name']), ':bid' => $id]
                );
            }
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    public static function createBusiness(array $input): array
    {
        $result = Saas::register($input);
        $business = $result['business'] ?? null;
        if (!$business) {
            throw new RuntimeException('Bisnis gagal dibuat.');
        }
        $id = (int)$business['id'];
        $plan = (string)($input['plan'] ?? 'trial');
        if (!isset(Saas::PLANS[$plan])) {
            $plan = 'trial';
        }
        $status = (string)($input['status'] ?? 'active');
        if (!in_array($status, ['active', 'suspended'], true)) {
            $status = 'active';
        }
        $trial = self::normalizeDate((string)($input['trial_ends_at'] ?? ''), true);
        if ($trial === '' && $plan === 'trial') {
            $trial = date('Y-m-d H:i:s', strtotime('+' . Saas::trialDays() . ' days'));
        }
        Saas::updateBusiness($id, [
            'plan' => $plan,
            'status' => $status,
            'trial_ends_at' => $trial,
        ]);
        return ['business' => self::business($id), 'user' => $result['user'] ?? null];
    }

    public static function deleteBusiness(int $id): void
    {
        $business = self::business($id);
        if (!$business) {
            return;
        }
        if (Db::count('SELECT COUNT(*) FROM businesses') <= 1) {
            throw new RuntimeException('Bisnis terakhir tidak boleh dihapus.');
        }

        $media = Db::query('SELECT filename FROM media WHERE business_id = :id', [':id' => $id]);
        $pdo = Db::pdo();
        $pdo->beginTransaction();
        try {
            foreach (['blocks', 'pages', 'posts', 'media', 'settings', 'bookings', 'services', 'users', 'payments'] as $table) {
                Db::affect("DELETE FROM {$table} WHERE business_id = :id", [':id' => $id]);
            }
            Db::affect('UPDATE activity_logs SET business_id = NULL WHERE business_id = :id', [':id' => $id]);
            Db::affect('DELETE FROM businesses WHERE id = :id', [':id' => $id]);
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }

        foreach ($media as $item) {
            $path = APP_ROOT . '/public/uploads/' . ltrim((string)$item['filename'], '/');
            if (is_file($path)) {
                @unlink($path);
            }
        }
        self::removeDirectory(APP_ROOT . '/public/uploads/b' . $id);
        @unlink(APP_ROOT . '/storage/google/business-' . $id . '.json');
        if (Tenant::id() === $id) {
            Tenant::set(null);
        }
    }

    /* ===================== booking lintas bisnis ===================== */

    public static function bookings(array $filters = []): array
    {
        [$where, $params] = self::bookingFilter($filters);
        $limit = max(1, min(100, (int)($filters['limit'] ?? 20)));
        $offset = max(0, (int)($filters['offset'] ?? 0));
        return Db::query(
            "SELECT bk.*, b.name AS business_name, b.slug AS business_slug
             FROM bookings bk JOIN businesses b ON b.id = bk.business_id
             {$where}
             ORDER BY bk.date DESC, bk.time DESC, bk.id DESC
             LIMIT {$limit} OFFSET {$offset}",
            $params
        );
    }

    public static function countBookings(array $filters = []): int
    {
        [$where, $params] = self::bookingFilter($filters);
        return Db::count("SELECT COUNT(*) FROM bookings bk JOIN businesses b ON b.id = bk.business_id {$where}", $params);
    }

    private static function bookingFilter(array $filters): array
    {
        $where = [];
        $params = [];
        $q = trim((string)($filters['q'] ?? ''));
        if ($q !== '') {
            $where[] = '(bk.customer_name LIKE :q OR bk.customer_email LIKE :q OR bk.customer_phone LIKE :q OR bk.service_name LIKE :q OR b.name LIKE :q)';
            $params[':q'] = '%' . $q . '%';
        }
        $businessId = (int)($filters['business_id'] ?? 0);
        if ($businessId > 0) {
            $where[] = 'bk.business_id = :bid';
            $params[':bid'] = $businessId;
        }
        $status = trim((string)($filters['status'] ?? ''));
        if (in_array($status, ['confirmed', 'cancelled'], true)) {
            $where[] = 'bk.status = :status';
            $params[':status'] = $status;
        }
        $from = trim((string)($filters['from'] ?? ''));
        if ($from !== '') {
            $where[] = 'bk.date >= :from';
            $params[':from'] = $from;
        }
        $to = trim((string)($filters['to'] ?? ''));
        if ($to !== '') {
            $where[] = 'bk.date <= :to';
            $params[':to'] = $to;
        }
        return [$where ? 'WHERE ' . implode(' AND ', $where) : '', $params];
    }

    public static function booking(int $id): ?array
    {
        return Db::find(
            'SELECT bk.*, b.name AS business_name, b.slug AS business_slug
             FROM bookings bk JOIN businesses b ON b.id = bk.business_id
             WHERE bk.id = :id',
            [':id' => $id]
        );
    }

    public static function cancelBooking(int $id): void
    {
        $row = self::booking($id);
        if (!$row) {
            throw new RuntimeException('Booking tidak ditemukan.');
        }
        if ((string)$row['status'] === 'cancelled') {
            return;
        }
        $business = self::business((int)$row['business_id']);
        if (!$business) {
            throw new RuntimeException('Bisnis booking tidak ditemukan.');
        }
        $previous = Tenant::current();
        try {
            Tenant::set($business);
            Booking::cancel($id);
        } finally {
            Tenant::set($previous);
        }
    }

    /* ===================== pembayaran langganan ===================== */

    public static function payments(array $filters = []): array
    {
        [$where, $params] = self::paymentFilter($filters);
        $limit = max(1, min(100, (int)($filters['limit'] ?? 20)));
        $offset = max(0, (int)($filters['offset'] ?? 0));
        return Db::query(
            "SELECT p.*, b.name AS business_name, b.slug AS business_slug
             FROM payments p LEFT JOIN businesses b ON b.id = p.business_id
             {$where}
             ORDER BY COALESCE(NULLIF(p.paid_at, ''), p.created_at) DESC, p.id DESC
             LIMIT {$limit} OFFSET {$offset}",
            $params
        );
    }

    public static function countPayments(array $filters = []): int
    {
        [$where, $params] = self::paymentFilter($filters);
        return Db::count("SELECT COUNT(*) FROM payments p LEFT JOIN businesses b ON b.id = p.business_id {$where}", $params);
    }

    private static function paymentFilter(array $filters): array
    {
        $where = [];
        $params = [];
        $q = trim((string)($filters['q'] ?? ''));
        if ($q !== '') {
            $where[] = '(p.invoice_no LIKE :q OR p.notes LIKE :q OR b.name LIKE :q OR b.slug LIKE :q)';
            $params[':q'] = '%' . $q . '%';
        }
        $businessId = (int)($filters['business_id'] ?? 0);
        if ($businessId > 0) {
            $where[] = 'p.business_id = :bid';
            $params[':bid'] = $businessId;
        }
        $status = trim((string)($filters['status'] ?? ''));
        if (in_array($status, ['paid', 'pending', 'void'], true)) {
            $where[] = 'p.status = :status';
            $params[':status'] = $status;
        }
        $from = trim((string)($filters['from'] ?? ''));
        if ($from !== '') {
            $where[] = "substr(COALESCE(NULLIF(p.paid_at, ''), p.created_at), 1, 10) >= :from";
            $params[':from'] = $from;
        }
        $to = trim((string)($filters['to'] ?? ''));
        if ($to !== '') {
            $where[] = "substr(COALESCE(NULLIF(p.paid_at, ''), p.created_at), 1, 10) <= :to";
            $params[':to'] = $to;
        }
        return [$where ? 'WHERE ' . implode(' AND ', $where) : '', $params];
    }

    public static function payment(int $id): ?array
    {
        return Db::find(
            'SELECT p.*, b.name AS business_name, b.slug AS business_slug
             FROM payments p LEFT JOIN businesses b ON b.id = p.business_id
             WHERE p.id = :id',
            [':id' => $id]
        );
    }

    public static function nextInvoiceNo(): string
    {
        $prefix = 'INV-' . date('Ym') . '-';
        $row = Db::find(
            'SELECT invoice_no FROM payments WHERE invoice_no LIKE :prefix ORDER BY invoice_no DESC LIMIT 1',
            [':prefix' => $prefix . '%']
        );
        $next = $row ? ((int)substr((string)$row['invoice_no'], strlen($prefix)) + 1) : 1;
        return $prefix . str_pad((string)$next, 4, '0', STR_PAD_LEFT);
    }

    public static function savePayment(array $input, ?int $id = null): int
    {
        $businessId = (int)($input['business_id'] ?? 0);
        $business = self::business($businessId);
        if (!$business) {
            throw new RuntimeException('Bisnis pembayaran tidak valid.');
        }
        $plan = trim((string)($input['plan'] ?? ''));
        if ($plan !== '' && !isset(Saas::PLANS[$plan])) {
            throw new RuntimeException('Paket pembayaran tidak dikenal.');
        }
        $amount = (int)($input['amount'] ?? 0);
        if ($amount < 0) {
            throw new RuntimeException('Nominal tidak boleh negatif.');
        }
        $status = (string)($input['status'] ?? 'paid');
        if (!in_array($status, ['paid', 'pending', 'void'], true)) {
            throw new RuntimeException('Status pembayaran tidak valid.');
        }
        $invoice = trim((string)($input['invoice_no'] ?? ''));
        if ($invoice === '') {
            $invoice = self::nextInvoiceNo();
        }
        $dupe = Db::find(
            'SELECT id FROM payments WHERE invoice_no = :invoice AND id != :id',
            [':invoice' => $invoice, ':id' => $id ?? 0]
        );
        if ($dupe) {
            throw new RuntimeException('Nomor invoice sudah dipakai.');
        }
        $currency = trim((string)($input['currency'] ?? '')) ?: (string)$business['currency'];
        $periodStart = self::normalizeDate((string)($input['period_start'] ?? ''));
        $periodEnd = self::normalizeDate((string)($input['period_end'] ?? ''), true);
        $paidAt = self::normalizeDate((string)($input['paid_at'] ?? ''));
        if ($status === 'paid' && $paidAt === '') {
            $paidAt = date('Y-m-d H:i:s');
        }
        $params = [
            ':business_id' => $businessId,
            ':invoice_no' => $invoice,
            ':plan' => $plan,
            ':amount' => $amount,
            ':currency' => $currency,
            ':period_start' => $periodStart,
            ':period_end' => $periodEnd,
            ':status' => $status,
            ':method' => trim((string)($input['method'] ?? '')),
            ':notes' => trim((string)($input['notes'] ?? '')),
            ':paid_at' => $paidAt,
        ];
        if ($id !== null && $id > 0) {
            $params[':id'] = $id;
            Db::affect(
                'UPDATE payments SET business_id = :business_id, invoice_no = :invoice_no, plan = :plan,
                    amount = :amount, currency = :currency, period_start = :period_start, period_end = :period_end,
                    status = :status, method = :method, notes = :notes, paid_at = :paid_at
                 WHERE id = :id',
                $params
            );
            return $id;
        }
        return Db::execute(
            'INSERT INTO payments (business_id, invoice_no, plan, amount, currency, period_start, period_end, status, method, notes, paid_at)
             VALUES (:business_id, :invoice_no, :plan, :amount, :currency, :period_start, :period_end, :status, :method, :notes, :paid_at)',
            $params
        );
    }

    public static function deletePayment(int $id): void
    {
        Db::affect('DELETE FROM payments WHERE id = :id', [':id' => $id]);
    }

    /* ===================== log aktivitas ===================== */

    public static function activities(array $filters = []): array
    {
        [$where, $params] = self::activityFilter($filters);
        $limit = max(1, min(100, (int)($filters['limit'] ?? 30)));
        $offset = max(0, (int)($filters['offset'] ?? 0));
        return Db::query(
            "SELECT a.*, b.name AS business_name
             FROM activity_logs a LEFT JOIN businesses b ON b.id = a.business_id
             {$where}
             ORDER BY a.created_at DESC, a.id DESC
             LIMIT {$limit} OFFSET {$offset}",
            $params
        );
    }

    public static function countActivities(array $filters = []): int
    {
        [$where, $params] = self::activityFilter($filters);
        return Db::count("SELECT COUNT(*) FROM activity_logs a LEFT JOIN businesses b ON b.id = a.business_id {$where}", $params);
    }

    private static function activityFilter(array $filters): array
    {
        $where = [];
        $params = [];
        $q = trim((string)($filters['q'] ?? ''));
        if ($q !== '') {
            $where[] = '(a.description LIKE :q OR a.actor_name LIKE :q OR b.name LIKE :q)';
            $params[':q'] = '%' . $q . '%';
        }
        $actorType = trim((string)($filters['actor_type'] ?? ''));
        if (in_array($actorType, ['master', 'business', 'system'], true)) {
            $where[] = 'a.actor_type = :actor_type';
            $params[':actor_type'] = $actorType;
        }
        $action = trim((string)($filters['action'] ?? ''));
        if ($action !== '') {
            $where[] = 'a.action = :action';
            $params[':action'] = $action;
        }
        $businessId = (int)($filters['business_id'] ?? 0);
        if ($businessId > 0) {
            $where[] = 'a.business_id = :bid';
            $params[':bid'] = $businessId;
        }
        return [$where ? 'WHERE ' . implode(' AND ', $where) : '', $params];
    }

    public static function activityActions(): array
    {
        return array_map(
            static fn(array $row): string => (string)$row['action'],
            Db::query('SELECT DISTINCT action FROM activity_logs ORDER BY action ASC')
        );
    }

    /* ===================== pengaturan platform ===================== */

    public static function settingDefaults(): array
    {
        return [
            'saas_name' => (string)env('SAAS_NAME', 'BookingSaaS'),
            'saas_tagline' => (string)env('SAAS_TAGLINE', 'Satu platform untuk semua jadwal bisnis Anda.'),
            'support_email' => (string)env('SAAS_SUPPORT_EMAIL', 'halo@example.com'),
            'trial_days' => (string)max(1, (int)env('SAAS_TRIAL_DAYS', 14)),
            'registration_enabled' => '1',
        ];
    }

    public static function settings(): array
    {
        $out = self::settingDefaults();
        foreach (Db::query("SELECT key, value FROM app_meta WHERE key LIKE 'platform.%'") as $row) {
            $key = substr((string)$row['key'], strlen('platform.'));
            if (array_key_exists($key, $out)) {
                $out[$key] = (string)$row['value'];
            }
        }
        return $out;
    }

    public static function setting(string $key, mixed $default = null): string
    {
        $defaults = self::settingDefaults();
        $fallback = $default ?? ($defaults[$key] ?? '');
        $row = Db::find("SELECT value FROM app_meta WHERE key = :key", [':key' => 'platform.' . $key]);
        return $row ? (string)$row['value'] : (string)$fallback;
    }

    public static function registrationEnabled(): bool
    {
        return self::setting('registration_enabled', '1') === '1';
    }

    public static function saveSettings(array $input): void
    {
        $defaults = self::settingDefaults();
        foreach (array_keys($defaults) as $key) {
            if ($key === 'registration_enabled') {
                $value = !empty($input['registration_enabled']) ? '1' : '0';
            } elseif (array_key_exists($key, $input)) {
                $value = trim((string)$input[$key]);
            } else {
                continue;
            }
            if ($key === 'trial_days') {
                $value = (string)max(1, min(365, (int)$value));
            }
            if ($key === 'support_email' && $value !== '' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException('Email dukungan tidak valid.');
            }
            if ($key === 'saas_name' && $value === '') {
                throw new RuntimeException('Nama SaaS wajib diisi.');
            }
            Db::execute(
                "INSERT INTO app_meta (key, value) VALUES (:key, :value)
                 ON CONFLICT(key) DO UPDATE SET value = excluded.value",
                [':key' => 'platform.' . $key, ':value' => $value]
            );
        }
    }

    /* ===================== pengguna ===================== */

    public static function users(array $filters = []): array
    {
        [$where, $params] = self::userFilter($filters);
        $limit = max(1, min(100, (int)($filters['limit'] ?? 20)));
        $offset = max(0, (int)($filters['offset'] ?? 0));
        $sql = "SELECT u.*, b.name AS business_name, b.slug AS business_slug
                FROM users u
                LEFT JOIN businesses b ON b.id = u.business_id
                {$where}
                ORDER BY u.id DESC
                LIMIT {$limit} OFFSET {$offset}";
        return Db::query($sql, $params);
    }

    public static function countUsers(array $filters = []): int
    {
        [$where, $params] = self::userFilter($filters);
        return Db::count("SELECT COUNT(*) FROM users u LEFT JOIN businesses b ON b.id = u.business_id {$where}", $params);
    }

    private static function userFilter(array $filters): array
    {
        $where = [];
        $params = [];
        $q = trim((string)($filters['q'] ?? ''));
        if ($q !== '') {
            $where[] = '(u.name LIKE :q OR u.email LIKE :q OR b.name LIKE :q)';
            $params[':q'] = '%' . $q . '%';
        }
        $businessId = (int)($filters['business_id'] ?? 0);
        if ($businessId > 0) {
            $where[] = 'u.business_id = :bid';
            $params[':bid'] = $businessId;
        }
        $role = trim((string)($filters['role'] ?? ''));
        if ($role !== '' && in_array($role, ['owner', 'staff'], true)) {
            $where[] = 'u.role = :role';
            $params[':role'] = $role;
        }
        $status = (string)($filters['status'] ?? '');
        if ($status === 'active') {
            $where[] = 'u.is_active = 1';
        } elseif ($status === 'inactive') {
            $where[] = 'u.is_active = 0';
        }
        return [$where ? 'WHERE ' . implode(' AND ', $where) : '', $params];
    }

    public static function user(int $id): ?array
    {
        return Db::find(
            'SELECT u.*, b.name AS business_name, b.slug AS business_slug
             FROM users u LEFT JOIN businesses b ON b.id = u.business_id
             WHERE u.id = :id',
            [':id' => $id]
        );
    }

    public static function updateUser(int $id, array $input): void
    {
        $user = self::user($id);
        if (!$user) {
            throw new RuntimeException('Pengguna tidak ditemukan.');
        }
        $name = array_key_exists('name', $input) ? trim((string)$input['name']) : (string)$user['name'];
        $email = array_key_exists('email', $input) ? strtolower(trim((string)$input['email'])) : strtolower((string)$user['email']);
        if (mb_strlen($name) < 2) {
            throw new RuntimeException('Nama pengguna minimal 2 karakter.');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Email pengguna tidak valid.');
        }
        $dupe = Db::find('SELECT id FROM users WHERE email = :email AND id != :id', [':email' => $email, ':id' => $id]);
        if ($dupe) {
            throw new RuntimeException('Email sudah dipakai pengguna lain.');
        }
        $isActive = array_key_exists('is_active', $input) ? (!empty($input['is_active']) ? 1 : 0) : (int)$user['is_active'];
        $role = array_key_exists('role', $input) && in_array($input['role'], ['owner', 'staff'], true)
            ? (string)$input['role']
            : (string)$user['role'];
        $businessId = array_key_exists('business_id', $input) ? (int)$input['business_id'] : (int)$user['business_id'];
        if ($businessId <= 0 || !self::business($businessId)) {
            throw new RuntimeException('Bisnis pengguna tidak valid.');
        }
        if ((string)$user['role'] === 'owner' && $role !== 'owner'
            && (int)$user['is_active'] === 1 && $isActive === 1) {
            $owners = Db::count("SELECT COUNT(*) FROM users WHERE business_id = :bid AND role = 'owner' AND is_active = 1", [':bid' => (int)$user['business_id']]);
            if ($owners <= 1) {
                throw new RuntimeException('Tidak bisa mengubah peran satu-satunya pemilik bisnis.');
            }
        }
        if ($isActive === 0 && (int)$user['is_active'] === 1) {
            $owners = Db::count("SELECT COUNT(*) FROM users WHERE business_id = :bid AND role = 'owner' AND is_active = 1", [':bid' => (int)$user['business_id']]);
            if ((string)$user['role'] === 'owner' && $owners <= 1) {
                throw new RuntimeException('Tidak bisa menonaktifkan satu-satunya pemilik bisnis.');
            }
        }

        $params = [
            ':id' => $id,
            ':name' => $name,
            ':email' => $email,
            ':role' => $role,
            ':active' => $isActive,
            ':bid' => $businessId,
        ];
        $sql = 'UPDATE users SET name = :name, email = :email, role = :role, is_active = :active, business_id = :bid';
        $password = (string)($input['password'] ?? '');
        if ($password !== '') {
            if (strlen($password) < 8) {
                throw new RuntimeException('Password minimal 8 karakter.');
            }
            $sql .= ', password_hash = :hash';
            $params[':hash'] = password_hash($password, PASSWORD_DEFAULT);
        }
        $sql .= ' WHERE id = :id';
        Db::affect($sql, $params);
    }

    public static function deleteUser(int $id): void
    {
        $user = self::user($id);
        if (!$user) {
            return;
        }
        if ((string)$user['role'] === 'owner') {
            $owners = Db::count("SELECT COUNT(*) FROM users WHERE business_id = :bid AND role = 'owner'", [':bid' => (int)$user['business_id']]);
            if ($owners <= 1) {
                throw new RuntimeException('Pemilik terakhir tidak boleh dihapus. Hapus bisnisnya jika ingin menutup semuanya.');
            }
        }
        Db::affect('DELETE FROM users WHERE id = :id', [':id' => $id]);
    }

    public static function ownerOf(int $businessId): ?array
    {
        return Db::find(
            "SELECT * FROM users WHERE business_id = :bid AND role = 'owner' AND is_active = 1 ORDER BY id ASC LIMIT 1",
            [':bid' => $businessId]
        );
    }

    /* ===================== util ===================== */

    public static function normalizeDate(string $value, bool $endOfDay = false): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }
        $value = str_replace('T', ' ', $value);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            $value .= $endOfDay ? ' 23:59:59' : ' 00:00:00';
        } elseif (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $value)) {
            $value .= ':00';
        }
        $ts = strtotime($value);
        return $ts === false ? '' : date('Y-m-d H:i:s', $ts);
    }

    public static function removeDirectory(string $dir): void
    {
        if ($dir === '' || !is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir . '/' . $entry;
            if (is_dir($path)) {
                self::removeDirectory($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }
}
