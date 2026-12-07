<?php
/**
 * Landing Page — Halaman Utama Publik
 * PDAM Tirta Keumueneng Kota Langsa
 * 
 * Menampilkan halaman publik dengan informasi layanan
 * dan akses cepat untuk login, daftar, dan cek tagihan.
 */
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';

// Jika sudah login, redirect ke dashboard
if (isLoggedIn()) {
    redirect(BASE_URL . '/dashboard.php');
}

// Ambil statistik untuk ditampilkan di landing page
try {
    $pdo = getDB();
    $stmtStats = $pdo->query(
        "SELECT COUNT(*) AS total_pelanggan,
                COALESCE(SUM(status = 'aktif'), 0) AS pelanggan_aktif
         FROM pelanggan"
    );
    $publicStats = $stmtStats->fetch();
} catch (Exception $e) {
    $publicStats = ['total_pelanggan' => 0, 'pelanggan_aktif' => 0];
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PERUMDA Air Minum Tirta Keumueneng Kota Langsa</title>
    <meta name="description" content="Sistem Monitoring Pemakaian Air PERUMDA Air Minum Tirta Keumueneng Kota Langsa. Cek tagihan, pantau pemakaian, dan layanan air bersih.">
    <!-- Favicon -->
    <link rel="icon" type="image/jpeg" href="<?= BASE_URL ?>/assets/img/logo.jpg">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&family=Playfair+Display:wght@700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary: #1e40af;
            --primary-dark: #1e3a5f;
            --primary-light: #dbeafe;
            --accent: #0ea5e9;
            --accent-dark: #0284c7;
            --success: #16a34a;
        }

        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            color: #1e293b;
            background: #ffffff;
            overflow-x: hidden;
        }

        /* ─── Navbar ──────────────────────────── */
        .landing-nav {
            position: fixed;
            top: 0;
            width: 100%;
            z-index: 1000;
            padding: .85rem 0;
            transition: all .3s ease;
            background: transparent;
        }

        .landing-nav.scrolled {
            background: rgba(30, 58, 95, .97);
            backdrop-filter: blur(10px);
            box-shadow: 0 4px 20px rgba(0,0,0,.15);
            padding: .6rem 0;
        }

        .landing-nav .container {
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .nav-brand {
            display: flex;
            align-items: center;
            gap: .6rem;
            color: #fff;
            text-decoration: none;
        }

        .nav-brand .brand-icon {
            width: 40px; height: 40px;
            border-radius: 10px;
            background: rgba(255,255,255,.15);
            display: flex; align-items: center; justify-content: center;
            font-size: 1.2rem;
            backdrop-filter: blur(4px);
        }

        .nav-brand .brand-name { font-size: .85rem; font-weight: 700; line-height: 1.2; }
        .nav-brand .brand-sub { font-size: .65rem; font-weight: 400; opacity: .7; display: block; }

        .nav-links { display: flex; align-items: center; gap: .5rem; }

        .nav-links a {
            color: rgba(255,255,255,.85);
            text-decoration: none;
            font-size: .82rem;
            font-weight: 500;
            padding: .45rem .9rem;
            border-radius: 8px;
            transition: all .2s ease;
            display: inline-flex;
            align-items: center;
            gap: .3rem;
        }

        .nav-links a:hover { background: rgba(255,255,255,.12); color: #fff; }

        .nav-links .btn-login {
            background: rgba(255,255,255,.15);
            border: 1px solid rgba(255,255,255,.2);
        }

        .nav-links .btn-login:hover {
            background: rgba(255,255,255,.25);
        }

        /* ─── Hero Section ────────────────────── */
        .hero {
            min-height: 100vh;
            background: linear-gradient(165deg, #0a1628 0%, var(--primary-dark) 30%, var(--primary) 60%, var(--accent) 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            position: relative;
            overflow: hidden;
            padding: 6rem 0 4rem;
        }

        .hero::before {
            content: '';
            position: absolute;
            width: 800px; height: 800px;
            background: radial-gradient(circle, rgba(0,229,255,.08) 0%, transparent 70%);
            top: 10%; left: 20%;
            pointer-events: none;
        }

        .hero::after {
            content: '';
            position: absolute;
            width: 600px; height: 600px;
            background: radial-gradient(circle, rgba(255,255,255,.04) 0%, transparent 70%);
            bottom: -20%; right: -10%;
            pointer-events: none;
        }

        /* Grid overlay */
        .hero .grid-overlay {
            position: absolute;
            inset: 0;
            background-image:
                linear-gradient(rgba(255,255,255,.012) 1px, transparent 1px),
                linear-gradient(90deg, rgba(255,255,255,.012) 1px, transparent 1px);
            background-size: 60px 60px;
            pointer-events: none;
        }

        .hero-content {
            position: relative;
            z-index: 2;
            text-align: center;
            color: #fff;
            max-width: 700px;
            margin: 0 auto;
        }

        .hero-logo-box {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 120px;
            height: 120px;
            margin-bottom: 1.5rem;
            border-radius: 50%;
            background: #ffffff;
            padding: 12px;
            box-shadow: 0 12px 35px rgba(0, 0, 0, 0.25), 0 0 50px rgba(14, 165, 233, 0.45);
            animation: heroFloat 6s ease-in-out infinite;
        }

        .hero-logo-box img {
            width: 100%;
            height: 100%;
            object-fit: contain;
            border-radius: 50%;
        }

        @keyframes heroFloat {
            0%, 100% { transform: translateY(0); }
            50% { transform: translateY(-12px); }
        }

        .hero-content h1 {
            font-family: 'Playfair Display', serif;
            font-size: 3rem;
            font-weight: 800;
            background: linear-gradient(135deg, #ffffff 0%, #7ec8e3 50%, #00e5ff 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            margin-bottom: .6rem;
            line-height: 1.2;
        }

        .hero-content .hero-subtitle {
            font-size: 1.05rem;
            font-weight: 300;
            color: #7ec8e3;
            letter-spacing: 6px;
            text-transform: uppercase;
            opacity: .85;
            margin-bottom: 1.5rem;
        }

        .hero-content .hero-desc {
            font-size: .95rem;
            color: rgba(255,255,255,.7);
            margin-bottom: 2rem;
            line-height: 1.7;
        }

        .hero-actions {
            display: flex;
            justify-content: center;
            gap: 1rem;
            flex-wrap: wrap;
        }

        .hero-actions .btn-hero-primary {
            background: linear-gradient(135deg, #0ea5e9, #1e40af);
            color: #fff;
            border: none;
            padding: .85rem 2rem;
            border-radius: 14px;
            font-size: .95rem;
            font-weight: 600;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: .5rem;
            transition: all .3s ease;
            box-shadow: 0 8px 25px rgba(14,165,233,.3);
        }

        .hero-actions .btn-hero-primary:hover {
            transform: translateY(-3px);
            box-shadow: 0 12px 35px rgba(14,165,233,.4);
            color: #fff;
        }

        .hero-actions .btn-hero-secondary {
            background: rgba(255,255,255,.1);
            border: 1px solid rgba(255,255,255,.2);
            color: #fff;
            padding: .85rem 2rem;
            border-radius: 14px;
            font-size: .95rem;
            font-weight: 500;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: .5rem;
            transition: all .3s ease;
            backdrop-filter: blur(4px);
        }

        .hero-actions .btn-hero-secondary:hover {
            background: rgba(255,255,255,.2);
            transform: translateY(-3px);
            color: #fff;
        }

        /* Bubbles */
        .bubbles { position: absolute; inset: 0; overflow: hidden; pointer-events: none; z-index: 1; }
        .bbl {
            position: absolute; bottom: -20%; border-radius: 50%;
            background: radial-gradient(circle at 30% 30%, rgba(255,255,255,.1), rgba(0,229,255,.05));
            border: 1px solid rgba(255,255,255,.06);
            animation: bblRise linear infinite;
        }
        .bbl:nth-child(1) { width:16px; height:16px; left:10%; animation-duration:13s; animation-delay:0s; }
        .bbl:nth-child(2) { width:12px; height:12px; left:20%; animation-duration:16s; animation-delay:2s; }
        .bbl:nth-child(3) { width:22px; height:22px; left:35%; animation-duration:11s; animation-delay:1s; }
        .bbl:nth-child(4) { width:10px; height:10px; left:50%; animation-duration:18s; animation-delay:3s; }
        .bbl:nth-child(5) { width:18px; height:18px; left:65%; animation-duration:14s; animation-delay:0.5s; }
        .bbl:nth-child(6) { width:14px; height:14px; left:78%; animation-duration:15s; animation-delay:4s; }
        .bbl:nth-child(7) { width:20px; height:20px; left:88%; animation-duration:12s; animation-delay:1.5s; }
        .bbl:nth-child(8) { width:8px; height:8px; left:42%; animation-duration:19s; animation-delay:5s; }

        @keyframes bblRise {
            0%   { transform: translateY(0) scale(1); opacity: 0; }
            10%  { opacity: .6; }
            90%  { opacity: .2; }
            100% { transform: translateY(-120vh) scale(.4); opacity: 0; }
        }

        /* Wave bottom */
        .hero-wave {
            position: absolute;
            bottom: -1px;
            left: 0;
            width: 100%;
            z-index: 3;
        }

        .hero-wave svg { width: 100%; height: auto; display: block; }

        /* ─── Features Section ────────────────── */
        .features-section {
            padding: 4rem 0;
            background: #fff;
        }

        .section-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: var(--primary-light);
            color: var(--primary);
            font-size: .75rem;
            font-weight: 600;
            padding: .4rem 1rem;
            border-radius: 100px;
            margin-bottom: 1rem;
        }

        .section-title {
            font-size: 1.8rem;
            font-weight: 800;
            color: #1e293b;
            margin-bottom: .5rem;
        }

        .section-desc {
            font-size: .9rem;
            color: #64748b;
            margin-bottom: 2.5rem;
        }

        .feature-card {
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            padding: 1.75rem;
            text-align: center;
            transition: all .3s cubic-bezier(.4, 0, .2, 1);
            height: 100%;
        }

        .feature-card:hover {
            transform: translateY(-6px);
            box-shadow: 0 20px 40px rgba(0,0,0,.08);
            border-color: var(--accent);
        }

        .feature-icon {
            width: 56px; height: 56px;
            border-radius: 14px;
            display: inline-flex; align-items: center; justify-content: center;
            font-size: 1.5rem;
            margin-bottom: 1rem;
        }

        .feature-card h5 { font-size: .95rem; font-weight: 700; margin-bottom: .4rem; }
        .feature-card p { font-size: .82rem; color: #64748b; line-height: 1.6; margin: 0; }

        /* ─── Stats Section ───────────────────── */
        .stats-section {
            padding: 3rem 0;
            background: linear-gradient(135deg, var(--primary-dark), var(--primary));
            color: #fff;
        }

        .stat-item {
            text-align: center;
            padding: 1.5rem;
        }

        .stat-item .stat-number {
            font-size: 2.5rem;
            font-weight: 800;
            background: linear-gradient(135deg, #fff, #7ec8e3);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        .stat-item .stat-text {
            font-size: .82rem;
            color: rgba(255,255,255,.7);
            text-transform: uppercase;
            letter-spacing: 2px;
            margin-top: .25rem;
        }

        /* ─── CTA Section ─────────────────────── */
        .cta-section {
            padding: 4rem 0;
            background: #f8fafc;
            text-align: center;
        }

        .cta-section h2 {
            font-size: 1.5rem;
            font-weight: 700;
            margin-bottom: .5rem;
        }

        .cta-section p {
            font-size: .9rem;
            color: #64748b;
            margin-bottom: 1.5rem;
        }

        /* ─── Footer ──────────────────────────── */
        .landing-footer {
            background: #0a1628;
            color: rgba(255,255,255,.5);
            padding: 2rem 0;
            font-size: .8rem;
        }

        .landing-footer a {
            color: rgba(255,255,255,.7);
            text-decoration: none;
        }

        .landing-footer a:hover { color: #fff; }

        /* ─── Animations ──────────────────────── */
        @keyframes fadeInUp {
            from { opacity: 0; transform: translateY(30px); }
            to   { opacity: 1; transform: translateY(0); }
        }

        .animate-on-scroll {
            opacity: 0;
            transform: translateY(30px);
            transition: all .6s cubic-bezier(.16, 1, .3, 1);
        }

        .animate-on-scroll.visible {
            opacity: 1;
            transform: translateY(0);
        }

        /* ─── Responsive ──────────────────────── */
        @media (max-width: 768px) {
            .hero-content h1 { font-size: 2rem; }
            .hero-content .hero-subtitle { font-size: .8rem; letter-spacing: 3px; }
            .hero-logo-box { width: 95px; height: 95px; padding: 10px; margin-bottom: 1rem; }
            .hero { padding: 5rem 1rem 3rem; min-height: 90vh; }
            .section-title { font-size: 1.3rem; }
            .stat-item .stat-number { font-size: 1.8rem; }
            .nav-links .d-md-inline { display: none !important; }
        }

        @media (max-width: 576px) {
            .hero-actions { flex-direction: column; align-items: center; }
            .hero-actions a { width: 100%; max-width: 280px; justify-content: center; }
        }
    </style>
</head>
<body>

<!-- Navbar -->
<nav class="landing-nav" id="landingNav">
    <div class="container">
        <a href="<?= BASE_URL ?>" class="nav-brand">
            <span class="brand-icon" style="background: #fff; padding: 2px;">
                <img src="<?= BASE_URL ?>/assets/img/logo.jpg" alt="Logo PERUMDA AM" style="width: 100%; height: 100%; object-fit: contain; border-radius: inherit;">
            </span>
            <span>
                <span class="brand-name">PERUMDA Air Minum</span>
                <span class="brand-sub">Tirta Keumueneng Kota Langsa</span>
            </span>
        </a>
        <div class="nav-links">
            <a href="<?= BASE_URL ?>/cek-tagihan.php" class="d-md-inline">
                <i class="bi bi-receipt"></i> Cek Tagihan
            </a>
            <a href="<?= BASE_URL ?>/login.php" class="btn-login">
                <i class="bi bi-box-arrow-in-right"></i> Masuk
            </a>
        </div>
    </div>
</nav>

<!-- Hero Section -->
<section class="hero">
    <div class="grid-overlay"></div>
    <div class="bubbles">
        <div class="bbl"></div><div class="bbl"></div><div class="bbl"></div>
        <div class="bbl"></div><div class="bbl"></div><div class="bbl"></div>
        <div class="bbl"></div><div class="bbl"></div>
    </div>

    <div class="hero-content">
        <div class="hero-logo-box">
            <img src="<?= BASE_URL ?>/assets/img/logo.jpg" alt="Logo PERUMDA AM Kota Langsa">
        </div>
        <h1>PERUMDA Air Minum</h1>
        <div class="hero-subtitle">Tirta Keumueneng &bull; Kota Langsa</div>
        <p class="hero-desc">
            Sistem monitoring pemakaian air bersih yang modern dan transparan.
            Cek tagihan, pantau pemakaian, dan nikmati layanan air bersih berkualitas.
        </p>
        <div class="hero-actions">
            <a href="<?= BASE_URL ?>/cek-tagihan.php" class="btn-hero-primary">
                <i class="bi bi-receipt"></i> Cek Tagihan Air
            </a>
            <a href="<?= BASE_URL ?>/login.php" class="btn-hero-secondary">
                <i class="bi bi-box-arrow-in-right"></i> Masuk ke Sistem
            </a>
        </div>
    </div>

    <!-- Wave bottom -->
    <div class="hero-wave">
        <svg viewBox="0 0 1440 100" xmlns="http://www.w3.org/2000/svg" preserveAspectRatio="none">
            <path fill="#ffffff" d="M0,60 C360,100 720,20 1080,60 C1260,80 1380,40 1440,50 L1440,100 L0,100 Z"/>
        </svg>
    </div>
</section>

<!-- Features Section -->
<section class="features-section">
    <div class="container">
        <div class="text-center">
            <span class="section-badge">
                <i class="bi bi-droplet-fill"></i> Layanan Kami
            </span>
            <h2 class="section-title">Layanan Air Bersih Terpercaya</h2>
            <p class="section-desc">Menyediakan layanan air bersih berkualitas untuk masyarakat Kota Langsa</p>
        </div>

        <div class="row g-4">
            <div class="col-md-4 animate-on-scroll">
                <div class="feature-card">
                    <div class="feature-icon" style="background: var(--primary-light); color: var(--primary);">
                        <i class="bi bi-receipt-cutoff"></i>
                    </div>
                    <h5>Cek Tagihan Online</h5>
                    <p>Periksa tagihan air Anda secara online kapan saja dan di mana saja melalui nomor pelanggan.</p>
                </div>
            </div>
            <div class="col-md-4 animate-on-scroll">
                <div class="feature-card">
                    <div class="feature-icon" style="background: #dcfce7; color: #16a34a;">
                        <i class="bi bi-graph-up"></i>
                    </div>
                    <h5>Monitoring Pemakaian</h5>
                    <p>Pantau pemakaian air bulanan Anda dan kenali pola konsumsi untuk penghematan yang lebih baik.</p>
                </div>
            </div>
            <div class="col-md-4 animate-on-scroll">
                <div class="feature-card">
                    <div class="feature-icon" style="background: #e0f2fe; color: #0891b2;">
                        <i class="bi bi-shield-check"></i>
                    </div>
                    <h5>Sistem Transparan</h5>
                    <p>Sistem pencatatan meter yang akurat dan transparan dengan laporan yang mudah dipahami.</p>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Stats Section -->
<section class="stats-section">
    <div class="container">
        <div class="row">
            <div class="col-4 animate-on-scroll">
                <div class="stat-item">
                    <div class="stat-number"><?= number_format((int)$publicStats['pelanggan_aktif']) ?>+</div>
                    <div class="stat-text">Pelanggan Aktif</div>
                </div>
            </div>
            <div class="col-4 animate-on-scroll">
                <div class="stat-item">
                    <div class="stat-number">24/7</div>
                    <div class="stat-text">Layanan Online</div>
                </div>
            </div>
            <div class="col-4 animate-on-scroll">
                <div class="stat-item">
                    <div class="stat-number">100%</div>
                    <div class="stat-text">Air Bersih</div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- CTA Section -->
<section class="cta-section">
    <div class="container">
        <h2><i class="bi bi-droplet-fill text-primary me-2"></i>Ingin Menjadi Pelanggan?</h2>
        <p>Daftarkan diri Anda untuk menikmati layanan air bersih PDAM Tirta Keumueneng Kota Langsa</p>
        <div class="d-flex justify-content-center gap-3 flex-wrap">
            <a href="<?= BASE_URL ?>/register.php" class="btn btn-primary btn-lg" style="border-radius:12px; font-size:.9rem; padding:.7rem 1.5rem;">
                <i class="bi bi-person-plus-fill me-1"></i> Daftar Akun
            </a>
            <a href="<?= BASE_URL ?>/cek-tagihan.php" class="btn btn-outline-primary btn-lg" style="border-radius:12px; font-size:.9rem; padding:.7rem 1.5rem;">
                <i class="bi bi-receipt me-1"></i> Cek Tagihan
            </a>
        </div>
    </div>
</section>

<!-- Footer -->
<footer class="landing-footer">
    <div class="container">
        <div class="row align-items-center">
            <div class="col-md-6 text-center text-md-start mb-2 mb-md-0">
                <div class="d-flex align-items-center justify-content-center justify-content-md-start gap-2">
                    <i class="bi bi-droplet-fill" style="color: var(--accent);"></i>
                    <span style="color: rgba(255,255,255,.8); font-weight: 600;">PDAM Tirta Keumueneng</span>
                </div>
                <div class="mt-1">Kota Langsa, Aceh — Indonesia</div>
            </div>
            <div class="col-md-6 text-center text-md-end">
                <div>&copy; <?= date('Y') ?> PDAM Tirta Keumueneng. Seluruh hak cipta dilindungi.</div>
                <div class="mt-1" style="font-size:.7rem; opacity:.6;">
                    Sistem Monitoring v<?= APP_VERSION ?>
                </div>
            </div>
        </div>
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Navbar scroll effect
window.addEventListener('scroll', function() {
    const nav = document.getElementById('landingNav');
    if (window.scrollY > 50) {
        nav.classList.add('scrolled');
    } else {
        nav.classList.remove('scrolled');
    }
});

// Scroll animation observer
const observer = new IntersectionObserver(function(entries) {
    entries.forEach(function(entry) {
        if (entry.isIntersecting) {
            entry.target.classList.add('visible');
        }
    });
}, { threshold: 0.1, rootMargin: '0px 0px -50px 0px' });

document.querySelectorAll('.animate-on-scroll').forEach(function(el) {
    observer.observe(el);
});
</script>
</body>
</html>
