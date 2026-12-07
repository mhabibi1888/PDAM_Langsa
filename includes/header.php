<?php
/**
 * Header / Navbar Atas
 * Gunakan dengan: require_once __DIR__ . '/header.php'; (dari subdirektori)
 *
 * Variabel yang diharapkan tersedia:
 *   $pageTitle    (string) - Judul halaman
 *   $breadcrumbs  (array)  - [['label' => '...', 'url' => '...'], ...]
 */

if (!defined('BASE_URL')) {
    require_once __DIR__ . '/../config/config.php';
}

$user    = getCurrentUser();
$initial = strtoupper(mb_substr($user['nama_lengkap'] ?? 'U', 0, 1));
$flash   = getFlash();

// Hitung tagihan belum lunas untuk notifikasi (super_admin, admin & petugas)
$notifCount = 0;
if (in_array($user['peran'], ['super_admin', 'admin', 'petugas'])) {
    try {
        $pdo = getDB();
        $stmtNotif = $pdo->query("SELECT COUNT(*) FROM tagihan WHERE status = 'belum_lunas'");
        $notifCount = (int)$stmtNotif->fetchColumn();
    } catch (Exception $e) {
        $notifCount = 0;
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($pageTitle ?? 'Dashboard') ?> — <?= e(APP_NAME) ?></title>
  <meta name="description" content="Sistem monitoring pemakaian air pelanggan PERUMDA Air Minum Tirta Keumueneng Kota Langsa">
  <meta name="robots" content="noindex, nofollow">

  <!-- Bootstrap 5 -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <!-- Bootstrap Icons -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
  <!-- Favicon -->
  <link rel="icon" type="image/jpeg" href="<?= BASE_URL ?>/assets/img/logo.jpg">
  <!-- Custom CSS -->
  <link href="<?= BASE_URL ?>/assets/css/style.css" rel="stylesheet">

  <script>const BASE_URL = '<?= BASE_URL ?>';</script>
</head>
<body>
<div id="wrapper">

<?php require_once __DIR__ . '/sidebar.php'; ?>

<div id="content">
  <!-- Top Navbar -->
  <nav class="top-navbar">
    <button class="nav-item-icon" id="sidebarToggle" aria-label="Toggle sidebar">
      <i class="bi bi-list"></i>
    </button>

    <div class="d-flex align-items-center gap-2">
      <img src="<?= BASE_URL ?>/assets/img/logo.jpg" alt="Logo" class="rounded-circle shadow-sm" style="width: 28px; height: 28px; object-fit: contain; background: #fff; padding: 1px;">
      <span class="navbar-brand-title d-none d-md-block"><?= e(APP_SUBTITLE) ?></span>
    </div>

    <div class="navbar-spacer"></div>

    <!-- Real-time Clock -->
    <span id="navbarClock" class="text-muted me-2 d-none d-sm-inline" style="font-size:.75rem;">
      <?= date('d M Y') ?>
    </span>

    <!-- Notifications (super_admin/admin/petugas only) -->
    <?php if (in_array($user['peran'], ['super_admin', 'admin', 'petugas'])): ?>
    <a href="<?= BASE_URL ?>/tagihan/index.php?status=belum_lunas" 
       class="nav-item-icon notification-bell" 
       title="<?= $notifCount ?> tagihan belum lunas"
       data-bs-toggle="tooltip" data-bs-placement="bottom">
      <i class="bi bi-bell"></i>
      <?php if ($notifCount > 0): ?>
        <span class="badge-dot"></span>
      <?php endif; ?>
    </a>
    <?php endif; ?>

    <!-- User Dropdown -->
    <div class="dropdown">
      <button class="user-dropdown-toggle dropdown-toggle" id="userMenuBtn"
              data-bs-toggle="dropdown" aria-expanded="false">
        <span class="user-avatar-sm"><?= $initial ?></span>
        <span class="d-none d-md-block" style="font-size:.8rem;font-weight:600;">
          <?= e($user['nama_lengkap']) ?>
        </span>
      </button>
      <ul class="dropdown-menu dropdown-menu-end shadow-sm" style="font-size:.82rem;min-width:200px;">
        <li>
          <span class="dropdown-item-text text-muted" style="font-size:.72rem;">
            <?= badgePeran($user['peran']) ?> <?= e($user['username']) ?>
          </span>
        </li>
        <li><hr class="dropdown-divider my-1"></li>
        <li>
          <a class="dropdown-item" href="<?= BASE_URL ?>/pengguna/profil.php">
            <i class="bi bi-person-circle me-2"></i>Profil Saya
          </a>
        </li>
        <?php if (in_array($user['peran'], ['super_admin', 'admin'])): ?>
        <li>
          <a class="dropdown-item" href="<?= BASE_URL ?>/pengguna/index.php">
            <i class="bi bi-people me-2"></i>Kelola Pengguna
          </a>
        </li>
        <?php endif; ?>
        <li><hr class="dropdown-divider my-1"></li>
        <li>
          <a class="dropdown-item text-danger" href="<?= BASE_URL ?>/logout.php"
             data-confirm="Yakin ingin keluar dari sistem?">
            <i class="bi bi-box-arrow-right me-2"></i>Keluar
          </a>
        </li>
      </ul>
    </div>
  </nav>

  <!-- Breadcrumb -->
  <?php if (!empty($breadcrumbs)): ?>
  <div class="page-breadcrumb">
    <nav aria-label="breadcrumb">
      <ol class="breadcrumb">
        <li class="breadcrumb-item">
          <a href="<?= BASE_URL ?>/dashboard.php"><i class="bi bi-house-fill"></i></a>
        </li>
        <?php foreach ($breadcrumbs as $i => $bc): ?>
          <?php if ($i === array_key_last($breadcrumbs)): ?>
            <li class="breadcrumb-item active" aria-current="page"><?= e($bc['label']) ?></li>
          <?php else: ?>
            <li class="breadcrumb-item">
              <a href="<?= e($bc['url'] ?? '#') ?>"><?= e($bc['label']) ?></a>
            </li>
          <?php endif; ?>
        <?php endforeach; ?>
      </ol>
    </nav>
  </div>
  <?php endif; ?>

  <!-- Main Content -->
  <div class="main-content">

    <?php if ($flash): ?>
      <div class="alert alert-<?= e($flash['type']) ?> alert-dismissible fade show mb-3"
           role="alert" data-auto-hide>
        <?= e($flash['message']) ?>
        <button type="button" class="btn-close btn-close-sm" data-bs-dismiss="alert"></button>
      </div>
    <?php endif; ?>
