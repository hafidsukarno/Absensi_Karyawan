<?php
$title = "Gaji Karyawan";
require_once '../includes/config.php';
require_once '../includes/functions.php';

checkLogin();

if ($_SESSION['role'] != 'admin') {
    header('Location: ../karyawan/dashboard.php');
    exit;
}

// Ambil data settings
$settings = getSettings();

// Proses update gaji karyawan
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['update_gaji_umum'])) {
        $gaji_per_hari = $_POST['gaji_per_hari'];
        
        $stmt = $pdo->prepare("UPDATE settings SET gaji_per_hari = ?");
        if ($stmt->execute([$gaji_per_hari])) {
            $success = "Gaji standar berhasil diperbarui!";
            $settings = getSettings();
        } else {
            $error = "Gagal memperbarui gaji standar!";
        }
    }
    
    if (isset($_POST['update_gaji_individu'])) {

        $karyawan_id   = (int) $_POST['karyawan_id'];
        $gaji_individu = $_POST['gaji_individu'];

        // CEK KOSONG → JADI NULL
        $uang_makan_harian = ($_POST['uang_makan_harian'] === '' ? null : (int)$_POST['uang_makan_harian']);
        $uang_transport    = ($_POST['uang_transport'] === '' ? null : (int)$_POST['uang_transport']);
        $tunjangan_proyek  = ($_POST['tunjangan_proyek'] === '' ? null : (int)$_POST['tunjangan_proyek']);

        if ($gaji_individu === '' || $gaji_individu === null) {

            $stmt = $pdo->prepare("
                UPDATE karyawan 
                SET 
                    uang_makan_harian = COALESCE(?, uang_makan_harian),
                    uang_transport    = COALESCE(?, uang_transport),
                    tunjangan_proyek  = COALESCE(?, tunjangan_proyek)
                WHERE id = ?
            ");

            $stmt->execute([
                $uang_makan_harian,
                $uang_transport,
                $tunjangan_proyek,
                $karyawan_id
            ]);

        } else {

            $stmt = $pdo->prepare("
                UPDATE karyawan 
                SET 
                    gaji_per_hari     = ?,
                    uang_makan_harian = COALESCE(?, uang_makan_harian),
                    uang_transport    = COALESCE(?, uang_transport),
                    tunjangan_proyek  = COALESCE(?, tunjangan_proyek)
                WHERE id = ?
            ");

            $stmt->execute([
                (int)$gaji_individu,
                $uang_makan_harian,
                $uang_transport,
                $tunjangan_proyek,
                $karyawan_id
            ]);
        }

        $success = "Data gaji individu berhasil diperbarui!";
    }

    if (isset($_POST['update_gaji_bulanan'])) {
        $karyawan_id_bulanan = (int) $_POST['karyawan_id_bulanan'];
        $gaji_pokok = ($_POST['gaji_pokok'] === '' ? null : (int)$_POST['gaji_pokok']);
        $tunjangan_proyek_bulanan = ($_POST['tunjangan_proyek_bulanan'] === '' ? null : (int)$_POST['tunjangan_proyek_bulanan']);
        $uang_makan_harian_bulanan = ($_POST['uang_makan_harian_bulanan'] === '' ? null : (int)$_POST['uang_makan_harian_bulanan']);
        $uang_transport_bulanan = ($_POST['uang_transport_bulanan'] === '' ? null : (int)$_POST['uang_transport_bulanan']);
        $pulsa_hp_bulanan = ($_POST['pulsa_hp_bulanan'] === '' ? null : (int)$_POST['pulsa_hp_bulanan']);
        $lain_lain_bulanan = ($_POST['lain_lain_bulanan'] === '' ? null : (int)$_POST['lain_lain_bulanan']);

        $stmt = $pdo->prepare("
            UPDATE karyawan 
            SET 
                gaji_pokok = COALESCE(?, gaji_pokok),
                tunjangan_proyek_bulanan = COALESCE(?, tunjangan_proyek_bulanan),
                uang_makan_harian = COALESCE(?, uang_makan_harian),
                uang_transport = COALESCE(?, uang_transport),
                pulsa_hp_bulanan = COALESCE(?, pulsa_hp_bulanan),
                lain_lain_bulanan = COALESCE(?, lain_lain_bulanan)
            WHERE id = ?
        ");

        $stmt->execute([
            $gaji_pokok,
            $tunjangan_proyek_bulanan,
            $uang_makan_harian_bulanan,
            $uang_transport_bulanan,
            $pulsa_hp_bulanan,
            $lain_lain_bulanan,
            $karyawan_id_bulanan
        ]);

        $success = "Data gaji bulanan berhasil diperbarui!";
    }




}

// Ambil data karyawan
$stmt = $pdo->query("SELECT * FROM karyawan ORDER BY nama_lengkap");
$karyawan = $stmt->fetchAll();

// Pisahkan karyawan harian dan bulanan
$karyawan_harian = array_filter($karyawan, function($k) { return $k['tipe_gaji'] == 'harian'; });
$karyawan_bulanan = array_filter($karyawan, function($k) { return $k['tipe_gaji'] == 'bulanan'; });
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
                            <li class="nav-item"><a class="nav-link" href="jam-kerja.php">Atur Jam Kerja</a></li>
                            <li class="nav-item"><a class="nav-link" href="pemotongan-gaji.php">Pemotongan Gaji</a></li>
                            <li class="nav-item"><a class="nav-link active" href="gaji-karyawan.php">Gaji Karyawan</a></li>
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
                <p class="text-muted mb-0">Kelola gaji karyawan (harian dan bulanan)</p>
            </div>
        </div>

        <div class="row">
            <div class="col-md-6">
                <div class="card">
                    <div class="card-header">
                        <h5 class="card-title mb-0">Gaji Standar Harian</h5>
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
                                <label for="gaji_per_hari" class="form-label">Gaji Harian Standar (Rp)</label>
                                <input type="number" class="form-control" id="gaji_per_hari" name="gaji_per_hari" 
                                       value="<?php echo $settings['gaji_per_hari'] ?? '100000'; ?>" 
                                       min="0" step="1000" required>
                                <div class="form-text">Gaji harian standar untuk karyawan harian (kecuali ada pengaturan individu)</div>
                            </div>
                            
                            <button type="submit" name="update_gaji_umum" class="btn btn-primary">
                                <i class="fas fa-save me-2"></i>Simpan Gaji Standar
                            </button>
                        </form>
                    </div>
                </div>

                <div class="card mt-4">
                    <div class="card-header">
                        <h5 class="card-title mb-0">Gaji Individu Harian</h5>
                    </div>
                    <div class="card-body">
                        <form method="POST">
                            <div class="mb-3">
                                <label for="karyawan_id" class="form-label">Pilih Karyawan</label>
                                <select class="form-control" id="karyawan_id" name="karyawan_id" required>
                                    <option value="">-- Pilih Karyawan --</option>
                                    <?php foreach ($karyawan_harian as $k): ?>
                                        <option value="<?php echo $k['id']; ?>">
                                            <?php echo htmlspecialchars($k['nama_lengkap'] . ' - ' . $k['nik']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            
                            <div class="mb-3">
                                <label for="gaji_individu" class="form-label">Gaji Harian Individu (Rp)</label>
                                <input type="number" class="form-control" id="gaji_individu" name="gaji_individu" 
                                       min="0" step="1000">
                                <div class="form-text">Gaji khusus untuk karyawan terpilih (akan mengabaikan gaji standar)</div>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Uang Makan Harian (Rp)</label>
                                <input type="number" class="form-control" name="uang_makan_harian" 
                                    min="0" step="1000">
                                <div class="form-text">Isi 0 jika tidak ada</div>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Uang Transport / Hari (Rp)</label>
                                <input type="number" class="form-control" name="uang_transport" 
                                    min="0" step="1000">
                                    <div class="form-text">Isi 0 jika tidak ada</div>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Tunjangan Proyek / Hari (Rp)</label>
                                <input type="number" class="form-control" name="tunjangan_proyek" 
                                    min="0" step="1000">
                            </div>

                            
                            <button type="submit" name="update_gaji_individu" class="btn btn-primary">
                                <i class="fas fa-user-edit me-2"></i>Update Gaji Individu Harian
                            </button>
                        </form>
                    </div>
                </div>

                <div class="card mt-4">
                    <div class="card-header">
                        <h5 class="card-title mb-0">Gaji Individu Bulanan</h5>
                    </div>
                    <div class="card-body">
                        <form method="POST">
                            <div class="mb-3">
                                <label for="karyawan_id_bulanan" class="form-label">Pilih Karyawan Bulanan</label>
                                <select class="form-control" id="karyawan_id_bulanan" name="karyawan_id_bulanan" required>
                                    <option value="">-- Pilih Karyawan --</option>
                                    <?php foreach ($karyawan_bulanan as $k): ?>
                                        <option value="<?php echo $k['id']; ?>">
                                            <?php echo htmlspecialchars($k['nama_lengkap'] . ' - ' . $k['nik']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            
                            <div class="mb-3">
                                <label class="form-label">Gaji Pokok Bulanan (Rp)</label>
                                <input type="number" class="form-control" name="gaji_pokok" 
                                       min="0" step="1000">
                                <div class="form-text">Gaji pokok per bulan</div>
                            </div>
                            
                            <div class="mb-3">
                                <label class="form-label">Tunjangan Proyek Bulanan (Rp)</label>
                                <input type="number" class="form-control" name="tunjangan_proyek_bulanan" 
                                    min="0" step="1000">
                                <div class="form-text">Tunjangan proyek per bulan (tetap bulanan)</div>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Uang Makan Harian (Rp)</label>
                                <input type="number" class="form-control" name="uang_makan_harian_bulanan" 
                                    min="0" step="1000">
                                <div class="form-text">Dihitung per hari sesuai absensi</div>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Uang Transport / Hari (Rp)</label>
                                <input type="number" class="form-control" name="uang_transport_bulanan" 
                                    min="0" step="1000">
                                <div class="form-text">Dihitung per hari sesuai absensi</div>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Pulsa HP Bulanan (Rp)</label>
                                <input type="number" class="form-control" name="pulsa_hp_bulanan" 
                                    min="0" step="1000">
                                <div class="form-text">Tunjangan pulsa HP per bulan (tetap bulanan)</div>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Lain-lain Bulanan (Rp)</label>
                                <input type="number" class="form-control" name="lain_lain_bulanan" 
                                    min="0" step="1000">
                                <div class="form-text">Tunjangan lain-lain per bulan (tetap bulanan)</div>
                            </div>

                            <button type="submit" name="update_gaji_bulanan" class="btn btn-primary">
                                <i class="fas fa-save me-2"></i>Update Gaji Individu Bulanan
                            </button>
                        </form>
                    </div>
                </div>
            </div>
            
            <div class="col-md-6">
                <div class="card">
                    <div class="card-header">
                        <h5 class="card-title mb-0">Daftar Gaji Karyawan Harian</h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-striped">
                                <thead>
                                    <tr>
                                        <th>Nama</th>
                                        <th>NIK</th>
                                        <th>Gaji Harian</th>
                                        <th>Makan/Hari</th>
                                        <th>Transport/Hari</th>
                                        <th>Proyek/Hari</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($karyawan_harian as $k): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($k['nama_lengkap']); ?></td>
                                            <td><?php echo htmlspecialchars($k['nik']); ?></td>
                                            <td>Rp <?php echo number_format($k['gaji_per_hari'] ?? $settings['gaji_per_hari'] ?? 100000, 0, ',', '.'); ?></td>
                                            <td>Rp <?php echo number_format($k['uang_makan_harian'] ?? 0, 0, ',', '.'); ?></td>
                                            <td>Rp <?php echo number_format($k['uang_transport'] ?? 0, 0, ',', '.'); ?></td>
                                            <td>Rp <?php echo number_format($k['tunjangan_proyek'] ?? 0, 0, ',', '.'); ?></td>
                                            <td>
                                               <?php if (
                                                    !empty($k['gaji_per_hari']) ||
                                                    $k['uang_makan_harian'] > 0 ||
                                                    $k['uang_transport'] > 0 ||
                                                    $k['tunjangan_proyek'] > 0
                                                ): ?>
                                                    <span class="badge bg-warning">Khusus</span>
                                                <?php else: ?>
                                                    <span class="badge bg-info">Standar</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="card mt-4">
                    <div class="card-header">
                        <h5 class="card-title mb-0">Daftar Gaji Karyawan Bulanan</h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-striped">
                                <thead>
                                    <tr>
                                        <th>Nama</th>
                                        <th>NIK</th>
                                        <th>Gaji Pokok</th>
                                        <th>Tunjangan Proyek</th>
                                        <th>Makan/Hari</th>
                                        <th>Transport/Hari</th>
                                        <th>Pulsa HP</th>
                                        <th>Lain-lain</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($karyawan_bulanan as $k): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($k['nama_lengkap']); ?></td>
                                            <td><?php echo htmlspecialchars($k['nik']); ?></td>
                                            <td>Rp <?php echo number_format($k['gaji_pokok'] ?? 0, 0, ',', '.'); ?></td>
                                            <td>Rp <?php echo number_format($k['tunjangan_proyek_bulanan'] ?? 0, 0, ',', '.'); ?></td>
                                            <td>Rp <?php echo number_format($k['uang_makan_harian'] ?? 0, 0, ',', '.'); ?></td>
                                            <td>Rp <?php echo number_format($k['uang_transport'] ?? 0, 0, ',', '.'); ?></td>
                                            <td>Rp <?php echo number_format($k['pulsa_hp_bulanan'] ?? 0, 0, ',', '.'); ?></td>
                                            <td>Rp <?php echo number_format($k['lain_lain_bulanan'] ?? 0, 0, ',', '.'); ?></td>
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
</body>
</html>