<?php
/**
 * Cek Tagihan Publik
 * Halaman publik untuk masyarakat mengecek tagihan air PDAM
 * Tidak memerlukan login
 */
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';

$result = null;
$error = '';
$nomor = trim($_GET['nomor'] ?? '');

if ($nomor !== '') {
    $pdo = getDB();
    
    // Cari pelanggan
    $stmt = $pdo->prepare(
        "SELECT p.*, g.kode_golongan, g.nama_golongan
         FROM pelanggan p
         JOIN golongan_tarif g ON g.id = p.golongan_id
         WHERE p.nomor_pelanggan = ? AND p.status = 'aktif'
         LIMIT 1"
    );
    $stmt->execute([$nomor]);
    $pelanggan = $stmt->fetch();
    
    if (!$pelanggan) {
        $error = 'Nomor pelanggan tidak ditemukan atau tidak aktif.';
    } else {
        // Ambil tagihan terbaru (3 bulan terakhir)
        $stmtTagihan = $pdo->prepare(
            "SELECT t.*, pm.meter_lalu, pm.meter_kini, pm.pemakaian
             FROM tagihan t
             LEFT JOIN pencatatan_meter pm ON pm.pelanggan_id = t.pelanggan_id
               AND pm.periode_bulan = t.periode_bulan AND pm.periode_tahun = t.periode_tahun
             WHERE t.pelanggan_id = ?
             ORDER BY t.periode_tahun DESC, t.periode_bulan DESC
             LIMIT 6"
        );
        $stmtTagihan->execute([$pelanggan['id']]);
        $tagihan = $stmtTagihan->fetchAll();
        
        $result = [
            'pelanggan' => $pelanggan,
            'tagihan'   => $tagihan,
        ];
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cek Tagihan — PERUMDA Air Minum Tirta Keumueneng Kota Langsa</title>
    <!-- Favicon -->
    <link rel="icon" type="image/jpeg" href="<?= BASE_URL ?>/assets/img/logo.jpg">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary: #1e40af;
            --primary-dark: #1e3a5f;
            --primary-light: #dbeafe;
            --accent: #0ea5e9;
            --success: #16a34a;
            --danger: #dc2626;
        }

        * { box-sizing: border-box; }
        
        body {
            font-family: 'Inter', sans-serif;
            background: #f1f5f9;
            color: #1e293b;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }

        /* Navbar */
        .public-navbar {
            background: linear-gradient(135deg, var(--primary-dark) 0%, var(--primary) 100%);
            padding: .75rem 0;
            box-shadow: 0 4px 6px -1px rgba(0,0,0,.1);
        }

        .public-navbar .container {
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .navbar-brand-custom {
            display: flex;
            align-items: center;
            gap: .6rem;
            color: #fff;
            text-decoration: none;
            font-weight: 700;
            font-size: .9rem;
        }

        .navbar-brand-custom .brand-icon-pub {
            width: 38px;
            height: 38px;
            border-radius: 10px;
            background: rgba(255,255,255,0.15);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.2rem;
            backdrop-filter: blur(4px);
        }

        .navbar-brand-custom .brand-name-text {
            font-size: .85rem;
            line-height: 1.2;
        }

        .navbar-brand-custom .brand-sub-text {
            font-size: .68rem;
            font-weight: 400;
            opacity: .75;
            display: block;
        }

        .nav-actions a {
            color: rgba(255,255,255,.85);
            text-decoration: none;
            font-size: .82rem;
            font-weight: 500;
            padding: .4rem .8rem;
            border-radius: 8px;
            transition: all .2s ease;
            display: inline-flex;
            align-items: center;
            gap: .3rem;
        }

        .nav-actions a:hover {
            background: rgba(255,255,255,.12);
            color: #fff;
        }

        /* Hero */
        .hero-section {
            background: linear-gradient(165deg, var(--primary-dark) 0%, var(--primary) 40%, var(--accent) 100%);
            color: #fff;
            padding: 2.5rem 0 3.5rem;
            text-align: center;
            position: relative;
            overflow: hidden;
        }

        .hero-section::before {
            content: '';
            position: absolute;
            width: 500px;
            height: 500px;
            background: radial-gradient(circle, rgba(255,255,255,.06) 0%, transparent 70%);
            top: -40%;
            right: -10%;
            pointer-events: none;
        }

        .hero-section::after {
            content: '';
            position: absolute;
            width: 300px;
            height: 300px;
            background: radial-gradient(circle, rgba(0,229,255,.08) 0%, transparent 70%);
            bottom: -30%;
            left: -5%;
            pointer-events: none;
        }

        .hero-section h1 {
            font-size: 1.8rem;
            font-weight: 800;
            margin-bottom: .4rem;
            position: relative;
            z-index: 1;
        }

        .hero-section p {
            font-size: .92rem;
            opacity: .85;
            position: relative;
            z-index: 1;
        }

        .hero-icon {
            font-size: 3rem;
            margin-bottom: 1rem;
            display: block;
            filter: drop-shadow(0 0 20px rgba(255,255,255,.2));
            position: relative;
            z-index: 1;
        }

        /* Search Form Card */
        .search-card {
            background: #fff;
            border-radius: 16px;
            box-shadow: 0 10px 40px rgba(0,0,0,.08);
            padding: 2rem;
            margin-top: -2rem;
            position: relative;
            z-index: 2;
        }

        .search-card .form-control {
            border: 2px solid #e2e8f0;
            border-radius: 12px;
            padding: .75rem 1rem .75rem 3rem;
            font-size: .95rem;
            transition: all .2s ease;
        }

        .search-card .form-control:focus {
            border-color: var(--primary);
            box-shadow: 0 0 0 4px rgba(30,64,175,.1);
        }

        .search-card .input-icon {
            position: absolute;
            left: 1rem;
            top: 50%;
            transform: translateY(-50%);
            font-size: 1.1rem;
            color: #94a3b8;
        }

        .search-card .btn-search {
            background: linear-gradient(135deg, var(--primary), var(--accent));
            border: none;
            border-radius: 12px;
            padding: .75rem 1.5rem;
            color: #fff;
            font-weight: 600;
            font-size: .9rem;
            transition: all .3s ease;
        }

        .search-card .btn-search:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(30,64,175,.3);
        }

        /* Result Cards */
        .pelanggan-info-card {
            background: linear-gradient(135deg, var(--primary-dark), var(--primary));
            border-radius: 16px;
            color: #fff;
            padding: 1.5rem;
            position: relative;
            overflow: hidden;
        }

        .pelanggan-info-card::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -20%;
            width: 200px;
            height: 200px;
            background: radial-gradient(circle, rgba(255,255,255,.08) 0%, transparent 70%);
        }

        .pelanggan-info-card .info-label {
            font-size: .7rem;
            text-transform: uppercase;
            letter-spacing: .06em;
            opacity: .7;
            margin-bottom: .1rem;
        }

        .pelanggan-info-card .info-value {
            font-size: .9rem;
            font-weight: 600;
        }

        .tagihan-card {
            background: #fff;
            border-radius: 12px;
            border: 1px solid #e2e8f0;
            overflow: hidden;
            transition: all .2s ease;
        }

        .tagihan-card:hover {
            box-shadow: 0 4px 12px rgba(0,0,0,.08);
        }

        .tagihan-card .tagihan-header {
            padding: .75rem 1rem;
            background: #f8fafc;
            border-bottom: 1px solid #e2e8f0;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .tagihan-card .tagihan-body {
            padding: 1rem;
        }

        .tagihan-card .tagihan-amount {
            font-size: 1.2rem;
            font-weight: 700;
            color: var(--primary-dark);
        }

        .badge-lunas {
            background: #dcfce7;
            color: #166534;
            font-size: .72rem;
            font-weight: 600;
            padding: .3rem .6rem;
            border-radius: 6px;
        }

        .badge-belum {
            background: #fee2e2;
            color: #991b1b;
            font-size: .72rem;
            font-weight: 600;
            padding: .3rem .6rem;
            border-radius: 6px;
        }

        /* Footer */
        .public-footer {
            background: var(--primary-dark);
            color: rgba(255,255,255,.6);
            padding: 1.5rem 0;
            font-size: .8rem;
            text-align: center;
            margin-top: auto;
        }

        .public-footer a {
            color: rgba(255,255,255,.8);
            text-decoration: none;
        }

        /* Error Card */
        .error-card {
            background: #fff5f5;
            border: 1px solid #fecaca;
            border-left: 4px solid #ef4444;
            border-radius: 12px;
            padding: 1.25rem;
            display: flex;
            align-items: center;
            gap: .75rem;
        }

        .error-card i {
            font-size: 1.5rem;
            color: #ef4444;
        }

        /* Empty state */
        .empty-tagihan {
            text-align: center;
            padding: 2rem;
            color: #64748b;
        }

        .empty-tagihan i {
            font-size: 3rem;
            opacity: .3;
            display: block;
            margin-bottom: .75rem;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .hero-section { padding: 1.5rem 0 2.5rem; }
            .hero-section h1 { font-size: 1.3rem; }
            .search-card { padding: 1.25rem; }
        }
    </style>
</head>
<body>

<!-- Navbar -->
<nav class="public-navbar">
    <div class="container">
        <a href="<?= BASE_URL ?>" class="navbar-brand-custom">
            <span class="brand-icon-pub" style="background: #fff; padding: 2px;">
                <img src="<?= BASE_URL ?>/assets/img/logo.jpg" alt="Logo PERUMDA AM" style="width: 100%; height: 100%; object-fit: contain; border-radius: inherit;">
            </span>
            <span>
                <span class="brand-name-text">PERUMDA Air Minum</span>
                <span class="brand-sub-text">Tirta Keumueneng Kota Langsa</span>
            </span>
        </a>
        <div class="nav-actions">
            <a href="<?= BASE_URL ?>/login.php">
                <i class="bi bi-box-arrow-in-right"></i> Login
            </a>
            <a href="<?= BASE_URL ?>/register.php">
                <i class="bi bi-person-plus"></i> Daftar
            </a>
        </div>
    </div>
</nav>

<!-- Hero Section -->
<section class="hero-section">
    <div class="container">
        <i class="bi bi-receipt hero-icon"></i>
        <h1>Cek Tagihan Air PDAM</h1>
        <p>Masukkan nomor pelanggan untuk melihat informasi tagihan Anda</p>
    </div>
</section>

<!-- Main Content -->
<main class="container" style="max-width: 720px;">

    <!-- Search Card -->
    <div class="search-card">
        <form method="GET" action="">
            <label class="form-label fw-600 mb-2" style="font-size:.85rem;">
                <i class="bi bi-hash text-primary me-1"></i> Nomor Pelanggan
            </label>
            <div class="d-flex gap-2">
                <div class="flex-grow-1 position-relative">
                    <i class="bi bi-search input-icon"></i>
                    <input type="text"
                           class="form-control"
                           name="nomor"
                           value="<?= htmlspecialchars($nomor) ?>"
                           placeholder="Contoh: LGS-00001"
                           required
                           autofocus>
                </div>
                <button type="submit" class="btn-search">
                    <i class="bi bi-search me-1"></i> Cek
                </button>
            </div>
            <div class="form-text mt-2" style="font-size:.75rem;">
                <i class="bi bi-info-circle me-1"></i>
                Nomor pelanggan tertera di kartu pelanggan atau bukti pembayaran Anda.
            </div>
        </form>
    </div>

    <!-- Error Message -->
    <?php if ($error): ?>
        <div class="error-card mt-4">
            <i class="bi bi-exclamation-triangle-fill"></i>
            <div>
                <div class="fw-600" style="font-size:.9rem;">Tidak Ditemukan</div>
                <div style="font-size:.82rem; color:#991b1b;"><?= htmlspecialchars($error) ?></div>
            </div>
        </div>
    <?php endif; ?>

    <!-- Results -->
    <?php if ($result): ?>
        <?php $pel = $result['pelanggan']; ?>

        <!-- Pelanggan Info -->
        <div class="pelanggan-info-card mt-4">
            <div class="row g-3">
                <div class="col-sm-6">
                    <div class="info-label">Nomor Pelanggan</div>
                    <div class="info-value font-monospace"><?= htmlspecialchars($pel['nomor_pelanggan']) ?></div>
                </div>
                <div class="col-sm-6">
                    <div class="info-label">Nama Pelanggan</div>
                    <div class="info-value"><?= htmlspecialchars($pel['nama_pelanggan']) ?></div>
                </div>
                <div class="col-sm-6">
                    <div class="info-label">Alamat</div>
                    <div class="info-value" style="font-size:.82rem;"><?= htmlspecialchars($pel['alamat']) ?></div>
                </div>
                <div class="col-sm-3">
                    <div class="info-label">Golongan</div>
                    <div class="info-value"><?= htmlspecialchars($pel['kode_golongan']) ?></div>
                </div>
                <div class="col-sm-3">
                    <div class="info-label">Status</div>
                    <div class="info-value">
                        <span class="badge bg-success" style="font-size:.7rem;">Aktif</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Tagihan List -->
        <h5 class="mt-4 mb-3" style="font-size:.95rem; font-weight:700;">
            <i class="bi bi-receipt text-primary me-1"></i>
            Riwayat Tagihan
        </h5>

        <?php if (empty($result['tagihan'])): ?>
            <div class="tagihan-card">
                <div class="empty-tagihan">
                    <i class="bi bi-receipt"></i>
                    <p>Belum ada data tagihan untuk pelanggan ini.</p>
                </div>
            </div>
        <?php else: ?>
            <div class="d-flex flex-column gap-3 mb-4">
                <?php foreach ($result['tagihan'] as $t): ?>
                    <div class="tagihan-card">
                        <div class="tagihan-header">
                            <div>
                                <span class="fw-600" style="font-size:.85rem;">
                                    <?= htmlspecialchars(formatPeriode((int)$t['periode_bulan'], (int)$t['periode_tahun'])) ?>
                                </span>
                                <span class="text-muted ms-2" style="font-size:.72rem;">
                                    <?= htmlspecialchars($t['nomor_tagihan'] ?? '') ?>
                                </span>
                            </div>
                            <div>
                                <?php if ($t['status'] === 'lunas'): ?>
                                    <span class="badge-lunas"><i class="bi bi-check-circle me-1"></i>Lunas</span>
                                <?php else: ?>
                                    <span class="badge-belum"><i class="bi bi-exclamation-circle me-1"></i>Belum Lunas</span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="tagihan-body">
                            <div class="row g-2 align-items-center">
                                <div class="col-sm-4">
                                    <div class="tagihan-amount">
                                        <?= formatRupiah((float)($t['total_tagihan'] ?? 0)) ?>
                                    </div>
                                    <div class="text-muted" style="font-size:.72rem;">Total Tagihan</div>
                                </div>
                                <div class="col-sm-8">
                                    <div class="row g-2" style="font-size:.78rem;">
                                        <div class="col-4">
                                            <div class="text-muted">Meter Lalu</div>
                                            <div class="fw-600 font-monospace"><?= number_format((float)($t['meter_lalu'] ?? 0), 2) ?></div>
                                        </div>
                                        <div class="col-4">
                                            <div class="text-muted">Meter Kini</div>
                                            <div class="fw-600 font-monospace"><?= number_format((float)($t['meter_kini'] ?? 0), 2) ?></div>
                                        </div>
                                        <div class="col-4">
                                            <div class="text-muted">Pemakaian</div>
                                            <div class="fw-600 text-primary"><?= number_format((float)($t['pemakaian'] ?? 0), 2) ?> m³</div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <?php if ($t['status'] !== 'lunas' && !empty($t['tanggal_jatuh_tempo'])): ?>
                                <div class="mt-2 pt-2 border-top" style="font-size:.75rem;">
                                    <i class="bi bi-calendar-event text-warning me-1"></i>
                                    <span class="text-muted">Jatuh tempo:</span>
                                    <strong><?= formatTanggal($t['tanggal_jatuh_tempo'], true) ?></strong>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

    <?php endif; ?>

    <!-- Info Section -->
    <?php if (!$result && !$error): ?>
    <div class="row g-3 mt-4 mb-4">
        <div class="col-md-4">
            <div class="text-center p-3">
                <div class="mb-2" style="width:48px;height:48px;border-radius:12px;background:<?= 'var(--primary-light)' ?>;display:inline-flex;align-items:center;justify-content:center;font-size:1.3rem;color:var(--primary);">
                    <i class="bi bi-search"></i>
                </div>
                <h6 style="font-size:.85rem; font-weight:600;">Cek Tagihan</h6>
                <p style="font-size:.78rem;" class="text-muted">Masukkan nomor pelanggan untuk melihat tagihan air terbaru Anda.</p>
            </div>
        </div>
        <div class="col-md-4">
            <div class="text-center p-3">
                <div class="mb-2" style="width:48px;height:48px;border-radius:12px;background:#dcfce7;display:inline-flex;align-items:center;justify-content:center;font-size:1.3rem;color:#16a34a;">
                    <i class="bi bi-clock-history"></i>
                </div>
                <h6 style="font-size:.85rem; font-weight:600;">Riwayat Lengkap</h6>
                <p style="font-size:.78rem;" class="text-muted">Lihat riwayat tagihan dan pembayaran 6 bulan terakhir.</p>
            </div>
        </div>
        <div class="col-md-4">
            <div class="text-center p-3">
                <div class="mb-2" style="width:48px;height:48px;border-radius:12px;background:#e0f2fe;display:inline-flex;align-items:center;justify-content:center;font-size:1.3rem;color:#0891b2;">
                    <i class="bi bi-droplet"></i>
                </div>
                <h6 style="font-size:.85rem; font-weight:600;">Pantau Pemakaian</h6>
                <p style="font-size:.78rem;" class="text-muted">Lihat pemakaian air per bulan untuk memantau konsumsi Anda.</p>
            </div>
        </div>
    </div>
    <?php endif; ?>

</main>

<!-- Footer -->
<footer class="public-footer">
    <div class="container">
        <p class="mb-1">&copy; <?= date('Y') ?> PDAM Tirta Keumueneng Kota Langsa. Seluruh hak cipta dilindungi.</p>
        <p class="mb-0" style="font-size:.72rem; opacity:.7;">
            Sistem Monitoring Pemakaian Air — v<?= APP_VERSION ?>
        </p>
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
