<?php
/**
 * Modul Tagihan - Export Data Tagihan ke CSV
 * Sistem Monitoring PDAM Tirta Keumueneng Kota Langsa
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

requireLogin();

$pdo = getDB();

// ─── Filter & Parameter (Sesuai dengan index.php) ──────────────────────────────
$search       = trim($_GET['q'] ?? '');
$filterStatus = trim($_GET['status'] ?? '');
$filterBulan  = isset($_GET['periode_bulan']) && $_GET['periode_bulan'] !== '' ? (int)$_GET['periode_bulan'] : null;
$filterTahun  = isset($_GET['periode_tahun']) && $_GET['periode_tahun'] !== '' ? (int)$_GET['periode_tahun'] : null;

$whereClauses = ['1=1'];
$params       = [];

if ($search !== '') {
    $whereClauses[] = "(t.nomor_tagihan LIKE ? OR p.nomor_pelanggan LIKE ? OR p.nama_pelanggan LIKE ?)";
    $like = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

if (in_array($filterStatus, ['lunas', 'belum_lunas'])) {
    $whereClauses[] = "t.status = ?";
    $params[] = $filterStatus;
}

if ($filterBulan !== null && $filterBulan >= 1 && $filterBulan <= 12) {
    $whereClauses[] = "t.periode_bulan = ?";
    $params[] = $filterBulan;
}

if ($filterTahun !== null && $filterTahun > 2000) {
    $whereClauses[] = "t.periode_tahun = ?";
    $params[] = $filterTahun;
}

$whereSql = implode(' AND ', $whereClauses);

// ─── Query Data Tagihan ──────────────────────────────────────────────────────
$sql = "SELECT t.*,
               p.nomor_pelanggan, p.nama_pelanggan,
               gt.kode_golongan, gt.nama_golongan
        FROM tagihan t
        JOIN pelanggan p ON t.pelanggan_id = p.id
        JOIN golongan_tarif gt ON t.golongan_id = gt.id
        WHERE $whereSql
        ORDER BY t.periode_tahun DESC, t.periode_bulan DESC, t.id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$tagihanList = $stmt->fetchAll();

// ─── Susun Header & Baris CSV ─────────────────────────────────────────────────
$headers = [
    'No',
    'Nomor Tagihan',
    'Nomor Pelanggan',
    'Nama Pelanggan',
    'Kode Golongan',
    'Nama Golongan',
    'Periode',
    'Pemakaian (m3)',
    'Biaya Pemakaian',
    'Biaya Admin',
    'Biaya Beban',
    'Total Tagihan',
    'Status',
    'Tanggal Tagihan',
    'Jatuh Tempo',
];

$rows = [];
$no = 1;

foreach ($tagihanList as $t) {
    $rows[] = [
        $no++,
        $t['nomor_tagihan'],
        $t['nomor_pelanggan'],
        $t['nama_pelanggan'],
        $t['kode_golongan'],
        $t['nama_golongan'],
        formatPeriode((int)$t['periode_bulan'], (int)$t['periode_tahun']),
        number_format((float)$t['pemakaian'], 2, ',', '.'),
        number_format((float)$t['biaya_pemakaian'], 0, ',', '.'),
        number_format((float)$t['biaya_admin'], 0, ',', '.'),
        number_format((float)$t['biaya_beban'], 0, ',', '.'),
        number_format((float)$t['total_tagihan'], 0, ',', '.'),
        $t['status'] === 'lunas' ? 'Lunas' : 'Belum Lunas',
        $t['tanggal_tagihan'],
        $t['tanggal_jatuh_tempo'],
    ];
}

// ─── Log Aktivitas ────────────────────────────────────────────────────────────
$filterInfo = [];
if ($search !== '') $filterInfo[] = "kata kunci: '{$search}'";
if ($filterStatus !== '') $filterInfo[] = "status: {$filterStatus}";
if ($filterBulan !== null) $filterInfo[] = "bulan: {$filterBulan}";
if ($filterTahun !== null) $filterInfo[] = "tahun: {$filterTahun}";

$ketLog = 'Mengekspor ' . count($rows) . ' data tagihan ke CSV'
        . (!empty($filterInfo) ? ' (' . implode(', ', $filterInfo) . ')' : '');

logActivity($pdo, 'Export Tagihan', $ketLog);

// ─── Generate & Download CSV ──────────────────────────────────────────────────
$filename = 'Data_Tagihan_PDAM_Langsa_' . date('Ymd_His') . '.csv';

exportCSV($headers, $rows, $filename);
