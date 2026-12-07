<?php
/**
 * Modul Pelanggan - Hapus Pelanggan
 * Sistem Monitoring PDAM Tirta Keumueneng Kota Langsa
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

requireLogin();

$pdo = getDB();

// ─── Validasi Metode Permintaan (Harus POST) ──────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    setFlash('danger', 'Metode permintaan tidak valid. Penghapusan data harus melalui metode POST.');
    redirect(BASE_URL . '/pelanggan/index.php');
}

// ─── Validasi Token CSRF ──────────────────────────────────────────────────────
$token = $_POST['csrf_token'] ?? $_GET['csrf_token'] ?? '';
if (!validateCSRF($token)) {
    setFlash('danger', 'Token keamanan tidak valid atau telah kedaluwarsa. Silakan coba kembali.');
    redirect(BASE_URL . '/pelanggan/index.php');
}

// ─── Ambil ID Pelanggan ───────────────────────────────────────────────────────
$id = (int)($_POST['id'] ?? $_GET['id'] ?? 0);

if ($id <= 0) {
    setFlash('danger', 'ID pelanggan tidak valid.');
    redirect(BASE_URL . '/pelanggan/index.php');
}

// ─── Cari Data Pelanggan ──────────────────────────────────────────────────────
$stmt = $pdo->prepare("SELECT id, nomor_pelanggan, nama_pelanggan FROM pelanggan WHERE id = ?");
$stmt->execute([$id]);
$pelanggan = $stmt->fetch();

if (!$pelanggan) {
    setFlash('danger', 'Data pelanggan tidak ditemukan atau sudah dihapus sebelumnya.');
    redirect(BASE_URL . '/pelanggan/index.php');
}

// ─── Cek Keterkaitan Data: pencatatan_meter & tagihan ─────────────────────────
$stmtMeter = $pdo->prepare("SELECT COUNT(*) FROM pencatatan_meter WHERE pelanggan_id = ?");
$stmtMeter->execute([$id]);
$countMeter = (int)$stmtMeter->fetchColumn();

$stmtTagihan = $pdo->prepare("SELECT COUNT(*) FROM tagihan WHERE pelanggan_id = ?");
$stmtTagihan->execute([$id]);
$countTagihan = (int)$stmtTagihan->fetchColumn();

if ($countMeter > 0 || $countTagihan > 0) {
    $alasan = [];
    if ($countMeter > 0) {
        $alasan[] = $countMeter . ' riwayat pencatatan meter';
    }
    if ($countTagihan > 0) {
        $alasan[] = $countTagihan . ' data tagihan air';
    }

    $pesan = 'Pelanggan <strong>' . e($pelanggan['nama_pelanggan']) . '</strong> (' . e($pelanggan['nomor_pelanggan']) . ') '
           . 'tidak dapat dihapus karena masih memiliki keterkaitan data: ' . implode(' dan ', $alasan) . '. '
           . 'Ubah status pelanggan menjadi <em>Nonaktif</em> sebagai gantinya.';

    setFlash('danger', $pesan);
    redirect(BASE_URL . '/pelanggan/index.php');
}

// ─── Eksekusi Penghapusan ─────────────────────────────────────────────────────
try {
    $stmtDelete = $pdo->prepare("DELETE FROM pelanggan WHERE id = ?");
    $stmtDelete->execute([$id]);

    logActivity(
        $pdo,
        'Hapus Pelanggan',
        "Menghapus pelanggan: {$pelanggan['nomor_pelanggan']} - {$pelanggan['nama_pelanggan']}"
    );

    setFlash(
        'success',
        'Pelanggan <strong>' . e($pelanggan['nama_pelanggan']) . '</strong> (' . e($pelanggan['nomor_pelanggan']) . ') berhasil dihapus dari sistem.'
    );
} catch (PDOException $e) {
    error_log('Gagal menghapus pelanggan: ' . $e->getMessage());
    setFlash('danger', 'Terjadi kesalahan sistem saat menghapus data pelanggan. Silakan coba kembali.');
}

redirect(BASE_URL . '/pelanggan/index.php');
