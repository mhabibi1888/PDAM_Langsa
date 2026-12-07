<?php
/**
 * Modul Tagihan - Pencatatan Pembayaran Tagihan Air
 * Sistem Monitoring PDAM Tirta Keumueneng Kota Langsa
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

requireAdmin();

$pdo  = getDB();
$user = getCurrentUser();
$id   = (int)($_GET['id'] ?? 0);

if (!$id) {
    setFlash('danger', 'ID Tagihan tidak valid.');
    redirect(BASE_URL . '/tagihan/index.php');
}

// Ambil data tagihan
$stmt = $pdo->prepare("
    SELECT t.*, 
           p.nomor_pelanggan, p.nama_pelanggan, p.alamat,
           gt.kode_golongan, gt.nama_golongan
    FROM tagihan t
    JOIN pelanggan p ON t.pelanggan_id = p.id
    LEFT JOIN golongan_tarif gt ON t.golongan_id = gt.id
    WHERE t.id = ?
    LIMIT 1
");
$stmt->execute([$id]);
$tagihan = $stmt->fetch();

if (!$tagihan) {
    setFlash('danger', 'Data tagihan tidak ditemukan.');
    redirect(BASE_URL . '/tagihan/index.php');
}

// Jika sudah lunas, redirect dengan pesan info
if ($tagihan['status'] === 'lunas') {
    setFlash('info', "Tagihan <strong>" . e($tagihan['nomor_tagihan']) . "</strong> sudah berstatus LUNAS.");
    redirect(BASE_URL . '/tagihan/detail.php?id=' . $id);
}

$errors = [];
$tglBayar   = date('Y-m-d');
$jmlBayar   = $tagihan['total_tagihan'];
$keterangan = 'Pembayaran tunai di loket PDAM';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validasi CSRF
    if (!validateCSRF($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Token keamanan CSRF tidak valid. Silakan coba kembali.';
    }

    $tglBayar   = trim($_POST['tanggal_bayar'] ?? date('Y-m-d'));
    $jmlBayar   = (float)str_replace(['Rp', '.', ' '], ['', '', ''], $_POST['jumlah_bayar'] ?? 0);
    $keterangan = trim($_POST['keterangan'] ?? '');

    // Validasi input
    if (empty($tglBayar)) {
        $errors[] = 'Tanggal pembayaran wajib diisi.';
    }

    if ($jmlBayar < (float)$tagihan['total_tagihan']) {
        $errors[] = 'Jumlah pembayaran kurang dari total tagihan (' . formatRupiah($tagihan['total_tagihan']) . ').';
    }

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            // 1. Catat ke tabel pembayaran
            $stmtPay = $pdo->prepare("
                INSERT INTO pembayaran (tagihan_id, tanggal_bayar, jumlah_bayar, keterangan, dicatat_oleh)
                VALUES (?, ?, ?, ?, ?)
            ");
            $stmtPay->execute([
                $id,
                $tglBayar,
                $jmlBayar,
                $keterangan ?: 'Pembayaran tunai di loket PDAM',
                $user['id']
            ]);

            // 2. Update status tagihan menjadi lunas
            $stmtUpd = $pdo->prepare("
                UPDATE tagihan 
                SET status = 'lunas'
                WHERE id = ?
            ");
            $stmtUpd->execute([$id]);

            $pdo->commit();

            // Log aktivitas
            logActivity(
                $pdo,
                'Catat Pembayaran',
                "Menerima pembayaran tagihan {$tagihan['nomor_tagihan']} ({$tagihan['nama_pelanggan']}) sebesar " . formatRupiah($jmlBayar)
            );

            setFlash('success', "Pembayaran tagihan <strong>" . e($tagihan['nomor_tagihan']) . "</strong> berhasil dicatat. Status tagihan dinyatakan <strong>LUNAS</strong>.");
            redirect(BASE_URL . '/tagihan/detail.php?id=' . $id);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = 'Gagal memproses pembayaran: ' . $e->getMessage();
        }
    }
}

$pageTitle   = 'Bayar Tagihan: ' . $tagihan['nomor_tagihan'];
$breadcrumbs = [
    ['label' => 'Tagihan', 'url' => BASE_URL . '/tagihan/index.php'],
    ['label' => $tagihan['nomor_tagihan'], 'url' => BASE_URL . '/tagihan/detail.php?id=' . $tagihan['id']],
    ['label' => 'Bayar']
];

require_once __DIR__ . '/../includes/header.php';
?>

<!-- Page Header -->
<div class="page-header">
  <div>
    <h1 class="page-title">Pencatatan Pembayaran Tagihan</h1>
    <p class="page-subtitle">Terima dan validasi transaksi pembayaran rekening air pelanggan</p>
  </div>
  <div>
    <a href="<?= BASE_URL ?>/tagihan/detail.php?id=<?= $tagihan['id'] ?>" class="btn btn-outline-secondary btn-sm">
      <i class="bi bi-arrow-left"></i> Kembali ke Rincian
    </a>
  </div>
</div>

<!-- Simulation Disclaimer Alert -->
<div class="alert alert-warning mb-4 shadow-sm" role="alert">
  <div class="d-flex align-items-center gap-2">
    <i class="bi bi-exclamation-triangle-fill fs-5 flex-shrink-0"></i>
    <div>
      <strong>PERHATIAN — DATA SIMULASI:</strong>
      Pencatatan pembayaran ini adalah simulasi pembukuan kas sistem PDAM Tirta Keumueneng Kota Langsa.
    </div>
  </div>
</div>

<?php if (!empty($errors)): ?>
  <div class="alert alert-danger shadow-sm mb-4">
    <h6 class="alert-heading fw-bold mb-2"><i class="bi bi-x-circle-fill me-1"></i> Mohon perbaiki kesalahan berikut:</h6>
    <ul class="mb-0 ps-3">
      <?php foreach ($errors as $err): ?>
        <li><?= $err ?></li>
      <?php endforeach; ?>
    </ul>
  </div>
<?php endif; ?>

<div class="row g-4 justify-content-center">
  <!-- Ringkasan Tagihan yang Harus Dibayar -->
  <div class="col-lg-5">
    <div class="card shadow-sm h-100">
      <div class="card-header bg-primary text-white py-3">
        <h2 class="card-title text-white mb-0">
          <i class="bi bi-receipt"></i> Rincian Tagihan
        </h2>
      </div>
      <div class="card-body">
        <div class="text-center py-3 mb-3 bg-light rounded-3 border">
          <span class="text-muted d-block" style="font-size: .8rem;">TOTAL TAGIHAN AIR:</span>
          <span class="fw-bold fs-3 text-primary"><?= formatRupiah($tagihan['total_tagihan']) ?></span>
          <div class="mt-1">
            <span class="badge bg-danger">Status: Belum Lunas</span>
          </div>
        </div>

        <table class="table table-sm table-borderless mb-0" style="font-size: .84rem;">
          <tr>
            <td class="text-muted" style="width: 140px;">No. Tagihan</td>
            <td class="fw-bold font-monospace"><?= e($tagihan['nomor_tagihan']) ?></td>
          </tr>
          <tr>
            <td class="text-muted">Pelanggan</td>
            <td class="fw-bold"><?= e($tagihan['nama_pelanggan']) ?></td>
          </tr>
          <tr>
            <td class="text-muted">No. Pelanggan</td>
            <td class="font-monospace"><?= e($tagihan['nomor_pelanggan']) ?></td>
          </tr>
          <tr>
            <td class="text-muted">Golongan</td>
            <td><span class="badge bg-secondary"><?= e($tagihan['kode_golongan']) ?></span> <?= e($tagihan['nama_golongan']) ?></td>
          </tr>
          <tr>
            <td class="text-muted">Periode</td>
            <td class="fw-semibold"><?= formatPeriode((int)$tagihan['periode_bulan'], (int)$tagihan['periode_tahun']) ?></td>
          </tr>
          <tr>
            <td class="text-muted">Pemakaian</td>
            <td><strong><?= formatM3($tagihan['pemakaian']) ?></strong></td>
          </tr>
          <tr>
            <td class="text-muted">Jatuh Tempo</td>
            <td class="fw-semibold text-danger"><?= formatTanggal($tagihan['tanggal_jatuh_tempo'], true) ?></td>
          </tr>
        </table>
      </div>
    </div>
  </div>

  <!-- Form Pembayaran -->
  <div class="col-lg-7">
    <div class="card shadow-sm h-100">
      <div class="card-header bg-white py-3">
        <h2 class="card-title mb-0">
          <i class="bi bi-cash-coin text-success"></i> Formulir Penerimaan Kas
        </h2>
      </div>
      <form action="" method="POST" id="formBayar">
        <div class="card-body">
          <?= csrfField() ?>

          <div class="mb-3">
            <label for="tanggal_bayar" class="form-label">Tanggal Pembayaran <span class="text-danger">*</span></label>
            <input type="date" 
                   name="tanggal_bayar" 
                   id="tanggal_bayar" 
                   class="form-control" 
                   value="<?= e($tglBayar) ?>" 
                   required>
            <div class="form-text">Tanggal transaksi penerimaan kas di loket/bank.</div>
          </div>

          <div class="mb-3">
            <label for="jumlah_bayar" class="form-label">Jumlah Uang Diterima (Rp) <span class="text-danger">*</span></label>
            <div class="input-group input-group-lg">
              <span class="input-group-text bg-light text-muted">Rp</span>
              <input type="number" 
                     name="jumlah_bayar" 
                     id="jumlah_bayar" 
                     class="form-control fw-bold text-success fs-4" 
                     step="100" 
                     min="<?= (float)$tagihan['total_tagihan'] ?>" 
                     value="<?= (float)$jmlBayar ?>" 
                     required>
            </div>
            <div class="form-text">Minimal harus sama dengan total tagihan (<?= formatRupiah($tagihan['total_tagihan']) ?>).</div>
          </div>

          <!-- Kalkulator Kembalian -->
          <div class="p-3 bg-light rounded-3 mb-3 border">
            <div class="d-flex justify-content-between align-items-center mb-1">
              <span class="text-muted" style="font-size: .83rem;">Total Kewajiban:</span>
              <span class="fw-semibold"><?= formatRupiah($tagihan['total_tagihan']) ?></span>
            </div>
            <div class="d-flex justify-content-between align-items-center mb-1">
              <span class="text-muted" style="font-size: .83rem;">Uang Diterima:</span>
              <span class="fw-semibold" id="displayBayar"><?= formatRupiah($jmlBayar) ?></span>
            </div>
            <hr class="my-2">
            <div class="d-flex justify-content-between align-items-center">
              <span class="fw-bold text-dark">Uang Kembalian:</span>
              <span class="fw-bold text-primary fs-5" id="displayKembalian">Rp 0</span>
            </div>
          </div>

          <div class="mb-3">
            <label for="keterangan" class="form-label">Metode / Catatan Pembayaran</label>
            <input type="text" 
                   name="keterangan" 
                   id="keterangan" 
                   class="form-control" 
                   list="opsiKeterangan" 
                   value="<?= e($keterangan) ?>" 
                   placeholder="Contoh: Tunai di loket / Transfer Bank BSI">
            <datalist id="opsiKeterangan">
              <option value="Pembayaran tunai di loket PDAM">
              <option value="Transfer Bank BSI (Bank Syariah Indonesia)">
              <option value="Transfer Bank Aceh Syariah">
              <option value="Pembayaran melalui Loket Kantor Kas">
              <option value="Pembayaran via Agen Pos / PPOB">
            </datalist>
          </div>

          <div class="mb-0">
            <label class="form-label text-muted">Petugas Penerima</label>
            <input type="text" class="form-control bg-light" value="<?= e($user['nama_lengkap']) ?> (<?= e($user['username']) ?>)" disabled readonly>
          </div>
        </div>

        <div class="card-footer bg-light py-3 d-flex justify-content-between align-items-center">
          <a href="<?= BASE_URL ?>/tagihan/detail.php?id=<?= $tagihan['id'] ?>" class="btn btn-outline-secondary">
            <i class="bi bi-x-lg"></i> Batal
          </a>
          <button type="submit" class="btn btn-success px-4 py-2 fw-semibold" onclick="return confirm('Apakah data pembayaran sudah benar dan uang telah diterima?');">
            <i class="bi bi-check2-circle"></i> Konfirmasi Pembayaran Lunas
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const totalTagihan   = <?= (float)$tagihan['total_tagihan'] ?>;
    const inputBayar     = document.getElementById('jumlah_bayar');
    const displayBayar   = document.getElementById('displayBayar');
    const displayKembali = document.getElementById('displayKembalian');

    function formatRupiahJs(num) {
        return 'Rp ' + Math.round(num).toLocaleString('id-ID');
    }

    function updateKembalian() {
        const bayar = parseFloat(inputBayar.value) || 0;
        displayBayar.textContent = formatRupiahJs(bayar);

        const kembali = bayar - totalTagihan;
        if (kembali >= 0) {
            displayKembali.textContent = formatRupiahJs(kembali);
            displayKembali.className = 'fw-bold text-success fs-5';
        } else {
            displayKembali.textContent = 'Kurang ' + formatRupiahJs(Math.abs(kembali));
            displayKembali.className = 'fw-bold text-danger fs-5';
        }
    }

    inputBayar.addEventListener('input', updateKembalian);
    updateKembalian();
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
