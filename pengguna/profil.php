<?php
/**
 * Profil Pengguna & Pengaturan Akun
 * Sistem Monitoring PDAM Tirta Keumueneng Kota Langsa
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

requireLogin();

$pdo = getDB();
$currentUser = getCurrentUser();
$userId = (int)$currentUser['id'];

// Ambil data profil terbaru dari database
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
$stmt->execute([$userId]);
$user = $stmt->fetch();

if (!$user) {
    doLogout();
}

$profileErrors  = [];
$passwordErrors = [];

// ─── Proses Formulir POST ────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // 1. Form Pembaruan Nama Profil
    if ($action === 'update_profile') {
        if (!validateCSRF($_POST['csrf_token'] ?? '')) {
            $profileErrors[] = 'Token keamanan CSRF tidak valid. Silakan coba lagi.';
        }

        $namaLengkap = trim($_POST['nama_lengkap'] ?? '');

        if (empty($namaLengkap)) {
            $profileErrors[] = 'Nama lengkap tidak boleh kosong.';
        } elseif (mb_strlen($namaLengkap) < 3 || mb_strlen($namaLengkap) > 100) {
            $profileErrors[] = 'Nama lengkap harus antara 3 hingga 100 karakter.';
        }

        if (empty($profileErrors)) {
            $stmtUpd = $pdo->prepare("UPDATE users SET nama_lengkap = ? WHERE id = ?");
            $stmtUpd->execute([$namaLengkap, $userId]);

            $_SESSION['nama_lengkap'] = $namaLengkap;

            logActivity($pdo, 'Ubah Profil', "Pengguna '{$user['username']}' memperbarui nama menjadi '{$namaLengkap}'");
            setFlash('success', 'Nama lengkap profil Anda berhasil diperbarui.');
            redirect(BASE_URL . '/pengguna/profil.php');
        }
    }

    // 2. Form Pembaruan Password
    elseif ($action === 'update_password') {
        if (!validateCSRF($_POST['csrf_token'] ?? '')) {
            $passwordErrors[] = 'Token keamanan CSRF tidak valid. Silakan coba lagi.';
        }

        $passwordLama       = $_POST['password_lama'] ?? '';
        $passwordBaru       = $_POST['password_baru'] ?? '';
        $konfirmasiPassword = $_POST['konfirmasi_password'] ?? '';

        if (empty($passwordLama)) {
            $passwordErrors[] = 'Password saat ini wajib diisi.';
        } elseif (!password_verify($passwordLama, $user['password'])) {
            $passwordErrors[] = 'Password saat ini yang Anda masukkan salah.';
        }

        if (strlen($passwordBaru) < 6) {
            $passwordErrors[] = 'Password baru minimal harus 6 karakter.';
        }

        if ($passwordBaru !== $konfirmasiPassword) {
            $passwordErrors[] = 'Konfirmasi password baru tidak cocok.';
        }

        if (empty($passwordErrors)) {
            $hashBaru = password_hash($passwordBaru, PASSWORD_BCRYPT);
            $stmtPass = $pdo->prepare("UPDATE users SET password = ? WHERE id = ?");
            $stmtPass->execute([$hashBaru, $userId]);

            logActivity($pdo, 'Ubah Password', "Pengguna '{$user['username']}' mengganti kata sandi");
            setFlash('success', 'Kata sandi akun Anda berhasil diperbarui.');
            redirect(BASE_URL . '/pengguna/profil.php');
        }
    }
}

$pageTitle   = 'Profil Saya';
$breadcrumbs = [
    ['label' => 'Pengguna', 'url' => BASE_URL . '/pengguna/index.php'],
    ['label' => 'Profil Saya', 'url' => '#'],
];

require_once __DIR__ . '/../includes/header.php';
?>

<!-- Page Header -->
<div class="page-header">
  <div>
    <h1 class="page-title">Profil Pengguna</h1>
    <p class="page-subtitle">
      Kelola informasi akun pribadi dan perbarui kata sandi login Anda.
    </p>
  </div>
</div>

<div class="row g-4 mb-4">
  <!-- Ringkasan Akun & Form 1: Ubah Data Profil -->
  <div class="col-lg-6">
    <div class="card h-100 shadow-sm">
      <div class="card-header">
        <h3 class="card-title">
          <i class="bi bi-person-circle text-primary"></i> Data Profil Pengguna
        </h3>
        <?= badgePeran($user['peran']) ?>
      </div>
      <div class="card-body p-4">
        <!-- Avatar & Username Banner -->
        <div class="d-flex align-items-center gap-3 p-3 bg-light rounded border mb-4">
          <div class="avatar-initial" style="width: 52px; height: 52px; font-size: 1.4rem;">
            <?= strtoupper(mb_substr($user['nama_lengkap'], 0, 1)) ?>
          </div>
          <div>
            <h5 class="fw-bold mb-0 text-dark"><?= e($user['nama_lengkap']) ?></h5>
            <span class="text-muted small">Username: <code><?= e($user['username']) ?></code></span>
            <div class="mt-1">
              <?= badgeStatus($user['status']) ?>
              <span class="text-muted small ms-2">Terdaftar sejak: <?= formatTanggal($user['created_at'], true) ?></span>
            </div>
          </div>
        </div>

        <?php if (!empty($profileErrors)): ?>
          <div class="alert alert-danger mb-3" role="alert">
            <ul class="mb-0 ps-3 small">
              <?php foreach ($profileErrors as $e): ?>
                <li><?= e($e) ?></li>
              <?php endforeach; ?>
            </ul>
          </div>
        <?php endif; ?>

        <!-- Form Ubah Nama -->
        <form method="POST" action="">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="update_profile">

          <div class="mb-3">
            <label for="username_static" class="form-label">Username</label>
            <input type="text" class="form-control bg-light" id="username_static" value="<?= e($user['username']) ?>" disabled>
            <div class="form-text">Username akun sistem tidak dapat diubah.</div>
          </div>

          <div class="mb-3">
            <label for="nama_lengkap" class="form-label">
              Nama Lengkap <span class="text-danger">*</span>
            </label>
            <input type="text" 
                   class="form-control" 
                   id="nama_lengkap" 
                   name="nama_lengkap" 
                   value="<?= e($user['nama_lengkap']) ?>" 
                   required 
                   maxlength="100">
          </div>

          <div class="mb-4">
            <label class="form-label">Peran & Hak Akses</label>
            <input type="text" class="form-control bg-light" value="<?= $user['peran'] === 'super_admin' ? 'Super Admin' : ucfirst($user['peran']) ?>" disabled>
          </div>

          <div class="d-flex justify-content-end">
            <button type="submit" class="btn btn-primary">
              <i class="bi bi-save"></i> Simpan Nama Profil
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>

  <!-- Form 2: Ganti Password -->
  <div class="col-lg-6">
    <div class="card h-100 shadow-sm">
      <div class="card-header">
        <h3 class="card-title">
          <i class="bi bi-shield-lock text-warning"></i> Keamanan & Ganti Password
        </h3>
      </div>
      <div class="card-body p-4">
        <p class="text-muted small mb-4">
          Pastikan kata sandi baru Anda kuat, mengandung kombinasi huruf dan angka, serta minimal 6 karakter demi menjaga keamanan akun PDAM.
        </p>

        <?php if (!empty($passwordErrors)): ?>
          <div class="alert alert-danger mb-3" role="alert">
            <ul class="mb-0 ps-3 small">
              <?php foreach ($passwordErrors as $e): ?>
                <li><?= e($e) ?></li>
              <?php endforeach; ?>
            </ul>
          </div>
        <?php endif; ?>

        <form method="POST" action="">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="update_password">

          <div class="mb-3">
            <label for="password_lama" class="form-label">
              Password Saat Ini <span class="text-danger">*</span>
            </label>
            <input type="password" 
                   class="form-control" 
                   id="password_lama" 
                   name="password_lama" 
                   placeholder="Masukkan password saat ini" 
                   required>
          </div>

          <div class="mb-3">
            <label for="password_baru" class="form-label">
              Password Baru <span class="text-danger">*</span>
            </label>
            <input type="password" 
                   class="form-control" 
                   id="password_baru" 
                   name="password_baru" 
                   placeholder="Minimal 6 karakter" 
                   required 
                   minlength="6">
          </div>

          <div class="mb-4">
            <label for="konfirmasi_password" class="form-label">
              Konfirmasi Password Baru <span class="text-danger">*</span>
            </label>
            <input type="password" 
                   class="form-control" 
                   id="konfirmasi_password" 
                   name="konfirmasi_password" 
                   placeholder="Ketik ulang password baru" 
                   required 
                   minlength="6">
          </div>

          <div class="d-flex justify-content-end">
            <button type="submit" class="btn btn-warning text-dark fw-semibold">
              <i class="bi bi-key-fill"></i> Perbarui Kata Sandi
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
