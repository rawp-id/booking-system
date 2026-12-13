<?php
/**
 * src/Mailer.php — pengiriman email konfirmasi booking sederhana.
 *
 * Nonaktif secara default. Aktifkan dengan MAIL_ENABLED=1 dan pastikan
 * transport email server (sendmail/SMTP relay) sudah dikonfigurasi.
 * Jika Google Calendar terhubung, undangan kalender + link Meet sudah
 * dikirim otomatis oleh Google, jadi email ini bersifat opsional.
 */
declare(strict_types=1);

namespace App;

use DateTimeImmutable;
use DateTimeZone;

class Mailer
{
    public static function enabled(): bool
    {
        return in_array(strtolower((string)env('MAIL_ENABLED', '0')), ['1', 'true', 'yes', 'on'], true);
    }

    /**
     * Kirim ringkasan booking (termasuk link Google Meet bila ada).
     */
    public static function sendBookingConfirmation(array $booking, array $context = []): bool
    {
        if (!self::enabled()) {
            return false;
        }

        $to = trim((string)($booking['customer_email'] ?? ''));
        if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        $business = trim((string)($context['business_name'] ?? Tenant::name()));
        $fromEmail = trim((string)env('MAIL_FROM', 'no-reply@example.com'));
        $fromName = trim((string)env('MAIL_FROM_NAME', $business));
        $service = (string)($booking['service_name'] ?? '');
        $bookingServiceName = trim((string)($booking['booking_service_name'] ?? ''));
        if ($bookingServiceName !== '' && $bookingServiceName !== $service) {
            $service .= ' — ' . $bookingServiceName;
        }
        $date = (string)($booking['date'] ?? '');
        $time = (string)($booking['time'] ?? '');
        $duration = (int)($booking['duration'] ?? 0);
        $mode = (string)($booking['meeting_mode'] ?? '');
        $meet = trim((string)($booking['meet_link'] ?? ''));
        $location = trim((string)($context['meeting_location'] ?? ''));

        $tzName = Tenant::timezone();
        $tzLabel = ['Asia/Jakarta' => 'WIB', 'Asia/Makassar' => 'WITA', 'Asia/Jayapura' => 'WIT'][$tzName] ?? $tzName;
        $dateLabel = $date;
        try {
            $dateLabel = (new DateTimeImmutable($date, new DateTimeZone($tzName)))->format('d M Y');
        } catch (\Throwable $e) {
            // biarkan format asli
        }

        $modeLabel = $mode === 'online' ? 'Online (Google Meet)' : 'Tatap muka';
        $lines = [
            'Halo ' . (string)($booking['customer_name'] ?? '') . ',',
            '',
            'Booking Anda di ' . $business . ' sudah dikonfirmasi.',
            '',
            'Layanan  : ' . $service,
            'Tanggal  : ' . $dateLabel,
            'Waktu    : ' . $time . ' ' . $tzLabel,
            'Durasi   : ' . $duration . ' menit',
            'Mode     : ' . $modeLabel,
        ];
        if ($mode === 'offline' && $location !== '') {
            $lines[] = 'Lokasi   : ' . $location;
        }
        if ($meet !== '') {
            $lines[] = '';
            $lines[] = 'Link Google Meet:';
            $lines[] = $meet;
        }
        $lines[] = '';
        $lines[] = 'Jika perlu perubahan, balas email ini.';
        $lines[] = '';
        $lines[] = $business;

        $subject = 'Konfirmasi booking — ' . $service . ' — ' . $dateLabel . ' ' . $time;
        $body = implode("\r\n", $lines);

        $headers = [
            'From: ' . self::encodeName($fromName) . ' <' . $fromEmail . '>',
            'Reply-To: ' . $fromEmail,
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: 8bit',
        ];

        try {
            return @mail($to, self::encodeSubject($subject), $body, implode("\r\n", $headers));
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Kirim ringkasan submission form builder ke email notifikasi form.
     */
    public static function sendFormNotification(array $form, array $data, string $pageUrl = ''): bool
    {
        if (!self::enabled()) {
            return false;
        }
        $to = trim((string)($form['notify_email'] ?? ''));
        if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        $business = trim((string)Tenant::name());
        $fromEmail = trim((string)env('MAIL_FROM', 'no-reply@example.com'));
        $fromName = trim((string)env('MAIL_FROM_NAME', $business));
        $formName = trim((string)($form['name'] ?? 'Formulir'));

        $replyTo = '';
        foreach ($data as $item) {
            if (($item['type'] ?? '') === 'email') {
                $candidate = trim((string)($item['value'] ?? ''));
                if (filter_var($candidate, FILTER_VALIDATE_EMAIL)) {
                    $replyTo = $candidate;
                    break;
                }
            }
        }

        $lines = [
            'Submission baru dari ' . $business . '.',
            '',
            'Formulir : ' . $formName,
        ];
        if ($pageUrl !== '') {
            $lines[] = 'Halaman  : ' . $pageUrl;
        }
        $lines[] = 'Waktu    : ' . date('d M Y H:i');
        $lines[] = '';
        foreach ($data as $item) {
            $label = trim((string)($item['label'] ?? ''));
            $value = trim((string)($item['value'] ?? ''));
            if ($label !== '' && $value !== '') {
                $lines[] = $label . ':' . "\r\n" . $value . "\r\n";
            }
        }
        $lines[] = 'Lihat semua submission di panel admin.';

        $subject = 'Formulir baru — ' . $formName . ' — ' . $business;
        $body = implode("\r\n", $lines);
        $headers = [
            'From: ' . self::encodeName($fromName) . ' <' . $fromEmail . '>',
            'Reply-To: ' . ($replyTo !== '' ? $replyTo : $fromEmail),
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: 8bit',
        ];

        try {
            return @mail($to, self::encodeSubject($subject), $body, implode("\r\n", $headers));
        } catch (\Throwable $e) {
            return false;
        }
    }

    private static function encodeSubject(string $subject): string
    {
        return '=?UTF-8?B?' . base64_encode($subject) . '?=';
    }

    private static function encodeName(string $name): string
    {
        return '=?UTF-8?B?' . base64_encode($name) . '?=';
    }
}
