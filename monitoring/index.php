<?php
/**
 * Monitoring Pemakaian Air Pelanggan
 * Sistem Monitoring PDAM Tirta Keumueneng Kota Langsa
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

requireLogin();

$pdo = getDB();

// ─── Filter & Parameter ──────────────────────────────────────────────────────
$bulanIni = (int)date('n');
$tahunIni = (int)date('Y');

$search       = trim($_GET['search'] ?? '');
$periodeBulan = isset($_GET['periode_bulan']) && $_GET['periode_bulan'] !== '' ? (int)$_GET['periode_bulan'] : $bulanIni;
$periodeTahun = isset($_GET['periode_tahun']) && $_GET['periode_tahun'] !== '' ? (int)$_GET['periode_tahun'] : $tahunIni;
$golonganId   = !empty($_GET['golongan_id']) ? (int)$_GET['golongan_id'] : 0;

// Daftar Golongan untuk Filter Dropdown
$stmtGol = $pdo->query("SELECT id, kode_golongan, nama_golongan FROM golongan_tarif WHERE status = 'aktif' ORDER BY kode_golongan ASC");
$daftarGolongan = $stmtGol->fetchAll();

// ─── Hitung Total Peringatan Periode Ini ───────────────────────────────────────
$sqlPeringatanCount = "
    SELECT COUNT(*) 
    FROM pencatatan_meter pm
    JOIN pelanggan p ON p.id = pm.pelanggan_id
    JOIN pencatatan_meter pm_prev ON pm_prev.pelanggan_id = pm.pelanggan_id
      AND (
        (pm.periode_bulan = 1  AND pm_prev.periode_bulan = 12 AND pm_prev.periode_tahun = pm.periode_tahun - 1)
        OR
        (pm.periode_bulan > 1  AND pm_prev.periode_bulan = pm.periode_bulan - 1 AND pm_prev.periode_tahun = pm.periode_tahun)
      )
    WHERE pm.periode_bulan = ? AND pm.periode_tahun = ?
      AND pm_prev.pemakaian >= ?
      AND ((pm.pemakaian - pm_prev.pemakaian) / pm_prev.pemakaian * 100) >= ?
";
$stmtPCount = $pdo->prepare($sqlPeringatanCount);
$stmtPCount->execute([$periodeBulan, $periodeTahun, MIN_PEMAKAIAN_SEBELUMNYA, THRESHOLD_KENAIKAN]);
$totalPeringatan = (int)$stmtPCount->fetchColumn();

// ─── Query Data Monitoring dengan Pagination ──────────────────────────────────
$whereClauses = ["pm.periode_bulan = :bulan", "pm.periode_tahun = :tahun"];
$params = [
    ':bulan' => $periodeBulan,
    ':tahun' => $periodeTahun,
];

if ($search !== '') {
    $whereClauses[] = "(p.nomor_pelanggan LIKE :search1 OR p.nama_pelanggan LIKE :search2 OR CAST(p.id AS CHAR) = :search3)";
    $params[':search1'] = '%' . $search . '%';
    $params[':search2'] = '%' . $search . '%';
    $params[':search3'] = $search;
}

if ($golonganId > 0) {
    $whereClauses[] = "p.golongan_id = :golongan_id";
    $params[':golongan_id'] = $golonganId;
}

$whereSql = implode(' AND ', $whereClauses);

// Count Query untuk Pagination
$countQuery = "
    SELECT COUNT(*) 
    FROM pencatatan_meter pm
    JOIN pelanggan p ON p.id = pm.pelanggan_id
    WHERE {$whereSql}
";
$pagination = getPagination($pdo, $countQuery, $params, 15);

// Main Query
$query = "
    SELECT 
        pm.id AS pencatatan_id,
        pm.nomor_pencatatan,
        pm.periode_bulan,
        pm.periode_tahun,
        pm.meter_lalu,
        pm.meter_kini,
        pm.pemakaian AS pemakaian_kini,
        pm_prev.pemakaian AS pemakaian_lalu,
        p.id AS pelanggan_id,
        p.nomor_pelanggan,
        p.nama_pelanggan,
        p.status AS status_pelanggan,
        g.kode_golongan,
        g.nama_golongan
    FROM pencatatan_meter pm
    JOIN pelanggan p ON p.id = pm.pelanggan_id
    JOIN golongan_tarif g ON g.id = p.golongan_id
    LEFT JOIN pencatatan_meter pm_prev ON pm_prev.pelanggan_id = pm.pelanggan_id
      AND (
        (pm.periode_bulan = 1  AND pm_prev.periode_bulan = 12 AND pm_prev.periode_tahun = pm.periode_tahun - 1)
        OR
        (pm.periode_bulan > 1  AND pm_prev.periode_bulan = pm.periode_bulan - 1 AND pm_prev.periode_tahun = pm.periode_tahun)
      )
    WHERE {$whereSql}
    ORDER BY pm.id DESC
    LIMIT {$pagination['perPage']} OFFSET {$pagination['offset']}
";

$stmtData = $pdo->prepare($query);
$stmtData->execute($params);
$rows = $stmtData->fetchAll();

// ─── Saran Pelanggan (saat pencarian aktif & monitoring kosong) ─────────────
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

// ─── Halaman ─────────────────────────────────────────────────────────────────
$pageTitle   = 'Monitoring Pemakaian Air';
$breadcrumbs = [
    ['label' => 'Monitoring', 'url' => BASE_URL . '/monitoring/index.php'],
];

require_once __DIR__ . '/../includes/header.php';
?>

<!-- Page Header -->
<div class="page-header">
  <div>
    <h1 class="page-title">Monitoring Pemakaian Air</h1>
    <p class="page-subtitle">
      Deteksi dini lonjakan pemakaian air pelanggan PDAM Tirta Keumueneng periode <strong><?= formatPeriode($periodeBulan, $periodeTahun) ?></strong>
    </p>
  </div>
  <div class="d-flex align-items-center gap-2">
    <a href="<?= BASE_URL ?>/monitoring/export.php?<?= e(http_build_query($_GET)) ?>" 
       class="btn btn-outline-success">
      <i class="bi bi-file-earmark-excel-fill"></i> Export CSV
    </a>
    <a href="<?= BASE_URL ?>/monitoring/print.php?periode_bulan=<?= $periodeBulan ?>&periode_tahun=<?= $periodeTahun ?>&golongan_id=<?= $golonganId ?>&search=<?= urlencode($search) ?>" 
       target="_blank" 
       class="btn btn-outline-secondary">
      <i class="bi bi-printer"></i> Cetak Laporan
    </a>
  </div>
</div>

<!-- Alert Peringatan Lonjakan -->
<?php if ($totalPeringatan > 0): ?>
  <div class="alert alert-warning d-flex align-items-center justify-content-between mb-4 shadow-sm" role="alert">
    <div class="d-flex align-items-center gap-3">
      <i class="bi bi-exclamation-triangle-fill fs-3 text-warning"></i>
      <div>
        <strong>Perhatian! Terdapat <?= $totalPeringatan ?> Pelanggan Terindikasi Lonjakan Pemakaian</strong>
        <p class="mb-0 small text-muted">
          Pemakaian meningkat &ge; <?= THRESHOLD_KENAIKAN ?>% dibanding bulan sebelumnya (ambang batas minimum <?= MIN_PEMAKAIAN_SEBELUMNYA ?> m³).
        </p>
      </div>
    </div>
    <a href="<?= BASE_URL ?>/laporan/monitoring.php?periode_bulan=<?= $periodeBulan ?>&periode_tahun=<?= $periodeTahun ?>" class="btn btn-sm btn-warning text-dark fw-semibold">
      Lihat Rekap Lonjakan
    </a>
  </div>
<?php else: ?>
  <div class="alert alert-success d-flex align-items-center gap-2 mb-4" role="alert">
    <i class="bi bi-check-circle-fill fs-5 text-success"></i>
    <div>
      Tidak ditemukan anomali kenaikan pemakaian air di atas ambang batas (<?= THRESHOLD_KENAIKAN ?>%) pada periode <strong><?= formatPeriode($periodeBulan, $periodeTahun) ?></strong>.
    </div>
  </div>
<?php endif; ?>

<!-- Filter & Data Card -->
<div class="card table-card mb-4">
  <!-- Filter Bar -->
  <form method="GET" action="" class="filter-bar">
    <div class="me-2 flex-grow-1" style="min-width: 240px;">
      <label class="form-label mb-1">Cari Pelanggan</label>
      <div class="input-group">
        <input type="text" name="search" class="form-control" placeholder="ID, Nama, No. Pelanggan..." value="<?= e($search) ?>">
        <button type="submit" class="btn btn-primary" title="Cari">
          <i class="bi bi-search me-1"></i>Cari
        </button>
      </div>
    </div>

    <div class="me-2">
      <label class="form-label mb-1">Bulan</label>
      <select name="periode_bulan" class="form-select">
        <?php foreach (NAMA_BULAN as $num => $nama): ?>
          <option value="<?= $num ?>" <?= $periodeBulan === $num ? 'selected' : '' ?>><?= $nama ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="me-2">
      <label class="form-label mb-1">Tahun</label>
      <select name="periode_tahun" class="form-select">
        <?php for ($y = date('Y') + 1; $y >= date('Y') - 4; $y--): ?>
          <option value="<?= $y ?>" <?= $periodeTahun === $y ? 'selected' : '' ?>><?= $y ?></option>
        <?php endfor; ?>
      </select>
    </div>

    <div class="me-2">
      <label class="form-label mb-1">Golongan</label>
      <select name="golongan_id" class="form-select">
        <option value="">Semua Golongan</option>
        <?php foreach ($daftarGolongan as $g): ?>
          <option value="<?= $g['id'] ?>" <?= $golonganId === (int)$g['id'] ? 'selected' : '' ?>>
            <?= e($g['kode_golongan']) ?> - <?= e($g['nama_golongan']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div>
      <button type="submit" class="btn btn-primary">
        <i class="bi bi-funnel"></i> Filter
      </button>
      <a href="<?= BASE_URL ?>/monitoring/index.php" class="btn btn-outline-secondary">Reset</a>
    </div>
  </form>

  <!-- Table Responsive -->
  <?php if ($search !== '' && !empty($saranPelanggan)): ?>
  <div class="px-3 pt-3 pb-0">
    <div class="alert alert-info border-0 shadow-sm mb-3" style="background:#e8f4fd;">
      <div class="d-flex align-items-center mb-2">
        <i class="bi bi-person-lines-fill me-2 text-primary fs-5"></i>
        <strong class="text-primary">Pelanggan Ditemukan (<?= count($saranPelanggan) ?>)</strong>
        <span class="ms-2 text-muted small">— klik "Catat Meter" untuk input data pemakaian</span>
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
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead>
        <tr>
          <th class="text-center" style="width: 50px;">No</th>
          <th>Nomor Pelanggan</th>
          <th>Nama Pelanggan</th>
          <th>Golongan</th>
          <th class="text-end">Pemakaian Lalu</th>
          <th class="text-end">Pemakaian Kini</th>
          <th class="text-center">Perubahan</th>
          <th class="text-center">Peringatan</th>
          <th class="text-center" style="width: 100px;">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($rows)): ?>
          <tr>
            <td colspan="9">
              <div class="empty-state">
                <i class="bi bi-inbox empty-icon"></i>
                <?php if ($search !== '' && !empty($saranPelanggan)): ?>
                  <p>Pelanggan ditemukan di atas, namun belum ada data pencatatan meter untuk periode <strong><?= formatPeriode($periodeBulan, $periodeTahun) ?></strong>.<br>Klik <strong>Catat Meter</strong> pada panel biru di atas untuk memulai.</p>
                <?php elseif ($search !== '' && empty($saranPelanggan)): ?>
                  <p>Tidak ada pelanggan maupun pencatatan yang cocok dengan kata kunci "<strong><?= e($search) ?></strong>".</p>
                <?php else: ?>
                  <p>Tidak ada data pencatatan meter yang sesuai dengan filter.</p>
                <?php endif; ?>
              </div>
            </td>
          </tr>
        <?php else: ?>
          <?php foreach ($rows as $index => $row): ?>
            <?php
              $kini     = (float)$row['pemakaian_kini'];
              $lalu     = $row['pemakaian_lalu'] !== null ? (float)$row['pemakaian_lalu'] : null;
              $persen   = ($lalu !== null) ? hitungPersentasePerubahan($kini, $lalu) : null;
              $warning  = ($lalu !== null) && isPeringatan($kini, $lalu);
              $rowClass = $warning ? 'warning-row' : '';
              $nomorUrut = $pagination['offset'] + $index + 1;
            ?>
            <tr class="<?= $rowClass ?>">
              <td class="text-center text-muted"><?= $nomorUrut ?></td>
              <td>
                <span class="fw-semibold text-primary"><?= e($row['nomor_pelanggan']) ?></span>
              </td>
              <td>
                <div class="fw-semibold text-dark"><?= e($row['nama_pelanggan']) ?></div>
                <small class="text-muted"><?= e($row['nomor_pencatatan']) ?></small>
              </td>
              <td>
                <span class="badge bg-light text-dark border">
                  <?= e($row['kode_golongan']) ?>
                </span>
                <span class="d-none d-lg-inline small text-muted ms-1"><?= e($row['nama_golongan']) ?></span>
              </td>
              <td class="text-end">
                <?php if ($lalu !== null): ?>
                  <?= formatM3($lalu) ?>
                <?php else: ?>
                  <span class="text-muted">-</span>
                <?php endif; ?>
              </td>
              <td class="text-end fw-bold">
                <?= formatM3($kini) ?>
              </td>
              <td class="text-center">
                <?php if ($lalu === null): ?>
                  <span class="badge bg-info text-dark">Data Baru</span>
                <?php elseif ($persen === null): ?>
                  <span class="text-muted">-</span>
                <?php elseif ($persen > 0): ?>
                  <span class="text-danger fw-semibold">
                    <i class="bi bi-arrow-up-right"></i> +<?= number_format($persen, 1, ',', '.') ?>%
                  </span>
                <?php elseif ($persen < 0): ?>
                  <span class="text-success fw-semibold">
                    <i class="bi bi-arrow-down-right"></i> <?= number_format($persen, 1, ',', '.') ?>%
                  </span>
                <?php else: ?>
                  <span class="text-muted"><i class="bi bi-dash"></i> 0,0%</span>
                <?php endif; ?>
              </td>
              <td class="text-center">
                <?php if ($warning): ?>
                  <span class="peringatan-badge">
                    <i class="bi bi-exclamation-triangle-fill"></i> Naik &ge; <?= THRESHOLD_KENAIKAN ?>%
                  </span>
                <?php else: ?>
                  <span class="badge bg-success-subtle text-success border border-success-subtle">Normal</span>
                <?php endif; ?>
              </td>
              <td class="text-center">
                <a href="<?= BASE_URL ?>/monitoring/detail.php?id=<?= $row['pencatatan_id'] ?>" 
                   class="btn btn-sm btn-outline-primary" 
                   title="Lihat Detail Riwayat">
                  <i class="bi bi-eye"></i> Detail
                </a>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>

  <!-- Pagination & Info -->
  <div class="card-footer d-flex flex-column flex-md-row justify-content-between align-items-center gap-2">
    <div class="small text-muted">
      Menampilkan <?= count($rows) ?> dari total <?= $pagination['total'] ?> catatan meter
    </div>
    <?= renderPagination($pagination) ?>
  </div>
</div>

<!-- Disclaimer Note -->
<div class="alert alert-light border text-muted small d-flex align-items-center gap-2" role="alert">
  <i class="bi bi-info-circle-fill text-primary fs-5"></i>
  <div>
    <strong>Catatan Sistem:</strong> Seluruh data pencatatan, pemakaian air, dan tarif pada halaman ini merupakan <strong>DATA SIMULASI</strong> PDAM Tirta Keumueneng Kota Langsa untuk pengujian dan evaluasi kinerja sistem. Ambang batas peringatan lonjakan diatur pada kenaikan &ge; <?= THRESHOLD_KENAIKAN ?>% dari pemakaian bulan sebelumnya dengan volume minimal <?= MIN_PEMAKAIAN_SEBELUMNYA ?> m³.
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
