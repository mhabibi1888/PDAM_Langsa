<?php
/**
 * Modul Golongan & Tarif - Edit Golongan
 * Sistem Monitoring PDAM Tirta Keumueneng Kota Langsa
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

requireAdmin();

$pdo = getDB();
$id  = (int)($_GET['id'] ?? 0);

if (!$id) {
    setFlash('danger', 'ID Golongan tarif tidak valid.');
    redirect(BASE_URL . '/golongan/index.php');
}

// Ambil data golongan saat ini
$stmt = $pdo->prepare("SELECT * FROM golongan_tarif WHERE id = ? LIMIT 1");
$stmt->execute([$id]);
$golongan = $stmt->fetch();

if (!$golongan) {
    setFlash('danger', 'Golongan tarif tidak ditemukan.');
    redirect(BASE_URL . '/golongan/index.php');
}

// Cek jumlah relasi pelanggan dan tagihan
$stmtRel = $pdo->prepare("
    SELECT 
        (SELECT COUNT(*) FROM pelanggan WHERE golongan_id = ?) AS jumlah_pelanggan,
        (SELECT COUNT(*) FROM tagihan WHERE golongan_id = ?) AS jumlah_tagihan
");
$stmtRel->execute([$id, $id]);
$relasi = $stmtRel->fetch();

$errors   = [];
$formData = $golongan;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validasi CSRF
    if (!validateCSRF($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Token keamanan CSRF tidak valid. Silakan muat ulang halaman.';
    }

    $formData['kode_golongan'] = strtoupper(trim($_POST['kode_golongan'] ?? ''));
    $formData['nama_golongan'] = trim($_POST['nama_golongan'] ?? '');
    $formData['tarif_blok_1']  = trim($_POST['tarif_blok_1'] ?? '0');
    $formData['batas_blok_1']  = trim($_POST['batas_blok_1'] ?? '10');
    $formData['tarif_blok_2']  = trim($_POST['tarif_blok_2'] ?? '0');
    $formData['batas_blok_2']  = trim($_POST['batas_blok_2'] ?? '20');
    $formData['tarif_blok_3']  = trim($_POST['tarif_blok_3'] ?? '0');
    $formData['biaya_admin']   = trim($_POST['biaya_admin'] ?? '0');
    $formData['biaya_beban']   = trim($_POST['biaya_beban'] ?? '0');
    $formData['status']        = in_array($_POST['status'] ?? '', ['aktif', 'nonaktif']) ? $_POST['status'] : 'aktif';
    $formData['keterangan']    = trim($_POST['keterangan'] ?? '');

    // Validasi input
    if (empty($formData['kode_golongan'])) {
        $errors[] = 'Kode Golongan wajib diisi.';
    } elseif (strlen($formData['kode_golongan']) > 10) {
        $errors[] = 'Kode Golongan maksimal 10 karakter.';
    }

    if (empty($formData['nama_golongan'])) {
        $errors[] = 'Nama Golongan wajib diisi.';
    }

    // Validasi angka
    if (!is_numeric($formData['tarif_blok_1']) || (float)$formData['tarif_blok_1'] < 0) {
        $errors[] = 'Tarif Blok 1 harus berupa angka non-negatif.';
    }
    if (!is_numeric($formData['batas_blok_1']) || (int)$formData['batas_blok_1'] <= 0) {
        $errors[] = 'Batas Blok 1 harus berupa angka lebih besar dari 0.';
    }
    if (!is_numeric($formData['tarif_blok_2']) || (float)$formData['tarif_blok_2'] < 0) {
        $errors[] = 'Tarif Blok 2 harus berupa angka non-negatif.';
    }
    if (!is_numeric($formData['batas_blok_2']) || (int)$formData['batas_blok_2'] <= (int)$formData['batas_blok_1']) {
        $errors[] = 'Batas Blok 2 harus lebih besar dari Batas Blok 1.';
    }
    if (!is_numeric($formData['tarif_blok_3']) || (float)$formData['tarif_blok_3'] < 0) {
        $errors[] = 'Tarif Blok 3 harus berupa angka non-negatif.';
    }
    if (!is_numeric($formData['biaya_admin']) || (float)$formData['biaya_admin'] < 0) {
        $errors[] = 'Biaya Administrasi harus berupa angka non-negatif.';
    }
    if (!is_numeric($formData['biaya_beban']) || (float)$formData['biaya_beban'] < 0) {
        $errors[] = 'Biaya Beban harus berupa angka non-negatif.';
    }

    // Cek duplikasi kode_golongan pada record lain
    if (empty($errors)) {
        $stmtCek = $pdo->prepare("SELECT id FROM golongan_tarif WHERE kode_golongan = ? AND id != ? LIMIT 1");
        $stmtCek->execute([$formData['kode_golongan'], $id]);
        if ($stmtCek->fetch()) {
            $errors[] = "Kode Golongan <strong>" . e($formData['kode_golongan']) . "</strong> sudah digunakan oleh golongan lain.";
        }
    }

    // Update database
    if (empty($errors)) {
        try {
            $stmtUpd = $pdo->prepare("
                UPDATE golongan_tarif SET
                    kode_golongan = ?,
                    nama_golongan = ?,
                    tarif_blok_1  = ?,
                    batas_blok_1  = ?,
                    tarif_blok_2  = ?,
                    batas_blok_2  = ?,
                    tarif_blok_3  = ?,
                    biaya_admin   = ?,
                    biaya_beban   = ?,
                    status        = ?,
                    keterangan    = ?
                WHERE id = ?
            ");

            $stmtUpd->execute([
                $formData['kode_golongan'],
                $formData['nama_golongan'],
                (float)$formData['tarif_blok_1'],
                (int)$formData['batas_blok_1'],
                (float)$formData['tarif_blok_2'],
                (int)$formData['batas_blok_2'],
                (float)$formData['tarif_blok_3'],
                (float)$formData['biaya_admin'],
                (float)$formData['biaya_beban'],
                $formData['status'],
                $formData['keterangan'] ?: null,
                $id
            ]);

            logActivity($pdo, 'Edit Golongan', "Memperbarui data golongan tarif: {$formData['kode_golongan']} (ID: $id)");
            setFlash('success', "Golongan tarif <strong>" . e($formData['kode_golongan']) . "</strong> berhasil diperbarui.");
            redirect(BASE_URL . '/golongan/index.php');
        } catch (PDOException $e) {
            $errors[] = 'Gagal menyimpan perubahan: ' . $e->getMessage();
        }
    }
}

$pageTitle   = 'Edit Golongan Tarif';
$breadcrumbs = [
    ['label' => 'Golongan & Tarif', 'url' => BASE_URL . '/golongan/index.php'],
    ['label' => 'Edit ' . $golongan['kode_golongan']]
];

require_once __DIR__ . '/../includes/header.php';
?>

<!-- Page Header -->
<div class="page-header">
  <div>
    <h1 class="page-title">Edit Golongan Tarif: <?= e($golongan['kode_golongan']) ?></h1>
    <p class="page-subtitle"><?= e($golongan['nama_golongan']) ?> — Perbarui skema penetapan tarif</p>
  </div>
  <div>
    <a href="<?= BASE_URL ?>/golongan/index.php" class="btn btn-outline-secondary btn-sm">
      <i class="bi bi-arrow-left"></i> Kembali ke Daftar
    </a>
  </div>
</div>

<!-- Important Notice: Snapshot Safety -->
<div class="alert alert-info mb-4 shadow-sm" role="alert">
  <div class="d-flex align-items-start gap-2">
    <i class="bi bi-info-circle-fill fs-5 mt-1 flex-shrink-0"></i>
    <div>
      <strong>PERHATIAN INTEGRITAS TAGIHAN:</strong>
      <p class="mb-0 mt-1" style="font-size: .83rem; line-height: 1.45;">
        Perubahan tarif yang Anda simpan <strong>hanya berlaku untuk tagihan baru</strong> yang diterbitkan setelah perubahan ini. 
        Tagihan yang telah dibuat sebelumnya (total <strong><?= number_format($relasi['jumlah_tagihan']) ?></strong> tagihan) 
        <strong>tidak akan berubah nilainya</strong> karena sistem telah mengunci <em>snapshot tarif</em> saat tagihan diterbitkan.
      </p>
    </div>
  </div>
</div>

<!-- Simulation Disclaimer Alert -->
<div class="alert alert-warning mb-4 shadow-sm" role="alert">
  <div class="d-flex align-items-center gap-2">
    <i class="bi bi-exclamation-triangle-fill fs-5 flex-shrink-0"></i>
    <div>
      <strong>PERHATIAN — DATA SIMULASI:</strong>
      Data tarif yang diubah ini merupakan data simulasi untuk keperluan pengujian dan demonstrasi sistem PDAM Tirta Keumueneng.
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

<form action="" method="POST" id="formGolongan">
  <?= csrfField() ?>

  <div class="row g-4">
    <!-- Left Column: Data Utama & Status -->
    <div class="col-lg-6">
      <div class="card shadow-sm h-100">
        <div class="card-header bg-white py-3">
          <h2 class="card-title mb-0">
            <i class="bi bi-card-text text-primary"></i> Identitas Golongan
          </h2>
        </div>
        <div class="card-body">
          <div class="mb-3">
            <label for="kode_golongan" class="form-label">Kode Golongan <span class="text-danger">*</span></label>
            <input type="text" 
                   name="kode_golongan" 
                   id="kode_golongan" 
                   class="form-control" 
                   value="<?= e($formData['kode_golongan']) ?>" 
                   maxlength="10" 
                   required>
            <div class="form-text">Kode unik pengenal golongan tarif.</div>
          </div>

          <div class="mb-3">
            <label for="nama_golongan" class="form-label">Nama Golongan <span class="text-danger">*</span></label>
            <input type="text" 
                   name="nama_golongan" 
                   id="nama_golongan" 
                   class="form-control" 
                   value="<?= e($formData['nama_golongan']) ?>" 
                   required>
          </div>

          <div class="mb-3">
            <label for="status" class="form-label">Status Operasional <span class="text-danger">*</span></label>
            <select name="status" id="status" class="form-select" required>
              <option value="aktif" <?= $formData['status'] === 'aktif' ? 'selected' : '' ?>>Aktif (Dapat digunakan oleh pelanggan baru)</option>
              <option value="nonaktif" <?= $formData['status'] === 'nonaktif' ? 'selected' : '' ?>>Nonaktif (Tidak dapat dipilih pelanggan baru)</option>
            </select>
          </div>

          <div class="mb-0">
            <label for="keterangan" class="form-label">Keterangan Tambahan</label>
            <textarea name="keterangan" 
                      id="keterangan" 
                      rows="4" 
                      class="form-control"><?= e($formData['keterangan']) ?></textarea>
          </div>
        </div>
      </div>
    </div>

    <!-- Right Column: Biaya Tetap -->
    <div class="col-lg-6">
      <div class="card shadow-sm h-100">
        <div class="card-header bg-white py-3">
          <h2 class="card-title mb-0">
            <i class="bi bi-cash-stack text-success"></i> Biaya Tetap Bulanan
          </h2>
        </div>
        <div class="card-body">
          <p class="text-muted" style="font-size: .82rem;">
            Biaya tetap ini otomatis ditambahkan ke total tagihan per bulan di luar biaya pemakaian volume air.
          </p>

          <div class="mb-3">
            <label for="biaya_admin" class="form-label">Biaya Administrasi (Rp) <span class="text-danger">*</span></label>
            <div class="input-group">
              <span class="input-group-text bg-light text-muted">Rp</span>
              <input type="number" 
                     name="biaya_admin" 
                     id="biaya_admin" 
                     class="form-control" 
                     step="100" 
                     min="0" 
                     value="<?= e($formData['biaya_admin']) ?>" 
                     required>
            </div>
          </div>

          <div class="mb-3">
            <label for="biaya_beban" class="form-label">Biaya Beban / Pemeliharaan Meter (Rp) <span class="text-danger">*</span></label>
            <div class="input-group">
              <span class="input-group-text bg-light text-muted">Rp</span>
              <input type="number" 
                     name="biaya_beban" 
                     id="biaya_beban" 
                     class="form-control" 
                     step="100" 
                     min="0" 
                     value="<?= e($formData['biaya_beban']) ?>" 
                     required>
            </div>
          </div>

          <div class="p-3 bg-light rounded-3 mt-4 border">
            <div class="d-flex justify-content-between align-items-center mb-1">
              <span class="fw-semibold text-secondary">Total Biaya Tetap:</span>
              <span class="fw-bold text-dark fs-6" id="totalBiayaTetap">Rp 0</span>
            </div>
            <div class="d-flex justify-content-between align-items-center text-muted" style="font-size: .78rem;">
              <span>Pelanggan terhubung saat ini:</span>
              <span class="badge bg-secondary"><?= number_format($relasi['jumlah_pelanggan']) ?> Pelanggan</span>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Full Width: Struktur Tarif Progresif Bertingkat -->
    <div class="col-12">
      <div class="card shadow-sm">
        <div class="card-header bg-white py-3">
          <h2 class="card-title mb-0">
            <i class="bi bi-bar-chart-steps text-primary"></i> Struktur Tarif Progresif Bertingkat (Blok Pemakaian)
          </h2>
        </div>
        <div class="card-body">
          <div class="row g-3">
            <!-- Blok 1 -->
            <div class="col-md-4">
              <div class="border rounded-3 p-3 bg-light-subtle h-100">
                <div class="d-flex align-items-center justify-content-between mb-2">
                  <span class="badge bg-primary">Blok 1</span>
                  <small class="text-muted">0 s/d Batas 1</small>
                </div>
                <div class="mb-3">
                  <label for="batas_blok_1" class="form-label">Batas Atas Blok 1 (m³) <span class="text-danger">*</span></label>
                  <div class="input-group">
                    <input type="number" 
                           name="batas_blok_1" 
                           id="batas_blok_1" 
                           class="form-control" 
                           min="1" 
                           value="<?= e($formData['batas_blok_1']) ?>" 
                           required>
                    <span class="input-group-text">m³</span>
                  </div>
                </div>
                <div class="mb-0">
                  <label for="tarif_blok_1" class="form-label">Tarif per m³ (Rp) <span class="text-danger">*</span></label>
                  <div class="input-group">
                    <span class="input-group-text">Rp</span>
                    <input type="number" 
                           name="tarif_blok_1" 
                           id="tarif_blok_1" 
                           class="form-control" 
                           step="50" 
                           min="0" 
                           value="<?= e($formData['tarif_blok_1']) ?>" 
                           required>
                  </div>
                </div>
              </div>
            </div>

            <!-- Blok 2 -->
            <div class="col-md-4">
              <div class="border rounded-3 p-3 bg-light-subtle h-100">
                <div class="d-flex align-items-center justify-content-between mb-2">
                  <span class="badge bg-info text-dark">Blok 2</span>
                  <small class="text-muted">&gt; Batas 1 s/d Batas 2</small>
                </div>
                <div class="mb-3">
                  <label for="batas_blok_2" class="form-label">Batas Atas Blok 2 (m³) <span class="text-danger">*</span></label>
                  <div class="input-group">
                    <input type="number" 
                           name="batas_blok_2" 
                           id="batas_blok_2" 
                           class="form-control" 
                           min="2" 
                           value="<?= e($formData['batas_blok_2']) ?>" 
                           required>
                    <span class="input-group-text">m³</span>
                  </div>
                </div>
                <div class="mb-0">
                  <label for="tarif_blok_2" class="form-label">Tarif per m³ (Rp) <span class="text-danger">*</span></label>
                  <div class="input-group">
                    <span class="input-group-text">Rp</span>
                    <input type="number" 
                           name="tarif_blok_2" 
                           id="tarif_blok_2" 
                           class="form-control" 
                           step="50" 
                           min="0" 
                           value="<?= e($formData['tarif_blok_2']) ?>" 
                           required>
                  </div>
                </div>
              </div>
            </div>

            <!-- Blok 3 -->
            <div class="col-md-4">
              <div class="border rounded-3 p-3 bg-light-subtle h-100">
                <div class="d-flex align-items-center justify-content-between mb-2">
                  <span class="badge bg-warning text-dark">Blok 3</span>
                  <small class="text-muted">&gt; Batas 2 ke atas</small>
                </div>
                <div class="mb-3">
                  <label class="form-label text-muted">Batas Atas Blok 3</label>
                  <input type="text" class="form-control bg-light" value="Tak Hingga (&infin;)" disabled readonly>
                </div>
                <div class="mb-0">
                  <label for="tarif_blok_3" class="form-label">Tarif per m³ (Rp) <span class="text-danger">*</span></label>
                  <div class="input-group">
                    <span class="input-group-text">Rp</span>
                    <input type="number" 
                           name="tarif_blok_3" 
                           id="tarif_blok_3" 
                           class="form-control" 
                           step="50" 
                           min="0" 
                           value="<?= e($formData['tarif_blok_3']) ?>" 
                           required>
                  </div>
                </div>
              </div>
            </div>
          </div>

          <!-- Live Preview Simulasi Tagihan -->
          <div class="mt-4 p-3 bg-white border rounded-3">
            <h6 class="fw-bold text-dark mb-2"><i class="bi bi-calculator text-primary"></i> Simulasi Perhitungan Contoh: 15 m³</h6>
            <div class="table-responsive">
              <table class="table table-sm table-bordered mb-0">
                <thead class="table-light">
                  <tr>
                    <th>Komponen</th>
                    <th class="text-center">Volume</th>
                    <th class="text-end">Tarif Satuan</th>
                    <th class="text-end">Subtotal</th>
                  </tr>
                </thead>
                <tbody id="simulasiBody">
                  <!-- Diisi otomatis oleh JavaScript -->
                </tbody>
                <tfoot>
                  <tr class="table-light fw-bold">
                    <th colspan="3" class="text-end">Estimasi Total Tagihan (15 m³):</th>
                    <th class="text-end text-primary" id="simulasiTotal">Rp 0</th>
                  </tr>
                </tfoot>
              </table>
            </div>
          </div>
        </div>

        <div class="card-footer bg-light py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
          <a href="<?= BASE_URL ?>/golongan/index.php" class="btn btn-outline-secondary">
            <i class="bi bi-x-lg"></i> Batal
          </a>
          <button type="submit" class="btn btn-primary px-4">
            <i class="bi bi-check-lg"></i> Simpan Perubahan
          </button>
        </div>
      </div>
    </div>
  </div>
</form>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const adminInput  = document.getElementById('biaya_admin');
    const bebanInput  = document.getElementById('biaya_beban');
    const b1Input     = document.getElementById('batas_blok_1');
    const t1Input     = document.getElementById('tarif_blok_1');
    const b2Input     = document.getElementById('batas_blok_2');
    const t2Input     = document.getElementById('tarif_blok_2');
    const t3Input     = document.getElementById('tarif_blok_3');

    const totalTetapEl = document.getElementById('totalBiayaTetap');
    const simulasiBody = document.getElementById('simulasiBody');
    const simulasiTot  = document.getElementById('simulasiTotal');

    function formatRupiahJs(num) {
        return 'Rp ' + Math.round(num).toLocaleString('id-ID');
    }

    function hitungSimulasi() {
        const admin = parseFloat(adminInput.value) || 0;
        const beban = parseFloat(bebanInput.value) || 0;
        const b1    = parseInt(b1Input.value) || 10;
        const t1    = parseFloat(t1Input.value) || 0;
        const b2    = parseInt(b2Input.value) || 20;
        const t2    = parseFloat(t2Input.value) || 0;
        const t3    = parseFloat(t3Input.value) || 0;

        totalTetapEl.textContent = formatRupiahJs(admin + beban);

        const pemakaian = 15;
        let sisa = pemakaian;

        // Blok 1
        const vol1 = Math.min(sisa, b1);
        const sub1 = vol1 * t1;
        sisa -= vol1;

        // Blok 2
        let vol2 = 0, sub2 = 0;
        if (sisa > 0) {
            const cap2 = Math.max(0, b2 - b1);
            vol2 = Math.min(sisa, cap2);
            sub2 = vol2 * t2;
            sisa -= vol2;
        }

        // Blok 3
        let vol3 = 0, sub3 = 0;
        if (sisa > 0) {
            vol3 = sisa;
            sub3 = vol3 * t3;
        }

        const subPemakaian = sub1 + sub2 + sub3;
        const grandTotal   = subPemakaian + admin + beban;

        simulasiBody.innerHTML = `
            <tr>
                <td>Pemakaian Blok 1 (0 s/d ${b1} m³)</td>
                <td class="text-center">${vol1.toFixed(2)} m³</td>
                <td class="text-end">${formatRupiahJs(t1)}</td>
                <td class="text-end">${formatRupiahJs(sub1)}</td>
            </tr>
            <tr>
                <td>Pemakaian Blok 2 (${b1} s/d ${b2} m³)</td>
                <td class="text-center">${vol2.toFixed(2)} m³</td>
                <td class="text-end">${formatRupiahJs(t2)}</td>
                <td class="text-end">${formatRupiahJs(sub2)}</td>
            </tr>
            <tr>
                <td>Pemakaian Blok 3 (&gt; ${b2} m³)</td>
                <td class="text-center">${vol3.toFixed(2)} m³</td>
                <td class="text-end">${formatRupiahJs(t3)}</td>
                <td class="text-end">${formatRupiahJs(sub3)}</td>
            </tr>
            <tr>
                <td colspan="3">Biaya Administrasi Tetap</td>
                <td class="text-end">${formatRupiahJs(admin)}</td>
            </tr>
            <tr>
                <td colspan="3">Biaya Beban / Pemeliharaan Tetap</td>
                <td class="text-end">${formatRupiahJs(beban)}</td>
            </tr>
        `;

        simulasiTot.textContent = formatRupiahJs(grandTotal);
    }

    [adminInput, bebanInput, b1Input, t1Input, b2Input, t2Input, t3Input].forEach(el => {
        if (el) el.addEventListener('input', hitungSimulasi);
    });

    hitungSimulasi();
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
