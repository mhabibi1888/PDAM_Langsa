<?php
/**
 * Modul Pelanggan - Export Data Pelanggan ke CSV
 * Sistem Monitoring PDAM Tirta Keumueneng Kota Langsa
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

requireLogin();

$pdo = getDB();

// ─── Filter & Parameter (Sesuai dengan index.php) ──────────────────────────────
$q           = trim($_GET['q'] ?? '');
$status      = trim($_GET['status'] ?? '');
$golongan_id = (int)($_GET['golongan_id'] ?? 0);

$where  = [];
$params = [];

if ($q !== '') {
    $where[]  = "(p.nama_pelanggan LIKE ? OR p.nomor_pelanggan LIKE ? OR p.no_telepon LIKE ? OR p.alamat LIKE ?)";
    $term     = '%' . $q . '%';
    $params[] = $term;
    $params[] = $term;
    $params[] = $term;
    $params[] = $term;
}

if ($status !== '' && in_array($status, ['aktif', 'nonaktif'], true)) {
    $where[]  = "p.status = ?";
    $params[] = $status;
}

if ($golongan_id > 0) {
    $where[]  = "p.golongan_id = ?";
    $params[] = $golongan_id;
}

$whereSql = !empty($where) ? ' WHERE ' . implode(' AND ', $where) : '';

// ─── Query Data Pelanggan ─────────────────────────────────────────────────────
$sql = "SELECT p.*, g.kode_golongan, g.nama_golongan
        FROM pelanggan p
        JOIN golongan_tarif g ON g.id = p.golongan_id
        {$whereSql}
        ORDER BY p.id ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$pelangganList = $stmt->fetchAll();

// ─── Susun Header & Baris CSV ─────────────────────────────────────────────────
$headers = [
    'No',
    'Nomor Pelanggan',
    'Nama Pelanggan',
    'Alamat Sambungan',
    'Nomor Telepon',
    'Kode Golongan',
    'Nama Golongan',
    'Tanggal Pasang',
    'Status',
    'Keterangan',
];

$rows = [];
$no = 1;

foreach ($pelangganList as $p) {
    $rows[] = [
        $no++,
        $p['nomor_pelanggan'],
        $p['nama_pelanggan'],
        $p['alamat'],
        !empty($p['no_telepon']) ? "'" . $p['no_telepon'] : '-',
        $p['kode_golongan'],
        $p['nama_golongan'],
        $p['tanggal_pasang'],
        ucfirst($p['status']),
        !empty($p['keterangan']) ? $p['keterangan'] : '-',
    ];
}

// ─── Log Aktivitas ────────────────────────────────────────────────────────────
$filterInfo = [];
if ($q !== '') $filterInfo[] = "kata kunci: '{$q}'";
if ($status !== '') $filterInfo[] = "status: {$status}";
if ($golongan_id > 0) $filterInfo[] = "golongan ID: {$golongan_id}";

$ketLog = 'Mengekspor ' . count($rows) . ' data pelanggan ke CSV'
        . (!empty($filterInfo) ? ' (' . implode(', ', $filterInfo) . ')' : '');

logActivity($pdo, 'Export Pelanggan', $ketLog);

// ─── Generate & Download CSV ──────────────────────────────────────────────────
$filename = 'Data_Pelanggan_PDAM_Langsa_' . date('Ymd_His') . '.csv';

exportCSV($headers, $rows, $filename);
