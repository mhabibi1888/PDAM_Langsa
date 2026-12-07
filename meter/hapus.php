<?php
/**
 * Hapus Pencatatan Meter Air
 * Sistem Monitoring PDAM Tirta Keumueneng Kota Langsa
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

requireLogin();

// Pastikan metode request adalah POST untuk keamanan data
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    setFlash('danger', 'Metode request tidak diizinkan. Silakan gunakan aksi hapus resmi.');
    redirect(BASE_URL . '/meter/index.php');
}

// Validasi Token CSRF
$token = $_POST['csrf_token'] ?? '';
if (!validateCSRF($token)) {
    setFlash('danger', 'Token keamanan CSRF tidak valid atau telah kedaluwarsa. Silakan ulangi kembali.');
    redirect(BASE_URL . '/meter/index.php');
}

// Ambil ID pencatatan dari GET atau POST
$id = (int)($_GET['id'] ?? ($_POST['id'] ?? 0));
if ($id <= 0) {
    setFlash('danger', 'ID pencatatan meter tidak valid.');
    redirect(BASE_URL . '/meter/index.php');
}

$pdo = getDB();

try {
    // 1. Cek keberadaan data pencatatan meter
    $stmt = $pdo->prepare(
        "SELECT pm.*, p.nomor_pelanggan, p.nama_pelanggan
         FROM pencatatan_meter pm
         JOIN pelanggan p ON p.id = pm.pelanggan_id
         WHERE pm.id = ?"
    );
    $stmt->execute([$id]);
    $record = $stmt->fetch();

    if (!$record) {
        setFlash('danger', 'Data pencatatan meter tidak ditemukan atau sudah dihapus.');
        redirect(BASE_URL . '/meter/index.php');
    }

    // 2. Cek apakah ada tagihan yang merujuk pada pencatatan ini
    $stmtTagihan = $pdo->prepare(
        "SELECT id, nomor_tagihan, total_tagihan FROM tagihan WHERE pencatatan_id = ? LIMIT 1"
    );
    $stmtTagihan->execute([$id]);
    $tagihan = $stmtTagihan->fetch();

    if ($tagihan) {
        setFlash(
            'danger',
            "Pencatatan meter {$record['nomor_pencatatan']} tidak dapat dihapus karena sudah memiliki tagihan resmi ({$tagihan['nomor_tagihan']}). Hapus atau batalkan tagihan tersebut terlebih dahulu."
        );
        redirect(BASE_URL . '/meter/detail.php?id=' . $id);
    }

    // 3. Lakukan proses penghapusan
    $stmtDelete = $pdo->prepare("DELETE FROM pencatatan_meter WHERE id = ?");
    $stmtDelete->execute([$id]);

    // 4. Catat Log Aktivitas
    $keterangan = sprintf(
        "Menghapus pencatatan meter %s untuk pelanggan %s - %s periode %s (Pemakaian: %.2f m³)",
        $record['nomor_pencatatan'],
        $record['nomor_pelanggan'],
        $record['nama_pelanggan'],
        formatPeriode((int)$record['periode_bulan'], (int)$record['periode_tahun']),
        (float)$record['pemakaian']
    );
    logActivity($pdo, 'Hapus Pencatatan Meter', $keterangan);

    setFlash('success', "Data pencatatan meter {$record['nomor_pencatatan']} berhasil dihapus.");
    redirect(BASE_URL . '/meter/index.php');

} catch (Throwable $e) {
    error_log('Gagal menghapus pencatatan meter: ' . $e->getMessage());
    setFlash('danger', 'Terjadi kesalahan sistem saat menghapus data pencatatan meter.');
    redirect(BASE_URL . '/meter/index.php');
}
