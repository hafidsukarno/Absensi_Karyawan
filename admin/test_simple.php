<?php
require_once '../includes/config.php';
require_once '../includes/functions.php';

checkLogin();

echo "<pre>";
echo "=== DEBUG MODE ===\n";

// Test langsung tanpa form
$test_phone = "087815849938";
$test_message = "TEST PESAN DARI DEBUG - " . date('Y-m-d H:i:s');

echo "Phone: $test_phone\n";
echo "Message: $test_message\n";

// Panggil fungsi langsung
$result = sendWhatsAppMessageDirect($test_phone, $test_message);
echo "Result: " . print_r($result, true) . "\n";
echo "</pre>";

// Fungsi langsung tanpa validasi berlebihan
function sendWhatsAppMessageDirect($phone, $message) {
    global $pdo;
    
    echo "<div style='background: yellow; padding: 10px; margin: 10px 0;'>";
    echo "<strong>DEBUG FUNCTION:</strong><br>";
    echo "Phone: $phone<br>";
    echo "Message: $message<br>";
    echo "Length Phone: " . strlen($phone) . "<br>";
    echo "Length Message: " . strlen($message) . "<br>";
    echo "</div>";
    
    // Ambil pengaturan API
    $stmt = $pdo->query("SELECT whatsapp_api_key, whatsapp_sender, whatsapp_enabled FROM settings LIMIT 1");
    $settings = $stmt->fetch();
    
    if (!$settings['whatsapp_enabled'] || empty($settings['whatsapp_api_key'])) {
        return ['success' => false, 'message' => 'API WhatsApp tidak diaktifkan'];
    }
    
    // Format nomor telepon
    $phone = preg_replace('/[^0-9]/', '', $phone);
    if (substr($phone, 0, 1) == '0') {
        $phone = '62' . substr($phone, 1);
    }
    
    // Data untuk API
    $data = [
        'api_key' => $settings['whatsapp_api_key'],
        'sender' => $settings['whatsapp_sender'],
        'number' => $phone,
        'message' => $message
    ];
    
    echo "<div style='background: lightblue; padding: 10px; margin: 10px 0;'>";
    echo "<strong>DATA KE API:</strong><br>";
    echo json_encode($data, JSON_PRETTY_PRINT);
    echo "</div>";
    
    // Kirim request
    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL => 'https://api.sidobe.com/api/v1/send-message',
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($data),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'Accept: application/json'
        ],
        CURLOPT_TIMEOUT => 30,
        CURLOPT_SSL_VERIFYPEER => false
    ]);
    
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    echo "<div style='background: lightgreen; padding: 10px; margin: 10px 0;'>";
    echo "<strong>RESPONSE API:</strong><br>";
    echo "HTTP Code: $http_code<br>";
    echo "Response: $response<br>";
    echo "</div>";
    
    if ($http_code == 200) {
        $response_data = json_decode($response, true);
        if (isset($response_data['is_success']) && $response_data['is_success']) {
            return ['success' => true, 'message' => 'Pesan berhasil dikirim!'];
        } else {
            $error_msg = $response_data['message'] ?? 'Unknown error';
            return ['success' => false, 'message' => 'API Error: ' . $error_msg];
        }
    } else {
        return ['success' => false, 'message' => "HTTP Error $http_code"];
    }
}
?>