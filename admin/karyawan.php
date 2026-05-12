<?php
$title = "Manajemen Karyawan";
require_once '../includes/config.php';
require_once '../includes/functions.php';

checkLogin();

if ($_SESSION['role'] != 'admin') {
    header('Location: ../karyawan/dashboard.php');
    exit;
}

// Fungsi untuk memastikan struktur tabel
function ensureTableStructure() {
    global $pdo;
    
    $columns = [
        'password' => 'VARCHAR(255) NOT NULL',
        'telepon' => 'VARCHAR(20)',
        'email' => 'VARCHAR(100)',
        'alamat' => 'TEXT',
        'jabatan' => 'VARCHAR(100)',
        'gaji_per_hari' => 'DECIMAL(10,2) DEFAULT 100000',
        'shift_id' => 'INT NULL',
        'jenis_jam_kerja' => "ENUM('shift', 'fleksibel') DEFAULT 'shift'",
        'jam_fleksibel_mulai' => 'TIME NULL',
        'jam_fleksibel_selesai' => 'TIME NULL',
        'durasi_kerja_fleksibel' => 'DECIMAL(4,2) DEFAULT 8.00'
    ];
    
    foreach ($columns as $column => $definition) {
        try {
            $stmt = $pdo->query("SELECT $column FROM karyawan LIMIT 1");
        } catch (PDOException $e) {
            $pdo->exec("ALTER TABLE karyawan ADD COLUMN $column $definition");
            error_log("Added column: $column");
        }
    }
    
    try {
        $stmt = $pdo->query("SELECT COUNT(*) as count FROM karyawan WHERE password IS NULL OR password = ''");
        $result = $stmt->fetch();
        if ($result['count'] > 0) {
            $default_password = password_hash('123456', PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("UPDATE karyawan SET password = ? WHERE password IS NULL OR password = ''");
            $stmt->execute([$default_password]);
        }
    } catch (PDOException $e) {
        // Ignore error
    }
    
    // Hapus kolom qr_code jika masih ada
    try {
        $pdo->exec("ALTER TABLE karyawan DROP COLUMN qr_code");
        error_log("Dropped column: qr_code");
    } catch (PDOException $e) {
        // Kolom tidak ada, ignore
    }
}

// Panggil fungsi untuk memastikan struktur
ensureTableStructure();
$departemens = $pdo->query("SELECT * FROM departemen ORDER BY nama_departemen")->fetchAll();
// Ambil semua shift untuk dropdown
$shifts = getAllShifts();

// Proses tambah karyawan
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['tambah_karyawan'])) {
    $nik = $_POST['nik'];
    $nama_lengkap = $_POST['nama_lengkap'];
    $jabatan = $_POST['jabatan'] ?? '';
    $departemen_id = $_POST['departemen_id'] ?? null;
    $tipe_gaji = $_POST['tipe_gaji'] ?? 'bulanan';

    $telepon = $_POST['telepon'] ?? '';
    $email = $_POST['email'] ?? '';
    $alamat = $_POST['alamat'] ?? '';
    $jenis_jam_kerja = $_POST['jenis_jam_kerja'] ?? 'shift';
    $shift_id = $_POST['shift_id'] ?? null;
    $jam_fleksibel_mulai = $_POST['jam_fleksibel_mulai'] ?? null;
    $jam_fleksibel_selesai = $_POST['jam_fleksibel_selesai'] ?? null;
    $durasi_kerja_fleksibel = $_POST['durasi_kerja_fleksibel'] ?? 8;
    
    // Validasi untuk fleksibel
    if ($jenis_jam_kerja == 'fleksibel') {
        if (empty($jam_fleksibel_mulai) || empty($jam_fleksibel_selesai)) {
            $error = "Jam mulai dan selesai wajib diisi untuk jam kerja fleksibel!";
        }
        if ($durasi_kerja_fleksibel < 1 || $durasi_kerja_fleksibel > 12) {
            $error = "Durasi kerja fleksibel harus antara 1-12 jam!";
        }
    }
    
    if (!isset($error)) {
        $password_default = password_hash('123456', PASSWORD_DEFAULT);
        
        $stmt = $pdo->prepare("SELECT id FROM karyawan WHERE nik = ?");
        $stmt->execute([$nik]);
        
        if ($stmt->fetch()) {
            $error = "NIK sudah terdaftar!";
        } else {
            try {
                $sql = "INSERT INTO karyawan (nik, nama_lengkap, password, jenis_jam_kerja";
                $values = "VALUES (?, ?, ?, ?";
                $params = [$nik, $nama_lengkap, $password_default, $jenis_jam_kerja];
                
                $optional_fields = [
                    'jabatan' => $jabatan,
                    'departemen_id' => $departemen_id,
                    'tipe_gaji' => $tipe_gaji,

                    'telepon' => $telepon,
                    'email' => $email,
                    'alamat' => $alamat,
                    'shift_id' => ($jenis_jam_kerja == 'shift' && $shift_id) ? $shift_id : null,
                    'jam_fleksibel_mulai' => ($jenis_jam_kerja == 'fleksibel') ? $jam_fleksibel_mulai : null,
                    'jam_fleksibel_selesai' => ($jenis_jam_kerja == 'fleksibel') ? $jam_fleksibel_selesai : null,
                    'durasi_kerja_fleksibel' => ($jenis_jam_kerja == 'fleksibel') ? $durasi_kerja_fleksibel : null
                ];
                
                foreach ($optional_fields as $field => $value) {
                    if ($value !== null) {
                        $sql .= ", $field";
                        $values .= ", ?";
                        $params[] = $value;
                    }
                }
                
                $sql .= ") " . $values . ")";
                
                $stmt = $pdo->prepare($sql);
                if ($stmt->execute($params)) {
                    $success = "Karyawan berhasil ditambahkan! Password default: 123456";
                } else {
                    $error = "Gagal menambahkan karyawan!";
                }
            } catch (PDOException $e) {
                $error = "Error database: " . $e->getMessage();
            }
        }
    }
}

// ===============================
// PROSES EDIT KARYAWAN
// ===============================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_karyawan'])) {

    $id   = (int) $_POST['id'];
    $nik  = trim($_POST['nik']);
    $nama_lengkap = trim($_POST['nama_lengkap']);

    $jabatan       = trim($_POST['jabatan'] ?? '');
    $departemen_id = !empty($_POST['departemen_id']) ? (int)$_POST['departemen_id'] : null;
    $tipe_gaji     = $_POST['tipe_gaji'] ?? 'bulanan';

    $telepon = trim($_POST['telepon'] ?? '');
    $email   = trim($_POST['email'] ?? '');
    $alamat  = trim($_POST['alamat'] ?? '');

    $jenis_jam_kerja = $_POST['jenis_jam_kerja'] ?? 'shift';

    // ===============================
    // SHIFT
    // ===============================
    $shift_id = !empty($_POST['shift_id']) ? (int)$_POST['shift_id'] : null;

    // ===============================
    // FLEKSIBEL
    // ===============================
    $jam_fleksibel_mulai   = $_POST['jam_fleksibel_mulai'] ?? null;
    $jam_fleksibel_selesai = $_POST['jam_fleksibel_selesai'] ?? null;
    $durasi_kerja_fleksibel = (int)($_POST['durasi_kerja_fleksibel'] ?? 8);

    // ===============================
    // VALIDASI
    // ===============================
    if (empty($nik) || empty($nama_lengkap)) {
        $error = "NIK dan Nama Lengkap wajib diisi!";
    }

    if ($jenis_jam_kerja === 'shift' && empty($shift_id)) {
        $error = "Shift wajib dipilih untuk jenis jam kerja shift!";
    }

    if ($jenis_jam_kerja === 'fleksibel') {

        if (empty($jam_fleksibel_mulai) || empty($jam_fleksibel_selesai)) {
            $error = "Jam mulai dan selesai wajib diisi untuk jam kerja fleksibel!";
        }

        if ($durasi_kerja_fleksibel < 1 || $durasi_kerja_fleksibel > 12) {
            $error = "Durasi kerja fleksibel harus antara 1 - 12 jam!";
        }
    }

    // ===============================
    // UPDATE
    // ===============================
    if (!isset($error)) {

        try {

            $sql = "
                UPDATE karyawan SET
                    nik = ?,
                    nama_lengkap = ?,
                    jabatan = ?,
                    departemen_id = ?,
                    tipe_gaji = ?,
                    telepon = ?,
                    email = ?,
                    alamat = ?,
                    jenis_jam_kerja = ?,
                    shift_id = ?,
                    jam_fleksibel_mulai = ?,
                    jam_fleksibel_selesai = ?,
                    durasi_kerja_fleksibel = ?
                WHERE id = ?
            ";

            // Jika shift → kosongkan fleksibel
            if ($jenis_jam_kerja === 'shift') {
                $jam_fleksibel_mulai = null;
                $jam_fleksibel_selesai = null;
                $durasi_kerja_fleksibel = null;
            }

            // Jika fleksibel → kosongkan shift
            if ($jenis_jam_kerja === 'fleksibel') {
                $shift_id = null;
            }

            $stmt = $pdo->prepare($sql);

            $execute = $stmt->execute([
                $nik,
                $nama_lengkap,
                $jabatan ?: null,
                $departemen_id,
                $tipe_gaji,
                $telepon ?: null,
                $email ?: null,
                $alamat ?: null,
                $jenis_jam_kerja,
                $shift_id,
                $jam_fleksibel_mulai,
                $jam_fleksibel_selesai,
                $durasi_kerja_fleksibel,
                $id
            ]);

            if ($execute) {
                $success = "Data karyawan berhasil diperbarui!";
                $edit_data = null;
            } else {
                $error = "Gagal memperbarui data karyawan!";
            }

        } catch (PDOException $e) {
            $error = "Error database: " . $e->getMessage();
        }
    }
}

// Proses hapus karyawan
if (isset($_GET['hapus'])) {
    $id = $_GET['hapus'];
    
    try {
        $stmt = $pdo->prepare("DELETE FROM karyawan WHERE id = ?");
        if ($stmt->execute([$id])) {
            $success = "Karyawan berhasil dihapus!";
        } else {
            $error = "Gagal menghapus karyawan!";
        }
    } catch (PDOException $e) {
        $error = "Error database: " . $e->getMessage();
    }
}


// Ambil data karyawan dengan informasi shift
$karyawan = [];
try {
    $stmt = $pdo->query("
        SELECT k.*, s.nama_shift, d.nama_departemen
        FROM karyawan k
        LEFT JOIN shift s ON k.shift_id = s.id
        LEFT JOIN departemen d ON k.departemen_id = d.id
        ORDER BY nama_lengkap
    ");

    $karyawan = $stmt->fetchAll();
} catch (PDOException $e) {
    $error = "Error mengambil data: " . $e->getMessage();
}

// Ambil data untuk edit
$edit_data = null;
if (isset($_GET['edit'])) {
    try {
        $stmt = $pdo->prepare("SELECT k.*, s.nama_shift, d.nama_departemen
                                FROM karyawan k
                                LEFT JOIN shift s ON k.shift_id = s.id
                                LEFT JOIN departemen d ON k.departemen_id = d.id
                                WHERE k.id = ?
                                ");
        $stmt->execute([$_GET['edit']]);
        $edit_data = $stmt->fetch();
    } catch (PDOException $e) {
        $error = "Error mengambil data edit: " . $e->getMessage();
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
        .qr-code {
            width: 120px;
            height: 120px;
            border: 1px solid #ddd;
            border-radius: 4px;
            padding: 5px;
            background: white;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto;
        }
        .qr-code img {
            max-width: 100%;
            max-height: 100%;
            object-fit: contain;
        }
        .table-actions {
            white-space: nowrap;
        }
        .qr-container {
            display: inline-block;
            padding: 15px;
            background: #f8f9fa;
            border-radius: 8px;
            border: 2px dashed #dee2e6;
            text-align: center;
        }
        .qr-preview {
            width: 200px;
            height: 200px;
            border: 2px solid #007bff;
            border-radius: 8px;
            padding: 10px;
            background: white;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto;
        }
        .qr-preview img {
            max-width: 100%;
            max-height: 100%;
            object-fit: contain;
        }
        .card {
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        .card-header {
            background: linear-gradient(135deg, #007bff, #0056b3);
            color: white;
            border-radius: 12px 12px 0 0 !important;
        }
        .data-format {
            background: #e9ecef;
            padding: 8px 12px;
            border-radius: 4px;
            font-family: 'Courier New', monospace;
            font-size: 12px;
            margin: 5px 0;
        }
        
        .shift-badge {
            display: inline-block;
            padding: 3px 8px;
            border-radius: 4px;
            color: white;
            font-size: 11px;
            font-weight: bold;
            margin: 2px;
        }
        
        .jam-kerja-info {
            font-size: 12px;
            color: #666;
            margin-top: 3px;
        }
        
        .form-section {
            background: #f8f9fa;
            padding: 15px;
            border-radius: 8px;
            margin: 15px 0;
            border-left: 4px solid #007bff;
        }
        
        /* PERBAIKAN: CSS untuk submenu */
        .submenu.collapse:not(.show) {
            display: none;
        }
        .submenu.collapse.show {
            display: block;
        }
        
        /* Styling untuk radio buttons */
        .form-check-input:checked {
            background-color: #007bff;
            border-color: #007bff;
        }
        
        .fleksibel-fields {
            transition: all 0.3s ease;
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
                    <a class="nav-link active" href="karyawan.php">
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
                <p class="text-muted mb-0">Kelola data karyawan dan shift kerja</p>
            </div>
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#tambahKaryawanModal">
                <i class="fas fa-user-plus me-2"></i>Tambah Karyawan
            </button>
        </div>

        <?php if (isset($success)): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <i class="fas fa-check-circle me-2"></i><?php echo $success; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        <?php if (isset($error)): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <i class="fas fa-exclamation-circle me-2"></i><?php echo $error; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <div class="card">
            <div class="card-header">
                <h5 class="card-title mb-0"><i class="fas fa-list me-2"></i>Daftar Karyawan</h5>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-striped table-hover">
                        <thead>
                            <tr>
                                <th>NIK</th>
                                <th>Nama Lengkap</th>
                                <th>Jabatan</th>
                                <th>Jam Kerja</th>
                                <th>Telepon</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($karyawan)): ?>
                                <tr>
                                    <td colspan="6" class="text-center py-4">
                                        <i class="fas fa-users fa-3x text-muted mb-3"></i>
                                        <h5 class="text-muted">Belum ada data karyawan</h5>
                                        <p class="text-muted">Klik tombol "Tambah Karyawan" untuk menambahkan data pertama</p>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($karyawan as $k): ?>
                                    <?php
                                    $jenis_jam_kerja = $k['jenis_jam_kerja'] ?? 'shift';
                                    $shift_info = '';
                                    $badge_color = '';
                                    
                                    if ($jenis_jam_kerja == 'shift') {
                                        $shift_info = $k['nama_shift'] ?? 'Belum diatur';
                                        $badge_color = 'bg-primary';
                                    } else {
                                        $shift_info = 'Fleksibel';
                                        $badge_color = 'bg-success';
                                        if ($k['jam_fleksibel_mulai'] && $k['jam_fleksibel_selesai']) {
                                            $shift_info .= ' (' . substr($k['jam_fleksibel_mulai'], 0, 5) . '-' . substr($k['jam_fleksibel_selesai'], 0, 5) . ')';
                                        }
                                    }
                                    ?>
                                    <tr>
                                        <td class="fw-bold"><?php echo htmlspecialchars($k['nik']); ?></td>
                                        <td>
                                            <?php echo htmlspecialchars($k['nama_lengkap']); ?>
                                            <div class="jam-kerja-info">
                                                <span class="badge <?php echo $badge_color; ?>"><?php echo $shift_info; ?></span>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="badge bg-info"><?php echo htmlspecialchars($k['jabatan'] ?? '-'); ?></span>
                                        </td>
                                        <td>
                                            <?php if ($jenis_jam_kerja == 'shift'): ?>
                                                <div><small class="text-muted">Shift</small></div>
                                            <?php else: ?>
                                                <div><small class="text-muted">Fleksibel</small></div>
                                                <?php if ($k['durasi_kerja_fleksibel']): ?>
                                                    <div><small><?php echo $k['durasi_kerja_fleksibel']; ?> jam/hari</small></div>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo htmlspecialchars($k['telepon'] ?? '-'); ?></td>
                                        <td class="table-actions">
                                            <button class="btn btn-sm btn-info" data-bs-toggle="modal" data-bs-target="#detailModal<?php echo $k['id']; ?>" title="Detail">
                                                <i class="fas fa-eye"></i>
                                            </button>
                                            <a href="?edit=<?php echo $k['id']; ?>" class="btn btn-sm btn-warning" title="Edit">
                                                <i class="fas fa-edit"></i>
                                            </a>
                                            <a href="?hapus=<?php echo $k['id']; ?>" class="btn btn-sm btn-danger delete-karyawan" data-karyawan-id="<?php echo $k['id']; ?>" title="Hapus">
                                                <i class="fas fa-trash"></i>
                                            </a>
                                        </td>
                                    </tr>

                                    <!-- Modal Detail -->
                                    <div class="modal fade" id="detailModal<?php echo $k['id']; ?>" tabindex="-1">
                                        <div class="modal-dialog modal-lg">
                                            <div class="modal-content">
                                                <div class="modal-header bg-primary text-white">
                                                    <h5 class="modal-title">
                                                        <i class="fas fa-user me-2"></i>Detail Karyawan - <?php echo $k['nama_lengkap']; ?>
                                                    </h5>
                                                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                                                </div>
                                                <div class="modal-body">
                                                    <div class="row">
                                                        <div class="col-md-6">
                                                            <h6 class="border-bottom pb-2 mb-3">
                                                                <i class="fas fa-id-card me-2"></i>Data Pribadi
                                                            </h6>
                                                            <div class="mb-3">
                                                                <p><strong>NIK:</strong> <?php echo $k['nik']; ?></p>
                                                                <p><strong>Nama:</strong> <?php echo $k['nama_lengkap']; ?></p>
                                                                <p><strong>Jabatan:</strong> <?php echo $k['jabatan'] ?? '-'; ?></p>
                                                                <p><strong>Departemen:</strong> <?php echo $k['nama_departemen'] ?? '-'; ?></p>
                                                                <p><strong>Tipe Gaji:</strong> <?php echo ucfirst($k['tipe_gaji'] ?? 'bulanan'); ?></p>

                                                                <p><strong>Jam Kerja:</strong> 
                                                                    <span class="badge <?php echo $badge_color; ?>"><?php echo $shift_info; ?></span>
                                                                </p>
                                                                <?php if ($jenis_jam_kerja == 'fleksibel' && $k['durasi_kerja_fleksibel']): ?>
                                                                    <p><strong>Durasi Kerja:</strong> <?php echo $k['durasi_kerja_fleksibel']; ?> jam/hari</p>
                                                                <?php endif; ?>
                                                            </div>
                                                        </div>
                                                        <div class="col-md-6">
                                                            <h6 class="border-bottom pb-2 mb-3">
                                                                <i class="fas fa-phone me-2"></i>Kontak
                                                            </h6>
                                                            <div class="mb-3">
                                                                <p><strong>Telepon:</strong> <?php echo $k['telepon'] ?? '-'; ?></p>
                                                                <p><strong>Email:</strong> <?php echo $k['email'] ?? '-'; ?></p>
                                                                <p><strong>Alamat:</strong> <?php echo $k['alamat'] ?? '-'; ?></p>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Tambah Karyawan -->
    <div class="modal fade" id="tambahKaryawanModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title">
                        <i class="fas fa-user-plus me-2"></i>Tambah Karyawan Baru
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">NIK *</label>
                                    <input type="text" class="form-control" name="nik" required maxlength="20" placeholder="Masukkan NIK">
                                    <div class="form-text">Nomor Induk Karyawan (unik)</div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Nama Lengkap *</label>
                                    <input type="text" class="form-control" name="nama_lengkap" required placeholder="Masukkan nama lengkap">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Jabatan</label>
                                    <input type="text" class="form-control" name="jabatan" placeholder="Contoh: Staff IT">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Departemen</label>
                                    <select name="departemen_id" class="form-select">
                                    <option value="">Pilih Departemen</option>
                                    <?php foreach ($departemens as $d): ?>
                                        <option value="<?= $d['id'] ?>">
                                        <?= htmlspecialchars($d['nama_departemen']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Tipe Gaji</label>
                                    <select name="tipe_gaji" class="form-select">
                                        <option value="bulanan">Bulanan</option>
                                        <option value="harian">Harian</option>
                                    </select>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label">Telepon</label>
                                    <input type="text" class="form-control" name="telepon" placeholder="Contoh: 08123456789">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Email</label>
                                    <input type="email" class="form-control" name="email" placeholder="Contoh: karyawan@perusahaan.com">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Alamat</label>
                                    <textarea class="form-control" name="alamat" rows="3" placeholder="Alamat lengkap"></textarea>
                                </div>
                                
                                <!-- Section Jam Kerja -->
                                <div class="form-section">
                                    <h6 class="mb-3"><i class="fas fa-clock me-2"></i>Pengaturan Jam Kerja</h6>
                                    
                                    <div class="mb-3">
                                        <label class="form-label d-block">Jenis Jam Kerja *</label>
                                        <div class="form-check form-check-inline">
                                            <input class="form-check-input" type="radio" name="jenis_jam_kerja" id="jenis_shift" value="shift" checked>
                                            <label class="form-check-label" for="jenis_shift">Shift</label>
                                        </div>
                                        <div class="form-check form-check-inline">
                                            <input class="form-check-input" type="radio" name="jenis_jam_kerja" id="jenis_fleksibel" value="fleksibel">
                                            <label class="form-check-label" for="jenis_fleksibel">Fleksibel</label>
                                        </div>
                                    </div>
                                    
                                    <!-- Fields for Shift -->
                                    <div id="shiftFields">
                                        <div class="mb-3">
                                            <label class="form-label">Shift</label>
                                            <select class="form-select" name="shift_id" id="shiftSelect">
                                                <option value="">-- Pilih Shift --</option>
                                                <?php foreach ($shifts as $shift): ?>
                                                    <option value="<?php echo $shift['id']; ?>">
                                                        <?php echo htmlspecialchars($shift['nama_shift']); ?> 
                                                        (<?php echo substr($shift['jam_masuk'], 0, 5); ?> - <?php echo substr($shift['jam_keluar'], 0, 5); ?>)
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                            <div class="form-text">Pilih shift untuk karyawan</div>
                                        </div>
                                    </div>
                                    
                                    <!-- Fields for Fleksibel -->
                                    <div id="fleksibelFields" style="display: none;">
                                        <div class="row mb-3">
                                            <div class="col-md-6">
                                                <label class="form-label">Jam Mulai Fleksibel *</label>
                                                <input type="time" class="form-control" name="jam_fleksibel_mulai" id="jamFleksibelMulai" value="07:00">
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label">Jam Selesai Fleksibel *</label>
                                                <input type="time" class="form-control" name="jam_fleksibel_selesai" id="jamFleksibelSelesai" value="22:00">
                                            </div>
                                        </div>
                                        <div class="mb-3">
                                            <label class="form-label">Durasi Kerja Harian (Jam) *</label>
                                            <input type="number" class="form-control" name="durasi_kerja_fleksibel" id="durasiFleksibel" 
                                                   value="8" min="1" max="12" step="0.5" required>
                                            <div class="form-text">Durasi kerja yang harus dipenuhi per hari</div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="alert alert-info">
                            <small>
                                <i class="fas fa-info-circle me-1"></i>
                                Password default: <strong>123456</strong><br>
                            </small>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" name="tambah_karyawan" class="btn btn-primary">
                            <i class="fas fa-save me-2"></i>Simpan
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal Edit Karyawan -->
    <?php if ($edit_data): ?>
    <div class="modal fade show" id="editKaryawanModal" tabindex="-1" style="display: block; background: rgba(0,0,0,0.5);">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header bg-warning text-dark">
                    <h5 class="modal-title">
                        <i class="fas fa-edit me-2"></i>Edit Data Karyawan
                    </h5>
                    <a href="karyawan.php" class="btn-close"></a>
                </div>
                <form method="POST">
                    <input type="hidden" name="id" value="<?php echo $edit_data['id']; ?>">
                    <div class="modal-body">
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">NIK *</label>
                                    <input type="text" class="form-control" name="nik" value="<?php echo $edit_data['nik']; ?>" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Nama Lengkap *</label>
                                    <input type="text" class="form-control" name="nama_lengkap" value="<?php echo $edit_data['nama_lengkap']; ?>" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Jabatan</label>
                                    <input type="text" class="form-control" name="jabatan" value="<?php echo $edit_data['jabatan'] ?? ''; ?>">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Departemen</label>
                                    <select name="departemen_id" class="form-select">
                                        <?php foreach ($departemens as $d): ?>
                                            <option value="<?= $d['id'] ?>"
                                            <?= ($edit_data['departemen_id'] == $d['id']) ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($d['nama_departemen']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>

                                </div>
                                <select name="tipe_gaji" class="form-select">
                                    <option value="bulanan" <?= $edit_data['tipe_gaji']=='bulanan'?'selected':'' ?>>Bulanan</option>
                                    <option value="harian" <?= $edit_data['tipe_gaji']=='harian'?'selected':'' ?>>Harian</option>
                                </select>

                                <div class="mb-3">
                                    <label class="form-label">Telepon</label>
                                    <input type="text" class="form-control" name="telepon" value="<?php echo $edit_data['telepon'] ?? ''; ?>">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Email</label>
                                    <input type="email" class="form-control" name="email" value="<?php echo $edit_data['email'] ?? ''; ?>">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Alamat</label>
                                    <textarea class="form-control" name="alamat" rows="3"><?php echo $edit_data['alamat'] ?? ''; ?></textarea>
                                </div>
                                
                                <!-- Section Jam Kerja -->
                                <div class="form-section">
                                    <h6 class="mb-3"><i class="fas fa-clock me-2"></i>Pengaturan Jam Kerja</h6>
                                    
                                    <div class="mb-3">
                                        <label class="form-label d-block">Jenis Jam Kerja *</label>
                                        <div class="form-check form-check-inline">
                                            <input class="form-check-input" type="radio" name="jenis_jam_kerja" 
                                                   id="edit_jenis_shift" value="shift" 
                                                   <?php echo ($edit_data['jenis_jam_kerja'] == 'shift') ? 'checked' : ''; ?>>
                                            <label class="form-check-label" for="edit_jenis_shift">Shift</label>
                                        </div>
                                        <div class="form-check form-check-inline">
                                            <input class="form-check-input" type="radio" name="jenis_jam_kerja" 
                                                   id="edit_jenis_fleksibel" value="fleksibel" 
                                                   <?php echo ($edit_data['jenis_jam_kerja'] == 'fleksibel') ? 'checked' : ''; ?>>
                                            <label class="form-check-label" for="edit_jenis_fleksibel">Fleksibel</label>
                                        </div>
                                    </div>
                                    
                                    <!-- Fields for Shift -->
                                    <div id="editShiftFields" style="<?php echo ($edit_data['jenis_jam_kerja'] == 'shift') ? '' : 'display: none;'; ?>">
                                        <div class="mb-3">
                                            <label class="form-label">Shift</label>
                                            <select class="form-select" name="shift_id" id="editShiftSelect">
                                                <option value="">-- Pilih Shift --</option>
                                                <?php foreach ($shifts as $shift): ?>
                                                    <option value="<?php echo $shift['id']; ?>"
                                                        <?php echo ($edit_data['shift_id'] == $shift['id']) ? 'selected' : ''; ?>>
                                                        <?php echo htmlspecialchars($shift['nama_shift']); ?> 
                                                        (<?php echo substr($shift['jam_masuk'], 0, 5); ?> - <?php echo substr($shift['jam_keluar'], 0, 5); ?>)
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                            <div class="form-text">Pilih shift untuk karyawan</div>
                                        </div>
                                    </div>
                                    
                                    <!-- Fields for Fleksibel -->
                                    <div id="editFleksibelFields" style="<?php echo ($edit_data['jenis_jam_kerja'] == 'fleksibel') ? '' : 'display: none;'; ?>">
                                        <div class="row mb-3">
                                            <div class="col-md-6">
                                                <label class="form-label">Jam Mulai Fleksibel *</label>
                                                <input type="time" class="form-control" name="jam_fleksibel_mulai" 
                                                       value="<?php echo $edit_data['jam_fleksibel_mulai'] ? substr($edit_data['jam_fleksibel_mulai'], 0, 5) : '07:00'; ?>">
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label">Jam Selesai Fleksibel *</label>
                                                <input type="time" class="form-control" name="jam_fleksibel_selesai" 
                                                       value="<?php echo $edit_data['jam_fleksibel_selesai'] ? substr($edit_data['jam_fleksibel_selesai'], 0, 5) : '22:00'; ?>">
                                            </div>
                                        </div>
                                        <div class="mb-3">
                                            <label class="form-label">Durasi Kerja Harian (Jam) *</label>
                                            <input type="number" class="form-control" name="durasi_kerja_fleksibel" 
                                                   value="<?php echo $edit_data['durasi_kerja_fleksibel'] ?? 8; ?>" 
                                                   min="1" max="12" step="0.5" required>
                                            <div class="form-text">Durasi kerja yang harus dipenuhi per hari</div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <a href="karyawan.php" class="btn btn-secondary">Batal</a>
                        <button type="submit" name="edit_karyawan" class="btn btn-warning text-white">
                            <i class="fas fa-save me-2"></i>Update
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <?php endif; ?>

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
    <script>
        // Handle form submit untuk Tambah Karyawan
        document.addEventListener('DOMContentLoaded', function() {
            const tambahModal = document.getElementById('tambahKaryawanModal');
            if (tambahModal) {
                const form = tambahModal.querySelector('form');
                if (form) {
                    form.addEventListener('submit', function(e) {
                        const submitBtn = form.querySelector('button[name="tambah_karyawan"]');
                        if (submitBtn && !submitBtn.disabled) {
                            submitBtn.disabled = true;
                            submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Menyimpan...';
                            // Form akan dilanjutkan secara normal
                        } else if (submitBtn && submitBtn.disabled) {
                            // Prevent double submit
                            e.preventDefault();
                            return false;
                        }
                    });
                }
            }
        });
    </script>
    <script>
        // Toggle fields berdasarkan jenis jam kerja (Tambah)
        document.addEventListener('DOMContentLoaded', function() {
            const jenisShift = document.getElementById('jenis_shift');
            const jenisFleksibel = document.getElementById('jenis_fleksibel');
            const shiftFields = document.getElementById('shiftFields');
            const fleksibelFields = document.getElementById('fleksibelFields');
            const shiftSelect = document.getElementById('shiftSelect');
            const jamFleksibelMulai = document.getElementById('jamFleksibelMulai');
            const jamFleksibelSelesai = document.getElementById('jamFleksibelSelesai');
            const durasiFleksibel = document.getElementById('durasiFleksibel');
            
            if (jenisShift && jenisFleksibel) {
                function toggleFields() {
                    if (jenisShift.checked) {
                        shiftFields.style.display = 'block';
                        fleksibelFields.style.display = 'none';
                        shiftSelect.required = false;
                        jamFleksibelMulai.required = false;
                        jamFleksibelSelesai.required = false;
                        durasiFleksibel.required = false;
                    } else {
                        shiftFields.style.display = 'none';
                        fleksibelFields.style.display = 'block';
                        shiftSelect.required = false;
                        jamFleksibelMulai.required = true;
                        jamFleksibelSelesai.required = true;
                        durasiFleksibel.required = true;
                    }
                }
                
                jenisShift.addEventListener('change', toggleFields);
                jenisFleksibel.addEventListener('change', toggleFields);
                toggleFields(); // Initial call
            }
            
            // Toggle fields untuk edit modal
            const editJenisShift = document.getElementById('edit_jenis_shift');
            const editJenisFleksibel = document.getElementById('edit_jenis_fleksibel');
            const editShiftFields = document.getElementById('editShiftFields');
            const editFleksibelFields = document.getElementById('editFleksibelFields');
            
            if (editJenisShift && editJenisFleksibel) {
                function toggleEditFields() {
                    if (editJenisShift.checked) {
                        editShiftFields.style.display = 'block';
                        editFleksibelFields.style.display = 'none';
                    } else {
                        editShiftFields.style.display = 'none';
                        editFleksibelFields.style.display = 'block';
                    }
                }
                
                editJenisShift.addEventListener('change', toggleEditFields);
                editJenisFleksibel.addEventListener('change', toggleEditFields);
            }
            
            // Auto close modal edit jika di klik outside
            const editModal = document.getElementById('editKaryawanModal');
            if (editModal) {
                const editForm = editModal.querySelector('form');
                if (editForm) {
                    editForm.addEventListener('submit', function(e) {
                        const submitBtn = editForm.querySelector('button[name="edit_karyawan"]');
                        if (submitBtn && !submitBtn.disabled) {
                            submitBtn.disabled = true;
                            submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Menyimpan...';
                        } else if (submitBtn && submitBtn.disabled) {
                            e.preventDefault();
                            return false;
                        }
                    });
                }
                
                editModal.addEventListener('click', function(e) {
                    if (e.target === this) {
                        window.location.href = 'karyawan.php';
                    }
                });
                
                // Auto close modal ketika ada success message
                const successAlert = document.querySelector('.alert-success');
                if (successAlert) {
                    editModal.style.display = 'none';
                    const backdrop = document.querySelector('.modal-backdrop');
                    if (backdrop) backdrop.remove();
                }
            }
            
            // Delete button handlers dengan event delegation
            document.addEventListener('click', function(e) {
                if (e.target.closest('.delete-karyawan')) {
                    e.preventDefault();
                    e.stopPropagation();
                    
                    const btn = e.target.closest('.delete-karyawan');
                    const karyawanId = btn.getAttribute('data-karyawan-id');
                    
                    // Disable button untuk mencegah double click
                    btn.disabled = true;
                    const originalHTML = btn.innerHTML;
                    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';
                    
                    if (confirm('Yakin hapus karyawan ini?')) {
                        // Langsung submit dengan form untuk hasil yang lebih reliable
                        const form = document.createElement('form');
                        form.method = 'GET';
                        form.action = '?hapus=' + karyawanId;
                        document.body.appendChild(form);
                        form.submit();
                    } else {
                        // Restore button jika dibatalkan
                        btn.disabled = false;
                        btn.innerHTML = originalHTML;
                    }
                }
            });
        });
    </script>
</body>
</html>