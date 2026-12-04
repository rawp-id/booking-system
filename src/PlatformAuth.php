<?php
/**
 * src/PlatformAuth.php — autentikasi admin platform (master).
 *
 * Admin platform berbeda dari pemilik bisnis: ia tidak terikat pada satu
 * business_id dan dapat mengelola seluruh bisnis di instalasi ini.
 */
declare(strict_types=1);

namespace App;

use RuntimeException;

class PlatformAuth
{
    private const SESSION_KEY = 'platform_admin_id';

    public static function current(): ?array
    {
        $id = (int)($_SESSION[self::SESSION_KEY] ?? 0);
        if ($id <= 0) {
            return null;
        }
        return Db::find('SELECT * FROM platform_admins WHERE id = :id AND is_active = 1', [':id' => $id]);
    }

    public static function isLoggedIn(): bool
    {
        return self::current() !== null;
    }

    public static function requireLogin(): void
    {
        if (!self::isLoggedIn()) {
            header('Location: login.php');
            exit;
        }
    }

    public static function login(string $identifier, string $password): bool
    {
        $identifier = trim($identifier);
        if ($identifier === '' || $password === '') {
            return false;
        }
        $admin = Db::find(
            'SELECT * FROM platform_admins WHERE email = :identifier AND is_active = 1 LIMIT 1',
            [':identifier' => strtolower($identifier)]
        );
        if (!$admin) {
            $matches = Db::query(
                'SELECT * FROM platform_admins WHERE name = :identifier AND is_active = 1 LIMIT 2',
                [':identifier' => $identifier]
            );
            if (count($matches) === 1) {
                $admin = $matches[0];
            }
        }
        if (!$admin || !password_verify($password, (string)$admin['password_hash'])) {
            return false;
        }
        self::loginAdmin($admin);
        return true;
    }

    public static function loginAdmin(array $admin): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
        session_regenerate_id(true);
        $_SESSION[self::SESSION_KEY] = (int)$admin['id'];
        $_SESSION['platform_admin_name'] = (string)$admin['name'];
        Db::affect('UPDATE platform_admins SET last_login_at = :now WHERE id = :id', [
            ':now' => date('Y-m-d H:i:s'),
            ':id' => (int)$admin['id'],
        ]);
        Activity::log('master.login', 'Masuk panel master', [
            'actor_type' => 'master',
            'actor_id' => (int)$admin['id'],
            'actor_name' => (string)$admin['name'],
        ]);
    }

    public static function logout(): void
    {
        Activity::log('master.logout', 'Keluar dari panel master');
        unset($_SESSION[self::SESSION_KEY], $_SESSION['platform_admin_name']);
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }

    public static function all(): array
    {
        return Db::query('SELECT * FROM platform_admins ORDER BY id ASC');
    }

    public static function find(int $id): ?array
    {
        return Db::find('SELECT * FROM platform_admins WHERE id = :id', [':id' => $id]);
    }

    public static function count(): int
    {
        return Db::count('SELECT COUNT(*) FROM platform_admins');
    }

    public static function add(string $name, string $email, string $password, string $role = 'superadmin'): int
    {
        $name = trim($name);
        $email = strtolower(trim($email));
        if (mb_strlen($name) < 2) {
            throw new RuntimeException('Nama admin minimal 2 karakter.');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Email admin tidak valid.');
        }
        if (strlen($password) < 8) {
            throw new RuntimeException('Password minimal 8 karakter.');
        }
        if (Db::find('SELECT id FROM platform_admins WHERE email = :email', [':email' => $email])) {
            throw new RuntimeException('Email admin sudah terdaftar.');
        }
        return Db::execute(
            'INSERT INTO platform_admins (name, email, password_hash, role) VALUES (:name, :email, :hash, :role)',
            [
                ':name' => $name,
                ':email' => $email,
                ':hash' => password_hash($password, PASSWORD_DEFAULT),
                ':role' => in_array($role, ['superadmin', 'support'], true) ? $role : 'superadmin',
            ]
        );
    }

    public static function update(int $id, array $input): void
    {
        $admin = self::find($id);
        if (!$admin) {
            throw new RuntimeException('Admin platform tidak ditemukan.');
        }
        $name = array_key_exists('name', $input) ? trim((string)$input['name']) : (string)$admin['name'];
        $email = array_key_exists('email', $input) ? strtolower(trim((string)$input['email'])) : (string)$admin['email'];
        if (mb_strlen($name) < 2) {
            throw new RuntimeException('Nama admin minimal 2 karakter.');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Email admin tidak valid.');
        }
        $dupe = Db::find('SELECT id FROM platform_admins WHERE email = :email AND id != :id', [':email' => $email, ':id' => $id]);
        if ($dupe) {
            throw new RuntimeException('Email admin sudah dipakai akun lain.');
        }
        $isActive = array_key_exists('is_active', $input) ? (!empty($input['is_active']) ? 1 : 0) : (int)$admin['is_active'];
        if ($isActive === 0 && (int)$admin['id'] === (int)($_SESSION[self::SESSION_KEY] ?? 0)) {
            throw new RuntimeException('Tidak bisa menonaktifkan akun yang sedang dipakai.');
        }
        if ($isActive === 0 && (int)$admin['is_active'] === 1
            && Db::count('SELECT COUNT(*) FROM platform_admins WHERE is_active = 1') <= 1) {
            throw new RuntimeException('Minimal harus ada satu admin platform aktif.');
        }
        $role = array_key_exists('role', $input) && in_array($input['role'], ['superadmin', 'support'], true)
            ? (string)$input['role']
            : (string)$admin['role'];
        $params = [
            ':id' => $id,
            ':name' => $name,
            ':email' => $email,
            ':role' => $role,
            ':active' => $isActive,
        ];
        $sql = 'UPDATE platform_admins SET name = :name, email = :email, role = :role, is_active = :active';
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

    public static function delete(int $id): void
    {
        $admin = self::find($id);
        if (!$admin) {
            return;
        }
        if ($id === (int)($_SESSION[self::SESSION_KEY] ?? 0)) {
            throw new RuntimeException('Tidak bisa menghapus akun yang sedang dipakai.');
        }
        if (self::count() <= 1) {
            throw new RuntimeException('Minimal harus ada satu admin platform.');
        }
        Db::affect('DELETE FROM platform_admins WHERE id = :id', [':id' => $id]);
    }
}
