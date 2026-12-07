<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../vendor/autoload.php';
requireLogin();

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\IOFactory;

$pdo = getDB();

// ── Download Excel Template ─────────────────────────────────────────────
if (isset($_GET['action']) && $_GET['action'] === 'template') {
    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Template Pencatatan Meter');

    $headers = ['nomor_pelanggan', 'periode_bulan', 'periode_tahun', 'tanggal_catat', 'meter_lalu', 'meter_kini', 'catatan'];
    foreach ($headers as $colIdx => $header) {
        $sheet->setCellValue([$colIdx + 1, 1], $header);
        $sheet->getStyleByColumnAndRow($colIdx + 1, 1)->getFont()->setBold(true);
        $sheet->getColumnDimensionByColumn($colIdx + 1)->setAutoSize(true);
    }

    // Example rows
    $exampleData = [
        ['PLG-0001', '10', '2024', '2024-10-15', '100.00', '125.50', 'Contoh catatan 1'],
        ['PLG-0002', '10', '2024', '2024-10-16', '200.00', '235.00', ''],
    ];
    foreach ($exampleData as $rowIdx => $row) {
        foreach ($row as $colIdx => $value) {
            $sheet->setCellValue([$colIdx + 1, $rowIdx + 2], $value);
        }
    }

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="template_import_pencatatan_meter.xlsx"');
    header('Cache-Control: max-age=0');

    $writer = new Xlsx($spreadsheet);
    $writer->save('php://output');
    exit;
}

// ── Process Import ──────────────────────────────────────────────────────
$importRows    = [];
$errors        = [];
$hasErrors     = false;
$importSuccess = false;
$totalInserted = 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCSRF($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'Token keamanan CSRF tidak valid atau telah kedaluwarsa. Silakan muat ulang halaman.');
    } else {
        // Validate file upload
    if (!isset($_FILES['excel_file']) || $_FILES['excel_file']['error'] !== UPLOAD_ERR_OK) {
        $uploadErrors = [
            UPLOAD_ERR_INI_SIZE   => 'File melebihi batas ukuran server.',
            UPLOAD_ERR_FORM_SIZE  => 'File melebihi batas ukuran form.',
            UPLOAD_ERR_PARTIAL    => 'File hanya terupload sebagian.',
            UPLOAD_ERR_NO_FILE    => 'Tidak ada file yang dipilih.',
            UPLOAD_ERR_NO_TMP_DIR => 'Folder temporary tidak ditemukan.',
            UPLOAD_ERR_CANT_WRITE => 'Gagal menulis file.',
            UPLOAD_ERR_EXTENSION  => 'Upload dihentikan oleh extension.',
        ];
        $errCode = $_FILES['excel_file']['error'] ?? UPLOAD_ERR_NO_FILE;
        setFlash('danger', $uploadErrors[$errCode] ?? 'Gagal mengupload file.');
    } else {
        $file = $_FILES['excel_file'];

        // Check file size (max 5 MB)
        if ($file['size'] > 5 * 1024 * 1024) {
            setFlash('danger', 'Ukuran file maksimal 5 MB.');
        }
        // Check extension
        elseif (!in_array(strtolower(pathinfo($file['name'], PATHINFO_EXTENSION)), ['xls', 'xlsx'])) {
            setFlash('danger', 'Format file harus Excel (.xls atau .xlsx).');
        } else {
            try {
                // Read Excel file
                $spreadsheet = IOFactory::load($file['tmp_name']);
                $sheet = $spreadsheet->getActiveSheet();
                $rows = $sheet->toArray(null, true, true, false);

                if (count($rows) < 2) {
                    setFlash('danger', 'File Excel kosong atau hanya berisi header.');
                } else {
                    // Parse header
                    $headerLine = array_map(function($h) { return strtolower(trim($h ?? '')); }, $rows[0]);

                    $expectedHeaders = ['nomor_pelanggan', 'periode_bulan', 'periode_tahun', 'tanggal_catat', 'meter_lalu', 'meter_kini', 'catatan'];

                    if ($headerLine !== $expectedHeaders) {
                        setFlash('danger', 'Format header tidak sesuai template. Header yang diharapkan: ' . implode(', ', $expectedHeaders));
                    } else {
                        // Pre-fetch all pelanggan for lookup
                        $stmtPel = $pdo->query("SELECT id, nomor_pelanggan, nama_pelanggan FROM pelanggan ORDER BY nomor_pelanggan");
                        $pelangganMap = [];
                        while ($row = $stmtPel->fetch(PDO::FETCH_ASSOC)) {
                            $pelangganMap[$row['nomor_pelanggan']] = $row;
                        }

                        // Pre-fetch existing pencatatan for duplicate check
                        $stmtExisting = $pdo->query("SELECT pelanggan_id, periode_bulan, periode_tahun FROM pencatatan_meter");
                        $existingKeys = [];
                        while ($row = $stmtExisting->fetch(PDO::FETCH_ASSOC)) {
                            $key = $row['pelanggan_id'] . '-' . $row['periode_bulan'] . '-' . $row['periode_tahun'];
                            $existingKeys[$key] = true;
                        }

                        // Track duplicates within file
                        $csvKeys = [];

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

                            // Pad columns if fewer than expected
                            while (count($rowCells) < 7) {
                                $rowCells[] = '';
                            }

                            $cols = array_map(function($v) { return trim((string)($v ?? '')); }, $rowCells);

                            $rowNum = $i + 1; // 1-based, accounting for header

                            $rowData = [
                                'row_num'          => $rowNum,
                                'nomor_pelanggan'  => $cols[0],
                                'periode_bulan'    => $cols[1],
                                'periode_tahun'    => $cols[2],
                                'tanggal_catat'    => $cols[3],
                                'meter_lalu'       => $cols[4],
                                'meter_kini'       => $cols[5],
                                'catatan'          => $cols[6],
                                'pelanggan_id'     => null,
                                'nama_pelanggan'   => '',
                                'pemakaian'        => 0,
                                'errors'           => [],
                                'valid'            => true,
                            ];

                            // ── Validate pelanggan ──
                            if (empty($rowData['nomor_pelanggan'])) {
                                $rowData['errors'][] = 'Nomor pelanggan wajib diisi.';
                            } elseif (!isset($pelangganMap[$rowData['nomor_pelanggan']])) {
                                $rowData['errors'][] = 'Nomor pelanggan "' . $rowData['nomor_pelanggan'] . '" tidak ditemukan.';
                            } else {
                                $rowData['pelanggan_id']   = (int) $pelangganMap[$rowData['nomor_pelanggan']]['id'];
                                $rowData['nama_pelanggan'] = $pelangganMap[$rowData['nomor_pelanggan']]['nama_pelanggan'];
                            }

                            // ── Validate periode_bulan ──
                            if (!ctype_digit((string) $rowData['periode_bulan']) || (int) $rowData['periode_bulan'] < 1 || (int) $rowData['periode_bulan'] > 12) {
                                $rowData['errors'][] = 'Periode bulan harus antara 1-12.';
                            } else {
                                $rowData['periode_bulan'] = (int) $rowData['periode_bulan'];
                            }

                            // ── Validate periode_tahun ──
                            if (!ctype_digit((string) $rowData['periode_tahun']) || (int) $rowData['periode_tahun'] <= 2000) {
                                $rowData['errors'][] = 'Periode tahun harus lebih dari 2000.';
                            } else {
                                $rowData['periode_tahun'] = (int) $rowData['periode_tahun'];
                            }

                            // ── Validate tanggal_catat ──
                            if (empty($rowData['tanggal_catat'])) {
                                $rowData['errors'][] = 'Tanggal catat wajib diisi.';
                            } else {
                                $d = DateTime::createFromFormat('Y-m-d', $rowData['tanggal_catat']);
                                if (!$d || $d->format('Y-m-d') !== $rowData['tanggal_catat']) {
                                    $rowData['errors'][] = 'Format tanggal catat harus YYYY-MM-DD.';
                                }
                            }

                            // ── Validate meter_lalu ──
                            if (!is_numeric($rowData['meter_lalu'])) {
                                $rowData['errors'][] = 'Meter lalu harus berupa angka.';
                            } else {
                                $rowData['meter_lalu'] = (float) $rowData['meter_lalu'];
                            }

                            // ── Validate meter_kini ──
                            if (!is_numeric($rowData['meter_kini'])) {
                                $rowData['errors'][] = 'Meter kini harus berupa angka.';
                            } else {
                                $rowData['meter_kini'] = (float) $rowData['meter_kini'];
                            }

                            // ── Validate meter_kini >= meter_lalu ──
                            if (is_numeric($rowData['meter_lalu']) && is_numeric($rowData['meter_kini'])) {
                                if ((float) $rowData['meter_kini'] < (float) $rowData['meter_lalu']) {
                                    $rowData['errors'][] = 'Meter kini tidak boleh lebih kecil dari meter lalu.';
                                } else {
                                    $rowData['pemakaian'] = round((float) $rowData['meter_kini'] - (float) $rowData['meter_lalu'], 2);
                                }
                            }

                            // ── Check duplicate within file ──
                            if ($rowData['pelanggan_id'] && is_int($rowData['periode_bulan']) && is_int($rowData['periode_tahun'])) {
                                $csvKey = $rowData['pelanggan_id'] . '-' . $rowData['periode_bulan'] . '-' . $rowData['periode_tahun'];

                                if (isset($csvKeys[$csvKey])) {
                                    $rowData['errors'][] = 'Duplikat dalam file dengan baris ' . $csvKeys[$csvKey] . '.';
                                } else {
                                    $csvKeys[$csvKey] = $rowNum;
                                }

                                // ── Check duplicate against DB ──
                                if (isset($existingKeys[$csvKey])) {
                                    $rowData['errors'][] = 'Data pencatatan pelanggan untuk periode ini sudah ada di database.';
                                }
                            }

                            if (!empty($rowData['errors'])) {
                                $rowData['valid'] = false;
                                $hasErrors = true;
                            }

                            $importRows[] = $rowData;
                        }

                        // ── Insert if no errors and confirm=1 ──
                        if (!$hasErrors && isset($_POST['confirm']) && $_POST['confirm'] === '1') {
                            try {
                                $pdo->beginTransaction();

                                $stmtInsert = $pdo->prepare("
                                    INSERT INTO pencatatan_meter 
                                        (nomor_pencatatan, pelanggan_id, periode_bulan, periode_tahun, tanggal_catat, meter_lalu, meter_kini, pemakaian, petugas_id, catatan, status_koreksi)
                                    VALUES 
                                        (:nomor, :pel_id, :bulan, :tahun, :tgl, :lalu, :kini, :pakai, :petugas, :catatan, 0)
                                ");

                                foreach ($importRows as $row) {
                                    $nomorPencatatan = generateNomorPencatatan($pdo, $row['periode_bulan'], $row['periode_tahun']);

                                    $stmtInsert->execute([
                                        ':nomor'   => $nomorPencatatan,
                                        ':pel_id'  => $row['pelanggan_id'],
                                        ':bulan'   => $row['periode_bulan'],
                                        ':tahun'   => $row['periode_tahun'],
                                        ':tgl'     => $row['tanggal_catat'],
                                        ':lalu'    => $row['meter_lalu'],
                                        ':kini'    => $row['meter_kini'],
                                        ':pakai'   => $row['pemakaian'],
                                        ':petugas' => $_SESSION['user_id'],
                                        ':catatan' => $row['catatan'],
                                    ]);

                                    $totalInserted++;
                                }

                                $pdo->commit();

                                logActivity($pdo, 'Import Pencatatan Meter', "Berhasil mengimport $totalInserted data pencatatan meter dari file Excel.");
                                setFlash('success', "Berhasil mengimport $totalInserted data pencatatan meter.");
                                redirect(BASE_URL . '/meter/index.php');
                            } catch (Exception $ex) {
                                $pdo->rollBack();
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

// ── Page Setup ──────────────────────────────────────────────────────────
$pageTitle   = 'Import Pencatatan Meter';
$breadcrumbs = [
    ['label' => 'Pencatatan Meter', 'url' => BASE_URL . '/meter/index.php'],
    ['label' => 'Import', 'url' => ''],
];

require_once __DIR__ . '/../includes/header.php';
?>

<!-- Page Header -->
<div class="page-header d-flex justify-content-between align-items-center mb-4">
    <div>
        <h2 class="mb-1"><i class="bi bi-upload me-2"></i><?= e($pageTitle) ?></h2>
    </div>
    <div>
        <a href="<?= BASE_URL ?>/meter/index.php" class="btn btn-secondary">
            <i class="bi bi-arrow-left me-1"></i> Kembali
        </a>
    </div>
</div>

<!-- Upload Form Card -->
<div class="card shadow-sm mb-4">
    <div class="card-header bg-white">
        <h5 class="card-title mb-0"><i class="bi bi-file-earmark-spreadsheet me-2"></i>Upload File Excel</h5>
    </div>
    <div class="card-body">
        <div class="row">
            <div class="col-lg-7">
                <form method="POST" enctype="multipart/form-data" id="importForm">
                    <?= csrfField() ?>
                    <div class="mb-3">
                        <label for="excel_file" class="form-label fw-semibold">Pilih File Excel</label>
                        <input type="file" class="form-control" id="excel_file" name="excel_file" accept=".xls,.xlsx" required>
                        <div class="form-text">Format: Excel (.xls atau .xlsx), maksimal 5 MB.</div>
                    </div>
                    <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-eye me-1"></i> Preview & Validasi
                        </button>
                        <a href="<?= BASE_URL ?>/meter/import.php?action=template" class="btn btn-outline-success">
                            <i class="bi bi-download me-1"></i> Download Template
                        </a>
                    </div>
                </form>
            </div>
            <div class="col-lg-5">
                <div class="alert alert-info mb-0 mt-3 mt-lg-0">
                    <h6 class="alert-heading"><i class="bi bi-info-circle me-1"></i> Petunjuk Import</h6>
                    <ol class="mb-0 small">
                        <li>Download template Excel terlebih dahulu.</li>
                        <li>Isi data sesuai kolom yang tersedia.</li>
                        <li>Format tanggal: <code>YYYY-MM-DD</code> (contoh: 2024-10-15).</li>
                        <li>Nomor pencatatan akan digenerate otomatis.</li>
                        <li>Pemakaian dihitung otomatis (meter kini − meter lalu).</li>
                        <li>Upload file, review hasil validasi, lalu klik <strong>Import</strong>.</li>
                    </ol>
                </div>
            </div>
        </div>
    </div>
</div>

<?php if (!empty($importRows)): ?>
<!-- Preview / Validation Results -->
<div class="card shadow-sm mb-4">
    <div class="card-header bg-white d-flex justify-content-between align-items-center">
        <h5 class="card-title mb-0">
            <i class="bi bi-table me-2"></i>Hasil Validasi
            <span class="badge bg-<?= $hasErrors ? 'danger' : 'success' ?> ms-2">
                <?= $hasErrors ? 'Ada Error' : 'Semua Valid' ?>
            </span>
        </h5>
        <span class="text-muted small"><?= count($importRows) ?> baris data</span>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-bordered table-hover table-striped mb-0 align-middle">
                <thead class="table-light">
                    <tr>
                        <th class="text-center" style="width:50px;">Baris</th>
                        <th class="text-center" style="width:50px;">Status</th>
                        <th>No. Pelanggan</th>
                        <th>Nama Pelanggan</th>
                        <th class="text-center">Periode</th>
                        <th class="text-center">Tgl Catat</th>
                        <th class="text-end">Meter Lalu</th>
                        <th class="text-end">Meter Kini</th>
                        <th class="text-end">Pemakaian</th>
                        <th>Catatan</th>
                        <th>Keterangan</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($importRows as $row): ?>
                    <tr class="<?= !$row['valid'] ? 'table-danger' : '' ?>">
                        <td class="text-center"><?= $row['row_num'] ?></td>
                        <td class="text-center">
                            <?php if ($row['valid']): ?>
                                <i class="bi bi-check-circle-fill text-success"></i>
                            <?php else: ?>
                                <i class="bi bi-x-circle-fill text-danger"></i>
                            <?php endif; ?>
                        </td>
                        <td><?= e($row['nomor_pelanggan']) ?></td>
                        <td><?= e($row['nama_pelanggan']) ?></td>
                        <td class="text-center">
                            <?php if (is_int($row['periode_bulan']) && is_int($row['periode_tahun'])): ?>
                                <?= str_pad($row['periode_bulan'], 2, '0', STR_PAD_LEFT) ?>/<?= $row['periode_tahun'] ?>
                            <?php else: ?>
                                <?= e($row['periode_bulan']) ?>/<?= e($row['periode_tahun']) ?>
                            <?php endif; ?>
                        </td>
                        <td class="text-center"><?= e($row['tanggal_catat']) ?></td>
                        <td class="text-end"><?= is_numeric($row['meter_lalu']) ? number_format((float)$row['meter_lalu'], 2, ',', '.') : e($row['meter_lalu']) ?></td>
                        <td class="text-end"><?= is_numeric($row['meter_kini']) ? number_format((float)$row['meter_kini'], 2, ',', '.') : e($row['meter_kini']) ?></td>
                        <td class="text-end"><?= number_format($row['pemakaian'], 2, ',', '.') ?></td>
                        <td><?= e($row['catatan']) ?></td>
                        <td>
                            <?php if (!$row['valid']): ?>
                                <ul class="mb-0 ps-3 small text-danger">
                                    <?php foreach ($row['errors'] as $err): ?>
                                        <li><?= e($err) ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php else: ?>
                                <span class="text-success small">OK</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php if (!$hasErrors): ?>
    <div class="card-footer bg-white">
        <form method="POST" enctype="multipart/form-data" id="confirmForm">
            <?= csrfField() ?>
            <input type="hidden" name="confirm" value="1">
            <input type="file" name="excel_file" id="excel_file_confirm" class="d-none" required>
            <div class="d-flex align-items-center gap-3">
                <button type="submit" class="btn btn-success" id="btnConfirmImport">
                    <i class="bi bi-check2-all me-1"></i> Import <?= count($importRows) ?> Data
                </button>
                <span class="text-muted small">Data telah divalidasi dan siap diimport ke database.</span>
            </div>
        </form>
    </div>
    <?php else: ?>
    <div class="card-footer bg-white">
        <div class="alert alert-warning mb-0">
            <i class="bi bi-exclamation-triangle me-1"></i>
            Perbaiki error di atas pada file Excel Anda, kemudian upload ulang.
        </div>
    </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<script>
document.addEventListener('DOMContentLoaded', function () {
    // Copy the uploaded file from the preview form to the confirm form
    const importForm  = document.getElementById('importForm');
    const confirmForm = document.getElementById('confirmForm');
    const excelInput    = document.getElementById('excel_file');
    const excelConfirm  = document.getElementById('excel_file_confirm');

    if (importForm && excelInput) {
        // Store the file in a DataTransfer so we can re-attach it
        excelInput.addEventListener('change', function () {
            if (this.files.length > 0 && excelConfirm) {
                const dt = new DataTransfer();
                dt.items.add(this.files[0]);
                excelConfirm.files = dt.files;
            }
        });
    }

    if (confirmForm) {
        confirmForm.addEventListener('submit', function (e) {
            // If the confirm input has no file yet, copy from the original input
            if (excelConfirm && excelConfirm.files.length === 0 && excelInput && excelInput.files.length > 0) {
                const dt = new DataTransfer();
                dt.items.add(excelInput.files[0]);
                excelConfirm.files = dt.files;
            }

            if (excelConfirm && excelConfirm.files.length === 0) {
                e.preventDefault();
                alert('File Excel tidak ditemukan. Silakan upload ulang.');
                return false;
            }

            const btn = document.getElementById('btnConfirmImport');
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Mengimport...';
            }
        });
    }
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
