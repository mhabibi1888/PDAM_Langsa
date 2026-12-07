<?php
/**
 * Modul Tagihan - Cetak Struk / Faktur Tagihan Air (Print View)
 * Sistem Monitoring PDAM Tirta Keumueneng Kota Langsa
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

requireLogin();

$pdo = getDB();
$id  = (int)($_GET['id'] ?? 0);

if (!$id) {
    die('ID Tagihan tidak valid.');
}

// Ambil data tagihan lengkap
$sql = "
    SELECT t.*,
           p.nomor_pelanggan, p.nama_pelanggan, p.alamat, p.no_telepon,
           pm.nomor_pencatatan, pm.meter_lalu, pm.meter_kini, pm.tanggal_catat,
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
    die('Data tagihan tidak ditemukan.');
}

// Ambil riwayat pembayaran jika ada
$stmtPay = $pdo->prepare("
    SELECT pb.*, u.nama_lengkap AS nama_petugas
    FROM pembayaran pb
    LEFT JOIN users u ON pb.dicatat_oleh = u.id
    WHERE pb.tagihan_id = ?
    ORDER BY pb.id DESC
    LIMIT 1
");
$stmtPay->execute([$id]);
$pembayaran = $stmtPay->fetch();

// Parse tarif snapshot historis
$snapshot = json_decode($tagihan['tarif_snapshot'] ?? '', true) ?: [];

$t1 = (float)($snapshot['tarif_blok_1'] ?? $tagihan['master_tarif_1'] ?? 0);
$b1 = (int)($snapshot['batas_blok_1'] ?? $tagihan['master_batas_1'] ?? 10);
$t2 = (float)($snapshot['tarif_blok_2'] ?? $tagihan['master_tarif_2'] ?? 0);
$b2 = (int)($snapshot['batas_blok_2'] ?? $tagihan['master_batas_2'] ?? 20);
$t3 = (float)($snapshot['tarif_blok_3'] ?? $tagihan['master_tarif_3'] ?? 0);

$namaGolongan = $snapshot['nama_golongan'] ?? $tagihan['nama_golongan_master'] ?? 'Standar';
$kodeGolongan = $snapshot['kode_golongan'] ?? $tagihan['kode_golongan'] ?? '-';

// Rincian volume blok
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

$currentUser = getCurrentUser();
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Struk Tagihan Air — <?= e($tagihan['nomor_tagihan']) ?></title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
  <style>
    body {
      font-family: Arial, Helvetica, sans-serif;
      font-size: 13px;
      color: #111;
      background-color: #f8fafc;
      margin: 0;
      padding: 20px 0;
    }
    .invoice-card {
      max-width: 800px;
      margin: 0 auto;
      background: #fff;
      padding: 30px;
      border: 1px solid #e2e8f0;
      border-radius: 8px;
      box-shadow: 0 4px 6px -1px rgba(0,0,0,0.07);
    }
    .header-logo {
      font-size: 32px;
      color: #1e40af;
    }
    .table-sm th, .table-sm td {
      padding: 6px 8px;
    }
    .stamp-lunas {
      border: 2px dashed #16a34a;
      color: #16a34a;
      padding: 8px 16px;
      font-weight: 800;
      font-size: 18px;
      letter-spacing: 2px;
      display: inline-block;
      text-transform: uppercase;
      border-radius: 6px;
      transform: rotate(-3deg);
    }
    .stamp-belum-lunas {
      border: 2px dashed #dc2626;
      color: #dc2626;
      padding: 8px 16px;
      font-weight: 800;
      font-size: 18px;
      letter-spacing: 2px;
      display: inline-block;
      text-transform: uppercase;
      border-radius: 6px;
      transform: rotate(-3deg);
    }
    @media print {
      body {
        background: #fff;
        padding: 0;
      }
      .invoice-card {
        border: none !important;
        box-shadow: none !important;
        padding: 0 !important;
        max-width: 100% !important;
      }
      .no-print {
        display: none !important;
      }
    }
  </style>
</head>
<body>

<!-- Floating Action Bar (Hidden on Print) -->
<div class="container mb-3 no-print" style="max-width: 800px;">
  <div class="d-flex justify-content-between align-items-center bg-white p-2 px-3 rounded shadow-sm border">
    <div class="d-flex align-items-center gap-2">
      <a href="<?= BASE_URL ?>/tagihan/detail.php?id=<?= $tagihan['id'] ?>" class="btn btn-sm btn-outline-secondary">
        <i class="bi bi-arrow-left"></i> Kembali ke Sistem
      </a>
      <span class="text-muted small">| Dokumen siap dicetak</span>
    </div>
    <div class="d-flex gap-2">
      <button onclick="window.print()" class="btn btn-sm btn-primary">
        <i class="bi bi-printer-fill"></i> Cetak Dokumen (Ctrl+P)
      </button>
    </div>
  </div>
</div>

<div class="invoice-card">
  <!-- Header Instansi -->
  <div class="row align-items-center pb-3 border-bottom border-dark border-2 mb-3">
    <div class="col-2 text-center">
      <img src="<?= BASE_URL ?>/assets/img/logo.jpg" alt="Logo" style="max-height: 70px; max-width: 100%; object-fit: contain;">
    </div>
    <div class="col-10">
      <h5 class="fw-bold mb-0 text-uppercase" style="letter-spacing: .5px;">PERUMDA AIR MINUM TIRTA KEUMUENENG KOTA LANGSA</h5>
      <div class="text-secondary small">Perumda Air Minum Tirta Keumueneng Kota Langsa</div>
      <div class="text-muted small">Jl. Jenderal Ahmad Yani No. 1, Gampong Jawa, Kota Langsa, Aceh 24416 &bull; Telp: (0641) 21xxx</div>
    </div>
  </div>

  <!-- Judul Dokumen -->
  <div class="text-center my-3">
    <h6 class="fw-bold mb-1 text-uppercase text-decoration-underline" style="letter-spacing: 1px;">
      STRUK BUKTI PEMBAYARAN & RINCIAN TAGIHAN AIR
    </h6>
    <span class="badge bg-light text-dark border font-monospace px-2 py-1">
      NO. TAGIHAN: <?= e($tagihan['nomor_tagihan']) ?>
    </span>
  </div>

  <!-- Grid Informasi Pelanggan & Tagihan -->
  <div class="row g-2 mb-3">
    <div class="col-6">
      <table class="table table-sm table-borderless mb-0">
        <tr>
          <td class="text-muted" style="width: 120px;">No. Pelanggan</td>
          <td class="fw-bold font-monospace"><?= e($tagihan['nomor_pelanggan']) ?></td>
        </tr>
        <tr>
          <td class="text-muted">Nama Pelanggan</td>
          <td class="fw-bold text-uppercase"><?= e($tagihan['nama_pelanggan']) ?></td>
        </tr>
        <tr>
          <td class="text-muted">Alamat</td>
          <td><?= e($tagihan['alamat'] ?: '-') ?></td>
        </tr>
        <tr>
          <td class="text-muted">Golongan Tarif</td>
          <td><strong><?= e($kodeGolongan) ?></strong> — <?= e($namaGolongan) ?></td>
        </tr>
      </table>
    </div>

    <div class="col-6">
      <table class="table table-sm table-borderless mb-0">
        <tr>
          <td class="text-muted" style="width: 130px;">Periode Rekening</td>
          <td class="fw-bold"><?= formatPeriode((int)$tagihan['periode_bulan'], (int)$tagihan['periode_tahun']) ?></td>
        </tr>
        <tr>
          <td class="text-muted">Tanggal Tagihan</td>
          <td><?= formatTanggal($tagihan['tanggal_tagihan'], true) ?></td>
        </tr>
        <tr>
          <td class="text-muted">Jatuh Tempo</td>
          <td class="fw-bold text-danger"><?= formatTanggal($tagihan['tanggal_jatuh_tempo'], true) ?></td>
        </tr>
        <tr>
          <td class="text-muted">Status Tagihan</td>
          <td>
            <strong><?= $tagihan['status'] === 'lunas' ? 'LUNAS' : 'BELUM LUNAS' ?></strong>
          </td>
        </tr>
      </table>
    </div>
  </div>

  <!-- Info Catatan Meter -->
  <div class="border rounded p-2 mb-3 bg-light">
    <div class="row text-center">
      <div class="col-4 border-end">
        <span class="text-muted small d-block">Meter Lalu:</span>
        <strong class="fs-6"><?= formatAngkaMeter($tagihan['meter_lalu']) ?> m³</strong>
      </div>
      <div class="col-4 border-end">
        <span class="text-muted small d-block">Meter Kini:</span>
        <strong class="fs-6"><?= formatAngkaMeter($tagihan['meter_kini']) ?> m³</strong>
      </div>
      <div class="col-4">
        <span class="text-muted small d-block">Pemakaian Air:</span>
        <strong class="fs-6 text-primary"><?= formatM3($tagihan['pemakaian']) ?></strong>
      </div>
    </div>
  </div>

  <!-- Tabel Rincian Biaya -->
  <table class="table table-bordered table-sm mb-3">
    <thead class="table-light text-center">
      <tr>
        <th>Rincian Blok / Komponen Biaya</th>
        <th style="width: 120px;">Volume (m³)</th>
        <th style="width: 130px;">Tarif (Rp)</th>
        <th style="width: 150px;">Subtotal (Rp)</th>
      </tr>
    </thead>
    <tbody>
      <tr>
        <td>Blok 1 (0 s/d <?= $b1 ?> m³)</td>
        <td class="text-center"><?= formatM3($blok1Vol) ?></td>
        <td class="text-end"><?= formatRupiah($t1) ?></td>
        <td class="text-end"><?= formatRupiah($blok1Sub) ?></td>
      </tr>
      <tr>
        <td>Blok 2 (&gt; <?= $b1 ?> s/d <?= $b2 ?> m³)</td>
        <td class="text-center"><?= formatM3($blok2Vol) ?></td>
        <td class="text-end"><?= formatRupiah($t2) ?></td>
        <td class="text-end"><?= formatRupiah($blok2Sub) ?></td>
      </tr>
      <tr>
        <td>Blok 3 (&gt; <?= $b2 ?> m³)</td>
        <td class="text-center"><?= formatM3($blok3Vol) ?></td>
        <td class="text-end"><?= formatRupiah($t3) ?></td>
        <td class="text-end"><?= formatRupiah($blok3Sub) ?></td>
      </tr>
      <tr class="table-light">
        <td colspan="3" class="fw-semibold">Subtotal Biaya Pemakaian Air</td>
        <td class="text-end fw-semibold"><?= formatRupiah($tagihan['biaya_pemakaian']) ?></td>
      </tr>
      <tr>
        <td colspan="3">Biaya Administrasi Tetap</td>
        <td class="text-end"><?= formatRupiah($tagihan['biaya_admin']) ?></td>
      </tr>
      <tr>
        <td colspan="3">Biaya Beban / Pemeliharaan Meter Tetap</td>
        <td class="text-end"><?= formatRupiah($tagihan['biaya_beban']) ?></td>
      </tr>
    </tbody>
    <tfoot>
      <tr class="table-light fs-6">
        <th colspan="3" class="text-end">TOTAL TAGIHAN:</th>
        <th class="text-end fw-bold"><?= formatRupiah($tagihan['total_tagihan']) ?></th>
      </tr>
    </tfoot>
  </table>

  <!-- Box Status Pembayaran / Cap -->
  <div class="row align-items-center mb-3 p-2 border rounded">
    <div class="col-8">
      <?php if ($tagihan['status'] === 'lunas' && $pembayaran): ?>
        <div class="small">
          <div><i class="bi bi-check-circle-fill text-success"></i> <strong>PEMBAYARAN DITERIMA:</strong> <?= formatRupiah($pembayaran['jumlah_bayar']) ?></div>
          <div>Tanggal Bayar: <?= formatTanggal($pembayaran['tanggal_bayar'], true) ?></div>
          <div>Metode / Catatan: <?= e($pembayaran['keterangan'] ?: 'Tunai di loket') ?></div>
          <div>Kasir / Penerima: <?= e($pembayaran['nama_petugas'] ?: '-') ?></div>
        </div>
      <?php else: ?>
        <div class="small text-danger">
          <div><i class="bi bi-exclamation-triangle-fill"></i> <strong>STATUS: BELUM DIBAYAR</strong></div>
          <div>Harap lakukan pembayaran sebelum tanggal: <strong><?= formatTanggal($tagihan['tanggal_jatuh_tempo'], true) ?></strong></div>
          <div>Pembayaran dapat dilakukan di Loket Kantor PERUMDA Air Minum Tirta Keumueneng.</div>
        </div>
      <?php endif; ?>
    </div>
    <div class="col-4 text-center">
      <?php if ($tagihan['status'] === 'lunas'): ?>
        <div class="stamp-lunas">LUNAS</div>
      <?php else: ?>
        <div class="stamp-belum-lunas">BELUM LUNAS</div>
      <?php endif; ?>
    </div>
  </div>

  <!-- Catatan Simulasi & Footer Legal -->
  <div class="border rounded p-2 mb-3 bg-light small" style="font-size: 11px; line-height: 1.4;">
    <strong>CATATAN:</strong> Dokumen ini diterbitkan oleh <em>Sistem Monitoring PERUMDA Air Minum Tirta Keumueneng Kota Langsa</em>. 
    Seluruh data pelanggan, pemakaian air, dan rincian tarif pada lembar ini adalah <strong>DATA SIMULASI</strong> untuk keperluan demonstrasi dan pengujian sistem.
  </div>

  <!-- Tanda Tangan -->
  <div class="row text-center mt-4 pt-2">
    <div class="col-6">
      <div class="small text-muted mb-5">Pelanggan,</div>
      <div class="fw-bold">( <?= e($tagihan['nama_pelanggan']) ?> )</div>
    </div>
    <div class="col-6">
      <div class="small text-muted mb-5">Kota Langsa, <?= date('d M Y') ?><br>Petugas PERUMDA Air Minum Tirta Keumueneng,</div>
      <div class="fw-bold">( <?= e($pembayaran['nama_petugas'] ?? $currentUser['nama_lengkap'] ?? 'Petugas PDAM') ?> )</div>
    </div>
  </div>
</div>

<script>
window.addEventListener('load', function () {
    setTimeout(function () {
        window.print();
    }, 400);
});
</script>

</body>
</html>
