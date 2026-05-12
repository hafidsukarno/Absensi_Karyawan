<?php
$title = "Manajemen Departemen";
require_once '../includes/config.php';
require_once '../includes/functions.php';

checkLogin();

if ($_SESSION['role'] != 'admin') {
    header('Location: ../karyawan/dashboard.php');
    exit;
}

/* TAMBAH */
if ($_POST && isset($_POST['tambah'])) {
    // Validasi field wajib diisi
    if (empty($_POST['nama_departemen']) || empty($_POST['latitude']) || empty($_POST['longitude']) || empty($_POST['radius'])) {
        $error = "Semua field harus diisi!";
    } else {
        $stmt = $pdo->prepare("INSERT INTO departemen (nama_departemen, latitude, longitude, radius, lokasi_aktif) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([
            $_POST['nama_departemen'],
            $_POST['latitude'],
            $_POST['longitude'],
            $_POST['radius'],
            isset($_POST['lokasi_aktif']) ? 1 : 0
        ]);
        $success = "Departemen berhasil ditambahkan!";
    }
}

/* HAPUS */
if (isset($_GET['hapus'])) {
    try {
        $stmt = $pdo->prepare("DELETE FROM departemen WHERE id=?");
        $stmt->execute([$_GET['hapus']]);
        $success = "Departemen berhasil dihapus!";
    } catch (PDOException $e) {
        $error = "Departemen masih dipakai karyawan!";
    }
}
/* EDIT */
/* EDIT */
/* EDIT */
if ($_POST && isset($_POST['edit'])) {
    // Validasi field wajib diisi
    if (empty($_POST['nama_departemen']) || empty($_POST['latitude']) || empty($_POST['longitude']) || empty($_POST['radius'])) {
        $error = "Semua field harus diisi!";
    } else {
        $stmt = $pdo->prepare("UPDATE departemen SET nama_departemen=?, latitude=?, longitude=?, radius=?, lokasi_aktif=? WHERE id=?");
        $stmt->execute([
            $_POST['nama_departemen'],
            $_POST['latitude'],
            $_POST['longitude'],
            $_POST['radius'],
            isset($_POST['lokasi_aktif']) ? 1 : 0,
            $_POST['id']
        ]);

        header("Location: departemen.php?success=update");
        exit;
    }
}


/* AMBIL DATA EDIT */
$editData = null;
if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare("SELECT * FROM departemen WHERE id=?");
    $stmt->execute([$_GET['edit']]);
    $editData = $stmt->fetch();
}



$departemen = $pdo->query("SELECT * FROM departemen ORDER BY nama_departemen")->fetchAll();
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
        .sidebar-brand img {
            max-width: 45px;
            height: auto;
            margin-right: 10px;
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
                            <li class="nav-item"><a class="nav-link active" href="departemen.php">Departemen</a></li>
                            <li class="nav-item"><a class="nav-link" href="validasi-gps.php">Validasi GPS</a></li>
                            <li class="nav-item"><a class="nav-link" href="jam-kerja.php">Atur Jam Kerja</a></li>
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

<div class="main-content">

    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-bold text-dark mb-1"><?php echo $title; ?></h4>
            <p class="text-muted mb-0">Kelola daftar departemen perusahaan</p>
        </div>
    </div>

    <?php if (isset($success)): ?>
        <div class="alert alert-success"><?php echo $success; ?></div>
    <?php endif; ?>

    <?php if (isset($error)): ?>
        <div class="alert alert-danger"><?php echo $error; ?></div>
    <?php endif; ?>

    <div class="row">
        <div class="col-md-12">
            <div class="card fade-in">

                <div class="card-header">
                    <h5 class="card-title mb-0">Data Departemen Perusahaan</h5>
                </div>

                <div class="card-body">

                    <!-- FORM TAMBAH / EDIT -->
                    <form method="POST" class="row g-2 mb-4">

                        <?php if ($editData): ?>
                            <input type="hidden" name="id" value="<?php echo $editData['id']; ?>">
                        <?php endif; ?>

                        <h6 class="col-12 fw-bold mt-3">Data Departemen</h6>
                        
                        <div class="col-md-12">
                            <label class="form-label">Nama Departemen <span class="text-danger">*</span></label>
                            <input type="text"
                                   name="nama_departemen"
                                   class="form-control"
                                   placeholder="Nama Departemen"
                                   required
                                   value="<?php echo $editData['nama_departemen'] ?? ''; ?>">
                        </div>

                        <h6 class="col-12 fw-bold mt-4">Pengaturan Lokasi Absensi</h6>

                        <div class="col-md-6">
                            <label class="form-label">Latitude <span class="text-danger">*</span></label>
                            <input type="text"
                                   name="latitude"
                                   id="latitude"
                                   class="form-control"
                                   placeholder="-6.123456"
                                   required
                                   value="<?php echo $editData['latitude'] ?? ''; ?>">
                            <small class="text-muted">Contoh: -6.123456 (wajib diisi)</small>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Longitude <span class="text-danger">*</span></label>
                            <input type="text"
                                   name="longitude"
                                   id="longitude"
                                   class="form-control"
                                   placeholder="106.787654"
                                   required
                                   value="<?php echo $editData['longitude'] ?? ''; ?>">
                            <small class="text-muted">Contoh: 106.787654 (wajib diisi)</small>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Radius (meter) <span class="text-danger">*</span></label>
                            <input type="number"
                                   name="radius"
                                   class="form-control"
                                   placeholder="50"
                                   min="1"
                                   required
                                   value="<?php echo $editData['radius'] ?? ''; ?>">
                            <small class="text-muted">Minimal 1 meter (wajib diisi)</small>
                        </div>

                        <div class="col-md-6 d-flex align-items-end">
                            <button type="button" id="btnAmbilLokasi" class="btn btn-info w-100">
                                <i class="fas fa-map-marker-alt"></i> Ambil Lokasi GPS
                            </button>
                        </div>

                        <div class="col-md-12">
                            <div class="form-check form-switch">
                                <input class="form-check-input" 
                                       type="checkbox" 
                                       name="lokasi_aktif" 
                                       id="lokasi_aktif"
                                       value="1"
                                       <?php echo ($editData['lokasi_aktif'] ?? 0) == 1 ? 'checked' : ''; ?>>
                                <label class="form-check-label" for="lokasi_aktif">
                                    Aktifkan Validasi Lokasi Absensi
                                </label>
                            </div>
                        </div>

                        <div class="col-md-12 d-flex gap-2 mt-3">
                            <?php if ($editData): ?>
                                <button type="submit" name="edit" class="btn btn-warning text-white flex-grow-1">
                                    <i class="fas fa-save"></i> Update
                                </button>
                                <a href="departemen.php" class="btn btn-secondary flex-grow-1">
                                    <i class="fas fa-times"></i> Batal
                                </a>
                            <?php else: ?>
                                <button type="submit" name="tambah" class="btn btn-primary w-100">
                                    <i class="fas fa-plus"></i> Tambah Departemen
                                </button>
                            <?php endif; ?>
                        </div>

                    </form>

                    <!-- TABEL -->
                    <div class="table-responsive">
                        <table class="table table-striped table-hover align-middle table-sm">
                            <thead class="table-light">
                                <tr>
                                    <th width="40" class="text-center">No</th>
                                    <th>Nama Departemen</th>
                                    <th>Latitude</th>
                                    <th>Longitude</th>
                                    <th width="80" class="text-center">Radius (m)</th>
                                    <th width="80" class="text-center">Lokasi Aktif</th>
                                    <th width="100" class="text-center">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($departemen as $i => $d): ?>
                                    <tr>
                                        <td class="text-center"><?php echo $i + 1; ?></td>

                                        <td><strong><?php echo htmlspecialchars($d['nama_departemen']); ?></strong></td>

                                        <td>
                                            <small><?php echo !empty($d['latitude']) ? htmlspecialchars($d['latitude']) : '<em class="text-muted">-</em>'; ?></small>
                                        </td>

                                        <td>
                                            <small><?php echo !empty($d['longitude']) ? htmlspecialchars($d['longitude']) : '<em class="text-muted">-</em>'; ?></small>
                                        </td>

                                        <td class="text-center">
                                            <small><?php echo !empty($d['radius']) ? htmlspecialchars($d['radius']) : '<em class="text-muted">-</em>'; ?></small>
                                        </td>

                                        <td class="text-center">
                                            <?php if ($d['lokasi_aktif']): ?>
                                                <span class="badge bg-success">
                                                    <i class="fas fa-check-circle"></i> Aktif
                                                </span>
                                            <?php else: ?>
                                                <span class="badge bg-secondary">
                                                    <i class="fas fa-times-circle"></i> Nonaktif
                                                </span>
                                            <?php endif; ?>
                                        </td>

                                        <td class="text-center">
                                            <div class="d-flex justify-content-center gap-1">

                                                <!-- EDIT -->
                                                <a href="?edit=<?php echo $d['id']; ?>"
                                                   class="btn btn-warning btn-sm text-white"
                                                   title="Edit">
                                                    <i class="fas fa-edit"></i>
                                                </a>

                                                <!-- HAPUS -->
                                                <a href="?hapus=<?php echo $d['id']; ?>"
                                                   class="btn btn-danger btn-sm delete-departemen"
                                                   data-departemen-id="<?php echo $d['id']; ?>"
                                                   title="Hapus">
                                                    <i class="fas fa-trash"></i>
                                                </a>

                                            </div>
                                        </td>

                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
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

    // Delete departemen handlers (iOS compatible)
    document.querySelectorAll('.delete-departemen').forEach(btn => {
        btn.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            const departemenId = this.getAttribute('data-departemen-id');
            if (confirm('Hapus departemen ini?')) {
                window.location.href = '?hapus=' + departemenId;
            }
        });
    });
    // Tombol Ambil Lokasi GPS
    const btnAmbilLokasi = document.getElementById('btnAmbilLokasi');
    if (btnAmbilLokasi) {
        btnAmbilLokasi.addEventListener('click', function () {
            if (!navigator.geolocation) {
                alert('Geolocation tidak didukung oleh browser Anda');
                return;
            }

            btnAmbilLokasi.disabled = true;
            btnAmbilLokasi.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Mengambil Lokasi...';

            navigator.geolocation.getCurrentPosition(
                function (position) {
                    const lat = position.coords.latitude;
                    const lng = position.coords.longitude;
                    
                    document.getElementById('latitude').value = lat.toFixed(6);
                    document.getElementById('longitude').value = lng.toFixed(6);
                    
                    btnAmbilLokasi.disabled = false;
                    btnAmbilLokasi.innerHTML = '<i class="fas fa-map-marker-alt"></i> Ambil Lokasi GPS';
                    
                    alert('Lokasi berhasil diambil!\nLat: ' + lat.toFixed(6) + '\nLng: ' + lng.toFixed(6));
                },
                function (error) {
                    btnAmbilLokasi.disabled = false;
                    btnAmbilLokasi.innerHTML = '<i class="fas fa-map-marker-alt"></i> Ambil Lokasi GPS';
                    
                    let errorMsg = 'Gagal mengambil lokasi';
                    if (error.code === error.PERMISSION_DENIED) {
                        errorMsg = 'Izin akses GPS ditolak. Periksa pengaturan browser Anda.';
                    } else if (error.code === error.POSITION_UNAVAILABLE) {
                        errorMsg = 'Informasi lokasi tidak tersedia';
                    } else if (error.code === error.TIMEOUT) {
                        errorMsg = 'Timeout saat mengambil lokasi';
                    }
                    alert(errorMsg);
                },
                {
                    enableHighAccuracy: true,
                    timeout: 10000,
                    maximumAge: 0
                }
            );
        });
    }
});
</script>

</body>
</html>
