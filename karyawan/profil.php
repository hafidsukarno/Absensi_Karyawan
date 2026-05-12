<?php
$title = "Profil Saya";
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

// PROSES UPDATE PROFIL
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['update_profil'])) {
        $nama_lengkap = $_POST['nama_lengkap'];
        $email = $_POST['email'];
        $telepon = $_POST['telepon'];
        $alamat = $_POST['alamat'];
        
        // Update data karyawan
        $stmt = $pdo->prepare("UPDATE karyawan SET nama_lengkap = ?, email = ?, telepon = ?, alamat = ? WHERE id = ?");
        
        if ($stmt->execute([$nama_lengkap, $email, $telepon, $alamat, $karyawan_id])) {
            $success = "Profil berhasil diperbarui!";
            // Refresh data karyawan
            $stmt = $pdo->prepare("SELECT k.*, d.nama_departemen FROM karyawan k LEFT JOIN departemen d ON k.departemen_id = d.id WHERE k.id = ?");
            $stmt->execute([$karyawan_id]);
            $karyawan = $stmt->fetch();
            $_SESSION['nama_lengkap'] = $karyawan['nama_lengkap'];
        } else {
            $error = "Gagal memperbarui profil. Silakan coba lagi.";
        }
    }
    
    // PROSES UPDATE PASSWORD
    if (isset($_POST['update_password'])) {
        $password_lama = $_POST['password_lama'];
        $password_baru = $_POST['password_baru'];
        $konfirmasi_password = $_POST['konfirmasi_password'];
        
        // Validasi password lama
        if (!password_verify($password_lama, $karyawan['password'])) {
            $error_password = "Password lama tidak sesuai!";
        } elseif ($password_baru != $konfirmasi_password) {
            $error_password = "Password baru dan konfirmasi password tidak sama!";
        } elseif (strlen($password_baru) < 6) {
            $error_password = "Password baru minimal 6 karakter!";
        } else {
            // Update password
            $hashed_password = password_hash($password_baru, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("UPDATE karyawan SET password = ? WHERE id = ?");
            
            if ($stmt->execute([$hashed_password, $karyawan_id])) {
                $success_password = "Password berhasil diubah!";
            } else {
                $error_password = "Gagal mengubah password. Silakan coba lagi.";
            }
        }
    }
}

// Hitung statistik untuk ditampilkan
$today = date('Y-m-d');
$current_month = date('Y-m');

// Total hadir bulan ini
$stmt = $pdo->prepare("SELECT COUNT(*) as total FROM absensi WHERE karyawan_id = ? AND DATE_FORMAT(tanggal, '%Y-%m') = ?");
$stmt->execute([$karyawan_id, $current_month]);
$total_hadir_bulan_ini = $stmt->fetch()['total'];

// Total keterlambatan bulan ini
$stmt = $pdo->prepare("SELECT COUNT(*) as total FROM absensi WHERE karyawan_id = ? AND DATE_FORMAT(tanggal, '%Y-%m') = ? AND status = 'terlambat'");
$stmt->execute([$karyawan_id, $current_month]);
$total_terlambat_bulan_ini = $stmt->fetch()['total'];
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
        /* Mobile First Approach */
        .profile-card {
            background: white;
            border-radius: 12px;
            padding: 1.2rem;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
            margin-bottom: 1rem;
            border: 1px solid #e9ecef;
        }
        
        .profile-header {
            text-align: center;
            margin-bottom: 1.5rem;
            padding-bottom: 1rem;
            border-bottom: 1px solid #f1f1f1;
        }
        
        .profile-avatar {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 1rem;
            color: white;
            font-size: 2rem;
        }
        
        .stats-card {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 10px;
            padding: 1rem;
            text-align: center;
            margin-bottom: 0.8rem;
        }
        
        .stats-card .card-value {
            font-size: 1.5rem;
            font-weight: bold;
            margin-bottom: 0.3rem;
        }
        
        .stats-card .card-label {
            font-size: 0.8rem;
            opacity: 0.9;
        }
        
        .qr-code-container {
            text-align: center;
            padding: 1rem;
            background: #f8f9fa;
            border-radius: 8px;
            margin-bottom: 1rem;
        }
        
        .qr-code-image {
            max-width: 150px;
            border: 1px solid #dee2e6;
            border-radius: 6px;
            padding: 8px;
            background: white;
        }
        
        .form-section {
            margin-bottom: 1.5rem;
            padding-bottom: 1rem;
            border-bottom: 1px solid #f1f1f1;
        }
        
        .form-section:last-child {
            border-bottom: none;
            margin-bottom: 0;
            padding-bottom: 0;
        }
        
        .section-title {
            color: #495057;
            margin-bottom: 1rem;
            padding-bottom: 0.5rem;
            border-bottom: 2px solid #007bff;
            display: inline-block;
            font-size: 0.95rem;
        }
        
        .btn-generate-qr {
            background: linear-gradient(135deg, #17a2b8 0%, #138496 100%);
            border: none;
            color: white;
            font-size: 0.9rem;
        }
        
        .btn-generate-qr:hover {
            background: linear-gradient(135deg, #138496 0%, #117a8b 100%);
            color: white;
        }
        
        .info-item {
            padding: 0.6rem 0;
            border-bottom: 1px solid #f8f9fa;
            font-size: 0.9rem;
        }
        
        .info-item:last-child {
            border-bottom: none;
        }
        
        .info-label {
            font-weight: 600;
            color: #495057;
            min-width: 100px;
            font-size: 0.85rem;
        }
        
        .karyawan-badge {
            background: #17a2b8;
            color: white;
            padding: 2px 6px;
            border-radius: 10px;
            font-size: 0.7rem;
            margin-left: 5px;
        }
        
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
        
        /* Responsive adjustments */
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
        
        /* Card styles */
        .card {
            border-radius: 10px;
            border: 1px solid #e9ecef;
            overflow: hidden;
            margin-bottom: 1rem;
        }
        
        .card-header {
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
            border-bottom: 1px solid #dee2e6;
            padding: 0.8rem 1rem;
        }
        
        .card-body {
            padding: 1rem;
        }
        
        /* Better touch targets */
        button, 
        input[type="submit"],
        .nav-link,
        .form-control,
        .form-select {
            min-height: 44px;
        }
        
        /* Alert styles */
        .alert {
            border-radius: 8px;
            font-size: 0.9rem;
            padding: 0.8rem 1rem;
        }
        
        /* Form styling */
        .form-label {
            font-size: 0.9rem;
            font-weight: 500;
            margin-bottom: 0.3rem;
        }
        
        .form-control, .form-select, textarea {
            border-radius: 6px;
            border: 1px solid #ced4da;
            padding: 0.6rem 0.75rem;
        }
        
        /* Loading spinner */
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
        .nav-link:active {
            transform: scale(0.98);
            transition: transform 0.1s;
        }
        
        /* Tab navigation for mobile */
        .profile-tabs {
            display: none;
            border-bottom: 1px solid #dee2e6;
            margin-bottom: 1rem;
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
                <button class="btn btn-link text-white ms-auto d-md-none" id="closeSidebarBtn">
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
                    <a class="nav-link sidebar-link" href="pengajuan.php">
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
                    <a class="nav-link active" href="profil.php">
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
        <!-- Header Desktop -->
        <div class="d-flex justify-content-between align-items-center mb-4 d-md-flex d-none">
            <div>
                <h4 class="fw-bold text-dark mb-1"><?php echo $title; ?></h4>
                <p class="text-muted mb-0">Kelola informasi profil dan akun Anda 
                    <span class="karyawan-badge"><i class="fas fa-user me-1"></i>Karyawan</span>
                </p>
            </div>
            <div class="text-end">
                <small class="text-muted d-block">Terakhir login:</small>
                <small class="fw-semibold"><?php echo date('d/m/Y H:i'); ?></small>
            </div>
        </div>

        <!-- Mobile Tabs -->
        <div class="profile-tabs d-md-none">
            <button class="profile-tab active" data-target="profile-info">
                <i class="fas fa-user me-1"></i>Profil
            </button>
            <button class="profile-tab" data-target="edit-profile">
                <i class="fas fa-edit me-1"></i>Edit
            </button>
            <button class="profile-tab" data-target="change-password">
                <i class="fas fa-lock me-1"></i>Password
            </button>
            <button class="profile-tab" data-target="statistics">
                <i class="fas fa-chart-bar me-1"></i>Statistik
            </button>
        </div>

        <div class="row">
            <!-- Kolom Kiri: Informasi Profil dan Statistik -->
            <div class="col-md-4">
                <!-- Profile Info (Tab Content) -->
                <div class="profile-content active" id="profile-info">
                    <!-- Profil Card -->
                    <div class="profile-card">
                        <div class="profile-header">
                            <div class="profile-avatar">
                                <i class="fas fa-user-tie"></i>
                            </div>
                            <h4 class="fw-bold mb-1"><?php echo htmlspecialchars($karyawan['nama_lengkap']); ?></h4>
                            <p class="text-muted mb-2"><?php echo htmlspecialchars($karyawan['jabatan'] ?? '-'); ?></p>
                            <span class="badge bg-info"><?php echo htmlspecialchars($karyawan['nama_departemen'] ?? '-'); ?></span>
                        </div>
                        
                        <!-- Informasi Pribadi -->
                        <h6 class="section-title">
                            <i class="fas fa-id-card me-2"></i>Informasi Pribadi
                        </h6>
                        <div class="mb-4">
                            <div class="info-item d-flex">
                                <span class="info-label">NIK:</span>
                                <span class="flex-fill"><?php echo htmlspecialchars($karyawan['nik']); ?></span>
                            </div>
                            <div class="info-item d-flex">
                                <span class="info-label">Email:</span>
                                <span class="flex-fill"><?php echo htmlspecialchars($karyawan['email'] ?? '-'); ?></span>
                            </div>
                            <div class="info-item d-flex">
                                <span class="info-label">Telepon:</span>
                                <span class="flex-fill"><?php echo htmlspecialchars($karyawan['telepon'] ?? '-'); ?></span>
                            </div>
                            <div class="info-item d-flex">
                                <span class="info-label">Alamat:</span>
                                <span class="flex-fill"><?php echo htmlspecialchars($karyawan['alamat'] ?? '-'); ?></span>
                            </div>
                            <div class="info-item d-flex">
                                <span class="info-label">Bergabung:</span>
                                <span class="flex-fill"><?php echo date('d/m/Y', strtotime($karyawan['created_at'])); ?></span>
                            </div>
                        </div>
                    </div>
                </div>

            <!-- Kolom Kanan: Form Edit Profil -->
            <div class="col-md-8">
                <!-- Edit Profile (Tab Content) -->
                <div class="profile-content" id="edit-profile">
                    <!-- Form Edit Profil -->
                    <div class="profile-card">
                        <h5 class="fw-bold mb-4">
                            <i class="fas fa-user-edit me-2"></i>Edit Profil
                        </h5>
                        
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
                        
                        <form method="POST" id="profileForm">
                            <div class="form-section">
                                <h6 class="text-primary mb-3">
                                    <i class="fas fa-info-circle me-2"></i>Informasi Pribadi
                                </h6>
                                
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">NIK</label>
                                        <input type="text" class="form-control" value="<?php echo htmlspecialchars($karyawan['nik']); ?>" readonly>
                                        <small class="text-muted small">NIK tidak dapat diubah</small>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Nama Lengkap <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control" name="nama_lengkap" value="<?php echo htmlspecialchars($karyawan['nama_lengkap']); ?>" required>
                                    </div>
                                </div>
                                
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Jabatan</label>
                                        <input type="text" class="form-control" value="<?php echo htmlspecialchars($karyawan['jabatan'] ?? '-'); ?>" readonly>
                                        <small class="text-muted small">Hubungi admin untuk perubahan</small>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Departemen</label>
                                        <input type="text" class="form-control" value="<?php echo htmlspecialchars($karyawan['nama_departemen'] ?? '-'); ?>" readonly>
                                        <small class="text-muted small">Hubungi admin untuk perubahan</small>
                                    </div>
                                </div>
                                
                                <div class="mb-3">
                                    <label class="form-label">Email</label>
                                    <input type="email" class="form-control" name="email" value="<?php echo htmlspecialchars($karyawan['email'] ?? ''); ?>" placeholder="Masukkan email aktif">
                                </div>
                                
                                <div class="mb-3">
                                    <label class="form-label">Nomor Telepon</label>
                                    <input type="text" class="form-control" name="telepon" value="<?php echo htmlspecialchars($karyawan['telepon'] ?? ''); ?>" placeholder="Contoh: 081234567890">
                                    <small class="text-muted small">Digunakan untuk notifikasi WhatsApp</small>
                                </div>
                                
                                <div class="mb-3">
                                    <label class="form-label">Alamat Lengkap</label>
                                    <textarea class="form-control" name="alamat" rows="3" placeholder="Masukkan alamat lengkap"><?php echo htmlspecialchars($karyawan['alamat'] ?? ''); ?></textarea>
                                </div>
                            </div>
                            
                            <div class="d-flex justify-content-between align-items-center">
                                <small class="text-muted small">Field dengan <span class="text-danger">*</span> wajib diisi</small>
                                <button type="submit" name="update_profil" class="btn btn-primary">
                                    <i class="fas fa-save me-2"></i>Simpan
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
                
                <!-- Change Password (Tab Content) -->
                <div class="profile-content" id="change-password">
                    <!-- Form Ubah Password -->
                    <div class="profile-card">
                        <h5 class="fw-bold mb-4">
                            <i class="fas fa-lock me-2"></i>Ubah Password
                        </h5>
                        
                        <?php if (isset($success_password)): ?>
                            <div class="alert alert-success alert-dismissible fade show">
                                <i class="fas fa-check-circle me-2"></i><?php echo $success_password; ?>
                                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                            </div>
                        <?php endif; ?>
                        
                        <?php if (isset($error_password)): ?>
                            <div class="alert alert-danger alert-dismissible fade show">
                                <i class="fas fa-exclamation-circle me-2"></i><?php echo $error_password; ?>
                                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                            </div>
                        <?php endif; ?>
                        
                        <form method="POST" id="passwordForm">
                            <div class="form-section">
                                <h6 class="text-primary mb-3">
                                    <i class="fas fa-key me-2"></i>Keamanan Akun
                                </h6>
                                
                                <div class="mb-3">
                                    <label class="form-label">Password Lama <span class="text-danger">*</span></label>
                                    <input type="password" class="form-control" name="password_lama" required>
                                </div>
                                
                                <div class="mb-3">
                                    <label class="form-label">Password Baru <span class="text-danger">*</span></label>
                                    <input type="password" class="form-control" name="password_baru" required minlength="6">
                                    <small class="text-muted small">Minimal 6 karakter</small>
                                </div>
                                
                                <div class="mb-3">
                                    <label class="form-label">Konfirmasi Password Baru <span class="text-danger">*</span></label>
                                    <input type="password" class="form-control" name="konfirmasi_password" required minlength="6">
                                </div>
                            </div>
                            
                            <div class="d-flex justify-content-end">
                                <button type="submit" name="update_password" class="btn btn-warning">
                                    <i class="fas fa-key me-2"></i>Ubah Password
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Mobile sidebar functionality
        document.addEventListener('DOMContentLoaded', function() {

            const mobileMenuBtn = document.getElementById('toggleSidebar'); // FIX
            const closeSidebarBtn = document.getElementById('closeSidebarBtn');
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
            
            // Close sidebar when clicking on a link (mobile) - include both .nav-link and .sidebar-link
            document.querySelectorAll('.sidebar-nav .nav-link, .sidebar-link').forEach(link => {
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
            
            // Konfirmasi sebelum generate QR Code baru
            const generateQrBtn = document.querySelector('button[name="update_profil"]');
            if (generateQrBtn) {
                generateQrBtn.addEventListener('click', function(e) {
                    const form = this.closest('form');
                    const generateNewQr = form.querySelector('input[name="generate_new_qr"]');
                    if (generateNewQr && generateNewQr.value == '1') {
                        if (!confirm('Generate QR Code baru? QR Code lama akan diganti dan tidak dapat digunakan lagi.')) {
                            e.preventDefault();
                        }
                    }
                });
            }
            const passwordForm = document.getElementById('passwordForm');
            if (passwordForm) {
                passwordForm.addEventListener('submit', function(e) {
                    const passwordBaru = this.querySelector('input[name="password_baru"]');
                    const konfirmasiPassword = this.querySelector('input[name="konfirmasi_password"]');
                    
                    if (passwordBaru && konfirmasiPassword) {
                        if (passwordBaru.value !== konfirmasiPassword.value) {
                            e.preventDefault();
                            alert('Password baru dan konfirmasi password tidak sama!');
                            konfirmasiPassword.focus();
                        }
                    }
                });
            }
            
            // Auto-hide alerts after 5 seconds
            setTimeout(() => {
                document.querySelectorAll('.alert').forEach(alert => {
                    const bsAlert = new bootstrap.Alert(alert);
                    bsAlert.close();
                });
            }, 5000);
            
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
            
            // Handle orientation change
            window.addEventListener('orientationchange', function() {
                setTimeout(() => {
                    window.scrollTo(0, 0);
                }, 100);
            });
            
            // Auto-focus on first input when switching to edit tab on mobile
            const editTab = document.querySelector('.profile-tab[data-target="edit-profile"]');
            if (editTab && window.innerWidth < 768) {
                editTab.addEventListener('click', function() {
                    setTimeout(() => {
                        const firstInput = document.querySelector('#edit-profile input');
                        if (firstInput) {
                            firstInput.focus();
                        }
                    }, 300);
                });
            }
            
            // Smooth scroll to top when switching tabs on mobile
            profileTabs.forEach(tab => {
                tab.addEventListener('click', function() {
                    if (window.innerWidth < 768) {
                        window.scrollTo({ top: 0, behavior: 'smooth' });
                    }
                });
            });
        });
    </script>
</body>
</html>