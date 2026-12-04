<?php
declare(strict_types=1);
require __DIR__ . '/../config/env.php';
require __DIR__ . '/../src/Db.php';
require __DIR__ . '/../src/Activity.php';
require __DIR__ . '/../src/Auth.php';
use App\{Activity, Auth};
session_start();

// Jika admin tenant ini dibuka lewat impersonasi master, jangan hancurkan
// sesi master — cukup lepaskan sesi pemilik dan kembali ke panel master.
if (!empty($_SESSION['platform_impersonator'])) {
    $businessId = (int)($_SESSION['platform_impersonator_business'] ?? 0);
    unset(
        $_SESSION['user_id'],
        $_SESSION['admin_logged_in'],
        $_SESSION['admin_user'],
        $_SESSION['admin_login_at'],
        $_SESSION['platform_impersonator'],
        $_SESSION['platform_impersonator_business']
    );
    header('Location: ' . ($businessId > 0 ? '/master/business-edit.php?id=' . $businessId : '/master/businesses.php'));
    exit;
}

$user = Auth::currentUser();
if ($user) {
    Activity::log('business.logout', 'Keluar dari dashboard bisnis', [
        'business_id' => (int)$user['business_id'],
        'target_type' => 'user',
        'target_id' => (int)$user['id'],
    ]);
}

Auth::logout();
header('Location: login.php');
exit;
