<?php
$title = "Atur Jam Kerja & Shift";
require_once '../includes/config.php';
require_once '../includes/functions.php';

checkLogin();

if ($_SESSION['role'] != 'admin') {
    header('Location: ../karyawan/dashboard.php');
    exit;
}

// Ambil data settings
$settings = getSettings();
$shifts = getAllShifts();

// Proses update jam kerja standar
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_jam_kerja'])) {
    $jam_masuk = $_POST['jam_masuk'];
    $jam_keluar = $_POST['jam_keluar'];
    $jam_fleksibel_mulai = $_POST['jam_fleksibel_mulai'];
    $jam_fleksibel_selesai = $_POST['jam_fleksibel_selesai'];
    $durasi_kerja_fleksibel = $_POST['durasi_kerja_fleksibel'];
    
    $stmt = $pdo->prepare("UPDATE settings SET 
        jam_masuk = ?, 
        jam_keluar = ?, 
        jam_fleksibel_mulai = ?, 
        jam_fleksibel_selesai = ?, 
        durasi_kerja_fleksibel = ?");
    
    if ($stmt->execute([$jam_masuk, $jam_keluar, $jam_fleksibel_mulai, $jam_fleksibel_selesai, $durasi_kerja_fleksibel])) {
        $success = "Jam kerja berhasil diperbarui!";
        $settings = getSettings();
    } else {
        $error = "Gagal memperbarui jam kerja!";
    }
}

// Proses tambah shift baru
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['tambah_shift'])) {
    $nama_shift = $_POST['nama_shift'];
    $jam_masuk_shift = $_POST['jam_masuk_shift'];
    $jam_keluar_shift = $_POST['jam_keluar_shift'];
    $kode_warna = $_POST['kode_warna'];
    
    $stmt = $pdo->prepare("INSERT INTO shift (nama_shift, jam_masuk, jam_keluar, kode_warna) VALUES (?, ?, ?, ?)");
    if ($stmt->execute([$nama_shift, $jam_masuk_shift, $jam_keluar_shift, $kode_warna])) {
        $success_shift = "Shift berhasil ditambahkan!";
        $shifts = getAllShifts();
    } else {
        $error_shift = "Gagal menambahkan shift!";
    }
}

// Proses update shift
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_shift'])) {
    $shift_id = $_POST['shift_id'];
    $nama_shift = $_POST['nama_shift'];
    $jam_masuk_shift = $_POST['jam_masuk_shift'];
    $jam_keluar_shift = $_POST['jam_keluar_shift'];
    $kode_warna = $_POST['kode_warna'];
    $aktif = isset($_POST['aktif']) ? 1 : 0;
    
    $stmt = $pdo->prepare("UPDATE shift SET nama_shift = ?, jam_masuk = ?, jam_keluar = ?, kode_warna = ?, aktif = ? WHERE id = ?");
    if ($stmt->execute([$nama_shift, $jam_masuk_shift, $jam_keluar_shift, $kode_warna, $aktif, $shift_id])) {
        $success_shift = "Shift berhasil diperbarui!";
        $shifts = getAllShifts();
    } else {
        $error_shift = "Gagal memperbarui shift!";
    }
}

// Proses hapus shift
if (isset($_GET['hapus_shift'])) {
    $shift_id = $_GET['hapus_shift'];
    
    // Cek apakah shift sedang digunakan
    $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM karyawan WHERE shift_id = ?");
    $stmt->execute([$shift_id]);
    $result = $stmt->fetch();
    
    if ($result['total'] > 0) {
        $error_shift = "Tidak dapat menghapus shift karena sedang digunakan oleh karyawan!";
    } else {
        $stmt = $pdo->prepare("DELETE FROM shift WHERE id = ?");
        if ($stmt->execute([$shift_id])) {
            $success_shift = "Shift berhasil dihapus!";
            $shifts = getAllShifts();
        } else {
            $error_shift = "Gagal menghapus shift!";
        }
    }
}

// Ambil data shift untuk edit (jika ada)
$edit_shift = null;
if (isset($_GET['edit_shift'])) {
    $edit_shift = getShiftById($_GET['edit_shift']);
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
        .shift-badge {
            display: inline-block;
            padding: 3px 8px;
            border-radius: 4px;
            color: white;
            font-size: 12px;
            font-weight: bold;
        }
        .shift-color-preview {
            width: 20px;
            height: 20px;
            display: inline-block;
            border-radius: 3px;
            margin-right: 5px;
            vertical-align: middle;
        }
        .table-shift td, .table-shift th {
            vertical-align: middle;
        }
        .duration-box {
            background: #f8f9fa;
            border-radius: 8px;
            padding: 15px;
            margin-top: 10px;
        }
        .form-check-label {
            font-weight: 500;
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
                            <li class="nav-item"><a class="nav-link active" href="jam-kerja.php">Atur Jam Kerja</a></li>
                            <li class="nav-item"><a class="nav-link" href="pemotongan-gaji.php">Pemotongan Gaji</a></li>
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
                <p class="text-muted mb-0">Atur jam kerja, shift, dan jam fleksibel karyawan</p>
            </div>
        </div>

        <?php if (isset($success)): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <?php echo $success; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        
        <?php if (isset($error)): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <?php echo $error; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        
        <?php if (isset($success_shift)): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <?php echo $success_shift; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        
        <?php if (isset($error_shift)): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <?php echo $error_shift; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <div class="row">
            <!-- Jam Kerja Standar & Fleksibel -->
            <div class="col-md-6">
                <div class="card mb-4">
                    <div class="card-header">
                        <h5 class="card-title mb-0">
                            <i class="fas fa-clock me-2"></i>Jam Kerja Standar & Fleksibel
                        </h5>
                    </div>
                    <div class="card-body">
                        <form method="POST">
                            <div class="mb-3">
                                <label class="form-label fw-bold">Jam Kerja Standar (Default)</label>
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label for="jam_masuk" class="form-label">Jam Masuk</label>
                                        <input type="time" class="form-control" id="jam_masuk" name="jam_masuk" 
                                               value="<?php echo substr($settings['jam_masuk'] ?? '08:00:00', 0, 5); ?>" required>
                                        <div class="form-text">Untuk karyawan non-shift</div>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label for="jam_keluar" class="form-label">Jam Pulang</label>
                                        <input type="time" class="form-control" id="jam_keluar" name="jam_keluar" 
                                               value="<?php echo substr($settings['jam_keluar'] ?? '17:00:00', 0, 5); ?>" required>
                                        <div class="form-text">Untuk karyawan non-shift</div>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="mb-3">
                                <label class="form-label fw-bold">Jam Kerja Fleksibel</label>
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label for="jam_fleksibel_mulai" class="form-label">Mulai Fleksibel</label>
                                        <input type="time" class="form-control" id="jam_fleksibel_mulai" name="jam_fleksibel_mulai" 
                                               value="<?php echo substr($settings['jam_fleksibel_mulai'] ?? '07:00:00', 0, 5); ?>" required>
                                        <div class="form-text">Jam mulai fleksibel</div>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label for="jam_fleksibel_selesai" class="form-label">Selesai Fleksibel</label>
                                        <input type="time" class="form-control" id="jam_fleksibel_selesai" name="jam_fleksibel_selesai" 
                                               value="<?php echo substr($settings['jam_fleksibel_selesai'] ?? '22:00:00', 0, 5); ?>" required>
                                        <div class="form-text">Jam akhir fleksibel</div>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="mb-4">
                                <label for="durasi_kerja_fleksibel" class="form-label">Durasi Kerja Fleksibel (Jam)</label>
                                <input type="number" class="form-control" id="durasi_kerja_fleksibel" name="durasi_kerja_fleksibel" 
                                       value="<?php echo $settings['durasi_kerja_fleksibel'] ?? 8; ?>" min="1" max="12" step="0.5" required>
                                <div class="form-text">Durasi kerja per hari untuk fleksibel</div>
                            </div>
                            
                            <button type="submit" name="update_jam_kerja" class="btn btn-primary">
                                <i class="fas fa-save me-2"></i>Simpan Pengaturan Jam
                            </button>
                        </form>
                    </div>
                </div>
            </div>
            
            <!-- Informasi Jam Kerja -->
            <div class="col-md-6">
                <div class="card mb-4">
                    <div class="card-header">
                        <h5 class="card-title mb-0">
                            <i class="fas fa-info-circle me-2"></i>Informasi Jam Kerja
                        </h5>
                    </div>
                    <div class="card-body">
                        <div class="alert alert-info mb-3">
                            <h6><i class="fas fa-clock me-2"></i>Jam Kerja Saat Ini</h6>
                            <div class="mt-2">
                                <p class="mb-1"><strong>Standar:</strong> 
                                    <?php echo substr($settings['jam_masuk'] ?? '08:00:00', 0, 5); ?> - 
                                    <?php echo substr($settings['jam_keluar'] ?? '17:00:00', 0, 5); ?>
                                    <span class="badge bg-primary ms-2"><?php echo (strtotime($settings['jam_keluar'] ?? '17:00:00') - strtotime($settings['jam_masuk'] ?? '08:00:00')) / 3600; ?> jam</span>
                                </p>
                                <p class="mb-0"><strong>Fleksibel:</strong> 
                                    <?php echo substr($settings['jam_fleksibel_mulai'] ?? '07:00:00', 0, 5); ?> - 
                                    <?php echo substr($settings['jam_fleksibel_selesai'] ?? '22:00:00', 0, 5); ?>
                                    <span class="badge bg-success ms-2"><?php echo $settings['durasi_kerja_fleksibel'] ?? 8; ?> jam/hari</span>
                                </p>
                            </div>
                        </div>
                        
                        <div class="alert alert-warning mb-3">
                            <h6><i class="fas fa-exclamation-triangle me-2"></i>Ketentuan Keterlambatan</h6>
                            <p class="mt-2 mb-0">Karyawan shift yang absen setelah 1 jam masuk shift akan dicatat sebagai terlambat. Karyawan fleksibel tidak ada keterlambatan.</p>
                        </div>

                        <div class="alert alert-secondary">
                            <h6><i class="fas fa-users me-2"></i>Statistik Karyawan per Jenis</h6>
                            <?php
                            $stmt = $pdo->query("SELECT 
                                COUNT(CASE WHEN jenis_jam_kerja = 'shift' THEN 1 END) as shift,
                                COUNT(CASE WHEN jenis_jam_kerja = 'fleksibel' THEN 1 END) as fleksibel,
                                COUNT(CASE WHEN jenis_jam_kerja IS NULL THEN 1 END) as belum_ditentukan
                                FROM karyawan");
                            $stats = $stmt->fetch();
                            ?>
                            <div class="mt-2">
                                <p class="mb-1"><strong>Shift:</strong> <span class="badge bg-primary"><?php echo $stats['shift']; ?> karyawan</span></p>
                                <p class="mb-1"><strong>Fleksibel:</strong> <span class="badge bg-success"><?php echo $stats['fleksibel']; ?> karyawan</span></p>
                                <p class="mb-0"><strong>Belum ditentukan:</strong> <span class="badge bg-secondary"><?php echo $stats['belum_ditentukan']; ?> karyawan</span></p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Manajemen Shift -->
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="card-title mb-0">
                    <i class="fas fa-calendar-alt me-2"></i>Manajemen Shift
                </h5>
                <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#tambahShiftModal">
                    <i class="fas fa-plus me-1"></i>Tambah Shift
                </button>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover table-shift">
                        <thead>
                            <tr>
                                <th width="50">Warna</th>
                                <th>Nama Shift</th>
                                <th>Jam Masuk</th>
                                <th>Jam Pulang</th>
                                <th>Durasi</th>
                                <th>Status</th>
                                <th width="120">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($shifts)): ?>
                                <tr>
                                    <td colspan="7" class="text-center text-muted py-4">
                                        <i class="fas fa-calendar-times fa-2x mb-2"></i>
                                        <p class="mb-0">Belum ada shift yang dibuat</p>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($shifts as $shift): ?>
                                    <?php
                                    $durasi = (strtotime($shift['jam_keluar']) - strtotime($shift['jam_masuk'])) / 3600;
                                    if ($durasi < 0) $durasi += 24; // Untuk shift malam
                                    ?>
                                    <tr>
                                        <td>
                                            <span class="shift-color-preview" style="background-color: <?php echo $shift['kode_warna']; ?>"></span>
                                        </td>
                                        <td>
                                            <strong><?php echo htmlspecialchars($shift['nama_shift']); ?></strong>
                                        </td>
                                        <td><?php echo substr($shift['jam_masuk'], 0, 5); ?></td>
                                        <td><?php echo substr($shift['jam_keluar'], 0, 5); ?></td>
                                        <td>
                                            <span class="badge bg-info"><?php echo $durasi; ?> jam</span>
                                        </td>
                                        <td>
                                            <?php if ($shift['aktif']): ?>
                                                <span class="badge bg-success">Aktif</span>
                                            <?php else: ?>
                                                <span class="badge bg-secondary">Nonaktif</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div class="btn-group btn-group-sm">
                                                <a href="?edit_shift=<?php echo $shift['id']; ?>" class="btn btn-warning">
                                                    <i class="fas fa-edit"></i>
                                                </a>
                                                <a href="?hapus_shift=<?php echo $shift['id']; ?>" 
                                                   class="btn btn-danger delete-shift" 
                                                   data-shift-id="<?php echo $shift['id']; ?>"
                                                   data-shift-name="<?php echo htmlspecialchars($shift['nama_shift']); ?>">
                                                    <i class="fas fa-trash"></i>
                                                </a>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                
                <!-- Form Edit Shift (jika ada) -->
                <?php if ($edit_shift): ?>
                    <div class="card mt-4 border-primary">
                        <div class="card-header bg-primary text-white">
                            <h6 class="mb-0"><i class="fas fa-edit me-2"></i>Edit Shift: <?php echo htmlspecialchars($edit_shift['nama_shift']); ?></h6>
                        </div>
                        <div class="card-body">
                            <form method="POST">
                                <input type="hidden" name="shift_id" value="<?php echo $edit_shift['id']; ?>">
                                <div class="row">
                                    <div class="col-md-4 mb-3">
                                        <label for="nama_shift" class="form-label">Nama Shift</label>
                                        <input type="text" class="form-control" id="nama_shift" name="nama_shift" 
                                               value="<?php echo htmlspecialchars($edit_shift['nama_shift']); ?>" required>
                                    </div>
                                    <div class="col-md-3 mb-3">
                                        <label for="jam_masuk_shift" class="form-label">Jam Masuk</label>
                                        <input type="time" class="form-control" id="jam_masuk_shift" name="jam_masuk_shift" 
                                               value="<?php echo substr($edit_shift['jam_masuk'], 0, 5); ?>" required>
                                    </div>
                                    <div class="col-md-3 mb-3">
                                        <label for="jam_keluar_shift" class="form-label">Jam Pulang</label>
                                        <input type="time" class="form-control" id="jam_keluar_shift" name="jam_keluar_shift" 
                                               value="<?php echo substr($edit_shift['jam_keluar'], 0, 5); ?>" required>
                                    </div>
                                    <div class="col-md-2 mb-3">
                                        <label for="kode_warna" class="form-label">Warna</label>
                                        <input type="color" class="form-control form-control-color" id="kode_warna" name="kode_warna" 
                                               value="<?php echo $edit_shift['kode_warna']; ?>" title="Pilih warna shift">
                                    </div>
                                </div>
                                <div class="mb-3">
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" id="aktif" name="aktif" 
                                               <?php echo $edit_shift['aktif'] ? 'checked' : ''; ?>>
                                        <label class="form-check-label" for="aktif">Aktif</label>
                                    </div>
                                </div>
                                <div class="d-flex gap-2">
                                    <button type="submit" name="update_shift" class="btn btn-primary">
                                        <i class="fas fa-save me-2"></i>Update Shift
                                    </button>
                                    <a href="jam-kerja.php" class="btn btn-secondary">
                                        <i class="fas fa-times me-2"></i>Batal
                                    </a>
                                </div>
                            </form>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Modal Tambah Shift -->
    <div class="modal fade" id="tambahShiftModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-plus me-2"></i>Tambah Shift Baru</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label for="nama_shift" class="form-label">Nama Shift</label>
                            <input type="text" class="form-control" id="nama_shift" name="nama_shift" 
                                   placeholder="Contoh: Shift Pagi, Shift Malam" required>
                        </div>
                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label for="jam_masuk_shift" class="form-label">Jam Masuk</label>
                                <input type="time" class="form-control" id="jam_masuk_shift" name="jam_masuk_shift" 
                                       value="08:00" required>
                            </div>
                            <div class="col-md-6">
                                <label for="jam_keluar_shift" class="form-label">Jam Pulang</label>
                                <input type="time" class="form-control" id="jam_keluar_shift" name="jam_keluar_shift" 
                                       value="17:00" required>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label for="kode_warna" class="form-label">Warna Shift</label>
                            <input type="color" class="form-control form-control-color" id="kode_warna" name="kode_warna" 
                                   value="#007bff" title="Pilih warna untuk shift">
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" name="tambah_shift" class="btn btn-primary">
                            <i class="fas fa-save me-2"></i>Simpan Shift
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Hitung durasi otomatis saat input jam berubah
        function hitungDurasi(jamMasukId, jamKeluarId, outputId) {
            const jamMasuk = document.getElementById(jamMasukId).value;
            const jamKeluar = document.getElementById(jamKeluarId).value;
            
            if (jamMasuk && jamKeluar) {
                const masuk = new Date('2000-01-01T' + jamMasup);
                const keluar = new Date('2000-01-01T' + jamKeluar);
                
                let durasi = (keluar - masuk) / (1000 * 60 * 60);
                if (durasi < 0) durasi += 24; // Untuk shift malam
                
                document.getElementById(outputId).textContent = durasi.toFixed(1) + ' jam';
            }
        }
        
        // Event listener untuk form shift
        document.addEventListener('DOMContentLoaded', function() {
            // Auto-calculate duration for shift forms
            const jamInputs = document.querySelectorAll('input[type="time"][name^="jam_masuk_shift"], input[type="time"][name^="jam_keluar_shift"]');
            jamInputs.forEach(input => {
                input.addEventListener('change', function() {
                    const form = this.closest('form');
                    const jamMasuk = form.querySelector('input[name$="jam_masuk_shift"]');
                    const jamKeluar = form.querySelector('input[name$="jam_keluar_shift"]');
                    
                    if (jamMasuk && jamKeluar && jamMasuk.value && jamKeluar.value) {
                        const masuk = new Date('2000-01-01T' + jamMasuk.value);
                        const keluar = new Date('2000-01-01T' + jamKeluar.value);
                        
                        let durasi = (keluar - masuk) / (1000 * 60 * 60);
                        if (durasi < 0) durasi += 24;
                        
                        // Tampilkan alert info
                        if (durasi > 12) {
                            alert('⚠️ Durasi kerja melebihi 12 jam. Pastikan ini adalah shift malam.');
                        }
                    }
                });
            });
        });
        
        // Fungsi untuk preview warna shift
        function previewWarna(colorInputId, previewId) {
            const colorInput = document.getElementById(colorInputId);
            const preview = document.getElementById(previewId);
            if (colorInput && preview) {
                colorInput.addEventListener('input', function() {
                    preview.style.backgroundColor = this.value;
                });
            }
        }
    </script>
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
            
            // Delete shift handlers (iOS compatible)
            document.querySelectorAll('.delete-shift').forEach(btn => {
                btn.addEventListener('click', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    const shiftId = this.getAttribute('data-shift-id');
                    const shiftName = this.getAttribute('data-shift-name');
                    if (confirm('Hapus shift ' + shiftName + '?')) {
                        window.location.href = '?hapus_shift=' + shiftId;
                    }
                });
            });

        });
    </script>
</body>
</html>