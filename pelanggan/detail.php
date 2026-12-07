<?php
/**
 * Modul Pelanggan - Detail Pelanggan
 * Sistem Monitoring PDAM Tirta Keumueneng Kota Langsa
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

requireLogin();

$pdo = getDB();

// ─── Validasi ID Pelanggan ────────────────────────────────────────────────────
$id = (int)($_GET['id'] ?? 0);

if ($id <= 0) {
    setFlash('danger', 'ID pelanggan tidak valid.');
    redirect(BASE_URL . '/pelanggan/index.php');
}

// ─── Ambil Data Pelanggan & Golongan ──────────────────────────────────────────
$stmt = $pdo->prepare(
    "SELECT p.*,
            g.kode_golongan, g.nama_golongan, g.tarif_blok_1, g.tarif_blok_2, g.tarif_blok_3,
            g.batas_blok_1, g.batas_blok_2, g.biaya_admin, g.biaya_beban
     FROM pelanggan p
     JOIN golongan_tarif g ON g.id = p.golongan_id
     WHERE p.id = ?"
);
$stmt->execute([$id]);
$pelanggan = $stmt->fetch();

if (!$pelanggan) {
    setFlash('danger', 'Data pelanggan tidak ditemukan atau telah dihapus.');
    redirect(BASE_URL . '/pelanggan/index.php');
}

// ─── Quick Stats: Pemakaian & Tagihan ─────────────────────────────────────────
$stmtMeterStat = $pdo->prepare(
    "SELECT
        COALESCE(SUM(pemakaian), 0) AS total_pemakaian,
        COUNT(id)                   AS jumlah_catat,
        COALESCE(AVG(pemakaian), 0) AS rata_pemakaian
     FROM pencatatan_meter
     WHERE pelanggan_id = ?"
);
$stmtMeterStat->execute([$id]);
$meterStat = $stmtMeterStat->fetch();

$stmtTagihanStat = $pdo->prepare(
    "SELECT
        COUNT(id)                                                                     AS total_tagihan,
        COALESCE(SUM(total_tagihan), 0)                                               AS nominal_total,
        COALESCE(SUM(status = 'lunas'), 0)                                            AS count_lunas,
        COALESCE(SUM(CASE WHEN status = 'lunas' THEN total_tagihan ELSE 0 END), 0)    AS nominal_lunas,
        COALESCE(SUM(status = 'belum_lunas'), 0)                                      AS count_belum_lunas,
        COALESCE(SUM(CASE WHEN status = 'belum_lunas' THEN total_tagihan ELSE 0 END), 0) AS nominal_belum_lunas
     FROM tagihan
     WHERE pelanggan_id = ?"
);
$stmtTagihanStat->execute([$id]);
$tagihanStat = $stmtTagihanStat->fetch();

// ─── Riwayat Pencatatan Meter (6 Catatan Terakhir) ────────────────────────────
$stmtMeter = $pdo->prepare(
    "SELECT pm.*, u.nama_lengkap AS nama_petugas
     FROM pencatatan_meter pm
     LEFT JOIN users u ON u.id = pm.petugas_id
     WHERE pm.pelanggan_id = ?
     ORDER BY pm.periode_tahun DESC, pm.periode_bulan DESC
     LIMIT 6"
);
$stmtMeter->execute([$id]);
$riwayatMeter = $stmtMeter->fetchAll();

// ─── Riwayat Tagihan (10 Tagihan Terakhir) ────────────────────────────────────
$stmtTagihan = $pdo->prepare(
    "SELECT t.*
     FROM tagihan t
     WHERE t.pelanggan_id = ?
     ORDER BY t.periode_tahun DESC, t.periode_bulan DESC
     LIMIT 10"
);
$stmtTagihan->execute([$id]);
$riwayatTagihan = $stmtTagihan->fetchAll();

// ─── Setup Halaman ────────────────────────────────────────────────────────────
$pageTitle   = 'Detail Pelanggan: ' . $pelanggan['nomor_pelanggan'];
$breadcrumbs = [
    ['label' => 'Data Pelanggan', 'url' => BASE_URL . '/pelanggan/index.php'],
    ['label' => $pelanggan['nomor_pelanggan']]
];

require_once __DIR__ . '/../includes/header.php';
?>

<!-- Page Header & Action Buttons -->
<div class="page-header">
  <div>
    <div class="d-flex align-items-center gap-2 mb-1">
      <h1 class="page-title mb-0"><?= e($pelanggan['nama_pelanggan']) ?></h1>
      <?= badgeStatus($pelanggan['status']) ?>
    </div>
    <p class="page-subtitle font-monospace text-primary fw-semibold">
      <i class="bi bi-upc-scan me-1"></i><?= e($pelanggan['nomor_pelanggan']) ?>
      <span class="text-muted fw-normal ms-2">&bull; Golongan: [<?= e($pelanggan['kode_golongan']) ?>] <?= e($pelanggan['nama_golongan']) ?></span>
    </p>
  </div>
  <div class="d-flex gap-2 flex-wrap">
    <a href="<?= BASE_URL ?>/meter/tambah.php?pelanggan_id=<?= $pelanggan['id'] ?>" class="btn btn-primary">
      <i class="bi bi-clipboard2-plus-fill"></i> Catat Meter
    </a>
    <a href="<?= BASE_URL ?>/monitoring/index.php?pelanggan_id=<?= $pelanggan['id'] ?>" class="btn btn-info text-white">
      <i class="bi bi-graph-up"></i> Monitoring
    </a>
    <a href="<?= BASE_URL ?>/pelanggan/edit.php?id=<?= $pelanggan['id'] ?>" class="btn btn-warning">
      <i class="bi bi-pencil-square"></i> Edit
    </a>
    <a href="<?= BASE_URL ?>/pelanggan/index.php" class="btn btn-outline-secondary">
      <i class="bi bi-arrow-left"></i> Kembali
    </a>
  </div>
</div>

<!-- Quick Stats Cards -->
<div class="row g-3 mb-4">
  <div class="col-sm-6 col-xl-3">
    <div class="stat-card stat-blue">
      <div class="stat-icon">
        <i class="bi bi-droplet-half"></i>
      </div>
      <div>
        <div class="stat-value"><?= formatM3((float)$meterStat['total_pemakaian']) ?></div>
        <div class="stat-label">Total Pemakaian Air</div>
        <div class="stat-change text-muted">
          Rata-rata: <?= formatM3((float)$meterStat['rata_pemakaian']) ?> / bln
        </div>
      </div>
    </div>
  </div>

  <div class="col-sm-6 col-xl-3">
    <div class="stat-card stat-teal">
      <div class="stat-icon">
        <i class="bi bi-clipboard-data"></i>
      </div>
      <div>
        <div class="stat-value"><?= number_format((int)$meterStat['jumlah_catat']) ?> Bulan</div>
        <div class="stat-label">Riwayat Pencatatan Meter</div>
        <div class="stat-change text-muted">Total catatan terekam</div>
      </div>
    </div>
  </div>

  <div class="col-sm-6 col-xl-3">
    <div class="stat-card stat-green">
      <div class="stat-icon">
        <i class="bi bi-check-circle-fill"></i>
      </div>
      <div>
        <div class="stat-value"><?= number_format((int)$tagihanStat['count_lunas']) ?> Tagihan</div>
        <div class="stat-label">Tagihan Lunas</div>
        <div class="stat-change text-success fw-semibold">
          <?= formatRupiah((float)$tagihanStat['nominal_lunas']) ?>
        </div>
      </div>
    </div>
  </div>

  <div class="col-sm-6 col-xl-3">
    <div class="stat-card <?= (int)$tagihanStat['count_belum_lunas'] > 0 ? 'stat-red' : 'stat-green' ?>">
      <div class="stat-icon">
        <i class="bi <?= (int)$tagihanStat['count_belum_lunas'] > 0 ? 'bi-exclamation-octagon-fill' : 'bi-shield-check' ?>"></i>
      </div>
      <div>
        <div class="stat-value"><?= number_format((int)$tagihanStat['count_belum_lunas']) ?> Tagihan</div>
        <div class="stat-label">Belum Lunas (Tunggakan)</div>
        <div class="stat-change <?= (int)$tagihanStat['count_belum_lunas'] > 0 ? 'text-danger' : 'text-success' ?> fw-semibold">
          <?= formatRupiah((float)$tagihanStat['nominal_belum_lunas']) ?>
        </div>
      </div>
    </div>
  </div>
</div>

<div class="row g-4">
  <!-- Info Card: Informasi Lengkap Pelanggan -->
  <div class="col-lg-4">
    <div class="card mb-4">
      <div class="card-header">
        <h5 class="card-title">
          <i class="bi bi-person-vcard text-primary"></i> Profil Pelanggan
        </h5>
        <a href="<?= BASE_URL ?>/pelanggan/edit.php?id=<?= $pelanggan['id'] ?>" class="btn btn-sm btn-outline-warning">
          <i class="bi bi-pencil"></i> Edit
        </a>
      </div>
      <div class="card-body">
        <div class="text-center mb-3 pb-3 border-bottom">
          <div class="avatar-initial mx-auto mb-2" style="width: 56px; height: 56px; font-size: 1.5rem;">
            <?= strtoupper(mb_substr($pelanggan['nama_pelanggan'], 0, 1)) ?>
          </div>
          <h5 class="mb-0 fw-bold"><?= e($pelanggan['nama_pelanggan']) ?></h5>
          <div class="text-primary font-monospace fw-semibold"><?= e($pelanggan['nomor_pelanggan']) ?></div>
          <div class="mt-2"><?= badgeStatus($pelanggan['status']) ?></div>
        </div>

        <table class="table table-sm table-borderless mb-0" style="font-size: .84rem;">
          <tbody>
            <tr>
              <td class="text-muted ps-0" style="width: 120px;"><i class="bi bi-geo-alt me-1"></i> Alamat:</td>
              <td class="fw-medium"><?= nl2br(e($pelanggan['alamat'])) ?></td>
            </tr>
            <tr>
              <td class="text-muted ps-0"><i class="bi bi-telephone me-1"></i> Telepon:</td>
              <td>
                <?php if (!empty($pelanggan['no_telepon'])): ?>
                  <a href="tel:<?= e($pelanggan['no_telepon']) ?>" class="text-decoration-none">
                    <?= e($pelanggan['no_telepon']) ?>
                  </a>
                <?php else: ?>
                  <span class="text-muted">-</span>
                <?php endif; ?>
              </td>
            </tr>
            <tr>
              <td class="text-muted ps-0"><i class="bi bi-tag me-1"></i> Golongan:</td>
              <td>
                <span class="badge bg-primary-subtle text-primary border border-primary-subtle">
                  <?= e($pelanggan['kode_golongan']) ?>
                </span>
                <span class="d-block small text-muted"><?= e($pelanggan['nama_golongan']) ?></span>
              </td>
            </tr>
            <tr>
              <td class="text-muted ps-0"><i class="bi bi-calendar-check me-1"></i> Tgl Pasang:</td>
              <td><?= formatTanggal($pelanggan['tanggal_pasang'], true) ?></td>
            </tr>
            <tr>
              <td class="text-muted ps-0"><i class="bi bi-clock-history me-1"></i> Didaftarkan:</td>
              <td><?= formatTanggal($pelanggan['created_at'], true) ?></td>
            </tr>
            <tr>
              <td class="text-muted ps-0"><i class="bi bi-info-circle me-1"></i> Keterangan:</td>
              <td><?= !empty($pelanggan['keterangan']) ? nl2br(e($pelanggan['keterangan'])) : '<span class="text-muted">-</span>' ?></td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Ringkasan Tarif Golongan -->
    <div class="card mb-4">
      <div class="card-header">
        <h6 class="card-title mb-0">
          <i class="bi bi-calculator text-primary"></i> Skema Tarif [<?= e($pelanggan['kode_golongan']) ?>]
        </h6>
      </div>
      <div class="card-body p-0">
        <table class="table table-sm mb-0" style="font-size: .8rem;">
          <tbody>
            <tr>
              <td class="px-3">Blok 1 (0 - <?= (int)$pelanggan['batas_blok_1'] ?> m³)</td>
              <td class="px-3 text-end fw-semibold"><?= formatRupiah($pelanggan['tarif_blok_1']) ?> / m³</td>
            </tr>
            <tr>
              <td class="px-3">Blok 2 (<?= (int)$pelanggan['batas_blok_1'] + 1 ?> - <?= (int)$pelanggan['batas_blok_2'] ?> m³)</td>
              <td class="px-3 text-end fw-semibold"><?= formatRupiah($pelanggan['tarif_blok_2']) ?> / m³</td>
            </tr>
            <tr>
              <td class="px-3">Blok 3 (&gt; <?= (int)$pelanggan['batas_blok_2'] ?> m³)</td>
              <td class="px-3 text-end fw-semibold"><?= formatRupiah($pelanggan['tarif_blok_3']) ?> / m³</td>
            </tr>
            <tr class="table-light">
              <td class="px-3">Biaya Beban Tetap</td>
              <td class="px-3 text-end"><?= formatRupiah($pelanggan['biaya_beban']) ?></td>
            </tr>
            <tr class="table-light">
              <td class="px-3">Biaya Administrasi</td>
              <td class="px-3 text-end"><?= formatRupiah($pelanggan['biaya_admin']) ?></td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- Kolom Kanan: Riwayat Meter & Tagihan -->
  <div class="col-lg-8">
    <!-- Riwayat Pencatatan Meter (6 Terakhir) -->
    <div class="card mb-4">
      <div class="card-header">
        <h5 class="card-title">
          <i class="bi bi-speedometer2 text-primary"></i> Riwayat Pencatatan Meter Terakhir
        </h5>
        <div class="d-flex gap-2">
          <a href="<?= BASE_URL ?>/meter/tambah.php?pelanggan_id=<?= $pelanggan['id'] ?>" class="btn btn-sm btn-primary">
            <i class="bi bi-plus-circle"></i> Input Meter
          </a>
        </div>
      </div>
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
          <thead>
            <tr>
              <th>Periode</th>
              <th>Tgl Catat</th>
              <th class="text-end">Meter Lalu</th>
              <th class="text-end">Meter Kini</th>
              <th class="text-end">Pemakaian</th>
              <th>Petugas</th>
              <th>Catatan</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($riwayatMeter)): ?>
              <tr>
                <td colspan="7">
                  <div class="empty-state py-4">
                    <i class="bi bi-clipboard2-x empty-icon fs-3"></i>
                    <p class="mb-0">Belum ada data pencatatan meter untuk pelanggan ini.</p>
                  </div>
                </td>
              </tr>
            <?php else: ?>
              <?php foreach ($riwayatMeter as $m): ?>
                <tr>
                  <td class="fw-medium font-monospace">
                    <?= formatPeriode((int)$m['periode_bulan'], (int)$m['periode_tahun']) ?>
                  </td>
                  <td><?= formatTanggal($m['tanggal_catat']) ?></td>
                  <td class="text-end font-monospace text-muted"><?= formatAngkaMeter($m['meter_lalu']) ?></td>
                  <td class="text-end font-monospace fw-semibold"><?= formatAngkaMeter($m['meter_kini']) ?></td>
                  <td class="text-end font-monospace fw-bold text-primary">
                    <?= formatM3((float)$m['pemakaian']) ?>
                  </td>
                  <td>
                    <span class="small text-muted"><i class="bi bi-person me-1"></i><?= e($m['nama_petugas'] ?? '-') ?></span>
                  </td>
                  <td>
                    <span class="small text-muted"><?= e($m['catatan'] ?: '-') ?></span>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Riwayat Tagihan (10 Terakhir) -->
    <div class="card mb-4">
      <div class="card-header">
        <h5 class="card-title">
          <i class="bi bi-receipt text-primary"></i> Riwayat Tagihan Air (10 Terakhir)
        </h5>
        <a href="<?= BASE_URL ?>/tagihan/index.php?pelanggan_id=<?= $pelanggan['id'] ?>" class="btn btn-sm btn-outline-primary">
          Lihat Semua Tagihan
        </a>
      </div>
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
          <thead>
            <tr>
              <th>No. Tagihan</th>
              <th>Periode</th>
              <th class="text-end">Pemakaian</th>
              <th class="text-end">Total Tagihan</th>
              <th>Jatuh Tempo</th>
              <th class="text-center">Status</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($riwayatTagihan)): ?>
              <tr>
                <td colspan="6">
                  <div class="empty-state py-4">
                    <i class="bi bi-receipt-cutoff empty-icon fs-3"></i>
                    <p class="mb-0">Belum ada tagihan yang diterbitkan untuk pelanggan ini.</p>
                  </div>
                </td>
              </tr>
            <?php else: ?>
              <?php foreach ($riwayatTagihan as $t): ?>
                <tr>
                  <td>
                    <span class="font-monospace fw-semibold"><?= e($t['nomor_tagihan']) ?></span>
                  </td>
                  <td><?= formatPeriode((int)$t['periode_bulan'], (int)$t['periode_tahun']) ?></td>
                  <td class="text-end font-monospace"><?= formatM3((float)$t['pemakaian']) ?></td>
                  <td class="text-end font-monospace fw-bold <?= $t['status'] === 'belum_lunas' ? 'text-danger' : 'text-success' ?>">
                    <?= formatRupiah($t['total_tagihan']) ?>
                  </td>
                  <td>
                    <?php
                      $isLewat = ($t['status'] === 'belum_lunas' && strtotime($t['tanggal_jatuh_tempo']) < time());
                    ?>
                    <span class="<?= $isLewat ? 'text-danger fw-semibold' : '' ?>">
                      <?= formatTanggal($t['tanggal_jatuh_tempo']) ?>
                      <?php if ($isLewat): ?>
                        <i class="bi bi-exclamation-circle text-danger" title="Sudah jatuh tempo"></i>
                      <?php endif; ?>
                    </span>
                  </td>
                  <td class="text-center">
                    <?= badgeStatus($t['status']) ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
