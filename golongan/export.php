<?php
/**
 * Modul Golongan - Export Data Golongan & Tarif ke CSV
 * Sistem Monitoring PDAM Tirta Keumueneng Kota Langsa
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

requireAdmin();

$pdo = getDB();

// ─── Query Data Golongan ─────────────────────────────────────────────────────
$sql = "
    SELECT gt.*,
           (SELECT COUNT(*) FROM pelanggan p WHERE p.golongan_id = gt.id) AS jumlah_pelanggan
    FROM golongan_tarif gt
    ORDER BY gt.kode_golongan ASC
";
$stmt = $pdo->query($sql);
$golonganList = $stmt->fetchAll();

// ─── Susun Header & Baris CSV ─────────────────────────────────────────────────
$headers = [
    'No',
    'Kode Golongan',
    'Nama Golongan',
    'Tarif Blok 1 (Rp/m3)',
    'Batas Blok 1 (m3)',
    'Tarif Blok 2 (Rp/m3)',
    'Batas Blok 2 (m3)',
    'Tarif Blok 3 (Rp/m3)',
    'Biaya Admin (Rp)',
    'Biaya Beban (Rp)',
    'Jumlah Pelanggan',
    'Status',
    'Keterangan',
];

$rows = [];
$no = 1;

foreach ($golonganList as $g) {
    $rows[] = [
        $no++,
        $g['kode_golongan'],
        $g['nama_golongan'],
        number_format((float)$g['tarif_blok_1'], 0, ',', '.'),
        (int)$g['batas_blok_1'],
        number_format((float)$g['tarif_blok_2'], 0, ',', '.'),
        (int)$g['batas_blok_2'],
        number_format((float)$g['tarif_blok_3'], 0, ',', '.'),
        number_format((float)$g['biaya_admin'], 0, ',', '.'),
        number_format((float)$g['biaya_beban'], 0, ',', '.'),
        (int)$g['jumlah_pelanggan'],
        ucfirst($g['status']),
        !empty($g['keterangan']) ? $g['keterangan'] : '-',
    ];
}

// ─── Log Aktivitas ────────────────────────────────────────────────────────────
$ketLog = 'Mengekspor ' . count($rows) . ' data golongan tarif ke CSV';
logActivity($pdo, 'Export Golongan Tarif', $ketLog);

// ─── Generate & Download CSV ──────────────────────────────────────────────────
$filename = 'Data_Golongan_Tarif_PDAM_Langsa_' . date('Ymd_His') . '.csv';

exportCSV($headers, $rows, $filename);
