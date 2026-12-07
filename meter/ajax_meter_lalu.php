<?php
/**
 * AJAX Endpoint: Ambil Angka Meter Terakhir / Bulan Lalu
 * Sistem Monitoring PDAM Tirta Keumueneng Kota Langsa
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

requireLogin();

header('Content-Type: application/json; charset=utf-8');

$pelangganId = (int)($_GET['pelanggan_id'] ?? 0);
$bulan       = (int)($_GET['bulan'] ?? 0);
$tahun       = (int)($_GET['tahun'] ?? 0);

if ($pelangganId <= 0 || $bulan < 1 || $bulan > 12 || $tahun < 2000) {
    echo json_encode([
        'found'      => false,
        'meter_kini' => 0.00,
        'message'    => 'Parameter tidak lengkap atau tidak valid.'
    ]);
    exit;
}

try {
    $pdo = getDB();

    // 1. Hitung periode tepat 1 bulan sebelumnya
    if ($bulan === 1) {
        $prevBulan = 12;
        $prevTahun = $tahun - 1;
    } else {
        $prevBulan = $bulan - 1;
        $prevTahun = $tahun;
    }

    // 2. Cek apakah ada pencatatan pada 1 bulan sebelumnya
    $stmtPrev = $pdo->prepare(
        "SELECT meter_kini, nomor_pencatatan, periode_bulan, periode_tahun, tanggal_catat
         FROM pencatatan_meter
         WHERE pelanggan_id = ? AND periode_bulan = ? AND periode_tahun = ?
         LIMIT 1"
    );
    $stmtPrev->execute([$pelangganId, $prevBulan, $prevTahun]);
    $prevRecord = $stmtPrev->fetch();

    if ($prevRecord) {
        echo json_encode([
            'found'         => true,
            'meter_kini'    => (float)$prevRecord['meter_kini'],
            'nomor'         => $prevRecord['nomor_pencatatan'],
            'periode_bulan' => (int)$prevRecord['periode_bulan'],
            'periode_tahun' => (int)$prevRecord['periode_tahun'],
            'source'        => 'previous_month',
            'message'       => 'Ditemukan dari periode ' . formatPeriode($prevRecord['periode_bulan'], $prevRecord['periode_tahun'])
        ]);
        exit;
    }

    // 3. Jika 1 bulan sebelumnya tidak ada, cari pencatatan terakhir sebelum periode ini
    $stmtLatest = $pdo->prepare(
        "SELECT meter_kini, nomor_pencatatan, periode_bulan, periode_tahun, tanggal_catat
         FROM pencatatan_meter
         WHERE pelanggan_id = ?
           AND (periode_tahun < ? OR (periode_tahun = ? AND periode_bulan < ?))
         ORDER BY periode_tahun DESC, periode_bulan DESC, id DESC
         LIMIT 1"
    );
    $stmtLatest->execute([$pelangganId, $tahun, $tahun, $bulan]);
    $latestRecord = $stmtLatest->fetch();

    if ($latestRecord) {
        echo json_encode([
            'found'         => true,
            'meter_kini'    => (float)$latestRecord['meter_kini'],
            'nomor'         => $latestRecord['nomor_pencatatan'],
            'periode_bulan' => (int)$latestRecord['periode_bulan'],
            'periode_tahun' => (int)$latestRecord['periode_tahun'],
            'source'        => 'latest_prior',
            'message'       => 'Ditemukan dari pencatatan terakhir: ' . formatPeriode($latestRecord['periode_bulan'], $latestRecord['periode_tahun'])
        ]);
        exit;
    }

    // 4. Jika belum ada riwayat sama sekali untuk pelanggan ini
    echo json_encode([
        'found'      => false,
        'meter_kini' => 0.00,
        'source'     => 'none',
        'message'    => 'Belum ada data pencatatan sebelumnya. Meter awal diatur ke 0.00.'
    ]);
    exit;

} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'found'      => false,
        'meter_kini' => 0.00,
        'error'      => 'Terjadi kesalahan sistem saat mengambil data meter.'
    ]);
    exit;
}
