<?php
require_once 'config.php';

// Fungsi untuk hash password
function hashPassword($password) {
    return password_hash($password, PASSWORD_DEFAULT);
}

// Fungsi untuk verify password
function verifyPassword($password, $hashedPassword) {
    return password_verify($password, $hashedPassword);
}

// FUNGSI DIPERBAIKI: Hitung jarak antara dua koordinat GPS
function calculateDistance($lat1, $lon1, $lat2, $lon2) {
    $earth_radius = 6371000; // Radius bumi dalam meter
    
    $dLat = deg2rad($lat2 - $lat1);
    $dLon = deg2rad($lon2 - $lon1);
    
    $a = sin($dLat/2) * sin($dLat/2) + 
         cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * 
         sin($dLon/2) * sin($dLon/2);
    
    $c = 2 * atan2(sqrt($a), sqrt(1-$a));
    $distance = $earth_radius * $c;
    
    return $distance; // dalam meter
}

// Fungsi untuk validasi GPS
function validateGPS($lat1, $lon1, $lat2, $lon2, $radius = 100) {
    if (!$lat1 || !$lon1 || !$lat2 || !$lon2) {
        return false;
    }
    
    $distance = calculateDistance($lat1, $lon1, $lat2, $lon2);
    return $distance <= $radius;
}

// FUNGSI BARU: Validasi GPS untuk karyawan
function validateGPSForKaryawan($user_lat, $user_lng, $accuracy = null) {
    global $pdo;
    
    // Ambil pengaturan lokasi perusahaan
    $settings = getSettings();
    $company_lat = $settings['latitude'];
    $company_lng = $settings['longitude'];
    $radius = $settings['radius_valid'];
    
    // Validasi input koordinat
    if (!$user_lat || !$user_lng) {
        return [
            'valid' => false,
            'message' => '❌ GPS tidak terdeteksi! Harap aktifkan GPS dan izinkan akses lokasi',
            'distance' => null,
            'accuracy' => $accuracy
        ];
    }
    
    // Hitung jarak dari lokasi perusahaan
    $distance = calculateDistance($company_lat, $company_lng, $user_lat, $user_lng);
    
    // Cek apakah dalam radius yang diizinkan
    if ($distance > $radius) {
        return [
            'valid' => false,
            'message' => '❌ Anda berada di luar area kantor (Jarak: ' . round($distance) . 'm). Radius maksimal: ' . $radius . 'm',
            'distance' => round($distance, 2),
            'accuracy' => $accuracy
        ];
    }
    
    // SUKSES: Semua Validasi Lulus
    return [
        'valid' => true,
        'message' => '✅ Lokasi valid - Dalam area kantor (Jarak: ' . round($distance) . 'm)',
        'distance' => round($distance, 2),
        'accuracy' => $accuracy
    ];
}

// ==================== PERBAIKAN UTAMA: FUNGSI HITUNG KETERLAMBATAN ====================

// FUNGSI DIPERBAIKI: Hitung keterlambatan dengan penanganan SHIFT MALAM & FLEKSIBEL yang benar
function hitungKeterlambatan($jam_masuk_aktual, $jam_masuk_standar, $jam_pulang_standar = null, $jenis_jam_kerja = 'shift', $karyawan_id = null) {
    // Set timezone ke Asia/Jakarta
    date_default_timezone_set('Asia/Jakarta');
    
    // Pastikan format waktu konsisten
    if (strlen($jam_masuk_aktual) == 5) {
        $jam_masuk_aktual .= ':00';
    }
    if (strlen($jam_masuk_standar) == 5) {
        $jam_masuk_standar .= ':00';
    }
    if ($jam_pulang_standar && strlen($jam_pulang_standar) == 5) {
        $jam_pulang_standar .= ':00';
    }
    
    // Convert ke timestamp dengan format yang konsisten
    $timestamp_aktual = strtotime($jam_masuk_aktual);
    $timestamp_standar = strtotime($jam_masuk_standar);
    
    // Validasi timestamp
    if ($timestamp_aktual === false || $timestamp_standar === false) {
        error_log("ERROR: Format waktu tidak valid");
        error_log("Aktual: $jam_masuk_aktual, Standar: $jam_masuk_standar");
        return 0;
    }
    
    // Ambil toleransi keterlambatan dari settings
    $settings = getSettings();
    $toleransi_menit = $settings['toleransi_terlambat'] ?? 15;
    
    // Hitung selisih tanpa toleransi terlebih dahulu
    $selisih_detik = $timestamp_aktual - $timestamp_standar;
    $selisih_menit = floor($selisih_detik / 60);
    
    // Jika lebih awal atau tepat waktu, tidak terlambat
    if ($selisih_menit <= 0) {
        return 0;
    }
    
    // PERBAIKAN UTAMA: LOGIKA FLEKSIBEL YANG DIPERBAIKI
    if ($jenis_jam_kerja == 'fleksibel') {
        // Untuk fleksibel, kita hitung keterlambatan dari jam mulai fleksibel
        // Contoh: fleksibel 07:00-22:00, jika masuk 08:00 = terlambat 60 menit
        // Jika masuk 06:00 = lebih awal, tidak terlambat
        // Jika masuk 23:00 = di luar jam fleksibel, akan ditolak di validasi sebelumnya
        
        // Cek apakah karyawan punya jam fleksibel khusus
        if ($karyawan_id) {
            global $pdo;
            $stmt = $pdo->prepare("SELECT jam_fleksibel_mulai FROM karyawan WHERE id = ?");
            $stmt->execute([$karyawan_id]);
            $karyawan = $stmt->fetch();
            
            if ($karyawan && $karyawan['jam_fleksibel_mulai']) {
                $jam_fleksibel_mulai = $karyawan['jam_fleksibel_mulai'];
                if (strlen($jam_fleksibel_mulai) == 5) $jam_fleksibel_mulai .= ':00';
                $timestamp_standar = strtotime($jam_fleksibel_mulai);
                
                // Hitung ulang selisih
                $selisih_detik = $timestamp_aktual - $timestamp_standar;
                $selisih_menit = floor($selisih_detik / 60);
                
                if ($selisih_menit <= 0) {
                    return 0; // Lebih awal atau tepat waktu
                }
            }
        }
        
        // Terapkan toleransi untuk fleksibel juga
        if ($selisih_menit > $toleransi_menit) {
            return $selisih_menit - $toleransi_menit;
        }
        
        return 0; // Dalam toleransi, dianggap tepat waktu
    }
    
    // LOGIKA KHUSUS UNTUK SHIFT MALAM (melewati tengah malam)
    if ($jam_pulang_standar) {
        $timestamp_pulang = strtotime($jam_pulang_standar);
        
        // Jika jam pulang lebih kecil dari jam masuk (contoh: 01:00 < 19:00), berarti shift malam
        if ($timestamp_pulang < $timestamp_standar) {
            // Shift malam: jam pulang hari berikutnya
            $timestamp_pulang += (24 * 3600);
            
            // Untuk shift malam, jika absen setelah tengah malam tapi masih dalam shift
            // Contoh: shift 19:00-01:00, absen jam 00:30
            if ($timestamp_aktual < $timestamp_pulang && $timestamp_aktual >= strtotime('00:00:00')) {
                // Masih dalam shift malam, hitung keterlambatan dari jam masuk standar
                if ($selisih_menit > $toleransi_menit) {
                    return $selisih_menit - $toleransi_menit;
                }
                return 0;
            }
        }
    }
    
    // LOGIKA UNTUK SHIFT NORMAL (tidak melewati tengah malam)
    // Terapkan toleransi
    if ($selisih_menit > $toleransi_menit) {
        return $selisih_menit - $toleransi_menit;
    }
    
    return 0; // Dalam toleransi, dianggap tepat waktu
}

// ==================== FUNGSI SHIFT & FLEKSIBEL ====================

// FUNGSI BARU: Ambil semua shift
function getAllShifts() {
    global $pdo;
    try {
        $stmt = $pdo->query("SELECT * FROM shift ORDER BY jam_masuk");
        return $stmt->fetchAll();
    } catch (PDOException $e) {
        error_log("Error getting shifts: " . $e->getMessage());
        return [];
    }
}

// FUNGSI BARU: Ambil shift berdasarkan ID
function getShiftById($shift_id) {
    global $pdo;
    try {
        $stmt = $pdo->prepare("SELECT * FROM shift WHERE id = ?");
        $stmt->execute([$shift_id]);
        return $stmt->fetch();
    } catch (PDOException $e) {
        error_log("Error getting shift by ID: " . $e->getMessage());
        return null;
    }
}

// FUNGSI BARU: Cek apakah shift adalah shift malam (melewati tengah malam)
function isShiftMalam($jam_masuk, $jam_keluar) {
    if (strlen($jam_masuk) == 5) $jam_masuk .= ':00';
    if (strlen($jam_keluar) == 5) $jam_keluar .= ':00';
    
    $timestamp_masuk = strtotime($jam_masuk);
    $timestamp_keluar = strtotime($jam_keluar);
    
    // Jika jam keluar lebih kecil dari jam masuk, berarti melewati tengah malam
    return $timestamp_keluar < $timestamp_masuk;
}

// FUNGSI DIPERBAIKI: Cek apakah waktu saat ini sesuai untuk shift
function cekWaktuShift($jam_sekarang, $jam_masuk_shift, $jam_keluar_shift, $shift_id) {
    if (strlen($jam_sekarang) == 5) $jam_sekarang .= ':00';
    if (strlen($jam_masuk_shift) == 5) $jam_masuk_shift .= ':00';
    if (strlen($jam_keluar_shift) == 5) $jam_keluar_shift .= ':00';
    
    $timestamp_sekarang = strtotime($jam_sekarang);
    $timestamp_masuk = strtotime($jam_masuk_shift);
    $timestamp_keluar = strtotime($jam_keluar_shift);
    
    // Untuk shift malam, jam keluar di hari berikutnya
    if ($timestamp_keluar < $timestamp_masuk) {
        $timestamp_keluar += (24 * 3600); // Tambah 24 jam
        
        // Jika waktu sekarang sebelum tengah malam, periksa untuk hari ini
        if ($timestamp_sekarang >= $timestamp_masuk) {
            return true; // Masih dalam shift (masih hari yang sama)
        }
        // Jika waktu sekarang setelah tengah malam, periksa untuk hari berikutnya
        else if ($timestamp_sekarang <= ($timestamp_keluar - (24 * 3600))) {
            return true; // Masih dalam shift (sudah hari berikutnya)
        }
    } else {
        // Shift normal (tidak melewati tengah malam)
        return ($timestamp_sekarang >= $timestamp_masuk && $timestamp_sekarang <= $timestamp_keluar);
    }
    
    return false;
}

// FUNGSI BARU: Validasi waktu untuk absensi masuk berdasarkan shift
function validasiWaktuShiftMasuk($jam_sekarang, $jam_masuk_shift, $jam_keluar_shift, $shift_id) {
    // Tambahkan toleransi 2 jam sebelum shift dimulai
    $toleransi_awal = 2 * 3600; // 2 jam dalam detik
    
    if (strlen($jam_sekarang) == 5) $jam_sekarang .= ':00';
    if (strlen($jam_masuk_shift) == 5) $jam_masuk_shift .= ':00';
    if (strlen($jam_keluar_shift) == 5) $jam_keluar_shift .= ':00';
    
    $timestamp_sekarang = strtotime($jam_sekarang);
    $timestamp_masuk = strtotime($jam_masuk_shift);
    $timestamp_keluar = strtotime($jam_keluar_shift);
    
    // Shift malam (melewati tengah malam)
    if ($timestamp_keluar < $timestamp_masuk) {
        $timestamp_keluar += (24 * 3600);
        
        // Jika sekarang sebelum tengah malam
        if ($timestamp_sekarang < strtotime('23:59:59')) {
            // Boleh absen 2 jam sebelum shift dimulai sampai akhir shift
            $waktu_awal_diperbolehkan = $timestamp_masuk - $toleransi_awal;
            return ($timestamp_sekarang >= $waktu_awal_diperbolehkan && $timestamp_sekarang <= $timestamp_keluar);
        } 
        // Jika sekarang setelah tengah malam
        else {
            // Untuk shift malam yang sudah lewat tengah malam, tetap boleh absen
            $timestamp_masuk_tomorrow = $timestamp_masuk + (24 * 3600);
            $waktu_awal_diperbolehkan = $timestamp_masuk_tomorrow - $toleransi_awal;
            return ($timestamp_sekarang >= $waktu_awal_diperbolehkan && $timestamp_sekarang <= $timestamp_keluar);
        }
    } else {
        // Shift normal
        $waktu_awal_diperbolehkan = $timestamp_masuk - $toleransi_awal;
        return ($timestamp_sekarang >= $waktu_awal_diperbolehkan && $timestamp_sekarang <= $timestamp_keluar);
    }
}

// FUNGSI DIPERBAIKI: Cek validitas jam untuk fleksibel dengan waktu maksimal masuk
function cekJamFleksibel($jam_sekarang, $karyawan_id = null) {
    global $pdo;
    
    $settings = getSettings();
    $jam_fleksibel_mulai = $settings['jam_fleksibel_mulai'] ?? '07:00:00';
    $jam_fleksibel_selesai = $settings['jam_fleksibel_selesai'] ?? '22:00:00';
    
    // PERBAIKAN: Tambahkan batas waktu maksimal masuk untuk fleksibel (misal: +3 jam dari jam mulai)
    $jam_fleksibel_maksimal_masuk = date('H:i:s', strtotime($jam_fleksibel_mulai) + (3 * 3600)); // Maksimal 3 jam setelah jam mulai
    
    // Jika ada karyawan_id, cek apakah karyawan memiliki jam kerja khusus
    if ($karyawan_id) {
        $stmt = $pdo->prepare("SELECT jam_fleksibel_mulai, jam_fleksibel_selesai FROM karyawan WHERE id = ?");
        $stmt->execute([$karyawan_id]);
        $karyawan = $stmt->fetch();
        
        if ($karyawan && $karyawan['jam_fleksibel_mulai']) {
            $jam_fleksibel_mulai = $karyawan['jam_fleksibel_mulai'];
            $jam_fleksibel_maksimal_masuk = date('H:i:s', strtotime($jam_fleksibel_mulai) + (3 * 3600));
        }
        if ($karyawan && $karyawan['jam_fleksibel_selesai']) {
            $jam_fleksibel_selesai = $karyawan['jam_fleksibel_selesai'];
        }
    }
    
    $jam_sekarang_ts = strtotime($jam_sekarang);
    $jam_mulai_ts = strtotime($jam_fleksibel_mulai);
    $jam_selesai_ts = strtotime($jam_fleksibel_selesai);
    $jam_maksimal_masuk_ts = strtotime($jam_fleksibel_maksimal_masuk);
    
    // Handle jika jam selesai lebih kecil dari jam mulai (fleksibel malam)
    if ($jam_selesai_ts < $jam_mulai_ts) {
        // Fleksibel malam, contoh: 18:00 - 06:00
        // Untuk fleksibel malam, batas maksimal masuk adalah 3 jam setelah jam mulai
        if ($jam_sekarang_ts < $jam_selesai_ts) {
            // Setelah tengah malam
            return ($jam_sekarang_ts >= $jam_mulai_ts || $jam_sekarang_ts <= $jam_maksimal_masuk_ts);
        } else {
            // Sebelum tengah malam
            return ($jam_sekarang_ts >= $jam_mulai_ts && $jam_sekarang_ts <= $jam_maksimal_masuk_ts);
        }
    } else {
        // Fleksibel normal
        // Boleh masuk mulai jam fleksibel_mulai sampai jam fleksibel_maksimal_masuk
        return ($jam_sekarang_ts >= $jam_mulai_ts && $jam_sekarang_ts <= $jam_maksimal_masuk_ts);
    }
}

// FUNGSI BARU: Hitung jam pulang berdasarkan jenis kerja
function hitungJamPulang($karyawan_id, $jam_masuk, $jenis_jam_kerja, $shift_id = null) {
    global $pdo;
    
    if ($jenis_jam_kerja == 'fleksibel') {
        // UNTUK FLEKSIBEL: Jam pulang = jam_fleksibel_mulai + durasi_kerja (bukan dari jam_masuk aktual!)
        // Contoh: jam_fleksibel_mulai 07:00, durasi 8 jam -> jam pulang 15:00 (untuk SEMUA orang, regardless masuk jam berapa)
        
        $settings = getSettings();
        $jam_fleksibel_mulai = $settings['jam_fleksibel_mulai'] ?? '07:00:00';
        $durasi_kerja = $settings['durasi_kerja_fleksibel'] ?? 8;
        
        // Cek apakah karyawan punya durasi khusus
        $stmt = $pdo->prepare("SELECT jam_fleksibel_mulai, durasi_kerja_fleksibel FROM karyawan WHERE id = ?");
        $stmt->execute([$karyawan_id]);
        $karyawan = $stmt->fetch();
        
        if ($karyawan) {
            if ($karyawan['jam_fleksibel_mulai']) {
                $jam_fleksibel_mulai = $karyawan['jam_fleksibel_mulai'];
            }
            if ($karyawan['durasi_kerja_fleksibel']) {
                $durasi_kerja = $karyawan['durasi_kerja_fleksibel'];
            }
        }
        
        // Pastikan format HH:i:s
        if (strlen($jam_fleksibel_mulai) == 5) {
            $jam_fleksibel_mulai .= ':00';
        }
        
        // Hitung jam pulang: jam_fleksibel_mulai + durasi kerja (BUKAN dari jam_masuk!)
        return date('H:i:s', strtotime($jam_fleksibel_mulai) + ($durasi_kerja * 3600));
    } else {
        // Untuk shift, ambil jam pulang dari shift
        $shift = getShiftById($shift_id);
        if ($shift && !empty($shift['jam_keluar']) && !empty($shift['jam_masuk'])) {
            $jam_masuk_shift = $shift['jam_masuk'];
            $jam_keluar_shift = $shift['jam_keluar'];
            
            // Hitung durasi shift dari jam_masuk dan jam_keluar shift (bukan dari jam_masuk aktual karyawan)
            $ts_masuk_shift = strtotime($jam_masuk_shift);
            $ts_keluar_shift = strtotime($jam_keluar_shift);
            
            // Jika shift malam (keluar < masuk), tambah 24 jam untuk keluar
            if ($ts_keluar_shift < $ts_masuk_shift) {
                $ts_keluar_shift += (24 * 3600);
            }
            
            // Hitung durasi shift
            $durasi_shift = $ts_keluar_shift - $ts_masuk_shift;
            
            // Jam pulang = jam_masuk_shift + durasi_shift
            $jam_pulang_dihitung = date('H:i:s', $ts_masuk_shift + $durasi_shift);
            
            error_log("DEBUG hitungJamPulang: shift_id=$shift_id, jam_masuk_shift=$jam_masuk_shift, jam_keluar_shift=$jam_keluar_shift, durasi=" . ($durasi_shift/3600) . " jam, jam_pulang=$jam_pulang_dihitung");
            return $jam_pulang_dihitung;
        }
        
        // Fallback ke settings jika shift tidak ditemukan
        $settings = getSettings();
        $fallback_jam_pulang = $settings['jam_keluar'] ?? '17:00:00';
        error_log("WARNING hitungJamPulang: shift_id=$shift_id tidak ditemukan! Menggunakan default: $fallback_jam_pulang");
        return $fallback_jam_pulang;
    }
}

// FUNGSI BARU: Cek apakah sudah waktunya pulang
function cekWaktuPulang($karyawan_id, $jam_sekarang) {
    global $pdo;
    
    // Ambil data absensi masuk - PENTING: ambil SEMUA data dari absensi table
    // jangan dari karyawan table karena bisa berubah setelah masuk
    $stmt = $pdo->prepare("SELECT * FROM absensi 
                          WHERE karyawan_id = ? AND jam_keluar IS NULL
                          ORDER BY tanggal DESC LIMIT 1");
    $stmt->execute([$karyawan_id]);
    $absensi = $stmt->fetch();
    
    if (!$absensi) {
        error_log("DEBUG cekWaktuPulang: No active absensi record found for karyawan_id=$karyawan_id");
        return false; // Belum absen masuk
    }
    
    $today_record = $absensi['tanggal']; // Gunakan tanggal dari record absensi, bukan tanggal sekarang
    
    error_log("DEBUG cekWaktuPulang: Found absensi - tanggal=" . $today_record . 
              ", shift_id=" . $absensi['shift_id'] . 
              ", jenis_jam_kerja=" . $absensi['jenis_jam_kerja'] . 
              ", jam_masuk=" . $absensi['jam_masuk']);
    
    // Hitung jam pulang yang seharusnya - GUNAKAN DATA DARI ABSENSI TABLE
    $jam_pulang_seharusnya = hitungJamPulang(
        $karyawan_id, 
        $absensi['jam_masuk'], 
        $absensi['jenis_jam_kerja'],  // <-- Dari absensi table
        $absensi['shift_id']           // <-- Dari absensi table
    );
    
    // Cek apakah ini shift malam (jam_keluar < jam_masuk)
    $is_shift_malam = false;
    if ($absensi['jenis_jam_kerja'] == 'shift') {
        $shift = getShiftById($absensi['shift_id']);
        if ($shift) {
            $is_shift_malam = isShiftMalam($shift['jam_masuk'], $shift['jam_keluar']);
        }
    }
    
    // Untuk shift malam, pulang di hari BERIKUTNYA
    // Contoh: shift 19:00-01:00, masuk jam 20:00 hari ini, pulang jam 01:00 BESOK
    $jam_pulang_date = $today_record;
    if ($is_shift_malam && strtotime($jam_pulang_seharusnya) < strtotime($absensi['jam_masuk'])) {
        // Jam pulang lebih kecil dari jam masuk = pulang besok
        $jam_pulang_date = date('Y-m-d', strtotime($today_record . ' +1 day'));
    }
    
    // Cek apakah sudah lewat jam pulang - GUNAKAN TANGGAL LENGKAP DAN WAKTU SISTEM SEKARANG
    $jam_sekarang_full = date('Y-m-d H:i:s'); // Gunakan tanggal dan waktu sistem saat ini
    $jam_pulang_full = $jam_pulang_date . ' ' . $jam_pulang_seharusnya;
    
    $boleh = strtotime($jam_sekarang_full) >= strtotime($jam_pulang_full);
    
    // DEBUG logging
    error_log("DEBUG cekWaktuPulang: is_shift_malam=" . ($is_shift_malam ? 'YES' : 'NO') .
              ", jam_pulang_seharusnya=$jam_pulang_seharusnya, jam_pulang_date=$jam_pulang_date" .
              ", jam_sekarang_full=$jam_sekarang_full, jam_pulang_full=$jam_pulang_full, boleh=" . ($boleh ? 'TRUE' : 'FALSE'));
    
    return $boleh;
}

// ==================== FUNGSI PROSES ABSENSI ====================

// FUNGSI UTAMA: Proses absensi dengan shift dan fleksibel - DIPERBAIKI UNTUK FLEKSIBEL YANG BISA TERLAMBAT
function processAttendanceWithValidation($qr_data, $latitude, $longitude, $accuracy, $user_role) {
    global $pdo;
    
    error_log("=== PROCESS ATTENDANCE WITH SHIFT ===");
    error_log("QR Data: " . $qr_data);
    error_log("User Role: " . $user_role);
    
    // Extract NIK dari QR data
    $nik = extractNIKFromQR($qr_data);
    
    if (!$nik) {
        return ['success' => false, 'message' => '❌ Format QR Code tidak valid!'];
    }
    
    // Cari karyawan berdasarkan NIK dengan data shift
    $stmt = $pdo->prepare("SELECT k.*, s.jam_masuk as shift_jam_masuk, s.jam_keluar as shift_jam_keluar, s.nama_shift 
                           FROM karyawan k 
                           LEFT JOIN shift s ON k.shift_id = s.id 
                           WHERE k.nik = ?");
    $stmt->execute([$nik]);
    $karyawan = $stmt->fetch();
    
    if (!$karyawan) {
        return ['success' => false, 'message' => '❌ Karyawan dengan NIK ' . $nik . ' tidak ditemukan!'];
    }
    
    // ========== VALIDASI BERDASARKAN ROLE ==========
    if ($user_role == 'karyawan') {
        $gps_validation = validateGPSForKaryawan($latitude, $longitude, $accuracy);
        
        if (!$gps_validation['valid']) {
            return [
                'success' => false, 
                'message' => $gps_validation['message'],
                'validation_data' => $gps_validation
            ];
        }
    }
    
    // ========== PROSES ABSENSI ==========
    $today = date('Y-m-d');
    $jam_sekarang = date('H:i:s');
    $jenis_jam_kerja = $karyawan['jenis_jam_kerja'] ?? 'shift';
    
    // Cek apakah sudah absen hari ini
    $stmt = $pdo->prepare("SELECT * FROM absensi WHERE karyawan_id = ? AND tanggal = ?");
    $stmt->execute([$karyawan['id'], $today]);
    $existing_absensi = $stmt->fetch();
    
    if ($existing_absensi) {
        // ========== ABSENSI PULANG ==========
        error_log("Absensi PULANG untuk: " . $karyawan['nama_lengkap']);
        
        // Cek apakah sudah absen pulang
        if (!empty($existing_absensi['jam_keluar'])) {
            return [
                'success' => false, 
                'message' => '⚠️ ' . $karyawan['nama_lengkap'] . ' sudah absen pulang hari ini pada jam ' . substr($existing_absensi['jam_keluar'], 0, 5)
            ];
        }
        
        // Cek apakah sudah waktunya pulang
        $boleh_pulang = cekWaktuPulang($karyawan['id'], $jam_sekarang);
        
        if (!$boleh_pulang) {
            // Hitung jam pulang yang seharusnya
            $jam_pulang_seharusnya = hitungJamPulang(
                $karyawan['id'], 
                $existing_absensi['jam_masuk'], 
                $jenis_jam_kerja, 
                $karyawan['shift_id']
            );
            
            $waktu_tunggu = (strtotime($jam_pulang_seharusnya) - strtotime($jam_sekarang)) / 60;
            
            if ($waktu_tunggu > 0) {
                return [
                    'success' => false, 
                    'message' => '⚠️ Belum waktunya pulang! Silakan kembali pukul ' . substr($jam_pulang_seharusnya, 0, 5) . 
                                ' (Masih ' . round($waktu_tunggu) . ' menit lagi)'
                ];
            }
        }
        
        // Update absensi pulang
        $stmt = $pdo->prepare("UPDATE absensi SET 
            jam_keluar = ?, 
            lokasi_keluar = ?, 
            latitude_keluar = ?, 
            longitude_keluar = ?,
            jam_fleksibel_selesai = ?
            WHERE id = ?");
        
        $jam_fleksibel_selesai = ($jenis_jam_kerja == 'fleksibel') ? $jam_sekarang : null;
        
        if ($stmt->execute([$jam_sekarang, 'Lokasi Keluar', $latitude, $longitude, $jam_fleksibel_selesai, $existing_absensi['id']])) {
            // Kirim notifikasi pulang
            sendAttendanceNotification($karyawan['id'], 'keluar', 0, 'hadir');
            
            return [
                'success' => true, 
                'message' => '✅ Absensi pulang berhasil: ' . $karyawan['nama_lengkap'] . 
                            ' - Jam pulang: ' . substr($jam_sekarang, 0, 5),
                'karyawan' => $karyawan,
                'type' => 'pulang'
            ];
        } else {
            return ['success' => false, 'message' => '❌ Gagal menyimpan absensi pulang!'];
        }
    }
    
    // ========== ABSENSI MASUK ==========
    error_log("Absensi MASUK untuk: " . $karyawan['nama_lengkap']);
    $status = 'hadir';
    $menit_terlambat = 0;
    $jam_masuk_standar = '';
    
    if ($jenis_jam_kerja == 'shift') {
        // ========== LOGIKA UNTUK SHIFT ==========
        $shift_jam_masuk = $karyawan['shift_jam_masuk'] ?? '08:00:00';
        $shift_jam_keluar = $karyawan['shift_jam_keluar'] ?? '17:00:00';
        $jam_masuk_standar = $shift_jam_masuk;
        
        // VALIDASI WAKTU SHIFT
        if (!validasiWaktuShiftMasuk($jam_sekarang, $shift_jam_masuk, $shift_jam_keluar, $karyawan['shift_id'])) {
            $shift_info = getShiftById($karyawan['shift_id']);
            $nama_shift = $shift_info['nama_shift'] ?? 'Shift';
            
            // Format jam untuk display
            $jam_masuk_display = substr($shift_jam_masuk, 0, 5);
            $jam_keluar_display = substr($shift_jam_keluar, 0, 5);
            
            // Jika shift malam (jam keluar < jam masuk)
            if (strtotime($shift_jam_keluar) < strtotime($shift_jam_masuk)) {
                $jam_keluar_display = substr($shift_jam_keluar, 0, 5) . " (besok)";
            }
            
            // Hitung waktu mulai yang diizinkan (2 jam sebelum shift)
            $timestamp_masuk = strtotime($shift_jam_masuk);
            $waktu_awal_diperbolehkan = date('H:i', $timestamp_masuk - (2 * 3600));
            
            return [
                'success' => false, 
                'message' => '❌ Bukan waktu shift Anda! ' . 
                           'Shift ' . $nama_shift . ' (' . $jam_masuk_display . ' - ' . $jam_keluar_display . ')' . 
                           '<br>Absensi masuk diizinkan mulai pukul ' . $waktu_awal_diperbolehkan . 
                           ' sampai ' . $jam_keluar_display . 
                           '<br>(Sekarang: ' . substr($jam_sekarang, 0, 5) . ')'
            ];
        }
        
        // Hitung keterlambatan untuk shift
        $menit_terlambat = hitungKeterlambatan($jam_sekarang, $shift_jam_masuk, $shift_jam_keluar, $jenis_jam_kerja, $karyawan['id']);
        
        // Ambil toleransi dari settings
        $settings = getSettings();
        $toleransi_menit = $settings['toleransi_terlambat'] ?? 15;
        
        // Tentukan status berdasarkan menit terlambat
        if ($menit_terlambat > 0) {
            $status = 'terlambat';
            error_log("SHIFT: Karyawan terlambat: $menit_terlambat menit (toleransi: $toleransi_menit menit)");
        } else {
            $status = 'hadir';
            error_log("SHIFT: Karyawan tepat waktu");
        }
        
    } else {
        // ========== PERBAIKAN UTAMA: LOGIKA UNTUK FLEKSIBEL ==========
        $settings = getSettings();
        $jam_fleksibel_mulai_default = $settings['jam_fleksibel_mulai'] ?? '07:00:00';
        $jam_fleksibel_selesai_default = $settings['jam_fleksibel_selesai'] ?? '22:00:00';
        
        // Gunakan setting karyawan jika ada, jika tidak gunakan default
        $jam_fleksibel_mulai = $karyawan['jam_fleksibel_mulai'] ?? $jam_fleksibel_mulai_default;
        $jam_fleksibel_selesai = $karyawan['jam_fleksibel_selesai'] ?? $jam_fleksibel_selesai_default;
        
        // Validasi jam fleksibel
        if (!cekJamFleksibel($jam_sekarang, $karyawan['id'])) {
            // Hitung batas maksimal masuk (3 jam setelah jam mulai)
            $jam_maksimal_masuk = date('H:i', strtotime($jam_fleksibel_mulai) + (3 * 3600));
            
            return [
                'success' => false, 
                'message' => '❌ Bukan waktu fleksibel Anda! ' . 
                           'Jam fleksibel: ' . substr($jam_fleksibel_mulai, 0, 5) . ' - ' . substr($jam_fleksibel_selesai, 0, 5) .
                           '<br>Absensi masuk diizinkan mulai pukul ' . substr($jam_fleksibel_mulai, 0, 5) . 
                           ' sampai ' . substr($jam_maksimal_masuk, 0, 5) .
                           '<br>(Sekarang: ' . substr($jam_sekarang, 0, 5) . ')'
            ];
        }
        
        // PERBAIKAN: Hitung keterlambatan untuk fleksibel
        // Keterlambatan dihitung dari jam mulai fleksibel
        $jam_masuk_standar = $jam_fleksibel_mulai;
        
        // Hitung keterlambatan untuk fleksibel
        $menit_terlambat = hitungKeterlambatan($jam_sekarang, $jam_fleksibel_mulai, null, $jenis_jam_kerja, $karyawan['id']);
        
        // Ambil toleransi dari settings
        $toleransi_menit = $settings['toleransi_terlambat'] ?? 15;
        
        // Tentukan status berdasarkan menit terlambat
        if ($menit_terlambat > 0) {
            $status = 'terlambat';
            error_log("FLEKSIBEL: Karyawan terlambat: $menit_terlambat menit dari jam mulai $jam_fleksibel_mulai");
        } else {
            $status = 'hadir';
            error_log("FLEKSIBEL: Karyawan tepat waktu atau lebih awal");
        }
    }
    
    // DEBUG: Log informasi shift/karyawan
    error_log("Jenis Jam Kerja: " . $jenis_jam_kerja);
    error_log("Jam Masuk Aktual: " . $jam_sekarang);
    error_log("Jam Masuk Standar: " . $jam_masuk_standar);
    error_log("Status: " . $status);
    error_log("Menit Terlambat: " . $menit_terlambat);
    
    // Simpan absensi masuk dengan data shift
    $stmt = $pdo->prepare("INSERT INTO absensi (karyawan_id, tanggal, jam_masuk, latitude, longitude, status, menit_terlambat, shift_id, jenis_jam_kerja, jam_fleksibel_mulai) 
                           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    
    $shift_id_value = ($jenis_jam_kerja == 'shift') ? $karyawan['shift_id'] : null;
    $jam_fleksibel_mulai_value = ($jenis_jam_kerja == 'fleksibel') ? $jam_sekarang : null;
    
    if ($stmt->execute([$karyawan['id'], $today, $jam_sekarang, $latitude, $longitude, $status, $menit_terlambat, $shift_id_value, $jenis_jam_kerja, $jam_fleksibel_mulai_value])) {
        // Kirim notifikasi masuk
        $notif_result = sendAttendanceNotification($karyawan['id'], 'masuk', $menit_terlambat, $status, $jam_masuk_standar);
        
        $message = '✅ Absensi berhasil: ' . $karyawan['nama_lengkap'] . 
                  ' - ' . ($status == 'terlambat' ? 'Terlambat ' . $menit_terlambat . ' menit' : 'Tepat waktu');
        
        // Tambahkan info jam kerja
        if ($jenis_jam_kerja == 'shift') {
            $shift_info = getShiftById($karyawan['shift_id']);
            $message .= ' (Shift: ' . ($shift_info['nama_shift'] ?? 'Standar') . ')';
        } else {
            $message .= ' (Jam Fleksibel: ' . substr(($karyawan['jam_fleksibel_mulai'] ?? '07:00'), 0, 5) . ' - ' . substr(($karyawan['jam_fleksibel_selesai'] ?? '22:00'), 0, 5) . ')';
        }
        
        // Tambahkan info GPS untuk karyawan
        if ($user_role == 'karyawan') {
            $message .= ' | ' . $gps_validation['message'];
        }
        
        return [
            'success' => true, 
            'message' => $message,
            'karyawan' => [
                'nama' => $karyawan['nama_lengkap'],
                'nik' => $karyawan['nik'],
                'jam_masuk' => substr($jam_sekarang, 0, 5),
                'status' => $status,
                'menit_terlambat' => $menit_terlambat,
                'jenis_jam_kerja' => $jenis_jam_kerja
            ],
            'type' => 'masuk',
            'status' => $status,
            'menit_terlambat' => $menit_terlambat,
            'jenis_jam_kerja' => $jenis_jam_kerja,
            'notifikasi' => $notif_result
        ];
    } else {
        return ['success' => false, 'message' => '❌ Gagal menyimpan absensi!'];
    }
}

// FUNGSI BARU: Extract NIK dari QR data
function extractNIKFromQR($qr_data) {
    if (empty($qr_data)) {
        return null;
    }
    
    $qr_data_clean = trim($qr_data);
    
    // Format 1: KARYAWAN:NIK:ID (format standar)
    if (preg_match('/KARYAWAN:(\d+):(\d+)/', $qr_data_clean, $matches)) {
        return $matches[1];
    }
    
    // Format 2: Hanya NIK (numeric saja)
    if (preg_match('/^(\d{10,20})$/', $qr_data_clean, $matches)) {
        return $matches[1];
    }
    
    // Format 3: NIK dalam teks apapun
    if (preg_match('/(\d{10,20})/', $qr_data_clean, $matches)) {
        return $matches[1];
    }
    
    // Format 4: JSON format
    if (strpos($qr_data_clean, '{') !== false) {
        $data = json_decode($qr_data_clean, true);
        if ($data && isset($data['nik'])) {
            return $data['nik'];
        }
        if ($data && isset($data['NIK'])) {
            return $data['NIK'];
        }
    }
    
    return null;
}

// FUNGSI BARU: Format nomor telepon
function formatPhoneNumber($phone) {
    if (empty($phone)) {
        return '';
    }
    
    // Hapus semua karakter non-digit
    $phone = preg_replace('/[^0-9]/', '', $phone);
    
    // Jika nomor diawali 0, ganti dengan 62
    if (substr($phone, 0, 1) == '0') {
        $phone = '62' . substr($phone, 1);
    }
    
    // Jika nomor diawali 62, biarkan saja
    // Jika nomor diawali 8, tambahkan 62
    if (substr($phone, 0, 1) == '8') {
        $phone = '62' . $phone;
    }
    
    // Pastikan panjang minimal 10 digit
    if (strlen($phone) < 10) {
        return '';
    }
    
    return $phone;
}

// FUNGSI BARU: Kirim notifikasi WhatsApp untuk absensi - DIPERBAIKI DENGAN STATUS YANG KONSISTEN
function sendAttendanceNotification($karyawan_id, $jenis_absensi = 'masuk', $menit_terlambat = 0, $status = 'hadir', $jam_masuk_standar = null) {
    global $pdo;
    
    error_log("=== MENGIRIM NOTIFIKASI ABSENSI ===");
    error_log("Karyawan ID: $karyawan_id, Jenis: $jenis_absensi");
    
    // Ambil data karyawan dengan shift
    $stmt = $pdo->prepare("SELECT k.*, s.nama_shift, s.jam_masuk as shift_jam_masuk, s.jam_keluar as shift_jam_keluar 
                           FROM karyawan k 
                           LEFT JOIN shift s ON k.shift_id = s.id 
                           WHERE k.id = ?");
    $stmt->execute([$karyawan_id]);
    $karyawan = $stmt->fetch();
    
    if (!$karyawan) {
        error_log("❌ Karyawan tidak ditemukan dengan ID: $karyawan_id");
        return false;
    }
    
    if (empty($karyawan['telepon'])) {
        error_log("❌ Karyawan " . $karyawan['nama_lengkap'] . " tidak memiliki nomor telepon");
        return false;
    }
    
    // Format nomor telepon
    $telepon = formatPhoneNumber($karyawan['telepon']);
    
    // Validasi nomor telepon
    if (strlen($telepon) < 10) {
        error_log("❌ Nomor telepon tidak valid: " . $telepon);
        return false;
    }
    
    // Ambil pengaturan notifikasi
    $stmt = $pdo->query("SELECT whatsapp_enabled, notif_absensi, nama_instansi, toleransi_terlambat FROM settings LIMIT 1");
    $settings = $stmt->fetch();
    
    if (!$settings) {
        error_log("❌ Pengaturan tidak ditemukan");
        return false;
    }
    
    if (!$settings['whatsapp_enabled'] || !$settings['notif_absensi']) {
        error_log("❌ Notifikasi tidak diaktifkan");
        return false;
    }
    
    // Format pesan yang lebih informatif
    $waktu = date('H:i:s');
    $tanggal = date('d/m/Y');
    $hari = date('l');
    $nama_instansi = $settings['nama_instansi'] ?? 'Perusahaan Kami';
    $jenis_jam_kerja = $karyawan['jenis_jam_kerja'] ?? 'shift';
    $toleransi_menit = $settings['toleransi_terlambat'] ?? 15;
    
    // Konversi hari ke Indonesia
    $hari_indonesia = [
        'Monday' => 'Senin',
        'Tuesday' => 'Selasa',
        'Wednesday' => 'Rabu',
        'Thursday' => 'Kamis',
        'Friday' => 'Jumat',
        'Saturday' => 'Sabtu',
        'Sunday' => 'Minggu'
    ];
    $hari = $hari_indonesia[$hari] ?? $hari;
    
    if ($jenis_absensi === 'masuk') {
        $pesan = "✅ *ABSEN MASUK BERHASIL*\n";
        $pesan .= "-(*" . $karyawan['nama_lengkap'] . "*),\n\n";
        $pesan .= "*Tanggal:* " . $tanggal . " (" . $hari . ")\n";
        $pesan .= "*Jam Masuk:* " . $waktu . " WIB.\n";
        
        if ($status === 'terlambat' || $menit_terlambat > 0) {
            $pesan .= "*Status:* ❌ Terlambat\n";
            $pesan .= "⚠️ *Terlambat:* " . $menit_terlambat . " menit\n\n";
        } else {
            $pesan .= "*Status:* Tepat Waktu\n\n";
        }
        
        $pesan .= "Selamat bekerja! 🚀\n";
        $pesan .= "_NSA Project_";
    } else {
        $pesan = "👋 *ABSEN PULANG BERHASIL*\n";
        $pesan .= "-(*" . $karyawan['nama_lengkap'] . "*),\n\n";
        $pesan .= "*Tanggal:* " . $tanggal . " (" . $hari . ")\n";
        $pesan .= "*Jam Pulang:* " . $waktu . " WIB.\n\n";
        $pesan .= "Hati-hati di jalan!\n";
        $pesan .= "_NSA Project_";
    }
    
    // Kirim via fungsi WhatsApp
    $result = sendWhatsAppMessage($telepon, $pesan);
    
    if ($result['success']) {
        error_log("✅ Notifikasi absensi BERHASIL dikirim");
        return true;
    } else {
        error_log("❌ Gagal kirim notifikasi: " . $result['message']);
        return false;
    }
}

// FUNGSI BARU: Kirim WhatsApp Message - DIPERBAIKI
function sendWhatsAppMessage($phone, $message) {
    global $pdo;
    
    error_log("=== SEND WHATSAPP MESSAGE ===");
    error_log("Phone: $phone");
    
    // Validasi input
    if (empty($phone) || empty($message)) {
        error_log("❌ Error: Phone or message empty");
        return ['success' => false, 'message' => 'Nomor telepon dan pesan tidak boleh kosong'];
    }
    
    // Format nomor telepon lagi untuk memastikan
    $phone = formatPhoneNumber($phone);
    if (empty($phone)) {
        error_log("❌ Error: Invalid phone number after formatting");
        return ['success' => false, 'message' => 'Nomor telepon tidak valid'];
    }
    
    // Ambil pengaturan API
    $stmt = $pdo->query("SELECT whatsapp_api_key, whatsapp_sender, whatsapp_enabled FROM settings LIMIT 1");
    $settings = $stmt->fetch();
    
    if (!$settings) {
        error_log("❌ Error: Settings not found");
        return ['success' => false, 'message' => 'Pengaturan tidak ditemukan'];
    }
    
    if (!$settings['whatsapp_enabled']) {
        error_log("❌ Error: WhatsApp not enabled");
        return ['success' => false, 'message' => 'API WhatsApp tidak diaktifkan'];
    }
    
    if (empty($settings['whatsapp_api_key'])) {
        error_log("❌ Error: API key empty");
        return ['success' => false, 'message' => 'API key WhatsApp kosong'];
    }
    
    // Format nomor untuk API
    $phone_wa = $phone;
    if (substr($phone_wa, 0, 2) === "62") {
        $phone_wa = "+" . $phone_wa;
    } elseif (substr($phone_wa, 0, 1) === "0") {
        $phone_wa = "+62" . substr($phone_wa, 1);
    } else {
        $phone_wa = "+62" . $phone_wa;
    }
    
    // Data untuk API
    $data = [
        'phone' => $phone_wa,
        'message' => $message
    ];
    
    // Kirim request ke API Sidobe
    $ch = curl_init('https://api.sidobe.com/wa/v1/send-message');
    curl_setopt_array($ch, [
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'X-Secret-Key: ' . $settings['whatsapp_api_key']
        ],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($data),
        CURLOPT_TIMEOUT => 30,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => 0,
        CURLOPT_USERAGENT => 'QRKaryawanSystem/1.0'
    ]);
    
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curl_error = curl_error($ch);
    curl_close($ch);
    
    if ($curl_error) {
        error_log("❌ cURL Error: " . $curl_error);
    }
    
    // Log pengiriman pesan ke database
    $stmt = $pdo->prepare("INSERT INTO whatsapp_logs (phone_number, message, response, status, created_at) VALUES (?, ?, ?, ?, NOW())");
    
    if ($http_code == 200) {
        $response_data = json_decode($response, true);
        
        if ($response_data && isset($response_data['is_success']) && $response_data['is_success']) {
            $stmt->execute([$phone, $message, $response, 'success']);
            return ['success' => true, 'message' => 'Pesan berhasil dikirim ke ' . $phone];
        } else {
            $error_msg = $response_data['message'] ?? 'Unknown error from API';
            $stmt->execute([$phone, $message, $error_msg, 'failed']);
            return ['success' => false, 'message' => 'API Error: ' . $error_msg];
        }
    } else {
        $error_msg = "HTTP $http_code: " . ($curl_error ?: 'Tidak ada koneksi ke server');
        $stmt->execute([$phone, $message, $error_msg, 'failed']);
        return ['success' => false, 'message' => $error_msg];
    }
}

// FUNGSI BARU: Proses absensi cepat untuk menghindari loading lama - DIPERBAIKI
function processQuickAttendance($qr_data, $latitude, $longitude, $user_role) {
    global $pdo;
    
    error_log("=== QUICK ATTENDANCE PROCESS ===");
    
    // Extract NIK dari QR data
    $nik = extractNIKFromQR($qr_data);
    
    if (!$nik) {
        return ['success' => false, 'message' => '❌ Format QR Code tidak valid!'];
    }
    
    // Cari karyawan berdasarkan NIK dengan shift
    $stmt = $pdo->prepare("SELECT k.*, s.jam_masuk as shift_jam_masuk, s.jam_keluar as shift_jam_keluar FROM karyawan k LEFT JOIN shift s ON k.shift_id = s.id WHERE k.nik = ?");
    $stmt->execute([$nik]);
    $karyawan = $stmt->fetch();
    
    if (!$karyawan) {
        return ['success' => false, 'message' => '❌ Karyawan dengan NIK ' . $nik . ' tidak ditemukan!'];
    }
    
    $today = date('Y-m-d');
    
    // Cek apakah sudah absen hari ini
    $stmt = $pdo->prepare("SELECT id, jam_masuk, jam_keluar FROM absensi WHERE karyawan_id = ? AND tanggal = ?");
    $stmt->execute([$karyawan['id'], $today]);
    $existing_absensi = $stmt->fetch();
    
    if ($existing_absensi) {
        // Cek apakah sudah absen pulang
        if ($existing_absensi['jam_keluar']) {
            return [
                'success' => false, 
                'message' => '⚠️ ' . $karyawan['nama_lengkap'] . ' sudah absen pulang hari ini'
            ];
        }
        
        // Cek apakah boleh pulang
        $jam_sekarang = date('H:i:s');
        $boleh_pulang = cekWaktuPulang($karyawan['id'], $jam_sekarang);
        
        if ($boleh_pulang) {
            // Update absensi pulang
            $stmt = $pdo->prepare("UPDATE absensi SET jam_keluar = ?, latitude_keluar = ?, longitude_keluar = ? WHERE id = ?");
            if ($stmt->execute([$jam_sekarang, $latitude, $longitude, $existing_absensi['id']])) {
                return [
                    'success' => true, 
                    'message' => '✅ Absensi pulang berhasil: ' . $karyawan['nama_lengkap'] . 
                                ' - Jam pulang: ' . substr($jam_sekarang, 0, 5),
                    'type' => 'pulang'
                ];
            }
        } else {
            return [
                'success' => false, 
                'message' => '⚠️ ' . $karyawan['nama_lengkap'] . ' sudah absen masuk hari ini'
            ];
        }
    }
    
    // ========== ABSENSI MASUK ==========
    $jam_sekarang = date('H:i:s');
    $jenis_jam_kerja = $karyawan['jenis_jam_kerja'] ?? 'shift';
    
    // Hitung keterlambatan
    $menit_terlambat = 0;
    $status = 'hadir';
    
    if ($jenis_jam_kerja == 'shift') {
        $jam_masuk_standar = $karyawan['shift_jam_masuk'] ?? '08:00:00';
        $jam_keluar_standar = $karyawan['shift_jam_keluar'] ?? '17:00:00';
        
        // Gunakan fungsi hitungKeterlambatan yang diperbaiki
        $menit_terlambat = hitungKeterlambatan($jam_sekarang, $jam_masuk_standar, $jam_keluar_standar, $jenis_jam_kerja, $karyawan['id']);
        $status = ($menit_terlambat > 0) ? 'terlambat' : 'hadir';
    } else {
        // PERBAIKAN: Hitung keterlambatan untuk fleksibel
        $settings = getSettings();
        $jam_fleksibel_mulai = $karyawan['jam_fleksibel_mulai'] ?? $settings['jam_fleksibel_mulai'] ?? '07:00:00';
        
        $menit_terlambat = hitungKeterlambatan($jam_sekarang, $jam_fleksibel_mulai, null, $jenis_jam_kerja, $karyawan['id']);
        $status = ($menit_terlambat > 0) ? 'terlambat' : 'hadir';
    }
    
    // Simpan absensi (tanpa accuracy untuk mempercepat)
    $stmt = $pdo->prepare("INSERT INTO absensi (karyawan_id, tanggal, jam_masuk, latitude, longitude, status, menit_terlambat, shift_id, jenis_jam_kerja, jam_fleksibel_mulai) 
                           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    
    $shift_id_value = ($jenis_jam_kerja == 'shift') ? $karyawan['shift_id'] : null;
    $jam_fleksibel_mulai_value = ($jenis_jam_kerja == 'fleksibel') ? $jam_sekarang : null;
    
    if ($stmt->execute([$karyawan['id'], $today, $jam_sekarang, $latitude, $longitude, $status, $menit_terlambat, $shift_id_value, $jenis_jam_kerja, $jam_fleksibel_mulai_value])) {
        $message = '✅ Absensi berhasil: ' . $karyawan['nama_lengkap'] . 
                  ' - ' . ($status == 'terlambat' ? 'Terlambat ' . $menit_terlambat . ' menit' : 'Tepat waktu');
        
        if ($jenis_jam_kerja == 'shift') {
            $shift_info = getShiftById($karyawan['shift_id']);
            $message .= ' (Shift: ' . ($shift_info['nama_shift'] ?? 'Standar') . ')';
        } else {
            $jam_fleksibel_mulai = $karyawan['jam_fleksibel_mulai'] ?? '07:00';
            $jam_fleksibel_selesai = $karyawan['jam_fleksibel_selesai'] ?? '22:00';
            $message .= ' (Fleksibel: ' . substr($jam_fleksibel_mulai, 0, 5) . ' - ' . substr($jam_fleksibel_selesai, 0, 5) . ')';
        }
        
        return [
            'success' => true, 
            'message' => $message,
            'karyawan' => [
                'nama' => $karyawan['nama_lengkap'],
                'nik' => $karyawan['nik'],
                'jam_masuk' => substr($jam_sekarang, 0, 5),
                'status' => $status,
                'menit_terlambat' => $menit_terlambat,
                'jenis_jam_kerja' => $jenis_jam_kerja
            ],
            'type' => 'masuk',
            'status' => $status,
            'menit_terlambat' => $menit_terlambat,
            'jenis_jam_kerja' => $jenis_jam_kerja
        ];
    } else {
        return ['success' => false, 'message' => '❌ Gagal menyimpan absensi!'];
    }
}

// FUNGSI LAMA YANG SUDAH BERHASIL - TETAP DIPERTAHANKAN
function processQRAttendance($qr_data, $latitude, $longitude) {
    global $pdo;
    
    error_log("Processing QR Attendance: " . $qr_data);
    
    // Extract NIK dari QR data
    $nik = extractNIKFromQR($qr_data);
    
    if (!$nik) {
        return ['success' => false, 'message' => 'Format QR Code tidak valid!'];
    }
    
    // Cari karyawan berdasarkan NIK
    $stmt = $pdo->prepare("SELECT * FROM karyawan WHERE nik = ?");
    $stmt->execute([$nik]);
    $karyawan = $stmt->fetch();
    
    if (!$karyawan) {
        return ['success' => false, 'message' => 'Karyawan dengan NIK ' . $nik . ' tidak ditemukan!'];
    }
    
    // Ambil pengaturan
    $settings = getSettings();
    
    // Validasi GPS
    $gps_valid = true;
    $distance_message = "";
    
    if (isset($settings['gps_validation']) && $settings['gps_validation'] == 1) {
        $distance = validateGPS(
            $settings['latitude'], 
            $settings['longitude'], 
            $latitude, 
            $longitude, 
            $settings['radius_valid']
        );
        
        if ($distance === false || $distance > $settings['radius_valid']) {
            $gps_valid = false;
            $distance_message = $distance !== false ? " (Jarak: " . round($distance, 2) . "m)" : "";
        } else {
            $distance_message = " (Jarak: " . round($distance, 2) . "m)";
        }
    }
    
    if (!$gps_valid) {
        return ['success' => false, 'message' => 'Lokasi tidak valid! Anda berada di luar radius yang diizinkan.' . $distance_message];
    }
    
    // Cek apakah sudah absen hari ini
    $today = date('Y-m-d');
    $stmt = $pdo->prepare("SELECT * FROM absensi WHERE karyawan_id = ? AND tanggal = ?");
    $stmt->execute([$karyawan['id'], $today]);
    $existing_absensi = $stmt->fetch();
    
    if ($existing_absensi) {
        return ['success' => false, 'message' => $karyawan['nama_lengkap'] . ' sudah absen hari ini pada jam ' . substr($existing_absensi['jam_masuk'], 0, 5)];
    }
    
    // Hitung keterlambatan
    $jam_sekarang = date('H:i:s');
    $menit_terlambat = hitungKeterlambatan($jam_sekarang, $settings['jam_masuk']);
    $status = $menit_terlambat > 0 ? 'terlambat' : 'hadir';
    
    // Simpan absensi
    $stmt = $pdo->prepare("INSERT INTO absensi (karyawan_id, tanggal, jam_masuk, latitude, longitude, status, menit_terlambat) VALUES (?, ?, ?, ?, ?, ?, ?)");
    
    if ($stmt->execute([$karyawan['id'], $today, $jam_sekarang, $latitude, $longitude, $status, $menit_terlambat])) {
        return [
            'success' => true, 
            'message' => 'Absensi berhasil: ' . $karyawan['nama_lengkap'] . 
                        ' - ' . ($status == 'terlambat' ? 'Terlambat ' . $menit_terlambat . ' menit' : 'Tepat waktu') . 
                        $distance_message,
            'karyawan' => $karyawan
        ];
    } else {
        return ['success' => false, 'message' => 'Gagal menyimpan absensi!'];
    }
}

// FUNGSI-FUNGSI LAIN YANG SUDAH BERHASIL
function login($username, $password, $role) {
    global $pdo;
    
    try {
        if ($role == 'admin') {
            $stmt = $pdo->prepare("SELECT * FROM admin WHERE username = ?");
        } else {
            $stmt = $pdo->prepare("SELECT * FROM karyawan WHERE nik = ?");
        }
        
        $stmt->execute([$username]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($user) {
            // Untuk testing, jika password masih plain text 'admin123'
            if ($password === 'admin123' && ($user['password'] === 'admin123' || password_verify('admin123', $user['password']))) {
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['username'] = $user['username'] ?? $user['nik'];
                $_SESSION['role'] = $role;
                $_SESSION['nama_lengkap'] = $user['nama_lengkap'];
                return true;
            }
            
            // Jika password sudah dihash
            if (password_verify($password, $user['password'])) {
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['username'] = $user['username'] ?? $user['nik'];
                $_SESSION['role'] = $role;
                $_SESSION['nama_lengkap'] = $user['nama_lengkap'];
                return true;
            }
        }
        
        return false;
        
    } catch (PDOException $e) {
        error_log("Login error: " . $e->getMessage());
        return false;
    }
}

function logout() {
    session_destroy();
    header('Location: ../login.php');
    exit;
}

function getSettings() {
    global $pdo;
    try {
        $stmt = $pdo->query("SELECT * FROM settings LIMIT 1");
        $settings = $stmt->fetch();
        
        // Jika settings tidak ada, buat default
        if (!$settings) {
            $defaultSettings = [
                'nama_instansi' => 'Perusahaan Contoh',
                'latitude' => -6.2087634,
                'longitude' => 106.845599,
                'radius_valid' => 100,
                'jam_masuk' => '08:00:00',
                'jam_keluar' => '17:00:00',
                'potongan_terlambat' => 0.5,
                'gaji_per_hari' => 100000,
                'alamat' => '',
                'telepon' => '',
                'email' => '',
                'logo' => '',
                'whatsapp_enabled' => 1,
                'notif_absensi' => 1,
                'jam_fleksibel_mulai' => '07:00:00',
                'jam_fleksibel_selesai' => '22:00:00',
                'durasi_kerja_fleksibel' => 8,
                'toleransi_terlambat' => 15
            ];
            
            $sql = "INSERT INTO settings (nama_instansi, latitude, longitude, radius_valid, jam_masuk, jam_keluar, potongan_terlambat, gaji_per_hari, alamat, telepon, email, logo, whatsapp_enabled, notif_absensi, jam_fleksibel_mulai, jam_fleksibel_selesai, durasi_kerja_fleksibel, toleransi_terlambat) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
            $stmt = $pdo->prepare($sql);
            $stmt->execute(array_values($defaultSettings));
            
            return $defaultSettings;
        }
        
        return $settings;
    } catch (PDOException $e) {
        error_log("Error getting settings: " . $e->getMessage());
        return [
            'nama_instansi' => 'Perusahaan Contoh',
            'latitude' => -6.2087634,
            'longitude' => 106.845599,
            'radius_valid' => 100,
            'jam_masuk' => '08:00:00',
            'jam_keluar' => '17:00:00',
            'potongan_terlambat' => 0.5,
            'gaji_per_hari' => 100000,
            'jam_fleksibel_mulai' => '07:00:00',
            'jam_fleksibel_selesai' => '22:00:00',
            'durasi_kerja_fleksibel' => 8,
            'toleransi_terlambat' => 15
        ];
    }
}

function checkLogin() {
    if (!isset($_SESSION['user_id'])) {
        header('Location: ../login.php');
        exit;
    }
}

function setupDefaultAdmin() {
    global $pdo;
    
    try {
        // Cek jika admin sudah ada
        $stmt = $pdo->query("SELECT COUNT(*) as count FROM admin");
        $result = $stmt->fetch();
        
        if ($result['count'] == 0) {
            // Insert admin default
            $hashedPassword = password_hash('admin123', PASSWORD_DEFAULT);
            $sql = "INSERT INTO admin (username, password, nama_lengkap) VALUES (?, ?, ?)";
            $stmt = $pdo->prepare($sql);
            $stmt->execute(['admin', $hashedPassword, 'Administrator']);
        }
    } catch (PDOException $e) {
        error_log("Setup admin error: " . $e->getMessage());
    }
}

function ensureDatabaseStructure() {
    global $pdo;
    
    try {
        // Cek dan buat tabel admin jika belum ada
        $pdo->exec("CREATE TABLE IF NOT EXISTS admin (
            id INT PRIMARY KEY AUTO_INCREMENT,
            username VARCHAR(50) UNIQUE NOT NULL,
            password VARCHAR(255) NOT NULL,
            nama_lengkap VARCHAR(100) NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )");
        
        // Cek dan buat tabel karyawan jika belum ada
        $pdo->exec("CREATE TABLE IF NOT EXISTS karyawan (
            id INT PRIMARY KEY AUTO_INCREMENT,
            nik VARCHAR(20) UNIQUE NOT NULL,
            nama_lengkap VARCHAR(100) NOT NULL,
            jabatan VARCHAR(100),
            departemen VARCHAR(100),
            telepon VARCHAR(20),
            email VARCHAR(100),
            alamat TEXT,
            qr_code VARCHAR(255),
            gaji_per_hari DECIMAL(10,2) DEFAULT 100000,
            password VARCHAR(255) NOT NULL,
            shift_id INT NULL,
            jenis_jam_kerja ENUM('shift', 'fleksibel') DEFAULT 'shift',
            jam_fleksibel_mulai TIME NULL,
            jam_fleksibel_selesai TIME NULL,
            durasi_kerja_fleksibel DECIMAL(4,2) DEFAULT 8.00,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )");
        
        // Cek dan buat tabel shift jika belum ada
        $pdo->exec("CREATE TABLE IF NOT EXISTS shift (
            id INT PRIMARY KEY AUTO_INCREMENT,
            nama_shift VARCHAR(100) NOT NULL,
            jam_masuk TIME NOT NULL,
            jam_keluar TIME NOT NULL,
            kode_warna VARCHAR(7) DEFAULT '#007bff',
            aktif TINYINT(1) DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )");
        
        // Cek dan buat tabel absensi jika belum ada
        $pdo->exec("CREATE TABLE IF NOT EXISTS absensi (
            id INT PRIMARY KEY AUTO_INCREMENT,
            karyawan_id INT,
            tanggal DATE,
            jam_masuk TIME,
            jam_keluar TIME NULL,
            latitude DECIMAL(10,8),
            longitude DECIMAL(11,8),
            latitude_keluar DECIMAL(10,8) NULL,
            longitude_keluar DECIMAL(11,8) NULL,
            status ENUM('hadir', 'terlambat', 'izin', 'cuti'),
            menit_terlambat INT DEFAULT 0,
            shift_id INT NULL,
            jenis_jam_kerja ENUM('shift', 'fleksibel') DEFAULT 'shift',
            jam_fleksibel_mulai TIME NULL,
            jam_fleksibel_selesai TIME NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (karyawan_id) REFERENCES karyawan(id),
            FOREIGN KEY (shift_id) REFERENCES shift(id)
        )");
        
        // Cek dan buat tabel izin jika belum ada
        $pdo->exec("CREATE TABLE IF NOT EXISTS izin (
            id INT PRIMARY KEY AUTO_INCREMENT,
            karyawan_id INT,
            jenis_izin VARCHAR(50),
            tanggal_izin DATE,
            alasan TEXT,
            bukti VARCHAR(255),
            status ENUM('pending', 'disetujui', 'ditolak') DEFAULT 'pending',
            catatan_admin TEXT,
            disetujui_oleh INT,
            tanggal_pengajuan TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            tanggal_disetujui TIMESTAMP NULL,
            FOREIGN KEY (karyawan_id) REFERENCES karyawan(id),
            FOREIGN KEY (disetujui_oleh) REFERENCES admin(id)
        )");
        
        // Cek dan buat tabel settings jika belum ada
        $pdo->exec("CREATE TABLE IF NOT EXISTS settings (
            id INT PRIMARY KEY AUTO_INCREMENT,
            nama_instansi VARCHAR(255),
            latitude DECIMAL(10,8) DEFAULT -6.2087634,
            longitude DECIMAL(11,8) DEFAULT 106.845599,
            radius_valid INT DEFAULT 100,
            jam_masuk TIME DEFAULT '08:00:00',
            jam_keluar TIME DEFAULT '17:00:00',
            jam_fleksibel_mulai TIME DEFAULT '07:00:00',
            jam_fleksibel_selesai TIME DEFAULT '22:00:00',
            durasi_kerja_fleksibel INT DEFAULT 8,
            potongan_terlambat DECIMAL(5,2) DEFAULT 0.5,
            gaji_per_hari DECIMAL(10,2) DEFAULT 100000,
            alamat TEXT,
            telepon VARCHAR(20),
            email VARCHAR(100),
            logo VARCHAR(255),
            whatsapp_enabled TINYINT(1) DEFAULT 1,
            notif_absensi TINYINT(1) DEFAULT 1,
            notif_izin TINYINT(1) DEFAULT 1,
            notif_gaji TINYINT(1) DEFAULT 1,
            toleransi_terlambat INT DEFAULT 15
        )");
        
        // Cek dan buat tabel whatsapp_logs jika belum ada
        $pdo->exec("CREATE TABLE IF NOT EXISTS whatsapp_logs (
            id INT PRIMARY KEY AUTO_INCREMENT,
            phone_number VARCHAR(20) NOT NULL,
            message TEXT NOT NULL,
            response TEXT,
            status ENUM('success', 'failed') DEFAULT 'failed',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )");
        
        // Setup admin default
        setupDefaultAdmin();
        
        // Insert default settings jika belum ada
        $stmt = $pdo->query("SELECT COUNT(*) as count FROM settings");
        $result = $stmt->fetch();
        
        if ($result['count'] == 0) {
            $defaultSettings = [
                'nama_instansi' => 'Perusahaan Contoh',
                'latitude' => -6.2087634,
                'longitude' => 106.845599,
                'radius_valid' => 100,
                'jam_masuk' => '08:00:00',
                'jam_keluar' => '17:00:00',
                'jam_fleksibel_mulai' => '07:00:00',
                'jam_fleksibel_selesai' => '22:00:00',
                'durasi_kerja_fleksibel' => 8,
                'potongan_terlambat' => 0.5,
                'gaji_per_hari' => 100000,
                'alamat' => 'Jl. Contoh No. 123',
                'telepon' => '(021) 1234567',
                'email' => 'info@perusahaan.com',
                'logo' => '',
                'whatsapp_enabled' => 1,
                'notif_absensi' => 1,
                'toleransi_terlambat' => 15
            ];
            
            $sql = "INSERT INTO settings (nama_instansi, latitude, longitude, radius_valid, jam_masuk, jam_keluar, jam_fleksibel_mulai, jam_fleksibel_selesai, durasi_kerja_fleksibel, potongan_terlambat, gaji_per_hari, alamat, telepon, email, logo, whatsapp_enabled, notif_absensi, toleransi_terlambat) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
            $stmt = $pdo->prepare($sql);
            $stmt->execute(array_values($defaultSettings));
        }
        
        // Insert default shift jika belum ada
        $stmt = $pdo->query("SELECT COUNT(*) as count FROM shift");
        $result = $stmt->fetch();
        
        if ($result['count'] == 0) {
            $defaultShifts = [
                ['Shift Pagi', '08:00:00', '17:00:00', '#007bff'],
                ['Shift Siang', '13:00:00', '21:00:00', '#28a745'],
                ['Shift Malam', '20:00:00', '05:00:00', '#dc3545']
            ];
            
            $stmt = $pdo->prepare("INSERT INTO shift (nama_shift, jam_masuk, jam_keluar, kode_warna) VALUES (?, ?, ?, ?)");
            foreach ($defaultShifts as $shift) {
                $stmt->execute($shift);
            }
        }
        
    } catch (PDOException $e) {
        error_log("Database structure error: " . $e->getMessage());
    }
}

// Fungsi-fungsi utility lainnya
function formatTanggalIndonesia($date) {
    $hari = array(
        'Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'
    );
    
    $bulan = array(
        1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
    );
    
    $timestamp = strtotime($date);
    $hari_ini = $hari[date('w', $timestamp)];
    $tanggal = date('j', $timestamp);
    $bulan_ini = $bulan[date('n', $timestamp)];
    $tahun = date('Y', $timestamp);
    
    return $hari_ini . ', ' . $tanggal . ' ' . $bulan_ini . ' ' . $tahun;
}

function formatRupiah($angka) {
    return 'Rp ' . number_format($angka, 0, ',', '.');
}

function getBulanIndonesia($bulan) {
    $bulan_arr = array(
        '01' => 'Januari',
        '02' => 'Februari',
        '03' => 'Maret',
        '04' => 'April',
        '05' => 'Mei',
        '06' => 'Juni',
        '07' => 'Juli',
        '08' => 'Agustus',
        '09' => 'September',
        '10' => 'Oktober',
        '11' => 'November',
        '12' => 'Desember'
    );
    
    return $bulan_arr[$bulan] ?? $bulan;
}

function sanitizeInput($data) {
    $data = trim($data);
    $data = stripslashes($data);
    $data = htmlspecialchars($data);
    return $data;
}

function getUserIP() {
    if (!empty($_SERVER['HTTP_CLIENT_IP'])) {
        return $_SERVER['HTTP_CLIENT_IP'];
    } elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        return $_SERVER['HTTP_X_FORWARDED_FOR'];
    } else {
        return $_SERVER['REMOTE_ADDR'];
    }
}

function logActivity($activity, $user_id = null) {
    global $pdo;
    
    try {
        $user_id = $user_id ?? $_SESSION['user_id'] ?? null;
        $ip_address = getUserIP();
        $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? '';
        
        $stmt = $pdo->prepare("INSERT INTO activity_logs (user_id, activity, ip_address, user_agent) VALUES (?, ?, ?, ?)");
        $stmt->execute([$user_id, $activity, $ip_address, $user_agent]);
    } catch (PDOException $e) {
        error_log("Activity log error: " . $e->getMessage());
    }
}

function getDashboardStats() {
    global $pdo;
    
    $stats = [];
    
    try {
        // Total karyawan
        $stmt = $pdo->query("SELECT COUNT(*) as total FROM karyawan");
        $stats['total_karyawan'] = $stmt->fetch()['total'];
        
        // Absensi hari ini
        $stmt = $pdo->query("SELECT COUNT(*) as total FROM absensi WHERE tanggal = CURDATE()");
        $stats['absensi_hari_ini'] = $stmt->fetch()['total'];
        
        // Izin pending
        $stmt = $pdo->query("SELECT COUNT(*) as total FROM izin WHERE status = 'pending'");
        $stats['izin_pending'] = $stmt->fetch()['total'];
        
        // Keterlambatan hari ini
        $stmt = $pdo->query("SELECT COUNT(*) as total FROM absensi WHERE tanggal = CURDATE() AND status = 'terlambat'");
        $stats['terlambat_hari_ini'] = $stmt->fetch()['total'];
        
        // Persentase kehadiran
        $total_hadir = $stats['absensi_hari_ini'];
        $total_karyawan = $stats['total_karyawan'];
        $stats['persentase_kehadiran'] = $total_karyawan > 0 ? round(($total_hadir / $total_karyawan) * 100, 1) : 0;
        
        // Statistik shift
        $stmt = $pdo->query("SELECT 
            COUNT(CASE WHEN k.jenis_jam_kerja = 'shift' THEN 1 END) as shift,
            COUNT(CASE WHEN k.jenis_jam_kerja = 'fleksibel' THEN 1 END) as fleksibel,
            COUNT(CASE WHEN k.jenis_jam_kerja IS NULL THEN 1 END) as belum_ditentukan
            FROM karyawan k");
        $shift_stats = $stmt->fetch();
        $stats['karyawan_shift'] = $shift_stats['shift'];
        $stats['karyawan_fleksibel'] = $shift_stats['fleksibel'];
        $stats['karyawan_belum_ditentukan'] = $shift_stats['belum_ditentukan'];
        
    } catch (PDOException $e) {
        error_log("Dashboard stats error: " . $e->getMessage());
        
        // Default values jika error
        $stats = [
            'total_karyawan' => 0,
            'absensi_hari_ini' => 0,
            'izin_pending' => 0,
            'terlambat_hari_ini' => 0,
            'persentase_kehadiran' => 0,
            'karyawan_shift' => 0,
            'karyawan_fleksibel' => 0,
            'karyawan_belum_ditentukan' => 0
        ];
    }
    
    return $stats;
}

// REVERSE GEOCODING - Konversi Koordinat ke Alamat
function reverseGeocode($latitude, $longitude) {
    try {
        $url = "https://nominatim.openstreetmap.org/reverse?format=json&lat=" . urlencode($latitude) . "&lon=" . urlencode($longitude);
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 5);
        curl_setopt($ch, CURLOPT_USERAGENT, 'Absensi-Karyawan-App');
        
        $result = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($http_code == 200 && $result) {
            $data = json_decode($result, true);
            if (isset($data['address'])) {
                $parts = [];
                // Bangun alamat lengkap dari komponen-komponen detail
                if (!empty($data['address']['road'])) $parts[] = $data['address']['road'];
                if (!empty($data['address']['hamlet'])) $parts[] = $data['address']['hamlet'];
                if (!empty($data['address']['village'])) $parts[] = $data['address']['village'];
                if (!empty($data['address']['suburb'])) $parts[] = $data['address']['suburb'];
                if (!empty($data['address']['town'])) $parts[] = $data['address']['town'];
                if (!empty($data['address']['county'])) $parts[] = $data['address']['county'];
                if (!empty($data['address']['city'])) $parts[] = $data['address']['city'];
                if (!empty($data['address']['postcode'])) $parts[] = $data['address']['postcode'];
                
                if (!empty($parts)) {
                    return implode(', ', $parts);
                }
            }
        }
    } catch (Exception $e) {
        error_log("Reverse geocoding error: " . $e->getMessage());
    }
    
    // Fallback
    return "Lat: " . number_format($latitude, 4) . ", Lon: " . number_format($longitude, 4);
}

// PROCESS MANUAL ATTENDANCE - Absensi tanpa QR
// VALIDASI LOKASI DEPARTEMEN UNTUK ABSENSI
function validateDepartemenLocation($karyawan_id, $latitude, $longitude) {
    global $pdo;
    
    // Ambil departemen karyawan dengan info lokasi
    $stmt = $pdo->prepare("SELECT d.* FROM departemen d 
                          JOIN karyawan k ON k.departemen_id = d.id 
                          WHERE k.id = ? LIMIT 1");
    $stmt->execute([$karyawan_id]);
    $departemen = $stmt->fetch();
    
    if (!$departemen) {
        return ['valid' => true, 'message' => 'Departemen tidak ditemukan, bypass validasi']; // Bypass jika tidak ada departemen
    }
    
    // Jika lokasi_aktif = 0, semua lokasi diijinkan
    if ($departemen['lokasi_aktif'] == 0) {
        return ['valid' => true, 'message' => 'Validasi lokasi tidak aktif untuk departemen ini'];
    }
    
    // Jika lokasi_aktif = 1, validasi dengan radius
    if (!$departemen['latitude'] || !$departemen['longitude'] || !$departemen['radius']) {
        return ['valid' => true, 'message' => 'Data lokasi departemen tidak lengkap, bypass validasi'];
    }
    
    $jarak = calculateDistance($latitude, $longitude, $departemen['latitude'], $departemen['longitude']);
    $radius = $departemen['radius'];
    $departemen_nama = htmlspecialchars($departemen['nama_departemen']);
    
    if ($jarak > $radius) {
        return [
            'valid' => false, 
            'message' => "❌ Lokasi Anda di luar area kerja! \n" .
                        "Departemen: {$departemen_nama}\n" .
                        "Jarak: " . round($jarak, 2) . " meter\n" .
                        "Radius maksimal: {$radius} meter\n" .
                        "Harap masuk dalam area kerja untuk melakukan absensi."
        ];
    }
    
    return [
        'valid' => true, 
        'message' => "✓ Lokasi valid - Departemen: {$departemen_nama} (Jarak: " . round($jarak, 2) . "m dari " . $radius . "m radius)"
    ];
}

function processManualAttendance($karyawan_id, $latitude, $longitude, $accuracy, $user_role, $address = null) {
    global $pdo;
    
    try {
        // Ambil data karyawan
        $stmt = $pdo->prepare("SELECT k.*, s.jam_masuk as shift_jam_masuk, s.jam_keluar as shift_jam_keluar, s.nama_shift 
                               FROM karyawan k 
                               LEFT JOIN shift s ON k.shift_id = s.id 
                               WHERE k.id = ?");
        $stmt->execute([$karyawan_id]);
        $karyawan = $stmt->fetch();
        
        if (!$karyawan) {
            return ['success' => false, 'message' => '❌ Karyawan tidak ditemukan!'];
        }
        
        // VALIDASI LOKASI DEPARTEMEN KARYAWAN
        $validasi_lokasi = validateDepartemenLocation($karyawan_id, $latitude, $longitude);
        if (!$validasi_lokasi['valid']) {
            return [
                'success' => false, 
                'message' => $validasi_lokasi['message']
            ];
        }
        
        // Gunakan reverse geocoding server-side untuk mendapatkan nama lokasi yang konsisten (Cisarua, Jakarta, dll)
        $lokasi_nama = reverseGeocode($latitude, $longitude);

        date_default_timezone_set('Asia/Jakarta');

        $now = date('Y-m-d H:i:s');
        $datetime_now = strtotime($now);
        $today = date('Y-m-d');

        // ===============================
        // AMBIL DATA KARYAWAN
        // ===============================
        $stmt = $pdo->prepare("SELECT * FROM karyawan WHERE id = ?");
        $stmt->execute([$karyawan_id]);
        $karyawan = $stmt->fetch();

        if (!$karyawan) {
            return ['success' => false, 'message' => 'Karyawan tidak ditemukan'];
        }

        if (!$karyawan['shift_id']) {
            return ['success' => false, 'message' => 'Shift belum ditentukan'];
        }

        // ===============================
        // AMBIL DATA SHIFT
        // ===============================
        $stmt = $pdo->prepare("SELECT * FROM shift WHERE id = ?");
        $stmt->execute([$karyawan['shift_id']]);
        $shift = $stmt->fetch();

        if (!$shift) {
            return ['success' => false, 'message' => 'Data shift tidak ditemukan'];
        }

        $shift_jam_masuk  = $shift['jam_masuk'];
        $shift_jam_keluar = $shift['jam_keluar'];

        // ===============================
        // CEK ADA ABSENSI BELUM PULANG?
        // ===============================
        $stmt = $pdo->prepare("SELECT * FROM absensi 
                               WHERE karyawan_id = ? 
                               AND jam_keluar IS NULL
                               ORDER BY tanggal DESC
                               LIMIT 1");
        $stmt->execute([$karyawan_id]);
        $existing = $stmt->fetch();

        // =========================================================
        // ====================== ABSEN PULANG =====================
        // =========================================================
        if ($existing) {

            $tanggal_absen = $existing['tanggal'];

            $datetime_shift_masuk = strtotime("$tanggal_absen $shift_jam_masuk");
            $datetime_shift_keluar = strtotime("$tanggal_absen $shift_jam_keluar");

            // HANDLE SHIFT MALAM (cross midnight)
            if ($datetime_shift_keluar <= $datetime_shift_masuk) {
                $datetime_shift_keluar += 86400;
            }

            // ===============================
            // RULE BARU PULANG
            // ===============================
            $window_buka  = $datetime_shift_masuk + (5 * 3600);      // 5 jam dari jam masuk shift
            $window_tutup = $datetime_shift_keluar + (2 * 3600);     // max 2 jam setelah shift selesai

            if ($datetime_now < $window_buka) {
                return [
                    'success' => false,
                    'message' => '⚠️ Belum bisa absen pulang. Minimal 5 jam dari jam masuk shift.'
                ];
            }

            if ($datetime_now > $window_tutup) {
                return [
                    'success' => false,
                    'message' => '❌ Batas absen pulang sudah lewat (maks 2 jam setelah shift selesai, silahkan hubungi admin).'
                ];
            }

            $stmt = $pdo->prepare("UPDATE absensi SET
                jam_keluar = ?, lokasi_keluar = ?, latitude_keluar = ?, longitude_keluar = ?
                WHERE id = ?");

            if ($stmt->execute([
                date('H:i:s'),
                $lokasi_nama,
                $latitude,
                $longitude,
                $existing['id']
            ])) {
                sendAttendanceNotification($karyawan_id, 'keluar', 0, 'hadir');
                
                return [
                    'success' => true,
                    'message' => '✅ Absensi pulang berhasil'
                ];
            }

            return ['success' => false, 'message' => 'Gagal update absensi pulang'];
        }

        // =========================================================
// ====================== ABSEN MASUK ======================
// =========================================================

// Default tanggal = hari ini
$tanggal_absensi = $today;

// Buat datetime shift hari ini
$datetime_shift_masuk_today  = strtotime("$today $shift_jam_masuk");
$datetime_shift_keluar_today = strtotime("$today $shift_jam_keluar");

// Jika shift malam (cross midnight)
if ($datetime_shift_keluar_today <= $datetime_shift_masuk_today) {
    $datetime_shift_keluar_today += 86400;
}

// ==============================================
// DETEKSI KHUSUS SHIFT MALAM JAM DINI HARI
// ==============================================

// Jika sekarang lebih kecil dari jam masuk
// DAN shift adalah shift malam
if (
    $shift_jam_keluar <= $shift_jam_masuk &&
    $datetime_now < $datetime_shift_masuk_today
) {
    // berarti ini masih shift kemarin
    $tanggal_absensi = date('Y-m-d', strtotime('-1 day'));

    $datetime_shift_masuk  = strtotime("$tanggal_absensi $shift_jam_masuk");
    $datetime_shift_keluar = strtotime("$tanggal_absensi $shift_jam_keluar");

    if ($datetime_shift_keluar <= $datetime_shift_masuk) {
        $datetime_shift_keluar += 86400;
    }

} else {

    $datetime_shift_masuk  = $datetime_shift_masuk_today;
    $datetime_shift_keluar = $datetime_shift_keluar_today;
}

// =====================================================
// PENENTUAN TANGGAL ABSENSI (ANTI BUG SHIFT MALAM)
// =====================================================

$today = date('Y-m-d');
$datetime_now = strtotime(date('Y-m-d H:i:s'));

$shift_jam_masuk  = $shift['jam_masuk'];
$shift_jam_keluar = $shift['jam_keluar'];

$tanggal_absensi = $today;

// Buat datetime shift hari ini
$datetime_shift_masuk_today  = strtotime("$today $shift_jam_masuk");
$datetime_shift_keluar_today = strtotime("$today $shift_jam_keluar");

// Deteksi apakah ini shift malam (cross midnight)
$is_shift_malam = strtotime($shift_jam_keluar) <= strtotime($shift_jam_masuk);

// ===============================
// LOGIKA KHUSUS SHIFT MALAM
// ===============================
if ($is_shift_malam && $datetime_now < $datetime_shift_masuk_today) {

    // Artinya sekarang masih bagian dari shift kemarin
    $tanggal_absensi = date('Y-m-d', strtotime('-1 day'));

    $datetime_shift_masuk  = strtotime("$tanggal_absensi $shift_jam_masuk");
    $datetime_shift_keluar = strtotime("$tanggal_absensi $shift_jam_keluar");

    if ($datetime_shift_keluar <= $datetime_shift_masuk) {
        $datetime_shift_keluar += 86400;
    }

} else {

    $datetime_shift_masuk  = $datetime_shift_masuk_today;
    $datetime_shift_keluar = $datetime_shift_keluar_today;

    if ($datetime_shift_keluar <= $datetime_shift_masuk) {
        $datetime_shift_keluar += 86400;
    }
}

        // ===============================
        // PROTEKSI DOUBLE SHIFT
        // ===============================
        $stmt = $pdo->prepare("SELECT id FROM absensi 
                               WHERE karyawan_id = ? 
                               AND tanggal = ?");
        $stmt->execute([$karyawan_id, $tanggal_absensi]);
        if ($stmt->fetch()) {
            return [
                'success' => false,
                'message' => '❌ Sudah absen untuk hari ini.'
            ];
        }

        // ===============================
        // RULE MASUK
        // ===============================
        $dua_jam_sebelum = $datetime_shift_masuk - (2 * 3600);
        $batas_terlambat = $datetime_shift_masuk + (1 * 3600);

        if ($datetime_now < $dua_jam_sebelum) {
            return [
                'success' => false,
                'message' => '⚠️ Absen terlalu awal. Bisa absen masuk 2 jam sebelum shift.'
            ];
        }

        if ($datetime_now > $datetime_shift_keluar) {
            return [
                'success' => false,
                'message' => '❌ Shift sudah selesai.'
            ];
        }

        $status = 'hadir';
        $menit_terlambat = 0;

        if ($datetime_now > $batas_terlambat) {
            $status = 'terlambat';
            $menit_terlambat = round(($datetime_now - $batas_terlambat) / 60);
        }

        // ===============================
        // SIMPAN ABSENSI MASUK
        // ===============================
        $stmt = $pdo->prepare("INSERT INTO absensi
            (karyawan_id, tanggal, jam_masuk, lokasi_masuk, latitude, longitude,
             status, jenis_jam_kerja, shift_id, menit_terlambat, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, 'shift', ?, ?, NOW())");

        if ($stmt->execute([
            $karyawan_id,
            $tanggal_absensi,
            date('H:i:s'),
            $lokasi_nama,
            $latitude,
            $longitude,
            $status,
            $karyawan['shift_id'],
            $menit_terlambat
        ])) {
            sendAttendanceNotification($karyawan_id, 'masuk', $menit_terlambat, $status);

            return [
                'success' => true,
                'message' => '✅ Absensi masuk berhasil' .
                    ($status === 'terlambat'
                        ? " | Terlambat $menit_terlambat menit"
                        : " | Tepat waktu")
            ];
        }

        return ['success' => false, 'message' => 'Gagal menyimpan absensi'];

    } catch (Exception $e) {
        return ['success' => false, 'message' => 'Error: ' . $e->getMessage()];
    }
}