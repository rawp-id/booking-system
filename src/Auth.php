<?php
/**
 * src/Auth.php — autentikasi pemilik/admin bisnis (sesi PHP).
 * Login memakai email atau nama pengguna dari tabel users.
 */
declare(strict_types=1);

namespace App;

class Auth
{
    public static function user(): string
    {
        $user = self::currentUser();
        return (string)($user['name'] ?? '');
    }

    public static function currentUser(): ?array
    {
        $id = (int)($_SESSION['user_id'] ?? 0);
        if ($id <= 0) {
            return null;
        }
        return Db::find('SELECT * FROM users WHERE id = :id AND is_active = 1', [':id' => $id]);
    }

    public static function isLoggedIn(): bool
    {
        return self::currentUser() !== null;
    }

    public static function requireLogin(): void
    {
        if (!self::isLoggedIn()) {
            $script = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? '/admin/login.php'));
            $dir = rtrim(str_replace('\\', '/', dirname($script)), '/');
            header('Location: ' . ($dir === '' ? '' : $dir) . '/login.php');
            exit;
        }
    }

    public static function login(string $identifier, string $password): bool
    {
        $identifier = trim($identifier);
        if ($identifier === '' || $password === '') {
            return false;
        }
        $user = Db::find(
            'SELECT * FROM users WHERE email = :identifier AND is_active = 1 LIMIT 1',
            [':identifier' => $identifier]
        );
        if (!$user) {
            // Nama pengguna tidak unik antar bisnis; hanya pakai bila tepat satu.
            $matches = Db::query(
                'SELECT * FROM users WHERE name = :identifier AND is_active = 1 LIMIT 2',
                [':identifier' => $identifier]
            );
            if (count($matches) === 1) {
                $user = $matches[0];
            }
        }
        if (!$user || !password_verify($password, (string)$user['password_hash'])) {
            return false;
        }
        self::loginUser($user);
        return true;
    }

    public static function loginUser(array $user): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int)$user['id'];
        $_SESSION['admin_logged_in'] = true;
        $_SESSION['admin_user'] = (string)$user['name'];
        $_SESSION['admin_login_at'] = time();
        Db::affect('UPDATE users SET last_login_at = :now WHERE id = :id', [
            ':now' => date('Y-m-d H:i:s'),
            ':id' => (int)$user['id'],
        ]);
    }

    public static function logout(): void
    {
        $_SESSION = [];
        if (isset($_COOKIE[session_name()])) {
            setcookie(session_name(), '', time() - 3600, '/');
        }
        session_destroy();
    }
}
