<?php
$title = "Rekap Kehadiran";
require_once '../includes/config.php';
require_once '../includes/functions.php';

checkLogin();

if ($_SESSION['role'] != 'karyawan') {
    header('Location: ../admin/dashboard.php');
    exit;
}

// Ambil data karyawan
$karyawan_id = $_SESSION['user_id'];
$stmt = $pdo->prepare("SELECT * FROM karyawan WHERE id = ?");
$stmt->execute([$karyawan_id]);
$karyawan = $stmt->fetch();

// Ambil parameter filter - DEFAULT ke bulan sekarang
$bulan = $_GET['bulan'] ?? date('Y-m');
$tahun = $_GET['tahun'] ?? date('Y');

// Hitung range tanggal
$awal_bulan = $bulan . '-01';
$akhir_bulan = date('Y-m-t', strtotime($awal_bulan));

// Query absensi yang lebih sederhana dan reliable
$stmt = $pdo->prepare("
    SELECT a.*, 
           TIME_FORMAT(a.jam_masuk, '%H:%i') as jam_masuk_format,
           TIME_FORMAT(a.jam_keluar, '%H:%i') as jam_keluar_format
    FROM absensi a 
    WHERE a.karyawan_id = ? 
    AND a.tanggal >= ? 
    AND a.tanggal <= ?
    ORDER BY a.tanggal DESC
");
$stmt->execute([$karyawan_id, $awal_bulan, $akhir_bulan]);
$absensi_list = $stmt->fetchAll();



// Gabungkan data absensi dan izin
$rekap_data = [];

// Tambahkan absensi
foreach ($absensi_list as $absensi) {
    // Auto-convert lokasi masuk jika masih format GPS "Lat: X, Lon: Y"
    $lokasi_masuk = $absensi['lokasi_masuk'] ?? '';
    if (strpos($lokasi_masuk, 'Lat:') !== false && $absensi['latitude'] && $absensi['longitude']) {
        $lokasi_masuk = reverseGeocode($absensi['latitude'], $absensi['longitude']);
    }
    
    // Auto-convert lokasi keluar jika masih format GPS "Lat: X, Lon: Y"
    $lokasi_keluar = $absensi['lokasi_keluar'] ?? '';
    if (strpos($lokasi_keluar, 'Lat:') !== false && $absensi['latitude_keluar'] && $absensi['longitude_keluar']) {
        $lokasi_keluar = reverseGeocode($absensi['latitude_keluar'], $absensi['longitude_keluar']);
    }
    
    $rekap_data[$absensi['tanggal']] = [
        'type' => 'absensi',
        'jam_masuk' => $absensi['jam_masuk_format'],
        'jam_keluar' => $absensi['jam_keluar_format'],
        'status' => $absensi['status'],
        'menit_terlambat' => $absensi['menit_terlambat'],
        'latitude' => $absensi['latitude'],
        'longitude' => $absensi['longitude'],
        'latitude_keluar' => $absensi['latitude_keluar'],
        'longitude_keluar' => $absensi['longitude_keluar'],
        'lokasi_masuk' => $lokasi_masuk,
        'lokasi_keluar' => $lokasi_keluar
    ];
}



// Urutkan berdasarkan tanggal terbaru
krsort($rekap_data);

// Hitung statistik
$total_hari = count($rekap_data);
$tepat_waktu = 0;
$terlambat = 0;
$total_menit_terlambat = 0;

foreach ($rekap_data as $data) {
    if ($data['status'] == 'hadir') {
        $tepat_waktu++;
    } else {
        $terlambat++;
        $total_menit_terlambat += $data['menit_terlambat'];
    }
}

// Hitung total hari kerja bulan ini
$total_hari_kerja = hitungHariKerja($bulan);

$bolos = $total_hari_kerja - ($tepat_waktu + $terlambat);
if ($bolos < 0) $bolos = 0;


// Persentase kehadiran (HR style)
$persentase_hadir = $total_hari_kerja > 0 
    ? round(($tepat_waktu / $total_hari_kerja) * 100, 1) 
    : 0;

// DEBUG - show data count
echo "<!-- DEBUG: Query dari $awal_bulan sampai $akhir_bulan | absensi_list=" . count($absensi_list) . " records | rekap_data=" . count($rekap_data) . " records -->";

?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=5.0, user-scalable=yes">
    <title><?php echo $title; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
    <style>

        body {
            margin: 0;
            padding: 0;
        }

        .sidebar {
            width: 260px;
            min-height: 100vh;
            background: #1f2937;
            color: white;
            position: fixed;
            left: 0;
            top: 0;
            transition: transform .3s ease;
            z-index: 1050;
        }
        @media (max-width: 767.98px) {

            .sidebar {
                transform: translateX(-100%);
            }

            .sidebar.show {
                transform: translateX(0);
            }

            .sidebar-overlay {
                display: none;
            }

            .sidebar-overlay.show {
                display: block;
            }

            .main-content {
                margin-left: 0 !important;
                padding: 1rem;
            }
        }

        
        /* Common Styles */
        .stats-card {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 15px;
            padding: 1.5rem;
            margin-bottom: 1rem;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            height: 100%;
        }
        
        .stats-card.success {
            background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
        }
        
        .stats-card.warning {
            background: linear-gradient(135deg, #ffc107 0%, #fd7e14 100%);
        }
        
        .stats-card.info {
            background: linear-gradient(135deg, #17a2b8 0%, #138496 100%);
        }
        
        .filter-card {
            background: white;
            border-radius: 15px;
            padding: 1.5rem;
            box-shadow: 0 3px 10px rgba(0,0,0,0.1);
            margin-bottom: 1.5rem;
        }
        
        .table th {
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
            border-bottom: 2px solid #dee2e6;
            font-weight: 600;
        }
        
        .export-btn {
            background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
            border: none;
            color: white;
        }
        
        .table-responsive {
            overflow-x: auto;
        }
        
        .karyawan-badge {
            background: #17a2b8;
            color: white;
            padding: 2px 8px;
            border-radius: 12px;
            font-size: 0.75em;
            margin-left: 5px;
        }
        
        .progress {
            height: 10px;
            border-radius: 5px;
            margin-top: 5px;
        }
        
        .progress-bar {
            border-radius: 5px;
        }
        
        .rekap-date {
            font-weight: 600;
            color: #495057;
            margin-bottom: 0.25rem;
        }
        
        .rekap-info {
            display: flex;
            justify-content: space-between;
            font-size: 0.85rem;
            margin-bottom: 0.5rem;
        }
        
        .rekap-status {
            display: inline-block;
            margin-top: 0.5rem;
        }
        
        .info-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.25rem;
            font-size: 0.8rem;
        }
        #pdf-report {
            position: absolute;
            left: -9999px;
            top: 0;
            width: 800px;
            background: white;
        }

        

    </style>
</head>
<body>
    <!-- Mobile Menu Button -->
    <nav class="navbar navbar-light bg-white shadow-sm d-md-none position-relative">
        <div class="container-fluid">

            <button class="btn btn-outline-primary" id="toggleSidebar">
                <i class="fas fa-bars"></i>
            </button>

            <span class="navbar-brand position-absolute top-50 start-50 translate-middle mb-0 h6">
                NSA Project
            </span>

        </div>
    </nav>

    <!-- Sidebar Overlay -->
    <div class="sidebar-overlay" id="sidebarOverlay"></div>

    <!-- Sidebar -->
    <div class="sidebar">
        <div class="sidebar-brand">
            <div class="d-flex align-items-center">
                <div class="brand-icon">
                    <i class="fas fa-user-tie"></i>
                </div>
                <div>
                    <h3>PT. NAREHAN SUKSES ABADI</h3>
                    <small class="text-white-50">Mechanical & Electrical Contractor</small>
                </div>
                <button class="btn btn-link text-white ms-auto d-md-none" id="closeSidebarBtn">
                    <i class="fas fa-times"></i>
                </button>
            </div>
        </div>
        
        <div class="sidebar-nav">
            <ul class="nav flex-column">
                <li class="nav-item">
                    <a class="nav-link sidebar-link" href="dashboard.php">
                        <i class="fas fa-tachometer-alt"></i>
                        <span>Dashboard</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link sidebar-link" href="absensi.php">
                        <i class="fas fa-qrcode"></i>
                        <span>Absensi Karyawan</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link active sidebar-link" href="rekap-kehadiran.php">
                        <i class="fas fa-calendar-check"></i>
                        <span>Rekap Kehadiran</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link sidebar-link" href="pengajuan.php">
                        <i class="fas fa-envelope-open-text"></i>
                        <span>Lembur & Kasbon</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link sidebar-link" href="slip-gaji.php">
                        <i class="fas fa-file-invoice-dollar"></i>
                        <span>Slip Gaji</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link sidebar-link" href="profil.php">
                        <i class="fas fa-user-cog"></i>
                        <span>Profil Saya</span>
                    </a>
                </li>
                
                <li class="nav-item mt-3">
                    <a class="nav-link text-warning" href="../includes/logout.php">
                        <i class="fas fa-sign-out-alt"></i>
                        <span>Keluar Sistem</span>
                    </a>
                </li>
            </ul>
        </div>
    </div>

    <!-- Main Content -->

    <div class="main-content" id="area-pdf">

        <!-- Mobile Header -->
        <div class="mobile-header d-md-none">
            <h4 class="fw-bold text-dark mb-1"><?php echo $title; ?></h4>
            <p class="text-muted mb-0">
                Bulan: <?php echo date('F Y', strtotime($bulan)); ?>
                <span class="karyawan-badge ms-1"><i class="fas fa-user me-1"></i>Karyawan</span>
            </p>
        </div>

        <!-- Desktop Header -->
        <div class="d-none d-md-flex justify-content-between align-items-center mb-4">
            <div>
                <h4 class="fw-bold text-dark mb-1"><?php echo $title; ?></h4>
                <p class="text-muted mb-0">Rekap kehadiran dan keterlambatan bulanan 
                    <span class="karyawan-badge"><i class="fas fa-user me-1"></i>Karyawan</span>
                </p>
            </div>
            <div class="text-end">
                <small class="text-muted d-block">Bulan: <?php echo date('F Y', strtotime($bulan)); ?></small>
                <small class="fw-semibold">Total: <?php echo $total_hari; ?> hari</small>
            </div>
        </div>

        <!-- Quick Stats -->
        <div class="row mb-4">
            <div class="col-md-3 col-4 mb-5">
                <div class="stats-card">
                    <div class="card-value"><?php echo $total_hari; ?></div>
                    <div class="card-label">Hari Hadir</div>
                    <small class="card-label d-block">Bulan <?php echo date('M Y', strtotime($bulan)); ?></small>
                </div>
            </div>
            <div class="col-md-3 col-4 mb-5">
                <div class="stats-card success">
                    <div class="card-value"><?php echo $tepat_waktu; ?></div>
                    <div class="card-label">Tepat Waktu</div>
                    <small class="card-label d-block">Hadir sesuai jam</small>
                </div>
            </div>
            <div class="col-md-3 col-4 mb-5">
                <div class="stats-card warning">
                    <div class="card-value"><?php echo $terlambat; ?></div>
                    <div class="card-label">Telat</div>
                    <small class="card-label d-block"><?php echo $total_menit_terlambat; ?> menit total</small>
                </div>
            </div>
            </div>

        <!-- Persentase Kehadiran -->
        <div class="filter-card mb-3">
            <div class="row align-items-center">
                <div class="col-md-6">
                    <h6 class="mb-0">Persentase Kehadiran</h6>
                    <small class="text-muted">
                        Hadir / <?php echo $total_hari_kerja; ?> Hari Kerja
                    </small>
                </div>
                <div class="col-md-6">
                    <div class="d-flex align-items-center">
                        <div class="flex-grow-1 me-3">
                            <div class="progress">
                                <div class="progress-bar bg-success" role="progressbar" 
                                     style="width: <?php echo $persentase_hadir; ?>%">
                                </div>
                            </div>
                        </div>
                        <div class="fw-bold"><?php echo $persentase_hadir; ?>%</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Filter -->
        <div class="filter-card">
            <form method="GET" class="row g-3">
                <div class="col-md-4">
                    <label class="form-label">Pilih Bulan</label>
                    <input type="month" class="form-control" name="bulan" value="<?php echo $bulan; ?>" 
                           max="<?php echo date('Y-m'); ?>">
                </div>
                <div class="col-md-4 d-flex align-items-end">
                    <div>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-filter me-2"></i>Filter
                        </button>
                        <a href="rekap-kehadiran.php" class="btn btn-outline-secondary">
                            <i class="fas fa-refresh me-2"></i>Reset
                        </a>
                    </div>
                </div>
                <div class="col-md-4 d-flex align-items-end justify-content-md-end">
                    <div>
                        <button type="button" class="btn export-btn" onclick="exportToPDF()">
                            <i class="fas fa-file-pdf me-2"></i>Export PDF
                        </button>
                    </div>
                </div>
            </form>
        </div>

        <!-- AREA KHUSUS PDF -->
        <div id="pdf-report" style="padding:30px; font-family:Arial; color:#000;">

            <!-- JUDUL -->
            <div style="text-align:center; margin-bottom:20px;">
                <h2 style="margin:0;">REKAP KEHADIRAN KARYAWAN</h2>
                <p style="margin:5px 0;">
                    Bulan: <?php echo date('F Y', strtotime($bulan)); ?><br>
                    Dicetak: <?php echo date('d/m/Y H:i'); ?>
                </p>
                <hr>
            </div>

            <!-- INFO KARYAWAN -->
            <table width="100%" style="font-size:14px; margin-bottom:15px;">
                <tr>
                    <td width="50%">
                        <strong>Nama</strong><br>
                        <?php echo htmlspecialchars($karyawan['nama_lengkap']); ?>
                    </td>
                    <td width="50%">
                        <strong>NIK</strong><br>
                        <?php echo htmlspecialchars($karyawan['nik']); ?>
                    </td>
                </tr>
            </table>

            <!-- STATISTIK TENGAH -->
<!-- STATISTIK SIMPLE -->
            <div style="margin:15px 0; font-size:14px;">
                <strong>Hari Kerja:</strong> <?php echo $total_hari_kerja; ?> |
                <strong>Hadir:</strong> <?php echo $tepat_waktu; ?> |
                <strong>Terlambat:</strong> <?php echo $terlambat; ?>
            </div>

            <!-- TABEL ABSENSI -->
            <table border="1" width="100%" cellspacing="0" cellpadding="6" style="font-size:12px; border-collapse:collapse;">
                <thead style="background:#eee;">
                    <tr>
                        <th>Tanggal</th>
                        <th>Jam Masuk</th>
                        <th>Lokasi Masuk</th>
                        <th>Jam Keluar</th>
                        <th>Lokasi Keluar</th>
                        <th>Status</th>
                        <th>Terlambat</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rekap_data as $tanggal => $data): ?>
                    <tr>
                        <td><?php echo date('d/m/Y', strtotime($tanggal)); ?></td>
                        <td><?php echo $data['jam_masuk'] ?? '-'; ?></td>
                        <td><small><?php echo htmlspecialchars($data['lokasi_masuk'] ?? '-'); ?></small></td>
                        <td><?php echo $data['jam_keluar'] ?? '-'; ?></td>
                        <td><small><?php echo htmlspecialchars($data['lokasi_keluar'] ?? '-'); ?></small></td>
                        <td><?php echo ucfirst($data['status']); ?></td>
                        <td><?php echo $data['menit_terlambat']; ?> m</td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

        </div>



        <!-- Mobile Rekap List (hanya tampil di mobile) -->
        <div class="d-md-none">
            <h5 class="fw-bold mb-3">
                <i class="fas fa-list me-2"></i>Daftar Kehadiran
            </h5>
            
            <?php if (empty($rekap_data)): ?>
                <div class="text-center text-muted py-4">
                    <i class="fas fa-calendar-times fa-2x mb-2"></i><br>
                    <p>Tidak ada data kehadiran untuk bulan ini</p>
                </div>
            <?php else: ?>
                <?php foreach ($rekap_data as $tanggal => $data): ?>
                    <?php 
                    $item_class = '';
                    if ($data['status'] == 'terlambat') {
                        $item_class = 'rekap-item-terlambat';
                    } else {
                        $item_class = 'rekap-item-tepat';
                    }
                    ?>
                    <div class="rekap-item <?php echo $item_class; ?>">
                        <div class="rekap-date">
                            <?php echo date('d M Y', strtotime($tanggal)); ?>
                            <small class="text-muted ms-1">(<?php echo getHariIndonesia(date('l', strtotime($tanggal))); ?>)</small>
                        </div>
                        
                        <div class="rekap-info">
                            <div>
                                <?php if ($data['jam_masuk']): ?>
                                    <span class="info-badge">
                                        <i class="fas fa-sign-in-alt text-primary"></i>
                                        <?php echo $data['jam_masuk']; ?>
                                    </span>
                                <?php endif; ?>
                                <?php if ($data['jam_keluar']): ?>
                                    <span class="info-badge ms-2">
                                        <i class="fas fa-sign-out-alt text-success"></i>
                                        <?php echo $data['jam_keluar']; ?>
                                    </span>
                                <?php endif; ?>
                            </div>
                            <div>
                                <?php if ($data['jam_masuk']): ?>
                                    <?php if ($data['status'] == 'hadir'): ?>
                                        <span class="badge bg-success">
                                            <i class="fas fa-check me-1"></i>Tepat
                                        </span>
                                    <?php else: ?>
                                        <span class="badge bg-warning">
                                            <i class="fas fa-clock me-1"></i>Telat
                                        </span>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="badge bg-secondary">
                                        <i class="fas fa-times me-1"></i>Tidak
                                    </span>
                                <?php endif; ?>
                            </div>
                        </div>
                        
                        <div class="rekap-status">
                            <?php if ($data['menit_terlambat'] > 0): ?>
                                <small class="text-warning">
                                    <i class="fas fa-exclamation-triangle me-1"></i>
                                    Telat <?php echo $data['menit_terlambat']; ?> menit
                                </small>
                            <?php elseif ($data['jam_masuk']): ?>
                                <small class="text-success">
                                    <i class="fas fa-check-circle me-1"></i>
                                    Hadir sesuai jadwal
                                </small>
                            <?php else: ?>
                                <small class="text-muted">
                                    <i class="fas fa-calendar-times me-1"></i>
                                    Tidak ada absensi
                                </small>
                            <?php endif; ?>
                        </div>
                        
                        <?php if ($data['lokasi_masuk']): ?>
                            <div class="mt-2">
                                <small class="text-info d-block">
                                    <i class="fas fa-location-dot me-1"></i><strong>Masuk:</strong><br>
                                    <?php echo htmlspecialchars($data['lokasi_masuk']); ?>
                                </small>
                            </div>
                        <?php endif; ?>
                        
                        <?php if ($data['lokasi_keluar']): ?>
                            <div class="mt-2">
                                <small class="text-success d-block">
                                    <i class="fas fa-location-dot me-1"></i><strong>Keluar:</strong><br>
                                    <?php echo htmlspecialchars($data['lokasi_keluar']); ?>
                                </small>
                            </div>
                        <?php endif; ?>
                        
                        <?php if ($data['latitude'] && $data['longitude']): ?>
                            <div class="mt-1">
                                <span class="badge bg-success">
                                    <i class="fas fa-check-circle me-1"></i>GPS Valid
                                </span>
                            </div>
                            <hr>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <!-- Tabel Rekap (hanya tampil di desktop) -->
        <div class="card d-none d-md-block">
            <div class="card-header">
                <h5 class="card-title mb-0">
                    <i class="fas fa-list me-2"></i>Daftar Kehadiran Bulan <?php echo date('F Y', strtotime($bulan)); ?>
                    <span class="badge bg-primary ms-2"><?php echo $total_hari; ?> hari</span>
                </h5>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-striped table-hover">
                        <thead>
                            <tr>
                                <th>Tanggal</th>
                                <th>Hari</th>
                                <th>Jam Masuk</th>
                                <th>Lokasi Masuk</th>
                                <th>Jam Keluar</th>
                                <th>Lokasi Keluar</th>
                                <th>Status</th>
                                <th>Terlambat</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($rekap_data)): ?>
                                <tr>
                                    <td colspan="8" class="text-center text-muted py-3">
                                        <i class="fas fa-calendar-times fa-2x mb-2"></i><br>
                                        Tidak ada data kehadiran untuk bulan ini
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($rekap_data as $tanggal => $data): ?>
                                    <tr>
                                        <td><?php echo date('d/m/Y', strtotime($tanggal)); ?></td>
                                        <td><?php echo getHariIndonesia(date('l', strtotime($tanggal))); ?></td>
                                        <td>
                                            <?php if ($data['jam_masuk']): ?>
                                                <small><?php echo $data['jam_masuk']; ?></small>
                                            <?php else: ?>
                                                <small class="text-muted">-</small>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($data['lokasi_masuk']): ?>
                                                <small class="text-info">
                                                    <i class="fas fa-location-dot me-1"></i>
                                                    <?php echo htmlspecialchars($data['lokasi_masuk']); ?>
                                                </small>
                                            <?php else: ?>
                                                <small class="text-muted">-</small>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($data['jam_keluar']): ?>
                                                <small><?php echo $data['jam_keluar']; ?></small>
                                            <?php else: ?>
                                                <small class="text-muted">-</small>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($data['lokasi_keluar']): ?>
                                                <small class="text-success">
                                                    <i class="fas fa-location-dot me-1"></i>
                                                    <?php echo htmlspecialchars($data['lokasi_keluar']); ?>
                                                </small>
                                            <?php else: ?>
                                                <small class="text-muted">-</small>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($data['jam_masuk']): ?>
                                                <?php if ($data['status'] == 'hadir'): ?>
                                                    <span class="badge bg-success">
                                                        <i class="fas fa-check me-1"></i>Tepat Waktu
                                                    </span>
                                                <?php else: ?>
                                                    <span class="badge bg-warning">
                                                        <i class="fas fa-clock me-1"></i>Terlambat
                                                    </span>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <span class="badge bg-secondary">
                                                    <i class="fas fa-times me-1"></i>Tidak Absen
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($data['menit_terlambat'] > 0): ?>
                                                <small class="text-warning">
                                                    <i class="fas fa-exclamation-triangle me-1"></i>
                                                    <?php echo $data['menit_terlambat']; ?> menit
                                                </small>
                                            <?php else: ?>
                                                <small class="text-muted">-</small>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>

    <script>
        // Mobile Sidebar Functions
        const sidebar = document.querySelector('.sidebar');
        const overlay = document.getElementById('sidebarOverlay');
        const toggleBtn = document.getElementById('toggleSidebar');
        const closeBtn = document.getElementById('closeSidebarBtn');

        function openSidebar() {
            sidebar.classList.add('show');
            overlay.classList.add('show');
            document.body.style.overflow = 'hidden';
        }

        function closeSidebar() {
            sidebar.classList.remove('show');
            overlay.classList.remove('show');
            document.body.style.overflow = '';
        }

        toggleBtn.addEventListener('click', openSidebar);
        overlay.addEventListener('click', closeSidebar);
        closeBtn.addEventListener('click', closeSidebar);

        // Proper event delegation for sidebar
        document.addEventListener('click', function(event) {
            const isButton = event.target.closest('button, a, input[type="button"], input[type="submit"], [role="button"]');
            const isForm = event.target.closest('form');
            
            if (
                !isButton &&
                !isForm &&
                window.innerWidth < 769 &&
                sidebar.classList.contains('show') &&
                !sidebar.contains(event.target) &&
                !toggleBtn.contains(event.target)
            ) {
                closeSidebar();
            }
        }, true);

        // Handle sidebar nav links (iOS compatible)
        document.querySelectorAll('.sidebar-link').forEach(link => {
            link.addEventListener('click', (e) => {
                e.stopPropagation();
                if (window.innerWidth < 768) {
                    closeSidebar();
                }
            });
        });

        async function exportToPDF() {
            const { jsPDF } = window.jspdf;
            const element = document.getElementById('pdf-report');

            const canvas = await html2canvas(element, {
                scale: 2,
                useCORS: true
            });

            const imgData = canvas.toDataURL('image/png');
            const pdf = new jsPDF('p', 'mm', 'a4');

            const imgWidth = 210;
            const imgHeight = canvas.height * imgWidth / canvas.width;

            pdf.addImage(imgData, 'PNG', 0, 0, imgWidth, imgHeight);
            pdf.save('rekap-kehadiran.pdf');
        }


        
        // Handle orientation change
        window.addEventListener('orientationchange', function() {
            setTimeout(() => {
                if (window.innerWidth >= 769) {
                    closeSidebar();
                }
            }, 300);
        });
        
        // Handle resize for mobile
        window.addEventListener('resize', function() {
            if (window.innerWidth >= 769) {
                closeSidebar();
            }
        });
        
        // Initialize month input max date
        document.addEventListener('DOMContentLoaded', function() {
            const monthInput = document.querySelector('input[type="month"]');
            if (monthInput) {
                const today = new Date();
                const maxMonth = today.getFullYear() + '-' + 
                                String(today.getMonth() + 1).padStart(2, '0');
                monthInput.max = maxMonth;
            }
        });
    </script>
</body>
</html>

<?php
// Fungsi helper untuk hari Indonesia
    function getHariIndonesia($hari) {
        $hari_indonesia = [
            'Monday' => 'Senin',
            'Tuesday' => 'Selasa',
            'Wednesday' => 'Rabu',
            'Thursday' => 'Kamis',
            'Friday' => 'Jumat',
            'Saturday' => 'Sabtu',
            'Sunday' => 'Minggu'
        ];
        return $hari_indonesia[$hari] ?? $hari;
    }
    function hitungHariKerja($bulan) {
        $start = new DateTime($bulan . '-01');
        $end   = new DateTime($start->format('Y-m-t'));

        $hariKerja = 0;

        while ($start <= $end) {
            $dayOfWeek = $start->format('N'); // 1 = Senin, 7 = Minggu
            
            // Hitung Senin–Jumat saja
            if ($dayOfWeek < 6) {
                $hariKerja++;
            }

            $start->modify('+1 day');
        }

        return $hariKerja;
    }

?>