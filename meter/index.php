<?php
/**
 * Data Pencatatan Meter Air
 * Sistem Monitoring PDAM Tirta Keumueneng Kota Langsa
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

requireLogin();

$pdo = getDB();

// ─── Filter & Pencarian ────────────────────────────────────────────────────────
$bulanSekarang = (int)date('n');
$tahunSekarang = (int)date('Y');

// Default filter: bulan dan tahun berjalan jika belum ada input filter
$hasFilterParams = isset($_GET['search']) || isset($_GET['periode_bulan']) || isset($_GET['periode_tahun']) || isset($_GET['status_koreksi']);

$search        = trim($_GET['search'] ?? '');
$periodeBulan  = isset($_GET['periode_bulan']) ? ($_GET['periode_bulan'] !== '' ? (int)$_GET['periode_bulan'] : '') : ($hasFilterParams ? '' : $bulanSekarang);
$periodeTahun  = isset($_GET['periode_tahun']) ? ($_GET['periode_tahun'] !== '' ? (int)$_GET['periode_tahun'] : '') : ($hasFilterParams ? '' : $tahunSekarang);
$statusKoreksi = isset($_GET['status_koreksi']) && $_GET['status_koreksi'] !== '' ? (int)$_GET['status_koreksi'] : '';

// Bangun Klausa WHERE
$where  = ["1=1"];
$params = [];

if ($search !== '') {
    $where[] = "(p.nama_pelanggan LIKE :search1 OR p.nomor_pelanggan LIKE :search2 OR pm.nomor_pencatatan LIKE :search3 OR CAST(p.id AS CHAR) = :search4)";
    $params[':search1'] = '%' . $search . '%';
    $params[':search2'] = '%' . $search . '%';
    $params[':search3'] = '%' . $search . '%';
    $params[':search4'] = $search;
}

if ($periodeBulan !== '') {
    $where[] = "pm.periode_bulan = :bulan";
    $params[':bulan'] = $periodeBulan;
}

if ($periodeTahun !== '') {
    $where[] = "pm.periode_tahun = :tahun";
    $params[':tahun'] = $periodeTahun;
}

if ($statusKoreksi !== '') {
    $where[] = "pm.status_koreksi = :koreksi";
    $params[':koreksi'] = $statusKoreksi;
}

$whereSql = implode(' AND ', $where);

// ─── Statistik Ringkasan Filter ────────────────────────────────────────────────
$statStmt = $pdo->prepare(
    "SELECT 
        COUNT(pm.id)                                  AS total_data,
        COALESCE(SUM(pm.pemakaian), 0)                AS total_pemakaian,
        COALESCE(AVG(pm.pemakaian), 0)                AS rata_pemakaian,
        SUM(pm.pemakaian > 50)                        AS total_tinggi,
        SUM(pm.status_koreksi = 1)                    AS total_dikoreksi
     FROM pencatatan_meter pm
     JOIN pelanggan p ON p.id = pm.pelanggan_id
     JOIN users u     ON u.id = pm.petugas_id
     WHERE $whereSql"
);
$statStmt->execute($params);
$stat = $statStmt->fetch();

// ─── Pagination ───────────────────────────────────────────────────────────────
$countQuery = "SELECT COUNT(*)
               FROM pencatatan_meter pm
               JOIN pelanggan p ON p.id = pm.pelanggan_id
               JOIN users u     ON u.id = pm.petugas_id
               WHERE $whereSql";

$pagination = getPagination($pdo, $countQuery, $params, 15);

// ─── Query Data Utama ─────────────────────────────────────────────────────────
$dataQuery = "SELECT pm.*,
                     p.nomor_pelanggan, p.nama_pelanggan, p.alamat, p.status AS status_pelanggan,
                     u.nama_lengkap AS nama_petugas,
                     t.id AS tagihan_id, t.nomor_tagihan, t.status AS status_tagihan
              FROM pencatatan_meter pm
              JOIN pelanggan p ON p.id = pm.pelanggan_id
              JOIN users u     ON u.id = pm.petugas_id
              LEFT JOIN tagihan t ON t.pencatatan_id = pm.id
              WHERE $whereSql
              ORDER BY pm.periode_tahun DESC, pm.periode_bulan DESC, pm.id DESC
              LIMIT :limit OFFSET :offset";

$stmtData = $pdo->prepare($dataQuery);
foreach ($params as $key => $val) {
    $stmtData->bindValue($key, $val);
}
$stmtData->bindValue(':limit',  (int)$pagination['perPage'], PDO::PARAM_INT);
$stmtData->bindValue(':offset', (int)$pagination['offset'],  PDO::PARAM_INT);
$stmtData->execute();
$listMeter = $stmtData->fetchAll();

// ─── Saran Pelanggan (saat pencarian aktif & hasil pencatatan kosong) ───────
$saranPelanggan = [];
if ($search !== '') {
    $saranStmt = $pdo->prepare(
        "SELECT p.id, p.nomor_pelanggan, p.nama_pelanggan, p.alamat, p.status,
                g.kode_golongan, g.nama_golongan
         FROM pelanggan p
         JOIN golongan_tarif g ON g.id = p.golongan_id
         WHERE (p.nomor_pelanggan LIKE :s1 OR p.nama_pelanggan LIKE :s2 OR CAST(p.id AS CHAR) = :s3)
         ORDER BY p.nomor_pelanggan ASC
         LIMIT 10"
    );
    $saranStmt->execute([':s1' => '%'.$search.'%', ':s2' => '%'.$search.'%', ':s3' => $search]);
    $saranPelanggan = $saranStmt->fetchAll();
}

$pageTitle   = 'Pencatatan Meter';
$breadcrumbs = [
    ['label' => 'Operasional', 'url' => '#'],
    ['label' => 'Pencatatan Meter', 'url' => BASE_URL . '/meter/index.php']
];

require_once __DIR__ . '/../includes/header.php';
?>

<!-- Page Header -->
<div class="page-header">
  <div>
    <h1 class="page-title"><i class="bi bi-clipboard2-pulse me-2 text-primary"></i>Pencatatan Meter Air</h1>
    <p class="page-subtitle">Kelola dan pantau hasil pencatatan meter pemakaian air pelanggan</p>
  </div>
  <div class="d-flex gap-2">
    <a href="<?= BASE_URL ?>/meter/import.php" class="btn btn-outline-primary">
      <i class="bi bi-upload"></i> Import Excel
    </a>
    <a href="<?= BASE_URL ?>/meter/export.php?<?= e(http_build_query($_GET)) ?>" class="btn btn-outline-success">
      <i class="bi bi-file-earmark-excel-fill me-1"></i>Export CSV
    </a>
    <a href="<?= BASE_URL ?>/meter/tambah.php" class="btn btn-primary">
      <i class="bi bi-plus-circle me-1"></i>Catat Meter Baru
    </a>
  </div>
</div>

<!-- Stat Cards -->
<div class="row g-3 mb-4">
  <div class="col-6 col-md-3">
    <div class="stat-card stat-blue">
      <div class="stat-icon"><i class="bi bi-card-checklist"></i></div>
      <div>
        <div class="stat-value"><?= number_format((int)($stat['total_data'] ?? 0), 0, ',', '.') ?></div>
        <div class="stat-label">Total Pencatatan</div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="stat-card stat-teal">
      <div class="stat-icon"><i class="bi bi-droplet-half"></i></div>
      <div>
        <div class="stat-value"><?= number_format((float)($stat['total_pemakaian'] ?? 0), 2, ',', '.') ?> <span style="font-size:.8rem;font-weight:normal;">m³</span></div>
        <div class="stat-label">Total Pemakaian</div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="stat-card stat-orange">
      <div class="stat-icon"><i class="bi bi-exclamation-triangle"></i></div>
      <div>
        <div class="stat-value"><?= number_format((int)($stat['total_tinggi'] ?? 0), 0, ',', '.') ?></div>
        <div class="stat-label">Pemakaian &gt; 50 m³</div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="stat-card stat-purple">
      <div class="stat-icon"><i class="bi bi-pencil-square"></i></div>
      <div>
        <div class="stat-value"><?= number_format((int)($stat['total_dikoreksi'] ?? 0), 0, ',', '.') ?></div>
        <div class="stat-label">Data Dikoreksi</div>
      </div>
    </div>
  </div>
</div>

<!-- Card Tabel & Filter -->
<div class="card">
  <!-- Filter Bar -->
  <form method="GET" action="<?= BASE_URL ?>/meter/index.php" class="filter-bar">
    <!-- Cari Pelanggan / No Catat -->
    <div class="flex-grow-1" style="min-width: 220px;">
      <label class="form-label small mb-1 text-muted">Cari Pelanggan / No. Pencatatan</label>
      <div class="input-group input-group-sm">
        <input type="text" name="search" class="form-control" placeholder="ID, Nama, No. Pelanggan, No. Catat..." value="<?= e($search) ?>">
        <button type="submit" class="btn btn-primary" title="Cari">
          <i class="bi bi-search me-1"></i>Cari
        </button>
      </div>
    </div>

    <!-- Filter Bulan -->
    <div>
      <label class="form-label small mb-1 text-muted">Periode Bulan</label>
      <select name="periode_bulan" class="form-select form-select-sm">
        <option value="">Semua Bulan</option>
        <?php foreach (NAMA_BULAN as $m => $nama): ?>
          <option value="<?= $m ?>" <?= ($periodeBulan !== '' && (int)$periodeBulan === $m) ? 'selected' : '' ?>>
            <?= $nama ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <!-- Filter Tahun -->
    <div>
      <label class="form-label small mb-1 text-muted">Periode Tahun</label>
      <input type="number" name="periode_tahun" class="form-control form-control-sm" placeholder="Tahun" min="2020" max="2099" value="<?= e($periodeTahun) ?>" style="max-width:110px;">
    </div>

    <!-- Filter Koreksi -->
    <div>
      <label class="form-label small mb-1 text-muted">Status Koreksi</label>
      <select name="status_koreksi" class="form-select form-select-sm" style="max-width:140px;">
        <option value="">Semua Data</option>
        <option value="1" <?= ($statusKoreksi === 1 || $statusKoreksi === '1') ? 'selected' : '' ?>>Dikoreksi</option>
        <option value="0" <?= ($statusKoreksi === 0 || $statusKoreksi === '0') ? 'selected' : '' ?>>Asli (Normal)</option>
      </select>
    </div>

    <!-- Tombol Submit & Reset -->
    <div class="d-flex gap-1 align-self-end">
      <button type="submit" class="btn btn-sm btn-primary">
        <i class="bi bi-funnel me-1"></i>Filter
      </button>
      <a href="<?= BASE_URL ?>/meter/index.php" class="btn btn-sm btn-outline-secondary" title="Reset Filter">
        <i class="bi bi-arrow-counterclockwise me-1"></i>Reset
      </a>
    </div>
  </form>

  <?php if ($search !== '' && !empty($saranPelanggan)): ?>
  <!-- Panel Saran Pelanggan -->
  <div class="px-3 pt-3 pb-0">
    <div class="alert alert-info border-0 shadow-sm mb-3" style="background:#e8f4fd;">
      <div class="d-flex align-items-center mb-2">
        <i class="bi bi-person-lines-fill me-2 text-primary fs-5"></i>
        <strong class="text-primary">Pelanggan Ditemukan (<?= count($saranPelanggan) ?>)</strong>
        <span class="ms-2 text-muted small">— klik "Catat Meter" untuk membuat pencatatan baru</span>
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
              <a href="<?= BASE_URL ?>/meter/tambah.php?pelanggan_id=<?= $p['id'] ?>"
                 class="btn btn-sm btn-primary">
                <i class="bi bi-plus-circle me-1"></i>Catat Meter
              </a>
            </div>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
  <?php endif; ?>

  <!-- Table Body -->
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead class="table-light">
        <tr>
          <th class="text-center" style="width: 50px;">No</th>
          <th>Nomor Pencatatan</th>
          <th>Pelanggan</th>
          <th>Periode</th>
          <th>Tgl Catat</th>
          <th class="text-end">Meter Lalu</th>
          <th class="text-end">Meter Kini</th>
          <th class="text-end">Pemakaian</th>
          <th>Petugas</th>
          <th class="text-center" style="width: 140px;">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($listMeter)): ?>
          <tr>
            <td colspan="10" class="py-5 text-center">
              <div class="empty-state">
                <i class="bi bi-clipboard2-x empty-icon"></i>
                <?php if ($search !== '' && !empty($saranPelanggan)): ?>
                  <h6 class="fw-semibold text-secondary">Belum Ada Pencatatan Meter</h6>
                  <p class="text-muted">Pelanggan ditemukan di atas, namun belum memiliki data pencatatan untuk periode ini.<br>Klik <strong>Catat Meter</strong> pada panel biru di atas untuk memulai.</p>
                <?php elseif ($search !== '' && empty($saranPelanggan)): ?>
                  <h6 class="fw-semibold text-secondary">Pelanggan Tidak Ditemukan</h6>
                  <p class="text-muted">Tidak ada pelanggan maupun pencatatan yang cocok dengan kata kunci "<strong><?= e($search) ?></strong>".</p>
                  <a href="<?= BASE_URL ?>/pelanggan/tambah.php" class="btn btn-sm btn-outline-primary mt-2">
                    <i class="bi bi-person-plus me-1"></i>Tambah Pelanggan Baru
                  </a>
                <?php else: ?>
                  <h6 class="fw-semibold text-secondary">Tidak Ada Data Pencatatan</h6>
                  <p class="text-muted">Tidak ditemukan data pencatatan meter yang sesuai dengan filter yang dipilih.</p>
                  <a href="<?= BASE_URL ?>/meter/tambah.php" class="btn btn-sm btn-primary mt-2">
                    <i class="bi bi-plus-circle me-1"></i>Mulai Catat Meter
                  </a>
                <?php endif; ?>
              </div>
            </td>
          </tr>
        <?php else: ?>
          <?php foreach ($listMeter as $idx => $row): ?>
            <?php
              $isHigh = (float)$row['pemakaian'] > 50;
              $isCorrected = (int)$row['status_koreksi'] === 1;
              $rowClass = '';
              if ($isHigh) {
                  $rowClass = 'table-warning';
              } elseif ($isCorrected) {
                  $rowClass = 'table-info';
              }
            ?>
            <tr class="<?= $rowClass ?>">
              <td class="text-center text-muted fw-semibold">
                <?= $pagination['offset'] + $idx + 1 ?>
              </td>
              <td>
                <div class="fw-semibold text-primary">
                  <a href="<?= BASE_URL ?>/meter/detail.php?id=<?= $row['id'] ?>" class="text-decoration-none">
                    <?= e($row['nomor_pencatatan']) ?>
                  </a>
                </div>
                <div class="mt-1 d-flex gap-1 flex-wrap">
                  <?php if ($isCorrected): ?>
                    <span class="badge bg-info text-dark" style="font-size:.65rem;" title="Data ini telah dikoreksi">
                      <i class="bi bi-pencil me-1"></i>Dikoreksi
                    </span>
                  <?php endif; ?>
                  <?php if (!empty($row['tagihan_id'])): ?>
                    <span class="badge bg-success-subtle text-success border border-success-subtle" style="font-size:.65rem;" title="Tagihan: <?= e($row['nomor_tagihan']) ?>">
                      <i class="bi bi-receipt me-1"></i>Ada Tagihan
                    </span>
                  <?php endif; ?>
                </div>
              </td>
              <td>
                <div class="fw-bold text-dark"><?= e($row['nama_pelanggan']) ?></div>
                <div class="text-muted small">
                  <span class="badge bg-light text-secondary border font-monospace"><?= e($row['nomor_pelanggan']) ?></span>
                </div>
              </td>
              <td>
                <span class="fw-medium text-nowrap">
                  <?= formatPeriode((int)$row['periode_bulan'], (int)$row['periode_tahun']) ?>
                </span>
              </td>
              <td class="text-nowrap">
                <?= formatTanggal($row['tanggal_catat']) ?>
              </td>
              <td class="text-end font-monospace">
                <?= formatAngkaMeter($row['meter_lalu']) ?>
              </td>
              <td class="text-end font-monospace fw-semibold">
                <?= formatAngkaMeter($row['meter_kini']) ?>
              </td>
              <td class="text-end">
                <span class="fw-bold font-monospace <?= $isHigh ? 'text-danger' : 'text-primary' ?>">
                  <?= formatM3($row['pemakaian']) ?>
                </span>
                <?php if ($isHigh): ?>
                  <div class="peringatan-badge mt-1" style="font-size:.62rem;display:inline-block;" title="Pemakaian di atas ambang normal 50 m³">
                    <i class="bi bi-exclamation-triangle-fill text-warning"></i> Tinggi
                  </div>
                <?php endif; ?>
              </td>
              <td>
                <span class="small text-muted"><i class="bi bi-person me-1"></i><?= e($row['nama_petugas']) ?></span>
              </td>
              <td class="text-center text-nowrap">
                <div class="btn-group btn-group-sm" role="group">
                  <a href="<?= BASE_URL ?>/meter/detail.php?id=<?= $row['id'] ?>" class="btn btn-outline-info" title="Lihat Detail">
                    <i class="bi bi-eye"></i>
                  </a>
                  <a href="<?= BASE_URL ?>/meter/edit.php?id=<?= $row['id'] ?>" class="btn btn-outline-warning" title="Edit / Koreksi Data">
                    <i class="bi bi-pencil-square"></i>
                  </a>
                  <?php if (!empty($row['tagihan_id'])): ?>
                    <button type="button" class="btn btn-outline-secondary" title="Tidak dapat dihapus karena sudah ada tagihan" disabled>
                      <i class="bi bi-trash"></i>
                    </button>
                  <?php else: ?>
                    <form method="POST" action="<?= BASE_URL ?>/meter/hapus.php?id=<?= $row['id'] ?>" class="d-inline" onsubmit="return confirm('Apakah Anda yakin ingin menghapus pencatatan meter <?= e($row['nomor_pencatatan']) ?> untuk <?= e($row['nama_pelanggan']) ?>?');">
                      <?= csrfField() ?>
                      <button type="submit" class="btn btn-outline-danger" title="Hapus Pencatatan">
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
      <?php if (!empty($listMeter)): ?>
      <tfoot class="table-light">
        <tr>
          <th colspan="7" class="text-end fw-bold text-muted">
            Total Pemakaian (Berdasarkan Filter Saat Ini):
          </th>
          <th class="text-end fw-bold text-primary font-monospace">
            <?= formatM3($stat['total_pemakaian'] ?? 0) ?>
          </th>
          <th colspan="2" class="text-muted small">
            Rata-rata: <?= number_format((float)($stat['rata_pemakaian'] ?? 0), 2, ',', '.') ?> m³
          </th>
        </tr>
      </tfoot>
      <?php endif; ?>
    </table>
  </div>

  <!-- Card Footer: Pagination -->
  <?php if ($pagination['pages'] > 1): ?>
    <div class="card-footer d-flex flex-wrap justify-content-between align-items-center gap-2">
      <div class="text-muted small">
        Menampilkan <strong><?= $pagination['offset'] + 1 ?></strong> s/d <strong><?= min($pagination['offset'] + $pagination['perPage'], $pagination['total']) ?></strong> dari <strong><?= number_format($pagination['total'], 0, ',', '.') ?></strong> data pencatatan
      </div>
      <div>
        <?= renderPagination($pagination) ?>
      </div>
    </div>
  <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
