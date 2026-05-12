<?php
$title = "Pemotongan Gaji";
require_once '../includes/config.php';
require_once '../includes/functions.php';

checkLogin();

if ($_SESSION['role'] != 'admin') {
    header('Location: ../karyawan/dashboard.php');
    exit;
}

// Ambil data settings
$settings = getSettings();

// Proses update pemotongan gaji
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_potongan'])) {
    $potongan_terlambat = $_POST['potongan_terlambat'];
    
    // Validasi input
    if ($potongan_terlambat >= 0 && $potongan_terlambat <= 100) {
        $stmt = $pdo->prepare("UPDATE settings SET potongan_terlambat = ?");
        if ($stmt->execute([$potongan_terlambat])) {
            $success = "Pengaturan pemotongan gaji berhasil diperbarui!";
            $settings = getSettings();
        } else {
            $error = "Gagal memperbarui pengaturan pemotongan gaji!";
        }
    } else {
        $error = "Nilai potongan harus antara 0 - 100%!";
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
                        <span>Kasbon & Lembur</span>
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
                    <a class="nav-link active" data-bs-toggle="collapse" href="#settingsSubmenu">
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
                            <li class="nav-item"><a class="nav-link active" href="pemotongan-gaji.php">Pemotongan Gaji</a></li>
                            <li class="nav-item"><a class="nav-link" href="gaji-karyawan.php">Gaji Karyawan</a></li>
                            <li class="nav-item"><a class="nav-link" href="api-whatsapp.php">API WhatsApp</a></li>
                            <li class="nav-item"><a class="nav-link" href="ubah-password.php">Ubah Password Admin</a></li>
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
                <p class="text-muted mb-0">Atur persentase pemotongan gaji karena keterlambatan</p>
            </div>
        </div>

        <div class="row">
            <div class="col-md-6">
                <div class="card">
                    <div class="card-header">
                        <h5 class="card-title mb-0">Pengaturan Pemotongan</h5>
                    </div>
                    <div class="card-body">
                        <?php if (isset($success)): ?>
                            <div class="alert alert-success"><?php echo $success; ?></div>
                        <?php endif; ?>
                        <?php if (isset($error)): ?>
                            <div class="alert alert-danger"><?php echo $error; ?></div>
                        <?php endif; ?>
                        
                        <form method="POST">
                            <div class="mb-3">
                                <label for="potongan_terlambat" class="form-label">Persentase Potongan per Hari (%)</label>
                                <input type="number" class="form-control" id="potongan_terlambat" name="potongan_terlambat" 
                                       value="<?php echo $settings['potongan_terlambat'] ?? '0.5'; ?>" 
                                       min="0" max="100" step="0.1" required>
                                <div class="form-text">Persentase potongan gaji harian untuk setiap keterlambatan</div>
                            </div>
                            
                            <button type="submit" name="update_potongan" class="btn btn-primary">
                                <i class="fas fa-save me-2"></i>Simpan Pengaturan
                            </button>
                        </form>
                    </div>
                </div>
            </div>
            
            <div class="col-md-6">
                <div class="card">
                    <div class="card-header">
                        <h5 class="card-title mb-0">Informasi Pemotongan</h5>
                    </div>
                    <div class="card-body">
                        <div class="alert alert-info">
                            <h6><i class="fas fa-info-circle me-2"></i>Pengaturan Saat Ini</h6>
                            <div class="mt-2">
                                <p class="mb-0"><strong>Potongan per Hari:</strong> <?php echo $settings['potongan_terlambat'] ?? '0.5'; ?>%</p>
                            </div>
                        </div>
                        
                        <div class="alert alert-warning">
                            <h6><i class="fas fa-calculator me-2"></i>Contoh Perhitungan</h6>
                            <div class="mt-2">
                                <?php
                                $gaji_harian = $settings['gaji_per_hari'] ?? 100000;
                                $potongan = $settings['potongan_terlambat'] ?? 0.5;
                                $jumlah_potongan = ($gaji_harian * $potongan) / 100;
                                ?>
                                <p class="mb-1">Gaji harian: Rp <?php echo number_format($gaji_harian, 0, ',', '.'); ?></p>
                                <p class="mb-1">Potongan (<?php echo $potongan; ?>%): Rp <?php echo number_format($jumlah_potongan, 0, ',', '.'); ?></p>
                                <p class="mb-0">Gaji bersih: Rp <?php echo number_format($gaji_harian - $jumlah_potongan, 0, ',', '.'); ?></p>
                            </div>
                        </div>

                        <div class="alert alert-secondary">
                            <h6><i class="fas fa-exclamation-triangle me-2"></i>Ketentuan</h6>
                            <p class="mt-2 mb-0">Pemotongan berlaku untuk setiap hari keterlambatan. Pastikan persentase yang ditetapkan wajar dan sesuai dengan peraturan perusahaan.</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.addEventListener("DOMContentLoaded", function () {

            const toggleBtn = document.getElementById('toggleSidebar');
            const sidebar = document.getElementById('sidebar');
            const overlay = document.getElementById('sidebarOverlay');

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