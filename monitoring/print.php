<?php
/**
 * Cetak Laporan Monitoring Pemakaian Air
 * Sistem Monitoring PDAM Tirta Keumueneng Kota Langsa
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

requireLogin();

$pdo = getDB();
$currentUser = getCurrentUser();

$periodeBulan = isset($_GET['periode_bulan']) && $_GET['periode_bulan'] !== '' ? (int)$_GET['periode_bulan'] : (int)date('n');
$periodeTahun = isset($_GET['periode_tahun']) && $_GET['periode_tahun'] !== '' ? (int)$_GET['periode_tahun'] : (int)date('Y');
$golonganId   = !empty($_GET['golongan_id']) ? (int)$_GET['golongan_id'] : 0;
$search       = trim($_GET['search'] ?? '');

// Filter SQL
$whereClauses = ["pm.periode_bulan = :bulan", "pm.periode_tahun = :tahun"];
$params = [
    ':bulan' => $periodeBulan,
    ':tahun' => $periodeTahun,
];

if ($search !== '') {
    $whereClauses[] = "(p.nomor_pelanggan LIKE :search1 OR p.nama_pelanggan LIKE :search2 OR CAST(p.id AS CHAR) = :search3)";
    $params[':search1'] = '%' . $search . '%';
    $params[':search2'] = '%' . $search . '%';
    $params[':search3'] = $search;
}

if ($golonganId > 0) {
    $whereClauses[] = "p.golongan_id = :golongan_id";
    $params[':golongan_id'] = $golonganId;
}

$whereSql = implode(' AND ', $whereClauses);

$query = "
    SELECT 
        pm.id AS pencatatan_id,
        pm.nomor_pencatatan,
        pm.tanggal_catat,
        pm.meter_lalu,
        pm.meter_kini,
        pm.pemakaian AS pemakaian_kini,
        pm_prev.pemakaian AS pemakaian_lalu,
        p.nomor_pelanggan,
        p.nama_pelanggan,
        g.kode_golongan,
        g.nama_golongan
    FROM pencatatan_meter pm
    JOIN pelanggan p ON p.id = pm.pelanggan_id
    JOIN golongan_tarif g ON g.id = p.golongan_id
    LEFT JOIN pencatatan_meter pm_prev ON pm_prev.pelanggan_id = pm.pelanggan_id
      AND (
        (pm.periode_bulan = 1  AND pm_prev.periode_bulan = 12 AND pm_prev.periode_tahun = pm.periode_tahun - 1)
        OR
        (pm.periode_bulan > 1  AND pm_prev.periode_bulan = pm.periode_bulan - 1 AND pm_prev.periode_tahun = pm.periode_tahun)
      )
    WHERE {$whereSql}
    ORDER BY p.nomor_pelanggan ASC
";

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$rows = $stmt->fetchAll();

// Hitung total dan statistik
$totalPemakaianKini = 0;
$totalPemakaianLalu = 0;
$jumlahPeringatan   = 0;

foreach ($rows as $r) {
    $k = (float)$r['pemakaian_kini'];
    $l = $r['pemakaian_lalu'] !== null ? (float)$r['pemakaian_lalu'] : null;
    $totalPemakaianKini += $k;
    if ($l !== null) {
        $totalPemakaianLalu += $l;
        if (isPeringatan($k, $l)) {
            $jumlahPeringatan++;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Laporan Monitoring Pemakaian Air - <?= formatPeriode($periodeBulan, $periodeTahun) ?></title>
  <!-- Bootstrap 5 CDN -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
  <style>
    body {
      font-family: 'Times New Roman', Times, serif;
      font-size: 11pt;
      color: #000;
      background: #fff;
    }
    .kop-surat {
      border-bottom: 3px double #000;
      padding-bottom: 12px;
      margin-bottom: 20px;
    }
    .kop-logo {
      font-size: 38pt;
      line-height: 1;
    }
    .kop-instansi {
      font-size: 16pt;
      font-weight: bold;
      text-transform: uppercase;
      margin: 0;
    }
    .kop-perusahaan {
      font-size: 13pt;
      font-weight: bold;
      margin: 0;
    }
    .kop-alamat {
      font-size: 9pt;
      margin: 0;
      color: #333;
    }
    .judul-laporan {
      text-align: center;
      margin-bottom: 20px;
    }
    .judul-laporan h4 {
      font-size: 13pt;
      font-weight: bold;
      text-transform: uppercase;
      margin-bottom: 4px;
      text-decoration: underline;
    }
    .table-laporan {
      font-size: 9.5pt;
      border: 1px solid #000;
    }
    .table-laporan th {
      border: 1px solid #000 !important;
      background-color: #f2f2f2 !important;
      text-align: center;
      vertical-align: middle;
      font-weight: bold;
      padding: 6px 4px;
    }
    .table-laporan td {
      border: 1px solid #000 !important;
      padding: 5px 6px;
      vertical-align: middle;
    }
    .table-laporan .row-warning {
      background-color: #fff8e1 !important;
      -webkit-print-color-adjust: exact;
      print-color-adjust: exact;
    }
    .badge-peringatan {
      font-weight: bold;
      color: #b78103;
    }
    .tanda-tangan {
      margin-top: 35px;
      page-break-inside: avoid;
    }
    @media print {
      .no-print { display: none !important; }
      body { margin: 0; }
    }
  </style>
</head>
<body>

<div class="container-fluid py-3">

  <!-- Tombol Aksi di Luar Print -->
  <div class="no-print mb-4 d-flex justify-content-between align-items-center bg-light p-3 border rounded">
    <div class="small">
      <strong>Pratinjau Cetak:</strong> Laporan Monitoring Pemakaian Air (<?= formatPeriode($periodeBulan, $periodeTahun) ?>)
    </div>
    <div class="d-flex gap-2">
      <button onclick="window.print()" class="btn btn-primary btn-sm">
        <i class="bi bi-printer"></i> Cetak Dokumen
      </button>
      <button onclick="window.close()" class="btn btn-secondary btn-sm">
        <i class="bi bi-x-circle"></i> Tutup
      </button>
    </div>
  </div>

  <!-- Kop Surat Resmi -->
  <div class="kop-surat d-flex align-items-center gap-3">
    <div class="kop-logo text-center px-2">
      <img src="<?= BASE_URL ?>/assets/img/logo.jpg" alt="Logo" style="max-height: 80px; max-width: 100%; object-fit: contain;">
    </div>
    <div class="flex-grow-1 text-center pe-4">
      <h2 class="kop-instansi">Pemerintah Kota Langsa</h2>
      <h3 class="kop-perusahaan"><?= e(APP_NAME) ?></h3>
      <p class="kop-alamat">
        Jl. TM Bahrum No. 1, Paya Bujok Seuleumak, Kec. Langsa Baro, Kota Langsa, Aceh 24415<br>
        Telepon: (0641) 21012 | Email: kontak@pdamtirtakeumueneng.co.id | Website: www.pdamtirtakeumueneng.co.id
      </p>
    </div>
  </div>

  <!-- Judul Laporan -->
  <div class="judul-laporan">
    <h4>Laporan Monitoring Pemakaian Air Pelanggan</h4>
    <div class="small">Periode Rekening: <strong><?= formatPeriode($periodeBulan, $periodeTahun) ?></strong></div>
  </div>

  <!-- Ringkasan Singkat -->
  <div class="row g-2 mb-3 small">
    <div class="col-4">
      <strong>Total Pelanggan Terdata:</strong> <?= count($rows) ?> Pelanggan
    </div>
    <div class="col-4 text-center">
      <strong>Total Volume Air:</strong> <?= formatM3($totalPemakaianKini) ?>
    </div>
    <div class="col-4 text-end">
      <strong>Terindikasi Lonjakan (&ge; <?= THRESHOLD_KENAIKAN ?>%):</strong> 
      <span class="<?= $jumlahPeringatan > 0 ? 'text-danger fw-bold' : '' ?>"><?= $jumlahPeringatan ?> Pelanggan</span>
    </div>
  </div>

  <!-- Tabel Data Monitoring -->
  <table class="table table-bordered table-laporan mb-3">
    <thead>
      <tr>
        <th style="width: 35px;">No</th>
        <th style="width: 100px;">No. Pelanggan</th>
        <th>Nama Pelanggan</th>
        <th style="width: 70px;">Golongan</th>
        <th style="width: 95px;">Pemakaian Lalu</th>
        <th style="width: 95px;">Pemakaian Kini</th>
        <th style="width: 80px;">Perubahan</th>
        <th style="width: 110px;">Status Monitoring</th>
      </tr>
    </thead>
    <tbody>
      <?php if (empty($rows)): ?>
        <tr>
          <td colspan="8" class="text-center py-3 text-muted">
            Tidak ada data pencatatan meter pada periode ini.
          </td>
        </tr>
      <?php else: ?>
        <?php foreach ($rows as $index => $r): ?>
          <?php
            $kini    = (float)$r['pemakaian_kini'];
            $lalu    = $r['pemakaian_lalu'] !== null ? (float)$r['pemakaian_lalu'] : null;
            $persen  = ($lalu !== null) ? hitungPersentasePerubahan($kini, $lalu) : null;
            $warning = ($lalu !== null) && isPeringatan($kini, $lalu);
          ?>
          <tr class="<?= $warning ? 'row-warning' : '' ?>">
            <td class="text-center"><?= $index + 1 ?></td>
            <td class="text-center fw-bold"><?= e($r['nomor_pelanggan']) ?></td>
            <td><?= e($r['nama_pelanggan']) ?></td>
            <td class="text-center"><?= e($r['kode_golongan']) ?></td>
            <td class="text-end">
              <?= $lalu !== null ? formatM3($lalu) : '-' ?>
            </td>
            <td class="text-end fw-bold">
              <?= formatM3($kini) ?>
            </td>
            <td class="text-center">
              <?php if ($lalu === null): ?>
                <span class="small">Baru</span>
              <?php elseif ($persen === null): ?>
                -
              <?php elseif ($persen > 0): ?>
                +<?= number_format($persen, 1, ',', '.') ?>%
              <?php elseif ($persen < 0): ?>
                <?= number_format($persen, 1, ',', '.') ?>%
              <?php else: ?>
                0%
              <?php endif; ?>
            </td>
            <td class="text-center">
              <?php if ($warning): ?>
                <span class="badge-peringatan">⚠️ LONJAKAN</span>
              <?php else: ?>
                <span class="text-muted">Normal</span>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      <?php endif; ?>
    </tbody>
    <tfoot>
      <tr style="background:#f9f9f9; font-weight:bold;">
        <td colspan="4" class="text-center">TOTAL REKAPITULASI</td>
        <td class="text-end"><?= formatM3($totalPemakaianLalu) ?></td>
        <td class="text-end"><?= formatM3($totalPemakaianKini) ?></td>
        <td colspan="2" class="text-center">
          <?= $jumlahPeringatan ?> Lonjakan Terdeteksi
        </td>
      </tr>
    </tfoot>
  </table>

  <!-- Disclaimer Simulasi -->
  <div class="p-2 border rounded bg-light mb-4 text-muted small" style="font-size: 8.5pt;">
    <strong>PERHATIAN / DISCLAIMER:</strong> Dokumen ini merupakan keluaran dari Sistem Monitoring PERUMDA Air Minum Tirta Keumueneng Kota Langsa. Seluruh data transaksi, pencatatan meter, dan tarif yang tercantum adalah <strong>DATA SIMULASI</strong> untuk keperluan pengujian dan demonstrasi operasional.
  </div>

  <!-- Area Tanda Tangan -->
  <div class="row tanda-tangan">
    <div class="col-7">
      <p class="mb-1">Catatan Verifikasi:</p>
      <p class="small text-muted mb-0">
        Dicetak pada: <?= formatTanggal(date('Y-m-d'), true) ?> pukul <?= date('H:i') ?> WIB<br>
        Oleh Operator: <?= e($currentUser['nama_lengkap']) ?> (<?= $currentUser['peran'] === 'super_admin' ? 'Super Admin' : ucfirst(e($currentUser['peran'])) ?>)
      </p>
    </div>
    <div class="col-5 text-center">
      <p class="mb-1">Kota Langsa, <?= formatTanggal(date('Y-m-d'), true) ?></p>
      <p class="fw-bold mb-5">Petugas Monitoring / Pemeriksa,</p>
      <br><br>
      <p class="fw-bold text-decoration-underline mb-0"><?= e($currentUser['nama_lengkap']) ?></p>
      <p class="small text-muted">NIP. <?= date('Ymd') ?> 1 001</p>
    </div>
  </div>

</div>

<!-- Auto Print Script -->
<script>
  window.addEventListener('load', function() {
    setTimeout(function() {
      window.print();
    }, 400);
  });
</script>

</body>
</html>
