<?php
$title = "Backup & Restart Data";
require_once '../includes/config.php';
require_once '../includes/functions.php';

checkLogin();

if ($_SESSION['role'] != 'admin') {
    header('Location: ../karyawan/dashboard.php');
    exit;
}

// PROSES BACKUP DATA
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['backup_data'])) {
        // Backup database
        $backup_file = '../backup/backup_' . date('Y-m-d_H-i-s') . '.sql';
        $backup_dir = dirname($backup_file);
        
        if (!file_exists($backup_dir)) {
            mkdir($backup_dir, 0777, true);
        }
        
        // Daftar tabel yang akan di-backup
        $tables = ['admin', 'karyawan', 'absensi', 'izin', 'settings', 'shift', 'gaji_tambahan', 'lembur', 'kasbon', 'whatsapp_logs', 'gps_logs'];
        $backup_content = "-- Backup Database QR Karyawan\n";
        $backup_content .= "-- Generated: " . date('Y-m-d H:i:s') . "\n";
        $backup_content .= "-- PHP Version: " . phpversion() . "\n\n";
        
        $success_count = 0;
        
        foreach ($tables as $table) {
            try {
                $stmt = $pdo->query("SELECT COUNT(*) as total FROM $table");
                $count = $stmt->fetch()['total'];
                
                if ($count > 0) {
                    $stmt = $pdo->query("SELECT * FROM $table");
                    $data = $stmt->fetchAll();
                    
                    if (!empty($data)) {
                        $backup_content .= "-- \n";
                        $backup_content .= "-- Table: $table\n";
                        $backup_content .= "-- Records: $count\n";
                        $backup_content .= "-- \n";
                        
                        // Dapatkan struktur kolom
                        $columns = array_keys($data[0]);
                        $column_list = "(" . implode(', ', $columns) . ")";
                        
                        $backup_content .= "DELETE FROM $table;\n";
                        $backup_content .= "INSERT INTO $table $column_list VALUES \n";
                        
                        $rows = [];
                        foreach ($data as $row) {
                            $values = array_map(function($value) use ($pdo) {
                                if ($value === null) return 'NULL';
                                return $pdo->quote($value);
                            }, $row);
                            $rows[] = "(" . implode(', ', $values) . ")";
                        }
                        
                        $backup_content .= implode(",\n", $rows) . ";\n\n";
                        $success_count++;
                    }
                } else {
                    $backup_content .= "-- \n";
                    $backup_content .= "-- Table: $table (empty)\n";
                    $backup_content .= "-- \n\n";
                }
            } catch (Exception $e) {
                $backup_content .= "-- Error reading table $table: " . $e->getMessage() . "\n\n";
            }
        }
        
        $backup_content .= "-- Backup completed. Tables: $success_count\n";
        
        if (file_put_contents($backup_file, $backup_content)) {
            $success = "✅ Backup data berhasil! File: " . basename($backup_file) . " (" . number_format(filesize($backup_file) / 1024, 2) . " KB)";
        } else {
            $error = "❌ Gagal membuat backup data! Periksa permission folder backup.";
        }
    }
    
    // PROSES RESET DATA - DIPERBAIKI
    if (isset($_POST['reset_data'])) {
        $konfirmasi = $_POST['konfirmasi_reset'];
        
        if ($konfirmasi === 'HAPUS SEMUA DATA') {
            $reset_counts = [];
            $error_log = [];
            
            try {
                // Disable foreign key checks dulu (tanpa transaction)
                $pdo->exec("SET FOREIGN_KEY_CHECKS = 0");
                
                // Daftar tabel yang akan di-reset (data transaksi)
                $transaction_tables = [
                    'absensi',
                    'izin', 
                    'gaji_tambahan',
                    'lembur',
                    'whatsapp_logs',
                    'gps_logs',
                    'kasbon'
                ];
                
                // Reset setiap tabel
                foreach ($transaction_tables as $table) {
                    try {
                        // Cek apakah tabel ada
                        $stmt = $pdo->prepare("SHOW TABLES LIKE ?");
                        $stmt->execute([$table]);
                        
                        if ($stmt->rowCount() > 0) {
                            // Hitung jumlah data sebelum dihapus
                            $count_stmt = $pdo->query("SELECT COUNT(*) as total FROM $table");
                            $count_before = $count_stmt->fetch()['total'];
                            
                            if ($count_before > 0) {
                                // Hapus data dengan DELETE
                                $pdo->exec("DELETE FROM $table");
                                
                                // Reset auto increment
                                $pdo->exec("ALTER TABLE $table AUTO_INCREMENT = 1");
                            }
                            
                            $reset_counts[$table] = $count_before;
                        }
                    } catch (Exception $e) {
                        $error_log[] = "Error di tabel $table: " . $e->getMessage();
                    }
                }
                
                // Re-enable foreign key checks
                $pdo->exec("SET FOREIGN_KEY_CHECKS = 1");
                
                // Buat pesan success detail
                $reset_message = "✅ Data transaksi berhasil direset!<br><br>";
                $reset_message .= "<strong>Data yang dihapus:</strong><br>";
                $reset_message .= "<ul class='mb-0'>";
                
                foreach ($reset_counts as $table => $count) {
                    $table_name = ucfirst(str_replace('_', ' ', $table));
                    $reset_message .= "<li>{$table_name}: {$count} data</li>";
                }
                
                $reset_message .= "</ul>";
                
                if (!empty($error_log)) {
                    $reset_message .= "<br><div class='alert alert-warning mt-3'>Beberapa tabel mungkin mengalami error: " . implode("; ", $error_log) . "</div>";
                }
                
                $success = $reset_message;
                
            } catch (Exception $e) {
                // Re-enable jika masih error
                try {
                    $pdo->exec("SET FOREIGN_KEY_CHECKS = 1");
                } catch (Exception $e2) {}
                $error = "❌ Gagal reset data: " . $e->getMessage();
            }
        } else {
            $error = "❌ Konfirmasi tidak sesuai! Ketik 'HAPUS SEMUA DATA' (huruf kapital) untuk melanjutkan.";
        }
    }
    
    // PROSES RESET FULL DATA (opsional - lebih ekstrim)
    if (isset($_POST['reset_full'])) {
        $konfirmasi_full = $_POST['konfirmasi_reset_full'];
        
        if ($konfirmasi_full === 'RESET FULL SEMUA DATA') {
            $reset_counts = [];
            $error_log = [];
            
            try {
                // Disable foreign key checks dulu (tanpa transaction)
                $pdo->exec("SET FOREIGN_KEY_CHECKS = 0");
                
                // Reset semua tabel kecuali admin dan settings
                $all_tables = [
                    'karyawan',
                    'absensi',
                    'izin',
                    'shift',
                    'gaji_tambahan',
                    'lembur',
                    'kasbon',
                    'whatsapp_logs',
                    'gps_logs'
                ];
                
                foreach ($all_tables as $table) {
                    try {
                        // Cek apakah tabel ada
                        $stmt = $pdo->prepare("SHOW TABLES LIKE ?");
                        $stmt->execute([$table]);
                        
                        if ($stmt->rowCount() > 0) {
                            // Hitung jumlah data sebelum dihapus
                            $count_stmt = $pdo->query("SELECT COUNT(*) as total FROM $table");
                            $count_before = $count_stmt->fetch()['total'];
                            
                            if ($count_before > 0) {
                                // Hapus data dengan DELETE
                                $pdo->exec("DELETE FROM $table");
                                
                                // Reset auto increment
                                $pdo->exec("ALTER TABLE $table AUTO_INCREMENT = 1");
                            }
                            
                            $reset_counts[$table] = $count_before;
                        }
                    } catch (Exception $e) {
                        $error_log[] = "Error di tabel $table: " . $e->getMessage();
                    }
                }
                
                // Re-enable foreign key checks
                $pdo->exec("SET FOREIGN_KEY_CHECKS = 1");
                
                // Buat pesan success detail
                $reset_message = "✅ Reset full berhasil! Semua data kecuali admin & settings telah direset.<br><br>";
                $reset_message .= "<strong>Data yang dihapus:</strong><br>";
                $reset_message .= "<ul class='mb-0'>";
                
                foreach ($reset_counts as $table => $count) {
                    $table_name = ucfirst(str_replace('_', ' ', $table));
                    $reset_message .= "<li>{$table_name}: {$count} data</li>";
                }
                
                $reset_message .= "</ul>";
                
                if (!empty($error_log)) {
                    $reset_message .= "<br><div class='alert alert-warning mt-3'>Beberapa tabel mungkin mengalami error: " . implode("; ", $error_log) . "</div>";
                }
                
                $success = $reset_message;
                
            } catch (Exception $e) {
                // Re-enable jika masih error
                try {
                    $pdo->exec("SET FOREIGN_KEY_CHECKS = 1");
                } catch (Exception $e2) {}
                $error = "❌ Gagal reset full: " . $e->getMessage();
            }
        } else {
            $error = "❌ Konfirmasi tidak sesuai! Ketik 'RESET FULL SEMUA DATA' untuk reset full.";
        }
    }
}

// Hitung jumlah data untuk semua tabel
$data_stats = [];
$tables_to_count = ['karyawan', 'absensi', 'izin', 'gaji_tambahan', 'lembur', 'kasbon', 'whatsapp_logs', 'gps_logs', 'shift'];

foreach ($tables_to_count as $table) {
    try {
        $stmt = $pdo->query("SELECT COUNT(*) as total FROM $table");
        $data_stats[$table] = $stmt->fetch()['total'];
    } catch (Exception $e) {
        $data_stats[$table] = 0;
    }
}

// Hitung total size database
$stmt = $pdo->query("
    SELECT 
        table_schema as 'Database',
        SUM(data_length + index_length) as 'Size'
    FROM information_schema.tables 
    WHERE table_schema = DATABASE()
    GROUP BY table_schema
");
$db_size = $stmt->fetch();
$db_size_mb = $db_size ? round($db_size['Size'] / 1024 / 1024, 2) : 0;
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
        .table-stats th {
            background-color: #f8f9fa;
            font-weight: 600;
        }
        .reset-section {
            border-left: 4px solid #dc3545;
            padding-left: 15px;
            margin-bottom: 20px;
        }
        .card-header.bg-danger {
            color: white;
        }
        .backup-section {
            border-left: 4px solid #28a745;
            padding-left: 15px;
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
                            <li class="nav-item"><a class="nav-link" href="jam-kerja.php">Atur Jam Kerja</a></li>
                            <li class="nav-item"><a class="nav-link" href="pemotongan-gaji.php">Pemotongan Gaji</a></li>
                            <li class="nav-item"><a class="nav-link" href="gaji-karyawan.php">Gaji Karyawan</a></li>
                            <li class="nav-item"><a class="nav-link" href="api-whatsapp.php">API WhatsApp</a></li>
                            <li class="nav-item"><a class="nav-link" href="ubah-password.php">Ubah Password Admin</a></li>
                            <li class="nav-item"><a class="nav-link active" href="backup-data.php">Backup & Restart</a></li>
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
                <p class="text-muted mb-0">Backup dan reset data sistem</p>
            </div>
        </div>

        <?php if (isset($success)): ?>
            <div class="alert alert-success alert-dismissible fade show">
                <?php echo $success; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        
        <?php if (isset($error)): ?>
            <div class="alert alert-danger alert-dismissible fade show">
                <?php echo $error; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <div class="row">
            <!-- Backup Section -->
            <div class="col-md-6">
                <div class="card">
                    <div class="card-header bg-success text-white">
                        <h5 class="card-title mb-0"><i class="fas fa-database me-2"></i>Backup Data</h5>
                    </div>
                    <div class="card-body">
                        <div class="backup-section">
                            <div class="alert alert-info">
                                <h6><i class="fas fa-info-circle me-2"></i>Statistik Database</h6>
                                <div class="table-responsive mt-2">
                                    <table class="table table-sm table-stats">
                                        <tbody>
                                            <tr>
                                                <th>Karyawan</th>
                                                <td><?php echo $data_stats['karyawan']; ?> data</td>
                                            </tr>
                                            <tr>
                                                <th>Absensi</th>
                                                <td><?php echo $data_stats['absensi']; ?> data</td>
                                            </tr>
                                            <tr>
                                                <th>Gaji Tambahan</th>
                                                <td><?php echo $data_stats['gaji_tambahan']; ?> data</td>
                                            </tr>
                                            <tr>
                                                <th>Lembur</th>
                                                <td><?php echo $data_stats['lembur']; ?> data</td>
                                            </tr>
                                            <tr>
                                                <th>Shift</th>
                                                <td><?php echo $data_stats['shift']; ?> data</td>
                                            </tr>
                                            <tr>
                                                <th>Notifikasi WhatsApp</th>
                                                <td><?php echo $data_stats['whatsapp_logs']; ?> data</td>
                                            </tr>
                                            <tr>
                                                <th>Log GPS</th>
                                                <td><?php echo $data_stats['gps_logs']; ?> data</td>
                                            </tr>
                                            <tr class="table-secondary">
                                                <th><strong>Total Size Database</strong></th>
                                                <td><strong><?php echo $db_size_mb; ?> MB</strong></td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                            
                            <form method="POST">
                                <div class="mb-3">
                                    <p><i class="fas fa-exclamation-triangle text-warning me-1"></i> Backup akan menyimpan semua data ke dalam file SQL yang dapat di-restore kembali nanti.</p>
                                    <p>File backup akan disimpan di folder: <code>../backup/</code></p>
                                </div>
                                
                                <button type="submit" name="backup_data" class="btn btn-success btn-lg w-100">
                                    <i class="fas fa-download me-2"></i>Backup Data Sekarang
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Reset Section -->
            <div class="col-md-6">
                <!-- Reset Data Transaksi -->
                <div class="card">
                    <div class="card-header bg-warning">
                        <h5 class="card-title mb-0 text-dark"><i class="fas fa-sync-alt me-2"></i>Reset Data Transaksi</h5>
                    </div>
                    <div class="card-body">
                        <div class="reset-section">
                            <div class="alert alert-warning">
                                <h6><i class="fas fa-exclamation-triangle me-2"></i>PERINGATAN!</h6>
                                <p class="mt-2 mb-0">
                                    Tindakan ini akan menghapus <strong>SEMUA DATA TRANSAKSI</strong> termasuk:<br>
                                    • Absensi<br>
                                    • Gaji Tambahan<br>
                                    • Lembur<br>
                                    • Kasbon<br>
                                    • Log WhatsApp<br>
                                    • Log GPS
                                </p>
                            </div>
                            
                            <form method="POST">
                                <div class="mb-3">
                                    <label for="konfirmasi_reset" class="form-label">Konfirmasi Reset</label>
                                    <input type="text" class="form-control" id="konfirmasi_reset" name="konfirmasi_reset" 
                                           placeholder="Ketik: HAPUS SEMUA DATA" required>
                                    <div class="form-text text-danger">
                                        <i class="fas fa-keyboard me-1"></i> Ketik persis seperti ini: <strong>HAPUS SEMUA DATA</strong>
                                    </div>
                                </div>
                                
                                <button type="submit" name="reset_data" class="btn btn-warning btn-lg w-100 btn-confirm-reset"
                                        data-confirm-type="reset">
                                    <i class="fas fa-trash me-2"></i>Reset Data Transaksi
                                </button>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- Reset Full Data (Opsional) -->
                <div class="card mt-4">
                    <div class="card-header bg-danger text-white">
                        <h5 class="card-title mb-0"><i class="fas fa-bomb me-2"></i>Reset Full (Beresiko Tinggi)</h5>
                    </div>
                    <div class="card-body">
                        <div class="alert alert-danger">
                            <h6><i class="fas fa-radiation me-2"></i>EXTREME WARNING!</h6>
                            <p class="mt-2 mb-0">
                                Tindakan ini akan menghapus <strong>SEMUA DATA</strong> termasuk:<br>
                                • Semua Karyawan (kecuali admin)<br>
                                • Semua Transaksi<br>
                                • Semua Setting Shift<br>
                                Hanya admin dan pengaturan sistem yang tersisa!
                            </p>
                        </div>
                        
                        <form method="POST">
                            <div class="mb-3">
                                <label for="konfirmasi_reset_full" class="form-label">Konfirmasi Reset Full</label>
                                <input type="text" class="form-control" id="konfirmasi_reset_full" name="konfirmasi_reset_full" 
                                       placeholder="Ketik: RESET FULL SEMUA DATA" required>
                                <div class="form-text text-danger">
                                    <i class="fas fa-exclamation-triangle me-1"></i> Ketik persis: <strong>RESET FULL SEMUA DATA</strong>
                                </div>
                            </div>
                            
                            <button type="submit" name="reset_full" class="btn btn-danger btn-lg w-100 btn-confirm-reset" 
                                    data-confirm-type="reset-full">
                                <i class="fas fa-fire me-2"></i>Reset Full Data
                            </button>
                        </form>
                    </div>
                </div>

                <!-- Informasi Sistem -->
                <div class="card mt-4">
                    <div class="card-header">
                        <h5 class="card-title mb-0"><i class="fas fa-info-circle me-2"></i>Informasi Sistem</h5>
                    </div>
                    <div class="card-body">
                        <div class="mb-3">
                            <p><strong>Versi Sistem:</strong> NSA Project Absensi 1.0</p>
                            <p><strong>PHP Version:</strong> <?php echo phpversion(); ?></p>
                            <p><strong>Database:</strong> MySQL / MariaDB</p>
                            <p><strong>Server Time:</strong> <?php echo date('d M Y H:i:s'); ?></p>
                            <p><strong>Timezone:</strong> <?php echo date_default_timezone_get(); ?></p>
                            <p><strong>Backup Folder:</strong> <code><?php echo realpath('../backup'); ?></code></p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function confirmReset() {
            var konfirmasi = document.getElementById('konfirmasi_reset').value;
            if (konfirmasi !== 'HAPUS SEMUA DATA') {
                alert('Konfirmasi tidak sesuai! Ketik "HAPUS SEMUA DATA" untuk melanjutkan.');
                return false;
            }
            return confirm('⚠️ YAKIN ingin menghapus SEMUA DATA TRANSAKSI?\n\nIni akan menghapus:\n• Semua absensi\n• Semua gaji tambahan\n• Semua data lembur\n• Semua kasbon\n• Semua log sistem\n\nTindakan ini TIDAK DAPAT DIBATALKAN!');
        }
        
        function confirmResetFull() {
            var konfirmasi = document.getElementById('konfirmasi_reset_full').value;
            if (konfirmasi !== 'RESET FULL SEMUA DATA') {
                alert('Konfirmasi tidak sesuai! Ketik "RESET FULL SEMUA DATA" untuk melanjutkan.');
                return false;
            }
            return confirm('☢️ EXTREME WARNING!\n\nYAKIN ingin RESET FULL SEMUA DATA?\n\nIni akan menghapus:\n• Semua karyawan (kecuali admin)\n• Semua transaksi\n• Semua shift\n• Semua log\n\nHanya admin & settings yang tersisa!\n\nTindakan ini SANGAT BERBAHAYA dan TIDAK DAPAT DIBATALKAN!');
        }
        
        // Auto focus ke field konfirmasi
        document.addEventListener('DOMContentLoaded', function() {
            var resetBtn = document.querySelector('[name="reset_data"]');
            var resetFullBtn = document.querySelector('[name="reset_full"]');
            
            if (resetBtn) {
                resetBtn.addEventListener('click', function(e) {
                    var konfirmasi = document.getElementById('konfirmasi_reset').value;
                    if (!konfirmasi) {
                        document.getElementById('konfirmasi_reset').focus();
                    }
                });
            }
            
            if (resetFullBtn) {
                resetFullBtn.addEventListener('click', function(e) {
                    var konfirmasi = document.getElementById('konfirmasi_reset_full').value;
                    if (!konfirmasi) {
                        document.getElementById('konfirmasi_reset_full').focus();
                    }
                });
            }
        });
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
            
            // Reset confirm handlers (iOS compatible)
            document.querySelectorAll('.btn-confirm-reset').forEach(btn => {
                btn.addEventListener('click', function(e) {
                    const confirmType = this.getAttribute('data-confirm-type');
                    const form = this.closest('form');
                    const confirmInput = confirmType === 'reset' ? 
                        form.querySelector('input[name="konfirmasi_reset"]') :
                        form.querySelector('input[name="konfirmasi_reset_full"]');
                    
                    if (!confirmInput || !confirmInput.value) {
                        e.preventDefault();
                        confirmInput.focus();
                        return false;
                    }
                });
            });

        });
    </script>
</body>
</html>