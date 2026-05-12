<?php
$title = "Gaji & Slip Gaji";
require_once '../includes/config.php';
require_once '../includes/functions.php';

checkLogin();

if ($_SESSION['role'] != 'admin') {
    header('Location: ../karyawan/dashboard.php');
    exit;
}

// Ambil pengaturan
$settings = getSettings();

// Ambil parameter filter
$filter_tipe = isset($_GET['filter_tipe']) ? $_GET['filter_tipe'] : 'bulanan';
$bulan = isset($_GET['bulan']) ? $_GET['bulan'] : date('Y-m');
$tanggal_mulai = isset($_GET['tanggal_mulai']) ? $_GET['tanggal_mulai'] : null;
$tanggal_selesai = isset($_GET['tanggal_selesai']) ? $_GET['tanggal_selesai'] : null;

// Array nama bulan Indonesia
$bulan_indonesia = [
    1 => 'Januari',
    2 => 'Februari',
    3 => 'Maret',
    4 => 'April',
    5 => 'Mei',
    6 => 'Juni',
    7 => 'Juli',
    8 => 'Agustus',
    9 => 'September',
    10 => 'Oktober',
    11 => 'November',
    12 => 'Desember'
];

// Tentukan periode berdasarkan filter
if ($filter_tipe == 'harian') {
    // Filter harian: gunakan tanggal yang dipilih atau default bulan ini
    if (!$tanggal_mulai) $tanggal_mulai = date('Y-m-01');
    if (!$tanggal_selesai) $tanggal_selesai = date('Y-m-t');
    
    $periode = date('d/m/Y', strtotime($tanggal_mulai)) . ' - ' . date('d/m/Y', strtotime($tanggal_selesai));
    $periode_subtitle = 'Periode Harian';
} else {
    // Filter bulanan: TUTUP BUKU tanggal 23 (24 - 23 bulan berikutnya)
    // Jika bulan = 2026-03 (Maret), maka: 24 Feb 2026 - 23 Mar 2026 (Gaji Maret dihitung dari Feb 24 - Mar 23)
    // Jika bulan = 2026-02 (Feb), maka: 24 Jan 2026 - 23 Feb 2026 (Gaji Feb dihitung dari Jan 24 - Feb 23)
    
    $tanggal_mulai_period = new DateTime($bulan . '-24');
    $tanggal_mulai_period->modify('-1 month'); // Mundur 1 bulan untuk mulai di bulan sebelumnya
    $tanggal_mulai = $tanggal_mulai_period->format('Y-m-d');
    
    $tanggal_selesai_period = new DateTime($bulan . '-23'); // Selesai di hari ke 23 bulan ini
    $tanggal_selesai = $tanggal_selesai_period->format('Y-m-d');
    
    $timestamp = strtotime($bulan . '-01');
$nama_bulan = $bulan_indonesia[(int)date('n', $timestamp)];
$tahun = date('Y', $timestamp);

$periode = $nama_bulan . ' ' . $tahun;
    $periode_subtitle = 'Periode Bulanan';
}

// Validasi tanggal
if ($tanggal_mulai > $tanggal_selesai) {
    $tanggal_selesai = $tanggal_mulai;
}

// Hitung total hari kerja dalam periode (exclude weekend)
// Untuk bulanan: hitung dalam periode tutup buku (24-23)
// Untuk harian: hitung dalam periode yang dipilih
$start_date = new DateTime($tanggal_mulai);
$end_date = new DateTime($tanggal_selesai);
$total_working_days_bulan = 0;
$current = clone $start_date;

while ($current <= $end_date) {
    // 0 = Sunday, 6 = Saturday
    $day_of_week = $current->format('w');
    if ($day_of_week != 0 && $day_of_week != 6) {
        $total_working_days_bulan++;
    }
    $current->modify('+1 day');
}

// Hitung gaji berdasarkan filter
if ($filter_tipe == 'harian') {

    $stmt = $pdo->prepare("
        SELECT 
            k.id,
            k.nik,
            k.nama_lengkap,
            k.jabatan,
            k.tipe_gaji,
            COALESCE(k.gaji_per_hari, ?) as gaji_per_hari,
            COALESCE(k.gaji_pokok, 0) as gaji_pokok,
            COALESCE(k.uang_makan_harian, 0) as uang_makan_harian,
            COALESCE(k.uang_transport, 0) as uang_transport,
            COALESCE(k.tunjangan_proyek, 0) as tunjangan_proyek,
            COALESCE(k.tunjangan_proyek_bulanan, 0) as tunjangan_proyek_bulanan,
            COALESCE(k.pulsa_hp_bulanan, 0) as pulsa_hp_bulanan,
            COALESCE(k.lain_lain_bulanan, 0) as lain_lain_bulanan,

            -- GAJI TAMBAHAN
            (
                SELECT COALESCE(SUM(jumlah),0)
                FROM gaji_tambahan gt
                WHERE gt.karyawan_id = k.id
                AND gt.tanggal BETWEEN ? AND ?
            ) as total_gaji_tambahan,

            -- KASBON
            (
                SELECT COALESCE(SUM(nominal),0)
                FROM kasbon kb
                WHERE kb.karyawan_id = k.id
                AND kb.status = 'disetujui'
                AND kb.tanggal_disetujui BETWEEN ? AND ?
            ) as total_kasbon,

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

        WHERE COALESCE(k.tipe_gaji, 'harian') IN ('harian', 'bulanan')

        ORDER BY k.nama_lengkap
    ");;

    $stmt->execute([
        $settings['gaji_per_hari'],

        $tanggal_mulai, // gaji tambahan
        $tanggal_selesai,

        $tanggal_mulai, // kasbon
        $tanggal_selesai,

        $tanggal_mulai, // absensi
        $tanggal_selesai,

        $tanggal_mulai, // lembur
        $tanggal_selesai
    ]);

} else {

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

            -- GAJI TAMBAHAN
            (
                SELECT COALESCE(SUM(jumlah),0)
                FROM gaji_tambahan gt
                WHERE gt.karyawan_id = k.id
                AND gt.tanggal BETWEEN ? AND ?
            ) as total_gaji_tambahan,

            -- KASBON
            (
                SELECT COALESCE(SUM(nominal),0)
                FROM kasbon kb
                WHERE kb.karyawan_id = k.id
                AND kb.status = 'disetujui'
                AND kb.tanggal_disetujui BETWEEN ? AND ?
            ) as total_kasbon,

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

        WHERE COALESCE(k.tipe_gaji, 'harian') IN ('harian', 'bulanan')

        ORDER BY k.nama_lengkap
    ");

    $stmt->execute([
        $settings['gaji_per_hari'],

        $tanggal_mulai, // gaji tambahan
        $tanggal_selesai,

        $tanggal_mulai, // kasbon
        $tanggal_selesai,

        $tanggal_mulai, // absensi
        $tanggal_selesai,

        $tanggal_mulai, // lembur
        $tanggal_selesai
    ]);
}


$data_gaji = $stmt->fetchAll();

// Ambil gaji tambahan manual (lembur manual) berdasarkan filter


// Hitung total gaji
$total_gaji = 0;
$total_gaji_kotor = 0;
$total_potongan = 0;
$total_lembur = 0;
$total_kasbon = 0;
$total_gaji_tambahan = 0;



foreach ($data_gaji as $gaji) {
    // Tentukan gaji kotor berdasarkan tipe
    $tipe_gaji = $gaji['tipe_gaji'] ?? 'harian';
    if ($tipe_gaji == 'bulanan') {
        // BULANAN: Gaji Pokok adalah FULL AMOUNT (tidak di-prorate)
        $gaji_kotor = $gaji['gaji_pokok'];
        // Tunjangan Proyek Bulanan adalah FULL AMOUNT (fixed, tidak di-prorate)
        $tunjangan_proyek_bulanan = $gaji['tunjangan_proyek_bulanan'];
        // Pulsa HP dan Lain-lain adalah FULL AMOUNT (fixed, tidak di-prorate)
        $pulsa_hp_bulanan = $gaji['pulsa_hp_bulanan'];
        $lain_lain_bulanan = $gaji['lain_lain_bulanan'];
        // Allowances hanya untuk hari yang HADIR
        $uang_makan = $gaji['uang_makan_harian'] * $gaji['hari_kerja'];
        $uang_transport = $gaji['uang_transport'] * $gaji['hari_kerja'];
        $tunjangan_proyek = 0; // Tidak digunakan untuk bulanan
        $potongan_terlambat = 0; // Bulanan tidak ada potongan keterlambatan per hari
    } else {
        // HARIAN: gaji kotor dari gaji_per_hari * hari_kerja
        $gaji_kotor = $gaji['gaji_per_hari'] * $gaji['hari_kerja'];
        $tunjangan_proyek_bulanan = 0; // Tidak digunakan untuk harian
        $pulsa_hp_bulanan = 0; // Tidak digunakan untuk harian
        $lain_lain_bulanan = 0; // Tidak digunakan untuk harian
        // Harian: allowances hanya untuk hari yang HADIR
        $uang_makan = $gaji['uang_makan_harian'] * $gaji['hari_kerja'];
        $uang_transport = $gaji['uang_transport'] * $gaji['hari_kerja'];
        $tunjangan_proyek = $gaji['tunjangan_proyek'] * $gaji['hari_kerja'];
        $potongan_terlambat = ($gaji['gaji_per_hari'] * $settings['potongan_terlambat'] / 100) * $gaji['hari_terlambat'];
    }
    
    // Tambahan lembur dari tabel lembur
    $uang_lembur = $gaji['total_uang_lembur'];
    
    // Tambahan lembur manual dari tabel gaji_tambahan
    $total_lembur_karyawan = $uang_lembur;
    $potongan_kasbon = $gaji['total_kasbon'];
    $total_tambahan = $gaji['total_gaji_tambahan'];
    
    // Gaji bersih: gaji kotor + allowances + tunjangan + lembur - potongan - kasbon + gaji tambahan
    $gaji_bersih = $gaji_kotor
        + $uang_makan
        + $uang_transport
        + $tunjangan_proyek
        + $tunjangan_proyek_bulanan
        + $pulsa_hp_bulanan
        + $lain_lain_bulanan
        + $total_lembur_karyawan
        - $potongan_terlambat
        - $potongan_kasbon
        + $total_tambahan;






    $total_kasbon += $gaji['total_kasbon'];
    $total_gaji_tambahan += $total_tambahan;
    

    $total_gaji += $gaji_bersih;
    $total_gaji_kotor += $gaji_kotor;
    $total_potongan += $potongan_terlambat;
    $total_lembur += $total_lembur_karyawan;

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
        .card-gaji {
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.08);
            border: 1px solid #e9ecef;
            margin-bottom: 20px;
        }
        .table-gaji th {
            background-color: #f8f9fa;
            font-weight: 600;
            border-bottom: 2px solid #dee2e6;
            padding: 12px 15px;
        }
        .table-gaji td {
            padding: 12px 15px;
            vertical-align: middle;
        }
        .badge-kerja {
            background-color: #28a745;
            font-size: 0.8em;
        }
        .badge-terlambat {
            background-color: #ffc107;
            color: #212529;
            font-size: 0.8em;
        }
        .badge-lembur {
            background-color: #17a2b8;
            font-size: 0.8em;
        }
        .btn-slip {
            background-color: #007bff;
            color: white;
            border: none;
            border-radius: 6px;
            padding: 6px 12px;
            font-size: 0.85em;
            transition: all 0.3s;
        }
        .btn-slip:hover {
            background-color: #0056b3;
            transform: translateY(-1px);
        }
        .summary-card {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 10px;
        }
        .summary-card-secondary {
            background: linear-gradient(135deg, #17a2b8 0%, #138496 100%);
            color: white;
            border-radius: 10px;
        }
        .info-box {
            background-color: #e9f7fe;
            border-left: 4px solid #17a2b8;
            padding: 15px;
            border-radius: 0 8px 8px 0;
        }
        .total-gaji {
            font-weight: 700;
            color: #28a745;
        }
        .total-lembur {
            font-weight: 700;
            color: #17a2b8;
        }
        .karyawan-avatar {
            width: 35px;
            height: 35px;
            border-radius: 50%;
            background-color: #007bff;
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            font-size: 0.9em;
        }
        .slip-content {
            border: 1px solid #dee2e6;
            border-radius: 8px;
            padding: 25px;
            background-color: white;
        }
        .slip-header {
            border-bottom: 2px solid #007bff;
            padding-bottom: 15px;
            margin-bottom: 20px;
        }
        
        /* Nama Karyawan Display */
        .karyawan-info-screen {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .karyawan-info-print {
            display: none !important;
        }
        
        /* Filter styles */
        .filter-tabs .nav-link {
            color: #6c757d;
            border: 1px solid #dee2e6;
            border-bottom: none;
            border-radius: 6px 6px 0 0;
            margin-right: 5px;
        }
        .filter-tabs .nav-link.active {
            background-color: #f8f9fa;
            color: #007bff;
            border-bottom-color: #f8f9fa;
            font-weight: 600;
        }
        .filter-content {
            border: 1px solid #dee2e6;
            border-top: none;
            border-radius: 0 0 6px 6px;
            padding: 15px;
            background-color: #f8f9fa;
        }
        
        /* Hide print header saat view normal */
        .no-print-view {
            display: none !important;
        }
        
        .print-header {
            display: none !important;
        }
        
        /* Styles untuk cetak */
        @media print {
            * {
                margin: 0 !important;
                padding: 0 !important;
            }
            
            html, body {
                width: 100%;
                height: 100%;
                margin: 0;
                padding: 0;
            }
            
            body {
                font-family: Arial, sans-serif;
                font-size: 10px;
                line-height: 1.3;
                color: #000;
            }
            
            .no-print {
                display: none !important;
                visibility: hidden !important;
            }
            
            .sidebar, 
            .navbar,
            .d-flex.justify-content-between,
            .row.mb-4.no-print,
            .info-box,
            .card-header.bg-white,
            .btn,
            .karyawan-name-print + .no-print,
            .d-flex.align-items-center.no-print {
                display: none !important;
                visibility: hidden !important;
            }
            
            .main-content {
                margin: 0 !important;
                padding: 5px !important;
                width: 100% !important;
                background: white !important;
            }
            
            .card-gaji {
                border: 1px solid #000 !important;
                box-shadow: none !important;
                margin: 0 0 5px 0 !important;
                page-break-inside: avoid;
            }
            
            .card-header {
                background-color: #f0f0f0 !important;
                border: 1px solid #000 !important;
                border-bottom: 2px solid #000 !important;
                padding: 5px 10px !important;
                margin: 0 !important;
            }
            
            .card-body {
                padding: 5px !important;
                margin: 0 !important;
            }
            
            .table {
                width: 100% !important;
                border-collapse: collapse;
                font-size: 9px;
                margin: 0 !important;
                page-break-inside: avoid;
            }
            
            .table-gaji {
                width: 100% !important;
                border-collapse: collapse;
            }
            
            .table thead {
                background-color: #f0f0f0 !important;
                display: table-header-group;
            }
            
            .table th,
            .table td {
                border: 1px solid #000 !important;
                padding: 4px 5px !important;
                text-align: left;
                word-break: break-word;
            }
            
            .table th {
                font-weight: bold !important;
                background-color: #e0e0e0 !important;
                text-align: center;
            }
            
            .table-gaji th,
            .table-gaji td {
                padding: 3px 4px !important;
            }
            
            .karyawan-avatar,
            .btn-slip,
            .badge,
            .text-muted.small {
                display: none !important;
            }
            
            .karyawan-info-print {
                display: block !important;
            }
            
            .karyawan-info-screen {
                display: none !important;
            }
            
            .lembur-screen {
                display: none !important;
            }
            
            .lembur-print {
                display: block !important;
                font-size: 9px !important;
            }
            
            .karyawan-tipe-print {
                display: block !important;
                font-size: 9px !important;
            }
            
            .karyawan-tipe-screen {
                display: none !important;
            }
            
            .harikerja-tipe-print {
                display: block !important;
                font-size: 9px !important;
            }
            
            .harikerja-tipe-screen {
                display: none !important;
            }
            
            .terlambat-tipe-print {
                display: block !important;
                font-size: 9px !important;
            }
            
            .terlambat-tipe-screen {
                display: none !important;
            }
            
            .lembur-screen {
                display: none !important;
            }
            
            .lembur-print {
                display: block !important;
                font-size: 9px !important;
            }
            
            .text-success {
                color: #000 !important;
            }
            
            .text-danger {
                color: #000 !important;
            }
            
            .text-primary {
                color: #000 !important;
            }
            
            .text-center {
                text-align: center !important;
            }
            
            .text-end {
                text-align: right !important;
            }
            
            .text-muted {
                color: #666 !important;
                font-size: 8px;
            }
            
            .highlight-lembur {
                background-color: #f5f5f5 !important;
            }
            
            .table-info,
            .table-warning,
            .table-primary,
            .table-success {
                background-color: #f0f0f0 !important;
            }
            
            /* Print header */
            .print-header {
                display: block !important;
                text-align: center;
                margin: 0 !important;
                padding: 10px 0 !important;
                border-bottom: 2px solid #000;
                font-weight: bold;
                font-size: 12px !important;
                page-break-after: avoid;
            }
            
            .print-header h4 {
                margin: 2px 0 !important;
                font-size: 14px !important;
            }
            
            .print-header p {
                margin: 2px 0 !important;
                font-size: 9px !important;
            }
            
            h4, h5, h6 {
                margin: 5px 0 2px 0 !important;
                font-size: 11px !important;
            }
            
            p {
                margin: 1px 0 !important;
                font-size: 9px !important;
            }
            
            /* Page breaks */
            .card-gaji {
                page-break-inside: avoid;
            }
            
            tbody tr {
                page-break-inside: avoid;
            }
            
            @page {
                size: A4 landscape;
                margin: 5mm;
            }
        }
            .print-header h4 {
                margin: 0;
                font-size: 18px;
            }
            .print-header p {
                margin: 5px 0 0 0;
                font-size: 12px;
            }
            
            /* PERBAIKAN: Pastikan nama karyawan tetap terlihat saat mode cetak */
            .karyawan-name-print {
                display: block !important;
                font-weight: bold;
                margin-bottom: 2px;
            }
            .karyawan-nik-print {
                display: block !important;
                font-size: 10px;
                color: #666;
            }
        }
        
        .print-header {
            display: none;
        }
        
        .highlight-lembur {
            background-color: #e7f3ff !important;
            font-weight: 600;
        }
        .text-lembur {
            color: #17a2b8;
        }
        
        /* PERBAIKAN: Kelas untuk nama karyawan di mode cetak */
        .karyawan-name-print {
            display: none;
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
    <!-- Sidebar -->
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
                    <a class="nav-link active" href="gaji.php">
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
        <!-- Header untuk cetak -->
        <div class="print-header no-print-view" style="display: none;">
            <h4>LAPORAN GAJI KARYAWAN</h4>
            <p id="print-type-info" style="display: none;"></p>
            <p id="print-periode-info"><?php echo $periode_subtitle; ?>: <?php echo $periode; ?> | Dicetak pada: <?php echo date('d/m/Y H:i'); ?></p>
            
            <!-- Hidden data yang bisa diakses JavaScript -->
            <script>
                var karyawanData = <?php 
                    $data_untuk_js = [];
                    foreach ($data_gaji as $g) {
                        $data_untuk_js[] = [
                            'id' => $g['id'],
                            'nik' => $g['nik'],
                            'nama' => $g['nama_lengkap'],
                            'tipe' => $g['tipe_gaji'],
                            'hari_kerja' => $g['hari_kerja']
                        ];
                    }
                    echo json_encode($data_untuk_js);
                ?>;
            </script>
        </div>

        <div class="d-flex justify-content-between align-items-center mb-4 no-print">
            <div class="d-flex">
                <div class="dropdown">
                    <button class="btn btn-success dropdown-toggle no-print" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="fas fa-print me-2"></i>Cetak Laporan
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li><a class="dropdown-item cetak-laporan-btn" href="#" data-laporan-type="bulanan">
                            <i class="fas fa-calendar-alt me-2"></i>Karyawan Bulanan
                        </a></li>
                        <li><a class="dropdown-item cetak-laporan-btn" href="#" data-laporan-type="harian">
                            <i class="fas fa-calendar-day me-2"></i>Karyawan Harian
                        </a></li>
                    </ul>
                </div>
            </div>
        </div>

        <!-- Filter Section -->
        <div class="card shadow-sm border-0 rounded-4 mb-4 no-print card-gaji">
    <div class="card-body p-4">
        <h5 class="fw-semibold mb-4">
            <i class="fas fa-filter me-2 text-primary"></i>
            Filter Periode Gaji
        </h5>

        <form method="GET" id="filterForm">
            <input type="hidden" name="filter_tipe" id="filter_tipe" value="<?php echo $filter_tipe; ?>">

            <!-- Modern Tabs -->
            <ul class="nav nav-pills nav-justified bg-light rounded-3 p-2 mb-4" id="filterTab" role="tablist">
                <li class="nav-item">
                    <button class="nav-link rounded-3 <?php echo ($filter_tipe == 'bulanan') ? 'active' : ''; ?>"
                        id="bulanan-tab"
                        data-bs-toggle="tab"
                        data-bs-target="#bulanan"
                        type="button"
                        data-tipe="bulanan">
                        <i class="fas fa-calendar-alt me-2"></i>Bulanan
                    </button>
                </li>
                <li class="nav-item">
                    <button class="nav-link rounded-3 <?php echo ($filter_tipe == 'harian') ? 'active' : ''; ?>"
                        id="harian-tab"
                        data-bs-toggle="tab"
                        data-bs-target="#harian"
                        type="button"
                        data-tipe="harian">
                        <i class="fas fa-calendar-day me-2"></i>Harian
                    </button>
                </li>
            </ul>

            <div class="tab-content">

                <!-- BULANAN -->
                <div class="tab-pane fade <?php echo ($filter_tipe == 'bulanan') ? 'show active' : ''; ?>" id="bulanan">
                    <div class="row g-3 align-items-end">

                        <div class="col-md-5">
                            <label class="form-label fw-medium">Pilih Bulan</label>
                            <input type="month" class="form-control rounded-3" 
                                   name="bulan" value="<?php echo $bulan; ?>">

                            <small class="text-muted d-block mt-2">
                                Periode Tutup Buku: Tgl 24 - 23
                            </small>

                            <small class="text-primary fw-medium">
                                <?php 
                                $info_start = new DateTime($bulan . '-24');
                                $info_start->modify('-1 month');
                                $info_end = new DateTime($bulan . '-23');
                                echo date('d M Y', strtotime($info_start->format('Y-m-d'))) 
                                     . ' - ' . 
                                     date('d M Y', strtotime($info_end->format('Y-m-d')));
                                ?>
                            </small>
                        </div>

                        <div class="col-md-3">
                            <button type="submit" class="btn btn-primary w-100 rounded-3 shadow-sm">
                                <i class="fas fa-check me-2"></i>Terapkan Filter
                            </button>
                        </div>

                    </div>
                </div>

                <!-- HARIAN -->
                <div class="tab-pane fade <?php echo ($filter_tipe == 'harian') ? 'show active' : ''; ?>" id="harian">
                    <div class="row g-3 align-items-end">

                        <div class="col-md-4">
                            <label class="form-label fw-medium">Tanggal Mulai</label>
                            <input type="date" class="form-control rounded-3" 
                                   name="tanggal_mulai" value="<?php echo $tanggal_mulai; ?>">
                        </div>

                        <div class="col-md-4">
                            <label class="form-label fw-medium">Tanggal Selesai</label>
                            <input type="date" class="form-control rounded-3" 
                                   name="tanggal_selesai" value="<?php echo $tanggal_selesai; ?>">
                        </div>

                        <div class="col-md-4">
                            <button type="submit" class="btn btn-primary w-100 rounded-3 shadow-sm">
                                <i class="fas fa-check me-2"></i>Terapkan Filter
                            </button>
                        </div>

                    </div>
                </div>

            </div>
        </form>
    </div>
</div>

        <!-- Ringkasan Gaji -->
        <div class="row mb-4 no-print">
            <div class="col-md-2">
                <div class="card summary-card">
                    <div class="card-body">
                        <div class="d-flex justify-content-between">
                            <div>
                                <h5 class="card-title text-white">Total Gaji</h5>
                                <h3 class="text-white">Rp <?php echo number_format($total_gaji, 0, ',', '.'); ?></h3>
                                <small class="text-white-50"><?php echo $periode_subtitle; ?></small>
                            </div>
                            <div class="align-self-center">
                                <i class="fas fa-money-bill-wave fa-2x text-white-50"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-2">
                <div class="card card-gaji">
                    <div class="card-body">
                        <div class="d-flex justify-content-between">
                            <div>
                                <h5 class="card-title">Gaji Kotor</h5>
                                <h3 class="text-primary">Rp <?php echo number_format($total_gaji_kotor, 0, ',', '.'); ?></h3>
                                <small class="text-muted"><?php echo $periode_subtitle; ?></small>
                            </div>
                            <div class="align-self-center">
                                <i class="fas fa-cash-register fa-2x text-primary"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-2">
                <div class="card summary-card-secondary">
                    <div class="card-body">
                        <div class="d-flex justify-content-between">
                            <div>
                                <h5 class="card-title text-white">Total Lembur</h5>
                                <h3 class="text-white">Rp <?php echo number_format($total_lembur, 0, ',', '.'); ?></h3>
                                <small class="text-white-50"><?php echo $periode_subtitle; ?></small>
                            </div>
                            <div class="align-self-center">
                                <i class="fas fa-clock fa-2x text-white-50"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-2">
                <div class="card card-gaji">
                    <div class="card-body">
                        <div class="d-flex justify-content-between">
                            <div>
                                <h5 class="card-title">Gaji Tambahan</h5>
                                <h3 class="text-primary">
                                    Rp <?php echo number_format($total_gaji_tambahan, 0, ',', '.'); ?>
                                </h3>
                                <small class="text-muted"><?php echo $periode_subtitle; ?></small>
                            </div>
                            <div class="align-self-center">
                                <i class="fas fa-plus-circle fa-2x text-primary"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-md-2">
            <div class="card card-gaji">
                    <div class="card-body">
                        <div class="d-flex justify-content-between">
                            <div>
                                <h5 class="card-title">Kasbon</h5>
                                <h3 class="text-danger">
                                    Rp <?php echo number_format($total_kasbon ?? 0, 0, ',', '.'); ?>
                                </h3>
                                <small class="text-muted"><?php echo $periode_subtitle; ?></small>
                            </div>
                            <div class="align-self-center">
                                <i class="fas fa-hand-holding-usd fa-2x text-danger"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-md-2">
                <div class="card card-gaji">
                    <div class="card-body">
                        <div class="d-flex justify-content-between">
                            <div>
                                <h5 class="card-title">Potongan</h5>
                                <h3 class="text-danger">Rp <?php echo number_format($total_potongan, 0, ',', '.'); ?></h3>
                                <small class="text-muted"><?php echo $periode_subtitle; ?></small>
                            </div>
                            <div class="align-self-center">
                                <i class="fas fa-minus-circle fa-2x text-danger"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Informasi Pengaturan -->
        <div class="info-box mb-4 no-print">
            <h6><i class="fas fa-info-circle me-2"></i>Informasi Pengaturan Gaji</h6>
            <div class="row mt-2">
                <div class="col-md-3">
                    <p class="mb-1"><strong>Gaji Standar:</strong> Rp <?php echo number_format($settings['gaji_per_hari'], 0, ',', '.'); ?> per hari</p>
                </div>
                <div class="col-md-3">
                    <p class="mb-1"><strong>Potongan Keterlambatan:</strong> <?php echo $settings['potongan_terlambat']; ?>% per hari terlambat</p>
                </div>
                <div class="col-md-3">
                    <p class="mb-1"><strong>Periode:</strong> <?php echo $periode; ?></p>
                    <?php if ($filter_tipe == 'bulanan'): ?>
                    <small class="text-muted"><?php echo date('d M Y', strtotime($tanggal_mulai)); ?> - <?php echo date('d M Y', strtotime($tanggal_selesai)); ?></small>
                    <?php else: ?>
                    <small class="text-muted"><?php echo date('d M Y', strtotime($tanggal_mulai)); ?> - <?php echo date('d M Y', strtotime($tanggal_selesai)); ?></small>
                    <?php endif; ?>
                </div>
                <div class="col-md-3">
                    <p class="mb-0"><strong>Total Karyawan:</strong> <?php echo count($data_gaji); ?> orang</p>
                </div>
            </div>
        </div>
        
        

        <!-- Tabel Gaji Karyawan -->
        <div class="card card-gaji">
            <div class="card-header bg-white no-print">
                <h5 class="card-title mb-0">Rekap Gaji Karyawan - <?php echo $periode; ?></h5>
                <!-- DEBUG: Shows current filter_tipe value -->
                <small class="text-muted" style="display:none;" id="debug-filter">Filter: <?php echo $filter_tipe; ?></small>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover table-gaji mb-0">
                        <thead>
                            <tr>
                                <th>Nama Karyawan</th>
                                <th>Jabatan</th>
                                <th>Tipe</th>
                                <?php if ($filter_tipe == 'harian'): ?>
                                    <th>Gaji/Hari</th>
                                <?php else: ?>
                                    <th>Gaji Pokok</th>
                                <?php endif; ?>
                                <th>Makan</th>
                                <th>Transport</th>
                                <th>Proyek</th>
                                <th>Pulsa HP</th>
                                <th>Lain-lain</th>
                                <th>Hari Kerja</th>
                                <th>Gaji Harian</th>
                                <th>Terlambat</th>
                                <th>Gaji Kotor</th>
                                <th class="header-potongan" style="<?php echo ($filter_tipe == 'bulanan') ? 'display:none;' : ''; ?>">Potongan</th>
                                <th>Kasbon</th>
                                <th>Lembur</th>
                                <th>Gaji Tambahan</th>
                                <th>Gaji Bersih</th>
                                <th class="text-center no-print">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($data_gaji as $gaji): ?>
                                <?php
                                // Tentukan tipe gaji karyawan
                                $tipe_karyawan = $gaji['tipe_gaji'] ?? 'harian';
                                
                                // Kalkulasi gaji kotor berdasarkan tipe
                                if ($tipe_karyawan == 'bulanan') {
                                    // BULANAN: Gaji Pokok adalah FULL AMOUNT (tidak di-prorate)
                                    $gaji_kotor = $gaji['gaji_pokok'];
                                    $tunjangan_proyek_bulanan = $gaji['tunjangan_proyek_bulanan'];
                                    $potongan_terlambat = 0; // Bulanan tidak kena potongan
                                } else {
                                    // HARIAN: per hari × hari kerja
                                    $gaji_kotor = $gaji['gaji_per_hari'] * $gaji['hari_kerja'];
                                    $tunjangan_proyek_bulanan = 0;
                                    $potongan_terlambat = ($gaji['gaji_per_hari'] * $settings['potongan_terlambat'] / 100) * $gaji['hari_terlambat'];
                                }
                                
                                // Kalkulasi tunjangan / allowances
                                $uang_makan = $gaji['uang_makan_harian'] * $gaji['hari_kerja'];
                                $uang_transport = $gaji['uang_transport'] * $gaji['hari_kerja'];
                                $tunjangan_proyek = ($tipe_karyawan == 'bulanan') ? 0 : ($gaji['tunjangan_proyek'] * $gaji['hari_kerja']);
                                
                                // Tambahan lembur dari tabel lembur
                                $uang_lembur = $gaji['total_uang_lembur'];
                                
                                // Tambahan lembur manual dari tabel gaji_tambahan
                                $total_lembur_karyawan = $uang_lembur;
                                $potongan_kasbon = $gaji['total_kasbon'];
                                $total_tambahan = $gaji['total_gaji_tambahan'];

                                // Gaji bersih: gaji kotor + allowances + tunjangan + lembur - potongan - kasbon + gaji tambahan
                                $gaji_bersih = $gaji_kotor
                                + $uang_makan
                                + $uang_transport
                                + $tunjangan_proyek
                                + $tunjangan_proyek_bulanan
                                + (($tipe_karyawan == 'bulanan') ? $gaji['pulsa_hp_bulanan'] : 0)
                                + (($tipe_karyawan == 'bulanan') ? $gaji['lain_lain_bulanan'] : 0)
                                + $total_lembur_karyawan
                                - $potongan_terlambat
                                - $potongan_kasbon
                                + $total_tambahan;




                                ?>
                                <tr class="<?php echo ($total_lembur_karyawan > 0) ? 'highlight-lembur' : ''; ?>">
                                    <td>
                                        <!-- Versi Print - Hanya Nama & NIK -->
                                        <div class="karyawan-info-print">
                                            <strong><?php echo htmlspecialchars($gaji['nama_lengkap']); ?></strong>
                                            <div class="text-muted small">NIK: <?php echo $gaji['nik']; ?></div>
                                        </div>
                                        
                                        <!-- Versi Screen - Avatar + Nama -->
                                        <div class="karyawan-info-screen">
                                            <div class="karyawan-avatar me-3">
                                                <?php echo strtoupper(substr($gaji['nama_lengkap'], 0, 1)); ?>
                                            </div>
                                            <div>
                                                <strong><?php echo htmlspecialchars($gaji['nama_lengkap']); ?></strong>
                                                <div class="text-muted small">NIK: <?php echo $gaji['nik']; ?></div>
                                            </div>
                                        </div>
                                    </td>
                                    <td><?php echo htmlspecialchars($gaji['jabatan']); ?></td>
                                    <td>
                                        <!-- Versi Print - Text biasa -->
                                        <div class="karyawan-tipe-print" style="display:none; font-size:11px;">
                                            <?php echo ($gaji['tipe_gaji'] == 'bulanan') ? 'Bulanan' : 'Harian'; ?>
                                        </div>
                                        <!-- Versi Screen - Badge -->
                                        <div class="karyawan-tipe-screen">
                                            <?php 
                                                $tipe = $gaji['tipe_gaji'] ?? 'harian';
                                                if ($tipe == 'bulanan'): 
                                            ?>
                                                <span class="badge bg-success">Bulanan</span>
                                            <?php else: ?>
                                                <span class="badge bg-primary">Harian</span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <?php if ($filter_tipe == 'harian'): ?>
                                        <td>Rp <?php echo number_format($gaji['gaji_per_hari'], 0, ',', '.'); ?>/hari</td>
                                    <?php else: ?>
                                        <td>Rp <?php echo number_format($gaji['gaji_pokok'], 0, ',', '.'); ?></td>
                                    <?php endif; ?>
                                    <td>Rp <?php echo number_format($gaji['uang_makan_harian'],0,',','.'); ?></td>
                                    <td>Rp <?php echo number_format($gaji['uang_transport'],0,',','.'); ?></td>
                                    <td>
                                        <?php 
                                            $tipe = $gaji['tipe_gaji'] ?? 'harian';
                                            if ($tipe == 'bulanan'): 
                                        ?>
                                            Rp <?php echo number_format($gaji['tunjangan_proyek_bulanan'],0,',','.'); ?>
                                        <?php else: ?>
                                            Rp <?php echo number_format($gaji['tunjangan_proyek'],0,',','.'); ?>
                                        <?php endif; ?>
                                    </td>
                                    <?php
                                        // Pulsa HP - Selalu tampilkan, tapi 0 untuk harian
                                        $pulsa_hp_tampil = ($gaji['tipe_gaji'] ?? 'harian') === 'bulanan' ? $gaji['pulsa_hp_bulanan'] : 0;
                                        $lain_lain_tampil = ($gaji['tipe_gaji'] ?? 'harian') === 'bulanan' ? $gaji['lain_lain_bulanan'] : 0;
                                    ?>
                                    <td>Rp <?php echo number_format($pulsa_hp_tampil, 0, ',', '.'); ?></td>
                                    <td>Rp <?php echo number_format($lain_lain_tampil, 0, ',', '.'); ?></td>

                                    <td>
                                        <!-- Versi Print - Text biasa -->
                                        <div class="harikerja-tipe-print" style="display:none; font-size:11px;">
                                            <?php echo $gaji['hari_kerja']; ?> hari
                                        </div>
                                        <!-- Versi Screen - Badge -->
                                        <div class="harikerja-tipe-screen">
                                            <span class="badge badge-kerja"><?php echo $gaji['hari_kerja']; ?> hari</span>
                                        </div>
                                    </td>
                                    <td>
                                        <?php 
                                            $tipe = $gaji['tipe_gaji'] ?? 'harian';
                                            if ($tipe == 'harian'): 
                                        ?>
                                            Rp <?php echo number_format($gaji['gaji_per_hari'] * $gaji['hari_kerja'], 0, ',', '.'); ?>
                                        <?php else: ?>
                                            Rp 0
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <!-- Versi Print - Text angka -->
                                        <div class="terlambat-tipe-print" style="display:none; font-size:11px;">
                                            <?php echo $gaji['hari_terlambat'] > 0 ? $gaji['hari_terlambat'] : '0'; ?>
                                        </div>
                                        <!-- Versi Screen - Badge -->
                                        <div class="terlambat-tipe-screen">
                                            <?php if ($gaji['hari_terlambat'] > 0): ?>
                                                <span class="badge badge-terlambat"><?php echo $gaji['hari_terlambat']; ?> hari</span>
                                                <?php if ($filter_tipe == 'harian' && $gaji['total_menit_terlambat'] > 0): ?>
                                                    <div class="text-muted small"><?php echo $gaji['total_menit_terlambat']; ?> menit</div>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <span class="badge bg-success">0 hari</span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td>Rp <?php echo number_format($gaji_kotor, 0, ',', '.'); ?></td>
                                    <td class="text-danger row-potongan" style="<?php echo ($filter_tipe == 'bulanan') ? 'display:none;' : ''; ?>">- Rp <?php echo number_format($potongan_terlambat, 0, ',', '.'); ?></td>
                                    <td class="text-danger">
                                        <?php if ($gaji['total_kasbon'] > 0): ?>
                                            - Rp <?php echo number_format($gaji['total_kasbon'],0,',','.'); ?>
                                        <?php else: ?>
                                            Rp 0
                                        <?php endif; ?>
                                    </td>

                                    <td class="text-lembur">
                                        <!-- Versi Screen - Hanya nominal -->
                                        <div class="lembur-screen">
                                            <?php if ($total_lembur_karyawan > 0): ?>
                                                + Rp <?php echo number_format($total_lembur_karyawan, 0, ',', '.'); ?>
                                            <?php else: ?>
                                                Rp 0
                                            <?php endif; ?>
                                        </div>
                                        <!-- Versi Print - Format Rp X.XXX (Y jam) -->
                                        <div class="lembur-print" style="display:none;">
                                            <?php if ($total_lembur_karyawan > 0): ?>
                                                Rp <?php echo number_format($total_lembur_karyawan, 0, ',', '.'); ?> (<?php echo number_format($gaji['total_jam_lembur'], 1); ?> jam)
                                            <?php else: ?>
                                                Rp 0 (0 jam)
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td class="text-primary">
                                        <?php if ($total_tambahan > 0): ?>
                                            + Rp <?php echo number_format($total_tambahan,0,',','.'); ?>
                                        <?php else: ?>
                                            Rp 0
                                        <?php endif; ?>
                                    </td>

                                    <td class="total-gaji">Rp <?php echo number_format($gaji_bersih, 0, ',', '.'); ?></td>
                                    <td class="text-center no-print">
                                        <button class="btn btn-slip" data-bs-toggle="modal" data-bs-target="#slipModal<?php echo $gaji['id']; ?>">
                                            <i class="fas fa-file-invoice me-1"></i>Slip
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot class="table-light">
                            <tr>
                                <td><strong>TOTAL:</strong></td>
                                <td></td>
                                <td></td>
                                <td></td>
                                <td></td>
                                <td></td>
                                <td></td>
                                <td></td>
                                <td></td>
                                <td></td>
                                <td></td>
                                <td></td>
                                <td><strong>Rp <?php echo number_format($total_gaji_kotor, 0, ',', '.'); ?></strong></td>
                                <td class="text-danger footer-potongan" style="<?php echo ($filter_tipe == 'bulanan') ? 'display:none;' : ''; ?>"><strong>- Rp <?php echo number_format($total_potongan, 0, ',', '.'); ?></strong></td>
                                <td class="text-danger"><strong>- Rp <?php echo number_format($total_kasbon, 0, ',', '.'); ?></strong></td>
                                <td class="text-lembur"><strong>+ Rp <?php echo number_format($total_lembur, 0, ',', '.'); ?></strong></td>
                                <td class="text-primary"><strong>+ Rp <?php echo number_format($total_gaji_tambahan, 0, ',', '.'); ?></strong></td>
                                <td class="total-gaji"><strong>Rp <?php echo number_format($total_gaji, 0, ',', '.'); ?></strong></td>
                                <td class="no-print"></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Slip Gaji -->
    <?php foreach ($data_gaji as $gaji): ?>
        <?php
        $tipe_gaji_modal = $gaji['tipe_gaji'] ?? 'harian';
        
        // Kalkulasi berdasarkan tipe
        if ($tipe_gaji_modal == 'bulanan') {
            // BULANAN: Gaji Pokok adalah FULL AMOUNT (tidak di-prorate)
            $gaji_kotor = $gaji['gaji_pokok'];
            $tunjangan_proyek_bulanan = $gaji['tunjangan_proyek_bulanan'];
            $potongan_terlambat = 0;
        } else {
            // HARIAN: per hari × hari kerja
            $gaji_kotor = $gaji['gaji_per_hari'] * $gaji['hari_kerja'];
            $tunjangan_proyek_bulanan = 0;
            $potongan_terlambat = ($gaji['gaji_per_hari'] * $settings['potongan_terlambat'] / 100) * $gaji['hari_terlambat'];
        }
        
        $uang_makan = $gaji['uang_makan_harian'] * $gaji['hari_kerja'];
        $uang_transport = $gaji['uang_transport'] * $gaji['hari_kerja'];
        $tunjangan_proyek = ($tipe_gaji_modal == 'bulanan') ? 0 : ($gaji['tunjangan_proyek'] * $gaji['hari_kerja']);
        
        // Tambahan lembur dari tabel lembur
        $uang_lembur = $gaji['total_uang_lembur'];
        
        // Tambahan lembur manual dari tabel gaji_tambahan
        $total_lembur_karyawan = $uang_lembur;
        $potongan_kasbon = $gaji['total_kasbon'];
        $total_tambahan = $gaji['total_gaji_tambahan'];
        
        // Gaji bersih: gaji kotor + allowances + tunjangan + lembur - potongan - kasbon + gaji tambahan
        $gaji_bersih = $gaji_kotor
            + $uang_makan
            + $uang_transport
            + $tunjangan_proyek
            + $tunjangan_proyek_bulanan
            + (($tipe_gaji_modal == 'bulanan') ? $gaji['pulsa_hp_bulanan'] : 0)
            + (($tipe_gaji_modal == 'bulanan') ? $gaji['lain_lain_bulanan'] : 0)
            + $total_lembur_karyawan
            - $potongan_terlambat
            - $potongan_kasbon
            + $total_tambahan;





        
        // Ambil detail lembur untuk slip gaji berdasarkan filter
        $detail_lembur = [];
        try {
            if ($filter_tipe == 'harian') {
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
                $stmt->execute([$gaji['id'], $tanggal_mulai, $tanggal_selesai]);
            } else {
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
                $stmt->execute([$gaji['id'], $tanggal_mulai, $tanggal_selesai]);
            }
            $detail_lembur = $stmt->fetchAll();
        } catch (Exception $e) {
            // Tabel lembur belum ada
        }
        
        // Ambil detail gaji_tambahan untuk slip gaji berdasarkan filter
        $detail_gaji_tambahan = [];
        try {
            if ($filter_tipe == 'harian') {
                $stmt = $pdo->prepare("
                    SELECT 
                        tanggal,
                        jenis,
                        jumlah,
                        keterangan
                    FROM gaji_tambahan 
                    WHERE karyawan_id = ?
                        AND tanggal BETWEEN ? AND ?
                    ORDER BY tanggal, jenis
                ");
                $stmt->execute([$gaji['id'], $tanggal_mulai, $tanggal_selesai]);
            } else {
                $stmt = $pdo->prepare("
                    SELECT 
                        tanggal,
                        jenis,
                        jumlah,
                        keterangan
                    FROM gaji_tambahan 
                    WHERE karyawan_id = ?
                        AND tanggal BETWEEN ? AND ?
                    ORDER BY tanggal, jenis
                ");
                $stmt->execute([$gaji['id'], $tanggal_mulai, $tanggal_selesai]);
            }
            $detail_gaji_tambahan = $stmt->fetchAll();
        } catch (Exception $e) {
            // Tabel gaji_tambahan belum ada
        }
     



        $total_kasbon_karyawan = $gaji['total_kasbon']; // INI KUNCINYA


        ?>
        <div class="modal fade no-print" id="slipModal<?php echo $gaji['id']; ?>" tabindex="-1">
            <div class="modal-dialog modal-lg">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title">Slip Gaji - <?php echo $gaji['nama_lengkap']; ?></h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="slip-content">
                            <div class="slip-header text-center">
                                <h4 class="text-primary mb-2">SLIP GAJI KARYAWAN PT. NAREHAN SUKSES ABADI</h4>
                                <p class="mb-1 text-muted">Periode: <?php echo $periode; ?></p>
                                <p class="mb-1 text-muted">Jenis: <?php echo $periode_subtitle; ?></p>
                                <p class="text-muted">Tanggal Cetak: <?php echo date('d/m/Y'); ?></p>
                            </div>
                            
                            <div class="row mb-4">
                                <div class="col-md-6">
                                    <div class="border p-3 rounded mb-3">
                                        <h6 class="border-bottom pb-2">Data Karyawan</h6>
                                        <p class="mb-2"><strong>Nama:</strong> <?php echo $gaji['nama_lengkap']; ?></p>
                                        <p class="mb-2"><strong>NIK:</strong> <?php echo $gaji['nik']; ?></p>
                                        <p class="mb-0"><strong>Jabatan:</strong> <?php echo $gaji['jabatan']; ?></p>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="border p-3 rounded mb-3">
                                        <h6 class="border-bottom pb-2">Rekap Kehadiran</h6>
                                        <p class="mb-2"><strong>Periode:</strong> <?php if ($filter_tipe == 'bulanan'): ?><?php echo date('d M Y', strtotime($tanggal_mulai)); ?> - <?php echo date('d M Y', strtotime($tanggal_selesai)); ?>
                    <?php else: ?><?php echo date('d M Y', strtotime($tanggal_mulai)); ?> - <?php echo date('d M Y', strtotime($tanggal_selesai)); ?>
                    <?php endif; ?></p>
                                        <p class="mb-2"><strong>Hari Kerja:</strong> <?php echo $gaji['hari_kerja']; ?> hari</p>
                                        <p class="mb-2"><strong>Hari Terlambat:</strong> <?php echo $gaji['hari_terlambat']; ?> hari</p>
                                        <p class="mb-0"><strong>Total Menit Terlambat:</strong> <?php echo $gaji['total_menit_terlambat']; ?> menit</p>
                                    </div>
                                </div>
                            </div>
                            
                            <?php if (count($detail_lembur) > 0): ?>

                            <div class="mb-4">
                                <h6 class="border-bottom pb-2">Detail Lembur</h6>
                                <?php if (count($detail_lembur) > 0): ?>
                                <div class="table-responsive mb-3">
                                    <table class="table table-sm table-bordered">
                                        <thead class="table-light">
                                            <tr>
                                                <th>Tanggal</th>
                                                <th>Jam Lembur</th>
                                                <th>Tarif/Jam</th>
                                                <th>Total</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($detail_lembur as $lembur): ?>
                                            <tr>
                                                <td><?php echo date('d/m/Y', strtotime($lembur['tanggal_lembur'])); ?></td>
                                                <td><?php echo $lembur['jam_lembur']; ?> jam</td>
                                                <td>Rp <?php echo number_format($lembur['tarif_lembur'], 0, ',', '.'); ?></td>
                                                <td>Rp <?php echo number_format($lembur['total'], 0, ',', '.'); ?></td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                                <?php endif; ?>
                                
                            </div>
                            <?php endif; ?>
                            
                            <?php if (count($detail_gaji_tambahan) > 0): ?>
                            <div class="mb-4">
                                <h6 class="border-bottom pb-2">Detail Gaji Tambahan</h6>
                                <div class="table-responsive mb-3">
                                    <table class="table table-sm table-bordered">
                                        <thead class="table-light">
                                            <tr>
                                                <th>Tanggal</th>
                                                <th>Jenis</th>
                                                <th>Keterangan</th>
                                                <th class="text-end">Jumlah</th>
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
                                                <td><?php echo $tambahan['tanggal'] ? date('d/m/Y', strtotime($tambahan['tanggal'])) : '-'; ?></td>
                                                <td><?php echo $jenis_labels[$tambahan['jenis']] ?? $tambahan['jenis']; ?></td>
                                                <td><?php echo $tambahan['keterangan'] ?? '-'; ?></td>
                                                <td class="text-end">Rp <?php echo number_format($tambahan['jumlah'], 0, ',', '.'); ?></td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                            <?php endif; ?>
                            
                            <table class="table table-bordered">
                                <thead class="table-light">
                                    <tr>
                                        <th>Keterangan</th>
                                        <th>Jumlah</th>
                                        <th>Total</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if ($tipe_gaji_modal == 'bulanan'): ?>
                                    <tr>
                                        <td>Gaji Pokok Bulanan</td>
                                        <td>Tetap bulanan</td>
                                        <td>Rp <?php echo number_format($gaji_kotor, 0, ',', '.'); ?></td>
                                    </tr>
                                    <?php else: ?>
                                    <tr>
                                        <td>Gaji Harian (Rp <?php echo number_format($gaji['gaji_per_hari'], 0, ',', '.'); ?>)</td>
                                        <td><?php echo $gaji['hari_kerja']; ?> hari</td>
                                        <td>Rp <?php echo number_format($gaji_kotor, 0, ',', '.'); ?></td>
                                    </tr>
                                    <tr>
                                        <td>Potongan Keterlambatan (<?php echo $settings['potongan_terlambat']; ?>%)</td>
                                        <td><?php echo $gaji['hari_terlambat']; ?> hari</td>
                                        <td class="text-danger">- Rp <?php echo number_format($potongan_terlambat, 0, ',', '.'); ?></td>
                                    </tr>
                                    <?php endif; ?>
                                    <tr>
                                        <td>Uang Makan Harian (Rp <?php echo number_format($gaji['uang_makan_harian'], 0, ',', '.'); ?>)</td>
                                        <td><?php echo $gaji['hari_kerja']; ?> hari hadir</td>
                                        <td class="text-success">+ Rp <?php echo number_format($uang_makan, 0, ',', '.'); ?></td>
                                    </tr>
                                    <tr>
                                        <td>Uang Transport Harian (Rp <?php echo number_format($gaji['uang_transport'], 0, ',', '.'); ?>)</td>
                                        <td><?php echo $gaji['hari_kerja']; ?> hari hadir</td>
                                        <td class="text-success">+ Rp <?php echo number_format($uang_transport, 0, ',', '.'); ?></td>
                                    </tr>
                                    <?php if ($tipe_gaji_modal == 'bulanan'): ?>
                                    <tr>
                                        <td>Tunjangan Proyek Bulanan</td>
                                        <td>Tetap bulanan</td>
                                        <td class="text-success">+ Rp <?php echo number_format($tunjangan_proyek_bulanan, 0, ',', '.'); ?></td>
                                    </tr>
                                    <?php else: ?>
                                    <tr>
                                        <td>Tunjangan Proyek (Rp <?php echo number_format($gaji['tunjangan_proyek'], 0, ',', '.'); ?>)</td>
                                        <td><?php echo $gaji['hari_kerja']; ?> hari hadir</td>
                                        <td class="text-success">+ Rp <?php echo number_format($tunjangan_proyek, 0, ',', '.'); ?></td>
                                    </tr>
                                    <?php endif; ?>
                                    <?php if ($tipe_gaji_modal == 'bulanan'): ?>
                                    <tr>
                                        <td>Pulsa HP</td>
                                        <td>Tetap bulanan</td>
                                        <td class="text-success">+ Rp <?php echo number_format($gaji['pulsa_hp_bulanan'], 0, ',', '.'); ?></td>
                                    </tr>
                                    <tr>
                                        <td>Lain-lain</td>
                                        <td>Tetap bulanan</td>
                                        <td class="text-success">+ Rp <?php echo number_format($gaji['lain_lain_bulanan'], 0, ',', '.'); ?></td>
                                    </tr>
                                    <?php endif; ?>
                                    <?php if ($total_lembur_karyawan > 0): ?>
                                    <tr class="table-info">
                                        <td>Tambahan Lembur</td>
                                        <td><?php echo number_format($gaji['total_jam_lembur'], 1); ?> jam</td>
                                        <td class="text-success">+ Rp <?php echo number_format($total_lembur_karyawan, 0, ',', '.'); ?></td>
                                    </tr>
                                    <?php endif; ?>
                                    <?php if ($total_kasbon_karyawan > 0): ?>
                                    <tr class="table-warning">
                                        <td>Kasbon</td>
                                        <td>-</td>
                                        <td class="text-danger">
                                            - Rp <?php echo number_format($total_kasbon_karyawan, 0, ',', '.'); ?>
                                        </td>
                                    </tr>
                                    <?php endif; ?>
                                  
                                    <?php if ($total_tambahan > 0): ?>
                                    <tr class="table-primary">
                                        <td>Gaji Tambahan</td>
                                        <td>-</td>
                                        <td class="text-success">+ Rp <?php echo number_format($total_tambahan,0,',','.'); ?></td>
                                    </tr>
                                    <?php endif; ?>

                                    <tr class="table-success">
                                        <td><strong>GAJI BERSIH</strong></td>
                                        <td></td>
                                        <td><strong>Rp <?php echo number_format($gaji_bersih, 0, ',', '.'); ?></strong></td>
                                    </tr>
                                </tbody>
                            </table>
                            
                            <div class="mt-4 pt-3 border-top">
                                <div class="row">
                                    <div class="col-md-6">
                                        <p class="mb-1">Karyawan,</p>
                                        <br><br>
                                        <p class="mb-0"><strong><?php echo $gaji['nama_lengkap']; ?></strong></p>
                                    </div>
                                    <div class="col-md-6 text-end">
                                        <p class="mb-1">Admin,</p>
                                        <br><br>
                                        <p class="mb-0"><strong><?php echo $_SESSION['nama_lengkap']; ?></strong></p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>
                        <button type="button" class="btn btn-primary print-slip-btn" data-gaji-id="<?php echo $gaji['id']; ?>">
                            <i class="fas fa-print me-2"></i>Cetak Slip
                        </button>
                    </div>
                </div>
            </div>
        </div>
    <?php endforeach; ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function printSlip(karyawanId) {
            const slipContent = document.querySelector('#slipModal' + karyawanId + ' .slip-content').innerHTML;
            
            // Hitung posisi window agar muncul di tengah layar
            const width = 900;
            const height = 700;
            const left = (screen.width - width) / 2;
            const top = (screen.height - height) / 2;
            
            const printWindow = window.open('', 'print_slip', `width=${width},height=${height},left=${left},top=${top}`);
            
            const htmlContent = `
                <!DOCTYPE html>
                <html>
                <head>
                    <meta charset="UTF-8">
                    <title>Slip Gaji</title>
                    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
                    <style>
                        * { margin: 0; padding: 0; }
                        
                        html {
                            height: 100%;
                        }
                        
                        body { 
                            font-family: 'Segoe UI', Arial, sans-serif; 
                            font-size: 11px;
                            line-height: 1.4;
                            color: #333;
                            display: flex;
                            justify-content: center;
                            align-items: flex-start;
                            min-height: 100vh;
                            padding-top: 20px;
                        }
                        
                        .slip-content {
                            width: 100%;
                            max-width: 8.5in;
                            margin: 0 auto;
                            padding: 20px;
                            background: white;
                        }
                        
                        .slip-header {
                            text-align: center;
                            margin-bottom: 20px;
                            border-bottom: 2px solid #333;
                            padding-bottom: 10px;
                        }
                        
                        .slip-header h4 {
                            font-size: 16px;
                            font-weight: bold;
                            margin: 5px 0;
                        }
                        
                        .slip-header p {
                            font-size: 10px;
                            margin: 3px 0;
                        }
                        
                        .row {
                            display: flex;
                            margin-bottom: 15px;
                            gap: 15px;
                        }
                        
                        .col-md-6 {
                            flex: 1;
                            min-width: 0;
                        }
                        
                        .border {
                            border: 1px solid #333 !important;
                        }
                        
                        .border-bottom {
                            border-bottom: 1px solid #333 !important;
                        }
                        
                        .p-3 {
                            padding: 10px !important;
                        }
                        
                        .mb-3 {
                            margin-bottom: 15px !important;
                        }
                        
                        .mb-4 {
                            margin-bottom: 15px !important;
                        }
                        
                        .rounded {
                            border-radius: 3px !important;
                        }
                        
                        h6 {
                            font-size: 12px;
                            font-weight: bold;
                            margin: 8px 0 5px 0;
                            padding-bottom: 5px;
                            border-bottom: 1px solid #333;
                        }
                        
                        p {
                            margin: 3px 0;
                            font-size: 11px;
                        }
                        
                        .table {
                            width: 100%;
                            border-collapse: collapse;
                            margin: 10px 0;
                            font-size: 10px;
                        }
                        
                        .table th,
                        .table td {
                            border: 1px solid #333;
                            padding: 6px;
                            text-align: left;
                        }
                        
                        .table th {
                            background-color: #f0f0f0;
                            font-weight: bold;
                            text-align: center;
                        }
                        
                        .table td {
                            padding: 5px 6px;
                        }
                        
                        .table-light th {
                            background-color: #f0f0f0 !important;
                        }
                        
                        .table-info {
                            background-color: #e8f4f8 !important;
                        }
                        
                        .table-success {
                            background-color: #e8f5e9 !important;
                        }
                        
                        .table-warning {
                            background-color: #fff3e0 !important;
                        }
                        
                        .table-primary {
                            background-color: #e3f2fd !important;
                        }
                        
                        .text-end {
                            text-align: right !important;
                        }
                        
                        .text-center {
                            text-align: center !important;
                        }
                        
                        .text-lembur {
                            font-weight: bold;
                        }
                        
                        .text-success {
                            color: #2d5016;
                        }
                        
                        .text-danger {
                            color: #c41e3a;
                        }
                        
                        .text-primary {
                            color: #0052cc;
                        }
                        
                        .text-muted {
                            color: #666;
                            font-size: 9px;
                        }
                        
                        .text-white-50 {
                            color: #999;
                        }
                        
                        .small {
                            font-size: 9px;
                        }
                        
                        strong {
                            font-weight: bold;
                        }
                        
                        .mt-4 {
                            margin-top: 20px !important;
                        }
                        
                        .pt-3 {
                            padding-top: 10px !important;
                        }
                        
                        .me-2 {
                            margin-right: 5px !important;
                        }
                        
                        .mb-1 {
                            margin-bottom: 2px !important;
                        }
                        
                        .mb-2 {
                            margin-bottom: 5px !important;
                        }
                        
                        .mb-0 {
                            margin-bottom: 0 !important;
                        }
                        
                        .karyawan-name-print,
                        .karyawan-nik-print {
                            display: block;
                        }
                        
                        .karyawan-nik-print {
                            font-size: 9px;
                            color: #666;
                        }
                        
                        @media print {
                            body { 
                                margin: 0; 
                                padding: 0;
                                display: block;
                                min-height: auto;
                            }
                            .no-print { 
                                display: none !important; 
                            }
                            .slip-content {
                                padding: 10px;
                                max-width: 100%;
                                margin: 0;
                                display: block;
                            }
                            @page {
                                size: A4;
                                margin: 10mm;
                            }
                        }
                    </style>
                </head>
                <body>
                    <div class="slip-content">
                        ${slipContent}
                    </div>
                    <script>
                        setTimeout(function() {
                            window.print();
                        }, 300);
                    <\/script>
                </body>
                </html>
            `;
            
            printWindow.document.write(htmlContent);
            printWindow.document.close();
        }

        // Helper: Extract numeric value from formatted currency/numbers
        function extractNumber(text) {
            if (!text) return 0;
            // Remove "Rp", "+", "-", ".", and spaces, then parse
            const cleaned = text.replace(/[^\d]/g, '');
            return parseInt(cleaned) || 0;
        }
        
        // Helper: Recalculate totals berdasarkan visible rows MENGGUNAKAN SERVER DATA
        function recalculateFooterTotals() {
            let totalGajiKotor = 0;
            let totalKasbon = 0;
            let totalLembur = 0;
            let totalTambahan = 0;
            let totalBersih = 0;
            let totalPotongan = 0;

            const rows = document.querySelectorAll('.table tbody tr:not([style*="display: none"])');
            const footerRow = document.querySelector('.table tfoot tr');
            
            if (!footerRow) return;

            // Tentukan apakah filter harian atau bulanan dari visible rows
            let isHarianData = false;
            if (rows.length > 0) {
                const firstRow = rows[0];
                const typeCell = firstRow.querySelector('td:nth-child(3) .badge');
                isHarianData = typeCell && typeCell.textContent.includes('Harian');
            }

            // Helper function untuk extract angka dari format "Rp 1.000.000" atau "Rp 40.000 (2.0 jam)" atau "+ Rp 50.000"
            function parseAmount(text) {
                if (!text) return 0;
                // Pisahkan jika ada parenthesis seperti "(2.0 jam)"
                const beforeParen = text.split('(')[0];
                // Extract hanya digit dan kemudian parse
                const digits = beforeParen.replace(/\D/g, '');
                return parseInt(digits) || 0;
            }

            // Hitung dari visible rows
            rows.forEach(row => {
                const cells = Array.from(row.querySelectorAll('td'));
                if (cells.length < 18) return; // Skip jika tidak cukup kolom (ditambah 2 untuk Pulsa HP dan Lain-lain)

                // Struktur tabel SEKARANG (after adding Pulsa HP & Lain-lain columns):
                // 0:Nama | 1:Jabatan | 2:Tipe | 3:Gaji/Hari or Pokok | 4:Makan | 5:Transport | 6:Proyek | 7:Pulsa HP | 8:Lain-lain | 9:Hari Kerja | 10:Gaji Harian | 11:Terlambat | 12:Gaji Kotor | 13:Potongan | 14:Kasbon | 15:Lembur | 16:Tambahan | 17:Bersih | 18:Aksi
                const gajiKotorText = cells[12]?.innerText || '0';
                const potongText = cells[13]?.innerText || '0';
                const kasText = cells[14]?.innerText || '0';
                const lembText = cells[15]?.innerText || '0';
                const tambText = cells[16]?.innerText || '0';
                const bersText = cells[17]?.innerText || '0';
                
                const gajiKotor = parseAmount(gajiKotorText);
                const potongan = parseAmount(potongText);
                const kasbon = parseAmount(kasText);
                const lembur = parseAmount(lembText);
                const tambahan = parseAmount(tambText);
                const bersih = parseAmount(bersText);

                totalGajiKotor += gajiKotor;
                totalPotongan += potongan;
                totalKasbon += kasbon;
                totalLembur += lembur;
                totalTambahan += tambahan;
                totalBersih += bersih;
            });

            // Update footer cells
            const footerCells = Array.from(footerRow.querySelectorAll('td'));
            if (footerCells.length > 12) {
                // Footer struktur SEKARANG: TOTAL | - | - | - | - | - | - | - | - | - | - | - | GajiKotor(12) | Potongan(13) | Kasbon(14) | Lembur(15) | Tambahan(16) | Bersih(17) | -(18)
                footerCells[12].innerHTML = '<strong>Rp ' + totalGajiKotor.toLocaleString('id-ID') + '</strong>';
                
                // Potongan selalu di index 13 (hidden saat bulanan via CSS, visible saat harian)
                if (footerCells[13]) footerCells[13].innerHTML = '<strong>- Rp ' + totalPotongan.toLocaleString('id-ID') + '</strong>';
                
                // Kasbon, Lembur, Tambahan, Bersih
                if (footerCells[14]) footerCells[14].innerHTML = '<strong>- Rp ' + totalKasbon.toLocaleString('id-ID') + '</strong>';
                if (footerCells[15]) footerCells[15].innerHTML = '<strong>+ Rp ' + totalLembur.toLocaleString('id-ID') + '</strong>';
                if (footerCells[16]) footerCells[16].innerHTML = '<strong>+ Rp ' + totalTambahan.toLocaleString('id-ID') + '</strong>';
                if (footerCells[17]) footerCells[17].innerHTML = '<strong>Rp ' + totalBersih.toLocaleString('id-ID') + '</strong>';
            }
        }
        
        // Fungsi untuk cetak karyawan bulanan
        function cetakKaryawanBulanan() {
            let totalHariKerja = 0;
            
            // Hitung dari data PHP yang sudah di-embed
            karyawanData.forEach(k => {
                if (k.tipe === 'bulanan') {
                    totalHariKerja += parseInt(k.hari_kerja) || 0;
                }
            });
            
            // Sembunyikan karyawan harian di tabel
            const rows = document.querySelectorAll('.table tbody tr');
            rows.forEach(row => {
                const cells = row.querySelectorAll('td');
                if (cells.length > 2) {
                    const typeCell = cells[2];
                    const typeBadge = typeCell ? typeCell.querySelector('.badge') : null;
                    if (typeBadge && typeBadge.textContent.includes('Harian')) {
                        row.style.display = 'none';
                    }
                }
            });
            
            // Hide kolom Potongan untuk bulanan
            document.querySelectorAll('.header-potongan, .row-potongan, .footer-potongan').forEach(el => {
                el.style.display = 'none';
            });
            
            // Recalculate dan update footer totals
            recalculateFooterTotals();
            
            // Update print header
            document.getElementById('print-type-info').textContent = 
                'Tipe Laporan: Karyawan Bulanan | Total Hari Kerja: ' + totalHariKerja + ' hari';
            document.getElementById('print-type-info').style.display = 'block';
            
            // Cetak
            setTimeout(() => {
                window.print();
                // Restore visibility
                rows.forEach(row => {
                    row.style.display = '';
                });
                document.getElementById('print-type-info').style.display = 'none';
                // Refresh page untuk restore original totals
                location.reload();
            }, 300);
        }
        
        // Fungsi untuk cetak karyawan harian
        function cetakKaryawanHarian() {
            let totalHariKerja = 0;
            
            // Hitung dari data PHP yang sudah di-embed
            karyawanData.forEach(k => {
                if (k.tipe === 'harian') {
                    totalHariKerja += parseInt(k.hari_kerja) || 0;
                }
            });
            
            // Sembunyikan karyawan bulanan di tabel
            const rows = document.querySelectorAll('.table tbody tr');
            rows.forEach(row => {
                const cells = row.querySelectorAll('td');
                if (cells.length > 2) {
                    const typeCell = cells[2];
                    const typeBadge = typeCell ? typeCell.querySelector('.badge') : null;
                    if (typeBadge && typeBadge.textContent.includes('Bulanan')) {
                        row.style.display = 'none';
                    }
                }
            });
            
            // Show kolom Potongan untuk harian
            document.querySelectorAll('.header-potongan, .row-potongan, .footer-potongan').forEach(el => {
                el.style.display = '';
            });
            
            // Recalculate dan update footer totals
            recalculateFooterTotals();
            
            // Update print header
            document.getElementById('print-type-info').textContent = 
                'Tipe Laporan: Karyawan Harian | Total Hari Kerja: ' + totalHariKerja + ' hari';
            document.getElementById('print-type-info').style.display = 'block';
            
            // Cetak
            setTimeout(() => {
                window.print();
                // Restore visibility
                rows.forEach(row => {
                    row.style.display = '';
                });
                document.getElementById('print-type-info').style.display = 'none';
                // Refresh page untuk restore original totals
                location.reload();
            }, 300);
        }

        // Handle tab change untuk mengubah tipe filter
        document.addEventListener('DOMContentLoaded', function() {
            const filterTabs = document.querySelectorAll('#filterTab button[data-tipe]');
            const filterTipeInput = document.getElementById('filter_tipe');
            
            filterTabs.forEach(tab => {
                tab.addEventListener('click', function() {
                    const tipe = this.getAttribute('data-tipe');
                    filterTipeInput.value = tipe;
                    
                    // Reset tanggal jika pindah ke tab bulanan
                    if (tipe === 'bulanan') {
                        const today = new Date();
                        const month = today.toISOString().slice(0, 7);
                        document.getElementById('bulan').value = month;
                    }
                    // Set tanggal default jika pindah ke tab harian
                    else if (tipe === 'harian') {
                        const today = new Date();
                        const firstDay = new Date(today.getFullYear(), today.getMonth(), 1);
                        const lastDay = new Date(today.getFullYear(), today.getMonth() + 1, 0);
                        
                        document.getElementById('tanggal_mulai').value = firstDay.toISOString().slice(0, 10);
                        document.getElementById('tanggal_selesai').value = lastDay.toISOString().slice(0, 10);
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

            // Event listener for print slip button
            document.querySelectorAll('.print-slip-btn').forEach(btn => {
                btn.addEventListener('click', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    const karyawanId = this.getAttribute('data-gaji-id');
                    printSlip(karyawanId);
                });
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
            
            // Cetak laporan button handlers (iOS compatible)
            document.querySelectorAll('.cetak-laporan-btn').forEach(btn => {
                btn.addEventListener('click', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    const type = this.getAttribute('data-laporan-type');
                    if (type === 'bulanan') {
                        cetakKaryawanBulanan();
                    } else if (type === 'harian') {
                        cetakKaryawanHarian();
                    }
                });
            });

        });
    </script>
    <script>
document.querySelectorAll('#filterTab button').forEach(btn => {
    btn.addEventListener('click', function() {
        document.getElementById('filter_tipe').value = this.dataset.tipe;
    });
});
</script>
</body>
</html>