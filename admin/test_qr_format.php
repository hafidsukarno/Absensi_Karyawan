<?php
$title = "Test QR Format";
require_once '../includes/config.php';
require_once '../includes/functions.php';

checkLogin();

if ($_SESSION['role'] != 'admin') {
    header('Location: ../karyawan/dashboard.php');
    exit;
}

// Ambil beberapa karyawan untuk testing
$stmt = $pdo->query("SELECT id, nik, nama_lengkap FROM karyawan LIMIT 10");
$karyawan = $stmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $title; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
</head>
<body>
    <div class="container mt-4">
        <h1>Test QR Code Format</h1>
        <p>Format yang diharapkan: <code>KARYAWAN:NIK:ID</code></p>
        
        <div class="row">
            <?php foreach ($karyawan as $k): ?>
                <?php $qr_data = "KARYAWAN:" . $k['nik'] . ":" . $k['id']; ?>
                <div class="col-md-6 mb-3">
                    <div class="card">
                        <div class="card-body">
                            <h5 class="card-title"><?php echo $k['nama_lengkap']; ?></h5>
                            <p class="mb-1"><strong>NIK:</strong> <code><?php echo $k['nik']; ?></code></p>
                            <p class="mb-1"><strong>ID:</strong> <code><?php echo $k['id']; ?></code></p>
                            <p class="mb-1"><strong>QR Data:</strong></p>
                            <div class="alert alert-info">
                                <code style="word-break: break-all;"><?php echo $qr_data; ?></code>
                            </div>
                            <p class="mb-0">
                                <strong>Length:</strong> <?php echo strlen($qr_data); ?> characters | 
                                <strong>Valid:</strong> <span class="<?php echo strpos($qr_data, 'KARYAWAN:') === 0 ? 'text-success' : 'text-danger'; ?>">
                                    <?php echo strpos($qr_data, 'KARYAWAN:') === 0 ? 'YES' : 'NO'; ?>
                                </span>
                            </p>
                            <button class="btn btn-sm btn-primary mt-2 copy-to-clipboard" data-text="<?php echo htmlspecialchars($qr_data); ?>">
                                <i class="fas fa-copy me-1"></i>Copy
                            </button>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="mt-4">
            <a href="absensi.php" class="btn btn-secondary">
                <i class="fas fa-arrow-left me-1"></i>Kembali ke Absensi
            </a>
        </div>
    </div>

    <script>
        function copyToClipboard(text) {
            navigator.clipboard.writeText(text).then(function() {
                alert('Copied to clipboard: ' + text);
            }, function(err) {
                console.error('Could not copy text: ', err);
            });
        }

        document.addEventListener('DOMContentLoaded', function() {
            // Event listener for copy to clipboard button
            document.querySelectorAll('.copy-to-clipboard').forEach(btn => {
                btn.addEventListener('click', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    const text = this.getAttribute('data-text');
                    copyToClipboard(text);
                });
            });
        });
    </script>
</body>
</html>