<?php
/**
 * Modul Tagihan - Detail & Rincian Tagihan Air
 * Sistem Monitoring PDAM Tirta Keumueneng Kota Langsa
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

requireLogin();

$pdo  = getDB();
$user = getCurrentUser();
$id   = (int)($_GET['id'] ?? 0);

if (!$id) {
    setFlash('danger', 'ID Tagihan tidak valid.');
    redirect(BASE_URL . '/tagihan/index.php');
}

// Ambil data tagihan lengkap
$sql = "
    SELECT t.*,
           p.nomor_pelanggan, p.nama_pelanggan, p.alamat, p.no_telepon,
           pm.nomor_pencatatan, pm.meter_lalu, pm.meter_kini, pm.tanggal_catat, pm.catatan AS catatan_meter,
           u.nama_lengkap AS pembuat_tagihan,
           gt.kode_golongan, gt.nama_golongan AS nama_golongan_master,
           gt.tarif_blok_1 AS master_tarif_1, gt.batas_blok_1 AS master_batas_1,
           gt.tarif_blok_2 AS master_tarif_2, gt.batas_blok_2 AS master_batas_2,
           gt.tarif_blok_3 AS master_tarif_3
    FROM tagihan t
    JOIN pelanggan p ON t.pelanggan_id = p.id
    LEFT JOIN pencatatan_meter pm ON t.pencatatan_id = pm.id
    LEFT JOIN users u ON t.created_by = u.id
    LEFT JOIN golongan_tarif gt ON t.golongan_id = gt.id
    WHERE t.id = ?
    LIMIT 1
";
$stmt = $pdo->prepare($sql);
$stmt->execute([$id]);
$tagihan = $stmt->fetch();

if (!$tagihan) {
    setFlash('danger', 'Data tagihan tidak ditemukan.');
    redirect(BASE_URL . '/tagihan/index.php');
}

// Ambil riwayat pembayaran tagihan ini
$stmtBayar = $pdo->prepare("
    SELECT pb.*, u.nama_lengkap AS nama_petugas
    FROM pembayaran pb
    LEFT JOIN users u ON pb.dicatat_oleh = u.id
    WHERE pb.tagihan_id = ?
    ORDER BY pb.id DESC
");
$stmtBayar->execute([$id]);
$riwayatBayar = $stmtBayar->fetchAll();

// Parse tarif snapshot historis
$snapshot = json_decode($tagihan['tarif_snapshot'] ?? '', true) ?: [];

$t1 = (float)($snapshot['tarif_blok_1'] ?? $tagihan['master_tarif_1'] ?? 0);
$b1 = (int)($snapshot['batas_blok_1'] ?? $tagihan['master_batas_1'] ?? 10);
$t2 = (float)($snapshot['tarif_blok_2'] ?? $tagihan['master_tarif_2'] ?? 0);
$b2 = (int)($snapshot['batas_blok_2'] ?? $tagihan['master_batas_2'] ?? 20);
$t3 = (float)($snapshot['tarif_blok_3'] ?? $tagihan['master_tarif_3'] ?? 0);

$namaGolongan = $snapshot['nama_golongan'] ?? $tagihan['nama_golongan_master'] ?? 'Golongan Standar';
$kodeGolongan = $snapshot['kode_golongan'] ?? $tagihan['kode_golongan'] ?? '-';

// Hitung pemecahan volume per blok untuk visualisasi rincian
$pemakaian = (float)$tagihan['pemakaian'];
$sisa = $pemakaian;

$blok1Vol = min($sisa, $b1);
$blok1Sub = $blok1Vol * $t1;
$sisa -= $blok1Vol;

$blok2Vol = 0.0;
$blok2Sub = 0.0;
if ($sisa > 0) {
    $cap2 = max(0, $b2 - $b1);
    $blok2Vol = min($sisa, $cap2);
    $blok2Sub = $blok2Vol * $t2;
    $sisa -= $blok2Vol;
}

$blok3Vol = 0.0;
$blok3Sub = 0.0;
if ($sisa > 0) {
    $blok3Vol = $sisa;
    $blok3Sub = $blok3Vol * $t3;
}

$today = date('Y-m-d');
$isOverdue = ($tagihan['status'] === 'belum_lunas' && $tagihan['tanggal_jatuh_tempo'] < $today);

$pageTitle   = 'Detail Tagihan: ' . $tagihan['nomor_tagihan'];
$breadcrumbs = [
    ['label' => 'Tagihan', 'url' => BASE_URL . '/tagihan/index.php'],
    ['label' => $tagihan['nomor_tagihan']]
];

require_once __DIR__ . '/../includes/header.php';
?>

<!-- Page Header -->
<div class="page-header">
  <div>
    <div class="d-flex align-items-center gap-2 mb-1">
      <h1 class="page-title">Faktur Tagihan: <?= e($tagihan['nomor_tagihan']) ?></h1>
      <?= badgeStatus($tagihan['status']) ?>
      <?php if ($isOverdue): ?>
        <span class="badge bg-danger">
          <i class="bi bi-clock-history"></i> Lewat Jatuh Tempo
        </span>
      <?php endif; ?>
    </div>
    <p class="page-subtitle">
      Periode Pemakaian: <strong><?= formatPeriode((int)$tagihan['periode_bulan'], (int)$tagihan['periode_tahun']) ?></strong>
      &bull; Diterbitkan: <?= formatTanggal($tagihan['tanggal_tagihan'], true) ?>
    </p>
  </div>
  <div class="d-flex gap-2 flex-wrap">
    <!-- Cetak Struk -->
    <a href="<?= BASE_URL ?>/tagihan/print.php?id=<?= $tagihan['id'] ?>" 
       target="_blank" 
       class="btn btn-outline-secondary btn-sm">
      <i class="bi bi-printer"></i> Cetak Faktur / Struk
    </a>

    <!-- Bayar (Super Admin / Admin & Belum Lunas) -->
    <?php if ($tagihan['status'] === 'belum_lunas' && in_array($user['peran'], ['super_admin', 'admin'])): ?>
      <a href="<?= BASE_URL ?>/tagihan/bayar.php?id=<?= $tagihan['id'] ?>" 
         class="btn btn-success btn-sm">
        <i class="bi bi-cash-coin"></i> Catat Pembayaran
      </a>
    <?php endif; ?>

    <a href="<?= BASE_URL ?>/tagihan/index.php" class="btn btn-outline-secondary btn-sm">
      <i class="bi bi-arrow-left"></i> Kembali
    </a>
  </div>
</div>

<!-- Simulation Disclaimer Alert -->
<div class="alert alert-warning mb-4 shadow-sm" role="alert">
  <div class="d-flex align-items-center gap-2">
    <i class="bi bi-exclamation-triangle-fill fs-5 flex-shrink-0"></i>
    <div>
      <strong>PERHATIAN — DATA SIMULASI:</strong>
      Dokumen tagihan dan transaksi pembayaran ini merupakan data simulasi sistem monitoring PDAM Tirta Keumueneng Kota Langsa.
    </div>
  </div>
</div>

<?php if ($isOverdue): ?>
  <div class="alert alert-danger shadow-sm mb-4">
    <div class="d-flex align-items-center gap-2">
      <i class="bi bi-exclamation-octagon-fill fs-5 flex-shrink-0"></i>
      <div>
        <strong>Peringatan Keterlambatan Pembayaran:</strong>
        Tagihan ini telah melewati batas tanggal jatuh tempo (<strong><?= formatTanggal($tagihan['tanggal_jatuh_tempo'], true) ?></strong>). 
        Harap segera menyelesaikan pembayaran di loket resmi PDAM.
      </div>
    </div>
  </div>
<?php endif; ?>

<div class="row g-4">
  <!-- Left Column: Informasi Pelanggan & Catatan Meter -->
  <div class="col-lg-5">
    <!-- Identitas Pelanggan -->
    <div class="card shadow-sm mb-4">
      <div class="card-header bg-white py-3">
        <h2 class="card-title mb-0">
          <i class="bi bi-person-circle text-primary"></i> Data Pelanggan
        </h2>
      </div>
      <div class="card-body">
        <table class="table table-sm table-borderless mb-0" style="font-size: .84rem;">
          <tr>
            <td class="text-muted" style="width: 140px;">No. Pelanggan</td>
            <td class="fw-bold font-monospace text-primary"><?= e($tagihan['nomor_pelanggan']) ?></td>
          </tr>
          <tr>
            <td class="text-muted">Nama Pelanggan</td>
            <td class="fw-bold"><?= e($tagihan['nama_pelanggan']) ?></td>
          </tr>
          <tr>
            <td class="text-muted">Alamat</td>
            <td><?= e($tagihan['alamat'] ?: '-') ?></td>
          </tr>
          <tr>
            <td class="text-muted">Nomor Telepon</td>
            <td><?= e($tagihan['no_telepon'] ?: '-') ?></td>
          </tr>
          <tr>
            <td class="text-muted">Golongan Tarif</td>
            <td>
              <span class="badge bg-primary"><?= e($kodeGolongan) ?></span> 
              <?= e($namaGolongan) ?>
            </td>
          </tr>
        </table>
      </div>
    </div>

    <!-- Catatan & Angka Meter -->
    <div class="card shadow-sm mb-4">
      <div class="card-header bg-white py-3">
        <h2 class="card-title mb-0">
          <i class="bi bi-clipboard2-pulse text-info"></i> Pencatatan Meter Air
        </h2>
      </div>
      <div class="card-body">
        <table class="table table-sm table-borderless mb-0" style="font-size: .84rem;">
          <tr>
            <td class="text-muted" style="width: 140px;">No. Pencatatan</td>
            <td class="font-monospace fw-semibold"><?= e($tagihan['nomor_pencatatan'] ?: '-') ?></td>
          </tr>
          <tr>
            <td class="text-muted">Tanggal Catat</td>
            <td><?= formatTanggal($tagihan['tanggal_catat']) ?></td>
          </tr>
          <tr>
            <td class="text-muted">Meter Lalu</td>
            <td class="fw-semibold"><?= formatAngkaMeter($tagihan['meter_lalu']) ?> m³</td>
          </tr>
          <tr>
            <td class="text-muted">Meter Kini</td>
            <td class="fw-semibold"><?= formatAngkaMeter($tagihan['meter_kini']) ?> m³</td>
          </tr>
          <tr>
            <td class="text-muted">Volume Pemakaian</td>
            <td>
              <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle fs-6 px-2 py-1">
                <?= formatM3($tagihan['pemakaian']) ?>
              </span>
            </td>
          </tr>
          <?php if (!empty($tagihan['catatan_meter'])): ?>
            <tr>
              <td class="text-muted">Catatan Petugas</td>
              <td class="text-muted fst-italic"><?= e($tagihan['catatan_meter']) ?></td>
            </tr>
          <?php endif; ?>
        </table>
      </div>
    </div>

    <!-- Informasi Faktur & Diterbitkan Oleh -->
    <div class="card shadow-sm">
      <div class="card-header bg-white py-3">
        <h2 class="card-title mb-0">
          <i class="bi bi-info-circle text-secondary"></i> Status & Administrasi
        </h2>
      </div>
      <div class="card-body" style="font-size: .84rem;">
        <div class="d-flex justify-content-between mb-2">
          <span class="text-muted">Tanggal Tagihan:</span>
          <span class="fw-semibold"><?= formatTanggal($tagihan['tanggal_tagihan'], true) ?></span>
        </div>
        <div class="d-flex justify-content-between mb-2">
          <span class="text-muted">Tanggal Jatuh Tempo:</span>
          <span class="fw-semibold <?= $isOverdue ? 'text-danger' : '' ?>">
            <?= formatTanggal($tagihan['tanggal_jatuh_tempo'], true) ?>
          </span>
        </div>
        <div class="d-flex justify-content-between mb-2">
          <span class="text-muted">Dibuat Oleh:</span>
          <span class="fw-semibold"><?= e($tagihan['pembuat_tagihan'] ?: 'Sistem') ?></span>
        </div>
        <div class="d-flex justify-content-between">
          <span class="text-muted">Status Pembayaran:</span>
          <span><?= badgeStatus($tagihan['status']) ?></span>
        </div>
      </div>
    </div>
  </div>

  <!-- Right Column: Rincian Biaya & Riwayat Pembayaran -->
  <div class="col-lg-7">
    <!-- Kartu Rincian Perhitungan Biaya (Snapshot) -->
    <div class="card shadow-sm mb-4">
      <div class="card-header bg-white py-3">
        <div class="d-flex align-items-center justify-content-between w-100 flex-wrap gap-2">
          <h2 class="card-title mb-0">
            <i class="bi bi-calculator-fill text-success"></i> Rincian Perhitungan Biaya
          </h2>
          <span class="badge bg-light text-muted border" title="Tarif historis saat tagihan dibuat">
            <i class="bi bi-camera"></i> Snapshot Tarif Gol. <?= e($kodeGolongan) ?>
          </span>
        </div>
      </div>
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table table-bordered align-middle mb-0">
            <thead class="table-light">
              <tr>
                <th>Rincian Blok & Komponen Biaya</th>
                <th class="text-center" style="width: 110px;">Volume</th>
                <th class="text-end" style="width: 140px;">Tarif (Rp)</th>
                <th class="text-end" style="width: 150px;">Subtotal (Rp)</th>
              </tr>
            </thead>
            <tbody>
              <tr>
                <td>
                  <span class="badge bg-primary me-1">Blok 1</span> 
                  Pemakaian dasar (0 s/d <?= $b1 ?> m³)
                </td>
                <td class="text-center fw-semibold"><?= formatM3($blok1Vol) ?></td>
                <td class="text-end text-muted"><?= formatRupiah($t1) ?></td>
                <td class="text-end fw-semibold"><?= formatRupiah($blok1Sub) ?></td>
              </tr>

              <tr>
                <td>
                  <span class="badge bg-info text-dark me-1">Blok 2</span> 
                  Pemakaian menengah (&gt; <?= $b1 ?> s/d <?= $b2 ?> m³)
                </td>
                <td class="text-center fw-semibold"><?= formatM3($blok2Vol) ?></td>
                <td class="text-end text-muted"><?= formatRupiah($t2) ?></td>
                <td class="text-end fw-semibold"><?= formatRupiah($blok2Sub) ?></td>
              </tr>

              <tr>
                <td>
                  <span class="badge bg-warning text-dark me-1">Blok 3</span> 
                  Pemakaian tinggi (&gt; <?= $b2 ?> m³)
                </td>
                <td class="text-center fw-semibold"><?= formatM3($blok3Vol) ?></td>
                <td class="text-end text-muted"><?= formatRupiah($t3) ?></td>
                <td class="text-end fw-semibold"><?= formatRupiah($blok3Sub) ?></td>
              </tr>

              <tr class="table-light">
                <td colspan="3" class="fw-bold">Subtotal Biaya Pemakaian Air</td>
                <td class="text-end fw-bold text-dark"><?= formatRupiah($tagihan['biaya_pemakaian']) ?></td>
              </tr>

              <tr>
                <td colspan="3">Biaya Administrasi Tetap</td>
                <td class="text-end text-muted"><?= formatRupiah($tagihan['biaya_admin']) ?></td>
              </tr>

              <tr>
                <td colspan="3">Biaya Beban / Pemeliharaan Meter Tetap</td>
                <td class="text-end text-muted"><?= formatRupiah($tagihan['biaya_beban']) ?></td>
              </tr>
            </tbody>
            <tfoot>
              <tr class="table-primary fs-5">
                <th colspan="3" class="text-end">TOTAL TAGIHAN:</th>
                <th class="text-end text-primary fw-bold"><?= formatRupiah($tagihan['total_tagihan']) ?></th>
              </tr>
            </tfoot>
          </table>
        </div>
      </div>
    </div>

    <!-- Riwayat Pembayaran -->
    <div class="card shadow-sm">
      <div class="card-header bg-white py-3">
        <div class="d-flex align-items-center justify-content-between w-100 flex-wrap gap-2">
          <h2 class="card-title mb-0">
            <i class="bi bi-clock-history text-primary"></i> Riwayat Pembayaran
          </h2>
          <?php if ($tagihan['status'] === 'belum_lunas' && in_array($user['peran'], ['super_admin', 'admin'])): ?>
            <a href="<?= BASE_URL ?>/tagihan/bayar.php?id=<?= $tagihan['id'] ?>" class="btn btn-success btn-sm">
              <i class="bi bi-cash-coin"></i> Bayar Sekarang
            </a>
          <?php endif; ?>
        </div>
      </div>
      <div class="card-body p-0">
        <?php if (empty($riwayatBayar)): ?>
          <div class="p-4 text-center text-muted">
            <i class="bi bi-hourglass-split fs-2 d-block mb-2 text-warning opacity-75"></i>
            Tagihan ini <strong>belum memiliki catatan pembayaran</strong>.<br>
            Pelanggan diharapkan melunasi tagihan sebelum tanggal <strong><?= formatTanggal($tagihan['tanggal_jatuh_tempo']) ?></strong>.
          </div>
        <?php else: ?>
          <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
              <thead class="table-light">
                <tr>
                  <th style="width: 40px;">No</th>
                  <th>Tanggal Bayar</th>
                  <th class="text-end">Jumlah Bayar</th>
                  <th>Keterangan / Metode</th>
                  <th>Petugas Penerima</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($riwayatBayar as $k => $pb): ?>
                  <tr>
                    <td class="text-muted"><?= $k + 1 ?></td>
                    <td class="fw-semibold text-dark"><?= formatTanggal($pb['tanggal_bayar'], true) ?></td>
                    <td class="text-end fw-bold text-success"><?= formatRupiah($pb['jumlah_bayar']) ?></td>
                    <td><?= e($pb['keterangan'] ?: '-') ?></td>
                    <td class="text-muted"><i class="bi bi-person me-1"></i><?= e($pb['nama_petugas'] ?: '-') ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>
      <?php if (!empty($riwayatBayar)): ?>
        <div class="card-footer bg-light py-2 text-success" style="font-size: .8rem;">
          <i class="bi bi-check-circle-fill me-1"></i> Tagihan ini telah tercatat LUNAS. Struk pembayaran sah dapat dicetak kapan saja.
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
