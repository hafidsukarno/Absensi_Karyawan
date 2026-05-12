<?php
$title = "Print Laporan Absensi";
require_once '../includes/config.php';
require_once '../includes/functions.php';

checkLogin();

if ($_SESSION['role'] != 'admin') {
    header('Location: ../karyawan/dashboard.php');
    exit;
}

$jenis_print = $_POST['jenis_print'] ?? 'hari';
$departemen_id = $_POST['departemen_id'] ?? '';
$tanggal_cetak = date('d M Y H:i:s');

// Initialize date variables
$dari_tanggal = '';
$sampai_tanggal = '';
$judul_laporan = '';

if ($jenis_print === 'hari') {
    $tanggal = $_POST['tanggal_mulai'] ?? date('Y-m-d');
    $dari_tanggal = $tanggal;
    $sampai_tanggal = $tanggal;
    $judul_laporan = 'Laporan Absensi Tanggal ' . date('d M Y', strtotime($tanggal));
} elseif ($jenis_print === 'minggu') {
    $dari_tanggal = $_POST['dari_tanggal'] ?? date('Y-m-d');
    $sampai_tanggal = $_POST['sampai_tanggal'] ?? date('Y-m-d');
    $judul_laporan = 'Laporan Absensi Minggu (' . date('d M Y', strtotime($dari_tanggal)) . ' - ' . date('d M Y', strtotime($sampai_tanggal)) . ')';
} elseif ($jenis_print === 'bulan') {
    $dari_tanggal = $_POST['dari_tanggal'] ?? date('Y-m-01');
    $sampai_tanggal = $_POST['sampai_tanggal'] ?? date('Y-m-t');
    $judul_laporan = 'Laporan Absensi Bulanan (' . date('d M Y', strtotime($dari_tanggal)) . ' - ' . date('d M Y', strtotime($sampai_tanggal)) . ')';
}

// Query data absensi
$query = "
    SELECT a.*, k.nik, k.nama_lengkap, k.jabatan, k.jenis_jam_kerja,
           k.jam_fleksibel_mulai, k.jam_fleksibel_selesai, d.nama_departemen,
           s.nama_shift, s.jam_masuk as shift_jam_masuk, s.jam_keluar as shift_jam_keluar
    FROM absensi a 
    JOIN karyawan k ON a.karyawan_id = k.id 
    LEFT JOIN departemen d ON k.departemen_id = d.id
    LEFT JOIN shift s ON a.shift_id = s.id 
    WHERE a.tanggal >= ? AND a.tanggal <= ?
";

$params = [$dari_tanggal, $sampai_tanggal];

if (!empty($departemen_id)) {
    $query .= " AND k.departemen_id = ?";
    $params[] = $departemen_id;
}

$query .= " ORDER BY a.tanggal DESC, a.jam_masuk DESC";

try {
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $absensi_data = $stmt->fetchAll();
} catch (PDOException $e) {
    $absensi_data = [];
    error_log("Error mengambil data absensi print: " . $e->getMessage());
}

// Group data by date if multi-day report
$absensi_grouped = [];
foreach ($absensi_data as $row) {
    $absensi_grouped[$row['tanggal']][] = $row;
}
krsort($absensi_grouped);

// Query all employees
$query_semua_karyawan = "SELECT k.id, k.nik, k.nama_lengkap, k.jabatan, d.nama_departemen FROM karyawan k LEFT JOIN departemen d ON k.departemen_id = d.id WHERE 1=1";
$params_karyawan = [];

if (!empty($departemen_id)) {
    $query_semua_karyawan .= " AND k.departemen_id = ?";
    $params_karyawan[] = $departemen_id;
}

$query_semua_karyawan .= " ORDER BY k.nama_lengkap ASC";

try {
    $stmt_karyawan = $pdo->prepare($query_semua_karyawan);
    $stmt_karyawan->execute($params_karyawan);
    $semua_karyawan = $stmt_karyawan->fetchAll();
} catch (PDOException $e) {
    $semua_karyawan = [];
    error_log("Error mengambil data semua karyawan: " . $e->getMessage());
}

// Build array of who attended each date
$karyawan_absen_per_tanggal = [];
foreach ($absensi_data as $absensi) {
    $tanggal = $absensi['tanggal'];
    if (!isset($karyawan_absen_per_tanggal[$tanggal])) {
        $karyawan_absen_per_tanggal[$tanggal] = [];
    }
    $karyawan_absen_per_tanggal[$tanggal][$absensi['karyawan_id']] = true;
}

// Find tidak masuk for each date (untuk laporan minggu/bulan)
$karyawan_tidak_masuk_per_tanggal = [];
if ($jenis_print !== 'hari') {
    $start = new DateTime($dari_tanggal);
    $end = new DateTime($sampai_tanggal);
    $end->modify('+1 day');
    
    $interval = new DateInterval('P1D');
    $period = new DatePeriod($start, $interval, $end);
    
    foreach ($period as $date) {
        $tanggal = $date->format('Y-m-d');
        $karyawan_tidak_masuk_per_tanggal[$tanggal] = [];
        
        foreach ($semua_karyawan as $karyawan) {
            if (!isset($karyawan_absen_per_tanggal[$tanggal][$karyawan['id']])) {
                $karyawan_tidak_masuk_per_tanggal[$tanggal][] = $karyawan;
            }
        }
    }
} else {
    // Untuk laporan harian
    $karyawan_tidak_masuk_per_tanggal[$dari_tanggal] = [];
    foreach ($semua_karyawan as $karyawan) {
        if (!isset($karyawan_absen_per_tanggal[$dari_tanggal][$karyawan['id']])) {
            $karyawan_tidak_masuk_per_tanggal[$dari_tanggal][] = $karyawan;
        }
    }
}

// Calculate statistics
$stats = [
    'total' => count($absensi_data),
    'tepat_waktu' => 0,
    'terlambat' => 0,
    'tidak_masuk' => 0
];

foreach ($absensi_data as $absensi) {
    if ($absensi['status'] == 'hadir') {
        $stats['tepat_waktu']++;
    } elseif ($absensi['status'] == 'terlambat') {
        $stats['terlambat']++;
    }
}

// Count unique karyawan yang tidak masuk di periode ini
$karyawan_tidak_masuk_unique = [];
foreach ($karyawan_tidak_masuk_per_tanggal as $tanggal => $list) {
    foreach ($list as $karyawan) {
        $karyawan_tidak_masuk_unique[$karyawan['id']] = $karyawan;
    }
}
$stats['tidak_masuk'] = count($karyawan_tidak_masuk_unique);

// Ambil departemen info jika dipilih
$departemen_info = '';
if (!empty($departemen_id)) {
    try {
        $dept_stmt = $pdo->prepare("SELECT nama_departemen FROM departemen WHERE id = ?");
        $dept_stmt->execute([$departemen_id]);
        $dept = $dept_stmt->fetch();
        if ($dept) {
            $departemen_info = $dept['nama_departemen'];
        }
    } catch (PDOException $e) {
        error_log("Error mengambil data departemen: " . $e->getMessage());
    }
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
            body { margin: 0; padding: 10mm; font-size: 11pt; }
            .no-print { display: none; }
            .page-break { page-break-after: always; }
            table { border-collapse: collapse; }
            th, td { border: 1px solid #000; padding: 6px; text-align: left; }
        }
        
        @media screen {
            body { padding: 20px; }
        }
        
        .header {
            text-align: center;
            margin-bottom: 20px;
            border-bottom: 2px solid #333;
            padding-bottom: 10px;
        }
        
        .header h2 {
            margin: 0;
            font-size: 18pt;
            font-weight: bold;
        }
        
        .header p {
            margin: 5px 0;
            font-size: 10pt;
        }
        
        .info-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            margin-bottom: 15px;
            font-size: 10pt;
        }
        
        .info-item {
            display: flex;
        }
        
        .info-label {
            font-weight: bold;
            width: 120px;
        }
        
        .stats {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 10px;
            margin: 20px 0;
            padding: 15px;
            background: #f8f9fa;
            border-radius: 5px;
        }
        
        .stat-card {
            text-align: center;
            padding: 10px;
            border-radius: 5px;
            background: white;
            border: 1px solid #dee2e6;
        }
        
        .stat-card h4 {
            margin: 5px 0;
            font-size: 20pt;
            color: #007bff;
        }
        
        .stat-card p {
            margin: 0;
            font-size: 9pt;
            color: #666;
        }
        
        .table {
            width: 100%;
            margin-top: 20px;
            font-size: 10pt;
        }
        
        .table th {
            background: #007bff;
            color: white;
            font-weight: bold;
            text-align: center;
        }
        
        .table td {
            padding: 6px;
        }
        
        .table tr:nth-child(even) {
            background: #f8f9fa;
        }
        
        .badge {
            font-size: 8pt;
            padding: 2px 6px;
        }
        
        .section-title {
            margin-top: 25px;
            margin-bottom: 10px;
            font-size: 12pt;
            font-weight: bold;
            border-left: 3px solid #007bff;
            padding-left: 10px;
        }
        
        .button-group {
            margin-bottom: 20px;
        }
        
        .btn {
            margin-right: 5px;
        }
    </style>
</head>
<body>
    <div class="no-print button-group">
        <button class="btn btn-primary print-page">
            <i class="fas fa-print"></i> Print
        </button>
        <button class="btn btn-secondary close-page">
            <i class="fas fa-times"></i> Tutup
        </button>
    </div>

    <div class="header">
        <h2><?php echo htmlspecialchars($judul_laporan); ?></h2>
        <p>Dicetak: <?php echo $tanggal_cetak; ?></p>
        <?php if (!empty($departemen_info)): ?>
            <p>Departemen: <strong><?php echo htmlspecialchars($departemen_info); ?></strong></p>
        <?php endif; ?>
    </div>

    <div class="info-row">
        <div class="info-item">
            <span class="info-label">Periode:</span>
            <span><?php echo date('d M Y', strtotime($dari_tanggal)) . ' - ' . date('d M Y', strtotime($sampai_tanggal)); ?></span>
        </div>
        <div class="info-item">
            <span class="info-label">Jenis Laporan:</span>
            <span><?php echo ucfirst($jenis_print); ?></span>
        </div>
    </div>

    <div class="stats">
        <div class="stat-card">
            <h4><?php echo $stats['total']; ?></h4>
            <p>Total Absensi</p>
        </div>
        <div class="stat-card">
            <h4><?php echo $stats['tepat_waktu']; ?></h4>
            <p>Tepat Waktu</p>
        </div>
        <div class="stat-card">
            <h4><?php echo $stats['terlambat']; ?></h4>
            <p>Terlambat</p>
        </div>
        <div class="stat-card">
            <h4><?php echo $stats['tidak_masuk']; ?></h4>
            <p>Tidak Masuk</p>
        </div>
    </div>

    <?php if (empty($absensi_data) && $jenis_print === 'hari'): ?>
        <div class="alert alert-info">
            <i class="fas fa-info-circle"></i> Tidak ada data absensi untuk periode yang dipilih.
        </div>
    <?php else: ?>
        <!-- Format Detail Per Tanggal -->
        <div class="section-title">
            <i class="fas fa-calendar"></i> Detail Absensi Kehadiran
        </div>
        
        <?php 
        // Group data by date
        $absensi_by_date = [];
        foreach ($absensi_data as $row) {
            $absensi_by_date[$row['tanggal']][] = $row;
        }
        
        if ($jenis_print === 'hari') {
            // Format Per Hari - tampilkan data yang ada saja
            foreach ($absensi_by_date as $tanggal => $data):
            ?>
                <table class="table table-bordered">
                    <thead>
                        <tr>
                            <th>No</th>
                            <th>Nama</th>
                            <th>NIK</th>
                            <th>Jabatan</th>
                            <th>Jam Masuk</th>
                            <th>Lokasi Masuk</th>
                            <th>Jam Pulang</th>
                            <th>Lokasi Pulang</th>
                            <th>Status</th>
                            <th>Terlambat</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $no = 1;
                        foreach ($data as $absensi):
                        ?>
                            <tr>
                                <td style="text-align: center; width: 30px;"><?php echo $no++; ?></td>
                                <td><?php echo htmlspecialchars($absensi['nama_lengkap']); ?></td>
                                <td><?php echo htmlspecialchars($absensi['nik']); ?></td>
                                <td><?php echo htmlspecialchars($absensi['jabatan'] ?? '-'); ?></td>
                                <td><?php echo substr($absensi['jam_masuk'], 0, 5); ?></td>
                                <td style="font-size: 9pt;"><?php echo htmlspecialchars($absensi['lokasi_masuk'] ?? '-'); ?></td>
                                <td><?php echo $absensi['jam_keluar'] ? substr($absensi['jam_keluar'], 0, 5) : '-'; ?></td>
                                <td style="font-size: 9pt;"><?php echo htmlspecialchars($absensi['lokasi_keluar'] ?? '-'); ?></td>
                                <td style="text-align: center;">
                                    <?php if ($absensi['status'] == 'hadir'): ?>
                                        <span class="badge bg-success">Tepat</span>
                                    <?php else: ?>
                                        <span class="badge bg-warning">Terlambat</span>
                                    <?php endif; ?>
                                </td>
                                <td style="text-align: center;">
                                    <?php echo ($absensi['menit_terlambat'] > 0) ? '+' . $absensi['menit_terlambat'] . 'm' : '-'; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endforeach;
        } else {
            // Format Per Minggu/Bulan - tampilkan SEMUA tanggal dalam range
            $start = new DateTime($dari_tanggal);
            $end = new DateTime($sampai_tanggal);
            $end->modify('+1 day');
            
            $interval = new DateInterval('P1D');
            $period = new DatePeriod($start, $interval, $end);
            
            foreach ($period as $date):
                $tanggal = $date->format('Y-m-d');
                $data = $absensi_by_date[$tanggal] ?? [];
            ?>
                <div class="section-title" style="margin-top: 20px; font-size: 11pt;">
                    <i class="fas fa-calendar-day"></i> <?php echo $date->format('d M Y (l)'); ?>
                </div>
                <table class="table table-bordered">
                    <thead>
                        <tr>
                            <th>No</th>
                            <th>Nama</th>
                            <th>NIK</th>
                            <th>Jabatan</th>
                            <th>Jam Masuk</th>
                            <th>Lokasi Masuk</th>
                            <th>Jam Pulang</th>
                            <th>Lokasi Pulang</th>
                            <th>Status</th>
                            <th>Terlambat</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($data)): ?>
                            <tr>
                                <td colspan="10" style="text-align: center; padding: 15px; color: #999;">
                                    <i class="fas fa-ban"></i> Tidak ada data absensi untuk tanggal ini
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php
                            $no = 1;
                            foreach ($data as $absensi):
                            ?>
                                <tr>
                                    <td style="text-align: center; width: 30px;"><?php echo $no++; ?></td>
                                    <td><?php echo htmlspecialchars($absensi['nama_lengkap']); ?></td>
                                    <td><?php echo htmlspecialchars($absensi['nik']); ?></td>
                                    <td><?php echo htmlspecialchars($absensi['jabatan'] ?? '-'); ?></td>
                                    <td><?php echo substr($absensi['jam_masuk'], 0, 5); ?></td>
                                    <td style="font-size: 9pt;"><?php echo htmlspecialchars($absensi['lokasi_masuk'] ?? '-'); ?></td>
                                    <td><?php echo $absensi['jam_keluar'] ? substr($absensi['jam_keluar'], 0, 5) : '-'; ?></td>
                                    <td style="font-size: 9pt;"><?php echo htmlspecialchars($absensi['lokasi_keluar'] ?? '-'); ?></td>
                                    <td style="text-align: center;">
                                        <?php if ($absensi['status'] == 'hadir'): ?>
                                            <span class="badge bg-success">Tepat</span>
                                        <?php else: ?>
                                            <span class="badge bg-warning">Terlambat</span>
                                        <?php endif; ?>
                                    </td>
                                    <td style="text-align: center;">
                                        <?php echo ($absensi['menit_terlambat'] > 0) ? '+' . $absensi['menit_terlambat'] . 'm' : '-'; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            <?php endforeach;
        }
        ?>
    <?php endif; ?>

    <!-- Tabel Karyawan Tidak Masuk -->
    <?php if (!empty($karyawan_tidak_masuk_unique)): ?>
        <div class="page-break" style="margin-top: 30px;"></div>
        <div class="header" style="margin-top: 40px;">
            <h2>Data Karyawan Tidak Masuk</h2>
        </div>

        <?php foreach ($karyawan_tidak_masuk_per_tanggal as $tanggal => $tidak_masuk_list): ?>
            <?php if (!empty($tidak_masuk_list)): ?>
                <div class="section-title" style="margin-top: 20px; font-size: 11pt;">
                    <i class="fas fa-calendar-day"></i> <?php
$hari = [
    'Sunday' => 'Minggu',
    'Monday' => 'Senin',
    'Tuesday' => 'Selasa',
    'Wednesday' => 'Rabu',
    'Thursday' => 'Kamis',
    'Friday' => 'Jumat',
    'Saturday' => 'Sabtu'
];

$nama_hari = $hari[date('l', strtotime($tanggal))];
echo date('d M Y', strtotime($tanggal)) . " ($nama_hari) - " . count($tidak_masuk_list) . " orang tidak masuk";
?>
                </div>
                <table class="table table-bordered">
                    <thead>
                        <tr>
                            <th>No</th>
                            <th>NIK</th>
                            <th>Nama Lengkap</th>
                            <th>Jabatan</th>
                            <th>Departemen</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $no = 1;
                        foreach ($tidak_masuk_list as $karyawan):
                        ?>
                            <tr>
                                <td style="text-align: center; width: 30px;"><?php echo $no++; ?></td>
                                <td><?php echo htmlspecialchars($karyawan['nik']); ?></td>
                                <td><?php echo htmlspecialchars($karyawan['nama_lengkap']); ?></td>
                                <td><?php echo htmlspecialchars($karyawan['jabatan'] ?? '-'); ?></td>
                                <td><?php echo htmlspecialchars($karyawan['nama_departemen'] ?? '-'); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        <?php endforeach; ?>

        <div class="info-row" style="margin-top: 20px;">
            <div class="info-item">
                <span class="info-label">Total Masuk:</span>
                <span style="font-weight: bold; font-size: 14pt; color: #28a745;"><?php echo count($semua_karyawan) - count($karyawan_tidak_masuk_unique); ?> orang</span>
            </div>
            <div class="info-item">
                <span class="info-label">Total Tidak Masuk:</span>
                <span style="font-weight: bold; font-size: 14pt; color: #dc3545;"><?php echo count($karyawan_tidak_masuk_unique); ?> orang</span>
            </div>
        </div>
    <?php endif; ?>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Event listeners for print and close buttons
            document.querySelectorAll('.print-page').forEach(btn => {
                btn.addEventListener('click', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    window.print();
                });
            });

            document.querySelectorAll('.close-page').forEach(btn => {
                btn.addEventListener('click', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    window.close();
                });
            });
        });
    </script>
</body>
</html>
