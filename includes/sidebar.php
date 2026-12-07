<?php
/**
 * Sidebar Navigasi
 * Dipanggil oleh header.php
 * 
 * Menu ditampilkan berdasarkan peran pengguna:
 * - admin:      Semua menu
 * - petugas:    Data Master, Operasional, Laporan
 * - masyarakat: Dashboard, Cek Tagihan
 */

$currentPath = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

// Tentukan menu mana yang aktif berdasarkan path
function isActive(string $pattern): string {
    global $currentPath;
    return (strpos($currentPath, $pattern) !== false) ? 'active' : '';
}

$user = getCurrentUser();
$isSuperAdmin = ($user['peran'] === 'super_admin');
$isAdmin      = in_array($user['peran'], ['super_admin', 'admin'], true);
$isPetugas    = ($user['peran'] === 'petugas');
$isMasyarakat = ($user['peran'] === 'masyarakat');
?>
<!-- Sidebar -->
<nav id="sidebar" aria-label="Navigasi utama">

  <!-- ╔══════════════════════════════════════╗
       ║          BRAND AREA                  ║
       ╚══════════════════════════════════════╝ -->
  <div class="sidebar-brand-wrapper">
    <a class="sidebar-brand" href="<?= BASE_URL ?>/dashboard.php">
      <span class="brand-icon" style="background: #fff; padding: 2px;">
        <img src="<?= BASE_URL ?>/assets/img/logo.jpg" alt="Logo PERUMDA AM" style="width: 100%; height: 100%; object-fit: contain; border-radius: inherit;">
      </span>
      <span class="brand-text">
        <span class="brand-name">PERUMDA Air Minum</span>
        <span class="brand-sub">Tirta Keumueneng Kota Langsa</span>
      </span>
    </a>
    <div class="brand-divider"></div>
  </div>

  <!-- ╔══════════════════════════════════════╗
       ║        NAVIGATION LINKS              ║
       ╚══════════════════════════════════════╝ -->
  <ul class="sidebar-nav">

    <!-- ── Dashboard ── -->
    <li class="nav-item">
      <a href="<?= BASE_URL ?>/dashboard.php"
         class="nav-link <?= isActive('/dashboard') ?>">
        <span class="nav-icon-wrap">
          <i class="bi bi-speedometer2 nav-icon"></i>
        </span>
        <span class="nav-text">Dashboard</span>
      </a>
    </li>

    <?php if ($isAdmin || $isPetugas): ?>
    <!-- ── Section: DATA MASTER ── -->
    <li class="nav-section">
      <span class="sidebar-section-label">
        <span class="section-dot"></span>
        Data Master
      </span>
    </li>

    <li class="nav-item">
      <a href="<?= BASE_URL ?>/pelanggan/index.php"
         class="nav-link <?= isActive('/pelanggan') ?>">
        <span class="nav-icon-wrap">
          <i class="bi bi-people-fill nav-icon"></i>
        </span>
        <span class="nav-text">Data Pelanggan</span>
      </a>
    </li>

    <li class="nav-item">
      <a href="<?= BASE_URL ?>/golongan/index.php"
         class="nav-link <?= isActive('/golongan') ?>">
        <span class="nav-icon-wrap">
          <i class="bi bi-tags-fill nav-icon"></i>
        </span>
        <span class="nav-text">Golongan &amp; Tarif</span>
      </a>
    </li>

    <!-- ── Section: OPERASIONAL ── -->
    <li class="nav-section">
      <span class="sidebar-section-label">
        <span class="section-dot"></span>
        Operasional
      </span>
    </li>

    <li class="nav-item">
      <a href="<?= BASE_URL ?>/meter/index.php"
         class="nav-link <?= isActive('/meter') ?>">
        <span class="nav-icon-wrap">
          <i class="bi bi-clipboard2-pulse-fill nav-icon"></i>
        </span>
        <span class="nav-text">Pencatatan Meter</span>
      </a>
    </li>

    <li class="nav-item">
      <a href="<?= BASE_URL ?>/monitoring/index.php"
         class="nav-link <?= isActive('/monitoring') ?>">
        <span class="nav-icon-wrap">
          <i class="bi bi-graph-up nav-icon"></i>
        </span>
        <span class="nav-text">Monitoring</span>
      </a>
    </li>

    <li class="nav-item">
      <a href="<?= BASE_URL ?>/tagihan/index.php"
         class="nav-link <?= isActive('/tagihan') ?>">
        <span class="nav-icon-wrap">
          <i class="bi bi-receipt nav-icon"></i>
        </span>
        <span class="nav-text">Tagihan</span>
      </a>
    </li>

    <!-- ── Section: LAPORAN ── -->
    <li class="nav-section">
      <span class="sidebar-section-label">
        <span class="section-dot"></span>
        Laporan
      </span>
    </li>

    <li class="nav-item">
      <a href="<?= BASE_URL ?>/laporan/index.php"
         class="nav-link <?= isActive('/laporan') ?>">
        <span class="nav-icon-wrap">
          <i class="bi bi-file-earmark-bar-graph-fill nav-icon"></i>
        </span>
        <span class="nav-text">Laporan</span>
      </a>
    </li>
    <?php endif; ?>

    <?php if ($isMasyarakat): ?>
    <!-- ── Section: LAYANAN MASYARAKAT ── -->
    <li class="nav-section">
      <span class="sidebar-section-label">
        <span class="section-dot"></span>
        Layanan
      </span>
    </li>

    <li class="nav-item">
      <a href="<?= BASE_URL ?>/cek-tagihan.php"
         class="nav-link <?= isActive('/cek-tagihan') ?>">
        <span class="nav-icon-wrap">
          <i class="bi bi-receipt-cutoff nav-icon"></i>
        </span>
        <span class="nav-text">Cek Tagihan</span>
      </a>
    </li>
    <?php endif; ?>

    <!-- ── Section: ADMINISTRASI (admin only) ── -->
    <?php if ($isAdmin): ?>
    <li class="nav-section">
      <span class="sidebar-section-label">
        <span class="section-dot"></span>
        Administrasi
      </span>
    </li>

    <li class="nav-item">
      <a href="<?= BASE_URL ?>/pengguna/index.php"
         class="nav-link <?= isActive('/pengguna') ?>">
        <span class="nav-icon-wrap">
          <i class="bi bi-shield-lock-fill nav-icon"></i>
        </span>
        <span class="nav-text">Pengguna</span>
      </a>
    </li>
    <?php endif; ?>

  </ul><!-- /.sidebar-nav -->

  <!-- ╔══════════════════════════════════════╗
       ║          SIDEBAR FOOTER              ║
       ╚══════════════════════════════════════╝ -->
  <div class="sidebar-footer">
    <!-- User Info Card -->
    <div class="sidebar-user-card">
      <div class="sidebar-user">
        <span class="user-avatar"><?= strtoupper(mb_substr($user['nama_lengkap'], 0, 1)) ?></span>
        <span class="user-info">
          <span class="user-name"><?= e($user['nama_lengkap']) ?></span>
          <span class="user-role-badge"><?= $user['peran'] === 'super_admin' ? 'Super Admin' : ucfirst($user['peran']) ?></span>
        </span>
      </div>
      <div class="sidebar-user-actions">
        <a href="<?= BASE_URL ?>/pengguna/profil.php" class="btn-sidebar-action" title="Profil">
          <i class="bi bi-gear"></i>
        </a>
      </div>
    </div>

    <!-- Logout Button -->
    <a href="<?= BASE_URL ?>/logout.php"
       class="btn-sidebar-logout"
       data-confirm="Yakin ingin keluar dari sistem?">
      <i class="bi bi-box-arrow-right"></i>
      <span>Keluar</span>
    </a>

    <!-- Version -->
    <div class="sidebar-version">v<?= APP_VERSION ?></div>

    <!-- Animated Water Wave -->
    <div class="sidebar-wave">
      <svg viewBox="0 0 280 40" preserveAspectRatio="none" xmlns="http://www.w3.org/2000/svg">
        <path class="wave-path wave-back" d="M0,20 C40,8 80,32 140,20 C200,8 240,32 280,20 L280,40 L0,40 Z"/>
        <path class="wave-path wave-front" d="M0,25 C50,15 90,35 140,25 C190,15 240,35 280,25 L280,40 L0,40 Z"/>
      </svg>
    </div>
  </div>

</nav><!-- /#sidebar -->

<!-- Mobile Overlay Backdrop -->
<div class="sidebar-overlay" id="sidebarOverlay"></div>
