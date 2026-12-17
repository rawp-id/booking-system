<?php
/**
 * admin/login.php — alias lama login pemilik bisnis.
 *
 * Halaman login aktif ada di /login (pattern landing). Alamat ini dipertahankan
 * agar tautan atau bookmark lama tetap diarahkan ke halaman login yang sama.
 */
declare(strict_types=1);

$query = '';
if (isset($_GET['error']) && $_GET['error'] !== '') {
    $query = '?error=' . rawurlencode((string)$_GET['error']);
}

header('Location: /login' . $query, true, 302);
exit;
