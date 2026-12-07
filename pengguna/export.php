<?php
/**
 * Modul Pengguna - Export Data Pengguna ke CSV
 * Sistem Monitoring PDAM Tirta Keumueneng Kota Langsa
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

requireAdmin();

$pdo = getDB();

// ─── Query Data Pengguna ─────────────────────────────────────────────────────
$stmt = $pdo->query("
    SELECT id, nama_lengkap, username, peran, status, created_at, updated_at
    FROM users
    ORDER BY created_at DESC
");
$users = $stmt->fetchAll();

// ─── Susun Header & Baris CSV ─────────────────────────────────────────────────
$headers = [
    'No',
    'Nama Lengkap',
    'Username',
    'Peran',
    'Status',
    'Tanggal Dibuat',
    'Terakhir Diupdate',
];

$rows = [];
$no = 1;

foreach ($users as $u) {
    $rows[] = [
        $no++,
        $u['nama_lengkap'],
        $u['username'],
        $u['peran'] === 'super_admin' ? 'Super Admin' : ucfirst($u['peran']),
        ucfirst($u['status']),
        $u['created_at'],
        $u['updated_at'],
    ];
}

// ─── Log Aktivitas ────────────────────────────────────────────────────────────
$ketLog = 'Mengekspor ' . count($rows) . ' data pengguna ke CSV';
logActivity($pdo, 'Export Pengguna', $ketLog);

// ─── Generate & Download CSV ──────────────────────────────────────────────────
$filename = 'Data_Pengguna_PDAM_Langsa_' . date('Ymd_His') . '.csv';

exportCSV($headers, $rows, $filename);
