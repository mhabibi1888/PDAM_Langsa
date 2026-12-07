<?php
/**
 * Rincian Pencatatan Meter Air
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
    setFlash('danger', 'ID pencatatan meter tidak valid.');
    redirect(BASE_URL . '/meter/index.php');
}

// ─── Ambil Data Pencatatan Meter ───────────────────────────────────────────────
$stmt = $pdo->prepare(
    "SELECT pm.*,
            p.nomor_pelanggan, p.nama_pelanggan, p.alamat, p.no_telepon, p.status AS status_pelanggan,
            p.tanggal_pasang,
            g.kode_golongan, g.nama_golongan, g.tarif_blok_1, g.tarif_blok_2, g.tarif_blok_3,
            g.biaya_admin, g.biaya_beban,
            u.nama_lengkap AS nama_petugas
     FROM pencatatan_meter pm
     JOIN pelanggan p            ON p.id = pm.pelanggan_id
     LEFT JOIN golongan_tarif g  ON g.id = p.golongan_id
     JOIN users u                ON u.id = pm.petugas_id
     WHERE pm.id = ?"
);
$stmt->execute([$id]);
$record = $stmt->fetch();

if (!$record) {
    setFlash('danger', 'Data pencatatan meter tidak ditemukan.');
    redirect(BASE_URL . '/meter/index.php');
}

// ─── Cek Data Tagihan Terkait ─────────────────────────────────────────────────
$stmtTagihan = $pdo->prepare(
    "SELECT t.*, u.nama_lengkap AS nama_pembuat
     FROM tagihan t
     LEFT JOIN users u ON u.id = t.created_by
     WHERE t.pencatatan_id = ?
     LIMIT 1"
);
$stmtTagihan->execute([$id]);
$tagihan = $stmtTagihan->fetch();

// ─── Cek Pencatatan Periode Sebelumnya (Untuk Deteksi Anomali) ────────────────
$stmtPrev = $pdo->prepare(
    "SELECT pm.pemakaian, pm.meter_kini, pm.periode_bulan, pm.periode_tahun, pm.nomor_pencatatan
     FROM pencatatan_meter pm
     WHERE pm.pelanggan_id = ?
       AND (
         (pm.periode_tahun < ?)
         OR (pm.periode_tahun = ? AND pm.periode_bulan < ?)
       )
     ORDER BY pm.periode_tahun DESC, pm.periode_bulan DESC, pm.id DESC
     LIMIT 1"
);
$stmtPrev->execute([
    $record['pelanggan_id'],
    $record['periode_tahun'],
    $record['periode_tahun'],
    $record['periode_bulan']
]);
$prevRecord = $stmtPrev->fetch();

// Analisis Anomali
$pemakaianKini  = (float)$record['pemakaian'];
$pemakaianLalu  = $prevRecord ? (float)$prevRecord['pemakaian'] : null;
$pctPerubahan   = $pemakaianLalu !== null ? hitungPersentasePerubahan($pemakaianKini, $pemakaianLalu) : null;
$isWarningThreshold = $pemakaianLalu !== null ? isPeringatan($pemakaianKini, $pemakaianLalu) : false;
$isPemakaianTinggi   = $pemakaianKini > 50;
$isPemakaianEkstrem  = $pemakaianKini > 100;
$isAnomali           = $isWarningThreshold || $isPemakaianTinggi || $isPemakaianEkstrem;

// ─── Riwayat 5 Pencatatan Terakhir Pelanggan Ini ──────────────────────────────
$stmtHistori = $pdo->prepare(
    "SELECT pm.id, pm.nomor_pencatatan, pm.periode_bulan, pm.periode_tahun,
            pm.meter_lalu, pm.meter_kini, pm.pemakaian, pm.tanggal_catat, pm.status_koreksi
     FROM pencatatan_meter pm
     WHERE pm.pelanggan_id = ? AND pm.id != ?
     ORDER BY pm.periode_tahun DESC, pm.periode_bulan DESC
     LIMIT 5"
);
$stmtHistori->execute([$record['pelanggan_id'], $id]);
$riwayatMeter = $stmtHistori->fetchAll();

$pageTitle   = 'Detail Pencatatan: ' . $record['nomor_pencatatan'];
$breadcrumbs = [
    ['label' => 'Operasional', 'url' => '#'],
    ['label' => 'Pencatatan Meter', 'url' => BASE_URL . '/meter/index.php'],
    ['label' => $record['nomor_pencatatan'], 'url' => '#']
];

require_once __DIR__ . '/../includes/header.php';
?>

<!-- Page Header -->
<div class="page-header">
  <div>
    <div class="d-flex align-items-center gap-2 mb-1">
      <h1 class="page-title"><i class="bi bi-file-earmark-text text-primary me-2"></i><?= e($record['nomor_pencatatan']) ?></h1>
      <?php if ((int)$record['status_koreksi'] === 1): ?>
        <span class="badge bg-info text-dark">
          <i class="bi bi-pencil-square me-1"></i>Dikoreksi
        </span>
      <?php endif; ?>
      <?php if ($tagihan): ?>
        <span class="badge bg-success-subtle text-success border border-success-subtle">
          <i class="bi bi-receipt me-1"></i>Tagihan Terbit
        </span>
      <?php else: ?>
        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">
          <i class="bi bi-hourglass-split me-1"></i>Belum Ada Tagihan
        </span>
      <?php endif; ?>
    </div>
    <p class="page-subtitle">Rincian data pencatatan meter air periode <?= formatPeriode((int)$record['periode_bulan'], (int)$record['periode_tahun']) ?></p>
  </div>
  <div class="d-flex gap-2 flex-wrap">
    <a href="<?= BASE_URL ?>/meter/index.php" class="btn btn-outline-secondary">
      <i class="bi bi-arrow-left me-1"></i>Kembali
    </a>
    <a href="<?= BASE_URL ?>/meter/edit.php?id=<?= $id ?>" class="btn btn-outline-warning">
      <i class="bi bi-pencil me-1"></i>Edit / Koreksi
    </a>
    <?php if (!$tagihan): ?>
      <a href="<?= BASE_URL ?>/tagihan/tambah.php?pencatatan_id=<?= $id ?>" class="btn btn-success">
        <i class="bi bi-receipt me-1"></i>Buat Tagihan
      </a>
      <form method="POST" action="<?= BASE_URL ?>/meter/hapus.php?id=<?= $id ?>" class="d-inline" onsubmit="return confirm('Apakah Anda yakin ingin menghapus pencatatan meter <?= e($record['nomor_pencatatan']) ?>?');">
        <?= csrfField() ?>
        <button type="submit" class="btn btn-outline-danger">
          <i class="bi bi-trash me-1"></i>Hapus
        </button>
      </form>
    <?php else: ?>
      <a href="<?= BASE_URL ?>/tagihan/detail.php?id=<?= $tagihan['id'] ?>" class="btn btn-primary">
        <i class="bi bi-receipt-cutoff me-1"></i>Lihat Tagihan
      </a>
    <?php endif; ?>
  </div>
</div>

<!-- Alert Peringatan Anomali Jika Ada -->
<?php if ($isAnomali): ?>
  <div class="alert alert-warning border border-warning shadow-sm mb-4" role="alert">
    <div class="d-flex">
      <i class="bi bi-exclamation-triangle-fill fs-3 me-3 text-warning"></i>
      <div>
        <h6 class="alert-heading fw-bold mb-1">
          <i class="bi bi-bell-fill me-1"></i>Peringatan Monitoring Pemakaian Air
        </h6>
        <div class="small">
          <?php if ($isPemakaianEkstrem): ?>
            <div class="text-danger fw-semibold mb-1">
              • Pemakaian air sangat tinggi (<?= formatM3($pemakaianKini) ?>), melebihi batas 100 m³.
            </div>
          <?php elseif ($isPemakaianTinggi): ?>
            <div class="text-dark fw-medium mb-1">
              • Pemakaian air mencapai <?= formatM3($pemakaianKini) ?>, berada di atas ambang normal (50 m³).
            </div>
          <?php endif; ?>

          <?php if ($isWarningThreshold && $pctPerubahan !== null): ?>
            <div class="text-dark fw-medium">
              • Terjadi lonjakan pemakaian sebesar <strong><?= ($pctPerubahan > 0 ? '+' : '') . $pctPerubahan ?>%</strong> dibandingkan periode sebelumnya (<?= formatM3($pemakaianLalu) ?>).
            </div>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>
<?php endif; ?>

<div class="row g-4">
  <!-- Kolom Kiri: Rincian Meter & Status Tagihan -->
  <div class="col-lg-8">
    <!-- Card Utama: Rincian Angka Meter -->
    <div class="card shadow-sm border-0 mb-4">
      <div class="card-header bg-white border-bottom py-3 d-flex justify-content-between align-items-center">
        <h5 class="card-title mb-0 fw-bold text-dark">
          <i class="bi bi-speedometer2 me-2 text-primary"></i>Data Pembacaan Meter
        </h5>
        <span class="badge bg-light text-dark border font-monospace">
          ID: #<?= $record['id'] ?>
        </span>
      </div>
      <div class="card-body p-4">
        <!-- Highlight Pemakaian Box -->
        <div class="row g-3 mb-4">
          <div class="col-md-4">
            <div class="p-3 rounded-3 border bg-light text-center h-100">
              <span class="text-muted small text-uppercase fw-semibold d-block">Meter Lalu</span>
              <span class="fs-4 fw-bold font-monospace text-secondary d-block mt-1">
                <?= formatAngkaMeter($record['meter_lalu']) ?>
              </span>
              <span class="text-muted small">m³</span>
            </div>
          </div>
          <div class="col-md-4">
            <div class="p-3 rounded-3 border bg-light text-center h-100">
              <span class="text-muted small text-uppercase fw-semibold d-block">Meter Kini</span>
              <span class="fs-4 fw-bold font-monospace text-dark d-block mt-1">
                <?= formatAngkaMeter($record['meter_kini']) ?>
              </span>
              <span class="text-muted small">m³</span>
            </div>
          </div>
          <div class="col-md-4">
            <div class="p-3 rounded-3 border <?= $isPemakaianTinggi ? 'bg-warning-subtle border-warning' : 'bg-primary-subtle border-primary-subtle' ?> text-center h-100">
              <span class="text-muted small text-uppercase fw-semibold d-block">Total Pemakaian</span>
              <span class="fs-3 fw-bold font-monospace <?= $isPemakaianTinggi ? 'text-danger' : 'text-primary' ?> d-block mt-1">
                <?= formatM3($record['pemakaian']) ?>
              </span>
              <?php if ($pctPerubahan !== null): ?>
                <span class="badge <?= $pctPerubahan > 0 ? 'bg-danger' : 'bg-success' ?>" style="font-size:.7rem;">
                  <?= ($pctPerubahan > 0 ? '+' : '') . $pctPerubahan ?>% vs lalu
                </span>
              <?php else: ?>
                <span class="text-muted small">Pencatatan Pertama</span>
              <?php endif; ?>
            </div>
          </div>
        </div>

        <!-- Tabel Informasi Lengkap -->
        <table class="table table-sm table-striped align-middle mb-0">
          <tbody>
            <tr>
              <th style="width: 35%;" class="text-muted fw-normal">Nomor Pencatatan</th>
              <td class="fw-bold font-monospace text-primary"><?= e($record['nomor_pencatatan']) ?></td>
            </tr>
            <tr>
              <th class="text-muted fw-normal">Periode Pemakaian</th>
              <td class="fw-semibold">
                <?= formatPeriode((int)$record['periode_bulan'], (int)$record['periode_tahun']) ?>
              </td>
            </tr>
            <tr>
              <th class="text-muted fw-normal">Tanggal Pencatatan Lapangan</th>
              <td><?= formatTanggal($record['tanggal_catat'], true) ?></td>
            </tr>
            <tr>
              <th class="text-muted fw-normal">Petugas Pencatat</th>
              <td>
                <span class="fw-medium"><i class="bi bi-person-badge me-1 text-primary"></i><?= e($record['nama_petugas']) ?></span>
              </td>
            </tr>
            <tr>
              <th class="text-muted fw-normal">Status Data</th>
              <td>
                <?php if ((int)$record['status_koreksi'] === 1): ?>
                  <span class="badge bg-info text-dark">
                    <i class="bi bi-pencil-square me-1"></i>Data Dikoreksi
                  </span>
                  <span class="text-muted small ms-2">(Data telah melalui proses revisi/koreksi)</span>
                <?php else: ?>
                  <span class="badge bg-success">
                    <i class="bi bi-check-circle me-1"></i>Data Asli (Normal)
                  </span>
                <?php endif; ?>
              </td>
            </tr>
            <tr>
              <th class="text-muted fw-normal">Catatan Lapangan</th>
              <td>
                <?php if (!empty($record['catatan'])): ?>
                  <div class="p-2 bg-light rounded border text-secondary font-monospace small">
                    <?= nl2br(e($record['catatan'])) ?>
                  </div>
                <?php else: ?>
                  <span class="text-muted fst-italic">Tidak ada catatan lapangan.</span>
                <?php endif; ?>
              </td>
            </tr>
            <tr>
              <th class="text-muted fw-normal">Waktu Input Sistem</th>
              <td class="small text-muted"><?= formatTanggal($record['created_at'], true) ?> <?= date('H:i:s', strtotime($record['created_at'])) ?> WIB</td>
            </tr>
            <tr>
              <th class="text-muted fw-normal">Terakhir Diperbarui</th>
              <td class="small text-muted"><?= formatTanggal($record['updated_at'], true) ?> <?= date('H:i:s', strtotime($record['updated_at'])) ?> WIB</td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Card Status Tagihan -->
    <div class="card shadow-sm border-0 mb-4">
      <div class="card-header bg-white border-bottom py-3 d-flex justify-content-between align-items-center">
        <h5 class="card-title mb-0 fw-bold text-dark">
          <i class="bi bi-receipt me-2 text-primary"></i>Informasi Tagihan
        </h5>
        <?php if ($tagihan): ?>
          <?= badgeStatus($tagihan['status']) ?>
        <?php endif; ?>
      </div>
      <div class="card-body p-4">
        <?php if ($tagihan): ?>
          <div class="row g-3 mb-3">
            <div class="col-md-6">
              <span class="text-muted small d-block">Nomor Tagihan:</span>
              <a href="<?= BASE_URL ?>/tagihan/detail.php?id=<?= $tagihan['id'] ?>" class="fw-bold font-monospace fs-5 text-primary text-decoration-none">
                <?= e($tagihan['nomor_tagihan']) ?>
              </a>
            </div>
            <div class="col-md-6 text-md-end">
              <span class="text-muted small d-block">Total Nominal Tagihan:</span>
              <span class="fs-4 fw-bold font-monospace text-success">
                <?= formatRupiah($tagihan['total_tagihan']) ?>
              </span>
            </div>
          </div>
          <div class="row g-2 border-top pt-3 small text-secondary">
            <div class="col-6 col-sm-3">
              <span class="d-block text-muted">Biaya Pemakaian:</span>
              <strong class="font-monospace"><?= formatRupiah($tagihan['biaya_pemakaian']) ?></strong>
            </div>
            <div class="col-6 col-sm-3">
              <span class="d-block text-muted">Biaya Administrasi:</span>
              <strong class="font-monospace"><?= formatRupiah($tagihan['biaya_admin']) ?></strong>
            </div>
            <div class="col-6 col-sm-3">
              <span class="d-block text-muted">Biaya Beban:</span>
              <strong class="font-monospace"><?= formatRupiah($tagihan['biaya_beban']) ?></strong>
            </div>
            <div class="col-6 col-sm-3">
              <span class="d-block text-muted">Jatuh Tempo:</span>
              <strong class="text-danger"><?= formatTanggal($tagihan['tanggal_jatuh_tempo']) ?></strong>
            </div>
          </div>
          <div class="mt-3 pt-3 border-top d-flex justify-content-end">
            <a href="<?= BASE_URL ?>/tagihan/detail.php?id=<?= $tagihan['id'] ?>" class="btn btn-sm btn-outline-primary">
              <i class="bi bi-box-arrow-up-right me-1"></i>Buka Rincian Tagihan Lengkap
            </a>
          </div>
        <?php else: ?>
          <div class="p-3 text-center rounded bg-light border">
            <i class="bi bi-receipt-cutoff fs-2 text-muted opacity-50 d-block mb-2"></i>
            <h6 class="fw-semibold text-dark mb-1">Tagihan Belum Diterbitkan</h6>
            <p class="small text-muted mb-3">Pencatatan meter ini sudah tersimpan dan siap untuk diterbitkan tagihannya.</p>
            <a href="<?= BASE_URL ?>/tagihan/tambah.php?pencatatan_id=<?= $id ?>" class="btn btn-success px-4">
              <i class="bi bi-plus-circle me-1"></i>Buat Tagihan Sekarang
            </a>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <!-- Kolom Kanan: Info Pelanggan & Riwayat Terakhir -->
  <div class="col-lg-4">
    <!-- Card Info Pelanggan -->
    <div class="card shadow-sm border-0 mb-4">
      <div class="card-header bg-white border-bottom py-3">
        <h6 class="card-title mb-0 fw-bold text-dark">
          <i class="bi bi-person-badge-fill me-2 text-primary"></i>Profil Pelanggan
        </h6>
      </div>
      <div class="card-body p-3">
        <div class="d-flex align-items-center gap-3 mb-3 pb-3 border-bottom">
          <div class="user-avatar-sm" style="width:44px;height:44px;font-size:1.1rem;">
            <?= strtoupper(mb_substr($record['nama_pelanggan'], 0, 1)) ?>
          </div>
          <div>
            <div class="fw-bold text-dark fs-6"><?= e($record['nama_pelanggan']) ?></div>
            <span class="badge bg-light text-secondary border font-monospace"><?= e($record['nomor_pelanggan']) ?></span>
            <?= badgeStatus($record['status_pelanggan']) ?>
          </div>
        </div>

        <table class="table table-sm table-borderless small mb-0">
          <tr>
            <td class="text-muted ps-0" style="width: 35%;">Golongan:</td>
            <td class="ps-0 fw-semibold text-dark">
              <?= e($record['kode_golongan']) ?> &mdash; <?= e($record['nama_golongan']) ?>
            </td>
          </tr>
          <tr>
            <td class="text-muted ps-0">No. Telepon:</td>
            <td class="ps-0 font-monospace"><?= e($record['no_telepon'] ?: '-') ?></td>
          </tr>
          <tr>
            <td class="text-muted ps-0">Tgl Pasang:</td>
            <td class="ps-0"><?= formatTanggal($record['tanggal_pasang']) ?></td>
          </tr>
          <tr>
            <td class="text-muted ps-0 align-top">Alamat:</td>
            <td class="ps-0 text-secondary"><?= nl2br(e($record['alamat'])) ?></td>
          </tr>
        </table>

        <div class="mt-3 pt-2 border-top">
          <a href="<?= BASE_URL ?>/pelanggan/detail.php?id=<?= $record['pelanggan_id'] ?>" class="btn btn-sm btn-outline-secondary w-100">
            <i class="bi bi-person me-1"></i>Lihat Profil Lengkap Pelanggan
          </a>
        </div>
      </div>
    </div>

    <!-- Riwayat Pencatatan Sebelumnya -->
    <div class="card shadow-sm border-0 mb-4">
      <div class="card-header bg-white border-bottom py-3">
        <h6 class="card-title mb-0 fw-bold text-dark">
          <i class="bi bi-clock-history me-2 text-primary"></i>Riwayat Periode Lain
        </h6>
      </div>
      <div class="card-body p-0">
        <?php if (empty($riwayatMeter)): ?>
          <div class="p-3 text-center text-muted small">
            Belum ada riwayat pencatatan periode lain untuk pelanggan ini.
          </div>
        <?php else: ?>
          <ul class="list-group list-group-flush small">
            <?php foreach ($riwayatMeter as $rh): ?>
              <li class="list-group-item d-flex justify-content-between align-items-center py-2 px-3">
                <div>
                  <a href="<?= BASE_URL ?>/meter/detail.php?id=<?= $rh['id'] ?>" class="fw-semibold text-decoration-none">
                    <?= formatPeriode((int)$rh['periode_bulan'], (int)$rh['periode_tahun']) ?>
                  </a>
                  <div class="text-muted" style="font-size:.72rem;">
                    <?= formatTanggal($rh['tanggal_catat']) ?> &bull; Meter: <?= formatAngkaMeter($rh['meter_kini']) ?>
                  </div>
                </div>
                <div class="text-end">
                  <span class="badge <?= (float)$rh['pemakaian'] > 50 ? 'bg-warning text-dark' : 'bg-primary-subtle text-primary border' ?> font-monospace">
                    <?= formatM3($rh['pemakaian']) ?>
                  </span>
                </div>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
