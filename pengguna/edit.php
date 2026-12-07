<?php
/**
 * Edit Pengguna Sistem
 * Sistem Monitoring PDAM Tirta Keumueneng Kota Langsa
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

requireAdmin();

$pdo = getDB();
$currentUser = getCurrentUser();

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    setFlash('danger', 'ID pengguna tidak valid.');
    redirect(BASE_URL . '/pengguna/index.php');
}

// Ambil data pengguna yang akan diedit
$stmtUser = $pdo->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
$stmtUser->execute([$id]);
$user = $stmtUser->fetch();

if (!$user) {
    setFlash('danger', 'Data pengguna tidak ditemukan.');
    redirect(BASE_URL . '/pengguna/index.php');
}

$isSelf = ((int)$user['id'] === (int)$currentUser['id']);
$isSuperAdmin = ($currentUser['peran'] === 'super_admin');

// Proteksi hierarki: Admin biasa tidak boleh mengedit akun Super Admin
if ($user['peran'] === 'super_admin' && !$isSuperAdmin) {
    setFlash('danger', 'Hanya Super Administrator yang berhak mengubah data akun Super Administrator.');
    redirect(BASE_URL . '/pengguna/index.php');
}

$allowedRoles = $isSuperAdmin ? ['super_admin', 'admin', 'petugas'] : ['admin', 'petugas'];
$errors = [];

$form = [
    'nama_lengkap' => $user['nama_lengkap'],
    'username'     => $user['username'],
    'peran'        => $user['peran'],
    'status'       => $user['status'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCSRF($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Token keamanan CSRF tidak valid. Silakan coba lagi.';
    }

    $form['nama_lengkap'] = trim($_POST['nama_lengkap'] ?? '');
    $form['username']     = trim($_POST['username'] ?? '');
    $form['status']       = trim($_POST['status'] ?? 'aktif');

    // Jika mengedit akun sendiri, peran tidak boleh diubah
    if ($isSelf) {
        $form['peran'] = $user['peran'];
    } else {
        $form['peran'] = trim($_POST['peran'] ?? 'petugas');
    }

    $password           = $_POST['password'] ?? '';
    $konfirmasiPassword = $_POST['konfirmasi_password'] ?? '';

    // Validasi input
    if (empty($form['nama_lengkap'])) {
        $errors[] = 'Nama lengkap wajib diisi.';
    }

    if (empty($form['username'])) {
        $errors[] = 'Username wajib diisi.';
    } elseif (!preg_match('/^[a-zA-Z0-9_]{3,30}$/', $form['username'])) {
        $errors[] = 'Username hanya boleh terdiri dari 3-30 karakter huruf, angka, atau garis bawah (_).';
    } else {
        // Cek keunikan username pada akun lain
        $stmtCek = $pdo->prepare("SELECT id FROM users WHERE username = ? AND id != ? LIMIT 1");
        $stmtCek->execute([$form['username'], $id]);
        if ($stmtCek->fetch()) {
            $errors[] = 'Username "' . e($form['username']) . '" sudah digunakan oleh pengguna lain.';
        }
    }

    // Validasi password jika diisi
    $updatePassword = false;
    if (!empty($password) || !empty($konfirmasiPassword)) {
        if (strlen($password) < 6) {
            $errors[] = 'Password baru minimal harus 6 karakter.';
        } elseif ($password !== $konfirmasiPassword) {
            $errors[] = 'Konfirmasi password baru tidak cocok.';
        } else {
            $updatePassword = true;
        }
    }

    if (!in_array($form['peran'], $allowedRoles, true) && !$isSelf) {
        $errors[] = 'Pilihan peran pengguna tidak valid atau Anda tidak memiliki izin menetapkannya.';
    }

    // Proteksi agar tidak menurunkan peran satu-satunya Super Admin
    if ($user['peran'] === 'super_admin' && $form['peran'] !== 'super_admin') {
        $stmtCountSA = $pdo->query("SELECT COUNT(*) FROM users WHERE peran = 'super_admin'");
        if ((int)$stmtCountSA->fetchColumn() <= 1) {
            $errors[] = 'Gagal mengubah peran! Sistem harus memiliki minimal satu akun Super Administrator.';
        }
    }

    if (!in_array($form['status'], ['aktif', 'nonaktif'], true)) {
        $errors[] = 'Pilihan status akun tidak valid.';
    }

    // Jika mengedit diri sendiri dan status diubah nonaktif
    if ($isSelf && $form['status'] === 'nonaktif') {
        $errors[] = 'Anda tidak dapat menonaktifkan akun Anda sendiri.';
    }

    // Proses update jika tidak ada error
    if (empty($errors)) {
        if ($updatePassword) {
            $hash = password_hash($password, PASSWORD_BCRYPT);
            $stmtUpdate = $pdo->prepare("
                UPDATE users 
                SET nama_lengkap = ?, username = ?, password = ?, peran = ?, status = ?
                WHERE id = ?
            ");
            $stmtUpdate->execute([
                $form['nama_lengkap'],
                $form['username'],
                $hash,
                $form['peran'],
                $form['status'],
                $id,
            ]);
        } else {
            $stmtUpdate = $pdo->prepare("
                UPDATE users 
                SET nama_lengkap = ?, username = ?, peran = ?, status = ?
                WHERE id = ?
            ");
            $stmtUpdate->execute([
                $form['nama_lengkap'],
                $form['username'],
                $form['peran'],
                $form['status'],
                $id,
            ]);
        }

        // Jika mengedit akun sendiri, update sesi
        if ($isSelf) {
            $_SESSION['nama_lengkap'] = $form['nama_lengkap'];
            $_SESSION['username']     = $form['username'];
        }

        logActivity($pdo, 'Edit Pengguna', "Memperbarui data pengguna: {$form['username']} (ID: {$id})");
        setFlash('success', "Data pengguna '{$form['nama_lengkap']}' berhasil diperbarui.");
        redirect(BASE_URL . '/pengguna/index.php');
    }
}

$pageTitle   = 'Edit Pengguna: ' . $user['username'];
$breadcrumbs = [
    ['label' => 'Administrasi', 'url' => '#'],
    ['label' => 'Pengguna', 'url' => BASE_URL . '/pengguna/index.php'],
    ['label' => 'Edit Pengguna', 'url' => '#'],
];

require_once __DIR__ . '/../includes/header.php';
?>

<!-- Page Header -->
<div class="page-header">
  <div>
    <h1 class="page-title">Edit Data Pengguna</h1>
    <p class="page-subtitle">
      Perbarui profil, hak akses peran, atau reset kata sandi pengguna <strong><?= e($user['username']) ?></strong>.
    </p>
  </div>
  <div>
    <a href="<?= BASE_URL ?>/pengguna/index.php" class="btn btn-outline-secondary">
      <i class="bi bi-arrow-left"></i> Kembali ke Daftar
    </a>
  </div>
</div>

<!-- Alert Error Validasi -->
<?php if (!empty($errors)): ?>
  <div class="alert alert-danger mb-4 shadow-sm" role="alert">
    <div class="d-flex align-items-center gap-2 mb-1 fw-bold">
      <i class="bi bi-exclamation-triangle-fill"></i> Terdapat kesalahan pembaruan data:
    </div>
    <ul class="mb-0 ps-3 small">
      <?php foreach ($errors as $err): ?>
        <li><?= e($err) ?></li>
      <?php endforeach; ?>
    </ul>
  </div>
<?php endif; ?>

<!-- Form Edit Pengguna -->
<div class="row justify-content-center">
  <div class="col-lg-8">
    <div class="card shadow-sm">
      <div class="card-header">
        <h3 class="card-title">
          <i class="bi bi-pencil-square text-primary"></i> Perbarui Akun: <?= e($user['username']) ?>
        </h3>
        <span class="badge bg-light text-muted border">ID: <?= $user['id'] ?></span>
      </div>
      <div class="card-body p-4">
        <form method="POST" action="">
          <?= csrfField() ?>

          <div class="row g-3 mb-3">
            <div class="col-md-6">
              <label for="nama_lengkap" class="form-label">
                Nama Lengkap <span class="text-danger">*</span>
              </label>
              <input type="text" 
                     class="form-control" 
                     id="nama_lengkap" 
                     name="nama_lengkap" 
                     value="<?= e($form['nama_lengkap']) ?>" 
                     required 
                     maxlength="100">
            </div>

            <div class="col-md-6">
              <label for="username" class="form-label">
                Username <span class="text-danger">*</span>
              </label>
              <input type="text" 
                     class="form-control" 
                     id="username" 
                     name="username" 
                     value="<?= e($form['username']) ?>" 
                     required 
                     maxlength="50">
              <div class="form-text">Hanya huruf, angka, atau underscore. Min. 3 karakter.</div>
            </div>
          </div>

          <!-- Section Ubah Password (Opsional) -->
          <div class="p-3 bg-light rounded border mb-3">
            <h6 class="fw-bold mb-2">
              <i class="bi bi-key text-warning me-1"></i> Ganti Password (Opsional)
            </h6>
            <p class="small text-muted mb-3">
              Kosongkan kedua bidang berikut jika Anda tidak ingin mengubah password akun ini.
            </p>
            <div class="row g-3">
              <div class="col-md-6">
                <label for="password" class="form-label">Password Baru</label>
                <input type="password" 
                       class="form-control" 
                       id="password" 
                       name="password" 
                       placeholder="Kosongkan jika tetap" 
                       minlength="6">
              </div>

              <div class="col-md-6">
                <label for="konfirmasi_password" class="form-label">Konfirmasi Password Baru</label>
                <input type="password" 
                       class="form-control" 
                       id="konfirmasi_password" 
                       name="konfirmasi_password" 
                       placeholder="Ketik ulang password baru" 
                       minlength="6">
              </div>
            </div>
          </div>

          <div class="row g-3 mb-4">
            <div class="col-md-6">
              <label for="peran" class="form-label">
                Peran Pengguna <span class="text-danger">*</span>
              </label>
              <?php if ($isSelf): ?>
                <select class="form-select bg-light" disabled>
                  <option selected><?= $user['peran'] === 'super_admin' ? 'Super Admin' : ucfirst($user['peran']) ?> (Akun Anda Sendiri)</option>
                </select>
                <input type="hidden" name="peran" value="<?= e($user['peran']) ?>">
                <div class="form-text text-muted">
                  <i class="bi bi-info-circle me-1"></i>Anda tidak dapat mengubah peran akun Anda sendiri.
                </div>
              <?php else: ?>
                <select name="peran" id="peran" class="form-select" required>
                  <option value="petugas" <?= $form['peran'] === 'petugas' ? 'selected' : '' ?>>
                    Petugas (Pencatatan Meter & Monitoring)
                  </option>
                  <option value="admin" <?= $form['peran'] === 'admin' ? 'selected' : '' ?>>
                    Admin (Akses Penuh Seluruh Modul)
                  </option>
                  <?php if ($isSuperAdmin): ?>
                    <option value="super_admin" <?= $form['peran'] === 'super_admin' ? 'selected' : '' ?>>
                      Super Admin (Hierarki Tertinggi & Hak Akses Penuh Sistem)
                    </option>
                  <?php endif; ?>
                </select>
              <?php endif; ?>
            </div>

            <div class="col-md-6">
              <label for="status" class="form-label">
                Status Akun <span class="text-danger">*</span>
              </label>
              <select name="status" id="status" class="form-select" required <?= $isSelf ? 'disabled' : '' ?>>
                <option value="aktif" <?= $form['status'] === 'aktif' ? 'selected' : '' ?>>Aktif (Dapat Login)</option>
                <option value="nonaktif" <?= $form['status'] === 'nonaktif' ? 'selected' : '' ?>>Nonaktif (Akses Diblokir)</option>
              </select>
              <?php if ($isSelf): ?>
                <input type="hidden" name="status" value="aktif">
                <div class="form-text text-muted">Akun yang sedang aktif tidak dapat dinonaktifkan.</div>
              <?php endif; ?>
            </div>
          </div>

          <div class="small text-muted mb-4">
            <i class="bi bi-clock me-1"></i> Terdaftar sejak: <?= formatTanggal($user['created_at'], true) ?>
            <?php if (!empty($user['updated_at'])): ?>
              | Terakhir diperbarui: <?= formatTanggal($user['updated_at'], true) ?>
            <?php endif; ?>
          </div>

          <hr class="my-4">

          <div class="d-flex justify-content-end gap-2">
            <a href="<?= BASE_URL ?>/pengguna/index.php" class="btn btn-outline-secondary">
              Batal
            </a>
            <button type="submit" class="btn btn-primary">
              <i class="bi bi-check-lg"></i> Simpan Perubahan
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
