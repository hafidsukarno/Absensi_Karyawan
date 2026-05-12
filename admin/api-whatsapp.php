<?php
$title = "API WhatsApp Notification";
require_once '../includes/config.php';
require_once '../includes/functions.php';

checkLogin();

if ($_SESSION['role'] != 'admin') {
    header('Location: ../karyawan/dashboard.php');
    exit;
}

// Ambil pengaturan API WhatsApp dari database
$stmt = $pdo->query("SELECT * FROM settings LIMIT 1");
$settings = $stmt->fetch();

// Inisialisasi variabel
$success = $error = $test_success = $test_error = $broadcast_result = '';

// PROSES SIMPAN PENGATURAN API
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['save_settings'])) {
    $api_key = trim($_POST['api_key']);
    $sender_number = trim($_POST['sender_number']);
    $enable_notifications = isset($_POST['enable_notifications']) ? 1 : 0;
    $notif_absensi = isset($_POST['notif_absensi']) ? 1 : 0;
    $notif_izin = isset($_POST['notif_izin']) ? 1 : 0;
    $notif_gaji = isset($_POST['notif_gaji']) ? 1 : 0;
    
    // Validasi input
    if (empty($api_key)) {
        $error = "API Key tidak boleh kosong!";
    } elseif (empty($sender_number)) {
        $error = "Nomor pengirim tidak boleh kosong!";
    } else {
        // Format nomor pengirim
        $sender_number = preg_replace('/[^0-9]/', '', $sender_number);
        if (substr($sender_number, 0, 1) == '0') {
            $sender_number = '62' . substr($sender_number, 1);
        }
        
        // Update settings
        $stmt = $pdo->prepare("
            UPDATE settings SET 
            whatsapp_api_key = ?, 
            whatsapp_sender = ?,
            whatsapp_enabled = ?,
            notif_absensi = ?,
            notif_izin = ?,
            notif_gaji = ?
            WHERE id = 1
        ");
        
        if ($stmt->execute([$api_key, $sender_number, $enable_notifications, $notif_absensi, $notif_izin, $notif_gaji])) {
            $success = "Pengaturan API WhatsApp berhasil disimpan!";
            // Reload settings
            $stmt = $pdo->query("SELECT * FROM settings LIMIT 1");
            $settings = $stmt->fetch();
        } else {
            $error = "Gagal menyimpan pengaturan!";
        }
    }
}

// TEST SEND MESSAGE - DENGAN FALLBACK KE FUNGSI LAIN JIKA API GAGAL
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['test_message'])) {
    $test_phone = trim($_POST['test_phone']);
    $test_message = trim($_POST['test_message']);
    
    // DEBUG: Lihat apa yang diterima
    error_log("=== DEBUG TEST MESSAGE ===");
    error_log("POST Data: " . print_r($_POST, true));
    error_log("Test Phone: '$test_phone'");
    error_log("Test Message: '$test_message'");
    
    try {
        // Format nomor
        $test_phone = preg_replace('/[^0-9]/', '', $test_phone);
        if (substr($test_phone, 0, 1) == '0') {
            $test_phone = '62' . substr($test_phone, 1);
        }
        
        // Jika nomor kosong, gunakan default
        if (empty($test_phone)) {
            $test_phone = '6282162629212';
        }
        
        // Jika pesan kosong, gunakan default
        if (empty($test_message)) {
            $test_message = 'Test WhatsApp dari Sistem Absensi NSA Project - ' . date('Y-m-d H:i:s');
        }
        
        error_log("After processing - Phone: '$test_phone', Message: '$test_message'");
        
        // Kirim langsung menggunakan fungsi dari functions.php
        $result = sendWhatsAppMessage($test_phone, $test_message);
        if ($result['success']) {
            $test_success = "✅ Pesan test berhasil dikirim ke " . $test_phone . "!";
        } else {
            $test_error = "❌ " . $result['message'];
            
            // Tambahkan saran troubleshooting
            $test_error .= "<br><small class='text-muted'>💡 Pastikan API Key valid dan koneksi internet stabil</small>";
        }
        
    } catch (Exception $e) {
        $test_error = "❌ Error: " . $e->getMessage();
        error_log("Exception in test message: " . $e->getMessage());
    }
}

// SEND BROADCAST MESSAGE - DENGAN PENANGANAN ERROR YANG LEBIH BAIK
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['broadcast_message'])) {
    $broadcast_message = trim($_POST['broadcast_message']);
    
    // Validasi koneksi API terlebih dahulu
    $test_result = sendWhatsAppMessage('628262629212', 'Test Connection');
    if (!$test_result['success']) {
        $broadcast_error = "❌ Tidak dapat melakukan broadcast: " . $test_result['message'];
    } else {
        // TANPA VALIDASI - gunakan default jika kosong
        if (empty($broadcast_message)) {
            $broadcast_message = 'Pesan broadcast dari Sistem Absensi NSA Project - ' . date('Y-m-d H:i:s');
        }
        
        $stmt = $pdo->query("SELECT nama_lengkap, telepon FROM karyawan WHERE telepon IS NOT NULL AND telepon != ''");
        $karyawan_list = $stmt->fetchAll();
        
        $success_count = 0;
        $failed_count = 0;
        $failed_details = [];
        
        if (empty($karyawan_list)) {
            $broadcast_result = "Tidak ada karyawan dengan nomor WhatsApp yang terdaftar!";
        } else {
            $total_karyawan = count($karyawan_list);
            $processed = 0;
            
            foreach ($karyawan_list as $karyawan) {
                $processed++;
                $result = sendWhatsAppMessage($karyawan['telepon'], $broadcast_message);
                if ($result['success']) {
                    $success_count++;
                } else {
                    $failed_count++;
                    $failed_details[] = $karyawan['nama_lengkap'] . ': ' . $result['message'];
                }
                
                // Progress update setiap 10 pesan
                if ($processed % 10 == 0) {
                    error_log("Broadcast progress: $processed/$total_karyawan");
                }
                
                // Delay 1 detik (kurangi dari 2 detik)
                sleep(1);
            }
            
            $broadcast_result = "📊 Broadcast selesai: {$success_count} berhasil, {$failed_count} gagal";
            if ($failed_count > 0) {
                $broadcast_result .= "<br>❌ Gagal: " . implode(', ', array_slice($failed_details, 0, 3));
                if ($failed_count > 3) {
                    $broadcast_result .= " dan " . ($failed_count - 3) . " lainnya";
                }
            }
        }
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
        .card {
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            margin-bottom: 20px;
            border: 1px solid #e0e0e0;
        }
        .card-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 10px 10px 0 0 !important;
            padding: 15px 20px;
            border: none;
        }
        .api-status {
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            border: 2px solid;
        }
        .status-active {
            background: #d4edda;
            border-color: #c3e6cb;
            color: #155724;
        }
        .status-inactive {
            background: #f8d7da;
            border-color: #f5c6cb;
            color: #721c24;
        }
        .btn-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border: none;
        }
        .btn-warning {
            background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
            border: none;
            color: white;
        }
        .btn-success {
            background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
            border: none;
        }
        .form-control:focus {
            border-color: #667eea;
            box-shadow: 0 0 0 0.2rem rgba(102, 126, 234, 0.25);
        }
        .guide-box {
            background: #f8f9fa;
            border-left: 4px solid #17a2b8;
            padding: 15px;
            margin: 15px 0;
            border-radius: 0 8px 8px 0;
        }
        .test-section {
            background: #fff3cd;
            border: 1px solid #ffeaa7;
            border-radius: 8px;
            padding: 15px;
            margin: 15px 0;
        }
        .api-info {
            background: #e7f3ff;
            border: 1px solid #b3d9ff;
            border-radius: 8px;
            padding: 10px;
            margin: 10px 0;
            font-size: 12px;
        }
        .troubleshooting {
            background: #fff3cd;
            border: 1px solid #ffd54f;
            border-radius: 8px;
            padding: 15px;
            margin: 15px 0;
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
                            <li class="nav-item"><a class="nav-link active" href="api-whatsapp.php">API WhatsApp</a></li>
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
        <div class="container-fluid">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <div>
                    <h4 class="fw-bold text-dark mb-1"><?php echo $title; ?></h4>
                    <p class="text-muted mb-0">Kelola integrasi Notifikasi WhatsApp dengan WhatsApp API</p>
                </div>
            </div>

            <!-- Alert Messages -->
            <?php if (!empty($success)): ?>
                <div class="alert alert-success alert-dismissible fade show">
                    <i class="fas fa-check-circle me-2"></i><?php echo $success; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <?php if (!empty($error)): ?>
                <div class="alert alert-danger alert-dismissible fade show">
                    <i class="fas fa-exclamation-circle me-2"></i><?php echo $error; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <!-- Troubleshooting Section -->
            <?php if (!empty($test_error) && (strpos($test_error, 'Timeout') !== false || strpos($test_error, 'DNS') !== false)): ?>
                <div class="troubleshooting">
                    <h6><i class="fas fa-tools me-2"></i>Pemecahan Masalah Koneksi</h6>
                    <ul class="small mb-0">
                        <li>Periksa koneksi internet server</li>
                        <li>Pastikan domain api.sidobe.com dapat diakses</li>
                        <li>Coba gunakan VPN jika ada pemblokiran</li>
                        <li>Hubungi penyedia hosting untuk memeriksa firewall</li>
                    </ul>
                </div>
            <?php endif; ?>

            <!-- Status API -->
            <div class="row mb-4">
                <div class="col-12">
                    <div class="api-status <?php echo ($settings['whatsapp_enabled'] ?? 0) ? 'status-active' : 'status-inactive'; ?>">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h5 class="mb-1">
                                    <i class="fab fa-whatsapp me-2"></i>
                                    Status API WhatsApp
                                </h5>
                                <p class="mb-0">
                                    <?php echo ($settings['whatsapp_enabled'] ?? 0) ? 
                                        '✅ API aktif dan siap digunakan' : 
                                        '❌ API tidak aktif'; ?>
                                </p>
                                <div class="api-info">
                                    <strong>Format API:</strong> Sama dengan aplikasi resmi<br>
                                    <strong>Header:</strong> X-Secret-Key + JSON
                        </div>
                    </div>
                    </div>
                    </div>

            <div class="row">
                <!-- Pengaturan API -->
                <div class="col-md-6">
                    <div class="card">
                        <div class="card-header">
                            <h5 class="card-title mb-0">
                                <i class="fas fa-cog me-2"></i>Pengaturan API WhatsApp
                            </h5>
                        </div>
                        <div class="card-body">
                        
                            <form method="POST" id="settingsForm">
                                <div class="mb-3">
                                    <label class="form-label"><strong>API Key (X-Secret-Key)</strong></label>
                                    <input type="text" class="form-control" name="api_key" 
                                           value="<?php echo htmlspecialchars($settings['whatsapp_api_key'] ?? ''); ?>" 
                                           placeholder="Masukkan X-Secret-Key dari Sidobe">
                                    <small class="text-muted">Gunakan X-Secret-Key</small>
                                </div>
                                
                                <div class="mb-3">
                                    <label class="form-label"><strong>Nomor Pengirim</strong></label>
                                    <input type="text" class="form-control" name="sender_number" 
                                           value="<?php echo htmlspecialchars($settings['whatsapp_sender'] ?? ''); ?>" 
                                           placeholder="Contoh: 6282162629212"
                                           oninput="formatPhoneNumber(this)">
                                    <small class="text-muted">Nomor WhatsApp yang terdaftar (format: 62...)</small>
                                </div>
                                
                                <div class="mb-3 form-check form-switch">
                                    <input class="form-check-input" type="checkbox" name="enable_notifications" 
                                           <?php echo ($settings['whatsapp_enabled'] ?? 0) ? 'checked' : ''; ?>>
                                    <label class="form-check-label"><strong>Aktifkan Notifikasi Otomatis</strong></label>
                                </div>
                                
                                <hr>
                                
                                <h6><i class="fas fa-bell me-2"></i>Jenis Notifikasi Otomatis:</h6>
                                
                                <div class="mb-3 form-check form-switch">
                                    <input class="form-check-input" type="checkbox" name="notif_absensi" 
                                           <?php echo ($settings['notif_absensi'] ?? 1) ? 'checked' : ''; ?>>
                                    <label class="form-check-label">Notifikasi Absensi</label>
                                    <small class="text-muted d-block">Kirim notifikasi ketika karyawan melakukan absensi</small>
                                </div>
                                
                                <button type="submit" name="save_settings" class="btn btn-primary w-100 py-2">
                                    <i class="fas fa-save me-2"></i>Simpan Pengaturan
                                </button>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- Test & Broadcast -->
                <div class="col-md-6">
                    <!-- Test Message -->
                    <div class="card mb-4">
                        <div class="card-header">
                            <h5 class="card-title mb-0">
                                <i class="fas fa-vial me-2"></i>Test Pengiriman
                            </h5>
                        </div>
                        <div class="card-body">
                            <?php if (!empty($test_success)): ?>
                                <div class="alert alert-success alert-dismissible fade show">
                                    <i class="fas fa-check-circle me-2"></i><?php echo $test_success; ?>
                                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                                </div>
                            <?php endif; ?>
                            
                            <?php if (!empty($test_error)): ?>
                                <div class="alert alert-danger alert-dismissible fade show">
                                    <i class="fas fa-exclamation-circle me-2"></i><?php echo $test_error; ?>
                                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                                </div>
                            <?php endif; ?>
                            
                            <div class="test-section">
                                <h6 class="fw-bold text-warning mb-2">
                                    <i class="fas fa-lightbulb me-2"></i>Tips Testing
                                </h6>
                                <p class="small text-muted mb-0">
                                    Pastikan X-Secret-Key sudah benar. Sistem sekarang menggunakan format yang sama dengan aplikasi resmi.
                                </p>
                            </div>
                            
                            <form method="POST" id="testForm">
                                <div class="mb-3">
                                    <label class="form-label"><strong>Nomor Tujuan</strong></label>
                                    <input type="text" class="form-control" name="test_phone" 
                                           placeholder="Contoh: 082162629212" 
                                           value="<?php echo isset($_POST['test_phone']) ? htmlspecialchars($_POST['test_phone']) : '082162629212'; ?>"
                                           oninput="formatPhoneNumber(this)">
                                    <small class="text-muted">Format: 08... (akan dikonversi otomatis ke 62...)</small>
                                </div>
                                
                                <div class="mb-3">
                                    <label class="form-label"><strong>Pesan Test</strong></label>
                                    <textarea class="form-control" name="test_message" rows="3" 
                                              placeholder="Tulis pesan test..."><?php echo isset($_POST['test_message']) ? htmlspecialchars($_POST['test_message']) : 'Test WhatsApp dari Sistem Absensi NSA Project - ' . date('Y-m-d H:i:s'); ?></textarea>
                                </div>
                                
                                <button type="submit" name="test_message" class="btn btn-warning w-100 py-2">
                                    <i class="fab fa-whatsapp me-2"></i>Kirim Test Pesan
                                </button>
                            </form>
                        </div>
                    </div>

                    <!-- Broadcast Message -->
                    <div class="card">
                        <div class="card-header">
                            <h5 class="card-title mb-0">
                                <i class="fas fa-bullhorn me-2"></i>Broadcast Pesan
                            </h5>
                        </div>
                        <div class="card-body">
                            <?php if (!empty($broadcast_result)): ?>
                                <div class="alert alert-info alert-dismissible fade show">
                                    <i class="fas fa-info-circle me-2"></i><?php echo $broadcast_result; ?>
                                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                                </div>
                            <?php endif; ?>
                            
                            <?php if (!empty($broadcast_error)): ?>
                                <div class="alert alert-danger alert-dismissible fade show">
                                    <i class="fas fa-exclamation-circle me-2"></i><?php echo $broadcast_error; ?>
                                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                                </div>
                            <?php endif; ?>
                            
                            <form method="POST" id="broadcastForm">
                                <div class="mb-3">
                                    <label class="form-label"><strong>Pesan Broadcast</strong></label>
                                    <textarea class="form-control" name="broadcast_message" rows="3" 
                                              placeholder="Tulis pesan yang akan dikirim ke semua karyawan..."><?php echo isset($_POST['broadcast_message']) ? htmlspecialchars($_POST['broadcast_message']) : ''; ?></textarea>
                                </div>
                                
                                <?php
                                $stmt = $pdo->query("SELECT COUNT(*) as total FROM karyawan WHERE telepon IS NOT NULL AND telepon != ''");
                                $total_karyawan = $stmt->fetch()['total'];
                                ?>
                                
                                <div class="alert alert-warning">
                                    <i class="fas fa-exclamation-triangle me-2"></i>
                                    <strong>Peringatan:</strong> Pesan akan dikirim ke <?php echo $total_karyawan; ?> karyawan yang memiliki nomor WhatsApp.
                                    Proses ini mungkin memakan waktu beberapa menit.
                                </div>
                                
                                <button type="submit" name="broadcast_message" class="btn btn-success w-100 py-2 broadcast-btn" 
                                        data-confirm-msg="Yakin kirim broadcast ke <?php echo $total_karyawan; ?> karyawan?">
                                    <i class="fas fa-paper-plane me-2"></i>Kirim Broadcast
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Format nomor telepon otomatis
        function formatPhoneNumber(input) {
            let value = input.value.replace(/\D/g, '');
            if (value.startsWith('0')) {
                value = '62' + value.substring(1);
            }
            input.value = value;
        }

        // Hilangkan SEMUA validasi browser
        document.addEventListener('DOMContentLoaded', function() {
            const testForm = document.getElementById('testForm');
            const broadcastForm = document.getElementById('broadcastForm');
            const settingsForm = document.getElementById('settingsForm');
            
            // Nonaktifkan validasi browser untuk semua form
            [testForm, broadcastForm, settingsForm].forEach(form => {
                if (form) {
                    form.setAttribute('novalidate', 'true');
                    const inputs = form.querySelectorAll('input, textarea, select');
                    inputs.forEach(input => {
                        input.removeAttribute('required');
                    });
                }
            });

            // Auto format nomor yang sudah ada
            document.querySelectorAll('input[name="test_phone"], input[name="sender_number"]').forEach(input => {
                formatPhoneNumber(input);
            });
            
            // Handle broadcast button with confirmation (iOS compatible)
            document.querySelectorAll('.broadcast-btn').forEach(btn => {
                btn.addEventListener('click', function(e) {
                    const confirmMsg = this.getAttribute('data-confirm-msg');
                    if (!confirm(confirmMsg)) {
                        e.preventDefault();
                        e.stopPropagation();
                    }
                });
            });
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

        });
    </script>
</body>
</html>