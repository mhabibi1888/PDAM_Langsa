<?php
/**
 * Modul Tagihan - Hapus Tagihan Air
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
    redirect(BASE_URL . '/tagihan/index.php');
}

// Validasi Token CSRF
if (!validateCSRF($_POST['csrf_token'] ?? null)) {
    setFlash('danger', 'Token keamanan CSRF tidak valid. Tindakan dibatalkan.');
    redirect(BASE_URL . '/tagihan/index.php');
}

$pdo = getDB();
$id  = (int)($_POST['id'] ?? 0);

if (!$id) {
    setFlash('danger', 'ID Tagihan tidak valid.');
    redirect(BASE_URL . '/tagihan/index.php');
}

// Ambil data tagihan
$stmt = $pdo->prepare("SELECT id, nomor_tagihan, status, total_tagihan FROM tagihan WHERE id = ? LIMIT 1");
$stmt->execute([$id]);
$tagihan = $stmt->fetch();

if (!$tagihan) {
    setFlash('danger', 'Data tagihan tidak ditemukan atau sudah dihapus.');
    redirect(BASE_URL . '/tagihan/index.php');
}

// Periksa apakah tagihan sudah lunas
if ($tagihan['status'] === 'lunas') {
    setFlash('danger', "Tagihan <strong>" . e($tagihan['nomor_tagihan']) . "</strong> berstatus <strong>LUNAS</strong> dan tidak dapat dihapus demi integritas pembukuan kas.");
    redirect(BASE_URL . '/tagihan/detail.php?id=' . $id);
}

// Periksa apakah ada catatan pembayaran terkait
$stmtBayar = $pdo->prepare("SELECT COUNT(*) FROM pembayaran WHERE tagihan_id = ?");
$stmtBayar->execute([$id]);
$jmlBayar = (int)$stmtBayar->fetchColumn();

if ($jmlBayar > 0) {
    setFlash('danger', "Tagihan <strong>" . e($tagihan['nomor_tagihan']) . "</strong> memiliki riwayat transaksi pembayaran dan tidak dapat dihapus.");
    redirect(BASE_URL . '/tagihan/detail.php?id=' . $id);
}

// Eksekusi penghapusan
try {
    $stmtDel = $pdo->prepare("DELETE FROM tagihan WHERE id = ?");
    $stmtDel->execute([$id]);

    logActivity(
        $pdo, 
        'Hapus Tagihan', 
        "Menghapus tagihan belum lunas: {$tagihan['nomor_tagihan']} (ID: $id, Nilai: " . formatRupiah($tagihan['total_tagihan']) . ")"
    );

    setFlash('success', "Tagihan <strong>" . e($tagihan['nomor_tagihan']) . "</strong> berhasil dihapus. Pencatatan meter terkait kini dapat ditagihkan kembali jika diperlukan.");
} catch (PDOException $e) {
    setFlash('danger', 'Gagal menghapus tagihan: ' . $e->getMessage());
}

redirect(BASE_URL . '/tagihan/index.php');
