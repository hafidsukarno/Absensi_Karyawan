<?php
$title = "Slip Gaji";
require_once '../includes/config.php';
require_once '../includes/functions.php';

checkLogin();

if ($_SESSION['role'] != 'karyawan') {
    header('Location: ../admin/dashboard.php');
    exit;
}

// Ambil data karyawan
$karyawan_id = $_SESSION['user_id'];
$stmt = $pdo->prepare("SELECT * FROM karyawan WHERE id = ?");
$stmt->execute([$karyawan_id]);
$karyawan = $stmt->fetch();

// Ambil pengaturan
$settings = getSettings();

// Ambil parameter filter
$bulan = $_GET['bulan'] ?? date('Y-m');
$tanggal_dari = $_GET['dari'] ?? null;
$tanggal_sampai = $_GET['sampai'] ?? null;

// Jika tidak ada filter custom, tentukan default berdasarkan tutup buku
if (!$tanggal_dari || !$tanggal_sampai) {
    // Logika tutup buku: jika hari ini >= 24, maka sudah masuk periode bulan depan
    $hari_ini = (int)date('d');
    if ($hari_ini >= 24) {
        // Sudah masuk periode bulan depan
        $bulan_default = new DateTime($bulan . '-01');
        $bulan_default->modify('+1 month');
        $bulan = $bulan_default->format('Y-m');
    }
    
    // Tutup buku: dari 24 bulan sebelumnya sampai 23 bulan ini
    $bulan_start = new DateTime($bulan . '-24');
    $bulan_start->modify('-1 month'); // Mundur 1 bulan untuk mulai di bulan sebelumnya
    $tanggal_dari = $bulan_start->format('Y-m-d');
    
    $bulan_end = new DateTime($bulan . '-23'); // Selesai di hari ke 23 bulan ini
    $tanggal_sampai = $bulan_end->format('Y-m-d');
}

// Validasi tanggal
if (strtotime($tanggal_sampai) < strtotime($tanggal_dari)) {
    $tanggal_sampai = $tanggal_dari;
}

// Format untuk tampilan
$periode = date('F Y', strtotime($bulan . '-01'));
$periode_range = date('d/m/Y', strtotime($tanggal_dari)) . ' - ' . date('d/m/Y', strtotime($tanggal_sampai));

// Hitung gaji berdasarkan filter tanggal - SINKRON DENGAN ADMIN
$stmt = $pdo->prepare("
    SELECT 
        k.id,
        k.nik,
        k.nama_lengkap,
        k.jabatan,
        k.tipe_gaji,
        COALESCE(k.gaji_pokok, 0) as gaji_pokok,
        COALESCE(k.gaji_per_hari, ?) as gaji_per_hari,
        COALESCE(k.uang_makan_harian, 0) as uang_makan_harian,
        COALESCE(k.uang_transport, 0) as uang_transport,
        COALESCE(k.tunjangan_proyek, 0) as tunjangan_proyek,
        COALESCE(k.tunjangan_proyek_bulanan, 0) as tunjangan_proyek_bulanan,
        COALESCE(k.pulsa_hp_bulanan, 0) as pulsa_hp_bulanan,
        COALESCE(k.lain_lain_bulanan, 0) as lain_lain_bulanan,
        COALESCE(abs_data.hari_kerja, 0) as hari_kerja,
        COALESCE(abs_data.hari_terlambat, 0) as hari_terlambat,
        COALESCE(abs_data.total_menit_terlambat, 0) as total_menit_terlambat,
        COALESCE(lem_data.total_jam_lembur, 0) as total_jam_lembur,
        COALESCE(lem_data.total_uang_lembur, 0) as total_uang_lembur
    FROM karyawan k
    
    LEFT JOIN (
        SELECT 
            karyawan_id,
            COUNT(DISTINCT tanggal) as hari_kerja,
            SUM(CASE WHEN status = 'terlambat' THEN 1 ELSE 0 END) as hari_terlambat,
            SUM(menit_terlambat) as total_menit_terlambat
        FROM absensi a
        WHERE a.tanggal BETWEEN ? AND ?
        GROUP BY karyawan_id
    ) abs_data ON k.id = abs_data.karyawan_id
    
    LEFT JOIN (
        SELECT 
            karyawan_id,
            SUM(jam_lembur) as total_jam_lembur,
            SUM(jam_lembur * tarif_lembur) as total_uang_lembur
        FROM lembur l
        WHERE l.tanggal_lembur BETWEEN ? AND ?
        AND l.status = 'disetujui'
        GROUP BY karyawan_id
    ) lem_data ON k.id = lem_data.karyawan_id
    
    WHERE k.id = ?
");
$stmt->execute([
    $settings['gaji_per_hari'], 
    $tanggal_dari, 
    $tanggal_sampai,
    $tanggal_dari,
    $tanggal_sampai,
    $karyawan_id
]);
$data_gaji = $stmt->fetch();

// Ambil gaji tambahan manual (lembur manual) untuk periode ini - SAMA DENGAN ADMIN
$total_tambahan_manual = 0;
$detail_tambahan = [];

try {
    $stmt = $pdo->prepare("
        SELECT 
            gt.keterangan,
            gt.jumlah,
            gt.bulan
        FROM gaji_tambahan gt
        WHERE gt.bulan BETWEEN ? AND ?
            AND gt.jenis = 'lembur'
            AND gt.karyawan_id = ?
        ORDER BY gt.created_at
    ");
    $stmt->execute([$tanggal_dari, $tanggal_sampai, $karyawan_id]);
    $detail_tambahan = $stmt->fetchAll();
    
    // Hitung total tambahan manual
    foreach ($detail_tambahan as $tambahan) {
        $total_tambahan_manual += (float) $tambahan['jumlah'];
    }
} catch (Exception $e) {
    // Tabel gaji_tambahan belum ada
    error_log("Error fetching gaji_tambahan: " . $e->getMessage());
}

// Hitung gaji detail - SINKRON DENGAN LOGIKA ADMIN
$gaji_kotor = 0;
$potongan_terlambat = 0;
$uang_lembur = 0;
$total_lembur = 0;
$gaji_bersih = 0;
$total_kasbon = 0;
$total_gaji_tambahan = 0;
$uang_makan = 0;
$uang_transport = 0;
$tunjangan_proyek = 0;
$tunjangan_proyek_bulanan = 0;
$pulsa_hp_bulanan = 0;
$lain_lain_bulanan = 0;

if ($data_gaji) {
    // Pastikan semua nilai numerik
    $tipe_gaji = $data_gaji['tipe_gaji'] ?? 'harian';
    $gaji_pokok = (float) ($data_gaji['gaji_pokok'] ?? 0);
    $gaji_per_hari = (float) ($data_gaji['gaji_per_hari'] ?? $settings['gaji_per_hari']);
    $hari_kerja = (int) ($data_gaji['hari_kerja'] ?? 0);
    $hari_terlambat = (int) ($data_gaji['hari_terlambat'] ?? 0);
    $potongan_percent = (float) ($settings['potongan_terlambat'] ?? 0);
    $uang_lembur = (float) ($data_gaji['total_uang_lembur'] ?? 0);
    
    // HITUNG GAJI BERDASARKAN TIPE GAJI - SAMA DENGAN ADMIN
    if ($tipe_gaji == 'bulanan') {
        // BULANAN: Gaji Pokok adalah FULL AMOUNT (tidak di-prorate)
        $gaji_kotor = $gaji_pokok;
        
        // Tunjangan Proyek Bulanan, Pulsa HP, dan Lain-lain adalah FULL AMOUNT (fixed, tidak di-prorate)
        $tunjangan_proyek_bulanan = (float) ($data_gaji['tunjangan_proyek_bulanan'] ?? 0);
        $pulsa_hp_bulanan = (float) ($data_gaji['pulsa_hp_bulanan'] ?? 0);
        $lain_lain_bulanan = (float) ($data_gaji['lain_lain_bulanan'] ?? 0);
        
        // Allowances hanya untuk hari yang HADIR
        $uang_makan = (float) ($data_gaji['uang_makan_harian'] ?? 0) * $hari_kerja;
        $uang_transport = (float) ($data_gaji['uang_transport'] ?? 0) * $hari_kerja;
        $tunjangan_proyek = 0; // Tidak digunakan untuk bulanan
        $potongan_terlambat = 0; // Bulanan tidak ada potongan keterlambatan per hari
        
    } else {
        // HARIAN: gaji kotor dari gaji_per_hari * hari_kerja
        $gaji_kotor = $gaji_per_hari * $hari_kerja;
        $tunjangan_proyek_bulanan = 0; // Tidak digunakan untuk harian
        $pulsa_hp_bulanan = 0; // Tidak digunakan untuk harian
        $lain_lain_bulanan = 0; // Tidak digunakan untuk harian
        
        // Harian: allowances hanya untuk hari yang HADIR
        $uang_makan = (float) ($data_gaji['uang_makan_harian'] ?? 0) * $hari_kerja;
        $uang_transport = (float) ($data_gaji['uang_transport'] ?? 0) * $hari_kerja;
        $tunjangan_proyek = (float) ($data_gaji['tunjangan_proyek'] ?? 0) * $hari_kerja;
        
        // Potongan keterlambatan: persentase dari gaji per hari untuk setiap hari terlambat
        $potongan_terlambat = ($gaji_per_hari * $potongan_percent / 100) * $hari_terlambat;
    }
    
    // Total lembur = lembur dari tabel lembur + lembur manual dari tabel gaji_tambahan
    $total_lembur = $uang_lembur + $total_tambahan_manual;
}

// Ambil detail lembur untuk slip gaji - SAMA DENGAN ADMIN
$detail_lembur = [];
try {
    $stmt = $pdo->prepare("
        SELECT 
            tanggal_lembur,
            jam_lembur,
            tarif_lembur,
            (jam_lembur * tarif_lembur) as total
        FROM lembur 
        WHERE karyawan_id = ?
            AND tanggal_lembur BETWEEN ? AND ?
            AND status = 'disetujui'
        ORDER BY tanggal_lembur
    ");
    $stmt->execute([$karyawan_id, $tanggal_dari, $tanggal_sampai]);
    $detail_lembur = $stmt->fetchAll();
} catch (Exception $e) {
    error_log("Error fetching lembur details: " . $e->getMessage());
}

// Ambil detail kasbon untuk slip gaji
$detail_kasbon = [];
$total_kasbon = 0;
try {
    $stmt = $pdo->prepare("
        SELECT 
            tanggal_pengajuan,
            nominal,
            keperluan
        FROM kasbon 
        WHERE karyawan_id = ?
            AND tanggal_disetujui BETWEEN ? AND ?
            AND status = 'disetujui'
        ORDER BY tanggal_pengajuan
    ");
    $stmt->execute([$karyawan_id, $tanggal_dari, $tanggal_sampai]);
    $detail_kasbon = $stmt->fetchAll();
    
    foreach ($detail_kasbon as $kasbon) {
        $total_kasbon += (float) $kasbon['nominal'];
    }
} catch (Exception $e) {
    error_log("Error fetching kasbon details: " . $e->getMessage());
}

// Ambil detail gaji_tambahan untuk slip gaji (HANYA yang BUKAN lembur, karena lembur sudah di $total_lembur)
$detail_gaji_tambahan = [];
$total_gaji_tambahan = 0;
try {
    $stmt = $pdo->prepare("
        SELECT 
            tanggal,
            jenis,
            jumlah,
            keterangan
        FROM gaji_tambahan 
        WHERE karyawan_id = ?
            AND tanggal BETWEEN ? AND ?
            AND jenis != 'lembur'
        ORDER BY tanggal, jenis
    ");
    $stmt->execute([$karyawan_id, $tanggal_dari, $tanggal_sampai]);
    $detail_gaji_tambahan = $stmt->fetchAll();
    
    foreach ($detail_gaji_tambahan as $tambahan) {
        $total_gaji_tambahan += (float) $tambahan['jumlah'];
    }
} catch (Exception $e) {
    error_log("Error fetching gaji_tambahan details: " . $e->getMessage());
}

// Ambil detail izin/absensi untuk info tambahan
$detail_absensi = [];
try {
    $stmt = $pdo->prepare("
        SELECT 
            tanggal,
            jam_masuk,
            jam_keluar,
            status,
            menit_terlambat
        FROM absensi 
        WHERE karyawan_id = ?
            AND tanggal BETWEEN ? AND ?
        ORDER BY tanggal
    ");
    $stmt->execute([$karyawan_id, $tanggal_dari, $tanggal_sampai]);
    $detail_absensi = $stmt->fetchAll();
} catch (Exception $e) {
    error_log("Error fetching absensi details: " . $e->getMessage());
}

// Hitung gaji bersih SETELAH semua komponen (kasbon, tambahan, lembur) sudah diambil
if ($data_gaji) {
    $gaji_bersih = $gaji_kotor + $uang_makan + $uang_transport + $tunjangan_proyek + $tunjangan_proyek_bulanan 
                   + $pulsa_hp_bulanan + $lain_lain_bulanan
                   - $potongan_terlambat - $total_kasbon + $total_lembur + $total_gaji_tambahan;
    
    // Pastikan tidak ada nilai negatif
    if ($gaji_bersih < 0) {
        $gaji_bersih = 0;
    }
}

// Hitung jumlah hari dalam periode
$tanggal1 = new DateTime($tanggal_dari);
$tanggal2 = new DateTime($tanggal_sampai);
$jumlah_hari = $tanggal1->diff($tanggal2)->days + 1;
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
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

        /* Mobile First Approach */
        .slip-card {
            background: white;
            border-radius: 12px;
            padding: 1.5rem;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
            margin-bottom: 1.2rem;
            border: 1px solid #e9ecef;
        }
        
        .slip-header {
            border-bottom: 2px solid #dee2e6;
            padding-bottom: 1rem;
            margin-bottom: 1.2rem;
        }
        
        .salary-item {
            display: flex;
            justify-content: space-between;
            padding: 0.5rem 0;
            border-bottom: 1px solid #f8f9fa;
            font-size: 0.9rem;
        }
        
        .salary-total {
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
            border-radius: 8px;
            padding: 0.8rem;
            margin-top: 0.8rem;
            font-weight: bold;
            font-size: 0.95rem;
        }
        
        .lembur-card {
            background: linear-gradient(135deg, #e7f3ff 0%, #d1edff 100%);
            border-left: 4px solid #17a2b8;
            padding: 0.8rem;
            border-radius: 8px;
            margin-bottom: 0.8rem;
            font-size: 0.9rem;
        }
        
        .badge-lembur {
            background-color: #17a2b8;
            color: white;
            font-size: 0.8rem;
            padding: 0.2rem 0.5rem;
        }
        
        .badge-terlambat {
            background-color: #ffc107;
            color: #212529;
            font-size: 0.8rem;
            padding: 0.2rem 0.5rem;
        }
        
        .badge-hadir {
            background-color: #28a745;
            color: white;
            font-size: 0.8rem;
            padding: 0.2rem 0.5rem;
        }
        
        .text-lembur {
            color: #17a2b8;
        }
        
        .info-box {
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
            border-left: 4px solid #007bff;
            padding: 0.8rem;
            border-radius: 8px;
            margin-bottom: 1rem;
            font-size: 0.9rem;
        }
        
        .karyawan-avatar {
            width: 60px;
            height: 60px;
            border-radius: 50%;
            background: linear-gradient(135deg, #007bff 0%, #0056b3 100%);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            font-size: 1.2em;
            margin: 0 auto 0.8rem auto;
        }
        
        .table-detail {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.85rem;
        }
        
        .table-detail th, .table-detail td {
            border: 1px solid #dee2e6;
            padding: 0.5rem 0.6rem;
            text-align: left;
        }
        
        .table-detail th {
            background-color: #f8f9fa;
            font-weight: 600;
            white-space: nowrap;
        }
        
        .table-detail tr:nth-child(even) {
            background-color: #f8f9fa;
        }
        
        .highlight-lembur {
            background-color: #e7f3ff !important;
        }
        
        .mobile-header {
            display: none;
            background: linear-gradient(135deg, #4e54c8 0%, #8f94fb 100%);
            color: white;
            padding: 1rem;
            position: sticky;
            top: 0;
            z-index: 1030;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        
        .mobile-menu-btn {
            background: rgba(255,255,255,0.1);
            border: none;
            color: white;
            width: 40px;
            height: 40px;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        /* Responsive adjustments */
        
        

        
        /* Card styles */
        .card {
            border-radius: 12px;
            border: 1px solid #e9ecef;
            overflow: hidden;
            margin-bottom: 1rem;
        }
        
        .card-header {
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
            border-bottom: 1px solid #dee2e6;
            padding: 0.8rem 1rem;
        }
        
        .card-body {
            padding: 1rem;
        }
        
        /* Better touch targets */
        button, 
        input[type="submit"],
        .nav-link,
        .form-control,
        .form-select {
            min-height: 44px;
            font-size: 16px; /* Prevents zoom on iOS */
        }
        
        /* Filter form styling */
        .filter-card {
            background: white;
            border-radius: 10px;
            padding: 1rem;
            box-shadow: 0 2px 6px rgba(0,0,0,0.05);
            margin-bottom: 1rem;
            border: 1px solid #e9ecef;
        }
        
        .filter-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
            padding-bottom: 0.5rem;
            border-bottom: 1px solid #dee2e6;
        }
        
        .filter-toggle {
            background: none;
            border: none;
            color: #007bff;
            font-size: 0.9rem;
        }
        
        .filter-content {
            display: block;
        }
        
        .filter-content.collapsed {
            display: none;
        }
        
        /* Stats cards */
        .stat-card {
            background: white;
            border-radius: 10px;
            padding: 1rem;
            border: 1px solid #e9ecef;
            text-align: center;
            margin-bottom: 0.8rem;
        }
        
        .stat-number {
            font-size: 1.5rem;
            font-weight: bold;
            color: #007bff;
        }
        
        .stat-label {
            font-size: 0.8rem;
            color: #6c757d;
            margin-top: 0.2rem;
        }
        
        .stat-card.hadir {
            border-top: 3px solid #28a745;
        }
        
        .stat-card.terlambat {
            border-top: 3px solid #ffc107;
        }
        
        .stat-card.lembur {
            border-top: 3px solid #17a2b8;
        }
        
        .stat-card.gaji {
            border-top: 3px solid #007bff;
        }
        
        /* Loading spinner */
        .loading-spinner {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(255,255,255,0.9);
            z-index: 9999;
            justify-content: center;
            align-items: center;
        }
        
        .loading-spinner.active {
            display: flex;
        }
        
        /* Print styles */
        @media print {
            .no-print {
                display: none !important;
            }
            .sidebar, .main-content .d-flex, .card-header, .info-box, .filter-card, .stat-card {
                display: none !important;
            }
            button[data-bs-toggle="collapse"] {
                display: none !important;
            }
            h6.d-flex {
                margin: 2px 0 1px 0 !important;
                padding: 0 !important;
                font-size: 9px !important;
                page-break-inside: avoid;
            }
            .collapse {
                display: block !important;
            }
            .mb-2 {
                margin-bottom: 1px !important;
                page-break-inside: avoid;
            }
            .main-content {
                margin: 0 !important;
                padding: 2px !important;
                width: 100% !important;
                line-height: 1.1;
            }
            .slip-card {
                border: none !important;
                box-shadow: none !important;
                margin: 0 !important;
                padding: 3px !important;
                page-break-inside: avoid;
                line-height: 1.1;
            }
            body {
                margin: 0;
                padding: 0;
                font-family: Arial, sans-serif;
                font-size: 10px;
                line-height: 1.2;
            }
            @page {
                margin: 0;
                size: A4;
            }
            .print-header {
                display: block !important;
                text-align: center;
                margin: 0 !important;
                margin-bottom: 3px !important;
                padding: 0 !important;
                border: none !important;
                line-height: 1.1;
            }
            .print-header h4 {
                margin: 0 !important;
                padding: 0 !important;
                font-size: 10px;
                font-weight: bold;
                line-height: 1.1;
            }
            .print-header p {
                margin: 0px !important;
                padding: 0 !important;
                font-size: 8px;
                line-height: 1;
            }
            .karyawan-avatar {
                display: none !important;
            }
            .table-detail th, .table-detail td {
                padding: 2px 3px;
                font-size: 8px;
                border: 1px solid #000;
                line-height: 1.1;
                vertical-align: top;
            }
            .table-detail th {
                background-color: #e0e0e0;
            }
            .table-light {
                background-color: #f8f9fa !important;
                font-size: 8px !important;
            }
            .absensi-table {
                font-size: 8px !important;
            }
            .table-bordered td, .table-bordered th {
                border: 1px solid #000 !important;
                font-size: 8px !important;
            }
            .table-success {
                background-color: #d1e7dd !important;
            }
            h6 {
                font-size: 8px;
                font-weight: bold;
                margin: 1px 0 0px 0 !important;
                line-height: 1.1;
            }
            h6 span {
                font-size: 8px;
            }
            h5 {
                font-size: 9px;
                font-weight: bold;
            }
            h4 {
                font-size: 10px;
                font-weight: bold;
            }
            h3 {
                font-size: 10px;
                font-weight: bold;
            }
            .slip-header {
                border: none !important;
                padding: 0 !important;
                margin: 0 0 8px 0 !important;
                display: none !important;
            }
            .row {
                display: block;
                margin: 0 !important;
                padding: 0 !important;
                line-height: 1.1;
            }
            .col-md-4, .col-md-6, .col-md-8 {
                display: block;
                width: 100%;
                padding: 0 !important;
                margin: 0 !important;
            }
            p {
                margin: 0.2px 0 !important;
                padding: 0 !important;
                font-size: 8px;
                line-height: 1.1;
            }
            strong {
                font-weight: bold;
            }
            small {
                font-size: 7px;
            }
            .small {
                font-size: 8px !important;
            }
            .table, .table-sm, .table td, .table th {
                font-size: 8px !important;
                line-height: 1.1 !important;
            }
            .table td, .table th {
                padding: 2px 3px !important;
                vertical-align: top;
            }
            .lembur-card {
                border: 1px solid #000 !important;
                background: #fff !important;
                margin: 2px 0 !important;
                padding: 3px !important;
                page-break-inside: avoid;
            }
            .badge {
                border: 1px solid #000;
                padding: 1px 3px;
                background: #fff !important;
                color: #000 !important;
                font-size: 7px;
                line-height: 1;
                display: inline-block;
            }
            .text-danger, .text-success, .text-lembur {
                color: #000 !important;
            }
            .table-responsive {
                overflow: visible;
            }
            .text-center {
                text-align: center;
            }
            .text-nowrap {
                white-space: nowrap;
            }
            .mb-4 {
                margin-bottom: 3px !important;
            }
            .mb-2 {
                margin-bottom: 1px !important;
            }
            .mb-3 {
                margin-bottom: 2px !important;
            }
            .mt-3 {
                margin-top: 2px !important;
            }
            .pt-2 {
                padding-top: 2px !important;
            }
            .border-top {
                border-top: 1px solid #000 !important;
                padding-top: 2px !important;
                margin-top: 2px !important;
            }
            .alert {
                border: 1px solid #000 !important;
                padding: 3px !important;
                background: #fff !important;
                color: #000 !important;
                page-break-inside: avoid;
                margin: 2px 0 !important;
            }
            .alert ul {
                margin: 0;
                padding-left: 10px;
            }
            .alert li {
                font-size: 8px;
                margin: 1px 0;
            }
        }
        
        .print-header {
            display: none;
        }
        
        .absensi-table th {
            font-size: 0.8rem;
            white-space: nowrap;
        }
        
        .absensi-table td {
            font-size: 0.8rem;
            padding: 0.4rem 0.5rem;
        }
        
        /* Touch feedback */
        .btn:active,
        .nav-link:active {
            transform: scale(0.98);
            transition: transform 0.1s;
        }
        
        /* Custom scrollbar for tables */
        .table-responsive::-webkit-scrollbar {
            height: 6px;
        }
        
        .table-responsive::-webkit-scrollbar-track {
            background: #f1f1f1;
            border-radius: 3px;
        }
        
        .table-responsive::-webkit-scrollbar-thumb {
            background: #c1c1c1;
            border-radius: 3px;
        }
    </style>
</head>
<body>
    <!-- Mobile Header -->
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
                <button class="btn btn-link text-white ms-auto d-md-none" id="closeSidebar">
                    <i class="fas fa-times"></i>
                </button>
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
                    <a class="nav-link" href="absensi.php">
                        <i class="fas fa-qrcode"></i>
                        <span>Absensi Karyawan</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="rekap-kehadiran.php">
                        <i class="fas fa-calendar-check"></i>
                        <span>Rekap Kehadiran</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="pengajuan.php">
                        <i class="fas fa-envelope-open-text"></i>
                        <span>Lembur & Kasbon</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link active" href="slip-gaji.php">
                        <i class="fas fa-file-invoice-dollar"></i>
                        <span>Slip Gaji</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="profil.php">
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

    <!-- Loading Spinner -->
    <div class="loading-spinner" id="loadingSpinner">
        <div class="spinner-border text-primary" role="status">
            <span class="visually-hidden">Loading...</span>
        </div>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <!-- Header untuk cetak -->
        <div class="print-header">
            <h4>SLIP GAJI KARYAWAN</h4>
            <p>Periode: <?php echo $periode_range; ?> | Dicetak pada: <?php echo date('d/m/Y H:i'); ?></p>
        </div>

        <!-- Header Desktop -->
        <div class="d-flex justify-content-between align-items-center mb-4 d-md-flex d-none no-print">
            <div>
                <h4 class="fw-bold text-dark mb-1"><?php echo $title; ?></h4>
                <p class="text-muted mb-0">Lihat dan download slip gaji berdasarkan periode 
                    <span class="karyawan-badge"><i class="fas fa-user me-1"></i>Karyawan</span>
                </p>
            </div>
            <div class="d-flex align-items-center gap-2">
                <button class="btn btn-success no-print" onclick="window.print()">
                    <i class="fas fa-print me-2"></i>Cetak
                </button>
            </div>
        </div>

        <!-- Filter Card -->
        <div class="filter-card no-print">
            <div class="filter-header">
                <h6 class="mb-0"><i class="fas fa-filter me-2"></i>Filter Periode</h6>
                <button class="btn btn-sm btn-outline-primary filter-toggle d-md-none" type="button" id="filterToggle">
                    <i class="fas fa-chevron-down"></i>
                </button>
            </div>
            
            <div class="filter-content" id="filterContent">
                <form method="GET" id="filterForm">
                    <div class="row g-2">
                        <div class="col-md-3 col-12">
                            <label class="form-label small">Bulan</label>
                            <input type="month" class="form-control" name="bulan" value="<?php echo $bulan; ?>" 
                                   onchange="updateDateRange()">
                        </div>
                        <div class="col-md-3 col-12">
                            <label class="form-label small">Dari Tanggal</label>
                            <input type="date" class="form-control" name="dari" value="<?php echo $tanggal_dari; ?>" 
                                   onchange="validateDates()">
                        </div>
                        <div class="col-md-3 col-12">
                            <label class="form-label small">Sampai Tanggal</label>
                            <input type="date" class="form-control" name="sampai" value="<?php echo $tanggal_sampai; ?>" 
                                   onchange="validateDates()">
                        </div>
                        <div class="col-md-3 col-12">
                            <label class="form-label small d-block">&nbsp;</label>
                            <div class="d-flex gap-2">
                                <button type="submit" class="btn btn-primary flex-grow-1">
                                    <i class="fas fa-search me-2"></i>Tampilkan
                                </button>
                                <button type="button" class="btn btn-outline-secondary" onclick="resetFilter()">
                                    <i class="fas fa-redo"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <!-- Stats Summary -->
        <div class="row mb-3 no-print">
            <div class="col-6 col-md-3">
                <div class="stat-card hadir">
                    <div class="stat-number"><?php echo $data_gaji['hari_kerja'] ?? 0; ?></div>
                    <div class="stat-label">Hari Kerja</div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="stat-card terlambat">
                    <div class="stat-number"><?php echo $data_gaji['hari_terlambat'] ?? 0; ?></div>
                    <div class="stat-label">Hari Terlambat</div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="stat-card lembur">
                    <div class="stat-number"><?php echo number_format(($data_gaji['total_jam_lembur'] ?? 0), 1); ?></div>
                    <div class="stat-label">Jam Lembur</div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="stat-card gaji">
                    <div class="stat-number">Rp <?php echo number_format($gaji_bersih, 0, ',', '.'); ?></div>
                    <div class="stat-label">Gaji Bersih</div>
                </div>
            </div>
        </div>

        <!-- Info Box -->
        <div class="info-box no-print">
            <div class="row">
                <div class="col-md-4 col-12 mb-2">
                    <p class="mb-1 small"><strong>Periode:</strong> <?php echo $periode_range; ?> (<?php echo $jumlah_hari; ?> hari)</p>
                </div>
                <div class="col-md-4 col-12 mb-2">
                    <p class="mb-1 small"><strong>Tipe Gaji:</strong> <?php echo ucfirst($data_gaji['tipe_gaji'] ?? 'harian'); ?></p>
                </div>
            </div>
        </div>

        <!-- Slip Gaji -->
        <div class="slip-card">
            <div class="slip-header text-center">
                <h3 class="fw-bold">SLIP GAJI KARYAWAN</h3>
                <p class="mb-1">Periode: <?php echo $periode_range; ?></p>
                <p class="text-muted small">Dicetak: <?php echo date('d/m/Y H:i:s'); ?></p>
            </div>
            
            <div class="row mb-2">
                <div class="col-md-4 text-center">
                    <div class="karyawan-avatar no-print">
                        <?php echo strtoupper(substr($karyawan['nama_lengkap'], 0, 1)); ?>
                    </div>
                </div>
                <div class="col-md-8">
                    <div class="row">
                        <div class="col-md-6 mb-2 mb-md-0">
                            <h6>Data Karyawan</h6>
                            <p class="mb-1 small"><strong>NIK:</strong> <?php echo htmlspecialchars($karyawan['nik']); ?></p>
                            <p class="mb-1 small"><strong>Nama:</strong> <?php echo htmlspecialchars($karyawan['nama_lengkap']); ?></p>
                            <p class="mb-1 small"><strong>Jabatan:</strong> <?php echo htmlspecialchars($karyawan['jabatan'] ?? '-'); ?></p>
                        </div>
                        <div class="col-md-6">
                            <h6>Informasi Kehadiran</h6>
                            <p class="mb-1 small"><strong>Hari Kerja:</strong> 
                                <span class="badge badge-hadir"><?php echo $data_gaji['hari_kerja'] ?? 0; ?> hari</span>
                            </p>
                            <p class="mb-1 small"><strong>Keterlambatan:</strong> 
                                <?php if (($data_gaji['hari_terlambat'] ?? 0) > 0): ?>
                                    <span class="badge badge-terlambat"><?php echo $data_gaji['hari_terlambat'] ?? 0; ?> hari</span>
                                <?php else: ?>
                                    <span class="badge bg-success">0 hari</span>
                                <?php endif; ?>
                            </p>
                            <p class="mb-0 small"><strong>Jam Lembur:</strong> 
                                <span class="badge badge-lembur"><?php echo number_format(($data_gaji['total_jam_lembur'] ?? 0), 1); ?> jam</span>
                            </p>
                        </div>
                    </div>
                </div>
            </div>
            
            <?php if (count($detail_absensi) > 0): ?>
            <div class="mb-2">
                <h6 class="d-flex justify-content-between align-items-center">
                    <span><i class="fas fa-calendar-check me-2"></i>Detail Absensi</span>
                    <button class="btn btn-sm btn-outline-secondary d-md-none" type="button" data-bs-toggle="collapse" data-bs-target="#absensiDetail">
                        <i class="fas fa-chevron-down"></i>
                    </button>
                </h6>
                <div class="collapse d-md-block" id="absensiDetail">
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered absensi-table">
                            <thead class="table-light">
                                <tr>
                                    <th>Tanggal</th>
                                    <th>Jam Masuk</th>
                                    <th>Jam Keluar</th>
                                    <th>Status</th>
                                    <th>Keterlambatan</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($detail_absensi as $absensi): ?>
                                <tr>
                                    <td><?php echo date('d/m/y', strtotime($absensi['tanggal'])); ?></td>
                                    <td><?php echo substr($absensi['jam_masuk'], 0, 5); ?></td>
                                    <td><?php echo !empty($absensi['jam_keluar']) ? substr($absensi['jam_keluar'], 0, 5) : '-'; ?></td>
                                    <td>
                                        <?php if ($absensi['status'] == 'terlambat'): ?>
                                            <span class="badge badge-terlambat">Terlambat</span>
                                        <?php else: ?>
                                            <span class="badge badge-hadir">Hadir</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center"><?php echo $absensi['menit_terlambat'] > 0 ? $absensi['menit_terlambat'] . 'm' : '-'; ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <?php endif; ?>
            
            <?php if (count($detail_lembur) > 0 || count($detail_tambahan) > 0): ?>
            <div class="lembur-card" style="margin: 4px 0 !important;">
                <h6 class="d-flex justify-content-between align-items-center mb-3">
                    <span><i class="fas fa-clock me-2"></i>Detail Lembur</span>
                    <button class="btn btn-sm btn-outline-secondary d-md-none" type="button" data-bs-toggle="collapse" data-bs-target="#lemburDetail">
                        <i class="fas fa-chevron-down"></i>
                    </button>
                </h6>
                <div class="collapse d-md-block" id="lemburDetail">
                    <?php if (count($detail_lembur) > 0): ?>
                    <div class="table-responsive mb-3">
                        <table class="table table-sm table-bordered">
                            <thead class="table-light">
                                <tr>
                                    <th>Tanggal</th>
                                    <th>Jam</th>
                                    <th>Tarif/Jam</th>
                                    <th>Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($detail_lembur as $lembur): ?>
                                <tr>
                                    <td><?php echo date('d/m/y', strtotime($lembur['tanggal_lembur'])); ?></td>
                                    <td><?php echo $lembur['jam_lembur']; ?> jam</td>
                                    <td class="text-nowrap">Rp <?php echo number_format($lembur['tarif_lembur'], 0, ',', '.'); ?></td>
                                    <td class="text-lembur text-nowrap">+ Rp <?php echo number_format($lembur['total'], 0, ',', '.'); ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php endif; ?>
                    
                    <?php if (count($detail_tambahan) > 0): ?>
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered">
                            <thead class="table-light">
                                <tr>
                                    <th>Keterangan Lembur Manual</th>
                                    <th>Jumlah</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($detail_tambahan as $tambahan): ?>
                                <tr>
                                    <td class="small"><?php echo htmlspecialchars($tambahan['keterangan']); ?></td>
                                    <td class="text-lembur small">+ Rp <?php echo number_format($tambahan['jumlah'], 0, ',', '.'); ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php endif; ?>
                    
                    <div class="mt-2">
                        <strong class="small">Total Lembur:</strong> 
                        <span class="badge badge-lembur float-end">
                            + Rp <?php echo number_format($total_lembur, 0, ',', '.'); ?>
                        </span>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <?php if (count($detail_kasbon) > 0 || count($detail_gaji_tambahan) > 0): ?>
            <div class="lembur-card" style="margin: 4px 0 !important;">
                <h6 class="d-flex justify-content-between align-items-center mb-2">
                    <span><i class="fas fa-money-bill me-2"></i>Potongan & Tambahan Lainnya</span>
                    <button class="btn btn-sm btn-outline-secondary d-md-none" type="button" data-bs-toggle="collapse" data-bs-target="#tambahDetail">
                        <i class="fas fa-chevron-down"></i>
                    </button>
                </h6>
                <div class="collapse d-md-block" id="tambahDetail">
                    <?php if (count($detail_kasbon) > 0): ?>
                    <div class="table-responsive mb-3">
                        <table class="table table-sm table-bordered">
                            <thead class="table-light">
                                <tr>
                                    <th>Tanggal</th>
                                    <th>Keterangan</th>
                                    <th>Jumlah</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($detail_kasbon as $kasbon): ?>
                                <tr>
                                    <td><?php echo date('d/m/y', strtotime($kasbon['tanggal_pengajuan'])); ?></td>
                                    <td class="small"><?php echo htmlspecialchars($kasbon['keperluan'] ?? '-'); ?></td>
                                    <td class="text-danger text-nowrap">- Rp <?php echo number_format($kasbon['nominal'], 0, ',', '.'); ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php endif; ?>
                    
                    <?php if (count($detail_gaji_tambahan) > 0): ?>
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered">
                            <thead class="table-light">
                                <tr>
                                    <th>Tanggal</th>
                                    <th>Jenis</th>
                                    <th>Keterangan</th>
                                    <th>Jumlah</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php 
                                    $jenis_labels = [
                                        'hari_minggu' => 'Hari Minggu',
                                                    'uang_makan_malam' => 'Uang Makan Kerja Malam',
                                                    'thr' => 'THR',
                                                    'lainnya' => 'Lainnya',
                                                    'bayaran_harian' => 'Tambahan Gaji Harian',
                                                    'proyek_tunjangan' => 'Tambahan Tunjangan Proyek'
                                    ];
                                ?>
                                <?php foreach ($detail_gaji_tambahan as $tambahan): ?>
                                <tr>
                                    <td><?php echo date('d/m/y', strtotime($tambahan['tanggal'])); ?></td>
                                    <td class="small"><?php echo $jenis_labels[$tambahan['jenis']] ?? $tambahan['jenis']; ?></td>
                                    <td class="small"><?php echo htmlspecialchars($tambahan['keterangan'] ?? '-'); ?></td>
                                    <td class="text-success text-nowrap">+ Rp <?php echo number_format($tambahan['jumlah'], 0, ',', '.'); ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php endif; ?>
                    
                    <div class="mt-2">
                        <?php if ($total_kasbon > 0): ?>
                            <div class="mb-2">
                                <strong class="small">Total Kasbon:</strong> 
                                <span class="badge bg-danger float-end">
                                    - Rp <?php echo number_format($total_kasbon, 0, ',', '.'); ?>
                                </span>
                            </div>
                        <?php endif; ?>
                        <?php if ($total_gaji_tambahan > 0): ?>
                            <div>
                                <strong class="small">Total Gaji Tambahan:</strong> 
                                <span class="badge bg-success float-end">
                                    + Rp <?php echo number_format($total_gaji_tambahan, 0, ',', '.'); ?>
                                </span>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php endif; ?>
            
            <h6 class="mb-2"><i class="fas fa-calculator me-2"></i>Perhitungan Gaji (Tipe: <?php echo ucfirst($data_gaji['tipe_gaji'] ?? 'harian'); ?>)</h6>
            <div class="table-responsive" style="margin: 0 !important;">
                <table class="table-detail mb-4">
                    <thead>
                        <tr>
                            <th class="text-nowrap">Keterangan</th>
                            <th class="text-nowrap">Jumlah</th>
                            <th class="text-nowrap">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $tipe_gaji = $data_gaji['tipe_gaji'] ?? 'harian';
                        if ($tipe_gaji == 'bulanan'):
                        ?>
                        <tr>
                            <td><strong>Gaji Pokok Bulanan</strong></td>
                            <td class="text-center">1 bulan</td>
                            <td class="text-nowrap">Rp <?php echo number_format($gaji_kotor, 0, ',', '.'); ?></td>
                        </tr>
                        <tr>
                            <td>Uang Makan Harian (Rp <?php echo number_format($data_gaji['uang_makan_harian'] ?? 0, 0, ',', '.'); ?>)</td>
                            <td class="text-center"><?php echo $data_gaji['hari_kerja'] ?? 0; ?> hari</td>
                            <td class="text-success text-nowrap">+ Rp <?php echo number_format($uang_makan, 0, ',', '.'); ?></td>
                        </tr>
                        <tr>
                            <td>Uang Transport Harian (Rp <?php echo number_format($data_gaji['uang_transport'] ?? 0, 0, ',', '.'); ?>)</td>
                            <td class="text-center"><?php echo $data_gaji['hari_kerja'] ?? 0; ?> hari</td>
                            <td class="text-success text-nowrap">+ Rp <?php echo number_format($uang_transport, 0, ',', '.'); ?></td>
                        </tr>
                        <?php if ($tunjangan_proyek_bulanan > 0): ?>
                        <tr>
                            <td><strong>Tunjangan Proyek Bulanan</strong></td>
                            <td class="text-center">1 bulan</td>
                            <td class="text-success text-nowrap">+ Rp <?php echo number_format($tunjangan_proyek_bulanan, 0, ',', '.'); ?></td>
                        </tr>
                        <?php endif; ?>
                        <tr>
                            <td><strong>Pulsa HP</strong></td>
                            <td class="text-center">1 bulan</td>
                            <td class="text-success text-nowrap">+ Rp <?php echo number_format($pulsa_hp_bulanan, 0, ',', '.'); ?></td>
                        </tr>
                        <tr>
                            <td><strong>Lain-lain</strong></td>
                            <td class="text-center">1 bulan</td>
                            <td class="text-success text-nowrap">+ Rp <?php echo number_format($lain_lain_bulanan, 0, ',', '.'); ?></td>
                        </tr>
                        <?php else: ?>
                        <tr>
                            <td>Gaji Harian (Rp <?php echo number_format($data_gaji['gaji_per_hari'] ?? $settings['gaji_per_hari'], 0, ',', '.'); ?>)</td>
                            <td class="text-center"><?php echo $data_gaji['hari_kerja'] ?? 0; ?> hari</td>
                            <td class="text-nowrap">Rp <?php echo number_format($gaji_kotor, 0, ',', '.'); ?></td>
                        </tr>
                        <tr>
                            <td>Uang Makan Harian (Rp <?php echo number_format($data_gaji['uang_makan_harian'] ?? 0, 0, ',', '.'); ?>)</td>
                            <td class="text-center"><?php echo $data_gaji['hari_kerja'] ?? 0; ?> hari</td>
                            <td class="text-success text-nowrap">+ Rp <?php echo number_format($uang_makan, 0, ',', '.'); ?></td>
                        </tr>
                        <tr>
                            <td>Uang Transport Harian (Rp <?php echo number_format($data_gaji['uang_transport'] ?? 0, 0, ',', '.'); ?>)</td>
                            <td class="text-center"><?php echo $data_gaji['hari_kerja'] ?? 0; ?> hari</td>
                            <td class="text-success text-nowrap">+ Rp <?php echo number_format($uang_transport, 0, ',', '.'); ?></td>
                        </tr>
                        <tr>
                            <td>Tunjangan Proyek Harian (Rp <?php echo number_format($data_gaji['tunjangan_proyek'] ?? 0, 0, ',', '.'); ?>)</td>
                            <td class="text-center"><?php echo $data_gaji['hari_kerja'] ?? 0; ?> hari</td>
                            <td class="text-success text-nowrap">+ Rp <?php echo number_format($tunjangan_proyek, 0, ',', '.'); ?></td>
                        </tr>
                        <?php endif; ?>
                        <?php if ($tipe_gaji != 'bulanan'): ?>
                        <tr>
                            <td>Potongan Keterlambatan (<?php echo $settings['potongan_terlambat']; ?>% per hari)</td>
                            <td class="text-center"><?php echo $data_gaji['hari_terlambat'] ?? 0; ?> hari</td>
                            <td class="text-danger text-nowrap">- Rp <?php echo number_format($potongan_terlambat, 0, ',', '.'); ?></td>
                        </tr>
                        <?php endif; ?>
                        <?php if ($total_lembur > 0): ?>
                        <tr class="highlight-lembur">
                            <td>Tambahan Lembur</td>
                            <td class="text-center">
                                <?php 
                                $total_jam = ($data_gaji['total_jam_lembur'] ?? 0);
                                $jam_text = number_format($total_jam, 1) . ' jam';
                                if ($total_tambahan_manual > 0) {
                                    $jam_text .= ' + manual';
                                }
                                echo $jam_text;
                                ?>
                            </td>
                            <td class="text-lembur text-nowrap">+ Rp <?php echo number_format($total_lembur, 0, ',', '.'); ?></td>
                        </tr>
                        <?php endif; ?>
                        <?php if ($total_kasbon > 0): ?>
                        <tr>
                            <td>Kasbon</td>
                            <td></td>
                            <td class="text-danger text-nowrap">- Rp <?php echo number_format($total_kasbon, 0, ',', '.'); ?></td>
                        </tr>
                        <?php endif; ?>
                        <?php if ($total_gaji_tambahan > 0): ?>
                        <tr>
                            <td>Gaji Tambahan</td>
                            <td></td>
                            <td class="text-success text-nowrap">+ Rp <?php echo number_format($total_gaji_tambahan, 0, ',', '.'); ?></td>
                        </tr>
                        <?php endif; ?>
                    </tbody>
                    <tfoot>
                        <tr class="table-success">
                            <td colspan="2"><strong>TOTAL GAJI BERSIH</strong></td>
                            <td class="text-nowrap"><strong>Rp <?php echo number_format($gaji_bersih, 0, ',', '.'); ?></strong></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            
            <div class="mt-2 pt-2 border-top" style="margin-top: 4px !important;">
                <div class="row">
                    <div class="col-md-6">
                        <p class="mb-1 small">Karyawan,</p>
                        <br>
                        <p class="mb-0"><strong><?php echo htmlspecialchars($karyawan['nama_lengkap']); ?></strong></p>
                    </div>
                    <div class="col-md-6 text-end">
                        <p class="mb-1 small"><?php echo htmlspecialchars($settings['nama_instansi'] ?? 'Perusahaan'); ?>,</p>
                        <br>
                        <p class="mb-0"><strong>Bendahara / HRD</strong></p>
                    </div>
                </div>
            </div>
            
            <div class="mt-2 text-center" style="margin-top: 4px !important;">
                <small class="text-muted" style="font-size: 9px;">
                    Slip gaji ini dicetak secara otomatis oleh sistem.<br>
                    *Gaji bersih sudah termasuk potongan, lembur, dan tambahan gaji
                </small>
            </div>
        </div>

        <!-- Action Buttons (Mobile) -->
        <div class="btn-group-mobile d-md-none no-print mt-3">
            <button class="btn btn-success" onclick="window.print()">
                <i class="fas fa-print me-2"></i>Cetak Slip
            </button>
            <button class="btn btn-outline-primary" onclick="downloadSlip()">
                <i class="fas fa-download me-2"></i>Download
            </button>
        </div>

        <!-- Informasi -->
        <div class="alert alert-info no-print">
            <h6><i class="fas fa-info-circle me-2"></i>Informasi</h6>
            <ul class="mb-0 small">
                <?php if (($data_gaji['tipe_gaji'] ?? 'harian') == 'bulanan'): ?>
                <li><strong>Tipe Gaji:</strong> Bulanan - Gaji Pokok Rp <?php echo number_format($data_gaji['gaji_pokok'] ?? 0, 0, ',', '.'); ?></li>
                <li><strong>Tunjangan Bulanan:</strong> Rp <?php echo number_format($data_gaji['uang_makan_harian'] ?? 0, 0, ',', '.'); ?>/hari makan + Rp <?php echo number_format($data_gaji['uang_transport'] ?? 0, 0, ',', '.'); ?>/hari transport</li>
                <li><strong>Catatan:</strong> Karyawan bulanan tidak ada potongan keterlambatan, hanya bonus jika hadir penuh sesuai kebijakan perusahaan</li>
                <?php else: ?>
                <li><strong>Tipe Gaji:</strong> Harian - Rp <?php echo number_format($data_gaji['gaji_per_hari'] ?? 0, 0, ',', '.'); ?> per hari kerja</li>
                <li><strong>Allowances Harian:</strong> Rp <?php echo number_format($data_gaji['uang_makan_harian'] ?? 0, 0, ',', '.'); ?>/hari makan + Rp <?php echo number_format($data_gaji['uang_transport'] ?? 0, 0, ',', '.'); ?>/hari transport</li>
                <li><strong>Kasbon:</strong> Langsung di potong dari gaji</li>
                <?php endif; ?>
                <li><strong>Lembur:</strong> Diakumulasi dari pengajuan lembur yang disetujui</li>
                <li>Untuk koreksi atau pertanyaan, silakan hubungi admin/HRD</li>
            </ul>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Mobile sidebar functionality
        document.addEventListener('DOMContentLoaded', function() {

            const mobileMenuBtn = document.getElementById('toggleSidebar'); // FIX
            const closeSidebarBtn = document.getElementById('closeSidebar');
            const sidebar = document.getElementById('sidebar');
            const sidebarOverlay = document.getElementById('sidebarOverlay');
            const loadingSpinner = document.getElementById('loadingSpinner');

            function toggleSidebar() {
                sidebar.classList.toggle('show');        // pakai "show" sesuai CSS kamu
                sidebarOverlay.classList.toggle('show');
                document.body.style.overflow = sidebar.classList.contains('show') ? 'hidden' : '';
            }

            if (mobileMenuBtn) mobileMenuBtn.addEventListener('click', toggleSidebar);
            if (closeSidebarBtn) closeSidebarBtn.addEventListener('click', toggleSidebar);
            if (sidebarOverlay) sidebarOverlay.addEventListener('click', toggleSidebar);
            
            // Close sidebar when clicking on a link (mobile)
            document.querySelectorAll('.sidebar-nav .nav-link').forEach(link => {
                link.addEventListener('click', () => {
                    if (window.innerWidth < 768) {
                        toggleSidebar();
                    }
                });
            });
            
            // Show loading spinner on form submit
            document.querySelectorAll('form').forEach(form => {
                form.addEventListener('submit', () => {
                    loadingSpinner.classList.add('active');
                });
            });
            
            // Hide loading spinner when page is loaded
            window.addEventListener('load', () => {
                loadingSpinner.classList.remove('active');
            });
        });
        
        // Update date range when month changes
        function updateDateRange() {
            const monthInput = document.querySelector('input[name="bulan"]');
            const dariInput = document.querySelector('input[name="dari"]');
            const sampaiInput = document.querySelector('input[name="sampai"]');
            
            if (monthInput.value) {
                // Tutup buku: dari 24 bulan sebelumnya sampai 23 bulan ini
                // Contoh: Maret -> 24 Feb - 23 Mar
                const selectedMonth = new Date(monthInput.value + '-24');
                selectedMonth.setMonth(selectedMonth.getMonth() - 1);
                const startDate = selectedMonth.toISOString().split('T')[0];
                
                const endMonth = new Date(monthInput.value + '-23');
                const endDate = endMonth.toISOString().split('T')[0];
                
                dariInput.value = startDate;
                sampaiInput.value = endDate;
            }
        }
        
        // Validate dates
        function validateDates() {
            const dariInput = document.querySelector('input[name="dari"]');
            const sampaiInput = document.querySelector('input[name="sampai"]');
            
            if (dariInput.value && sampaiInput.value) {
                const dariDate = new Date(dariInput.value);
                const sampaiDate = new Date(sampaiInput.value);
                
                if (sampaiDate < dariDate) {
                    alert('Tanggal "Sampai" tidak boleh kurang dari tanggal "Dari"');
                    sampaiInput.value = dariInput.value;
                }
            }
        }
        
        // Reset filter
        function resetFilter() {
            const today = new Date();
            const currentMonth = today.toISOString().slice(0, 7);
            
            // Tutup buku: dari 24 bulan sebelumnya sampai 23 bulan ini
            const resetMonth = new Date(currentMonth + '-24');
            resetMonth.setMonth(resetMonth.getMonth() - 1);
            const firstDay = resetMonth.toISOString().split('T')[0];
            
            const endMonth = new Date(currentMonth + '-23');
            const lastDay = endMonth.toISOString().split('T')[0];
            
            document.querySelector('input[name="bulan"]').value = currentMonth;
            document.querySelector('input[name="dari"]').value = firstDay;
            document.querySelector('input[name="sampai"]').value = lastDay;
            
            // Submit form
            document.getElementById('filterForm').submit();
        }
        
        // Download slip as PDF/HTML
        function downloadSlip() {
            const slipContent = document.querySelector('.slip-card').innerHTML;
            const printWindow = window.open('', '_blank');
            
            printWindow.document.write(`
                <!DOCTYPE html>
                <html>
                <head>
                    <title>Slip Gaji - <?php echo $karyawan['nama_lengkap']; ?></title>
                    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
                    <style>
                        body { 
                            font-family: Arial, sans-serif; 
                            margin: 20px;
                            font-size: 11px;
                        }
                        .slip-card { 
                            background: white;
                            border-radius: 10px;
                            padding: 15px;
                            border: 1px solid #e9ecef;
                        }
                        .slip-header {
                            text-align: center;
                            border-bottom: 2px solid #dee2e6;
                            padding-bottom: 10px;
                            margin-bottom: 15px;
                        }
                        .table-detail {
                margin-bottom: 2px !important;
                            width: 100%;
                            border-collapse: collapse;
                        }
                        .table-detail th, .table-detail td {
                            border: 1px solid #dee2e6;
                            padding: 5px 6px;
                        }
                        .table-detail th {
                            background-color: #f8f9fa;
                        }
                        .text-lembur {
                            color: #17a2b8;
                        }
                        .highlight-lembur {
                            background-color: #e7f3ff !important;
                        }
                        .table-success {
                            background-color: #d1e7dd;
                        }
                        @media print {
                            body { margin: 0; padding: 0; }
                            .slip-card { border: none; padding: 10px; }
                        }
                    </style>
                </head>
                <body>
                    <div class="container">
                        <div class="slip-card">
                            ${slipContent}
                        </div>
                    </div>
                    <script>
                        window.onload = function() {
                            window.print();
                            setTimeout(function() {
                                window.close();
                            }, 1000);
                        }
                    <\/script>
                </body>
                </html>
            `);
            
            printWindow.document.close();
        }
        
        // Prevent zoom on input focus in iOS
        document.addEventListener('touchstart', function(event) {
            if (event.target.tagName === 'INPUT' || event.target.tagName === 'SELECT' || event.target.tagName === 'TEXTAREA') {
                event.target.style.fontSize = '16px';
            }
        });
        
        document.addEventListener('blur', function(event) {
            if (event.target.tagName === 'INPUT' || event.target.tagName === 'SELECT' || event.target.tagName === 'TEXTAREA') {
                event.target.style.fontSize = '';
            }
        }, true);
        
        // Handle orientation change
        window.addEventListener('orientationchange', function() {
            setTimeout(() => {
                window.scrollTo(0, 0);
            }, 100);
        });
    </script>
</body>
</html>