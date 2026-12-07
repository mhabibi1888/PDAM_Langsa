<?php
/**
 * Laporan Pencatatan Meter Air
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
$golonganId   = !empty($_GET['golongan_id']) ? (int)$_GET['golongan_id'] : 0;

// Daftar Golongan untuk Dropdown
$stmtGol = $pdo->query("SELECT id, kode_golongan, nama_golongan FROM golongan_tarif ORDER BY kode_golongan ASC");
$daftarGolongan = $stmtGol->fetchAll();

// Bangun Query Filter
$where = ["pm.periode_bulan = :bulan", "pm.periode_tahun = :tahun"];
$params = [
    ':bulan' => $periodeBulan,
    ':tahun' => $periodeTahun,
];

if ($search !== '') {
    $where[] = "(p.nomor_pelanggan LIKE :search1 OR p.nama_pelanggan LIKE :search2 OR pm.nomor_pencatatan LIKE :search3)";
    $params[':search1'] = '%' . $search . '%';
    $params[':search2'] = '%' . $search . '%';
    $params[':search3'] = '%' . $search . '%';
}

if ($golonganId > 0) {
    $where[] = "p.golongan_id = :golongan_id";
    $params[':golongan_id'] = $golonganId;
}

$whereSql = implode(' AND ', $where);

// ─── Query Data Pencatatan ───────────────────────────────────────────────────
$query = "
    SELECT 
        pm.*,
        p.nomor_pelanggan,
        p.nama_pelanggan,
        g.kode_golongan,
        g.nama_golongan,
        u.nama_lengkap AS nama_petugas
    FROM pencatatan_meter pm
    JOIN pelanggan p ON p.id = pm.pelanggan_id
    JOIN golongan_tarif g ON g.id = p.golongan_id
    LEFT JOIN users u ON u.id = pm.petugas_id
    WHERE {$whereSql}
    ORDER BY pm.id ASC
";
$stmt = $pdo->prepare($query);
$stmt->execute($params);
$rows = $stmt->fetchAll();

// Hitung Total Pemakaian
$totalPemakaian = 0;
foreach ($rows as $r) {
    $totalPemakaian += (float)$r['pemakaian'];
}

// ─── Ekspor CSV ──────────────────────────────────────────────────────────────
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $headers = [
        'No', 'Nomor Pencatatan', 'Nomor Pelanggan', 'Nama Pelanggan', 'Golongan',
        'Periode', 'Tanggal Catat', 'Meter Lalu', 'Meter Kini', 'Pemakaian (m3)', 'Petugas'
    ];
    $csvData = [];
    foreach ($rows as $idx => $r) {
        $csvData[] = [
            $idx + 1,
            $r['nomor_pencatatan'],
            $r['nomor_pelanggan'],
            $r['nama_pelanggan'],
            $r['kode_golongan'],
            formatPeriode((int)$r['periode_bulan'], (int)$r['periode_tahun']),
            $r['tanggal_catat'],
            $r['meter_lalu'],
            $r['meter_kini'],
            $r['pemakaian'],
            $r['nama_petugas'] ?: '-',
        ];
    }
    exportCSV($headers, $csvData, 'Laporan_Pencatatan_Meter_' . $periodeTahun . str_pad($periodeBulan, 2, '0', STR_PAD_LEFT) . '.csv');
}

$pageTitle   = 'Laporan Pencatatan Meter';
$breadcrumbs = [
    ['label' => 'Laporan', 'url' => BASE_URL . '/laporan/index.php'],
    ['label' => 'Pencatatan Meter', 'url' => '#'],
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
    Laporan Pencatatan Meter Air
  </h4>
  <div style="font-size: 9.5pt; color: #333;">
    Periode: <strong><?= formatPeriode($periodeBulan, $periodeTahun) ?></strong>
  </div>
</div>

<!-- Page Header (Web UI) -->
<div class="page-header no-print">
  <div>
    <h1 class="page-title">Laporan Pencatatan Meter Air</h1>
    <p class="page-subtitle">
      Rekapitulasi hasil pembacaan meter air fisik periode <strong><?= formatPeriode($periodeBulan, $periodeTahun) ?></strong>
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

<!-- Ringkasan Singkat (Web UI) -->
<div class="row g-3 mb-4 no-print">
  <div class="col-md-6 col-lg-3">
    <div class="stat-card stat-blue">
      <div class="stat-icon"><i class="bi bi-clipboard2-check"></i></div>
      <div>
        <div class="stat-value"><?= number_format(count($rows), 0, ',', '.') ?></div>
        <div class="stat-label">Jumlah Pelanggan Tercatat</div>
      </div>
    </div>
  </div>
  <div class="col-md-6 col-lg-3">
    <div class="stat-card stat-teal">
      <div class="stat-icon"><i class="bi bi-droplet-fill"></i></div>
      <div>
        <div class="stat-value"><?= formatM3($totalPemakaian) ?></div>
        <div class="stat-label">Total Volume Pemakaian Air</div>
      </div>
    </div>
  </div>
  <div class="col-md-6 col-lg-3">
    <div class="stat-card stat-purple">
      <div class="stat-icon"><i class="bi bi-calculator"></i></div>
      <div>
        <div class="stat-value">
          <?= count($rows) > 0 ? formatM3($totalPemakaian / count($rows)) : '0,00 m³' ?>
        </div>
        <div class="stat-label">Rata-rata Konsumsi / Pelanggan</div>
      </div>
    </div>
  </div>
  <div class="col-md-6 col-lg-3">
    <div class="stat-card stat-orange">
      <div class="stat-icon"><i class="bi bi-calendar-event"></i></div>
      <div>
        <div class="stat-value fs-6"><?= formatPeriode($periodeBulan, $periodeTahun) ?></div>
        <div class="stat-label">Periode Rekening Terpilih</div>
      </div>
    </div>
  </div>
</div>

<!-- Kartu Tabel & Filter -->
<div class="card table-card mb-4">
  <!-- Filter Bar (no-print) -->
  <form method="GET" action="" class="filter-bar no-print">
    <div class="me-2">
      <label class="form-label mb-1">Bulan</label>
      <select name="periode_bulan" class="form-select" required>
        <?php foreach (NAMA_BULAN as $mNum => $mName): ?>
          <option value="<?= $mNum ?>" <?= $periodeBulan === $mNum ? 'selected' : '' ?>><?= $mName ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="me-2">
      <label class="form-label mb-1">Tahun</label>
      <select name="periode_tahun" class="form-select" required>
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

    <div class="me-2">
      <label class="form-label mb-1">Cari</label>
      <input type="text" name="search" class="form-control" placeholder="Nama / No. Pelanggan..." value="<?= e($search) ?>">
    </div>

    <div>
      <button type="submit" class="btn btn-primary">
        <i class="bi bi-funnel"></i> Filter
      </button>
      <a href="<?= BASE_URL ?>/laporan/meter.php" class="btn btn-outline-secondary">Reset</a>
    </div>
  </form>

  <!-- Tabel Data Pencatatan -->
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead>
        <tr>
          <th class="text-center" style="width: 45px;">No</th>
          <th>Nomor Pencatatan</th>
          <th>Pelanggan</th>
          <th>Periode</th>
          <th>Tgl Catat</th>
          <th class="text-end">Meter Lalu</th>
          <th class="text-end">Meter Kini</th>
          <th class="text-end">Pemakaian</th>
          <th class="no-print">Petugas</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($rows)): ?>
          <tr>
            <td colspan="9">
              <div class="empty-state">
                <i class="bi bi-clipboard-x empty-icon"></i>
                <p>Tidak ada data pencatatan meter pada periode <strong><?= formatPeriode($periodeBulan, $periodeTahun) ?></strong>.</p>
              </div>
            </td>
          </tr>
        <?php else: ?>
          <?php foreach ($rows as $index => $row): ?>
            <tr>
              <td class="text-center text-muted"><?= $index + 1 ?></td>
              <td class="fw-semibold text-secondary small"><?= e($row['nomor_pencatatan']) ?></td>
              <td>
                <div class="fw-semibold text-primary"><?= e($row['nomor_pelanggan']) ?></div>
                <div class="text-dark"><?= e($row['nama_pelanggan']) ?></div>
                <small class="badge bg-light text-muted border"><?= e($row['kode_golongan']) ?></small>
              </td>
              <td>
                <span class="badge bg-light text-dark border">
                  <?= formatPeriode((int)$row['periode_bulan'], (int)$row['periode_tahun']) ?>
                </span>
              </td>
              <td class="text-muted small"><?= formatTanggal($row['tanggal_catat']) ?></td>
              <td class="text-end"><?= formatAngkaMeter($row['meter_lalu']) ?></td>
              <td class="text-end"><?= formatAngkaMeter($row['meter_kini']) ?></td>
              <td class="text-end fw-bold text-dark"><?= formatM3($row['pemakaian']) ?></td>
              <td class="small text-muted no-print"><?= e($row['nama_petugas'] ?: '-') ?></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
      <tfoot>
        <tr class="fw-bold bg-light">
          <td colspan="7" class="text-end">TOTAL PEMAKAIAN AIR:</td>
          <td class="text-end text-primary fs-6"><?= formatM3($totalPemakaian) ?></td>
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
      <p class="fw-bold mb-5">Kepala Bagian Transmisi & Distribusi,</p>
      <br><br>
      <p class="fw-bold text-decoration-underline mb-0"><?= e(getCurrentUser()['nama_lengkap']) ?></p>
      <p class="small text-muted">Petugas Verifikasi</p>
    </div>
  </div>
</div>

<!-- Disclaimer Note (Web UI) -->
<div class="alert alert-light border text-muted small d-flex align-items-center gap-2 no-print" role="alert">
  <i class="bi bi-info-circle-fill text-primary fs-5"></i>
  <div>
    <strong>Catatan:</strong> Data pencatatan meter air di atas adalah <strong>DATA SIMULASI</strong> PDAM Tirta Keumueneng Kota Langsa untuk keperluan evaluasi sistem.
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
