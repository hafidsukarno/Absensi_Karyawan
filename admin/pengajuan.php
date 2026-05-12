<?php
    $title = "Manajemen Admin";
    require_once '../includes/config.php';
    require_once '../includes/functions.php';

    checkLogin();

    if ($_SESSION['role'] != 'admin') {
        header('Location: ../karyawan/dashboard.php');
        exit;
    }

    // Ambil pengaturan TERLEBIH DAHULU sebelum digunakan
    $settings = getSettings();

    if ($_SERVER['REQUEST_METHOD'] == 'POST') {
        // Proses untuk persetujuan lembur
        if (isset($_POST['aksi_lembur'])) {
            $lembur_id = $_POST['lembur_id'];
            $status_lembur = $_POST['status_lembur'];
            $catatan_admin_lembur = $_POST['catatan_admin_lembur'] ?? '';
            $jam_lembur = $_POST['jam_lembur'] ?? 0;
            $tarif_lembur = $_POST['tarif_lembur'] ?? 0;

            try {
                // pastikan tabel ada
                $pdo->query("SELECT 1 FROM lembur LIMIT 1");

                $stmt = $pdo->prepare("
                    UPDATE lembur 
                    SET status = ?, 
                        catatan_admin = ?, 
                        disetujui_oleh = ?, 
                        jam_lembur = ?, 
                        tarif_lembur = ?, 
                        tanggal_disetujui = NOW() 
                    WHERE id = ?
                ");

                if ($stmt->execute([
                    $status_lembur,
                    $catatan_admin_lembur,
                    $_SESSION['user_id'],
                    $jam_lembur,
                    $tarif_lembur,
                    $lembur_id
                ])) {

                    $success_lembur = "Permintaan lembur berhasil " . ($status_lembur == 'disetujui' ? 'disetujui' : 'ditolak') . "!";

                    if ($settings['whatsapp_enabled'] && $settings['notif_izin']) {
                        sendLemburNotification($lembur_id, $status_lembur, $catatan_admin_lembur, $jam_lembur, $tarif_lembur);
                    }

                } else {
                    $error_lembur = "Gagal memproses permintaan lembur!";
                }

            } catch (Exception $e) {
                $error_lembur = "Tabel lembur belum tersedia.";
            }
        }

        
        // Proses untuk tambah gaji lembur manual
        if (isset($_POST['tambah_gaji_lembur'])) {

            $karyawan_id   = $_POST['karyawan_id'];
            $tanggal_input = $_POST['tanggal_lembur'] ?? null; // YYYY-MM-DD
            $jam_lembur    = $_POST['jam_lembur_manual'];
            $tarif_lembur  = $_POST['tarif_lembur_manual'];
            $keterangan    = $_POST['keterangan_lembur'] ?? '';

            if ($jam_lembur > 0 && $tarif_lembur > 0 && $tanggal_input) {

                // Gunakan tanggal yang dipilih
                $tanggal_lembur = $tanggal_input;

                try {

                    $stmt = $pdo->prepare("
                        INSERT INTO lembur (
                            karyawan_id,
                            tanggal_lembur,
                            waktu_mulai,
                            waktu_selesai,
                            durasi_jam,
                            alasan,
                            status,
                            catatan_admin,
                            jam_lembur,
                            tarif_lembur,
                            disetujui_oleh,
                            tanggal_disetujui
                        ) VALUES (
                            ?, ?, '18:00:00', '18:00:00',
                            ?, ?, 'disetujui', ?,
                            ?, ?, ?, NOW()
                        )
                    ");

                    $alasan = 'Input Manual Admin';

                    $stmt->execute([
                        $karyawan_id,
                        $tanggal_lembur,
                        $jam_lembur,
                        $alasan,
                        $keterangan,
                        $jam_lembur,
                        $tarif_lembur,
                        $_SESSION['user_id']
                    ]);

                    header("Location: pengajuan.php?success_gaji=1");
                    exit;

                } catch (Exception $e) {
                    $error_gaji = "Gagal menambahkan lembur manual!";
                }

            } else {
                $error_gaji = "Jam lembur dan tarif harus lebih dari 0!";
            }
        }
        if (isset($_POST['aksi_kasbon']) && isset($_POST['status_kasbon'])) {

            $kasbon_id = $_POST['kasbon_id'];
            $status_kasbon = $_POST['status_kasbon'];
            $catatan_admin = $_POST['catatan_admin'] ?? '';

            $stmt = $pdo->prepare("
                UPDATE kasbon
                SET status = ?, 
                    catatan_admin = ?, 
                    disetujui_oleh = ?, 
                    tanggal_disetujui = NOW()
                WHERE id = ?
            ");

            if ($stmt->execute([
                $status_kasbon,
                $catatan_admin,
                $_SESSION['user_id'],
                $kasbon_id
            ])) {

                header("Location: pengajuan.php?kasbon=approve");
                exit;
            }
        }


        if (isset($_POST['tambah_kasbon_manual'])) {

        $karyawan_id = $_POST['karyawan_id'];
        $tanggal     = $_POST['tanggal_kasbon_manual'];
        $nominal     = $_POST['nominal_manual'];
        $keperluan   = $_POST['keperluan_manual'] ?? null;

        if ($nominal > 0) {
            $stmt = $pdo->prepare("
            INSERT INTO kasbon
            (karyawan_id, tanggal_pengajuan, nominal, keperluan, status, disetujui_oleh, tanggal_disetujui, sumber)
            VALUES (?, ?, ?, ?, 'disetujui', ?, ?, 'manual')

            ");

            $stmt->execute([
                $karyawan_id,
                $tanggal,
                $nominal,
                $keperluan,
                $_SESSION['user_id'],
                $tanggal
            ]);

            header("Location: pengajuan.php?success_kasbon=1");
            exit;
            }
        // TAMBAH GAJI TAMBAHAN
        // TAMBAH GAJI TAMBAHAN
        
        }
        if (isset($_POST['tambah_gaji_tambahan'])) {

            $karyawan_id = $_POST['karyawan_id'] ?? null;
            $tanggal     = $_POST['tanggal_tambahan'] ?? null;
            $jenis       = $_POST['jenis_tambahan'] ?? null;
            $nominal     = $_POST['nominal_tambahan'] ?? 0;
            $keterangan  = $_POST['keterangan_tambahan'] ?? null;

            if ($karyawan_id && $tanggal && $jenis && $nominal > 0) {

                $bulan = date('Y-m-01', strtotime($tanggal));

                $stmt = $pdo->prepare("
                    INSERT INTO gaji_tambahan
                    (karyawan_id, bulan, tanggal, jenis, jumlah, keterangan, created_by)
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                ");

                $stmt->execute([
                    $karyawan_id,
                    $bulan,
                    $tanggal,
                    $jenis,
                    $nominal,
                    $keterangan,
                    $_SESSION['user_id']
                ]);

                header("Location: pengajuan.php?success_tambahan=1");
                exit;
            }
        }
        if (isset($_POST['edit_gaji_tambahan'])) {

            $id   = $_POST['id_gaji_tambahan'];
            $tgl  = $_POST['tanggal_edit'];
            $jenis = $_POST['jenis_edit'];
            $jumlah = $_POST['jumlah_edit'];
            $ket  = $_POST['keterangan_edit'];

            $bulan = date('Y-m-01', strtotime($tgl));

            $stmt = $pdo->prepare("
                UPDATE gaji_tambahan
                SET tanggal=?, bulan=?, jenis=?, jumlah=?, keterangan=?
                WHERE id=?
            ");

            $stmt->execute([$tgl, $bulan, $jenis, $jumlah, $ket, $id]);

            header("Location: pengajuan.php?update_tambahan=1");


            exit;
        }
        if (isset($_POST['hapus_gaji_tambahan'])) {

            $id = $_POST['id_gaji_tambahan'];

            $stmt = $pdo->prepare("DELETE FROM gaji_tambahan WHERE id=?");
            $stmt->execute([$id]);

            header("Location: pengajuan.php?hapus_tambahan=1");
            exit;
        }



    }

    // Ambil data lembur pending - dengan error handling
    $lembur_pending = [];
    try {
        $stmt = $pdo->query("SELECT 1 FROM lembur LIMIT 1");
        $stmt = $pdo->query("
            SELECT l.*, k.nik, k.nama_lengkap, k.jabatan, k.telepon, k.gaji_pokok
            FROM lembur l 
            JOIN karyawan k ON l.karyawan_id = k.id 
            WHERE l.status = 'pending' 
            ORDER BY l.tanggal_pengajuan DESC
        ");
        $lembur_pending = $stmt->fetchAll();
    } catch (Exception $e) {
        // Tabel lembur belum ada, biarkan array kosong
    }

    // Ambil riwayat lembur - dengan error handling
    $riwayat_lembur = [];
    try {
        $stmt = $pdo->query("
            SELECT l.*, k.nik, k.nama_lengkap, k.jabatan, a.nama_lengkap as admin_name
            FROM lembur l 
            JOIN karyawan k ON l.karyawan_id = k.id 
            LEFT JOIN admin a ON l.disetujui_oleh = a.id
            WHERE l.status != 'pending' 
            ORDER BY l.tanggal_disetujui DESC, l.tanggal_pengajuan DESC
            LIMIT 30
        ");
        $riwayat_lembur = $stmt->fetchAll();
    } catch (Exception $e) {
        // Tabel lembur belum ada, biarkan array kosong
    }

    // Ambil data karyawan untuk dropdown gaji manual
    $stmt = $pdo->query("SELECT id, nik, nama_lengkap, jabatan FROM karyawan WHERE status = 'aktif' ORDER BY nama_lengkap");
    $karyawan_list = $stmt->fetchAll();

    // Ambil riwayat gaji lembur manual - dengan error handling
    // Ambil riwayat lembur manual admin
    $riwayat_gaji_lembur = [];
    try {
        $stmt = $pdo->query("
            SELECT l.*, k.nik, k.nama_lengkap, a.nama_lengkap as admin_name
            FROM lembur l
            JOIN karyawan k ON l.karyawan_id = k.id
            LEFT JOIN admin a ON l.disetujui_oleh = a.id
            WHERE l.alasan = 'Input Manual Admin'
            ORDER BY l.tanggal_disetujui DESC
            LIMIT 20
        ");
        $riwayat_gaji_lembur = $stmt->fetchAll();
    } catch (Exception $e) {
        // tabel lembur belum ada
    }

    $kasbon_pending = [];
    try {
        $stmt = $pdo->query("
            SELECT ksb.*, k.nik, k.nama_lengkap, k.jabatan
            FROM kasbon ksb
            JOIN karyawan k ON ksb.karyawan_id = k.id
            WHERE ksb.status = 'pending'
            AND ksb.sumber = 'karyawan'
            ORDER BY ksb.tanggal_pengajuan DESC
        ");
        $kasbon_pending = $stmt->fetchAll();
    } catch (Exception $e) {}

    $riwayat_kasbon = [];
    try {
        $stmt = $pdo->query("
            SELECT 
                ksb.*,
                k.nik,
                k.nama_lengkap,
                a.nama_lengkap as admin_name
            FROM kasbon ksb
            JOIN karyawan k ON ksb.karyawan_id = k.id
            LEFT JOIN admin a ON ksb.disetujui_oleh = a.id
            WHERE ksb.status != 'pending'
            ORDER BY ksb.tanggal_disetujui DESC
            LIMIT 30
        ");
        $riwayat_kasbon = $stmt->fetchAll();
    } catch (Exception $e) {}


    $riwayat_kasbon_manual = $pdo->query("
        SELECT 
            ksb.*,
            k.nik,
            k.nama_lengkap
        FROM kasbon ksb
        JOIN karyawan k ON ksb.karyawan_id = k.id
        WHERE ksb.sumber = 'manual'
        ORDER BY ksb.tanggal_pengajuan DESC
    ")->fetchAll();

    $riwayat_gaji_tambahan = $pdo->query("
        SELECT gt.*, k.nik, k.nama_lengkap, a.nama_lengkap as admin_name
        FROM gaji_tambahan gt
        JOIN karyawan k ON gt.karyawan_id = k.id
        LEFT JOIN admin a ON gt.created_by = a.id
        ORDER BY gt.created_at DESC
    ")->fetchAll();



    // Fungsi untuk mengirim notifikasi izin
    function sendIzinNotification($izin_id, $status, $catatan_admin = '') {
        global $pdo;
        
        // Ambil data izin
        $stmt = $pdo->prepare("
            SELECT i.*, k.nama_lengkap, k.telepon 
            FROM izin i 
            JOIN karyawan k ON i.karyawan_id = k.id 
            WHERE i.id = ?
        ");
        $stmt->execute([$izin_id]);
        $izin = $stmt->fetch();
        
        if (!$izin || empty($izin['telepon'])) {
            return false;
        }
        
        // Format nomor telepon
        $telepon = formatPhoneNumber($izin['telepon']);
        if (empty($telepon)) {
            return false;
        }
        
        // Ambil pengaturan
        $settings = getSettings();
        $nama_instansi = $settings['nama_instansi'] ?? 'Perusahaan Kami';
        
        // Format pesan
        $tanggal_izin = date('d/m/Y', strtotime($izin['tanggal_izin']));
        $jenis_izin = ucfirst($izin['jenis_izin']);
        
        if ($status == 'disetujui') {
            $pesan = "✅ *PENGAJUAN IZIN DISETUJUI*\n\n";
            $pesan .= "Halo *" . $izin['nama_lengkap'] . "*,\n\n";
            $pesan .= "Pengajuan izin Anda telah *DISETUJUI*:\n\n";
            $pesan .= "🏢 *Perusahaan:* " . $nama_instansi . "\n";
            $pesan .= "📅 *Tanggal Izin:* " . $tanggal_izin . "\n";
            $pesan .= "📋 *Jenis Izin:* " . $jenis_izin . "\n";
            $pesan .= "✅ *Status:* Disetujui\n";
            
            if (!empty($catatan_admin)) {
                $pesan .= "📝 *Catatan Admin:* " . $catatan_admin . "\n\n";
            } else {
                $pesan .= "\n";
            }
            
            $pesan .= "Selamat beristirahat! 🏖️\n";
        } else {
            $pesan = "❌ *PENGAJUAN IZIN DITOLAK*\n\n";
            $pesan .= "Halo *" . $izin['nama_lengkap'] . "*,\n\n";
            $pesan .= "Pengajuan izin Anda telah *DITOLAK*:\n\n";
            $pesan .= "🏢 *Perusahaan:* " . $nama_instansi . "\n";
            $pesan .= "📅 *Tanggal Izin:* " . $tanggal_izin . "\n";
            $pesan .= "📋 *Jenis Izin:* " . $jenis_izin . "\n";
            $pesan .= "❌ *Status:* Ditolak\n";
            
            if (!empty($catatan_admin)) {
                $pesan .= "📝 *Alasan Penolakan:* " . $catatan_admin . "\n\n";
            } else {
                $pesan .= "\n";
            }
            
            $pesan .= "Silakan hubungi HR untuk informasi lebih lanjut.\n";
        }
        
        $pesan .= "_Pesan otomatis NSA_Project_";
        
        // Kirim notifikasi
        return sendWhatsAppMessage($telepon, $pesan);
    }

    // Fungsi untuk mengirim notifikasi lembur
    function sendLemburNotification($lembur_id, $status, $catatan_admin = '', $jam_lembur = 0, $tarif_lembur = 0) {
        global $pdo;
        
        try {
            // Ambil data lembur
            $stmt = $pdo->prepare("
                SELECT l.*, k.nama_lengkap, k.telepon 
                FROM lembur l 
                JOIN karyawan k ON l.karyawan_id = k.id 
                WHERE l.id = ?
            ");
            $stmt->execute([$lembur_id]);
            $lembur = $stmt->fetch();
            
            if (!$lembur || empty($lembur['telepon'])) {
                return false;
            }
            
            // Format nomor telepon
            $telepon = formatPhoneNumber($lembur['telepon']);
            if (empty($telepon)) {
                return false;
            }
            
            // Ambil pengaturan
            $settings = getSettings();
            $nama_instansi = $settings['nama_instansi'] ?? 'Perusahaan Kami';
            
            // Format pesan
            $tanggal_lembur = date('d/m/Y', strtotime($lembur['tanggal_lembur']));
            $waktu_mulai = date('H:i', strtotime($lembur['waktu_mulai']));
            $waktu_selesai = date('H:i', strtotime($lembur['waktu_selesai']));
            
            if ($status == 'disetujui') {
                $total_lembur = $jam_lembur * $tarif_lembur;
                
                $pesan = "✅ *PENGAJUAN LEMBUR DISETUJUI*\n\n";
                $pesan .= "Halo *" . $lembur['nama_lengkap'] . "*,\n\n";
                $pesan .= "Pengajuan lembur Anda telah *DISETUJUI*:\n\n";
                $pesan .= "🏢 *Perusahaan:* " . $nama_instansi . "\n";
                $pesan .= "📅 *Tanggal Lembur:* " . $tanggal_lembur . "\n";
                $pesan .= "⏰ *Waktu:* " . $waktu_mulai . " - " . $waktu_selesai . "\n";
                $pesan .= "⏱️ *Jam Lembur:* " . $jam_lembur . " jam\n";
                $pesan .= "💰 *Tarif/Jam:* Rp " . number_format($tarif_lembur, 0, ',', '.') . "\n";
                $pesan .= "💵 *Total Lembur:* Rp " . number_format($total_lembur, 0, ',', '.') . "\n";
                $pesan .= "✅ *Status:* Disetujui\n";
                
                if (!empty($catatan_admin)) {
                    $pesan .= "📝 *Catatan Admin:* " . $catatan_admin . "\n\n";
                } else {
                    $pesan .= "\n";
                }
                
                $pesan .= "Terima kasih atas dedikasi Anda! 💪\n";
            } else {
                $pesan = "❌ *PENGAJUAN LEMBUR DITOLAK*\n\n";
                $pesan .= "Halo *" . $lembur['nama_lengkap'] . "*,\n\n";
                $pesan .= "Pengajuan lembur Anda telah *DITOLAK*:\n\n";
                $pesan .= "🏢 *Perusahaan:* " . $nama_instansi . "\n";
                $pesan .= "📅 *Tanggal Lembur:* " . $tanggal_lembur . "\n";
                $pesan .= "⏰ *Waktu:* " . $waktu_mulai . " - " . $waktu_selesai . "\n";
                $pesan .= "❌ *Status:* Ditolak\n";
                
                if (!empty($catatan_admin)) {
                    $pesan .= "📝 *Alasan Penolakan:* " . $catatan_admin . "\n\n";
                } else {
                    $pesan .= "\n";
                }
                
                $pesan .= "Silakan hubungi HR untuk informasi lebih lanjut.\n";
            }
            
            $pesan .= "_Pesan Otomatis NSA_Project_";
            
            // Kirim notifikasi
            return sendWhatsAppMessage($telepon, $pesan);
        } catch (Exception $e) {
            return false;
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
            .badge-pending { background: #ffc107; color: #000; }
            .badge-approved { background: #28a745; color: #fff; }
            .badge-rejected { background: #dc3545; color: #fff; }
            .badge-lembur { background: #17a2b8; color: #fff; }
            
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
            
            .table th {
                background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
                border-bottom: 2px solid #dee2e6;
                font-weight: 600;
            }
            
            .btn-approve {
                background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
                border: none;
                color: white;
            }
            
            .btn-reject {
                background: linear-gradient(135deg, #dc3545 0%, #c82333 100%);
                border: none;
                color: white;
            }
            
            .btn-lembur {
                background: linear-gradient(135deg, #17a2b8 0%, #138496 100%);
                border: none;
                color: white;
            }
            
            .status-badge {
                font-size: 0.75rem;
                padding: 0.35rem 0.65rem;
                border-radius: 50rem;
            }
            
            .modal-header {
                background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
                border-bottom: 2px solid #dee2e6;
            }
            
            .info-item {
                padding: 0.5rem 0;
                border-bottom: 1px solid #f1f1f1;
            }
            
            .info-item:last-child {
                border-bottom: none;
            }
            
            .notif-status {
                font-size: 0.7rem;
                padding: 0.2rem 0.4rem;
                border-radius: 4px;
                margin-left: 5px;
            }
            .notif-success { background: #d4edda; color: #155724; }
            .notif-failed { background: #f8d7da; color: #721c24; }
            
            .nav-tabs .nav-link {
                border: none;
                border-bottom: 3px solid transparent;
                font-weight: 500;
            }
            
            .nav-tabs .nav-link.active {
                border-bottom: 3px solid #0d6efd;
                color: #0d6efd;
                background: transparent;
            }
            
            .tab-content {
                padding: 1.5rem 0;
            }
            
            .alert-info-light {
                background-color: #e7f3ff;
                border-color: #b8daff;
                color: #004085;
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
                        <a class="nav-link active" href="pengajuan.php">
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
                                <li class="nav-item"><a class="nav-link" href="ubah-password.php">Ubah Password</a></li>
                                <li class="nav-item"><a class="nav-link" href="backup-data.php">Backup & Restart</a></li>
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
            <?php if (isset($_GET['success_gaji'])): ?>
                <div class="alert alert-success alert-dismissible fade show">
                    <i class="fas fa-check-circle me-2"></i>
                    Gaji lembur manual berhasil ditambahkan!
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <?php if (isset($_GET['success_kasbon'])): ?>
                <div class="alert alert-success alert-dismissible fade show">
                    <i class="fas fa-check-circle me-2"></i>
                    Kasbon berhasil ditambahkan!
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <div class="d-flex justify-content-between align-items-center mb-4">
                <div>
                    <h4 class="fw-bold text-dark mb-1"><?php echo $title; ?></h4>
                    <p class="text-muted mb-0">Kelola permintaan lembur, kasbon karyawan, dan gaji tambahan</p>
                </div>
                <div class="d-flex align-items-center">
                    <div class="me-3">
                    </div>
                    <div class="text-end">
                        <small class="text-muted d-block">Total Pending:</small>
                        <small class="fw-semibold"><?php echo count($lembur_pending) + count($kasbon_pending); ?> permintaan</small>
                    </div>
                </div>
            </div>

            <?php if (isset($error_lembur) && strpos($error_lembur, 'Tabel lembur belum tersedia') !== false): ?>
                <div class="alert alert-info-light alert-dismissible fade show">
                    <i class="fas fa-database me-2"></i>
                    <strong>Informasi:</strong> <?php echo $error_lembur; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <?php if (isset($error_gaji) && strpos($error_gaji, 'Tabel gaji_tambahan belum tersedia') !== false): ?>
                <div class="alert alert-info-light alert-dismissible fade show">
                    <i class="fas fa-database me-2"></i>
                    <strong>Informasi:</strong> <?php echo $error_gaji; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <?php if (isset($success)): ?>
                <div class="alert alert-success alert-dismissible fade show">
                    <i class="fas fa-check-circle me-2"></i><?php echo $success; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <?php if (isset($error) && strpos($error, 'Tabel') === false): ?>
                <div class="alert alert-danger alert-dismissible fade show">
                    <i class="fas fa-exclamation-circle me-2"></i><?php echo $error; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <?php if (isset($success_lembur)): ?>
                <div class="alert alert-success alert-dismissible fade show">
                    <i class="fas fa-check-circle me-2"></i><?php echo $success_lembur; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <?php if (isset($error_lembur) && strpos($error_lembur, 'Tabel') === false): ?>
                <div class="alert alert-danger alert-dismissible fade show">
                    <i class="fas fa-exclamation-circle me-2"></i><?php echo $error_lembur; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <?php if (isset($success_gaji)): ?>
                <div class="alert alert-success alert-dismissible fade show">
                    <i class="fas fa-check-circle me-2"></i><?php echo $success_gaji; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <?php if (isset($error_gaji) && strpos($error_gaji, 'Tabel') === false): ?>
                <div class="alert alert-danger alert-dismissible fade show">
                    <i class="fas fa-exclamation-circle me-2"></i><?php echo $error_gaji; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            <?php if (isset($_GET['kasbon']) && $_GET['kasbon']=='approve'): ?>
                <div class="alert alert-success alert-dismissible fade show">
                    <i class="fas fa-check-circle me-2"></i>
                    Kasbon berhasil diproses!
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            <?php if (isset($_GET['success_tambahan'])): ?>
            <div class="alert alert-success alert-dismissible fade show">
                <i class="fas fa-check-circle me-2"></i>
                Gaji tambahan berhasil ditambahkan!
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
            <?php endif; ?>
            <?php if (isset($_GET['update_tambahan'])): ?>
                <div class="alert alert-success">Data berhasil diupdate</div>
            <?php endif; ?>

            <?php if (isset($_GET['hapus_tambahan'])): ?>
                <div class="alert alert-danger">Data berhasil dihapus</div>
            <?php endif; ?>




            <!-- Tab Navigation -->
            <ul class="nav nav-tabs mb-4" id="myTab" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link active" id="pending-tab" data-bs-toggle="tab" data-bs-target="#pending" type="button" role="tab">
                        <i class="fas fa-clock me-1"></i>Menunggu Persetujuan
                        <span class="badge bg-warning ms-1"><?php echo count($lembur_pending) + count($kasbon_pending); ?></span>
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="history-tab" data-bs-toggle="tab" data-bs-target="#history" type="button" role="tab">
                        <i class="fas fa-history me-1"></i>Riwayat
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="gaji-tab" data-bs-toggle="tab" data-bs-target="#gaji" type="button" role="tab">
                        <i class="fas fa-money-bill-wave me-1"></i>Gaji Lembur Manual
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="kasbon-tab" data-bs-toggle="tab" data-bs-target="#kasbon" type="button" role="tab">
                        <i class="fas fa-money-bill-wave me-1"></i>Kasbon Manual
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="tambahan-tab" data-bs-toggle="tab" data-bs-target="#tambahan" type="button" role="tab">
                        <i class="fas fa-plus-circle me-1"></i>Gaji Tambahan
                    </button>
                </li>

            </ul>

            <div class="tab-content" id="myTabContent">
                <!-- Tab Pending -->
                <div class="tab-pane fade show active" id="pending" role="tabpanel">
                    <div class="row">
                        <!-- Permintaan Lembur Pending -->
                        <div class="col-md-6">
                            <div class="card">
                                <div class="card-header">
                                    <h5 class="card-title mb-0">
                                        <i class="fas fa-clock me-2"></i>Permintaan Lembur
                                        <span class="badge bg-warning ms-2"><?php echo count($lembur_pending); ?></span>
                                    </h5>
                                </div>
                                <div class="card-body">
                                    <?php if (empty($lembur_pending)): ?>
                                        <div class="text-center py-4">
                                            <?php if (isset($error_lembur) && strpos($error_lembur, 'Tabel lembur belum tersedia') !== false): ?>
                                                <i class="fas fa-database fa-3x mb-3 text-info"></i>
                                                <p class="text-muted">Tabel lembur belum tersedia</p>
                                                <a href="javascript:void(0)" class="btn btn-sm btn-info mt-2 show-sql-instructions">
                                                    <i class="fas fa-code me-1"></i>Lihat SQL untuk Membuat Tabel
                                                </a>
                                            <?php else: ?>
                                                <i class="fas fa-check-circle fa-3x mb-3 text-success"></i>
                                                <p>Tidak ada permintaan lembur yang menunggu</p>
                                            <?php endif; ?>
                                        </div>
                                    <?php else: ?>
                                        <div class="table-responsive">
                                            <table class="table table-striped table-hover">
                                                <thead>
                                                    <tr>
                                                        <th>Nama Karyawan</th>
                                                        <th>Tanggal</th>
                                                        <th>Waktu</th>
                                                        <th>Aksi</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <?php foreach ($lembur_pending as $lembur): ?>
                                                        <tr>
                                                            <td>
                                                                <div class="fw-semibold"><?php echo htmlspecialchars($lembur['nama_lengkap']); ?></div>
                                                                <small class="text-muted"><?php echo $lembur['nik']; ?> • <?php echo $lembur['jabatan']; ?></small>
                                                            </td>
                                                            <td>
                                                                <div><?php echo date('d/m/Y', strtotime($lembur['tanggal_lembur'])); ?></div>
                                                                <small class="text-muted"><?php echo date('H:i', strtotime($lembur['tanggal_pengajuan'])); ?></small>
                                                            </td>
                                                            <td>
                                                                <div><?php echo date('H:i', strtotime($lembur['waktu_mulai'])); ?> - <?php echo date('H:i', strtotime($lembur['waktu_selesai'])); ?></div>
                                                                <small class="text-muted"><?php echo $lembur['durasi_jam']; ?> jam</small>
                                                            </td>
                                                            <td>
                                                                <div class="btn-group btn-group-sm">
                                                                    <button class="btn btn-outline-warning" data-bs-toggle="modal" data-bs-target="#detailLemburModal<?php echo $lembur['id']; ?>">
                                                                        <i class="fas fa-eye"></i> Detail
                                                                    </button>
                                                                </div>
                                                            </td>
                                                        </tr>

                                                        <!-- Modal Detail Lembur -->
                                                        <div class="modal fade" id="detailLemburModal<?php echo $lembur['id']; ?>" tabindex="-1">
                                                            <div class="modal-dialog modal-lg">
                                                                <div class="modal-content">
                                                                    <div class="modal-header">
                                                                        <h5 class="modal-title">
                                                                            <i class="fas fa-clock me-2"></i>Detail Permintaan Lembur
                                                                        </h5>
                                                                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                                    </div>
                                                                    <form method="POST">
                                                                        <input type="hidden" name="lembur_id" value="<?php echo $lembur['id']; ?>">
                                                                        <input type="hidden" name="aksi_lembur" value="1">
                                                                        
                                                                        <div class="modal-body">
                                                                            <div class="row">
                                                                                <div class="col-md-6">
                                                                                    <div class="info-item">
                                                                                        <strong>Nama Karyawan:</strong><br>
                                                                                        <?php echo $lembur['nama_lengkap']; ?>
                                                                                    </div>
                                                                                    <div class="info-item">
                                                                                        <strong>NIK:</strong><br>
                                                                                        <?php echo $lembur['nik']; ?>
                                                                                    </div>
                                                                                    <div class="info-item">
                                                                                        <strong>Jabatan:</strong><br>
                                                                                        <?php echo $lembur['jabatan']; ?>
                                                                                    </div>
                                                                                </div>
                                                                                <div class="col-md-6">
                                                                                    <div class="info-item">
                                                                                        <strong>Gaji Pokok:</strong><br>
                                                                                        Rp <?php echo number_format($lembur['gaji_pokok'] ?? 0, 0, ',', '.'); ?>
                                                                                    </div>
                                                                                    <div class="info-item">
                                                                                        <strong>Tanggal Lembur:</strong><br>
                                                                                        <?php echo date('d/m/Y', strtotime($lembur['tanggal_lembur'])); ?>
                                                                                    </div>
                                                                                    <div class="info-item">
                                                                                        <strong>Tanggal Pengajuan:</strong><br>
                                                                                        <?php echo date('d/m/Y H:i', strtotime($lembur['tanggal_pengajuan'])); ?>
                                                                                    </div>
                                                                                </div>
                                                                            </div>
                                                                            
                                                                            <div class="row mt-2">
                                                                                <div class="col-md-6">
                                                                                    <div class="info-item">
                                                                                        <strong>Waktu Mulai:</strong><br>
                                                                                        <?php echo date('H:i', strtotime($lembur['waktu_mulai'])); ?>
                                                                                    </div>
                                                                                </div>
                                                                                <div class="col-md-6">
                                                                                    <div class="info-item">
                                                                                        <strong>Waktu Selesai:</strong><br>
                                                                                        <?php echo date('H:i', strtotime($lembur['waktu_selesai'])); ?>
                                                                                    </div>
                                                                                </div>
                                                                            </div>
                                                                            
                                                                            <div class="info-item">
                                                                                <strong>Durasi Lembur:</strong><br>
                                                                                <span class="badge bg-warning"><?php echo $lembur['durasi_jam']; ?> jam</span>
                                                                            </div>
                                                                            
                                                                            <div class="info-item mt-3">
                                                                                <strong>Alasan Lembur:</strong><br>
                                                                                <div class="alert alert-light mt-2">
                                                                                    <?php echo nl2br(htmlspecialchars($lembur['alasan'])); ?>
                                                                                </div>
                                                                            </div>
                                                                            
                                                                            <div class="row mt-3">
                                                                                <div class="col-md-6">
                                                                                    <div class="info-item">
                                                                                        <label for="jam_lembur<?php echo $lembur['id']; ?>" class="form-label fw-semibold">Jam Lembur (Disetujui):</label>
                                                                                        <input type="number" class="form-control" id="jam_lembur<?php echo $lembur['id']; ?>" name="jam_lembur" value="<?php echo $lembur['durasi_jam']; ?>" step="0.5" min="0.5" max="12" required>
                                                                                        <small class="text-muted">Isi jumlah jam lembur yang disetujui</small>
                                                                                    </div>
                                                                                </div>
                                                                                <div class="col-md-6">
                                                                                    <div class="info-item">
                                                                                        <label for="tarif_lembur<?php echo $lembur['id']; ?>" class="form-label fw-semibold">Tarif per Jam:</label>
                                                                                        <?php
                                                                                        // Hitung tarif default: 1/173 dari gaji pokok
                                                                                        $tarif_default = $lembur['gaji_pokok'] ? ceil($lembur['gaji_pokok'] / 173) : 20000;
                                                                                        ?>
                                                                                        <input type="number" class="form-control" id="tarif_lembur<?php echo $lembur['id']; ?>" name="tarif_lembur" value="<?php echo $tarif_default; ?>" min="1000" required>
                                                                                        <small class="text-muted">Tarif default: 1/173 dari gaji pokok</small>
                                                                                    </div>
                                                                                </div>
                                                                            </div>
                                                                            
                                                                            <div class="info-item mt-3">
                                                                                <label for="catatan_admin_lembur<?php echo $lembur['id']; ?>" class="form-label fw-semibold">Catatan Admin:</label>
                                                                                <textarea class="form-control" id="catatan_admin_lembur<?php echo $lembur['id']; ?>" name="catatan_admin_lembur" rows="3" placeholder="Berikan catatan untuk persetujuan/penolakan..."></textarea>
                                                                                <small class="text-muted">Catatan ini akan dikirim ke karyawan via WhatsApp</small>
                                                                            </div>
                                                                        </div>
                                                                        <div class="modal-footer">
                                                                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                                                                                <i class="fas fa-times me-1"></i>Batal
                                                                            </button>
                                                                            <button type="submit" name="status_lembur" value="ditolak" class="btn btn-reject">
                                                                                <i class="fas fa-times me-1"></i>Tolak Lembur
                                                                            </button>
                                                                            <button type="submit" name="status_lembur" value="disetujui" class="btn btn-lembur">
                                                                                <i class="fas fa-check me-1"></i>Setujui Lembur
                                                                            </button>
                                                                        </div>
                                                                    </form>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    <?php endforeach; ?>
                                                </tbody>
                                            </table>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        <!-- Permintaan Kasbon Pending -->
                        <div class="col-md-6">
                            <div class="card">
                                <div class="card-header">
                                    <h5 class="card-title mb-0">
                                        <i class="fas fa-wallet me-2"></i>Permintaan Kasbon
                                        <span class="badge bg-warning ms-2"><?php echo count($kasbon_pending); ?></span>
                                    </h5>
                                </div>
                                <div class="card-body">

                                    <?php if (empty($kasbon_pending)): ?>
                                        <div class="text-center text-muted py-4">
                                            <i class="fas fa-check-circle fa-3x mb-3 text-success"></i>
                                            <p>Tidak ada permintaan kasbon yang menunggu</p>
                                        </div>
                                    <?php else: ?>

                                    <div class="table-responsive">
                                        <table class="table table-striped table-hover">
                                            <thead>
                                                <tr>
                                                    <th>Nama Karyawan</th>
                                                    <th>Tanggal</th>
                                                    <th>Nominal</th>
                                                    <th>Keperluan</th>
                                                    <th>Aksi</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($kasbon_pending as $kasbon): ?>
                                                    <tr>
                                                        <td>
                                                            <div class="fw-semibold">
                                                                <?php echo htmlspecialchars($kasbon['nama_lengkap']); ?>
                                                            </div>
                                                            <small class="text-muted">
                                                                <?php echo $kasbon['nik']; ?> • <?php echo $kasbon['jabatan']; ?>
                                                            </small>
                                                        </td>

                                                        <td>
                                                            <div><?php echo date('d/m/Y', strtotime($kasbon['tanggal_pengajuan'])); ?></div>
                                                        </td>

                                                        <td>
                                                            <span class="badge bg-info">
                                                                Rp <?php echo number_format($kasbon['nominal'], 0, ',', '.'); ?>
                                                            </span>
                                                        </td>

                                                        <td>
                                                            <?php if ($kasbon['keperluan']): ?>
                                                                <small>
                                                                    <?php echo htmlspecialchars($kasbon['keperluan']); ?>
                                                                </small>
                                                            <?php else: ?>
                                                                <span class="text-muted">-</span>
                                                            <?php endif; ?>
                                                        </td>

                                                        <td>
                                                            <div class="btn-group btn-group-sm">
                                                                <button class="btn btn-outline-primary"
                                                                    data-bs-toggle="modal"
                                                                    data-bs-target="#kasbonModal<?php echo $kasbon['id']; ?>">
                                                                    <i class="fas fa-eye"></i> Detail
                                                                </button>
                                                            </div>
                                                        </td>
                                                    </tr>

                                                    <!-- MODAL DETAIL KASBON -->
                                                    <div class="modal fade" id="kasbonModal<?php echo $kasbon['id']; ?>" tabindex="-1">
                                                        <div class="modal-dialog modal-lg">
                                                            <div class="modal-content">
                                                                <div class="modal-header">
                                                                    <h5 class="modal-title">
                                                                        <i class="fas fa-wallet me-2"></i>Detail Kasbon
                                                                    </h5>
                                                                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                                </div>

                                                                <form method="POST">
                                                                    <input type="hidden" name="kasbon_id" value="<?php echo $kasbon['id']; ?>">
                                                                    <input type="hidden" name="aksi_kasbon" value="1">

                                                                    <div class="modal-body">

                                                                        <div class="row">
                                                                            <div class="col-md-6">
                                                                                <div class="info-item">
                                                                                    <strong>Nama:</strong><br>
                                                                                    <?php echo $kasbon['nama_lengkap']; ?>
                                                                                </div>
                                                                                <div class="info-item">
                                                                                    <strong>NIK:</strong><br>
                                                                                    <?php echo $kasbon['nik']; ?>
                                                                                </div>
                                                                                <div class="info-item">
                                                                                    <strong>Jabatan:</strong><br>
                                                                                    <?php echo $kasbon['jabatan']; ?>
                                                                                </div>
                                                                            </div>

                                                                            <div class="col-md-6">
                                                                                <div class="info-item">
                                                                                    <strong>Tanggal Pengajuan:</strong><br>
                                                                                    <?php echo date('d/m/Y', strtotime($kasbon['tanggal_pengajuan'])); ?>
                                                                                </div>
                                                                                <div class="info-item">
                                                                                    <strong>Nominal:</strong><br>
                                                                                    Rp <?php echo number_format($kasbon['nominal'], 0, ',', '.'); ?>
                                                                                </div>
                                                                            </div>
                                                                        </div>

                                                                        <div class="info-item mt-3">
                                                                            <strong>Keperluan:</strong>
                                                                            <div class="alert alert-light mt-2">
                                                                                <?php echo nl2br(htmlspecialchars($kasbon['keperluan'] ?? '-')); ?>
                                                                            </div>
                                                                        </div>

                                                                        <div class="info-item mt-3">
                                                                            <label class="form-label fw-semibold">Catatan Admin:</label>
                                                                            <textarea class="form-control" name="catatan_admin" rows="3"
                                                                                placeholder="Isi catatan jika perlu..."></textarea>
                                                                        </div>

                                                                    </div>

                                                                    <div class="modal-footer">
                                                                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                                                                            Batal
                                                                        </button>

                                                                        <button type="submit" name="status_kasbon" value="ditolak"
                                                                            class="btn btn-danger">
                                                                            Tolak
                                                                        </button>

                                                                        <button type="submit" name="status_kasbon" value="disetujui"
                                                                            class="btn btn-success">
                                                                            Setujui
                                                                        </button>
                                                                    </div>
                                                                </form>

                                                            </div>
                                                        </div>
                                                    </div>

                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>

                                    <?php endif; ?>

                                </div>
                            </div>
                        </div>

                    </div>
                </div>

                            <!-- Tab History -->
                <div class="tab-pane fade" id="history" role="tabpanel">
                    <div class="row">

                        <!-- ================= RIWAYAT LEMBUR ================= -->
                        <div class="col-md-6">
                            <div class="card">
                                <div class="card-header">
                                    <h5 class="card-title mb-0">
                                        <i class="fas fa-clock me-2"></i>Riwayat Lembur
                                    </h5>
                                </div>
                                <div class="card-body">

                                    <?php if (empty($riwayat_lembur)): ?>
                                        <div class="text-center py-4">
                                            <i class="fas fa-inbox fa-2x mb-2"></i><br>
                                            <p>Belum ada riwayat lembur</p>
                                        </div>
                                    <?php else: ?>

                                        <div class="table-responsive">
                                            <table class="table table-striped table-hover">
                                                <thead>
                                                    <tr>
                                                        <th>Nama Karyawan</th>
                                                        <th>Tanggal</th>
                                                        <th>Jam</th>
                                                        <th>Status</th>
                                                        <th>Aksi</th>
                                                    </tr>
                                                </thead>
                                                <tbody>

                                                    <?php foreach ($riwayat_lembur as $lembur): ?>
                                                        <tr>
                                                            <td>
                                                                <div class="fw-semibold"><?= htmlspecialchars($lembur['nama_lengkap']); ?></div>
                                                                <small class="text-muted"><?= $lembur['nik']; ?></small>
                                                            </td>
                                                            <td>
                                                                <div><?= date('d/m/Y', strtotime($lembur['tanggal_lembur'])); ?></div>
                                                                <small class="text-muted"><?= $lembur['tanggal_disetujui'] ? date('H:i', strtotime($lembur['tanggal_disetujui'])) : '-'; ?></small>
                                                            </td>
                                                            <td>
                                                                <div><?= $lembur['jam_lembur']; ?> jam</div>
                                                                <small class="text-muted"><?= $lembur['tarif_lembur'] ? 'Rp '.number_format($lembur['tarif_lembur'],0,',','.') : ''; ?></small>
                                                            </td>
                                                            <td>
                                                                <?php if ($lembur['status']=='disetujui'): ?>
                                                                    <span class="badge badge-approved status-badge">Disetujui</span>
                                                                <?php else: ?>
                                                                    <span class="badge badge-rejected status-badge">Ditolak</span>
                                                                <?php endif; ?>
                                                            </td>
                                                            <td>
                                                                <button class="btn btn-sm btn-outline-info"
                                                                    data-bs-toggle="modal"
                                                                    data-bs-target="#riwayatLemburModal<?= $lembur['id']; ?>">
                                                                    Detail
                                                                </button>
                                                            </td>
                                                        </tr>
                                                    <?php endforeach; ?>

                                                </tbody>
                                            </table>
                                        </div>

                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

                        <!-- ================= RIWAYAT KASBON ================= -->
                        <div class="col-md-6">
                            <div class="card">
                                <div class="card-header">
                                    <h5 class="card-title mb-0">
                                        <i class="fas fa-wallet me-2"></i>Riwayat Kasbon
                                    </h5>
                                </div>
                                <div class="card-body">

                                    <?php if (empty($riwayat_kasbon)): ?>
                                        <div class="text-center py-4">
                                            <p>Belum ada riwayat kasbon</p>
                                        </div>
                                    <?php else: ?>

                                        <div class="table-responsive">
                                            <table class="table table-striped table-hover">
                                                <thead>
                                                    <tr>
                                                        <th>Nama Karyawan</th>
                                                        <th>Tanggal</th>
                                                        <th>Nominal</th>
                                                        <th>Status</th>
                                                        <th>Aksi</th>
                                                    </tr>
                                                </thead>
                                                <tbody>

                                                    <?php foreach ($riwayat_kasbon as $kasbon): ?>
                                                        <tr>
                                                            <td><?= htmlspecialchars($kasbon['nama_lengkap']); ?><br><small><?= $kasbon['nik']; ?></small></td>
                                                            <td><?= date('d/m/Y', strtotime($kasbon['tanggal_pengajuan'])); ?></td>
                                                            <td>Rp <?= number_format($kasbon['nominal'],0,',','.'); ?></td>
                                                            <td><?= ucfirst($kasbon['status']); ?></td>
                                                            <td>
                                                                <button class="btn btn-sm btn-outline-info"
                                                                    data-bs-toggle="modal"
                                                                    data-bs-target="#riwayatKasbonModal<?= $kasbon['id']; ?>">
                                                                    Detail
                                                                </button>
                                                            </td>
                                                        </tr>
                                                    <?php endforeach; ?>

                                                </tbody>
                                            </table>
                                        </div>

                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

                    </div>
                </div>

                <!-- ================= MODAL LEMBUR ================= -->
                <?php foreach ($riwayat_lembur as $lembur): ?>
                    <div class="modal fade" id="riwayatLemburModal<?= $lembur['id']; ?>" tabindex="-1">
                        <div class="modal-dialog modal-lg">
                          <div class="modal-content">
                              <div class="modal-header">
                                  <h5 class="modal-title">
                                      <i class="fas fa-info-circle me-2"></i>Detail Riwayat Lembur
                                  </h5>
                                  <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                              </div>
                              <div class="modal-body">
                                  <div class="row">
                                      <div class="col-md-6">
                                          <div class="info-item">
                                              <strong>Nama Karyawan:</strong><br>
                                              <?php echo $lembur['nama_lengkap']; ?>
                                          </div>
                                          <div class="info-item">
                                              <strong>NIK:</strong><br>
                                              <?php echo $lembur['nik']; ?>
                                          </div>
                                          <div class="info-item">
                                              <strong>Jabatan:</strong><br>
                                              <?php echo $lembur['jabatan']; ?>
                                          </div>
                                      </div>
                                      <div class="col-md-6">
                                          <div class="info-item">
                                              <strong>Tanggal Lembur:</strong><br>
                                              <?php echo date('d/m/Y', strtotime($lembur['tanggal_lembur'])); ?>
                                          </div>
                                          <div class="info-item">
                                              <strong>Status:</strong><br>
                                              <?php if ($lembur['status'] == 'disetujui'): ?>
                                                  <span class="badge badge-approved status-badge">
                                                      <i class="fas fa-check me-1"></i>Disetujui
                                                  </span>
                                              <?php else: ?>
                                                  <span class="badge badge-rejected status-badge">
                                                      <i class="fas fa-times me-1"></i>Ditolak
                                                  </span>
                                              <?php endif; ?>
                                          </div>
                                          <div class="info-item">
                                              <strong>Waktu:</strong><br>
                                              <?php echo date('H:i', strtotime($lembur['waktu_mulai'])); ?> - <?php echo date('H:i', strtotime($lembur['waktu_selesai'])); ?>
                                          </div>
                                      </div>
                                  </div>
                                            
                                  <?php if ($lembur['status'] == 'disetujui'): ?>
                                      <div class="row mt-3">
                                          <div class="col-md-6">
                                              <div class="info-item">
                                                  <strong>Jam Lembur (Disetujui):</strong><br>
                                                  <?php echo $lembur['jam_lembur']; ?> jam
                                              </div>
                                          </div>
                                          <div class="col-md-6">
                                              <div class="info-item">
                                                  <strong>Tarif per Jam:</strong><br>
                                                  Rp <?php echo number_format($lembur['tarif_lembur'], 0, ',', '.'); ?>
                                              </div>
                                          </div>
                                      </div>

                                      <div class="info-item">
                                          <strong>Total Lembur:</strong><br>
                                          <h5 class="text-success">Rp <?php echo number_format($lembur['jam_lembur'] * $lembur['tarif_lembur'], 0, ',', '.'); ?></h5>
                                      </div>
                                  <?php endif; ?>
                                
                                  <div class="info-item mt-3">
                                      <strong>Alasan Lembur:</strong><br>
                                      <div class="alert alert-light mt-2">
                                          <?php echo nl2br(htmlspecialchars($lembur['alasan'])); ?>
                                      </div>
                                  </div>
                                
                                  <?php if ($lembur['catatan_admin']): ?>
                                      <div class="info-item">
                                          <strong>Catatan Admin:</strong><br>
                                          <div class="alert alert-info mt-2">
                                              <?php echo nl2br(htmlspecialchars($lembur['catatan_admin'])); ?>
                                          </div>
                                      </div>
                                  <?php endif; ?>
                                
                                  <div class="row mt-3">
                                      <div class="col-md-6">
                                          <div class="info-item">
                                              <strong>Disetujui Oleh:</strong><br>
                                              <?php echo $lembur['admin_name'] ?? '-'; ?>
                                          </div>
                                      </div>
                                      <div class="col-md-6">
                                          <div class="info-item">
                                              <strong>Tanggal Disetujui:</strong><br>
                                              <?php echo $lembur['tanggal_disetujui'] ? date('d/m/Y H:i', strtotime($lembur['tanggal_disetujui'])) : '-'; ?>
                                          </div>
                                      </div>
                                  </div>
                              </div>
                           </div>
                        </div>
                    </div>
                <?php endforeach; ?>

                <!-- ================= MODAL KASBON ================= -->
                <?php foreach ($riwayat_kasbon as $kasbon): ?>
                    <div class="modal fade" id="riwayatKasbonModal<?= $kasbon['id']; ?>" tabindex="-1">
                         <div class="modal-dialog modal-lg">
                          <div class="modal-content">
                              <div class="modal-header">
                                  <h5 class="modal-title">
                                      <i class="fas fa-wallet me-2"></i>Detail Riwayat Kasbon
                                  </h5>
                                  <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                              </div>                    
                              <div class="modal-body">                  
                                  <div class="row">
                                      <div class="col-md-6">
                                          <div class="info-item">
                                              <strong>Nama:</strong><br>
                                              <?php echo $kasbon['nama_lengkap']; ?>
                                          </div>
                                          <div class="info-item">
                                              <strong>NIK:</strong><br>
                                              <?php echo $kasbon['nik']; ?>
                                          </div>
                                      </div>                    
                                      <div class="col-md-6">
                                          <div class="info-item">
                                              <strong>Tanggal Pengajuan:</strong><br>
                                              <?php echo date('d/m/Y', strtotime($kasbon['tanggal_pengajuan'])); ?>
                                          </div>
                                          <div class="info-item">
                                              <strong>Tanggal Disetujui:</strong><br>
                                              <?php echo $kasbon['tanggal_disetujui'] 
                                                  ? date('d/m/Y H:i', strtotime($kasbon['tanggal_disetujui'])) 
                                                  : '-'; ?>
                                          </div>
                                      </div>
                                  </div>                    
                                  <div class="info-item mt-3">
                                      <strong>Nominal:</strong><br>
                                      <h5 class="text-success">
                                          Rp <?php echo number_format($kasbon['nominal'], 0, ',', '.'); ?>
                                      </h5>
                                  </div>                    
                                  <div class="info-item">
                                      <strong>Status:</strong><br>
                                      <?php if ($kasbon['status'] == 'disetujui'): ?>
                                          <span class="badge badge-approved status-badge">Disetujui</span>
                                      <?php else: ?>
                                          <span class="badge badge-rejected status-badge">Ditolak</span>
                                      <?php endif; ?>
                                  </div>                    
                                  <div class="info-item mt-3">
                                      <strong>Keperluan:</strong><br>
                                      <div class="alert alert-light mt-2">
                                          <?php echo nl2br(htmlspecialchars($kasbon['keperluan'] ?? '-')); ?>
                                      </div>
                                  </div>                    
                                  <!-- CATATAN ADMIN -->
                                  <div class="info-item mt-3">
                                      <strong>Catatan Admin:</strong><br>
                                      <div class="alert alert-info mt-2">
                                          <?php echo !empty($kasbon['catatan_admin']) 
                                              ? nl2br(htmlspecialchars($kasbon['catatan_admin'])) 
                                              : '-'; ?>
                                      </div>
                                  </div>                    
                                  <div class="info-item">
                                      <strong>Disetujui Oleh:</strong><br>
                                      <?php echo $kasbon['admin_name'] ?? '-'; ?>
                                  </div>                    
                              </div>                    
                          </div>
                        </div>
                    </div>
                <?php endforeach; ?>

                <!-- Tab Gaji Lembur Manual -->
                <div class="tab-pane fade" id="gaji" role="tabpanel">
                    <div class="row">

                        <!-- Form Tambah Gaji Lembur Manual -->
                        <div class="col-md-6">
                            <div class="card">
                                <div class="card-header">
                                    <h5 class="card-title mb-0">
                                        <i class="fas fa-plus-circle me-2"></i>Tambah Gaji Lembur Manual
                                    </h5>
                                </div>
                                <div class="card-body">
                                    <?php if (isset($error_gaji) && strpos($error_gaji, 'Tabel gaji_tambahan belum tersedia') !== false): ?>
                                        <div class="alert alert-info-light mb-4">
                                            <i class="fas fa-database me-2"></i>
                                            <strong>Informasi:</strong> <?php echo $error_gaji; ?>
                                            <a href="javascript:void(0)" class="btn btn-sm btn-info mt-2 d-block show-sql-instructions">
                                                <i class="fas fa-code me-1"></i>Lihat SQL untuk Membuat Tabel
                                            </a>
                                        </div>
                                    <?php endif; ?>
                                    
                                    <form method="POST">
                                        <div class="mb-3">
                                            <label for="karyawan_id" class="form-label">Pilih Karyawan:</label>
                                            <select class="form-select" id="karyawan_id" name="karyawan_id" required>
                                                <option value="">-- Pilih Karyawan --</option>
                                                <?php foreach ($karyawan_list as $karyawan): ?>
                                                    <option value="<?php echo $karyawan['id']; ?>">
                                                        <?php echo htmlspecialchars($karyawan['nama_lengkap']); ?> (<?php echo $karyawan['nik']; ?>)
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        
                                        <div class="mb-3">
                                            <label for="tanggal_lembur" class="form-label">Tanggal Lembur:</label>
                                            <input type="date" class="form-control" id="tanggal_lembur" name="tanggal_lembur" min="<?php echo date('Y-m-d'); ?>" required>
                                        </div>
                                        
                                        <div class="row mb-3">
                                            <div class="col-md-6">
                                                <label for="jam_lembur_manual" class="form-label">Jam Lembur:</label>
                                                <input type="number" class="form-control" id="jam_lembur_manual" name="jam_lembur_manual" step="0.5" min="0.5" max="100" required>
                                                <small class="text-muted">Isi jumlah jam lembur</small>
                                            </div>
                                            <div class="col-md-6">
                                                <label for="tarif_lembur_manual" class="form-label">Tarif per Jam:</label>
                                                <input type="number" class="form-control" id="tarif_lembur_manual" name="tarif_lembur_manual" min="1000" value="15000" required>
                                                <small class="text-muted">Masukkan tarif lembur per jam</small>
                                            </div>
                                        </div>
                                        
                                        <div class="mb-3">
                                            <label for="keterangan_lembur" class="form-label">Keterangan:</label>
                                            <textarea class="form-control" id="keterangan_lembur" name="keterangan_lembur" rows="3" placeholder="Contoh: Lembur proyek akhir bulan, lembur tambahan shift, dll."></textarea>
                                        </div>
                                        
                                        <div class="d-grid">
                                            <button type="submit" name="tambah_gaji_lembur" class="btn btn-lembur btn-lg">
                                                <i class="fas fa-plus me-2"></i>Tambah Gaji Lembur
                                            </button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>

                        <!-- Riwayat Gaji Lembur Manual -->
                        <div class="col-md-6">
                            <div class="card">
                                <div class="card-header">
                                    <h5 class="card-title mb-0">
                                        <i class="fas fa-history me-2"></i>Riwayat Gaji Lembur Manual
                                    </h5>
                                </div>
                                <div class="card-body">

                                    <?php if (empty($riwayat_gaji_lembur)): ?>
                                        <div class="text-center py-4">
                                            <p>Belum ada riwayat gaji lembur manual</p>
                                        </div>
                                    <?php else: ?>

                                        <div class="table-responsive">
                                            <table class="table table-striped table-hover">
                                                <thead>
                                                    <tr>
                                                        <th>Nama Karyawan</th>
                                                        <th>Bulan</th>
                                                        <th>Jumlah</th>
                                                        <th>Aksi</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <?php foreach ($riwayat_gaji_lembur as $gaji): ?>
                                                        <tr>
                                                            <td>
                                                                <div class="fw-semibold"><?php echo htmlspecialchars($gaji['nama_lengkap']); ?></div>
                                                                <small class="text-muted"><?php echo $gaji['nik']; ?></small>
                                                            </td>
                                                            <td><?php echo date('d/m/Y', strtotime($gaji['tanggal_lembur'])); ?></td>
                                                            <td>
                                                                <div class="fw-semibold text-success">
                                                                    Rp <?php echo number_format($gaji['jam_lembur'] * $gaji['tarif_lembur'], 0, ',', '.'); ?>
                                                                </div>
                                                            </td>
                                                            <td>
                                                                <button class="btn btn-sm btn-outline-info"
                                                                    data-bs-toggle="modal"
                                                                    data-bs-target="#detailGajiModal<?php echo $gaji['id']; ?>">
                                                                    <i class="fas fa-info-circle"></i> Detail
                                                                </button>
                                                            </td>
                                                        </tr>
                                                    <?php endforeach; ?>
                                                </tbody>
                                            </table>
                                        </div>

                                    <?php endif; ?>

                                </div>
                            </div>
                        </div>

                    </div>
                </div>

                <!-- MODAL DIPINDAH KE SINI (DI LUAR TABLE) -->
                <?php foreach ($riwayat_gaji_lembur as $gaji): ?>
                    <div class="modal fade" id="detailGajiModal<?php echo $gaji['id']; ?>" tabindex="-1">
                        <div class="modal-dialog">
                            <div class="modal-content">
                              <div class="modal-header">
                                  <h5 class="modal-title">
                                      <i class="fas fa-money-bill-wave me-2"></i>Detail Gaji Lembur Manual
                                  </h5>
                                  <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                              </div>
                              <div class="modal-body">
                                  <div class="info-item">
                                      <strong>Nama Karyawan:</strong><br>
                                      <?php echo $gaji['nama_lengkap']; ?> (<?php echo $gaji['nik']; ?>)
                                  </div>
                                  <div class="info-item">
                                      <strong>Tanggal Lembur:</strong><br>
                                      <?php echo date('d/m/Y', strtotime($gaji['tanggal_lembur'])); ?>                            
                                  </div>
                                  <div class="info-item">
                                      <strong>Jenis:</strong><br>
                                      <span class="badge badge-lembur"><?php echo ucfirst($gaji['alasan'] ?? '-'); ?></span>
                                  </div>
                                  <div class="info-item">
                                      <strong>Jumlah:</strong><br>
                                      <h5 class="text-success">Rp <?php echo number_format($gaji['jam_lembur'] * $gaji['tarif_lembur'], 0, ',', '.'); ?></h5>
                                  </div>
                                  <div class="info-item">
                                      <strong>Keterangan:</strong><br>
                                      <div class="alert alert-light mt-2">
                                          <?php echo nl2br(htmlspecialchars($gaji['catatan_admin'] ?? '-')); ?>
                                      </div>
                                  </div>
                                  <div class="info-item">
                                      <strong>Ditambahkan Oleh:</strong><br>
                                      <?php echo $gaji['admin_name'] ?? '-'; ?>
                                  </div>
                                  <div class="info-item">
                                      <strong>Tanggal Ditambahkan:</strong><br>
                                      <?php 
                                      $tgl = $gaji['tanggal_pengajuan'] ?? null;
                                      echo $tgl ? date('d/m/Y H:i', strtotime($tgl)) : '-';
                                      ?>
                                  </div>
                              </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
                <div class="tab-pane fade" id="kasbon" role="tabpanel">
                    <div class="row">

                        <!-- FORM TAMBAH KASBON MANUAL -->
                        <!-- FORM TAMBAH KASBON MANUAL -->
                        <div class="col-md-6">
                            <div class="card">
                                <div class="card-header">
                                    <h5 class="card-title mb-0">
                                        <i class="fas fa-plus-circle me-2"></i>Tambah Kasbon Manual
                                    </h5>
                                </div>
                                <div class="card-body">

                                    <form method="POST">

                                        <div class="mb-3">
                                            <label class="form-label">Pilih Karyawan</label>
                                            <select class="form-select" name="karyawan_id" required>
                                                <option value="">-- Pilih Karyawan --</option>
                                                <?php foreach ($karyawan_list as $karyawan): ?>
                                                    <option value="<?php echo $karyawan['id']; ?>">
                                                        <?php echo htmlspecialchars($karyawan['nama_lengkap']); ?> (<?php echo $karyawan['nik']; ?>)
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>

                                        <div class="mb-3">
                                            <label class="form-label">Tanggal</label>
                                            <input type="date" name="tanggal_kasbon_manual"
                                                class="form-control"
                                                min="<?php echo date('Y-m-d'); ?>" required>
                                        </div>

                                        <div class="mb-3">
                                            <label class="form-label">Nominal</label>
                                            <input type="number" name="nominal_manual"
                                                class="form-control"
                                                min="1000" required>
                                        </div>

                                        <div class="mb-3">
                                            <label class="form-label">Keperluan</label>
                                            <textarea class="form-control"
                                                name="keperluan_manual"
                                                rows="3"
                                                placeholder="Contoh: Pinjaman gaji, biaya darurat, dll"></textarea>
                                        </div>

                                        <div class="d-grid">
                                            <button type="submit" name="tambah_kasbon_manual"
                                                class="btn btn-lembur btn-lg">
                                                <i class="fas fa-plus me-2"></i>Tambah Kasbon

                                        </div>

                                    </form>

                                </div>
                            </div>
                        </div>

                       <!-- RIWAYAT KASBON MANUAL -->
                        <div class="col-md-6">
                            <div class="card">
                                <div class="card-header">
                                    <h5 class="card-title mb-0">
                                        <i class="fas fa-history me-2"></i>Riwayat Kasbon Manual
                                    </h5>
                                </div>
                                <div class="card-body">
                                    <?php if (empty($riwayat_kasbon_manual)): ?>
                                        <div class="text-center py-4">
                                            <i class="fas fa-inbox fa-2x mb-2"></i><br>
                                            <p>Belum ada riwayat kasbon manual</p>
                                        </div>
                                    <?php else: ?>

                                    <div class="table-responsive">
                                        <table class="table table-striped table-hover">
                                            <thead>
                                                <tr>
                                                    <th>Nama Karyawan</th>
                                                    <th>Tanggal</th>
                                                    <th>Nominal</th>
                                                    <th>Aksi</th>
                                                </tr>
                                            </thead>
                                            <tbody>

                                                <?php foreach ($riwayat_kasbon_manual as $k): ?>
                                                    <tr>
                                                        <td>
                                                            <div class="fw-semibold">
                                                                <?php echo htmlspecialchars($k['nama_lengkap']); ?>
                                                            </div>
                                                            <small class="text-muted">
                                                                <?php echo $k['nik'] ?? '-'; ?>
                                                            </small>
                                                        </td>

                                                        <td>
                                                            <?php echo date('d/m/Y', strtotime($k['tanggal_pengajuan'])); ?>
                                                        </td>

                                                        <td>
                                                            <span class="badge bg-success">
                                                                Rp <?php echo number_format($k['nominal'], 0, ',', '.'); ?>
                                                            </span>
                                                        </td>

                                                        <td>
                                                            <button class="btn btn-sm btn-outline-info"
                                                                data-bs-toggle="modal"
                                                                data-bs-target="#detailKasbonManual<?php echo $k['id']; ?>">
                                                                <i class="fas fa-info-circle"></i> Detail
                                                            </button>
                                                        </td>
                                                    </tr>

                                                    <!-- MODAL DETAIL KASBON MANUAL -->
                                                    <div class="modal fade"
                                                        id="detailKasbonManual<?php echo $k['id']; ?>"
                                                        tabindex="-1">
                                                        <div class="modal-dialog">
                                                            <div class="modal-content">

                                                                <div class="modal-header">
                                                                    <h5 class="modal-title">
                                                                        <i class="fas fa-wallet me-2"></i>Detail Kasbon Manual
                                                                    </h5>
                                                                    <button type="button"
                                                                        class="btn-close"
                                                                        data-bs-dismiss="modal"></button>
                                                                </div>

                                                                <div class="modal-body">

                                                                    <div class="info-item">
                                                                        <strong>Nama Karyawan:</strong><br>
                                                                        <?php echo $k['nama_lengkap']; ?> (<?php echo $k['nik'] ?? '-'; ?>)
                                                                    </div>

                                                                    <div class="info-item">
                                                                        <strong>Tanggal Pengajuan:</strong><br>
                                                                        <?php echo date('d/m/Y H:i', strtotime($k['tanggal_pengajuan'])); ?>
                                                                    </div>

                                                                    <div class="info-item">
                                                                        <strong>Nominal:</strong><br>
                                                                        <h5 class="text-success">
                                                                            Rp <?php echo number_format($k['nominal'], 0, ',', '.'); ?>
                                                                        </h5>
                                                                    </div>

                                                                    <div class="info-item">
                                                                        <strong>Status:</strong><br>
                                                                        <span class="badge bg-success">Disetujui Otomatis</span>
                                                                    </div>

                                                                    <div class="info-item mt-3">
                                                                        <strong>Keperluan:</strong>
                                                                        <div class="alert alert-light mt-2">
                                                                            <?php echo nl2br(htmlspecialchars($k['keperluan'] ?? '-')); ?>
                                                                        </div>
                                                                    </div>

                                                                    <?php if (!empty($k['catatan_admin'])): ?>
                                                                        <div class="info-item">
                                                                            <strong>Catatan Admin:</strong>
                                                                            <div class="alert alert-info mt-2">
                                                                                <?php echo nl2br(htmlspecialchars($k['catatan_admin'])); ?>
                                                                            </div>
                                                                        </div>
                                                                    <?php endif; ?>

                                                                    <div class="info-item">
                                                                        <strong>Diinput Oleh:</strong><br>
                                                                        <?php echo $k['admin_name'] ?? 'Administrator'; ?>
                                                                    </div>

                                                                    <div class="info-item">
                                                                        <strong>Dibuat Pada:</strong><br>
                                                                        <?php echo !empty($k['created_at']) 
                                                                            ? date('d/m/Y H:i', strtotime($k['created_at'])) 
                                                                            : '-'; ?>
                                                                    </div>

                                                                </div>

                                                            </div>
                                                        </div>
                                                    </div>

                                                <?php endforeach; ?>

                                            </tbody>
                                        </table>
                                    </div>

                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>


                    </div>
                </div>
                <!-- TAB GAJI TAMBAHAN -->
                <div class="tab-pane fade" id="tambahan" role="tabpanel">
                    <div class="row">

                        <!-- FORM TAMBAH GAJI TAMBAHAN -->
                        <div class="col-md-6">
                            <div class="card">
                                <div class="card-header">
                                    <h5 class="card-title mb-0">
                                        <i class="fas fa-plus-circle me-2"></i>Tambah Gaji Tambahan
                                    </h5>
                                </div>
                                <div class="card-body">

                                    <form method="POST">

                                        <div class="mb-3">
                                            <label class="form-label">Pilih Karyawan</label>
                                            <select class="form-select" name="karyawan_id" required>
                                                <option value="">-- Pilih Karyawan --</option>
                                                <?php foreach ($karyawan_list as $k): ?>
                                                    <option value="<?= $k['id']; ?>">
                                                        <?= htmlspecialchars($k['nama_lengkap']); ?> (<?= $k['nik']; ?>)
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>

                                        <div class="mb-3">
                                            <label class="form-label">Tanggal</label>
                                            <input type="date" name="tanggal_tambahan" class="form-control" required>
                                        </div>

                                        <div class="mb-3">
                                            <label class="form-label">Jenis Tambahan</label>
                                            <select class="form-select" name="jenis_tambahan" required>
                                                <option value="hari_minggu">Kerja Hari Minggu</option>
                                                <option value="uang_makan_malam">Uang Makan Kerja Malam</option>
                                                <option value="thr">THR</option>
                                                <option value="lainnya">Lain-lain</option>
                                                <option value="bayaran_harian">Gaji Harian</option>
                                                <option value="proyek_tunjangan">Tunjangan Proyek</option>
                                            </select>
                                        </div>

                                        <div class="mb-3">
                                            <label class="form-label">Nominal</label>
                                            <input type="number" name="nominal_tambahan" class="form-control" min="1000" required>
                                        </div>

                                        <div class="mb-3">
                                            <label class="form-label">Keterangan</label>
                                            <textarea class="form-control" name="keterangan_tambahan" rows="3" placeholder="Contoh: Kerja hari Minggu, Tunjangan proyek, uang makan kerja malam, THR, dll..."></textarea>
                                        </div>

                                        <div class="d-grid">
                                            <button type="submit" name="tambah_gaji_tambahan" class="btn btn-lembur btn-lg">
                                                <i class="fas fa-plus me-2"></i>Tambah Gaji Tambahan
                                            </button>
                                        </div>

                                    </form>

                                </div>
                            </div>
                        </div>

                        <!-- RIWAYAT GAJI TAMBAHAN -->
                        <div class="col-md-6">
                            <div class="card">
                                <div class="card-header">
                                    <h5 class="card-title mb-0">
                                        <i class="fas fa-history me-2"></i>Riwayat Gaji Tambahan
                                    </h5>
                                </div>
                                <div class="card-body">

                                    <div class="table-responsive">
                                        <table class="table table-striped table-hover">
                                            <thead>
                                                <tr>
                                                    <th>Nama Karyawan</th>
                                                    <th>Tanggal</th>
                                                    <th>Jenis</th>
                                                    <th>Nominal</th>
                                                    <th>Aksi</th>
                                                </tr>
                                            </thead>
                                            <tbody>

                                                <?php if (empty($riwayat_gaji_tambahan)): ?>
                                                    <tr>
                                                        <td colspan="5" class="text-center text-muted py-3">
                                                            <i class="fas fa-inbox me-2"></i>
                                                            Belum ada data gaji tambahan
                                                        </td>
                                                    </tr>
                                                <?php else: ?>
                                                    <?php foreach ($riwayat_gaji_tambahan as $gt): ?>
                                                        <tr>
                                                            <td>
                                                                <div class="fw-semibold">
                                                                    <?= htmlspecialchars($gt['nama_lengkap']); ?>
                                                                </div>
                                                                <small class="text-muted"><?= $gt['nik']; ?></small>
                                                            </td>
                                                            <td>
                                                                <?= !empty($gt['tanggal']) 
                                                                    ? date('d/m/Y', strtotime($gt['tanggal'])) 
                                                                    : '-'; ?>
                                                            </td>
                                                            <td>
                                                                <span class="badge bg-info">
                                                                    <?= ucwords(str_replace('_', ' ', $gt['jenis'])); ?>
                                                                </span>
                                                            </td>
                                                            <td class="text-success fw-semibold">
                                                                Rp <?= number_format($gt['jumlah'], 0, ',', '.'); ?>
                                                            </td>
                                                            <td>
                                                                <button class="btn btn-sm btn-outline-info"
                                                                    data-bs-toggle="modal"
                                                                    data-bs-target="#detailTambahan<?= $gt['id']; ?>">
                                                                    <i class="fas fa-info-circle"></i> Detail
                                                                </button>
                                                            </td>
                                                        </tr>

                                                        <div class="modal fade" id="detailTambahan<?= $gt['id']; ?>" tabindex="-1">
                                                            <div class="modal-dialog">
                                                                <div class="modal-content">
                                                                    <form method="POST">
                                                                        <div class="modal-header">
                                                                            <h5 class="modal-title">Edit Gaji Tambahan</h5>
                                                                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                                        </div>

                                                                        <div class="modal-body">

                                                                            <input type="hidden" name="id_gaji_tambahan" value="<?= $gt['id']; ?>">

                                                                            <div class="mb-2">
                                                                                <label>Nama</label>
                                                                                <input type="text" class="form-control"
                                                                                    value="<?= $gt['nama_lengkap']; ?>" disabled>
                                                                            </div>

                                                                            <div class="mb-2">
                                                                                <label>Tanggal</label>
                                                                                <input type="date" class="form-control"
                                                                                    name="tanggal_edit"
                                                                                    value="<?= $gt['tanggal']; ?>">
                                                                            </div>

                                                                            <div class="mb-2">
                                                                                <label>Jenis</label>
                                                                                <select class="form-select" name="jenis_edit">
                                                                                    <option value="hari_minggu" <?= $gt['jenis']=='hari_minggu'?'selected':''; ?>>Hari Minggu</option>
                                                                                    <option value="uang_makan_malam" <?= $gt['jenis']=='uang_makan_malam'?'selected':''; ?>>Uang Makan Kerja Malam</option>
                                                                                    <option value="thr" <?= $gt['jenis']=='thr'?'selected':''; ?>>THR</option>
                                                                                    <option value="lainnya" <?= $gt['jenis']=='lainnya'?'selected':''; ?>>Lainnya</option>
                                                                                    <option value="bayaran_harian" <?= $gt['jenis']=='bayaran_harian'?'selected':''; ?>>Tambahan Gaji Harian</option>
                                                                                    <option value="proyek_tunjangan" <?= $gt['jenis']=='proyek_tunjangan'?'selected':''; ?>>Tambahan Tunjangan Proyek</option>
                                                                                </select>
                                                                            </div>

                                                                            <div class="mb-2">
                                                                                <label>Nominal</label>
                                                                                <input type="number" class="form-control"
                                                                                    name="jumlah_edit"
                                                                                    value="<?= $gt['jumlah']; ?>">
                                                                            </div>

                                                                            <div class="mb-2">
                                                                                <label>Keterangan</label>
                                                                                <textarea class="form-control"
                                                                                        name="keterangan_edit"><?= $gt['keterangan']; ?></textarea>
                                                                            </div>

                                                                        </div>

                                                                        <div class="modal-footer">
                                                                            <button type="submit" name="hapus_gaji_tambahan"
                                                                            class="btn btn-danger hapus-gaji-tambahan"
                                                                            data-confirm-text="Yakin hapus data ini?">
                                                                            </button>

                                                                            <button type="submit" name="edit_gaji_tambahan"
                                                                                class="btn btn-success">
                                                                                Simpan Perubahan
                                                                            </button>
                                                                        </div>

                                                                    </form>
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


                    </div>
                </div>


            </div>
        </div>



        <!-- Modal SQL Instructions -->
        <div class="modal fade" id="sqlModal" tabindex="-1">
            <div class="modal-dialog modal-lg">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title">
                            <i class="fas fa-database me-2"></i>SQL untuk Membuat Tabel
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <p>Jalankan SQL berikut di phpMyAdmin untuk membuat tabel yang diperlukan:</p>
                        <pre class="bg-light p-3 rounded" style="max-height: 300px; overflow-y: auto;">
    -- Tabel untuk pengajuan lembur
    CREATE TABLE `lembur` (
    `id` int(11) NOT NULL AUTO_INCREMENT,
    `karyawan_id` int(11) NOT NULL,
    `tanggal_lembur` date NOT NULL,
    `waktu_mulai` time NOT NULL,
    `waktu_selesai` time NOT NULL,
    `durasi_jam` decimal(5,2) NOT NULL,
    `alasan` text,
    `status` enum('pending','disetujui','ditolak') DEFAULT 'pending',
    `catatan_admin` text,
    `jam_lembur` decimal(5,2) DEFAULT NULL,
    `tarif_lembur` decimal(12,2) DEFAULT NULL,
    `disetujui_oleh` int(11) DEFAULT NULL,
    `tanggal_pengajuan` datetime DEFAULT CURRENT_TIMESTAMP,
    `tanggal_disetujui` datetime DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `karyawan_id` (`karyawan_id`),
    KEY `disetujui_oleh` (`disetujui_oleh`),
    CONSTRAINT `lembur_ibfk_1` FOREIGN KEY (`karyawan_id`) REFERENCES `karyawan` (`id`),
    CONSTRAINT `lembur_ibfk_2` FOREIGN KEY (`disetujui_oleh`) REFERENCES `admin` (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=latin1;

    -- Tabel untuk gaji tambahan (lembur manual)
    CREATE TABLE `gaji_tambahan` (
    `id` int(11) NOT NULL AUTO_INCREMENT,
    `karyawan_id` int(11) NOT NULL,
    `bulan` date NOT NULL,
    `jenis` varchar(50) NOT NULL,
    `jumlah` decimal(12,2) NOT NULL,
    `keterangan` text,
    `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
    `created_by` int(11) DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `karyawan_id` (`karyawan_id`),
    KEY `created_by` (`created_by`),
    CONSTRAINT `gaji_tambahan_ibfk_1` FOREIGN KEY (`karyawan_id`) REFERENCES `karyawan` (`id`),
    CONSTRAINT `gaji_tambahan_ibfk_2` FOREIGN KEY (`created_by`) REFERENCES `admin` (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=latin1;
                        </pre>
                        <div class="alert alert-info mt-3">
                            <i class="fas fa-info-circle me-2"></i>
                            <strong>Petunjuk:</strong> Salin kode SQL di atas, buka phpMyAdmin, pilih database <code>nsaproje_presence</code>, lalu jalankan di tab SQL.
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>
                    </div>
                </div>
            </div>
        </div>

        <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
        <script>
            // Aktifkan tab pertama jika ada pending
            document.addEventListener('DOMContentLoaded', function() {

                // Event listeners for SQL instructions links
                document.querySelectorAll('.show-sql-instructions').forEach(link => {
                    link.addEventListener('click', function(e) {
                        e.preventDefault();
                        e.stopPropagation();
                        showSqlInstructions();
                    });
                });

                // Event listener for delete gaji tambahan button
                document.querySelectorAll('.hapus-gaji-tambahan').forEach(btn => {
                    btn.addEventListener('click', function(e) {
                        const confirmText = this.getAttribute('data-confirm-text') || 'Yakin hapus data ini?';
                        if (!confirm(confirmText)) {
                            e.preventDefault();
                            e.stopPropagation();
                        }
                    });
                });

                
                // Format input number dengan pemisah ribuan
                document.querySelectorAll('input[name="tarif_lembur"], input[name="tarif_lembur_manual"]').forEach(function(input) {
                    input.addEventListener('blur', function() {

                        if (!this.value) return;
                        if (/^\d+$/.test(this.value)) return;

                        let clean = this.value.replace(/\D/g, '');
                        let value = Number(clean);

                        if (!isNaN(value) && value > 0) {
                            this.value = value;
                        }
                    });
                });

                
                // Set tarif default berdasarkan gaji karyawan yang dipilih
                document.getElementById('karyawan_id').addEventListener('change', function() {
                    // Di sini bisa ditambahkan logika untuk mengambil gaji karyawan dari database
                    // dan menghitung tarif default (1/173 dari gaji pokok)
                });
            });
            
            function showSqlInstructions() {
                var sqlModal = new bootstrap.Modal(document.getElementById('sqlModal'));
                sqlModal.show();
            }
        </script>
        <script>
            /* PENJAGA TAB BIAR GAK NUMPUK */
            document.querySelectorAll('button[data-bs-toggle="tab"]').forEach(function(tabBtn){
                tabBtn.addEventListener('shown.bs.tab', function (event) {

                    // hapus active dari semua tab-pane
                    document.querySelectorAll('.tab-pane').forEach(function(pane){
                        pane.classList.remove('show');
                        pane.classList.remove('active');
                    });

                    // aktifkan tab tujuan
                    let target = document.querySelector(event.target.dataset.bsTarget);
                    if (target) {
                        target.classList.add('show');
                        target.classList.add('active');
                    }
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