<?php
$title = "Cetak Rekap Kehadiran";
require_once '../includes/config.php';
require_once '../includes/functions.php';

checkLogin();

if ($_SESSION['role'] != 'admin') {
    header('Location: ../karyawan/dashboard.php');
    exit;
}

// Ambil filter tanggal
$start_date = isset($_GET['start_date']) ? $_GET['start_date'] : date('Y-m-01');
$end_date = isset($_GET['end_date']) ? $_GET['end_date'] : date('Y-m-t');

// Format tanggal untuk display
$start_date_display = date('d F Y', strtotime($start_date));
$end_date_display = date('d F Y', strtotime($end_date));
$periode = date('F Y', strtotime($start_date));

// Rekap Detail
$stmt = $pdo->prepare("
    SELECT 
        k.id,
        k.nik,
        k.nama_lengkap,
        k.jabatan,
        COUNT(a.id) as hari_kerja,
        SUM(CASE WHEN a.status = 'terlambat' THEN 1 ELSE 0 END) as hari_terlambat,
        SUM(a.menit_terlambat) as total_menit_terlambat
    FROM karyawan k
    LEFT JOIN absensi a ON k.id = a.karyawan_id 
        AND a.tanggal BETWEEN ? AND ?
    GROUP BY k.id, k.nik, k.nama_lengkap, k.jabatan
    ORDER BY k.nama_lengkap
");
$stmt->execute([
    $start_date, $end_date
]);
$rekap_detail = $stmt->fetchAll();

// Data untuk summary
$total_hari_kerja = 0;
$total_terlambat = 0;
$total_menit_terlambat = 0;

foreach ($rekap_detail as $data) {
    $total_hari_kerja += $data['hari_kerja'];
    $total_terlambat += $data['hari_terlambat'];
    $total_menit_terlambat += $data['total_menit_terlambat'];
}

// Jika request download PDF
if (isset($_GET['download']) && $_GET['download'] == 'pdf') {
    require_once '../includes/tcpdf/tcpdf.php';
    
    // Create new PDF document
    $pdf = new TCPDF('L', PDF_UNIT, PDF_PAGE_FORMAT, true, 'UTF-8', false);
    
    // Set document information
    $pdf->SetCreator('Sistem Absen Karyawan');
    $pdf->SetAuthor('Administrator');
    $pdf->SetTitle('Rekap Kehadiran Karyawan');
    $pdf->SetSubject('Laporan Kehadiran');
    
    // Remove default header/footer
    $pdf->setPrintHeader(false);
    $pdf->setPrintFooter(false);
    
    // Set margins
    $pdf->SetMargins(10, 10, 10);
    $pdf->SetAutoPageBreak(TRUE, 10);
    
    // Add a page
    $pdf->AddPage();
    
    // Set font
    $pdf->SetFont('helvetica', 'B', 16);
    
    // Company info
    $stmt = $pdo->query("SELECT nama_instansi, alamat FROM settings LIMIT 1");
    $company = $stmt->fetch();
    
    $pdf->Cell(0, 10, $company['nama_instansi'] ?? 'PERUSAHAAN', 0, 1, 'C');
    $pdf->SetFont('helvetica', '', 10);
    $pdf->Cell(0, 5, $company['alamat'] ?? 'Alamat Perusahaan', 0, 1, 'C');
    
    // Report title
    $pdf->SetFont('helvetica', 'B', 14);
    $pdf->Cell(0, 10, 'LAPORAN REKAP KEHADIRAN KARYAWAN', 0, 1, 'C');
    
    // Period
    $pdf->SetFont('helvetica', '', 10);
    $pdf->Cell(0, 5, 'Periode: ' . $start_date_display . ' - ' . $end_date_display, 0, 1, 'C');
    $pdf->Ln(5);
    
    // Create table header
    $pdf->SetFont('helvetica', 'B', 8);
    $header = array('No', 'Nama Karyawan', 'NIK', 'Jabatan', 'Hari Kerja', 'Terlambat', 'Menit Terlambat');
    $widths = array(12, 50, 25, 35, 20, 20, 25);
    
    // Set fill color for header
    $pdf->SetFillColor(240, 240, 240);
    
    // Header
    for($i = 0; $i < count($header); $i++) {
        $pdf->Cell($widths[$i], 7, $header[$i], 1, 0, 'C', 1);
    }
    $pdf->Ln();
    
    // Table content
    $pdf->SetFont('helvetica', '', 8);
    $no = 1;
    foreach($rekap_detail as $data) {
        $pdf->Cell($widths[0], 6, $no++, 1, 0, 'C');
        $pdf->Cell($widths[1], 6, $data['nama_lengkap'], 1, 0, 'L');
        $pdf->Cell($widths[2], 6, $data['nik'], 1, 0, 'C');
        $pdf->Cell($widths[3], 6, $data['jabatan'], 1, 0, 'L');
        $pdf->Cell($widths[4], 6, $data['hari_kerja'], 1, 0, 'C');
        $pdf->Cell($widths[5], 6, $data['hari_terlambat'], 1, 0, 'C');
        $pdf->Cell($widths[6], 6, $data['total_menit_terlambat'], 1, 0, 'C');
        $pdf->Ln();
    }
    
    // Footer with totals
    $pdf->SetFont('helvetica', 'B', 8);
    $pdf->Cell($widths[0] + $widths[1] + $widths[2] + $widths[3], 6, 'TOTAL', 1, 0, 'C', 1);
    $pdf->Cell($widths[4], 6, $total_hari_kerja, 1, 0, 'C', 1);
    $pdf->Cell($widths[5], 6, $total_terlambat, 1, 0, 'C', 1);
    $pdf->Cell($widths[6], 6, $total_menit_terlambat, 1, 0, 'C', 1);
    
    // Output PDF
    $filename = 'rekap_kehadiran_' . date('Y-m-d') . '.pdf';
    $pdf->Output($filename, 'D');
    exit;
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $title; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        @media print {
            body {
                margin: 0;
                padding: 15px;
                font-size: 12px;
                background: white;
            }
            .no-print {
                display: none !important;
            }
            .container {
                max-width: 100% !important;
                margin: 0 !important;
                padding: 0 !important;
            }
            .table {
                font-size: 10px;
            }
            .table th, .table td {
                padding: 4px 6px;
            }
            .badge {
                font-size: 9px;
                padding: 3px 6px;
            }
        }
        
        body {
            font-family: 'Arial', sans-serif;
            background: #f8f9fa;
            padding: 20px;
        }
        
        .header-print {
            border-bottom: 2px solid #333;
            padding-bottom: 10px;
            margin-bottom: 15px;
            text-align: center;
        }
        
        .company-name {
            font-size: 18px;
            font-weight: bold;
            margin-bottom: 5px;
        }
        
        .report-title {
            font-size: 16px;
            font-weight: bold;
            margin: 5px 0;
        }
        
        .period-info {
            font-size: 12px;
            color: #666;
        }
        
        .table-print {
            border: 1px solid #dee2e6;
            font-size: 11px;
        }
        
        .table-print th {
            background-color: #f8f9fa !important;
            border: 1px solid #dee2e6;
            font-weight: 600;
            text-align: center;
            vertical-align: middle;
            padding: 6px 4px;
        }
        
        .table-print td {
            border: 1px solid #dee2e6;
            vertical-align: middle;
            padding: 5px 4px;
        }
        
        .print-actions {
            margin-bottom: 15px;
            padding: 10px;
            background: #fff;
            border-radius: 5px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
        }
        
        .footer-print {
            margin-top: 20px;
            padding-top: 10px;
            border-top: 1px solid #dee2e6;
            font-size: 10px;
            color: #666;
        }
    </style>
</head>
<body>
    <div class="container">
        <!-- Tombol Print dan Download -->
        <div class="print-actions no-print">
            <div class="d-flex justify-content-between align-items-center">
                <a href="laporan.php" class="btn btn-secondary btn-sm">
                    <i class="fas fa-arrow-left me-1"></i>Kembali
                </a>
                <div>
                    <button class="btn btn-success btn-sm me-2 print-page">
                        <i class="fas fa-print me-1"></i>Print
                    </button>
                    <a href="?start_date=<?php echo $start_date; ?>&end_date=<?php echo $end_date; ?>&download=pdf" 
                       class="btn btn-danger btn-sm">
                        <i class="fas fa-file-pdf me-1"></i>Download PDF
                    </a>
                </div>
            </div>
        </div>

        <!-- Header Laporan -->
        <div class="header-print">
            <?php
            $stmt = $pdo->query("SELECT nama_instansi FROM settings LIMIT 1");
            $company = $stmt->fetch();
            ?>
            <div class="company-name"><?php echo $company['nama_instansi'] ?? 'PERUSAHAAN'; ?></div>
            <div class="report-title">LAPORAN REKAP KEHADIRAN KARYAWAN</div>
            <div class="period-info">
                Periode: <?php echo $start_date_display; ?> - <?php echo $end_date_display; ?>
            </div>
        </div>

        <!-- Tabel Rekap Detail -->
        <div class="table-responsive">
            <table class="table table-bordered table-print">
                <thead>
                    <tr>
                        <th style="width: 3%;">No</th>
                        <th style="width: 25%;">Nama Karyawan</th>
                        <th style="width: 12%;">NIK</th>
                        <th style="width: 20%;">Jabatan</th>
                        <th style="width: 10%;">Hari Kerja</th>
                        <th style="width: 10%;">Terlambat</th>
                        <th style="width: 15%;">Menit Terlambat</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    $no = 1;
                    foreach ($rekap_detail as $data): 
                    ?>
                        <tr>
                            <td style="text-align: center;"><?php echo $no++; ?></td>
                            <td><strong><?php echo htmlspecialchars($data['nama_lengkap']); ?></strong></td>
                            <td style="text-align: center;"><?php echo $data['nik']; ?></td>
                            <td><?php echo htmlspecialchars($data['jabatan']); ?></td>
                            <td style="text-align: center;"><?php echo $data['hari_kerja']; ?></td>
                            <td style="text-align: center;">
                                <?php if ($data['hari_terlambat'] > 0): ?>
                                    <span style="color: #dc3545; font-weight: bold;"><?php echo $data['hari_terlambat']; ?></span>
                                <?php else: ?>
                                    <span style="color: #28a745;">0</span>
                                <?php endif; ?>
                            </td>
                            <td style="text-align: center;">
                                <?php if ($data['total_menit_terlambat'] > 0): ?>
                                    <span style="color: #dc3545;"><?php echo $data['total_menit_terlambat']; ?></span>
                                <?php else: ?>
                                    <span style="color: #28a745;">0</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr style="background-color: #f8f9fa; font-weight: bold;">
                        <td colspan="4" style="text-align: center;">TOTAL</td>
                        <td style="text-align: center;"><?php echo $total_hari_kerja; ?></td>
                        <td style="text-align: center;"><?php echo $total_terlambat; ?></td>
                        <td style="text-align: center;"><?php echo $total_menit_terlambat; ?></td>
                    </tr>
                </tfoot>
            </table>
        </div>

        <!-- Footer -->
        <div class="footer-print">
            <div class="row">
                <div class="col-md-6">
                    <div><strong>Dicetak oleh:</strong> <?php echo $_SESSION['nama_lengkap']; ?></div>
                    <div><strong>Tanggal cetak:</strong> <?php echo date('d F Y H:i:s'); ?></div>
                </div>
                <div class="col-md-6 text-end">
                    <div><strong>Total Records:</strong> <?php echo count($rekap_detail); ?> karyawan</div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Event listener for print button
            document.querySelectorAll('.print-page').forEach(btn => {
                btn.addEventListener('click', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    window.print();
                });
            });
        });
    </script>
</body>
</html>