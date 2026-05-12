<?php
// Set session persistent (30 hari)
ini_set('session.cookie_lifetime', 2592000); // 30 hari dalam detik
ini_set('session.gc_maxlifetime', 2592000);

session_start();

// Load environment variables
require_once __DIR__ . '/env.php';
loadEnv();

// Cek remember me cookie untuk auto-login
if (!isset($_SESSION['user_id']) && isset($_COOKIE['remember_me'])) {
    $token = $_COOKIE['remember_me'];
    
    // Coba parse token (format: role|user_id|hash)
    $parts = explode('|', $token);
    if (count($parts) === 3) {
        $role = $parts[0];
        $user_id = $parts[1];
        $hash = $parts[2];
        
        // Verifikasi hash
        $expected_hash = hash_hmac('sha256', "$role|$user_id", env('HMAC_SECRET_KEY', 'change_this_secret'));
        
        if ($hash === $expected_hash) {
            // Set session dari cookie
            $_SESSION['user_id'] = $user_id;
            $_SESSION['role'] = $role;
            
            // Ambil data user dari database
            try {
                if ($role === 'admin') {
                    $stmt = $pdo->prepare("SELECT * FROM admin WHERE id = ?");
                } else {
                    $stmt = $pdo->prepare("SELECT * FROM karyawan WHERE id = ?");
                }
                $stmt->execute([$user_id]);
                $user = $stmt->fetch();
                
                if ($user) {
                    $_SESSION['username'] = $role === 'admin' ? $user['username'] : $user['nik'];
                    $_SESSION['nama_lengkap'] = $user['nama_lengkap'];
                }
            } catch (Exception $e) {
                // Jika error, clear session
                session_destroy();
            }
        }
    }
}


// Koneksi database (dari file .env)
$host = env('DB_HOST', 'localhost');
$username = env('DB_USERNAME', 'root');
$password = env('DB_PASSWORD', '');
$database = env('DB_DATABASE', 'presence');

try {
    $pdo = new PDO("mysql:host=$host;dbname=$database", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    
    // Setup admin default
    require_once 'functions.php';
    setupDefaultAdmin();
    
    // Cek jika tabel settings kosong, insert data default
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
            'potongan_terlambat' => 0.5,
            'gaji_per_hari' => 100000
        ];
        
        $sql = "INSERT INTO settings (nama_instansi, latitude, longitude, radius_valid, jam_masuk, jam_keluar, potongan_terlambat, gaji_per_hari) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
        $stmt = $pdo->prepare($sql);
        $stmt->execute(array_values($defaultSettings));
    }
    
} catch(PDOException $e) {
    die("Koneksi gagal: " . $e->getMessage());
}

// Default timezone
date_default_timezone_set('Asia/Jakarta');

// Enable error reporting untuk debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);
?>