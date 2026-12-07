<?php
/**
 * Laporan Pemakaian Air Bulanan & Tahunan
 * Sistem Monitoring PDAM Tirta Keumueneng Kota Langsa
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

requireLogin();

$pdo = getDB();

// ─── Filter & Parameter ──────────────────────────────────────────────────────
$tahunIni = (int)date('Y');
$tahun    = isset($_GET['tahun']) && $_GET['tahun'] !== '' ? (int)$_GET['tahun'] : $tahunIni;

// ─── Query Agregasi Bulanan ──────────────────────────────────────────────────
$sql = "
    SELECT 
        pm.periode_bulan,
        COUNT(DISTINCT pm.pelanggan_id) AS jumlah_pelanggan,
        COALESCE(SUM(pm.pemakaian), 0)  AS total_pemakaian,
        COALESCE(AVG(pm.pemakaian), 0)  AS rata_pemakaian
    FROM pencatatan_meter pm
    WHERE pm.periode_tahun = ?
    GROUP BY pm.periode_bulan
    ORDER BY pm.periode_bulan ASC
";
$stmt = $pdo->prepare($sql);
$stmt->execute([$tahun]);
$dbRows = $stmt->fetchAll();

// Mapping ke format 12 Bulan Lengkap
$dataBulanan = [];
foreach (NAMA_BULAN as $mNum => $mName) {
    $dataBulanan[$mNum] = [
        'bulan'            => $mNum,
        'nama_bulan'       => $mName,
        'jumlah_pelanggan' => 0,
        'total_pemakaian'  => 0.0,
        'rata_pemakaian'   => 0.0,
    ];
}

foreach ($dbRows as $row) {
    $b = (int)$row['periode_bulan'];
    if (isset($dataBulanan[$b])) {
        $dataBulanan[$b]['jumlah_pelanggan'] = (int)$row['jumlah_pelanggan'];
        $dataBulanan[$b]['total_pemakaian']  = (float)$row['total_pemakaian'];
        $dataBulanan[$b]['rata_pemakaian']   = (float)$row['rata_pemakaian'];
    }
}

// ─── Hitung Rekapitulasi Tahunan ─────────────────────────────────────────────
$grandTotalVolume     = 0.0;
$totalBulanAdaData    = 0;
$maxPemakaianBulan    = null;
$maxPemakaianVolume   = -1;

$chartLabels = [];
$chartData   = [];

foreach ($dataBulanan as $b => $d) {
    $grandTotalVolume += $d['total_pemakaian'];
    if ($d['jumlah_pelanggan'] > 0) {
        $totalBulanAdaData++;
        if ($d['total_pemakaian'] > $maxPemakaianVolume) {
            $maxPemakaianVolume = $d['total_pemakaian'];
            $maxPemakaianBulan  = $d['nama_bulan'];
        }
    }
    $chartLabels[] = substr($d['nama_bulan'], 0, 3);
    $chartData[]   = round($d['total_pemakaian'], 2);
}

$rataBulanan = $totalBulanAdaData > 0 ? ($grandTotalVolume / $totalBulanAdaData) : 0.0;

// ─── Ekspor CSV ──────────────────────────────────────────────────────────────
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $headers = ['No', 'Bulan', 'Tahun', 'Jumlah Pelanggan Tercatat', 'Total Pemakaian (m3)', 'Rata-rata Pemakaian (m3)'];
    $csvRows = [];
    foreach ($dataBulanan as $b => $d) {
        $csvRows[] = [
            $b,
            $d['nama_bulan'],
            $tahun,
            $d['jumlah_pelanggan'],
            $d['total_pemakaian'],
            round($d['rata_pemakaian'], 2),
        ];
    }
    exportCSV($headers, $csvRows, 'Laporan_Pemakaian_Bulanan_' . $tahun . '.csv');
}

$pageTitle   = 'Laporan Pemakaian Bulanan ' . $tahun;
$breadcrumbs = [
    ['label' => 'Laporan', 'url' => BASE_URL . '/laporan/index.php'],
    ['label' => 'Pemakaian Bulanan', 'url' => '#'],
];

// Siapkan script Chart.js via $extraJs
$chartLabelsJson = json_encode($chartLabels);
$chartDataJson   = json_encode($chartData);
$extraJs = <<<EOT
<script>
document.addEventListener('DOMContentLoaded', function() {
    const ctx = document.getElementById('chartPemakaianBulanan');
    if (ctx) {
        new Chart(ctx, {
            type: 'bar',
            data: {
                labels: {$chartLabelsJson},
                datasets: [{
                    label: 'Total Pemakaian (m³)',
                    data: {$chartDataJson},
                    backgroundColor: 'rgba(30, 64, 175, 0.75)',
                    hoverBackgroundColor: '#1e40af',
                    borderColor: '#1e40af',
                    borderWidth: 1,
                    borderRadius: 4,
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: true,
                        position: 'top',
                        labels: { font: { family: 'Inter', size: 12 } }
                    },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                return ' ' + context.parsed.y.toLocaleString('id-ID', {minimumFractionDigits: 2}) + ' m³';
                            }
                        }
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        grid: { color: '#f1f5f9' },
                        title: { display: true, text: 'Volume Konsumsi (m³)', font: { size: 11 } }
                    },
                    x: {
                        grid: { display: false }
                    }
                }
            }
        });
    }
});
</script>
EOT;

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
    Laporan Rekapitulasi Pemakaian Air Bulanan
  </h4>
  <div style="font-size: 9.5pt; color: #333;">
    Tahun Anggaran: <strong><?= $tahun ?></strong>
  </div>
</div>

<!-- Page Header (Web UI) -->
<div class="page-header no-print">
  <div>
    <h1 class="page-title">Laporan Pemakaian Air Bulanan</h1>
    <p class="page-subtitle">
      Agregasi konsumsi air bersih bulanan dan visualisasi grafik tahun <strong><?= $tahun ?></strong>
    </p>
  </div>
  <div class="d-flex align-items-center gap-2">
    <button onclick="window.print()" class="btn btn-outline-secondary">
      <i class="bi bi-printer"></i> Cetak Dokumen
    </button>
    <a href="?tahun=<?= $tahun ?>&export=csv" class="btn btn-success">
      <i class="bi bi-file-earmark-spreadsheet"></i> Ekspor CSV
    </a>
  </div>
</div>

<!-- Ringkasan Tahunan (Web UI) -->
<div class="row g-3 mb-4 no-print">
  <div class="col-md-4">
    <div class="stat-card stat-blue">
      <div class="stat-icon"><i class="bi bi-water"></i></div>
      <div>
        <div class="stat-value"><?= formatM3($grandTotalVolume) ?></div>
        <div class="stat-label">Total Volume Air Tahun <?= $tahun ?></div>
      </div>
    </div>
  </div>
  <div class="col-md-4">
    <div class="stat-card stat-teal">
      <div class="stat-icon"><i class="bi bi-speedometer"></i></div>
      <div>
        <div class="stat-value"><?= formatM3($rataBulanan) ?></div>
        <div class="stat-label">Rata-rata Konsumsi / Bulan</div>
      </div>
    </div>
  </div>
  <div class="col-md-4">
    <div class="stat-card stat-purple">
      <div class="stat-icon"><i class="bi bi-trophy"></i></div>
      <div>
        <div class="stat-value fs-5">
          <?= $maxPemakaianBulan ? e($maxPemakaianBulan) : '-' ?>
        </div>
        <div class="stat-label">Bulan Konsumsi Tertinggi (<?= $maxPemakaianVolume >= 0 ? formatM3($maxPemakaianVolume) : '-' ?>)</div>
      </div>
    </div>
  </div>
</div>

<!-- Filter Bar (no-print) -->
<div class="card mb-4 no-print">
  <form method="GET" action="" class="card-body d-flex align-items-center gap-3 py-3">
    <label class="form-label mb-0 fw-semibold">Pilih Tahun Laporan:</label>
    <select name="tahun" class="form-select" style="max-width: 150px;" onchange="this.form.submit()">
      <?php for ($y = date('Y') + 1; $y >= date('Y') - 5; $y--): ?>
        <option value="<?= $y ?>" <?= $tahun === $y ? 'selected' : '' ?>><?= $y ?></option>
      <?php endfor; ?>
    </select>
    <button type="submit" class="btn btn-primary">
      <i class="bi bi-arrow-repeat"></i> Muat Data
    </button>
  </form>
</div>

<!-- Grafik Batang Konsumsi Bulanan (no-print) -->
<div class="card mb-4 no-print">
  <div class="card-header">
    <h3 class="card-title">
      <i class="bi bi-bar-chart-fill text-primary"></i> Grafik Distribusi Pemakaian Air per Bulan Tahun <?= $tahun ?>
    </h3>
  </div>
  <div class="card-body">
    <div class="chart-container" style="height: 300px;">
      <canvas id="chartPemakaianBulanan"></canvas>
    </div>
  </div>
</div>

<!-- Tabel Data Agregasi Bulanan -->
<div class="card table-card mb-4">
  <div class="card-header no-print">
    <h3 class="card-title">
      <i class="bi bi-table text-primary"></i> Tabel Rekapitulasi Konsumsi Bulanan
    </h3>
  </div>
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead>
        <tr>
          <th class="text-center" style="width: 50px;">No</th>
          <th>Bulan</th>
          <th class="text-center">Jumlah Pelanggan Tercatat</th>
          <th class="text-end">Total Pemakaian (m³)</th>
          <th class="text-end">Rata-rata Konsumsi / Pelanggan (m³)</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($dataBulanan as $b => $d): ?>
          <tr>
            <td class="text-center text-muted"><?= $b ?></td>
            <td class="fw-semibold text-dark"><?= e($d['nama_bulan']) ?> <?= $tahun ?></td>
            <td class="text-center">
              <?php if ($d['jumlah_pelanggan'] > 0): ?>
                <span class="badge bg-light text-dark border"><?= number_format($d['jumlah_pelanggan'], 0, ',', '.') ?> Pelanggan</span>
              <?php else: ?>
                <span class="text-muted">-</span>
              <?php endif; ?>
            </td>
            <td class="text-end fw-bold">
              <?php if ($d['total_pemakaian'] > 0): ?>
                <?= formatM3($d['total_pemakaian']) ?>
              <?php else: ?>
                <span class="text-muted">0,00 m³</span>
              <?php endif; ?>
            </td>
            <td class="text-end text-muted">
              <?php if ($d['rata_pemakaian'] > 0): ?>
                <?= formatM3($d['rata_pemakaian']) ?>
              <?php else: ?>
                -
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
      <tfoot>
        <tr class="fw-bold bg-light">
          <td colspan="3" class="text-end">TOTAL KONSUMSI TAHUN <?= $tahun ?>:</td>
          <td class="text-end text-primary fs-6"><?= formatM3($grandTotalVolume) ?></td>
          <td class="text-end text-muted small">Rata-rata: <?= formatM3($rataBulanan) ?> / bln</td>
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
      <p class="fw-bold mb-5">Kepala Bagian Hubungan Langganan,</p>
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
    <strong>Catatan:</strong> Seluruh data pemakaian air bulanan di atas merupakan <strong>DATA SIMULASI</strong> PDAM Tirta Keumueneng Kota Langsa untuk keperluan analisis kinerja aplikasi.
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
