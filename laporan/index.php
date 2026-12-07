<?php
/**
 * Pusat Laporan Sistem PDAM Tirta Keumueneng
 * Sistem Monitoring PDAM Tirta Keumueneng Kota Langsa
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

requireLogin();

$pageTitle   = 'Pusat Laporan';
$breadcrumbs = [
    ['label' => 'Laporan', 'url' => BASE_URL . '/laporan/index.php'],
];

$daftarLaporan = [
    [
        'title'       => 'Laporan Pelanggan',
        'desc'        => 'Daftar master seluruh pelanggan aktif dan nonaktif, filter golongan tarif, serta tanggal pemasangan.',
        'icon'        => 'bi-people-fill',
        'color_class' => 'stat-blue',
        'url'         => BASE_URL . '/laporan/pelanggan.php',
        'features'    => ['Filter Golongan & Status', 'Export CSV', 'Format Siap Cetak'],
    ],
    [
        'title'       => 'Laporan Pencatatan Meter',
        'desc'        => 'Rekapitulasi berkala angka meter air lalu dan kini, volume pemakaian m³, serta petugas pencatat lapangan.',
        'icon'        => 'bi-clipboard2-pulse-fill',
        'color_class' => 'stat-teal',
        'url'         => BASE_URL . '/laporan/meter.php',
        'features'    => ['Pilihan Periode Bulan/Tahun', 'Pencarian Pelanggan', 'Export CSV'],
    ],
    [
        'title'       => 'Laporan Pemakaian Bulanan',
        'desc'        => 'Analisis tren konsumsi air tahunan, agregasi volume m³ bulanan, rata-rata konsumsi, dan visualisasi grafik.',
        'icon'        => 'bi-bar-chart-line-fill',
        'color_class' => 'stat-purple',
        'url'         => BASE_URL . '/laporan/pemakaian.php',
        'features'    => ['Grafik Interaktif Chart.js', 'Filter Tahunan', 'Export CSV'],
    ],
    [
        'title'       => 'Laporan Monitoring Lonjakan',
        'desc'        => 'Deteksi khusus pelanggan yang mengalami kenaikan pemakaian drastis (≥ ' . THRESHOLD_KENAIKAN . '%) untuk audit dan pengecekan kebocoran.',
        'icon'        => 'bi-exclamation-triangle-fill',
        'color_class' => 'stat-orange',
        'url'         => BASE_URL . '/laporan/monitoring.php',
        'features'    => ['Ambang Batas ' . THRESHOLD_KENAIKAN . '%', 'Analisis Selisih m³', 'Peringatan Dini'],
    ],
    [
        'title'       => 'Laporan Tagihan & Pembayaran',
        'desc'        => 'Rekap status piutang rekening air, rincian biaya beban, administrasi, total tagihan, dan status pelunasan.',
        'icon'        => 'bi-receipt',
        'color_class' => 'stat-green',
        'url'         => BASE_URL . '/laporan/tagihan.php',
        'features'    => ['Filter Status Lunas/Belum', 'Total Rekapitulasi Rp', 'Export CSV'],
    ],
];

require_once __DIR__ . '/../includes/header.php';
?>

<!-- Page Header -->
<div class="page-header">
  <div>
    <h1 class="page-title">Pusat Laporan & Rekapitulasi</h1>
    <p class="page-subtitle">
      Akses laporan operasional, pencatatan meter, evaluasi monitoring pemakaian, dan status tagihan PDAM Tirta Keumueneng.
    </p>
  </div>
</div>

<!-- Grid Kartu Laporan -->
<div class="row g-4 mb-4">
  <?php foreach ($daftarLaporan as $lap): ?>
    <div class="col-md-6 col-lg-4">
      <div class="card h-100 stat-card <?= $lap['color_class'] ?> d-flex flex-column justify-content-between p-4">
        <div>
          <div class="d-flex align-items-center gap-3 mb-3">
            <div class="stat-icon shadow-sm">
              <i class="bi <?= $lap['icon'] ?>"></i>
            </div>
            <div>
              <h5 class="fw-bold text-dark mb-0"><?= e($lap['title']) ?></h5>
              <span class="small text-muted">Modul Rekapitulasi</span>
            </div>
          </div>
          <p class="text-secondary small mb-3">
            <?= e($lap['desc']) ?>
          </p>
          <div class="d-flex flex-wrap gap-1 mb-4">
            <?php foreach ($lap['features'] as $f): ?>
              <span class="badge bg-light text-muted border" style="font-size: 0.68rem;">
                <i class="bi bi-check-circle text-primary me-1"></i><?= e($f) ?>
              </span>
            <?php endforeach; ?>
          </div>
        </div>

        <div>
          <a href="<?= $lap['url'] ?>" class="btn btn-primary w-100 justify-content-center">
            <span>Buka Laporan</span> <i class="bi bi-arrow-right ms-1"></i>
          </a>
        </div>
      </div>
    </div>
  <?php endforeach; ?>
</div>

<!-- Informasi Cetak & Ekspor -->
<div class="card">
  <div class="card-body d-flex flex-column flex-md-row align-items-center justify-content-between gap-3">
    <div class="d-flex align-items-center gap-3">
      <div class="avatar-initial" style="width: 44px; height: 44px; font-size: 1.2rem;">
        <i class="bi bi-printer"></i>
      </div>
      <div>
        <h6 class="fw-bold mb-1">Panduan Cetak Dokumen & Ekspor CSV</h6>
        <p class="mb-0 text-muted small">
          Semua modul laporan telah dilengkapi fitur <strong>Cetak Siap Pakai</strong> dengan kop surat resmi PDAM serta fitur <strong>Ekspor CSV</strong> yang kompatibel dengan Microsoft Excel.
        </p>
      </div>
    </div>
    <span class="badge bg-primary-light text-primary px-3 py-2 fw-semibold">
      Siap Digunakan
    </span>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
