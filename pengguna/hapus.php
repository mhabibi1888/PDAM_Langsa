<?php
/**
 * Proses Hapus Pengguna Sistem
 * Sistem Monitoring PDAM Tirta Keumueneng Kota Langsa
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

requireAdmin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(BASE_URL . '/pengguna/index.php');
}

$pdo = getDB();
$currentUser = getCurrentUser();

// Validasi Token CSRF
if (!validateCSRF($_POST['csrf_token'] ?? '')) {
    setFlash('danger', 'Token keamanan CSRF tidak valid.');
    redirect(BASE_URL . '/pengguna/index.php');
}

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) {
    setFlash('danger', 'ID pengguna tidak valid.');
    redirect(BASE_URL . '/pengguna/index.php');
}

// Cek apakah menghapus akun sendiri
if ($id === (int)$currentUser['id']) {
    setFlash('danger', 'Anda tidak dapat menghapus akun Anda sendiri yang sedang aktif.');
    redirect(BASE_URL . '/pengguna/index.php');
}

// Ambil data pengguna target
$stmtUser = $pdo->prepare("SELECT id, username, nama_lengkap, peran FROM users WHERE id = ? LIMIT 1");
$stmtUser->execute([$id]);
$targetUser = $stmtUser->fetch();

if (!$targetUser) {
    setFlash('danger', 'Data pengguna tidak ditemukan.');
    redirect(BASE_URL . '/pengguna/index.php');
}

// Proteksi hierarki dan batas minimal akun
if ($targetUser['peran'] === 'super_admin') {
    if ($currentUser['peran'] !== 'super_admin') {
        setFlash('danger', 'Hanya Super Administrator yang berhak menghapus akun Super Administrator.');
        redirect(BASE_URL . '/pengguna/index.php');
    }

    $stmtSACount = $pdo->query("SELECT COUNT(*) FROM users WHERE peran = 'super_admin'");
    $saCount = (int)$stmtSACount->fetchColumn();

    if ($saCount <= 1) {
        setFlash('danger', 'Gagal menghapus! Sistem harus memiliki minimal satu akun Super Administrator.');
        redirect(BASE_URL . '/pengguna/index.php');
    }
}

// Cek jika pengguna adalah admin
if ($targetUser['peran'] === 'admin') {
    $stmtAdminCount = $pdo->query("SELECT COUNT(*) FROM users WHERE peran IN ('admin', 'super_admin')");
    $adminCount = (int)$stmtAdminCount->fetchColumn();

    if ($adminCount <= 1) {
        setFlash('danger', 'Gagal menghapus! Sistem harus memiliki minimal satu akun Administrator atau Super Administrator.');
        redirect(BASE_URL . '/pengguna/index.php');
    }
}

// Eksekusi Hapus dengan Proteksi Foreign Key
try {
    $stmtDelete = $pdo->prepare("DELETE FROM users WHERE id = ?");
    $stmtDelete->execute([$id]);

    logActivity($pdo, 'Hapus Pengguna', "Menghapus akun pengguna: {$targetUser['username']} ({$targetUser['peran']})");
    setFlash('success', "Akun pengguna '{$targetUser['nama_lengkap']}' ({$targetUser['username']}) berhasil dihapus dari sistem.");
} catch (PDOException $e) {
    // Tangani jika ada relasi foreign key pada transaksi pencatatan meter atau tagihan
    if ($e->getCode() == '23000') {
        setFlash('warning', "Pengguna '{$targetUser['username']}' tidak dapat dihapus karena tercatat dalam data operasional (pencatatan meter / transaksi tagihan). Silakan ubah statusnya menjadi 'Nonaktif' melalui menu Edit.");
    } else {
        error_log('Gagal menghapus pengguna: ' . $e->getMessage());
        setFlash('danger', 'Terjadi kesalahan sistem saat menghapus pengguna.');
    }
}

redirect(BASE_URL . '/pengguna/index.php');
