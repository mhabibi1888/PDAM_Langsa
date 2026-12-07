<?php
/**
 * Modul Tagihan - Penerbitan Tagihan Air Baru
 * Sistem Monitoring PDAM Tirta Keumueneng Kota Langsa
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

requireAdmin();

$pdo  = getDB();
$user = getCurrentUser();

$errors = [];

// ==============================================================================
// STEP 3: PROSES SIMPAN TAGIHAN (POST confirm=1)
// ==============================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm']) && $_POST['confirm'] === '1') {
    if (!validateCSRF($_POST['csrf_token'] ?? null)) {
        setFlash('danger', 'Token CSRF tidak valid. Silakan coba kembali.');
        redirect(BASE_URL . '/tagihan/buat.php');
    }

    $pencatatanId = (int)($_POST['pencatatan_id'] ?? 0);

    // Ambil data pencatatan, pelanggan, dan golongan
    $stmt = $pdo->prepare("
        SELECT pm.*, 
               p.nomor_pelanggan, p.nama_pelanggan, p.golongan_id,
               gt.kode_golongan, gt.nama_golongan, gt.tarif_blok_1, gt.batas_blok_1,
               gt.tarif_blok_2, gt.batas_blok_2, gt.tarif_blok_3, gt.biaya_admin, gt.biaya_beban
        FROM pencatatan_meter pm
        JOIN pelanggan p ON pm.pelanggan_id = p.id
        JOIN golongan_tarif gt ON p.golongan_id = gt.id
        WHERE pm.id = ?
        LIMIT 1
    ");
    $stmt->execute([$pencatatanId]);
    $data = $stmt->fetch();

    if (!$data) {
        setFlash('danger', 'Data pencatatan meter tidak ditemukan.');
        redirect(BASE_URL . '/tagihan/buat.php');
    }

    // Periksa apakah tagihan untuk pencatatan meter ini sudah dibuat sebelumnya
    $stmtCek = $pdo->prepare("SELECT id, nomor_tagihan FROM tagihan WHERE pencatatan_id = ? LIMIT 1");
    $stmtCek->execute([$pencatatanId]);
    $tagihanAda = $stmtCek->fetch();

    if ($tagihanAda) {
        setFlash('warning', "Tagihan untuk pencatatan ini sudah ada dengan nomor: <strong>" . e($tagihanAda['nomor_tagihan']) . "</strong>.");
        redirect(BASE_URL . '/tagihan/detail.php?id=' . $tagihanAda['id']);
    }

    // Periksa unik periode per pelanggan
    $stmtCekPeriode = $pdo->prepare("
        SELECT id, nomor_tagihan 
        FROM tagihan 
        WHERE pelanggan_id = ? AND periode_bulan = ? AND periode_tahun = ?
        LIMIT 1
    ");
    $stmtCekPeriode->execute([$data['pelanggan_id'], $data['periode_bulan'], $data['periode_tahun']]);
    if ($tghPeriode = $stmtCekPeriode->fetch()) {
        setFlash('danger', "Tagihan untuk pelanggan <strong>" . e($data['nama_pelanggan']) . "</strong> pada periode ini sudah dibuat (" . e($tghPeriode['nomor_tagihan']) . ").");
        redirect(BASE_URL . '/tagihan/detail.php?id=' . $tghPeriode['id']);
    }

    // Hitung tagihan
    $pemakaian   = (float)$data['pemakaian'];
    $golonganArr = [
        'id'            => $data['golongan_id'],
        'kode_golongan' => $data['kode_golongan'],
        'nama_golongan' => $data['nama_golongan'],
        'tarif_blok_1'  => (float)$data['tarif_blok_1'],
        'batas_blok_1'  => (int)$data['batas_blok_1'],
        'tarif_blok_2'  => (float)$data['tarif_blok_2'],
        'batas_blok_2'  => (int)$data['batas_blok_2'],
        'tarif_blok_3'  => (float)$data['tarif_blok_3'],
        'biaya_admin'   => (float)$data['biaya_admin'],
        'biaya_beban'   => (float)$data['biaya_beban'],
    ];

    $kalkulasi = hitungTagihan($pemakaian, $golonganArr);

    // Tanggal
    $tglTagihan    = date('Y-m-d');
    $tglJatuhTempo = date('Y-m-d', strtotime('+' . HARI_JATUH_TEMPO . ' days'));
    $nomorTagihan  = generateNomorTagihan($pdo, (int)$data['periode_bulan'], (int)$data['periode_tahun']);
    $snapshotJson  = json_encode($golonganArr, JSON_UNESCAPED_UNICODE);

    try {
        $stmtIns = $pdo->prepare("
            INSERT INTO tagihan (
                nomor_tagihan, pelanggan_id, pencatatan_id, golongan_id,
                periode_bulan, periode_tahun, pemakaian, tarif_snapshot,
                biaya_pemakaian, biaya_admin, biaya_beban, total_tagihan,
                status, tanggal_tagihan, tanggal_jatuh_tempo, created_by
            ) VALUES (
                ?, ?, ?, ?,
                ?, ?, ?, ?,
                ?, ?, ?, ?,
                'belum_lunas', ?, ?, ?
            )
        ");

        $stmtIns->execute([
            $nomorTagihan,
            $data['pelanggan_id'],
            $pencatatanId,
            $data['golongan_id'],
            $data['periode_bulan'],
            $data['periode_tahun'],
            $pemakaian,
            $snapshotJson,
            $kalkulasi['biaya_pemakaian'],
            $kalkulasi['biaya_admin'],
            $kalkulasi['biaya_beban'],
            $kalkulasi['total_tagihan'],
            $tglTagihan,
            $tglJatuhTempo,
            $user['id']
        ]);

        $newTagihanId = (int)$pdo->lastInsertId();

        logActivity(
            $pdo,
            'Buat Tagihan',
            "Menerbitkan tagihan $nomorTagihan untuk pelanggan {$data['nomor_pelanggan']} - {$data['nama_pelanggan']} periode " . formatPeriode($data['periode_bulan'], $data['periode_tahun']) . " total " . formatRupiah($kalkulasi['total_tagihan'])
        );

        setFlash('success', "Tagihan <strong>$nomorTagihan</strong> untuk <strong>" . e($data['nama_pelanggan']) . "</strong> berhasil diterbitkan!");
        redirect(BASE_URL . '/tagihan/detail.php?id=' . $newTagihanId);
    } catch (PDOException $e) {
        $errors[] = 'Gagal menyimpan tagihan ke database: ' . $e->getMessage();
    }
}

// ==============================================================================
// STEP 2: PREVIEW PERHITUNGAN TAGIHAN (POST pencatatan_id tanpa confirm)
// ==============================================================================
$previewData = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['pencatatan_id']) && (!isset($_POST['confirm']) || $_POST['confirm'] !== '1')) {
    if (!validateCSRF($_POST['csrf_token'] ?? null)) {
        setFlash('danger', 'Token CSRF tidak valid. Silakan muat ulang halaman.');
        redirect(BASE_URL . '/tagihan/buat.php');
    }

    $pencatatanId = (int)$_POST['pencatatan_id'];

    $stmt = $pdo->prepare("
        SELECT pm.*, 
               p.nomor_pelanggan, p.nama_pelanggan, p.alamat, p.no_telepon, p.golongan_id,
               gt.kode_golongan, gt.nama_golongan, gt.tarif_blok_1, gt.batas_blok_1,
               gt.tarif_blok_2, gt.batas_blok_2, gt.tarif_blok_3, gt.biaya_admin, gt.biaya_beban
        FROM pencatatan_meter pm
        JOIN pelanggan p ON pm.pelanggan_id = p.id
        JOIN golongan_tarif gt ON p.golongan_id = gt.id
        WHERE pm.id = ?
        LIMIT 1
    ");
    $stmt->execute([$pencatatanId]);
    $previewData = $stmt->fetch();

    if (!$previewData) {
        setFlash('danger', 'Data pencatatan meter tidak ditemukan.');
        redirect(BASE_URL . '/tagihan/buat.php');
    }

    // Cek apakah tagihan sudah ada
    $stmtCek = $pdo->prepare("SELECT id, nomor_tagihan FROM tagihan WHERE pencatatan_id = ? LIMIT 1");
    $stmtCek->execute([$pencatatanId]);
    if ($tgh = $stmtCek->fetch()) {
        setFlash('warning', "Tagihan untuk pencatatan ini sudah ada (" . e($tgh['nomor_tagihan']) . ").");
        redirect(BASE_URL . '/tagihan/detail.php?id=' . $tgh['id']);
    }

    // Hitung rincian
    $pemakaian   = (float)$previewData['pemakaian'];
    $golonganArr = [
        'tarif_blok_1' => (float)$previewData['tarif_blok_1'],
        'batas_blok_1' => (int)$previewData['batas_blok_1'],
        'tarif_blok_2' => (float)$previewData['tarif_blok_2'],
        'batas_blok_2' => (int)$previewData['batas_blok_2'],
        'tarif_blok_3' => (float)$previewData['tarif_blok_3'],
        'biaya_admin'  => (float)$previewData['biaya_admin'],
        'biaya_beban'  => (float)$previewData['biaya_beban'],
    ];

    $kalkulasi = hitungTagihan($pemakaian, $golonganArr);

    // Detail breakdown blok
    $sisa = $pemakaian;
    $blok1Vol = min($sisa, $golonganArr['batas_blok_1']);
    $blok1Sub = $blok1Vol * $golonganArr['tarif_blok_1'];
    $sisa -= $blok1Vol;

    $blok2Vol = 0.0;
    $blok2Sub = 0.0;
    if ($sisa > 0) {
        $batas2 = $golonganArr['batas_blok_2'] - $golonganArr['batas_blok_1'];
        $blok2Vol = min($sisa, $batas2);
        $blok2Sub = $blok2Vol * $golonganArr['tarif_blok_2'];
        $sisa -= $blok2Vol;
    }

    $blok3Vol = 0.0;
    $blok3Sub = 0.0;
    if ($sisa > 0) {
        $blok3Vol = $sisa;
        $blok3Sub = $blok3Vol * $golonganArr['tarif_blok_3'];
    }
}

// ==============================================================================
// STEP 1: DAFTAR PENCATATAN METER YANG BELUM MEMILIKI TAGIHAN (GET)
// ==============================================================================
$bulanPilih = isset($_GET['periode_bulan']) ? (int)$_GET['periode_bulan'] : (int)date('n');
$tahunPilih = isset($_GET['periode_tahun']) ? (int)$_GET['periode_tahun'] : (int)date('Y');

// Ambil pencatatan meter yang belum dibuatkan tagihan untuk periode terpilih
$sqlPending = "
    SELECT pm.*, 
           p.nomor_pelanggan, p.nama_pelanggan,
           gt.kode_golongan, gt.nama_golongan, gt.tarif_blok_1, gt.batas_blok_1,
           gt.tarif_blok_2, gt.batas_blok_2, gt.tarif_blok_3, gt.biaya_admin, gt.biaya_beban
    FROM pencatatan_meter pm
    JOIN pelanggan p ON pm.pelanggan_id = p.id
    JOIN golongan_tarif gt ON p.golongan_id = gt.id
    WHERE pm.periode_bulan = ? AND pm.periode_tahun = ?
      AND NOT EXISTS (
          SELECT 1 FROM tagihan t WHERE t.pencatatan_id = pm.id
      )
    ORDER BY p.nomor_pelanggan ASC
";
$stmtPending = $pdo->prepare($sqlPending);
$stmtPending->execute([$bulanPilih, $tahunPilih]);
$pendingList = $stmtPending->fetchAll();

$pageTitle   = 'Buat Tagihan Air Baru';
$breadcrumbs = [
    ['label' => 'Tagihan', 'url' => BASE_URL . '/tagihan/index.php'],
    ['label' => 'Buat Tagihan']
];

require_once __DIR__ . '/../includes/header.php';
?>

<!-- Page Header -->
<div class="page-header">
  <div>
    <h1 class="page-title">Penerbitan Tagihan Air Baru</h1>
    <p class="page-subtitle">Proses kalkulasi tarif progresif dan pembuatan invoice tagihan berdasarkan hasil pencatatan meter</p>
  </div>
  <div>
    <a href="<?= BASE_URL ?>/tagihan/index.php" class="btn btn-outline-secondary btn-sm">
      <i class="bi bi-arrow-left"></i> Kembali ke Daftar Tagihan
    </a>
  </div>
</div>

<!-- Simulation Disclaimer Alert -->
<div class="alert alert-warning mb-4 shadow-sm" role="alert">
  <div class="d-flex align-items-center gap-2">
    <i class="bi bi-exclamation-triangle-fill fs-5 flex-shrink-0"></i>
    <div>
      <strong>PERHATIAN — DATA SIMULASI:</strong>
      Kalkulasi tagihan menggunakan tarif simulasi sistem. Saat tagihan dikonfirmasi, salinan snapshot tarif akan disimpan secara permanen pada invoice tersebut.
    </div>
  </div>
</div>

<?php if (!empty($errors)): ?>
  <div class="alert alert-danger shadow-sm mb-4">
    <h6 class="alert-heading fw-bold mb-2"><i class="bi bi-x-circle-fill me-1"></i> Terjadi Kesalahan:</h6>
    <ul class="mb-0 ps-3">
      <?php foreach ($errors as $err): ?>
        <li><?= $err ?></li>
      <?php endforeach; ?>
    </ul>
  </div>
<?php endif; ?>

<?php if ($previewData): ?>
  <!-- ============================================================================== -->
  <!-- STEP 2: TAMPILAN PREVIEW KALKULASI TAGIHAN                                     -->
  <!-- ============================================================================== -->
  <div class="card shadow-sm border-primary mb-4">
    <div class="card-header bg-primary text-white py-3">
      <div class="d-flex align-items-center justify-content-between w-100 flex-wrap gap-2">
        <h2 class="card-title text-white mb-0">
          <i class="bi bi-receipt-cutoff"></i> Pratinjau Perhitungan Tagihan (Step 2/2)
        </h2>
        <span class="badge bg-white text-primary fw-bold">
          Periode: <?= formatPeriode((int)$previewData['periode_bulan'], (int)$previewData['periode_tahun']) ?>
        </span>
      </div>
    </div>

    <div class="card-body">
      <!-- Identitas Pelanggan & Meter -->
      <div class="row g-4 mb-4">
        <div class="col-md-6">
          <div class="p-3 bg-light rounded-3 border h-100">
            <h6 class="fw-bold text-dark mb-3"><i class="bi bi-person-fill text-primary"></i> Data Pelanggan</h6>
            <table class="table table-sm table-borderless mb-0" style="font-size: .83rem;">
              <tr>
                <td class="text-muted" style="width: 140px;">No. Pelanggan</td>
                <td class="fw-bold"><?= e($previewData['nomor_pelanggan']) ?></td>
              </tr>
              <tr>
                <td class="text-muted">Nama Lengkap</td>
                <td class="fw-bold"><?= e($previewData['nama_pelanggan']) ?></td>
              </tr>
              <tr>
                <td class="text-muted">Alamat</td>
                <td><?= e($previewData['alamat'] ?: '-') ?></td>
              </tr>
              <tr>
                <td class="text-muted">Golongan Tarif</td>
                <td>
                  <span class="badge bg-primary"><?= e($previewData['kode_golongan']) ?></span> 
                  <?= e($previewData['nama_golongan']) ?>
                </td>
              </tr>
            </table>
          </div>
        </div>

        <div class="col-md-6">
          <div class="p-3 bg-light rounded-3 border h-100">
            <h6 class="fw-bold text-dark mb-3"><i class="bi bi-speedometer text-info"></i> Data Pencatatan Meter</h6>
            <table class="table table-sm table-borderless mb-0" style="font-size: .83rem;">
              <tr>
                <td class="text-muted" style="width: 140px;">No. Pencatatan</td>
                <td class="fw-bold"><?= e($previewData['nomor_pencatatan']) ?></td>
              </tr>
              <tr>
                <td class="text-muted">Tanggal Catat</td>
                <td><?= formatTanggal($previewData['tanggal_catat']) ?></td>
              </tr>
              <tr>
                <td class="text-muted">Angka Meter</td>
                <td>
                  Lalu: <strong><?= formatAngkaMeter($previewData['meter_lalu']) ?></strong> m³ &nbsp;|&nbsp;
                  Kini: <strong><?= formatAngkaMeter($previewData['meter_kini']) ?></strong> m³
                </td>
              </tr>
              <tr>
                <td class="text-muted">Volume Pemakaian</td>
                <td>
                  <span class="badge bg-success fs-6"><?= formatM3($previewData['pemakaian']) ?></span>
                </td>
              </tr>
            </table>
          </div>
        </div>
      </div>

      <!-- Rincian Biaya Tagihan -->
      <h6 class="fw-bold text-dark mb-2"><i class="bi bi-calculator-fill text-success"></i> Rincian Perhitungan Biaya</h6>
      <div class="table-responsive mb-4">
        <table class="table table-bordered align-middle mb-0">
          <thead class="table-light">
            <tr>
              <th>Komponen Biaya</th>
              <th class="text-center" style="width: 140px;">Volume Pemakaian</th>
              <th class="text-end" style="width: 170px;">Tarif Satuan (Rp)</th>
              <th class="text-end" style="width: 180px;">Subtotal (Rp)</th>
            </tr>
          </thead>
          <tbody>
            <tr>
              <td>
                <span class="badge bg-primary me-1">Blok 1</span> 
                Pemakaian awal (0 s/d <?= (int)$previewData['batas_blok_1'] ?> m³)
              </td>
              <td class="text-center fw-semibold"><?= formatM3($blok1Vol) ?></td>
              <td class="text-end text-muted"><?= formatRupiah($previewData['tarif_blok_1']) ?></td>
              <td class="text-end fw-semibold"><?= formatRupiah($blok1Sub) ?></td>
            </tr>

            <tr>
              <td>
                <span class="badge bg-info text-dark me-1">Blok 2</span> 
                Pemakaian menengah (&gt; <?= (int)$previewData['batas_blok_1'] ?> s/d <?= (int)$previewData['batas_blok_2'] ?> m³)
              </td>
              <td class="text-center fw-semibold"><?= formatM3($blok2Vol) ?></td>
              <td class="text-end text-muted"><?= formatRupiah($previewData['tarif_blok_2']) ?></td>
              <td class="text-end fw-semibold"><?= formatRupiah($blok2Sub) ?></td>
            </tr>

            <tr>
              <td>
                <span class="badge bg-warning text-dark me-1">Blok 3</span> 
                Pemakaian tinggi (&gt; <?= (int)$previewData['batas_blok_2'] ?> m³)
              </td>
              <td class="text-center fw-semibold"><?= formatM3($blok3Vol) ?></td>
              <td class="text-end text-muted"><?= formatRupiah($previewData['tarif_blok_3']) ?></td>
              <td class="text-end fw-semibold"><?= formatRupiah($blok3Sub) ?></td>
            </tr>

            <tr class="table-light">
              <td colspan="3" class="fw-bold">Subtotal Biaya Pemakaian Air</td>
              <td class="text-end fw-bold text-dark"><?= formatRupiah($kalkulasi['biaya_pemakaian']) ?></td>
            </tr>

            <tr>
              <td colspan="3">Biaya Administrasi Tetap</td>
              <td class="text-end text-muted"><?= formatRupiah($kalkulasi['biaya_admin']) ?></td>
            </tr>

            <tr>
              <td colspan="3">Biaya Beban / Pemeliharaan Meter Tetap</td>
              <td class="text-end text-muted"><?= formatRupiah($kalkulasi['biaya_beban']) ?></td>
            </tr>
          </tbody>
          <tfoot>
            <tr class="table-primary fs-6">
              <th colspan="3" class="text-end">TOTAL TAGIHAN AKHIR:</th>
              <th class="text-end text-primary fw-bold"><?= formatRupiah($kalkulasi['total_tagihan']) ?></th>
            </tr>
          </tfoot>
        </table>
      </div>

      <div class="alert alert-info py-2" style="font-size: .8rem;">
        <i class="bi bi-clock-history me-1"></i> Tanggal Terbit: <strong><?= formatTanggal(date('Y-m-d'), true) ?></strong> | 
        Tanggal Jatuh Tempo: <strong><?= formatTanggal(date('Y-m-d', strtotime('+' . HARI_JATUH_TEMPO . ' days')), true) ?></strong> (<?= HARI_JATUH_TEMPO ?> hari kalender).
      </div>

      <!-- Action Confirmation Form -->
      <form action="" method="POST" class="d-flex justify-content-between align-items-center mt-3 flex-wrap gap-2">
        <?= csrfField() ?>
        <input type="hidden" name="pencatatan_id" value="<?= $previewData['id'] ?>">
        <input type="hidden" name="confirm" value="1">

        <a href="<?= BASE_URL ?>/tagihan/buat.php?periode_bulan=<?= $previewData['periode_bulan'] ?>&periode_tahun=<?= $previewData['periode_tahun'] ?>" 
           class="btn btn-outline-secondary">
          <i class="bi bi-arrow-left"></i> Batal & Pilih Lain
        </a>

        <button type="submit" class="btn btn-success px-4 py-2 fw-semibold">
          <i class="bi bi-check-circle-fill"></i> Konfirmasi & Terbitkan Tagihan Sekarang
        </button>
      </form>
    </div>
  </div>

<?php else: ?>
  <!-- ============================================================================== -->
  <!-- STEP 1: DAFTAR PENCATATAN METER PENDING TAGIHAN                               -->
  <!-- ============================================================================== -->
  <div class="card shadow-sm mb-4">
    <!-- Filter Periode Header -->
    <div class="card-header bg-white py-3">
      <div class="d-flex align-items-center justify-content-between flex-wrap gap-3">
        <h2 class="card-title mb-0">
          <i class="bi bi-clipboard2-check text-primary"></i> Pilih Pencatatan Meter untuk Dibuatkan Tagihan
        </h2>

        <form action="" method="GET" class="d-flex align-items-center gap-2">
          <select name="periode_bulan" class="form-select form-select-sm" style="width: 140px;">
            <?php foreach (NAMA_BULAN as $num => $nama): ?>
              <option value="<?= $num ?>" <?= $bulanPilih === $num ? 'selected' : '' ?>><?= $nama ?></option>
            <?php endforeach; ?>
          </select>

          <select name="periode_tahun" class="form-select form-select-sm" style="width: 110px;">
            <?php for ($y = date('Y') + 1; $y >= 2024; $y--): ?>
              <option value="<?= $y ?>" <?= $tahunPilih === $y ? 'selected' : '' ?>><?= $y ?></option>
            <?php endfor; ?>
          </select>

          <button type="submit" class="btn btn-primary btn-sm">
            <i class="bi bi-arrow-clockwise"></i> Tampilkan
          </button>
        </form>
      </div>
    </div>

    <div class="card-body p-0">
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
          <thead class="table-light">
            <tr>
              <th class="text-center" style="width: 45px;">No</th>
              <th>Pelanggan</th>
              <th>Nomor Pencatatan</th>
              <th>Tanggal Catat</th>
              <th class="text-center">Golongan</th>
              <th class="text-end">Meter Lalu</th>
              <th class="text-end">Meter Kini</th>
              <th class="text-end">Pemakaian</th>
              <th class="text-end">Estimasi Tagihan</th>
              <th class="text-center" style="width: 140px;">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($pendingList)): ?>
              <tr>
                <td colspan="10" class="text-center py-5 text-muted">
                  <i class="bi bi-check-circle fs-2 d-block mb-2 text-success opacity-75"></i>
                  Tidak ada pencatatan meter yang tertunda pada periode <strong><?= formatPeriode($bulanPilih, $tahunPilih) ?></strong>.<br>
                  Semua data pencatatan meter pada periode ini sudah memiliki tagihan, atau belum ada pencatatan meter.
                </td>
              </tr>
            <?php else: ?>
              <?php foreach ($pendingList as $i => $row): ?>
                <?php 
                  $gol = [
                      'tarif_blok_1' => (float)$row['tarif_blok_1'],
                      'batas_blok_1' => (int)$row['batas_blok_1'],
                      'tarif_blok_2' => (float)$row['tarif_blok_2'],
                      'batas_blok_2' => (int)$row['batas_blok_2'],
                      'tarif_blok_3' => (float)$row['tarif_blok_3'],
                      'biaya_admin'  => (float)$row['biaya_admin'],
                      'biaya_beban'  => (float)$row['biaya_beban'],
                  ];
                  $est = hitungTagihan((float)$row['pemakaian'], $gol);
                ?>
                <tr>
                  <td class="text-center text-muted fw-semibold"><?= $i + 1 ?></td>
                  <td>
                    <div class="fw-bold text-dark"><?= e($row['nama_pelanggan']) ?></div>
                    <small class="text-muted font-monospace"><?= e($row['nomor_pelanggan']) ?></small>
                  </td>
                  <td>
                    <span class="badge bg-light text-secondary border font-monospace">
                      <?= e($row['nomor_pencatatan']) ?>
                    </span>
                  </td>
                  <td class="text-muted"><?= formatTanggal($row['tanggal_catat']) ?></td>
                  <td class="text-center">
                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle">
                      <?= e($row['kode_golongan']) ?>
                    </span>
                  </td>
                  <td class="text-end text-muted"><?= formatAngkaMeter($row['meter_lalu']) ?></td>
                  <td class="text-end text-muted"><?= formatAngkaMeter($row['meter_kini']) ?></td>
                  <td class="text-end fw-bold text-dark"><?= formatM3($row['pemakaian']) ?></td>
                  <td class="text-end fw-bold text-primary"><?= formatRupiah($est['total_tagihan']) ?></td>
                  <td class="text-center">
                    <form action="" method="POST" class="d-inline">
                      <?= csrfField() ?>
                      <input type="hidden" name="pencatatan_id" value="<?= $row['id'] ?>">
                      <button type="submit" class="btn btn-primary btn-sm px-3" title="Kalkulasi & Preview Tagihan">
                        <i class="bi bi-file-earmark-plus"></i> Buat Tagihan
                      </button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>

    <div class="card-footer bg-light py-2 text-muted" style="font-size: .8rem;">
      <i class="bi bi-info-circle me-1"></i> Terdapat <strong><?= count($pendingList) ?></strong> pencatatan meter yang siap diproses menjadi tagihan untuk periode <strong><?= formatPeriode($bulanPilih, $tahunPilih) ?></strong>.
    </div>
  </div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
