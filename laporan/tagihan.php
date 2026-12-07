<?php
/**
 * Laporan Tagihan & Realisasi Pembayaran Air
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
$status       = trim($_GET['status'] ?? '');
$search       = trim($_GET['search'] ?? '');

$where = ["t.periode_bulan = :bulan", "t.periode_tahun = :tahun"];
$params = [
    ':bulan' => $periodeBulan,
    ':tahun' => $periodeTahun,
];

if ($status === 'lunas' || $status === 'belum_lunas') {
    $where[] = "t.status = :status";
    $params[':status'] = $status;
}

if ($search !== '') {
    $where[] = "(t.nomor_tagihan LIKE :search1 OR p.nomor_pelanggan LIKE :search2 OR p.nama_pelanggan LIKE :search3)";
    $params[':search1'] = '%' . $search . '%';
    $params[':search2'] = '%' . $search . '%';
    $params[':search3'] = '%' . $search . '%';
}

$whereSql = implode(' AND ', $where);

// ─── Query Data Tagihan ──────────────────────────────────────────────────────
$sql = "
    SELECT 
        t.*,
        p.nomor_pelanggan,
        p.nama_pelanggan,
        g.kode_golongan,
        g.nama_golongan,
        pb.tanggal_bayar,
        pb.jumlah_bayar
    FROM tagihan t
    JOIN pelanggan p ON p.id = t.pelanggan_id
    JOIN golongan_tarif g ON g.id = t.golongan_id
    LEFT JOIN pembayaran pb ON pb.tagihan_id = t.id
    WHERE {$whereSql}
    ORDER BY t.id ASC
";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

// ─── Hitung Rekapitulasi Summary ─────────────────────────────────────────────
$countTotal      = count($rows);
$sumTotalTagihan = 0.0;
$countLunas      = 0;
$sumLunas        = 0.0;
$countBelumLunas = 0;
$sumBelumLunas   = 0.0;

foreach ($rows as $r) {
    $nominal = (float)$r['total_tagihan'];
    $sumTotalTagihan += $nominal;
    if ($r['status'] === 'lunas') {
        $countLunas++;
        $sumLunas += $nominal;
    } else {
        $countBelumLunas++;
        $sumBelumLunas += $nominal;
    }
}

// ─── Ekspor CSV ──────────────────────────────────────────────────────────────
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $headers = [
        'No', 'Nomor Tagihan', 'Nomor Pelanggan', 'Nama Pelanggan', 'Golongan',
        'Periode', 'Pemakaian (m3)', 'Biaya Pemakaian (Rp)', 'Biaya Admin (Rp)', 
        'Biaya Beban (Rp)', 'Total Tagihan (Rp)', 'Status', 'Tanggal Bayar'
    ];
    $csvData = [];
    foreach ($rows as $idx => $r) {
        $csvData[] = [
            $idx + 1,
            $r['nomor_tagihan'],
            $r['nomor_pelanggan'],
            $r['nama_pelanggan'],
            $r['kode_golongan'],
            formatPeriode((int)$r['periode_bulan'], (int)$r['periode_tahun']),
            $r['pemakaian'],
            $r['biaya_pemakaian'],
            $r['biaya_admin'],
            $r['biaya_beban'],
            $r['total_tagihan'],
            $r['status'] === 'lunas' ? 'Lunas' : 'Belum Lunas',
            $r['tanggal_bayar'] ?: '-',
        ];
    }
    exportCSV($headers, $csvData, 'Laporan_Tagihan_PDAM_' . $periodeTahun . str_pad($periodeBulan, 2, '0', STR_PAD_LEFT) . '.csv');
}

$pageTitle   = 'Laporan Tagihan & Pembayaran';
$breadcrumbs = [
    ['label' => 'Laporan', 'url' => BASE_URL . '/laporan/index.php'],
    ['label' => 'Tagihan Air', 'url' => '#'],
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
    Laporan Tagihan Rekening Air Pelanggan
  </h4>
  <div style="font-size: 9.5pt; color: #333;">
    Periode Tagihan: <strong><?= formatPeriode($periodeBulan, $periodeTahun) ?></strong>
  </div>
</div>

<!-- Page Header (Web UI) -->
<div class="page-header no-print">
  <div>
    <h1 class="page-title">Laporan Tagihan Rekening Air</h1>
    <p class="page-subtitle">
      Rincian penerbitan rekening tagihan air, status piutang, dan penerimaan pembayaran periode <strong><?= formatPeriode($periodeBulan, $periodeTahun) ?></strong>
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

<!-- Ringkasan Statistik Piutang & Realisasi (Web UI) -->
<div class="row g-3 mb-4 no-print">
  <div class="col-md-4">
    <div class="stat-card stat-blue">
      <div class="stat-icon"><i class="bi bi-receipt"></i></div>
      <div>
        <div class="stat-value"><?= formatRupiah($sumTotalTagihan) ?></div>
        <div class="stat-label">Total Tagihan (<?= $countTotal ?> Rekening)</div>
      </div>
    </div>
  </div>
  <div class="col-md-4">
    <div class="stat-card stat-green">
      <div class="stat-icon"><i class="bi bi-check2-circle"></i></div>
      <div>
        <div class="stat-value text-success"><?= formatRupiah($sumLunas) ?></div>
        <div class="stat-label">Realisasi Lunas (<?= $countLunas ?> Rekening)</div>
      </div>
    </div>
  </div>
  <div class="col-md-4">
    <div class="stat-card stat-red">
      <div class="stat-icon"><i class="bi bi-clock-history"></i></div>
      <div>
        <div class="stat-value text-danger"><?= formatRupiah($sumBelumLunas) ?></div>
        <div class="stat-label">Belum Lunas / Piutang (<?= $countBelumLunas ?> Rekening)</div>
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
      <label class="form-label mb-1">Status</label>
      <select name="status" class="form-select">
        <option value="">Semua Status</option>
        <option value="lunas" <?= $status === 'lunas' ? 'selected' : '' ?>>Lunas</option>
        <option value="belum_lunas" <?= $status === 'belum_lunas' ? 'selected' : '' ?>>Belum Lunas</option>
      </select>
    </div>

    <div class="me-2">
      <label class="form-label mb-1">Cari</label>
      <input type="text" name="search" class="form-control" placeholder="No. Tagihan / Pelanggan..." value="<?= e($search) ?>">
    </div>

    <div>
      <button type="submit" class="btn btn-primary">
        <i class="bi bi-funnel"></i> Filter
      </button>
      <a href="<?= BASE_URL ?>/laporan/tagihan.php" class="btn btn-outline-secondary">Reset</a>
    </div>
  </form>

  <!-- Tabel Tagihan -->
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead>
        <tr>
          <th class="text-center" style="width: 45px;">No</th>
          <th>Nomor Tagihan</th>
          <th>Pelanggan</th>
          <th>Periode</th>
          <th class="text-end">Pemakaian</th>
          <th class="text-end">Total Tagihan</th>
          <th class="text-center">Status</th>
          <th>Tgl Bayar</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($rows)): ?>
          <tr>
            <td colspan="8">
              <div class="empty-state">
                <i class="bi bi-receipt-cutoff empty-icon"></i>
                <p>Tidak ada data tagihan pada periode <strong><?= formatPeriode($periodeBulan, $periodeTahun) ?></strong>.</p>
              </div>
            </td>
          </tr>
        <?php else: ?>
          <?php foreach ($rows as $index => $row): ?>
            <tr>
              <td class="text-center text-muted"><?= $index + 1 ?></td>
              <td class="fw-semibold text-secondary small"><?= e($row['nomor_tagihan']) ?></td>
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
              <td class="text-end"><?= formatM3($row['pemakaian']) ?></td>
              <td class="text-end fw-bold text-dark"><?= formatRupiah($row['total_tagihan']) ?></td>
              <td class="text-center">
                <?= badgeStatus($row['status']) ?>
              </td>
              <td class="small">
                <?php if ($row['status'] === 'lunas' && !empty($row['tanggal_bayar'])): ?>
                  <span class="text-success"><i class="bi bi-calendar-check me-1"></i><?= formatTanggal($row['tanggal_bayar']) ?></span>
                <?php else: ?>
                  <span class="text-muted">-</span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
      <tfoot>
        <tr class="fw-bold bg-light">
          <td colspan="5" class="text-end">TOTAL TAGIHAN:</td>
          <td class="text-end text-primary fs-6"><?= formatRupiah($sumTotalTagihan) ?></td>
          <td colspan="2" class="text-center small">
            Lunas: <span class="text-success"><?= formatRupiah($sumLunas) ?></span> | 
            Belum: <span class="text-danger"><?= formatRupiah($sumBelumLunas) ?></span>
          </td>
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
      <p class="fw-bold mb-5">Kepala Bagian Keuangan & Kasir,</p>
      <br><br>
      <p class="fw-bold text-decoration-underline mb-0"><?= e(getCurrentUser()['nama_lengkap']) ?></p>
      <p class="small text-muted">Petugas Verifikasi Keuangan</p>
    </div>
  </div>
</div>

<!-- Disclaimer Note (Web UI) -->
<div class="alert alert-light border text-muted small d-flex align-items-center gap-2 no-print" role="alert">
  <i class="bi bi-info-circle-fill text-primary fs-5"></i>
  <div>
    <strong>Catatan:</strong> Data dan rincian tarif tagihan rekening air di atas adalah <strong>DATA SIMULASI</strong> PDAM Tirta Keumueneng Kota Langsa.
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
