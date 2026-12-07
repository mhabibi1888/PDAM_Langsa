<?php
/**
 * Modul Pelanggan - Daftar Pelanggan
 * Sistem Monitoring PDAM Tirta Keumueneng Kota Langsa
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

requireLogin();

$pdo = getDB();

// ─── Filter & Pencarian ────────────────────────────────────────────────────────
$q           = trim($_GET['q'] ?? '');
$status      = trim($_GET['status'] ?? '');
$golongan_id = (int)($_GET['golongan_id'] ?? 0);

// Ambil daftar golongan untuk dropdown filter
$stmtGol = $pdo->query("SELECT id, kode_golongan, nama_golongan FROM golongan_tarif ORDER BY kode_golongan ASC");
$golonganList = $stmtGol->fetchAll();

// ─── Susun Query dengan Filter ────────────────────────────────────────────────
$where  = [];
$params = [];

if ($q !== '') {
    $where[]  = "(p.nama_pelanggan LIKE ? OR p.nomor_pelanggan LIKE ? OR p.no_telepon LIKE ? OR p.alamat LIKE ? OR CAST(p.id AS CHAR) = ?)";
    $term     = '%' . $q . '%';
    $params[] = $term;
    $params[] = $term;
    $params[] = $term;
    $params[] = $term;
    $params[] = $q;
}

if ($status !== '' && in_array($status, ['aktif', 'nonaktif'], true)) {
    $where[]  = "p.status = ?";
    $params[] = $status;
}

if ($golongan_id > 0) {
    $where[]  = "p.golongan_id = ?";
    $params[] = $golongan_id;
}

$whereSql = !empty($where) ? ' WHERE ' . implode(' AND ', $where) : '';

// ─── Pagination & Hitung Total ────────────────────────────────────────────────
$countQuery = "SELECT COUNT(*) FROM pelanggan p" . $whereSql;
$pag        = getPagination($pdo, $countQuery, $params, 15);

// ─── Ambil Data Pelanggan ─────────────────────────────────────────────────────
$sql = "SELECT p.*, g.kode_golongan, g.nama_golongan
        FROM pelanggan p
        JOIN golongan_tarif g ON g.id = p.golongan_id
        {$whereSql}
        ORDER BY p.id DESC
        LIMIT " . (int)$pag['perPage'] . " OFFSET " . (int)$pag['offset'];

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$pelangganList = $stmt->fetchAll();

// ─── Statistik Cepat Seluruh Pelanggan ────────────────────────────────────────
$statStmt = $pdo->query(
    "SELECT
        COUNT(*) AS total,
        COALESCE(SUM(status = 'aktif'), 0) AS total_aktif,
        COALESCE(SUM(status = 'nonaktif'), 0) AS total_nonaktif
     FROM pelanggan"
);
$stats = $statStmt->fetch();

// ─── Setup Halaman ────────────────────────────────────────────────────────────
$pageTitle   = 'Data Pelanggan';
$breadcrumbs = [
    ['label' => 'Data Pelanggan']
];

require_once __DIR__ . '/../includes/header.php';
?>

<!-- Page Header -->
<div class="page-header">
  <div>
    <h1 class="page-title"><i class="bi bi-people-fill text-primary me-2"></i>Data Pelanggan</h1>
    <p class="page-subtitle">Kelola informasi dan sambungan air pelanggan PDAM Tirta Keumueneng Kota Langsa</p>
  </div>
  <div class="d-flex gap-2 flex-wrap">
    <a href="<?= BASE_URL ?>/pelanggan/import.php" class="btn btn-outline-primary">
      <i class="bi bi-upload"></i> Import Excel
    </a>
    <a href="<?= BASE_URL ?>/pelanggan/export.php?<?= e(http_build_query($_GET)) ?>" class="btn btn-outline-success">
      <i class="bi bi-file-earmark-excel-fill"></i> Export CSV
    </a>
    <a href="<?= BASE_URL ?>/pelanggan/tambah.php" class="btn btn-primary">
      <i class="bi bi-person-plus-fill"></i> Tambah Pelanggan
    </a>
  </div>
</div>

<!-- Stat Cards -->
<div class="row g-3 mb-4">
  <div class="col-sm-6 col-xl-4">
    <div class="stat-card stat-blue">
      <div class="stat-icon">
        <i class="bi bi-people"></i>
      </div>
      <div>
        <div class="stat-value"><?= number_format((int)$stats['total']) ?></div>
        <div class="stat-label">Total Pelanggan Terdaftar</div>
      </div>
    </div>
  </div>
  <div class="col-sm-6 col-xl-4">
    <div class="stat-card stat-green">
      <div class="stat-icon">
        <i class="bi bi-person-check-fill"></i>
      </div>
      <div>
        <div class="stat-value"><?= number_format((int)$stats['total_aktif']) ?></div>
        <div class="stat-label">Pelanggan Aktif</div>
      </div>
    </div>
  </div>
  <div class="col-sm-6 col-xl-4">
    <div class="stat-card stat-red">
      <div class="stat-icon">
        <i class="bi bi-person-x-fill"></i>
      </div>
      <div>
        <div class="stat-value"><?= number_format((int)$stats['total_nonaktif']) ?></div>
        <div class="stat-label">Pelanggan Nonaktif</div>
      </div>
    </div>
  </div>
</div>

<!-- Card Tabel Pelanggan -->
<div class="card">
  <!-- Filter Bar -->
  <form method="GET" action="<?= BASE_URL ?>/pelanggan/index.php" id="filterPelangganForm" class="filter-bar">
    <div class="flex-grow-1" style="min-width: 220px;">
      <label class="form-label mb-1" for="filterSearch">Pencarian</label>
      <div class="input-group input-group-sm">
        <input type="text"
               class="form-control"
               id="filterSearch"
               name="q"
               value="<?= e($q) ?>"
               placeholder="ID, Nama, No. Pelanggan, Telp...">
        <button type="submit" class="btn btn-primary" title="Cari">
          <i class="bi bi-search me-1"></i>Cari
        </button>
      </div>
    </div>

    <div>
      <label class="form-label mb-1" for="filterStatus">Status</label>
      <select class="form-select form-select-sm" id="filterStatus" name="status">
        <option value="">Semua Status</option>
        <option value="aktif" <?= $status === 'aktif' ? 'selected' : '' ?>>Aktif</option>
        <option value="nonaktif" <?= $status === 'nonaktif' ? 'selected' : '' ?>>Nonaktif</option>
      </select>
    </div>

    <div>
      <label class="form-label mb-1" for="filterGolongan">Golongan</label>
      <select class="form-select form-select-sm" id="filterGolongan" name="golongan_id">
        <option value="">Semua Golongan</option>
        <?php foreach ($golonganList as $g): ?>
          <option value="<?= $g['id'] ?>" <?= $golongan_id === (int)$g['id'] ? 'selected' : '' ?>>
            <?= e($g['kode_golongan']) ?> - <?= e($g['nama_golongan']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="d-flex gap-2">
      <button type="submit" class="btn btn-primary btn-sm">
        <i class="bi bi-funnel-fill"></i> Filter
      </button>
      <?php if ($q !== '' || $status !== '' || $golongan_id > 0): ?>
        <a href="<?= BASE_URL ?>/pelanggan/index.php" class="btn btn-outline-secondary btn-sm" title="Reset Filter">
          <i class="bi bi-x-circle"></i> Reset
        </a>
      <?php endif; ?>
    </div>
  </form>

  <!-- Info Hasil Filter -->
  <div class="px-3 py-2 bg-light border-bottom d-flex justify-content-between align-items-center flex-wrap gap-2 text-muted" style="font-size: .78rem;">
    <div>
      Ditemukan <strong><?= number_format($pag['total']) ?></strong> pelanggan
      <?php if ($q !== '' || $status !== '' || $golongan_id > 0): ?>
        <span class="badge bg-primary-subtle text-primary ms-1">Tersaring</span>
      <?php endif; ?>
    </div>
    <div>
      Halaman <strong><?= $pag['page'] ?></strong> dari <strong><?= $pag['pages'] ?></strong>
    </div>
  </div>

  <!-- Tabel Data -->
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead>
        <tr>
          <th style="width: 50px;" class="text-center">No</th>
          <th style="width: 140px;">Nomor Pelanggan</th>
          <th>Nama Pelanggan</th>
          <th>Alamat</th>
          <th style="width: 110px;">Golongan</th>
          <th style="width: 110px;">Tgl Pasang</th>
          <th style="width: 100px;" class="text-center">Status</th>
          <th style="width: 130px;" class="text-center">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($pelangganList)): ?>
          <tr>
            <td colspan="8">
              <div class="empty-state py-5">
                <i class="bi bi-people empty-icon"></i>
                <h6>Tidak Ada Data Pelanggan</h6>
                <p class="text-muted">
                  <?= ($q !== '' || $status !== '' || $golongan_id > 0)
                      ? 'Tidak ada pelanggan yang sesuai dengan kriteria filter.'
                      : 'Belum ada data pelanggan yang tersimpan dalam sistem.' ?>
                </p>
                <?php if ($q !== '' || $status !== '' || $golongan_id > 0): ?>
                  <a href="<?= BASE_URL ?>/pelanggan/index.php" class="btn btn-sm btn-outline-primary mt-2">
                    <i class="bi bi-arrow-counterclockwise me-1"></i> Reset Filter
                  </a>
                <?php else: ?>
                  <a href="<?= BASE_URL ?>/pelanggan/tambah.php" class="btn btn-sm btn-primary mt-2">
                    <i class="bi bi-person-plus-fill me-1"></i> Tambah Pelanggan Baru
                  </a>
                <?php endif; ?>
              </div>
            </td>
          </tr>
        <?php else: ?>
          <?php foreach ($pelangganList as $index => $p): ?>
            <?php
              $no = $pag['offset'] + $index + 1;
              $alamatSingkat = (mb_strlen($p['alamat']) > 40)
                  ? mb_substr($p['alamat'], 0, 37) . '...'
                  : $p['alamat'];
            ?>
            <tr>
              <td class="text-center text-muted"><?= $no ?></td>
              <td>
                <a href="<?= BASE_URL ?>/pelanggan/detail.php?id=<?= $p['id'] ?>"
                   class="fw-semibold text-primary font-monospace">
                  <?= e($p['nomor_pelanggan']) ?>
                </a>
              </td>
              <td>
                <div class="d-flex align-items-center gap-2">
                  <span class="avatar-initial" style="width:28px;height:28px;font-size:.75rem;">
                    <?= strtoupper(mb_substr($p['nama_pelanggan'], 0, 1)) ?>
                  </span>
                  <div>
                    <a href="<?= BASE_URL ?>/pelanggan/detail.php?id=<?= $p['id'] ?>"
                       class="text-dark fw-medium text-decoration-none">
                      <?= e($p['nama_pelanggan']) ?>
                    </a>
                    <?php if (!empty($p['no_telepon'])): ?>
                      <div class="text-muted" style="font-size: .72rem;">
                        <i class="bi bi-telephone me-1"></i><?= e($p['no_telepon']) ?>
                      </div>
                    <?php endif; ?>
                  </div>
                </div>
              </td>
              <td>
                <span title="<?= e($p['alamat']) ?>" style="cursor: default;">
                  <?= e($alamatSingkat) ?>
                </span>
              </td>
              <td>
                <span class="badge bg-primary-subtle text-primary border border-primary-subtle"
                      title="<?= e($p['nama_golongan']) ?>">
                  <?= e($p['kode_golongan']) ?>
                </span>
              </td>
              <td><?= formatTanggal($p['tanggal_pasang']) ?></td>
              <td class="text-center"><?= badgeStatus($p['status']) ?></td>
              <td class="text-center">
                <div class="btn-group btn-group-sm" role="group">
                  <a href="<?= BASE_URL ?>/pelanggan/detail.php?id=<?= $p['id'] ?>"
                     class="btn btn-outline-primary btn-icon"
                     title="Lihat Detail">
                    <i class="bi bi-eye"></i>
                  </a>
                  <a href="<?= BASE_URL ?>/pelanggan/edit.php?id=<?= $p['id'] ?>"
                     class="btn btn-outline-warning btn-icon"
                     title="Edit Pelanggan">
                    <i class="bi bi-pencil-square"></i>
                  </a>
                  <form method="POST"
                        action="<?= BASE_URL ?>/pelanggan/hapus.php"
                        class="d-inline"
                        onsubmit="return confirm('Apakah Anda yakin ingin menghapus pelanggan <?= e(addslashes($p['nama_pelanggan'])) ?> (<?= e($p['nomor_pelanggan']) ?>)?');">
                    <?= csrfField() ?>
                    <input type="hidden" name="id" value="<?= $p['id'] ?>">
                    <button type="submit"
                            class="btn btn-outline-danger btn-icon"
                            title="Hapus Pelanggan">
                      <i class="bi bi-trash"></i>
                    </button>
                  </form>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>

  <!-- Card Footer: Pagination -->
  <?php if ($pag['pages'] > 1): ?>
    <div class="card-footer d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div class="text-muted" style="font-size: .78rem;">
        Menampilkan <?= count($pelangganList) ?> dari <?= number_format($pag['total']) ?> pelanggan
      </div>
      <div>
        <?= renderPagination($pag) ?>
      </div>
    </div>
  <?php endif; ?>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
  const form = document.getElementById('filterPelangganForm');
  const searchInput = document.getElementById('filterSearch');
  if (!form || !searchInput) return;

  if (searchInput.value.trim() !== '') {
    searchInput.focus();
    const len = searchInput.value.length;
    searchInput.setSelectionRange(len, len);
  }

  let debounceTimer;
  searchInput.addEventListener('input', function () {
    clearTimeout(debounceTimer);
    debounceTimer = setTimeout(function () {
      form.submit();
    }, 450);
  });

  form.querySelectorAll('select').forEach(function (sel) {
    sel.addEventListener('change', function () {
      form.submit();
    });
  });
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
