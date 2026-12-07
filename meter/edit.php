<?php
/**
 * Edit / Koreksi Pencatatan Meter Air
 * Sistem Monitoring PDAM Tirta Keumueneng Kota Langsa
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

requireLogin();

$pdo = getDB();
$currentUser = getCurrentUser();

$id = (int)($_GET['id'] ?? ($_POST['id'] ?? 0));
if ($id <= 0) {
    setFlash('danger', 'ID pencatatan meter tidak valid.');
    redirect(BASE_URL . '/meter/index.php');
}

// Ambil data pencatatan meter
$stmt = $pdo->prepare(
    "SELECT pm.*,
            p.nomor_pelanggan, p.nama_pelanggan, p.alamat, p.status AS status_pelanggan,
            g.kode_golongan, g.nama_golongan,
            u.nama_lengkap AS nama_petugas
     FROM pencatatan_meter pm
     JOIN pelanggan p ON p.id = pm.pelanggan_id
     LEFT JOIN golongan_tarif g ON g.id = p.golongan_id
     JOIN users u     ON u.id = pm.petugas_id
     WHERE pm.id = ?"
);
$stmt->execute([$id]);
$record = $stmt->fetch();

if (!$record) {
    setFlash('danger', 'Data pencatatan meter tidak ditemukan.');
    redirect(BASE_URL . '/meter/index.php');
}

// Cek apakah sudah ada tagihan untuk pencatatan meter ini
$stmtTagihan = $pdo->prepare(
    "SELECT id, nomor_tagihan, total_tagihan, status
     FROM tagihan
     WHERE pencatatan_id = ?
     LIMIT 1"
);
$stmtTagihan->execute([$id]);
$tagihan = $stmtTagihan->fetch();

$errors = [];
$tanggalCatat = $record['tanggal_catat'];
$meterLalu    = $record['meter_lalu'];
$meterKini    = $record['meter_kini'];
$catatan      = $record['catatan'] ?? '';

// ─── Proses Update / Koreksi ──────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCSRF($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Token keamanan CSRF tidak valid. Silakan coba kembali.';
    }

    $tanggalCatat = trim($_POST['tanggal_catat'] ?? '');
    $meterLaluRaw = trim($_POST['meter_lalu'] ?? '');
    $meterKiniRaw = trim($_POST['meter_kini'] ?? '');
    $catatan      = trim($_POST['catatan'] ?? '');

    if ($meterLaluRaw !== '') {
        $meterLalu = $meterLaluRaw;
    }
    if ($meterKiniRaw !== '') {
        $meterKini = $meterKiniRaw;
    }

    if (empty($tanggalCatat)) {
        $errors[] = 'Tanggal catat meter wajib diisi.';
    }

    if ($meterLaluRaw === '') {
        $errors[] = 'Angka meter sebelumnya (meter lalu) wajib diisi.';
    } else {
        $meterLaluVal = (float)str_replace(',', '.', $meterLaluRaw);
        if ($meterLaluVal < 0) {
            $errors[] = 'Angka meter lalu tidak boleh kurang dari 0.';
        }
    }

    if ($meterKiniRaw === '') {
        $errors[] = 'Angka meter saat ini (meter kini) wajib diisi.';
    } else {
        $meterKiniVal = (float)str_replace(',', '.', $meterKiniRaw);
        if (!isset($meterLaluVal)) {
            $meterLaluVal = (float)$record['meter_lalu'];
        }

        if ($meterKiniVal < 0) {
            $errors[] = 'Angka meter kini tidak boleh kurang dari 0.';
        } elseif ($meterKiniVal < $meterLaluVal) {
            $errors[] = 'Angka meter kini (' . formatAngkaMeter($meterKiniVal) . ') tidak boleh lebih kecil dari meter lalu (' . formatAngkaMeter($meterLaluVal) . ').';
        }
    }

    if (empty($errors)) {
        $oldPemakaian = (float)$record['pemakaian'];
        $oldMeterLalu = (float)$record['meter_lalu'];
        $oldMeterKini = (float)$record['meter_kini'];
        $newMeterLalu = $meterLaluVal;
        $newMeterKini = $meterKiniVal;
        $newPemakaian = round($newMeterKini - $newMeterLalu, 2);

        $stmtUpdate = $pdo->prepare(
            "UPDATE pencatatan_meter
             SET tanggal_catat = ?,
                 meter_lalu = ?,
                 meter_kini = ?,
                 pemakaian = ?,
                 catatan = ?,
                 status_koreksi = 1
             WHERE id = ?"
        );
        $stmtUpdate->execute([
            $tanggalCatat,
            $newMeterLalu,
            $newMeterKini,
            $newPemakaian,
            $catatan ?: null,
            $id
        ]);

        // Catat log aktivitas dengan perbandingan pemakaian lama vs baru
        $keteranganLog = sprintf(
            "Koreksi pencatatan meter %s (%s - %s): meter lalu %.2f -> %.2f, meter kini %.2f -> %.2f, pemakaian %.2f m³ -> %.2f m³",
            $record['nomor_pencatatan'],
            $record['nomor_pelanggan'],
            $record['nama_pelanggan'],
            $oldMeterLalu,
            $newMeterLalu,
            $oldMeterKini,
            $newMeterKini,
            $oldPemakaian,
            $newPemakaian
        );
        logActivity($pdo, 'Koreksi Pencatatan Meter', $keteranganLog);

        setFlash('success', "Data pencatatan meter {$record['nomor_pencatatan']} berhasil dikoreksi (Pemakaian: " . formatM3($newPemakaian) . ").");
        redirect(BASE_URL . '/meter/detail.php?id=' . $id);
    }
}

$pageTitle   = 'Koreksi Pencatatan Meter';
$breadcrumbs = [
    ['label' => 'Operasional', 'url' => '#'],
    ['label' => 'Pencatatan Meter', 'url' => BASE_URL . '/meter/index.php'],
    ['label' => $record['nomor_pencatatan'], 'url' => BASE_URL . '/meter/detail.php?id=' . $id],
    ['label' => 'Koreksi Data', 'url' => '#']
];

require_once __DIR__ . '/../includes/header.php';
?>

<!-- Page Header -->
<div class="page-header">
  <div>
    <h1 class="page-title"><i class="bi bi-pencil-square me-2 text-warning"></i>Koreksi Pencatatan Meter</h1>
    <p class="page-subtitle">Ubah dan koreksi angka meter kini atau tanggal pencatatan</p>
  </div>
  <div class="d-flex gap-2">
    <a href="<?= BASE_URL ?>/meter/detail.php?id=<?= $id ?>" class="btn btn-outline-secondary">
      <i class="bi bi-arrow-left me-1"></i>Batal &amp; Kembali
    </a>
  </div>
</div>

<!-- Warning jika Tagihan Sudah Ada -->
<?php if ($tagihan): ?>
  <div class="alert alert-warning border border-warning shadow-sm mb-4" role="alert">
    <div class="d-flex">
      <i class="bi bi-exclamation-triangle-fill fs-4 me-3 text-warning"></i>
      <div>
        <h6 class="alert-heading fw-bold mb-1">Perhatian: Tagihan Telah Terbit untuk Pencatatan Ini!</h6>
        <p class="mb-1 small">
          Pencatatan meter ini sudah terhubung dengan tagihan 
          <strong><a href="<?= BASE_URL ?>/tagihan/detail.php?id=<?= $tagihan['id'] ?>" class="alert-link text-decoration-underline"><?= e($tagihan['nomor_tagihan']) ?></a></strong>
          (Total: <strong><?= formatRupiah($tagihan['total_tagihan']) ?></strong>, Status: <?= badgeStatus($tagihan['status']) ?>).
        </p>
        <p class="mb-0 small text-danger fw-medium">
          Mengubah angka meter di sini akan memperbarui pemakaian meter dan memberi tanda <em>Dikoreksi</em>, namun tidak otomatis mengubah nominal tagihan yang sudah dicetak/terbit.
        </p>
      </div>
    </div>
  </div>
<?php endif; ?>

<?php if (!empty($errors)): ?>
  <div class="alert alert-danger alert-dismissible fade show mb-4" role="alert">
    <div class="d-flex align-items-center mb-1">
      <i class="bi bi-exclamation-octagon-fill fs-5 me-2"></i>
      <strong>Gagal Menyimpan Koreksi:</strong>
    </div>
    <ul class="mb-0 ps-3">
      <?php foreach ($errors as $err): ?>
        <li><?= e($err) ?></li>
      <?php endforeach; ?>
    </ul>
    <button type="button" class="btn-close btn-close-sm" data-bs-dismiss="alert"></button>
  </div>
<?php endif; ?>

<div class="row g-4">
  <!-- Kolom Formulir Edit -->
  <div class="col-lg-8">
    <div class="card shadow-sm border-0">
      <div class="card-header bg-white border-bottom py-3">
        <h5 class="card-title mb-0 text-dark fw-bold">
          <i class="bi bi-sliders me-2 text-primary"></i>Formulir Koreksi Data Meter
        </h5>
      </div>
      <div class="card-body p-4">
        <form method="POST" action="<?= BASE_URL ?>/meter/edit.php?id=<?= $id ?>" id="formEditMeter">
          <?= csrfField() ?>
          <input type="hidden" name="id" value="<?= $id ?>">

          <!-- Baris Nomor Dokumen & Status -->
          <div class="row g-3 mb-3">
            <div class="col-md-6">
              <label class="form-label text-muted small mb-1">Nomor Pencatatan</label>
              <input type="text" class="form-control bg-light font-monospace fw-bold" value="<?= e($record['nomor_pencatatan']) ?>" readonly>
            </div>
            <div class="col-md-6">
              <label class="form-label text-muted small mb-1">Status Koreksi Saat Ini</label>
              <div>
                <?php if ((int)$record['status_koreksi'] === 1): ?>
                  <span class="badge bg-info text-dark p-2"><i class="bi bi-check-circle me-1"></i>Sudah Pernah Dikoreksi</span>
                <?php else: ?>
                  <span class="badge bg-secondary p-2"><i class="bi bi-file-earmark me-1"></i>Data Asli (Belum Dikoreksi)</span>
                <?php endif; ?>
              </div>
            </div>
          </div>

          <!-- Informasi Pelanggan (Readonly) -->
          <div class="p-3 mb-3 rounded-3 border bg-light">
            <div class="row g-2">
              <div class="col-md-6">
                <span class="text-muted small d-block">Pelanggan:</span>
                <span class="fw-bold text-dark"><?= e($record['nama_pelanggan']) ?></span>
                <span class="badge bg-light text-secondary border font-monospace ms-1"><?= e($record['nomor_pelanggan']) ?></span>
              </div>
              <div class="col-md-6">
                <span class="text-muted small d-block">Golongan Tarif:</span>
                <span class="fw-medium text-dark"><?= e($record['kode_golongan'] ?? '-') ?> &mdash; <?= e($record['nama_golongan'] ?? '-') ?></span>
              </div>
              <div class="col-12 mt-2">
                <span class="text-muted small d-block">Alamat:</span>
                <span class="small text-secondary"><?= e($record['alamat']) ?></span>
              </div>
            </div>
          </div>

          <!-- Periode (Readonly) & Petugas -->
          <div class="row g-3 mb-3">
            <div class="col-md-6">
              <label class="form-label text-muted small mb-1">Periode Pemakaian</label>
              <input type="text" class="form-control bg-light fw-semibold"
                     value="<?= formatPeriode((int)$record['periode_bulan'], (int)$record['periode_tahun']) ?>" readonly>
              <div class="form-text text-muted">Periode tidak dapat diubah pada mode koreksi.</div>
            </div>
            <div class="col-md-6">
              <label class="form-label text-muted small mb-1">Petugas Pencatat Asli</label>
              <input type="text" class="form-control bg-light" value="<?= e($record['nama_petugas']) ?>" readonly>
            </div>
          </div>

          <!-- Tanggal Catat (Editable) -->
          <div class="mb-3">
            <label for="tanggal_catat" class="form-label fw-semibold">
              Tanggal Catat Meter <span class="text-danger">*</span>
            </label>
            <input type="date" name="tanggal_catat" id="tanggal_catat" class="form-control"
                   value="<?= e($tanggalCatat) ?>" required>
          </div>

          <hr class="my-4">

          <!-- Meter Lalu & Meter Kini (Keduanya Editable) -->
          <div class="row g-3 mb-3">
            <div class="col-md-6">
              <label for="meter_lalu" class="form-label fw-semibold text-secondary">
                <i class="bi bi-clock-history me-1"></i>Meter Sebelumnya (m³) <span class="text-danger">*</span>
              </label>
              <div class="input-group">
                <input type="number" step="0.01" min="0" name="meter_lalu" id="meter_lalu" class="form-control font-monospace fw-bold"
                       value="<?= htmlspecialchars((string)number_format((float)$meterLalu, 2, '.', '')) ?>" required>
                <span class="input-group-text">m³</span>
              </div>
              <div class="form-text text-muted small">Angka meter awal periode ini (dapat diketik/dikoreksi manual).</div>
            </div>

            <div class="col-md-6">
              <label for="meter_kini" class="form-label fw-semibold text-primary">
                <i class="bi bi-speedometer2 me-1"></i>Koreksi Meter Kini (m³) <span class="text-danger">*</span>
              </label>
              <div class="input-group">
                <input type="number" step="0.01" min="0" name="meter_kini" id="meter_kini"
                       class="form-control font-monospace fw-bold border-primary"
                       value="<?= htmlspecialchars((string)number_format((float)$meterKini, 2, '.', '')) ?>" required>
                <span class="input-group-text bg-primary text-white">m³</span>
              </div>
              <div id="meter_warning" class="form-text mt-1"></div>
            </div>
          </div>

          <!-- Perbandingan Pemakaian Lama vs Baru -->
          <div class="p-3 mb-4 rounded-3 border bg-light">
            <div class="row align-items-center">
              <div class="col-sm-5 border-end">
                <span class="text-muted small text-uppercase fw-semibold d-block">Pemakaian Sebelum Koreksi:</span>
                <span class="fs-5 font-monospace text-secondary fw-semibold">
                  <?= formatM3($record['pemakaian']) ?>
                </span>
              </div>
              <div class="col-sm-7 ps-sm-4 mt-2 mt-sm-0">
                <span class="text-muted small text-uppercase fw-semibold d-block">Pemakaian Hasil Koreksi:</span>
                <div class="d-flex align-items-center justify-content-between">
                  <span class="fs-4 fw-bold font-monospace text-primary" id="pemakaian_display">
                    <?= formatM3($record['pemakaian']) ?>
                  </span>
                  <span id="badgePerubahan" class="badge bg-secondary">Tidak Berubah</span>
                </div>
              </div>
            </div>
          </div>

          <!-- Catatan / Alasan Koreksi -->
          <div class="mb-4">
            <label for="catatan" class="form-label fw-semibold">
              Catatan / Alasan Koreksi
            </label>
            <textarea name="catatan" id="catatan" class="form-control" rows="3"
                      placeholder="Tuliskan alasan koreksi (contoh: Salah input angka desimal oleh petugas lapangan, meteran telah dikalibrasi ulang, dll)."><?= e($catatan) ?></textarea>
          </div>

          <!-- Tombol Aksi -->
          <div class="d-flex justify-content-end gap-2">
            <a href="<?= BASE_URL ?>/meter/detail.php?id=<?= $id ?>" class="btn btn-secondary">
              <i class="bi bi-x-circle me-1"></i>Batal
            </a>
            <button type="submit" id="btnSimpan" class="btn btn-warning px-4 text-dark fw-semibold">
              <i class="bi bi-check2-square me-1"></i>Simpan Perubahan &amp; Tandai Koreksi
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>

  <!-- Kolom Informasi & Bantuan -->
  <div class="col-lg-4">
    <div class="card shadow-sm border-0 mb-4">
      <div class="card-header bg-white border-bottom py-3">
        <h6 class="card-title mb-0 fw-bold text-dark">
          <i class="bi bi-clock-history me-2 text-primary"></i>Riwayat Data Ini
        </h6>
      </div>
      <div class="card-body small">
        <ul class="list-unstyled mb-0">
          <li class="mb-2 pb-2 border-bottom">
            <span class="text-muted d-block">Waktu Pertama Dicatat:</span>
            <span class="fw-semibold text-dark"><?= formatTanggal($record['created_at'], true) ?></span>
          </li>
          <li class="mb-2 pb-2 border-bottom">
            <span class="text-muted d-block">Terakhir Diperbarui:</span>
            <span class="fw-semibold text-dark"><?= formatTanggal($record['updated_at'], true) ?></span>
          </li>
          <li>
            <span class="text-muted d-block">Petugas Yang Melakukan Koreksi:</span>
            <span class="fw-semibold text-dark"><?= e($currentUser['nama_lengkap']) ?> (<?= badgePeran($currentUser['peran']) ?>)</span>
          </li>
        </ul>
      </div>
    </div>

    <div class="card shadow-sm border-0">
      <div class="card-header bg-white border-bottom py-3">
        <h6 class="card-title mb-0 fw-bold text-dark">
          <i class="bi bi-shield-check me-2 text-success"></i>Kebijakan Koreksi Data
        </h6>
      </div>
      <div class="card-body small text-muted">
        <p class="mb-2">
          Setiap perubahan pada angka meter akan secara otomatis menandai record ini sebagai <strong>"Dikoreksi"</strong> dan tercatat pada riwayat aktivitas sistem.
        </p>
        <p class="mb-0">
          Jika tagihan sudah dilunasi oleh pelanggan dan dilakukan koreksi yang mengubah pemakaian, hubungi bagian administrasi keuangan untuk penyesuaian saldo atau restitusi.
        </p>
      </div>
    </div>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const meterLaluInput   = document.getElementById('meter_lalu');
    const meterKiniInput   = document.getElementById('meter_kini');
    const pemakaianDisp    = document.getElementById('pemakaian_display');
    const warningEl        = document.getElementById('meter_warning');
    const badgePerubahan   = document.getElementById('badgePerubahan');
    const form             = document.getElementById('formEditMeter');

    const originalPemakaian = <?= (float)$record['pemakaian'] ?>;

    function hitung() {
        const lalu = parseFloat(meterLaluInput.value) || 0;
        const kini = parseFloat(meterKiniInput.value) || 0;
        const diff = (kini - lalu);

        pemakaianDisp.textContent = diff.toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' m³';

        if (diff < 0) {
            pemakaianDisp.className = 'fs-4 fw-bold font-monospace text-danger';
            warningEl.innerHTML = '<span class="text-danger fw-semibold"><i class="bi bi-x-circle me-1"></i>Meter kini tidak boleh lebih kecil dari meter lalu!</span>';
            badgePerubahan.innerHTML = '<span class="badge bg-danger">Tidak Valid</span>';
        } else if (diff !== originalPemakaian) {
            pemakaianDisp.className = 'fs-4 fw-bold font-monospace text-primary';
            const delta = diff - originalPemakaian;
            const deltaSign = delta > 0 ? '+' : '';
            badgePerubahan.innerHTML = '<span class="badge bg-warning text-dark"><i class="bi bi-arrow-left-right me-1"></i>Berubah: ' + deltaSign + delta.toFixed(2) + ' m³</span>';
            if (diff > 100) {
                warningEl.innerHTML = '<span class="text-warning-emphasis fw-semibold"><i class="bi bi-exclamation-triangle-fill me-1 text-warning"></i>Pemakaian sangat tinggi (&gt; 100 m³).</span>';
            } else if (diff > 50) {
                warningEl.innerHTML = '<span class="text-warning-emphasis"><i class="bi bi-exclamation-triangle me-1"></i>Pemakaian di atas ambang normal (&gt; 50 m³).</span>';
            } else {
                warningEl.textContent = '';
            }
        } else {
            pemakaianDisp.className = 'fs-4 fw-bold font-monospace text-dark';
            badgePerubahan.innerHTML = '<span class="badge bg-secondary">Tidak Berubah</span>';
            warningEl.textContent = '';
        }
    }

    meterLaluInput.addEventListener('input', hitung);
    meterKiniInput.addEventListener('input', hitung);
    hitung();

    form.addEventListener('submit', function(e) {
        const lalu = parseFloat(meterLaluInput.value) || 0;
        const kini = parseFloat(meterKiniInput.value) || 0;
        if (kini < lalu) {
            e.preventDefault();
            alert('Meter kini (' + kini.toFixed(2) + ' m³) tidak boleh lebih kecil dari meter lalu (' + lalu.toFixed(2) + ' m³)!');
            meterKiniInput.focus();
            return false;
        }
        return confirm('Konfirmasi Koreksi: Apakah Anda yakin ingin memperbarui data pencatatan meter ini? Perubahan akan dicatat di log aktivitas.');
    });
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
