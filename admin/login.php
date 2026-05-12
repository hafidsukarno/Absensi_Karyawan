<?php
$title = "Login Admin";
require_once '../includes/config.php';
require_once '../includes/functions.php';

// Ambil data settings untuk logo dan alamat
$settings = getSettings();

// Jika sudah login sebagai admin, redirect ke dashboard
if (isset($_SESSION['user_id']) && $_SESSION['role'] == 'admin') {
    header('Location: dashboard.php');
    exit;
}

// Proses login admin
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $username = $_POST['username'];
    $password = $_POST['password'];
    $remember_me = isset($_POST['remember_me']) ? true : false;

    try {
        $stmt = $pdo->prepare("SELECT * FROM admin WHERE username = ?");
        $stmt->execute([$username]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['nama_lengkap'] = $user['nama_lengkap'];
            $_SESSION['role'] = 'admin';

            // Set remember me cookie (30 hari)
            if ($remember_me) {
                $token = 'admin' . '|' . $user['id'] . '|' . hash_hmac('sha256', 'admin' . '|' . $user['id'], 'your_secret_key_change_this');
                setcookie('remember_me', $token, time() + (30 * 24 * 60 * 60), '/'); // 30 hari
            }

            header('Location: dashboard.php');
            exit;
        } else {
            $error = "Username atau password salah!";
        }
    } catch (PDOException $e) {
        $error = "Terjadi kesalahan sistem: " . $e->getMessage();
    }
}

// Cek path logo dengan multiple approach
$logo_path = '';
$logo_display = false;

if (!empty($settings['logo'])) {
    // Coba beberapa kemungkinan path
    $possible_paths = [
        '../assets/img/' . $settings['logo'],
        'assets/img/' . $settings['logo'],
        './assets/img/' . $settings['logo'],
        $settings['logo'] // Jika sudah full path
    ];
    
    foreach ($possible_paths as $path) {
        if (file_exists($path)) {
            $logo_path = $path;
            $logo_display = true;
            break;
        }
    }
}

// Jika logo tidak ditemukan, gunakan icon
if (!$logo_display) {
    // Icon akan ditampilkan
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title><?php echo $title; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        .login-body {
    min-height: 100vh;
    background: linear-gradient(180deg, #4361ee, #3a0ca3);
    display: flex;
    justify-content: center;
    align-items: center;
    font-family: Inter, system-ui, sans-serif;
}

.login-wrapper {
    width: 100%;
    max-width: 420px;
    padding: 16px;
}

.login-header {
    text-align: center;
    color: #fff;
    margin-bottom: 24px;
}

.logo-box {
    width: 72px;
    height: 72px;
    border-radius: 0px;
    margin: 0 auto 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 32px;
}

.logo-box img {
    width: 100%;
    height: 100%;
    object-fit: contain;
}

.login-header h1 {
    font-size: 1.2rem;
    font-weight: 700;
    margin-bottom: 4px;
}

.login-header p {
    font-size: 0.8rem;
    opacity: 0.85;
}

.login-card {
    background: #fff;
    border-radius: 20px;
    padding: 20px;
    box-shadow: 0 20px 40px rgba(0,0,0,.15);
}

.input-modern {
    position: relative;
    margin-bottom: 16px;
}

.input-modern i {
    position: absolute;
    top: 50%;
    left: 14px;
    transform: translateY(-50%);
    color: #64748b;
}

.input-modern input {
    width: 100%;
    height: 52px;
    border-radius: 14px;
    border: 1.8px solid #e2e8f0;
    padding: 0 44px;
    font-size: 16px;
}

.input-modern input:focus {
    border-color: #4361ee;
    outline: none;
}

.toggle-password {
    position: absolute;
    right: 45px;
    top: 50%;
    transform: translateY(-50%);
    cursor: pointer;
    color: #64748b;
}

.btn-login-modern {
    width: 100%;
    height: 54px;
    background: linear-gradient(135deg,#4361ee,#3a0ca3);
    color: #fff;
    border: none;
    border-radius: 14px;
    font-weight: 600;
    font-size: 1rem;
    margin-top: 10px;
}

.role-badge {
    display: inline-block;
    background: linear-gradient(135deg, #ef4444, #dc2626);
    color: #fff;
    padding: 8px 16px;
    border-radius: 25px;
    font-size: 0.75rem;
    font-weight: 700;
    letter-spacing: 1px;
    margin-bottom: 20px;
    box-shadow: 0 4px 15px rgba(239, 68, 68, 0.3);
    text-transform: uppercase;
}

.login-footer {
    text-align: center;
    font-size: 0.7rem;
    color: rgba(255,255,255,.8);
    margin-top: 16px;
}

@media (max-width: 480px) {
    .login-wrapper { padding: 12px; }
    .input-modern input { height: 48px; font-size: 15px; padding: 0 40px; }
    .btn-login-modern { height: 50px; font-size: 0.95rem; }
}
    </style>
</head>
<body class="login-body">
    <div class="login-wrapper">
        <div class="login-header">
            <div>
                <img src="../assets/img/logo.png" alt="Logo Perusahaan" style="width: 80px; height: 80px; object-fit: contain; margin-bottom: 12px;">
            </div>
            <div>
                <h3 style="color: #fff; font-weight: 700; font-size: 1.1rem; margin-bottom: 4px;">PT. NAREHAN SUKSES ABADI</h3>
                <small style="color: rgba(255,255,255,0.8); font-size: 0.75rem;">Mechanical & Electrical Contractor</small>
            </div>
        </div>

        <div class="login-card">
            <?php if (isset($error)): ?>
                <div class="alert alert-danger">
                    <i class="fas fa-exclamation-circle"></i>
                    <?= $error ?>
                </div>
            <?php endif; ?>

            <form method="POST" id="loginForm">
                <div style="text-align: center;">
                    <span class="role-badge">🛡️ Admin</span>
                </div>
                <!-- Username -->
                <div class="input-modern">
                    <i class="fas fa-user"></i>
                    <input type="text" name="username" id="username" placeholder="Username" required>
                </div>

                <!-- Password -->
                <div class="input-modern">
                    <i class="fas fa-lock"></i>
                    <input type="password" name="password" id="password" placeholder="Password" required>
                    <span class="toggle-password" id="passwordToggle">
                        <i class="fas fa-eye"></i>
                    </span>
                </div>

                <!-- Remember Me -->
                <div class="form-check" style="margin-bottom: 1rem;">
                    <input class="form-check-input" type="checkbox" name="remember_me" id="rememberMe" style="width: 18px; height: 18px; cursor: pointer;">
                    <label class="form-check-label" for="rememberMe" style="cursor: pointer; margin-left: 0.5rem; user-select: none;">
                        Ingat Saya
                    </label>
                </div>

                <button type="submit" class="btn-login-modern">
                    Masuk
                </button>
            </form>
        </div>

        <div class="login-footer">
            © <?= date('Y') ?> <?= htmlspecialchars($settings['nama_instansi'] ?? 'Perusahaan Kami'); ?>
        </div>
    </div>
    
    <script>
    document.getElementById('loginForm').addEventListener('submit', function(e) {
    const username = document.getElementById('username');
    const password = document.getElementById('password');
    let valid = true;

    username.style.borderColor = '#e2e8f0';
    password.style.borderColor = '#e2e8f0';

    if(!username.value.trim()) {
        username.style.borderColor = '#dc2626';
        valid = false;
        username.focus();
    } else if(!password.value.trim()) {
        password.style.borderColor = '#dc2626';
        valid = false;
        password.focus();
    }

    if(!valid) e.preventDefault();
});

document.getElementById('passwordToggle').onclick = () => {
    const pwd = document.getElementById('password');
    const icon = document.querySelector('#passwordToggle i');
    if(pwd.type === 'password') {
        pwd.type = 'text';
        icon.classList.replace('fa-eye','fa-eye-slash');
    } else {
        pwd.type = 'password';
        icon.classList.replace('fa-eye-slash','fa-eye');
    }
};
</script>

</body>
</html>
