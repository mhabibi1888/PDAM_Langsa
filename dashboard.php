<?php
/**
 * Dashboard Utama
 * Sistem Monitoring PDAM Tirta Keumueneng Kota Langsa
 */
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';

requireLogin();

$pdo = getDB();

// ─── Statistik Pelanggan ───────────────────────────
$stmtPelanggan = $pdo->query(
    "SELECT
        COUNT(*)                                         AS total,
        SUM(status = 'aktif')                           AS aktif,
        SUM(status = 'nonaktif')                        AS nonaktif
     FROM pelanggan"
);
$statPelanggan = $stmtPelanggan->fetch();

// ─── Statistik Bulan Berjalan ─────────────────────
$bulanIni = (int)date('n');
$tahunIni = (int)date('Y');

$stmtBulanIni = $pdo->prepare(
    "SELECT
        COALESCE(SUM(pm.pemakaian), 0)  AS total_pemakaian,
        COUNT(pm.id)                     AS jumlah_catat
     FROM pencatatan_meter pm
     WHERE pm.periode_bulan = ? AND pm.periode_tahun = ?"
);
$stmtBulanIni->execute([$bulanIni, $tahunIni]);
$statBulan = $stmtBulanIni->fetch();

$stmtTagihanBulan = $pdo->prepare(
    "SELECT
        COALESCE(SUM(total_tagihan), 0)       AS total_tagihan,
        SUM(status = 'belum_lunas')           AS belum_lunas,
        SUM(status = 'lunas')                 AS lunas,
        COALESCE(SUM(CASE WHEN status='belum_lunas' THEN total_tagihan ELSE 0 END), 0)
                                              AS total_belum_lunas
     FROM tagihan
     WHERE periode_bulan = ? AND periode_tahun = ?"
);
$stmtTagihanBulan->execute([$bulanIni, $tahunIni]);
$statTagihan = $stmtTagihanBulan->fetch();

// ─── Grafik 6 Bulan Terakhir ───────────────────────
$grafik6Bulan = [];
for ($i = 5; $i >= 0; $i--) {
    $ts   = mktime(0, 0, 0, $bulanIni - $i, 1, $tahunIni);
    $bln  = (int)date('n', $ts);
    $thn  = (int)date('Y', $ts);
    $lbl  = substr(NAMA_BULAN[$bln], 0, 3) . ' ' . $thn;

    $s = $pdo->prepare(
        "SELECT COALESCE(SUM(pemakaian), 0) AS total
         FROM pencatatan_meter
         WHERE periode_bulan = ? AND periode_tahun = ?"
    );
    $s->execute([$bln, $thn]);
    $grafik6Bulan[] = [
        'label' => $lbl,
        'total' => round((float)$s->fetchColumn(), 2),
    ];
}

// ─── Pencatatan Meter Terbaru ──────────────────────
$stmtMeterTerbaru = $pdo->query(
    "SELECT pm.*, p.nama_pelanggan, p.nomor_pelanggan,
            u.nama_lengkap AS nama_petugas
     FROM pencatatan_meter pm
     JOIN pelanggan p ON p.id = pm.pelanggan_id
     JOIN users u     ON u.id = pm.petugas_id
     ORDER BY pm.created_at DESC
     LIMIT 8"
);
$meterTerbaru = $stmtMeterTerbaru->fetchAll();

// ─── Pelanggan Pemakaian Tertinggi Bulan Ini ──────
$stmtTop = $pdo->prepare(
    "SELECT pm.pemakaian, p.nama_pelanggan, p.nomor_pelanggan,
            g.nama_golongan, g.kode_golongan
     FROM pencatatan_meter pm
     JOIN pelanggan p        ON p.id = pm.pelanggan_id
     JOIN golongan_tarif g   ON g.id = p.golongan_id
     WHERE pm.periode_bulan = ? AND pm.periode_tahun = ?
     ORDER BY pm.pemakaian DESC
     LIMIT 5"
);
$stmtTop->execute([$bulanIni, $tahunIni]);
$topPelanggan = $stmtTop->fetchAll();

// ─── Aktivitas Terbaru ─────────────────────────────
$stmtAktivitas = $pdo->query(
    "SELECT ap.*, u.nama_lengkap
     FROM aktivitas_pengguna ap
     LEFT JOIN users u ON u.id = ap.user_id
     ORDER BY ap.created_at DESC
     LIMIT 10"
);
$aktivitas = $stmtAktivitas->fetchAll();

// ─── Peringatan Monitoring Bulan Ini ─────────────
$stmtPeringatan = $pdo->prepare(
    "SELECT pm.pemakaian AS pemakaian_kini,
            pm_prev.pemakaian AS pemakaian_lalu,
            p.nama_pelanggan, p.nomor_pelanggan,
            pm.periode_bulan, pm.periode_tahun
     FROM pencatatan_meter pm
     JOIN pelanggan p ON p.id = pm.pelanggan_id
     JOIN pencatatan_meter pm_prev
       ON pm_prev.pelanggan_id = pm.pelanggan_id
      AND (
        (pm.periode_bulan = 1  AND pm_prev.periode_bulan = 12 AND pm_prev.periode_tahun = pm.periode_tahun - 1)
        OR
        (pm.periode_bulan > 1  AND pm_prev.periode_bulan = pm.periode_bulan - 1 AND pm_prev.periode_tahun = pm.periode_tahun)
      )
     WHERE pm.periode_bulan = ? AND pm.periode_tahun = ?
       AND pm_prev.pemakaian >= ?
       AND ((pm.pemakaian - pm_prev.pemakaian) / pm_prev.pemakaian * 100) >= ?
     ORDER BY ((pm.pemakaian - pm_prev.pemakaian) / pm_prev.pemakaian) DESC
     LIMIT 5"
);
$stmtPeringatan->execute([$bulanIni, $tahunIni, MIN_PEMAKAIAN_SEBELUMNYA, THRESHOLD_KENAIKAN]);
$peringatan = $stmtPeringatan->fetchAll();

// ─── Halaman ───────────────────────────────────────
$pageTitle   = 'Dashboard';
$breadcrumbs = [];

require_once __DIR__ . '/includes/header.php';
?>

<!-- Welcome Card -->
<div class="welcome-card mb-4">
  <div class="d-flex align-items-center justify-content-between flex-wrap gap-3">
    <div>
      <h4 style="font-weight:700; margin-bottom:.25rem;">
        👋 Selamat <?= (int)date('H') < 12 ? 'Pagi' : ((int)date('H') < 15 ? 'Siang' : ((int)date('H') < 18 ? 'Sore' : 'Malam')) ?>, <?= e(getCurrentUser()['nama_lengkap']) ?>!
      </h4>
      <p style="opacity:.85; margin:0; font-size:.88rem;">
        Data monitoring PDAM periode <strong><?= formatPeriode($bulanIni, $tahunIni) ?></strong>.
        <?php if ((int)($statTagihan['belum_lunas'] ?? 0) > 0): ?>
          Ada <strong><?= number_format((int)$statTagihan['belum_lunas']) ?></strong> tagihan belum lunas.
        <?php else: ?>
          Semua tagihan bulan ini sudah lunas! ✅
        <?php endif; ?>
      </p>
    </div>
    <div class="d-flex gap-2">
      <a href="<?= BASE_URL ?>/meter/tambah.php" class="btn btn-light btn-sm" style="font-weight:600;">
        <i class="bi bi-plus-lg"></i> Catat Meter
      </a>
      <a href="<?= BASE_URL ?>/laporan/index.php" class="btn btn-outline-light btn-sm">
        <i class="bi bi-file-earmark-bar-graph"></i> Laporan
      </a>
    </div>
  </div>
</div>

<!-- Quick Actions -->
<div class="row g-3 mb-4">
  <div class="col-6 col-md-3">
    <a href="<?= BASE_URL ?>/pelanggan/tambah.php" class="quick-action-card">
      <span class="action-icon" style="background:#dbeafe; color:#1e40af;">
        <i class="bi bi-person-plus-fill"></i>
      </span>
      <span class="action-label">Tambah Pelanggan</span>
    </a>
  </div>
  <div class="col-6 col-md-3">
    <a href="<?= BASE_URL ?>/meter/tambah.php" class="quick-action-card">
      <span class="action-icon" style="background:#ccfbf1; color:#0d9488;">
        <i class="bi bi-clipboard2-pulse-fill"></i>
      </span>
      <span class="action-label">Catat Meter</span>
    </a>
  </div>
  <div class="col-6 col-md-3">
    <a href="<?= BASE_URL ?>/tagihan/buat.php" class="quick-action-card">
      <span class="action-icon" style="background:#f3e8ff; color:#7c3aed;">
        <i class="bi bi-receipt-cutoff"></i>
      </span>
      <span class="action-label">Buat Tagihan</span>
    </a>
  </div>
  <div class="col-6 col-md-3">
    <a href="<?= BASE_URL ?>/monitoring/index.php" class="quick-action-card">
      <span class="action-icon" style="background:#fef9c3; color:#ca8a04;">
        <i class="bi bi-graph-up"></i>
      </span>
      <span class="action-label">Monitoring</span>
    </a>
  </div>
</div>

<!-- ── Peringatan Monitoring ── -->
<?php if (!empty($peringatan)): ?>
<div class="alert alert-warning mb-3">
  <div class="d-flex align-items-center gap-2 mb-1">
    <i class="bi bi-exclamation-triangle-fill"></i>
    <strong><?= count($peringatan) ?> Peringatan Kenaikan Pemakaian</strong>
  </div>
  <p class="mb-1" style="font-size:.8rem;">
    Pelanggan berikut memiliki kenaikan pemakaian ≥<?= THRESHOLD_KENAIKAN ?>% dibanding bulan lalu.
    Hasil ini perlu diverifikasi oleh petugas lapangan.
  </p>
  <ul class="mb-0" style="font-size:.8rem;">
    <?php foreach ($peringatan as $p): ?>
      <?php $pct = hitungPersentasePerubahan((float)$p['pemakaian_kini'], (float)$p['pemakaian_lalu']); ?>
      <li>
        <strong><?= e($p['nomor_pelanggan']) ?></strong> — <?= e($p['nama_pelanggan']) ?>:
        <?= formatM3($p['pemakaian_kini']) ?> (naik +<?= $pct ?>%)
        <a href="<?= BASE_URL ?>/monitoring/detail.php?nomor=<?= urlencode($p['nomor_pelanggan']) ?>"
           class="ms-1" style="font-size:.75rem;">Detail →</a>
      </li>
    <?php endforeach; ?>
  </ul>
</div>
<?php endif; ?>

<!-- ── Statistik Cards ── -->
<div class="row g-3 mb-4">

  <div class="col-6 col-md-4 col-xl-2">
    <a href="<?= BASE_URL ?>/pelanggan/index.php" class="text-decoration-none">
      <div class="stat-card stat-blue">
        <span class="stat-icon"><i class="bi bi-people-fill"></i></span>
        <div>
          <div class="stat-value"><?= number_format((int)($statPelanggan['total'] ?? 0)) ?></div>
          <div class="stat-label">Total Pelanggan</div>
        </div>
      </div>
    </a>
  </div>

  <div class="col-6 col-md-4 col-xl-2">
    <a href="<?= BASE_URL ?>/pelanggan/index.php?status=aktif" class="text-decoration-none">
      <div class="stat-card stat-green">
        <span class="stat-icon"><i class="bi bi-person-check-fill"></i></span>
        <div>
          <div class="stat-value"><?= number_format((int)($statPelanggan['aktif'] ?? 0)) ?></div>
          <div class="stat-label">Pelanggan Aktif</div>
        </div>
      </div>
    </a>
  </div>

  <div class="col-6 col-md-4 col-xl-2">
    <a href="<?= BASE_URL ?>/pelanggan/index.php?status=nonaktif" class="text-decoration-none">
      <div class="stat-card stat-orange">
        <span class="stat-icon"><i class="bi bi-person-dash-fill"></i></span>
        <div>
          <div class="stat-value"><?= number_format((int)($statPelanggan['nonaktif'] ?? 0)) ?></div>
          <div class="stat-label">Nonaktif</div>
        </div>
      </div>
    </a>
  </div>

  <div class="col-6 col-md-4 col-xl-2">
    <a href="<?= BASE_URL ?>/meter/index.php" class="text-decoration-none">
      <div class="stat-card stat-teal">
        <span class="stat-icon"><i class="bi bi-droplet-half"></i></span>
        <div>
          <div class="stat-value"><?= number_format((float)($statBulan['total_pemakaian'] ?? 0), 1) ?></div>
          <div class="stat-label">Total Pemakaian (m³)</div>
        </div>
      </div>
    </a>
  </div>

  <div class="col-6 col-md-4 col-xl-2">
    <a href="<?= BASE_URL ?>/tagihan/index.php" class="text-decoration-none">
      <div class="stat-card stat-purple">
        <span class="stat-icon"><i class="bi bi-receipt"></i></span>
        <div>
          <div class="stat-value" style="font-size:1rem;">
            <?= formatRupiah($statTagihan['total_tagihan']) ?>
          </div>
          <div class="stat-label">Total Tagihan Bln Ini</div>
        </div>
      </div>
    </a>
  </div>

  <div class="col-6 col-md-4 col-xl-2">
    <a href="<?= BASE_URL ?>/tagihan/index.php?status=belum_lunas" class="text-decoration-none">
      <div class="stat-card stat-red">
        <span class="stat-icon"><i class="bi bi-exclamation-circle-fill"></i></span>
        <div>
          <div class="stat-value"><?= number_format((int)($statTagihan['belum_lunas'] ?? 0)) ?></div>
          <div class="stat-label">Tagihan Belum Lunas</div>
        </div>
      </div>
    </a>
  </div>

</div><!-- /.row stats -->

<!-- ── Charts Row ── -->
<div class="row g-3 mb-4">

  <!-- Grafik Pemakaian 6 Bulan -->
  <div class="col-md-8">
    <div class="card h-100">
      <div class="card-header">
        <h2 class="card-title">
          <i class="bi bi-bar-chart-fill text-primary"></i>
          Pemakaian Air 6 Bulan Terakhir
        </h2>
        <a href="<?= BASE_URL ?>/laporan/pemakaian.php" class="btn btn-sm btn-outline-primary">
          Lihat Laporan
        </a>
      </div>
      <div class="card-body">
        <?php if (array_sum(array_column($grafik6Bulan, 'total')) == 0): ?>
          <div class="empty-state">
            <i class="bi bi-bar-chart empty-icon"></i>
            <p>Belum ada data pemakaian</p>
          </div>
        <?php else: ?>
          <div class="chart-container">
            <canvas id="chartPemakaian"></canvas>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <!-- Pelanggan Pemakaian Tertinggi -->
  <div class="col-md-4">
    <div class="card h-100">
      <div class="card-header">
        <h2 class="card-title">
          <i class="bi bi-trophy-fill text-warning"></i>
          Pemakaian Tertinggi
        </h2>
        <small class="text-muted"><?= formatPeriode($bulanIni, $tahunIni) ?></small>
      </div>
      <div class="card-body p-0">
        <?php if (empty($topPelanggan)): ?>
          <div class="empty-state">
            <i class="bi bi-bar-chart empty-icon"></i>
            <p>Belum ada data bulan ini</p>
          </div>
        <?php else: ?>
          <ul class="list-group list-group-flush">
            <?php foreach ($topPelanggan as $i => $tp): ?>
              <li class="list-group-item px-3 py-2" style="font-size:.82rem;">
                <div class="d-flex align-items-center gap-2">
                  <span class="badge rounded-pill"
                        style="background:<?= ['#1e40af','#0ea5e9','#16a34a','#ca8a04','#dc2626'][$i] ?>;min-width:22px;">
                    <?= $i + 1 ?>
                  </span>
                  <div class="flex-fill min-w-0">
                    <div class="fw-600 text-truncate"><?= e($tp['nama_pelanggan']) ?></div>
                    <div class="text-muted" style="font-size:.72rem;">
                      <?= e($tp['nomor_pelanggan']) ?> ·
                      <span class="badge bg-light text-dark" style="font-size:.65rem;">
                        <?= e($tp['kode_golongan']) ?>
                      </span>
                    </div>
                  </div>
                  <strong style="color:#1e40af;white-space:nowrap;">
                    <?= number_format((float)($tp['pemakaian'] ?? 0), 1) ?> m³
                  </strong>
                </div>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </div>
    </div>
  </div>

</div><!-- /.row charts -->

<!-- ── Pencatatan Meter Terbaru + Aktivitas ── -->
<div class="row g-3">

  <!-- Meter Terbaru -->
  <div class="col-lg-8">
    <div class="card">
      <div class="card-header">
        <h2 class="card-title">
          <i class="bi bi-clipboard2-pulse-fill text-info"></i>
          Pencatatan Meter Terbaru
        </h2>
        <a href="<?= BASE_URL ?>/meter/index.php" class="btn btn-sm btn-outline-secondary">
          Lihat Semua
        </a>
      </div>
      <?php if (empty($meterTerbaru)): ?>
        <div class="card-body">
          <div class="empty-state">
            <i class="bi bi-clipboard2 empty-icon"></i>
            <p>Belum ada pencatatan meter</p>
          </div>
        </div>
      <?php else: ?>
        <div class="table-responsive">
          <table class="table table-hover mb-0">
            <thead>
              <tr>
                <th>Pelanggan</th>
                <th>Periode</th>
                <th class="text-end">Meter Lalu</th>
                <th class="text-end">Meter Kini</th>
                <th class="text-end">Pemakaian</th>
                <th>Petugas</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($meterTerbaru as $m): ?>
                <tr>
                  <td>
                    <div class="fw-500"><?= e($m['nama_pelanggan']) ?></div>
                    <div class="text-muted" style="font-size:.72rem;"><?= e($m['nomor_pelanggan']) ?></div>
                  </td>
                  <td><?= formatPeriode($m['periode_bulan'], $m['periode_tahun']) ?></td>
                  <td class="text-end font-monospace"><?= number_format((float)($m['meter_lalu'] ?? 0), 2) ?></td>
                  <td class="text-end font-monospace"><?= number_format((float)($m['meter_kini'] ?? 0), 2) ?></td>
                  <td class="text-end">
                    <strong style="color:#1e40af;"><?= number_format((float)($m['pemakaian'] ?? 0), 2) ?> m³</strong>
                  </td>
                  <td class="text-muted" style="font-size:.78rem;"><?= e($m['nama_petugas']) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- Aktivitas Terbaru -->
  <div class="col-lg-4">
    <div class="card h-100">
      <div class="card-header">
        <h2 class="card-title">
          <i class="bi bi-activity text-success"></i>
          Aktivitas Terbaru
        </h2>
      </div>
      <div class="card-body p-0">
        <?php if (empty($aktivitas)): ?>
          <div class="empty-state">
            <i class="bi bi-activity empty-icon"></i>
            <p>Belum ada aktivitas</p>
          </div>
        <?php else: ?>
          <ul class="list-group list-group-flush">
            <?php foreach ($aktivitas as $a): ?>
              <li class="list-group-item px-3 py-2" style="font-size:.79rem;">
                <div class="d-flex gap-2">
                  <span class="avatar-initial flex-shrink-0" style="width:26px;height:26px;font-size:.65rem;">
                    <?= strtoupper(mb_substr($a['nama_lengkap'] ?? 'S', 0, 1)) ?>
                  </span>
                  <div>
                    <div>
                      <strong><?= e($a['aksi']) ?></strong>
                    </div>
                    <?php if ($a['keterangan']): ?>
                      <div class="text-muted text-truncate-2"><?= e($a['keterangan']) ?></div>
                    <?php endif; ?>
                    <div class="text-muted" style="font-size:.7rem;">
                      <?= e($a['nama_lengkap'] ?? 'Sistem') ?> ·
                      <?= formatTanggal($a['created_at']) ?>
                    </div>
                  </div>
                </div>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </div>
    </div>
  </div>

</div><!-- /.row bottom -->

<?php
$labels6  = json_encode(array_column($grafik6Bulan, 'label'));
$data6    = json_encode(array_column($grafik6Bulan, 'total'));

$extraJs = <<<JS
<script>
(function(){
  const labels = $labels6;
  const data   = $data6;
  const ctx    = document.getElementById('chartPemakaian');
  if (!ctx) return;

  new Chart(ctx, {
    type: 'bar',
    data: {
      labels,
      datasets: [{
        label: 'Pemakaian (m³)',
        data,
        backgroundColor: 'rgba(30, 64, 175, 0.75)',
        borderColor:     'rgba(30, 64, 175, 1)',
        borderWidth: 1,
        borderRadius: 5,
        borderSkipped: false,
      }]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: {
        legend: { display: false },
        tooltip: {
          callbacks: {
            label: ctx => ctx.parsed.y.toFixed(2) + ' m³'
          }
        }
      },
      scales: {
        y: {
          beginAtZero: true,
          grid: { color: 'rgba(0,0,0,.05)' },
          ticks: { font: { size: 11 } }
        },
        x: {
          grid: { display: false },
          ticks: { font: { size: 11 } }
        }
      }
    }
  });
})();
</script>
JS;

require_once __DIR__ . '/includes/footer.php';
