<?php
/**
 * Modul Golongan & Tarif - Daftar Golongan
 * Sistem Monitoring PDAM Tirta Keumueneng Kota Langsa
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

requireAdmin();

$pdo = getDB();

// Ambil seluruh data golongan beserta jumlah pelanggan dan tagihan yang terhubung
$sql = "
    SELECT gt.*,
           (SELECT COUNT(*) FROM pelanggan p WHERE p.golongan_id = gt.id) AS jumlah_pelanggan,
           (SELECT COUNT(*) FROM tagihan t WHERE t.golongan_id = gt.id) AS jumlah_tagihan
    FROM golongan_tarif gt
    ORDER BY gt.kode_golongan ASC
";
$stmt = $pdo->query($sql);
$golonganList = $stmt->fetchAll();

// Statistik ringkas
$totalGolongan  = count($golonganList);
$golonganAktif  = count(array_filter($golonganList, fn($g) => $g['status'] === 'aktif'));
$totalPelanggan = array_sum(array_column($golonganList, 'jumlah_pelanggan'));

$pageTitle   = 'Golongan & Tarif';
$breadcrumbs = [
    ['label' => 'Golongan & Tarif']
];

require_once __DIR__ . '/../includes/header.php';
?>

<!-- Page Header -->
<div class="page-header">
  <div>
    <h1 class="page-title">Golongan & Tarif Air</h1>
    <p class="page-subtitle">Kelola struktur golongan pelanggan dan penetapan tarif progresif per blok</p>
  </div>
  <div class="d-flex gap-2">
    <a href="<?= BASE_URL ?>/golongan/import.php" class="btn btn-outline-primary btn-sm">
      <i class="bi bi-upload"></i> Import Excel
    </a>
    <a href="<?= BASE_URL ?>/golongan/export.php" class="btn btn-outline-success btn-sm">
      <i class="bi bi-file-earmark-excel-fill"></i> Export CSV
    </a>
    <a href="<?= BASE_URL ?>/golongan/tambah.php" class="btn btn-primary btn-sm">
      <i class="bi bi-plus-lg"></i> Tambah Golongan
    </a>
  </div>
</div>

<!-- Simulation Disclaimer Alert -->
<div class="alert alert-warning mb-4 shadow-sm" role="alert">
  <div class="d-flex align-items-start gap-2">
    <i class="bi bi-exclamation-triangle-fill fs-5 mt-1 flex-shrink-0"></i>
    <div>
      <strong>PERHATIAN — DATA SIMULASI:</strong>
      <p class="mb-0 mt-1" style="font-size: .83rem; line-height: 1.45;">
        Tarif yang tercantum pada sistem ini adalah <strong>data simulasi</strong> untuk keperluan pengujian dan demonstrasi aplikasi. 
        Penetapan tarif resmi diatur oleh Surat Keputusan Direksi PDAM Tirta Keumueneng Kota Langsa / Pemerintah Kota Langsa.
      </p>
    </div>
  </div>
</div>

<!-- Stat Cards -->
<div class="row g-3 mb-4">
  <div class="col-sm-6 col-xl-4">
    <div class="stat-card stat-blue">
      <div class="stat-icon"><i class="bi bi-tags-fill"></i></div>
      <div>
        <div class="stat-value"><?= number_format($totalGolongan) ?></div>
        <div class="stat-label">Total Golongan Tarif</div>
      </div>
    </div>
  </div>
  <div class="col-sm-6 col-xl-4">
    <div class="stat-card stat-green">
      <div class="stat-icon"><i class="bi bi-check-circle-fill"></i></div>
      <div>
        <div class="stat-value"><?= number_format($golonganAktif) ?></div>
        <div class="stat-label">Golongan Aktif</div>
      </div>
    </div>
  </div>
  <div class="col-sm-6 col-xl-4">
    <div class="stat-card stat-teal">
      <div class="stat-icon"><i class="bi bi-people-fill"></i></div>
      <div>
        <div class="stat-value"><?= number_format($totalPelanggan) ?></div>
        <div class="stat-label">Total Pelanggan Terdaftar</div>
      </div>
    </div>
  </div>
</div>

<!-- Table Card -->
<div class="card shadow-sm">
  <div class="card-header bg-white py-3">
    <div class="d-flex align-items-center justify-content-between w-100 flex-wrap gap-2">
      <h2 class="card-title mb-0">
        <i class="bi bi-table text-primary"></i> Daftar Golongan & Skema Tarif
      </h2>
      <span class="badge bg-light text-secondary border">Total: <?= count($golonganList) ?> Golongan</span>
    </div>
  </div>

  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead class="table-light">
          <tr>
            <th class="text-center" style="width: 45px;">No</th>
            <th>Kode</th>
            <th>Nama Golongan</th>
            <th class="text-end">Tarif Blok 1</th>
            <th class="text-center">Batas 1</th>
            <th class="text-end">Tarif Blok 2</th>
            <th class="text-center">Batas 2</th>
            <th class="text-end">Tarif Blok 3</th>
            <th class="text-end">Biaya Admin</th>
            <th class="text-end">Biaya Beban</th>
            <th class="text-center">Pelanggan</th>
            <th class="text-center">Status</th>
            <th class="text-center" style="width: 110px;">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($golonganList)): ?>
            <tr>
              <td colspan="13" class="text-center py-5 text-muted">
                <i class="bi bi-inbox fs-2 d-block mb-2 text-secondary opacity-50"></i>
                Belum ada data golongan tarif. Klik tombol <strong>Tambah Golongan</strong> untuk menambahkan data baru.
              </td>
            </tr>
          <?php else: ?>
            <?php foreach ($golonganList as $index => $item): ?>
              <tr>
                <td class="text-center text-muted fw-semibold"><?= $index + 1 ?></td>
                <td>
                  <span class="badge bg-primary-subtle text-primary border border-primary-subtle fw-bold px-2 py-1">
                    <?= e($item['kode_golongan']) ?>
                  </span>
                </td>
                <td>
                  <div class="fw-semibold text-dark"><?= e($item['nama_golongan']) ?></div>
                  <?php if (!empty($item['keterangan'])): ?>
                    <small class="text-muted d-block text-truncate" style="max-width: 260px;" title="<?= e($item['keterangan']) ?>">
                      <?= e($item['keterangan']) ?>
                    </small>
                  <?php endif; ?>
                </td>
                <td class="text-end fw-semibold text-primary"><?= formatRupiah($item['tarif_blok_1']) ?></td>
                <td class="text-center"><span class="badge bg-light text-dark border">≤ <?= (int)$item['batas_blok_1'] ?> m³</span></td>
                <td class="text-end fw-semibold text-primary"><?= formatRupiah($item['tarif_blok_2']) ?></td>
                <td class="text-center"><span class="badge bg-light text-dark border">≤ <?= (int)$item['batas_blok_2'] ?> m³</span></td>
                <td class="text-end fw-semibold text-primary"><?= formatRupiah($item['tarif_blok_3']) ?></td>
                <td class="text-end text-muted"><?= formatRupiah($item['biaya_admin']) ?></td>
                <td class="text-end text-muted"><?= formatRupiah($item['biaya_beban']) ?></td>
                <td class="text-center">
                  <span class="badge rounded-pill <?= $item['jumlah_pelanggan'] > 0 ? 'bg-info text-dark' : 'bg-light text-muted border' ?>">
                    <?= number_format($item['jumlah_pelanggan']) ?>
                  </span>
                </td>
                <td class="text-center">
                  <?= badgeStatus($item['status']) ?>
                </td>
                <td class="text-center">
                  <div class="d-inline-flex gap-1">
                    <a href="<?= BASE_URL ?>/golongan/edit.php?id=<?= $item['id'] ?>" 
                       class="btn btn-outline-primary btn-sm px-2 py-1" 
                       title="Edit Golongan">
                      <i class="bi bi-pencil-square"></i>
                    </a>
                    
                    <?php if ($item['jumlah_pelanggan'] > 0 || $item['jumlah_tagihan'] > 0): ?>
                      <button type="button" 
                              class="btn btn-outline-secondary btn-sm px-2 py-1 disabled" 
                              title="Tidak dapat dihapus karena digunakan oleh <?= $item['jumlah_pelanggan'] ?> pelanggan dan <?= $item['jumlah_tagihan'] ?> tagihan" 
                              disabled>
                        <i class="bi bi-trash"></i>
                      </button>
                    <?php else: ?>
                      <form action="<?= BASE_URL ?>/golongan/hapus.php" method="POST" class="d-inline"
                            onsubmit="return confirm('Apakah Anda yakin ingin menghapus golongan tarif \'<?= e($item['kode_golongan']) ?>\'? Tindakan ini tidak dapat dibatalkan.');">
                        <?= csrfField() ?>
                        <input type="hidden" name="id" value="<?= $item['id'] ?>">
                        <button type="submit" class="btn btn-outline-danger btn-sm px-2 py-1" title="Hapus Golongan">
                          <i class="bi bi-trash"></i>
                        </button>
                      </form>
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
  <div class="card-footer bg-light py-2 text-muted" style="font-size: .78rem;">
    <i class="bi bi-info-circle me-1"></i> Golongan yang sudah memiliki relasi data pelanggan atau tagihan tidak dapat dihapus untuk menjaga integritas data riwayat.
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
