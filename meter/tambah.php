<?php
/**
 * Catat Meter Baru
 * Sistem Monitoring PDAM Tirta Keumueneng Kota Langsa
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

requireLogin();

$pdo = getDB();
$currentUser = getCurrentUser();

$errors = [];
$formData = [
    'pelanggan_id'  => (int)($_GET['pelanggan_id'] ?? 0),
    'periode_bulan' => (int)($_GET['bulan'] ?? date('n')),
    'periode_tahun' => (int)($_GET['tahun'] ?? date('Y')),
    'tanggal_catat' => date('Y-m-d'),
    'meter_lalu'    => 0.00,
    'meter_kini'    => '',
    'catatan'       => '',
];

// Jika ada pelanggan_id dari parameter GET, coba ambil meter lalunya
if ($formData['pelanggan_id'] > 0) {
    $stmtCek = $pdo->prepare(
        "SELECT meter_kini FROM pencatatan_meter
         WHERE pelanggan_id = ?
           AND (periode_tahun < ? OR (periode_tahun = ? AND periode_bulan < ?))
         ORDER BY periode_tahun DESC, periode_bulan DESC, id DESC
         LIMIT 1"
    );
    $stmtCek->execute([$formData['pelanggan_id'], $formData['periode_tahun'], $formData['periode_tahun'], $formData['periode_bulan']]);
    $meterLaluFound = $stmtCek->fetchColumn();
    if ($meterLaluFound !== false) {
        $formData['meter_lalu'] = (float)$meterLaluFound;
    }
}

// ─── Proses Simpan Data Form ──────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCSRF($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Token keamanan CSRF tidak valid. Silakan coba kembali.';
    }

    $formData['pelanggan_id']  = (int)($_POST['pelanggan_id'] ?? 0);
    $formData['periode_bulan'] = (int)($_POST['periode_bulan'] ?? 0);
    $formData['periode_tahun'] = (int)($_POST['periode_tahun'] ?? 0);
    $formData['tanggal_catat'] = trim($_POST['tanggal_catat'] ?? '');
    $formData['meter_lalu']    = (float)str_replace(',', '.', (string)($_POST['meter_lalu'] ?? '0'));
    $formData['meter_kini']    = isset($_POST['meter_kini']) && trim($_POST['meter_kini']) !== '' ? (float)str_replace(',', '.', $_POST['meter_kini']) : '';
    $formData['catatan']       = trim($_POST['catatan'] ?? '');

    // Validasi input
    if ($formData['pelanggan_id'] <= 0) {
        $errors[] = 'Pelanggan wajib dipilih.';
    }
    if ($formData['periode_bulan'] < 1 || $formData['periode_bulan'] > 12) {
        $errors[] = 'Periode bulan tidak valid.';
    }
    if ($formData['periode_tahun'] < 2020 || $formData['periode_tahun'] > 2099) {
        $errors[] = 'Periode tahun tidak valid.';
    }
    if (empty($formData['tanggal_catat'])) {
        $errors[] = 'Tanggal pencatatan wajib diisi.';
    }
    if ($formData['meter_lalu'] < 0) {
        $errors[] = 'Angka meter sebelumnya (meter lalu) tidak boleh kurang dari 0.';
    }
    if ($formData['meter_kini'] === '') {
        $errors[] = 'Angka meter saat ini (meter kini) wajib diisi.';
    } elseif ($formData['meter_kini'] < 0) {
        $errors[] = 'Angka meter kini tidak boleh kurang dari 0.';
    } elseif ($formData['meter_kini'] < $formData['meter_lalu']) {
        $errors[] = 'Angka meter kini (' . formatAngkaMeter($formData['meter_kini']) . ') tidak boleh lebih kecil dari meter lalu (' . formatAngkaMeter($formData['meter_lalu']) . ').';
    }

    // Pastikan pelanggan aktif
    $pelanggan = null;
    if ($formData['pelanggan_id'] > 0) {
        $stmtP = $pdo->prepare("SELECT id, nomor_pelanggan, nama_pelanggan, status FROM pelanggan WHERE id = ?");
        $stmtP->execute([$formData['pelanggan_id']]);
        $pelanggan = $stmtP->fetch();
        if (!$pelanggan) {
            $errors[] = 'Data pelanggan tidak ditemukan.';
        } elseif ($pelanggan['status'] !== 'aktif') {
            $errors[] = 'Pelanggan ' . e($pelanggan['nama_pelanggan']) . ' berstatus nonaktif. Hanya pelanggan aktif yang dapat dicatat meternya.';
        }
    }

    // Cek duplikasi periode untuk pelanggan ini
    if (empty($errors)) {
        $stmtDup = $pdo->prepare(
            "SELECT id, nomor_pencatatan FROM pencatatan_meter
             WHERE pelanggan_id = ? AND periode_bulan = ? AND periode_tahun = ?"
        );
        $stmtDup->execute([$formData['pelanggan_id'], $formData['periode_bulan'], $formData['periode_tahun']]);
        $dup = $stmtDup->fetch();
        if ($dup) {
            $errors[] = 'Pencatatan meter untuk pelanggan ini pada periode ' . formatPeriode($formData['periode_bulan'], $formData['periode_tahun']) . ' sudah pernah diinput (' . e($dup['nomor_pencatatan']) . ').';
        }
    }

    // Simpan data jika tidak ada error
    if (empty($errors)) {
        $pemakaian = round((float)$formData['meter_kini'] - (float)$formData['meter_lalu'], 2);
        $nomorPencatatan = generateNomorPencatatan($pdo, $formData['periode_bulan'], $formData['periode_tahun']);

        $stmtInsert = $pdo->prepare(
            "INSERT INTO pencatatan_meter (
                nomor_pencatatan, pelanggan_id, periode_bulan, periode_tahun,
                tanggal_catat, meter_lalu, meter_kini, pemakaian,
                petugas_id, catatan, status_koreksi
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0)"
        );

        $stmtInsert->execute([
            $nomorPencatatan,
            $formData['pelanggan_id'],
            $formData['periode_bulan'],
            $formData['periode_tahun'],
            $formData['tanggal_catat'],
            $formData['meter_lalu'],
            $formData['meter_kini'],
            $pemakaian,
            $currentUser['id'],
            $formData['catatan'] ?: null,
        ]);

        logActivity(
            $pdo,
            'Catat Meter',
            "Mencatat meter $nomorPencatatan untuk {$pelanggan['nomor_pelanggan']} - {$pelanggan['nama_pelanggan']} (Pemakaian: $pemakaian m³)"
        );

        setFlash('success', "Pencatatan meter berhasil disimpan dengan nomor $nomorPencatatan (Pemakaian: " . formatM3($pemakaian) . ").");
        redirect(BASE_URL . '/meter/index.php');
    }
}

// Ambil daftar pelanggan aktif untuk dropdown
$stmtListP = $pdo->query(
    "SELECT p.id, p.nomor_pelanggan, p.nama_pelanggan, p.alamat, g.nama_golongan, g.kode_golongan
     FROM pelanggan p
     LEFT JOIN golongan_tarif g ON g.id = p.golongan_id
     WHERE p.status = 'aktif'
     ORDER BY p.nomor_pelanggan ASC"
);
$daftarPelanggan = $stmtListP->fetchAll();

$pageTitle   = 'Catat Meter Baru';
$breadcrumbs = [
    ['label' => 'Operasional', 'url' => '#'],
    ['label' => 'Pencatatan Meter', 'url' => BASE_URL . '/meter/index.php'],
    ['label' => 'Catat Meter Baru', 'url' => BASE_URL . '/meter/tambah.php']
];

require_once __DIR__ . '/../includes/header.php';
?>

<!-- Page Header -->
<div class="page-header">
  <div>
    <h1 class="page-title"><i class="bi bi-plus-circle me-2 text-primary"></i>Catat Meter Baru</h1>
    <p class="page-subtitle">Input angka meter air pelanggan untuk perhitungan pemakaian bulanan</p>
  </div>
  <div>
    <a href="<?= BASE_URL ?>/meter/index.php" class="btn btn-outline-secondary">
      <i class="bi bi-arrow-left me-1"></i>Kembali ke Daftar
    </a>
  </div>
</div>

<?php if (!empty($errors)): ?>
  <div class="alert alert-danger alert-dismissible fade show mb-4" role="alert">
    <div class="d-flex align-items-center mb-1">
      <i class="bi bi-exclamation-triangle-fill fs-5 me-2"></i>
      <strong>Terjadi Kesalahan:</strong>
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
  <!-- Kolom Formulir -->
  <div class="col-lg-8">
    <div class="card shadow-sm border-0">
      <div class="card-header bg-white border-bottom py-3">
        <h5 class="card-title mb-0 text-dark fw-bold">
          <i class="bi bi-pencil-square me-2 text-primary"></i>Formulir Pencatatan Meter
        </h5>
      </div>
      <div class="card-body p-4">
        <form method="POST" action="<?= BASE_URL ?>/meter/tambah.php" id="formCatatMeter" novalidate>
          <?= csrfField() ?>

          <!-- 1. Pilih Pelanggan -->
          <div class="mb-3">
            <label for="pelanggan_id" class="form-label fw-semibold">
              Pilih Pelanggan <span class="text-danger">*</span>
            </label>
            <select name="pelanggan_id" id="pelanggan_id" class="form-select" required>
              <option value="">-- Pilih Nomor Pelanggan / Nama --</option>
              <?php foreach ($daftarPelanggan as $dp): ?>
                <option value="<?= $dp['id'] ?>"
                        data-nomor="<?= e($dp['nomor_pelanggan']) ?>"
                        data-nama="<?= e($dp['nama_pelanggan']) ?>"
                        data-alamat="<?= e($dp['alamat']) ?>"
                        data-golongan="<?= e($dp['kode_golongan'] . ' - ' . $dp['nama_golongan']) ?>"
                        <?= $formData['pelanggan_id'] === (int)$dp['id'] ? 'selected' : '' ?>>
                  <?= e($dp['nomor_pelanggan']) ?> &mdash; <?= e($dp['nama_pelanggan']) ?> (<?= e($dp['kode_golongan']) ?>)
                </option>
              <?php endforeach; ?>
            </select>
            <div id="infoPelangganAjax" class="form-text text-muted mt-1">
              Pilih pelanggan untuk memuat data meter periode sebelumnya secara otomatis.
            </div>
          </div>

          <!-- 2. Periode Bulan & Tahun -->
          <div class="row g-3 mb-3">
            <div class="col-md-6">
              <label for="periode_bulan" class="form-label fw-semibold">
                Periode Bulan <span class="text-danger">*</span>
              </label>
              <select name="periode_bulan" id="periode_bulan" class="form-select" required>
                <?php foreach (NAMA_BULAN as $blnNum => $blnNama): ?>
                  <option value="<?= $blnNum ?>" <?= $formData['periode_bulan'] === $blnNum ? 'selected' : '' ?>>
                    <?= $blnNama ?> (Bulan <?= $blnNum ?>)
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-6">
              <label for="periode_tahun" class="form-label fw-semibold">
                Periode Tahun <span class="text-danger">*</span>
              </label>
              <input type="number" name="periode_tahun" id="periode_tahun" class="form-control"
                     min="2020" max="2099" value="<?= e($formData['periode_tahun']) ?>" required>
            </div>
          </div>

          <!-- 3. Tanggal Catat & Petugas -->
          <div class="row g-3 mb-3">
            <div class="col-md-6">
              <label for="tanggal_catat" class="form-label fw-semibold">
                Tanggal Catat Meter <span class="text-danger">*</span>
              </label>
              <input type="date" name="tanggal_catat" id="tanggal_catat" class="form-control"
                     value="<?= e($formData['tanggal_catat']) ?>" required>
            </div>
            <div class="col-md-6">
              <label class="form-label fw-semibold">Petugas Pencatat</label>
              <div class="input-group">
                <span class="input-group-text bg-light text-muted"><i class="bi bi-person-badge"></i></span>
                <input type="text" class="form-control bg-light" value="<?= e($currentUser['nama_lengkap']) ?>" readonly>
              </div>
              <div class="form-text text-muted">Sesuai dengan akun login saat ini.</div>
            </div>
          </div>

          <hr class="my-4">

          <!-- 4. Meter Lalu & Meter Kini -->
          <div class="row g-3 mb-3">
            <div class="col-md-6">
              <label for="meter_lalu" class="form-label fw-semibold text-secondary">
                <i class="bi bi-clock-history me-1"></i>Meter Sebelumnya (m³) <span class="text-danger">*</span>
              </label>
              <div class="input-group">
                <input type="number" step="0.01" min="0" name="meter_lalu" id="meter_lalu" class="form-control font-monospace fw-bold"
                       value="<?= htmlspecialchars((string)number_format((float)$formData['meter_lalu'], 2, '.', '')) ?>" required>
                <span class="input-group-text">m³</span>
              </div>
              <div id="meterLaluInfo" class="form-text text-muted small mt-1">
                Otomatis diisi dari periode lalu jika ada, atau dapat diketik manual.
              </div>
            </div>

            <div class="col-md-6">
              <label for="meter_kini" class="form-label fw-semibold text-primary">
                <i class="bi bi-speedometer2 me-1"></i>Angka Meter Saat Ini (m³) <span class="text-danger">*</span>
              </label>
              <div class="input-group">
                <input type="number" step="0.01" min="0" name="meter_kini" id="meter_kini"
                       class="form-control font-monospace fw-bold border-primary"
                       placeholder="0.00" value="<?= $formData['meter_kini'] !== '' ? htmlspecialchars((string)$formData['meter_kini']) : '' ?>" required autofocus>
                <span class="input-group-text bg-primary text-white">m³</span>
              </div>
              <div id="meter_warning" class="form-text mt-1"></div>
            </div>
          </div>

          <!-- 5. Perhitungan Pemakaian (Display) -->
          <div class="p-3 mb-3 rounded-3 border bg-light">
            <div class="d-flex justify-content-between align-items-center">
              <div>
                <span class="text-muted fw-semibold small text-uppercase d-block">Estimasi Pemakaian Air:</span>
                <span class="fs-4 fw-bold font-monospace text-primary" id="pemakaian_display">0,00 m³</span>
              </div>
              <div id="badgeStatusPemakaian">
                <span class="badge bg-secondary">Menunggu Input</span>
              </div>
            </div>
            <div id="pemakaianAlertText" class="small mt-2" style="display:none;"></div>
          </div>

          <!-- 6. Catatan -->
          <div class="mb-4">
            <label for="catatan" class="form-label fw-semibold">Catatan Lapangan (Opsional)</label>
            <textarea name="catatan" id="catatan" class="form-control" rows="3"
                      placeholder="Contoh: Meter tertutup lumpur, pipa bocor sebelum meter, rumah kosong, dll."><?= e($formData['catatan']) ?></textarea>
          </div>

          <!-- Tombol Aksi -->
          <div class="d-flex justify-content-end gap-2">
            <a href="<?= BASE_URL ?>/meter/index.php" class="btn btn-secondary">
              <i class="bi bi-x-circle me-1"></i>Batal
            </a>
            <button type="submit" id="btnSimpan" class="btn btn-primary px-4">
              <i class="bi bi-check-circle me-1"></i>Simpan Pencatatan
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>

  <!-- Kolom Info & Bantuan -->
  <div class="col-lg-4">
    <!-- Ringkasan Pelanggan -->
    <div class="card shadow-sm border-0 mb-4" id="boxRingkasanPelanggan">
      <div class="card-header bg-white border-bottom py-3">
        <h6 class="card-title mb-0 fw-bold text-dark">
          <i class="bi bi-person-lines-fill me-2 text-primary"></i>Ringkasan Pelanggan
        </h6>
      </div>
      <div class="card-body">
        <div id="emptyPelangganInfo" class="text-center py-4 text-muted">
          <i class="bi bi-person-x fs-1 opacity-25 d-block mb-2"></i>
          <p class="small mb-0">Silakan pilih pelanggan di form untuk melihat informasi rincian.</p>
        </div>
        <div id="detailPelangganContent" style="display:none;">
          <table class="table table-sm table-borderless mb-0">
            <tr>
              <td class="text-muted small ps-0" style="width: 35%;">No. Pelanggan:</td>
              <td class="fw-bold font-monospace ps-0" id="infoNoPelanggan">-</td>
            </tr>
            <tr>
              <td class="text-muted small ps-0">Nama:</td>
              <td class="fw-semibold ps-0" id="infoNamaPelanggan">-</td>
            </tr>
            <tr>
              <td class="text-muted small ps-0">Golongan:</td>
              <td class="ps-0"><span class="badge bg-primary-subtle text-primary border" id="infoGolongan">-</span></td>
            </tr>
            <tr>
              <td class="text-muted small ps-0">Alamat:</td>
              <td class="small ps-0" id="infoAlamat">-</td>
            </tr>
            <tr>
              <td class="text-muted small ps-0">Histori Meter:</td>
              <td class="small ps-0 text-success fw-medium" id="infoHistori">-</td>
            </tr>
          </table>
        </div>
      </div>
    </div>

    <!-- Petunjuk Pencatatan -->
    <div class="card shadow-sm border-0">
      <div class="card-header bg-white border-bottom py-3">
        <h6 class="card-title mb-0 fw-bold text-dark">
          <i class="bi bi-info-circle me-2 text-info"></i>Petunjuk Petugas
        </h6>
      </div>
      <div class="card-body small text-muted">
        <ul class="ps-3 mb-0">
          <li class="mb-2">Pastikan membaca seluruh angka pada meter fisik secara teliti, termasuk pecahan desimal jika ada.</li>
          <li class="mb-2"><strong>Meter kini</strong> tidak boleh bernilai lebih kecil dari <strong>meter lalu</strong>.</li>
          <li class="mb-2">Jika pemakaian melebihi <strong>50 m³</strong> atau lonjakan sangat tinggi (<strong>&gt;100 m³</strong>), verifikasi kembali angka meter dan sertakan catatan lapangan.</li>
          <li class="mb-0">Pencatatan meter hanya bisa disimpan satu kali untuk setiap periode bulan dan tahun per pelanggan.</li>
        </ul>
      </div>
    </div>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const pelangganSelect = document.getElementById('pelanggan_id');
    const bulanSelect     = document.getElementById('periode_bulan');
    const tahunInput      = document.getElementById('periode_tahun');
    const meterLaluInput  = document.getElementById('meter_lalu');
    const meterKiniInput  = document.getElementById('meter_kini');
    const pemakaianDisp   = document.getElementById('pemakaian_display');
    const warningEl       = document.getElementById('meter_warning');
    const badgeStatus     = document.getElementById('badgeStatusPemakaian');
    const alertText       = document.getElementById('pemakaianAlertText');
    const btnSimpan       = document.getElementById('btnSimpan');
    const form            = document.getElementById('formCatatMeter');

    const emptyInfo       = document.getElementById('emptyPelangganInfo');
    const detailContent   = document.getElementById('detailPelangganContent');
    const infoNo          = document.getElementById('infoNoPelanggan');
    const infoNama        = document.getElementById('infoNamaPelanggan');
    const infoGol         = document.getElementById('infoGolongan');
    const infoAlamat      = document.getElementById('infoAlamat');
    const infoHistori     = document.getElementById('infoHistori');
    const meterLaluInfo   = document.getElementById('meterLaluInfo');

    function updatePelangganCard() {
        const selected = pelangganSelect.options[pelangganSelect.selectedIndex];
        if (selected && selected.value) {
            emptyInfo.style.display = 'none';
            detailContent.style.display = 'block';
            infoNo.textContent = selected.dataset.nomor || '-';
            infoNama.textContent = selected.dataset.nama || '-';
            infoGol.textContent = selected.dataset.golongan || '-';
            infoAlamat.textContent = selected.dataset.alamat || '-';
        } else {
            emptyInfo.style.display = 'block';
            detailContent.style.display = 'none';
        }
    }

    function hitungPemakaian() {
        const lalu = parseFloat(meterLaluInput.value) || 0;
        const kiniStr = meterKiniInput.value.trim();

        if (kiniStr === '') {
            pemakaianDisp.textContent = '0,00 m³';
            pemakaianDisp.className = 'fs-4 fw-bold font-monospace text-muted';
            badgeStatus.innerHTML = '<span class="badge bg-secondary">Menunggu Input</span>';
            warningEl.textContent = '';
            alertText.style.display = 'none';
            return;
        }

        const kini = parseFloat(kiniStr) || 0;
        const diff = (kini - lalu);

        pemakaianDisp.textContent = diff.toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' m³';

        if (diff < 0) {
            pemakaianDisp.className = 'fs-4 fw-bold font-monospace text-danger';
            warningEl.innerHTML = '<span class="text-danger fw-semibold"><i class="bi bi-x-circle me-1"></i>Angka meter kini tidak boleh lebih kecil dari meter lalu!</span>';
            badgeStatus.innerHTML = '<span class="badge bg-danger">Tidak Valid</span>';
            alertText.style.display = 'block';
            alertText.className = 'small mt-2 text-danger fw-medium';
            alertText.innerHTML = '<i class="bi bi-exclamation-octagon me-1"></i>Angka meter saat ini lebih rendah dari meter sebelumnya (' + lalu.toFixed(2) + ' m³). Periksa kembali angka meter!';
        } else if (diff > 100) {
            pemakaianDisp.className = 'fs-4 fw-bold font-monospace text-danger';
            warningEl.innerHTML = '<span class="text-warning-emphasis fw-semibold"><i class="bi bi-exclamation-triangle-fill me-1 text-warning"></i>Pemakaian sangat tinggi (&gt; 100 m³). Pastikan angka meter benar!</span>';
            badgeStatus.innerHTML = '<span class="badge bg-danger">Lonjakan Ekstrem</span>';
            alertText.style.display = 'block';
            alertText.className = 'small mt-2 text-danger';
            alertText.innerHTML = '<i class="bi bi-exclamation-triangle-fill me-1"></i>Perhatian: Pemakaian mencapai ' + diff.toFixed(2) + ' m³. Berpotensi memicu tagihan yang sangat besar.';
        } else if (diff > 50) {
            pemakaianDisp.className = 'fs-4 fw-bold font-monospace text-warning-emphasis';
            warningEl.innerHTML = '<span class="text-warning-emphasis"><i class="bi bi-exclamation-triangle me-1"></i>Pemakaian di atas normal (&gt; 50 m³).</span>';
            badgeStatus.innerHTML = '<span class="badge bg-warning text-dark">Pemakaian Tinggi</span>';
            alertText.style.display = 'block';
            alertText.className = 'small mt-2 text-warning-emphasis';
            alertText.innerHTML = '<i class="bi bi-info-circle me-1"></i>Pemakaian berada di atas ambang batas 50 m³.';
        } else {
            pemakaianDisp.className = 'fs-4 fw-bold font-monospace text-primary';
            warningEl.textContent = '';
            badgeStatus.innerHTML = '<span class="badge bg-success">Normal</span>';
            alertText.style.display = 'none';
        }
    }

    function fetchMeterLalu() {
        const pid   = pelangganSelect.value;
        const bulan = bulanSelect.value;
        const tahun = tahunInput.value;

        updatePelangganCard();

        if (!pid || !bulan || !tahun) {
            return;
        }

        meterLaluInfo.innerHTML = '<span class="text-primary"><i class="spinner-border spinner-border-sm me-1"></i>Mengambil data meter lalu...</span>';

        fetch(BASE_URL + '/meter/ajax_meter_lalu.php?pelanggan_id=' + pid + '&bulan=' + bulan + '&tahun=' + tahun)
            .then(res => res.json())
            .then(data => {
                if (data.meter_kini !== undefined) {
                    meterLaluInput.value = parseFloat(data.meter_kini).toFixed(2);
                    meterLaluInfo.innerHTML = '<i class="bi bi-check2-circle text-success me-1"></i>' + (data.message || 'Data meter lalu berhasil dimuat.');
                    if (infoHistori) {
                        infoHistori.textContent = parseFloat(data.meter_kini).toFixed(2) + ' m³ (' + (data.source === 'previous_month' ? 'Bulan Sebelumnya' : (data.source === 'latest_prior' ? 'Pencatatan Terakhir' : 'Baru')) + ')';
                    }
                    hitungPemakaian();
                }
            })
            .catch(err => {
                meterLaluInfo.innerHTML = '<span class="text-danger"><i class="bi bi-exclamation-circle me-1"></i>Gagal mengambil data meter lalu via AJAX.</span>';
            });
    }

    pelangganSelect.addEventListener('change', fetchMeterLalu);
    bulanSelect.addEventListener('change', fetchMeterLalu);
    tahunInput.addEventListener('change', fetchMeterLalu);
    meterLaluInput.addEventListener('input', hitungPemakaian);
    meterKiniInput.addEventListener('input', hitungPemakaian);

    form.addEventListener('submit', function(e) {
        const lalu = parseFloat(meterLaluInput.value) || 0;
        const kini = parseFloat(meterKiniInput.value) || 0;
        if (kini < lalu) {
            e.preventDefault();
            alert('Meter kini (' + kini.toFixed(2) + ' m³) tidak boleh lebih kecil dari meter lalu (' + lalu.toFixed(2) + ' m³)!');
            meterKiniInput.focus();
            return false;
        }
        if (kini - lalu > 100) {
            if (!confirm('Peringatan: Pemakaian air sangat tinggi (' + (kini - lalu).toFixed(2) + ' m³). Apakah Anda yakin angka meter sudah benar?')) {
                e.preventDefault();
                return false;
            }
        }
    });

    // Inisialisasi awal jika ada nilai default
    updatePelangganCard();
    if (pelangganSelect.value) {
        fetchMeterLalu();
    } else {
        hitungPemakaian();
    }
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
