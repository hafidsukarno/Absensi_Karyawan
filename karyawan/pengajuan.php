<?php
$title = "Lembur & Kasbon";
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

// Ambil pengaturan
$settings = getSettings();

// PROSES PENGAJUAN IZIN
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Proses pengajuan izin

    // PROSES PENGAJUAN LEMBUR
    if (isset($_POST['ajukan_lembur'])) {
        $tanggal_lembur = $_POST['tanggal_lembur'];
        $waktu_mulai = $_POST['waktu_mulai'];
        $waktu_selesai = $_POST['waktu_selesai'];
        $alasan_lembur = $_POST['alasan_lembur'];
        
        // Hitung durasi lembur
        $start = strtotime($waktu_mulai);
        $end = strtotime($waktu_selesai);
        
        // Jika waktu selesai lebih kecil dari waktu mulai (lembur melewati tengah malam)
        if ($end < $start) {
            $end = strtotime($waktu_selesai . ' +1 day');
        }
        
        $durasi_detik = $end - $start;
        $durasi_jam = round($durasi_detik / 3600, 2); // dalam jam
        
        // Validasi minimal 0.5 jam (30 menit)
        if ($durasi_jam < 0.5) {
            $error_lembur = "Durasi lembur minimal 0.5 jam (30 menit)!";
        } else {
            // Cek apakah tabel lembur sudah ada
            try {
                $pdo->query("SELECT 1 FROM lembur LIMIT 1");
                
                $stmt = $pdo->prepare("INSERT INTO lembur (karyawan_id, tanggal_lembur, waktu_mulai, waktu_selesai, durasi_jam, alasan, status) VALUES (?, ?, ?, ?, ?, ?, 'pending')");
                
                if ($stmt->execute([$karyawan_id, $tanggal_lembur, $waktu_mulai, $waktu_selesai, $durasi_jam, $alasan_lembur])) {
                    $success_lembur = "Pengajuan lembur berhasil dikirim! Menunggu persetujuan admin.";
                } else {
                    $error_lembur = "Gagal mengajukan lembur. Silakan coba lagi.";
                }
            } catch (Exception $e) {
                $error_lembur = "Fitur lembur belum tersedia. Silakan hubungi admin.";
            }
        }
    }
    
    // PROSES HAPUS IZIN
    
    // PROSES HAPUS LEMBUR
    if (isset($_POST['hapus_lembur'])) {
        $lembur_id = $_POST['lembur_id'];
        
        try {
            // Cek apakah lembur milik karyawan yang login dan masih pending
            $stmt = $pdo->prepare("SELECT * FROM lembur WHERE id = ? AND karyawan_id = ? AND status = 'pending'");
            $stmt->execute([$lembur_id, $karyawan_id]);
            $lembur = $stmt->fetch();
            
            if ($lembur) {
                // Hapus data lembur
                $stmt = $pdo->prepare("DELETE FROM lembur WHERE id = ?");
                if ($stmt->execute([$lembur_id])) {
                    $success_lembur = "Pengajuan lembur berhasil dihapus!";
                } else {
                    $error_lembur = "Gagal menghapus pengajuan lembur. Silakan coba lagi.";
                }
            } else {
                $error_lembur = "Lembur tidak ditemukan atau tidak dapat dihapus (sudah diproses admin).";
            }
        } catch (Exception $e) {
            $error_lembur = "Fitur lembur belum tersedia. Silakan hubungi admin.";
        }
    }
    // PROSES PENGAJUAN KASBON
    if (isset($_POST['ajukan_kasbon'])) {

        $tanggal = $_POST['tanggal_kasbon'];
        $nominal = $_POST['nominal'];
        $keperluan = $_POST['keperluan'] ?? null;

        if ($nominal <= 0) {
            $error_kasbon = "Nominal harus lebih dari 0!";
        } else {

            try {
                $stmt = $pdo->prepare("
                    INSERT INTO kasbon
                    (karyawan_id, tanggal_pengajuan, nominal, keperluan, status, created_at)
                    VALUES (?, ?, ?, ?, 'pending', NOW())
                ");

                $stmt->execute([
                    $karyawan_id,
                    $tanggal,
                    $nominal,
                    $keperluan
                ]);
                header("Location: pengajuan.php?kasbon=success");

                exit;

            } catch (Exception $e) {
                $error_kasbon = "Gagal mengajukan kasbon.";
            }
        }
    }
    // PROSES HAPUS KASBON
    if (isset($_POST['hapus_kasbon'])) {
        $kasbon_id = $_POST['kasbon_id'];

        try {
            // pastikan kasbon milik user & masih pending
            $stmt = $pdo->prepare("
                DELETE FROM kasbon 
                WHERE id = ? 
                AND karyawan_id = ? 
                AND status = 'pending'
            ");

            if ($stmt->execute([$kasbon_id, $karyawan_id])) {
                header("Location: pengajuan.php?kasbon=hapus");

                exit;
            } else {
                $error_kasbon = "Gagal menghapus kasbon.";
            }

        } catch (Exception $e) {
            $error_kasbon = "Terjadi kesalahan saat menghapus kasbon.";
        }
    }


}

// Ambil daftar izin

// Ambil daftar lembur - dengan error handling
$lembur_list = [];
try {
    $stmt = $pdo->query("SELECT 1 FROM lembur LIMIT 1");
    $stmt = $pdo->prepare("SELECT * FROM lembur WHERE karyawan_id = ? ORDER BY tanggal_pengajuan DESC");
    $stmt->execute([$karyawan_id]);
    $lembur_list = $stmt->fetchAll();
} catch (Exception $e) {
    // Tabel lembur belum ada, biarkan array kosong
}

$kasbon_list = [];
try {
    $stmt = $pdo->prepare("
        SELECT * FROM kasbon 
        WHERE karyawan_id = ? 
        ORDER BY tanggal_pengajuan DESC
    ");
    $stmt->execute([$karyawan_id]);
    $kasbon_list = $stmt->fetchAll();
} catch (Exception $e) {}

?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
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
        /* Mobile First Approach */
        .form-card {
            background: white;
            border-radius: 12px;
            padding: 1.2rem;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
            margin-bottom: 1.2rem;
            border: 1px solid #e9ecef;
        }
        
        .table-responsive {
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
        }
        
        .table th {
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
            border-bottom: 2px solid #dee2e6;
            font-weight: 600;
            white-space: nowrap;
            font-size: 0.85rem;
            padding: 0.75rem 0.5rem;
        }
        
        .table td {
            padding: 0.75rem 0.5rem;
            font-size: 0.85rem;
            vertical-align: middle;
        }
        
        .status-pending { 
            background-color: #fff3cd; 
            color: #856404; 
            font-size: 0.8rem;
            padding: 0.25rem 0.5rem;
            border-radius: 4px;
            display: inline-block;
        }
        
        .status-disetujui { 
            background-color: #d4edda; 
            color: #155724;
            font-size: 0.8rem;
            padding: 0.25rem 0.5rem;
            border-radius: 4px;
            display: inline-block;
        }
        
        .status-ditolak { 
            background-color: #f8d7da; 
            color: #721c24;
            font-size: 0.8rem;
            padding: 0.25rem 0.5rem;
            border-radius: 4px;
            display: inline-block;
        }
        
        .btn-hapus {
            background: linear-gradient(135deg, #dc3545 0%, #c82333 100%);
            border: none;
            color: white;
            padding: 0.3rem 0.6rem;
            border-radius: 6px;
            font-size: 0.8rem;
            width: 100%;
            min-width: 70px;
        }
        
        .btn-hapus:hover {
            background: linear-gradient(135deg, #c82333 0%, #bd2130 100%);
            color: white;
            transform: translateY(-1px);
            transition: all 0.2s;
        }
        
        .aksi-header {
            min-width: 70px;
        }
        
        .aksi-cell {
            text-align: center;
        }
        
        .modal-confirm {
            color: #636363;
        }
        
        .modal-confirm .modal-content {
            border-radius: 12px;
            border: none;
            margin: 1rem;
        }
        
        .modal-confirm .modal-header {
            border-bottom: none;
            position: relative;
            padding: 1.5rem 1rem 0;
        }
        
        .modal-confirm .modal-body {
            color: #999;
            padding: 1rem 1.5rem;
            text-align: center;
        }
        
        .modal-confirm .modal-footer {
            border: none;
            text-align: center;
            border-radius: 5px;
            font-size: 0.9rem;
            padding: 1rem 1.5rem;
        }
        
        .nav-tabs {
            flex-wrap: nowrap;
            overflow-x: auto;
            overflow-y: hidden;
            -webkit-overflow-scrolling: touch;
            scrollbar-width: none;
            -ms-overflow-style: none;
            white-space: nowrap;
            border-bottom: 1px solid #dee2e6;
            padding-bottom: 1px;
        }
        
        .nav-tabs::-webkit-scrollbar {
            display: none;
        }
        
        .nav-tabs .nav-link {
            border: none;
            border-bottom: 3px solid transparent;
            font-weight: 500;
            color: #6c757d;
            font-size: 0.85rem;
            padding: 0.75rem 1rem;
            display: inline-block;
            float: none;
        }
        
        .nav-tabs .nav-link.active {
            border-bottom: 3px solid #0d6efd;
            color: #0d6efd;
            background: transparent;
            font-weight: 600;
        }
        
        .tab-content {
            padding: 1rem 0;
        }
        
        .badge-lembur {
            background: linear-gradient(135deg, #17a2b8 0%, #138496 100%);
            color: white;
            font-size: 0.8rem;
            padding: 0.3rem 0.6rem;
            border-radius: 4px;
        }
        
        .time-input {
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .time-input input {
            flex: 1;
            min-width: 0;
        }
        
        .time-separator {
            font-weight: bold;
            color: #6c757d;
            font-size: 1rem;
        }
        
        .duration-info {
            background: #f8f9fa;
            border-radius: 6px;
            padding: 0.5rem 0.75rem;
            margin-top: 0.5rem;
            font-size: 0.85rem;
            border-left: 3px solid #17a2b8;
        }
        
        .alert-info-custom {
            background-color: #e7f3ff;
            border-color: #b8daff;
            color: #004085;
            border-radius: 8px;
            font-size: 0.9rem;
        }
        
        .info-box {
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
            border-left: 4px solid #17a2b8;
            padding: 1rem;
            border-radius: 10px;
            margin-bottom: 1rem;
            font-size: 0.9rem;
        }
        
        .info-box h6 {
            font-size: 1rem;
            margin-bottom: 0.5rem;
        }
        
        .karyawan-badge {
            background: linear-gradient(135deg, #6c757d 0%, #495057 100%);
            color: white;
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.8rem;
            display: inline-block;
            margin-left: 0.5rem;
        }
        
        /* Mobile Sidebar Toggle */
        .mobile-header {
            display: none;
            background: linear-gradient(135deg, #4e54c8 0%, #8f94fb 100%);
            color: white;
            padding: 1rem;
            position: sticky;
            top: 0;
            z-index: 1030;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        
        .mobile-menu-btn {
            background: rgba(255,255,255,0.1);
            border: none;
            color: white;
            width: 40px;
            height: 40px;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .mobile-menu-btn:active {
            background: rgba(255,255,255,0.2);
        }
        
        /* Card styles for mobile */
        .card {
            border-radius: 12px;
            border: 1px solid #e9ecef;
            overflow: hidden;
            margin-bottom: 1rem;
        }
        
        .card-header {
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
            border-bottom: 1px solid #dee2e6;
            padding: 1rem;
        }
        
        .card-body {
            padding: 1rem;
        }
        
        /* Better touch targets */
        button, 
        input[type="submit"], 
        .nav-link,
        .btn-hapus {
            min-height: 44px;
        }
        
        select.form-select,
        input.form-control {
            min-height: 44px;
            font-size: 16px; /* Prevents zoom on iOS */
        }
        
        /* Scrollable tables with better mobile experience */
        .table-scroll-wrapper {
            position: relative;
            margin: 1rem -1rem;
            padding: 0 1rem;
        }
        
        /* Loading animation */
        .loading-spinner {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(255,255,255,0.9);
            z-index: 9999;
            justify-content: center;
            align-items: center;
        }
        
        .loading-spinner.active {
            display: flex;
        }
        
        /* Touch feedback */
        .btn:active,
        .nav-link:active,
        .btn-hapus:active {
            transform: scale(0.98);
            transition: transform 0.1s;
        }
    </style>
</head>
<body>
    <!-- Mobile Header -->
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
    <div class="sidebar" id="sidebar">
        <div class="sidebar-brand">
            <div class="d-flex align-items-center">
                <div class="brand-icon">
                    <i class="fas fa-user-tie"></i>
                </div>
                <div>
                    <h3>PT. NAREHAN SUKSES ABADI</h3>
                    <small class="text-white-50">Mechanical & Electrical Contractor</small>
                </div>
                <button class="btn btn-link text-white ms-auto d-md-none" id="closeSidebar">
                    <i class="fas fa-times"></i>
                </button>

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
                    <a class="nav-link" href="absensi.php">
                        <i class="fas fa-qrcode"></i>
                        <span>Absensi Karyawan</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="rekap-kehadiran.php">
                        <i class="fas fa-calendar-check"></i>
                        <span>Rekap Kehadiran</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link active" href="pengajuan.php">
                        <i class="fas fa-envelope-open-text"></i>
                        <span>Lembur & kasbon</span>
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

    <!-- Loading Spinner -->
    <div class="loading-spinner" id="loadingSpinner">
        <div class="spinner-border text-primary" role="status">
            <span class="visually-hidden">Loading...</span>
        </div>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <div class="d-flex justify-content-between align-items-center mb-4 d-md-flex d-none">
            <div>
                <h4 class="fw-bold text-dark mb-1"><?php echo $title; ?></h4>
                <p class="text-muted mb-0">Ajukan Lembur dan Kasbon 
                    <span class="karyawan-badge"><i class="fas fa-user me-1"></i>Karyawan</span>
                </p>
            </div>
            <div class="d-flex align-items-center">
                <div class="text-end">
                    <small class="text-muted d-block">Status Pengajuan:</small>
                    <small class="fw-semibold">
                        <?php 
                        $pending_count = 0;
                        foreach ($lembur_list as $lembur) {
                            if ($lembur['status'] == 'pending') $pending_count++;
                        }
                        foreach ($kasbon_list as $kasbon) {
                        if ($kasbon['status'] == 'pending') $pending_count++;   
}
                        ?>
                        <?php echo $pending_count; ?> menunggu
                    </small>
                </div>
            </div>
        </div>

        <?php if (isset($error_lembur) && strpos($error_lembur, 'Fitur lembur belum tersedia') !== false): ?>
            <div class="alert alert-info-custom alert-dismissible fade show">
                <i class="fas fa-database me-2"></i>
                <strong>Informasi:</strong> <?php echo $error_lembur; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        
        <?php if (isset($success)): ?>
            <div class="alert alert-success alert-dismissible fade show">
                <i class="fas fa-check-circle me-2"></i><?php echo $success; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        
        <?php if (isset($error)): ?>
            <div class="alert alert-danger alert-dismissible fade show">
                <i class="fas fa-exclamation-circle me-2"></i><?php echo $error; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        
        <?php if (isset($success_lembur)): ?>
            <div class="alert alert-success alert-dismissible fade show">
                <i class="fas fa-check-circle me-2"></i><?php echo $success_lembur; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        
        <?php if (isset($error_lembur) && strpos($error_lembur, 'Fitur lembur belum tersedia') === false): ?>
            <div class="alert alert-danger alert-dismissible fade show">
                <i class="fas fa-exclamation-circle me-2"></i><?php echo $error_lembur; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        <?php if (isset($_GET['kasbon']) && $_GET['kasbon']=='success'): ?>
            <div class="alert alert-success alert-dismissible fade show">
                <i class="fas fa-check-circle me-2"></i>
                Pengajuan kasbon berhasil dikirim!
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if (isset($error_kasbon)): ?>
            <div class="alert alert-danger alert-dismissible fade show">
                <i class="fas fa-exclamation-circle me-2"></i>
                <?php echo $error_kasbon; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        <?php if (isset($_GET['kasbon']) && $_GET['kasbon']=='hapus'): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <i class="fas fa-check-circle me-2"></i>
            Kasbon berhasil dihapus!
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php endif; ?>




        <!-- Info Box -->
        <div class="info-box">
            <h6><i class="fas fa-info-circle me-2"></i>Informasi Pengajuan</h6>
            <div class="row mt-2">
                <div class="col-md-3 col-12 mb-2 mb-md-0">
                    <small class="text-muted">Lembur:</small>
                    <div class="fw-bold">Untuk kerja di luar jam kerja</div>
                    <small>Disetujui admin dan akan ditambah ke gaji</small>
                </div>
                    <div class="col-md-3 col-12">
                    <small class="text-muted">Kasbon:</small>
                    <div class="fw-bold">Pinjaman gaji sementara</div>
                    <small>Akan dipotong dari gaji setelah disetujui</small>
                </div>
                <div class="col-md-3 col-12">
                    <small class="text-muted">Status:</small>
                    <div class="fw-bold">
                        <?php 
                        $pending_lembur = 0;
                        $pending_kasbon = 0;
                        foreach ($lembur_list as $lembur) {
                            if ($lembur['status'] == 'pending') $pending_lembur++;
                        }                                        
                        foreach ($kasbon_list as $kasbon) {
                            if ($kasbon['status'] == 'pending') $pending_kasbon++;
                        }
                        ?>
    
                        <span class="text-warning"><?php echo $pending_lembur; ?> lembur</span>,
                        <span class="text-warning"><?php echo $pending_kasbon; ?> kasbon</span> menunggu
                    </div>
                </div>
            </div>
        </div>

        <!-- Tab Navigation -->
        <div class="table-scroll-wrapper">
            <ul class="nav nav-tabs mb-4" id="myTab" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link active" id="lembur-tab" data-bs-toggle="tab" data-bs-target="#lembur" type="button" role="tab">
                        <i class="fas fa-clock me-1 d-none d-md-inline"></i>
                        <span>Lembur</span>
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="kasbon-tab" data-bs-toggle="tab" data-bs-target="#kasbon" type="button" role="tab">
                        <i class="fas fa-clock me-1 d-none d-md-inline"></i>
                        <span>Kasbon</span>
                    </button>
                </li>


                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="riwayat-tab" data-bs-toggle="tab" data-bs-target="#riwayat" type="button" role="tab">
                        <i class="fas fa-history me-1 d-none d-md-inline"></i>
                        <span>Riwayat</span>
                    </button>
                </li>
            </ul>
        </div>

        <div class="tab-content" id="myTabContent">

            <!-- Tab Lembur -->
            <div class="tab-pane fade show active" id="lembur" role="tabpanel">
                <?php if (isset($error_lembur) && strpos($error_lembur, 'Fitur lembur belum tersedia') !== false): ?>
                    <div class="alert alert-info-custom mb-4">
                        <div class="d-flex align-items-center">
                            <i class="fas fa-database fa-2x me-3"></i>
                            <div>
                                <h6 class="alert-heading mb-1">Fitur Lembur Belum Tersedia</h6>
                                <p class="mb-0">Silakan hubungi administrator untuk mengaktifkan fitur lembur.</p>
                            </div>
                        </div>
                    </div>
                <?php else: ?>
                    <!-- Form Pengajuan Lembur -->
                    <div class="form-card">
                        <h5 class="fw-bold mb-3">
                            <i class="fas fa-clock me-2"></i>Form Pengajuan Lembur
                        </h5>
                        
                        <form method="POST" id="lemburForm">
                            <div class="row">
                                <div class="col-md-6 col-12">
                                    <div class="mb-3">
                                        <label class="form-label">Tanggal Lembur</label>
                                        <input type="date" class="form-control" name="tanggal_lembur" min="<?php echo date('Y-m-d'); ?>" required>
                                    </div>
                                </div>
                                <div class="col-md-6 col-12">
                                    <div class="mb-3">
                                        <label class="form-label">Waktu Lembur</label>
                                        <div class="time-input">
                                            <input type="time" class="form-control" name="waktu_mulai" required>
                                            <span class="time-separator">-</span>
                                            <input type="time" class="form-control" name="waktu_selesai" required>
                                        </div>
                                        <div id="durasiInfo" class="duration-info" style="display: none;">
                                            Durasi: <span id="durasiText">0</span> jam
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="mb-3">
                                <label class="form-label">Alasan Lembur</label>
                                <textarea class="form-control" name="alasan_lembur" rows="4" placeholder="Jelaskan alasan dan kegiatan lembur secara detail..." required></textarea>
                                <small class="text-muted">Contoh: Menyelesaikan proyek deadline, meeting klien, dll.</small>
                            </div>
                            
                            <div class="alert alert-warning">
                                <i class="fas fa-exclamation-triangle me-2"></i>
                                <strong>Perhatian:</strong> Pengajuan lembur minimal 0.5 jam (30 menit). 
                                Lembur akan diproses setelah disetujui admin dan akan ditambahkan ke gaji Anda.
                            </div>
                            
                            <button type="submit" name="ajukan_lembur" class="btn btn-primary w-100 w-md-auto">
                                <i class="fas fa-paper-plane me-2"></i>Ajukan Lembur
                            </button>
                        </form>
                    </div>

                    <!-- Daftar Pengajuan Lembur -->
                    <div class="card">
                        <div class="card-header">
                            <h5 class="card-title mb-0">
                                <i class="fas fa-list me-2"></i>Daftar Pengajuan Lembur Anda
                            </h5>
                        </div>
                        <div class="card-body p-0">
                            <?php if (empty($lembur_list)): ?>
                                <div class="text-center text-muted py-4">
                                    <i class="fas fa-inbox fa-2x mb-2 d-block"></i>
                                    Belum ada pengajuan lembur
                                </div>
                            <?php else: ?>
                                <div class="table-responsive">
                                    <table class="table table-striped table-hover mb-0">
                                        <thead>
                                            <tr>
                                                <th>Tanggal</th>
                                                <th>Waktu</th>
                                                <th>Durasi</th>
                                                <th>Status</th>
                                                <th class="aksi-header">Aksi</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($lembur_list as $lembur): ?>
                                                <tr>
                                                    <td>
                                                        <div><?php echo date('d/m/Y', strtotime($lembur['tanggal_lembur'])); ?></div>
                                                        <small class="text-muted"><?php echo date('H:i', strtotime($lembur['tanggal_pengajuan'])); ?></small>
                                                    </td>
                                                    <td>
                                                        <?php echo date('H:i', strtotime($lembur['waktu_mulai'])); ?> - 
                                                        <?php echo date('H:i', strtotime($lembur['waktu_selesai'])); ?>
                                                        <?php if ($lembur['alasan']): ?>
                                                            <br><small class="text-muted" title="<?php echo htmlspecialchars($lembur['alasan']); ?>">
                                                                <?php echo htmlspecialchars(substr($lembur['alasan'], 0, 15)) . '...'; ?>
                                                            </small>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td>
                                                        <span class="badge badge-lembur"><?php echo $lembur['durasi_jam']; ?> jam</span>
                                                        <?php if ($lembur['jam_lembur']): ?>
                                                            <br><small>Disetujui: <?php echo $lembur['jam_lembur']; ?> jam</small>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td>
                                                        <?php if ($lembur['status'] == 'pending'): ?>
                                                            <span class="badge status-pending">Menunggu</span>
                                                        <?php elseif ($lembur['status'] == 'disetujui'): ?>
                                                            <span class="badge status-disetujui">Disetujui</span>
                                                        <?php else: ?>
                                                            <span class="badge status-ditolak">Ditolak</span>
                                                        <?php endif; ?>
                                                        <?php if ($lembur['catatan_admin']): ?>
                                                            <br><small class="text-muted" title="<?php echo htmlspecialchars($lembur['catatan_admin']); ?>">
                                                                <?php echo htmlspecialchars(substr($lembur['catatan_admin'], 0, 15)) . '...'; ?>
                                                            </small>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td class="aksi-cell">
                                                        <?php if ($lembur['status'] == 'pending'): ?>
                                                            <button type="button" class="btn btn-hapus btn-sm" 
                                                                    data-bs-toggle="modal" 
                                                                    data-bs-target="#hapusLemburModal"
                                                                    data-lembur-id="<?php echo $lembur['id']; ?>"
                                                                    data-tanggal="<?php echo date('d/m/Y', strtotime($lembur['tanggal_lembur'])); ?>"
                                                                    data-waktu="<?php echo date('H:i', strtotime($lembur['waktu_mulai'])); ?> - <?php echo date('H:i', strtotime($lembur['waktu_selesai'])); ?>">
                                                                <i class="fas fa-trash me-1"></i>Hapus
                                                            </button>
                                                        <?php else: ?>
                                                            <span class="text-muted">-</span>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Tab Kasbon -->
            <div class="tab-pane fade" id="kasbon" role="tabpanel">

                <!-- Form Pengajuan Kasbon -->
                <div class="form-card">
                    <h5 class="fw-bold mb-3">
                        <i class="fas fa-money-bill-wave me-2"></i>Form Pengajuan Kasbon
                    </h5>

                    <form method="POST">
                        <div class="row">
                            <div class="col-md-6 col-12">
                                <div class="mb-3">
                                    <label class="form-label">Tanggal Pengajuan</label>
               
                                    <input type="date" class="form-control" name="tanggal_kasbon" min="<?php echo date('Y-m-d'); ?>" required>
                                </div>
                            </div>

                            <div class="col-md-6 col-12">
                                <div class="mb-3">
                                    <label class="form-label">Nominal Kasbon</label>
                                    <input type="number" name="nominal" class="form-control" required>
                                </div>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Keperluan</label>
                            <textarea name="keperluan" class="form-control" rows="3"
                                    placeholder="Contoh: Kebutuhan mendadak, transport, dll"></textarea>
                        </div>

                        <div class="alert alert-warning">
                            <i class="fas fa-exclamation-triangle me-2"></i>
                            Kasbon akan dipotong dari gaji setelah disetujui admin.
                        </div>

                        <button type="submit" name="ajukan_kasbon" class="btn btn-primary w-100 w-md-auto">
                            <i class="fas fa-paper-plane me-2"></i>Ajukan Kasbon
                        </button>
                    </form>
                </div>

                <!-- Daftar Pengajuan Kasbon -->
                <div class="card">
                    <div class="card-header">
                        <h5 class="card-title mb-0">
                            <i class="fas fa-list me-2"></i>Daftar Pengajuan Kasbon Anda
                        </h5>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-striped table-hover mb-0">
                                <thead>
                                    <tr>
                                        <th>Tanggal</th>
                                        <th>Nominal</th>
                                        <th>Keterangan</th>
                                        <th>Status</th>
                                        <th class="aksi-header">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>

                                <?php if (empty($kasbon_list)): ?>
                                    <tr>
                                        <td colspan="5" class="text-center text-muted py-4">
                                            <i class="fas fa-inbox fa-2x mb-2 d-block"></i>
                                            Belum ada pengajuan kasbon
                                        </td>
                                    </tr>
                                <?php else: ?>

                                    <?php foreach ($kasbon_list as $kasbon): ?>
                                    <tr>
                                        <td>
                                            <div><?php echo date('d/m/Y', strtotime($kasbon['tanggal_pengajuan'])); ?></div>
                                            <small class="text-muted">
                                                <?php echo date('H:i', strtotime($kasbon['created_at'])); ?>
                                            </small>
                                        </td>

                                        <td>
                                            <span class="badge badge-lembur">
                                                Rp <?php echo number_format($kasbon['nominal'], 0, ',', '.'); ?>
                                            </span>
                                        </td>

                                        <td>
                                            <?php echo $kasbon['keperluan'] 
                                                ? htmlspecialchars(substr($kasbon['keperluan'],0,20)).'...' 
                                                : '-'; ?>
                                        </td>

                                        <td>
                                            <?php if ($kasbon['status'] == 'pending'): ?>
                                                <span class="badge status-pending">Menunggu</span>
                                            <?php elseif ($kasbon['status'] == 'disetujui'): ?>
                                                <span class="badge status-disetujui">Disetujui</span>
                                            <?php else: ?>
                                                <span class="badge status-ditolak">Ditolak</span>
                                            <?php endif; ?>
                                        </td>

                                        <td class="aksi-cell">
                                            <?php if ($kasbon['status'] == 'pending'): ?>
                                                <button type="button" class="btn btn-hapus btn-sm"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#hapusKasbonModal"
                                                    data-kasbon-id="<?php echo $kasbon['id']; ?>"
                                                    data-nominal="Rp <?php echo number_format($kasbon['nominal'],0,',','.'); ?>"
                                                    data-tanggal="<?php echo date('d/m/Y', strtotime($kasbon['tanggal_pengajuan'])); ?>">
                                                    <i class="fas fa-trash me-1"></i>Hapus
                                                </button>
                                            <?php else: ?>
                                                -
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



            <!-- Tab Riwayat -->
            <div class="tab-pane fade" id="riwayat" role="tabpanel">
                <div class="row">

                    <!-- Riwayat Lembur -->
                    <div class="col-12">
                        <div class="card">
                            <div class="card-header">
                                <h5 class="card-title mb-0">
                                    <i class="fas fa-clock me-2"></i>Riwayat Lembur
                                </h5>
                            </div>
                            <div class="card-body p-0">
                                <?php 
                                $has_lembur_history = false;
                                foreach ($lembur_list as $lembur): 
                                    if ($lembur['status'] != 'pending'): 
                                        $has_lembur_history = true;
                                        break;
                                    endif;
                                endforeach;
                                
                                if (!$has_lembur_history): ?>
                                    <div class="text-center text-muted py-4">
                                        <i class="fas fa-inbox fa-2x mb-2 d-block"></i>
                                        Belum ada riwayat lembur
                                    </div>
                                <?php else: ?>
                                    <div class="table-responsive">
                                        <table class="table table-striped table-hover mb-0">
                                            <thead>
                                                <tr>
                                                    <th>Tanggal</th>
                                                    <th>Waktu</th>
                                                    <th>Durasi</th>
                                                    <th>Status</th>
                                                    <th>Catatan</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($lembur_list as $lembur): ?>
                                                    <?php if ($lembur['status'] != 'pending'): ?>
                                                        <tr>
                                                            <td>
                                                                <div><?php echo date('d/m/Y', strtotime($lembur['tanggal_lembur'])); ?></div>
                                                                <small class="text-muted"><?php echo date('H:i', strtotime($lembur['tanggal_disetujui'])); ?></small>
                                                            </td>
                                                            <td>
                                                                <?php echo date('H:i', strtotime($lembur['waktu_mulai'])); ?> - 
                                                                <?php echo date('H:i', strtotime($lembur['waktu_selesai'])); ?>
                                                            </td>
                                                            <td>
                                                                <?php echo $lembur['jam_lembur'] ?: $lembur['durasi_jam']; ?> jam
                                                            </td>
                                                            <td>
                                                                <?php if ($lembur['status'] == 'disetujui'): ?>
                                                                    <span class="badge status-disetujui">Disetujui</span>
                                                                <?php else: ?>
                                                                    <span class="badge status-ditolak">Ditolak</span>
                                                                <?php endif; ?>
                                                            </td>
                                                            <td>
                                                                <span title="<?php echo htmlspecialchars($lembur['catatan_admin'] ?: $lembur['alasan']); ?>">
                                                                    <?php 
                                                                    $catatan = $lembur['catatan_admin'] ?: $lembur['alasan'];
                                                                    if (strlen($catatan) > 20) {
                                                                        echo htmlspecialchars(substr($catatan, 0, 20)) . '...';
                                                                    } else {
                                                                        echo htmlspecialchars($catatan);
                                                                    }
                                                                    ?>
                                                                </span>
                                                                <?php if ($lembur['status'] == 'disetujui' && $lembur['jam_lembur'] > 0 && $lembur['tarif_lembur'] > 0): ?>
                                                                    <br><small class="text-success">
                                                                        +Rp <?php echo number_format($lembur['jam_lembur'] * $lembur['tarif_lembur'], 0, ',', '.'); ?>
                                                                    </small>
                                                                <?php endif; ?>
                                                            </td>
                                                        </tr>
                                                    <?php endif; ?>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <!-- Riwayat Kasbon -->
                    <div class="col-12 mt-3">
                        <div class="card">
                            <div class="card-header">
                                <h5 class="card-title mb-0">
                                    <i class="fas fa-wallet me-2"></i>Riwayat Kasbon
                                </h5>
                            </div>
                            <div class="card-body p-0">
                                <div class="table-responsive">
                                    <table class="table table-striped table-hover mb-0">
                                        <thead>
                                            <tr>
                                                <th>Tanggal</th>
                                                <th>Nominal</th>
                                                <th>Status</th>
                                                <th>Keterangan</th>
                                            </tr>
                                        </thead>
                                        <tbody>

                                        <?php 
                                        $ada_riwayat = false;
                                        foreach ($kasbon_list as $kasbon):
                                            if ($kasbon['status'] != 'pending'):
                                                $ada_riwayat = true;
                                        ?>
                                            <tr>
                                                <td>
                                                    <div><?php echo date('d/m/Y', strtotime($kasbon['tanggal_pengajuan'])); ?></div>
                                                    <?php if (!empty($kasbon['tanggal_disetujui'])): ?>
                                                        <small class="text-muted">
                                                            <?php echo date('H:i', strtotime($kasbon['tanggal_disetujui'])); ?>
                                                        </small>
                                                    <?php endif; ?>
                                                </td>

                                                <td>
                                                    <span class="badge badge-lembur">
                                                        Rp <?php echo number_format($kasbon['nominal'], 0, ',', '.'); ?>
                                                    </span>
                                                </td>

                                                <td>
                                                    <?php if ($kasbon['status'] == 'disetujui'): ?>
                                                        <span class="badge status-disetujui">Disetujui</span>
                                                    <?php else: ?>
                                                        <span class="badge status-ditolak">Ditolak</span>
                                                    <?php endif; ?>
                                                </td>

                                                <td>
                                                    <?php if ($kasbon['keperluan']): ?>
                                                        <small title="<?php echo htmlspecialchars($kasbon['keperluan']); ?>">
                                                            <?php echo strlen($kasbon['keperluan']) > 25
                                                                ? htmlspecialchars(substr($kasbon['keperluan'], 0, 25)) . '...'
                                                                : htmlspecialchars($kasbon['keperluan']); ?>
                                                        </small>
                                                    <?php else: ?>
                                                        <span class="text-muted">-</span>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php 
                                            endif;
                                        endforeach;

                                        if (!$ada_riwayat): ?>
                                            <tr>
                                                <td colspan="4" class="text-center text-muted py-4">
                                                    <i class="fas fa-inbox fa-2x mb-2 d-block"></i>
                                                    Belum ada riwayat kasbon
                                                </td>
                                            </tr>
                                        <?php endif; ?>

                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Konfirmasi Hapus Izin -->


    <!-- Modal Konfirmasi Hapus Lembur -->
    <div class="modal fade" id="hapusLemburModal" tabindex="-1" aria-labelledby="hapusLemburModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content modal-confirm">
                <div class="modal-header flex-column">
                    <div class="icon-box">
                        <i class="fas fa-exclamation-triangle fa-3x text-warning"></i>
                    </div>
                    <h5 class="modal-title w-100 mt-3">Konfirmasi Hapus Lembur</h5>
                </div>
                <div class="modal-body text-center">
                    <p>Apakah Anda yakin ingin menghapus pengajuan lembur ini?</p>
                    <p><strong id="detailLembur"></strong></p>
                    <p class="text-danger"><small>Tindakan ini tidak dapat dibatalkan!</small></p>
                </div>
                <div class="modal-footer justify-content-center">
                    <form method="POST" id="formHapusLembur">
                        <input type="hidden" name="lembur_id" id="lemburId">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" name="hapus_lembur" class="btn btn-danger">Ya, Hapus</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
    <div class="modal fade" id="hapusKasbonModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content modal-confirm">
            <div class="modal-header flex-column">
                <i class="fas fa-exclamation-triangle fa-3x text-warning"></i>
                <h5 class="mt-3">Konfirmasi Hapus Kasbon</h5>
            </div>
            <div class="modal-body text-center">
                <p>Yakin ingin menghapus kasbon ini?</p>
                <p><strong id="detailKasbon"></strong></p>
            </div>
            <div class="modal-footer justify-content-center">
                <form method="POST">
                <input type="hidden" name="kasbon_id" id="kasbonId">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                <button type="submit" name="hapus_kasbon" class="btn btn-danger">Ya, Hapus</button>
                </form>
            </div>
            </div>
        </div>
    </div>


    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Mobile sidebar functionality
        document.addEventListener('DOMContentLoaded', function() {

            const mobileMenuBtn = document.getElementById('toggleSidebar'); // FIX
            const closeSidebarBtn = document.getElementById('closeSidebar');
            const sidebar = document.getElementById('sidebar');
            const sidebarOverlay = document.getElementById('sidebarOverlay');
            const loadingSpinner = document.getElementById('loadingSpinner');

            function toggleSidebar(e) {
                if (e && e.type === 'click' && sidebarOverlay.contains(e.target) && e.target === sidebarOverlay) {
                    e.stopPropagation();
                }
                sidebar.classList.toggle('show');
                sidebarOverlay.classList.toggle('show');
                document.body.style.overflow = sidebar.classList.contains('show') ? 'hidden' : '';
            }

            if (mobileMenuBtn) mobileMenuBtn.addEventListener('click', toggleSidebar);
            if (closeSidebarBtn) closeSidebarBtn.addEventListener('click', toggleSidebar);
            if (sidebarOverlay) sidebarOverlay.addEventListener('click', toggleSidebar);
        
            // Close sidebar when clicking on a link (mobile)
            document.querySelectorAll('.sidebar-nav .nav-link').forEach(link => {
                link.addEventListener('click', (e) => {
                    e.stopPropagation();
                    if (window.innerWidth < 768) {
                        toggleSidebar();
                    }
                });
            });
            
            // Proper event delegation for buttons
            document.addEventListener('click', function(event) {
                const isButton = event.target.closest('button, a, input[type="button"], input[type="submit"], [role="button"]');
                const isForm = event.target.closest('form');
                
                if (
                    !isButton &&
                    !isForm &&
                    !event.target.closest('.sidebar') &&
                    window.innerWidth < 768 &&
                    sidebar.classList.contains('show')
                ) {
                    toggleSidebar();
                }
            }, true);
            
            // Show loading spinner on form submit
            document.querySelectorAll('form').forEach(form => {
                form.addEventListener('submit', () => {
                    loadingSpinner.classList.add('active');
                });
            });
            
            // Hide loading spinner when page is loaded
            window.addEventListener('load', () => {
                loadingSpinner.classList.remove('active');
            });


        

            // Modal hapus lembur
            var hapusLemburModal = document.getElementById('hapusLemburModal');
            var detailLembur = document.getElementById('detailLembur');
            var lemburIdInput = document.getElementById('lemburId');
            var formHapusLembur = document.getElementById('formHapusLembur');
            
            hapusLemburModal.addEventListener('show.bs.modal', function (event) {
                var button = event.relatedTarget;
                var lemburId = button.getAttribute('data-lembur-id');
                var tanggal = button.getAttribute('data-tanggal');
                var waktu = button.getAttribute('data-waktu');
                
                detailLembur.textContent = tanggal + ' - ' + waktu;
                lemburIdInput.value = lemburId;
            });
            
            // Reset form ketika modal lembur ditutup
            hapusLemburModal.addEventListener('hidden.bs.modal', function () {
                formHapusLembur.reset();
            });
            var hapusKasbonModal = document.getElementById('hapusKasbonModal');
            var detailKasbon = document.getElementById('detailKasbon');
            var kasbonIdInput = document.getElementById('kasbonId');

            hapusKasbonModal.addEventListener('show.bs.modal', function (event) {
                var button = event.relatedTarget;
                var id = button.getAttribute('data-kasbon-id');
                var nominal = button.getAttribute('data-nominal');
                var tanggal = button.getAttribute('data-tanggal');

                detailKasbon.textContent = nominal + ' - ' + tanggal;
                kasbonIdInput.value = id;
            });


            // Hitung durasi lembur saat waktu diubah
            const waktuMulaiInput = document.querySelector('input[name="waktu_mulai"]');
            const waktuSelesaiInput = document.querySelector('input[name="waktu_selesai"]');
            const durasiInfo = document.getElementById('durasiInfo');
            const durasiText = document.getElementById('durasiText');

            function hitungDurasi() {
                const start = waktuMulaiInput.value;
                const end = waktuSelesaiInput.value;
                
                if (start && end) {
                    const startTime = new Date('2000-01-01T' + start);
                    let endTime = new Date('2000-01-01T' + end);
                    
                    // Jika waktu selesai lebih kecil dari waktu mulai, berarti melewati tengah malam
                    if (endTime < startTime) {
                        endTime = new Date(endTime.getTime() + 24 * 60 * 60 * 1000); // Tambah 1 hari
                    }
                    
                    const durasiJam = (endTime - startTime) / (1000 * 60 * 60);
                    
                    durasiText.textContent = durasiJam.toFixed(2);
                    durasiInfo.style.display = 'block';
                    
                    // Tambah warna warning jika kurang dari 0.5 jam
                    if (durasiJam < 0.5) {
                        durasiText.className = 'text-danger';
                    } else {
                        durasiText.className = 'text-success';
                    }
                } else {
                    durasiInfo.style.display = 'none';
                }
            }

            if (waktuMulaiInput && waktuSelesaiInput) {
                waktuMulaiInput.addEventListener('change', hitungDurasi);
                waktuSelesaiInput.addEventListener('change', hitungDurasi);
                // Also trigger on input for better UX
                waktuMulaiInput.addEventListener('input', hitungDurasi);
                waktuSelesaiInput.addEventListener('input', hitungDurasi);
            }

            // Validasi form lembur sebelum submit
            const formLembur = document.getElementById('lemburForm');
            if (formLembur) {
                formLembur.addEventListener('submit', function(e) {
                    const start = waktuMulaiInput.value;
                    const end = waktuSelesaiInput.value;
                    
                    if (start && end) {
                        const startTime = new Date('2000-01-01T' + start);
                        let endTime = new Date('2000-01-01T' + end);
                        
                        if (endTime < startTime) {
                            endTime = new Date(endTime.getTime() + 24 * 60 * 60 * 1000);
                        }
                        
                        const durasiJam = (endTime - startTime) / (1000 * 60 * 60);
                        
                        if (durasiJam < 0.5) {
                            e.preventDefault();
                            alert('Durasi lembur minimal 0.5 jam (30 menit)!');
                            return false;
                        }
                    }
                });
            }

            // Aktifkan tab berdasarkan URL hash
            const hash = window.location.hash;
            if (hash) {
                const tab = document.querySelector(`[data-bs-target="${hash}"]`);
                if (tab) {
                    const bsTab = new bootstrap.Tab(tab);
                    bsTab.show();
                }

                // HAPUS HASH BIAR REFRESH BALIK KE IZIN
                history.replaceState(null, null, window.location.pathname + window.location.search);
            }


            // Prevent zoom on input focus in iOS
            document.addEventListener('touchstart', function(event) {
                if (event.target.tagName === 'INPUT' || event.target.tagName === 'SELECT' || event.target.tagName === 'TEXTAREA') {
                    event.target.style.fontSize = '16px';
                }
            });

            document.addEventListener('blur', function(event) {
                if (event.target.tagName === 'INPUT' || event.target.tagName === 'SELECT' || event.target.tagName === 'TEXTAREA') {
                    event.target.style.fontSize = '';
                }
            }, true);

            // Better touch handling for tables on mobile
            document.querySelectorAll('.table tbody tr').forEach(row => {
                row.addEventListener('touchstart', function() {
                    this.style.backgroundColor = '#f8f9fa';
                });
                
                row.addEventListener('touchend', function() {
                    this.style.backgroundColor = '';
                });
            });

            // Handle orientation change
            window.addEventListener('orientationchange', function() {
                setTimeout(() => {
                    window.scrollTo(0, 0);
                }, 100);
            });

            // Improve tab scrolling on mobile
            const tabLinks = document.querySelectorAll('.nav-tabs .nav-link');
            tabLinks.forEach(link => {
                link.addEventListener('click', function() {
                    const tabContent = document.querySelector(this.getAttribute('data-bs-target'));
                    if (tabContent) {
                        setTimeout(() => {
                            tabContent.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                        }, 100);
                    }
                });
            });
        });
    </script>
</body>
</html>