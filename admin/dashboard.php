<?php
$title = "Dashboard Admin";
require_once '../includes/config.php';
require_once '../includes/functions.php';

checkLogin();

if ($_SESSION['role'] != 'admin') {
    header('Location: ../karyawan/dashboard.php');
    exit;
}

// Hitung statistik
$stats = [];
$stmt = $pdo->query("SELECT COUNT(*) as total FROM karyawan");
$stats['total_karyawan'] = $stmt->fetch()['total'];

$stmt = $pdo->query("SELECT COUNT(*) as total FROM absensi WHERE tanggal = CURDATE()");
$stats['absensi_hari_ini'] = $stmt->fetch()['total'];

$stmt = $pdo->query("SELECT COUNT(*) as total FROM lembur WHERE status = 'pending'");
$stats['lembur_pending_count'] = $stmt->fetch()['total'];

$stmt = $pdo->query("SELECT COUNT(*) as total FROM kasbon WHERE status = 'pending'");
$stats['kasbon_pending_count'] = $stmt->fetch()['total'];

$stats['pengajuan_pending'] = $stats['lembur_pending_count'] + $stats['kasbon_pending_count'];

$stmt = $pdo->query("SELECT COUNT(*) as total FROM absensi WHERE tanggal = CURDATE() AND status = 'terlambat'");
$stats['terlambat_hari_ini'] = $stmt->fetch()['total'];

$stmt = $pdo->query("SELECT COUNT(*) as total FROM lembur WHERE status = 'pending'");
$stats['lembur_pending'] = $stmt->fetch()['total'];

// Data untuk chart 7 hari terakhir
$absensi_data = [];
$labels = [];
for ($i = 6; $i >= 0; $i--) {
    $date = date('Y-m-d', strtotime("-$i days"));
    $labels[] = date('d M', strtotime($date));
    
    $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM absensi WHERE tanggal = ?");
    $stmt->execute([$date]);
    $absensi_data[] = $stmt->fetch()['total'];
}

// Data aktivitas terbaru
$stmt = $pdo->query("
    SELECT 'absensi' as type, a.tanggal, a.jam_masuk, k.nama_lengkap, a.status
    FROM absensi a 
    JOIN karyawan k ON a.karyawan_id = k.id 
    WHERE a.tanggal = CURDATE() 
    ORDER BY a.jam_masuk DESC 
    LIMIT 3
");
$recent_absensi = $stmt->fetchAll();

// Data lembur pending
$stmt = $pdo->query("
    SELECT 'lembur' as type, l.tanggal_pengajuan, k.nama_lengkap, l.durasi_jam, l.status
    FROM lembur l 
    JOIN karyawan k ON l.karyawan_id = k.id 
    WHERE l.status = 'pending' 
    ORDER BY l.tanggal_pengajuan DESC 
    LIMIT 3
");
$recent_lembur = $stmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $title; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
    <style>
        .stat-card {
            background: white;
            border-radius: 12px;
            padding: 1.5rem;
            box-shadow: 0 4px 12px rgba(0,0,0,0.08);
            border: 1px solid #e9ecef;
            transition: transform 0.2s ease;
            height: 100%;
        }
        
        .stat-card:hover {
            transform: translateY(-3px);
        }
        
        .stat-icon {
            width: 56px;
            height: 56px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 1rem;
            font-size: 1.5rem;
        }
        
        .stat-card.primary .stat-icon { background: rgba(0,123,255,0.1); color: #007bff; border-left: 4px solid #007bff; }
        .stat-card.success .stat-icon { background: rgba(40,167,69,0.1); color: #28a745; border-left: 4px solid #28a745; }
        .stat-card.warning .stat-icon { background: rgba(255,193,7,0.1); color: #ffc107; border-left: 4px solid #ffc107; }
        .stat-card.danger .stat-icon { background: rgba(220,53,69,0.1); color: #dc3545; border-left: 4px solid #dc3545; }
        .stat-card.info .stat-icon { background: rgba(23,162,184,0.1); color: #17a2b8; border-left: 4px solid #17a2b8; }
        
        .stat-number {
            font-size: 1.8rem;
            font-weight: 700;
            margin-bottom: 0.25rem;
            color: #2c3e50;
        }
        
        .stat-label {
            font-size: 0.9rem;
            color: #6c757d;
            margin-bottom: 0.5rem;
            font-weight: 500;
        }
        
        .stat-detail {
            font-size: 0.8rem;
            color: #6c757d;
            margin-top: 0.5rem;
        }
        
        .card {
            border-radius: 12px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.08);
            border: 1px solid #e9ecef;
            margin-bottom: 1.5rem;
        }
        
        .card-header {
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
            border-bottom: 2px solid #dee2e6;
            border-radius: 12px 12px 0 0 !important;
            padding: 1rem 1.5rem;
        }
        
        .chart-container {
            height: 200px;
            position: relative;
        }
        
        .timeline {
            position: relative;
            padding-left: 0;
        }
        
        .timeline-item {
            display: flex;
            align-items: flex-start;
            margin-bottom: 1rem;
            padding-bottom: 1rem;
            border-bottom: 1px solid #e9ecef;
        }
        
        .timeline-item:last-child {
            margin-bottom: 0;
            padding-bottom: 0;
            border-bottom: none;
        }
        
        .timeline-marker {
            width: 12px;
            height: 12px;
            border-radius: 50%;
            margin-right: 1rem;
            margin-top: 0.25rem;
            flex-shrink: 0;
        }
        
        .timeline-content {
            flex: 1;
        }
        
        .timeline-content small {
            color: #6c757d;
            font-size: 0.8rem;
        }
        
        .timeline-content p {
            margin: 0;
            font-size: 0.9rem;
            color: #495057;
        }
        
        .notification-badge {
            position: absolute;
            top: -8px;
            right: -8px;
        }
        
        .btn-icon {
            width: 40px;
            height: 40px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 10px;
        }
        
        .fade-in {
            animation: fadeIn 0.5s ease-in;
        }
        
        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }
        
        .quick-action-btn {
            height: 100%;
            padding: 1.5rem 1rem;
            border-radius: 10px;
            transition: all 0.2s ease;
        }
        
        .quick-action-btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 6px 15px rgba(0,0,0,0.1);
        }
        
        @media (max-width: 768px) {
            .main-content {
                padding: 1rem;
            }
            
            .stat-card {
                padding: 1.25rem;
            }
            
            .card-header {
                padding: 1rem;
            }
        }


        .sidebar {
            width: 260px;
            min-height: 100vh;
            background: #1f2937;
            color: white;
            position: fixed;
            left: 0;
            top: 0;
            transition: transform 0.3s ease;
            z-index: 1050;
        }

        /* OVERLAY */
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

        .sidebar-overlay.active {
            display: block;
        }

        /* MOBILE MODE */
        @media (max-width: 768px) {
            .sidebar {
                transform: translateX(-100%);
            }

            .sidebar.active {
                transform: translateX(0);
            }

            .main-content {
                margin-left: 0;
                padding: 1rem;
            }
        }

        /* DESKTOP MODE */
        @media (min-width: 769px) {
            .sidebar {
                transform: translateX(0) !important;
            }

            .sidebar-overlay {
                display: none !important;
            }

            .main-content {
                margin-left: 260px;
            }
        }
        .sidebar-brand img {
            max-width: 45px;
            height: auto;
            margin-right: 10px;
        }


    </style>
</head>
<body>
    <nav class="navbar navbar-light bg-white shadow-sm d-md-none position-relative">
        <div class="container-fluid">
            
            <button class="btn btn-outline-primary" id="toggleSidebar">
                <i class="fas fa-bars"></i>
            </button>

            <span class="navbar-brand position-absolute top-50 start-50 translate-middle mb-0 h1">
                NSA Project
            </span>

        </div>
    </nav>


    <!-- Sidebar -->
    <div class="sidebar" id="sidebar">
        <div class="sidebar-brand">
            <div class="d-flex align-items-center">
                <div>
                    <img src="../assets/img/logo.png" alt="Logo Perusahaan">
                </div>
                <div>
                    <h3>PT. NAREHAN SUKSES ABADI</h3>
                    <small class="text-white-50">Mechanical & Electrical Contractor</small>
                </div>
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
                    <a class="nav-link" href="karyawan.php">
                        <i class="fas fa-users"></i>
                        <span>Manajemen Karyawan</span>
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="absensi.php">
                        <i class="fas fa-qrcode"></i>
                        <span>Daftar Absensi</span>
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="gaji.php">
                        <i class="fas fa-money-bill-wave"></i>
                        <span>Gaji & Slip Gaji</span>
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="pengajuan.php">
                        <i class="fas fa-envelope-open-text"></i>
                        <span>Lembur & Kasbon</span>
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="laporan.php">
                        <i class="fas fa-chart-bar"></i>
                        <span>Laporan & Analytics</span>
                    </a>
                </li>

                <!-- Pengaturan -->
                <li class="nav-item">
                    <a class="nav-link" data-bs-toggle="collapse" href="#settingsSubmenu">
                        <i class="fas fa-cogs"></i>
                        <span>Pengaturan Sistem</span>
                        <i class="fas fa-chevron-down ms-auto"></i>
                    </a>

                    <div class="collapse" id="settingsSubmenu">
                        <ul class="nav flex-column submenu ps-3">
                            <li class="nav-item"><a class="nav-link" href="profil.php">Profil Instansi</a></li>
                            <li class="nav-item"><a class="nav-link" href="departemen.php">Departemen</a></li>
                            
                            <li class="nav-item"><a class="nav-link" href="validasi-gps.php">Validasi GPS</a></li>
                            <li class="nav-item"><a class="nav-link" href="jam-kerja.php">Atur Jam Kerja</a></li>
                            <li class="nav-item"><a class="nav-link" href="pemotongan-gaji.php">Pemotongan Gaji</a></li>
                            <li class="nav-item"><a class="nav-link" href="gaji-karyawan.php">Gaji Karyawan</a></li>
                            <li class="nav-item"><a class="nav-link" href="api-whatsapp.php">API WhatsApp</a></li>
                            <li class="nav-item"><a class="nav-link" href="ubah-password.php">Ubah Password Admin</a></li>
                            <li class="nav-item"><a class="nav-link" href="backup-data.php">Backup & Restart</a></li>
                        </ul>
                    </div>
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
    <div class="sidebar-overlay" id="sidebarOverlay"></div>


    <!-- Main Content -->
    <div class="main-content">
        <!-- Header -->
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h4 class="fw-bold text-dark mb-1">Dashboard Overview</h4>
                <p class="text-muted mb-0">Selamat datang, <?php echo htmlspecialchars($_SESSION['nama_lengkap']); ?>!</p>
            </div>
            <div class="d-flex align-items-center">
                <div class="text-end me-4">
                    <small class="text-muted">Terakhir update:</small>
                    <div class="fw-semibold" id="current-time"><?php echo date('d M Y H:i:s'); ?></div>
                </div>
                <div class="dropdown">
                    <button class="btn btn-light rounded-circle p-2 position-relative" type="button" data-bs-toggle="dropdown">
                        <i class="fas fa-bell"></i>
                        <?php if ($stats['pengajuan_pending'] > 0): ?>
                            <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger">
                                <?php echo $stats['pengajuan_pending']; ?>
                            </span>
                        <?php endif; ?>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end" style="min-width: 300px;">
                        <li class="dropdown-header fw-bold">Notifikasi</li>
                        <?php if ($stats['lembur_pending_count'] > 0): ?>
                            <li>
                                <a class="dropdown-item d-flex align-items-center" href="pengajuan.php">
                                    <div class="me-2">
                                        <i class="fas fa-clock text-info"></i>
                                    </div>
                                    <div>
                                        <span class="d-block fw-semibold"><?php echo $stats['lembur_pending_count']; ?> lembur menunggu</span>
                                        <small class="text-muted">Klik untuk melihat</small>
                                    </div>
                                </a>
                            </li>
                        <?php endif; ?>
                        <?php if ($stats['kasbon_pending_count'] > 0): ?>
                            <li>
                                <a class="dropdown-item d-flex align-items-center" href="pengajuan.php">
                                    <div class="me-2">
                                        <i class="fas fa-money-bill text-warning"></i>
                                    </div>
                                    <div>
                                        <span class="d-block fw-semibold"><?php echo $stats['kasbon_pending_count']; ?> kasbon menunggu</span>
                                        <small class="text-muted">Klik untuk melihat</small>
                                    </div>
                                </a>
                            </li>
                        <?php endif; ?>
                        <?php 
                        $belum_absen = $stats['total_karyawan'] - $stats['absensi_hari_ini'];
                        if ($belum_absen > 0): 
                        ?>
                            <li>
                                <a class="dropdown-item d-flex align-items-center" href="absensi.php">
                                    <div class="me-2">
                                        <i class="fas fa-user-times text-danger"></i>
                                    </div>
                                    <div>
                                        <span class="d-block fw-semibold"><?php echo $belum_absen; ?> karyawan belum absen</span>
                                        <small class="text-muted">Hari ini</small>
                                    </div>
                                </a>
                            </li>
                        <?php endif; ?>
                        <?php if ($stats['lembur_pending'] > 0): ?>
                            <li>
                                <a class="dropdown-item d-flex align-items-center" href="lembur.php">
                                    <div class="me-2">
                                        <i class="fas fa-clock text-info"></i>
                                    </div>
                                    <div>
                                        <span class="d-block fw-semibold"><?php echo $stats['lembur_pending']; ?> lembur menunggu</span>
                                        <small class="text-muted">Klik untuk melihat</small>
                                    </div>
                                </a>
                            </li>
                        <?php endif; ?>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item text-center text-primary" href="#"><small>Lihat semua notifikasi</small></a></li>
                    </ul>
                </div>
            </div>
        </div>

        <!-- Statistics Cards -->
        <div class="row mb-4">
            <div class="col-xl-3 col-md-6">
                <div class="stat-card primary fade-in">
                    <div class="stat-icon">
                        <i class="fas fa-users"></i>
                    </div>
                    <div class="stat-number"><?php echo $stats['total_karyawan']; ?></div>
                    <div class="stat-label">Total Karyawan</div>
                    <div class="stat-detail">
                        <i class="fas fa-circle text-success me-1"></i>
                        <?php echo $stats['absensi_hari_ini']; ?> hadir hari ini
                    </div>
                </div>
            </div>
            
            <div class="col-xl-3 col-md-6">
                <div class="stat-card success fade-in">
                    <div class="stat-icon">
                        <i class="fas fa-user-check"></i>
                    </div>
                    <div class="stat-number"><?php echo $stats['absensi_hari_ini']; ?></div>
                    <div class="stat-label">Hadir Hari Ini</div>
                    <div class="stat-detail">
                        <?php 
                        $persentase = $stats['total_karyawan'] > 0 ? round(($stats['absensi_hari_ini'] / $stats['total_karyawan']) * 100, 1) : 0;
                        echo $persentase; ?>% dari total karyawan
                    </div>
                </div>
            </div>
            
            <div class="col-xl-3 col-md-6">
                <div class="stat-card warning fade-in">
                    <div class="stat-icon">
                        <i class="fas fa-clock"></i>
                    </div>
                    <div class="stat-number"><?php echo $stats['terlambat_hari_ini']; ?></div>
                    <div class="stat-label">Keterlambatan</div>
                    <div class="stat-detail">
                        Hari ini
                    </div>
                </div>
            </div>
            
            <div class="col-xl-3 col-md-6">
                <div class="stat-card danger fade-in">
                    <div class="stat-icon">
                        <i class="fas fa-file-alt"></i>
                    </div>
                    <div class="stat-number"><?php echo $stats['pengajuan_pending']; ?></div>
                    <div class="stat-label">Pengajuan</div>
                    <div class="stat-detail">
                        <?php echo $stats['lembur_pending_count']; ?> lembur, <?php echo $stats['kasbon_pending_count']; ?> kasbon
                    </div>
                </div>
            </div>
        </div>

        <!-- Charts and Recent Activity -->
        <div class="row">
            <!-- Absensi Chart -->
            <div class="col-xl-8">
                <div class="card fade-in">
                    <div class="card-header">
                        <h5 class="card-title mb-0">Statistik Absensi 7 Hari Terakhir</h5>
                    </div>
                    <div class="card-body">
                        <div class="chart-container">
                            <canvas id="absensiChart"></canvas>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Recent Activity -->
            <div class="col-xl-4">
                <div class="card fade-in">
                    <div class="card-header">
                        <h5 class="card-title mb-0">Aktivitas Terbaru</h5>
                    </div>
                    <div class="card-body">
                        <div class="timeline">
                            <?php 
                            // Gabungkan aktivitas
                            $recent_activities = [];
                            
                            foreach ($recent_absensi as $absensi) {
                                $status_color = $absensi['status'] == 'terlambat' ? 'warning' : 'success';
                                
                                $recent_activities[] = [
                                    'type' => 'absensi',
                                    'time' => $absensi['jam_masuk'],
                                    'name' => $absensi['nama_lengkap'],
                                    'message' => 'melakukan absensi ' . ($absensi['status'] == 'terlambat' ? '(terlambat)' : ''),
                                    'color' => $status_color
                                ];
                            }
                            
                            foreach ($recent_lembur as $lembur) {
                                $recent_activities[] = [
                                    'type' => 'lembur',
                                    'time' => $lembur['tanggal_pengajuan'],
                                    'name' => $lembur['nama_lengkap'],
                                    'message' => 'mengajukan lembur ' . $lembur['durasi_jam'] . ' jam',
                                    'color' => 'info'
                                ];
                            }
                            
                            // Urutkan berdasarkan waktu
                            usort($recent_activities, function($a, $b) {
                                return strtotime($b['time']) - strtotime($a['time']);
                            });
                            
                            // Tampilkan maksimal 5 aktivitas
                            $recent_activities = array_slice($recent_activities, 0, 5);
                            
                            if (empty($recent_activities)): 
                            ?>
                                <div class="text-center text-muted py-3">
                                    <i class="fas fa-info-circle fa-2x mb-2"></i>
                                    <p>Tidak ada aktivitas terbaru</p>
                                </div>
                            <?php else: ?>
                                <?php foreach ($recent_activities as $activity): ?>
                                    <div class="timeline-item">
                                        <div class="timeline-marker bg-<?php echo $activity['color']; ?>"></div>
                                        <div class="timeline-content">
                                            <small class="text-muted">
                                                <?php 
                                                if (date('Y-m-d') == date('Y-m-d', strtotime($activity['time']))) {
                                                    echo 'Hari ini ' . date('H:i', strtotime($activity['time']));
                                                } else {
                                                    echo date('d M H:i', strtotime($activity['time']));
                                                }
                                                ?>
                                            </small>
                                            <p class="mb-1">
                                                <strong><?php echo htmlspecialchars($activity['name']); ?></strong> 
                                                <?php echo $activity['message']; ?>
                                            </p>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Quick Actions -->
        <div class="row mt-4">
            <div class="col-12">
                <div class="card fade-in">
                    <div class="card-header">
                        <h5 class="card-title mb-0">Aksi Cepat</h5>
                    </div>
                    <div class="card-body">
                        <div class="row g-3">
                            <div class="col-md-3 col-6">
                                <a href="absensi.php" class="btn btn-outline-primary w-100 quick-action-btn d-flex flex-column align-items-center justify-content-center">
                                    <i class="fas fa-qrcode fa-2x mb-2"></i>
                                    <span>Daftar Absesnsi</span>
                                    <small class="text-muted mt-1">Lihat Absensi Karyawan</small>
                                </a>
                            </div>
                            <div class="col-md-3 col-6">
                                <a href="karyawan.php?action=tambah" class="btn btn-outline-success w-100 quick-action-btn d-flex flex-column align-items-center justify-content-center">
                                    <i class="fas fa-user-plus fa-2x mb-2"></i>
                                    <span>Tambah Karyawan</span>
                                    <small class="text-muted mt-1">Tambah Karyawan Baru</small>
                                </a>
                            </div>
                            <div class="col-md-3 col-6">
                                <a href="pengajuan.php" class="btn btn-outline-warning w-100 quick-action-btn d-flex flex-column align-items-center justify-content-center">
                                    <i class="fas fa-file-alt fa-2x mb-2"></i>
                                    <span>Kelola Pengajuan</span>
                                    <small class="text-muted mt-1">Lembur & Kasbon</small>
                                </a>
                            </div>
                            <div class="col-md-3 col-6">
                                <a href="laporan.php" class="btn btn-outline-info w-100 quick-action-btn d-flex flex-column align-items-center justify-content-center">
                                    <i class="fas fa-file-pdf fa-2x mb-2"></i>
                                    <span>Cetak Laporan</span>
                                    <small class="text-muted mt-1">Cetak Laporan Absensi</small>
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script>
        document.addEventListener("DOMContentLoaded", function () {

            const toggleBtn = document.getElementById('toggleSidebar');
            const sidebar = document.getElementById('sidebar');
            const overlay = document.getElementById('sidebarOverlay');

            toggleBtn.addEventListener('click', function () {
                sidebar.classList.toggle('active');
                overlay.classList.toggle('active');
            });

            overlay.addEventListener('click', function () {
                sidebar.classList.remove('active');
                overlay.classList.remove('active');
            });

        });
    </script>

    <script>
        // Absensi Chart
        const absensiCtx = document.getElementById('absensiChart').getContext('2d');
        const absensiChart = new Chart(absensiCtx, {
            type: 'line',
            data: {
                labels: <?php echo json_encode($labels); ?>,
                datasets: [{
                    label: 'Jumlah Absensi',
                    data: <?php echo json_encode($absensi_data); ?>,
                    backgroundColor: 'rgba(67, 97, 238, 0.1)',
                    borderColor: 'rgba(67, 97, 238, 1)',
                    borderWidth: 3,
                    tension: 0.4,
                    fill: true,
                    pointBackgroundColor: 'rgba(67, 97, 238, 1)',
                    pointBorderColor: '#fff',
                    pointBorderWidth: 2,
                    pointRadius: 5,
                    pointHoverRadius: 7
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: false
                    },
                    tooltip: {
                        backgroundColor: 'rgba(0,0,0,0.8)',
                        padding: 12,
                        cornerRadius: 8,
                        displayColors: false
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        grid: {
                            drawBorder: false
                        },
                        ticks: {
                            stepSize: 1
                        }
                    },
                    x: {
                        grid: {
                            display: false
                        }
                    }
                }
            }
        });

        // Update waktu real-time
        function updateTime() {
            const now = new Date();
            const options = { 
                year: 'numeric', 
                month: 'short', 
                day: 'numeric',
                hour: '2-digit',
                minute: '2-digit',
                second: '2-digit'
            };
            document.getElementById('current-time').textContent = 
                now.toLocaleDateString('id-ID', options);
        }
        
        setInterval(updateTime, 1000);

        // Add some animations
        document.addEventListener('DOMContentLoaded', function() {
            const cards = document.querySelectorAll('.fade-in');
            cards.forEach((card, index) => {
                card.style.animationDelay = `${index * 0.1}s`;
            });
        });
    </script>
</body>
</html>