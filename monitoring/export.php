<?php
/**
 * Modul Monitoring - Export Data Monitoring Pemakaian Air ke CSV
 * Sistem Monitoring PDAM Tirta Keumueneng Kota Langsa
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

requireLogin();

$pdo = getDB();

// ─── Filter & Parameter (Sesuai dengan index.php) ──────────────────────────────
$bulanIni = (int)date('n');
$tahunIni = (int)date('Y');

$search       = trim($_GET['search'] ?? '');
$periodeBulan = isset($_GET['periode_bulan']) && $_GET['periode_bulan'] !== '' ? (int)$_GET['periode_bulan'] : $bulanIni;
$periodeTahun = isset($_GET['periode_tahun']) && $_GET['periode_tahun'] !== '' ? (int)$_GET['periode_tahun'] : $tahunIni;
$golonganId   = !empty($_GET['golongan_id']) ? (int)$_GET['golongan_id'] : 0;

$whereClauses = ["pm.periode_bulan = :bulan", "pm.periode_tahun = :tahun"];
$params = [
    ':bulan' => $periodeBulan,
    ':tahun' => $periodeTahun,
];

if ($search !== '') {
    $whereClauses[] = "(p.nomor_pelanggan LIKE :search1 OR p.nama_pelanggan LIKE :search2 OR CAST(p.id AS CHAR) = :search3)";
    $params[':search1'] = '%' . $search . '%';
    $params[':search2'] = '%' . $search . '%';
    $params[':search3'] = $search;
}

if ($golonganId > 0) {
    $whereClauses[] = "p.golongan_id = :golongan_id";
    $params[':golongan_id'] = $golonganId;
}

$whereSql = implode(' AND ', $whereClauses);

// ─── Query Data Monitoring ───────────────────────────────────────────────────
$query = "
    SELECT 
        pm.nomor_pencatatan,
        pm.periode_bulan,
        pm.periode_tahun,
        pm.meter_lalu,
        pm.meter_kini,
        pm.pemakaian AS pemakaian_kini,
        pm_prev.pemakaian AS pemakaian_lalu,
        p.nomor_pelanggan,
        p.nama_pelanggan,
        g.kode_golongan,
        g.nama_golongan
    FROM pencatatan_meter pm
    JOIN pelanggan p ON p.id = pm.pelanggan_id
    JOIN golongan_tarif g ON g.id = p.golongan_id
    LEFT JOIN pencatatan_meter pm_prev ON pm_prev.pelanggan_id = pm.pelanggan_id
      AND (
        (pm.periode_bulan = 1  AND pm_prev.periode_bulan = 12 AND pm_prev.periode_tahun = pm.periode_tahun - 1)
        OR
        (pm.periode_bulan > 1  AND pm_prev.periode_bulan = pm.periode_bulan - 1 AND pm_prev.periode_tahun = pm.periode_tahun)
      )
    WHERE {$whereSql}
    ORDER BY pm.id DESC
";

$stmtData = $pdo->prepare($query);
$stmtData->execute($params);
$monitoringList = $stmtData->fetchAll();

// ─── Susun Header & Baris CSV ─────────────────────────────────────────────────
$headers = [
    'No',
    'Nomor Pelanggan',
    'Nama Pelanggan',
    'Kode Golongan',
    'Nama Golongan',
    'Periode',
    'No. Pencatatan',
    'Pemakaian Lalu (m3)',
    'Pemakaian Kini (m3)',
    'Perubahan (%)',
    'Status Peringatan',
];

$rows = [];
$no = 1;

foreach ($monitoringList as $row) {
    $kini    = (float)$row['pemakaian_kini'];
    $lalu    = $row['pemakaian_lalu'] !== null ? (float)$row['pemakaian_lalu'] : null;
    $persen  = ($lalu !== null) ? hitungPersentasePerubahan($kini, $lalu) : null;
    $warning = ($lalu !== null) && isPeringatan($kini, $lalu);

    $rows[] = [
        $no++,
        $row['nomor_pelanggan'],
        $row['nama_pelanggan'],
        $row['kode_golongan'],
        $row['nama_golongan'],
        formatPeriode((int)$row['periode_bulan'], (int)$row['periode_tahun']),
        $row['nomor_pencatatan'],
        $lalu !== null ? number_format($lalu, 2, ',', '.') : '-',
        number_format($kini, 2, ',', '.'),
        $persen !== null ? number_format($persen, 1, ',', '.') . '%' : 'Data Baru',
        $warning ? 'PERINGATAN' : 'Normal',
    ];
}

// ─── Log Aktivitas ────────────────────────────────────────────────────────────
$filterInfo = [];
if ($search !== '') $filterInfo[] = "kata kunci: '{$search}'";
$filterInfo[] = "periode: " . formatPeriode($periodeBulan, $periodeTahun);
if ($golonganId > 0) $filterInfo[] = "golongan ID: {$golonganId}";

$ketLog = 'Mengekspor ' . count($rows) . ' data monitoring pemakaian ke CSV'
        . (!empty($filterInfo) ? ' (' . implode(', ', $filterInfo) . ')' : '');

logActivity($pdo, 'Export Monitoring', $ketLog);

// ─── Generate & Download CSV ──────────────────────────────────────────────────
$filename = 'Data_Monitoring_Pemakaian_PDAM_Langsa_' . date('Ymd_His') . '.csv';

exportCSV($headers, $rows, $filename);
