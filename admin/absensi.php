<?php
$title = "Daftar Absensi Karyawan";
require_once '../includes/config.php';
require_once '../includes/functions.php';

checkLogin();

if ($_SESSION['role'] != 'admin') {
    header('Location: ../karyawan/dashboard.php');
    exit;
}

// Ambil pengaturan
$settings = getSettings();

// Tidak ada proses QR code - fokus ke melihat daftar absensi

// Ambil semua shift untuk info
$all_shifts = [];
try {
    $stmt = $pdo->query("SELECT * FROM shift ORDER BY jam_masuk");
    $all_shifts = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log("Error mengambil data shift: " . $e->getMessage());
}

// Ambil filter tanggal dari GET parameter (default hari ini)
$filter_tanggal = isset($_GET['filter_tanggal']) ? $_GET['filter_tanggal'] : date('Y-m-d');

// Ambil data absensi dengan filter tanggal
try {
    $stmt = $pdo->prepare("
        SELECT a.*, k.nik, k.nama_lengkap, k.jabatan, k.jenis_jam_kerja,
               k.jam_fleksibel_mulai, k.jam_fleksibel_selesai,
               s.nama_shift, s.jam_masuk as shift_jam_masuk, s.jam_keluar as shift_jam_keluar
        FROM absensi a 
        JOIN karyawan k ON a.karyawan_id = k.id 
        LEFT JOIN shift s ON a.shift_id = s.id 
        WHERE a.tanggal = ? 
        ORDER BY a.jam_masuk DESC
    ");
    $stmt->execute([$filter_tanggal]);
    $absensi_hari_ini = $stmt->fetchAll();
} catch (PDOException $e) {
    $absensi_hari_ini = [];
    error_log("Error mengambil data absensi: " . $e->getMessage());
}

// Hitung statistik berdasarkan jenis jam kerja
$stats = [
    'total' => 0,
    'tepat_waktu' => 0,
    'terlambat' => 0,
    'shift' => 0,
    'fleksibel' => 0,
    'jam_pulang' => 0
];

foreach ($absensi_hari_ini as $absensi) {
    $stats['total']++;
    $stats['jam_pulang'] += ($absensi['jam_keluar'] ? 1 : 0);
    
    if ($absensi['status'] == 'hadir') {
        $stats['tepat_waktu']++;
    } elseif ($absensi['status'] == 'terlambat') {
        $stats['terlambat']++;
    }
    
    if ($absensi['jenis_jam_kerja'] == 'shift') {
        $stats['shift']++;
    } elseif ($absensi['jenis_jam_kerja'] == 'fleksibel') {
        $stats['fleksibel']++;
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
    <link href="../assets/css/style.css" rel="stylesheet">
    <style>
        .scanner-container {
            position: relative;
            max-width: 500px;
            margin: 0 auto;
            border: 3px solid #007bff;
            border-radius: 15px;
            overflow: hidden;
            background: #000;
            box-shadow: 0 8px 25px rgba(0,123,255,0.15);
            min-height: 300px;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        #video {
            width: 100%;
            height: 300px;
            object-fit: cover;
            background: #000;
        }
        .camera-placeholder {
            color: white;
            text-align: center;
            padding: 20px;
        }
        .camera-placeholder i {
            font-size: 3rem;
            margin-bottom: 1rem;
            color: #6c757d;
        }
        .scan-overlay {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            pointer-events: none;
        }
        .scan-line {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 3px;
            background: linear-gradient(90deg, transparent, #00ff00, transparent);
            animation: scan 2s linear infinite;
            box-shadow: 0 0 15px #00ff00;
        }
        .scan-corner {
            position: absolute;
            width: 30px;
            height: 30px;
            border: 3px solid #00ff00;
            box-shadow: 0 0 10px #00ff00;
        }
        .corner-tl { top: 0; left: 0; border-right: none; border-bottom: none; }
        .corner-tr { top: 0; right: 0; border-left: none; border-bottom: none; }
        .corner-bl { bottom: 0; left: 0; border-right: none; border-top: none; }
        .corner-br { bottom: 0; right: 0; border-left: none; border-top: none; }
        
        @keyframes scan {
            0% { top: 0; opacity: 0; }
            10% { opacity: 1; }
            90% { opacity: 1; }
            100% { top: 100%; opacity: 0; }
        }
        
        .location-info {
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
            padding: 1rem;
            border-radius: 10px;
            margin-bottom: 1rem;
            border-left: 4px solid #17a2b8;
        }
        .scanner-status {
            padding: 1rem;
            border-radius: 10px;
            margin-bottom: 1rem;
            text-align: center;
            font-weight: bold;
            border: 2px solid transparent;
            transition: all 0.3s ease;
        }
        .status-ready { 
            background: linear-gradient(135deg, #d1edff 0%, #a5d8ff 100%); 
            color: #0c5460; 
            border-color: #007bff;
        }
        .status-scanning { 
            background: linear-gradient(135deg, #fff3cd 0%, #ffeaa7 100%); 
            color: #856404; 
            border-color: #ffc107;
        }
        .status-success { 
            background: linear-gradient(135deg, #d4edda 0%, #c3e6cb 100%); 
            color: #155724; 
            border-color: #28a745;
        }
        .status-error { 
            background: linear-gradient(135deg, #f8d7da 0%, #f5c6cb 100%); 
            color: #721c24; 
            border-color: #dc3545;
        }
        .status-processing {
            background: linear-gradient(135deg, #e2e3e5 0%, #d6d8db 100%);
            color: #383d41;
            border-color: #6c757d;
        }
        
        .mode-selector {
            background: #f8f9fa;
            border-radius: 10px;
            padding: 1rem;
            margin-bottom: 1rem;
        }
        
        .mode-btn {
            flex: 1;
            margin: 0 5px;
            border: 2px solid #dee2e6;
            transition: all 0.3s ease;
        }
        
        .mode-btn.active {
            border-color: #007bff;
            background: #007bff;
            color: white;
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(0,123,255,0.3);
        }
        
        .scanner-section {
            transition: all 0.3s ease;
        }
        
        .scanner-section.hidden {
            display: none;
        }
        
        .alert-result {
            border-radius: 10px;
            border: none;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            margin-bottom: 1rem;
            animation: slideIn 0.3s ease-out;
        }
        
        @keyframes slideIn {
            from {
                opacity: 0;
                transform: translateY(-10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        .card {
            border-radius: 15px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.08);
            border: none;
            margin-bottom: 1.5rem;
        }
        
        .card-header {
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
            border-bottom: 2px solid #dee2e6;
            border-radius: 15px 15px 0 0 !important;
            padding: 1rem 1.5rem;
        }
        
        .table th {
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
            border-bottom: 2px solid #dee2e6;
            font-weight: 600;
        }
        
        .manual-input {
            background: #f8f9fa;
            border-radius: 10px;
            padding: 1rem;
            margin-top: 1rem;
        }
        
        .pulse {
            animation: pulse 2s infinite;
        }
        
        @keyframes pulse {
            0% { transform: scale(1); }
            50% { transform: scale(1.05); }
            100% { transform: scale(1); }
        }

        .result-section {
            min-height: 120px;
            transition: all 0.3s ease;
        }

        .no-flash {
            animation: none !important;
            transition: none !important;
        }
        
        .admin-badge {
            background: #007bff;
            color: white;
            padding: 2px 8px;
            border-radius: 12px;
            font-size: 0.75em;
            margin-left: 5px;
        }
        
        .notif-status {
            font-size: 0.8em;
            padding: 2px 6px;
            border-radius: 8px;
            margin-left: 5px;
        }
        .notif-success { background: #d4edda; color: #155724; }
        .notif-failed { background: #f8d7da; color: #721c24; }
        
        .camera-controls {
            margin-top: 1rem;
            text-align: center;
        }
        
        .btn-camera {
            margin: 0 5px;
        }
        
        .jam-kerja-info {
            background: linear-gradient(135deg, #e3f2fd 0%, #bbdefb 100%);
            border-left: 4px solid #2196f3;
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 1rem;
        }
        
        .processing-indicator {
            display: none;
            text-align: center;
            padding: 10px;
            background: #f8f9fa;
            border-radius: 8px;
            margin: 10px 0;
        }
        
        .jenis-badge {
            font-size: 0.7rem;
            padding: 2px 6px;
            border-radius: 10px;
            margin-left: 5px;
        }
        .badge-shift { background: #007bff; color: white; }
        .badge-fleksibel { background: #28a745; color: white; }
        
        .shift-info-table {
            width: 100%;
            font-size: 0.85rem;
        }
        .shift-info-table th {
            background: #f8f9fa;
            padding: 5px;
            text-align: center;
        }
        .shift-info-table td {
            padding: 5px;
            text-align: center;
            border: 1px solid #dee2e6;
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
    <!-- Sidebar -->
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
                    <a class="nav-link" href="dashboard.php">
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
                    <a class="nav-link active" href="absensi.php">
                        <i class="fas fa-clipboard-list"></i>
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
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h4 class="fw-bold text-dark mb-1"><?php echo $title; ?></h4>
                <p class="text-muted mb-0">Daftar absensi karyawan hari ini 
                    <span class="admin-badge"><i class="fas fa-user-shield me-1"></i>Mode Admin</span>
                </p>
            </div>
            <div class="d-flex align-items-center">
                <?php
                // Cek status notifikasi WhatsApp
                $stmt = $pdo->query("SELECT whatsapp_enabled, notif_absensi FROM settings LIMIT 1");
                $wa_settings = $stmt->fetch();
                ?>
                <div class="me-3">
                    <small class="text-muted">Status Notifikasi:</small>
                    <div class="fw-semibold">
                        <?php if ($wa_settings && $wa_settings['whatsapp_enabled'] && $wa_settings['notif_absensi']): ?>
                            <span class="text-success"><i class="fab fa-whatsapp me-1"></i>Aktif</span>
                        <?php else: ?>
                            <span class="text-danger"><i class="fab fa-whatsapp me-1"></i>Nonaktif</span>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="text-end">
                    <small class="text-muted d-block">Jam Kerja Standar:</small>
                    <small class="fw-semibold"><?php echo substr($settings['jam_masuk'] ?? '08:00', 0, 5); ?> - <?php echo substr($settings['jam_keluar'] ?? '17:00', 0, 5); ?></small>
                </div>
            </div>
        </div>

        <!-- Info Shift Aktif -->
        <div class="card mb-4">
            <div class="card-header">
                <h5 class="card-title mb-0">
                    <i class="fas fa-clock me-2"></i>Info Shift Kerja
                </h5>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="shift-info-table">
                        <thead>
                            <tr>
                                <th>Nama Shift</th>
                                <th>Jam Masuk</th>
                                <th>Jam Pulang</th>
                                <th>Warna</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($all_shifts)): ?>
                                <tr>
                                    <td colspan="4" class="text-center text-muted">Tidak ada shift terdaftar</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($all_shifts as $shift): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($shift['nama_shift']); ?></td>
                                        <td><?php echo substr($shift['jam_masuk'], 0, 5); ?></td>
                                        <td><?php echo substr($shift['jam_keluar'], 0, 5); ?></td>
                                        <td>
                                            <span style="display: inline-block; width: 15px; height: 15px; background: <?php echo $shift['kode_warna'] ?? '#007bff'; ?>; border-radius: 3px;"></span>
                                            <?php echo $shift['kode_warna'] ?? '#007bff'; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Tabel Absensi dengan Filter Tanggal -->
        <div class="card">
            <div class="card-header">
                <div class="d-flex justify-content-between align-items-center">
                    <form method="GET" class="d-flex gap-2" style="align-items: flex-end;">
                        <div>
                            <label class="form-label mb-1" style="font-size: 0.85rem;">Pilih Tanggal</label>
                            <input type="date" name="filter_tanggal" class="form-control form-control-sm" value="<?php echo htmlspecialchars($filter_tanggal); ?>" style="width: 150px;">
                        </div>
                        <button type="submit" class="btn btn-sm btn-primary">
                            <i class="fas fa-search"></i>
                        </button>
                        <button type="button" class="btn btn-sm btn-success" data-bs-toggle="modal" data-bs-target="#printModal">
                            <i class="fas fa-print"></i>
                        </button>
                    </form>
                </div>
            </div>
            <a href="absensi.php" class="btn btn-sm btn-secondary">
                            <i class="fas fa-redo me-2"></i> Reset Tanggal
                            </a>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-striped table-hover">
                        <thead>
                            <tr>
                                <th>Nama</th>
                                <th>NIK</th>
                                <th>Jabatan</th>
                                <th>Jam Kerja</th>
                                <th>Jam Masuk</th>
                                <th>Lokasi Masuk</th>
                                <th>Jam Pulang</th>
                                <th>Lokasi Pulang</th>
                                <th>Status</th>
                                <th>Terlambat</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($absensi_hari_ini)): ?>
                                <tr>
                                    <td colspan="10" class="text-center text-muted py-4">
                                        <i class="fas fa-inbox fa-2x mb-2 d-block"></i>
                                        Belum ada absensi hari ini
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($absensi_hari_ini as $absensi): ?>
                                    <?php
                                    $jenis_badge = $absensi['jenis_jam_kerja'] == 'shift' ? 
                                        '<span class="badge bg-primary">Shift</span>' : 
                                        '<span class="badge bg-info">Fleksibel</span>';
                                    
                                    $shift_info = '';
                                    if ($absensi['jenis_jam_kerja'] == 'shift' && $absensi['nama_shift']) {
                                        $shift_info = $absensi['nama_shift'];
                                    } elseif ($absensi['jenis_jam_kerja'] == 'fleksibel') {
                                        $jam_fleksibel = '';
                                        if ($absensi['jam_fleksibel_mulai'] && $absensi['jam_fleksibel_selesai']) {
                                            $jam_fleksibel = substr($absensi['jam_fleksibel_mulai'], 0, 5) . ' - ' . substr($absensi['jam_fleksibel_selesai'], 0, 5);
                                        } else {
                                            $jam_fleksibel = substr($settings['jam_fleksibel_mulai'] ?? '07:00', 0, 5) . ' - ' . substr($settings['jam_fleksibel_selesai'] ?? '22:00', 0, 5);
                                        }
                                        $shift_info = $jam_fleksibel;
                                    }
                                    ?>
                                    <tr>
                                        <td class="fw-semibold"><?php echo htmlspecialchars($absensi['nama_lengkap']); ?></td>
                                        <td><small class="text-muted"><?php echo htmlspecialchars($absensi['nik']); ?></small></td>
                                        <td><small><?php echo htmlspecialchars($absensi['jabatan'] ?? '-'); ?></small></td>
                                        <td><?php echo $jenis_badge; ?><br><small class="text-muted"><?php echo $shift_info; ?></small></td>
                                        <td><?php echo substr($absensi['jam_masuk'], 0, 5); ?></td>
                                        <td><small class="text-muted" style="word-wrap: break-word; display: block;"><?php echo htmlspecialchars($absensi['lokasi_masuk'] ?? '-'); ?></small></td>
                                        <td><?php echo $absensi['jam_keluar'] ? substr($absensi['jam_keluar'], 0, 5) : '-'; ?></td>
                                        <td><small class="text-muted" style="word-wrap: break-word; display: block;"><?php echo htmlspecialchars($absensi['lokasi_keluar'] ?? '-'); ?></small></td>
                                        <td>
                                            <?php if ($absensi['status'] == 'hadir'): ?>
                                                <span class="badge bg-success">Tepat Waktu</span>
                                            <?php else: ?>
                                                <span class="badge bg-warning">Terlambat</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($absensi['menit_terlambat'] > 0): ?>
                                                <span class="text-danger fw-semibold">+<?php echo $absensi['menit_terlambat']; ?> m</span>
                                            <?php else: ?>
                                                <span class="text-muted">-</span>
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

    <!-- Modal Print Laporan -->
    <div class="modal fade" id="printModal" tabindex="-1" aria-labelledby="printModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="printModalLabel">
                        <i class="fas fa-print me-2"></i>Print Laporan Absensi
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <form id="printForm" method="POST" action="print-absensi.php" target="_blank">
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Jenis Laporan</label>
                            <select class="form-select" id="jenis_print" name="jenis_print" onchange="updateDateFields()">
                                <option value="hari">Per Hari</option>
                                <option value="minggu">Per Minggu</option>
                                <option value="bulan">Per Bulan</option>
                            </select>
                        </div>
                        
                        <div id="tanggalFields">
                            <div class="mb-3">
                                <label class="form-label">Tanggal</label>
                                <input type="date" class="form-control" id="tanggal_mulai" name="tanggal_mulai" value="<?php echo htmlspecialchars($filter_tanggal); ?>" required>
                            </div>
                        </div>

                        <div id="minggbulanFields" style="display: none;">
                            <div class="mb-3">
                                <label class="form-label">Dari Tanggal</label>
                                <input type="date" class="form-control" id="dari_tanggal" name="dari_tanggal">
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Sampai Tanggal</label>
                                <input type="date" class="form-control" id="sampai_tanggal" name="sampai_tanggal">
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Filter Departemen (Opsional)</label>
                            <select class="form-select" id="departemen_id" name="departemen_id">
                                <option value="">Semua Departemen</option>
                                <?php
                                try {
                                    $dept_stmt = $pdo->query("SELECT id, nama_departemen FROM departemen ORDER BY nama_departemen");
                                    $departments = $dept_stmt->fetchAll();
                                    foreach ($departments as $dept) {
                                        echo '<option value="' . htmlspecialchars($dept['id']) . '">' . htmlspecialchars($dept['nama_departemen']) . '</option>';
                                    }
                                } catch (PDOException $e) {
                                    error_log("Error mengambil data departemen: " . $e->getMessage());
                                }
                                ?>
                            </select>
                        </div>

                        <div class="alert alert-info small">
                            <i class="fas fa-info-circle me-2"></i>
                            <strong>Per Hari:</strong> Print absensi untuk 1 hari<br>
                            <strong>Per Minggu:</strong> Print absensi dalam rentang 1 minggu<br>
                            <strong>Per Bulan:</strong> Print absensi dalam rentang 1 bulan
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="button" class="btn btn-success" id="printBtn">
                        <i class="fas fa-print me-2"></i>Print
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script>
        function updateDateFields() {
            const jenis = document.getElementById('jenis_print').value;
            const tanggalFields = document.getElementById('tanggalFields');
            const minggbulanFields = document.getElementById('minggbulanFields');
            
            if (jenis === 'hari') {
                tanggalFields.style.display = 'block';
                minggbulanFields.style.display = 'none';
            } else {
                tanggalFields.style.display = 'none';
                minggbulanFields.style.display = 'block';
                
                // Set default dari dan sampai tanggal berdasarkan tanggal saat ini
                const today = new Date();
                if (jenis === 'minggu') {
                    const hari = today.getDay();
                    const dari = new Date(today.setDate(today.getDate() - hari + 1));
                    const sampai = new Date(today.setDate(today.getDate() + 6));
                    document.getElementById('dari_tanggal').value = dari.toISOString().split('T')[0];
                    document.getElementById('sampai_tanggal').value = sampai.toISOString().split('T')[0];
                } else if (jenis === 'bulan') {
                    const dari = new Date(today.getFullYear(), today.getMonth(), 1);
                    const sampai = new Date(today.getFullYear(), today.getMonth() + 1, 0);
                    document.getElementById('dari_tanggal').value = dari.toISOString().split('T')[0];
                    document.getElementById('sampai_tanggal').value = sampai.toISOString().split('T')[0];
                }
            }
        }
    </script>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Sidebar toggle
    </script>
            <script>

        // Switch between modes
        function switchMode(mode) {
            currentMode = mode;
            
            // Update active buttons
            document.querySelectorAll('.mode-btn').forEach(btn => {
                btn.classList.remove('active');
            });
            event.target.classList.add('active');
            
            // Show/hide sections
            document.getElementById('webcamScanner').classList.toggle('hidden', mode !== 'webcam');
            document.getElementById('barcodeScanner').classList.toggle('hidden', mode !== 'barcode');
            
            if (mode === 'webcam') {
                initWebcamScanner();
            } else {
                stopCamera();
                barcodeInput.focus();
            }
        }

        // Initialize webcam scanner
        function initWebcamScanner() {
            getLocation();
            startCamera();
        }

        // Stop camera
        function stopCamera() {
            scannerActive = false;
            if (videoStream) {
                videoStream.getTracks().forEach(track => track.stop());
                videoStream = null;
            }
            if (scanInterval) {
                clearInterval(scanInterval);
                scanInterval = null;
            }
            video.srcObject = null;
            showCameraPlaceholder(true);
        }

        // Show/hide camera placeholder
        function showCameraPlaceholder(show) {
            if (cameraPlaceholder) {
                cameraPlaceholder.style.display = show ? 'block' : 'none';
            }
            if (video) {
                video.style.display = show ? 'none' : 'block';
            }
        }

        // Show processing indicator
        function showProcessing() {
            if (processingIndicator) {
                processingIndicator.style.display = 'block';
            }
            updateScannerStatus('status-processing', '<i class="fas fa-cog fa-spin me-2"></i>Memproses absensi...');
        }

        // Hide processing indicator
        function hideProcessing() {
            if (processingIndicator) {
                processingIndicator.style.display = 'none';
            }
        }

        // Show alert message
        function showAlert(message, type = 'success', data = {}) {
            const alertClass = type === 'success' ? 'alert-success' : type === 'warning' ? 'alert-warning' : 'alert-danger';
            const icon = type === 'success' ? 'fa-check-circle' : type === 'warning' ? 'fa-exclamation-triangle' : 'fa-exclamation-circle';
            const title = type === 'success' ? 'Berhasil!' : type === 'warning' ? 'Perhatian!' : 'Error!';
            
            let notifBadge = '';
            if (data.notifikasi !== undefined) {
                const notifClass = data.notifikasi ? 'notif-success' : 'notif-failed';
                const notifText = data.notifikasi ? 'Notifikasi Terkirim' : 'Notifikasi Gagal';
                notifBadge = `<span class="notif-status ${notifClass}">${notifText}</span>`;
            }
            
            let jenisInfo = '';
            if (data.jenis_jam_kerja) {
                const jenisClass = data.jenis_jam_kerja === 'shift' ? 'badge-shift' : 'badge-fleksibel';
                const jenisText = data.jenis_jam_kerja === 'shift' ? 'Shift' : 'Fleksibel';
                jenisInfo = `<span class="badge ${jenisClass}">${jenisText}</span>`;
            }
            
            const alertHTML = `
                <div class="alert ${alertClass} alert-result no-flash" role="alert">
                    <div class="d-flex align-items-center">
                        <i class="fas ${icon} fa-2x me-3"></i>
                        <div class="flex-grow-1">
                            <h6 class="alert-heading mb-1">
                                ${title} ${notifBadge} ${jenisInfo}
                            </h6>
                            <p class="mb-0">${message}</p>
                            ${data.type ? `<small class="text-muted"><i class="fas fa-sign-in-alt me-1"></i>Tipe: ${data.type === 'masuk' ? 'Absen Masuk' : 'Absen Pulang'}</small>` : ''}
                        </div>
                        <button type="button" class="btn-close alert-close-btn"></button>
                    </div>
                </div>
            `;
            
            // Clear previous alerts and add new one
            resultSection.innerHTML = alertHTML;
            
            // Event listener for alert close button
            const closeBtn = resultSection.querySelector('.alert-close-btn');
            if (closeBtn) {
                closeBtn.addEventListener('click', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    this.parentElement.parentElement.remove();
                });
            }
            
            // Auto remove after 8 seconds for success, 10 seconds for error
            setTimeout(() => {
                if (resultSection.firstChild) {
                    resultSection.firstChild.remove();
                }
            }, type === 'success' ? 8000 : 10000);
        }

        // Get GPS location
        function getLocation() {
            if (navigator.geolocation) {
                navigator.geolocation.getCurrentPosition(
                    function(position) {
                        currentLatitude = position.coords.latitude;
                        currentLongitude = position.coords.longitude;
                        currentAccuracy = position.coords.accuracy;
                        
                        const coordsText = currentLatitude.toFixed(6) + ', ' + currentLongitude.toFixed(6);
                        const accuracyText = '± ' + Math.round(currentAccuracy) + ' meter';
                        
                        // Update both location displays
                        document.getElementById('gpsStatus').textContent = 'Terdeteksi';
                        document.getElementById('currentCoords').textContent = coordsText;
                        document.getElementById('currentAccuracy').textContent = accuracyText;
                        
                        document.getElementById('gpsStatusBarcode').textContent = 'Terdeteksi';
                        document.getElementById('currentCoordsBarcode').textContent = coordsText;
                        document.getElementById('currentAccuracyBarcode').textContent = accuracyText;
                    },
                    function(error) {
                        let errorMessage = 'Gagal: ';
                        switch(error.code) {
                            case error.PERMISSION_DENIED:
                                errorMessage += 'Akses lokasi ditolak';
                                break;
                            case error.POSITION_UNAVAILABLE:
                                errorMessage += 'Informasi lokasi tidak tersedia';
                                break;
                            case error.TIMEOUT:
                                errorMessage += 'Permintaan lokasi timeout';
                                break;
                            default:
                                errorMessage += 'Error tidak diketahui';
                        }
                        
                        document.getElementById('gpsStatus').textContent = errorMessage;
                        document.getElementById('gpsStatusBarcode').textContent = errorMessage;
                        
                        // Set default coordinates for testing
                        currentLatitude = '-7.85658230';
                        currentLongitude = '113.30494910';
                    },
                    {
                        enableHighAccuracy: true,
                        timeout: 10000,
                        maximumAge: 60000
                    }
                );
            } else {
                const errorMessage = 'GPS tidak didukung';
                document.getElementById('gpsStatus').textContent = errorMessage;
                document.getElementById('gpsStatusBarcode').textContent = errorMessage;
                currentLatitude = '-7.85658230';
                currentLongitude = '113.30494910';
            }
        }

        // Start camera
        function startCamera() {
            console.log("Memulai kamera...");
            
            // Stop existing stream if any
            stopCamera();
            
            showCameraPlaceholder(true);
            updateScannerStatus('status-scanning', '<i class="fas fa-camera me-2"></i>Mengakses kamera...');

            const constraints = {
                video: {
                    facingMode: currentFacingMode,
                    width: { ideal: 1280 },
                    height: { ideal: 720 },
                    frameRate: { ideal: 30 }
                }
            };

            navigator.mediaDevices.getUserMedia(constraints)
            .then(function(stream) {
                console.log("Kamera berhasil diakses");
                videoStream = stream;
                video.srcObject = stream;
                video.setAttribute("playsinline", true);
                
                video.onloadedmetadata = function() {
                    console.log("Video metadata loaded");
                    video.play()
                        .then(() => {
                            console.log("Video berhasil diputar");
                            showCameraPlaceholder(false);
                            scannerActive = true;
                            updateScannerStatus('status-scanning', '<i class="fas fa-search me-2"></i>Sedang memindai QR Code...');
                            startScanning();
                        })
                        .catch(err => {
                            console.error("Error playing video:", err);
                            handleCameraError("Gagal memutar video: " + err.message);
                        });
                };

                video.onerror = function(err) {
                    console.error("Video error:", err);
                    handleCameraError("Error video: " + err.message);
                };
            })
            .catch(function(err) {
                console.error("Error accessing camera: ", err);
                handleCameraError(err);
            });
        }

        // Handle camera errors
        function handleCameraError(err) {
            let errorMessage = "Tidak dapat mengakses kamera: ";
            
            if (typeof err === 'string') {
                errorMessage += err;
            } else if (err.name) {
                switch(err.name) {
                    case 'NotAllowedError':
                        errorMessage = "❌ Izin kamera ditolak. Silakan berikan izin akses kamera di pengaturan browser Anda.";
                        break;
                    case 'NotFoundError':
                        errorMessage = "❌ Kamera tidak ditemukan. Pastikan perangkat memiliki kamera yang berfungsi.";
                        break;
                    case 'NotSupportedError':
                        errorMessage = "❌ Browser tidak mendukung akses kamera.";
                        break;
                    case 'NotReadableError':
                        errorMessage = "❌ Kamera sedang digunakan oleh aplikasi lain.";
                        break;
                    case 'OverconstrainedError':
                        errorMessage = "❌ Konfigurasi kamera tidak didukung.";
                        break;
                    default:
                        errorMessage += err.message || 'Error tidak diketahui';
                }
            } else {
                errorMessage += 'Error tidak diketahui';
            }
            
            updateScannerStatus('status-error', '<i class="fas fa-times-circle me-2"></i>' + errorMessage);
            showCameraPlaceholder(true);
            
            // Update placeholder message
            if (cameraPlaceholder) {
                cameraPlaceholder.innerHTML = `
                    <i class="fas fa-camera-slash"></i>
                    <p>${errorMessage}</p>
                    <button class="btn btn-sm btn-primary mt-2 btn-retry-camera" id="retryCameraBtn-${Date.now()}">
                        <i class="fas fa-redo me-1"></i>Coba Lagi
                    </button>
                `;
            }
        }

        // Switch camera (front/back)
        function switchCamera() {
            currentFacingMode = currentFacingMode === 'environment' ? 'user' : 'environment';
            console.log("Berganti kamera ke: " + currentFacingMode);
            startCamera();
        }

        // Start scanning loop
        function startScanning() {
            if (scanInterval) {
                clearInterval(scanInterval);
            }

            scanInterval = setInterval(() => {
                if (video.readyState === video.HAVE_ENOUGH_DATA && scannerActive && video.videoWidth > 0) {
                    scanQRCode();
                }
            }, 500);
        }

        // Scan for QR code
        function scanQRCode() {
            try {
                if (!video.videoWidth || !video.videoHeight) {
                    return;
                }

                const canvas = document.createElement('canvas');
                const context = canvas.getContext('2d');
                
                // Use smaller size for better performance
                const scale = 0.5;
                canvas.width = video.videoWidth * scale;
                canvas.height = video.videoHeight * scale;
                
                context.drawImage(video, 0, 0, canvas.width, canvas.height);
                
                const imageData = context.getImageData(0, 0, canvas.width, canvas.height);
                const code = jsQR(imageData.data, imageData.width, imageData.height, {
                    inversionAttempts: "dontInvert",
                });
                
                if (code) {
                    console.log("QR Code ditemukan:", code.data);
                    processQRCode(code.data);
                }
            } catch (e) {
                console.error("Scan error: ", e);
            }
        }

        // Process QR code data
        function processQRCode(qrData) {
            if (!qrData || !scannerActive) return;

            const cleanedQR = qrData.trim();
            console.log("Memproses QR Code:", cleanedQR);

            // Validate and submit
            if (cleanedQR) {
                updateScannerStatus('status-success', '<i class="fas fa-check-circle me-2"></i>QR Code terdeteksi! Memproses...');
                submitAttendance(cleanedQR);
            } else {
                updateScannerStatus('status-error', '<i class="fas fa-times-circle me-2"></i>QR Code tidak valid');
                resetScanner();
            }
        }

        // Process manual input
        function processManualInput() {
            const inputValue = barcodeInput.value.trim();
            if (inputValue) {
                updateScannerStatus('status-success', '<i class="fas fa-check-circle me-2"></i>QR Code diterima! Memproses...');
                submitAttendance(inputValue);
                barcodeInput.value = '';
            } else {
                showAlert('Masukkan kode QR terlebih dahulu!', 'error');
            }
        }

        // Handle barcode scanner input (auto-submit on Enter)
        barcodeInput.addEventListener('keypress', function(e) {
            if (e.key === 'Enter') {
                processManualInput();
            }
        });

        // Handle barcode scanner auto-submit (common scanner behavior)
        barcodeInput.addEventListener('input', function(e) {
            // Auto-submit if input is longer than 5 characters (typical for QR/barcode)
            if (this.value.length > 5 && this.value.includes('KARYAWAN:')) {
                processManualInput();
            }
        });

        // Submit attendance
        function submitAttendance(qrData) {
            // Show simple processing indicator
            showProcessing();
            
            // Disable scanner temporarily
            scannerActive = false;
            
            // Submit menggunakan AJAX
            submitAttendanceAJAX(qrData, currentLatitude, currentLongitude, currentAccuracy);
        }

        // AJAX submission
        function submitAttendanceAJAX(qrData, latitude, longitude, accuracy) {
            const formData = new FormData();
            formData.append('qr_data', qrData);
            formData.append('latitude', latitude);
            formData.append('longitude', longitude);
            formData.append('accuracy', accuracy);
            formData.append('scan_qr', '1');
            formData.append('ajax', '1');

            fetch('absensi.php', {
                method: 'POST',
                body: formData
            })
            .then(response => {
                if (!response.ok) {
                    throw new Error('Network response was not ok');
                }
                return response.json();
            })
            .then(data => {
                // Hide processing indicator
                hideProcessing();
                
                // Tampilkan hasil dengan info shift/fleksibel
                const resultData = {
                    notifikasi: data.data?.notifikasi || false,
                    jenis_jam_kerja: data.data?.jenis_jam_kerja || 'shift',
                    type: data.data?.type || 'masuk'
                };
                
                showAlert(data.message, data.success ? 'success' : 'error', resultData);
                
                if (data.success && data.data && data.data.karyawan) {
                    // Update table and stats
                    updateAttendanceTable(data.data.karyawan, data.data.jenis_jam_kerja, data.data.type);
                    
                    // Reset scanner status setelah berhasil
                    setTimeout(() => {
                        scannerActive = true;
                        if (currentMode === 'webcam') {
                            updateScannerStatus('status-scanning', '<i class="fas fa-search me-2"></i>Sedang memindai QR Code...');
                        }
                    }, 1500);
                } else {
                    // Reset scanner lebih cepat jika gagal
                    setTimeout(() => {
                        scannerActive = true;
                        if (currentMode === 'webcam') {
                            updateScannerStatus('status-scanning', '<i class="fas fa-search me-2"></i>Sedang memindai QR Code...');
                        }
                    }, 1000);
                }
            })
            .catch(error => {
                console.error('Error:', error);
                hideProcessing();
                showAlert('Error memproses absensi. Silakan refresh halaman dan coba lagi.', 'error');
                
                // Reset scanner setelah error
                setTimeout(() => {
                    scannerActive = true;
                    if (currentMode === 'webcam') {
                        updateScannerStatus('status-scanning', '<i class="fas fa-search me-2"></i>Sedang memindai QR Code...');
                    }
                }, 1000);
            });
        }

        // Update attendance table dengan info shift/fleksibel
        function updateAttendanceTable(karyawanData, jenisJamKerja, type) {
            if (!karyawanData) return;
            
            const jenisBadge = jenisJamKerja === 'shift' ? 
                '<span class="badge badge-shift">Shift</span>' : 
                '<span class="badge badge-fleksibel">Fleksibel</span>';
            
            let rowHTML = '';
            
            if (type === 'pulang') {
                // Cari baris yang sudah ada untuk update jam pulang
                const existingRows = attendanceTableBody.querySelectorAll('tr');
                existingRows.forEach(row => {
                    const nikCell = row.querySelector('small.text-muted');
                    if (nikCell && nikCell.textContent.trim() === karyawanData.nik) {
                        const jamPulangCell = row.cells[3];
                        if (jamPulangCell) {
                            const jamPulang = new Date().toLocaleTimeString('id-ID', {hour: '2-digit', minute:'2-digit'});
                            jamPulangCell.innerHTML = `
                                ${jamPulang}
                                <div class="text-success"><small><i class="fas fa-check"></i></small></div>
                            `;
                            row.classList.add('pulse');
                        }
                    }
                });
            } else {
                // Tambah baris baru untuk absen masuk
                rowHTML = `
                    <tr class="pulse">
                        <td>
                            <div>${karyawanData.nama || 'Unknown'}</div>
                            <small class="text-muted">${karyawanData.nik || ''}</small>
                        </td>
                        <td>
                            ${jenisBadge}
                            ${jenisJamKerja === 'shift' ? 
                                '<div><small class="text-muted">Shift</small></div>' : 
                                '<div><small class="text-muted">Fleksibel</small></div>'
                            }
                        </td>
                        <td>
                            ${karyawanData.jam_masuk || new Date().toLocaleTimeString('id-ID', {hour: '2-digit', minute:'2-digit'})}
                            ${karyawanData.menit_terlambat > 0 ? 
                                `<div><small class="text-danger">+${karyawanData.menit_terlambat || 0}m</small></div>` : 
                                ''
                            }
                        </td>
                        <td>-</td>
                        <td>
                            ${karyawanData.status === 'hadir' ? 
                                '<span class="badge bg-success">Tepat Waktu</span>' : 
                                '<span class="badge bg-warning">Terlambat</span>'
                            }
                        </td>
                    </tr>
                `;

                // Jika tabel masih kosong, ganti seluruh konten
                if (attendanceTableBody.querySelector('tr td[colspan]')) {
                    attendanceTableBody.innerHTML = rowHTML;
                } else {
                    // Tambahkan di atas
                    attendanceTableBody.insertAdjacentHTML('afterbegin', rowHTML);
                }
            }

            // Remove pulse animation after 3 seconds
            setTimeout(() => {
                const pulsedRow = attendanceTableBody.querySelector('.pulse');
                if (pulsedRow) {
                    pulsedRow.classList.remove('pulse');
                }
            }, 3000);
        }

        // Update scanner status
        function updateScannerStatus(statusClass, message) {
            if (scannerStatus) {
                scannerStatus.className = 'scanner-status ' + statusClass;
                scannerStatus.innerHTML = message;
            }
        }

        // Check camera permissions and capabilities
        function checkCameraSupport() {
            if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                showAlert('Browser Anda tidak mendukung akses kamera. Gunakan browser modern seperti Chrome, Firefox, atau Edge.', 'error');
                return false;
            }
            return true;
        }

        // Initialize when page loads
        document.addEventListener('DOMContentLoaded', function() {
            console.log("Initializing Absensi Scanner dengan Sistem Shift & Fleksibel...");
            
            // Check camera support first
            if (!checkCameraSupport()) {
                return;
            }
            
            getLocation();
            
            // Start camera with a small delay to ensure DOM is fully loaded
            setTimeout(() => {
                initWebcamScanner();
            }, 1000);
            
            // Refresh location every 30 seconds
            setInterval(getLocation, 30000);
        });

        // Cleanup when leaving page
        window.addEventListener('beforeunload', function() {
            stopCamera();
        });

        // Handle visibility change - pause camera when tab is not visible
        document.addEventListener('visibilitychange', function() {
            if (document.hidden) {
                console.log("Tab tidak terlihat, menghentikan kamera");
                stopCamera();
            } else if (currentMode === 'webcam') {
                console.log("Tab terlihat, memulai ulang kamera");
                setTimeout(() => {
                    initWebcamScanner();
                }, 500);
            }
        });
        </script>
            <script>
            document.addEventListener("DOMContentLoaded", function () {

                const toggleBtn = document.getElementById('toggleSidebar');
                const sidebar = document.getElementById('sidebar');
                const overlay = document.getElementById('sidebarOverlay');
                const printBtn = document.getElementById('printBtn');

                toggleBtn.addEventListener('click', function (e) {
                    e.stopPropagation();
                    sidebar.classList.toggle('active');
                    overlay.classList.toggle('active');
                });

                overlay.addEventListener('click', function (e) {
                    e.stopPropagation();
                    sidebar.classList.remove('active');
                    overlay.classList.remove('active');
                });
                
                // Print button handler
                if (printBtn) {
                    printBtn.addEventListener('click', function(e) {
                        e.preventDefault();
                        e.stopPropagation();
                        document.getElementById('printForm').submit();
                    });
                }
                
                // Proper event delegation
                document.addEventListener('click', function(event) {
                    const isButton = event.target.closest('button, a, input[type="button"], input[type="submit"], [role="button"]');
                    const isForm = event.target.closest('form');
                    
                    if (
                        !isButton &&
                        !isForm &&
                        window.innerWidth < 769 &&
                        sidebar.classList.contains('active') &&
                        !sidebar.contains(event.target) &&
                        !toggleBtn.contains(event.target)
                    ) {
                        sidebar.classList.remove('active');
                        overlay.classList.remove('active');
                    }
                }, true);

            });
        </script>
</body>
</html>