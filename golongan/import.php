<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../vendor/autoload.php';
requireAdmin();

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\IOFactory;

// ─── Template Download ─────────────────────────────────────────────────────────
if (isset($_GET['action']) && $_GET['action'] === 'template') {
    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Template Golongan Tarif');

    $headers = ['kode_golongan','nama_golongan','tarif_blok_1','batas_blok_1','tarif_blok_2','batas_blok_2','tarif_blok_3','biaya_admin','biaya_beban','status','keterangan'];
    foreach ($headers as $colIdx => $header) {
        $sheet->setCellValue([$colIdx + 1, 1], $header);
        $sheet->getStyleByColumnAndRow($colIdx + 1, 1)->getFont()->setBold(true);
        $sheet->getColumnDimensionByColumn($colIdx + 1)->setAutoSize(true);
    }

    // Example rows
    $exampleData = [
        ['RT-1','Rumah Tangga 1','1500.00','10','2500.00','20','3500.00','2500.00','5000.00','aktif','Golongan rumah tangga kecil'],
        ['NI-1','Niaga 1','3000.00','10','4500.00','20','6000.00','5000.00','10000.00','aktif','Golongan niaga umum'],
    ];
    foreach ($exampleData as $rowIdx => $row) {
        foreach ($row as $colIdx => $value) {
            $sheet->setCellValue([$colIdx + 1, $rowIdx + 2], $value);
        }
    }

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="template_golongan_tarif.xlsx"');
    header('Cache-Control: max-age=0');

    $writer = new Xlsx($spreadsheet);
    $writer->save('php://output');
    exit;
}

$pdo = getDB();

$pageTitle = 'Import Data Golongan';
$breadcrumbs = [
    ['label' => 'Dashboard', 'url' => BASE_URL . '/dashboard.php'],
    ['label' => 'Golongan Tarif', 'url' => BASE_URL . '/golongan/index.php'],
    ['label' => 'Import', 'url' => '']
];

$importResults = null;
$allValid = false;
$importSuccess = false;
$totalInserted = 0;

// ─── Process Upload ─────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCSRF($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'Token keamanan CSRF tidak valid atau telah kedaluwarsa. Silakan muat ulang halaman.');
    } else {
        // Step 1: File validation
    if (!isset($_FILES['excel_file']) || $_FILES['excel_file']['error'] !== UPLOAD_ERR_OK) {
        $errorMessages = [
            UPLOAD_ERR_INI_SIZE   => 'Ukuran file melebihi batas server.',
            UPLOAD_ERR_FORM_SIZE  => 'Ukuran file melebihi batas form.',
            UPLOAD_ERR_PARTIAL    => 'File hanya terupload sebagian.',
            UPLOAD_ERR_NO_FILE    => 'Tidak ada file yang dipilih.',
            UPLOAD_ERR_NO_TMP_DIR => 'Folder temporary tidak ditemukan.',
            UPLOAD_ERR_CANT_WRITE => 'Gagal menulis file ke disk.',
            UPLOAD_ERR_EXTENSION  => 'Upload dihentikan oleh ekstensi.',
        ];
        $code = $_FILES['excel_file']['error'] ?? UPLOAD_ERR_NO_FILE;
        setFlash('danger', $errorMessages[$code] ?? 'Gagal mengupload file.');
    } else {
        $file = $_FILES['excel_file'];

        // Validate size (max 5MB)
        if ($file['size'] > 5 * 1024 * 1024) {
            setFlash('danger', 'Ukuran file maksimal 5MB.');
        }
        // Validate extension
        elseif (!in_array(strtolower(pathinfo($file['name'], PATHINFO_EXTENSION)), ['xls', 'xlsx'])) {
            setFlash('danger', 'Format file harus Excel (.xls atau .xlsx).');
        } else {
            // Step 2: Parse Excel
            try {
                $spreadsheet = IOFactory::load($file['tmp_name']);
                $sheet = $spreadsheet->getActiveSheet();
                $rows = $sheet->toArray(null, true, true, false);

                if (count($rows) < 2) {
                    setFlash('danger', 'File Excel kosong atau hanya berisi header.');
                } else {
                    // Parse header
                    $header = array_map(function($h) { return strtolower(trim($h ?? '')); }, $rows[0]);

                    $expectedHeaders = ['kode_golongan','nama_golongan','tarif_blok_1','batas_blok_1','tarif_blok_2','batas_blok_2','tarif_blok_3','biaya_admin','biaya_beban','status','keterangan'];

                    // Validate header columns
                    $missingCols = array_diff($expectedHeaders, $header);
                    if (!empty($missingCols)) {
                        setFlash('danger', 'Kolom berikut tidak ditemukan di file Excel: ' . implode(', ', $missingCols));
                    } else {
                        // Map column positions
                        $colMap = [];
                        foreach ($expectedHeaders as $col) {
                            $colMap[$col] = array_search($col, $header);
                        }

                        // Fetch existing kode_golongan from DB
                        $existingKodes = [];
                        $stmt = $pdo->query("SELECT kode_golongan FROM golongan_tarif");
                        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                            $existingKodes[] = strtoupper(trim($row['kode_golongan']));
                        }

                        // Step 3: Validate each row
                        $importResults = [];
                        $csvKodes = []; // Track duplicates within file
                        $allValid = true;

                        for ($i = 1; $i < count($rows); $i++) {
                            $rowCells = $rows[$i];
                            // Skip completely empty rows
                            $isEmptyRow = true;
                            foreach ($rowCells as $cell) {
                                if ($cell !== null && trim((string)$cell) !== '') {
                                    $isEmptyRow = false;
                                    break;
                                }
                            }
                            if ($isEmptyRow) continue;

                            $rowData = [];
                            foreach ($expectedHeaders as $col) {
                                $idx = $colMap[$col];
                                $rowData[$col] = isset($rowCells[$idx]) ? trim((string)$rowCells[$idx]) : '';
                            }

                            $errors = [];
                            $rowNum = $i + 1; // 1-based, accounting for header

                            // Required: kode_golongan
                            if ($rowData['kode_golongan'] === '') {
                                $errors[] = 'Kode golongan wajib diisi';
                            } else {
                                $kodeUpper = strtoupper($rowData['kode_golongan']);
                                // Check duplicate in DB
                                if (in_array($kodeUpper, $existingKodes)) {
                                    $errors[] = 'Kode golongan sudah ada di database';
                                }
                                // Check duplicate within file
                                if (in_array($kodeUpper, $csvKodes)) {
                                    $errors[] = 'Kode golongan duplikat dalam file';
                                }
                                $csvKodes[] = $kodeUpper;
                            }

                            // Required: nama_golongan
                            if ($rowData['nama_golongan'] === '') {
                                $errors[] = 'Nama golongan wajib diisi';
                            }

                            // Numeric validations for tarif/biaya fields
                            $numericFields = ['tarif_blok_1','tarif_blok_2','tarif_blok_3','biaya_admin','biaya_beban'];
                            foreach ($numericFields as $nf) {
                                if ($rowData[$nf] !== '' && !is_numeric($rowData[$nf])) {
                                    $errors[] = ucfirst(str_replace('_', ' ', $nf)) . ' harus berupa angka';
                                }
                            }

                            // Integer validations for batas fields
                            $intFields = ['batas_blok_1','batas_blok_2'];
                            foreach ($intFields as $inf) {
                                if ($rowData[$inf] !== '' && !ctype_digit(ltrim($rowData[$inf], '0') ?: '0')) {
                                    $errors[] = ucfirst(str_replace('_', ' ', $inf)) . ' harus berupa bilangan bulat';
                                }
                            }

                            // Status validation
                            if ($rowData['status'] !== '' && !in_array(strtolower($rowData['status']), ['aktif', 'nonaktif'])) {
                                $errors[] = 'Status harus "aktif" atau "nonaktif"';
                            }

                            $isValid = empty($errors);
                            if (!$isValid) {
                                $allValid = false;
                            }

                            $importResults[] = [
                                'row'    => $rowNum,
                                'data'   => $rowData,
                                'valid'  => $isValid,
                                'errors' => $errors
                            ];
                        }

                        if (empty($importResults)) {
                            setFlash('danger', 'Tidak ada data yang ditemukan di file Excel.');
                            $importResults = null;
                        }

                        // Step 4: Insert if all valid
                        if ($allValid && $importResults) {
                            try {
                                $pdo->beginTransaction();

                                $insertStmt = $pdo->prepare("
                                    INSERT INTO golongan_tarif 
                                        (kode_golongan, nama_golongan, tarif_blok_1, batas_blok_1, tarif_blok_2, batas_blok_2, tarif_blok_3, biaya_admin, biaya_beban, status, keterangan)
                                    VALUES 
                                        (:kode_golongan, :nama_golongan, :tarif_blok_1, :batas_blok_1, :tarif_blok_2, :batas_blok_2, :tarif_blok_3, :biaya_admin, :biaya_beban, :status, :keterangan)
                                ");

                                foreach ($importResults as $result) {
                                    $d = $result['data'];
                                    $insertStmt->execute([
                                        ':kode_golongan' => $d['kode_golongan'],
                                        ':nama_golongan' => $d['nama_golongan'],
                                        ':tarif_blok_1'  => $d['tarif_blok_1'] !== '' ? $d['tarif_blok_1'] : 0.00,
                                        ':batas_blok_1'  => $d['batas_blok_1'] !== '' ? (int)$d['batas_blok_1'] : 10,
                                        ':tarif_blok_2'  => $d['tarif_blok_2'] !== '' ? $d['tarif_blok_2'] : 0.00,
                                        ':batas_blok_2'  => $d['batas_blok_2'] !== '' ? (int)$d['batas_blok_2'] : 20,
                                        ':tarif_blok_3'  => $d['tarif_blok_3'] !== '' ? $d['tarif_blok_3'] : 0.00,
                                        ':biaya_admin'   => $d['biaya_admin'] !== '' ? $d['biaya_admin'] : 0.00,
                                        ':biaya_beban'   => $d['biaya_beban'] !== '' ? $d['biaya_beban'] : 0.00,
                                        ':status'        => $d['status'] !== '' ? strtolower($d['status']) : 'aktif',
                                        ':keterangan'    => $d['keterangan']
                                    ]);
                                    $totalInserted++;
                                }

                                $pdo->commit();
                                $importSuccess = true;

                                logActivity($pdo, 'Import Golongan Tarif', "Berhasil mengimport {$totalInserted} data golongan tarif dari file Excel");
                                setFlash('success', "Berhasil mengimport {$totalInserted} data golongan tarif.");
                                redirect(BASE_URL . '/golongan/index.php');
                            } catch (Exception $ex) {
                                $pdo->rollBack();
                                $allValid = false;
                                setFlash('danger', 'Gagal menyimpan data: ' . $ex->getMessage());
                            }
                        }
                    }
                }
            } catch (Exception $e) {
                setFlash('danger', 'Gagal membaca file Excel: ' . $e->getMessage());
            }
        }
    }
    }
}

require_once __DIR__ . '/../includes/header.php';
?>

<!-- Page Header -->
<div class="page-header d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h3 mb-0"><i class="bi bi-upload me-2"></i><?= e($pageTitle) ?></h1>
    </div>
    <div>
        <a href="<?= BASE_URL ?>/golongan/index.php" class="btn btn-secondary">
            <i class="bi bi-arrow-left me-1"></i>Kembali
        </a>
    </div>
</div>

<!-- Upload Card -->
<div class="card shadow-sm mb-4">
    <div class="card-header bg-white">
        <h5 class="card-title mb-0"><i class="bi bi-file-earmark-spreadsheet me-2"></i>Upload File Excel</h5>
    </div>
    <div class="card-body">
        <form method="POST" enctype="multipart/form-data">
            <?= csrfField() ?>
            <div class="row align-items-end">
                <div class="col-md-6 mb-3">
                    <label for="excel_file" class="form-label fw-semibold">Pilih File Excel</label>
                    <input type="file" class="form-control" id="excel_file" name="excel_file" accept=".xls,.xlsx" required>
                    <div class="form-text">Format: Excel (.xls atau .xlsx). Maksimal 5MB.</div>
                </div>
                <div class="col-md-6 mb-3">
                    <button type="submit" class="btn btn-primary me-2">
                        <i class="bi bi-upload me-1"></i>Upload & Validasi
                    </button>
                    <a href="?action=template" class="btn btn-outline-success">
                        <i class="bi bi-download me-1"></i>Download Template
                    </a>
                </div>
            </div>
        </form>

        <!-- Instructions -->
        <div class="alert alert-info mt-3 mb-0">
            <h6 class="alert-heading"><i class="bi bi-info-circle me-1"></i>Petunjuk Import</h6>
            <ol class="mb-0 small">
                <li>Download template Excel terlebih dahulu dengan klik tombol <strong>Download Template</strong>.</li>
                <li>Isi data sesuai format kolom pada template.</li>
                <li>Kolom wajib: <strong>kode_golongan</strong> dan <strong>nama_golongan</strong>.</li>
                <li>Kolom <strong>status</strong> hanya boleh berisi <code>aktif</code> atau <code>nonaktif</code>.</li>
                <li>Kolom tarif dan biaya harus berupa angka (contoh: <code>1500.00</code>).</li>
                <li>Kolom batas blok harus berupa bilangan bulat (contoh: <code>10</code>).</li>
                <li>Kode golongan harus unik, tidak boleh duplikat di database maupun dalam file.</li>
                <li>Pilih file dan klik <strong>Upload & Validasi</strong>. Data akan divalidasi terlebih dahulu sebelum disimpan.</li>
            </ol>
        </div>
    </div>
</div>

<?php if ($importResults !== null): ?>
<!-- Results Card -->
<div class="card shadow-sm mb-4">
    <div class="card-header bg-white d-flex justify-content-between align-items-center">
        <h5 class="card-title mb-0"><i class="bi bi-table me-2"></i>Hasil Validasi</h5>
        <?php
            $validCount = count(array_filter($importResults, fn($r) => $r['valid']));
            $errorCount = count($importResults) - $validCount;
        ?>
        <div>
            <span class="badge bg-success me-1"><?= $validCount ?> Valid</span>
            <span class="badge bg-danger"><?= $errorCount ?> Error</span>
        </div>
    </div>
    <div class="card-body p-0">
        <?php if (!$allValid): ?>
        <div class="alert alert-danger m-3 mb-0">
            <i class="bi bi-exclamation-triangle me-1"></i>
            Ditemukan <strong><?= $errorCount ?></strong> baris dengan error. Perbaiki data pada file Excel dan upload ulang.
        </div>
        <?php endif; ?>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="text-center" style="width: 50px;">Baris</th>
                        <th class="text-center" style="width: 70px;">Status</th>
                        <th>Kode</th>
                        <th>Nama Golongan</th>
                        <th class="text-end">Tarif Blok 1</th>
                        <th class="text-center">Batas 1</th>
                        <th class="text-end">Tarif Blok 2</th>
                        <th class="text-center">Batas 2</th>
                        <th class="text-end">Tarif Blok 3</th>
                        <th class="text-end">Biaya Admin</th>
                        <th class="text-end">Biaya Beban</th>
                        <th class="text-center">Status</th>
                        <th>Keterangan</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($importResults as $result): ?>
                    <tr class="<?= $result['valid'] ? '' : 'table-danger' ?>">
                        <td class="text-center"><?= $result['row'] ?></td>
                        <td class="text-center">
                            <?php if ($result['valid']): ?>
                                <span class="badge bg-success"><i class="bi bi-check-circle"></i> Valid</span>
                            <?php else: ?>
                                <span class="badge bg-danger" data-bs-toggle="tooltip" data-bs-html="true" title="<?= e(implode('&#10;', $result['errors'])) ?>">
                                    <i class="bi bi-x-circle"></i> Error
                                </span>
                            <?php endif; ?>
                        </td>
                        <td><?= e($result['data']['kode_golongan']) ?></td>
                        <td><?= e($result['data']['nama_golongan']) ?></td>
                        <td class="text-end"><?= e($result['data']['tarif_blok_1']) ?></td>
                        <td class="text-center"><?= e($result['data']['batas_blok_1']) ?></td>
                        <td class="text-end"><?= e($result['data']['tarif_blok_2']) ?></td>
                        <td class="text-center"><?= e($result['data']['batas_blok_2']) ?></td>
                        <td class="text-end"><?= e($result['data']['tarif_blok_3']) ?></td>
                        <td class="text-end"><?= e($result['data']['biaya_admin']) ?></td>
                        <td class="text-end"><?= e($result['data']['biaya_beban']) ?></td>
                        <td class="text-center">
                            <?php if ($result['data']['status'] !== ''): ?>
                                <span class="badge bg-<?= strtolower($result['data']['status']) === 'aktif' ? 'success' : 'secondary' ?>">
                                    <?= e($result['data']['status']) ?>
                                </span>
                            <?php endif; ?>
                        </td>
                        <td><?= e($result['data']['keterangan']) ?></td>
                    </tr>
                    <?php if (!$result['valid']): ?>
                    <tr class="table-danger">
                        <td></td>
                        <td colspan="12">
                            <small class="text-danger">
                                <i class="bi bi-exclamation-circle me-1"></i>
                                <?= e(implode(' | ', $result['errors'])) ?>
                            </small>
                        </td>
                    </tr>
                    <?php endif; ?>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php endif; ?>

<script>
document.addEventListener('DOMContentLoaded', function() {
    var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
    tooltipTriggerList.map(function (el) {
        return new bootstrap.Tooltip(el);
    });
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
