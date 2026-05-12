<?php
require_once 'config.php';

// Clear remember me cookie
if (isset($_COOKIE['remember_me'])) {
    setcookie('remember_me', '', time() - 3600, '/');
}

session_destroy();
header('Location: ../login.php');
exit;
?>