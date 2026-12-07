<?php
/**
 * Laporan Data Pelanggan
 * Sistem Monitoring PDAM Tirta Keumueneng Kota Langsa
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

requireLogin();

$pdo = getDB();

// ─── Filter & Parameter ──────────────────────────────────────────────────────
$status     = trim($_GET['status'] ?? '');
$golonganId = !empty($_GET['golongan_id']) ? (int)$_GET['golongan_id'] : 0;
$search     = trim($_GET['search'] ?? '');

// Daftar Golongan untuk Dropdown Filter
$stmtGol = $pdo->query("SELECT id, kode_golongan, nama_golongan FROM golongan_tarif ORDER BY kode_golongan ASC");
$daftarGolongan = $stmtGol->fetchAll();

// Bangun Klausa WHERE
$where = ["1=1"];
$params = [];

if ($status === 'aktif' || $status === 'nonaktif') {
    $where[] = "p.status = :status";
    $params[':status'] = $status;
}

if ($golonganId > 0) {
    $where[] = "p.golongan_id = :golongan_id";
    $params[':golongan_id'] = $golonganId;
}

if ($search !== '') {
    $where[] = "(p.nomor_pelanggan LIKE :search1 OR p.nama_pelanggan LIKE :search2 OR p.alamat LIKE :search3)";
    $params[':search1'] = '%' . $search . '%';
    $params[':search2'] = '%' . $search . '%';
    $params[':search3'] = '%' . $search . '%';
}

$whereSql = implode(' AND ', $where);

// ─── Query Data Utama ────────────────────────────────────────────────────────
$sql = "
    SELECT 
        p.*,
        g.kode_golongan,
        g.nama_golongan
    FROM pelanggan p
    JOIN golongan_tarif g ON g.id = p.golongan_id
    WHERE {$whereSql}
    ORDER BY p.nomor_pelanggan ASC
";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

// ─── Ekspor CSV ──────────────────────────────────────────────────────────────
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $headers = [
        'No', 'Nomor Pelanggan', 'Nama Pelanggan', 'Alamat', 
        'No Telepon', 'Kode Golongan', 'Nama Golongan', 'Tanggal Pasang', 'Status'
    ];
    $csvData = [];
    foreach ($rows as $i => $r) {
        $csvData[] = [
            $i + 1,
            $r['nomor_pelanggan'],
            $r['nama_pelanggan'],
            $r['alamat'],
            $r['no_telepon'] ?: '-',
            $r['kode_golongan'],
            $r['nama_golongan'],
            $r['tanggal_pasang'],
            ucfirst($r['status']),
        ];
    }
    exportCSV($headers, $csvData, 'Laporan_Pelanggan_PDAM_' . date('Ymd_His') . '.csv');
}

// ─── Ringkasan Statistik ─────────────────────────────────────────────────────
$stmtSummary = $pdo->query("
    SELECT 
        COUNT(*) AS total,
        SUM(status = 'aktif') AS aktif,
        SUM(status = 'nonaktif') AS nonaktif
    FROM pelanggan
");
$summary = $stmtSummary->fetch();

$pageTitle   = 'Laporan Pelanggan';
$breadcrumbs = [
    ['label' => 'Laporan', 'url' => BASE_URL . '/laporan/index.php'],
    ['label' => 'Data Pelanggan', 'url' => '#'],
];

require_once __DIR__ . '/../includes/header.php';
?>

<!-- Kop Surat Khusus Print -->
<div class="print-header">
  <div style="font-size: 15pt; font-weight: bold; text-transform: uppercase;">
    <?= e(APP_NAME) ?>
  </div>
  <div style="font-size: 11pt; font-weight: 600;"><?= e(APP_SUBTITLE) ?></div>
  <div style="font-size: 9pt; color: #555;">Jl. TM Bahrum No. 1 Kota Langsa, Aceh | Telp: (0641) 21012</div>
  <hr style="border: 2px solid #000; margin: 10px 0 15px;">
  <h4 style="font-size: 13pt; font-weight: bold; text-transform: uppercase; margin: 0 0 5px;">
    Laporan Data Pelanggan
  </h4>
  <div style="font-size: 9pt; color: #555;">
    Kondisi per tanggal: <?= formatTanggal(date('Y-m-d'), true) ?>
  </div>
</div>

<!-- Page Header (Web UI) -->
<div class="page-header no-print">
  <div>
    <h1 class="page-title">Laporan Data Pelanggan</h1>
    <p class="page-subtitle">
      Daftar induk seluruh pelanggan PDAM Tirta Keumueneng berdasarkan status dan golongan tarif.
    </p>
  </div>
  <div class="d-flex align-items-center gap-2">
    <button onclick="window.print()" class="btn btn-outline-secondary">
      <i class="bi bi-printer"></i> Cetak Dokumen
    </button>
    <a href="?<?= http_build_query(array_merge($_GET, ['export' => 'csv'])) ?>" class="btn btn-success">
      <i class="bi bi-file-earmark-spreadsheet"></i> Ekspor CSV
    </a>
  </div>
</div>

<!-- Ringkasan Statistik (Web UI) -->
<div class="row g-3 mb-4 no-print">
  <div class="col-md-4">
    <div class="stat-card stat-blue">
      <div class="stat-icon"><i class="bi bi-people-fill"></i></div>
      <div>
        <div class="stat-value"><?= number_format((int)$summary['total'], 0, ',', '.') ?></div>
        <div class="stat-label">Total Seluruh Pelanggan</div>
      </div>
    </div>
  </div>
  <div class="col-md-4">
    <div class="stat-card stat-green">
      <div class="stat-icon"><i class="bi bi-check-circle-fill"></i></div>
      <div>
        <div class="stat-value"><?= number_format((int)$summary['aktif'], 0, ',', '.') ?></div>
        <div class="stat-label">Pelanggan Aktif</div>
      </div>
    </div>
  </div>
  <div class="col-md-4">
    <div class="stat-card stat-red">
      <div class="stat-icon"><i class="bi bi-x-circle-fill"></i></div>
      <div>
        <div class="stat-value"><?= number_format((int)$summary['nonaktif'], 0, ',', '.') ?></div>
        <div class="stat-label">Pelanggan Nonaktif</div>
      </div>
    </div>
  </div>
</div>

<!-- Kartu Tabel & Filter -->
<div class="card table-card mb-4">
  <!-- Filter Bar (no-print) -->
  <form method="GET" action="" class="filter-bar no-print">
    <div class="me-2">
      <label class="form-label mb-1">Cari</label>
      <input type="text" name="search" class="form-control" placeholder="Nama / No. / Alamat..." value="<?= e($search) ?>">
    </div>

    <div class="me-2">
      <label class="form-label mb-1">Status</label>
      <select name="status" class="form-select">
        <option value="">Semua Status</option>
        <option value="aktif" <?= $status === 'aktif' ? 'selected' : '' ?>>Aktif</option>
        <option value="nonaktif" <?= $status === 'nonaktif' ? 'selected' : '' ?>>Nonaktif</option>
      </select>
    </div>

    <div class="me-2">
      <label class="form-label mb-1">Golongan</label>
      <select name="golongan_id" class="form-select">
        <option value="">Semua Golongan</option>
        <?php foreach ($daftarGolongan as $g): ?>
          <option value="<?= $g['id'] ?>" <?= $golonganId === (int)$g['id'] ? 'selected' : '' ?>>
            <?= e($g['kode_golongan']) ?> - <?= e($g['nama_golongan']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div>
      <button type="submit" class="btn btn-primary">
        <i class="bi bi-funnel"></i> Terapkan Filter
      </button>
      <a href="<?= BASE_URL ?>/laporan/pelanggan.php" class="btn btn-outline-secondary">Reset</a>
    </div>
  </form>

  <!-- Tabel Data Pelanggan -->
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead>
        <tr>
          <th class="text-center" style="width: 45px;">No</th>
          <th>Nomor Pelanggan</th>
          <th>Nama Pelanggan</th>
          <th>Alamat</th>
          <th>Telepon</th>
          <th>Golongan</th>
          <th>Tanggal Pasang</th>
          <th class="text-center">Status</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($rows)): ?>
          <tr>
            <td colspan="8">
              <div class="empty-state">
                <i class="bi bi-people empty-icon"></i>
                <p>Tidak ada data pelanggan yang sesuai dengan kriteria filter.</p>
              </div>
            </td>
          </tr>
        <?php else: ?>
          <?php foreach ($rows as $index => $row): ?>
            <tr>
              <td class="text-center text-muted"><?= $index + 1 ?></td>
              <td class="fw-semibold text-primary"><?= e($row['nomor_pelanggan']) ?></td>
              <td class="fw-semibold text-dark"><?= e($row['nama_pelanggan']) ?></td>
              <td class="small text-muted" style="max-width: 250px;"><?= e($row['alamat']) ?></td>
              <td><?= e($row['no_telepon'] ?: '-') ?></td>
              <td>
                <span class="badge bg-light text-dark border">
                  <?= e($row['kode_golongan']) ?>
                </span>
                <span class="small text-muted ms-1"><?= e($row['nama_golongan']) ?></span>
              </td>
              <td class="small text-muted"><?= formatTanggal($row['tanggal_pasang']) ?></td>
              <td class="text-center">
                <?= badgeStatus($row['status']) ?>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
      <tfoot>
        <tr class="fw-bold bg-light">
          <td colspan="7">Total Hasil Tampilan:</td>
          <td class="text-center"><?= count($rows) ?> Pelanggan</td>
        </tr>
      </tfoot>
    </table>
  </div>
</div>

<!-- Print Footer Signatures (Tampil Hanya Saat Cetak) -->
<div class="d-none d-print-block mt-4" style="page-break-inside: avoid;">
  <div class="row">
    <div class="col-7">
      <p class="small text-muted mb-0">
        Dicetak otomatis dari Sistem Monitoring PDAM Tirta Keumueneng.<br>
        Tanggal cetak: <?= formatTanggal(date('Y-m-d'), true) ?> pukul <?= date('H:i') ?> WIB<br>
        Oleh: <?= e(getCurrentUser()['nama_lengkap']) ?>
      </p>
    </div>
    <div class="col-5 text-center">
      <p class="mb-1">Kota Langsa, <?= formatTanggal(date('Y-m-d'), true) ?></p>
      <p class="fw-bold mb-5">Bagian Hubungan Pelanggan,</p>
      <br><br>
      <p class="fw-bold text-decoration-underline mb-0"><?= e(getCurrentUser()['nama_lengkap']) ?></p>
      <p class="small text-muted">Petugas Administrasi</p>
    </div>
  </div>
</div>

<!-- Disclaimer Note (Web UI) -->
<div class="alert alert-light border text-muted small d-flex align-items-center gap-2 no-print" role="alert">
  <i class="bi bi-info-circle-fill text-primary fs-5"></i>
  <div>
    <strong>Catatan:</strong> Data pelanggan di atas adalah <strong>DATA SIMULASI</strong> PDAM Tirta Keumueneng Kota Langsa yang digunakan untuk tujuan simulasi sistem.
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
