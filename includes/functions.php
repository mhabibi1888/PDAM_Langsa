<?php
/**
 * Fungsi Utilitas Umum
 * Sistem Monitoring PDAM Tirta Keumueneng Kota Langsa
 */

require_once __DIR__ . '/../config/config.php';

// ─── Redirect & Flash ─────────────────────────────────────────────────────────

function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

function setFlash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function getFlash(): ?array
{
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $flash;
}

// ─── CSRF ─────────────────────────────────────────────────────────────────────

function generateCSRF(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function validateCSRF(?string $token): bool
{
    if (empty($token) || empty($_SESSION['csrf_token'])) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

function csrfField(): string
{
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(generateCSRF()) . '">';
}

// ─── Output Sanitize ──────────────────────────────────────────────────────────

function e(mixed $value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// ─── Format ───────────────────────────────────────────────────────────────────

function formatRupiah(float|int|null $angka): string
{
    if ($angka === null) return 'Rp 0';
    return 'Rp ' . number_format((float)$angka, 0, ',', '.');
}

function formatM3(float|int|null $angka): string
{
    if ($angka === null) return '0,00 m³';
    return number_format((float)$angka, 2, ',', '.') . ' m³';
}

function formatTanggal(?string $tanggal, bool $panjang = false): string
{
    if (empty($tanggal)) return '-';
    $ts    = strtotime($tanggal);
    $bulan = NAMA_BULAN[(int)date('n', $ts)];
    if ($panjang) {
        return date('d', $ts) . ' ' . $bulan . ' ' . date('Y', $ts);
    }
    return date('d', $ts) . ' ' . substr($bulan, 0, 3) . ' ' . date('Y', $ts);
}

function formatPeriode(int $bulan, int $tahun): string
{
    return (NAMA_BULAN[$bulan] ?? 'Bulan ' . $bulan) . ' ' . $tahun;
}

function getNamaBulan(int $bulan): string
{
    return NAMA_BULAN[$bulan] ?? '';
}

function formatAngkaMeter(float|int|null $angka): string
{
    if ($angka === null) return '0,00';
    return number_format((float)$angka, 2, ',', '.');
}

// ─── Nomor Dokumen ────────────────────────────────────────────────────────────

/**
 * Generate nomor pelanggan: LGS-00001
 */
function generateNomorPelanggan(PDO $pdo): string
{
    $stmt = $pdo->query("SELECT nomor_pelanggan FROM pelanggan ORDER BY id DESC LIMIT 1");
    $last = $stmt->fetchColumn();

    if ($last) {
        $num = (int)substr($last, strrpos($last, '-') + 1) + 1;
    } else {
        $num = 1;
    }

    return PREFIX_PELANGGAN . '-' . str_pad($num, 5, '0', STR_PAD_LEFT);
}

/**
 * Generate nomor pencatatan: PC-2025-10-001
 */
function generateNomorPencatatan(PDO $pdo, int $bulan, int $tahun): string
{
    $prefix = PREFIX_PENCATATAN . '-' . $tahun . '-' . str_pad($bulan, 2, '0', STR_PAD_LEFT) . '-';
    $stmt   = $pdo->prepare(
        "SELECT nomor_pencatatan FROM pencatatan_meter
         WHERE periode_bulan = ? AND periode_tahun = ?
         ORDER BY id DESC LIMIT 1"
    );
    $stmt->execute([$bulan, $tahun]);
    $last = $stmt->fetchColumn();

    if ($last) {
        $num = (int)substr($last, strrpos($last, '-') + 1) + 1;
    } else {
        $num = 1;
    }

    return $prefix . str_pad($num, 3, '0', STR_PAD_LEFT);
}

/**
 * Generate nomor tagihan: TGH-202510-001
 */
function generateNomorTagihan(PDO $pdo, int $bulan, int $tahun): string
{
    $prefix = PREFIX_TAGIHAN . '-' . $tahun . str_pad($bulan, 2, '0', STR_PAD_LEFT) . '-';
    $stmt   = $pdo->prepare(
        "SELECT nomor_tagihan FROM tagihan
         WHERE periode_bulan = ? AND periode_tahun = ?
         ORDER BY id DESC LIMIT 1"
    );
    $stmt->execute([$bulan, $tahun]);
    $last = $stmt->fetchColumn();

    if ($last) {
        $num = (int)substr($last, strrpos($last, '-') + 1) + 1;
    } else {
        $num = 1;
    }

    return $prefix . str_pad($num, 3, '0', STR_PAD_LEFT);
}

// ─── Perhitungan Tagihan ──────────────────────────────────────────────────────

/**
 * Hitung biaya pemakaian berdasarkan tarif blok bertingkat
 * Mengembalikan array: biaya_pemakaian, biaya_admin, biaya_beban, total
 */
function hitungTagihan(float $pemakaian, array $golongan): array
{
    $biaya = 0.0;
    $sisa  = $pemakaian;

    // Blok 1: 0 s/d batas_blok_1
    $blok1 = min($sisa, $golongan['batas_blok_1']);
    $biaya += $blok1 * $golongan['tarif_blok_1'];
    $sisa  -= $blok1;

    // Blok 2: batas_blok_1+1 s/d batas_blok_2
    if ($sisa > 0) {
        $batas2 = $golongan['batas_blok_2'] - $golongan['batas_blok_1'];
        $blok2  = min($sisa, $batas2);
        $biaya += $blok2 * $golongan['tarif_blok_2'];
        $sisa  -= $blok2;
    }

    // Blok 3: di atas batas_blok_2
    if ($sisa > 0) {
        $biaya += $sisa * $golongan['tarif_blok_3'];
    }

    $biaya_admin  = (float)$golongan['biaya_admin'];
    $biaya_beban  = (float)$golongan['biaya_beban'];
    $total        = $biaya + $biaya_admin + $biaya_beban;

    return [
        'biaya_pemakaian' => round($biaya, 2),
        'biaya_admin'     => $biaya_admin,
        'biaya_beban'     => $biaya_beban,
        'total_tagihan'   => round($total, 2),
    ];
}

// ─── Monitoring ───────────────────────────────────────────────────────────────

/**
 * Hitung persentase perubahan pemakaian
 */
function hitungPersentasePerubahan(float $sekarang, float $sebelumnya): ?float
{
    if ($sebelumnya <= 0) return null;
    return round((($sekarang - $sebelumnya) / $sebelumnya) * 100, 1);
}

/**
 * Periksa apakah pemakaian memicu peringatan
 */
function isPeringatan(float $sekarang, float $sebelumnya): bool
{
    if ($sebelumnya < MIN_PEMAKAIAN_SEBELUMNYA) return false;
    $pct = hitungPersentasePerubahan($sekarang, $sebelumnya);
    return $pct !== null && $pct >= THRESHOLD_KENAIKAN;
}

// ─── Log Aktivitas ────────────────────────────────────────────────────────────

function logActivity(PDO $pdo, string $aksi, string $keterangan = ''): void
{
    try {
        $userId = $_SESSION['user_id'] ?? null;
        $ip     = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';

        $stmt = $pdo->prepare(
            "INSERT INTO aktivitas_pengguna (user_id, aksi, keterangan, ip_address)
             VALUES (?, ?, ?, ?)"
        );
        $stmt->execute([$userId, $aksi, $keterangan, $ip]);
    } catch (Throwable $e) {
        error_log('logActivity error: ' . $e->getMessage());
    }
}

// ─── Pagination ───────────────────────────────────────────────────────────────

function getPagination(PDO $pdo, string $countQuery, array $params, int $perPage = 15): array
{
    $stmt = $pdo->prepare($countQuery);
    $stmt->execute($params);
    $total = (int)$stmt->fetchColumn();

    $page    = max(1, (int)($_GET['page'] ?? 1));
    $pages   = max(1, (int)ceil($total / $perPage));
    $page    = min($page, $pages);
    $offset  = ($page - 1) * $perPage;

    return compact('total', 'page', 'pages', 'perPage', 'offset');
}

function renderPagination(array $pag, string $baseUrl = ''): string
{
    if ($pag['pages'] <= 1) return '';

    $qs = $_GET;
    unset($qs['page']);
    $base = $baseUrl ?: (strtok($_SERVER['REQUEST_URI'], '?'));
    $qStr = http_build_query($qs);

    $html  = '<nav aria-label="Navigasi halaman"><ul class="pagination pagination-sm mb-0">';

    // Prev
    if ($pag['page'] > 1) {
        $qs['page'] = $pag['page'] - 1;
        $html .= '<li class="page-item"><a class="page-link" href="' . $base . '?' . http_build_query($qs) . '">‹</a></li>';
    } else {
        $html .= '<li class="page-item disabled"><span class="page-link">‹</span></li>';
    }

    // Pages
    $start = max(1, $pag['page'] - 2);
    $end   = min($pag['pages'], $pag['page'] + 2);

    if ($start > 1) {
        $qs['page'] = 1;
        $html .= '<li class="page-item"><a class="page-link" href="' . $base . '?' . http_build_query($qs) . '">1</a></li>';
        if ($start > 2) $html .= '<li class="page-item disabled"><span class="page-link">…</span></li>';
    }

    for ($i = $start; $i <= $end; $i++) {
        $qs['page'] = $i;
        $active = $i === $pag['page'] ? ' active' : '';
        $html .= '<li class="page-item' . $active . '"><a class="page-link" href="' . $base . '?' . http_build_query($qs) . '">' . $i . '</a></li>';
    }

    if ($end < $pag['pages']) {
        if ($end < $pag['pages'] - 1) $html .= '<li class="page-item disabled"><span class="page-link">…</span></li>';
        $qs['page'] = $pag['pages'];
        $html .= '<li class="page-item"><a class="page-link" href="' . $base . '?' . http_build_query($qs) . '">' . $pag['pages'] . '</a></li>';
    }

    // Next
    if ($pag['page'] < $pag['pages']) {
        $qs['page'] = $pag['page'] + 1;
        $html .= '<li class="page-item"><a class="page-link" href="' . $base . '?' . http_build_query($qs) . '">›</a></li>';
    } else {
        $html .= '<li class="page-item disabled"><span class="page-link">›</span></li>';
    }

    $html .= '</ul></nav>';
    return $html;
}

// ─── Export CSV ───────────────────────────────────────────────────────────────

function exportCSV(array $headers, array $rows, string $filename): void
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');

    $out = fopen('php://output', 'w');
    // BOM untuk Excel
    fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF));
    fputcsv($out, $headers, ';');
    foreach ($rows as $row) {
        fputcsv($out, $row, ';');
    }
    fclose($out);
    exit;
}

// ─── Status Badge ─────────────────────────────────────────────────────────────

function badgeStatus(string $status): string
{
    return match ($status) {
        'aktif'       => '<span class="badge bg-success">Aktif</span>',
        'nonaktif'    => '<span class="badge bg-secondary">Nonaktif</span>',
        'lunas'       => '<span class="badge bg-success">Lunas</span>',
        'belum_lunas' => '<span class="badge bg-danger">Belum Lunas</span>',
        default       => '<span class="badge bg-light text-dark">' . e($status) . '</span>',
    };
}

function badgePeran(string $peran): string
{
    return match ($peran) {
        'super_admin' => '<span class="badge bg-dark" style="border: 1px solid rgba(255,193,7,0.5);"><i class="bi bi-shield-shaded text-warning me-1"></i>Super Admin</span>',
        'admin'       => '<span class="badge bg-danger"><i class="bi bi-shield-lock me-1"></i>Admin</span>',
        'petugas'     => '<span class="badge bg-info"><i class="bi bi-person-badge me-1"></i>Petugas</span>',
        default       => '<span class="badge bg-secondary">' . e($peran) . '</span>',
    };
}

/**
 * Cari pelanggan berdasarkan Nomor Pelanggan, ID Pelanggan, atau Nama
 */
function findPelangganByKeyword(PDO $pdo, string $keyword, int $limit = 5): array
{
    $keyword = trim($keyword);
    if ($keyword === '') {
        return [];
    }
    $like = '%' . $keyword . '%';
    $stmt = $pdo->prepare(
        "SELECT id, nomor_pelanggan, nama_pelanggan, status
         FROM pelanggan
         WHERE nomor_pelanggan LIKE ?
            OR nama_pelanggan LIKE ?
            OR CAST(id AS CHAR) = ?
         ORDER BY (nomor_pelanggan = ?) DESC, id ASC
         LIMIT " . (int)$limit
    );
    $stmt->execute([$like, $like, $keyword, $keyword]);
    return $stmt->fetchAll();
}
