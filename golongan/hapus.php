<?php
/**
 * Modul Golongan & Tarif - Hapus Golongan
 * Sistem Monitoring PDAM Tirta Keumueneng Kota Langsa
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

requireAdmin();

// Hanya izinkan metode POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    setFlash('danger', 'Metode permintaan tidak valid.');
    redirect(BASE_URL . '/golongan/index.php');
}

// Validasi Token CSRF
if (!validateCSRF($_POST['csrf_token'] ?? null)) {
    setFlash('danger', 'Token keamanan CSRF tidak valid. Tindakan dibatalkan.');
    redirect(BASE_URL . '/golongan/index.php');
}

$pdo = getDB();
$id  = (int)($_POST['id'] ?? 0);

if (!$id) {
    setFlash('danger', 'ID Golongan tarif tidak valid.');
    redirect(BASE_URL . '/golongan/index.php');
}

// Ambil data golongan
$stmt = $pdo->prepare("SELECT id, kode_golongan, nama_golongan FROM golongan_tarif WHERE id = ? LIMIT 1");
$stmt->execute([$id]);
$golongan = $stmt->fetch();

if (!$golongan) {
    setFlash('danger', 'Golongan tarif tidak ditemukan atau sudah dihapus.');
    redirect(BASE_URL . '/golongan/index.php');
}

// Cek apakah golongan masih digunakan oleh pelanggan
$stmtPel = $pdo->prepare("SELECT COUNT(*) FROM pelanggan WHERE golongan_id = ?");
$stmtPel->execute([$id]);
$jmlPelanggan = (int)$stmtPel->fetchColumn();

// Cek apakah golongan masih digunakan oleh data tagihan
$stmtTag = $pdo->prepare("SELECT COUNT(*) FROM tagihan WHERE golongan_id = ?");
$stmtTag->execute([$id]);
$jmlTagihan = (int)$stmtTag->fetchColumn();

if ($jmlPelanggan > 0 || $jmlTagihan > 0) {
    $pesan = "Golongan <strong>" . e($golongan['kode_golongan']) . "</strong> tidak dapat dihapus karena masih digunakan oleh: ";
    $detail = [];
    if ($jmlPelanggan > 0) $detail[] = "<strong>$jmlPelanggan</strong> data pelanggan";
    if ($jmlTagihan > 0)   $detail[] = "<strong>$jmlTagihan</strong> riwayat tagihan";
    $pesan .= implode(' dan ', $detail) . ". Nonaktifkan status golongan jika tidak ingin digunakan lagi.";

    setFlash('danger', $pesan);
    redirect(BASE_URL . '/golongan/index.php');
}

// Eksekusi penghapusan
try {
    $stmtDel = $pdo->prepare("DELETE FROM golongan_tarif WHERE id = ?");
    $stmtDel->execute([$id]);

    logActivity(
        $pdo, 
        'Hapus Golongan', 
        "Menghapus golongan tarif: {$golongan['kode_golongan']} - {$golongan['nama_golongan']} (ID: $id)"
    );

    setFlash('success', "Golongan tarif <strong>" . e($golongan['kode_golongan']) . "</strong> berhasil dihapus secara permanen.");
} catch (PDOException $e) {
    setFlash('danger', 'Gagal menghapus golongan tarif: ' . $e->getMessage());
}

redirect(BASE_URL . '/golongan/index.php');
