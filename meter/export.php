<?php
/**
 * Modul Pencatatan Meter - Export Data Pencatatan ke CSV
 * Sistem Monitoring PDAM Tirta Keumueneng Kota Langsa
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

requireLogin();

$pdo = getDB();

// ─── Filter & Parameter (Sesuai dengan index.php) ──────────────────────────────
$bulanSekarang = (int)date('n');
$tahunSekarang = (int)date('Y');

$hasFilterParams = isset($_GET['search']) || isset($_GET['periode_bulan']) || isset($_GET['periode_tahun']) || isset($_GET['status_koreksi']);

$search        = trim($_GET['search'] ?? '');
$periodeBulan  = isset($_GET['periode_bulan']) ? ($_GET['periode_bulan'] !== '' ? (int)$_GET['periode_bulan'] : '') : ($hasFilterParams ? '' : $bulanSekarang);
$periodeTahun  = isset($_GET['periode_tahun']) ? ($_GET['periode_tahun'] !== '' ? (int)$_GET['periode_tahun'] : '') : ($hasFilterParams ? '' : $tahunSekarang);
$statusKoreksi = isset($_GET['status_koreksi']) && $_GET['status_koreksi'] !== '' ? (int)$_GET['status_koreksi'] : '';

// Bangun Klausa WHERE
$where  = ["1=1"];
$params = [];

if ($search !== '') {
    $where[] = "(p.nama_pelanggan LIKE :search1 OR p.nomor_pelanggan LIKE :search2 OR pm.nomor_pencatatan LIKE :search3 OR CAST(p.id AS CHAR) = :search4)";
    $params[':search1'] = '%' . $search . '%';
    $params[':search2'] = '%' . $search . '%';
    $params[':search3'] = '%' . $search . '%';
    $params[':search4'] = $search;
}

if ($periodeBulan !== '') {
    $where[] = "pm.periode_bulan = :bulan";
    $params[':bulan'] = $periodeBulan;
}

if ($periodeTahun !== '') {
    $where[] = "pm.periode_tahun = :tahun";
    $params[':tahun'] = $periodeTahun;
}

if ($statusKoreksi !== '') {
    $where[] = "pm.status_koreksi = :koreksi";
    $params[':koreksi'] = $statusKoreksi;
}

$whereSql = implode(' AND ', $where);

// ─── Query Data Pencatatan Meter ─────────────────────────────────────────────
$dataQuery = "SELECT pm.*,
                     p.nomor_pelanggan, p.nama_pelanggan, p.alamat,
                     u.nama_lengkap AS nama_petugas
              FROM pencatatan_meter pm
              JOIN pelanggan p ON p.id = pm.pelanggan_id
              JOIN users u     ON u.id = pm.petugas_id
              WHERE $whereSql
              ORDER BY pm.periode_tahun DESC, pm.periode_bulan DESC, pm.id DESC";

$stmtData = $pdo->prepare($dataQuery);
$stmtData->execute($params);
$listMeter = $stmtData->fetchAll();

// ─── Susun Header & Baris CSV ─────────────────────────────────────────────────
$headers = [
    'No',
    'Nomor Pencatatan',
    'Nomor Pelanggan',
    'Nama Pelanggan',
    'Alamat',
    'Periode',
    'Tanggal Catat',
    'Meter Lalu',
    'Meter Kini',
    'Pemakaian (m3)',
    'Petugas',
    'Status Koreksi',
    'Catatan',
];

$rows = [];
$no = 1;

foreach ($listMeter as $m) {
    $rows[] = [
        $no++,
        $m['nomor_pencatatan'],
        $m['nomor_pelanggan'],
        $m['nama_pelanggan'],
        $m['alamat'],
        formatPeriode((int)$m['periode_bulan'], (int)$m['periode_tahun']),
        $m['tanggal_catat'],
        number_format((float)$m['meter_lalu'], 2, ',', '.'),
        number_format((float)$m['meter_kini'], 2, ',', '.'),
        number_format((float)$m['pemakaian'], 2, ',', '.'),
        $m['nama_petugas'],
        (int)$m['status_koreksi'] === 1 ? 'Dikoreksi' : 'Normal',
        !empty($m['catatan']) ? $m['catatan'] : '-',
    ];
}

// ─── Log Aktivitas ────────────────────────────────────────────────────────────
$filterInfo = [];
if ($search !== '') $filterInfo[] = "kata kunci: '{$search}'";
if ($periodeBulan !== '') $filterInfo[] = "bulan: {$periodeBulan}";
if ($periodeTahun !== '') $filterInfo[] = "tahun: {$periodeTahun}";
if ($statusKoreksi !== '') $filterInfo[] = "koreksi: " . ($statusKoreksi ? 'Ya' : 'Tidak');

$ketLog = 'Mengekspor ' . count($rows) . ' data pencatatan meter ke CSV'
        . (!empty($filterInfo) ? ' (' . implode(', ', $filterInfo) . ')' : '');

logActivity($pdo, 'Export Pencatatan Meter', $ketLog);

// ─── Generate & Download CSV ──────────────────────────────────────────────────
$filename = 'Data_Pencatatan_Meter_PDAM_Langsa_' . date('Ymd_His') . '.csv';

exportCSV($headers, $rows, $filename);
