<?php
/**
 * Konfigurasi Aplikasi
 * Sistem Monitoring PDAM Tirta Keumueneng Kota Langsa
 */

// ─── Informasi Aplikasi ───────────────────────────────────────────────────────
define('APP_NAME',      'Sistem Monitoring PERUMDA Air Minum Tirta Keumueneng Kota Langsa');
define('APP_SUBTITLE',  'PERUMDA Air Minum Tirta Keumueneng Kota Langsa');
define('APP_VERSION',   '1.0.0');
define('BASE_URL',      'http://localhost/PDAM_Langsa');
define('APP_LOGO',      BASE_URL . '/assets/img/logo.jpg');

// ─── Format Nomor Dokumen ──────────────────────────────────────────────────────
define('PREFIX_PELANGGAN',  'LGS');   // Format: LGS-00001
define('PREFIX_PENCATATAN', 'PC');    // Format: PC-2025-10-001
define('PREFIX_TAGIHAN',    'TGH');   // Format: TGH-202510-001

// ─── Aturan Monitoring ────────────────────────────────────────────────────────
// Persentase kenaikan pemakaian yang memicu peringatan
define('THRESHOLD_KENAIKAN', 30); // persen

// Pemakaian minimum sebelumnya agar peringatan ditampilkan
define('MIN_PEMAKAIAN_SEBELUMNYA', 1); // m3

// ─── Tagihan ─────────────────────────────────────────────────────────────────
// Jumlah hari setelah tanggal tagihan untuk jatuh tempo
define('HARI_JATUH_TEMPO', 10);

// ─── Timezone & Locale ────────────────────────────────────────────────────────
date_default_timezone_set('Asia/Jakarta');
setlocale(LC_ALL, 'id_ID.utf8', 'id_ID', 'Indonesian');

// ─── Error Reporting (set ke false untuk produksi) ────────────────────────────
define('DEBUG_MODE', true);

if (DEBUG_MODE) {
    ini_set('display_errors', 1);
    ini_set('display_startup_errors', 1);
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', 0);
    error_reporting(0);
}

// ─── Session ─────────────────────────────────────────────────────────────────
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => false,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// ─── Nama Bulan Bahasa Indonesia ─────────────────────────────────────────────
define('NAMA_BULAN', [
    1  => 'Januari',
    2  => 'Februari',
    3  => 'Maret',
    4  => 'April',
    5  => 'Mei',
    6  => 'Juni',
    7  => 'Juli',
    8  => 'Agustus',
    9  => 'September',
    10 => 'Oktober',
    11 => 'November',
    12 => 'Desember',
]);
