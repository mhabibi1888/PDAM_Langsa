<?php
/**
 * Modul Pelanggan - Tambah Pelanggan Baru
 * Sistem Monitoring PDAM Tirta Keumueneng Kota Langsa
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

requireLogin();

$pdo = getDB();

// Ambil daftar golongan aktif untuk opsi pilihan
$stmtGol = $pdo->query(
    "SELECT id, kode_golongan, nama_golongan, tarif_blok_1, biaya_admin, biaya_beban
     FROM golongan_tarif
     WHERE status = 'aktif'
     ORDER BY kode_golongan ASC"
);
$golonganList = $stmtGol->fetchAll();

$errors = [];
$nomorPelangganBaru = generateNomorPelanggan($pdo);

// Nilai default form
$input = [
    'nomor_pelanggan' => $nomorPelangganBaru,
    'nama_pelanggan'  => '',
    'alamat'          => '',
    'no_telepon'      => '',
    'golongan_id'     => '',
    'tanggal_pasang'  => date('Y-m-d'),
    'status'          => 'aktif',
    'keterangan'      => '',
];

// ─── Proses Simpan Form (POST) ─────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validasi CSRF
    if (!validateCSRF($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Token keamanan tidak valid atau telah kedaluwarsa. Silakan muat ulang halaman.';
    }

    // Ambil & sanitasi input
    $input['nomor_pelanggan'] = trim($_POST['nomor_pelanggan'] ?? '');
    $input['nama_pelanggan']  = trim($_POST['nama_pelanggan'] ?? '');
    $input['alamat']          = trim($_POST['alamat'] ?? '');
    $input['no_telepon']      = trim($_POST['no_telepon'] ?? '');
    $input['golongan_id']     = (int)($_POST['golongan_id'] ?? 0);
    $input['tanggal_pasang']  = trim($_POST['tanggal_pasang'] ?? '');
    $input['status']          = trim($_POST['status'] ?? 'aktif');
    $input['keterangan']      = trim($_POST['keterangan'] ?? '');

    // Validasi Kolom
    if (empty($input['nomor_pelanggan'])) {
        $errors['nomor_pelanggan'] = 'Nomor pelanggan wajib diisi (atau klik tombol Auto).';
    } elseif (mb_strlen($input['nomor_pelanggan']) > 20) {
        $errors['nomor_pelanggan'] = 'Nomor pelanggan maksimal 20 karakter.';
    } elseif (!preg_match('/^[a-zA-Z0-9\-\._\/]+$/', $input['nomor_pelanggan'])) {
        $errors['nomor_pelanggan'] = 'Nomor pelanggan hanya boleh berisi huruf, angka, tanda hubung (-), titik (.), garis bawah (_), atau garis miring (/).';
    } else {
        // Cek duplikasi nomor pelanggan
        $checkNomor = $pdo->prepare("SELECT id FROM pelanggan WHERE nomor_pelanggan = ? LIMIT 1");
        $checkNomor->execute([$input['nomor_pelanggan']]);
        if ($checkNomor->fetch()) {
            $errors['nomor_pelanggan'] = 'Nomor pelanggan "' . e($input['nomor_pelanggan']) . '" sudah terdaftar. Gunakan nomor lain.';
        }
    }

    if (empty($input['nama_pelanggan'])) {
        $errors['nama_pelanggan'] = 'Nama pelanggan wajib diisi.';
    } elseif (mb_strlen($input['nama_pelanggan']) > 100) {
        $errors['nama_pelanggan'] = 'Nama pelanggan maksimal 100 karakter.';
    }

    if (empty($input['alamat'])) {
        $errors['alamat'] = 'Alamat lengkap wajib diisi.';
    }

    if (!empty($input['no_telepon']) && mb_strlen($input['no_telepon']) > 20) {
        $errors['no_telepon'] = 'Nomor telepon maksimal 20 digit.';
    }

    if (empty($input['golongan_id'])) {
        $errors['golongan_id'] = 'Pilih golongan tarif pelanggan.';
    } else {
        // Pastikan golongan_id valid di database
        $checkGol = $pdo->prepare("SELECT id FROM golongan_tarif WHERE id = ?");
        $checkGol->execute([$input['golongan_id']]);
        if (!$checkGol->fetch()) {
            $errors['golongan_id'] = 'Golongan tarif tidak ditemukan.';
        }
    }

    if (empty($input['tanggal_pasang'])) {
        $errors['tanggal_pasang'] = 'Tanggal pasang sambungan wajib diisi.';
    } elseif (!strtotime($input['tanggal_pasang'])) {
        $errors['tanggal_pasang'] = 'Format tanggal pasang tidak valid.';
    }

    if (!in_array($input['status'], ['aktif', 'nonaktif'], true)) {
        $errors['status'] = 'Pilihan status tidak valid.';
    }

    $nomorPelanggan = $input['nomor_pelanggan'];

    // Jika valid, lakukan insert ke database
    if (empty($errors)) {
        try {
            $sql = "INSERT INTO pelanggan (
                        nomor_pelanggan,
                        nama_pelanggan,
                        alamat,
                        no_telepon,
                        golongan_id,
                        tanggal_pasang,
                        status,
                        keterangan
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                $nomorPelanggan,
                $input['nama_pelanggan'],
                $input['alamat'],
                $input['no_telepon'] ?: null,
                $input['golongan_id'],
                $input['tanggal_pasang'],
                $input['status'],
                $input['keterangan'] ?: null,
            ]);

            logActivity(
                $pdo,
                'Tambah Pelanggan',
                "Menambahkan pelanggan baru: {$nomorPelanggan} - {$input['nama_pelanggan']}"
            );

            setFlash('success', "Pelanggan <strong>{$input['nama_pelanggan']}</strong> ({$nomorPelanggan}) berhasil ditambahkan.");
            redirect(BASE_URL . '/pelanggan/index.php');
        } catch (PDOException $e) {
            error_log('Gagal menambah pelanggan: ' . $e->getMessage());
            $errors[] = 'Terjadi kesalahan sistem saat menyimpan data pelanggan. Silakan coba lagi.';
        }
    }
}

// ─── Setup Tampilan ───────────────────────────────────────────────────────────
$pageTitle   = 'Tambah Pelanggan Baru';
$breadcrumbs = [
    ['label' => 'Data Pelanggan', 'url' => BASE_URL . '/pelanggan/index.php'],
    ['label' => 'Tambah Pelanggan']
];

require_once __DIR__ . '/../includes/header.php';
?>

<!-- Page Header -->
<div class="page-header">
  <div>
    <h1 class="page-title"><i class="bi bi-person-plus-fill text-primary me-2"></i>Tambah Pelanggan Baru</h1>
    <p class="page-subtitle">Daftarkan pelanggan baru dan alokasikan golongan tarif sambungan air</p>
  </div>
  <div>
    <a href="<?= BASE_URL ?>/pelanggan/index.php" class="btn btn-outline-secondary">
      <i class="bi bi-arrow-left"></i> Kembali ke Daftar
    </a>
  </div>
</div>

<?php if (!empty($errors)): ?>
  <div class="alert alert-danger alert-dismissible fade show mb-4" role="alert">
    <div class="d-flex align-items-center gap-2 mb-1">
      <i class="bi bi-exclamation-triangle-fill fs-5"></i>
      <strong>Perhatian: Terdapat kesalahan pengisian form</strong>
    </div>
    <ul class="mb-0 ps-3">
      <?php foreach ($errors as $err): ?>
        <li><?= e($err) ?></li>
      <?php endforeach; ?>
    </ul>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
  </div>
<?php endif; ?>

<div class="row">
  <div class="col-lg-8">
    <div class="card mb-4">
      <div class="card-header">
        <h5 class="card-title">
          <i class="bi bi-card-text text-primary"></i> Formulir Pendaftaran Pelanggan
        </h5>
      </div>
      <div class="card-body">
        <form method="POST" action="<?= BASE_URL ?>/pelanggan/tambah.php" novalidate>
          <?= csrfField() ?>

          <div class="row g-3">
            <!-- Nomor Pelanggan (Auto-generated & Editable) -->
            <div class="col-md-6">
              <label for="nomor_pelanggan" class="form-label">
                Nomor Pelanggan <span class="text-danger">*</span>
                <span class="badge bg-info-subtle text-info-emphasis ms-1">Auto / Manual</span>
              </label>
              <div class="input-group">
                <span class="input-group-text"><i class="bi bi-upc-scan"></i></span>
                <input type="text"
                       class="form-control font-monospace fw-bold text-primary <?= isset($errors['nomor_pelanggan']) ? 'is-invalid' : '' ?>"
                       id="nomor_pelanggan"
                       name="nomor_pelanggan"
                       value="<?= e($input['nomor_pelanggan']) ?>"
                       placeholder="Contoh: <?= e($nomorPelangganBaru) ?>"
                       maxlength="20"
                       required>
                <button type="button"
                        class="btn btn-outline-secondary"
                        id="btnAutoNomor"
                        title="Isi otomatis nomor pelanggan berikutnya">
                  <i class="bi bi-arrow-clockwise"></i> Auto
                </button>
                <?php if (isset($errors['nomor_pelanggan'])): ?>
                  <div class="invalid-feedback"><?= e($errors['nomor_pelanggan']) ?></div>
                <?php endif; ?>
              </div>
              <div class="form-text">Terisi otomatis (<?= e($nomorPelangganBaru) ?>), dapat dihapus atau diubah manual.</div>
            </div>

            <!-- Tanggal Pasang -->
            <div class="col-md-6">
              <label for="tanggal_pasang" class="form-label">
                Tanggal Pasang Sambungan <span class="text-danger">*</span>
              </label>
              <div class="input-group">
                <span class="input-group-text"><i class="bi bi-calendar-event"></i></span>
                <input type="date"
                       class="form-control <?= isset($errors['tanggal_pasang']) ? 'is-invalid' : '' ?>"
                       id="tanggal_pasang"
                       name="tanggal_pasang"
                       value="<?= e($input['tanggal_pasang']) ?>"
                       required>
                <?php if (isset($errors['tanggal_pasang'])): ?>
                  <div class="invalid-feedback"><?= e($errors['tanggal_pasang']) ?></div>
                <?php endif; ?>
              </div>
            </div>

            <!-- Nama Lengkap -->
            <div class="col-12">
              <label for="nama_pelanggan" class="form-label">
                Nama Lengkap Pelanggan <span class="text-danger">*</span>
              </label>
              <div class="input-group">
                <span class="input-group-text"><i class="bi bi-person"></i></span>
                <input type="text"
                       class="form-control <?= isset($errors['nama_pelanggan']) ? 'is-invalid' : '' ?>"
                       id="nama_pelanggan"
                       name="nama_pelanggan"
                       value="<?= e($input['nama_pelanggan']) ?>"
                       placeholder="Contoh: Muhammad Yusuf"
                       maxlength="100"
                       required>
                <?php if (isset($errors['nama_pelanggan'])): ?>
                  <div class="invalid-feedback"><?= e($errors['nama_pelanggan']) ?></div>
                <?php endif; ?>
              </div>
            </div>

            <!-- No. Telepon -->
            <div class="col-md-6">
              <label for="no_telepon" class="form-label">Nomor Telepon / WhatsApp</label>
              <div class="input-group">
                <span class="input-group-text"><i class="bi bi-telephone"></i></span>
                <input type="tel"
                       class="form-control <?= isset($errors['no_telepon']) ? 'is-invalid' : '' ?>"
                       id="no_telepon"
                       name="no_telepon"
                       value="<?= e($input['no_telepon']) ?>"
                       placeholder="Contoh: 081234567890"
                       maxlength="20">
                <?php if (isset($errors['no_telepon'])): ?>
                  <div class="invalid-feedback"><?= e($errors['no_telepon']) ?></div>
                <?php endif; ?>
              </div>
              <div class="form-text">Dapat dikosongkan jika belum tersedia.</div>
            </div>

            <!-- Status Pelanggan -->
            <div class="col-md-6">
              <label for="status" class="form-label">
                Status Pelanggan <span class="text-danger">*</span>
              </label>
              <select class="form-select <?= isset($errors['status']) ? 'is-invalid' : '' ?>"
                      id="status"
                      name="status"
                      required>
                <option value="aktif" <?= $input['status'] === 'aktif' ? 'selected' : '' ?>>Aktif (Beroperasi)</option>
                <option value="nonaktif" <?= $input['status'] === 'nonaktif' ? 'selected' : '' ?>>Nonaktif (Diputus/Ditutup)</option>
              </select>
              <?php if (isset($errors['status'])): ?>
                <div class="invalid-feedback"><?= e($errors['status']) ?></div>
              <?php endif; ?>
            </div>

            <!-- Golongan Tarif -->
            <div class="col-12">
              <label for="golongan_id" class="form-label">
                Golongan Tarif <span class="text-danger">*</span>
              </label>
              <select class="form-select <?= isset($errors['golongan_id']) ? 'is-invalid' : '' ?>"
                      id="golongan_id"
                      name="golongan_id"
                      required>
                <option value="">-- Pilih Golongan Tarif --</option>
                <?php foreach ($golonganList as $g): ?>
                  <option value="<?= $g['id'] ?>" <?= (int)$input['golongan_id'] === (int)$g['id'] ? 'selected' : '' ?>>
                    [<?= e($g['kode_golongan']) ?>] <?= e($g['nama_golongan']) ?> — Blok 1: <?= formatRupiah($g['tarif_blok_1']) ?>/m³
                  </option>
                <?php endforeach; ?>
              </select>
              <?php if (isset($errors['golongan_id'])): ?>
                <div class="invalid-feedback"><?= e($errors['golongan_id']) ?></div>
              <?php endif; ?>
              <div class="form-text">Golongan menentukan skema perhitungan tarif blok pemakaian air dan biaya administrasi.</div>
            </div>

            <!-- Alamat Lengkap -->
            <div class="col-12">
              <label for="alamat" class="form-label">
                Alamat Sambungan Lengkap <span class="text-danger">*</span>
              </label>
              <textarea class="form-control <?= isset($errors['alamat']) ? 'is-invalid' : '' ?>"
                        id="alamat"
                        name="alamat"
                        rows="3"
                        placeholder="Contoh: Jl. Ahmad Yani No. 12, Gampong Jawa, Kec. Langsa Kota"
                        required><?= e($input['alamat']) ?></textarea>
              <?php if (isset($errors['alamat'])): ?>
                <div class="invalid-feedback"><?= e($errors['alamat']) ?></div>
              <?php endif; ?>
            </div>

            <!-- Keterangan Tambahan -->
            <div class="col-12">
              <label for="keterangan" class="form-label">Catatan / Keterangan</label>
              <textarea class="form-control"
                        id="keterangan"
                        name="keterangan"
                        rows="2"
                        placeholder="Catatan posisi meter, patokan lokasi, atau informasi tambahan lainnya (opsional)"><?= e($input['keterangan']) ?></textarea>
            </div>
          </div>

          <div class="d-flex justify-content-end gap-2 mt-4 pt-3 border-top">
            <a href="<?= BASE_URL ?>/pelanggan/index.php" class="btn btn-outline-secondary">
              <i class="bi bi-x-circle"></i> Batal
            </a>
            <button type="submit" class="btn btn-primary px-4">
              <i class="bi bi-save me-1"></i> Simpan Pelanggan
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>

  <!-- Sidebar Petunjuk & Bantuan -->
  <div class="col-lg-4">
    <div class="card mb-3">
      <div class="card-header">
        <h6 class="card-title mb-0">
          <i class="bi bi-info-circle text-info"></i> Petunjuk Pengisian
        </h6>
      </div>
      <div class="card-body" style="font-size: .83rem;">
        <ul class="ps-3 mb-0 text-muted">
          <li class="mb-2"><strong>Nomor Pelanggan</strong> terisi otomatis oleh sistem (<?= e(PREFIX_PELANGGAN) ?>xxxxx), namun dapat dihapus atau diubah secara manual sesuai kebutuhan.</li>
          <li class="mb-2">Pastikan <strong>Golongan Tarif</strong> dipilih secara cermat karena berpengaruh terhadap tarif pemakaian air saat penerbitan tagihan bulanan.</li>
          <li class="mb-2">Gunakan <strong>Alamat Lengkap</strong> yang menyertakan nomor rumah, lorong/gang, gampong/desa, dan kecamatan di Kota Langsa.</li>
          <li>Data pelanggan baru yang berstatus <strong>Aktif</strong> akan langsung dapat dicatatkan angka meterannya pada menu <em>Pencatatan Meter</em>.</li>
        </ul>
      </div>
    </div>

    <div class="card border-0 bg-primary-subtle text-primary">
      <div class="card-body">
        <div class="d-flex gap-3">
          <i class="bi bi-water fs-2 text-primary"></i>
          <div>
            <h6 class="fw-bold mb-1">PDAM Tirta Keumueneng</h6>
            <p class="mb-0 small text-primary-emphasis">
              Melayani kebutuhan air bersih masyarakat Kota Langsa dengan sepenuh hati.
            </p>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
  const btnAuto = document.getElementById('btnAutoNomor');
  const inputNomor = document.getElementById('nomor_pelanggan');
  if (btnAuto && inputNomor) {
    btnAuto.addEventListener('click', function () {
      inputNomor.value = <?= json_encode($nomorPelangganBaru) ?>;
      inputNomor.classList.remove('is-invalid');
      inputNomor.focus();
    });
  }
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
