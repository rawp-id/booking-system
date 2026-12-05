<?php
/**
 * src/GoogleClient.php — OAuth login pelanggan dengan Google.
 *
 * Memakai satu redirect URI universal (/oauth/google) untuk semua bisnis.
 * Konteks bisnis & pilihan booking dibawa di parameter state yang ditandatangani,
 * jadi callback tidak bergantung pada cookie session di iframe.
 */
declare(strict_types=1);

namespace App;

use RuntimeException;

class GoogleClient
{
    private const STATE_TTL = 1800; // 30 menit

    public static function secret(): string
    {
        $secret = (string)env('APP_KEY', '');
        if ($secret === '') {
            $secret = hash('sha256', APP_ROOT . '|' . (string)env('DB_PATH', 'database/bookings.sqlite'));
        }
        return $secret;
    }

    /**
     * Redirect URI universal. Daftarkan URL ini sekali di Google Cloud Console
     * untuk semua bisnis.
     */
    public static function redirectUri(): string
    {
        $uri = trim((string)env('GOOGLE_CLIENT_REDIRECT_URI', ''));
        if ($uri !== '') {
            return $uri;
        }
        $appUrl = rtrim((string)env('APP_URL', ''), '/');
        if ($appUrl === '') {
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $host = (string)($_SERVER['HTTP_HOST'] ?? '127.0.0.1:8080');
            $appUrl = $scheme . '://' . $host;
        }
        return $appUrl . '/oauth/google';
    }

    public static function encodeState(array $context): string
    {
        $context['ts'] = time();
        $json = json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
        $payload = self::base64UrlEncode($json);
        $sig = self::base64UrlEncode(hash_hmac('sha256', $payload, self::secret(), true));
        return $payload . '.' . $sig;
    }

    public static function decodeState(string $state): ?array
    {
        $parts = explode('.', $state);
        if (count($parts) !== 2) {
            return null;
        }
        [$payload, $sig] = $parts;
        $expected = self::base64UrlEncode(hash_hmac('sha256', $payload, self::secret(), true));
        if (!hash_equals($expected, $sig)) {
            return null;
        }
        $data = json_decode(self::base64UrlDecode($payload), true);
        if (!is_array($data)) {
            return null;
        }
        $ts = (int)($data['ts'] ?? 0);
        if ($ts <= 0 || time() - $ts > self::STATE_TTL) {
            return null;
        }
        unset($data['ts']);
        return $data;
    }

    public static function exchangeCode(string $code): array
    {
        $clientId = (string)env('GOOGLE_CLIENT_ID', '');
        $clientSecret = (string)env('GOOGLE_CLIENT_SECRET', '');
        if ($clientId === '' || $clientSecret === '') {
            throw new RuntimeException('Google OAuth belum dikonfigurasi di .env.');
        }

        $r = httpRequest('POST', 'https://oauth2.googleapis.com/token', [
            'Content-Type: application/x-www-form-urlencoded',
        ], http_build_query([
            'code' => $code,
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
            'redirect_uri' => self::redirectUri(),
            'grant_type' => 'authorization_code',
        ]));

        $token = json_decode($r['body'], true) ?: [];
        if ($r['status'] !== 200 || empty($token['access_token'])) {
            throw new RuntimeException('Gagal masuk dengan Google: ' . ($token['error_description'] ?? $token['error'] ?? 'Respon tidak valid'));
        }
        return $token;
    }

    public static function userInfo(string $accessToken): array
    {
        $res = httpRequest('GET', 'https://www.googleapis.com/oauth2/v3/userinfo', [
            'Authorization: Bearer ' . $accessToken,
        ]);
        $data = json_decode($res['body'], true) ?: [];
        if ($res['status'] !== 200 || empty($data['email'])) {
            throw new RuntimeException('Gagal mengambil profil akun Google.');
        }
        return $data;
    }

    private static function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private static function base64UrlDecode(string $value): string
    {
        $pad = strlen($value) % 4;
        if ($pad > 0) {
            $value .= str_repeat('=', 4 - $pad);
        }
        return (string)base64_decode(strtr($value, '-_', '+/'), true);
    }
}
