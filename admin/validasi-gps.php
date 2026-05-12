<?php
$title = "Validasi GPS";
require_once '../includes/config.php';
require_once '../includes/functions.php';

checkLogin();

if ($_SESSION['role'] != 'admin') {
    header('Location: ../karyawan/dashboard.php');
    exit;
}

// Ambil data settings
$settings = getSettings();

// Proses update validasi GPS
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_gps'])) {
    $latitude = $_POST['latitude'];
    $longitude = $_POST['longitude'];
    $radius_valid = $_POST['radius_valid'];
    
    $stmt = $pdo->prepare("UPDATE settings SET latitude = ?, longitude = ?, radius_valid = ?");
    if ($stmt->execute([$latitude, $longitude, $radius_valid])) {
        $success = "Pengaturan GPS berhasil diperbarui!";
        $settings = getSettings();
    } else {
        $error = "Gagal memperbarui pengaturan GPS!";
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
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <style>
        .map-container {
            height: 400px; /* Tinggi peta diperbesar */
            border-radius: 8px;
            overflow: hidden;
            margin-bottom: 1rem;
            border: 2px solid #dee2e6;
        }
        #map {
            width: 100%;
            height: 100%;
        }
        .location-info {
            background: #f8f9fa;
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 1rem;
        }
        .gps-status {
            padding: 0.75rem;
            border-radius: 6px;
            font-size: 0.9rem;
            margin-bottom: 1rem;
        }
        .gps-success {
            background: #d1e7dd;
            color: #0f5132;
            border: 1px solid #badbcc;
        }
        .gps-error {
            background: #f8d7da;
            color: #842029;
            border: 1px solid #f5c2c7;
        }
        .gps-warning {
            background: #fff3cd;
            color: #664d03;
            border: 1px solid #ffecb5;
        }
        .btn-get-location {
            background: #0d6efd;
            color: white;
            border: none;
        }
        .btn-get-location:hover {
            background: #0b5ed7;
        }
        .btn-get-location:disabled {
            background: #6c757d;
            cursor: not-allowed;
        }
        .btn-refresh-location {
            background: #6c757d;
            color: white;
            border: none;
        }
        .btn-refresh-location:hover {
            background: #5c636a;
        }
        .btn-maps-link {
            background: #34a853;
            color: white;
            border: none;
        }
        .btn-maps-link:hover {
            background: #2d9248;
        }
        .map-controls {
            position: absolute;
            top: 10px;
            right: 10px;
            z-index: 1000;
            background: white;
            padding: 8px;
            border-radius: 5px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.2);
        }
        .coordinate-display {
            background: rgba(255, 255, 255, 0.9);
            padding: 8px 12px;
            border-radius: 5px;
            font-size: 0.85rem;
            position: absolute;
            bottom: 10px;
            left: 10px;
            z-index: 1000;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
        }
        .radius-circle {
            fill: none;
            stroke: #0d6efd;
            stroke-width: 2;
            stroke-opacity: 0.6;
            stroke-dasharray: 10, 10;
        }
        .marker-icon {
            background: #dc3545;
            border-radius: 50%;
            width: 20px;
            height: 20px;
            border: 3px solid white;
            box-shadow: 0 0 10px rgba(0,0,0,0.5);
        }
        .instruction-card {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
        }
        .permission-request {
            animation: pulse 2s infinite;
        }
        @keyframes pulse {
            0% { opacity: 1; }
            50% { opacity: 0.7; }
            100% { opacity: 1; }
        }
        .manual-coordinate-input {
            background: #f8f9fa;
            border-radius: 8px;
            padding: 1rem;
            margin-top: 1rem;
        }
        .manual-steps {
            background: #e8f4fd;
            border-left: 4px solid #0d6efd;
            padding: 1rem;
            border-radius: 4px;
            margin-top: 1rem;
        }
        .manual-steps ol {
            margin-bottom: 0;
        }
        .modal-dialog-scrollable {
            max-height: 80vh;
        }
        .maps-preview {
            border: 1px solid #dee2e6;
            border-radius: 8px;
            overflow: hidden;
            margin-bottom: 1rem;
        }
        .search-box {
            position: absolute;
            top: 10px;
            left: 50px;
            z-index: 1000;
            width: 300px;
        }
        .search-box input {
            border-radius: 20px;
            padding-left: 40px;
        }
        .search-box i {
            position: absolute;
            left: 15px;
            top: 10px;
            color: #6c757d;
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
                        <span>Daftar AbsensiR</span>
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
                            <li class="nav-item"><a class="nav-link active" href="validasi-gps.php">Validasi GPS</a></li>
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
                <p class="text-muted mb-0">Atur lokasi dan radius valid absensi</p>
            </div>
            <div>
                <button class="btn btn-sm btn-outline-secondary show-help-modal">
                    <i class="fas fa-question-circle me-1"></i>Bantuan
                </button>
            </div>
        </div>

        <div class="row">
            <div class="col-md-6">
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5 class="card-title mb-0">Pengaturan Lokasi</h5>
                        <span class="badge bg-warning text-dark">
                            <i class="fas fa-map-marker-alt me-1"></i>Koordinat Kantor
                        </span>
                    </div>
                    <div class="card-body">
                        <?php if (isset($success)): ?>
                            <div class="alert alert-success">
                                <i class="fas fa-check-circle me-2"></i><?php echo $success; ?>
                            </div>
                        <?php endif; ?>
                        <?php if (isset($error)): ?>
                            <div class="alert alert-danger">
                                <i class="fas fa-exclamation-circle me-2"></i><?php echo $error; ?>
                            </div>
                        <?php endif; ?>
                        
                        <!-- Permintaan Akses Lokasi -->
                        <div class="alert alert-warning permission-request" id="permissionAlert" style="display: none;">
                            <h6><i class="fas fa-exclamation-triangle me-2"></i>Izin Akses Lokasi Diperlukan</h6>
                            <p class="mb-2">Browser memerlukan izin untuk mengakses lokasi Anda. Klik tombol di bawah untuk mengizinkan.</p>
                            <button class="btn btn-sm btn-warning request-location-permission">
                                <i class="fas fa-location-arrow me-1"></i>Izinkan Akses Lokasi
                            </button>
                            <small class="d-block mt-2">Jika akses ditolak, izinkan manual melalui ikon kunci di address bar browser.</small>
                        </div>
                        
                        <!-- Metode Manual dengan Google Maps -->
                        <div class="manual-coordinate-input">
                            <h6 class="fw-bold mb-3">
                                <i class="fas fa-map-marked-alt me-2"></i>Metode Manual (Rekomendasi)
                            </h6>
                            <p class="text-muted small mb-3">
                                Gunakan Google Maps untuk mendapatkan koordinat yang lebih akurat:
                            </p>
                            <div class="d-grid gap-2">
                                <button type="button" class="btn btn-maps-link open-google-maps">
                                    <i class="fab fa-google me-2"></i>Buka Google Maps
                                </button>
                                <button type="button" class="btn btn-outline-primary show-manual-guide">
                                    <i class="fas fa-book me-2"></i>Lihat Panduan Manual
                                </button>
                            </div>
                        </div>
                        
                        <div class="manual-steps" id="manualSteps" style="display: none;">
                            <h6 class="fw-bold mb-2">📋 Langkah-langkah Manual:</h6>
                            <ol class="small">
                                <li>Buka <a href="https://maps.google.com" target="_blank">Google Maps</a></li>
                                <li>Cari lokasi kantor/perusahaan Anda</li>
                                <li>Klik kanan pada titik yang tepat di peta</li>
                                <li>Pilih "Apa yang ada di sini?" (What's here?)</li>
                                <li>Koordinat akan muncul di bagian bawah</li>
                                <li>Copy latitude dan longitude (contoh: -7.8568230, 113.30494910)</li>
                                <li>Paste ke form di bawah ini</li>
                            </ol>
                        </div>
                        
                        <form method="POST" id="gpsForm" class="mt-3">
                            <div class="mb-3">
                                <label for="latitude" class="form-label fw-bold">
                                    <i class="fas fa-globe-asia me-1"></i>Latitude
                                </label>
                                <div class="input-group">
                                    <span class="input-group-text">
                                        <i class="fas fa-arrows-alt-v"></i>
                                    </span>
                                    <input type="text" class="form-control" id="latitude" name="latitude" 
                                           value="<?php echo $settings['latitude'] ?? '-7.8568230'; ?>" required
                                           pattern="-?\d{1,3}\.\d{2,10}" 
                                           title="Format: -90.00000000 sampai 90.00000000"
                                           placeholder="-7.8568230">
                                    <button type="button" class="btn btn-get-location" id="getCurrentLocation">
                                        <i class="fas fa-crosshairs me-1"></i>Deteksi GPS
                                    </button>
                                </div>
                                <div class="form-text">
                                    <i class="fas fa-info-circle me-1"></i>Koordinat garis lintang lokasi instansi (-90° sampai 90°)
                                </div>
                                <div class="text-danger small mt-1" id="latError"></div>
                            </div>
                            
                            <div class="mb-3">
                                <label for="longitude" class="form-label fw-bold">
                                    <i class="fas fa-globe-asia me-1"></i>Longitude
                                </label>
                                <div class="input-group">
                                    <span class="input-group-text">
                                        <i class="fas fa-arrows-alt-h"></i>
                                    </span>
                                    <input type="text" class="form-control" id="longitude" name="longitude" 
                                           value="<?php echo $settings['longitude'] ?? '113.30494910'; ?>" required
                                           pattern="-?\d{1,3}\.\d{2,10}"
                                           title="Format: -180.00000000 sampai 180.00000000"
                                           placeholder="113.30494910">
                                    <button type="button" class="btn btn-outline-secondary show-coordinate-helper">
                                        <i class="fas fa-question-circle me-1"></i>Bantuan
                                    </button>
                                </div>
                                <div class="form-text">
                                    <i class="fas fa-info-circle me-1"></i>Koordinat garis bujur lokasi instansi (-180° sampai 180°)
                                </div>
                                <div class="text-danger small mt-1" id="lngError"></div>
                            </div>
                            
                            <div class="mb-3">
                                <label for="radius_valid" class="form-label fw-bold">
                                    <i class="fas fa-expand-arrows-alt me-1"></i>Radius Valid (meter)
                                </label>
                                <div class="input-group">
                                    <span class="input-group-text">
                                        <i class="fas fa-ruler"></i>
                                    </span>
                                    <input type="number" class="form-control" id="radius_valid" name="radius_valid" 
                                           value="<?php echo $settings['radius_valid'] ?? '10'; ?>" 
                                           min="10" max="1000" step="10" required>
                                    <span class="input-group-text">meter</span>
                                </div>
                                <div class="form-text">
                                    <i class="fas fa-info-circle me-1"></i>Radius dalam meter dari titik pusat yang diizinkan untuk absensi
                                </div>
                                <div class="mt-2">
                                    <div class="btn-group btn-group-sm" role="group">
                                        <button type="button" class="btn btn-outline-secondary set-radius" data-radius="10">10m</button>
                                        <button type="button" class="btn btn-outline-secondary set-radius" data-radius="50">50m</button>
                                        <button type="button" class="btn btn-outline-secondary set-radius" data-radius="100">100m</button>
                                        <button type="button" class="btn btn-outline-secondary set-radius" data-radius="200">200m</button>
                                        <button type="button" class="btn btn-outline-secondary set-radius" data-radius="500">500m</button>
                                    </div>
                                </div>
                            </div>

                            <!-- GPS Status -->
                            <div id="gpsStatus" class="gps-status" style="display: none;">
                                <div class="d-flex align-items-center">
                                    <div id="statusIcon"></div>
                                    <div class="ms-2">
                                        <strong id="statusTitle"></strong>
                                        <div id="statusText"></div>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="d-flex gap-2">
                                <button type="submit" name="update_gps" class="btn btn-primary flex-grow-1">
                                    <i class="fas fa-save me-2"></i>Simpan Pengaturan
                                </button>
                                <button type="button" class="btn btn-outline-secondary test-location">
                                    <i class="fas fa-vial me-2"></i>Test Lokasi
                                </button>
                                <button type="button" class="btn btn-outline-info copy-coordinates">
                                    <i class="fas fa-copy me-2"></i>Copy
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
            
            <div class="col-md-6">
                <!-- Peta dan Informasi Lokasi -->
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5 class="card-title mb-0">Peta Lokasi</h5>
                        <div class="btn-group">
                            <button class="btn btn-sm btn-outline-secondary recenter-map">
                                <i class="fas fa-crosshairs"></i>
                            </button>
                            <button class="btn btn-sm btn-outline-secondary zoom-in">
                                <i class="fas fa-search-plus"></i>
                            </button>
                            <button class="btn btn-sm btn-outline-secondary zoom-out">
                                <i class="fas fa-search-minus"></i>
                            </button>
                            <button class="btn btn-sm btn-outline-success open-in-google-maps">
                                <i class="fab fa-google"></i>
                            </button>
                        </div>
                    </div>
                    <div class="card-body p-0">
                        <div class="map-container" id="mapContainer">
                            <div id="map"></div>
                            <div class="search-box">
                                <i class="fas fa-search"></i>
                                <input type="text" class="form-control" id="searchLocation" 
                                       placeholder="Cari lokasi..." onkeypress="handleSearchKeypress(event)">
                            </div>
                            <div class="coordinate-display" id="coordinateDisplay">
                                Lat: <span id="currentLat"><?php echo $settings['latitude'] ?? '-7.8568230'; ?></span><br>
                                Lng: <span id="currentLng"><?php echo $settings['longitude'] ?? '113.30494910'; ?></span><br>
                                Zoom: <span id="currentZoom">15</span>
                            </div>
                            <div class="map-controls">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" id="showRadius" checked>
                                    <label class="form-check-label" for="showRadius">Radius</label>
                                </div>
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" id="showMarker" checked>
                                    <label class="form-check-label" for="showMarker">Marker</label>
                                </div>
                            </div>
                        </div>
                        
                        <div class="location-info m-3">
                            <h6><i class="fas fa-info-circle me-2"></i>Informasi Lokasi Saat Ini</h6>
                            <div class="row mt-2">
                                <div class="col-md-6">
                                    <p class="mb-1"><strong><i class="fas fa-map-marker-alt me-1"></i>Alamat:</strong></p>
                                    <p class="text-muted small" id="currentAddress">Menunggu deteksi lokasi...</p>
                                </div>
                                <div class="col-md-6">
                                    <p class="mb-1"><strong><i class="fas fa-globe me-1"></i>Koordinat:</strong></p>
                                    <p class="text-muted small" id="currentCoords">-</p>
                                </div>
                                <div class="col-md-6">
                                    <p class="mb-1"><strong><i class="fas fa-bullseye me-1"></i>Akurasi:</strong></p>
                                    <p class="text-muted small" id="currentAccuracy">-</p>
                                </div>
                                <div class="col-md-6">
                                    <p class="mb-1"><strong><i class="fas fa-map-pin me-1"></i>Metode:</strong></p>
                                    <p class="text-muted small" id="locationMethod">Manual (Peta)</p>
                                </div>
                            </div>
                            <div class="mt-2">
                                <button class="btn btn-sm btn-outline-primary share-location">
                                    <i class="fas fa-share-alt me-1"></i>Bagikan Lokasi
                                </button>
                                <button class="btn btn-sm btn-outline-secondary refresh-address">
                                    <i class="fas fa-sync-alt me-1"></i>Refresh Alamat
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Kartu Panduan -->
                <div class="card mt-4 instruction-card">
                    <div class="card-body">
                        <h5 class="card-title text-white">
                            <i class="fas fa-graduation-cap me-2"></i>3 Cara Mendapatkan Koordinat
                        </h5>
                        <div class="row mt-3">
                            <div class="col-md-4">
                                <div class="text-center mb-3">
                                    <div class="bg-white text-primary rounded-circle p-3 d-inline-flex mb-2">
                                        <i class="fas fa-mobile-alt fa-2x"></i>
                                    </div>
                                    <h6 class="text-white mb-1">1. GPS Perangkat</h6>
                                    <p class="text-white-50 small mb-0">Klik "Deteksi GPS"</p>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="text-center mb-3">
                                    <div class="bg-white text-primary rounded-circle p-3 d-inline-flex mb-2">
                                        <i class="fab fa-google fa-2x"></i>
                                    </div>
                                    <h6 class="text-white mb-1">2. Google Maps</h6>
                                    <p class="text-white-50 small mb-0">Klik "Buka Google Maps"</p>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="text-center mb-3">
                                    <div class="bg-white text-primary rounded-circle p-3 d-inline-flex mb-2">
                                        <i class="fas fa-map-marked-alt fa-2x"></i>
                                    </div>
                                    <h6 class="text-white mb-1">3. Pilih di Peta</h6>
                                    <p class="text-white-50 small mb-0">Drag marker di peta</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Bantuan Manual -->
    <div class="modal fade" id="manualModal" tabindex="-1">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="fas fa-book me-2"></i>Panduan Manual Google Maps
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-6">
                            <div class="alert alert-info">
                                <h6><i class="fas fa-laptop me-2"></i>Cara di Desktop/PC:</h6>
                                <ol class="mt-2">
                                    <li>Buka <a href="https://maps.google.com" target="_blank">Google Maps</a></li>
                                    <li>Cari alamat kantor Anda</li>
                                    <li>Zoom in ke lokasi yang tepat</li>
                                    <li>Klik kanan pada titik yang diinginkan</li>
                                    <li>Pilih "Apa yang ada di sini?"</li>
                                    <li>Koordinat muncul di bagian bawah</li>
                                    <li>Contoh: <code>-7.8568230, 113.30494910</code></li>
                                </ol>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="alert alert-success">
                                <h6><i class="fas fa-mobile-alt me-2"></i>Cara di HP/Tablet:</h6>
                                <ol class="mt-2">
                                    <li>Buka aplikasi Google Maps</li>
                                    <li>Tap dan tahan pada lokasi</li>
                                    <li>Pin merah akan muncul</li>
                                    <li>Lihat koordinat di kotak pencarian</li>
                                    <li>Atau pilih "Bagikan" → "Salin ke clipboard"</li>
                                    <li>Format: <code>-7.8568230, 113.30494910</code></li>
                                </ol>
                            </div>
                        </div>
                    </div>
                    
                    <div class="maps-preview">
                        <div id="previewMap" style="width:100%;height:300px;"></div>
                        <script>
                        document.addEventListener('DOMContentLoaded', function() {
                            var pm = L.map('previewMap', {zoomControl:false, dragging:false, scrollWheelZoom:false}).setView([-7.8568230, 113.30494910], 17);
                            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {attribution:'© OpenStreetMap'}).addTo(pm);
                            L.marker([-7.8568230, 113.30494910]).addTo(pm);
                        });
                        </script>
                        <div class="p-2 bg-light text-center">
                            <small class="text-muted">Contoh: Koordinat akan muncul di bagian bawah seperti ini</small>
                        </div>
                    </div>
                    
                    <div class="alert alert-warning">
                        <h6><i class="fas fa-lightbulb me-2"></i>Tips Koordinat yang Akurat:</h6>
                        <ul class="mt-2 mb-0">
                            <li><strong>Gunakan gedung utama</strong> sebagai titik acuan</li>
                            <li><strong>Zoom maksimal</strong> untuk presisi tinggi</li>
                            <li><strong>Periksa alamat</strong> yang muncul di koordinat</li>
                            <li><strong>Test radius</strong> dengan tombol "Test Lokasi"</li>
                            <li><strong>Simpan backup</strong> koordinat di catatan</li>
                        </ul>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>
                    <button type="button" class="btn btn-primary open-google-maps-modal">
                        <i class="fab fa-google me-2"></i>Buka Google Maps
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Helper Koordinat -->
    <div class="modal fade" id="coordinateHelperModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="fas fa-question-circle me-2"></i>Bantuan Input Koordinat
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Format yang diterima:</label>
                        <div class="alert alert-light">
                            <code>-7.8568230, 113.30494910</code><br>
                            <code>-7.8568230,113.30494910</code><br>
                            <code>Lat: -7.8568230 Long: 113.30494910</code>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Contoh koordinat Indonesia:</label>
                        <ul class="list-unstyled">
                            <li><i class="fas fa-map-marker-alt text-danger me-2"></i>Jakarta: <code>-6.2087634, 106.845599</code></li>
                            <li><i class="fas fa-map-marker-alt text-danger me-2"></i>Surabaya: <code>-7.250445, 112.768845</code></li>
                            <li><i class="fas fa-map-marker-alt text-danger me-2"></i>Bandung: <code>-6.917464, 107.619125</code></li>
                        </ul>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Paste langsung dari Google Maps:</label>
                        <div class="input-group">
                            <input type="text" class="form-control" id="pasteCoordinates" 
                                   placeholder="Paste koordinat dari Google Maps">
                            <button class="btn btn-primary parse-pasted-coordinates">
                                <i class="fas fa-paste"></i>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
    <script>
        // Variabel global
        let map, marker, circle, watchId = null;
        let currentLat = <?php echo $settings['latitude'] ?? '-7.8568230'; ?>;
        let currentLng = <?php echo $settings['longitude'] ?? '113.30494910'; ?>;
        let currentRadius = <?php echo $settings['radius_valid'] ?? '10'; ?>;
        let gpsAccuracy = 0;
        
        // Inisialisasi peta saat halaman dimuat
        document.addEventListener('DOMContentLoaded', function() {
            initializeMap();
            setupEventListeners();
            checkGeolocationSupport();
            
            // Update informasi awal
            updateCoordinateDisplay();
            getAddressFromCoords(currentLat, currentLng);
        });

        function initializeMap() {
            // Inisialisasi peta Leaflet
            map = L.map('map').setView([currentLat, currentLng], 17); // Zoom lebih dekat
            
            // Tambahkan tile layer OpenStreetMap
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                attribution: '© OpenStreetMap contributors',
                maxZoom: 19
            }).addTo(map);
            
            // Tambahkan marker untuk lokasi kantor
            marker = L.marker([currentLat, currentLng], {
                draggable: true,
                icon: L.divIcon({
                    className: 'marker-icon',
                    html: '<i class="fas fa-building" style="color: white; font-size: 10px; position: relative; top: -1px; left: 1px;"></i>'
                })
            }).addTo(map);
            
            // Tambahkan circle untuk radius
            circle = L.circle([currentLat, currentLng], {
                color: '#0d6efd',
                fillColor: '#0d6efd',
                fillOpacity: 0.1,
                radius: currentRadius
            }).addTo(map);
            
            // Event ketika marker dipindahkan
            marker.on('dragend', function(e) {
                const position = marker.getLatLng();
                updateCoordinates(position.lat, position.lng);
                updateCircle();
                document.getElementById('locationMethod').textContent = 'Manual (Drag Marker)';
            });
            
            // Event ketika peta diklik
            map.on('click', function(e) {
                marker.setLatLng(e.latlng);
                updateCoordinates(e.latlng.lat, e.latlng.lng);
                updateCircle();
                document.getElementById('locationMethod').textContent = 'Manual (Klik Peta)';
            });
            
            // Event ketika zoom berubah
            map.on('zoomend', function() {
                document.getElementById('currentZoom').textContent = map.getZoom();
            });
            
            updateCoordinateDisplay();
        }

        function setupEventListeners() {
            const getLocationBtn = document.getElementById('getCurrentLocation');
            const latitudeInput = document.getElementById('latitude');
            const longitudeInput = document.getElementById('longitude');
            const radiusInput = document.getElementById('radius_valid');
            
            getLocationBtn.addEventListener('click', getCurrentLocation);
            
            // Live update saat input berubah
            latitudeInput.addEventListener('input', function() {
                if (validateCoordinate(this.value, 'lat')) {
                    currentLat = parseFloat(this.value);
                    updateMapPosition();
                }
            });
            
            longitudeInput.addEventListener('input', function() {
                if (validateCoordinate(this.value, 'lng')) {
                    currentLng = parseFloat(this.value);
                    updateMapPosition();
                }
            });
            
            radiusInput.addEventListener('input', function() {
                currentRadius = parseInt(this.value);
                updateCircle();
            });

            // Event listeners for help and modal buttons
            document.querySelectorAll('.show-help-modal').forEach(btn => {
                btn.addEventListener('click', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    showHelpModal();
                });
            });

            // Request location permission
            document.querySelectorAll('.request-location-permission').forEach(btn => {
                btn.addEventListener('click', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    requestLocationPermission();
                });
            });

            // Open Google Maps
            document.querySelectorAll('.open-google-maps').forEach(btn => {
                btn.addEventListener('click', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    openGoogleMaps();
                });
            });

            // Show manual guide
            document.querySelectorAll('.show-manual-guide').forEach(btn => {
                btn.addEventListener('click', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    showManualGuide();
                });
            });

            // Coordinate helper
            document.querySelectorAll('.show-coordinate-helper').forEach(btn => {
                btn.addEventListener('click', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    showCoordinateHelper();
                });
            });

            // Set radius buttons
            document.querySelectorAll('.set-radius').forEach(btn => {
                btn.addEventListener('click', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    const radius = this.getAttribute('data-radius');
                    setRadius(parseInt(radius));
                });
            });

            // Test location
            document.querySelectorAll('.test-location').forEach(btn => {
                btn.addEventListener('click', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    testLocation();
                });
            });

            // Copy coordinates
            document.querySelectorAll('.copy-coordinates').forEach(btn => {
                btn.addEventListener('click', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    copyCoordinates();
                });
            });

            // Map controls
            document.querySelectorAll('.recenter-map').forEach(btn => {
                btn.addEventListener('click', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    recenterMap();
                });
            });

            document.querySelectorAll('.zoom-in').forEach(btn => {
                btn.addEventListener('click', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    zoomIn();
                });
            });

            document.querySelectorAll('.zoom-out').forEach(btn => {
                btn.addEventListener('click', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    zoomOut();
                });
            });

            document.querySelectorAll('.open-in-google-maps').forEach(btn => {
                btn.addEventListener('click', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    openInGoogleMaps();
                });
            });

            // Share location
            document.querySelectorAll('.share-location').forEach(btn => {
                btn.addEventListener('click', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    shareLocation();
                });
            });

            // Refresh address
            document.querySelectorAll('.refresh-address').forEach(btn => {
                btn.addEventListener('click', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    getAddressFromCoords(currentLat, currentLng);
                });
            });

            // Modal buttons
            document.querySelectorAll('.open-google-maps-modal').forEach(btn => {
                btn.addEventListener('click', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    openGoogleMaps();
                });
            });

            document.querySelectorAll('.parse-pasted-coordinates').forEach(btn => {
                btn.addEventListener('click', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    parsePastedCoordinates();
                });
            });
        }

        // FUNGSI MANUAL DENGAN GOOGLE MAPS
        function openGoogleMaps() {
            const lat = document.getElementById('latitude').value || '-7.8568230';
            const lng = document.getElementById('longitude').value || '113.30494910';
            
            // URL Google Maps dengan koordinat
            const url = `https://www.google.com/maps/@${lat},${lng},17z`;
            
            // Buka di tab baru
            window.open(url, '_blank');
            
            // Tampilkan instruksi
            showStatus('Google Maps telah dibuka. Ikuti panduan untuk mendapatkan koordinat.', 'success');
            document.getElementById('manualSteps').style.display = 'block';
        }

        function showManualGuide() {
            const modal = new bootstrap.Modal(document.getElementById('manualModal'));
            modal.show();
        }

        function showCoordinateHelper() {
            const modal = new bootstrap.Modal(document.getElementById('coordinateHelperModal'));
            modal.show();
        }

        function parsePastedCoordinates() {
            const input = document.getElementById('pasteCoordinates').value;
            if (!input.trim()) return;
            
            // Coba berbagai format koordinat
            let lat, lng;
            
            // Format 1: -7.8568230, 113.30494910
            if (input.includes(',')) {
                const parts = input.split(',');
                if (parts.length >= 2) {
                    lat = parts[0].trim();
                    lng = parts[1].trim();
                    
                    // Hapus teks seperti "Lat:" atau "Long:"
                    lat = lat.replace(/lat:/gi, '').replace(/latitude:/gi, '').trim();
                    lng = lng.replace(/lng:/gi, '').replace(/long:/gi, '').replace(/longitude:/gi, '').trim();
                }
            }
            
            // Format 2: -7.8568230 113.30494910 (spasi)
            else if (input.includes(' ')) {
                const parts = input.split(' ');
                if (parts.length >= 2) {
                    lat = parts[0].trim();
                    lng = parts[1].trim();
                }
            }
            
            // Jika berhasil parse
            if (lat && lng && !isNaN(parseFloat(lat)) && !isNaN(parseFloat(lng))) {
                document.getElementById('latitude').value = parseFloat(lat).toFixed(7);
                document.getElementById('longitude').value = parseFloat(lng).toFixed(7);
                
                updateCoordinates(parseFloat(lat), parseFloat(lng));
                updateMapPosition();
                
                showStatus(`Koordinat berhasil di-parse: ${lat}, ${lng}`, 'success');
                
                // Tutup modal
                bootstrap.Modal.getInstance(document.getElementById('coordinateHelperModal')).hide();
            } else {
                showStatus('Format koordinat tidak dikenali. Gunakan format: -7.8568230, 113.30494910', 'error');
            }
        }

        function openInGoogleMaps() {
            const lat = currentLat;
            const lng = currentLng;
            const url = `https://www.google.com/maps?q=${lat},${lng}&z=17`;
            window.open(url, '_blank');
        }

        function shareLocation() {
            const lat = currentLat.toFixed(7);
            const lng = currentLng.toFixed(7);
            const text = `Lokasi Kantor: ${lat}, ${lng}\nGoogle Maps: https://maps.google.com/?q=${lat},${lng}`;
            
            if (navigator.share) {
                navigator.share({
                    title: 'Lokasi Kantor',
                    text: text,
                    url: `https://maps.google.com/?q=${lat},${lng}`
                });
            } else {
                // Fallback untuk copy ke clipboard
                navigator.clipboard.writeText(text).then(() => {
                    showStatus('Koordinat berhasil disalin ke clipboard!', 'success');
                });
            }
        }

        function copyCoordinates() {
            const lat = document.getElementById('latitude').value;
            const lng = document.getElementById('longitude').value;
            const text = `${lat}, ${lng}`;
            
            navigator.clipboard.writeText(text).then(() => {
                showStatus('Koordinat berhasil disalin ke clipboard!', 'success');
            });
        }

        function handleSearchKeypress(event) {
            if (event.key === 'Enter') {
                searchLocation();
                event.preventDefault();
            }
        }

        function searchLocation() {
            const query = document.getElementById('searchLocation').value;
            if (!query.trim()) return;
            
            showStatus('Mencari lokasi...', 'loading');
            
            // Gunakan Nominatim untuk pencarian
            const url = `https://nominatim.openstreetmap.org/search?format=json&q=${encodeURIComponent(query)}&limit=1`;
            
            fetch(url)
                .then(response => response.json())
                .then(data => {
                    if (data && data.length > 0) {
                        const lat = parseFloat(data[0].lat);
                        const lng = parseFloat(data[0].lon);
                        
                        updateCoordinates(lat, lng);
                        updateMapPosition();
                        getAddressFromCoords(lat, lng);
                        
                        showStatus(`Lokasi ditemukan: ${data[0].display_name}`, 'success');
                        document.getElementById('locationMethod').textContent = 'Pencarian: ' + query;
                    } else {
                        showStatus('Lokasi tidak ditemukan. Coba kata kunci lain.', 'error');
                    }
                })
                .catch(error => {
                    console.error('Search error:', error);
                    showStatus('Error saat mencari lokasi.', 'error');
                });
        }

        // FUNGSI GPS AUTO (tetap dipertahankan)
        function checkGeolocationSupport() {
            if (!navigator.geolocation) {
                showStatus('Browser Anda tidak mendukung geolocation. Gunakan metode manual.', 'error');
                return false;
            }
            return true;
        }

        function getCurrentLocation() {
            if (!checkGeolocationSupport()) return;
            
            const getLocationBtn = document.getElementById('getCurrentLocation');
            
            showStatus('Mendeteksi lokasi GPS...', 'loading');
            getLocationBtn.disabled = true;
            
            const options = {
                enableHighAccuracy: true,
                timeout: 10000,
                maximumAge: 0
            };
            
            navigator.geolocation.getCurrentPosition(
                function(position) {
                    const lat = position.coords.latitude;
                    const lng = position.coords.longitude;
                    const accuracy = position.coords.accuracy;
                    
                    updateCoordinates(lat, lng);
                    updateMapPosition();
                    
                    document.getElementById('currentCoords').textContent = 
                        `${lat.toFixed(7)}, ${lng.toFixed(7)}`;
                    document.getElementById('currentAccuracy').textContent = 
                        `± ${Math.round(accuracy)} meter`;
                    document.getElementById('locationMethod').textContent = 
                        `GPS (Akurasi: ± ${Math.round(accuracy)}m)`;
                    
                    getAddressFromCoords(lat, lng);
                    
                    showStatus(`Lokasi GPS berhasil dideteksi! Akurasi: ± ${Math.round(accuracy)} meter`, 'success');
                    getLocationBtn.disabled = false;
                },
                function(error) {
                    let errorMessage = '';
                    switch(error.code) {
                        case error.PERMISSION_DENIED:
                            errorMessage = 'Akses lokasi ditolak. Gunakan metode manual dengan Google Maps.';
                            document.getElementById('permissionAlert').style.display = 'block';
                            break;
                        case error.POSITION_UNAVAILABLE:
                            errorMessage = 'GPS tidak tersedia. Gunakan metode manual.';
                            break;
                        case error.TIMEOUT:
                            errorMessage = 'Timeout. Coba lagi atau gunakan metode manual.';
                            break;
                        default:
                            errorMessage = 'Error GPS. Gunakan metode manual.';
                    }
                    showStatus(errorMessage, 'error');
                    getLocationBtn.disabled = false;
                    
                    // Tampilkan panduan manual
                    document.getElementById('manualSteps').style.display = 'block';
                },
                options
            );
        }

        // Fungsi-fungsi helper
        function updateCoordinates(lat, lng) {
            currentLat = lat;
            currentLng = lng;
            
            document.getElementById('latitude').value = lat.toFixed(7);
            document.getElementById('longitude').value = lng.toFixed(7);
            
            updateCoordinateDisplay();
        }

        function updateMapPosition() {
            if (marker) {
                marker.setLatLng([currentLat, currentLng]);
            }
            if (circle) {
                circle.setLatLng([currentLat, currentLng]);
            }
            map.setView([currentLat, currentLng], map.getZoom());
            
            updateCoordinateDisplay();
        }

        function updateCircle() {
            const radius = parseInt(document.getElementById('radius_valid').value);
            currentRadius = radius;
            
            if (circle) {
                circle.setRadius(radius);
            }
        }

        function updateCoordinateDisplay() {
            document.getElementById('currentLat').textContent = currentLat.toFixed(7);
            document.getElementById('currentLng').textContent = currentLng.toFixed(7);
            document.getElementById('currentCoords').textContent = 
                currentLat.toFixed(7) + ', ' + currentLng.toFixed(7);
        }

        function getAddressFromCoords(lat, lng) {
            const url = `https://nominatim.openstreetmap.org/reverse?format=json&lat=${lat}&lon=${lng}&zoom=18`;
            
            fetch(url)
                .then(response => response.json())
                .then(data => {
                    if (data && data.display_name) {
                        document.getElementById('currentAddress').textContent = data.display_name;
                    } else {
                        document.getElementById('currentAddress').textContent = 'Alamat tidak ditemukan';
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    document.getElementById('currentAddress').textContent = 'Gagal mendapatkan alamat';
                });
        }

        function setRadius(meters) {
            document.getElementById('radius_valid').value = meters;
            currentRadius = meters;
            updateCircle();
        }

        function showStatus(message, type) {
            const gpsStatus = document.getElementById('gpsStatus');
            const statusIcon = document.getElementById('statusIcon');
            const statusTitle = document.getElementById('statusTitle');
            const statusText = document.getElementById('statusText');
            
            gpsStatus.style.display = 'block';
            gpsStatus.className = `gps-status gps-${type}`;
            
            let icon = '';
            let title = '';
            
            switch(type) {
                case 'loading':
                    icon = '<i class="fas fa-sync fa-spin fa-lg"></i>';
                    title = 'Memproses...';
                    break;
                case 'success':
                    icon = '<i class="fas fa-check-circle fa-lg"></i>';
                    title = 'Berhasil!';
                    break;
                case 'error':
                    icon = '<i class="fas fa-exclamation-triangle fa-lg"></i>';
                    title = 'Error!';
                    break;
                case 'warning':
                    icon = '<i class="fas fa-exclamation-circle fa-lg"></i>';
                    title = 'Peringatan';
                    break;
            }
            
            statusIcon.innerHTML = icon;
            statusTitle.textContent = title;
            statusText.innerHTML = message;
            
            if (type === 'success' || type === 'warning') {
                setTimeout(() => {
                    gpsStatus.style.display = 'none';
                }, 5000);
            }
        }

        function testLocation() {
            const lat = parseFloat(document.getElementById('latitude').value);
            const lng = parseFloat(document.getElementById('longitude').value);
            const radius = parseInt(document.getElementById('radius_valid').value);
            
            // Simulasi test lokasi karyawan
            const testLat = lat + (Math.random() - 0.5) * 0.001;
            const testLng = lng + (Math.random() - 0.5) * 0.001;
            
            const distance = calculateDistance(lat, lng, testLat, testLng);
            const isValid = distance <= radius;
            
            const result = `
                <div class="alert ${isValid ? 'alert-success' : 'alert-danger'} mt-3">
                    <h6><i class="fas fa-vial me-2"></i>Hasil Test Lokasi</h6>
                    <p><strong>Titik Kantor:</strong> ${lat.toFixed(7)}, ${lng.toFixed(7)}</p>
                    <p><strong>Titik Test:</strong> ${testLat.toFixed(7)}, ${testLng.toFixed(7)}</p>
                    <p><strong>Jarak:</strong> ${Math.round(distance)} meter</p>
                    <p><strong>Radius Maksimal:</strong> ${radius} meter</p>
                    <p><strong>Status:</strong> ${isValid ? '✅ VALID - Bisa absen' : '❌ TIDAK VALID - Diluar radius'}</p>
                    <p class="small mt-2"><i class="fas fa-info-circle me-1"></i>Test ini mensimulasikan posisi karyawan secara acak dalam radius 100m</p>
                </div>
            `;
            
            showStatus(result, 'warning');
        }

        function calculateDistance(lat1, lon1, lat2, lon2) {
            const R = 6371000;
            const dLat = (lat2 - lat1) * Math.PI / 180;
            const dLon = (lon2 - lon1) * Math.PI / 180;
            const a = 
                Math.sin(dLat/2) * Math.sin(dLat/2) +
                Math.cos(lat1 * Math.PI / 180) * Math.cos(lat2 * Math.PI / 180) * 
                Math.sin(dLon/2) * Math.sin(dLon/2);
            const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1-a));
            return R * c;
        }

        function validateCoordinate(value, type) {
            const numValue = parseFloat(value);
            let isValid = true;
            let errorMessage = '';
            
            if (type === 'lat') {
                isValid = !isNaN(numValue) && numValue >= -90 && numValue <= 90;
                errorMessage = isValid ? '' : 'Latitude harus antara -90° dan 90°';
                document.getElementById('latError').textContent = errorMessage;
            } else {
                isValid = !isNaN(numValue) && numValue >= -180 && numValue <= 180;
                errorMessage = isValid ? '' : 'Longitude harus antara -180° dan 180°';
                document.getElementById('lngError').textContent = errorMessage;
            }
            
            return isValid;
        }

        // Fungsi bantuan peta
        function recenterMap() {
            map.setView([currentLat, currentLng], 17);
        }

        function zoomIn() {
            map.zoomIn();
        }

        function zoomOut() {
            map.zoomOut();
        }

        function showHelpModal() {
            const modal = new bootstrap.Modal(document.getElementById('helpModal'));
            modal.show();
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

        });
    </script>
</body>
</html>