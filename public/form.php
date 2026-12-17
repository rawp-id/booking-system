<?php
/**
 * public/form.php - pemroses POST formulir umum.
 *
 * Formulir dirender oleh src/Forms.php dari penanda data-cms-form di template.
 * Setelah diproses, pengunjung dikembalikan ke halaman asal (POST/Redirect/GET)
 * agar refresh tidak mengirim ulang jawaban.
 */
declare(strict_types=1);

use App\Forms;
use App\Tenant;

// File ini hanya dipanggil dari public/index.php yang sudah menyiapkan tenant,
// sesi, dan kelas aplikasi. Akses langsung ke /form.php ditolak.
if (!class_exists(Forms::class)) {
    http_response_code(404);
    echo 'Formulir tidak ditemukan.';
    exit;
}

$formKey = (string)($m[1] ?? '');
if ($formKey === '') {
    $formRoute = trim((string)($_GET['__route'] ?? $_GET['p'] ?? ''), '/');
    $formKey = preg_match('~^form/([a-z0-9][a-z0-9-]*)$~', $formRoute, $formMatch) ? (string)$formMatch[1] : '';
}
if ($formKey === '') {
    http_response_code(404);
    echo 'Formulir tidak ditemukan.';
    exit;
}

$form = Forms::byKey($formKey);
if (!$form) {
    http_response_code(404);
    echo '<!doctype html><html lang="id"><head><meta charset="utf-8"><title>Formulir tidak ditemukan</title></head><body style="font-family:system-ui;padding:48px;text-align:center"><h1>Formulir tidak ditemukan</h1><p><a href="' . htmlspecialchars(Tenant::url(''), ENT_QUOTES, 'UTF-8') . '">Kembali ke beranda</a></p></body></html>';
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . Tenant::url(''), true, 303);
    exit;
}

$return = Forms::handleSubmission($form, $_POST);
$anchor = '#cms-form-' . (string)$form['form_key'];
if (!str_contains($return, '#')) {
    $return .= $anchor;
}
header('Location: ' . $return, true, 303);
exit;
