<?php
/**
 * Laporan Khusus Monitoring Lonjakan Pemakaian Air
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

$periodeBulan = isset($_GET['periode_bulan']) && $_GET['periode_bulan'] !== '' ? (int)$_GET['periode_bulan'] : $bulanIni;
$periodeTahun = isset($_GET['periode_tahun']) && $_GET['periode_tahun'] !== '' ? (int)$_GET['periode_tahun'] : $tahunIni;
$search       = trim($_GET['search'] ?? '');

$where = [
    "pm.periode_bulan = :bulan",
    "pm.periode_tahun = :tahun",
    "pm_prev.pemakaian >= :min_pemakaian",
    "((pm.pemakaian - pm_prev.pemakaian) / pm_prev.pemakaian * 100) >= :threshold"
];

$params = [
    ':bulan'         => $periodeBulan,
    ':tahun'         => $periodeTahun,
    ':min_pemakaian' => MIN_PEMAKAIAN_SEBELUMNYA,
    ':threshold'     => THRESHOLD_KENAIKAN,
];

if ($search !== '') {
    $where[] = "(p.nomor_pelanggan LIKE :search1 OR p.nama_pelanggan LIKE :search2 OR CAST(p.id AS CHAR) = :search3)";
    $params[':search1'] = '%' . $search . '%';
    $params[':search2'] = '%' . $search . '%';
    $params[':search3'] = $search;
}

$whereSql = implode(' AND ', $where);

// ─── Query Pelanggan Terkena Peringatan ───────────────────────────────────────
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
        (pm.pemakaian - pm_prev.pemakaian) AS kenaikan_m3,
        ((pm.pemakaian - pm_prev.pemakaian) / pm_prev.pemakaian * 100) AS kenaikan_persen,
        p.id AS pelanggan_id,
        p.nomor_pelanggan,
        p.nama_pelanggan,
        p.no_telepon,
        p.alamat,
        g.kode_golongan,
        g.nama_golongan
    FROM pencatatan_meter pm
    JOIN pelanggan p ON p.id = pm.pelanggan_id
    JOIN golongan_tarif g ON g.id = p.golongan_id
    JOIN pencatatan_meter pm_prev ON pm_prev.pelanggan_id = pm.pelanggan_id
      AND (
        (pm.periode_bulan = 1  AND pm_prev.periode_bulan = 12 AND pm_prev.periode_tahun = pm.periode_tahun - 1)
        OR
        (pm.periode_bulan > 1  AND pm_prev.periode_bulan = pm.periode_bulan - 1 AND pm_prev.periode_tahun = pm.periode_tahun)
      )
    WHERE {$whereSql}
    ORDER BY kenaikan_persen DESC
";

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$rows = $stmt->fetchAll();

// ─── Ekspor CSV ──────────────────────────────────────────────────────────────
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $headers = [
        'No', 'Nomor Pelanggan', 'Nama Pelanggan', 'Golongan', 'Telepon',
        'Pemakaian Lalu (m3)', 'Pemakaian Kini (m3)', 'Kenaikan (m3)', 'Kenaikan (%)'
    ];
    $csvData = [];
    foreach ($rows as $idx => $r) {
        $csvData[] = [
            $idx + 1,
            $r['nomor_pelanggan'],
            $r['nama_pelanggan'],
            $r['kode_golongan'] . ' - ' . $r['nama_golongan'],
            $r['no_telepon'] ?: '-',
            $r['pemakaian_lalu'],
            $r['pemakaian_kini'],
            round($r['kenaikan_m3'], 2),
            round($r['kenaikan_persen'], 1) . '%',
        ];
    }
    exportCSV($headers, $csvData, 'Laporan_Lonjakan_Pemakaian_' . $periodeTahun . str_pad($periodeBulan, 2, '0', STR_PAD_LEFT) . '.csv');
}

$pageTitle   = 'Laporan Monitoring Lonjakan';
$breadcrumbs = [
    ['label' => 'Laporan', 'url' => BASE_URL . '/laporan/index.php'],
    ['label' => 'Monitoring Lonjakan', 'url' => '#'],
];

require_once __DIR__ . '/../includes/header.php';
?>

<!-- Kop Surat Khusus Print -->
<div class="print-header">
  <div style="font-size: 15pt; font-weight: bold; text-transform: uppercase;">
    <?= e(APP_NAME) ?>
  </div>
  <div style="font-size: 11pt; font-weight: 600;"><?= e(APP_SUBTITLE) ?></div>
  <div style="font-size: 9pt; color: #555;">Jl. TM Bahrum No. 1 Kota Langsa, Aceh | Telp: (0641) 21012</div>
  <hr style="border: 2px solid #000; margin: 10px 0 15px;">
  <h4 style="font-size: 13pt; font-weight: bold; text-transform: uppercase; margin: 0 0 5px;">
    Laporan Pelanggan Terindikasi Lonjakan Pemakaian Air (≥ <?= THRESHOLD_KENAIKAN ?>%)
  </h4>
  <div style="font-size: 9.5pt; color: #333;">
    Periode: <strong><?= formatPeriode($periodeBulan, $periodeTahun) ?></strong>
  </div>
</div>

<!-- Page Header (Web UI) -->
<div class="page-header no-print">
  <div>
    <h1 class="page-title">Laporan Monitoring Lonjakan Pemakaian</h1>
    <p class="page-subtitle">
      Daftar pelanggan yang mengalami kenaikan pemakaian &ge; <?= THRESHOLD_KENAIKAN ?>% dibanding bulan lalu untuk audit & inspeksi fisik.
    </p>
  </div>
  <div class="d-flex align-items-center gap-2">
    <button onclick="window.print()" class="btn btn-outline-secondary">
      <i class="bi bi-printer"></i> Cetak Dokumen
    </button>
    <a href="?<?= http_build_query(array_merge($_GET, ['export' => 'csv'])) ?>" class="btn btn-success">
      <i class="bi bi-file-earmark-spreadsheet"></i> Ekspor CSV
    </a>
  </div>
</div>

<!-- Alert Count Peringatan (Web UI) -->
<div class="alert <?= count($rows) > 0 ? 'alert-warning' : 'alert-success' ?> d-flex align-items-center justify-content-between mb-4 shadow-sm no-print" role="alert">
  <div class="d-flex align-items-center gap-3">
    <i class="bi <?= count($rows) > 0 ? 'bi-exclamation-triangle-fill fs-2 text-warning' : 'bi-check-circle-fill fs-3 text-success' ?>"></i>
    <div>
      <h6 class="mb-1 fw-bold">
        <?= count($rows) > 0 ? 'Ditemukan ' . count($rows) . ' Pelanggan Terindikasi Lonjakan' : 'Tidak Ditemukan Lonjakan Konsumsi' ?>
      </h6>
      <span class="small text-muted">
        Periode: <strong><?= formatPeriode($periodeBulan, $periodeTahun) ?></strong> | Ambang Batas: Kenaikan &ge; <?= THRESHOLD_KENAIKAN ?>% | Min. Pemakaian Lalu: <?= MIN_PEMAKAIAN_SEBELUMNYA ?> m³
      </span>
    </div>
  </div>
  <?php if (count($rows) > 0): ?>
    <span class="badge bg-danger fs-6 px-3 py-2">
      <?= count($rows) ?> Peringatan
    </span>
  <?php endif; ?>
</div>

<!-- Kartu Tabel & Filter -->
<div class="card table-card mb-4">
  <!-- Filter Bar (no-print) -->
  <form method="GET" action="" class="filter-bar no-print">
    <div class="me-2">
      <label class="form-label mb-1">Bulan</label>
      <select name="periode_bulan" class="form-select">
        <?php foreach (NAMA_BULAN as $mNum => $mName): ?>
          <option value="<?= $mNum ?>" <?= $periodeBulan === $mNum ? 'selected' : '' ?>><?= $mName ?></option>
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
      <label class="form-label mb-1">Cari</label>
      <input type="text" name="search" class="form-control" placeholder="Nama / No. Pelanggan..." value="<?= e($search) ?>">
    </div>

    <div>
      <button type="submit" class="btn btn-primary">
        <i class="bi bi-funnel"></i> Filter
      </button>
      <a href="<?= BASE_URL ?>/laporan/monitoring.php" class="btn btn-outline-secondary">Reset</a>
    </div>
  </form>

  <!-- Tabel Data Lonjakan -->
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead>
        <tr>
          <th class="text-center" style="width: 45px;">No</th>
          <th>Pelanggan</th>
          <th>Golongan</th>
          <th class="text-end">Pemakaian Lalu</th>
          <th class="text-end">Pemakaian Kini</th>
          <th class="text-end">Kenaikan (m³)</th>
          <th class="text-center">Kenaikan (%)</th>
          <th class="text-center no-print" style="width: 90px;">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($rows)): ?>
          <tr>
            <td colspan="8">
              <div class="empty-state">
                <i class="bi bi-shield-check empty-icon text-success"></i>
                <p>Tidak ada lonjakan pemakaian air pelanggan pada periode <strong><?= formatPeriode($periodeBulan, $periodeTahun) ?></strong>.</p>
              </div>
            </td>
          </tr>
        <?php else: ?>
          <?php foreach ($rows as $index => $row): ?>
            <tr class="warning-row">
              <td class="text-center text-muted"><?= $index + 1 ?></td>
              <td>
                <div class="fw-semibold text-primary"><?= e($row['nomor_pelanggan']) ?></div>
                <div class="fw-bold text-dark"><?= e($row['nama_pelanggan']) ?></div>
                <small class="text-muted"><?= e($row['no_telepon'] ?: '-') ?></small>
              </td>
              <td>
                <span class="badge bg-light text-dark border">
                  <?= e($row['kode_golongan']) ?>
                </span>
                <span class="small text-muted ms-1"><?= e($row['nama_golongan']) ?></span>
              </td>
              <td class="text-end"><?= formatM3($row['pemakaian_lalu']) ?></td>
              <td class="text-end fw-bold text-dark"><?= formatM3($row['pemakaian_kini']) ?></td>
              <td class="text-end fw-bold text-danger">
                +<?= formatM3($row['kenaikan_m3']) ?>
              </td>
              <td class="text-center">
                <span class="peringatan-badge">
                  <i class="bi bi-arrow-up-right"></i> +<?= number_format((float)$row['kenaikan_persen'], 1, ',', '.') ?>%
                </span>
              </td>
              <td class="text-center no-print">
                <a href="<?= BASE_URL ?>/monitoring/detail.php?id=<?= $row['pencatatan_id'] ?>" 
                   class="btn btn-sm btn-outline-primary" 
                   title="Lihat Detail Riwayat & Grafik">
                  <i class="bi bi-eye"></i> Detail
                </a>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
      <tfoot>
        <tr class="fw-bold bg-light">
          <td colspan="6">TOTAL PELANGGAN TERINDIKASI LONJAKAN:</td>
          <td class="text-center text-danger"><?= count($rows) ?> Pelanggan</td>
          <td class="no-print"></td>
        </tr>
      </tfoot>
    </table>
  </div>
</div>

<!-- Print Footer Signatures -->
<div class="d-none d-print-block mt-4" style="page-break-inside: avoid;">
  <div class="row">
    <div class="col-7">
      <p class="small text-muted mb-0">
        Dicetak dari Sistem Monitoring PDAM Tirta Keumueneng.<br>
        Waktu cetak: <?= formatTanggal(date('Y-m-d'), true) ?> pukul <?= date('H:i') ?> WIB<br>
        Operator: <?= e(getCurrentUser()['nama_lengkap']) ?>
      </p>
    </div>
    <div class="col-5 text-center">
      <p class="mb-1">Kota Langsa, <?= formatTanggal(date('Y-m-d'), true) ?></p>
      <p class="fw-bold mb-5">Tim Penertiban & Pengawasan Meter,</p>
      <br><br>
      <p class="fw-bold text-decoration-underline mb-0"><?= e(getCurrentUser()['nama_lengkap']) ?></p>
      <p class="small text-muted">Petugas Pemeriksa</p>
    </div>
  </div>
</div>

<!-- Disclaimer Note (Web UI) -->
<div class="alert alert-light border text-muted small d-flex align-items-center gap-2 no-print" role="alert">
  <i class="bi bi-shield-exclamation text-warning fs-5"></i>
  <div>
    <strong>Disclaimer:</strong> Laporan ini digunakan sebagai bahan rekomendasi penertiban dan pengecekan lapangan. Seluruh data dan transaksi adalah <strong>DATA SIMULASI</strong> PDAM Tirta Keumueneng Kota Langsa.
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
