
<?php
/**
 * Contoh Konfigurasi Koneksi Database
 * Sistem Monitoring PDAM Tirta Keumueneng Kota Langsa
 */

define('DB_HOST', 'localhost');
define('DB_NAME', 'pdam_langsa');
define('DB_USER', 'your_database_user');
define('DB_PASS', 'your_database_password');
define('DB_CHAR', 'utf8mb4');

function getDB(): PDO
{
    static $pdo = null;

    if ($pdo === null) {
        $dsn = sprintf(
            'mysql:host=%s;dbname=%s;charset=%s',
            DB_HOST,
            DB_NAME,
            DB_CHAR
        );

        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '+07:00'",
        ];

        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            error_log('Database connection failed: ' . $e->getMessage());
            die('Gagal terhubung ke database. Periksa konfigurasi database.');
        }
    }

    return $pdo;
}
