<?php
/**
 * Modul Pelanggan - Edit Pelanggan
 * Sistem Monitoring PDAM Tirta Keumueneng Kota Langsa
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

requireLogin();

$pdo = getDB();

// ─── Ambil ID Pelanggan dari GET atau POST ────────────────────────────────────
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);

if ($id <= 0) {
    setFlash('danger', 'ID pelanggan tidak valid.');
    redirect(BASE_URL . '/pelanggan/index.php');
}

// ─── Ambil Data Pelanggan yang Ada ─────────────────────────────────────────────
$stmt = $pdo->prepare("SELECT * FROM pelanggan WHERE id = ?");
$stmt->execute([$id]);
$pelanggan = $stmt->fetch();

if (!$pelanggan) {
    setFlash('danger', 'Data pelanggan tidak ditemukan atau telah dihapus.');
    redirect(BASE_URL . '/pelanggan/index.php');
}

// Ambil daftar golongan aktif untuk opsi dropdown
$stmtGol = $pdo->query(
    "SELECT id, kode_golongan, nama_golongan, tarif_blok_1, biaya_admin, biaya_beban
     FROM golongan_tarif
     ORDER BY kode_golongan ASC"
);
$golonganList = $stmtGol->fetchAll();

$errors = [];

// Nilai input awal diambil dari database
$input = [
    'nomor_pelanggan' => $pelanggan['nomor_pelanggan'],
    'nama_pelanggan'  => $pelanggan['nama_pelanggan'],
    'alamat'          => $pelanggan['alamat'],
    'no_telepon'      => $pelanggan['no_telepon'] ?? '',
    'golongan_id'     => $pelanggan['golongan_id'],
    'tanggal_pasang'  => $pelanggan['tanggal_pasang'],
    'status'          => $pelanggan['status'],
    'keterangan'      => $pelanggan['keterangan'] ?? '',
];

// ─── Proses Update Form (POST) ────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validasi CSRF
    if (!validateCSRF($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Token keamanan tidak valid atau telah kedaluwarsa. Silakan muat ulang halaman.';
    }

    // Ambil input baru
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
        $errors['nomor_pelanggan'] = 'Nomor pelanggan wajib diisi.';
    } elseif (mb_strlen($input['nomor_pelanggan']) > 30) {
        $errors['nomor_pelanggan'] = 'Nomor pelanggan maksimal 30 karakter.';
    } else {
        $checkNo = $pdo->prepare("SELECT id FROM pelanggan WHERE nomor_pelanggan = ? AND id != ?");
        $checkNo->execute([$input['nomor_pelanggan'], $id]);
        if ($checkNo->fetch()) {
            $errors['nomor_pelanggan'] = 'Nomor pelanggan sudah digunakan oleh pelanggan lain.';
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

    // Update jika valid
    if (empty($errors)) {
        try {
            $sql = "UPDATE pelanggan SET
                        nomor_pelanggan = ?,
                        nama_pelanggan  = ?,
                        alamat          = ?,
                        no_telepon      = ?,
                        golongan_id     = ?,
                        tanggal_pasang  = ?,
                        status          = ?,
                        keterangan      = ?
                    WHERE id = ?";
            $stmtUpdate = $pdo->prepare($sql);
            $stmtUpdate->execute([
                $input['nomor_pelanggan'],
                $input['nama_pelanggan'],
                $input['alamat'],
                $input['no_telepon'] ?: null,
                $input['golongan_id'],
                $input['tanggal_pasang'],
                $input['status'],
                $input['keterangan'] ?: null,
                $id,
            ]);

            logActivity(
                $pdo,
                'Edit Pelanggan',
                "Memperbarui data pelanggan: {$input['nomor_pelanggan']} - {$input['nama_pelanggan']}"
            );

            setFlash('success', "Data pelanggan <strong>{$input['nama_pelanggan']}</strong> ({$input['nomor_pelanggan']}) berhasil diperbarui.");
            redirect(BASE_URL . '/pelanggan/index.php');
        } catch (PDOException $e) {
            error_log('Gagal memperbarui pelanggan: ' . $e->getMessage());
            $errors[] = 'Terjadi kesalahan sistem saat memperbarui data pelanggan. Silakan coba lagi.';
        }
    }
}

// ─── Setup Tampilan ───────────────────────────────────────────────────────────
$pageTitle   = 'Edit Pelanggan: ' . $pelanggan['nomor_pelanggan'];
$breadcrumbs = [
    ['label' => 'Data Pelanggan', 'url' => BASE_URL . '/pelanggan/index.php'],
    ['label' => $pelanggan['nomor_pelanggan'], 'url' => BASE_URL . '/pelanggan/detail.php?id=' . $pelanggan['id']],
    ['label' => 'Edit']
];

require_once __DIR__ . '/../includes/header.php';
?>

<!-- Page Header -->
<div class="page-header">
  <div>
    <h1 class="page-title">
      <i class="bi bi-pencil-square text-warning me-2"></i>Edit Pelanggan
    </h1>
    <p class="page-subtitle">
      Ubah data pelanggan <strong class="text-dark font-monospace"><?= e($pelanggan['nomor_pelanggan']) ?></strong> &bull; <?= e($pelanggan['nama_pelanggan']) ?>
    </p>
  </div>
  <div class="d-flex gap-2">
    <a href="<?= BASE_URL ?>/pelanggan/detail.php?id=<?= $pelanggan['id'] ?>" class="btn btn-outline-info">
      <i class="bi bi-eye"></i> Lihat Detail
    </a>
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
          <i class="bi bi-card-text text-primary"></i> Formulir Perubahan Data Pelanggan
        </h5>
      </div>
      <div class="card-body">
        <form method="POST" action="<?= BASE_URL ?>/pelanggan/edit.php?id=<?= $pelanggan['id'] ?>" novalidate>
          <?= csrfField() ?>
          <input type="hidden" name="id" value="<?= $pelanggan['id'] ?>">

          <div class="row g-3">
            <!-- Nomor Pelanggan -->
            <div class="col-md-6">
              <label for="nomor_pelanggan" class="form-label">
                Nomor Pelanggan <span class="text-danger">*</span>
              </label>
              <div class="input-group">
                <span class="input-group-text"><i class="bi bi-upc-scan"></i></span>
                <input type="text"
                       class="form-control font-monospace fw-bold <?= isset($errors['nomor_pelanggan']) ? 'is-invalid' : '' ?>"
                       id="nomor_pelanggan"
                       name="nomor_pelanggan"
                       value="<?= e($input['nomor_pelanggan']) ?>"
                       maxlength="30"
                       required>
              </div>
              <?php if (isset($errors['nomor_pelanggan'])): ?>
                <div class="invalid-feedback d-block"><?= e($errors['nomor_pelanggan']) ?></div>
              <?php endif; ?>
              <div class="form-text">Nomor pelanggan dapat diubah manual selama belum dipakai pelanggan lain.</div>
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
              <div class="form-text">Perubahan golongan tarif akan mempengaruhi perhitungan tagihan periode mendatang.</div>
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
                        rows="2"><?= e($input['keterangan']) ?></textarea>
            </div>
          </div>

          <div class="d-flex justify-content-end gap-2 mt-4 pt-3 border-top">
            <a href="<?= BASE_URL ?>/pelanggan/detail.php?id=<?= $pelanggan['id'] ?>" class="btn btn-outline-secondary">
              <i class="bi bi-x-circle"></i> Batal
            </a>
            <button type="submit" class="btn btn-warning px-4">
              <i class="bi bi-save me-1"></i> Simpan Perubahan
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>

  <!-- Sidebar Info Record -->
  <div class="col-lg-4">
    <div class="card mb-3">
      <div class="card-header">
        <h6 class="card-title mb-0">
          <i class="bi bi-clock-history text-secondary"></i> Metadata Pelanggan
        </h6>
      </div>
      <div class="card-body" style="font-size: .83rem;">
        <table class="table table-borderless table-sm mb-0">
          <tr>
            <td class="text-muted ps-0" style="width: 120px;">ID Internal:</td>
            <td class="fw-bold">#<?= $pelanggan['id'] ?></td>
          </tr>
          <tr>
            <td class="text-muted ps-0">Didaftarkan:</td>
            <td><?= formatTanggal($pelanggan['created_at'], true) ?></td>
          </tr>
          <tr>
            <td class="text-muted ps-0">Terakhir Update:</td>
            <td><?= formatTanggal($pelanggan['updated_at'], true) ?></td>
          </tr>
          <tr>
            <td class="text-muted ps-0">Status Saat Ini:</td>
            <td><?= badgeStatus($pelanggan['status']) ?></td>
          </tr>
        </table>
      </div>
    </div>

    <div class="card border-warning border-opacity-50 bg-warning-subtle">
      <div class="card-body" style="font-size: .82rem;">
        <div class="d-flex gap-2">
          <i class="bi bi-exclamation-circle-fill text-warning fs-5 flex-shrink-0"></i>
          <div>
            <strong>Catatan Perubahan Status</strong>
            <p class="mb-0 text-muted mt-1">
              Jika status pelanggan diubah menjadi <strong>Nonaktif</strong>, pelanggan tersebut tidak akan muncul pada daftar pencatatan meter rutin bulan berikutnya.
            </p>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
