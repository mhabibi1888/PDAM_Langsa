<?php
/**
 * Detail Monitoring Pemakaian Air Pelanggan
 * Sistem Monitoring PDAM Tirta Keumueneng Kota Langsa
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

requireLogin();

$pdo = getDB();
$id  = (int)($_GET['id'] ?? 0);

if ($id <= 0) {
    setFlash('danger', 'ID Pencatatan meter tidak valid.');
    redirect(BASE_URL . '/monitoring/index.php');
}

// ─── Ambil Data Pencatatan Terpilih & Pelanggan ────────────────────────────────
$queryDetail = "
    SELECT 
        pm.*,
        p.id AS pelanggan_id,
        p.nomor_pelanggan,
        p.nama_pelanggan,
        p.alamat,
        p.no_telepon,
        p.tanggal_pasang,
        p.status AS status_pelanggan,
        g.kode_golongan,
        g.nama_golongan,
        g.tarif_blok_1,
        g.tarif_blok_2,
        g.tarif_blok_3,
        g.biaya_admin,
        g.biaya_beban,
        u.nama_lengkap AS nama_petugas
    FROM pencatatan_meter pm
    JOIN pelanggan p ON p.id = pm.pelanggan_id
    JOIN golongan_tarif g ON g.id = p.golongan_id
    LEFT JOIN users u ON u.id = pm.petugas_id
    WHERE pm.id = ?
    LIMIT 1
";
$stmt = $pdo->prepare($queryDetail);
$stmt->execute([$id]);
$current = $stmt->fetch();

if (!$current) {
    setFlash('danger', 'Data pencatatan meter tidak ditemukan.');
    redirect(BASE_URL . '/monitoring/index.php');
}

$pelangganId  = (int)$current['pelanggan_id'];
$periodeBulan = (int)$current['periode_bulan'];
$periodeTahun = (int)$current['periode_tahun'];

// ─── Ambil Data Bulan Sebelumnya Khusus Record Ini ────────────────────────────
$prevBulan = ($periodeBulan === 1) ? 12 : $periodeBulan - 1;
$prevTahun = ($periodeBulan === 1) ? $periodeTahun - 1 : $periodeTahun;

$stmtPrev = $pdo->prepare("
    SELECT pemakaian 
    FROM pencatatan_meter 
    WHERE pelanggan_id = ? AND periode_bulan = ? AND periode_tahun = ?
    LIMIT 1
");
$stmtPrev->execute([$pelangganId, $prevBulan, $prevTahun]);
$prevRecord = $stmtPrev->fetch();
$pemakaianLalu = $prevRecord ? (float)$prevRecord['pemakaian'] : null;
$pemakaianKini = (float)$current['pemakaian'];

$persenPerubahan = ($pemakaianLalu !== null) ? hitungPersentasePerubahan($pemakaianKini, $pemakaianLalu) : null;
$peringatanAktif = ($pemakaianLalu !== null) && isPeringatan($pemakaianKini, $pemakaianLalu);

// ─── Riwayat 6 Bulan Terakhir Pelanggan Ini ──────────────────────────────────
// Ambil hingga 7 record untuk menghitung perubahan pada 6 record terakhir
$stmtHistory = $pdo->prepare("
    SELECT pm.*, u.nama_lengkap AS nama_petugas
    FROM pencatatan_meter pm
    LEFT JOIN users u ON u.id = pm.petugas_id
    WHERE pm.pelanggan_id = ?
    ORDER BY pm.periode_tahun DESC, pm.periode_bulan DESC
    LIMIT 7
");
$stmtHistory->execute([$pelangganId]);
$rawHistory = $stmtHistory->fetchAll();

// Map previous usage untuk setiap record riwayat
$history = [];
for ($i = 0; $i < min(6, count($rawHistory)); $i++) {
    $item = $rawHistory[$i];
    $itemPrevPemakaian = isset($rawHistory[$i + 1]) ? (float)$rawHistory[$i + 1]['pemakaian'] : null;
    $itemPersen = ($itemPrevPemakaian !== null) 
        ? hitungPersentasePerubahan((float)$item['pemakaian'], $itemPrevPemakaian) 
        : null;
    $item['pemakaian_sebelumnya'] = $itemPrevPemakaian;
    $item['persen_perubahan']     = $itemPersen;
    $history[] = $item;
}

// Data untuk Chart.js (diurutkan kronologis dari yang terlama ke terbaru)
$chartHistory = array_reverse($history);
$chartLabels  = [];
$chartData    = [];
foreach ($chartHistory as $ch) {
    $chartLabels[] = substr(getNamaBulan((int)$ch['periode_bulan']), 0, 3) . ' ' . $ch['periode_tahun'];
    $chartData[]   = (float)$ch['pemakaian'];
}

// ─── Halaman ─────────────────────────────────────────────────────────────────
$pageTitle   = 'Detail Monitoring Pelanggan ' . $current['nomor_pelanggan'];
$breadcrumbs = [
    ['label' => 'Monitoring', 'url' => BASE_URL . '/monitoring/index.php'],
    ['label' => 'Detail Pemakaian', 'url' => '#'],
];

// Siapkan script Chart.js via $extraJs
$chartLabelsJson = json_encode($chartLabels);
$chartDataJson   = json_encode($chartData);
$extraJs = <<<EOT
<script>
document.addEventListener('DOMContentLoaded', function() {
    const ctx = document.getElementById('chartRiwayatPemakaian');
    if (ctx) {
        new Chart(ctx, {
            type: 'line',
            data: {
                labels: {$chartLabelsJson},
                datasets: [{
                    label: 'Pemakaian Air (m³)',
                    data: {$chartDataJson},
                    borderColor: '#1e40af',
                    backgroundColor: 'rgba(30, 64, 175, 0.12)',
                    fill: true,
                    tension: 0.35,
                    borderWidth: 2.5,
                    pointBackgroundColor: '#1e40af',
                    pointBorderColor: '#ffffff',
                    pointBorderWidth: 2,
                    pointRadius: 5,
                    pointHoverRadius: 7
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
                        title: { display: true, text: 'Volume (m³)', font: { size: 11 } }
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

<!-- Page Header -->
<div class="page-header">
  <div>
    <h1 class="page-title">Detail Monitoring Pemakaian Air</h1>
    <p class="page-subtitle">
      Data riwayat dan grafik konsumsi air pelanggan <strong><?= e($current['nama_pelanggan']) ?></strong> (<?= e($current['nomor_pelanggan']) ?>)
    </p>
  </div>
  <div class="d-flex align-items-center gap-2">
    <a href="<?= BASE_URL ?>/monitoring/index.php?periode_bulan=<?= $periodeBulan ?>&periode_tahun=<?= $periodeTahun ?>" 
       class="btn btn-outline-secondary">
      <i class="bi bi-arrow-left"></i> Kembali ke Monitoring
    </a>
    <a href="<?= BASE_URL ?>/meter/edit.php?id=<?= $current['id'] ?>" 
       class="btn btn-primary">
      <i class="bi bi-pencil-square"></i> Edit Meter
    </a>
  </div>
</div>

<!-- Alert Peringatan Lonjakan Pemakaian -->
<?php if ($peringatanAktif): ?>
  <div class="alert alert-warning border border-warning shadow-sm mb-4" role="alert">
    <div class="d-flex align-items-start gap-3">
      <i class="bi bi-exclamation-triangle-fill fs-2 text-warning flex-shrink-0 mt-1"></i>
      <div>
        <h5 class="alert-heading fw-bold mb-1">Peringatan: Terdeteksi Lonjakan Konsumsi Air!</h5>
        <p class="mb-2">
          Pemakaian air pelanggan pada periode <strong><?= formatPeriode($periodeBulan, $periodeTahun) ?></strong> tercatat sebesar 
          <strong><?= formatM3($pemakaianKini) ?></strong>, meningkat sebesar 
          <strong class="text-danger"><?= number_format($persenPerubahan, 1, ',', '.') ?>%</strong> 
          dibandingkan bulan sebelumnya (<?= formatM3($pemakaianLalu) ?>).
        </p>
        <div class="small text-muted">
          <i class="bi bi-lightbulb me-1"></i> Rekomendasi Petugas: Segera lakukan pengecekan fisik instalasi meteran di lokasi pelanggan untuk memeriksa potensi kebocoran pipa bawah tanah, keran rusak, atau ketidakwajaran penggunaan lainnya.
        </div>
      </div>
    </div>
  </div>
<?php endif; ?>

<div class="row g-4 mb-4">
  <!-- Kartu Data Pelanggan -->
  <div class="col-lg-5">
    <div class="card h-100">
      <div class="card-header">
        <h3 class="card-title">
          <i class="bi bi-person-badge text-primary"></i> Informasi Pelanggan
        </h3>
        <?= badgeStatus($current['status_pelanggan']) ?>
      </div>
      <div class="card-body">
        <table class="table table-borderless table-sm mb-0">
          <tbody>
            <tr>
              <td class="text-muted" style="width: 140px;">No. Pelanggan</td>
              <td class="fw-bold text-primary"><?= e($current['nomor_pelanggan']) ?></td>
            </tr>
            <tr>
              <td class="text-muted">Nama Pelanggan</td>
              <td class="fw-semibold text-dark"><?= e($current['nama_pelanggan']) ?></td>
            </tr>
            <tr>
              <td class="text-muted">Golongan Tarif</td>
              <td>
                <span class="badge bg-light text-dark border">
                  <?= e($current['kode_golongan']) ?>
                </span>
                <span class="ms-1 small"><?= e($current['nama_golongan']) ?></span>
              </td>
            </tr>
            <tr>
              <td class="text-muted">Alamat</td>
              <td><?= nl2br(e($current['alamat'])) ?></td>
            </tr>
            <tr>
              <td class="text-muted">No. Telepon</td>
              <td><?= e($current['no_telepon'] ?: '-') ?></td>
            </tr>
            <tr>
              <td class="text-muted">Tanggal Pasang</td>
              <td><?= formatTanggal($current['tanggal_pasang'], true) ?></td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- Kartu Hasil Pencatatan Periode Terpilih -->
  <div class="col-lg-7">
    <div class="card h-100">
      <div class="card-header">
        <h3 class="card-title">
          <i class="bi bi-speedometer2 text-primary"></i> Pencatatan Meter Periode Ini
        </h3>
        <span class="badge bg-primary">
          <?= formatPeriode($periodeBulan, $periodeTahun) ?>
        </span>
      </div>
      <div class="card-body">
        <div class="row g-3 mb-3">
          <div class="col-sm-4">
            <div class="p-3 bg-light rounded text-center border">
              <span class="text-muted d-block small">Meter Lalu</span>
              <strong class="fs-5 text-secondary"><?= formatAngkaMeter($current['meter_lalu']) ?></strong>
            </div>
          </div>
          <div class="col-sm-4">
            <div class="p-3 bg-light rounded text-center border">
              <span class="text-muted d-block small">Meter Kini</span>
              <strong class="fs-5 text-dark"><?= formatAngkaMeter($current['meter_kini']) ?></strong>
            </div>
          </div>
          <div class="col-sm-4">
            <div class="p-3 rounded text-center border <?= $peringatanAktif ? 'bg-warning-subtle border-warning' : 'bg-primary-light border-primary' ?>">
              <span class="text-muted d-block small">Pemakaian Air</span>
              <strong class="fs-5 <?= $peringatanAktif ? 'text-danger' : 'text-primary' ?>">
                <?= formatM3($pemakaianKini) ?>
              </strong>
            </div>
          </div>
        </div>

        <table class="table table-sm table-borderless mb-0">
          <tbody>
            <tr>
              <td class="text-muted" style="width: 150px;">No. Pencatatan</td>
              <td class="fw-semibold"><?= e($current['nomor_pencatatan']) ?></td>
            </tr>
            <tr>
              <td class="text-muted">Tanggal Catat</td>
              <td><?= formatTanggal($current['tanggal_catat'], true) ?></td>
            </tr>
            <tr>
              <td class="text-muted">Petugas Pencatat</td>
              <td><?= e($current['nama_petugas'] ?: '-') ?></td>
            </tr>
            <tr>
              <td class="text-muted">Status Koreksi</td>
              <td>
                <?php if ($current['status_koreksi']): ?>
                  <span class="badge bg-warning text-dark">Terkoreksi</span>
                <?php else: ?>
                  <span class="badge bg-light text-muted border">Asli</span>
                <?php endif; ?>
              </td>
            </tr>
            <tr>
              <td class="text-muted">Catatan Petugas</td>
              <td><?= e($current['catatan'] ?: 'Tidak ada catatan.') ?></td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<!-- Grafik Tren Pemakaian 6 Bulan -->
<div class="card mb-4">
  <div class="card-header">
    <h3 class="card-title">
      <i class="bi bi-graph-up text-primary"></i> Tren Pemakaian Air (6 Bulan Terakhir)
    </h3>
  </div>
  <div class="card-body">
    <div class="chart-container" style="height: 280px;">
      <canvas id="chartRiwayatPemakaian"></canvas>
    </div>
  </div>
</div>

<!-- Tabel Riwayat 6 Bulan Terakhir -->
<div class="card table-card mb-4">
  <div class="card-header">
    <h3 class="card-title">
      <i class="bi bi-clock-history text-primary"></i> Riwayat Pencatatan Meter (Hingga 6 Bulan Terakhir)
    </h3>
  </div>
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead>
        <tr>
          <th>Periode</th>
          <th class="text-end">Meter Lalu</th>
          <th class="text-end">Meter Kini</th>
          <th class="text-end">Pemakaian</th>
          <th class="text-center">vs Bulan Lalu (%)</th>
          <th>Petugas</th>
          <th>Tanggal Catat</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($history)): ?>
          <tr>
            <td colspan="7" class="text-center py-4 text-muted">
              Belum ada data riwayat pencatatan untuk pelanggan ini.
            </td>
          </tr>
        <?php else: ?>
          <?php foreach ($history as $h): ?>
            <?php 
              $isCurrentRow = ($h['id'] == $current['id']);
              $hPersen = $h['persen_perubahan'];
            ?>
            <tr class="<?= $isCurrentRow ? 'table-primary bg-opacity-25 fw-semibold' : '' ?>">
              <td>
                <span class="badge bg-light text-dark border">
                  <?= formatPeriode((int)$h['periode_bulan'], (int)$h['periode_tahun']) ?>
                </span>
                <?php if ($isCurrentRow): ?>
                  <span class="badge bg-primary ms-1">Periode Terpilih</span>
                <?php endif; ?>
              </td>
              <td class="text-end"><?= formatAngkaMeter($h['meter_lalu']) ?></td>
              <td class="text-end"><?= formatAngkaMeter($h['meter_kini']) ?></td>
              <td class="text-end fw-bold"><?= formatM3($h['pemakaian']) ?></td>
              <td class="text-center">
                <?php if ($h['pemakaian_sebelumnya'] === null): ?>
                  <span class="badge bg-info text-dark">Data Awal</span>
                <?php elseif ($hPersen === null): ?>
                  <span class="text-muted">-</span>
                <?php elseif ($hPersen > 0): ?>
                  <span class="text-danger fw-semibold">
                    <i class="bi bi-arrow-up-right"></i> +<?= number_format($hPersen, 1, ',', '.') ?>%
                  </span>
                <?php elseif ($hPersen < 0): ?>
                  <span class="text-success fw-semibold">
                    <i class="bi bi-arrow-down-right"></i> <?= number_format($hPersen, 1, ',', '.') ?>%
                  </span>
                <?php else: ?>
                  <span class="text-muted"><i class="bi bi-dash"></i> 0,0%</span>
                <?php endif; ?>
              </td>
              <td><?= e($h['nama_petugas'] ?: '-') ?></td>
              <td class="text-muted small"><?= formatTanggal($h['tanggal_catat']) ?></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Disclaimer Note -->
<div class="alert alert-light border text-muted small d-flex align-items-center gap-2" role="alert">
  <i class="bi bi-shield-exclamation text-secondary fs-5"></i>
  <div>
    <strong>Disclaimer:</strong> Informasi monitoring pemakaian dan tarif ini merupakan <strong>DATA SIMULASI</strong> Sistem Monitoring PDAM Tirta Keumueneng Kota Langsa.
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
