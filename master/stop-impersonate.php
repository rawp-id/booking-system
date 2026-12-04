<?php
/**
 * master/stop-impersonate.php — kembali dari sesi "masuk sebagai pemilik".
 */
declare(strict_types=1);

require_once __DIR__ . '/_init.php';

use App\Activity;
use App\PlatformAuth;

if (!PlatformAuth::isLoggedIn()) {
    header('Location: login.php');
    exit;
}

$businessId = (int)($_SESSION['platform_impersonator_business'] ?? 0);
Activity::log('master.stop', 'Kembali ke panel master', [
    'business_id' => $businessId > 0 ? $businessId : null,
]);
unset(
    $_SESSION['user_id'],
    $_SESSION['admin_logged_in'],
    $_SESSION['admin_user'],
    $_SESSION['admin_login_at'],
    $_SESSION['platform_impersonator'],
    $_SESSION['platform_impersonator_business']
);

header('Location: ' . ($businessId > 0 ? 'business-edit.php?id=' . $businessId : 'businesses.php'));
exit;
