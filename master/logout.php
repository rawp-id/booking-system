<?php
declare(strict_types=1);
require_once __DIR__ . '/_init.php';

use App\PlatformAuth;

// Bersihkan juga sesi pemilik jika master sedang memakai fitur impersonasi.
unset(
    $_SESSION['user_id'],
    $_SESSION['admin_logged_in'],
    $_SESSION['admin_user'],
    $_SESSION['admin_login_at'],
    $_SESSION['platform_impersonator'],
    $_SESSION['platform_impersonator_business']
);

PlatformAuth::logout();
header('Location: login.php');
exit;
