<?php
/**
 * SCRIPT MIGRASI / UPDATE ROLE SUPER ADMIN
 * Sistem Monitoring PDAM Tirta Keumueneng Kota Langsa
 *
 * Akses file ini via browser:
 * http://localhost/PDAM_Langsa/database/migrasi_super_admin.php
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

$messages = [];
$errors   = [];

$superadminData = [
    'nama_lengkap' => 'Super Administrator',
    'username'     => 'superadmin',
    'password'     => 'superadmin123',
    'peran'        => 'super_admin',
    'status'       => 'aktif',
];

try {
    $pdo = getDB();

    // 1. Perbarui kolom enum peran pada tabel users
    $pdo->exec("ALTER TABLE `users` 
                MODIFY COLUMN `peran` ENUM('super_admin','admin','petugas','masyarakat') 
                NOT NULL DEFAULT 'masyarakat'");
    $messages[] = "✅ Kolom <code>peran</code> pada tabel <code>users</code> berhasil diperbarui dengan opsi <code>super_admin</code>.";

    // 2. Periksa akun superadmin
    $stmt = $pdo->prepare("SELECT id, username FROM users WHERE username = ? LIMIT 1");
    $stmt->execute([$superadminData['username']]);
    $existing = $stmt->fetch();

    $hash = password_hash($superadminData['password'], PASSWORD_BCRYPT);

    if ($existing) {
        $upd = $pdo->prepare("UPDATE users SET password = ?, peran = 'super_admin', status = 'aktif' WHERE id = ?");
        $upd->execute([$hash, $existing['id']]);
        $messages[] = "✅ Akun <strong>{$superadminData['username']}</strong> sudah ada dan peran serta kata sandi diperbarui menjadi <strong>super_admin</strong>.";
    } else {
        $ins = $pdo->prepare("INSERT INTO users (nama_lengkap, username, password, peran, status) VALUES (?, ?, ?, ?, ?)");
        $ins->execute([
            $superadminData['nama_lengkap'],
            $superadminData['username'],
            $hash,
            $superadminData['peran'],
            $superadminData['status'],
        ]);
        $messages[] = "✅ Akun baru <strong>{$superadminData['username']}</strong> berhasil dibuat dengan peran <strong>super_admin</strong>.";
    }

} catch (Exception $e) {
    $errors[] = $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Migrasi Role Super Admin — <?= e(APP_NAME) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
</head>
<body class="bg-light py-5">
<div class="container">
    <div class="row justify-content-center">
        <div class="col-md-7">
            <div class="card shadow-sm border-0">
                <div class="card-header bg-dark text-white py-3">
                    <h5 class="mb-0"><i class="bi bi-shield-shaded text-warning me-2"></i>Migrasi Role Super Admin</h5>
                </div>
                <div class="card-body p-4">
                    <?php if (!empty($errors)): ?>
                        <div class="alert alert-danger">
                            <h6><i class="bi bi-x-circle me-1"></i> Terjadi Kesalahan:</h6>
                            <ul class="mb-0">
                                <?php foreach ($errors as $err): ?>
                                    <li><?= htmlspecialchars($err) ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>

                    <?php foreach ($messages as $msg): ?>
                        <div class="alert alert-success d-flex align-items-center mb-2">
                            <div><?= $msg ?></div>
                        </div>
                    <?php endforeach; ?>

                    <?php if (empty($errors)): ?>
                        <div class="card bg-light border my-3">
                            <div class="card-body">
                                <h6 class="fw-bold mb-3"><i class="bi bi-key-fill text-primary me-1"></i> Kredensial Login Super Admin</h6>
                                <table class="table table-sm table-borderless mb-0">
                                    <tr>
                                        <td style="width: 120px;">Username</td>
                                        <td>: <strong><?= htmlspecialchars($superadminData['username']) ?></strong></td>
                                    </tr>
                                    <tr>
                                        <td>Password</td>
                                        <td>: <code><?= htmlspecialchars($superadminData['password']) ?></code></td>
                                    </tr>
                                    <tr>
                                        <td>Peran (Role)</td>
                                        <td>: <span class="badge bg-dark"><i class="bi bi-shield-shaded text-warning me-1"></i>Super Admin</span></td>
                                    </tr>
                                </table>
                            </div>
                        </div>

                        <div class="alert alert-warning small">
                            <i class="bi bi-exclamation-triangle-fill me-1"></i> 
                            Demi keamanan, segera ganti kata sandi setelah berhasil login melalui menu <strong>Profil Saya</strong>.
                        </div>

                        <div class="d-flex justify-content-between mt-4">
                            <a href="../login.php" class="btn btn-primary">
                                <i class="bi bi-box-arrow-in-right me-1"></i> Menuju Halaman Login
                            </a>
                            <a href="../pengguna/index.php" class="btn btn-outline-secondary">
                                Kelola Pengguna
                            </a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>
</body>
</html>

