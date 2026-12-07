<?php
/**
 * Manajemen Pengguna Sistem
 * Sistem Monitoring PDAM Tirta Keumueneng Kota Langsa
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

requireAdmin();

$pdo = getDB();
$currentUser = getCurrentUser();

// ─── Query Daftar Pengguna ───────────────────────────────────────────────────
$stmt = $pdo->query("
    SELECT id, nama_lengkap, username, peran, status, created_at, updated_at
    FROM users
    ORDER BY created_at DESC
");
$users = $stmt->fetchAll();

$pageTitle   = 'Manajemen Pengguna';
$breadcrumbs = [
    ['label' => 'Administrasi', 'url' => '#'],
    ['label' => 'Pengguna', 'url' => BASE_URL . '/pengguna/index.php'],
];

require_once __DIR__ . '/../includes/header.php';
?>

<!-- Page Header -->
<div class="page-header">
  <div>
    <h1 class="page-title">Manajemen Pengguna Sistem</h1>
    <p class="page-subtitle">
      Kelola data administrator dan petugas lapangan Sistem Monitoring PDAM Tirta Keumueneng.
    </p>
  </div>
  <div class="d-flex gap-2">
    <a href="<?= BASE_URL ?>/pengguna/export.php" class="btn btn-outline-success">
      <i class="bi bi-file-earmark-excel-fill"></i> Export CSV
    </a>
    <a href="<?= BASE_URL ?>/pengguna/tambah.php" class="btn btn-primary">
      <i class="bi bi-person-plus-fill"></i> Tambah Pengguna
    </a>
  </div>
</div>

<!-- Kartu Daftar Pengguna -->
<div class="card table-card mb-4">
  <div class="card-header">
    <h3 class="card-title">
      <i class="bi bi-people-fill text-primary"></i> Daftar Seluruh Pengguna (<?= count($users) ?> Akun)
    </h3>
  </div>

  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead>
        <tr>
          <th class="text-center" style="width: 50px;">No</th>
          <th>Nama Lengkap</th>
          <th>Username</th>
          <th class="text-center" style="width: 120px;">Peran</th>
          <th class="text-center" style="width: 120px;">Status</th>
          <th>Dibuat</th>
          <th class="text-center" style="width: 160px;">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($users)): ?>
          <tr>
            <td colspan="7">
              <div class="empty-state">
                <i class="bi bi-people empty-icon"></i>
                <p>Belum ada data pengguna yang terdaftar.</p>
              </div>
            </td>
          </tr>
        <?php else: ?>
          <?php foreach ($users as $index => $u): ?>
            <?php 
              $isSelf = ((int)$u['id'] === (int)$currentUser['id']);
              $isTargetSuperAdmin = ($u['peran'] === 'super_admin');
              $canEdit = ($currentUser['peran'] === 'super_admin' || !$isTargetSuperAdmin || $isSelf);
              $canDelete = (!$isSelf && ($currentUser['peran'] === 'super_admin' || !$isTargetSuperAdmin));
            ?>
            <tr class="<?= $isSelf ? 'table-light' : '' ?>">
              <td class="text-center text-muted"><?= $index + 1 ?></td>
              <td>
                <div class="d-flex align-items-center gap-2">
                  <div class="avatar-initial" style="width: 32px; height: 32px; font-size: 0.8rem;">
                    <?= strtoupper(mb_substr($u['nama_lengkap'], 0, 1)) ?>
                  </div>
                  <div>
                    <span class="fw-semibold text-dark"><?= e($u['nama_lengkap']) ?></span>
                    <?php if ($isSelf): ?>
                      <span class="badge bg-primary ms-1" style="font-size: 0.65rem;">Akun Anda</span>
                    <?php endif; ?>
                  </div>
                </div>
              </td>
              <td>
                <code class="text-secondary fw-semibold"><?= e($u['username']) ?></code>
              </td>
              <td class="text-center">
                <?= badgePeran($u['peran']) ?>
              </td>
              <td class="text-center">
                <?= badgeStatus($u['status']) ?>
              </td>
              <td class="small text-muted">
                <?= formatTanggal($u['created_at'], true) ?>
              </td>
              <td class="text-center">
                <div class="d-inline-flex gap-1 align-items-center">
                  <?php if ($canEdit): ?>
                    <a href="<?= BASE_URL ?>/pengguna/edit.php?id=<?= $u['id'] ?>" 
                       class="btn btn-sm btn-outline-primary" 
                       title="Edit Pengguna">
                      <i class="bi bi-pencil"></i> Edit
                    </a>
                  <?php else: ?>
                    <button class="btn btn-sm btn-outline-secondary" disabled title="Hanya Super Admin yang dapat mengedit akun Super Admin">
                      <i class="bi bi-lock-fill"></i> Terkunci
                    </button>
                  <?php endif; ?>

                  <?php if ($canDelete): ?>
                    <form method="POST" action="<?= BASE_URL ?>/pengguna/hapus.php" class="d-inline">
                      <?= csrfField() ?>
                      <input type="hidden" name="id" value="<?= $u['id'] ?>">
                      <button type="submit" 
                              class="btn btn-sm btn-outline-danger" 
                              data-confirm="Yakin ingin menghapus pengguna '<?= e($u['username']) ?>'? Tindakan ini tidak dapat dibatalkan."
                              title="Hapus Pengguna">
                        <i class="bi bi-trash"></i> Hapus
                      </button>
                    </form>
                  <?php elseif ($isSelf): ?>
                    <button class="btn btn-sm btn-outline-secondary" disabled title="Tidak dapat menghapus akun sendiri">
                      <i class="bi bi-trash"></i>
                    </button>
                  <?php else: ?>
                    <button class="btn btn-sm btn-outline-secondary" disabled title="Hanya Super Admin yang dapat menghapus akun Super Admin">
                      <i class="bi bi-trash"></i>
                    </button>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Informasi Hak Akses Peran -->
<div class="row g-3">
  <div class="col-md-4">
    <div class="card h-100 border-start border-4 border-dark">
      <div class="card-body">
        <h6 class="fw-bold mb-2">
          <i class="bi bi-shield-shaded text-warning me-1"></i> Peran: Super Admin
        </h6>
        <p class="small text-muted mb-0">
          Hierarki tertinggi sistem dengan wewenang penuh mutlak. Dapat membuat, mengubah, dan menghapus seluruh tingkat akun pengguna (termasuk sesama Super Admin, Admin, dan Petugas), serta memiliki proteksi akun sistem terkuat.
        </p>
      </div>
    </div>
  </div>
  <div class="col-md-4">
    <div class="card h-100 border-start border-4 border-danger">
      <div class="card-body">
        <h6 class="fw-bold mb-2">
          <i class="bi bi-shield-lock text-danger me-1"></i> Peran: Administrator
        </h6>
        <p class="small text-muted mb-0">
          Memiliki kendali manajerial dan operasional sistem, manajemen data master tarif, monitoring tagihan, pembuatan akun admin & petugas, namun tidak dapat mengubah akun Super Admin.
        </p>
      </div>
    </div>
  </div>
  <div class="col-md-4">
    <div class="card h-100 border-start border-4 border-info">
      <div class="card-body">
        <h6 class="fw-bold mb-2">
          <i class="bi bi-person-badge text-info me-1"></i> Peran: Petugas
        </h6>
        <p class="small text-muted mb-0">
          Diberikan wewenang untuk melakukan pencatatan meter air pelanggan di lapangan, verifikasi data pelanggan, memantau indikasi lonjakan pemakaian air, dan mencetak laporan operasional harian.
        </p>
      </div>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
