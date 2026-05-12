<?php
// Clear any output buffering to ensure clean JSON
while (ob_get_level() > 0) {
    ob_end_clean();
}

require_once '../includes/config.php';
require_once '../includes/functions.php';

checkLogin();

// Set JSON header before any output
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache, no-store, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');

try {
    // Validate session
    if (!isset($_SESSION['user_id'])) {
        throw new Exception('Session tidak valid');
    }
    
    $karyawan_id = $_SESSION['user_id'];
    
    // Ambil departemen dari karyawan
    $stmt = $pdo->prepare("SELECT d.* FROM departemen d 
                          JOIN karyawan k ON k.departemen_id = d.id 
                          WHERE k.id = ? LIMIT 1");
    $stmt->execute([$karyawan_id]);
    $departemen = $stmt->fetch();
    
    if ($departemen) {
        echo json_encode([
            'success' => true,
            'departemen' => [
                'id' => intval($departemen['id']),
                'nama_departemen' => htmlspecialchars($departemen['nama_departemen']),
                'latitude' => floatval($departemen['latitude']),
                'longitude' => floatval($departemen['longitude']),
                'radius' => intval($departemen['radius']),
                'lokasi_aktif' => intval($departemen['lokasi_aktif'])
            ]
        ], JSON_UNESCAPED_UNICODE);
    } else {
        echo json_encode([
            'success' => false,
            'message' => 'Departemen tidak ditemukan'
        ]);
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Error: ' . $e->getMessage()
    ]);
}
exit();
?>
