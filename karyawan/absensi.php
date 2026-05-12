<?php
$title = "Absen Kerja";
require_once '../includes/config.php';
require_once '../includes/functions.php';

checkLogin();

if ($_SESSION['role'] != 'karyawan') {
    header('Location: ../admin/dashboard.php');
    exit;
}

// Ambil data karyawan dengan informasi shift
$karyawan_id = $_SESSION['user_id'];
$stmt = $pdo->prepare("SELECT k.*, s.nama_shift, s.jam_masuk as shift_jam_masuk, s.jam_keluar as shift_jam_keluar, 
                              s.jam_masuk as shift_masuk, s.jam_keluar as shift_keluar
                       FROM karyawan k 
                       LEFT JOIN shift s ON k.shift_id = s.id 
                       WHERE k.id = ?");
$stmt->execute([$karyawan_id]);
$karyawan = $stmt->fetch();

// Ambil pengaturan
$settings = getSettings();

// Cek absensi hari ini dengan informasi shift dan jenis jam kerja
// PENTING: Untuk shift malam, absensi bisa dari hari sebelumnya!
$today = date('Y-m-d');
$stmt = $pdo->prepare("SELECT a.*, s.nama_shift, s.jam_masuk as shift_jam_masuk, s.jam_keluar as shift_jam_keluar 
                       FROM absensi a 
                       LEFT JOIN shift s ON a.shift_id = s.id 
                       WHERE a.karyawan_id = ? AND a.jam_keluar IS NULL
                       ORDER BY a.tanggal DESC LIMIT 1");
$stmt->execute([$karyawan_id]);
$absensi_hari_ini = $stmt->fetch();

// Hitung jam pulang yang seharusnya jika sudah absen masuk
$jam_pulang_seharusnya = null;
$boleh_pulang = false;
if ($absensi_hari_ini && $absensi_hari_ini['jam_masuk'] && !$absensi_hari_ini['jam_keluar']) {
    try {
        $jam_pulang_seharusnya = hitungJamPulang(
            $karyawan_id,
            $absensi_hari_ini['jam_masuk'],
            $karyawan['jenis_jam_kerja'] ?? 'shift',
            $karyawan['shift_id']
        );
        
        // Cek apakah sudah waktunya pulang
        $jam_sekarang = date('H:i:s');
        $boleh_pulang = cekWaktuPulang($karyawan_id, $jam_sekarang);
    } catch (Exception $e) {
        error_log("Error menghitung jam pulang: " . $e->getMessage());
        $jam_pulang_seharusnya = '17:00:00'; // Default
    }
}

// PROSES ABSENSI MANUAL KARYAWAN
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['manual_absen']) && isset($_POST['ajax'])) {
    
    if (ob_get_length()) ob_clean();
    header('Content-Type: application/json');
    
    $response = [
        'success' => false,
        'message' => '',
        'data' => []
    ];
    
    try {
        $latitude = $_POST['latitude'] ?? null;
        $longitude = $_POST['longitude'] ?? null;
        $accuracy = $_POST['accuracy'] ?? null;
        $address = $_POST['address'] ?? null;  // Alamat dari JavaScript
        
        // Validasi input
        if (empty($latitude) || empty($longitude)) {
            $response['message'] = "❌ GPS tidak terdeteksi! Pastikan GPS aktif dan izinkan akses lokasi.";
        } else {
            // PROSES ABSENSI MANUAL UNTUK KARYAWAN
            $result = processManualAttendance($karyawan_id, $latitude, $longitude, $accuracy, 'karyawan', $address);
            
            if ($result['success']) {
                $response['success'] = true;
                $response['message'] = $result['message'];
                $response['data']['type'] = $result['type'] ?? 'masuk';
                $response['data']['status'] = $result['status'] ?? 'hadir';
                $response['data']['menit_terlambat'] = $result['menit_terlambat'] ?? 0;
                $response['data']['lokasi'] = $result['lokasi'] ?? '';
                $response['data']['jam_masuk'] = $result['jam_masuk'] ?? '';
                $response['data']['jam_keluar'] = $result['jam_keluar'] ?? '';
            } else {
                $response['message'] = $result['message'];
            }
        }
    } catch (Exception $e) {
        $response['message'] = "❌ Terjadi kesalahan sistem. Silakan coba lagi.";
        error_log("Manual Absensi Error: " . $e->getMessage());
    }
    
    echo json_encode($response);
    exit;
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=5.0, user-scalable=yes">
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

        .main-content {
            min-height: 100vh;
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
        @media (min-width: 768px) {

            .sidebar {
                transform: translateX(0);
            }

            .sidebar-overlay {
                display: none !important;
            }

            .main-content {
                margin-left: 260px;
            }
        }


        
        /* Common Styles */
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
        
        .gps-warning {
            background: linear-gradient(135deg, #fff3cd 0%, #ffeaa7 100%);
            border-left: 4px solid #ffc107;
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
        
        .attendance-info {
            background: linear-gradient(135deg, #e3f2fd 0%, #bbdefb 100%);
            border-left: 4px solid #2196f3;
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 1rem;
        }
        
        .jam-kerja-info {
            background: linear-gradient(135deg, #e8f5e9 0%, #c8e6c9 100%);
            border-left: 4px solid #4caf50;
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 1rem;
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
        
        .karyawan-badge {
            background: #28a745;
            color: white;
            padding: 2px 8px;
            border-radius: 12px;
            font-size: 0.75em;
            margin-left: 5px;
        }
        
        .jenis-badge {
            font-size: 0.7rem;
            padding: 2px 6px;
            border-radius: 10px;
            margin-left: 5px;
        }
        .badge-shift { background: #007bff; color: white; }
        .badge-fleksibel { background: #28a745; color: white; }
        
        .notif-status {
            font-size: 0.8em;
            padding: 2px 6px;
            border-radius: 8px;
            margin-left: 5px;
        }
        .notif-success { background: #d4edda; color: #155724; }
        .notif-failed { background: #f8d7da; color: #721c24; }
        
        .manual-input {
            background: #f8f9fa;
            border-radius: 10px;
            padding: 1rem;
            margin-top: 1rem;
        }
        
        .result-section {
            min-height: 120px;
            transition: all 0.3s ease;
        }
        
        .shift-info {
            background: linear-gradient(135deg, #fff3cd 0%, #ffeaa7 100%);
            border-left: 4px solid #ffc107;
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 1rem;
        }
        
        .info-row {
            margin-bottom: 0.5rem;
            padding-bottom: 0.5rem;
            border-bottom: 1px solid #eee;
        }
        
        .info-row:last-child {
            border-bottom: none;
            margin-bottom: 0;
            padding-bottom: 0;
        }
        
        .camera-controls {
            margin-top: 1rem;
            text-align: center;
        }
        
        .btn-camera {
            margin: 0 5px;
        }
        
        .shift-warning {
            background: linear-gradient(135deg, #f8d7da 0%, #f5c6cb 100%);
            border-left: 4px solid #dc3545;
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 1rem;
        }
        
        .shift-valid {
            background: linear-gradient(135deg, #d1ecf1 0%, #bee5eb 100%);
            border-left: 4px solid #0c5460;
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 1rem;
        }
        
        .warning-banner {
            background: linear-gradient(135deg, #fff3cd 0%, #ffeaa7 100%);
            border-left: 4px solid #ffc107;
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 1rem;
            animation: pulse 2s infinite;
        }
        
        @keyframes pulse {
            0% { opacity: 1; }
            50% { opacity: 0.8; }
            100% { opacity: 1; }
        }
        
        /* Mobile overlay for sidebar */
        .sidebar-overlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            z-index: 1040;
        }
        
        .sidebar-overlay.show {
            display: block;
        }
    </style>
</head>
<body>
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

                <!-- Tombol X Mobile -->
                <button class="btn btn-link text-white ms-auto d-md-none" id="closeSidebarBtn">
                    <i class="fas fa-times"></i>
                </button>
            </div>
        </div>
        
        <div class="sidebar-nav">
            <ul class="nav flex-column">
                <li class="nav-item">
                    <a class="nav-link sidebar-link" href="dashboard.php">
                        <i class="fas fa-tachometer-alt"></i>
                        <span>Dashboard</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link active sidebar-link" href="absensi.php">
                        <i class="fas fa-qrcode"></i>
                        <span>Absensi Karyawan</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link sidebar-link" href="rekap-kehadiran.php">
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
                    <a class="nav-link sidebar-link" href="slip-gaji.php">
                        <i class="fas fa-file-invoice-dollar"></i>
                        <span>Slip Gaji</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link sidebar-link" href="profil.php">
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

    <!-- Main Content -->
    <div class="main-content">
        <!-- Mobile Header -->
        <div class="mobile-header d-md-none">
            <p class="text-muted mb-0">
                <?php echo date('d M Y'); ?> - <?php echo date('H:i:s'); ?> WIB.
                <span class="karyawan-badge ms-1"><i class="fas fa-user me-1"></i>Karyawan</span>
            </p>
        </div>

        <!-- Desktop Header -->
        <div class="d-none d-md-flex justify-content-between align-items-center mb-4">
            <div>
                <h4 class="fw-bold text-dark mb-1"><?php echo $title; ?></h4>
                <p class="text-muted mb-0">Lakukan absensi
                    <span class="karyawan-badge"><i class="fas fa-user me-1"></i>Karyawan</span>
                </p>
            </div>
            <div class="text-end">
                <small class="text-muted d-block"><?php echo date('d M Y'); ?></small>
                <small class="fw-semibold">Jam: <?php echo date('H:i:s'); ?></small>
            </div>
        </div>
        
        <!-- Info Jam Kerja -->
        <div class="attendance-info">
            <div class="row mt">
                    <?php 
$jenis_jam_kerja = $karyawan['jenis_jam_kerja'] ?? 'shift';
?>

<?php if ($jenis_jam_kerja == 'shift' && !empty($karyawan['nama_shift'])): ?>

    <div class="col-12">
        <div class="fw-bold">
            <?php 
            $jam_masuk  = $karyawan['shift_jam_masuk'] ?? '08:00:00';
            $jam_keluar = $karyawan['shift_jam_keluar'] ?? '17:00:00';
            ?>

            Jam Kerja: <?php echo htmlspecialchars($karyawan['nama_shift']); ?> 
            (<?php echo substr($jam_masuk, 0, 5); ?> - <?php echo substr($jam_keluar, 0, 5); ?>)

            <?php if (isShiftMalam($jam_masuk, $jam_keluar)): ?>
                <span class="badge bg-dark ms-1">Malam</span>
            <?php endif; ?>
        </div>
    </div>

<?php elseif ($jenis_jam_kerja == 'fleksibel'): ?>

    <div class="col-12">
        <div class="fw-bold">
            <?php 
            $jam_mulai   = $karyawan['jam_fleksibel_mulai'] ?? $settings['jam_fleksibel_mulai'] ?? '07:00';
            $jam_selesai = $karyawan['jam_fleksibel_selesai'] ?? $settings['jam_fleksibel_selesai'] ?? '22:00';
            $durasi      = $karyawan['durasi_kerja_fleksibel'] ?? $settings['durasi_kerja_fleksibel'] ?? 8;
            ?>

            Fleksibel 
            (<?php echo substr($jam_mulai, 0, 5); ?> - <?php echo substr($jam_selesai, 0, 5); ?>) 
            • <?php echo $durasi; ?> jam
        </div>
    </div>

<?php endif; ?>
            </div>
            </div>
            
            <?php
$jam_sekarang = date('H:i:s');

if ($jenis_jam_kerja == 'shift' && $karyawan['shift_id']):

    $shift = getShiftById($karyawan['shift_id']);

    if ($shift):

        $today = date('Y-m-d');
        $now   = time();

        $shift_jam_masuk  = $shift['jam_masuk'];
        $shift_jam_keluar = $shift['jam_keluar'];

        // ===============================
        // BUAT DATETIME SHIFT
        // ===============================
        $datetime_shift_masuk  = strtotime("$today $shift_jam_masuk");
        $datetime_shift_keluar = strtotime("$today $shift_jam_keluar");

        // Handle shift malam
        $is_shift_malam = false;
        if ($datetime_shift_keluar <= $datetime_shift_masuk) {
            $datetime_shift_keluar += 86400;
            $is_shift_malam = true;
        }

        // ===============================
        // DETEKSI DALAM SHIFT
        // ===============================
        // 2 jam sebelum shift
$window_masuk_awal = $datetime_shift_masuk - (2 * 3600);
// Maksimal 5 jam setelah jam masuk
$batas_maksimal_masuk = $datetime_shift_masuk + (4 * 3600);
$batas_masuk_display = date('H:i', $batas_maksimal_masuk);

// Tambahkan "(besok)" jika lewat tengah malam
if (date('Y-m-d', $batas_maksimal_masuk) != $today) {
    $batas_masuk_display .= " (besok)";
}

// Dalam konteks kerja (sudah masuk window sampai shift selesai)
$dalam_konteks_shift = (
    $now >= $window_masuk_awal &&
    $now <= $datetime_shift_keluar
);

        // ===============================
        // WINDOW ABSEN MASUK (2 jam sebelum shift)
        // ===============================
        $window_masuk_awal = $datetime_shift_masuk - (2 * 3600);
        $bisa_absen_masuk = (
    $now >= $window_masuk_awal &&
    $now <= $batas_maksimal_masuk
);

        // ===============================
        // CEK ABSENSI AKTIF (BELUM PULANG)
        // ===============================
        $stmt = $pdo->prepare("
            SELECT id FROM absensi 
            WHERE karyawan_id = ? 
            AND jam_keluar IS NULL
            LIMIT 1
        ");
        $stmt->execute([$karyawan['id']]);
        $absensi_aktif = $stmt->fetch();

        // ===============================
        // FORMAT DISPLAY JAM
        // ===============================
        $waktu_awal_diperbolehkan = date('H:i', $window_masuk_awal);
        $jam_keluar_display = date('H:i', $datetime_shift_keluar);

        if ($is_shift_malam) {
            $jam_keluar_display .= " (besok)";
        }

        // ===============================
        // PENENTUAN STATUS UI
        // ===============================
        if ($absensi_aktif) {

    $status_text  = "Belum absen pulang";
    $status_class = "shift-warning";
    $icon = "fa-clock text-warning";

} else {

    if ($dalam_konteks_shift) {

        if ($now < $datetime_shift_masuk) {

            $status_text  = "Menunggu jam shift dimulai";
            $status_class = "shift-warning";
            $icon = "fa-hourglass-half text-warning";

        } else {

            $status_text  = "Dalam shift - belum absen masuk";
            $status_class = "shift-warning";
            $icon = "fa-exclamation-circle text-warning";
        }

    } else {

        $status_text  = "Bukan jam kerja Anda";
        $status_class = "shift-warning";
        $icon = "fa-times-circle text-danger";
    }
}
?>

<div class="<?php echo $status_class; ?> mt-2">
    <div class="fw-bold">
        <i class="fas <?php echo $icon; ?> me-1"></i>
        <?php echo $status_text; ?>
    </div>

    <small>
<?php if ($absensi_aktif): ?>

<?php
// Target countdown = jam masuk shift + 5 jam
$target_countdown = $datetime_shift_masuk + (5 * 3600);

$sisa_detik = $target_countdown - $now;

if ($sisa_detik > 0) {
    $jam   = floor($sisa_detik / 3600);
    $menit = floor(($sisa_detik % 3600) / 60);
    $detik = $sisa_detik % 60;

    $timer = sprintf('%02d:%02d:%02d', $jam, $menit, $detik);
} else {
    $timer = "00:00:00";
}
?>

Bisa absen pulang dalam hitungan:
<strong id="countdown" class="text-dark">
    <?php echo $timer; ?>
</strong>

<?php else: ?>

    Absen masuk diizinkan mulai <strong><?php echo date('H:i', $window_masuk_awal); ?> WIB.</strong> sampai maksimal <strong><?php echo $batas_masuk_display; ?> WIB.</strong>

<?php endif; ?>
</small>
</div>

<?php endif; endif; ?>
                    
            <!-- Scanner -->
                                    <div class="col-lg-6 col-md-12">
                <div class="card mb-3">
                    <div class="card-header">
                    </div>
                    <div class="card-body">
            <div class="col-lg-6 col-md-12 mb-3">
                <div class="card">
                    </div>
                    <div class="card-body">
                        <!-- Processing Indicator -->
                        <div id="processingIndicator" class="processing-indicator">
                            <div class="spinner-border spinner-border-sm text-success me-2" role="status">
                                <span class="visually-hidden">Loading...</span>
                            </div>
                            <span class="text-muted">Memproses absensi...</span>
                        </div>

                        <div id="scannerStatus" class="scanner-status status-ready">
                            <i class="fas fa-map-marker-alt me-2"></i>GPS Mendeteksi Lokasi Anda...
                        </div>
                        
                        <!-- Manual Attendance Button -->
                        <div class="text-center mt-4 mb-3">
                            <?php if ($absensi_hari_ini && !$absensi_hari_ini['jam_keluar']): ?>
                                <!-- Mode Absen Pulang -->
                                <button class="btn btn-danger btn-lg px-5" id="attendanceBtn" disabled>
                                    <i class="fas fa-sign-out-alt me-2"></i><strong>Absen Pulang</strong>
                                </button>
                                <small class="d-block text-muted mt-2">Anda sedang dalam shift, silahkan absen pulang untuk menutup absensi</small>
                            <?php else: ?>
                                <!-- Mode Absen Masuk -->
                            <button class="btn btn-success btn-lg px-5" id="attendanceBtn" disabled>
                                    <i class="fas fa-check-circle me-2"></i><strong>Absensi Masuk</strong>
                                </button>
                                <small class="d-block text-muted mt-2">Klik tombol untuk mencatat absensi</small>
                            <?php endif; ?>
                        </div>
                        </div>
                        </div>
                        
                        <!-- Location Info -->
                        <div class="location-info mt-3">
                            <?php if ($absensi_hari_ini && !$absensi_hari_ini['jam_keluar']): ?>
                                <!-- Info Mode Pulang -->
                                <h6 class="text-danger mb-3"><i class="fas fa-info-circle me-2"></i>Ringkasan Shift Hari Ini</h6>
                                <div class="info-row">
                                    <span class="text-muted">Jam Masuk:</span>
                                    <span class="fw-bold text-success"><?php echo substr($absensi_hari_ini['jam_masuk'], 0, 5); ?></span>
                                </div>
                                <div class="info-row">
                                    <span class="text-muted">Lokasi Masuk:</span>
                                    <span><?php echo htmlspecialchars($absensi_hari_ini['lokasi_masuk'] ?? 'Tidak diketahui'); ?></span>
                                </div>
                                <div class="info-row">
                                    <span class="text-muted">Status:</span>
                                    <span>
                                        <?php if ($absensi_hari_ini['status'] == 'hadir'): ?>
                                            <span class="badge bg-success">Tepat Waktu</span>
                                        <?php else: ?>
                                            <span class="badge bg-warning">Terlambat <?php echo $absensi_hari_ini['menit_terlambat']; ?> menit</span>
                                        <?php endif; ?>
                                    </span>
                                </div>
                                <?php if ($jam_pulang_seharusnya): ?>
                                <div class="info-row">
                                    <span class="text-muted">Jam Pulang Seharusnya:</span>
                                    <span class="fw-bold"><?php echo substr($jam_pulang_seharusnya, 0, 5); ?></span>
                                </div>
                                <?php endif; ?>
                                <hr>
                                <h6><i class="fas fa-map-marker-alt me-2"></i>Informasi Lokasi Pulang</h6>
                            <?php else: ?>
                                <!-- Info Mode Masuk -->
                                <h6><i class="fas fa-map-marker-alt me-2"></i>Informasi Lokasi</h6>
                            <?php endif; ?>
                                <p hidden><span class="text-muted">Departemen:</span></p>
                                <p hidden><span id="departemenName">Memuat...</span></p>
                            <div class="info-row">
                                <span class="text-muted">Lokasi Kerja Aktif:</span>
                                <span id="lokasAktifStatus">Memuat...</span>
                            </div>
                                <p hidden><span class="text-muted">Radius Valid:</span></p>
                                <p hidden><span id="radiusValid">Memuat...</span></p>
                            <div class="info-row">
                                <span class="text-muted">Status GPS:</span>
                                <span id="gpsStatus">Mendeteksi...</span>
                            </div>
                            <div class="info-row">
                                <span class="text-muted">Rincian:</span>
                                <span id="addressText">Memuat...</span>
                            </div>
                            <div class="info-row">
                                <span class="text-muted">Akurasi</span>
                                <span class="text-muted" id="currentAccuracy">-</span>
                            </div>
                                <p hidden><span class="text-muted">Jarak dari Lokasi Kerja:</span>
                                <span id="distanceInfo">-</span></p>
                            <div class="info-row">
                                <span class="text-muted">Koordinat:</span>
                                <span id="currentCoords">-</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
                                <!-- Info Absensi -->
                    <p hidden><small class="text-muted">Radius Valid:</small></p>
                    <p hidden><div class="fw-bold" id="radiusValidDisplay">Memuat...</div></p>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Haversine formula untuk hitung jarak GPS (dalam meter)
        function calculateDistance(lat1, lon1, lat2, lon2) {
            const earthRadius = 6371000; // meter
            const dLat = (lat2 - lat1) * Math.PI / 180;
            const dLon = (lon2 - lon1) * Math.PI / 180;
            
            const a = Math.sin(dLat / 2) * Math.sin(dLat / 2) +
                     Math.cos(lat1 * Math.PI / 180) * Math.cos(lat2 * Math.PI / 180) *
                     Math.sin(dLon / 2) * Math.sin(dLon / 2);
            
            const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
            return earthRadius * c; // dalam meter
        }

        // Mobile Sidebar Functions
        const sidebar = document.querySelector('.sidebar');
        const overlay = document.getElementById('sidebarOverlay');
        const toggleBtn = document.getElementById('toggleSidebar');
        const closeBtn = document.getElementById('closeSidebarBtn');

        function openSidebar(e) {
            if (e) e.stopPropagation();
            sidebar.classList.add('show');
            overlay.classList.add('show');
            document.body.style.overflow = 'hidden';
        }

        function closeSidebar(e) {
            if (e && e.type === 'click' && overlay.contains(e.target) && e.target === overlay) {
                e.stopPropagation();
            }
            sidebar.classList.remove('show');
            overlay.classList.remove('show');
            document.body.style.overflow = '';
        }

        if (toggleBtn) toggleBtn.addEventListener('click', openSidebar);
        if (overlay) overlay.addEventListener('click', closeSidebar);
        if (closeBtn) closeBtn.addEventListener('click', closeSidebar);

        // klik luar sidebar - dengan proper event delegation
        document.addEventListener('click', function(event) {
            // Exclude buttons dan clickable elements
            const isButton = event.target.closest('button, a, input[type="button"], input[type="submit"], [role="button"]');
            const isForm = event.target.closest('form');
            
            if (
                !isButton &&
                !isForm &&
                window.innerWidth < 769 &&
                sidebar.classList.contains('show') &&
                !sidebar.contains(event.target) &&
                !toggleBtn.contains(event.target)
            ) {
                closeSidebar();
            }
        }, true);

        // Handle sidebar nav links (iOS compatible)
        document.querySelectorAll('.sidebar-link').forEach(link => {
            link.addEventListener('click', (e) => {
                e.stopPropagation();
                if (window.innerWidth < 768) {
                    closeSidebar();
                }
            });
        });

        // ========== MANUAL ATTENDANCE WITH GPS & REVERSE GEOCODING ==========
        let currentLatitude = null;
        let currentLongitude = null;
        let currentAccuracy = null;
        let currentAddress = null;
        let locationWatchId = null;
        let departemenData = null;

        const attendanceBtn = document.getElementById('attendanceBtn');
        const processingIndicator = document.getElementById('processingIndicator');
        const gpsStatusEl = document.getElementById('gpsStatus');
        const scannerStatusEl = document.getElementById('scannerStatus');

        // Load departemen info on page load
        function loadDepartemenInfo() {
            fetch('get-departemen-info.php')
                .then(response => {
                    if (!response.ok) {
                        throw new Error(`HTTP Error: ${response.status}`);
                    }
                    return response.text();
                })
                .then(text => {
                    try {
                        const data = JSON.parse(text);
                        if (data.success && data.departemen) {
                            departemenData = data.departemen;
                            document.getElementById('departemenName').textContent = data.departemen.nama_departemen || '-';
                            document.getElementById('lokasAktifStatus').innerHTML = 
                                data.departemen.lokasi_aktif == 1 ? 
                                '<span class="badge bg-success"><i class="fas fa-check-circle me-1"></i>Aktif</span>' :
                                '<span class="badge bg-secondary"><i class="fas fa-times-circle me-1"></i>Nonaktif</span>';
                            document.getElementById('radiusValid').textContent = 
                                data.departemen.lokasi_aktif == 1 ? 
                                data.departemen.radius + ' meter' : '';
                            
                            // Update radius valid di info absensi section
                            document.getElementById('radiusValidDisplay').textContent = 
                                data.departemen.lokasi_aktif == 1 && data.departemen.radius ? 
                                data.departemen.radius + ' meter' : '';
                        } else {
                            document.getElementById('departemenName').textContent = 'Tidak ada data';
                            document.getElementById('lokasAktifStatus').innerHTML = '<span class="badge bg-secondary">-</span>';
                            document.getElementById('radiusValid').textContent = '-';
                            document.getElementById('radiusValidDisplay').textContent = '-';
                        }
                    } catch (parseError) {
                        console.error('JSON Parse Error:', parseError, 'Response:', text);
                        document.getElementById('departemenName').textContent = 'Error memuat';
                        document.getElementById('radiusValid').textContent = 'Error';
                        document.getElementById('radiusValidDisplay').textContent = 'Error';
                    }
                })
                .catch(error => {
                    console.error('Error loading departemen:', error);
                    document.getElementById('departemenName').textContent = 'Error memuat';
                    document.getElementById('radiusValidDisplay').textContent = 'Error memuat';
                });
        }

        // Initialize GPS tracking
        function initializeGPS() {
            if (!navigator.geolocation) {
                scannerStatusEl.innerHTML = '<i class="fas fa-circle-xmark me-2"></i>Browser tidak mendukung GPS';
                scannerStatusEl.classList.remove('status-ready');
                scannerStatusEl.classList.add('status-error');
                attendanceBtn.disabled = true;
                return;
            }

            // Use watchPosition untuk continuous tracking
            locationWatchId = navigator.geolocation.watchPosition(
                function(position) {
                    currentLatitude = position.coords.latitude;
                    currentLongitude = position.coords.longitude;
                    currentAccuracy = Math.round(position.coords.accuracy);
                    
                    // Update UI
                    document.getElementById('currentCoords').textContent = 
                        currentLatitude.toFixed(6) + ', ' + currentLongitude.toFixed(6);
                    document.getElementById('currentAccuracy').textContent = 
                        '± ' + currentAccuracy + ' meter';
                    gpsStatusEl.textContent = 'Terdeteksi ✓';
                    
                    // Calculate distance from departemen if available
                    if (departemenData && departemenData.lokasi_aktif == 1 && departemenData.latitude && departemenData.longitude) {
                        const distance = calculateDistance(
                            currentLatitude, currentLongitude,
                            departemenData.latitude, departemenData.longitude
                        );
                        document.getElementById('distanceInfo').textContent = 
                            Math.round(distance) + ' meter (' + (distance <= departemenData.radius ? '✓ Valid' : '✗ Luar radius') + ')';
                        
                        // Update button status berdasarkan radius
                        if (distance > departemenData.radius) {
                            attendanceBtn.disabled = true;
                            scannerStatusEl.innerHTML = '<i class="fas fa-circle-xmark me-2"></i>Lokasi Anda di luar area kerja!';
                            scannerStatusEl.classList.remove('status-ready');
                            scannerStatusEl.classList.add('status-error');
                        } else {
                            attendanceBtn.disabled = false;
                            scannerStatusEl.innerHTML = '<i class="fas fa-circle-check me-2"></i>GPS Terdeteksi - Siap Absen';
                            scannerStatusEl.classList.remove('status-error');
                            scannerStatusEl.classList.add('status-ready');
                        }
                    } else {
                        // Jika lokasi tidak aktif, enable button
                        attendanceBtn.disabled = false;
                        scannerStatusEl.innerHTML = '<i class="fas fa-circle-check me-2"></i>GPS Terdeteksi - Siap Absen';
                        scannerStatusEl.classList.remove('status-error');
                        scannerStatusEl.classList.add('status-ready');
                    }
                    
                    // Get address
                    reverseGeocode(currentLatitude, currentLongitude);
                },
                function(error) {
                    console.error('GPS Error:', error);
                    let errorMsg = 'GPS Error';
                    
                    if (error.code === error.PERMISSION_DENIED) {
                        errorMsg = 'Izin akses GPS ditolak - Buka pengaturan browser';
                    } else if (error.code === error.POSITION_UNAVAILABLE) {
                        errorMsg = 'Sinyal GPS tidak tersedia';
                    } else if (error.code === error.TIMEOUT) {
                        errorMsg = 'Deteksi lokasi timeout';
                    }
                    
                    gpsStatusEl.textContent = errorMsg;
                    scannerStatusEl.innerHTML = '<i class="fas fa-circle-xmark me-2"></i>' + errorMsg;
                    scannerStatusEl.classList.remove('status-ready');
                    scannerStatusEl.classList.add('status-error');
                    attendanceBtn.disabled = true;
                },
                {
                    enableHighAccuracy: true,
                    timeout: 10000,
                    maximumAge: 0
                }
            );
        }

        // Reverse Geocode - Get address from Nominatim API
        async function reverseGeocode(lat, lon) {
            try {
                const response = await fetch(
                    `https://nominatim.openstreetmap.org/reverse?format=json&lat=${lat}&lon=${lon}`
                );
                const data = await response.json();
                
                if (data.address) {
                    const parts = [];
                    // Bangun alamat lengkap dengan semua detail
                    if (data.address.road) parts.push(data.address.road);
                    if (data.address.hamlet) parts.push(data.address.hamlet);
                    if (data.address.village) parts.push(data.address.village);
                    if (data.address.suburb) parts.push(data.address.suburb);
                    if (data.address.town) parts.push(data.address.town);
                    if (data.address.county) parts.push(data.address.county);
                    if (data.address.city) parts.push(data.address.city);
                    if (data.address.postcode) parts.push(data.address.postcode);
                    
                    currentAddress = parts.length > 0 ? parts.join(', ') : `${lat.toFixed(4)}, ${lon.toFixed(4)}`;
                } else {
                    currentAddress = `${lat.toFixed(4)}, ${lon.toFixed(4)}`;
                }
                
                document.getElementById('addressText').textContent = currentAddress;
            } catch (error) {
                console.error('Reverse geocode error:', error);
                currentAddress = `${lat.toFixed(4)}, ${lon.toFixed(4)}`;
                document.getElementById('addressText').textContent = currentAddress;
            }
        }

        // Submit attendance
        function submitAttendance() {
            if (!currentLatitude || !currentLongitude) {
                alert('GPS belum terdeteksi. Tunggu sebentar...');
                return;
            }

            // Show loading
            processingIndicator.style.display = 'block';
            attendanceBtn.disabled = true;

            const formData = new FormData();
            formData.append('latitude', currentLatitude);
            formData.append('longitude', currentLongitude);
            formData.append('accuracy', currentAccuracy);
            formData.append('address', currentAddress);  // Kirim alamat lengkap
            formData.append('manual_absen', '1');
            formData.append('ajax', '1');

            fetch('absensi.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                processingIndicator.style.display = 'none';
                
                if (data.success) {
                    // Reload page untuk update hasil absensi
                    const msg = data.message || 'Absensi berhasil!';
                    alert(msg);
                    // Button tetap disabled sampai reload
                    setTimeout(() => location.reload(), 1500);
                } else {
                    const msg = data.message || 'Absensi gagal!';
                    alert(msg);
                    attendanceBtn.disabled = false;
                }
            })
            .catch(error => {
                console.error('Error:', error);
                processingIndicator.style.display = 'none';
                alert('Terjadi kesalahan network. Silakan coba lagi.');
                attendanceBtn.disabled = false;
            });
        }

        // Start on page load
        window.addEventListener('load', function() {
            loadDepartemenInfo();
            initializeGPS();
            
            // Add event listener to attendance button (iOS compatible)
            if (attendanceBtn) {
                attendanceBtn.addEventListener('click', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    submitAttendance();
                });
            }
        });

        // Cleanup on page unload
        window.addEventListener('beforeunload', function() {
            if (locationWatchId !== null) {
                navigator.geolocation.clearWatch(locationWatchId);
            }
        });
    </script>
    <script>
<?php if (!empty($absensi_aktif)): ?>
let countdownElement = document.getElementById("countdown");
let timeParts = countdownElement.innerText.trim().split(":");

let totalSeconds =
    parseInt(timeParts[0]) * 3600 +
    parseInt(timeParts[1]) * 60 +
    parseInt(timeParts[2]);

function updateCountdown() {

    if (totalSeconds > 0) {
        totalSeconds--;

        let hours = Math.floor(totalSeconds / 3600);
        let minutes = Math.floor((totalSeconds % 3600) / 60);
        let seconds = totalSeconds % 60;

        countdownElement.innerText =
            String(hours).padStart(2, '0') + ":" +
            String(minutes).padStart(2, '0') + ":" +
            String(seconds).padStart(2, '0');
    }

    // 🔴 Jika sudah 00:00:00
    if (totalSeconds <= 0) {
        countdownElement.classList.remove("text-dark");
        countdownElement.classList.add("text-danger");
        countdownElement.innerText = "00:00:00";
    }
}

setInterval(updateCountdown, 1000);
<?php endif; ?>
</script>
</body>
</html>