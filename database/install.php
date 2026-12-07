<?php
/**
 * INSTALLER - Sistem Monitoring PDAM Tirta Keumueneng
 * Jalankan file ini sekali melalui browser untuk membuat database dan data awal.
 * URL: http://localhost/PDAM_Langsa/database/install.php
 *
 * PERINGATAN: Hapus atau amankan file ini setelah instalasi berhasil!
 */

// Konfigurasi database
define('INSTALL_HOST', 'localhost');
define('INSTALL_USER', 'root');
define('INSTALL_PASS', '');
define('INSTALL_DB',   'pdam_langsa');

// Akun awal yang akan dibuat
$akun_awal = [
    [
        'nama_lengkap' => 'Super Administrator',
        'username'     => 'superadmin',
        'password'     => 'superadmin123', // Akan di-hash
        'peran'        => 'super_admin',
        'status'       => 'aktif',
    ],
    [
        'nama_lengkap' => 'Administrator PDAM',
        'username'     => 'admin',
        'password'     => 'admin123',   // Akan di-hash
        'peran'        => 'admin',
        'status'       => 'aktif',
    ],
    [
        'nama_lengkap' => 'Petugas Lapangan',
        'username'     => 'petugas',
        'password'     => 'petugas123', // Akan di-hash
        'peran'        => 'petugas',
        'status'       => 'aktif',
    ],
];

$errors   = [];
$messages = [];

try {
    // 1. Koneksi ke MySQL tanpa memilih database
    $pdo = new PDO(
        'mysql:host=' . INSTALL_HOST . ';charset=utf8mb4',
        INSTALL_USER,
        INSTALL_PASS,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );

    // 2. Buat database jika belum ada
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `" . INSTALL_DB . "`
                DEFAULT CHARACTER SET utf8mb4
                COLLATE utf8mb4_unicode_ci");
    $pdo->exec("USE `" . INSTALL_DB . "`");
    $messages[] = "✅ Database '" . INSTALL_DB . "' siap.";

    // 3. Baca dan jalankan file SQL
    $sql_file = __DIR__ . '/pdam_langsa.sql';
    if (!file_exists($sql_file)) {
        throw new Exception("File SQL tidak ditemukan: " . $sql_file);
    }

    $sql = file_get_contents($sql_file);

    // Pisahkan per statement
    $statements = array_filter(
        array_map('trim', explode(';', $sql)),
        fn($s) => !empty($s)
    );

    foreach ($statements as $statement) {
        // Skip komentar kosong
        if (preg_match('/^--/', trim($statement))) continue;
        if (empty(trim($statement))) continue;
        try {
            $pdo->exec($statement);
        } catch (PDOException $e) {
            // Abaikan duplikat data saat reinstall
            if ($e->getCode() != '23000') {
                throw $e;
            }
        }
    }
    $messages[] = "✅ Struktur tabel dan data simulasi berhasil dibuat.";

    // 4. Update password pengguna dengan hash yang benar
    foreach ($akun_awal as $akun) {
        $hash = password_hash($akun['password'], PASSWORD_BCRYPT);

        // Cek apakah user sudah ada
        $stmt = $pdo->prepare("SELECT id FROM users WHERE username = ?");
        $stmt->execute([$akun['username']]);
        $existing = $stmt->fetch();

        if ($existing) {
            // Update password hash
            $upd = $pdo->prepare("UPDATE users SET password = ?, nama_lengkap = ?, peran = ?, status = ? WHERE username = ?");
            $upd->execute([$hash, $akun['nama_lengkap'], $akun['peran'], $akun['status'], $akun['username']]);
            $messages[] = "✅ Password akun '" . $akun['username'] . "' diperbarui dengan hash yang benar.";
        } else {
            // Insert baru
            $ins = $pdo->prepare("INSERT INTO users (nama_lengkap, username, password, peran, status) VALUES (?,?,?,?,?)");
            $ins->execute([$akun['nama_lengkap'], $akun['username'], $hash, $akun['peran'], $akun['status']]);
            $messages[] = "✅ Akun '" . $akun['username'] . "' berhasil dibuat.";
        }
    }

    $messages[] = "🎉 Instalasi selesai! Silakan <a href='../login.php'>login</a>.";

} catch (PDOException $e) {
    $errors[] = "❌ Error database: " . $e->getMessage();
} catch (Exception $e) {
    $errors[] = "❌ Error: " . $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Instalasi PDAM Langsa</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-8">
            <div class="card shadow">
                <div class="card-header bg-primary text-white">
                    <h4 class="mb-0">🔧 Installer — Sistem Monitoring PDAM Tirta Keumueneng</h4>
                </div>
                <div class="card-body">
                    <?php foreach ($errors as $e): ?>
                        <div class="alert alert-danger"><?= $e ?></div>
                    <?php endforeach; ?>
                    <?php foreach ($messages as $m): ?>
                        <p><?= $m ?></p>
                    <?php endforeach; ?>

                    <?php if (empty($errors)): ?>
                    <hr>
                    <h5>Akun Awal Sistem</h5>
                    <table class="table table-bordered">
                        <thead class="table-light"><tr><th>Username</th><th>Password</th><th>Peran</th></tr></thead>
                        <tbody>
                            <?php foreach ($akun_awal as $a): ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($a['username']) ?></strong></td>
                                <td><code><?= htmlspecialchars($a['password']) ?></code></td>
                                <td><?= htmlspecialchars($a['peran']) ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <div class="alert alert-warning">
                        <strong>⚠️ Penting:</strong> Segera ubah password default setelah login pertama!
                        Amankan atau hapus file <code>database/install.php</code> setelah instalasi selesai.
                    </div>
                    <a href="../login.php" class="btn btn-primary">Masuk ke Aplikasi</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>
</body>
</html>
