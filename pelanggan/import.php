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
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

$pdo = getDB();

// --- Template Download ---
if (isset($_GET['action']) && $_GET['action'] === 'template') {
    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Template Import Pelanggan');

    $headers = ['id_pel', 'nama_pelanggan', 'alamat', 'no_telepon', 'kode_golongan', 'tanggal_pasang', 'status', 'keterangan'];
    foreach ($headers as $colIdx => $header) {
        $sheet->setCellValue([$colIdx + 1, 1], $header);
        $sheet->getStyleByColumnAndRow($colIdx + 1, 1)->getFont()->setBold(true);
        $sheet->getColumnDimensionByColumn($colIdx + 1)->setAutoSize(true);
    }

    // Example rows
    $exampleData = [
        ['01302', 'Ahmad Fauzi', 'Jl. Merdeka No. 10, Langsa', '08123456789', 'RT-2', '2024-01-15', 'aktif', 'Pelanggan baru'],
        ['01494', 'Siti Nurhaliza', 'Jl. Kartini No. 25, Langsa', '08198765432', 'RT-2', '2024-02-20', 'aktif', ''],
    ];
    foreach ($exampleData as $rowIdx => $row) {
        foreach ($row as $colIdx => $value) {
            $sheet->setCellValue([$colIdx + 1, $rowIdx + 2], $value);
        }
    }

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="template_import_pelanggan.xlsx"');
    header('Cache-Control: max-age=0');

    $writer = new Xlsx($spreadsheet);
    $writer->save('php://output');
    exit;
}

// --- Process Upload ---
$importResults = null;
$hasErrors = false;
$successCount = 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCSRF($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'Token keamanan CSRF tidak valid atau telah kedaluwarsa. Silakan muat ulang halaman.');
    } else {
        // Tingkatkan memory & batas waktu eksekusi untuk file besar (misal 1.600+ baris)
        @set_time_limit(600);
        @ini_set('memory_limit', '512M');

        // Validate file upload
        if (!isset($_FILES['excel_file']) || $_FILES['excel_file']['error'] !== UPLOAD_ERR_OK) {
            $uploadErrors = [
                UPLOAD_ERR_INI_SIZE   => 'Ukuran file melebihi batas maksimum server.',
                UPLOAD_ERR_FORM_SIZE  => 'Ukuran file melebihi batas maksimum form.',
                UPLOAD_ERR_PARTIAL    => 'File hanya terupload sebagian.',
                UPLOAD_ERR_NO_FILE    => 'Tidak ada file yang dipilih.',
                UPLOAD_ERR_NO_TMP_DIR => 'Folder temporary tidak ditemukan.',
                UPLOAD_ERR_CANT_WRITE => 'Gagal menulis file ke disk.',
                UPLOAD_ERR_EXTENSION  => 'Upload dihentikan oleh ekstensi PHP.',
            ];
            $errorCode = $_FILES['excel_file']['error'] ?? UPLOAD_ERR_NO_FILE;
            $errorMsg = $uploadErrors[$errorCode] ?? 'Terjadi kesalahan saat upload file.';
            setFlash('danger', $errorMsg);
        } else {
            $file = $_FILES['excel_file'];

            // Validate file size (max 20MB)
            if ($file['size'] > 20 * 1024 * 1024) {
                setFlash('danger', 'Ukuran file melebihi batas maksimum 20MB.');
            }
            // Validate file extension
            elseif (!in_array(strtolower(pathinfo($file['name'], PATHINFO_EXTENSION)), ['xls', 'xlsx'])) {
                setFlash('danger', 'Format file harus Excel (.xls atau .xlsx).');
            } else {
                try {
                    // Fetch existing golongan tarif lookup
                    $stmtGol = $pdo->query("SELECT id, kode_golongan FROM golongan_tarif");
                    $golonganMap = [];
                    while ($row = $stmtGol->fetch(PDO::FETCH_ASSOC)) {
                        $golonganMap[strtoupper(trim($row['kode_golongan']))] = (int)$row['id'];
                    }

                    // Fetch existing nomor_pelanggan
                    $existingNomor = [];
                    $stmtN = $pdo->query("SELECT nomor_pelanggan FROM pelanggan");
                    while ($r = $stmtN->fetch(PDO::FETCH_ASSOC)) {
                        $existingNomor[strtoupper(trim($r['nomor_pelanggan']))] = true;
                    }

                    // Read Excel file
                    $spreadsheet = IOFactory::load($file['tmp_name']);
                    $sheet = $spreadsheet->getActiveSheet();
                    $rows = $sheet->toArray(null, true, true, false);

                    if (count($rows) < 2) {
                        setFlash('danger', 'File Excel kosong atau tidak memiliki baris data.');
                    } else {
                        // 1. Cari baris header secara fleksibel (mendukung template standar & ekspor resmi PDAM)
                        $headerRowIdx = null;
                        $colMap = [];

                        foreach ($rows as $rIdx => $rCells) {
                            $normalized = array_map(function($c) {
                                $val = strtolower(trim((string)($c ?? '')));
                                $val = preg_replace('/\s+/', ' ', $val);
                                return $val;
                            }, $rCells);

                            $hasNamaPelanggan = false;
                            $hasOtherKey = false;

                            foreach ($normalized as $cIdx => $cellText) {
                                if ($cellText === 'nama_pelanggan' || $cellText === 'nama pelanggan' || strpos($cellText, 'nama pelanggan') !== false) {
                                    $hasNamaPelanggan = true;
                                }
                                if (in_array($cellText, ['alamat', 'goltar', 'kode_golongan', 'id pel', 'id_pel', 'nomor_pelanggan', 'no pelanggan'])) {
                                    $hasOtherKey = true;
                                }
                            }

                            if ($hasNamaPelanggan && $hasOtherKey) {
                                $headerRowIdx = $rIdx;

                                foreach ($normalized as $cIdx => $cellText) {
                                    if (empty($cellText)) continue;

                                    if ($cellText === 'nama_pelanggan' || strpos($cellText, 'nama pelanggan') !== false) {
                                        $colMap['nama_pelanggan'] = $cIdx;
                                    } elseif (in_array($cellText, ['id pel', 'id_pel', 'nomor_pelanggan', 'no pelanggan', 'id pelanggan'])) {
                                        $colMap['nomor_pelanggan'] = $cIdx;
                                    } elseif (in_array($cellText, ['goltar', 'kode_golongan', 'kode golongan', 'golongan'])) {
                                        $colMap['kode_golongan'] = $cIdx;
                                    } elseif ($cellText === 'alamat') {
                                        $colMap['alamat'] = $cIdx;
                                    } elseif ($cellText === 'desa' || $cellText === 'gampong') {
                                        $colMap['desa'] = $cIdx;
                                    } elseif ($cellText === 'kecamatan') {
                                        $colMap['kecamatan'] = $cIdx;
                                    } elseif ($cellText === 'rt') {
                                        $colMap['rt'] = $cIdx;
                                    } elseif ($cellText === 'rw') {
                                        $colMap['rw'] = $cIdx;
                                    } elseif (in_array($cellText, ['no. telp', 'no telp', 'no_telepon', 'no telepon', 'telepon', 'hp', 'no hp', 'no. hp'])) {
                                        $colMap['no_telepon'] = $cIdx;
                                    } elseif (strpos($cellText, 'tanggal') !== false && strpos($cellText, 'pasang') !== false) {
                                        $colMap['tanggal_pasang'] = $cIdx;
                                    } elseif ($cellText === 'status') {
                                        $colMap['status'] = $cIdx;
                                    } elseif ($cellText === 'id meter' || $cellText === 'id_meter') {
                                        $colMap['id_meter'] = $cIdx;
                                    } elseif ($cellText === 'merek meter' || $cellText === 'merek') {
                                        $colMap['merek_meter'] = $cIdx;
                                    } elseif (strpos($cellText, 'seri') !== false) {
                                        $colMap['no_seri'] = $cIdx;
                                    } elseif ($cellText === 'rute') {
                                        $colMap['rute'] = $cIdx;
                                    } elseif ($cellText === 'keterangan') {
                                        $colMap['keterangan'] = $cIdx;
                                    }
                                }
                                break;
                            }
                        }

                        if ($headerRowIdx === null || !isset($colMap['nama_pelanggan'])) {
                            setFlash('danger', 'Format header file Excel tidak dikenali. Kolom "NAMA PELANGGAN" tidak ditemukan.');
                        } else {
                            $importResults = [];
                            $hasErrors = false;
                            $usedNomorPelanggan = $existingNomor;

                            for ($i = $headerRowIdx + 1; $i < count($rows); $i++) {
                                $rowCells = $rows[$i];

                                // Lewati baris yang kosong total
                                $nonEmpty = array_filter($rowCells, function($c) {
                                    return $c !== null && trim((string)$c) !== '';
                                });
                                if (empty($nonEmpty)) continue;

                                $namaRaw = isset($colMap['nama_pelanggan']) && isset($rowCells[$colMap['nama_pelanggan']])
                                    ? trim((string)$rowCells[$colMap['nama_pelanggan']]) : '';

                                // Lewati baris pengelompokan rute atau ringkasan (misal "RUTE: 102-1.01...")
                                $firstCell = trim((string)reset($nonEmpty));
                                if (stripos($firstCell, 'RUTE:') === 0 || stripos($firstCell, 'JUMLAH') === 0 || stripos($firstCell, 'TOTAL') === 0) {
                                    continue;
                                }

                                // Lewati baris penomoran header (misal 1.0, 2.0, 3.0...)
                                if ($namaRaw === '' || strtolower($namaRaw) === 'nama pelanggan' || is_numeric($namaRaw)) {
                                    continue;
                                }

                                $rowNum = $i + 1; // 1-based baris asli di file Excel

                                // --- Parse Nomor Pelanggan (ID PEL) ---
                                $idPelRaw = isset($colMap['nomor_pelanggan']) && isset($rowCells[$colMap['nomor_pelanggan']])
                                    ? trim((string)$rowCells[$colMap['nomor_pelanggan']]) : '';

                                // --- Parse Alamat (Gabungkan Alamat, Desa, Kecamatan jika ada) ---
                                $alamatRaw    = isset($colMap['alamat']) && isset($rowCells[$colMap['alamat']]) ? trim((string)$rowCells[$colMap['alamat']]) : '';
                                $desaRaw      = isset($colMap['desa']) && isset($rowCells[$colMap['desa']]) ? trim((string)$rowCells[$colMap['desa']]) : '';
                                $kecamatanRaw = isset($colMap['kecamatan']) && isset($rowCells[$colMap['kecamatan']]) ? trim((string)$rowCells[$colMap['kecamatan']]) : '';
                                $rtRaw        = isset($colMap['rt']) && isset($rowCells[$colMap['rt']]) ? trim((string)$rowCells[$colMap['rt']]) : '';
                                $rwRaw        = isset($colMap['rw']) && isset($rowCells[$colMap['rw']]) ? trim((string)$rowCells[$colMap['rw']]) : '';

                                $alamatParts = [];
                                if ($alamatRaw !== '') $alamatParts[] = $alamatRaw;
                                if ($rtRaw !== '') $alamatParts[] = 'RT ' . $rtRaw;
                                if ($rwRaw !== '') $alamatParts[] = 'RW ' . $rwRaw;
                                if ($desaRaw !== '' && stripos($alamatRaw, $desaRaw) === false) $alamatParts[] = 'Desa ' . $desaRaw;
                                if ($kecamatanRaw !== '' && stripos($alamatRaw, $kecamatanRaw) === false) $alamatParts[] = 'Kec. ' . $kecamatanRaw;
                                
                                $finalAlamat = !empty($alamatParts) ? implode(', ', $alamatParts) : '-';

                                // --- Parse No Telepon ---
                                $telpRaw = isset($colMap['no_telepon']) && isset($rowCells[$colMap['no_telepon']])
                                    ? trim((string)$rowCells[$colMap['no_telepon']]) : '';
                                if ($telpRaw === '0' || $telpRaw === '-') $telpRaw = '';

                                // --- Parse Golongan Tarif ---
                                $golRaw = isset($colMap['kode_golongan']) && isset($rowCells[$colMap['kode_golongan']])
                                    ? strtoupper(trim((string)$rowCells[$colMap['kode_golongan']])) : '';
                                if ($golRaw === '') $golRaw = 'R1';

                                // --- Parse Tanggal Pasang ---
                                $tglRaw = isset($colMap['tanggal_pasang']) && isset($rowCells[$colMap['tanggal_pasang']])
                                    ? trim((string)$rowCells[$colMap['tanggal_pasang']]) : '';
                                
                                $parsedDate = null;
                                if (is_numeric($tglRaw) && (float)$tglRaw > 20000 && (float)$tglRaw < 60000) {
                                    try {
                                        $dt = ExcelDate::excelToDateTimeObject($tglRaw);
                                        $parsedDate = $dt->format('Y-m-d');
                                    } catch (\Exception $e) {}
                                }
                                if (!$parsedDate && !empty($tglRaw)) {
                                    $formats = ['d-m-Y', 'd/m/Y', 'Y-m-d', 'd-m-Y H:i:s', 'd/m/Y H:i:s', 'Y-m-d H:i:s'];
                                    foreach ($formats as $fmt) {
                                        $d = DateTime::createFromFormat($fmt, $tglRaw);
                                        if ($d && $d->format($fmt) === $tglRaw) {
                                            $parsedDate = $d->format('Y-m-d');
                                            break;
                                        } elseif ($d) {
                                            $parsedDate = $d->format('Y-m-d');
                                            break;
                                        }
                                    }
                                }
                                if (!$parsedDate) {
                                    $parsedDate = date('Y-m-d');
                                }

                                // --- Parse Status ---
                                $statusRaw = isset($colMap['status']) && isset($rowCells[$colMap['status']])
                                    ? strtolower(trim((string)$rowCells[$colMap['status']])) : 'aktif';
                                if (in_array($statusRaw, ['aktif', 'active', '1', 'a'])) {
                                    $finalStatus = 'aktif';
                                } elseif (in_array($statusRaw, ['nonaktif', 'tidak aktif', 'inactive', '0', 't'])) {
                                    $finalStatus = 'nonaktif';
                                } else {
                                    $finalStatus = 'aktif';
                                }

                                // --- Parse Keterangan & Metadata Meter/Rute ---
                                $ketRaw    = isset($colMap['keterangan']) && isset($rowCells[$colMap['keterangan']]) ? trim((string)$rowCells[$colMap['keterangan']]) : '';
                                $ruteRaw   = isset($colMap['rute']) && isset($rowCells[$colMap['rute']]) ? trim((string)$rowCells[$colMap['rute']]) : '';
                                $idMeter   = isset($colMap['id_meter']) && isset($rowCells[$colMap['id_meter']]) ? trim((string)$rowCells[$colMap['id_meter']]) : '';
                                $merek     = isset($colMap['merek_meter']) && isset($rowCells[$colMap['merek_meter']]) ? trim((string)$rowCells[$colMap['merek_meter']]) : '';
                                $noSeri    = isset($colMap['no_seri']) && isset($rowCells[$colMap['no_seri']]) ? trim((string)$rowCells[$colMap['no_seri']]) : '';

                                $ketParts = [];
                                if ($ketRaw !== '') $ketParts[] = $ketRaw;
                                if ($ruteRaw !== '') $ketParts[] = 'Rute: ' . $ruteRaw;
                                if ($idMeter !== '') $ketParts[] = 'ID Meter: ' . $idMeter;
                                if ($merek !== '') $ketParts[] = 'Merek: ' . $merek;
                                if ($noSeri !== '') $ketParts[] = 'No Seri: ' . $noSeri;
                                $finalKeterangan = implode(' | ', $ketParts);

                                $errors = [];
                                if ($namaRaw === '') {
                                    $errors[] = 'Nama pelanggan wajib diisi';
                                }

                                $isValid = empty($errors);
                                if (!$isValid) {
                                    $hasErrors = true;
                                }

                                $importResults[] = [
                                    'row'            => $rowNum,
                                    'data'           => [
                                        'id_pel'          => $idPelRaw,
                                        'nama_pelanggan'  => $namaRaw,
                                        'alamat'          => $finalAlamat,
                                        'no_telepon'      => $telpRaw,
                                        'kode_golongan'   => $golRaw,
                                        'tanggal_pasang'  => $parsedDate,
                                        'status'          => $finalStatus,
                                        'keterangan'      => $finalKeterangan,
                                    ],
                                    'valid'          => $isValid,
                                    'errors'         => $errors,
                                ];
                            }

                            if (empty($importResults)) {
                                setFlash('danger', 'Tidak ada data pelanggan yang berhasil ditemukan dalam file.');
                            } elseif (!$hasErrors) {
                                // Eksekusi penyimpanan ke Database
                                try {
                                    $pdo->beginTransaction();

                                    $stmtInsert = $pdo->prepare("
                                        INSERT INTO pelanggan (nomor_pelanggan, nama_pelanggan, alamat, no_telepon, golongan_id, tanggal_pasang, status, keterangan)
                                        VALUES (:nomor_pelanggan, :nama_pelanggan, :alamat, :no_telepon, :golongan_id, :tanggal_pasang, :status, :keterangan)
                                    ");

                                    // Siapkan statement untuk auto-insert Golongan Tarif jika belum ada
                                    $stmtNewGol = $pdo->prepare("
                                        INSERT INTO golongan_tarif 
                                            (kode_golongan, nama_golongan, tarif_blok_1, batas_blok_1, tarif_blok_2, batas_blok_2, tarif_blok_3, biaya_admin, biaya_beban, status, keterangan)
                                        VALUES 
                                            (:kode, :nama, 1500.00, 10, 2500.00, 20, 3500.00, 2500.00, 5000.00, 'aktif', 'Dibuat otomatis dari import pelanggan')
                                    ");

                                    foreach ($importResults as &$result) {
                                        $d = $result['data'];
                                        $kodeUpper = strtoupper(trim($d['kode_golongan']));

                                        // Auto-create Golongan Tarif jika belum terdaftar
                                        if (!isset($golonganMap[$kodeUpper])) {
                                            $friendlyName = 'Golongan ' . $kodeUpper;
                                            if ($kodeUpper === 'RT-2') $friendlyName = 'Rumah Tangga 2';
                                            elseif ($kodeUpper === 'RT-1') $friendlyName = 'Rumah Tangga 1';
                                            elseif ($kodeUpper === 'N-1') $friendlyName = 'Niaga 1';
                                            elseif ($kodeUpper === 'N-2') $friendlyName = 'Niaga 2';
                                            elseif ($kodeUpper === 'TI') $friendlyName = 'Sosial / Tempat Ibadah';
                                            elseif ($kodeUpper === 'YS') $friendlyName = 'Yayasan Sosial';
                                            elseif ($kodeUpper === 'KSLP-TP') $friendlyName = 'Khusus Lembaga Pemerintah';
                                            elseif ($kodeUpper === 'SN') $friendlyName = 'Sekolah / Pendidikan';
                                            elseif ($kodeUpper === 'RS') $friendlyName = 'Rumah Sakit / Kesehatan';
                                            elseif ($kodeUpper === 'TA') $friendlyName = 'Tarif Khusus / TA';

                                            $stmtNewGol->execute([
                                                ':kode' => $kodeUpper,
                                                ':nama' => $friendlyName,
                                            ]);
                                            $newId = (int)$pdo->lastInsertId();
                                            $golonganMap[$kodeUpper] = $newId;
                                        }

                                        $golonganId = $golonganMap[$kodeUpper];

                                        // Tentukan nomor pelanggan: gunakan ID PEL dari file jika ada & unik, atau generate otomatis
                                        $nomorPelanggan = $d['id_pel'];
                                        if ($nomorPelanggan === '' || isset($usedNomorPelanggan[strtoupper($nomorPelanggan)])) {
                                            $nomorPelanggan = generateNomorPelanggan($pdo);
                                        }
                                        $usedNomorPelanggan[strtoupper($nomorPelanggan)] = true;

                                        $stmtInsert->execute([
                                            ':nomor_pelanggan' => $nomorPelanggan,
                                            ':nama_pelanggan'  => $d['nama_pelanggan'],
                                            ':alamat'          => $d['alamat'],
                                            ':no_telepon'      => !empty($d['no_telepon']) ? substr($d['no_telepon'], 0, 20) : null,
                                            ':golongan_id'     => $golonganId,
                                            ':tanggal_pasang'  => $d['tanggal_pasang'],
                                            ':status'          => $d['status'],
                                            ':keterangan'      => !empty($d['keterangan']) ? $d['keterangan'] : null,
                                        ]);

                                        $result['nomor_pelanggan'] = $nomorPelanggan;
                                        $successCount++;
                                    }
                                    unset($result);

                                    $pdo->commit();

                                    logActivity($pdo, 'Import Pelanggan', "Berhasil mengimport {$successCount} data pelanggan dari file Excel.");
                                    setFlash('success', "Berhasil mengimport {$successCount} data pelanggan dari file Excel!");
                                    redirect(BASE_URL . '/pelanggan/index.php');
                                } catch (Exception $e) {
                                    $pdo->rollBack();
                                    setFlash('danger', 'Gagal mengimport data ke database: ' . $e->getMessage());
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

$pageTitle = 'Import Data Pelanggan';
$breadcrumbs = [
    ['label' => 'Dashboard', 'url' => BASE_URL . '/dashboard.php'],
    ['label' => 'Pelanggan', 'url' => BASE_URL . '/pelanggan/index.php'],
    ['label' => 'Import', 'url' => '']
];
require_once __DIR__ . '/../includes/header.php';
?>

<!-- Page Header -->
<div class="page-header d-flex justify-content-between align-items-center mb-4">
    <div>
        <h2><i class="bi bi-upload me-2"></i>Import Data Pelanggan</h2>
        <p class="text-muted mb-0">Import data pelanggan dari file Excel (Mendukung file ekspor PDAM Tirta Keumueneng & Template)</p>
    </div>
    <a href="<?= BASE_URL ?>/pelanggan/index.php" class="btn btn-secondary">
        <i class="bi bi-arrow-left me-1"></i>Kembali
    </a>
</div>

<!-- Upload Form Card -->
<div class="card mb-4 shadow-sm">
    <div class="card-header bg-white py-3">
        <h5 class="card-title mb-0"><i class="bi bi-file-earmark-excel me-2 text-success"></i>Upload File Excel</h5>
    </div>
    <div class="card-body">
        <form method="POST" enctype="multipart/form-data">
            <?= csrfField() ?>
            <div class="row">
                <div class="col-md-8">
                    <div class="mb-3">
                        <label for="excel_file" class="form-label fw-bold">Pilih File Excel <span class="text-danger">*</span></label>
                        <input type="file" class="form-control" id="excel_file" name="excel_file" accept=".xls,.xlsx" required>
                        <div class="form-text">Format: Excel (.xls atau .xlsx). Maksimal ukuran file: 20MB.</div>
                    </div>
                </div>
                <div class="col-md-4 d-flex align-items-end">
                    <div class="mb-3 w-100">
                        <a href="?action=template" class="btn btn-outline-success w-100">
                            <i class="bi bi-download me-1"></i>Download Template Standar
                        </a>
                    </div>
                </div>
            </div>

            <div class="alert alert-info mb-3">
                <h6 class="alert-heading fw-bold"><i class="bi bi-info-circle me-1"></i>Informasi & Kemudahan Import:</h6>
                <ul class="mb-0 small">
                    <li><strong>Mendukung Ekspor Sistem Lama:</strong> Anda dapat langsung mengunggah file Excel hasil unduhan dari sistem PDAM sebelumnya (memiliki kop <em>PEMERINTAH KOTA LANGSA</em>, kolom <code>ID PEL</code>, <code>NAMA PELANGGAN</code>, <code>GOLTAR</code>, dll).</li>
                    <li><strong>ID Pelanggan Dipertahankan:</strong> Kolom <code>ID PEL</code> dari sistem lama akan otomatis dijadikan <strong>Nomor Pelanggan</strong>.</li>
                    <li><strong>Golongan Tarif Otomatis:</strong> Kode golongan (seperti <code>RT-2</code>, <code>N-1</code>, <code>TI</code>, dll) yang belum ada di database akan otomatis didaftarkan sehingga proses import tidak akan gagal.</li>
                    <li><strong>Format Tanggal & Rute Fleksibel:</strong> Format tanggal pasang dan baris pembagi rute akan diproses dan dibersihkan secara otomatis.</li>
                </ul>
            </div>

            <button type="submit" class="btn btn-primary px-4">
                <i class="bi bi-upload me-1"></i>Upload & Proses Import
            </button>
        </form>
    </div>
</div>

<?php if ($importResults !== null): ?>
<!-- Import Results Card (Hanya muncul jika ada baris error) -->
<div class="card mb-4">
    <div class="card-header <?= $hasErrors ? 'bg-danger text-white' : 'bg-success text-white' ?>">
        <h5 class="card-title mb-0">
            <?php if ($hasErrors): ?>
                <i class="bi bi-exclamation-triangle me-2"></i>Hasil Validasi - Ditemukan Kesalahan
            <?php else: ?>
                <i class="bi bi-check-circle me-2"></i>Data Berhasil Divalidasi
            <?php endif; ?>
        </h5>
    </div>
    <div class="card-body">
        <?php if ($hasErrors): ?>
            <div class="alert alert-warning">
                <i class="bi bi-exclamation-triangle me-1"></i>
                Terdapat kesalahan pada beberapa baris data. Silakan periksa tabel di bawah:
            </div>
        <?php endif; ?>

        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead class="table-light">
                    <tr>
                        <th style="width: 60px">Baris</th>
                        <th style="width: 80px">Status</th>
                        <th>ID Pel</th>
                        <th>Nama Pelanggan</th>
                        <th>Alamat</th>
                        <th>No. Telp</th>
                        <th>Golongan</th>
                        <th>Tgl. Pasang</th>
                        <th>Keterangan / Error</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($importResults as $result): ?>
                        <tr class="<?= $result['valid'] ? '' : 'table-danger' ?>">
                            <td><?= $result['row'] ?></td>
                            <td>
                                <?php if ($result['valid']): ?>
                                    <span class="badge bg-success"><i class="bi bi-check-lg"></i> Valid</span>
                                <?php else: ?>
                                    <span class="badge bg-danger"><i class="bi bi-x-lg"></i> Error</span>
                                <?php endif; ?>
                            </td>
                            <td><?= e($result['data']['id_pel'] ?: '-') ?></td>
                            <td><?= e($result['data']['nama_pelanggan']) ?></td>
                            <td><small><?= e($result['data']['alamat']) ?></small></td>
                            <td><?= e($result['data']['no_telepon'] ?: '-') ?></td>
                            <td><span class="badge bg-primary"><?= e($result['data']['kode_golongan']) ?></span></td>
                            <td><?= e($result['data']['tanggal_pasang']) ?></td>
                            <td>
                                <?php if (!$result['valid']): ?>
                                    <ul class="mb-0 small text-danger ps-3">
                                        <?php foreach ($result['errors'] as $error): ?>
                                            <li><?= e($error) ?></li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php else: ?>
                                    <small class="text-muted"><?= e($result['data']['keterangan'] ?: 'OK') ?></small>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="mt-3">
            <span class="text-muted">
                Total: <strong><?= count($importResults) ?></strong> baris |
                <span class="text-success">Valid: <strong><?= count(array_filter($importResults, fn($r) => $r['valid'])) ?></strong></span> |
                <span class="text-danger">Error: <strong><?= count(array_filter($importResults, fn($r) => !$r['valid'])) ?></strong></span>
            </span>
        </div>
    </div>
</div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
