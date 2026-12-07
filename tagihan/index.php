<?php
/**
 * Modul Tagihan - Daftar Tagihan Pelanggan
 * Sistem Monitoring PDAM Tirta Keumueneng Kota Langsa
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

requireLogin();

$pdo  = getDB();
$user = getCurrentUser();

// ─── Filter & Pencarian ────────────────────────────────────────────────────────
$search       = trim($_GET['q'] ?? '');
$filterStatus = trim($_GET['status'] ?? '');
$filterBulan  = isset($_GET['periode_bulan']) && $_GET['periode_bulan'] !== '' ? (int)$_GET['periode_bulan'] : null;
$filterTahun  = isset($_GET['periode_tahun']) && $_GET['periode_tahun'] !== '' ? (int)$_GET['periode_tahun'] : null;

$whereClauses = ['1=1'];
$params       = [];

if ($search !== '') {
    $whereClauses[] = "(t.nomor_tagihan LIKE ? OR p.nomor_pelanggan LIKE ? OR p.nama_pelanggan LIKE ? OR CAST(p.id AS CHAR) = ?)";
    $like = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $search;
}

if (in_array($filterStatus, ['lunas', 'belum_lunas'])) {
    $whereClauses[] = "t.status = ?";
    $params[] = $filterStatus;
}

if ($filterBulan !== null && $filterBulan >= 1 && $filterBulan <= 12) {
    $whereClauses[] = "t.periode_bulan = ?";
    $params[] = $filterBulan;
}

if ($filterTahun !== null && $filterTahun > 2000) {
    $whereClauses[] = "t.periode_tahun = ?";
    $params[] = $filterTahun;
}

$whereSql = implode(' AND ', $whereClauses);

// ─── Ringkasan Statistik Global (Berdasarkan filter atau keseluruhan) ────────────
$statSql = "
    SELECT 
        COUNT(*) AS total_tagihan,
        COALESCE(SUM(t.total_tagihan), 0) AS sum_total_tagihan,
        COUNT(CASE WHEN t.status = 'belum_lunas' THEN 1 END) AS count_belum_lunas,
        COALESCE(SUM(CASE WHEN t.status = 'belum_lunas' THEN t.total_tagihan ELSE 0 END), 0) AS sum_belum_lunas,
        COUNT(CASE WHEN t.status = 'lunas' THEN 1 END) AS count_lunas,
        COALESCE(SUM(CASE WHEN t.status = 'lunas' THEN t.total_tagihan ELSE 0 END), 0) AS sum_lunas,
        COUNT(CASE WHEN t.status = 'belum_lunas' AND t.tanggal_jatuh_tempo < CURRENT_DATE() THEN 1 END) AS count_overdue,
        COALESCE(SUM(CASE WHEN t.status = 'belum_lunas' AND t.tanggal_jatuh_tempo < CURRENT_DATE() THEN t.total_tagihan ELSE 0 END), 0) AS sum_overdue
    FROM tagihan t
    JOIN pelanggan p ON t.pelanggan_id = p.id
    WHERE $whereSql
";
$stmtStat = $pdo->prepare($statSql);
$stmtStat->execute($params);
$stat = $stmtStat->fetch();

// ─── Pagination & Pengambilan Data Tagihan ──────────────────────────────────────
$countQuery = "
    SELECT COUNT(*) 
    FROM tagihan t
    JOIN pelanggan p ON t.pelanggan_id = p.id
    WHERE $whereSql
";

$pagination = getPagination($pdo, $countQuery, $params, 15);

$dataSql = "
    SELECT t.*,
           p.nomor_pelanggan, p.nama_pelanggan,
           gt.kode_golongan, gt.nama_golongan
    FROM tagihan t
    JOIN pelanggan p ON t.pelanggan_id = p.id
    JOIN golongan_tarif gt ON t.golongan_id = gt.id
    WHERE $whereSql
    ORDER BY t.periode_tahun DESC, t.periode_bulan DESC, t.id DESC
    LIMIT " . (int)$pagination['perPage'] . " OFFSET " . (int)$pagination['offset'] . "
";

$stmtData = $pdo->prepare($dataSql);
$stmtData->execute($params);
$tagihanList = $stmtData->fetchAll();

// Ambil daftar tahun yang ada pada tabel tagihan untuk filter
$tahunListStmt = $pdo->query("SELECT DISTINCT periode_tahun FROM tagihan ORDER BY periode_tahun DESC");
$tahunList = $tahunListStmt->fetchAll(PDO::FETCH_COLUMN) ?: [date('Y')];

$today = date('Y-m-d');

// ─── Saran Pelanggan (saat pencarian aktif & tagihan kosong) ─────────────────
$saranPelanggan = [];
if ($search !== '') {
    $saranStmt = $pdo->prepare(
        "SELECT p.id, p.nomor_pelanggan, p.nama_pelanggan, p.alamat, p.status,
                g.kode_golongan, g.nama_golongan
         FROM pelanggan p
         JOIN golongan_tarif g ON g.id = p.golongan_id
         WHERE (p.nomor_pelanggan LIKE ? OR p.nama_pelanggan LIKE ? OR CAST(p.id AS CHAR) = ?)
         ORDER BY p.nomor_pelanggan ASC
         LIMIT 10"
    );
    $like = '%' . $search . '%';
    $saranStmt->execute([$like, $like, $search]);
    $saranPelanggan = $saranStmt->fetchAll();
}

$pageTitle   = 'Daftar Tagihan Pelanggan';
$breadcrumbs = [
    ['label' => 'Tagihan']
];

require_once __DIR__ . '/../includes/header.php';
?>

<!-- Page Header -->
<div class="page-header">
  <div>
    <h1 class="page-title">Tagihan Air Pelanggan</h1>
    <p class="page-subtitle">Kelola penerbitan faktur rekening air, monitoring jatuh tempo, dan pencatatan pembayaran</p>
  </div>
  <div class="d-flex gap-2">
    <?php if (in_array($user['peran'], ['super_admin', 'admin'])): ?>
      <a href="<?= BASE_URL ?>/tagihan/import.php" class="btn btn-outline-primary btn-sm">
        <i class="bi bi-upload"></i> Import CSV
      </a>
    <?php endif; ?>
    <a href="<?= BASE_URL ?>/tagihan/export.php?<?= e(http_build_query($_GET)) ?>" class="btn btn-outline-success btn-sm">
      <i class="bi bi-file-earmark-excel-fill"></i> Export CSV
    </a>
    <?php if (in_array($user['peran'], ['super_admin', 'admin'])): ?>
      <a href="<?= BASE_URL ?>/tagihan/buat.php" class="btn btn-primary btn-sm">
        <i class="bi bi-plus-lg"></i> Buat Tagihan Baru
      </a>
    <?php endif; ?>
  </div>
</div>

<!-- Simulation Disclaimer Alert -->
<div class="alert alert-warning mb-4 shadow-sm" role="alert">
  <div class="d-flex align-items-center gap-2">
    <i class="bi bi-exclamation-triangle-fill fs-5 flex-shrink-0"></i>
    <div>
      <strong>PERHATIAN — DATA SIMULASI:</strong>
      Data tagihan, rincian biaya, dan transaksi pembayaran adalah data simulasi untuk keperluan operasional sistem monitoring PDAM Tirta Keumueneng Kota Langsa.
    </div>
  </div>
</div>

<!-- Stat Cards -->
<div class="row g-3 mb-4">
  <div class="col-sm-6 col-xl-3">
    <div class="stat-card stat-blue">
      <div class="stat-icon"><i class="bi bi-receipt"></i></div>
      <div>
        <div class="stat-value"><?= number_format($stat['total_tagihan']) ?></div>
        <div class="stat-label">Total Tagihan (<?= formatRupiah($stat['sum_total_tagihan']) ?>)</div>
      </div>
    </div>
  </div>

  <div class="col-sm-6 col-xl-3">
    <div class="stat-card stat-green">
      <div class="stat-icon"><i class="bi bi-check2-circle"></i></div>
      <div>
        <div class="stat-value"><?= number_format($stat['count_lunas']) ?></div>
        <div class="stat-label">Sudah Lunas (<?= formatRupiah($stat['sum_lunas']) ?>)</div>
      </div>
    </div>
  </div>

  <div class="col-sm-6 col-xl-3">
    <div class="stat-card stat-orange">
      <div class="stat-icon"><i class="bi bi-hourglass-split"></i></div>
      <div>
        <div class="stat-value"><?= number_format($stat['count_belum_lunas']) ?></div>
        <div class="stat-label">Belum Lunas (<?= formatRupiah($stat['sum_belum_lunas']) ?>)</div>
      </div>
    </div>
  </div>

  <div class="col-sm-6 col-xl-3">
    <div class="stat-card stat-red">
      <div class="stat-icon"><i class="bi bi-alarm-fill"></i></div>
      <div>
        <div class="stat-value"><?= number_format($stat['count_overdue']) ?></div>
        <div class="stat-label">Lewat Jatuh Tempo (<?= formatRupiah($stat['sum_overdue']) ?>)</div>
      </div>
    </div>
  </div>
</div>

<!-- Main Table Card -->
<div class="card shadow-sm">
  <!-- Filter & Search Bar -->
  <div class="filter-bar">
    <form action="" method="GET" id="filterTagihanForm" class="d-flex flex-wrap gap-2 align-items-center w-100">
      <div class="input-group input-group-sm flex-grow-1" style="min-width: 220px; max-width: 360px;">
        <input type="text" 
               name="q" 
               id="searchTagihanInput"
               class="form-control" 
               placeholder="ID, No. Tagihan / Pelanggan..." 
               value="<?= e($search) ?>"
               autocomplete="off">
        <button type="submit" class="btn btn-primary" title="Cari">
          <i class="bi bi-search me-1"></i>Cari
        </button>
      </div>

      <select name="status" class="form-select form-select-sm" style="max-width: 150px;">
        <option value="">Semua Status</option>
        <option value="belum_lunas" <?= $filterStatus === 'belum_lunas' ? 'selected' : '' ?>>Belum Lunas</option>
        <option value="lunas" <?= $filterStatus === 'lunas' ? 'selected' : '' ?>>Lunas</option>
      </select>

      <select name="periode_bulan" class="form-select form-select-sm" style="max-width: 140px;">
        <option value="">Semua Bulan</option>
        <?php foreach (NAMA_BULAN as $num => $nama): ?>
          <option value="<?= $num ?>" <?= $filterBulan === $num ? 'selected' : '' ?>><?= $nama ?></option>
        <?php endforeach; ?>
      </select>

      <select name="periode_tahun" class="form-select form-select-sm" style="max-width: 120px;">
        <option value="">Semua Tahun</option>
        <?php foreach ($tahunList as $th): ?>
          <option value="<?= $th ?>" <?= $filterTahun === (int)$th ? 'selected' : '' ?>><?= $th ?></option>
        <?php endforeach; ?>
      </select>

      <button type="submit" class="btn btn-primary btn-sm">
        <i class="bi bi-funnel-fill"></i> Filter
      </button>

      <?php if ($search !== '' || $filterStatus !== '' || $filterBulan !== null || $filterTahun !== null): ?>
        <a href="<?= BASE_URL ?>/tagihan/index.php" class="btn btn-outline-secondary btn-sm" title="Reset Filter">
          <i class="bi bi-arrow-counterclockwise"></i> Reset
        </a>
      <?php endif; ?>
    </form>
  </div>

  <!-- Table Body -->
  <div class="card-body p-0">
    <?php if ($search !== '' && !empty($saranPelanggan)): ?>
    <div class="px-3 pt-3">
      <div class="alert alert-info border-0 shadow-sm mb-3" style="background:#e8f4fd;">
        <div class="d-flex align-items-center mb-2">
          <i class="bi bi-person-lines-fill me-2 text-primary fs-5"></i>
          <strong class="text-primary">Pelanggan Ditemukan (<?= count($saranPelanggan) ?>)</strong>
          <span class="ms-2 text-muted small">— klik "Buat Tagihan" untuk membuat tagihan baru</span>
        </div>
        <div class="row g-2">
          <?php foreach ($saranPelanggan as $p): ?>
          <div class="col-12 col-md-6">
            <div class="d-flex align-items-center justify-content-between bg-white rounded px-3 py-2 border">
              <div>
                <span class="badge bg-primary me-1"><?= e($p['kode_golongan']) ?></span>
                <strong><?= e($p['nomor_pelanggan']) ?></strong>
                <span class="text-muted mx-1">—</span>
                <?= e($p['nama_pelanggan']) ?>
                <div class="text-muted small"><?= e($p['alamat'] ?? '-') ?></div>
              </div>
              <div class="d-flex gap-1 ms-2 flex-shrink-0">
                <?php if (in_array($user['peran'], ['super_admin', 'admin'])): ?>
                <a href="<?= BASE_URL ?>/tagihan/buat.php?pelanggan_id=<?= $p['id'] ?>"
                   class="btn btn-sm btn-primary">
                  <i class="bi bi-plus-circle me-1"></i>Buat Tagihan
                </a>
                <?php endif; ?>
                <a href="<?= BASE_URL ?>/pelanggan/detail.php?id=<?= $p['id'] ?>"
                   class="btn btn-sm btn-outline-secondary">
                  <i class="bi bi-eye"></i>
                </a>
              </div>
            </div>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
    <?php endif; ?>
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead class="table-light">
          <tr>
            <th class="text-center" style="width: 45px;">No</th>
            <th>Nomor Tagihan</th>
            <th>Pelanggan</th>
            <th>Golongan</th>
            <th>Periode</th>
            <th class="text-end">Pemakaian</th>
            <th class="text-end">Total Tagihan</th>
            <th class="text-center">Status</th>
            <th>Jatuh Tempo</th>
            <th class="text-center" style="width: 160px;">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($tagihanList)): ?>
            <tr>
              <td colspan="10" class="text-center py-5 text-muted">
                <i class="bi bi-receipt-cutoff fs-2 d-block mb-2 text-secondary opacity-50"></i>
                <?php if ($search !== '' && !empty($saranPelanggan)): ?>
                  <div class="fw-semibold text-dark mb-1">Pelanggan ditemukan, namun belum ada tagihan.</div>
                  <div class="small mb-3">Klik <strong>Buat Tagihan</strong> pada panel biru di atas untuk menerbitkan tagihan pertama.</div>
                <?php elseif ($search !== '' && empty($saranPelanggan)): ?>
                  <div class="fw-semibold text-dark mb-1">Pelanggan tidak ditemukan.</div>
                  <div class="small mb-3">Tidak ada pelanggan maupun tagihan yang cocok dengan kata kunci "<strong><?= e($search) ?></strong>".</div>
                <?php elseif ((int)$stat['total_tagihan'] === 0 && $search === '' && $filterStatus === '' && $filterBulan === null && $filterTahun === null): ?>
                  <div class="fw-semibold text-dark mb-1">Belum ada data tagihan di sistem.</div>
                  <div class="small mb-3">Untuk menerbitkan tagihan, pastikan meter pelanggan sudah dicatat terlebih dahulu di menu <strong>Pencatatan Meter</strong>, lalu klik <strong>Buat Tagihan Baru</strong>.</div>
                  <div class="d-inline-flex gap-2">
                    <a href="<?= BASE_URL ?>/meter/tambah.php" class="btn btn-outline-primary btn-sm">
                      <i class="bi bi-clipboard2-pulse"></i> Catat Meter Pelanggan
                    </a>
                    <?php if (in_array($user['peran'], ['super_admin', 'admin'])): ?>
                      <a href="<?= BASE_URL ?>/tagihan/buat.php" class="btn btn-primary btn-sm">
                        <i class="bi bi-plus-lg"></i> Buat Tagihan Baru
                      </a>
                    <?php endif; ?>
                  </div>
                <?php else: ?>
                  Tidak ditemukan data tagihan yang sesuai dengan kriteria filter.
                <?php endif; ?>
              </td>
            </tr>
          <?php else: ?>
            <?php foreach ($tagihanList as $idx => $t): ?>
              <?php 
                $isOverdue = ($t['status'] === 'belum_lunas' && $t['tanggal_jatuh_tempo'] < $today);
                $rowClass = $isOverdue ? 'table-danger-subtle' : '';
              ?>
              <tr class="<?= $rowClass ?>">
                <td class="text-center text-muted fw-semibold">
                  <?= $pagination['offset'] + $idx + 1 ?>
                </td>
                <td>
                  <a href="<?= BASE_URL ?>/tagihan/detail.php?id=<?= $t['id'] ?>" class="fw-bold text-primary">
                    <?= e($t['nomor_tagihan']) ?>
                  </a>
                </td>
                <td>
                  <div class="fw-semibold text-dark"><?= e($t['nama_pelanggan']) ?></div>
                  <small class="text-muted font-monospace"><?= e($t['nomor_pelanggan']) ?></small>
                </td>
                <td>
                  <span class="badge bg-light text-dark border">
                    <?= e($t['kode_golongan']) ?>
                  </span>
                </td>
                <td>
                  <span class="text-nowrap"><?= formatPeriode((int)$t['periode_bulan'], (int)$t['periode_tahun']) ?></span>
                </td>
                <td class="text-end fw-semibold">
                  <?= formatM3($t['pemakaian']) ?>
                </td>
                <td class="text-end fw-bold text-dark">
                  <?= formatRupiah($t['total_tagihan']) ?>
                </td>
                <td class="text-center">
                  <?= badgeStatus($t['status']) ?>
                  <?php if ($isOverdue): ?>
                    <span class="badge bg-danger d-block mt-1" style="font-size: .65rem;">
                      <i class="bi bi-exclamation-octagon"></i> Lewat Tempo
                    </span>
                  <?php endif; ?>
                </td>
                <td>
                  <span class="<?= $isOverdue ? 'text-danger fw-bold' : 'text-muted' ?>">
                    <?= formatTanggal($t['tanggal_jatuh_tempo']) ?>
                  </span>
                </td>
                <td class="text-center">
                  <div class="d-inline-flex gap-1 align-items-center">
                    <!-- Detail -->
                    <a href="<?= BASE_URL ?>/tagihan/detail.php?id=<?= $t['id'] ?>" 
                       class="btn btn-outline-primary btn-sm px-2 py-1" 
                       title="Lihat Rincian Tagihan">
                      <i class="bi bi-eye"></i>
                    </a>

                    <!-- Bayar (jika belum lunas & super_admin/admin) -->
                    <?php if ($t['status'] === 'belum_lunas' && in_array($user['peran'], ['super_admin', 'admin'])): ?>
                      <a href="<?= BASE_URL ?>/tagihan/bayar.php?id=<?= $t['id'] ?>" 
                         class="btn btn-success btn-sm px-2 py-1" 
                         title="Catat Pembayaran">
                        <i class="bi bi-cash-coin"></i>
                      </a>
                    <?php endif; ?>

                    <!-- Cetak Struk -->
                    <a href="<?= BASE_URL ?>/tagihan/print.php?id=<?= $t['id'] ?>" 
                       target="_blank" 
                       class="btn btn-outline-secondary btn-sm px-2 py-1" 
                       title="Cetak Faktur/Struk Tagihan">
                      <i class="bi bi-printer"></i>
                    </a>

                    <!-- Hapus (jika belum lunas & super_admin/admin) -->
                    <?php if ($t['status'] === 'belum_lunas' && in_array($user['peran'], ['super_admin', 'admin'])): ?>
                      <form action="<?= BASE_URL ?>/tagihan/hapus.php" method="POST" class="d-inline"
                            onsubmit="return confirm('Apakah Anda yakin ingin menghapus tagihan nomor <?= e($t['nomor_tagihan']) ?>?');">
                        <?= csrfField() ?>
                        <input type="hidden" name="id" value="<?= $t['id'] ?>">
                        <button type="submit" class="btn btn-outline-danger btn-sm px-2 py-1" title="Hapus Tagihan">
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

  <!-- Pagination Footer -->
  <div class="card-footer bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
    <div class="text-muted" style="font-size: .8rem;">
      Menampilkan <strong><?= count($tagihanList) ?></strong> dari <strong><?= number_format($pagination['total']) ?></strong> total tagihan
    </div>
    <div>
      <?= renderPagination($pagination) ?>
    </div>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
  const form = document.getElementById('filterTagihanForm');
  const searchInput = document.getElementById('searchTagihanInput');
  if (!form || !searchInput) return;

  // Pertahankan fokus dan posisi kursor di akhir teks setelah auto-submit
  if (searchInput.value.trim() !== '') {
    searchInput.focus();
    const len = searchInput.value.length;
    searchInput.setSelectionRange(len, len);
  }

  let debounceTimer;
  searchInput.addEventListener('input', function () {
    clearTimeout(debounceTimer);
    debounceTimer = setTimeout(function () {
      form.submit();
    }, 450);
  });

  form.querySelectorAll('select').forEach(function (sel) {
    sel.addEventListener('change', function () {
      form.submit();
    });
  });
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
