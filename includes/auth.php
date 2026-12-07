<?php
/**
 * Fungsi Autentikasi & Otorisasi
 * Sistem Monitoring PDAM Tirta Keumueneng Kota Langsa
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';

/**
 * Periksa apakah pengguna sudah login
 */
function isLoggedIn(): bool
{
    return !empty($_SESSION['user_id']) && !empty($_SESSION['peran']);
}

/**
 * Wajib login — redirect ke halaman login jika belum
 */
function requireLogin(): void
{
    if (!isLoggedIn()) {
        redirect(BASE_URL . '/login.php?ref=' . urlencode($_SERVER['REQUEST_URI']));
    }
}

/**
 * Periksa apakah pengguna adalah Super Admin
 */
function isSuperAdmin(): bool
{
    return isLoggedIn() && (($_SESSION['peran'] ?? '') === 'super_admin');
}

/**
 * Periksa apakah pengguna adalah Admin atau Super Admin
 */
function isAdmin(): bool
{
    return isLoggedIn() && in_array($_SESSION['peran'] ?? '', ['super_admin', 'admin'], true);
}

/**
 * Wajib admin / super admin — redirect ke dashboard jika bukan
 */
function requireAdmin(): void
{
    requireLogin();
    if (!isAdmin()) {
        setFlash('danger', 'Anda tidak memiliki akses ke halaman ini.');
        redirect(BASE_URL . '/dashboard.php');
    }
}

/**
 * Wajib Super Admin — redirect jika bukan super admin
 */
function requireSuperAdmin(): void
{
    requireLogin();
    if (!isSuperAdmin()) {
        setFlash('danger', 'Akses khusus Super Administrator.');
        redirect(BASE_URL . '/dashboard.php');
    }
}

/**
 * Ambil data pengguna yang sedang login
 */
function getCurrentUser(): array
{
    return [
        'id'           => $_SESSION['user_id']    ?? 0,
        'username'     => $_SESSION['username']   ?? '',
        'nama_lengkap' => $_SESSION['nama_lengkap'] ?? '',
        'peran'        => $_SESSION['peran']       ?? '',
    ];
}

/**
 * Proses login pengguna
 * @return bool|string true jika berhasil, pesan error jika gagal
 */
function doLogin(string $username, string $password): bool|string
{
    if (empty($username) || empty($password)) {
        return 'Username dan password wajib diisi.';
    }

    $pdo  = getDB();
    $stmt = $pdo->prepare(
        "SELECT id, nama_lengkap, username, password, peran, status
         FROM users WHERE username = ? LIMIT 1"
    );
    $stmt->execute([trim($username)]);
    $user = $stmt->fetch();

    if (!$user) {
        return 'Username atau password salah.';
    }

    if ($user['status'] !== 'aktif') {
        return 'Akun Anda tidak aktif. Hubungi administrator.';
    }

    if (!password_verify($password, $user['password'])) {
        return 'Username atau password salah.';
    }

    // Regenerate session ID untuk keamanan
    session_regenerate_id(true);

    $_SESSION['user_id']      = $user['id'];
    $_SESSION['username']     = $user['username'];
    $_SESSION['nama_lengkap'] = $user['nama_lengkap'];
    $_SESSION['peran']        = $user['peran'];

    // Log aktivitas
    logActivity($pdo, 'Login', 'Pengguna berhasil masuk ke sistem');

    return true;
}

/**
 * Proses logout
 */
function doLogout(): void
{
    if (isLoggedIn()) {
        try {
            logActivity(getDB(), 'Logout', 'Pengguna keluar dari sistem');
        } catch (Exception $e) {
            // Abaikan error saat logout
        }
    }

    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(), '', time() - 42000,
            $params['path'], $params['domain'],
            $params['secure'], $params['httponly']
        );
    }

    session_destroy();
    redirect(BASE_URL . '/login.php');
}
