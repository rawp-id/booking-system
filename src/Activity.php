<?php
/**
 * src/Activity.php — pencatatan aktivitas platform (master & bisnis).
 *
 * Tabel dibuat otomatis oleh Saas::install(); ensure() di sini menjaga
 * kelas tetap aman bila dipanggil lebih dulu.
 */
declare(strict_types=1);

namespace App;

class Activity
{
    private static bool $ready = false;

    public const LABELS = [
        'master.login'        => 'Master masuk',
        'master.logout'       => 'Master keluar',
        'business.login'      => 'Pemilik masuk',
        'business.logout'     => 'Pemilik keluar',
        'master.impersonate'  => 'Masuk sebagai pemilik',
        'master.stop'         => 'Kembali ke master',
        'business.signup'     => 'Pendaftaran bisnis',
        'business.create'     => 'Bisnis dibuat master',
        'business.update'     => 'Bisnis diperbarui',
        'business.delete'     => 'Bisnis dihapus',
        'business.password'   => 'Password pemilik direset',
        'user.update'         => 'Pengguna diperbarui',
        'user.delete'         => 'Pengguna dihapus',
        'admin.create'        => 'Admin platform ditambah',
        'admin.update'        => 'Admin platform diperbarui',
        'admin.delete'        => 'Admin platform dihapus',
        'booking.cancel'      => 'Booking dibatalkan',
        'booking.status'      => 'Status booking diubah',
        'booking.schedule'    => 'Jadwal booking diatur',
        'booking.meet'        => 'Link Google Meet dibuat',
        'payment.create'      => 'Pembayaran dicatat',
        'payment.update'      => 'Pembayaran diperbarui',
        'payment.delete'      => 'Pembayaran dihapus',
        'settings.update'     => 'Pengaturan platform diperbarui',
    ];

    public static function ensure(): void
    {
        if (self::$ready) {
            return;
        }
        $pdo = Db::pdo();
        $pdo->exec('CREATE TABLE IF NOT EXISTS activity_logs (
            id          INTEGER PRIMARY KEY AUTOINCREMENT,
            business_id INTEGER,
            actor_type  TEXT NOT NULL DEFAULT \'system\',
            actor_id    INTEGER NOT NULL DEFAULT 0,
            actor_name  TEXT NOT NULL DEFAULT \'\',
            action      TEXT NOT NULL,
            target_type TEXT NOT NULL DEFAULT \'\',
            target_id   INTEGER NOT NULL DEFAULT 0,
            description TEXT NOT NULL DEFAULT \'\',
            ip          TEXT NOT NULL DEFAULT \'\',
            created_at  TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_activity_created ON activity_logs(created_at)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_activity_business ON activity_logs(business_id)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_activity_action ON activity_logs(action)');
        self::$ready = true;
    }

    public static function log(string $action, string $description = '', array $options = []): void
    {
        try {
            self::ensure();
            $actorType = (string)($options['actor_type'] ?? self::actorType());
            $actorId = (int)($options['actor_id'] ?? self::actorId($actorType));
            $actorName = (string)($options['actor_name'] ?? self::actorName($actorType));
            Db::execute(
                'INSERT INTO activity_logs (business_id, actor_type, actor_id, actor_name, action, target_type, target_id, description, ip)
                 VALUES (:bid, :atype, :aid, :aname, :action, :ttype, :tid, :desc, :ip)',
                [
                    ':bid' => isset($options['business_id']) ? (int)$options['business_id'] : null,
                    ':atype' => $actorType,
                    ':aid' => $actorId,
                    ':aname' => $actorName,
                    ':action' => $action,
                    ':ttype' => (string)($options['target_type'] ?? ''),
                    ':tid' => (int)($options['target_id'] ?? 0),
                    ':desc' => $description,
                    ':ip' => (string)($_SERVER['REMOTE_ADDR'] ?? ''),
                ]
            );
        } catch (\Throwable $e) {
            // Logging tidak boleh menggagalkan aksi utama.
        }
    }

    public static function label(string $action): string
    {
        return self::LABELS[$action] ?? $action;
    }

    private static function actorType(): string
    {
        if (!empty($_SESSION['platform_admin_id'])) {
            return 'master';
        }
        if (!empty($_SESSION['user_id'])) {
            return 'business';
        }
        return 'system';
    }

    private static function actorId(string $type): int
    {
        return match ($type) {
            'master' => (int)($_SESSION['platform_admin_id'] ?? 0),
            'business' => (int)($_SESSION['user_id'] ?? 0),
            default => 0,
        };
    }

    private static function actorName(string $type): string
    {
        return match ($type) {
            'master' => (string)($_SESSION['platform_admin_name'] ?? 'Master'),
            'business' => (string)($_SESSION['admin_user'] ?? 'Pengguna bisnis'),
            default => 'Sistem',
        };
    }
}
