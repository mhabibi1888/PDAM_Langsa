<?php
/**
 * Tambah Pengguna Baru
 * Sistem Monitoring PDAM Tirta Keumueneng Kota Langsa
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

requireAdmin();

$pdo         = getDB();
$currentUser = getCurrentUser();
$isSuperAdmin = ($currentUser['peran'] === 'super_admin');
$allowedRoles = $isSuperAdmin ? ['super_admin', 'admin', 'petugas'] : ['admin', 'petugas'];

$errors = [];
$form   = [
    'nama_lengkap' => '',
    'username'     => '',
    'peran'        => 'petugas',
    'status'       => 'aktif',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCSRF($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Token keamanan CSRF tidak valid. Silakan coba lagi.';
    }

    $form['nama_lengkap'] = trim($_POST['nama_lengkap'] ?? '');
    $form['username']     = trim($_POST['username'] ?? '');
    $form['peran']        = trim($_POST['peran'] ?? 'petugas');
    $form['status']       = trim($_POST['status'] ?? 'aktif');
    $password             = $_POST['password'] ?? '';
    $konfirmasiPassword   = $_POST['konfirmasi_password'] ?? '';

    // Validasi input
    if (empty($form['nama_lengkap'])) {
        $errors[] = 'Nama lengkap wajib diisi.';
    }

    if (empty($form['username'])) {
        $errors[] = 'Username wajib diisi.';
    } elseif (!preg_match('/^[a-zA-Z0-9_]{3,30}$/', $form['username'])) {
        $errors[] = 'Username hanya boleh terdiri dari 3-30 karakter huruf, angka, atau garis bawah (_).';
    } else {
        // Cek keunikan username
        $stmtCek = $pdo->prepare("SELECT id FROM users WHERE username = ? LIMIT 1");
        $stmtCek->execute([$form['username']]);
        if ($stmtCek->fetch()) {
            $errors[] = 'Username "' . e($form['username']) . '" sudah digunakan oleh pengguna lain.';
        }
    }

    if (strlen($password) < 6) {
        $errors[] = 'Password minimal harus 6 karakter.';
    }

    if ($password !== $konfirmasiPassword) {
        $errors[] = 'Konfirmasi password tidak cocok dengan password.';
    }

    if (!in_array($form['peran'], $allowedRoles, true)) {
        $errors[] = 'Pilihan peran pengguna tidak valid atau Anda tidak memiliki izin menetapkannya.';
    }

    if (!in_array($form['status'], ['aktif', 'nonaktif'], true)) {
        $errors[] = 'Pilihan status akun tidak valid.';
    }

    // Simpan data jika valid
    if (empty($errors)) {
        $hashPassword = password_hash($password, PASSWORD_BCRYPT);

        $stmtInsert = $pdo->prepare("
            INSERT INTO users (nama_lengkap, username, password, peran, status)
            VALUES (?, ?, ?, ?, ?)
        ");
        $stmtInsert->execute([
            $form['nama_lengkap'],
            $form['username'],
            $hashPassword,
            $form['peran'],
            $form['status'],
        ]);

        $newUserId = (int)$pdo->lastInsertId();

        logActivity($pdo, 'Tambah Pengguna', "Menambahkan akun baru: {$form['username']} ({$form['peran']})");
        setFlash('success', "Pengguna baru '{$form['nama_lengkap']}' ({$form['username']}) berhasil ditambahkan.");
        redirect(BASE_URL . '/pengguna/index.php');
    }
}

$pageTitle   = 'Tambah Pengguna Baru';
$breadcrumbs = [
    ['label' => 'Administrasi', 'url' => '#'],
    ['label' => 'Pengguna', 'url' => BASE_URL . '/pengguna/index.php'],
    ['label' => 'Tambah', 'url' => '#'],
];

require_once __DIR__ . '/../includes/header.php';
?>

<!-- Page Header -->
<div class="page-header">
  <div>
    <h1 class="page-title">Tambah Pengguna Baru</h1>
    <p class="page-subtitle">
      Daftarkan akun administrator atau petugas operasional baru ke dalam sistem.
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
      <i class="bi bi-exclamation-triangle-fill"></i> Terdapat kesalahan pengisian data:
    </div>
    <ul class="mb-0 ps-3 small">
      <?php foreach ($errors as $err): ?>
        <li><?= e($err) ?></li>
      <?php endforeach; ?>
    </ul>
  </div>
<?php endif; ?>

<!-- Form Tambah Pengguna -->
<div class="row justify-content-center">
  <div class="col-lg-8">
    <div class="card shadow-sm">
      <div class="card-header">
        <h3 class="card-title">
          <i class="bi bi-person-fill-add text-primary"></i> Formulir Akun Pengguna
        </h3>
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
                     placeholder="contoh: Muhammad Rizky, S.T." 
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
                     placeholder="contoh: rizky_pdam" 
                     value="<?= e($form['username']) ?>" 
                     required 
                     maxlength="50">
              <div class="form-text">Hanya huruf, angka, atau underscore. Min. 3 karakter.</div>
            </div>
          </div>

          <div class="row g-3 mb-3">
            <div class="col-md-6">
              <label for="password" class="form-label">
                Password <span class="text-danger">*</span>
              </label>
              <input type="password" 
                     class="form-control" 
                     id="password" 
                     name="password" 
                     placeholder="Minimal 6 karakter" 
                     required 
                     minlength="6">
            </div>

            <div class="col-md-6">
              <label for="konfirmasi_password" class="form-label">
                Konfirmasi Password <span class="text-danger">*</span>
              </label>
              <input type="password" 
                     class="form-control" 
                     id="konfirmasi_password" 
                     name="konfirmasi_password" 
                     placeholder="Ketik ulang password" 
                     required 
                     minlength="6">
            </div>
          </div>

          <div class="row g-3 mb-4">
            <div class="col-md-6">
              <label for="peran" class="form-label">
                Peran Pengguna (Hak Akses) <span class="text-danger">*</span>
              </label>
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
            </div>

            <div class="col-md-6">
              <label for="status" class="form-label">
                Status Akun <span class="text-danger">*</span>
              </label>
              <select name="status" id="status" class="form-select" required>
                <option value="aktif" <?= $form['status'] === 'aktif' ? 'selected' : '' ?>>Aktif (Dapat Login)</option>
                <option value="nonaktif" <?= $form['status'] === 'nonaktif' ? 'selected' : '' ?>>Nonaktif (Akses Diblokir)</option>
              </select>
            </div>
          </div>

          <hr class="my-4">

          <div class="d-flex justify-content-end gap-2">
            <a href="<?= BASE_URL ?>/pengguna/index.php" class="btn btn-outline-secondary">
              Batal
            </a>
            <button type="submit" class="btn btn-primary">
              <i class="bi bi-save"></i> Simpan Pengguna
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
