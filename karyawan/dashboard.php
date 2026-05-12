<?php
$title = "Dashboard Karyawan";
require_once '../includes/config.php';
require_once '../includes/functions.php';

checkLogin();

if ($_SESSION['role'] != 'karyawan') {
    header('Location: ../admin/dashboard.php');
    exit;
}

// Ambil data karyawan dengan departemen
$karyawan_id = $_SESSION['user_id'];
$stmt = $pdo->prepare("SELECT k.*, d.nama_departemen FROM karyawan k LEFT JOIN departemen d ON k.departemen_id = d.id WHERE k.id = ?");
$stmt->execute([$karyawan_id]);
$karyawan = $stmt->fetch();

// Ambil pengaturan
$settings = getSettings();

// Hitung statistik
$today = date('Y-m-d');
$current_month = date('Y-m');

// Absensi hari ini
$stmt = $pdo->prepare("SELECT * FROM absensi WHERE karyawan_id = ? AND tanggal = ?");
$stmt->execute([$karyawan_id, $today]);
$absensi_hari_ini = $stmt->fetch();

// Total hadir bulan ini (aktual absensi)
$stmt = $pdo->prepare("
    SELECT COUNT(*) as total 
    FROM absensi 
    WHERE karyawan_id = ? 
    AND DATE_FORMAT(tanggal, '%Y-%m') = ?
");
$stmt->execute([$karyawan_id, $current_month]);
$total_hadir_bulan_ini = $stmt->fetch()['total'];

// Total keterlambatan bulan ini
$stmt = $pdo->prepare("SELECT COUNT(*) as total FROM absensi WHERE karyawan_id = ? AND DATE_FORMAT(tanggal, '%Y-%m') = ? AND status = 'terlambat'");
$stmt->execute([$karyawan_id, $current_month]);
$total_terlambat_bulan_ini = $stmt->fetch()['total'];

// Total lembur bulan ini
$total_lembur_bulan_ini = 0;
try {
    $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM lembur WHERE karyawan_id = ? AND DATE_FORMAT(tanggal_pengajuan, '%Y-%m') = ?");
    $stmt->execute([$karyawan_id, $current_month]);
    $total_lembur_bulan_ini = $stmt->fetch()['total'];
} catch (Exception $e) {}

// Total kasbon bulan ini
$total_kasbon_bulan_ini = 0;
try {
    $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM kasbon WHERE karyawan_id = ? AND DATE_FORMAT(tanggal_pengajuan, '%Y-%m') = ?");
    $stmt->execute([$karyawan_id, $current_month]);
    $total_kasbon_bulan_ini = $stmt->fetch()['total'];
} catch (Exception $e) {}

// Ambil data absensi 7 hari terakhir
$stmt = $pdo->prepare("
    SELECT 
        tanggal, 
        jam_masuk, 
        status, 
        menit_terlambat
    FROM absensi 
    WHERE karyawan_id = ? 
    AND tanggal >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
    ORDER BY tanggal DESC
");
$stmt->execute([$karyawan_id]);
$absensi_7_hari = $stmt->fetchAll();

// Siapkan array kehadiran untuk 7 hari terakhir hanya dari absensi
$kehadiran_7_hari = [];
foreach ($absensi_7_hari as $row) {
    $kehadiran_7_hari[$row['tanggal']] = array_merge($row, ['type' => 'absensi']);
}
krsort($kehadiran_7_hari);
$kehadiran_7_hari = array_slice($kehadiran_7_hari, 0, 7, true);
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

        .sidebar-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.4);
            z-index: 1040;
            display: none;
        }
        /* BASE LAYOUT */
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

        .main-content {
            min-height: 100vh;
        }    
        
        /* Common Styles */
        .stats-card {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 15px;
            padding: 1.5rem;
            margin-bottom: 1rem;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            transition: transform 0.3s ease;
            height: 100%;
        }
        
        .stats-card:hover {
            transform: translateY(-5px);
        }
        
        .stats-card .card-icon {
            font-size: 2.5rem;
            margin-bottom: 1rem;
        }
        
        .stats-card .card-value {
            font-size: 2rem;
            font-weight: bold;
            margin-bottom: 0.5rem;
        }
        
        .stats-card .card-label {
            font-size: 0.9rem;
            opacity: 0.9;
        }
        
        .welcome-card {
            background: linear-gradient(135deg, #74b9ff 0%, #0984e3 100%);
            color: white;
            border-radius: 15px;
            padding: 2rem;
            margin-bottom: 1.5rem;
        }
        
        .attendance-status {
            padding: 1rem;
            border-radius: 10px;
            margin-bottom: 1rem;
            text-align: center;
            font-weight: bold;
        }
        
        .status-hadir {
            background: linear-gradient(135deg, #d4edda 0%, #c3e6cb 100%);
            color: #155724;
            border: 2px solid #28a745;
        }
        
        .status-belum {
            background: linear-gradient(135deg, #fff3cd 0%, #ffeaa7 100%);
            color: #856404;
            border: 2px solid #ffc107;
        }
        
        .status-terlambat {
            background: linear-gradient(135deg, #f8d7da 0%, #f5c6cb 100%);
            color: #721c24;
            border: 2px solid #dc3545;
        }
        
        .status-izin {
            background: linear-gradient(135deg, #d1ecf1 0%, #bee5eb 100%);
            color: #0c5460;
            border: 2px solid #17a2b8;
        }
        
        .quick-actions {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin-bottom: 1.5rem;
        }
        
        .action-card {
            background: white;
            border-radius: 10px;
            padding: 1.5rem;
            text-align: center;
            box-shadow: 0 3px 10px rgba(0,0,0,0.1);
            transition: all 0.3s ease;
            border: 1px solid #e9ecef;
            text-decoration: none;
            color: inherit;
            display: block;
        }
        
        .action-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.2);
            color: inherit;
            text-decoration: none;
        }
        
        .action-card .action-icon {
            font-size: 2rem;
            margin-bottom: 1rem;
            color: #007bff;
        }
        
        .recent-attendance {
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
        
        .jam-kerja-info {
            background: linear-gradient(135deg, #e3f2fd 0%, #bbdefb 100%);
            border-left: 4px solid #2196f3;
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 1rem;
        }
        
        .karyawan-badge {
            background: #17a2b8;
            color: white;
            padding: 2px 8px;
            border-radius: 12px;
            font-size: 0.75em;
            margin-left: 5px;
        }
        
        .info-box {
            background: #f8f9fa;
            border-radius: 10px;
            padding: 1rem;
            margin-bottom: 1rem;
            border-left: 4px solid #6c757d;
        }
        
        .badge-izin {
            background: linear-gradient(135deg, #17a2b8 0%, #138496 100%);
            color: white;
        }
        
        .disabled-action {
            opacity: 0.6;
            cursor: not-allowed;
        }
        
        .disabled-action:hover {
            transform: none !important;
            box-shadow: 0 3px 10px rgba(0,0,0,0.1) !important;
        }
        
        .table-responsive {
            overflow-x: auto;
        }
        /* ================= DESKTOP ================= */
        @media (min-width: 768px) {

            .sidebar {
                transform: translateX(0);
            }

            .sidebar-overlay {
                display: none !important;
            }

            .main-content {
                margin-left: 260px;
            }
        }

        @media (max-width: 767.98px) {

            .sidebar {
                transform: translateX(-100%);
                transition: transform .3s ease;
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
                padding: 12px;
                margin-top: 0 !important;
                padding-top: 10px !important;
                min-height: auto !important;
                height: auto !important;
            }

            body {
                margin: 0 !important;
                padding: 0 !important;
            }

            .mobile-header {
                background: white;
                padding: 12px;
                margin-bottom: 12px;
                border-radius: 8px;
                box-shadow: 0 2px 8px rgba(0,0,0,0.1);
            }

            .quick-actions {
                grid-template-columns: 1fr;
            }
        }





    </style>
</head>
<body>
    <!-- NAVBAR MOBILE -->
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

    <!-- SIDEBAR OVERLAY -->
    <div class="sidebar-overlay" id="sidebarOverlay"></div>

    <!-- SIDEBAR -->
    <div class="sidebar" id="sidebar">
        <div class="sidebar-brand">
            <div class="d-flex align-items-center">
                <div class="brand-icon">
                    <i class="fas fa-user-tie"></i>
                </div>
                <div>
                    <h3>PT. NAREHAN SUKSES ABADI</h3>
                    <small class="text-white-50">Mechanical & Eletcrical Contractor</small>
                </div>

                <!-- Tombol X Mobile -->
                <button class="btn btn-link text-white ms-auto d-md-none" id="closeSidebarBtn">
                    <i class="fas fa-times"></i>
                </button>
            </div>
        </div>

        <div class="sidebar-nav">
            <ul class="nav flex-column">

                <li class="nav-item">
                    <a class="nav-link active" href="dashboard.php">
                        <i class="fas fa-tachometer-alt"></i>
                        <span>Dashboard</span>
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link <?php echo $absensi_hari_ini ? 'disabled-action' : ''; ?>" 
                    href="absensi.php">
                        <i class="fas fa-qrcode"></i>
                        <span>Absensi Karyawan</span>
                        <?php if ($absensi_hari_ini): ?>
                            <span class="badge bg-warning ms-1">!</span>
                        <?php endif; ?>
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="rekap-kehadiran.php">
                        <i class="fas fa-calendar-check"></i>
                        <span>Rekap Kehadiran</span>
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="pengajuan.php">
                        <i class="fas fa-envelope-open-text"></i>
                        <span>Lembur & Kasbon</span>
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="slip-gaji.php">
                        <i class="fas fa-file-invoice-dollar"></i>
                        <span>Slip Gaji</span>
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="profil.php">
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
    <div class="main-content">
        <!-- Mobile Header -->
        <div class="mobile-header d-md-none">
            <h4 class="fw-bold text-dark mb-1"><?php echo $title; ?></h4>
            <p class="text-muted mb-0">
                <?php echo date('d M Y'); ?> - <?php echo date('H:i:s'); ?>
                <span class="karyawan-badge ms-1"><i class="fas fa-user me-1"></i>Karyawan</span>
            </p>
        </div>

        <!-- Desktop Header -->
        <div class="d-none d-md-flex justify-content-between align-items-center mb-4">
            <div>
                <h4 class="fw-bold text-dark mb-1"><?php echo $title; ?></h4>
                <p class="text-muted mb-0">Selamat datang, <?php echo htmlspecialchars($karyawan['nama_lengkap']); ?> 
                    <span class="karyawan-badge"><i class="fas fa-user me-1"></i>Karyawan</span>
                </p>
            </div>
            <div class="text-end">
                <small class="text-muted d-block"><?php echo date('l, d F Y'); ?></small>
                <small class="fw-semibold">Jam: <span id="current-time"><?php echo date('H:i:s'); ?></span></small>
            </div>
        </div>

        <!-- Welcome Card -->
        <div class="welcome-card">
            <div class="row align-items-center">
                <div class="col-md-8">
                    <h3 class="fw-bold mb-2">Selamat <?php echo getGreeting(); ?>, <?php echo htmlspecialchars($karyawan['nama_lengkap']); ?>! 👋</h3>
                    <p class="mb-0">
                        <?php if ($absensi_hari_ini): ?>
                            Anda sudah melakukan absensi hari ini. Terima kasih!
                        <?php else: ?>
                            Semoga hari Anda menyenangkan. Jangan lupa untuk melakukan absensi sesuai jadwal.
                        <?php endif; ?>
                    </p>
                </div>
                <div class="col-md-4 text-end">
                    <i class="fas fa-user-tie fa-4x opacity-75"></i>
                </div>
            </div>
        </div>

        <!-- Info Jam Kerja -->
        <div class="jam-kerja-info">
            <h6><i class="fas fa-clock me-2"></i>Informasi Jam Kerja Anda</h6>
            <div class="row mt-2">
                <?php if ($karyawan['jenis_jam_kerja'] == 'shift'): ?>
                    <?php 
                    $stmt = $pdo->prepare("SELECT * FROM shift WHERE id = ?");
                    $stmt->execute([$karyawan['shift_id']]);
                    $shift = $stmt->fetch();
                    if ($shift):
                    ?>
                    <div class="col-md-3 col-6 mb-2">
                        <small class="text-muted">Shift:</small>
                        <div class="fw-bold">Standar</div>
                    </div>
                    <div class="col-md-3 col-6 mb-2">
                        <small class="text-muted">Jam Masuk:</small>
                        <div class="fw-bold"><?php echo substr($shift['jam_masuk'], 0, 5); ?></div>
                    </div>
                    <div class="col-md-3 col-6 mb-2">
                        <small class="text-muted">Durasi Kerja:</small>
                        <div class="fw-bold">-</div>
                    </div>
                    <div class="col-md-3 col-6 mb-2">
                        <small class="text-muted">Jam Pulang:</small>
                        <div class="fw-bold"><?php echo substr($shift['jam_keluar'], 0, 5); ?></div>
                    </div>
                    <?php endif; ?>
                <?php else: ?>
                    <div class="col-md-3 col-6 mb-2">
                        <small class="text-muted">Tipe Jam Kerja:</small>
                        <div class="fw-bold">Fleksibel</div>
                    </div>
                    <div class="col-md-3 col-6 mb-2">
                        <small class="text-muted">Jam Mulai:</small>
                        <div class="fw-bold"><?php echo substr($karyawan['jam_fleksibel_mulai'] ?? '06:00', 0, 5); ?></div>
                    </div>
                    <div class="col-md-3 col-6 mb-2">
                        <small class="text-muted">Durasi Kerja:</small>
                        <div class="fw-bold"><?php echo $karyawan['durasi_kerja_fleksibel'] ?? $settings['durasi_kerja_fleksibel'] ?? 8; ?> jam</div>
                    </div>
                    <div class="col-md-3 col-6 mb-2">
                        <small class="text-muted">Jam Selesai:</small>
                        <div class="fw-bold"><?php echo substr($karyawan['jam_fleksibel_selesai'] ?? '18:00', 0, 5); ?></div>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Status Absensi Hari Ini -->
        <div class="attendance-status <?php 
            if ($absensi_hari_ini) {
                echo ($absensi_hari_ini['status'] == 'terlambat' ? 'status-terlambat' : 'status-hadir');
            } else {
                echo 'status-belum';
            }
        ?>">
            <i class="fas <?php 
                if ($absensi_hari_ini) {
                    echo ($absensi_hari_ini['status'] == 'terlambat' ? 'fa-exclamation-triangle' : 'fa-check-circle');
                } else {
                    echo 'fa-clock';
                }
            ?> me-2"></i>
            
            <?php if ($absensi_hari_ini): ?>
                Anda sudah absen hari ini pada pukul <?php echo substr($absensi_hari_ini['jam_masuk'], 0, 5); ?> WIB.
                <?php if ($absensi_hari_ini['status'] == 'terlambat'): ?>
                    - <strong>Terlambat <?php echo $absensi_hari_ini['menit_terlambat']; ?> menit</strong>
                <?php else: ?>
                    - <strong>Tepat Waktu</strong>
                <?php endif; ?>
            <?php else: ?>
                Anda belum melakukan absensi hari ini
            <?php endif; ?>
        </div>

        <!-- Quick Stats -->
        <div class="row mb-4">
            <div class="col-md-3 col-6 mb-3">
                <div class="stats-card">
                    <div class="card-icon">
                        <i class="fas fa-calendar-check"></i>
                    </div>
                    <div class="card-value"><?php echo $total_hadir_bulan_ini; ?></div>
                    <div class="card-label">Hadir</div>
                    <small class="card-label">Bulan Ini</small>
                </div>
            </div>
            <div class="col-md-3 col-6 mb-3">
                <div class="stats-card">
                    <div class="card-icon">
                        <i class="fas fa-clock"></i>
                    </div>
                    <div class="card-value"><?php echo $total_terlambat_bulan_ini; ?></div>
                    <div class="card-label">Keterlambatan</div>
                    <small class="card-label">Bulan Ini</small>
                </div>
            </div>
            <div class="col-md-3 col-6 mb-3">
                <div class="stats-card">
                    <div class="card-icon">
                        <i class="fas fa-briefcase"></i>
                    </div>
                    <div class="card-value"><?php echo $total_lembur_bulan_ini; ?></div>
                    <div class="card-label">Lembur</div>
                    <small class="card-label">Bulan Ini</small>
                </div>
            </div>
            <div class="col-md-3 col-6 mb-3">
                <div class="stats-card">
                    <div class="card-icon">
                        <i class="fas fa-money-bill-wave"></i>
                    </div>
                    <div class="card-value"><?php echo $total_kasbon_bulan_ini; ?></div>
                    <div class="card-label">Kasbon</div>
                    <small class="card-label">Bulan Ini</small>
                </div>
            </div>
        </div>

        <!-- Quick Actions -->
        <div class="quick-actions">
            <a href="absensi.php" class="action-card <?php echo $absensi_hari_ini ? 'disabled-action' : ''; ?>" 
               onclick="return <?php echo $absensi_hari_ini ? 'handleDisabledLink(event)' : 'true'; ?>">
                <div class="action-icon">
                    <i class="fas fa-qrcode"></i>
                </div>
                <h5>Absen Karyawan</h5>
                <p class="text-muted mb-0">
                    <?php if ($absensi_hari_ini): ?>
                        <span class="text-success"><i class="fas fa-check me-1"></i>Sudah absen</span>
                    <?php else: ?>
                        Lakukan absensi
                    <?php endif; ?>
                </p>
            </a>
            
            <a href="rekap-kehadiran.php" class="action-card">
                <div class="action-icon">
                    <i class="fas fa-calendar-check"></i>
                </div>
                <h5>Rekap Kehadiran</h5>
                <p class="text-muted mb-0">Lihat history kehadiran bulan ini</p>
            </a>
            
            <a href="slip-gaji.php" class="action-card">
                <div class="action-icon">
                    <i class="fas fa-file-invoice-dollar"></i>
                </div>
                <h5>Slip Gaji</h5>
                <p class="text-muted mb-0">Download slip gaji</p>
            </a>
            
            <a href="pengajuan.php#lembur" class="action-card">
                <div class="action-icon" style="color: #f5ad4e;">
                    <i class="fas fa-briefcase"></i>
                </div>
                <h5>Pengajuan Lembur</h5>
                <p class="text-muted mb-0">Ajukan lembur & lihat status</p>
            </a>
            
            <a href="pengajuan.php#kasbon" class="action-card">
                <div class="action-icon" style="color: #00f2fe;">
                    <i class="fas fa-money-bill-wave"></i>
                </div>
                <h5>Pengajuan Kasbon</h5>
                <p class="text-muted mb-0">Ajukan kasbon & lihat status</p>
            </a>
        </div>

        <div class="row">
            <!-- Kehadiran 7 Hari Terakhir -->
            <div class="col-lg-8 mb-3">
                <div class="recent-attendance">
                    <h5 class="fw-bold mb-3">
                        <i class="fas fa-history me-2"></i>Kehadiran 7 Hari Terakhir
                    </h5>
                    <div class="table-responsive">
                        <table class="table table-striped table-hover">
                            <thead>
                                <tr>
                                    <th>Tanggal</th>
                                    <th class="d-none d-md-table-cell">Hari</th>
                                    <th>Jam Masuk</th>
                                    <th>Status</th>
                                    <th>Keterangan</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($kehadiran_7_hari)): ?>
                                    <tr>
                                        <td colspan="5" class="text-center text-muted py-3">
                                            <i class="fas fa-clock fa-2x mb-2"></i><br>
                                            Tidak ada data kehadiran 7 hari terakhir
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($kehadiran_7_hari as $tanggal => $data): ?>
                                        <tr>
                                            <td><?php echo date('d/m', strtotime($tanggal)); ?>
                                                <small class="d-md-none d-block text-muted"><?php echo getHariIndonesia(date('l', strtotime($tanggal))); ?></small>
                                            </td>
                                            <td class="d-none d-md-table-cell"><?php echo getHariIndonesia(date('l', strtotime($tanggal))); ?></td>
                                            <td>
                                                <?php if ($data['type'] == 'absensi' && $data['jam_masuk']): ?>
                                                    <?php echo substr($data['jam_masuk'], 0, 5); ?>
                                                <?php else: ?>
                                                    -
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ($data['type'] == 'izin'): ?>
                                                    <span class="badge badge-izin">
                                                        <i class="fas fa-user-clock me-1"></i>Izin
                                                    </span>
                                                <?php elseif ($data['jam_masuk']): ?>
                                                    <?php if ($data['status'] == 'hadir'): ?>
                                                        <span class="badge bg-success">Tepat</span>
                                                    <?php else: ?>
                                                        <span class="badge bg-warning">Telat</span>
                                                    <?php endif; ?>
                                                <?php else: ?>
                                                    <span class="badge bg-secondary">-</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ($data['type'] == 'izin'): ?>
                                                    <small><?php echo ucfirst($data['jenis_izin']); ?></small>
                                                <?php elseif ($data['menit_terlambat'] > 0): ?>
                                                    <small><?php echo $data['menit_terlambat']; ?>m</small>
                                                <?php else: ?>
                                                    <small><?php echo $data['status'] == 'hadir' ? 'Tepat' : 'Telat'; ?></small>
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

            <!-- Informasi Penting -->
            <div class="col-lg-4">
                <div class="info-box">
                    <h6><i class="fas fa-info-circle me-2"></i>Informasi Penting</h6>
                    <ul class="list-unstyled mt-3">
                        <li class="mb-2">
                            <i class="fas fa-clock text-warning me-2"></i>
                            <small>Harap <strong>absen tepat waktu</strong></small>
                        </li>
                        <li class="mb-2">
                            <i class="fas fa-ban text-danger me-2"></i>
                            <small>Tidak absen pulang sebelum jam kerja berakhir</small>
                        </li>
                    </ul>
                </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        const toggleBtn = document.getElementById('toggleSidebar');
        const sidebar = document.getElementById('sidebar');
        const overlay = document.getElementById('sidebarOverlay');
        const closeBtn = document.getElementById('closeSidebarBtn');

        function openSidebar(e) {
            if (e) e.stopPropagation();
            sidebar.classList.add('show');
            overlay.classList.add('show');
        }

        function closeSidebar(e) {
            if (e && e.type === 'click' && overlay.contains(e.target) && e.target === overlay) {
                e.stopPropagation();
            }
            sidebar.classList.remove('show');
            overlay.classList.remove('show');
        }

        if (toggleBtn) toggleBtn.addEventListener('click', openSidebar);
        if (closeBtn) closeBtn.addEventListener('click', closeSidebar);
        if (overlay) overlay.addEventListener('click', closeSidebar);
        
        // Proper event delegation for mobile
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
    </script>

    <script>


        // Handle disabled links
        function handleDisabledLink(event) {
            event.preventDefault();
            alert('Anda tidak perlu melakukan absensi hari ini karena sudah memiliki izin yang disetujui atau sudah absen.');
            return false;
        }

        // Update waktu real-time
        function updateTime() {
            const now = new Date();
            const options = { 
                hour: '2-digit', 
                minute: '2-digit',
                second: '2-digit'
            };
            const timeString = now.toLocaleTimeString('id-ID', options);
            document.getElementById('current-time').textContent = timeString;
        }
        
        // Initialize time update
        setInterval(updateTime, 1000);
        
        // Update time initially
        updateTime();

        // Alert untuk disabled action pada card
        document.addEventListener('DOMContentLoaded', function() {
            const disabledCards = document.querySelectorAll('.action-card.disabled-action');
            disabledCards.forEach(card => {
                card.addEventListener('click', function(e) {
                    e.preventDefault();
                    alert('Anda tidak perlu melakukan absensi hari ini karena sudah memiliki izin yang disetujui atau sudah absen.');
                });
            });
        });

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
    </script>
</body>
</html>

<?php
// Fungsi helper untuk greeting
function getGreeting() {
    $hour = date('H');
    if ($hour < 12) {
        return 'Pagi';
    } elseif ($hour < 15) {
        return 'Siang';
    } elseif ($hour < 19) {
        return 'Sore';
    } else {
        return 'Malam';
    }
}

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
?>